<?php
/** Each reversal owns immutable order positions, even if the transfer fails. */
namespace Rondo\Tickets;

use Rondo\Core\UserRoles;
use Rondo\Fields\Fields;

final class TicketRefunds {
	public static function finance(): bool {
		return UserRoles::can_manage_finances() && ! UserRoles::is_entree();
	}

	public static function all( int $order ): array {
		return get_post_meta( $order, '_ticket_reversals', true ) ?: [];
	}

	public static function voided( int $order ): array {
		$void = [];
		foreach ( self::all( $order ) as $key => $record ) {
			foreach ( $record['numbers'] as $number ) {
				$void[ $number ] = $key;
			}
		}
		return $void;
	}

	public static function pending( int $order ): bool {
		foreach ( self::all( $order ) as $record ) {
			if ( $record['state'] !== 'confirmed' ) {
				return true;
			}
		}
		return false;
	}

	private static function store( int $order, array $records ): bool {
		$result = update_post_meta( $order, '_ticket_reversals', wp_slash( $records ) );
		if ( $result ) {
			$invoice = (int) Fields::get_for_post( $order, 'invoice_id' );
			if ( $invoice ) {
				update_post_meta( $invoice, '_ticket_reversals', wp_slash( $records ) );
			}
		}
		return (bool) $result;
	}

	/** Caller holds the inventory lock. Keep each batch together per order and evening. */
	private static function record( int $order, array $numbers, int $amount, string $reason, int $user ) {
		$key             = wp_generate_uuid4();
		$records         = self::all( $order );
		$manual          = in_array( Fields::get_for_post( $order, 'method' ), [ 'pin', 'cash' ], true );
		$records[ $key ] = compact( 'numbers', 'amount', 'reason', 'user', 'manual' ) + [
			'at'        => time(),
			'state'     => $amount ? 'requested' : 'confirmed',
			'submitted' => false,
		];
		if ( ! self::store( $order, $records ) ) {
			return EventCatalog::error( 'Intrekking niet opgeslagen.', 503 );
		}
		wp_schedule_single_event( time() + 1, 'rondo_ticket_refund', [ $order, $key ] );
		return [
			'key'    => $key,
			'amount' => $amount,
		];
	}

	public static function cancel_items( int $order, array $numbers, int $amount, string $reason ) {
		return EventCatalog::locked(
			static function () use ( $order, $numbers, $amount, $reason ) {
				wp_cache_delete( $order, 'post_meta' );
				if ( ! $order || get_post_type( $order ) !== EventCatalog::ORDER || Fields::get_for_post( $order, 'state' ) !== 'paid' ) {
					return EventCatalog::error( 'Geen betaalde bestelling.' );
				}
				$guest = Fields::get_for_post( $order, 'channel' ) === 'guest';
				if ( $guest ? ! EventCatalog::can_manage() : ! self::finance() ) {
					return EventCatalog::error( 'Geen bevoegdheid om deze kaarten in te trekken.', 403 );
				}
				$uses    = get_post_meta( $order, '_ticket_uses', true ) ?: [];
				$void    = self::voided( $order );
				$sum     = 0;
				$matched = [];
				$event   = EventCatalog::get( (int) wp_get_post_parent_id( $order ) );
				if ( ! $event || ! TicketDelivery::token( $order ) || get_post_meta( $order, '_ticket_counts', true ) ) {
					return EventCatalog::error( 'Geen actuele gebruiksgegevens.' );
				}
				foreach ( TicketSales::items( $order ) as $n => $line ) {
					if ( ! in_array( $n, $numbers, true ) ) {
						continue;
					}
					if ( isset( $uses[ $n ] ) || isset( $void[ $n ] ) || ! empty( TicketFloor::session( $event, $line['session'] )['cancelled'] ) ) {
						return EventCatalog::error( 'Al gebruikt of ingetrokken. Vernieuw het overzicht.', 409 );
					}
					$sum      += $line['price'];
					$matched[] = $n;
				}
				if ( ! $matched || count( $matched ) !== count( $numbers ) || $sum !== $amount || ! trim( $reason ) ) {
					return EventCatalog::error( 'Controleer de kaarten, het bedrag en de reden.' );
				}
				return self::record( $order, $matched, $sum, $reason, get_current_user_id() );
			}
		);
	}

	/** Persist the closure before touching orders. A retry or late payment fills only missing positions. */
	public static function cancel_session( int $id, string $code, string $reason ) {
		if ( ! self::finance() || ! trim( $reason ) ) {
			return EventCatalog::error( 'Financiële schrijfbevoegdheid en reden vereist.', 403 );
		}
		return EventCatalog::locked(
			static function () use ( $id, $code, $reason ) {
				wp_cache_delete( $id, 'post_meta' );
				$event = EventCatalog::get( $id );
				if ( ! TicketFloor::session( $event, $code ) ) {
					return EventCatalog::error( 'Onbekende avond.' );
				}
				$closed = get_post_meta( $id, '_ticket_cancelled', true ) ?: [];
				if ( ! isset( $closed[ $code ] ) ) {
					$closed[ $code ] = [
						'user'   => get_current_user_id(),
						'at'     => time(),
						'reason' => $reason,
					];
					if ( ! update_post_meta( $id, '_ticket_cancelled', wp_slash( $closed ) ) ) {
						return EventCatalog::error( 'Afgelasting niet opgeslagen.', 503 );
					}
				}
				$total = 0;
				foreach ( TicketSales::orders( $id ) as $post ) {
					if ( Fields::get_for_post( $post->ID, 'state' ) === 'paid' ) {
						$record = self::apply_closure( $post->ID, $code, $closed[ $code ] );
						if ( is_wp_error( $record ) ) {
							return $record;
						}
						$total += $record['amount'] ?? 0;
					}
				}
				return [ 'amount' => $total ];
			}
		);
	}

	public static function late( int $order ): void {
		$event = (int) wp_get_post_parent_id( $order );
		wp_cache_delete( $event, 'post_meta' );
		foreach ( get_post_meta( $event, '_ticket_cancelled', true ) ?: [] as $code => $closure ) {
			self::apply_closure( $order, (string) $code, $closure );
		}
	}

	private static function apply_closure( int $order, string $code, array $closure ) {
		$void    = self::voided( $order );
		$numbers = [];
		$amount  = 0;
		foreach ( TicketSales::items( $order ) as $n => $line ) {
			if ( $line['session'] === $code && ! isset( $void[ $n ] ) ) {
				$numbers[] = $n;
				$amount   += $line['price'];
			}
		}
		return $numbers ? self::record( $order, $numbers, $amount, $closure['reason'], $closure['user'] ) : [];
	}

	/** Never submit a second transfer after a lost response. Reconcile by reference instead. */
	public static function process( int $order, string $key, $client = null, bool $manual = false ) {
		$record = self::all( $order )[ $key ] ?? null;
		if ( ! $record || get_post_type( $order ) !== EventCatalog::ORDER ) {
			return EventCatalog::error( 'Onbekende intrekking.' );
		}
		if ( $record['state'] !== 'requested' ) {
			self::notify( $order, $key );
			return $record;
		}
		if ( $record['manual'] ) {
			if ( ! $manual || ! self::finance() ) {
				return $record;
			}
			return self::finish( $order, $key, 'confirmed', '', get_current_user_id() );
		}
		try {
			$client ??= TicketPayment::client( $order );
			$payment = $record['payment'] ?? '';
			if ( ! $payment ) {
				$link_id = get_post_meta( $order, '_ticket_link', true );
				$link    = $client->paymentLinks->get( $link_id );
				if ( $link->id !== $link_id ) {
					throw new \RuntimeException();
				}
				$total = number_format( Fields::get_for_post( $order, 'total' ) / 100, 2, '.', '' );
				foreach ( $link->payments( null, 250 ) as $p ) {
					if ( $p->isPaid() && $p->amount->currency === 'EUR' && $p->amount->value === $total ) {
						$payment = $p->id;
						break;
					}
				}
				if ( ! $payment ) {
					throw new \RuntimeException();
				}
			}
			$value  = number_format( $record['amount'] / 100, 2, '.', '' );
			$refund = null;
			if ( ! empty( $record['provider'] ) ) {
				$refund = $client->paymentRefunds->getForId( $payment, $record['provider'] );
			} elseif ( $record['submitted'] ) {
				foreach ( $client->paymentRefunds->pageForId( $payment, null, 250 ) as $r ) {
					if ( ( $r->metadata->rondo ?? '' ) === $key ) {
						$refund = $r;
						break;
					}
				}
			} else {
				$claimed = EventCatalog::locked(
					static function () use ( $order, $key, $payment ) {
						wp_cache_delete( $order, 'post_meta' );
						$records = self::all( $order );
						if ( $records[ $key ]['submitted'] ) {
							return false;
						}
						$records[ $key ]['submitted'] = true;
						$records[ $key ]['payment']   = $payment;
						return self::store( $order, $records );
					}
				);
				if ( $claimed === true ) {
					$creating = true;
					$refund   = $client->paymentRefunds->createForId(
						$payment,
						[
							'amount'      => [
								'value'    => $value,
								'currency' => 'EUR',
							],
							'description' => 'Kaartbestelling #' . $order,
							'metadata'    => [ 'rondo' => $key ],
						]
					);
				}
			}
			if ( ! $refund || $refund->paymentId !== $payment || $refund->amount->currency !== 'EUR' || $refund->amount->value !== $value ) {
				throw new \RuntimeException();
			}
			$status = $refund->status instanceof \BackedEnum ? $refund->status->value : $refund->status;
			$state  = match ( $status ) {
				'refunded'=>'confirmed',
				'failed', 'canceled'=>'failed',
				default=>'requested',
			};
			return self::finish( $order, $key, $state, $refund->id );
		} catch ( \Throwable $e ) {
			if ( ! empty( $creating ) && $e instanceof \Mollie\Api\Exceptions\RequestException && in_array( $e->getStatusCode(), [ 400, 401, 403, 404, 422 ], true ) ) {
				return self::finish( $order, $key, 'failed', '' );
			}
			return self::finish( $order, $key, 'requested', '', 0, true );
		}
	}

	private static function finish( int $order, string $key, string $state, string $provider, int $user = 0, bool $uncertain = false ) {
		$result = EventCatalog::locked(
			static function () use ( $order, $key, $state, $provider, $user, $uncertain ) {
				wp_cache_delete( $order, 'post_meta' );
				$records = self::all( $order );
				$r       = &$records[ $key ];
				if ( $r['state'] !== 'requested' ) {
					return $r;
				}
				$r['state']     = $state;
				$r['updated']   = time();
				$r['uncertain'] = $uncertain;
				$r['checks']    = 1 + ( $r['checks'] ?? 0 );
				if ( $provider ) {
					$r['provider'] = $provider;
				}
				if ( $user ) {
					$r['confirmed_by'] = $user;
				}
				if ( $state === 'requested' && $r['checks'] <= 60 ) {
					wp_schedule_single_event( time() + min( 3600, $r['checks'] * 120 ), 'rondo_ticket_refund', [ $order, $key ] );
				}
				if ( ! self::store( $order, $records ) ) {
					return EventCatalog::error( 'Controleer de terugbetaling.', 503 );
				}
				return $r;
			}
		);
		if ( ! is_wp_error( $result ) ) {
			self::notify( $order, $key );
		}
		return $result;
	}

	private static function notify( int $order, string $key ): void {
		$r     = self::all( $order )[ $key ];
		$email = Fields::get_for_post( $order, 'email' );
		if ( ! $email || $r['state'] === 'requested' || ! add_post_meta( $order, '_ticket_notified_' . $key, 1, true ) ) {
			return;
		}
		$event   = EventCatalog::get( (int) wp_get_post_parent_id( $order ) );
		$numbers = implode( ', ', array_map( static fn( $n ) => $order . '-' . $n, $r['numbers'] ) );
		$text    = 'Ingetrokken kaarten of vouchers ' . $numbers . '.';
		if ( $r['amount'] ) {
			$text .= ' Terugbetaling van € ' . number_format( $r['amount'] / 100, 2, ',', '.' ) . ( $r['state'] === 'confirmed' ? ' bevestigd.' : ' mislukt. Neem contact op met de organisatie.' );
		}
		if ( ! wp_mail( $email, 'Wijziging bestelling #' . $order . ' · ' . $event['title'], $text . "\n" . $event['contact'] ) ) {
			delete_post_meta( $order, '_ticket_notified_' . $key );
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'rondo_ticket_refund', [ $order, $key ] );
		}
	}
}
