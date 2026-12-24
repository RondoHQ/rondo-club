<?php
/** Remove contact data independently of the records kept by Finance. */
namespace Rondo\Tickets;

use Rondo\Fields\Fields;

final class TicketRetention {
	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'rondo_ticket_cleanup' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'rondo_ticket_cleanup' );
		}
	}

	public static function cleanup(): void {
		$events = get_posts(
			[
				'post_type'      => EventCatalog::TYPE,
				'post_status'    => [ 'publish','draft' ],
				'posts_per_page' => -1,
				'fields'         => 'ids',
			]
			);
		foreach ( $events as $event ) {
			self::cleanup_event( $event, time() );
		}
	}

	public static function cleanup_event( int $event_id, int $now ): void {
		$event = EventCatalog::get( $event_id );
		if ( ! $event ) {
			return;
		}
		$last = 0;
		foreach ( $event['sessions'] as $s ) {
			$end   = $s['ends'] ?: '23:59';
			$until = EventCatalog::instant( $s['day'] . 'T' . $end );
			if ( ! $until ) {
				$last = PHP_INT_MAX;
				break;
			}
			if ( $end <= $s['opens'] ) {
				$until += DAY_IN_SECONDS;
			}
			$last = max( $last, $until, EventCatalog::instant( (string) $s['scan_until'] ) );
		}
		foreach ( TicketSales::orders( $event_id ) as $post ) {
			$id = $post->ID;
			if ( Fields::get_for_post( $id, 'retention_hold' ) || TicketRefunds::pending( $id ) ) {
				continue;
			}
			$state = Fields::get_for_post( $id, 'state' );
			if ( $state === 'expired' && (int) Fields::get_for_post( $id, 'expires' ) <= $now - 7 * DAY_IN_SECONDS ) {
				wp_delete_post( $id, true );
			}
			if ( $state === 'paid' && $last && $last <= $now - 30 * DAY_IN_SECONDS ) {
				TicketReport::archive( $event_id, $id );
			}
			if ( $state !== 'paid' || ! $last || $last > $now - 90 * DAY_IN_SECONDS || ! TicketDelivery::token( $id ) ) {
				continue;
			}
			Fields::update_many_for_post(
				$id,
				[
					'buyer_user' => 0,
					'buyer'      => '',
					'email'      => '',
					'mail_state' => 'archived',
				]
				);
			delete_post_meta( $id, '_ticket_secret' );
			wp_update_post(
				[
					'ID'          => $id,
					'post_author' => 0,
				]
				);
		}
	}
}
