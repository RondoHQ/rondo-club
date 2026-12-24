<?php
/** Assigned stations share the same inventory and one-use records. */
namespace Rondo\Tickets;

use Rondo\Core\UserRoles;
use Rondo\Fields\Fields;

final class TicketFloor {
	public const METHODS = [ 'pin', 'cash', 'ideal' ];

	public static function cashier(): bool {
		return UserRoles::can_access_section( 'evenementenkassa' ) && ! UserRoles::is_entree();
	}

	public static function scanner(): bool {
		return current_user_can( 'toegangscontrole' ) || current_user_can( 'manage_options' );
	}

	public static function assigned( array $s, string $point ): bool {
		if ( ! in_array( $point, [ 'entry', 'locker', 'desk' ], true ) ) {
			return false;
		}
		if ( $point === 'desk' ? ! self::cashier() : ! self::scanner() ) {
			return false;
		}
		return ( current_user_can( 'manage_options' ) && ! UserRoles::is_entree() )
			|| in_array( get_current_user_id(), wp_parse_id_list( $s[ $point . '_staff' ] ), true );
	}

	public static function active( array $s ): bool {
		return empty( $s['cancelled'] ) && $s['scan_from'] && EventCatalog::instant( $s['scan_from'] ) <= time()
			&& EventCatalog::instant( $s['scan_until'] ) > time();
	}

	public static function stock( array $s, array $used ): array {
		return [
			'entry'  => max( 0, (int) $s['capacity'] - (int) $s['guests'] - ( $used['entry'] ?? 0 ) - ( $used['door'] ?? 0 ) ),
			'locker' => max( 0, (int) $s['lockers'] - ( $used['locker'] ?? 0 ) ),
			'guest'  => max( 0, (int) $s['guests'] - ( $used['guest'] ?? 0 ) ),
		];
	}

	public static function stations( bool $desk ): array {
		$rows = [];
		$ids  = get_posts(
			[
				'post_type'      => EventCatalog::TYPE,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
			]
			);
		foreach ( $ids as $id ) {
			$event = EventCatalog::get( $id );
			$usage = null;
			foreach ( $event['sessions'] as $s ) {
				foreach ( $desk ? [ 'desk' ] : [ 'entry', 'locker' ] as $point ) {
					if ( ! self::assigned( $s, $point ) || $s['cancelled'] || ! $s['scan_until'] || EventCatalog::instant( $s['scan_until'] ) <= time() || ( $point === 'locker' && ! $s['lockers'] ) ) {
						continue;
					}
					$row = [
						'event'   => $id,
						'title'   => $event['title'],
						'session' => $s['code'],
						'name'    => $s['name'],
						'point'   => $point,
						'active'  => self::active( $s ),
						'start'   => $s['scan_from'],
						'end'     => $s['scan_until'],
					];
					if ( $desk ) {
						$usage ??= TicketSales::usage( $id );
						$stock   = self::stock( $s, $usage[ $s['code'] ] ?? [] );
						$row    += [
							'methods'  => array_values( array_filter( self::METHODS, static fn( $key ) => $event[ $key ] ) ),
							'entry'    => $stock['entry'],
							'locker'   => $stock['locker'],
							'box'      => (int) $s['box'],
							'price'    => (int) $s['locker_price'],
							'limit'    => $event['limit'],
							'revision' => $event['revision'],
						];
					}
					$rows[] = $row;
				}
			}
		}
		return $rows;
	}

	public static function session( ?array $event, string $code ): ?array {
		return $event ? ( array_column( $event['sessions'], null, 'code' )[ $code ] ?? null ) : null;
	}

	/** Guest places never enter the online or box-office pool. */
	public static function issue( int $id, array $input, bool $guest = false, $links = null ) {
		$order = EventCatalog::locked(
			static function () use ( $id, $input, $guest ) {
				$event = EventCatalog::get( $id );
				$s     = self::session( $event, sanitize_text_field( $input['session'] ?? '' ) );
				if ( ! $s || ! $event['published'] || $s['cancelled'] || ( $guest ? ! EventCatalog::can_manage() : ! self::assigned( $s, 'desk' ) ) ) {
					return EventCatalog::error( 'Geen toegang tot deze avond.', 403 );
				}
				$method  = $guest ? 'free' : ( $input['method'] ?? '' );
				$entry   = $input['entry'] ?? 0;
				$locker  = $guest ? 0 : ( $input['locker'] ?? 0 );
				$email   = $input['email'] ?? '';
				$request = $input['request'] ?? '';
				if ( ! is_string( $request ) || ! wp_is_uuid( $request, 4 ) || ! is_string( $email ) || ( ( $email !== '' || $guest ) && ! is_email( $email ) ) ) {
					return EventCatalog::error( 'Controleer het e-mailadres en probeer opnieuw.' );
				}
				$key      = 'rondo_issue_' . get_current_user_id() . '_' . $id . '_' . $request;
				$existing = get_transient( $key );
				if ( $existing ) {
					return EventCatalog::error( 'Al verwerkt als bestelling #' . (int) $existing . '. Controleer deze bestelling.', 409 );
				}
				if ( ! $guest && ( ! self::active( $s ) || ! in_array( $method, self::METHODS, true ) || ! $event[ $method ] || ( $input['revision'] ?? '' ) !== $event['revision'] ) ) {
					return EventCatalog::error( 'Kassa gesloten of betaalmethode gewijzigd. Vernieuw de pagina.' );
				}
				if ( ! is_int( $entry ) || ! is_int( $locker ) || $entry < 0 || $locker < 0 || $entry + $locker < 1 || max( $entry, $locker ) > ( $guest ? 100 : $event['limit'] ) ) {
					return EventCatalog::error( 'Controleer het aantal.' );
				}
				$stock = self::stock( $s, TicketSales::usage( $id )[ $s['code'] ] ?? [] );
				if ( $entry > $stock[ $guest ? 'guest' : 'entry' ] || $locker > $stock['locker'] ) {
					return EventCatalog::error( 'Onvoldoende voorraad. Controleer de aantallen.', 409 );
				}
				$lines = [];
				$total = 0;
				foreach ( [
					'entry'  => $entry,
					'locker' => $locker,
				] as $kind => $quantity ) {
					if ( ! $quantity ) {
						continue;
					}
					$price = $guest ? 0 : (int) $s[ $kind === 'entry' ? 'box' : 'locker_price' ];
					if ( ! $guest && ! $price ) {
						return EventCatalog::error( 'Stel eerst de kassaprijs in.' );
					}
					$label   = ( $guest ? 'Vrijkaart ' : ( $kind === 'entry' ? 'Entree ' : 'Kluisje ' ) ) . $s['name'];
					$lines[] = compact( 'kind', 'quantity', 'price', 'label' ) + [ 'session' => $s['code'] ];
					$total  += $price * $quantity;
				}
				if ( ! $guest && $total !== ( $input['total'] ?? null ) ) {
					return EventCatalog::error( 'Bedrag gewijzigd. Controleer de prijs.' );
				}
				return TicketSales::create( $event, compact( 'lines', 'total' ), $guest ? 'Gast' : 'Kassaverkoop', $email, $key, $guest ? 'guest' : 'door', $method );
			}
		);
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( $guest ) {
			return [
				'id'   => $order,
				'sent' => TicketDelivery::send( $order ),
			];
		}
		if ( $input['method'] === 'ideal' ) {
			$link = TicketPayment::start( $order, $links );
			if ( is_wp_error( $link ) ) {
				return $link;
			}
		}
		return self::sale( $order );
	}

	/** Only the assigned cashier who started a sale may confirm or admit it. */
	public static function sale( int $id, string $action = 'status', int $amount = 0 ) {
		if ( ! $id || get_post_type( $id ) !== EventCatalog::ORDER ) {
			return EventCatalog::error( 'Onbekende bestelling.', 404 );
		}
		$data  = Fields::all_for_post( $id );
		$event = EventCatalog::get( (int) wp_get_post_parent_id( $id ) );
		$s     = self::session( $event, $data['lines'][0]['session'] ?? '' );
		if ( ! $s || ! self::active( $s ) || ! $event['published'] || ! self::assigned( $s, 'desk' ) || $data['channel'] !== 'door' || (int) $data['operator'] !== get_current_user_id() ) {
			return EventCatalog::error( 'Geen toegang tot deze kassaverkoop.', 403 );
		}
		if ( $action === 'admit' ) {
			return self::consume( $event['id'], $s['code'], 'entry', '', '', $id );
		}
		if ( $action === 'check' && $data['method'] === 'ideal' && $data['state'] === 'reserved' ) {
			if ( ! TicketPayment::check( $id ) ) {
				return EventCatalog::error( 'Betaling nog niet verifieerbaar. Laat niemand binnen.', 503 );
			}
		} elseif ( in_array( $action, [ 'confirm', 'abort' ], true ) ) {
			$result = TicketPayment::manual( $id, $amount, $action === 'abort' );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		$data   = Fields::all_for_post( $id );
		$result = [
			'id'      => $id,
			'method'  => $data['method'],
			'state'   => $data['state'],
			'total'   => $data['total'],
			'expires' => $data['expires'],
			'lines'   => $data['lines'],
		];
		if ( $data['state'] === 'paid' ) {
			$uses              = get_post_meta( $id, '_ticket_uses', true ) ?: [];
			$result['tickets'] = [];
			foreach ( TicketDelivery::tickets( $id ) as $n => $ticket ) {
				$result['tickets'][] = [
					'label'  => $ticket['label'],
					'number' => $ticket['number'],
					'used'   => isset( $uses[ $n ] ),
					'url'    => $ticket['url'],
					'entry'  => $ticket['kind'] === 'entry',
				];
			}
		} elseif ( $data['state'] === 'reserved' && $data['method'] === 'ideal' && time() < $data['expires'] && ! $s['cancelled'] ) {
			$result['pay'] = get_post_meta( $id, '_ticket_checkout', true );
		}
		return $result;
	}

	private static function ticket_label( int $order, int $number, string $point ): string {
		$kind = $point === 'locker' ? 'Kluisvoucher' : ( Fields::get_for_post( $order, 'channel' ) === 'guest' ? 'Vrijkaart' : 'Entree' );
		return $kind . ' · Nr. ' . $order . '-' . $number;
	}

	private static function previous( array $use, string $request, string $point, string $detail ): array {
		$when   = wp_date( 'H:i:s', $use['time'], new \DateTimeZone( 'Europe/Amsterdam' ) );
		$locker = $point === 'locker';
		$retry  = ! $use['direct'] && $use['request'] === $request && $use['user'] === get_current_user_id();
		return [
			'status'  => $retry ? 'recovered' : 'used',
			'detail'  => $detail,
			'message' => ( $retry ? 'Eerder goedgekeurd om ' : 'Al gebruikt om ' ) . $when . ( $locker ? '. Geen tweede sleutel.' : '. Geen tweede toegang.' ),
		];
	}

	/** Read a prior decision without resubmitting a ticket or creating a new use. */
	public static function recover( int $event_id, string $session, string $point, int $order, string $request ) {
		return EventCatalog::locked(
			static function () use ( $event_id, $session, $point, $order, $request ) {
				wp_cache_delete( $event_id, 'post_meta' );
				$event = EventCatalog::get( $event_id );
				$s     = self::session( $event, $session );
				if ( ! $s || ! $event['published'] || ! in_array( $point, [ 'entry', 'locker' ], true ) || ! self::assigned( $s, $point ) || ! self::active( $s ) ) {
					return EventCatalog::error( 'Geen toegang tot deze post.', 403 );
				}

				// Unknown requests, other operators and unrelated orders all get the same response.
				$missing = [
					'status'  => 'unknown',
					'message' => 'Geen registratie bevestigd',
					'detail'  => 'Geef geen toegang of sleutel. Scan dezelfde kaart opnieuw.',
				];
				if ( $order < 1 || get_post_type( $order ) !== EventCatalog::ORDER || (int) wp_get_post_parent_id( $order ) !== $event_id ) {
					return $missing;
				}
				wp_cache_delete( $order, 'post_meta' );
				$uses = get_post_meta( $order, '_ticket_uses', true ) ?: [];
				foreach ( TicketSales::items( $order ) as $number => $line ) {
					$use = $uses[ $number ] ?? null;
					if ( ! $use || $use['direct'] || $use['user'] !== get_current_user_id() || $use['request'] !== $request || $line['session'] !== $session || $line['kind'] !== $point ) {
						continue;
					}
					return self::previous( $use, $request, $point, self::ticket_label( $order, $number, $point ) );
				}
				return $missing;
			}
		);
	}

	public static function consume( int $event_id, string $session, string $point, string $code, string $request, int $direct = 0 ) {
		return EventCatalog::locked(
			static function () use ( $event_id, $session, $point, $code, $request, $direct ) {
				wp_cache_delete( $event_id, 'post_meta' );
				$event = EventCatalog::get( $event_id );
				$s     = self::session( $event, $session );
				if ( ! $s || ! in_array( $point, [ 'entry', 'locker' ], true ) || ! self::assigned( $s, $direct ? 'desk' : $point ) ) {
					return EventCatalog::error( 'Geen toegang tot deze post.', 403 );
				}
				if ( ! $event['published'] || ! self::active( $s ) ) {
					return self::invalid( $s['cancelled'] ? 'Avond afgelast' : 'Controlepunt gesloten' );
				}
				if ( ! $direct && ( ! wp_is_uuid( $request, 4 ) || ! preg_match( '/^rondo-ticket:([1-9][0-9]*):([1-9][0-9]*):([0-9a-f]{64})$/D', $code, $m ) ) ) {
					return self::invalid( 'Geen geldige evenementcode' );
				}
				$id = $direct ?: (int) $m[1];
				wp_cache_delete( $id, 'post_meta' );
				if ( get_post_type( $id ) !== EventCatalog::ORDER || ( ! $direct && ! hash_equals( TicketDelivery::token( $id, (int) $m[2] ), $m[3] ) ) ) {
					return self::invalid( 'Onbekende code' );
				}
				if ( get_post_meta( $id, '_ticket_counts', true ) || (int) wp_get_post_parent_id( $id ) !== $event_id || Fields::get_for_post( $id, 'state' ) !== 'paid' ) {
					return self::invalid( 'Verkeerd evenement of niet betaald' );
				}
				if ( $direct && ( $point !== 'entry' || Fields::get_for_post( $id, 'channel' ) !== 'door' || (int) Fields::get_for_post( $id, 'operator' ) !== get_current_user_id() ) ) {
					return self::invalid( 'Geen geldige kassaverkoop' );
				}
				$uses  = get_post_meta( $id, '_ticket_uses', true ) ?: [];
				$void  = TicketRefunds::voided( $id );
				$used  = null;
				$count = 0;
				foreach ( TicketSales::items( $id ) as $n => $line ) {
					if ( ! $direct && $n !== (int) $m[2] ) {
						continue;
					}
					if ( $line['session'] !== $session ) {
						return self::invalid( 'Verkeerde avond' );
					}
					if ( $line['kind'] !== $point || isset( $void[ $n ] ) ) {
						if ( $direct ) {
							continue;
						}
						return self::invalid( isset( $void[ $n ] ) ? 'Ingetrokken' : 'Verkeerd controlepunt' );
					}
					if ( isset( $uses[ $n ] ) ) {
						$used = $uses[ $n ];
						continue;
					}
					$uses[ $n ] = [
						'time'    => time(),
						'user'    => get_current_user_id(),
						'request' => $request,
						'direct'  => (bool) $direct,
					];
					++$count;
				}
				$detail = $direct ? '' : self::ticket_label( $id, (int) $m[2], $point );
				if ( ! $count && $used ) {
					return self::previous( $used, $request, $point, $detail );
				}
				if ( ! $count ) {
					return self::invalid( 'Geen geldige kaart' );
				}
				if ( ! update_post_meta( $id, '_ticket_uses', $uses ) ) {
					return EventCatalog::error( 'Registratie niet bevestigd.', 503 );
				}
				return [
					'status'  => 'valid',
					'detail'  => $detail,
					'message' => $point === 'locker' ? 'Geef één sleutel uit' : 'Laat ' . $count . ( $count === 1 ? ' bezoeker' : ' bezoekers' ) . ' binnen',
				];
			}
		);
	}

	private static function invalid( string $message ): array {
		return [
			'status'  => 'invalid',
			'message' => $message,
		];
	}
}
