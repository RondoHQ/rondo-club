<?php
/**
 * Resolve which current volunteers require a VOG for at least one active role.
 *
 * @package Rondo\VOG
 */

namespace Rondo\VOG;

use Rondo\Core\VolunteerStatus;
use Rondo\Fields\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role-aware VOG requirement resolver.
 */
class VOGRequirement {

	/** Cached list of people for the filtered VOG overviews. */
	private const CACHE_GROUP = 'rondo_vog_required';

	/**
	 * Return all current volunteers who need a VOG for at least one active role.
	 *
	 * @return int[] Person post IDs.
	 */
	public static function get_required_person_ids(): array {
		$key      = 'ids_' . get_current_user_id();
		$salt     = [ wp_cache_get_last_changed( self::CACHE_GROUP ), current_time( 'Ymd' ) ];
		$filtered = has_filter( 'get_post_metadata' );
		$cached   = $filtered ? false : wp_cache_get_salted( $key, self::CACHE_GROUP, $salt );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$person_ids = get_posts(
			[
				'post_type'      => 'person',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => 'huidig-vrijwilliger',
				'meta_value'     => '1',
			]
		);

		$required   = [];
		$rules      = self::rules();
		$histories  = [];
		$legacy_ids = [];
		$columns    = [ 'team', 'entity_type', 'start_date', 'end_date', 'is_current', 'job_title' ];
		foreach ( \Rondo\Core\WorkHistory::positions_by_person( $person_ids, $columns ) as $person_id => $history ) {
			if ( ! is_array( $history ) || ! $history ) {
				continue;
			}
			$histories[ $person_id ] = $history;
			foreach ( $history as $position ) {
				if ( ! empty( $position['team'] ) && ! in_array( $position['entity_type'] ?? '', [ 'team', 'commissie' ], true ) ) {
					$legacy_ids[] = (int) $position['team'];
				}
			}
		}
		if ( $legacy_ids ) {
			_prime_post_caches( array_unique( $legacy_ids ), false, false );
		}
		foreach ( $histories as $person_id => $history ) {
			if ( self::matches_rules( $history, $rules ) ) {
				$required[] = (int) $person_id;
			}
		}

		if ( ! $filtered ) {
			wp_cache_set_salted( $key, $required, self::CACHE_GROUP, $salt, HOUR_IN_SECONDS );
		}

		return $required;
	}

	/**
	 * Check whether one person needs a VOG for an active volunteer role.
	 */
	public static function is_required( int $person_id ): bool {
		$history = Fields::get_for_post( $person_id, 'work_history' );
		return is_array( $history ) && self::matches_rules( $history, self::rules() );
	}

	private static function rules(): array {
		$exempt_roles      = array_map( 'strval', VOGEmail::get_exempt_roles() );
		$exempt_commissies = array_map( 'intval', ( new VOGEmail() )->get_exempt_commissies() );
		$excluded_roles    = array_map( 'strval', VolunteerStatus::get_excluded_roles() );
		$player_roles      = array_map( 'strval', VolunteerStatus::get_player_roles() );

		return [ $exempt_roles, $exempt_commissies, $excluded_roles, $player_roles ];
	}

	private static function matches_rules( array $work_history, array $rules ): bool {
		[ $exempt_roles, $exempt_commissies, $excluded_roles, $player_roles ] = $rules;
		foreach ( $work_history as $position ) {
			if ( ! is_array( $position ) || ! VolunteerStatus::is_position_current( $position ) ) {
				continue;
			}

			$job_title = trim( (string) ( $position['job_title'] ?? '' ) );
			if ( in_array( $job_title, $excluded_roles, true ) || in_array( $job_title, $exempt_roles, true ) ) {
				continue;
			}

			$team_id     = (int) ( $position['team'] ?? 0 );
			$entity_type = self::resolve_entity_type( $position, $team_id );

			if ( $entity_type === 'commissie' ) {
				if ( $team_id > 0 && in_array( $team_id, $exempt_commissies, true ) ) {
					continue;
				}

				return true;
			}

			if ( $entity_type === 'team' && $job_title !== '' && ! in_array( $job_title, $player_roles, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remove cached requirement results after person or VOG-setting changes.
	 */
	public static function invalidate_cache(): void {
		wp_cache_set_last_changed( self::CACHE_GROUP );
	}

	/**
	 * Resolve legacy work-history rows whose entity type is still empty.
	 *
	 * @param array $position Work-history row.
	 * @param int   $team_id  Linked team or commissie post ID.
	 */
	private static function resolve_entity_type( array $position, int $team_id ): string {
		$entity_type = (string) ( $position['entity_type'] ?? '' );
		if ( in_array( $entity_type, [ 'team', 'commissie' ], true ) ) {
			return $entity_type;
		}

		if ( $team_id <= 0 ) {
			return '';
		}

		$post_type = get_post_type( $team_id );
		return in_array( $post_type, [ 'team', 'commissie' ], true ) ? $post_type : '';
	}
}
