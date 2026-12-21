<?php
/**
 * Mollie Payment Service
 *
 * Creates payment links via the Mollie Payment Links API.
 * Stores the checkout URL and payment link ID on the invoice for idempotent reuse.
 *
 * @package Rondo\Finance
 */

namespace Rondo\Finance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mollie payment service class
 *
 * Pure service class — no constructor hooks, no REST routes.
 * Called directly by RestInvoices::send_invoice() for Mollie payment provider routing.
 */
class MolliePayment {

	/**
	 * Create a Mollie payment link and return the checkout URL.
	 *
	 * Uses the Mollie Payment Links API (POST /v2/payment-links) which creates a
	 * persistent link that remains valid until paid or archived — unlike regular
	 * Mollie payments (POST /v2/payments) which expire in ~15 minutes.
	 *
	 * Idempotent: a stored link is returned again while the amount and account still match.
	 * Otherwise the old link is archived and replaced.
	 *
	 * @param int $invoice_id Invoice post ID.
	 * @return string|\WP_Error Checkout URL on success, WP_Error on failure.
	 */
	public function create_payment_link( int $invoice_id ) {
		return MolliePaymentLinks::locked( $invoice_id, fn() => $this->create_payment_link_locked( $invoice_id ) );
	}

	private function create_payment_link_locked( int $invoice_id ) {
		if ( get_post_meta( $invoice_id, '_invoice_kind', true ) === 'credit' ) {
			return new \WP_Error( 'credit_no_payment_link', 'Een creditnota heeft geen betaallink.', [ 'status' => 400 ] );
		}

		// 1. Validate invoice
		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'invalid_invoice',
				__( 'Ongeldige factuur.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		$account_id   = (string) get_post_meta( $invoice_id, '_payment_account_id', true );
		$total_amount = (float) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'total_amount' );

		// 2. Idempotency check
		$existing_link_id = (string) get_post_meta( $invoice_id, '_mollie_payment_link_id', true );
		if ( $existing_link_id !== '' ) {
			$reusable = MolliePaymentLinks::is_reusable( $invoice_id, $existing_link_id, 0, $total_amount, $account_id );
			if ( is_wp_error( $reusable ) ) {
				return $reusable;
			}
			$existing_url = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'payment_link' );
			if ( $reusable && ! empty( $existing_url ) ) {
				return $existing_url;
			}
			if ( $reusable ) {
				MolliePaymentLinks::archive( $invoice_id, $existing_link_id );
			}
		}

		// 3. Guard: account API key configured
		try {
			$client = MollieClient::for_account( $account_id );
		} catch ( \RuntimeException $e ) {
			return new \WP_Error(
				'mollie_not_configured',
				__( 'Voor deze factuur is geen Mollie API-sleutel geconfigureerd.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		// 4. Load invoice data
		$invoice_number = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_number' );

		// 5. Format amount — always use number_format() with 4 args to avoid locale issues.
		$amount_string = number_format( $total_amount, 2, '.', '' );

		// 6. Determine redirect URL — configured URL or fallback to homepage.
		$redirect_url = (string) get_post_meta( $invoice_id, '_mollie_redirect_url', true );
		if ( empty( $redirect_url ) ) {
			$redirect_url = FinanceServices::mollie()->get_mollie_redirect_url();
		}
		if ( empty( $redirect_url ) ) {
			$redirect_url = home_url( '/' );
		}
		$description = (string) get_post_meta( $invoice_id, '_mollie_description', true );
		if ( $description === '' ) {
			$description = 'Factuur ' . $invoice_number;
		}

		// 7. Build payload
		$payload = [
			'amount'      => [
				'currency' => 'EUR',
				'value'    => $amount_string,
			],
			'description' => $description,
			'redirectUrl' => $redirect_url,
		];

		// 8. Conditionally add webhookUrl — omit on localhost and .local environments.
		$site_url = get_site_url();
		if ( strpos( $site_url, 'localhost' ) === false && strpos( $site_url, '.local' ) === false ) {
			$payload['webhookUrl'] = rest_url( 'rondo/v1/mollie/webhook' );
		}

		// 9. Call Mollie Payment Links API — creates a persistent link (no expiry by default).
		try {
			$payment_link = MollieClient::with_retry(
				fn() => $client->paymentLinks->create( $payload )
			);
		} catch ( \Mollie\Api\Exceptions\MollieException $e ) {
			error_log( 'Mollie API exception: ' . $e->getMessage() );
			return new \WP_Error(
				'mollie_api_error',
				// translators: %s is the Mollie API error message.
			sprintf( __( 'Mollie betaallink aanmaken mislukt: %s', 'rondo' ), $e->getMessage() ),
				[ 'status' => 502 ]
			);
		}

		// 10. Extract checkout URL
		$checkout_url = $payment_link->getCheckoutUrl();
		if ( empty( $checkout_url ) ) {
			error_log( 'Mollie payment link created but checkout URL is empty for invoice ' . $invoice_id );
			return new \WP_Error(
				'mollie_no_checkout_url',
				__( 'Geen checkout URL in Mollie response.', 'rondo' ),
				[ 'status' => 500 ]
			);
		}

		// 11. Store results
		MolliePaymentLinks::remember( $invoice_id, $payment_link->id, 0, $total_amount, $account_id );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', $checkout_url );
		update_post_meta( $invoice_id, '_mollie_payment_link_id', $payment_link->id );

		// 12. Return checkout URL
		return $checkout_url;
	}

	/**
	 * Archive all Mollie payment links for an invoice so they become unpayable.
	 *
	 * Non-blocking: failures are logged. A payment that slips through is still recognized,
	 * because every issued link stays traceable to its invoice.
	 *
	 * @param int $invoice_id Invoice post ID.
	 */
	public function archive_payment_links( int $invoice_id ): void {
		MolliePaymentLinks::locked( $invoice_id, static fn() => MolliePaymentLinks::retire_all( $invoice_id ) );
	}
}
