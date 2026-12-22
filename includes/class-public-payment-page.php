<?php
/**
 * Public Payment Landing Page
 *
 * Handles the public-facing payment page at /betaling/{token} where members
 * can view their invoice details and select a payment plan without logging in.
 *
 * The page renders a standalone HTML page (no WordPress theme, no React SPA)
 * and creates Mollie payments for the selected installment plan.
 *
 * @package Rondo\Finance
 */

namespace Rondo\Finance;

use Rondo\Fees\FeeServices;
use Rondo\Fees\SeasonKey;
use Rondo\Finance\InstallmentPaymentService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public payment landing page handler.
 *
 * Registers a rewrite rule at /betaling/{64-char-hex-token} and handles both
 * GET (render invoice + plan selection) and POST (create Mollie payment + redirect).
 *
 * Token generation (generate_token) is a static utility called by Phase 196
 * bulk invoice creation to generate the token and set the payment_link canonical field
 * so InvoiceEmailSender can include the URL in emails via {betaallink}.
 */
class PublicPaymentPage {

	/**
	 * Post meta key for storing the payment token on rondo_invoice posts.
	 */
	const TOKEN_META_KEY = '_payment_token';

	/**
	 * Token length in bytes. Hex-encoded to 64 characters.
	 */
	const TOKEN_LENGTH = 32;

	/**
	 * Constructor — register WordPress hooks.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register_rewrite_rules' ] );
		add_filter( 'query_vars', [ $this, 'add_query_vars' ] );
		add_action( 'template_redirect', [ $this, 'handle_request' ], 0 );
	}

	/**
	 * Register rewrite rule for the public payment page.
	 *
	 * Matches /betaling/{64-char-hex-token} — the regex enforces exactly 64
	 * lowercase hex characters (32 bytes hex-encoded via bin2hex).
	 */
	public function register_rewrite_rules() {
		add_rewrite_rule(
			'^betaling/([a-f0-9]{64})$',
			'index.php?rondo_payment_token=$matches[1]',
			'top'
		);
	}

	/**
	 * Add the payment token query var to WordPress.
	 *
	 * @param array $vars Existing query vars.
	 * @return array Query vars with rondo_payment_token added.
	 */
	public function add_query_vars( $vars ) {
		$vars[] = 'rondo_payment_token';
		return $vars;
	}

	/**
	 * Main request dispatcher — handles both GET and POST for /betaling/{token}.
	 *
	 * Fires at template_redirect priority 0, before the React SPA catch-all at
	 * priority 1. Always exits after rendering to prevent the SPA from firing.
	 */
	public function handle_request() {
		$token = get_query_var( 'rondo_payment_token' );
		if ( empty( $token ) ) {
			return; // Not our request.
		}

		// Sanitize: lowercase, strip non-alphanumeric.
		$token = sanitize_key( $token );

		// Look up the invoice by token.
		$invoice_id = self::get_invoice_by_token( $token );
		if ( $invoice_id === null ) {
			$this->render_error( 'Betaallink niet gevonden of verlopen.' );
			exit;
		}

		// Cancelled (vervallen) invoices no longer need to be paid — block both GET and POST.
		if ( get_post_status( $invoice_id ) === 'rondo_cancelled' ) {
			$this->render_error( 'Deze factuur is vervallen en hoeft niet meer betaald te worden.' );
			exit;
		}

		// Show success page if Mollie redirected back with ?betaald=1.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['betaald'] ) && $_GET['betaald'] === '1' ) {
			$this->render_success_page( $invoice_id );
			exit;
		}

		// Handle form submission (plan selection).
		if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
			$this->handle_plan_selection( $invoice_id, $token );
			return; // handle_plan_selection manages its own exit.
		}

		// Default: render the plan selection page.
		$this->render_page( $invoice_id, $token );
		exit;
	}

	/**
	 * Generate a secure token for an invoice and set the payment_link canonical field.
	 *
	 * Called by Phase 196 bulk invoice creation when generating membership invoices.
	 * Sets both _payment_token post meta (for token lookup) and the payment_link
	 * canonical field (so InvoiceEmailSender can include the URL via {betaallink}).
	 *
	 * @param int $invoice_id Invoice post ID.
	 * @return string The 64-character hex token.
	 */
	public static function generate_token( int $invoice_id ): string {
		$token = bin2hex( random_bytes( self::TOKEN_LENGTH ) );
		update_post_meta( $invoice_id, self::TOKEN_META_KEY, $token );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', home_url( '/betaling/' . $token ) );
		return $token;
	}

	/**
	 * Look up an invoice post by its payment token.
	 *
	 * @param string $token The 64-character hex payment token.
	 * @return int|null Invoice post ID, or null if not found.
	 */
	public static function get_invoice_by_token( string $token ): ?int {
		$posts = get_posts(
			[
				'post_type'      => 'rondo_invoice',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => [
					[
						'key'   => self::TOKEN_META_KEY,
						'value' => $token,
					],
				],
			]
		);

		return $posts[0] ?? null;
	}

	/**
	 * Render the invoice details and plan selection page (GET handler).
	 *
	 * Outputs a standalone mobile-first HTML page with inline CSS.
	 * No external dependencies, no wp_head(), no WordPress template.
	 *
	 * @param int    $invoice_id Invoice post ID.
	 * @param string $token      Payment token (used in form hidden field for CSRF).
	 */
	private function render_page( int $invoice_id, string $token ) {
		// Read invoice data.
		$invoice_number = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_number' );
		$total_amount   = (float) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'total_amount' );
		$person_id      = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'person' );
		$person_name    = $person_id ? get_the_title( $person_id ) : '';

		// Derive season from invoice creation date.
		$invoice_date = get_the_date( 'Y-m-d', $invoice_id );
		$season       = SeasonKey::current( $invoice_date );

		// Read installment admin fee.
		$admin_fee = FeeServices::settings()->get_installment_admin_fee( $season );

		// Read installment plan toggles for this season.
		$plan_3_enabled = FeeServices::settings()->get_installment_plan_3_enabled( $season );
		$plan_8_enabled = FeeServices::settings()->get_installment_plan_8_enabled( $season );

		// Per-invoice override: if installments disabled, hide both plans.
		if ( get_post_meta( $invoice_id, '_disable_installments', true ) ) {
			$plan_3_enabled = false;
			$plan_8_enabled = false;
		}

		// Calculate available payment dates (23rd of each month through April).
		$today            = current_time( 'Y-m-d' );
		$available_dates  = self::get_available_payment_dates( $today, $season );
		$max_installments = count( $available_dates );

		// Hide plans that don't fit within available dates.
		$plan_3_visible = $plan_3_enabled && $max_installments >= 3;

		$large_count = min( 8, $max_installments );
		// Keep existing behavior (4..8 dynamic) and additionally allow a late-season 2-installment fallback.
		$large_plan_visible = $plan_8_enabled && ( $large_count > 3 || $large_count === 2 );

		// Calculate per-plan amounts.
		$amount_3 = round( $total_amount / 3, 2 ) + $admin_fee;
		$total_3  = round( $total_amount / 3, 2 ) * 3 + $admin_fee * 3;

		$amount_large = $large_plan_visible ? round( $total_amount / $large_count, 2 ) + $admin_fee : 0;
		$total_large  = $large_plan_visible ? round( $total_amount / $large_count, 2 ) * $large_count + $admin_fee * $large_count : 0;

		$branding = $this->get_club_branding();

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );

		$this->render_html_header(
			'Betaling — ' . esc_html( $branding['name'] ),
			$branding['accent_color'],
			$branding['accent_background_color'],
			$branding['logo_url']
		);
		?>

<div class="container">
	<!-- Header -->
		<?php $this->render_header_card( 'Contributie betalen' ); ?>

	<!-- Invoice summary -->
	<div class="card">
		<h2>Factuuroverzicht</h2>
		<table class="invoice-table">
			<tr>
				<th>Lid</th>
				<td><?php echo esc_html( $person_name ); ?></td>
			</tr>
			<tr>
				<th>Factuur</th>
				<td><?php echo esc_html( $invoice_number ); ?></td>
			</tr>
			<tr>
				<th>Seizoen</th>
				<td><?php echo esc_html( $season ); ?></td>
			</tr>
			<tr>
				<th>Totaalbedrag</th>
				<td class="amount"><?php echo esc_html( $this->format_currency( $total_amount ) ); ?></td>
			</tr>
		</table>
	</div>

	<!-- Plan selection -->
	<div class="card">
		<h2>Kies je betaalwijze</h2>

		<!-- Volledig betalen -->
		<form method="POST" class="plan-form">
			<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
			<input type="hidden" name="plan" value="full">
			<div class="plan-option">
				<div class="plan-title">Volledig betalen</div>
				<div class="plan-amount"><?php echo esc_html( $this->format_currency( $total_amount ) ); ?></div>
				<div class="plan-detail">Eenmalige betaling, geen extra kosten</div>
				<button type="submit" class="btn btn-primary">Volledig betalen</button>
			</div>
		</form>

		<?php if ( $plan_3_visible ) : ?>
		<!-- 3 termijnen -->
		<form method="POST" class="plan-form">
			<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
			<input type="hidden" name="plan" value="quarterly_3">
			<div class="plan-option">
				<div class="plan-title">3 termijnen</div>
				<div class="plan-amount"><?php echo esc_html( $this->format_currency( $amount_3 ) ); ?> <span class="plan-period">per termijn</span></div>
				<?php if ( $admin_fee > 0 ) : ?>
				<div class="plan-detail">
					Inclusief <?php echo esc_html( $this->format_currency( $admin_fee ) ); ?> administratiekosten per termijn<br>
					Totaal: <?php echo esc_html( $this->format_currency( $total_3 ) ); ?>
				</div>
				<?php else : ?>
				<div class="plan-detail">Totaal: <?php echo esc_html( $this->format_currency( $total_3 ) ); ?></div>
				<?php endif; ?>
				<button type="submit" class="btn btn-secondary">Betaal in 3 termijnen</button>
			</div>
		</form>
		<?php endif; ?>

		<?php if ( $large_plan_visible ) : ?>
		<!-- <?php echo (int) $large_count; ?> termijnen -->
		<form method="POST" class="plan-form">
			<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
			<input type="hidden" name="plan" value="monthly_8">
			<div class="plan-option">
				<div class="plan-title"><?php echo (int) $large_count; ?> termijnen</div>
				<div class="plan-amount"><?php echo esc_html( $this->format_currency( $amount_large ) ); ?> <span class="plan-period">per termijn</span></div>
				<?php if ( $admin_fee > 0 ) : ?>
				<div class="plan-detail">
					Inclusief <?php echo esc_html( $this->format_currency( $admin_fee ) ); ?> administratiekosten per termijn<br>
					Totaal: <?php echo esc_html( $this->format_currency( $total_large ) ); ?>
				</div>
				<?php else : ?>
				<div class="plan-detail">Totaal: <?php echo esc_html( $this->format_currency( $total_large ) ); ?></div>
				<?php endif; ?>
				<button type="submit" class="btn btn-secondary">Betaal in <?php echo (int) $large_count; ?> termijnen</button>
			</div>
		</form>
		<?php endif; ?>

	</div>
</div>

		<?php
		$this->render_html_footer();
	}

	/**
	 * Render the success page after Mollie redirects back with ?betaald=1.
	 *
	 * @param int $invoice_id Invoice post ID.
	 */
	private function render_success_page( int $invoice_id ) {
		$invoice_number = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_number' );
		$total_amount   = (float) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'total_amount' );
		$person_id      = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'person' );
		$person_name    = $person_id ? get_the_title( $person_id ) : '';

		$invoice_date = get_the_date( 'Y-m-d', $invoice_id );
		$season       = SeasonKey::current( $invoice_date );

		$branding = $this->get_club_branding();

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );

		$this->render_html_header(
			'Betaling ontvangen — ' . esc_html( $branding['name'] ),
			$branding['accent_color'],
			$branding['accent_background_color'],
			$branding['logo_url']
		);
		?>

<div class="container">
	<!-- Header -->
		<?php $this->render_header_card( 'Betaling' ); ?>

	<!-- Success message -->
	<div class="card success-card">
		<div class="success-icon" aria-hidden="true">&#10003;</div>
		<h2>Betaling geregistreerd</h2>
		<p>Uw betaling is verwerkt. U ontvangt een bevestiging per e-mail.</p>
	</div>

	<!-- Invoice summary for reference -->
	<div class="card">
		<h2>Factuuroverzicht</h2>
		<table class="invoice-table">
			<tr>
				<th>Lid</th>
				<td><?php echo esc_html( $person_name ); ?></td>
			</tr>
			<tr>
				<th>Factuur</th>
				<td><?php echo esc_html( $invoice_number ); ?></td>
			</tr>
			<tr>
				<th>Seizoen</th>
				<td><?php echo esc_html( $season ); ?></td>
			</tr>
			<tr>
				<th>Totaalbedrag</th>
				<td class="amount"><?php echo esc_html( $this->format_currency( $total_amount ) ); ?></td>
			</tr>
		</table>
	</div>
</div>

		<?php
		$this->render_html_footer();
	}

	/**
	 * Get club name, logo URL, and accent color from FinanceConfig.
	 *
	 * @return array{name: string, logo_url: string, accent_color: string, accent_background_color: string} Club branding.
	 */
	private function get_club_branding(): array {
		return \Rondo\Pages\PublicPageChrome::branding();
	}

	/**
	 * Render the header card with club logo and name.
	 *
	 * @param string $heading Page heading text.
	 */
	private function render_header_card( string $heading ) {
		\Rondo\Pages\PublicPageChrome::header_card( $heading );
	}


	/**
	 * Render a Dutch error page and set appropriate HTTP status.
	 *
	 * @param string $message Dutch error message to display.
	 */
	private function render_error( string $message ) {
		status_header( 404 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );

		$branding = $this->get_club_branding();
		$this->render_html_header(
			'Fout — ' . esc_html( $branding['name'] ),
			$branding['accent_color'],
			$branding['accent_background_color'],
			$branding['logo_url']
		);
		?>

<div class="container">
		<?php $this->render_header_card( 'Betaling' ); ?>
	<div class="card error-card">
		<h2>Betaallink niet gevonden</h2>
		<p><?php echo esc_html( $message ); ?></p>
		<p class="error-hint">Controleer of u de juiste link heeft gebruikt.</p>
	</div>
</div>

		<?php
		$this->render_html_footer();
	}

	/**
	 * Handle plan selection form submission (POST handler).
	 *
	 * Validates CSRF token, validates plan choice, checks idempotency,
	 * stores installment meta, creates Mollie payment, and redirects to checkout.
	 *
	 * @param int    $invoice_id Invoice post ID.
	 * @param string $token      Payment token from URL (used for CSRF validation).
	 */
	private function handle_plan_selection( int $invoice_id, string $token ) {
		// CSRF check: submitted token must match URL token.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$submitted_token = sanitize_key( $_POST['token'] ?? '' );
		if ( $submitted_token !== $token ) {
			$this->render_error( 'Ongeldige aanvraag.' );
			exit;
		}

		// Validate plan.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$plan          = sanitize_key( $_POST['plan'] ?? '' );
		$allowed_plans = [ 'full', 'quarterly_3', 'monthly_8' ];
		if ( ! in_array( $plan, $allowed_plans, true ) ) {
			$this->render_error( 'Ongeldige keuze.' );
			exit;
		}

		$invoice_date     = get_the_date( 'Y-m-d', $invoice_id );
		$invoice_season   = SeasonKey::current( $invoice_date );
		$available_dates  = self::get_available_payment_dates( current_time( 'Y-m-d' ), $invoice_season );
		$max_installments = count( $available_dates );

		// Check if selected installment plan is enabled and currently available.
		if ( $plan === 'quarterly_3' || $plan === 'monthly_8' ) {
			if ( $plan === 'quarterly_3' && ! FeeServices::settings()->get_installment_plan_3_enabled( $invoice_season ) ) {
				$this->render_error( 'Dit betalingsplan is niet beschikbaar.' );
				exit;
			}

			if ( $plan === 'monthly_8' && ! FeeServices::settings()->get_installment_plan_8_enabled( $invoice_season ) ) {
				$this->render_error( 'Dit betalingsplan is niet beschikbaar.' );
				exit;
			}

			if ( $plan === 'quarterly_3' && $max_installments < 3 ) {
				$this->render_error( 'Dit betalingsplan is niet beschikbaar.' );
				exit;
			}

			if ( $plan === 'monthly_8' ) {
				$large_count = min( 8, $max_installments );
				if ( ! ( $large_count > 3 || $large_count === 2 ) ) {
					$this->render_error( 'Dit betalingsplan is niet beschikbaar.' );
					exit;
				}
			}
		}

		// Per-invoice override: reject installment plan if disabled for this invoice.
		if ( ( $plan === 'quarterly_3' || $plan === 'monthly_8' ) && get_post_meta( $invoice_id, '_disable_installments', true ) ) {
			$this->render_error( 'Termijnbetaling is niet beschikbaar voor deze factuur.' );
			exit;
		}

		$total     = (float) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'total_amount' );
		$admin_fee = 0.0;
		$due_dates = [];
		$count     = 1;
		if ( $plan === 'quarterly_3' ) {
			$count     = 3;
			$due_dates = self::calculate_installment_due_dates( 3, $available_dates, true );
		} elseif ( $plan === 'monthly_8' ) { // Actual count is capped at the available dates.
			$count     = min( 8, count( $available_dates ) );
			$due_dates = self::calculate_installment_due_dates( $count, $available_dates );
		}
		if ( $plan !== 'full' ) {
			$admin_fee = (float) FeeServices::settings()->get_installment_admin_fee( $invoice_season );
		}

		$checkout_url = self::start_plan( $invoice_id, $plan, $this->installment_schedule( $count, $total, $admin_fee, $due_dates ) );

		if ( $checkout_url === true ) {
			$this->render_success_page( $invoice_id );
			exit;
		}
		if ( is_wp_error( $checkout_url ) ) {
			$this->render_error( 'Betaling aanmaken mislukt. Probeer het later opnieuw.' );
			exit;
		}

		wp_redirect( $checkout_url );
		exit;
	}

	/**
	 * Switch an invoice to a payment plan and get the checkout URL of its first installment.
	 *
	 * Nothing is replaced once a payment has been made: earlier links are first checked with
	 * Mollie, because a payment can arrive before its webhook does.
	 *
	 * @param array<int, array<string, mixed>> $schedule Installment meta by number, see installment_schedule().
	 * @return string|true|\WP_Error Checkout URL, or true when a payment was already made.
	 */
	public static function start_plan( int $invoice_id, string $plan, array $schedule ) {
		return MolliePaymentLinks::locked(
			$invoice_id,
			static function () use ( $invoice_id, $plan, $schedule ) {
				$paid = static fn() => get_post_status( $invoice_id ) === 'rondo_paid'
					|| MolliePaymentLinks::has_paid_installment( $invoice_id );
				if ( $paid() ) {
					return true;
				}
				$synced = ( new MollieWebhook() )->sync_open_links( $invoice_id );
				if ( $synced ) {
					return $synced;
				}

				if ( ! self::has_schedule( $invoice_id, $plan, $schedule ) ) {
					if ( ! self::clear_plan( $invoice_id ) ) {
						return new \WP_Error( 'mollie_archive_failed', 'De vorige betaallink kon niet worden gesloten.' );
					}
					update_post_meta( $invoice_id, '_installment_plan', $plan );
					update_post_meta( $invoice_id, '_installment_count', count( $schedule ) );
					foreach ( $schedule as $n => $values ) {
						foreach ( $values as $key => $value ) {
							update_post_meta( $invoice_id, '_installment_' . $n . '_' . $key, $value );
						}
						update_post_meta( $invoice_id, '_installment_' . $n . '_status', 'pending' );
					}
				}

				return InstallmentPaymentService::create_payment( $invoice_id, 1 );
			}
		);
	}

	/** Whether this exact plan is already in place, for example after a double click. */
	private static function has_schedule( int $invoice_id, string $plan, array $schedule ): bool {
		if ( get_post_meta( $invoice_id, '_installment_plan', true ) !== $plan
			|| (int) get_post_meta( $invoice_id, '_installment_count', true ) !== count( $schedule ) ) {
			return false;
		}
		foreach ( $schedule as $n => $values ) {
			foreach ( $values as $key => $value ) {
				if ( (string) get_post_meta( $invoice_id, '_installment_' . $n . '_' . $key, true ) !== (string) $value ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Close the open links of the current plan and remove the plan.
	 *
	 * @return bool False, with the plan untouched, when a link could not be closed.
	 */
	public static function clear_plan( int $invoice_id ): bool {
		if ( ! MolliePaymentLinks::retire_all( $invoice_id ) ) {
			return false;
		}
		for ( $n = MolliePaymentLinks::installment_limit( $invoice_id ); $n > 0; $n-- ) {
			foreach ( [ 'amount', 'admin_fee', 'status', 'due_date', 'sent_at', 'reminder_1_sent_at', 'reminder_2_sent_at' ] as $key ) {
				delete_post_meta( $invoice_id, '_installment_' . $n . '_' . $key );
			}
		}
		delete_post_meta( $invoice_id, '_installment_plan' );
		delete_post_meta( $invoice_id, '_installment_count' );
		return true;
	}

	/**
	 * Divide the invoice total over installments.
	 *
	 * The last installment takes the rounding remainder, so amounts sum exactly to the total.
	 *
	 * @param int               $count     Total number of installments.
	 * @param float             $total     Invoice total amount.
	 * @param float             $admin_fee Per-installment administration fee.
	 * @param array<int,string> $due_dates Map of installment number => Y-m-d due date.
	 * @return array<int, array<string, mixed>> Installment meta by number.
	 */
	private function installment_schedule( int $count, float $total, float $admin_fee, array $due_dates ): array {
		$base_amount = round( $total / $count, 2 );
		$schedule    = [];
		for ( $n = 1; $n <= $count; $n++ ) {
			$schedule[ $n ] = [
				'amount'    => $n === $count ? round( $total - $base_amount * ( $count - 1 ), 2 ) : $base_amount,
				'admin_fee' => $admin_fee,
			];
			if ( isset( $due_dates[ $n ] ) ) {
				$schedule[ $n ]['due_date'] = $due_dates[ $n ];
			}
		}
		return $schedule;
	}

	/**
	 * Get all available payment dates (23rd of each month) from a reference date through April.
	 *
	 * Returns Y-m-d strings for each 23rd that is on or after $from_date, up to and
	 * including April 23rd of the season's end year.
	 *
	 * @param string $from_date Reference date in Y-m-d format (typically today).
	 * @param string $season    Season key in 'YYYY-YYYY' format.
	 * @return string[] Array of Y-m-d date strings.
	 */
	public static function get_available_payment_dates( string $from_date, string $season ): array {
		$end_year  = (int) substr( $season, 5, 4 );
		$last_date = sprintf( '%04d-04-23', $end_year );

		$from_day   = (int) substr( $from_date, 8, 2 );
		$from_month = (int) substr( $from_date, 5, 2 );
		$from_year  = (int) substr( $from_date, 0, 4 );

		// Start from 23rd of current month if not yet passed, else next month.
		if ( $from_day <= 23 ) {
			$month = $from_month;
			$year  = $from_year;
		} else {
			$month = $from_month + 1;
			$year  = $from_year;
			if ( $month > 12 ) {
				$month = 1;
				++$year;
			}
		}

		$dates = [];
		while ( true ) {
			$date = sprintf( '%04d-%02d-23', $year, $month );
			if ( $date > $last_date ) {
				break;
			}
			$dates[] = $date;
			++$month;
			if ( $month > 12 ) {
				$month = 1;
				++$year;
			}
		}

		return $dates;
	}

	/**
	 * Select due dates for installments from available payment dates.
	 *
	 * For 3 installments with more dates available, evenly spaces them across
	 * the pool (first, middle, last). For other counts, takes sequential dates.
	 *
	 * @param int      $count           Number of installments.
	 * @param string[] $available_dates  Available payment dates (from get_available_payment_dates).
	 * @param bool     $evenly_spaced   Whether to evenly space across available dates.
	 * @return array<int, string> Map of installment number (1-based) => Y-m-d due date.
	 */
	private static function calculate_installment_due_dates( int $count, array $available_dates, bool $evenly_spaced = false ): array {
		$total_available = count( $available_dates );
		if ( $total_available === 0 || $count < 1 ) {
			return [];
		}

		$due_dates = [];

		if ( $evenly_spaced && $count < $total_available ) {
			for ( $i = 0; $i < $count; $i++ ) {
				$index               = ( $count === 1 ) ? 0 : (int) round( $i * ( $total_available - 1 ) / ( $count - 1 ) );
				$due_dates[ $i + 1 ] = $available_dates[ $index ];
			}
		} else {
			$max_dates = min( $count, $total_available );
			for ( $i = 0; $i < $max_dates; $i++ ) {
				$due_dates[ $i + 1 ] = $available_dates[ $i ];
			}
		}

		return $due_dates;
	}

	/**
	 * Render the HTML header with inline CSS for the standalone payment page.
	 *
	 * Mobile-first design with 16px input font-size to prevent iOS auto-zoom.
	 * No external CSS/JS dependencies — fully self-contained.
	 *
	 * @param string $title        Page title for the <title> tag.
	 * @param string $accent_color            Hex accent color for primary buttons (default #0891b2).
	 * @param string $accent_background_color Hex accent background color (default #f8fafc).
	 * @param string $logo_url                URL to club logo for favicon (optional).
	 */
	private function render_html_header(
		string $title,
		string $accent_color = '#0891b2',
		string $accent_background_color = '#f8fafc',
		string $logo_url = ''
	) {
		\Rondo\Pages\PublicPageChrome::header( $title, $accent_color, $accent_background_color, $logo_url );
	}

	/**
	 * Render the closing HTML tags.
	 */
	private function render_html_footer() {
		\Rondo\Pages\PublicPageChrome::footer();
	}


	/**
	 * Format a currency amount in Dutch style.
	 *
	 * @param float $amount Amount to format.
	 * @return string Dutch-formatted currency string (e.g., "€ 12,50").
	 */
	private function format_currency( float $amount ): string {
		return '€ ' . number_format( $amount, 2, ',', '.' );
	}
}
