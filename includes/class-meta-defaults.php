<?php
/**
 * Fast handling of absent post metadata.
 *
 * @package Rondo\Fields
 */

namespace Rondo\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stands in front of core's filter_default_metadata() for posts.
 *
 * Core walks every registered key of every post type each time an absent key is read. Almost no
 * key has a default, so this looks the key up directly and only asks core when there is one.
 */
final class MetaDefaults {

	private const HOOK = 'default_post_metadata';
	private const CORE = 'filter_default_metadata';

	public static function register(): void {
		add_filter( self::HOOK, [ self::class, 'filter' ], 10, 5 );
	}

	/**
	 * Same contract and result as filter_default_metadata().
	 *
	 * @param mixed  $value     Current value.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Metadata key.
	 * @param bool   $single    Whether a single value was requested.
	 * @param string $meta_type Object type, always 'post' on this hook.
	 * @return mixed
	 */
	public static function filter( $value, $object_id, $meta_key, $single, $meta_type ) {
		global $wp_meta_keys;

		// register_meta() hooks the core callback again whenever a key with a default is registered.
		if ( has_filter( self::HOOK, self::CORE ) !== false ) {
			remove_filter( self::HOOK, self::CORE );
		}

		foreach ( $wp_meta_keys[ $meta_type ] ?? [] as $keys ) {
			if ( isset( $keys[ $meta_key ] ) && array_key_exists( 'default', $keys[ $meta_key ] ) ) {
				return filter_default_metadata( $value, $object_id, $meta_key, $single, $meta_type );
			}
		}

		return $value;
	}
}
