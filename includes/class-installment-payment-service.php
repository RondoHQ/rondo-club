<?php
/**
 * Installment Payment Service
 *
 * Shared service for creating Mollie payment links for invoice installments.
 * Uses the Payment Links API (not regular Payments API) so that links emailed
 * to members remain valid until paid — regular payments expire in ~15 minutes.
 *
 * Used by both PublicPaymentPage (initial payment) and MollieWebhook
 * (subsequent installment creation after each payment is confirmed).
 *
 * @package Rondo\Finance
 */

namespace Rondo\Finance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared service for Mollie installment payment link creation.
 *
 * Extracts the payment link creation logic that was previously private to
 * PublicPaymentPage so it can be reused by the webhook handler when
 * automatically creating the next installment payment link after one is confirmed.
 */
class InstallmentPaymentService {

	/**
	 * Create a Mollie payment link for a specific installment of an invoice.
	 *
	 * Uses the Mollie Payment Links API (POST /v2/payment-links) which creates a
	 * persistent link that remains valid until paid — unlike regular Mollie payments
	 * (POST /v2/payments) which expire in ~15 minutes. This is critical because
	 * installment links are emailed to members who may open them hours or days later.
	 *
	 * Reads installment meta from the invoice post, builds the Mollie payload,
	 * creates the payment link via the Mollie API, and stores the results
	 * (payment link ID, checkout URL, reverse-lookup meta) back on the invoice.
	 *
	 * For the `full` plan without a stored installment amount,
	 * the amount falls back to the native field total_amount field.
	 *
	 * An unpaid link that was issued earlier for the same amount is returned again, so that
	 * one installment never has several payable links.
	 *
	 * @param int $invoice_id         Invoice post ID.
	 * @param int $installment_number Which installment to create (1-based).
	 * @return string|\WP_Error Mollie checkout URL on success, WP_Error on failure.
	 */
	public static function create_payment( int $invoice_id, int $installment_number ): string|\WP_Error {
		return MolliePaymentLinks::locked(
			$invoice_id,
			static fn() => self::create_payment_locked( $invoice_id, $installment_number )
		);
	}

	private static function create_payment_locked( int $invoice_id, int $installment_number ): string|\WP_Error {
		if ( get_post_status( $invoice_id ) === 'rondo_paid' || get_post_meta( $invoice_id, '_installment_' . $installment_number . '_status', true ) === 'betaald' ) {
			return new \WP_Error( 'installment_paid', 'Deze termijn is al betaald.', [ 'status' => 409 ] );
		}

		// Guard: Mollie API key must be configured.
		$mollie     = FinanceServices::mollie();
		$account_id = (string) get_post_meta( $invoice_id, '_payment_account_id', true );
		if ( $account_id === '' ) {
			$account_id = $mollie->get_default_mollie_account_id( 'membership' );
		}
		try {
			$client = MollieClient::for_account( $account_id );
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( 'mollie_not_configured', 'Voor deze contributiefactuur is geen Mollie API-sleutel geconfigureerd.' );
		}

		// Read plan meta (raw WP meta, not native field).
		$plan  = get_post_meta( $invoice_id, '_installment_plan', true );
		$count = (int) get_post_meta( $invoice_id, '_installment_count', true );
		$count = max( 1, $count ); // Floor at 1.
		$token = get_post_meta( $invoice_id, '_payment_token', true );

		// Installment amount including admin fee; the full plan falls back to the invoice total.
		$amount = MolliePaymentLinks::due_amount( $invoice_id, $installment_number );

		$existing_id  = (string) get_post_meta( $invoice_id, '_installment_' . $installment_number . '_mollie_payment_id', true );
		$existing_url = (string) get_post_meta( $invoice_id, '_installment_' . $installment_number . '_payment_link', true );
		if ( $existing_id !== '' ) {
			$reusable = MolliePaymentLinks::is_reusable( $invoice_id, $existing_id, $installment_number, $amount, $account_id );
			if ( is_wp_error( $reusable ) ) {
				return $reusable;
			}
			if ( $reusable && $existing_url !== '' ) {
				return $existing_url;
			}
		}

		// Build description.
		$invoice_number = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_number' );
		if ( $plan === 'full' ) {
			$description = 'Factuur ' . $invoice_number;
		} else {
			$description = 'Termijn ' . $installment_number . '/' . $count . ' - Factuur ' . $invoice_number;
		}

		// Build Mollie payment link payload.
		$payload = [
			'amount'      => [
				'currency' => 'EUR',
				'value'    => number_format( $amount, 2, '.', '' ),
			],
			'description' => $description,
			'redirectUrl' => home_url( '/betaling/' . $token . '?betaald=1' ),
		];

		// Conditionally add webhookUrl — omit on localhost/.local environments.
		$site_url = get_site_url();
		if ( strpos( $site_url, 'localhost' ) === false && strpos( $site_url, '.local' ) === false ) {
			$payload['webhookUrl'] = rest_url( 'rondo/v1/mollie/webhook' );
		}

		// Create payment link via Mollie Payment Links API (persistent, no expiry).
		try {
			$payment_link = MollieClient::with_retry(
				fn() => $client->paymentLinks->create( $payload )
			);
		} catch ( \Mollie\Api\Exceptions\MollieException $e ) {
			error_log( 'Mollie API exception (installment ' . $installment_number . '): ' . $e->getMessage() );
			return new \WP_Error( 'mollie_api_error', $e->getMessage() );
		}

		// Store payment link results on invoice (raw WP meta), the webhook lookup first.
		MolliePaymentLinks::remember( $invoice_id, $payment_link->id, $installment_number, $amount, $account_id );
		update_post_meta( $invoice_id, '_installment_' . $installment_number . '_mollie_payment_id', $payment_link->id );
		update_post_meta( $invoice_id, '_installment_' . $installment_number . '_payment_link', $payment_link->getCheckoutUrl() );

		return $payment_link->getCheckoutUrl();
	}
}
