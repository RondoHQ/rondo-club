<?php
/** Indexed lookups for numbered WordPress metadata. */

namespace Rondo\Fields;

final class RepeaterKeys {

	/** Keep the pattern fallback for unusually large or unreadable repeaters. */
	public static function keys( string $name, string $field ): array {
		global $wpdb;
		$salt = wp_cache_get_last_changed( 'posts' );
		$max  = wp_cache_get_salted( $name, 'rondo_repeater_lengths', $salt );
		if ( $max === false ) {
			$max = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT MAX(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta}
					WHERE meta_key = %s AND meta_value REGEXP '^[0-9]+$'",
					$name
				)
			);
			if ( $max > 0 ) {
				wp_cache_set_salted( $name, $max, 'rondo_repeater_lengths', $salt );
			}
		}

		$keys = [];
		if ( $max > 0 && $max <= 256 ) {
			for ( $i = 0; $i < $max; ++$i ) {
				$keys[] = "{$name}_{$i}_{$field}";
			}
		}
		return $keys;
	}

	/** Preserve the caller's value comparison and scope when replacing a key pattern. */
	public static function clause( string $name, string $field, array $comparison ): array {
		$keys = self::keys( $name, $field );
		return [
			'key'         => $keys ?: "^{$name}_[0-9]+_{$field}$",
			'compare_key' => $keys ? 'IN' : 'REGEXP',
		] + $comparison;
	}

	/**
	 * Preselect posts whose repeater may point at an ID; callers still check the decoded rows.
	 * Any value that is not a plain number passes, including a repeater stored as one array.
	 * Returns no condition when a plugin can supply values that are not in the database.
	 */
	public static function reference_query( string $name, string $field, int $id ): array {
		if ( has_filter( 'get_post_metadata' ) ) {
			return [];
		}
		$keys = self::keys( $name, $field );
		return [
			[
				'key'         => $keys ? [ $name, ...$keys ] : "^{$name}(_[0-9]+_{$field})?$",
				'compare_key' => $keys ? 'IN' : 'REGEXP',
				'value'       => "^0*{$id}$|[^0-9]",
				'compare'     => 'REGEXP',
			],
		];
	}

	public static function teams( array $ids ): array {
		return self::clause(
			'work_history',
			'team',
			[
				'value'   => $ids,
				'compare' => 'IN',
				'type'    => 'NUMERIC',
			]
			);
	}

	/** Prepared comparison for the job-title joins in the staff directory. */
	public static function job_title_sql(): string {
		global $wpdb;
		$keys = self::keys( 'work_history', 'job_title' );
		if ( ! $keys ) {
			return "REGEXP '^work_history_[0-9]+_job_title$'";
		}
		$slots = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return $wpdb->prepare( "IN ($slots)", $keys );
	}
}
