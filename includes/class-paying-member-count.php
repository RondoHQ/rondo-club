<?php
/** Current-season fee badge. */

namespace Rondo\Fees;

use Rondo\Fields\NativeFieldStorage;
use Rondo\Fields\Registry;

final class PayingMemberCount {

	/** Larger histories use the regular reader to bound the number of SQL placeholders. */
	private const MAX_BATCH_POSITIONS = 200;

	/**
	 * Count known positive fees and return IDs that need the full calculator.
	 * Callers supply only published people the current user can see.
	 *
	 * @return array{int, int[]}
	 */
	public static function screen( array $ids, string $season, ?callable $on_valid = null ): array {
		$cache = FeeServices::fee_cache();
		$key   = $cache->get_fee_cache_meta_key( $season );
		$meta  = NativeFieldStorage::post_meta_snapshot(
			$ids,
			[ $key, 'former_member', 'lid-sinds', 'lid-tot', 'spelactiviteit', 'leeftijdsgroep', '_exclude_from_contributie', 'work_history' ]
		);
		if ( $meta === null ) {
			return [ 0, $ids ];
		}

		$today     = current_datetime()->format( 'Y-m-d' );
		$paying    = 0;
		$pending   = [];
		$keys      = [];
		$remaining = [];
		foreach ( $ids as $id ) {
			$row = array_map( static fn( array $values ) => maybe_unserialize( $values[0] ), $meta[ $id ] ?? [] );
			if ( ! empty( $row['former_member'] ) && ! FeeServices::person_context()->membership_overlaps_season(
				$row['lid-sinds'] ?? '',
				$row['lid-tot'] ?? '',
				$season
			) ) {
				continue;
			}

			$fee = $row[ $key ] ?? null;
			if ( ! empty( $fee ) && ! is_array( $fee ) ) {
				$remaining[] = $id;
				continue;
			}
			if ( ! empty( $fee ) && substr( (string) ( $fee['calculated_at'] ?? '' ), 0, 10 ) === $today ) {
				if ( $cache->is_cache_stale( $id, $fee, [] ) ) {
					$remaining[] = $id;
				} else {
					$paying += (int) self::is_paying( $fee );
					if ( $on_valid ) {
						$on_valid( $id, $fee );
					}
				}
				continue;
			}

			$count = $row['work_history'] ?? 0;
			if ( empty( $fee ) ) {
				if ( ! empty( $row['_exclude_from_contributie'] ) ) {
					continue;
				}
				$activity = trim( (string) ( $row['spelactiviteit'] ?? '' ) );
				if ( empty( $count ) && ( $activity === '' || $activity === '-' ) ) {
					continue;
				}
			}

			// Serialized repeaters are already complete. Bound the number of SQL
			// placeholders for unusually large or malformed numbered repeaters.
			if ( ! is_array( $count ) && (int) $count > self::MAX_BATCH_POSITIONS ) {
				$remaining[] = $id;
				continue;
			}
			$pending[ $id ] = $row;
			if ( ! is_array( $count ) ) {
				$fields = empty( $fee ) ? [ 'end_date', 'is_current', 'job_title', 'team' ] : [ 'end_date' ];
				for ( $i = 0; $i < (int) $count; ++$i ) {
					foreach ( $fields as $field ) {
						$keys[ "work_history_{$i}_{$field}" ] = true;
					}
				}
			}
		}

		$positions = NativeFieldStorage::post_meta_snapshot( array_keys( $pending ), array_keys( $keys ) );
		if ( $positions === null ) {
			return [ 0, $ids ];
		}
		$definition = Registry::resolve( 'person', 'work_history' );
		foreach ( $pending as $id => $row ) {
			$fee                      = $row[ $key ] ?? null;
			$snapshot                 = $positions[ $id ] ?? [];
			$snapshot['work_history'] = $meta[ $id ]['work_history'] ?? [ 0 ];
			$history                  = NativeFieldStorage::read_post( $id, $definition, $snapshot );
			if ( ! empty( $fee ) ) {
				if ( $cache->is_cache_stale( $id, $fee, $history ) ) {
					$remaining[] = $id;
				} else {
					$paying += (int) self::is_paying( $fee );
					if ( $on_valid ) {
						$on_valid( $id, $fee );
					}
				}
				continue;
			}

			// Leave discounts, pro-rata amounts and cache writes to the regular path.
			$base = FeeServices::fee_calculator()->calculate_base_from_fields(
				$id,
				$season,
				$row['spelactiviteit'] ?? '',
				$row['leeftijdsgroep'] ?? '',
				$history
			);
			if ( $base !== null ) {
				$remaining[] = $id;
			}
		}
		return [ $paying, $remaining ];
	}

	public static function is_paying( array $fee ): bool {
		return ! empty( $fee['category'] ) && (float) ( $fee['final_fee'] ?? 0 ) > 0;
	}
}
