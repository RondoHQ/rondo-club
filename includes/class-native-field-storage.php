<?php
/**
 * Native WordPress metadata storage for registered Rondo fields.
 *
 * @package Rondo\Fields
 */

namespace Rondo\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the existing numbered metadata layout.
 *
 * Keeping the field-key reference rows makes the migration reversible and lets
 * existing databases move in place without a bulk value rewrite.
 */
final class NativeFieldStorage {

	private const SNAPSHOT_BATCH = 1000;

	/**
	 * Read a REST payload from one WordPress metadata snapshot. Plugins can
	 * override individual keys, so keep keyed reads when those hooks are active.
	 */
	public static function read_fields( string $kind, int $object_id, array $definitions ): array {
		$meta = null;
		if ( $kind === 'post' && ! has_filter( 'get_post_metadata' ) && count( $definitions ) > 1 ) {
			$meta = get_post_meta( $object_id ) ?: [];
		}

		$values = [];
		foreach ( $definitions as $definition ) {
			if ( $definition['storage_name'] !== null ) {
				$values[ $definition['storage_name'] ] = self::read( $kind, $object_id, $definition, $meta );
			}
		}
		return $values;
	}

	/** Read selected non-repeating fields for already authorized posts without filling the full meta cache. */
	public static function read_post_columns( string $context, array $ids, array $names ): array {
		if ( ! $ids || ! $names ) {
			return [];
		}
		$definitions = [];
		foreach ( $names as $name ) {
			$definition = Registry::resolve( $context, $name );
			if ( $definition['type'] === 'repeater' || $definition['storage_name'] === null ) {
				throw new \InvalidArgumentException( 'Only stored, non-repeating fields can be read as columns.' );
			}
			$definitions[ $name ] = $definition;
		}

		$meta = self::post_meta_snapshot( $ids, array_column( $definitions, 'storage_name' ) );
		if ( $meta === null ) {
			update_meta_cache( 'post', $ids );
		}
		$result = [];
		foreach ( $ids as $id ) {
			foreach ( $definitions as $name => $definition ) {
				$result[ $id ][ $name ] = self::read( 'post', $id, $definition, $meta === null ? null : ( $meta[ $id ] ?? [] ) );
			}
		}
		return $result;
	}

	/**
	 * Read selected raw rows in WordPress cache format without publishing a partial cache.
	 * Null means the caller must use normal WordPress reads (filters or query failure).
	 */
	public static function post_meta_snapshot( array $ids, array $keys ): ?array {
		global $wpdb;
		if ( has_filter( 'get_post_metadata' ) ) {
			return null;
		}
		if ( ! $ids || ! $keys ) {
			return [];
		}
		$meta      = [];
		$key_slots = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// A result row takes far more memory than the value it carries, so never hold those of everyone.
		foreach ( array_chunk( $ids, self::SNAPSHOT_BATCH ) as $batch ) {
			$id_slots = implode( ',', array_fill( 0, count( $batch ), '%d' ) );
			// Match WordPress's first value when duplicate keys exist.
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
					WHERE post_id IN ($id_slots) AND meta_key IN ($key_slots) ORDER BY meta_id",
					array_merge( $batch, $keys )
				)
			);
			// phpcs:enable
			if ( $wpdb->last_error || ! is_array( $rows ) ) {
				return null;
			}
			foreach ( $rows as $row ) {
				$meta[ $row->post_id ][ $row->meta_key ][] = $row->meta_value;
			}
		}
		return $meta;
	}

	/**
	 * Replace one derived, single-value key for many posts in at most three statements.
	 *
	 * Only for values the theme can recalculate: the per-row metadata hooks do not run.
	 * An interruption between the statements leaves the value missing, never wrong.
	 *
	 * @param int[]           $ids    Posts whose current value is removed.
	 * @param array<int,mixed> $values New values keyed by post ID, unslashed like update_post_meta() does.
	 * @return int Number of removed rows.
	 */
	public static function replace_derived_post_meta( string $key, array $ids, array $values = [] ): int {
		global $wpdb;
		$removed = 0;
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$slots = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// Delete by primary key, so concurrent writes to other fields are never locked out.
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ($slots)", array_merge( [ $key ], $chunk ) ) );
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Could not read derived fee data.' );
			}
			if ( $rows ) {
				$deleted = $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN (" . implode( ',', array_map( 'intval', $rows ) ) . ')' );
				if ( $deleted === false ) {
					throw new \RuntimeException( 'Could not clear derived fee data.' );
				}
				$removed += $deleted;
			}
			$insert = [];
			foreach ( array_intersect_key( $values, array_flip( $chunk ) ) as $id => $value ) {
				array_push( $insert, $id, $key, maybe_serialize( wp_unslash( $value ) ) );
			}
			if ( $insert ) {
				$slots   = implode( ',', array_fill( 0, count( $insert ) / 3, '(%d,%s,%s)' ) );
				$written = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES $slots", $insert ) );
				if ( $written !== count( $insert ) / 3 ) {
					wp_cache_delete_multiple( $chunk, 'post_meta' );
					wp_cache_set_posts_last_changed();
					throw new \RuntimeException( 'Could not store derived fee data.' );
				}
			}
			if ( $rows || $insert ) {
				wp_cache_delete_multiple( $chunk, 'post_meta' );
			}
		}
		// phpcs:enable
		wp_cache_set_posts_last_changed();
		return $removed;
	}

	/** @return mixed */
	public static function read_post( int $post_id, array $definition, ?array $meta = null ) {
		// Numbered repeaters can involve dozens of keys for a single field.
		$meta ??= $definition['type'] === 'repeater' && ! has_filter( 'get_post_metadata' )
			? ( get_post_meta( $post_id ) ?: [] )
			: null;
		return self::read( 'post', $post_id, $definition, $meta );
	}

	/** @return mixed */
	public static function read_term( int $term_id, array $definition ) {
		return self::read( 'term', $term_id, $definition );
	}

	/** @param mixed $value */
	public static function write_post( int $post_id, array $definition, $value ): bool {
		return self::write( 'post', $post_id, $definition, $value );
	}

	/** Whether the field has a physical post-meta value rather than only a registry default. */
	public static function post_value_exists( int $post_id, array $definition ): bool {
		return self::exists( 'post', $post_id, (string) $definition['storage_name'] );
	}

	/** @param mixed $value */
	public static function write_term( int $term_id, array $definition, $value ): bool {
		return self::write( 'term', $term_id, $definition, $value );
	}

	public static function delete_post( int $post_id, array $definition ): bool {
		return self::delete( 'post', $post_id, $definition );
	}

	public static function delete_term( int $term_id, array $definition ): bool {
		return self::delete( 'term', $term_id, $definition );
	}

	/** Normalize a candidate value to the same typed shape returned by reads. */
	public static function normalize_for_comparison( array $definition, $value ) {
		if ( $definition['type'] === 'repeater' && is_array( $value ) ) {
			$rows = [];
			foreach ( $value as $row ) {
				if ( ! is_array( $row ) ) {
					$rows[] = $row;
					continue;
				}
				$normalized_row = [];
				foreach ( $row as $name => $child_value ) {
					try {
						$child = Registry::resolve_sub_field( $definition, (string) $name );
					} catch ( \InvalidArgumentException $error ) {
						$normalized_row[ $name ] = $child_value;
						continue;
					}
					$normalized_row[ $name ] = self::normalize_for_comparison( $child, $child_value );
				}
				$rows[] = $normalized_row;
			}
			return $rows;
		}

		return self::normalize_read_value( $definition, $value );
	}

	/** Normalize internal API values to the legacy ACF-compatible storage shape. */
	public static function normalize_for_storage( array $definition, $value ) {
		if ( $definition['type'] === 'repeater' && is_array( $value ) ) {
			$rows = [];
			foreach ( $value as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$normalized_row = [];
				foreach ( $row as $name => $child_value ) {
					try {
						$child = Registry::resolve_sub_field( $definition, (string) $name );
					} catch ( \InvalidArgumentException $error ) {
						continue;
					}
					if ( $child['storage_name'] === null ) {
						continue;
					}
					$normalized_row[ $child['storage_name'] ] = self::normalize_for_storage( $child, $child_value );
				}
				$rows[] = $normalized_row;
			}
			return $rows;
		}

		if ( $value === null ) {
			return in_array( $definition['type'], [ 'repeater', 'relationship', 'gallery', 'checkbox' ], true ) ? [] : '';
		}

		switch ( $definition['type'] ) {
			case 'integer':
				return Formatter::normalize_integer( $definition, $value, 'fields.' . $definition['canonical_name'] ) ?? '';
			case 'date_picker':
				if ( is_string( $value ) && preg_match( '/^(\d{4})-?(\d{2})-?(\d{2})$/', $value, $matches ) ) {
					return $matches[1] . $matches[2] . $matches[3];
				}
				return $value;
			case 'true_false':
				return $value ? 1 : 0;
			case 'number':
				if ( $value === '' || ! is_numeric( $value ) ) {
					return $value;
				}
				$number = (float) $value;
				return $number === (float) (int) $number ? (int) $number : $number;
			default:
				return $value;
		}
	}

	/** @return mixed */
	private static function read( string $kind, int $object_id, array $definition, ?array $meta = null ) {
		$name = (string) $definition['storage_name'];
		if ( $definition['type'] !== 'repeater' ) {
			if ( ! self::exists( $kind, $object_id, $name, $meta ) ) {
				return self::default_value( $definition );
			}
			return self::normalize_read_value( $definition, self::get( $kind, $object_id, $name, $meta ) );
		}

		$count = self::get( $kind, $object_id, $name, $meta );
		// Support fixtures or transitional writes that stored complete rows.
		if ( is_array( $count ) ) {
			return $count;
		}
		$count = max( 0, (int) $count );
		$rows  = [];
		for ( $index = 0; $index < $count; $index++ ) {
			$row = [];
			foreach ( $definition['sub_fields'] ?? [] as $child ) {
				if ( $child['storage_name'] === null ) {
					continue;
				}
				$child_name                    = $name . '_' . $index . '_' . $child['storage_name'];
				$row[ $child['storage_name'] ] = self::exists( $kind, $object_id, $child_name, $meta )
					? self::normalize_read_value( $child, self::get( $kind, $object_id, $child_name, $meta ) )
					: self::default_value( $child );
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/** @param mixed $value */
	private static function write( string $kind, int $object_id, array $definition, $value ): bool {
		$name = (string) $definition['storage_name'];
		if ( $definition['type'] !== 'repeater' ) {
			self::set( $kind, $object_id, $name, $value );
			self::write_reference( $kind, $object_id, $name, $definition );
			return true;
		}

		// Compare with what is stored now, not with what this request read earlier. Otherwise a row
		// that another request changed in the meantime looks unchanged and keeps the other value.
		wp_cache_delete( $object_id, $kind . '_meta' );
		$rows      = is_array( $value ) ? array_values( $value ) : [];
		$old_count = max( 0, (int) self::get( $kind, $object_id, $name ) );
		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			foreach ( $definition['sub_fields'] ?? [] as $child ) {
				if ( $child['storage_name'] === null ) {
					continue;
				}
				$child_name  = $name . '_' . $index . '_' . $child['storage_name'];
				$child_value = array_key_exists( $child['storage_name'], $row )
					? $row[ $child['storage_name'] ]
					: self::default_value( $child );
				// WordPress only skips an unchanged value of the same type, and the database returns text.
				self::set( $kind, $object_id, $child_name, is_scalar( $child_value ) ? (string) $child_value : $child_value );
				self::write_reference( $kind, $object_id, $child_name, $child );
			}
		}

		// Explicitly remove numbered rows beyond the new logical length.
		for ( $index = count( $rows ); $index < $old_count; $index++ ) {
			foreach ( $definition['sub_fields'] ?? [] as $child ) {
				if ( $child['storage_name'] === null ) {
					continue;
				}
				$child_name = $name . '_' . $index . '_' . $child['storage_name'];
				self::remove( $kind, $object_id, $child_name );
				self::remove( $kind, $object_id, '_' . $child_name );
			}
		}

		if ( $rows === [] ) {
			self::remove( $kind, $object_id, $name );
			self::remove( $kind, $object_id, '_' . $name );
		} else {
			self::set( $kind, $object_id, $name, (string) count( $rows ) );
			self::write_reference( $kind, $object_id, $name, $definition );
		}
		return true;
	}

	private static function delete( string $kind, int $object_id, array $definition ): bool {
		$name = (string) $definition['storage_name'];
		if ( $definition['type'] === 'repeater' ) {
			$count = max( 0, (int) self::get( $kind, $object_id, $name ) );
			for ( $index = 0; $index < $count; $index++ ) {
				foreach ( $definition['sub_fields'] ?? [] as $child ) {
					if ( $child['storage_name'] === null ) {
						continue;
					}
					$child_name = $name . '_' . $index . '_' . $child['storage_name'];
					self::remove( $kind, $object_id, $child_name );
					self::remove( $kind, $object_id, '_' . $child_name );
				}
			}
		}
		$deleted = self::remove( $kind, $object_id, $name );
		self::remove( $kind, $object_id, '_' . $name );
		return $deleted;
	}

	/** @return mixed */
	private static function default_value( array $definition ) {
		if ( array_key_exists( 'default_value', $definition ) ) {
			return $definition['default_value'];
		}
		return in_array( $definition['type'], [ 'repeater', 'relationship', 'gallery', 'checkbox' ], true ) ? [] : '';
	}

	/** @param mixed $value @return mixed */
	private static function normalize_read_value( array $definition, $value ) {
		if ( ! empty( $definition['multiple'] ) && $definition['type'] === 'select' ) {
			return is_array( $value ) ? array_values( array_map( 'strval', $value ) ) : [];
		}
		switch ( $definition['type'] ) {
			case 'integer':
				try {
					return Formatter::normalize_integer( $definition, $value, 'fields.' . $definition['canonical_name'] );
				} catch ( \InvalidArgumentException $error ) {
					return null;
				}
			case 'true_false':
				return (bool) $value;
			case 'number':
				if ( $value === '' || ! is_numeric( $value ) ) {
					return $value;
				}
				return (float) $value === (float) (int) $value ? (int) $value : (float) $value;
			case 'post_object':
			case 'taxonomy':
				if ( ! empty( $definition['multiple'] ) ) {
					return is_array( $value ) ? array_values( array_filter( array_map( 'absint', $value ) ) ) : [];
				}
				return $value === '' ? null : self::object_id( $value );
			case 'relationship':
				return is_array( $value ) ? array_values( array_map( 'absint', $value ) ) : [];
			default:
				return $value;
		}
	}

	private static function write_reference( string $kind, int $object_id, string $name, array $definition ): void {
		if ( ! empty( $definition['key'] ) ) {
			self::set( $kind, $object_id, '_' . $name, $definition['key'] );
		}
	}

	/** @param mixed $value */
	private static function object_id( $value ): int {
		if ( is_object( $value ) ) {
			return absint( $value->ID ?? $value->term_id ?? 0 );
		}
		if ( is_array( $value ) ) {
			if ( array_is_list( $value ) ) {
				return isset( $value[0] ) ? self::object_id( $value[0] ) : 0;
			}
			return absint( $value['ID'] ?? $value['id'] ?? $value['term_id'] ?? 0 );
		}
		return absint( $value );
	}

	/** @return mixed */
	private static function get( string $kind, int $object_id, string $key, ?array $meta = null ) {
		if ( isset( $meta[ $key ][0] ) ) {
			return maybe_unserialize( $meta[ $key ][0] );
		}
		// Missing repeater counts can have a registered WordPress default.
		return $kind === 'term' ? get_term_meta( $object_id, $key, true ) : get_post_meta( $object_id, $key, true );
	}

	/** @param mixed $value */
	private static function set( string $kind, int $object_id, string $key, $value ): void {
		if ( $kind === 'term' ) {
			update_term_meta( $object_id, $key, $value );
		} else {
			update_post_meta( $object_id, $key, $value );
		}
	}

	private static function remove( string $kind, int $object_id, string $key ): bool {
		return $kind === 'term' ? delete_term_meta( $object_id, $key ) : delete_post_meta( $object_id, $key );
	}

	private static function exists( string $kind, int $object_id, string $key, ?array $meta = null ): bool {
		if ( $meta !== null ) {
			return isset( $meta[ $key ] );
		}
		return metadata_exists( $kind, $object_id, $key );
	}
}
