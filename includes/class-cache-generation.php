<?php
/**
 * Version marker for groups of cached results.
 *
 * @package Rondo\Core
 */

namespace Rondo\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Results are stored under the generation that was current before they were computed.
 * Advancing it makes them all unreachable, also a result that is still being computed.
 */
final class CacheGeneration {

	/** The generation lives where transients live: in the persistent object cache, or else in an option. */
	public static function current( string $group ): string {
		if ( wp_using_ext_object_cache() ) {
			return wp_cache_get_last_changed( $group );
		}
		$generation = (string) get_option( $group, '' );
		if ( $generation === '' ) {
			$generation = wp_generate_uuid4();
			update_option( $group, $generation, false );
		}
		return $generation;
	}

	/**
	 * Call this after the change has been stored.
	 *
	 * An empty option means that nobody asked for a generation since the last change, so an import of
	 * thousands of values writes it once. Another request may have asked, hence the fresh read.
	 */
	public static function advance( string $group ): void {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_set_last_changed( $group );
			return;
		}
		wp_cache_delete_multiple( [ $group, 'notoptions' ], 'options' );
		if ( get_option( $group, '' ) !== '' ) {
			update_option( $group, '', false );
		}
	}
}
