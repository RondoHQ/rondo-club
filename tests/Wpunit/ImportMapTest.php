<?php

namespace Tests\Wpunit;

use Tests\Support\RondoTestCase;

/**
 * The build imports its files by fixed names. Without the map, or with the map
 * after the first modulepreload, older browsers show an empty app.
 */
class ImportMapTest extends RondoTestCase {

	private const DIST = RONDO_THEME_DIR . '/dist';

	private array $created = [];

	protected function tear_down(): void {
		foreach ( $this->created as $path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Only removes what this test made.
			is_dir( $path ) ? rmdir( $path ) : unlink( $path );
		}
		wp_dequeue_style( 'prm-theme-style' );
		wp_deregister_style( 'prm-theme-style' );
		wp_dequeue_script( 'prm-theme-script' );
		wp_deregister_script( 'prm-theme-script' );
		parent::tear_down();
	}

	/** CI runs the PHP suite without a frontend build. Never replace a real one. */
	private function add_build_file( string $path, array $content ): void {
		if ( file_exists( $path ) ) {
			return;
		}
		foreach ( [ self::DIST, dirname( $path ) ] as $dir ) {
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
				array_unshift( $this->created, $dir );
			}
		}
		file_put_contents( $path, wp_json_encode( $content ) );
		array_unshift( $this->created, $path );
	}

	private function render( string $content ): string {
		$path = wp_tempnam( 'importmap' );
		file_put_contents( $path, $content );
		array_unshift( $this->created, $path );
		return get_echo( 'rondo_print_import_map', [ $path ] );
	}

	public function test_the_map_comes_before_the_first_module(): void {
		$this->add_build_file( self::DIST . '/.vite/manifest.json', [ 'src/main.jsx' => [ 'file' => 'assets/main-abcd1234.js' ] ] );
		$this->add_build_file( self::DIST . '/importmap.json', [ 'imports' => [ '/assets/main-fixedkey.js' => '/assets/main-abcd1234.js' ] ] );

		$html = get_echo( 'wp_head' );

		$map = strpos( $html, '<script type="importmap">' );
		$this->assertNotFalse( $map );
		$this->assertSame( 1, substr_count( $html, 'type="importmap"' ) );
		$this->assertGreaterThan( $map, strpos( $html, '<link rel="modulepreload"' ) );
		$module = strpos( $html, 'type="module"' );
		$this->assertTrue( $module === false || $module > $map );
	}

	public function test_the_map_is_printed_unchanged_and_cannot_close_its_script_tag(): void {
		$imports = [ '/assets/a</script><script>alert(1)//.js' => '/assets/a-1.js' ];
		$html    = $this->render( wp_json_encode( [ 'imports' => $imports ] ) );

		$this->assertSame( 1, substr_count( $html, '</script>' ) );
		$this->assertMatchesRegularExpression( '#^<script type="importmap">\s*(\{.*\})\s*</script>\s*$#', $html );
		$this->assertSame( [ 'imports' => $imports ], json_decode( substr( $html, strpos( $html, '{' ), strrpos( $html, '}' ) - strpos( $html, '{' ) + 1 ), true ) );
	}

	public function test_nothing_is_printed_without_a_usable_map(): void {
		// WordPress reports the broken file in debug mode; the page must stay clean either way.
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );

		$this->assertSame( '', get_echo( 'rondo_print_import_map', [ self::DIST . '/no-such-map.json' ] ) );
		foreach ( [ '', '{"imports":', 'null', '"text"', '[]', '{"imports":{}}', '{"imports":"text"}' ] as $content ) {
			$this->assertSame( '', $this->render( $content ), $content );
		}
	}
}
