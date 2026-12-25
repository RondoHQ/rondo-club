<?php
/**
 * VolunteerCacheInvalidator
 *
 * Decides which writes make the cached results derived from people unusable: volunteer
 * eligibility, exemptions, obligation progress, relationship quality, role engagements,
 * members without e-mail address and required VOGs.
 *
 * @package Rondo\Volunteer
 */

namespace Rondo\Volunteer;

use Rondo\Core\PersonDerivedCache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VolunteerCacheInvalidator {

	/** Work history points to teams and committees; results contain their type, status and name. */
	private const POST_TYPES = [ 'person', 'team', 'commissie' ];

	/**
	 * Person metadata that none of these results read.
	 *
	 * Everything else invalidates, so a new or unknown field can cost a recalculation but never
	 * leaves an outdated result. Only add a key here after checking every result named above.
	 */
	private const UNRELATED_PERSON_META = [
		'_edit_last',
		'_edit_lock',
		'_family_discount_position',
		'_family_discount_rate',
		'_rondo_inactive_emails',
		'_rondo_membership_pass_version',
		'_rondo_volunteer_start_date',
		'_rondo_wp_user_id',
		'_thumbnail_id',
		'bank_account_holder',
		'company_name',
		'datum-foto',
		'datum-iva',
		'datum-vog',
		'financiele-blokkade',
		'freescout-id',
		'gender',
		'iban',
		'invoice_address',
		'invoice_attention',
		'iva-approved',
		'iva-certificaat',
		'mobile_1',
		'mobile_2',
		'nickname',
		'nikki-contributie-status',
		'nmbrs_name',
		'onboarding-email-lid-sent',
		'onboarding-email-vrijwilliger-sent',
		'photo_gallery',
		'planner_excluded',
		'planner_excluded_since',
		'planner_exclusion_reason',
		'pronouns',
		'sponsit_contact_id',
		'sponsit_person_id',
		'sponsor_pass_variant',
		'telephone_1',
		'telephone_2',
		'vergoeding_reden',
		'vog_email_sent_date',
		'vog_justis_submitted_date',
		'vog_reminder_sent_date',
		'vrijstelling_reden',
	];

	/** Calculated contribution per season. */
	private const FEE_CACHE_PREFIX = 'rondo_fee_cache_';

	/** Metadata hooks cover every route: screens, REST, synchronisation, imports, merges and direct writes. */
	public function __construct() {
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
			add_action( $hook, [ $this, 'meta_changed' ], 10, 3 );
		}
		add_action( 'save_post', [ $this, 'post_saved' ], 10, 3 );
		add_action( 'post_updated', [ $this, 'post_updated' ], 10, 3 );
		add_action( 'transition_post_status', [ $this, 'status_changed' ], 10, 3 );
		add_action( 'deleted_post', [ $this, 'post_deleted' ], 10, 2 );
	}

	/** WordPress passes no post when it removes a key from all posts at once. */
	public function meta_changed( $meta_id, $post_id, $key ): void {
		$type = $post_id ? get_post_type( (int) $post_id ) : false;
		if ( ( ! $post_id || $type === 'person' ) && ! self::is_unrelated( (string) $key ) ) {
			$this->invalidate();
		}
		if ( ! $post_id || $type === 'dienst_shift' ) {
			VolunteerObligationCalculator::invalidate_cache();
		}
	}

	public function post_saved( $post_id, $post, $update ): void {
		if ( ! $update ) {
			$this->invalidate_for( $post->post_type );
		}
	}

	/** Saving a record only to touch its modification date changes no result. */
	public function post_updated( $post_id, $after, $before ): void {
		$ignored = array_flip( [ 'post_modified', 'post_modified_gmt', 'guid', 'comment_count', 'filter' ] );
		$after   = array_diff_key( get_object_vars( $after ), $ignored );
		$before  = array_diff_key( get_object_vars( $before ), $ignored );
		if ( $after != $before ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- numbers are strings after a fresh read.
			$this->invalidate_for( $before['post_type'], $after['post_type'] );
		}
	}

	public function status_changed( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status ) {
			$this->invalidate_for( $post->post_type );
		}
	}

	public function post_deleted( $post_id, $post ): void {
		$this->invalidate_for( $post->post_type );
	}

	private function invalidate_for( string ...$post_types ): void {
		if ( array_intersect( $post_types, self::POST_TYPES ) ) {
			$this->invalidate();
		}
		if ( in_array( 'dienst_shift', $post_types, true ) ) {
			VolunteerObligationCalculator::invalidate_cache();
		}
	}

	private function invalidate(): void {
		PersonDerivedCache::invalidate();
		\Rondo\VOG\VOGRequirement::invalidate_cache();
	}

	/** A field and the reference row that is stored with it are judged alike. */
	private static function is_unrelated( string $key ): bool {
		return str_starts_with( $key, self::FEE_CACHE_PREFIX )
			|| in_array( $key, self::UNRELATED_PERSON_META, true )
			|| ( str_starts_with( $key, '_' ) && in_array( substr( $key, 1 ), self::UNRELATED_PERSON_META, true ) );
	}
}
