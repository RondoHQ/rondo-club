<?php
/** One expiring Mollie payment link per order, with independent settlement and delivery. */
namespace Rondo\Tickets;

use Rondo\Fields\Fields;
use Rondo\Finance\FinanceServices;
use Rondo\Finance\InvoiceNumbering;
use Rondo\Finance\MollieClient;

final class TicketPayment {
	public static function client( int $order ) {
		$id  = Fields::get_for_post( $order, 'account' );
		$key = FinanceServices::mollie()->get_mollie_api_key_for_account( $id );
		if ( ! $key ) {
			throw new \RuntimeException( 'Geen betaalrekening.' );
		}
		return ( new MollieClient( $key ) )->get();
	}

	public static function start( int $order, $links = null ) {
		$data = Fields::all_for_post( $order );
		try {
			$links ??= self::client( $order )->paymentLinks;
			$link    = $links->create(
				[
					'amount'      => [
						'currency' => 'EUR',
						'value'    => number_format( $data['total'] / 100, 2, '.', '' ),
					],
					'description' => 'Kaartbestelling #' . $order,
					'expiresAt'   => gmdate( DATE_ATOM, $data['expires'] ),
					'reusable'    => false,
					'redirectUrl' => TicketDelivery::url( $order ),
					'webhookUrl'  => rest_url( 'rondo/v1/ticket-orders/' . $order . '/payment' ),
				] + ( $data['method'] === 'ideal' ? [ 'allowedMethods' => [ 'ideal' ] ] : [] )
				);
			$url     = $link->getCheckoutUrl();
			if ( ! $url || ! str_starts_with( $url, 'https://' ) || ! add_post_meta( $order, '_ticket_link', $link->id, true ) ) {
				throw new \RuntimeException( 'Betaallink ontbreekt.' );
			}
			if ( ! add_post_meta( $order, '_ticket_checkout', $url, true ) ) {
				throw new \RuntimeException( 'Betaallink kon niet worden opgeslagen.' );
			}
			return [
				'checkout' => TicketDelivery::url( $order ) . 'betalen/',
				'expires'  => $data['expires'],
			];
		} catch ( \Throwable $e ) {
			// A checkout URL was never shared with the buyer.
			if ( ! get_post_meta( $order, '_ticket_link', true ) ) {
				Fields::update_for_post( $order, 'state', 'expired' );
			}
			return EventCatalog::error( 'Betalen lukt nu niet. Probeer het opnieuw.', 502 );
		}
	}

	/** Read only from the order's original account, never from webhook-supplied amounts. */
	public static function check( int $order, $links = null ) {
		if ( get_post_type( $order ) !== EventCatalog::ORDER ) {
			return false;
		}
		$data = Fields::all_for_post( $order );
		if ( $data['state'] === 'paid' ) {
			if ( in_array( $data['mail_state'], [ 'pending', 'failed', 'sending' ], true ) ) {
				TicketDelivery::send( $order );
			}
			return true;
		}
		$id = get_post_meta( $order, '_ticket_link', true );
		if ( ! $id ) {
			// A worker may have stopped before it could store or return a checkout link.
			if ( $data['state'] === 'reserved' && time() >= $data['expires'] ) {
				return EventCatalog::locked(
					static function () use ( $order ) {
						wp_cache_delete( $order, 'post_meta' );
						return Fields::get_for_post( $order, 'state' ) !== 'reserved' || get_post_meta( $order, '_ticket_link', true ) || Fields::update_for_post( $order, 'state', 'expired' );
					}
				);
			}
			return false;
		}
		try {
			$links ??= self::client( $order )->paymentLinks;
			$link    = $links->get( $id );
			if ( $link->id !== $id || ( $link->amount->currency ?? '' ) !== 'EUR' || ( $link->amount->value ?? '' ) !== number_format( $data['total'] / 100, 2, '.', '' ) ) {
				return false;
			}
			if ( $link->isPaid() ) {
				$paid = EventCatalog::locked( static fn() => self::settle( $order, $link->paidAt ?? gmdate( DATE_ATOM ) ) );
				if ( $paid === true ) {
					delete_post_meta( $order, '_ticket_checkout' );
					TicketDelivery::send( $order );
				}
				return $paid === true;
			}
			if ( time() < $data['expires'] ) {
				return true;
			}
			if ( ! $link->archived ) {
				// The SDK's archive() omits the description required by its update request.
				$link->archived = true;
				$link           = $link->update();
			}
			if ( ! $link->archived || $link->isPaid() ) {
				return false;
			}
			$payments = $link->payments( null, 250 );
			if ( ! is_iterable( $payments ) || ! empty( $payments->_links->next ) ) {
				return false;
			}
			foreach ( $payments as $payment ) {
				if ( ! $payment->isCanceled() && ! $payment->isExpired() && ! $payment->isFailed() ) {
					return false;
				}
			}
			return EventCatalog::locked(
				static function () use ( $order ) {
					wp_cache_delete( $order, 'post_meta' );
					if ( Fields::get_for_post( $order, 'state' ) === 'reserved' ) {
						delete_post_meta( $order, '_ticket_checkout' );
						return Fields::update_for_post( $order, 'state', 'expired' );
					}
					return true;
				}
				);
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	public static function retry( int $order ): void {
		if ( get_post_type( $order ) !== EventCatalog::ORDER ) {
			return;
		}
		$ok    = self::check( $order );
		$state = Fields::get_for_post( $order, 'state' );
		if ( $state === 'reserved' || ( $state === 'paid' && in_array( Fields::get_for_post( $order, 'mail_state' ), [ 'pending', 'failed', 'sending' ], true ) ) ) {
			$attempt = (int) get_post_meta( $order, '_ticket_retries', true );
			if ( $attempt < 12 ) {
				update_post_meta( $order, '_ticket_retries', $attempt + 1 );
				wp_schedule_single_event( time() + min( 3600, 60 * ( 2 ** $attempt ) ), 'rondo_check_ticket_order', [ $order ] );
			} elseif ( ! $ok && $state === 'reserved' ) {
				update_post_meta( $order, '_ticket_check_needed', 1 );
			}
		}
	}

	public static function manual( int $order, int $amount, bool $abort ) {
		$result = EventCatalog::locked(
			static function () use ( $order, $amount, $abort ) {
				wp_cache_delete( $order, 'post_meta' );
				$data     = Fields::all_for_post( $order );
				$event_id = (int) wp_get_post_parent_id( $order );
				wp_cache_delete( $event_id, 'post_meta' );
				$event = EventCatalog::get( $event_id );
				$s     = TicketFloor::session( $event, $data['lines'][0]['session'] );
				if ( ! $s || $data['channel'] !== 'door' || ! TicketFloor::assigned( $s, 'desk' ) || (int) $data['operator'] !== get_current_user_id() || ! in_array( $data['method'], [ 'pin', 'cash' ], true ) || $data['total'] !== $amount || $data['state'] !== 'reserved' ) {
					return EventCatalog::error( 'Geen openstaande pin- of contante betaling voor dit bedrag.' );
				}
				if ( $abort ) {
					return Fields::update_for_post( $order, 'state', 'expired' );
				}
				if ( ! $event['published'] || ! $event[ $data['method'] ] || ! TicketFloor::active( $s ) || $data['expires'] <= time() ) {
					return EventCatalog::error( 'Reservering verlopen of kassa gesloten. Controleer de betaling.' );
				}
				return self::settle( $order, gmdate( DATE_ATOM ) );
			}
		);
		if ( $result === true && ! $abort ) {
			TicketDelivery::send( $order );
		}
		return $result === false ? EventCatalog::error( 'Controleer de betaling.' ) : $result;
	}

	/** Called under the same lock as reservation. Recover an existing invoice after a retry. */
	private static function settle( int $order, string $paid_at ): bool {
		wp_cache_delete( $order, 'post_meta' );
		$data = Fields::all_for_post( $order );
		if ( $data['state'] === 'paid' ) {
			return true;
		}
		if ( $data['state'] !== 'reserved' ) {
			Fields::update_for_post( $order, 'state', 'review' );
			return false;
		}
		$invoice = (int) $data['invoice_id'];
		if ( ! $invoice ) {
			$existing = get_posts(
				[
					'post_type'      => 'rondo_invoice',
					'post_status'    => 'any',
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'meta_key'       => '_ticket_order_id',
					'meta_value'     => $order,
				]
				);
			$invoice  = $existing[0] ?? wp_insert_post(
				[
					'post_type'   => 'rondo_invoice',
					'post_status' => 'rondo_draft',
					'post_author' => 0,
					'post_title'  => InvoiceNumbering::generate_next( 'ticket' ),
					'meta_input'  => [ '_ticket_order_id' => $order ],
				],
				true
				);
			if ( is_wp_error( $invoice ) || ! Fields::update_for_post( $order, 'invoice_id', $invoice ) ) {
				return false;
			}
		}
		$lines = [];
		foreach ( $data['lines'] as $line ) {
			$lines[] = [
				'description' => get_the_title( wp_get_post_parent_id( $order ) ) . ' · #' . $order . ' · ' . $line['quantity'] . ' × ' . $line['label'],
				'amount'      => $line['price'] * $line['quantity'] / 100,
			];
		}
		$account = FinanceServices::mollie()->get_mollie_account_by_id( $data['account'] );
		$manual  = in_array( $data['method'], [ 'pin', 'cash' ], true );
		update_post_meta( $invoice, '_ticket_method', $data['method'] ?: 'mollie' );
		if ( ! $manual ) {
			update_post_meta( $invoice, '_payment_account_id', $data['account'] );
			foreach ( [ 'internal_name', 'account_holder', 'iban' ] as $field ) {
				update_post_meta( $invoice, '_payment_account_' . $field, $account[ $field ] ?? '' );
			}
			update_post_meta( $invoice, '_payment_account_linked_provider', 'mollie' );
			update_post_meta( $invoice, '_mollie_paid_at', $paid_at );
			update_post_meta( $invoice, '_mollie_payment_link_id', get_post_meta( $order, '_ticket_link', true ) );
		}
		update_post_meta( $order, '_ticket_paid_at', $paid_at );
		update_post_meta( $invoice, '_customer_name', $data['buyer'] );
		update_post_meta( $invoice, '_customer_email', $data['email'] );
		update_post_meta( $invoice, '_invoice_kind', 'normal' );
		$result = Fields::update_many_for_post(
			$invoice,
			[
				'invoice_type'   => 'ticket',
				'invoice_number' => get_post_field( 'post_title', $invoice ),
				'line_items'     => $lines,
				'total_amount'   => $data['total'] / 100,
				'status'         => 'paid',
			]
			);
		if ( is_wp_error( $result ) || ! wp_update_post(
			[
				'ID'          => $invoice,
				'post_status' => 'rondo_paid',
			]
			) ) {
			return false;
		}
		$ok = Fields::update_for_post( $order, 'state', 'paid' );
		if ( $ok ) {
			TicketRefunds::late( $order );
		}
		return $ok;
	}
}
