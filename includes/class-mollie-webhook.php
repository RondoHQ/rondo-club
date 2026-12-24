<?php
/**
 * Mollie Webhook Handler
 *
 * Receives Mollie webhook POST events and idempotently transitions invoices
 * to `rondo_paid` when payment is confirmed.
 *
 * Supports two lookup paths:
 * - Installment payment links: Reverse-lookup via _mollie_pid_{pl_xxx} meta.
 * - Full payment links: Lookup via _mollie_payment_link_id.
 *
 * @package Rondo\Finance
 */

namespace Rondo\Finance;

use Rondo\Fields\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles incoming Mollie webhook notifications.
 *
 * Registers a public REST endpoint at POST /wp-json/rondo/v1/mollie/webhook.
 * Mollie sends a webhook with the payment-link ID; this class re-fetches the
 * payment link from the correct Mollie account before updating the invoice.
 */
class MollieWebhook {

	/**
	 * Constructor
	 *
	 * Registers the REST API route via the rest_api_init action.
	 */
	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register REST routes.
	 *
	 * Registers a single public POST route for Mollie webhook notifications.
	 */
	public function register_routes() {
		register_rest_route(
			'rondo/v1',
			'/mollie/webhook',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_webhook' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * Handle an incoming Mollie webhook notification.
	 *
	 * Supports payment-link webhooks (`pl_xxx`) for both installment and full-payment flows.
	 *
	 * Answers 200 when there is nothing (more) to do, also for unknown IDs. Answers 503 when
	 * the payment could not be checked or applied, so that Mollie sends the notification again.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public function handle_webhook( \WP_REST_Request $request ) {
		// 1. Extract payment-link ID.
		$mollie_id = sanitize_text_field( $request->get_param( 'id' ) );

		if ( empty( $mollie_id ) ) {
			error_log( 'Mollie webhook: missing ID' );
			return rest_ensure_response( [ 'ok' => true ] );
		}

		if ( ! str_starts_with( $mollie_id, 'pl_' ) ) {
			error_log( 'Mollie webhook: unsupported legacy ID ' . $mollie_id );
			return rest_ensure_response( [ 'ok' => true ] );
		}

		$invoice_id = $this->find_invoice( $mollie_id );
		if ( $invoice_id <= 0 ) {
			error_log( 'Mollie webhook: no invoice found for payment link ' . $mollie_id );
			return rest_ensure_response( [ 'ok' => true ] );
		}

		$result = $this->sync_link( $invoice_id, $mollie_id );
		return new \WP_REST_Response( [ 'ok' => ! is_wp_error( $result ) ], is_wp_error( $result ) ? 503 : 200 );
	}

	/** Find the invoice a payment link was issued for. */
	private function find_invoice( string $payment_link_id ): int {
		foreach (
			[
				[
					'key'     => '_mollie_pid_' . $payment_link_id,
					'compare' => 'EXISTS',
				],
				// Direct links from before every link was remembered.
				[
					'key'   => '_mollie_payment_link_id',
					'value' => $payment_link_id,
				],
			] as $lookup
		) {
			$posts = get_posts(
				[
					'post_type'      => 'rondo_invoice',
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => [ $lookup ],
				]
			);
			if ( $posts ) {
				return (int) $posts[0];
			}
		}
		return 0;
	}

	/**
	 * Read a payment link from Mollie and apply its payment when it has been paid.
	 *
	 * Amounts and status always come from Mollie, never from the request.
	 *
	 * @return bool|\WP_Error True when the link is paid, false when it is not or when an older version
	 *                        already applied it, an error when this is unknown.
	 */
	public function sync_link( int $invoice_id, string $payment_link_id ) {
		try {
			$payment_link = $this->read_link( $invoice_id, $payment_link_id );
		} catch ( \Throwable $e ) {
			error_log( 'Mollie webhook: could not read payment link ' . $payment_link_id . ' of invoice ' . $invoice_id . ': ' . $e->getMessage() );
			return new \WP_Error( 'mollie_unavailable', __( 'De betaling kon niet bij Mollie worden gecontroleerd. Probeer het later opnieuw.', 'rondo' ), [ 'status' => 503 ] );
		}
		if ( ! $payment_link || ! $payment_link->isPaid() ) {
			return false;
		}
		return MolliePaymentLinks::locked(
			$invoice_id,
			fn() => $this->apply_payment( $invoice_id, $payment_link_id, $payment_link )
		);
	}

	/** Check every link that may still be payable. Applies what was paid; an error means a link is unknown. */
	public function sync_open_links( int $invoice_id ) {
		$paid = false;
		foreach ( array_keys( MolliePaymentLinks::open_ids( $invoice_id ) ) as $link_id ) {
			$result = $this->sync_link( $invoice_id, (string) $link_id );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$paid = $paid || $result;
		}
		return $paid;
	}

	/**
	 * Read a link from its own account, or from the other accounts when it is not there.
	 *
	 * @return object|null Null when no configured account knows the link.
	 */
	private function read_link( int $invoice_id, string $payment_link_id ): ?object {
		$own      = MolliePaymentLinks::link_account( $invoice_id, $payment_link_id )
			?: (string) get_post_meta( $invoice_id, '_payment_account_id', true );
		$accounts = array_column( FinanceServices::mollie()->get_usable_mollie_accounts(), 'id' );
		$failure  = null;
		foreach ( array_unique( array_filter( array_merge( [ $own ], $accounts ) ) ) as $account_id ) {
			try {
				$link = MolliePaymentLinks::fetch( $payment_link_id, (string) $account_id );
				if ( (string) get_post_meta( $invoice_id, '_payment_account_id', true ) === '' ) {
					update_post_meta( $invoice_id, '_payment_account_id', $account_id );
				}
				return $link;
			} catch ( \Mollie\Api\Exceptions\NotFoundException $e ) {
				continue;
			} catch ( \Throwable $e ) {
				$failure = $failure ?? $e;
			}
		}
		if ( $failure ) {
			throw $failure;
		}
		if ( ! $own && ! $accounts ) {
			throw new \RuntimeException( 'No Mollie account configured' );
		}
		return null;
	}

	/** Apply a paid link to its invoice. Runs under the invoice lock, on freshly read data. */
	private function apply_payment( int $invoice_id, string $link_id, object $link ): bool {
		$invoice     = get_post( $invoice_id );
		$installment = (int) get_post_meta( $invoice_id, '_mollie_pid_' . $link_id, true );
		if ( ! $invoice ) {
			return true;
		}
		if ( MolliePaymentLinks::is_settled( $invoice_id, $link_id ) ) {
			InvoiceOverdueStatus::refresh( $invoice_id );
			return true;
		}

		$new_payment      = true;
		$paid             = MolliePaymentLinks::link_cents( $link );
		$total            = MolliePaymentLinks::cents( Fields::get_for_post( $invoice_id, 'total_amount' ) );
		$installment_paid = $installment > 0 && get_post_meta( $invoice_id, '_installment_' . $installment . '_status', true ) === 'betaald';

		if ( MolliePaymentLinks::was_applied_before( $invoice_id, $link_id, $link, $installment ) ) {
			InvoiceOverdueStatus::refresh( $invoice_id );
			$new_payment = false;
		} elseif ( $invoice->post_status === 'rondo_paid' || $installment_paid ) {
			MolliePaymentLinks::add_review( $invoice_id, $link_id, $link, 'duplicate' );
			InvoiceOverdueStatus::refresh( $invoice_id );
		} elseif ( $installment > 0 && $paid > 0 && $paid === MolliePaymentLinks::cents( MolliePaymentLinks::due_amount( $invoice_id, $installment ) ) ) {
			$this->settle_installment( $invoice_id, $installment, $link );
		} elseif ( $paid > 0 && $paid >= $total ) {
			// A completed plan was reopened by hand, so the whole amount is due again.
			$surplus = $paid > $total
				|| ( MolliePaymentLinks::has_paid_installment( $invoice_id ) && ! MolliePaymentLinks::is_plan_complete( $invoice_id ) );
			$this->extract_payment_details( $link, $invoice_id );
			$this->mark_invoice_paid( $invoice_id );
			if ( $surplus ) {
				MolliePaymentLinks::add_review( $invoice_id, $link_id, $link, 'surplus' );
			}
		} else {
			MolliePaymentLinks::add_review( $invoice_id, $link_id, $link, 'amount' );
		}
		MolliePaymentLinks::mark_settled( $invoice_id, $link_id );
		$this->close_superseded_links( $invoice_id, $installment );
		return $new_payment;
	}

	/** Close other links for something that has been paid, so that it cannot be paid twice. */
	private function close_superseded_links( int $invoice_id, int $installment ): void {
		$invoice_paid     = get_post_status( $invoice_id ) === 'rondo_paid';
		$installment_paid = $installment > 0 && get_post_meta( $invoice_id, '_installment_' . $installment . '_status', true ) === 'betaald';
		foreach ( MolliePaymentLinks::open_ids( $invoice_id ) as $other_id => $other_installment ) {
			if ( $invoice_paid || ( $installment_paid && $other_installment === $installment ) ) {
				MolliePaymentLinks::archive( $invoice_id, (string) $other_id );
			}
		}
	}

	/** Move an invoice, and the tournament entry it belongs to, to paid. */
	private function mark_invoice_paid( int $invoice_id ): void {
		wp_update_post(
			[
				'ID'          => $invoice_id,
				'post_status' => 'rondo_paid',
			]
		);
		Fields::update_for_post( $invoice_id, 'status', 'paid' );
		$tournament_entry_id = (int) get_post_meta( $invoice_id, '_tournament_entry_id', true );
		if ( $tournament_entry_id > 0 ) {
			Fields::update_for_post( $tournament_entry_id, 'payment_state', 'paid' );
			\Rondo\Tournaments\TournamentActivityLog::record(
				$tournament_entry_id,
				'payment_confirmed',
				0,
				[ 'invoice_id' => $invoice_id ]
			);
		}
	}

	/** Mark one installment as paid, then complete the invoice or prepare the next installment. */
	private function settle_installment( int $invoice_id, int $n, object $payment_link ): void {
		$this->extract_installment_payment_details( $payment_link, $invoice_id, $n );
		update_post_meta( $invoice_id, '_installment_' . $n . '_status', 'betaald' );

		$count  = max( 1, (int) get_post_meta( $invoice_id, '_installment_count', true ) );
		$unpaid = array_filter(
			range( 1, $count ),
			static fn( $i ) => get_post_meta( $invoice_id, '_installment_' . $i . '_status', true ) !== 'betaald'
		);
		if ( ! $unpaid ) {
			$this->mark_invoice_paid( $invoice_id );
			return;
		}

		InvoiceOverdueStatus::refresh( $invoice_id );

		$next = $n + 1;
		if ( in_array( $next, $unpaid, true ) && ! get_post_meta( $invoice_id, '_installment_' . $next . '_mollie_payment_id', true ) ) {
			try {
				$result = InstallmentPaymentService::create_payment( $invoice_id, $next );
			} catch ( \Throwable $e ) {
				$result = new \WP_Error( 'mollie_error', $e->getMessage() );
			}
			// The current installment is paid regardless; the daily sweep creates a missing link.
			if ( is_wp_error( $result ) ) {
				error_log( 'Mollie webhook: failed to create installment ' . $next . ' payment for invoice ' . $invoice_id . ': ' . $result->get_error_message() );
			}
		}
	}

	/**
	 * Extract and store invoice-level payment details from a paid payment link.
	 *
	 * Fetches the underlying Payment object from the PaymentLink, extracts method,
	 * paidAt, dashboard URL, and consumer details, then stores them as flat post meta.
	 *
	 * Wrapped in try/catch to never block the webhook HTTP 200 response.
	 *
	 * @param object $payment_link Mollie PaymentLink object.
	 * @param int    $invoice_id   Invoice post ID.
	 */
	private function extract_payment_details( $payment_link, int $invoice_id ): void {
		try {
			$payments     = $payment_link->payments();
			$paid_payment = null;

			foreach ( $payments as $payment ) {
				if ( $payment->isPaid() ) {
					$paid_payment = $payment;
				}
			}

			if ( $paid_payment === null ) {
				return;
			}

			update_post_meta( $invoice_id, '_mollie_payment_method', $this->payment_method_value( $paid_payment ) );
			update_post_meta( $invoice_id, '_mollie_paid_at', $paid_payment->paidAt ?? '' );

			$dashboard_url = $paid_payment->_links->dashboard->href ?? null;
			if ( $dashboard_url !== null ) {
				update_post_meta( $invoice_id, '_mollie_dashboard_url', $dashboard_url );
			}

			$this->store_consumer_details( $invoice_id, '_mollie_', $paid_payment );

			if ( $paid_payment->details !== null ) {
				update_post_meta( $invoice_id, '_mollie_payment_details', wp_json_encode( $paid_payment->details ) );
			}
		} catch ( \Throwable $e ) {
			error_log( 'Mollie webhook: failed to extract payment details for invoice ' . $invoice_id . ': ' . $e->getMessage() );
		}
	}

	/**
	 * Extract and store per-installment payment details from a paid payment link.
	 *
	 * Stores method, paidAt, dashboard URL and payer details using `_installment_N_*` meta.
	 *
	 * Wrapped in try/catch to never block the webhook HTTP 200 response.
	 *
	 * @param object $payment_link Mollie PaymentLink object.
	 * @param int    $invoice_id   Invoice post ID.
	 * @param int    $n            Installment number (1-based).
	 */
	private function extract_installment_payment_details( $payment_link, int $invoice_id, int $n ): void {
		try {
			$payments     = $payment_link->payments();
			$paid_payment = null;

			foreach ( $payments as $payment ) {
				if ( $payment->isPaid() ) {
					$paid_payment = $payment;
				}
			}

			if ( $paid_payment === null ) {
				return;
			}

			update_post_meta( $invoice_id, '_installment_' . $n . '_mollie_method', $this->payment_method_value( $paid_payment ) );
			update_post_meta( $invoice_id, '_installment_' . $n . '_mollie_paid_at', $paid_payment->paidAt ?? '' );
			$this->store_consumer_details( $invoice_id, '_installment_' . $n . '_mollie_', $paid_payment );

			$dashboard_url = $paid_payment->_links->dashboard->href ?? null;
			if ( $dashboard_url !== null ) {
				update_post_meta( $invoice_id, '_installment_' . $n . '_mollie_dashboard_url', $dashboard_url );
			}
		} catch ( \Throwable $e ) {
			error_log( 'Mollie webhook: failed to extract installment ' . $n . ' payment details for invoice ' . $invoice_id . ': ' . $e->getMessage() );
		}
	}

	/** Convert SDK enum values to the scalar metadata consumed by invoices and statistics. */
	private function payment_method_value( object $payment ): string {
		$method = $payment->method ?? '';
		return $method instanceof \BackedEnum ? $method->value : (string) $method;
	}

	/** Store payer details together under the payment's own metadata prefix. */
	private function store_consumer_details( int $invoice_id, string $prefix, object $payment ): void {
		foreach ( [
			'consumer_name'    => 'consumerName',
			'consumer_account' => 'consumerAccount',
		] as $key => $property ) {
			$value = $payment->details->$property ?? null;
			if ( is_string( $value ) && $value !== '' ) {
				update_post_meta( $invoice_id, $prefix . $key, wp_slash( $value ) );
			}
		}
	}
}
