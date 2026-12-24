<?php
/** Event configuration, publication checks and inventory serialization. */
namespace Rondo\Tickets;

use Rondo\Core\UserRoles;
use Rondo\Fields\Fields;
use Rondo\Finance\FinanceServices;

final class EventCatalog {
	public const TYPE  = 'rondo_ticket_event';
	public const ORDER = 'rondo_ticket_order';

	/** Shown at checkout until an event has its own text. */
	public const DEFAULT_TERMS = 'Je kunt kaarten doorgeven. Bij eigen annulering krijg je geen geld terug. Bij afgelasting krijg je het bedrag van die avond inclusief kluisjes terug.';

	public static function can_manage(): bool {
		return UserRoles::can_access_section( 'evenementenbeheer' ) && ! UserRoles::is_entree();
	}

	public static function accounts(): array {
		$accounts = [];
		foreach ( FinanceServices::mollie()->get_usable_mollie_accounts() as $account ) {
			$accounts[] = array_intersect_key( $account, array_flip( [ 'id', 'internal_name', 'environment' ] ) );
		}
		return $accounts;
	}

	/** As for match compensation, the production workers share one filesystem. */
	public static function locked( callable $action ) {
		$file = fopen( get_temp_dir() . 'rondo-tickets-' . md5( ABSPATH ) . '.lock', 'c' );
		if ( ! $file ) {
			return self::error( 'De kaartverkoop is tijdelijk niet beschikbaar.', 503 );
		}
		try {
			if ( ! flock( $file, LOCK_EX ) ) {
				return self::error( 'Probeer het opnieuw.', 503 );
			}
			// An order may have been sold while this request waited. Refresh the cached
			// version of posts, so stock is never counted from before the wait.
			wp_cache_get( 'last_changed', 'posts', true );
			return $action();
		} finally {
			fclose( $file );
		}
	}

	public static function error( string $message, int $status = 422 ): \WP_Error {
		return new \WP_Error( 'ticket_error', $message, [ 'status' => $status ] );
	}

	public static function get( int $id ): ?array {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || $post->post_type !== self::TYPE || ! in_array( $post->post_status, [ 'draft', 'publish' ], true ) ) {
			return null;
		}
		$data          = Fields::all_for_post( $id );
		$data['terms'] = ( $data['terms'] ?? '' ) ?: self::DEFAULT_TERMS;
		$cancelled     = get_post_meta( $id, '_ticket_cancelled', true );
		foreach ( $data['sessions'] as &$row ) {
			$row['cancelled'] = isset( $cancelled[ $row['code'] ] );
			$row['day']       = preg_replace( '/^(\d{4})(\d{2})(\d{2})$/', '$1-$2-$3', (string) $row['day'] );
		}
		return [
			'id'        => $id,
			'title'     => $post->post_title,
			'slug'      => $post->post_name,
			'published' => $post->post_status === 'publish',
			'url'       => home_url( '/tickets/' . $post->post_name . '/' ),
		] + $data;
	}

	/** Wall-clock inputs are always in the event timezone, including DST cutovers. */
	public static function instant( string $value ): int {
		$format = 'Y-m-d\TH:i';
		$dt     = \DateTimeImmutable::createFromFormat( '!' . $format, $value, new \DateTimeZone( 'Europe/Amsterdam' ) );
		return $dt && $dt->format( $format ) === $value ? $dt->getTimestamp() : 0;
	}

	private static function number( $value, string $label, int $min = 0, int $max = 1000000 ): int {
		if ( ! is_int( $value ) || $value < $min || $value > $max ) {
			throw new \InvalidArgumentException( esc_html( "$label moet een geheel getal tussen $min en $max zijn." ) );
		}
		return $value;
	}

	private static function normalize( array $input, ?array $old, bool $publish ): array {
		$data = [];
		foreach ( [ 'cash', 'pin', 'ideal', 'members_only', 'combo' ] as $method ) {
			$data[ $method ] = ( $input[ $method ] ?? false ) === true;
		}
		foreach ( [ 'location', 'address', 'sales_start', 'early_until', 'account', 'contact', 'image' ] as $key ) {
			$data[ $key ] = sanitize_text_field( $input[ $key ] ?? '' );
		}
		$data['info']           = sanitize_textarea_field( $input['info'] ?? '' );
		$data['confirmation']   = sanitize_textarea_field( $input['confirmation'] ?? '' );
		$data['terms']          = sanitize_textarea_field( $input['terms'] ?? $old['terms'] ?? '' );
		$data['limit']          = self::number( $input['limit'] ?? 10, 'Bestellimiet', 1, 100 );
		$data['minutes']        = self::number( $input['minutes'] ?? 15, 'Betaaltermijn', 1, 1440 );
		$data['revision']       = wp_generate_uuid4();
		$data['first_deadline'] = ( $old['first_deadline'] ?? '' ) ?: ( $publish ? $data['early_until'] : '' );
		if ( $data['image'] && ( ! wp_http_validate_url( $data['image'] ) || ! str_starts_with( $data['image'], 'https://' ) ) ) {
			throw new \InvalidArgumentException( 'Gebruik een openbare https-link voor de afbeelding.' );
		}
		if ( $data['contact'] && ! is_email( $data['contact'] ) ) {
			throw new \InvalidArgumentException( 'Controleer het contactadres.' );
		}
		if ( $publish && $data['account'] && ! in_array( $data['account'], array_column( self::accounts(), 'id' ), true ) ) {
			throw new \InvalidArgumentException( 'Kies een actief Mollie-account.' );
		}
		$start = self::instant( $data['sales_start'] );
		$early = self::instant( $data['early_until'] );
		if ( ( $data['sales_start'] && ! $start ) || ( $data['early_until'] && ( ! $early || $early < $start ) ) ) {
			throw new \InvalidArgumentException( 'Controleer de verkoopstart en de eindtijd van Early Bird.' );
		}
		if ( $publish && ( ! $start || ! $data['location'] || ! $data['contact'] || ! $data['account'] ) ) {
			throw new \InvalidArgumentException( 'Vul de verkoopstart, locatie, het contactadres en het Mollie-account in voor publicatie.' );
		}
		$coupons = $input['coupons'] ?? [];
		if ( ! is_array( $coupons ) ) {
			throw new \InvalidArgumentException( 'Ongeldige kortingscodes.' );
		}
		$data['coupons'] = [];
		foreach ( $coupons as $row ) {
			$code = strtoupper( trim( sanitize_text_field( $row['code'] ?? '' ) ) );
			$from = sanitize_text_field( $row['start'] ?? '' );
			$to   = sanitize_text_field( $row['end'] ?? '' );
			if ( ! preg_match( '/^[A-Z0-9_-]{3,32}$/D', $code ) || in_array( $code, array_column( $data['coupons'], 'code' ), true ) ) {
				throw new \InvalidArgumentException( 'Gebruik een unieke kortingscode van 3 tot 32 letters, cijfers, streepjes of underscores.' );
			}
			if ( ! self::instant( $from ) || self::instant( $to ) < self::instant( $from ) ) {
				throw new \InvalidArgumentException( 'Controleer de begin- en eindtijd van elke kortingscode.' );
			}
			$data['coupons'][] = [
				'code'    => $code,
				'start'   => $from,
				'end'     => $to,
				'percent' => self::number( $row['percent'] ?? null, 'Korting', 1, 99 ),
				'uses'    => self::number( $row['uses'] ?? null, 'Aantal bestellingen', 1 ),
			];
		}
		$rows = $input['sessions'] ?? [];
		if ( ! is_array( $rows ) || ! $rows ) {
			throw new \InvalidArgumentException( 'Voeg minstens één avond toe.' );
		}
		$codes = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				throw new \InvalidArgumentException( 'Ongeldige avond.' );
			}
			$s = [];
			foreach ( [ 'code', 'name', 'day', 'opens', 'ends', 'closes' ] as $key ) {
				$s[ $key ] = sanitize_text_field( $row[ $key ] ?? '' );
			}
			if ( ! $s['name'] || ! preg_match( '/^[a-z0-9-]{1,50}$/D', $s['code'] ) || isset( $codes[ $s['code'] ] ) ) {
				throw new \InvalidArgumentException( 'Geef elke avond een naam en een unieke code.' );
			}
			$codes[ $s['code'] ] = true;
			foreach ( [ 'scan_from', 'scan_until' ] as $field ) {
				$s[ $field ] = sanitize_text_field( $row[ $field ] ?? '' );
			}
			if ( $s['scan_from'] || $s['scan_until'] ) {
				$from = self::instant( $s['scan_from'] );
				if ( ! $from || self::instant( $s['scan_until'] ) <= $from || substr( $s['scan_from'], 0, 10 ) !== $s['day'] ) {
					throw new \InvalidArgumentException( 'Kies voor de toegangscontrole een start op de evenementdatum en een latere eindtijd.' );
				}
			}
			foreach ( [ 'entry_staff', 'locker_staff', 'desk_staff' ] as $field ) {
				$s[ $field ] = implode( ',', wp_parse_id_list( $row[ $field ] ?? '' ) );
			}
			$s['program'] = sanitize_textarea_field( $row['program'] ?? '' );
			$s['paused']  = ! empty( $row['paused'] );
			foreach ( [ 'capacity', 'door', 'guests', 'lockers', 'early', 'regular', 'box', 'locker_price', 'member_price', 'combo_price' ] as $key ) {
				$value     = $row[ $key ] ?? '';
				$s[ $key ] = $value === '' ? '' : self::number( $value, $s['name'] );
			}
			if ( $data['combo'] && ( count( $rows ) !== 2 || ! $s['combo_price'] ) ) {
				throw new \InvalidArgumentException( 'Voor een combiticket zijn precies twee avonden met elk een positief prijsdeel nodig.' );
			}
			if ( $s['capacity'] !== '' && (int) $s['door'] + (int) $s['guests'] > $s['capacity'] ) {
				throw new \InvalidArgumentException( esc_html( $s['name'] ) . ' heeft meer gereserveerde plaatsen dan capaciteit.' );
			}
			foreach ( [ 'opens', 'closes', 'ends' ] as $key ) {
				if ( $s[ $key ] && ! self::instant( '2027-01-01T' . $s[ $key ] ) ) {
					throw new \InvalidArgumentException( 'Controleer de tijden voor ' . esc_html( $s['name'] ) . '.' );
				}
			}
			$close = self::instant( $s['day'] . 'T' . $s['closes'] );
			if ( $s['day'] && ! self::instant( $s['day'] . 'T12:00' ) ) {
				throw new \InvalidArgumentException( 'Ongeldige datum voor ' . esc_html( $s['name'] ) . '.' );
			}
			if ( $publish && ( ! $s['opens'] || $close <= $start || ! $s['capacity'] || ! $s['regular'] || ( $early && ! $s['early'] ) || ( $s['lockers'] && ! $s['locker_price'] ) ) ) {
				throw new \InvalidArgumentException( esc_html( $s['name'] ) . ' is nog niet compleet. Controleer datum, tijden, capaciteit en prijzen.' );
			}
			$data['sessions'][] = $s;
		}
		return $data;
	}

	public static function save( int $id, array $input ) {
		return self::locked(
			static function () use ( $id, $input ) {
				$old = self::get( $id );
				if ( $id && ! $old ) {
					return self::error( 'Evenement niet gevonden.', 404 );
				}
				if ( $old && ( $input['revision'] ?? '' ) !== $old['revision'] ) {
					return self::error( 'Iemand heeft dit evenement gewijzigd. Vernieuw eerst de pagina.', 409 );
				}
				$title = sanitize_text_field( $input['title'] ?? '' );
				$slug  = $old['slug'] ?? sanitize_title( $input['slug'] ?? $title );
				if ( ! $title || ! preg_match( '/^[a-z0-9-]{1,100}$/D', $slug ) ) {
					return self::error( 'Vul een naam en een geldige korte URL in.' );
				}
				if ( ! $old && get_page_by_path( $slug, OBJECT, [ self::TYPE ] ) ) {
					return self::error( 'Deze verkooplink is al in gebruik.', 409 );
				}
				$publish = ( $input['published'] ?? false ) === true;
				try {
					$data = self::normalize( $input, $old, $publish );
				} catch ( \InvalidArgumentException $e ) {
					return self::error( $e->getMessage() );
				}
				$cancelled = $id ? get_post_meta( $id, '_ticket_cancelled', true ) : [];
				if ( $cancelled && array_diff( array_keys( $cancelled ), array_column( $data['sessions'], 'code' ) ) ) {
					return self::error( 'Bewaar afgelaste avonden voor de administratie.' );
				}
				$usage = TicketSales::usage( $id );
				foreach ( $usage as $code => $counts ) {
					$s = array_column( $data['sessions'], null, 'code' )[ $code ] ?? null;
					if ( ! $s || TicketSales::capacity( $s, $counts ) < $counts['entry'] || (int) $s['capacity'] < $counts['entry'] + ( $counts['door'] ?? 0 ) + (int) $s['guests'] || (int) $s['guests'] < ( $counts['guest'] ?? 0 ) || (int) $s['lockers'] < $counts['locker'] ) {
						return self::error( 'Er zijn al kaarten of kluisjes vastgelegd. Houd hiervoor voldoende plaatsen vrij.' );
					}
				}
				$post_id = wp_insert_post(
				wp_slash(
				[
					'ID'          => $id,
					'post_type'   => self::TYPE,
					'post_title'  => $title,
					'post_name'   => $slug,
					'post_status' => $old && $old['published'] && $publish ? 'publish' : 'draft',
					'post_author' => $id ? get_post_field( 'post_author', $id ) : get_current_user_id(),
				]
				),
				true
				);
				if ( is_wp_error( $post_id ) ) {
					return $post_id;
				}
				$result = Fields::update_many_for_post( $post_id, $data );
				if ( is_wp_error( $result ) ) {
					if ( ! $id ) {
						wp_delete_post( $post_id, true );
					}
					return $result;
				}
				if ( $publish && get_post_status( $post_id ) !== 'publish' ) {
					wp_publish_post( $post_id );
				}
				return self::get( $post_id );
			}
			);
	}
}
