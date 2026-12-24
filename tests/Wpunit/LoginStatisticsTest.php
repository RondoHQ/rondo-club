<?php

namespace Tests\Wpunit;

use Rondo\REST\Users;
use Rondo\Users\LoginStatistics;
use Tests\Support\RondoTestCase;

class LoginStatisticsTest extends RondoTestCase {

	public function test_only_completed_logins_count_and_only_admins_can_read_totals(): void {
		$server  = $this->bootRestControllers( [ Users::class ] );
		$request = new \WP_REST_Request( 'GET', '/rondo/v1/users/login-statistics' );
		$member  = self::factory()->user->create_and_get( [ 'user_pass' => 'correct-password' ] );
		$admin   = self::factory()->user->create_and_get( [ 'role' => 'administrator' ] );
		add_filter( 'send_auth_cookies', '__return_false' );

		$this->assertSame( 401, $server->dispatch( $request )->get_status() );
		$this->assertWPError(
			wp_signon(
			[
				'user_login'    => $member->user_login,
				'user_password' => 'wrong',
			]
			)
			);
		$this->assertSame( [], LoginStatistics::daily() );
		$this->assertNotWPError(
			wp_signon(
			[
				'user_login'    => $member->user_login,
				'user_password' => 'correct-password',
			]
			)
			);
		do_action( 'magic_login_logged_in', $member, [] );
		do_action( 'wp_login', $member->user_login, $member );
		do_action( 'two_factor_user_authenticated', $admin, null );

		wp_set_current_user( $member->ID );
		$this->assertSame( 403, $server->dispatch( $request )->get_status() );
		wp_set_current_user( $admin->ID );
		$response = $server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			[
				[
					'date'     => current_datetime()->format( 'Y-m-d' ),
					'accounts' => 2,
					'logins'   => 3,
				],
			],
			$response->get_data()
		);
	}

	public function test_site_midnight_resets_unique_accounts_and_discards_old_hashes(): void {
		$user = self::factory()->user->create_and_get();
		// The same instant is one calendar day apart in these two site time zones.
		update_option( 'timezone_string', 'Pacific/Honolulu' );
		do_action( 'wp_login', $user->user_login, $user );
		do_action( 'wp_login', $user->user_login, $user );
		$yesterday = current_datetime()->format( 'Y-m-d' );
		$seen      = get_option( 'rondo_login_statistics' )['seen'];

		update_option( 'timezone_string', 'Pacific/Kiritimati' );
		do_action( 'wp_login', $user->user_login, $user );
		$today = current_datetime()->format( 'Y-m-d' );
		$rows  = LoginStatistics::daily();
		$this->assertSame( [ $today, $yesterday ], array_column( $rows, 'date' ) );
		$this->assertSame( [ 1, 1 ], array_column( $rows, 'accounts' ) );
		$this->assertSame( [ 1, 2 ], array_column( $rows, 'logins' ) );
		$this->assertSame( [], array_intersect_key( $seen, get_option( 'rondo_login_statistics' )['seen'] ) );
	}

	public function test_history_includes_zero_days_and_removes_expired_totals(): void {
		$old = current_datetime()->modify( '-30 days' )->format( 'Y-m-d' );
		update_option(
			'rondo_login_statistics',
			[
				'started' => $old,
				'date'    => $old,
				'days'    => [
					$old => [
						'accounts' => 1,
						'logins'   => 2,
					],
				],
			]
		);
		$user = self::factory()->user->create_and_get();
		do_action( 'wp_login', $user->user_login, $user );
		$rows = LoginStatistics::daily();
		$this->assertCount( 30, $rows );
		$this->assertSame( 0, $rows[1]['accounts'] );
		$this->assertSame( 0, $rows[1]['logins'] );
		$this->assertArrayNotHasKey( $old, get_option( 'rondo_login_statistics' )['days'] );
	}
}
