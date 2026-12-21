<?php
/**
 * Invoice Reminder Sender Service
 *
 * Handles email composition and sending for invoice reminders.
 * These reminders are sent for both membership invoices (no plan selected yet)
 * and discipline invoices that remain unpaid.
 *
 * The link on the invoice (/betaling/{token} or a direct link) stays valid until it is paid.
 * Only when it was closed, for example after a discount, a new direct link is created.
 *
 * @package Rondo\Finance
 */

namespace Rondo\Finance;

use Rondo\Config\FinanceConfig;
use Rondo\Notifications\EmailTemplate;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invoice Reminder Sender class
 *
 * Two public static methods:
 *   - send_reminder_1(): first reminder (14 days after sent_date)
 *   - send_reminder_2(): second reminder (28 days after sent_date, BCC to treasurer)
 *
 * Idempotency timestamps are written BEFORE wp_mail() to prevent duplicate sends
 * in the event of a cron re-run.
 */
class InvoiceReminderSender {

	/**
	 * Dutch month names (1-indexed)
	 *
	 * @var array<int, string>
	 */
	private static array $dutch_months = [
		1  => 'januari',
		2  => 'februari',
		3  => 'maart',
		4  => 'april',
		5  => 'mei',
		6  => 'juni',
		7  => 'juli',
		8  => 'augustus',
		9  => 'september',
		10 => 'oktober',
		11 => 'november',
		12 => 'december',
	];

	/**
	 * Send the first invoice reminder email.
	 *
	 * Called when an eligible invoice is 14+ days old without payment.
	 * Uses the invoice_reminder_1_email_template from FinanceConfig.
	 *
	 * Timestamp is written BEFORE wp_mail() for idempotency.
	 *
	 * @param int $invoice_id Invoice post ID.
	 * @return true|\WP_Error True on success, WP_Error on failure.
	 */
	public static function send_reminder_1( int $invoice_id ): true|\WP_Error {
		$payable = self::ensure_payment_link( $invoice_id );
		if ( is_wp_error( $payable ) ) {
			return $payable;
		}

		$config = new FinanceConfig();

		// Membership invoices use the contributie-specific reminder; all other
		// invoice types (manual, discipline) use the neutral generic reminder.
		if ( self::is_membership_invoice( $invoice_id ) ) {
			$template     = $config->get_invoice_reminder_1_email_template();
			$heading_type = 'invoice_reminder_1';
		} else {
			$template     = $config->get_generic_invoice_reminder_1_email_template();
			$heading_type = 'generic_invoice_reminder_1';
		}

		// Write timestamp BEFORE wp_mail to prevent duplicate sends.
		update_post_meta( $invoice_id, '_invoice_reminder_1_sent_at', current_time( 'mysql' ) );

		$subject_prefix = 'Herinnering';

		return self::resolve_and_send( $invoice_id, $template, $subject_prefix, false, $heading_type );
	}

	/**
	 * Send the second (final) invoice reminder email.
	 *
	 * Called when an eligible invoice is 28+ days old without payment.
	 * Uses the invoice_reminder_2_email_template from FinanceConfig.
	 * The treasurer receives a BCC if configured.
	 *
	 * Timestamp is written BEFORE wp_mail() for idempotency.
	 *
	 * @param int $invoice_id Invoice post ID.
	 * @return true|\WP_Error True on success, WP_Error on failure.
	 */
	public static function send_reminder_2( int $invoice_id ): true|\WP_Error {
		$payable = self::ensure_payment_link( $invoice_id );
		if ( is_wp_error( $payable ) ) {
			return $payable;
		}

		$config = new FinanceConfig();

		// Membership invoices use the contributie-specific reminder; all other
		// invoice types (manual, discipline) use the neutral generic reminder.
		if ( self::is_membership_invoice( $invoice_id ) ) {
			$template     = $config->get_invoice_reminder_2_email_template();
			$heading_type = 'invoice_reminder_2';
		} else {
			$template     = $config->get_generic_invoice_reminder_2_email_template();
			$heading_type = 'generic_invoice_reminder_2';
		}

		// Write timestamp BEFORE wp_mail to prevent duplicate sends.
		update_post_meta( $invoice_id, '_invoice_reminder_2_sent_at', current_time( 'mysql' ) );

		$subject_prefix = 'Tweede herinnering';

		return self::resolve_and_send( $invoice_id, $template, $subject_prefix, true, $heading_type );
	}

	/**
	 * Make sure there is something to pay with before a reminder counts as sent.
	 *
	 * The link is empty after a discount or a change of payment options closed the previous one.
	 *
	 * @return true|\WP_Error
	 */
	private static function ensure_payment_link( int $invoice_id ): true|\WP_Error {
		if ( ! empty( \Rondo\Fields\Fields::get_for_post( $invoice_id, 'payment_link' ) ) ) {
			return true;
		}
		if ( FinanceServices::mollie()->get_active_payment_provider() !== 'mollie' ) {
			return new \WP_Error( 'no_payment_link', 'Geen betaallink gevonden op factuur ' . $invoice_id . '.' );
		}
		$url = ( new MolliePayment() )->create_payment_link( $invoice_id );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		$qr_code = QrCodeGenerator::generate( $url, $invoice_id );
		if ( is_wp_error( $qr_code ) ) {
			error_log( 'QR code generation failed for invoice ' . $invoice_id . ': ' . $qr_code->get_error_message() );
		}
		return true;
	}

	/**
	 * Determine whether an invoice is a membership (contributie) invoice.
	 *
	 * Membership invoices carry the contributie-specific reminder wording
	 * (plan selection, installments). Every other invoice_type — manual and
	 * discipline — should receive the neutral generic reminder instead.
	 *
	 * @param int $invoice_id Invoice post ID.
	 * @return bool True when the invoice_type field equals 'membership'.
	 */
	private static function is_membership_invoice( int $invoice_id ): bool {
		return (string) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_type' ) === 'membership';
	}

	/**
	 * Shared helper: resolve template variables and send email.
	 *
	 * Resolves person data, invoice meta, and builds the email from the given
	 * template. Constructs the full email subject, headers, and calls wp_mail().
	 *
	 * @param int    $invoice_id     Invoice post ID.
	 * @param string $template       Email template HTML with {variable} placeholders.
	 * @param string $subject_prefix Prefix for the email subject line.
	 * @param bool   $add_bcc        Whether to add BCC header to treasurer email.
	 * @return true|\WP_Error True on success, WP_Error on failure.
	 */
	private static function resolve_and_send(
		int $invoice_id,
		string $template,
		string $subject_prefix,
		bool $add_bcc,
		string $heading_type = 'invoice_reminder_1'
	): true|\WP_Error {
		// Resolve person from invoice, or fall back to customer fields for manual invoices.
		$person_id = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'person' );
		$person    = $person_id ? get_post( $person_id ) : null;

		if ( $person && $person->post_type === 'person' ) {
			// Build person name.
			$first_name  = (string) ( \Rondo\Fields\Fields::get_for_post( $person_id, 'first_name' ) ?: \Rondo\Fields\Fields::get_for_post( $person_id, 'company_name' ) );
			$person_name = (string) ( \Rondo\Fields\Fields::get_for_post( $person_id, 'company_name' ) ?: $person->post_title );

			// Resolve all invoice recipients (person emails + parents if minor).
			$recipient_emails = InvoiceEmailSender::resolve_invoice_recipient_emails( (int) $person_id );
		} else {
			// Manual invoice without a linked person — use customer fields.
			$customer_attention = (string) get_post_meta( $invoice_id, '_customer_attention', true );
			$customer_name      = (string) get_post_meta( $invoice_id, '_customer_name', true );
			$first_name         = $customer_attention ?: $customer_name;
			$person_name        = $customer_attention ?: $customer_name;

			$customer_email    = (string) get_post_meta( $invoice_id, '_customer_email', true );
			$customer_cc_email = (string) get_post_meta( $invoice_id, '_customer_cc_email', true );
			$recipient_emails  = array_filter( [ $customer_email, $customer_cc_email ] );
		}

		if ( empty( $recipient_emails ) ) {
			return new \WP_Error(
				'no_email',
				'Geen e-mailadres gevonden voor factuur ' . $invoice_id . '.'
			);
		}

		// Read payment_link canonical field — this is the /betaling/{token} URL.
		$payment_link = (string) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'payment_link' );

		if ( empty( $payment_link ) ) {
			return new \WP_Error(
				'no_payment_link',
				'Geen betaallink gevonden op factuur ' . $invoice_id . '.'
			);
		}

		// Format betaallink as styled HTML anchor.
		$betaallink = '<a href="' . esc_url( $payment_link ) . '" style="color:' . esc_attr( EmailTemplate::accent_color() ) . ';text-decoration:underline;">Betaal nu</a>';

		// Build CTA button for {betaalknop} placeholder.
		$accent_color = EmailTemplate::accent_color();
		$betaalknop   = EmailTemplate::render_cta_button( $payment_link, 'Open betaallink', $accent_color );

		// Read invoice fields.
		$total_amount   = (float) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'total_amount' );
		$invoice_number = (string) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_number' );

		// Format total_amount in Dutch currency.
		$totaal_bedrag = '&euro; ' . number_format( $total_amount, 2, ',', '.' );

		// Read sent_date canonical field (stored as Ymd string) and format as Dutch long date.
		$sent_date    = (string) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'sent_date' );
		$factuurdatum = '';
		$days_since   = 0;

		if ( ! empty( $sent_date ) ) {
			$sent_ts = strtotime( $sent_date );
			if ( $sent_ts !== false ) {
				$day          = (int) date( 'j', $sent_ts );
				$month        = (int) date( 'n', $sent_ts );
				$year         = (int) date( 'Y', $sent_ts );
				$factuurdatum = $day . ' ' . ( self::$dutch_months[ $month ] ?? '' ) . ' ' . $year;

				$today_ts = strtotime( current_time( 'Y-m-d' ) );
				if ( $today_ts !== false ) {
					$days_since = max( 0, (int) floor( ( $today_ts - $sent_ts ) / DAY_IN_SECONDS ) );
				}
			}
		}

		// Get org info.
		$config        = new FinanceConfig();
		$org_name      = $config->get_display_name();
		$contact_email = $config->get_contact_email();

		// Embed the QR code as a CID image; the file lives in private invoice
		// storage now, so there is no public URL to reference.
		$qr_code_html = '';
		$qr_full_path = null;
		$qr_code_path = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'qr_code_path' );

		if ( ! empty( $qr_code_path ) ) {
			$qr_full_path = InvoiceStorage::resolve( (string) $qr_code_path );
			if ( $qr_full_path !== null ) {
				$qr_code_html = '<img src="cid:' . InvoiceStorage::QR_CID . '" alt="QR Code betaallink" width="200" style="display:block;" />';
			}
		}

		// Replace template variables.
		$email_body = str_replace(
			[
				'{naam}',
				'{voornaam}',
				'{factuur_nummer}',
				'{totaal_bedrag}',
				'{betaallink}',
				'{betaalknop}',
				'{qr_code}',
				'{factuurdatum}',
				'{dagen_sinds_factuur}',
				'{organisatie_naam}',
			],
			[
				esc_html( $person_name ),
				esc_html( $first_name ),
				esc_html( $invoice_number ),
				$totaal_bedrag,
				$betaallink,
				$betaalknop,
				$qr_code_html,
				esc_html( $factuurdatum ),
				(string) $days_since,
				esc_html( $org_name ),
			],
			$template
		);

		$email_body = EmailTemplate::render(
			[
				'brand_name'    => $org_name,
				'preheader'     => sprintf( 'Herinnering voor factuur %s', $invoice_number ),
				'eyebrow'       => 'Factuur ' . $invoice_number,
				'heading'       => $config->get_email_heading( $heading_type ),
				'body_html'     => $email_body,
				'support_email' => self::is_membership_invoice( $invoice_id ) ? '' : $contact_email,
				'accent_color'  => $accent_color,
			]
		);

		// Build email subject.
		$subject = $subject_prefix . ' - Factuur ' . $invoice_number . ' - ' . $org_name;

		// Build headers.
		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . $org_name . ' <' . $contact_email . '>',
		];

		// Conditionally add BCC for reminder 2.
		if ( $add_bcc ) {
			$bcc_email = $config->get_bcc_email();
			if ( ! empty( $bcc_email ) ) {
				$headers[] = 'Bcc: ' . $bcc_email;
			}
		}

		// WordPress embeds are available to both PHPMailer and pre_wp_mail transports.
		$embeds = $qr_full_path !== null ? [ InvoiceStorage::QR_CID => $qr_full_path ] : [];
		$result = wp_mail( $recipient_emails, $subject, $email_body, $headers, [], $embeds );

		if ( ! $result ) {
			return new \WP_Error(
				'email_send_failed',
				'Verzenden van e-mail mislukt voor factuur ' . $invoice_id . '.'
			);
		}

		return true;
	}
}
