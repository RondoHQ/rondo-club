<?php
/**
 * Named locks held by the database connection.
 *
 * @package Rondo
 */

namespace Rondo\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs work that only one PHP process may do at a time.
 *
 * An option cannot do this when its value differs per request: add_option() uses
 * ON DUPLICATE KEY UPDATE, so two requests can both be told they added it. MySQL
 * grants a named lock once and releases it when the holder's connection ends, so a
 * crashed request leaves nothing behind. Web requests and cron share these locks.
 */
final class DatabaseLock {

	/** Locks held by this request. MySQL would grant them to the same connection again. */
	private static array $held = [];

	/**
	 * Run work while holding a lock.
	 *
	 * @param string   $name         Lock name, unique within this site.
	 * @param int      $wait_seconds How long to wait for another holder; 0 answers at once.
	 * @param callable $work         Work to do while holding the lock.
	 * @param callable $busy         Gives the result when the lock stays taken.
	 * @return mixed Result of $work or $busy.
	 */
	public static function run( string $name, int $wait_seconds, callable $work, callable $busy ) {
		global $wpdb;

		$key = self::key( $name );
		if ( isset( self::$held[ $key ] ) || (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $key, $wait_seconds ) ) !== '1' ) {
			return $busy();
		}
		self::$held[ $key ] = true;
		try {
			return $work();
		} finally {
			unset( self::$held[ $key ] );
			$wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $key ) );
		}
	}

	/** Locks are shared by the whole database server, and a name holds at most 64 characters. */
	public static function key( string $name ): string {
		global $wpdb;
		return 'rondo_' . md5( DB_NAME . '|' . $wpdb->prefix . '|' . $name );
	}
}
