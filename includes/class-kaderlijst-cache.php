<?php
/** Decides when the cached Kaderlijst (staff roster) must be rebuilt. */

namespace Rondo\Teams;

final class KaderlijstCache {
	/** A generation in the cache key works with database transients and object caches alike. */
	private const OPTION = 'rondo_kaderlijst_cache_generation';

	/**
	 * Person fields (storage names, repeaters without row numbers) that the
	 * Kaderlijst never reads. Any other key, also an unknown one, rebuilds it, so
	 * only add a field here when neither the selection nor the response uses it.
	 */
	private const UNUSED = [
		'addresses',
		'bank_account_holder',
		'betaalde_vrijwilliger',
		'birthdate',
		'company_name',
		'datum-foto',
		'datum-iva',
		'datum-overlijden',
		'datum-vog',
		'financiele-blokkade',
		'freescout-id',
		'gender',
		'huidig-vrijwilliger',
		'iban',
		'invoice_address',
		'invoice_attention',
		'is_sponsor',
		'isparent',
		'iva-approved',
		'iva-certificaat',
		'knvb-id',
		'lid-sinds',
		'lid-tot',
		'match_compensation_agreements',
		'nickname',
		'nikki-contributie-status',
		'nmbrs_name',
		'onboarding-email-lid-sent',
		'onboarding-email-vrijwilliger-sent',
		'person_type',
		'photo_gallery',
		'planner_excluded',
		'planner_excluded_since',
		'planner_exclusion_reason',
		'pronouns',
		'relationships',
		'role_engagements',
		'spelactiviteit',
		'sponsit_contact_id',
		'sponsit_person_id',
		'sponsor_pass_variant',
		'type-lid',
		'vergoeding_reden',
		'vergoeding_tot',
		'vog_email_sent_date',
		'vog_justis_submitted_date',
		'vog_reminder_sent_date',
		'volunteer_duty_credits',
		'vrijgesteld_handmatig',
		'vrijstelling_reden',
		'vrijstelling_seizoen',
		'vrijwilliger-sinds',
		'wacht_op_overschrijving',
	];

	public static function register_hooks(): void {
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
			add_action( $hook, [ self::class, 'on_meta_change' ], 10, 3 );
		}
	}

	/** Part of every cache key. Read it before building, so a write meanwhile wins. */
	public static function generation(): string {
		return (string) get_option( self::OPTION, '1' );
	}

	/** Make every scope's cached roster unreachable. */
	public static function invalidate(): void {
		update_option( self::OPTION, wp_generate_uuid4(), false );
	}

	/** Runs after each stored change, whoever made it. Bulk deletes by key have no post ID. */
	public static function on_meta_change( $meta_ids, $post_id, $key ): void {
		if ( self::uses( (string) $key ) && ( ! $post_id || get_post_type( $post_id ) === 'person' ) ) {
			self::invalidate();
		}
	}

	private static function uses( string $key ): bool {
		// Private rows: field references, indexes, sync state. No roster field has one.
		if ( str_starts_with( $key, '_' ) || str_starts_with( $key, 'rondo_fee_cache_' ) ) {
			return false;
		}
		return ! in_array( preg_replace( '/_[0-9]+_.+$/D', '', $key ), self::UNUSED, true );
	}
}
