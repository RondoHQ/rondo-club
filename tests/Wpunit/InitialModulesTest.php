<?php

namespace Tests\Wpunit;

use Tests\Support\RondoTestCase;

class InitialModulesTest extends RondoTestCase {

	public function test_preloads_only_static_dependencies_of_the_app_shell(): void {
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
	}
}
