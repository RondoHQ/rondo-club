<?php

namespace Tests\Wpunit;

use Google\Client;
use Google\Service\Walletobjects;
use Tests\Support\RondoTestCase;

/**
 * Composer removes every Google API service that composer.json does not list.
 *
 * Add a service to `extra.google/apiclient-services` in composer.json before
 * using it, then delete vendor/google/apiclient-services and run `composer install`.
 */
class GoogleServicesTest extends RondoTestCase {

	/**
	 * Services that composer.json keeps.
	 *
	 * @return string[]
	 */
	private function kept_services(): array {
		$composer = json_decode( (string) file_get_contents( get_template_directory() . '/composer.json' ), true );

		return $composer['extra']['google/apiclient-services'] ?? [];
	}

	public function test_wallet_classes_used_by_the_google_pass_exist(): void {
		$service = new Walletobjects( new Client() );

		$this->assertInstanceOf( Walletobjects\Resource\Genericclass::class, $service->genericclass );
		$this->assertInstanceOf( Walletobjects\Resource\Genericobject::class, $service->genericobject );

		foreach ( [ 'Barcode', 'GenericClass', 'GenericObject', 'Image', 'ImageUri', 'TextModuleData' ] as $model ) {
			$this->assertTrue( class_exists( Walletobjects::class . '\\' . $model ), $model );
		}
	}

	public function test_only_listed_services_are_installed(): void {
		$directories = glob( get_template_directory() . '/vendor/google/apiclient-services/src/*', GLOB_ONLYDIR );

		$this->assertEqualsCanonicalizing( $this->kept_services(), array_map( 'basename', $directories ) );
	}

	public function test_every_service_the_theme_mentions_is_listed(): void {
		$theme = get_template_directory();
		$files = [ $theme . '/functions.php' ];
		foreach ( [ 'includes', 'mu-plugins', 'bin' ] as $directory ) {
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $theme . '/' . $directory, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( $file->getExtension() === 'php' ) {
					$files[] = $file->getPathname();
				}
			}
		}

		$used = [];
		foreach ( $files as $file ) {
			preg_match_all( '/Google(?:\\\\+|_)Service(?:\\\\+|_)([A-Za-z0-9]+)/', (string) file_get_contents( $file ), $matches );
			$used = array_merge( $used, $matches[1] );
		}

		// These two belong to google/apiclient itself and are always installed.
		$used = array_diff( array_unique( $used ), [ 'Exception', 'Resource' ] );

		$this->assertContains( 'Walletobjects', $used );
		$this->assertSame( [], array_values( array_diff( $used, $this->kept_services() ) ) );
	}
}
