<?php

namespace Tests\Wpunit;

use Tests\Support\RondoTestCase;

class InitialModulesTest extends RondoTestCase {

	public function test_only_direct_profile_visits_preload_the_profile_without_its_dialogs(): void {
		$manifest = [
			'src/main.jsx'                      => [
				'file'           => 'main.js',
				'imports'        => [ 'shared' ],
				'dynamicImports' => [ 'src/pages/People/PersonDetail.jsx' ],
			],
			'shared'                            => [
				'file'    => 'shared.js',
				'imports' => [ 'runtime', 'src/main.jsx', 'missing' ],
			],
			'runtime'                           => [ 'file' => 'runtime.js' ],
			'src/pages/People/PersonDetail.jsx' => [
				'file'           => 'person.js',
				'imports'        => [ 'shared', 'src/main.jsx', 'missing' ],
				'dynamicImports' => [ 'editor' ],
			],
			'editor'                            => [ 'file' => 'editor.js' ],
		];

		$this->assertSame( [ 'main.js', 'shared.js', 'runtime.js' ], rondo_initial_modules( $manifest ) );
		$this->assertSame( [ 'main.js', 'person.js', 'shared.js', 'runtime.js' ], rondo_initial_modules( $manifest, true ) );
	}

	public function test_snapshot_uses_the_current_users_rest_permissions(): void {
		$user = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $user );
		$id = $this->createPerson( [], [ 'first_name' => 'Test' ] );
		rondo_register_profile_controllers();
		global $wp_rest_server;
		$wp_rest_server = null;
		$account        = [
			'id'                    => $user,
			'is_kader'              => true,
			'can_access_financieel' => false,
		];
		$data           = rondo_profile_snapshot( $id, $account );
		$this->assertSame( $user, $data['userId'] );
		$this->assertSame( $id, $data['person']['id'] );
		$this->assertSame( $id, $data['shifts']['person_id'] );
		$this->assertArrayNotHasKey( 'finance', $data );
		$this->assertSame( [], rondo_profile_snapshot( PHP_INT_MAX, $account ) );
		$this->assertSame( [], rondo_profile_snapshot( $id, [ 'is_kader' => false ] + $account ) );
		$this->assertSame( [], rondo_profile_snapshot( $id, [ 'id' => $user + 1 ] + $account ) );
		wp_set_current_user( 0 );
		$this->assertSame( [], rondo_profile_snapshot( $id, $account ) );
	}
}
