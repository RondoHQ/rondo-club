<?php
/** The shop and checkout use one price and inventory calculation. */
namespace Rondo\Tickets;

use Rondo\Fields\Fields;

final class TicketSales {
	public static function capacity( array $s ): int {
		return max( 0, (int) $s['capacity'] - (int) $s['door'] - (int) $s['guests'] );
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

	/** Expired links with a pending bank payment still occupy their places. */
	public static function usage( int $event ): array {
		$usage = [];
		foreach ( self::orders( $event ) as $post ) {
			$state = Fields::get_for_post( $post->ID, 'state' );
			if ( in_array( $state, [ 'expired','review' ], true ) ) {
				continue;
			}
			foreach ( Fields::get_for_post( $post->ID, 'lines' ) as $line ) {
				$key                             = $line['session'];
				$usage[ $key ]                 ??= [
					'entry'  => 0,
					'locker' => 0,
				];
				$usage[ $key ][ $line['kind'] ] += $line['quantity'];
			}
		}
		return $usage;
	}

	public static function offers( array $event, int $now ): array {
		$usage    = self::usage( $event['id'] );
		$start    = EventCatalog::instant( $event['sales_start'] );
		$deadline = EventCatalog::instant( $event['early_until'] );
		$early    = $deadline && $now < $deadline + 60;
		$offers   = [];
		foreach ( $event['sessions'] as $s ) {
			$key     = $s['code'];
			$left    = max( 0, self::capacity( $s ) - ( $usage[ $key ]['entry'] ?? 0 ) );
			$lockers = max( 0, (int) $s['lockers'] - ( $usage[ $key ]['locker'] ?? 0 ) );
			$close   = EventCatalog::instant( $s['day'] . 'T' . $s['closes'] );
			$status  = match ( true ) {
				! $start || ! $close => 'Datum nog niet bekend',
				(bool) $s['paused'] => 'Verkoop gepauzeerd',
				$now < $start => 'Verkoop nog niet gestart',
				$now >= $close => 'Verkoop gesloten',
				! $left => 'Uitverkocht',
				default => '',
			};
			$offers[ $key ] = [
				'status'            => $status,
				'name'              => $s['name'],
				'day'               => $s['day'],
				'program'           => $s['program'],
				'opens'             => $s['opens'],
				'ends'              => $s['ends'],
				'entry'             => (int) ( $early ? $s['early'] : $s['regular'] ),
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
	public static function quote( array $event, array $items, int $now ) {
		$offers = self::offers( $event, $now );
		$total  = 0;
		$lines  = [];
		foreach ( $items as $code => $counts ) {
			$offer = $offers[ $code ] ?? null;
			if ( ! $offer || ! is_array( $counts ) || array_diff( array_keys( $counts ), [ 'entry','locker' ] ) ) {
				return EventCatalog::error( 'Onbekende kaartsoort.' );
			}
			foreach ( [ 'entry', 'locker' ] as $kind ) {
				$n = $counts[ $kind ] ?? 0;
				if ( ! is_int( $n ) || $n < 0 || $n > $event['limit'] ) {
					return EventCatalog::error( 'Controleer het aantal kaarten per avond.' );
				}
				if ( ! $n ) {
					continue;
				}
				if ( $n > $offer['max'] || $offer[ $kind ] < 1 ) {
					return EventCatalog::error( 'Onvoldoende kaarten of verkoop gesloten voor ' . $offer['name'] . '.', 409 );
				}
				if ( $kind === 'locker' && $n > min( $counts['entry'] ?? 0, $offer['available_lockers'] ) ) {
					return EventCatalog::error( 'Kies minder kluisjes voor ' . $offer['name'] . '. Je kunt ook zonder kluisje bestellen.', 409 );
				}
				$lines[] = [
					'session'  => $code,
					'kind'     => $kind,
					'quantity' => $n,
					'price'    => $offer[ $kind ],
					'label'    => ( $kind === 'locker' ? 'Kluisje ' : 'Entree ' ) . $offer['name'],
				];
				$total  += $n * $offer[ $kind ];
			}
		}
		return $total ? [
			'lines' => $lines,
			'total' => $total,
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
				$quote = self::quote( $event, $input['items'], $now );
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
				$order = wp_insert_post(
				[
					'post_type'   => EventCatalog::ORDER,
					'post_status' => 'draft',
					'post_parent' => $id,
					'post_title'  => 'Kaarten ' . $event['title'],
					'post_author' => get_current_user_id(),
					'meta_input'  => [ '_ticket_secret' => bin2hex( random_bytes( 32 ) ) ],
				],
				true
				);
				if ( is_wp_error( $order ) ) {
					return $order;
				}
				$expires = $now + 60 * $event['minutes'];
				$result  = Fields::update_many_for_post(
				$order,
				$quote + [
					'buyer'      => $buyer,
					'email'      => $email,
					'account'    => $event['account'],
					'expires'    => $expires,
					'state'      => 'reserved',
					'mail_state' => 'pending',
				]
				);
				if ( is_wp_error( $result ) ) {
					wp_delete_post( $order, true );
					return $result;
				}
				wp_publish_post( $order );
				set_transient( $key, $order, DAY_IN_SECONDS );
				wp_schedule_single_event( $now + 90, 'rondo_ticket_reconcile', [ $order ] );
				wp_schedule_single_event( $expires + 5, 'rondo_check_ticket_order', [ $order ] );
				return $order;
			}
			);
	}
}
