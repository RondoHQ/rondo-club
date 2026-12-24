<?php
/** Shared work-history status rules. */

namespace Rondo\Core;

use Rondo\Fields\NativeFieldStorage;
use Rondo\Fields\Registry;
use Rondo\Fields\RepeaterKeys;

class WorkHistory {

	/** Everything VolunteerStatus needs to judge whether a position is current volunteer work. */
	public const POSITION_COLUMNS = [ 'team', 'entity_type', 'start_date', 'end_date', 'is_current', 'job_title' ];

	/** Narrow the existing numeric repeater query without granting access to any candidate. */
	public static function candidates_for_teams( array $teams ): array {
		if ( ! $teams ) {
			return [];
		}
		$clauses = [
			[
				'key'     => 'work_history',
				'value'   => 0,
				'compare' => '>',
				'type'    => 'NUMERIC',
			],
		];
		if ( ! has_filter( 'get_post_metadata' ) ) {
			$clauses = [ RepeaterKeys::teams( $teams ) ];
		}
		$ids = get_posts(
			[
				'post_type'        => 'person',
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'meta_query'       => $clauses,
			]
		);
		if ( $ids ) {
			_prime_post_caches( $ids, false );
			if ( ! has_filter( 'get_post_metadata' ) ) {
				$ids = array_values(
					array_filter(
					$ids,
					static function ( $id ) {
						$count = get_post_meta( $id, 'work_history', true );
						return is_scalar( $count ) && (int) $count > 0;
					}
					)
					);
			}
		}
		return $ids;
	}

	/** Read selected position columns for a pre-scoped list, without caching partial metadata. */
	public static function positions_by_person( array $ids, array $columns ): \Generator {
		if ( ! $ids ) {
			return;
		}
		$definition = Registry::resolve( 'person', 'work_history' );
		$keys       = [ 'work_history' ];
		foreach ( $columns as $column ) {
			$keys = array_merge( $keys, RepeaterKeys::keys( 'work_history', $column ) );
		}
		$meta = count( $keys ) > 1 ? NativeFieldStorage::post_meta_snapshot( $ids, $keys ) : null;
		if ( $meta === null ) {
			update_meta_cache( 'post', $ids );
		}
		foreach ( $ids as $id ) {
			$snapshot = $meta === null ? null : ( $meta[ $id ] ?? [ 'work_history' => [ 0 ] ] );
			yield $id => NativeFieldStorage::read_post( $id, $definition, $snapshot );
		}
	}


	/**
	 * An explicitly inactive role can have an unknown end date.
	 *
	 * Missing status keeps the legacy date-based behavior. Dated roles retain
	 * each consumer's existing date boundary rules.
	 *
	 * @param array $position Work-history row, in storage or canonical format.
	 * @return bool
	 */
	public static function is_inactive_without_end_date( array $position ): bool {
		return isset( $position['is_current'] )
			&& in_array( $position['is_current'], [ false, 0, '0' ], true )
			&& trim( (string) ( $position['end_date'] ?? '' ) ) === '';
	}
}
