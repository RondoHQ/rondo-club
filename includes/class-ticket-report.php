<?php
/** Aggregate from the exact ordinals used by the scanner and refunds. */
namespace Rondo\Tickets;

use Rondo\Fields\Fields;

final class TicketReport {
	/** Live posts do not need the cashier ledger, revenue or inventory reservations. */
	public static function station_counts( int $event, string $session, string $point ): array {
		return TicketSales::totals( "station:$event:$session:$point", static fn(): array => self::count_station( $event, $session, $point ) );
	}

	private static function count_station( int $event, string $session, string $point ): array {
		$archive = get_post_meta( $event, '_ticket_archive', true ) ?: [];
		$used    = $archive[ $session ][ $point ] ?? 0;
		$sold    = 0;
		foreach ( TicketSales::orders( $event ) as $post ) {
			$uses = get_post_meta( $post->ID, '_ticket_uses', true ) ?: [];
			if ( ( $point === 'entry' && ! $uses ) || Fields::get_for_post( $post->ID, 'state' ) !== 'paid' ) {
				continue;
			}
			$void = $point === 'locker' ? TicketRefunds::voided( $post->ID ) : [];
			foreach ( TicketSales::items( $post->ID ) as $n => $item ) {
				if ( $item['session'] !== $session || $item['kind'] !== $point ) {
					continue;
				}
				if ( isset( $uses[ $n ] ) ) {
					++$used;
				}
				if ( ! isset( $void[ $n ] ) ) {
					++$sold;
				}
			}
		}
		return $point === 'entry' ? [ 'admitted' => $used ] : [
			'locker'  => $sold,
			'issued'  => $used,
			'waiting' => max( 0, $sold - $used ),
		];
	}

	public static function summary( array $event ): array {
		$rows    = [];
		$usage   = TicketSales::usage( $event['id'] );
		$archive = get_post_meta( $event['id'], '_ticket_archive', true ) ?: [];
		foreach ( $event['sessions'] as $s ) {
			$code          = $s['code'];
			$used          = $usage[ $code ] ?? [];
			$rows[ $code ] = [
				'stock'       => TicketFloor::stock( $s, $used ),
				'online_left' => max( 0, TicketSales::capacity( $s, $used ) - ( $used['entry'] ?? 0 ) ),
				'online'      => 0,
				'door'        => 0,
				'guest'       => 0,
				'locker'      => 0,
				'waiting'     => 0,
				'admitted'    => $archive[ $code ]['entry'] ?? 0,
				'issued'      => $archive[ $code ]['locker'] ?? 0,
				'guest_used'  => $archive[ $code ]['guest'] ?? 0,
				'gross'       => 0,
				'refunded'    => 0,
				'outstanding' => 0,
				'cashiers'    => [],
				'desk_gross'  => 0,
				'sales'       => 0,
				'cancelled'   => $s['cancelled'],
			];
		}
		foreach ( TicketSales::orders( $event['id'] ) as $post ) {
			$id = $post->ID;
			if ( Fields::get_for_post( $id, 'state' ) !== 'paid' ) {
				continue;
			}
			$channel = Fields::get_for_post( $id, 'channel' ) ?: 'online';
			$uses    = get_post_meta( $id, '_ticket_uses', true ) ?: [];
			$records = TicketRefunds::all( $id );
			$void    = TicketRefunds::voided( $id );
			$first   = true;
			foreach ( TicketSales::items( $id ) as $n => $line ) {
				if ( ! isset( $rows[ $line['session'] ] ) ) {
					continue;
				}
				$r           = &$rows[ $line['session'] ];
				$entry       = $line['kind'] === 'entry';
				$r['gross'] += $line['price'];
				if ( $channel === 'door' && $first ) {
					$first                   = false;
					$user                    = (int) Fields::get_for_post( $id, 'operator' );
					$method                  = Fields::get_for_post( $id, 'method' );
					$key                     = $user . '-' . $method;
					$r['cashiers'][ $key ] ??= [
						'operator' => get_userdata( $user )->display_name ?? '#' . $user,
						'method'   => $method,
						'sales'    => 0,
						'amount'   => 0,
					];
					$total                   = Fields::get_for_post( $id, 'total' );
					++$r['cashiers'][ $key ]['sales'];
					$r['cashiers'][ $key ]['amount'] += $total;
					$r['desk_gross']                 += $total;
					++$r['sales'];
				}
				if ( isset( $uses[ $n ] ) ) {
					++$r[ $entry ? 'admitted' : 'issued' ];
					if ( $channel === 'guest' ) {
						++$r['guest_used'];
					}
				}
				if ( isset( $void[ $n ] ) ) {
					$r[ $records[ $void[ $n ] ]['state'] === 'confirmed' ? 'refunded' : 'outstanding' ] += $line['price'];
					continue;
				}
				++$r[ $entry ? $channel : 'locker' ];
			}
		}
		unset( $r );
		foreach ( $rows as &$row ) {
			$row['waiting'] = $row['cancelled'] ? 0 : max( 0, $row['locker'] - $row['issued'] );
		}
		return $rows;
	}

	public static function archive( int $event, int $id ): void {
		$uses = get_post_meta( $id, '_ticket_uses', true );
		if ( ! $uses ) {
			return;
		}
		$archive = get_post_meta( $event, '_ticket_archive', true ) ?: [];
		foreach ( TicketSales::items( $id ) as $n => $line ) {
			if ( isset( $uses[ $n ] ) ) {
				$code                      = $line['session'];
				$kind                      = $line['kind'];
				$archive[ $code ][ $kind ] = 1 + ( $archive[ $code ][ $kind ] ?? 0 );
				if ( Fields::get_for_post( $id, 'channel' ) === 'guest' ) {
					$archive[ $code ]['guest'] = 1 + ( $archive[ $code ]['guest'] ?? 0 );
				}
			}
		}
		if ( update_post_meta( $event, '_ticket_archive', $archive ) ) {
			update_post_meta( $id, '_ticket_counts', 1 );
			delete_post_meta( $id, '_ticket_uses' );
		}
	}
}
