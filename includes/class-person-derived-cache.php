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

/** Any change to a post, post meta or role classification makes a stored result unusable. */
final class PersonDerivedCache {

	private const GROUP = 'rondo_person_derived';

	/**
	 * Return the stored result, or compute and store it.
	 *
	 * @param string   $name    Name of the result.
	 * @param mixed    $context Everything else the result depends on.
	 * @param callable $compute Must not depend on the current user, unless that is part of the context.
	 */
	public static function remember( string $name, $context, callable $compute ) {
		$salt   = [
			wp_cache_get_last_changed( 'posts' ),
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
		];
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
