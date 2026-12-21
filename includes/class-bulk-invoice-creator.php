<?php
/**
 * Bulk Invoice Creator
 *
 * Handles async bulk membership invoice creation via WP-Cron batch processing.
 * Processes members in batches of 50 to avoid PHP timeouts on large clubs.
 *
 * @package Rondo\Finance
 */

namespace Rondo\Finance;

use Rondo\Fees\FeeServices;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bulk Invoice Creator class.
 *
 * Manages a single job state stored in WordPress options.
 * One active job can run at a time; a new start_job() call while running returns an error.
 */
class BulkInvoiceCreator {

	/**
	 * WP-Cron hook name for batch processing.
	 */
	const CRON_HOOK = 'rondo_bulk_invoice_batch';

	/**
	 * WordPress option key for job state storage.
	 */
	const JOB_OPTION = 'rondo_bulk_invoice_job';

	/**
	 * WordPress option used as an atomic batch-processing lock.
	 */
	const JOB_LOCK_OPTION = 'rondo_bulk_invoice_job_lock';

	/**
	 * Number of invoices to create per cron batch.
	 */
	const BATCH_SIZE = 50;

	/**
	 * Constructor — register cron hook.
	 */
	public function __construct() {
		add_action( self::CRON_HOOK, [ $this, 'run_batch' ] );
	}

	/**
	 * Start a bulk invoice creation job.
	 *
	 * Queries all invoice-eligible persons, saves job state, and schedules the first batch.
	 * Returns immediately — actual invoice creation happens in cron batches.
	 *
	 * @param string $season Season key in "YYYY-YYYY" format (e.g., "2025-2026").
	 * @return array|\WP_Error Job state array (without person_ids) on success, WP_Error if already running.
	 */
	public static function start_job( string $season ) {
		// Check if a job is already running.
		$existing = get_option( self::JOB_OPTION, [] );
		if ( ! empty( $existing ) && isset( $existing['status'] ) && $existing['status'] === 'running' ) {
			return new \WP_Error(
				'job_already_running',
				'Er is al een bulkfactuur job actief.',
				[ 'status' => 409 ]
			);
		}

		// Query all published person IDs.
		$query = new \WP_Query(
			[
				'post_type'        => 'person',
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			]
		);

		$published_person_ids = array_map( 'intval', $query->posts );

		// Prime all person metadata at once. The eligibility checks below use
		// canonical fields and the persisted fee cache, so this avoids a query per
		// person while keeping the job total aligned with the contributie overview.
		_prime_post_caches( $published_person_ids, false );

		$eligible_person_ids = array_values(
			array_filter(
				$published_person_ids,
				static function ( int $person_id ) use ( $season ): bool {
					$is_former = ( \Rondo\Fields\Fields::get_for_post( $person_id, 'former_member' ) === true );
					if ( $is_former && ! FeeServices::person_context()->is_former_member_in_season( $person_id, $season ) ) {
						return false;
					}

					$fee_data = FeeServices::fee_cache()->get_fee_for_person_cached( $person_id, $season );

					return is_array( $fee_data )
						&& ! empty( $fee_data['category'] )
						&& ( $fee_data['final_fee'] ?? 0 ) > 0;
				}
			)
		);
		$person_ids          = self::filter_people_without_invoice( $eligible_person_ids, $season );
		$total               = count( $person_ids );

		// Build job state.
		$state = [
			'season'      => $season,
			'status'      => 'running',
			'total'       => $total,
			'offset'      => 0,
			'created'     => 0,
			'skipped'     => 0,
			'errors'      => 0,
			'started_at'  => current_time( 'Y-m-d H:i:s' ),
			'finished_at' => null,
			'person_ids'  => $person_ids,
		];

		// Save state (autoload=false — this can be large).
		update_option( self::JOB_OPTION, $state, false );

		// Schedule first batch in 2 seconds.
		wp_schedule_single_event( time() + 2, self::CRON_HOOK );

		// Return state without person_ids (keep response small).
		$response = $state;
		unset( $response['person_ids'] );

		return $response;
	}

	/**
	 * Count people who can still receive a membership invoice for a season.
	 *
	 * @param array<int> $person_ids Invoice-eligible person IDs.
	 * @param string     $season    Season key in "YYYY-YYYY" format.
	 * @return int
	 */
	public static function count_people_without_invoice( array $person_ids, string $season ): int {
		return count( self::filter_people_without_invoice( $person_ids, $season ) );
	}

	/**
	 * Remove people who already have a membership invoice for the season.
	 *
	 * @param array<int> $person_ids Invoice-eligible person IDs.
	 * @param string     $season    Season key in "YYYY-YYYY" format.
	 * @return array<int>
	 */
	private static function filter_people_without_invoice( array $person_ids, string $season ): array {
		$person_ids = array_values( array_unique( array_filter( array_map( 'intval', $person_ids ) ) ) );
		if ( empty( $person_ids ) ) {
			return [];
		}

		$existing_invoice_ids = get_posts(
			[
				'post_type'        => 'rondo_invoice',
				'post_status'      => 'any',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_query'       => [
					'relation' => 'AND',
					[
						'key'     => 'person',
						'value'   => $person_ids,
						'compare' => 'IN',
						'type'    => 'NUMERIC',
					],
					[
						'key'   => '_invoice_season',
						'value' => $season,
					],
					[
						'key'   => 'invoice_type',
						'value' => 'membership',
					],
				],
			]
		);

		if ( empty( $existing_invoice_ids ) ) {
			return $person_ids;
		}

		$invoiced_people = [];
		$links           = \Rondo\Fields\NativeFieldStorage::read_post_columns( 'rondo_invoice', $existing_invoice_ids, [ 'person' ] );
		foreach ( $links as $link ) {
			$person_id = (int) $link['person'];
			if ( $person_id > 0 ) {
				$invoiced_people[ $person_id ] = true;
			}
		}

		return array_values(
			array_filter(
				$person_ids,
				static fn( int $person_id ): bool => ! isset( $invoiced_people[ $person_id ] )
			)
		);
	}

	/**
	 * Run one batch of invoice creation.
	 *
	 * Called by WP-Cron. Reads job state, processes BATCH_SIZE persons,
	 * updates counters, and reschedules until all persons are processed.
	 */
	public function run_batch(): void {
		if ( ! self::acquire_batch_lock() ) {
			return;
		}

		try {
			$this->process_batch();
		} finally {
			delete_option( self::JOB_LOCK_OPTION );
		}
	}

	/**
	 * Process one batch after the job lock has been acquired.
	 */
	private function process_batch(): void {
		$state = get_option( self::JOB_OPTION, [] );

		if ( empty( $state ) || ( $state['status'] ?? '' ) !== 'running' ) {
			return;
		}

		$person_ids = $state['person_ids'] ?? [];
		$offset     = (int) ( $state['offset'] ?? 0 );
		$total      = (int) ( $state['total'] ?? 0 );
		$season     = $state['season'] ?? '';

		// Slice the batch.
		$batch = array_slice( $person_ids, $offset, self::BATCH_SIZE );

		foreach ( $batch as $person_id ) {
			$result = $this->create_membership_invoice( $person_id, $season );

			if ( $result === 'created' ) {
				++$state['created'];
			} elseif ( $result === 'skipped' ) {
				++$state['skipped'];
			} else {
				++$state['errors'];
			}
		}

		// Advance offset.
		$new_offset      = $offset + count( $batch );
		$state['offset'] = $new_offset;

		if ( $new_offset >= $total ) {
			// All persons processed.
			$state['status']      = 'done';
			$state['finished_at'] = current_time( 'Y-m-d H:i:s' );
		} else {
			// Schedule next batch.
			wp_schedule_single_event( time() + 2, self::CRON_HOOK );
		}

		update_option( self::JOB_OPTION, $state, false );
	}

	/**
	 * Acquire an atomic lock so cron and REST polling cannot process the same batch.
	 */
	private static function acquire_batch_lock(): bool {
		$now = time();

		if ( add_option( self::JOB_LOCK_OPTION, $now, '', false ) ) {
			return true;
		}

		$started_at = (int) get_option( self::JOB_LOCK_OPTION, 0 );
		if ( $started_at > 0 && ( $now - $started_at ) < 300 ) {
			return false;
		}

		delete_option( self::JOB_LOCK_OPTION );

		return add_option( self::JOB_LOCK_OPTION, $now, '', false );
	}

	/**
	 * Create a membership invoice for a single person.
	 *
	 * Checks fee eligibility, idempotency, then creates a concept invoice with
	 * canonical fields, line items, season meta, and payment token.
	 *
	 * @param int    $person_id Person post ID.
	 * @param string $season    Season key in "YYYY-YYYY" format.
	 * @return string 'created', 'skipped', or 'error'.
	 */
	public function create_membership_invoice( int $person_id, string $season ): string {
		// Former members are safe to invoice only when both membership dates
		// prove that their membership overlapped the requested season.
		$is_former = ( \Rondo\Fields\Fields::get_for_post( $person_id, 'former_member' ) === true );
		if ( $is_former && ! FeeServices::person_context()->is_former_member_in_season( $person_id, $season ) ) {
			return 'skipped';
		}

		// Get fee for this person.
		$fee_data = FeeServices::fee_cache()->get_fee_for_person_cached( $person_id, $season );

		if ( $fee_data === null ) {
			return 'skipped';
		}

		// Skip zero-fee members.
		$final_fee = $fee_data['final_fee'] ?? 0;
		if ( $final_fee <= 0 ) {
			return 'skipped';
		}

		// Idempotency: check if invoice already exists for this person+season.
		$existing = get_posts(
			[
				'post_type'        => 'rondo_invoice',
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'meta_query'       => [
					'relation' => 'AND',
					[
						'key'   => 'person',
						'value' => $person_id,
					],
					[
						'key'   => '_invoice_season',
						'value' => $season,
					],
					[
						'key'   => 'invoice_type',
						'value' => 'membership',
					],
				],
			]
		);

		if ( ! empty( $existing ) ) {
			return 'skipped';
		}

		// Generate invoice number.
		$invoice_number = InvoiceNumbering::generate_next( 'membership' );

		// Create the invoice post.
		$post_id = wp_insert_post(
			[
				'post_type'   => 'rondo_invoice',
				'post_title'  => $invoice_number,
				'post_status' => 'rondo_draft',
				'post_author' => 0,
			],
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return 'error';
		}

		// Set canonical fields.
		\Rondo\Fields\Fields::update_for_post( $post_id, 'invoice_number', $invoice_number );
		\Rondo\Fields\Fields::update_for_post( $post_id, 'person', $person_id );
		\Rondo\Fields\Fields::update_for_post( $post_id, 'status', 'draft' );
		\Rondo\Fields\Fields::update_for_post( $post_id, 'invoice_type', 'membership' );
		\Rondo\Fields\Fields::update_for_post( $post_id, 'total_amount', $final_fee );

		// Look up category label for line item description.
		$categories     = FeeServices::settings()->get_categories_for_season( $season );
		$category_slug  = $fee_data['category'] ?? '';
		$category_label = $categories[ $category_slug ]['label'] ?? $category_slug;

		// Build line items with discount breakdown.
		$line_items = [
			[
				'discipline_case' => null,
				'description'     => 'Contributie ' . $season . ' - ' . $category_label,
				'amount'          => $fee_data['base_fee'],
			],
		];

		// Family discount line (only if applicable).
		$family_discount_amount = $fee_data['family_discount_amount'] ?? 0;
		if ( $family_discount_amount > 0 ) {
			$family_rate_pct = round( ( $fee_data['family_discount_rate'] ?? 0 ) * 100 );
			$line_items[]    = [
				'discipline_case' => null,
				'description'     => 'Gezinskorting (' . $family_rate_pct . '%)',
				'amount'          => -$family_discount_amount,
			];
		}

		// Pro-rata discount line (only if applicable).
		$prorata_percentage = $fee_data['prorata_percentage'] ?? 1.0;
		if ( $prorata_percentage < 1.0 ) {
			$prorata_discount_pct = round( ( 1 - $prorata_percentage ) * 100 );
			$fee_after_discount   = $fee_data['fee_after_discount'] ?? $fee_data['base_fee'];
			$prorata_discount_amt = round( $fee_after_discount - $final_fee, 2 );
			$line_items[]         = [
				'discipline_case' => null,
				'description'     => 'Instapkorting (' . $prorata_discount_pct . '%) - omdat je later in het seizoen start',
				'amount'          => -$prorata_discount_amt,
			];
		}

		\Rondo\Fields\Fields::update_for_post( $post_id, 'line_items', $line_items );

		$payment_account = FinanceServices::mollie()->get_payment_account_snapshot_for_invoice_type( 'membership' );
		if ( is_wp_error( $payment_account ) ) {
			error_log( 'Membership invoice account resolution failed for person ' . $person_id . ': ' . $payment_account->get_error_message() );
			wp_delete_post( $post_id, true );
			return 'error';
		}

		update_post_meta( $post_id, '_payment_account_id', (string) ( $payment_account['id'] ?? '' ) );
		update_post_meta( $post_id, '_payment_account_internal_name', (string) ( $payment_account['internal_name'] ?? '' ) );
		update_post_meta( $post_id, '_payment_account_account_holder', (string) ( $payment_account['account_holder'] ?? '' ) );
		update_post_meta( $post_id, '_payment_account_iban', (string) ( $payment_account['iban'] ?? '' ) );
		update_post_meta( $post_id, '_payment_account_linked_provider', (string) ( $payment_account['linked_provider'] ?? '' ) );

		// Store season meta.
		update_post_meta( $post_id, '_invoice_season', $season );

		// Generate betaling page token for the public payment page.
		PublicPaymentPage::generate_token( $post_id );

		return 'created';
	}

	/**
	 * Get current job status (without the large person_ids array).
	 *
	 * @return array Job state array, or empty array if no job has been run.
	 */
	public static function get_job_status(): array {
		$state = get_option( self::JOB_OPTION, [] );

		if ( empty( $state ) ) {
			return [];
		}

		// Remove person_ids to keep response small.
		$sanitized = $state;
		unset( $sanitized['person_ids'] );

		return $sanitized;
	}
}
