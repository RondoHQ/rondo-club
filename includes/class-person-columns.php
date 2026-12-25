<?php
/**
 * Selected person fields for calculations that cover the whole club.
 *
 * @package Rondo\People
 */

namespace Rondo\People;

use Rondo\Core\PersonDerivedCache;
use Rondo\Core\WorkHistory;
use Rondo\Fields\Fields;
use Rondo\Fields\NativeFieldStorage;
use Rondo\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A complete person record has more than a hundred metadata rows, most calculations need about ten.
 *
 * While `with()` runs, `meta()` and `field()` answer from the columns it read. For anything else, and
 * outside `with()`, they are ordinary reads. So the same rules serve one person and the whole club.
 */
final class PersonColumns {

	private const BATCH = 500;

	/** Longer lists, if any, are left to the ordinary reader. */
	private const MAX_ROWS = 256;

	/** The parts of repeating fields that calculations use; other parts read as empty. */
	private const PARTS = [
		'work_history'           => WorkHistory::POSITION_COLUMNS,
		'relationships'          => [ 'related_person', 'relationship_type' ],
		'addresses'              => [ 'postal_code', 'house_number', 'house_number_addition' ],
		'volunteer_duty_credits' => [ 'date', 'reason', 'reference', 'recorded_at', 'recorded_by' ],
		'role_engagements'       => [ 'role_key', 'engagement_type' ],
	];

	/** Raw value, rows of a repeating field, or null when absent, by person ID and storage name. */
	private static array $values = [];

	/** The state of the club in which the values were read. */
	private static string $version = '';

	private static int $depth = 0;

	/**
	 * Run a calculation that does not write, with these fields of these people at hand.
	 *
	 * Calculations nest. What an inner one read stays available until the outermost one ends, unless
	 * a relevant change comes in between: the inner result would be stored as newer than its input.
	 *
	 * @param int[]    $ids    Person post IDs.
	 * @param string[] $fields Canonical field names, or keys of internal metadata such as `_rondo_wp_user_id`.
	 * @return mixed The result of $work.
	 */
	public static function with( array $ids, array $fields, callable $work ) {
		$version = PersonDerivedCache::version();
		$outer   = $version === self::$version ? null : [ self::$values, self::$version ];
		if ( $outer ) {
			self::$values  = [];
			self::$version = $version;
		}
		++self::$depth;
		try {
			$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
			_prime_post_caches( $ids, false, false );
			$definitions = array_map(
				static fn( string $name ): array => str_starts_with( $name, '_' )
					? [
						'storage_name' => $name,
						'type'         => 'internal',
					]
					: Registry::resolve( 'person', $name ),
				$fields
			);
			foreach ( array_chunk( $ids, self::BATCH ) as $batch ) {
				self::load( $batch, array_filter( $definitions, static fn( array $definition ): bool => ! self::all_have( $batch, $definition['storage_name'] ) ) );
			}
			return $work();
		} finally {
			if ( --self::$depth === 0 ) {
				$outer = [ [], '' ];
			}
			if ( $outer ) {
				[ self::$values, self::$version ] = $outer;
			}
		}
	}

	/**
	 * Let the calculations within $work use each other's columns.
	 *
	 * @return mixed The result of $work.
	 */
	public static function shared( callable $work ) {
		return self::with( [], [], $work );
	}

	/** Same as get_post_meta( $person_id, $key, true ). */
	public static function meta( int $person_id, string $key ) {
		if ( ! self::has( $person_id, $key ) ) {
			return get_post_meta( $person_id, $key, true );
		}
		return maybe_unserialize( self::$values[ $person_id ][ $key ] ?? '' );
	}

	/** Same as Fields::get_for_post( $person_id, $name ). */
	public static function field( int $person_id, string $name ) {
		$definition = Registry::resolve( 'person', $name );
		$key        = $definition['storage_name'];
		if ( ! self::has( $person_id, $key ) ) {
			return Fields::get_for_post( $person_id, $name );
		}
		$value = self::$values[ $person_id ][ $key ];
		if ( $definition['type'] === 'repeater' ) {
			return $value;
		}
		return NativeFieldStorage::read_post( $person_id, $definition, $value === null ? [] : [ $key => [ $value ] ] );
	}

	private static function has( int $person_id, string $key ): bool {
		return isset( self::$values[ $person_id ] ) && array_key_exists( $key, self::$values[ $person_id ] );
	}

	private static function all_have( array $ids, string $key ): bool {
		foreach ( $ids as $id ) {
			if ( ! self::has( $id, $key ) ) {
				return false;
			}
		}
		return true;
	}

	private static function load( array $ids, array $definitions ): void {
		if ( ! $definitions ) {
			return;
		}
		$keys = array_column( $definitions, 'storage_name' );
		foreach ( $definitions as $definition ) {
			if ( $definition['type'] === 'repeater' ) {
				// Most lists have one row; reading it right away saves a query.
				$keys = array_merge( $keys, self::row_keys( $definition['storage_name'], 0, 1 ) );
			}
		}
		$meta = NativeFieldStorage::post_meta_snapshot( $ids, $keys );
		foreach ( $definitions as $definition ) {
			if ( $meta !== null && $definition['type'] === 'repeater' ) {
				$meta = self::load_rows( $meta, $definition['storage_name'] );
			}
		}
		if ( $meta === null ) {
			update_meta_cache( 'post', $ids );
			return;
		}
		foreach ( $ids as $id ) {
			foreach ( $definitions as $definition ) {
				$key   = $definition['storage_name'];
				$value = $meta[ $id ][ $key ][0] ?? null;
				if ( $definition['type'] === 'repeater' ) {
					if ( (int) $value > self::MAX_ROWS ) {
						continue;
					}
					$value = $value === null ? [] : NativeFieldStorage::read_post( $id, $definition, $meta[ $id ] );
				}
				self::$values[ $id ][ $key ] = $value;
			}
		}
	}

	/** Add the rows after the first. Few people have long lists, so only they are asked for the higher numbers. */
	private static function load_rows( array $meta, string $name ): ?array {
		$counts = [];
		foreach ( $meta as $id => $values ) {
			$count         = maybe_unserialize( $values[ $name ][0] ?? 0 );
			$counts[ $id ] = is_array( $count ) || (int) $count > self::MAX_ROWS ? 0 : (int) $count;
		}
		for ( $from = 1, $size = 2; ; $from += $size, $size *= 2 ) {
			$counts = array_filter( $counts, static fn( int $count ): bool => $count > $from );
			if ( ! $counts ) {
				return $meta;
			}
			$until = min( $from + $size, max( $counts ) );
			$rows  = NativeFieldStorage::post_meta_snapshot( array_keys( $counts ), self::row_keys( $name, $from, $until ) );
			if ( $rows === null ) {
				return null;
			}
			foreach ( $rows as $id => $values ) {
				$meta[ $id ] += $values;
			}
		}
	}

	/** @return string[] Storage keys of the rows from $from up to $until. */
	private static function row_keys( string $name, int $from, int $until ): array {
		$keys = [];
		for ( $index = $from; $index < $until; $index++ ) {
			foreach ( self::PARTS[ $name ] as $part ) {
				$keys[] = "{$name}_{$index}_{$part}";
			}
		}
		return $keys;
	}
}
