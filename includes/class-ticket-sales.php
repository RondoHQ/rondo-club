<?php
/** The shop and checkout use one price and inventory calculation. */
namespace Rondo\Tickets;

use Rondo\Fields\Fields;
use Rondo\Passes\MembershipPassService;
use Rondo\Core\UserRoles;

final class TicketSales {
	public static function capacity( array $s, array $used = [] ): int {
		return max( 0, (int) $s['capacity'] - max( (int) $s['door'], $used['door'] ?? 0 ) - (int) $s['guests'] );
	}

	public static function orders( int $event ): array {
		if ( ! $event ) {
			return [];
		}
		return get_posts(
			[
				'post_type'      => EventCatalog::ORDER,
				'post_parent'    => $event,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			]
			);
	}

	/**
	 * Share totals over all orders between shop views, tills and scanner polls.
	 *
	 * Every post or metadata change gives WordPress a new version, so a sale, scan
	 * or refund is always counted on the next read. EventCatalog::locked() refreshes
	 * that version before stock is checked.
	 */
	public static function totals( string $key, callable $calculate ): array {
		$version = wp_cache_get_last_changed( 'posts' );
		$totals  = wp_cache_get_salted( $key, 'rondo_ticket_totals', $version );
		if ( ! is_array( $totals ) ) {
			$totals = $calculate();
			wp_cache_set_salted( $key, $totals, 'rondo_ticket_totals', $version, HOUR_IN_SECONDS );
		}
		return $totals;
	}

	/** Expired links with a pending bank payment still occupy their places. */
	public static function usage( int $event ): array {
		return self::totals( 'usage:' . $event, static fn(): array => self::count_usage( $event ) );
	}

	private static function count_usage( int $event ): array {
		$usage = [];
		foreach ( self::orders( $event ) as $post ) {
			$state = Fields::get_for_post( $post->ID, 'state' );
			if ( in_array( $state, [ 'expired','review' ], true ) ) {
				continue;
			}
			$channel = Fields::get_for_post( $post->ID, 'channel' ) ?: 'online';
			$void    = TicketRefunds::voided( $post->ID );
			foreach ( self::items( $post->ID ) as $number => $line ) {
				if ( isset( $void[ $number ] ) ) {
					continue;
				}
				$key                    = $line['session'];
				$usage[ $key ]        ??= [
					'entry'  => 0,
					'locker' => 0,
				];
				$kind                   = $line['kind'] === 'locker' || $channel === 'online' ? $line['kind'] : $channel;
				$usage[ $key ][ $kind ] = ( $usage[ $key ][ $kind ] ?? 0 ) + 1;
			}
		}
		return $usage;
	}

	public static function member(): bool {
		$user = get_current_user_id();
		if ( ! $user || UserRoles::is_entree() ) {
			return false;
		}
		$id = (int) get_user_meta( $user, 'rondo_linked_person_id', true );
		return $id > 0 && get_post_type( $id ) === 'person' && get_post_status( $id ) === 'publish'
			&& MembershipPassService::get_person_standard_member_tier( $id ) !== '';
	}

	public static function discount( array $event, $code, int $now ) {
		if ( ! empty( $event['members_only'] ) && ! self::member() ) {
			return EventCatalog::error( 'Deze verkoop is alleen voor actieve leden.', 403 );
		}
		if ( $code === '' ) {
			return [
				'coupon'  => '',
				'percent' => 0,
			];
		}
		$code = is_string( $code ) ? strtoupper( trim( $code ) ) : '';
		foreach ( $event['coupons'] ?? [] as $rule ) {
			if ( $rule['code'] !== $code || $now < EventCatalog::instant( $rule['start'] ) || $now >= EventCatalog::instant( $rule['end'] ) + 60 ) {
				continue;
			}
			$remaining = $rule['uses'];
			foreach ( self::orders( $event['id'] ) as $post ) {
				if ( Fields::get_for_post( $post->ID, 'coupon' ) !== $code ) {
					continue;
				}
				if ( in_array( Fields::get_for_post( $post->ID, 'state' ), [ 'reserved', 'paid' ], true ) ) {
					--$remaining;
					if ( $remaining <= 0 ) {
						break;
					}
				}
			}
			if ( $remaining > 0 ) {
				return [
					'coupon'  => $code,
					'percent' => $rule['percent'],
				];
			}
		}
		return EventCatalog::error( 'Deze kortingscode is ongeldig of niet meer beschikbaar.', 409 );
	}

	public static function offers( array $event, int $now ): array {
		$usage    = self::usage( $event['id'] );
		$start    = EventCatalog::instant( $event['sales_start'] );
		$deadline = EventCatalog::instant( $event['early_until'] );
		$early    = $deadline && $now < $deadline + 60;
		$offers   = [];
		$member   = self::member();
		foreach ( $event['sessions'] as $s ) {
			$key     = $s['code'];
			$left    = max( 0, self::capacity( $s, $usage[ $key ] ?? [] ) - ( $usage[ $key ]['entry'] ?? 0 ) );
			$lockers = max( 0, (int) $s['lockers'] - ( $usage[ $key ]['locker'] ?? 0 ) );
			$close   = EventCatalog::instant( $s['day'] . 'T' . $s['closes'] );
			$status  = match ( true ) {
				! empty( $s['cancelled'] ) => 'Afgelast',
				! $start || ! $close => 'Datum nog niet bekend',
				(bool) $s['paused'] => 'Verkoop gepauzeerd',
				$now < $start => 'Verkoop nog niet gestart',
				$now >= $close => 'Verkoop gesloten',
				! $left => 'Uitverkocht',
				default => '',
			};
			$price          = (int) ( $early ? $s['early'] : $s['regular'] );
			$special        = $member && ! empty( $s['member_price'] ) && $s['member_price'] < $price;
			$offers[ $key ] = [
				'member'            => $special,
				'combo'             => ! empty( $event['combo'] ) ? (int) $s['combo_price'] : 0,
				'status'            => $status,
				'name'              => $s['name'],
				'day'               => $s['day'],
				'program'           => $s['program'],
				'opens'             => $s['opens'],
				'ends'              => $s['ends'],
				'entry'             => $special ? $s['member_price'] : $price,
				'early'             => $early,
				'box'               => (int) $s['box'],
				'locker'            => (int) $s['locker_price'],
				'has_lockers'       => (int) $s['lockers'] > 0,
				'available'         => $left,
				'available_lockers' => $lockers,
				'max'               => $status ? 0 : min( $event['limit'], $left ),
			];
		}
		return $offers;
	}

	/** Only accept integer item counts. Compute every line again under the inventory lock. */
	public static function quote( array $event, array $items, int $now, $combo = 0, $coupon = '' ) {
		$discount = self::discount( $event, $coupon, $now );
		if ( is_wp_error( $discount ) ) {
			return $discount;
		}
		$offers = self::offers( $event, $now );
		if ( ! is_int( $combo ) || $combo < 0 || $combo > $event['limit'] || ( $combo && ( empty( $event['combo'] ) || count( $offers ) !== 2 ) ) ) {
			return EventCatalog::error( 'Controleer het aantal combitickets.' );
		}
		if ( $combo ) {
			$items += array_fill_keys( array_keys( $offers ), [] );
		}
		$total = 0;
		$lines = [];
		foreach ( $items as $code => $counts ) {
			$offer = $offers[ $code ] ?? null;
			if ( ! $offer || ! is_array( $counts ) || array_diff( array_keys( $counts ), [ 'entry','locker' ] ) ) {
				return EventCatalog::error( 'Onbekende kaartsoort.' );
			}
			foreach ( [ 'combo', 'entry', 'locker' ] as $kind ) {
				$n = $kind === 'combo' ? $combo : ( $counts[ $kind ] ?? 0 );
				if ( ! is_int( $n ) || $n < 0 || $n > $event['limit'] ) {
					return EventCatalog::error( 'Controleer het aantal kaarten per avond.' );
				}
				if ( ! $n ) {
					continue;
				}
				if ( $n + ( $kind === 'entry' ? $combo : 0 ) > $offer['max'] || $offer[ $kind ] < 1 ) {
					return EventCatalog::error( 'Onvoldoende kaarten of verkoop gesloten voor ' . $offer['name'] . '.', 409 );
				}
				if ( $kind === 'locker' && $n > min( ( $counts['entry'] ?? 0 ) + $combo, $offer['available_lockers'] ) ) {
					return EventCatalog::error( 'Kies minder kluisjes voor ' . $offer['name'] . '. Je kunt ook zonder kluisje bestellen.', 409 );
				}
				$price = $offer[ $kind ];
				if ( $kind !== 'locker' ) {
					$price = max( 1, intdiv( $price * ( 100 - $discount['percent'] ) + 50, 100 ) );
				}
				$labels  = [
					'combo'  => 'Combi · ',
					'entry'  => 'Entree ',
					'locker' => 'Kluisje ',
				];
				$lines[] = [
					'session'  => $code,
					'kind'     => $kind === 'combo' ? 'entry' : $kind,
					'quantity' => $n,
					'price'    => $price,
					'label'    => $labels[ $kind ] . $offer['name'],
				];
				$total  += $n * $price;
			}
		}
		return $total ? [
			'lines'  => $lines,
			'coupon' => $discount['coupon'],
			'total'  => $total,
		] : EventCatalog::error( 'Kies minstens één entreekaart.' );
	}

	public static function reserve( int $id, array $input ) {
		return EventCatalog::locked(
			static function () use ( $id, $input ) {
				$event = EventCatalog::get( $id );
				if ( ! $event || ! $event['published'] ) {
					return EventCatalog::error( 'Verkoop niet beschikbaar.', 404 );
				}
				$email = $input['email'] ?? '';
				$buyer = sanitize_text_field( $input['buyer'] ?? '' );
				if ( ! $buyer || strlen( $buyer ) > 480 || ! is_string( $email ) || strlen( $email ) > 254 || ! is_email( $email ) || ! is_array( $input['items'] ?? null ) ) {
					return EventCatalog::error( 'Controleer je naam, e-mailadres en bestelling.' );
				}
				$now   = time();
				$quote = self::quote( $event, $input['items'], $now, $input['combo'] ?? 0, $input['coupon'] ?? '' );
				if ( is_wp_error( $quote ) ) {
					return $quote;
				}
				if ( $quote['total'] !== ( $input['total'] ?? null ) || $event['revision'] !== ( $input['revision'] ?? null ) ) {
					return EventCatalog::error( 'De verkoop is gewijzigd. Vernieuw de pagina en controleer de prijzen.', 409 );
				}
				$token = $input['request'] ?? '';
				if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
					return EventCatalog::error( 'Vernieuw de pagina.' );
				}
				$key = 'rondo_ticket_submit_' . $token;
				if ( get_transient( $key ) ) {
					return EventCatalog::error( 'Deze bestelling wordt al verwerkt.', 409 );
				}
				return self::create( $event, $quote, $buyer, $email, $key );
			}
			);
	}

	/** The immutable line order defines the ordinal used on every copy of a ticket. */
	public static function items( int $order ): iterable {
		$number = 0;
		foreach ( Fields::get_for_post( $order, 'lines' ) as $line ) {
			for ( $i = 0; $i < $line['quantity']; ++$i ) {
				yield ++$number => $line;
			}
		}
	}

	/** Call only under the inventory lock, after checking stock and prices. */
	public static function create( array $event, array $quote, string $buyer, string $email, string $key, string $channel = 'online', string $method = 'mollie' ) {
		$order = wp_insert_post(
		[
			'post_type'   => EventCatalog::ORDER,
			'post_status' => 'draft',
			'post_parent' => $event['id'],
			'post_title'  => 'Kaarten ' . $event['title'],
			'post_author' => get_current_user_id(),
			'meta_input'  => [ '_ticket_secret' => bin2hex( random_bytes( 32 ) ) ],
		],
		true
		);
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$expires = time() + 60 * $event['minutes'];
		$result  = Fields::update_many_for_post(
		$order,
		$quote + [
			'channel'    => $channel,
			'method'     => $method,
			'operator'   => $channel === 'online' ? 0 : get_current_user_id(),
			'buyer_user' => $channel === 'online' ? get_current_user_id() : 0,
			'buyer'      => $buyer,
			'email'      => $email,
			'account'    => $event['account'],
			'expires'    => $expires,
			'state'      => $channel === 'guest' ? 'paid' : 'reserved',
			'mail_state' => $email ? 'pending' : 'none',
		]
		);
		if ( is_wp_error( $result ) ) {
			wp_delete_post( $order, true );
			return $result;
		}
		wp_publish_post( $order );
		set_transient( $key, $order, DAY_IN_SECONDS );
		if ( $channel === 'guest' ) {
			update_post_meta( $order, '_ticket_paid_at', gmdate( DATE_ATOM ) );
		}
		wp_schedule_single_event( time() + 90, 'rondo_ticket_reconcile', [ $order ] );
		wp_schedule_single_event( $expires + 5, 'rondo_check_ticket_order', [ $order ] );
		return $order;
	}
}
