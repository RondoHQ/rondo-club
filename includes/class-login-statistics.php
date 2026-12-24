<?php
/** Daily counts for the administrator's user overview. */

namespace Rondo\Users;

final class LoginStatistics {

	private const OPTION = 'rondo_login_statistics';
	private const DAYS   = 30;

	public function __construct() {
		// Password and Magic Login both fire wp_login. Two Factor finishes in a separate request.
		add_action( 'wp_login', [ $this, 'on_login' ], 10, 3 );
		add_action( 'two_factor_user_authenticated', [ $this, 'record' ] );
	}

	public function on_login( string $login, \WP_User $user, $source = null ): void {
		if ( $source === 'rondo_account_switch' ) {
			return;
		}
		if ( class_exists( 'Two_Factor_Core' ) && \Two_Factor_Core::is_user_using_two_factor( $user ) ) {
			return;
		}
		$this->record( $user );
	}

	/** Serialize simultaneous logins across PHP workers on the shared host. */
	public function record( \WP_User $user ): void {
		$file = fopen( get_temp_dir() . 'rondo-logins-' . md5( ABSPATH ) . '.lock', 'c' );
		if ( ! $file ) {
			return;
		}
		try {
			if ( ! flock( $file, LOCK_EX ) ) {
				return;
			}
			$now   = current_datetime();
			$today = $now->format( 'Y-m-d' );
			$first = $now->modify( '-' . ( self::DAYS - 1 ) . ' days' )->format( 'Y-m-d' );
			$stats = get_option( self::OPTION, [] );

			// Keep only daily totals once another day starts. Never store usernames or raw IDs.
			if ( ( $stats['date'] ?? '' ) !== $today ) {
				$stats['date']    = $today;
				$stats['started'] = $stats['started'] ?? $today;
				$stats['seen']    = [];
				$stats['days']    = array_filter( $stats['days'] ?? [], static fn( $date ) => $date >= $first, ARRAY_FILTER_USE_KEY );
			}
			$key                     = wp_hash( 'rondo-login|' . $today . '|' . $user->ID, 'auth', 'sha256' );
			$stats['seen'][ $key ]   = true;
			$stats['days'][ $today ] = [
				'accounts' => count( $stats['seen'] ),
				'logins'   => ( $stats['days'][ $today ]['logins'] ?? 0 ) + 1,
			];
			update_option( self::OPTION, $stats, false );
		} finally {
			fclose( $file );
		}
	}

	/** Newest first, including days without logins since tracking began. */
	public static function daily(): array {
		$stats = get_option( self::OPTION, [] );
		$day   = current_datetime()->setTime( 12, 0 );
		$rows  = [];
		for ( $i = 0; $i < self::DAYS; ++$i ) {
			$date = $day->format( 'Y-m-d' );
			if ( empty( $stats['started'] ) || $date < $stats['started'] ) {
				break;
			}
			$rows[] = [
				'date'     => $date,
				'accounts' => $stats['days'][ $date ]['accounts'] ?? 0,
				'logins'   => $stats['days'][ $date ]['logins'] ?? 0,
			];
			$day    = $day->modify( '-1 day' );
		}
		return $rows;
	}
}
