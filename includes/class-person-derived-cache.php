<?php
/**
 * Short-lived cache for results derived from many person records.
 *
 * @package Rondo\Core
 */

namespace Rondo\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A stored result is used until a person changes in a way that matters, see VolunteerCacheInvalidator,
 * a new day starts or the classification of roles changes.
 */
final class PersonDerivedCache {

	private const GROUP      = 'rondo_person_derived';
	private const GENERATION = 'rondo_eligibility_cache_generation';

	/** Identifies the state of everything these results depend on. Read it before computing. */
	public static function version(): string {
		return implode(
			'|',
			[
				CacheGeneration::current( self::GENERATION ),
				current_time( 'Ymd' ),
				gmdate( 'Ymd' ),
				md5(
					wp_json_encode(
						[
							VolunteerStatus::get_staff_roles(),
							VolunteerStatus::get_player_roles(),
							VolunteerStatus::get_excluded_roles(),
							get_option( 'rondo_vog_exempt_commissies', [] ),
						]
					)
				),
			]
		);
	}

	/** Make every stored result unusable. */
	public static function invalidate(): void {
		CacheGeneration::advance( self::GENERATION );
	}

	/**
	 * Return the stored result, or compute and store it.
	 *
	 * @param string   $name    Name of the result.
	 * @param mixed    $context Everything else the result depends on.
	 * @param callable $compute Must not depend on the current user, unless that is part of the context.
	 */
	public static function remember( string $name, $context, callable $compute ) {
		$salt   = self::version();
		$key    = $name . ':' . md5( serialize( $context ) );
		$cached = wp_cache_get_salted( $key, self::GROUP, $salt );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = $compute();
		wp_cache_set_salted( $key, $result, self::GROUP, $salt, 5 * MINUTE_IN_SECONDS );
		return $result;
	}
}
