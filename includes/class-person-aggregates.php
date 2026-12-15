<?php
/** Short-lived summaries for an already permission-checked set of people. */

namespace Rondo\People;

final class PersonAggregates {
	private const GROUP = 'rondo_person_aggregates';

	public static function register_hooks(): void {
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
			add_action( $hook, [ self::class, 'invalidate' ], 10, 3 );
		}
	}

	/** Unrelated writes (tasks, feedback, etc.) must not evict people summaries. */
	public static function invalidate( $meta_id, $post_id, string $key ): void {
		if ( $key === 'huidig-vrijwilliger' || $key === 'work_history' || str_starts_with( $key, 'work_history_' ) ) {
			\Rondo\VOG\VOGRequirement::invalidate_cache();
		}
		if ( in_array( $key, [ 'type-lid', 'spelactiviteit', 'lid-sinds', 'lid-tot', 'former_member', 'datum-vog', 'vog_justis_submitted_date', 'work_history' ], true )
			|| ( str_starts_with( $key, 'work_history_' ) && str_ends_with( $key, '_job_title' ) ) ) {
			wp_cache_set_last_changed( self::GROUP );
		}
	}

	/** Recheck visibility on every request. Never share results across users or ID sets. */
	public static function remember( string $name, array $ids, array $context, callable $build, bool $refresh = false ): array {
		if ( ! $ids || has_filter( 'get_post_metadata' ) ) {
			return $build();
		}
		$key  = $name . '_' . get_current_user_id();
		$salt = [ wp_cache_get_last_changed( self::GROUP ), md5( implode( ',', $ids ) ), md5( wp_json_encode( $context ) ) ];
		$data = $refresh ? false : wp_cache_get_salted( $key, self::GROUP, $salt );
		if ( ! is_array( $data ) ) {
			$data = $build();
			wp_cache_set_salted( $key, $data, self::GROUP, $salt, 5 * MINUTE_IN_SECONDS );
		}
		return $data;
	}
}
