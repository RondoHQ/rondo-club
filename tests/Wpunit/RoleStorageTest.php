<?php

namespace Tests\Wpunit;

use Rondo\Core\UserRoles;
use Rondo\REST\Capabilities;
use Tests\Support\RondoTestCase;

/**
 * Role changes reach the database complete and in one write.
 */
class RoleStorageTest extends RondoTestCase {

	/** @var array<string, mixed> */
	private array $original;

	protected function set_up(): void {
		parent::set_up();
		( new UserRoles() )->register_role();
		$this->original = wp_roles()->roles;
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->bootRestControllers( [ Capabilities::class ] );
	}

	protected function tear_down(): void {
		// The roles outlive the test transaction in memory.
		wp_roles()->use_db = true;
		wp_cache_delete( 'alloptions', 'options' );
		update_option( wp_roles()->role_key, $this->original );
		wp_roles()->for_site();
		parent::tear_down();
	}

	/** The roles as another request would load them. */
	private function stored(): array {
		global $wpdb;
		return maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", wp_roles()->role_key ) ) );
	}

	/** Store roles behind the back of this request and its object cache. */
	private function store_elsewhere( array $roles ): void {
		global $wpdb;
		$wpdb->update( $wpdb->options, [ 'option_value' => serialize( $roles ) ], [ 'option_name' => wp_roles()->role_key ] );
	}

	private function save( array $roles ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/rondo/v1/settings/capability-matrix' );
		$request->set_param( 'roles', $roles );
		return rest_do_request( $request );
	}

	private function matrix(): array {
		return rest_do_request( new \WP_REST_Request( 'GET', '/rondo/v1/settings/capability-matrix' ) )->get_data()['roles'];
	}

	/** Every value written to the roles option while $work runs. */
	private function writes( callable $work ): array {
		$writes = [];
		$listen = static function ( $old, $value ) use ( &$writes ) {
			$writes[] = $value;
		};
		add_action( 'update_option_' . wp_roles()->role_key, $listen, 10, 2 );
		$work();
		remove_action( 'update_option_' . wp_roles()->role_key, $listen );
		return $writes;
	}

	public function test_saving_the_whole_matrix_is_one_write_and_no_write_without_changes(): void {
		global $wpdb;

		$matrix = $this->matrix();
		$this->save( $matrix );
		$matrix['rondo_vog']['capabilities']['fairplay'] = true;

		$queries = $wpdb->num_queries;
		$writes  = $this->writes( fn() => $this->assertSame( 200, $this->save( $matrix )->get_status() ) );
		$this->assertLessThan( 10, $wpdb->num_queries - $queries );
		$this->assertCount( 1, $writes );
		$this->assertTrue( $writes[0]['rondo_vog']['capabilities']['fairplay'] );
		$this->assertTrue( $writes[0]['rondo_vog']['capabilities']['read_rondo_discipline_cases'] );
		$this->assertSame( $writes[0], $this->stored() );

		$queries = $wpdb->num_queries;
		$this->assertSame( [], $this->writes( fn() => $this->save( $matrix ) ) );
		$this->assertLessThan( 10, $wpdb->num_queries - $queries );
	}

	public function test_role_upgrade_and_registration_are_one_write_each(): void {
		$role = get_role( 'rondo_bestuur' );
		$role->remove_cap( 'enquetes' );
		update_option( UserRoles::ROLES_VERSION_OPTION, 18 );

		$this->assertCount( 1, $this->writes( fn() => ( new UserRoles() )->maybe_upgrade_roles() ) );
		$this->assertTrue( $this->stored()['rondo_bestuur']['capabilities']['enquetes'] );
		$this->assertSame( UserRoles::ROLES_VERSION, (int) get_option( UserRoles::ROLES_VERSION_OPTION ) );

		remove_role( 'rondo_vog' );
		$this->assertCount( 1, $this->writes( fn() => ( new UserRoles() )->ensure_role_exists() ) );
		$this->assertTrue( $this->stored()['rondo_vog']['capabilities']['vog'] );
	}

	public function test_foreign_and_denied_capabilities_and_other_roles_survive(): void {
		$role = get_role( 'rondo_vog' );
		$role->add_cap( 'plugin_cap' );
		$role->add_cap( 'denied_cap', false );
		$role->add_cap( 'fairplay', false );
		$others = $this->stored();
		unset( $others['rondo_vog'] );

		$this->save(
			[
				'rondo_vog' => [
					'capabilities' => [
						'kaderlijst'     => true,
						'fairplay'       => false,
						'manage_options' => true,
					],
				],
			]
			);

		$stored = $this->stored();
		$caps   = $stored['rondo_vog']['capabilities'];
		$this->assertTrue( $caps['plugin_cap'] );
		$this->assertFalse( $caps['denied_cap'] );
		$this->assertFalse( $caps['fairplay'] );
		$this->assertTrue( $caps['kaderlijst'] );
		$this->assertArrayNotHasKey( 'manage_options', $caps );
		unset( $stored['rondo_vog'] );
		$this->assertSame( $others, $stored );
	}

	public function test_roles_and_users_in_the_same_request_follow_the_save(): void {
		$user_id = $this->createRondoUser( [ 'role' => 'rondo_vog' ] );
		$this->assertFalse( user_can( $user_id, 'financieel' ) );

		$this->save( [ 'rondo_vog' => [ 'capabilities' => [ 'financieel' => true ] ] ] );
		clean_user_cache( $user_id );

		$this->assertTrue( get_role( 'rondo_vog' )->has_cap( 'edit_rondo_invoices' ) );
		$this->assertTrue( user_can( $user_id, 'financieel' ) );
		$this->assertTrue( user_can( $user_id, 'edit_rondo_invoices' ) );
		$this->assertSame( wp_roles()->roles, $this->stored() );
		$this->assertTrue( wp_roles()->use_db );
	}

	public function test_an_exception_changes_nothing_and_leaves_writing_on(): void {
		$before = $this->stored();
		$role   = get_role( 'rondo_vog' );

		try {
			UserRoles::change_roles(
				static function () {
					get_role( 'rondo_vog' )->add_cap( 'financieel' );
					add_role( 'rondo_halfway', 'Halfway' );
					remove_role( 'rondo_fairplay' );
					throw new \RuntimeException( 'halfway' );
				}
			);
			$this->fail( 'The exception must reach the caller.' );
		} catch ( \RuntimeException $error ) {
			$this->assertSame( 'halfway', $error->getMessage() );
		}

		$this->assertSame( $before, $this->stored() );
		$this->assertSame( $before, wp_roles()->roles );
		$this->assertFalse( $role->has_cap( 'financieel' ) );
		$this->assertNull( get_role( 'rondo_halfway' ) );
		$this->assertNotNull( get_role( 'rondo_fairplay' ) );

		$role->add_cap( 'later' );
		$this->assertTrue( $this->stored()['rondo_vog']['capabilities']['later'] );
	}

	public function test_a_failed_write_is_reported_and_retried_later(): void {
		$before = $this->stored();
		$block  = static fn( $query ) => preg_match( '/^UPDATE.*user_roles/s', $query ) ? 'UPDATE rondo_no_such_table SET a = 1' : $query;
		update_option( UserRoles::ROLES_VERSION_OPTION, 18 );
		get_role( 'rondo_bestuur' )->remove_cap( 'enquetes' );
		$events = did_action( 'rondo_freescout_role_access_changed' );

		global $wpdb;
		$wpdb->suppress_errors( true );
		add_filter( 'query', $block );
		$response = $this->save( [ 'rondo_vog' => [ 'capabilities' => [ 'financieel' => true ] ] ] );
		( new UserRoles() )->maybe_upgrade_roles();
		$custom = UserRoles::add_custom_role( 'Niet opgeslagen' );
		remove_filter( 'query', $block );
		$wpdb->suppress_errors( false );

		$this->assertSame( 500, $response->get_status() );
		$this->assertSame( $events, did_action( 'rondo_freescout_role_access_changed' ) );
		$this->assertFalse( get_role( 'rondo_vog' )->has_cap( 'financieel' ) );
		$this->assertInstanceOf( \WP_Error::class, $custom );
		$this->assertArrayNotHasKey( 'rondo_niet-opgeslagen', UserRoles::get_custom_roles() );
		$this->assertSame( 18, (int) get_option( UserRoles::ROLES_VERSION_OPTION ) );
		$this->assertArrayNotHasKey( 'enquetes', $this->stored()['rondo_bestuur']['capabilities'] );

		( new UserRoles() )->maybe_upgrade_roles();
		$this->assertSame( UserRoles::ROLES_VERSION, (int) get_option( UserRoles::ROLES_VERSION_OPTION ) );
		$this->assertTrue( $this->stored()['rondo_bestuur']['capabilities']['enquetes'] );
		$this->assertSame( array_keys( $before ), array_keys( $this->stored() ) );
	}

	public function test_a_save_keeps_what_another_request_stored_meanwhile(): void {
		$roles = $this->stored();
		$roles['rondo_fairplay']['capabilities']['kaderlijst'] = true;
		$roles['rondo_vog']['capabilities']['feedback']        = true;
		$this->store_elsewhere( $roles );

		$this->save( [ 'rondo_vog' => [ 'capabilities' => [ 'financieel_read' => true ] ] ] );

		$stored = $this->stored();
		$this->assertTrue( $stored['rondo_fairplay']['capabilities']['kaderlijst'] );
		$this->assertTrue( $stored['rondo_vog']['capabilities']['feedback'] );
		$this->assertTrue( $stored['rondo_vog']['capabilities']['read_rondo_feedback_items'] );
		$this->assertTrue( $stored['rondo_vog']['capabilities']['financieel_read'] );
		$this->assertSame( $stored, get_option( wp_roles()->role_key ) );
	}

	public function test_the_same_roles_stored_by_another_request_count_as_stored(): void {
		$wanted                                        = $this->stored();
		$wanted['rondo_vog']['capabilities']['shared'] = true;

		// Another request finishes the same change between our read and our write.
		$race = function () use ( $wanted ) {
			$this->store_elsewhere( $wanted );
		};
		add_action( 'update_option', $race );
		$stored = UserRoles::change_roles( static fn() => get_role( 'rondo_vog' )->add_cap( 'shared' ) );
		remove_action( 'update_option', $race );

		$this->assertTrue( $stored );
		$this->assertSame( $wanted, $this->stored() );
		$this->assertSame( $wanted, get_option( wp_roles()->role_key ) );
		$this->assertTrue( get_role( 'rondo_vog' )->has_cap( 'shared' ) );
	}

	public function test_roles_defined_in_code_are_changed_in_memory_only(): void {
		wp_roles()->use_db = false;
		$writes            = $this->writes( fn() => UserRoles::sync_role_capabilities( 'rondo_vog' ) );
		$this->assertSame( [], $writes );
		$this->assertFalse( wp_roles()->use_db );
	}

	public function test_a_concurrent_external_role_edit_is_not_overwritten(): void {
		$other = $this->stored();
		$other['administrator']['capabilities']['external_test'] = true;
		$saved = UserRoles::change_roles(
			static function () use ( $other ) {
				get_role( 'administrator' )->add_cap( 'our_test' );
				update_option( wp_roles()->role_key, $other );
			}
		);
		$this->assertFalse( $saved );
		$this->assertSame( $other, $this->stored() );
	}
}
