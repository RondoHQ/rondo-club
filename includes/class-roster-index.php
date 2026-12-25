<?php
/** Derived membership rows for roster counts. Work history remains authoritative. */

namespace Rondo\Teams;

use Rondo\Core\WorkHistory;
use Rondo\Fields\Fields;
use Rondo\Fields\NativeFieldStorage;

final class RosterIndex {
	private const KEY = '_rondo_roster_v1';
	private const JOB = 'rondo_fill_roster_index';

	/** Cache group for member counts. Its last-changed time only moves when a count can change. */
	public const COUNTS = 'rondo_roster_counts';

	/** Sportlink player titles. All other roles count as staff. */
	private const PLAYERS = [ 'Teamspeler', 'Keeper', 'Verdediger', 'Middenvelder', 'Aanvaller' ];

	public static function register_hooks(): void {
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
			add_action( $hook, [ self::class, 'invalidate' ], 10, 3 );
		}
		add_action( self::JOB, [ self::class, 'fill' ] );
		add_action( 'transition_post_status', [ self::class, 'on_status_change' ], 10, 3 );
		add_action( 'post_updated', [ self::class, 'on_type_change' ], 10, 3 );
		add_action( 'after_delete_post', [ self::class, 'on_delete' ], 10, 2 );
	}

	/** Only published people are listed and counted. */
	public static function on_status_change( $new_status, $old_status, $post ): void {
		if ( $post->post_type === 'person' && $new_status !== $old_status && in_array( 'publish', [ $new_status, $old_status ], true ) ) {
			self::invalidate_people();
		}
	}

	public static function on_type_change( $id, $after, $before ): void {
		if ( $after->post_type !== $before->post_type && in_array( 'person', [ $after->post_type, $before->post_type ], true ) ) {
			self::invalidate_people();
		}
	}

	public static function on_delete( $id, $post ): void {
		if ( $post->post_type === 'person' ) {
			self::invalidate_people();
		}
	}

	private static function invalidate_people(): void {
		wp_cache_set_last_changed( self::COUNTS );
		KaderlijstCache::invalidate();
	}

	/** Drop the index before the counts, so that new counts never read the old index. */
	private static function drop( int $id ): void {
		delete_post_meta( $id, self::KEY );
		wp_cache_set_last_changed( self::COUNTS );
	}

	/** Also cover direct changes to an individual numbered field, outside Fields. */
	public static function invalidate( $meta_id, int $id, string $key ): void {
		if ( $key === 'work_history' || ( str_starts_with( $key, 'work_history_' ) && preg_match( '/^work_history_[0-9]+_(team|is_current|end_date|job_title)$/D', $key ) ) ) {
			self::drop( $id );
		} elseif ( $key === 'former_member' ) {
			wp_cache_set_last_changed( self::COUNTS );
		}
	}

	/** Retain dates, not today's result. A dated role is valid through its last day. */
	private static function memberships( array $history ): array {
		$rows = [];
		foreach ( $history as $job ) {
			$entity = (int) ( $job['team'] ?? 0 );
			if ( $entity <= 0 || WorkHistory::is_inactive_without_end_date( $job ) ) {
				continue;
			}
			$end    = preg_replace( '/\D/', '', (string) ( $job['end_date'] ?? '' ) );
			$rows[] = [ $entity, in_array( $job['job_title'] ?? '', self::PLAYERS, true ), $end ];
		}
		return $rows;
	}

	/** Populate missing rows off the read path. Never persist plugin-filtered data. */
	public static function fill( array $ids ): void {
		if ( ! $ids || has_filter( 'get_post_metadata' ) ) {
			return;
		}
		foreach ( array_chunk( $ids, 50 ) as $batch ) {
			_prime_post_caches( $batch, false );
			$added = [];
			foreach ( $batch as $id ) {
				if ( get_post_type( $id ) !== 'person' || metadata_exists( 'post', $id, self::KEY ) ) {
					continue;
				}
				$rows = self::memberships( Fields::get_for_post( $id, 'work_history' ) ?: [] );
				if ( add_post_meta( $id, self::KEY, $rows, true ) ) {
					$added[ $id ] = $rows;
				}
			}
			// A save between reading the history and adding the index could have
			// invalidated the old entry before our insert. Discard such a race.
			if ( $added ) {
				update_meta_cache( 'post', array_keys( $added ) );
				foreach ( $added as $id => $rows ) {
					if ( self::memberships( Fields::get_for_post( $id, 'work_history' ) ?: [] ) !== $rows ) {
						self::drop( $id );
					}
				}
			}
		}
	}

	/** Exclude expired positions before loading profiles. This never grants roster access. */
	public static function current_candidates( array $ids, array $teams ): array {
		$meta = NativeFieldStorage::post_meta_snapshot( $ids, [ self::KEY, 'former_member' ] );
		if ( $meta === null ) {
			return $ids;
		}
		$today   = current_time( 'Ymd' );
		$matches = [];
		foreach ( $ids as $id ) {
			if ( ! empty( $meta[ $id ]['former_member'][0] ) ) {
				continue;
			}
			$rows = maybe_unserialize( $meta[ $id ][ self::KEY ][0] ?? null );
			if ( ! is_array( $rows ) ) {
				$matches[] = $id;
				continue;
			}
			foreach ( $rows as [ $team, , $end ] ) {
				if ( in_array( $team, $teams, true ) && ( $end === '' || $end >= $today ) ) {
					$matches[] = $id;
					break;
				}
			}
		}
		return $matches;
	}

	/** Only read the caller's already scoped active people. */
	public static function for_people( array $ids ): \Generator {
		$meta    = NativeFieldStorage::post_meta_snapshot( $ids, [ self::KEY ] );
		$missing = [];
		foreach ( $ids as $id ) {
			$rows = maybe_unserialize( $meta[ $id ][ self::KEY ][0] ?? null );
			if ( is_array( $rows ) ) {
				yield $id => $rows;
			} else {
				$missing[] = $id;
			}
		}
		if ( ! $missing ) {
			return;
		}
		// Read through on initial installation, after edits or with metadata filters.
		if ( $meta !== null && ! wp_installing() ) {
			foreach ( array_chunk( $missing, 100 ) as $index => $batch ) {
				if ( ! wp_next_scheduled( self::JOB, [ $batch ] ) ) {
					wp_schedule_single_event( time() + 10 + $index * 15, self::JOB, [ $batch ] );
				}
			}
		}
		if ( count( $missing ) <= 10 ) {
			_prime_post_caches( $missing, false );
			foreach ( $missing as $id ) {
				yield $id => self::memberships( Fields::get_for_post( $id, 'work_history' ) ?: [] );
			}
			return;
		}
		$columns = [ 'team', 'job_title', 'is_current', 'end_date' ];
		foreach ( WorkHistory::positions_by_person( $missing, $columns ) as $id => $history ) {
			yield $id => self::memberships( $history );
		}
	}
}
