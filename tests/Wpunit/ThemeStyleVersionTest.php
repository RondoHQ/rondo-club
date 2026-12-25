<?php

namespace Tests\Wpunit;

use Tests\Support\RondoTestCase;

class ThemeStyleVersionTest extends RondoTestCase {

	private const MANIFEST = RONDO_THEME_DIR . '/dist/.vite/manifest.json';

	private array $created = [];

	protected function set_up(): void {
		parent::set_up();

		// CI runs the PHP suite without a frontend build. Never replace a real one.
		if ( ! file_exists( self::MANIFEST ) ) {
			foreach ( [ dirname( self::MANIFEST, 2 ), dirname( self::MANIFEST ) ] as $dir ) {
				if ( ! is_dir( $dir ) ) {
					wp_mkdir_p( $dir );
					array_unshift( $this->created, $dir );
				}
			}
			file_put_contents( self::MANIFEST, wp_json_encode( [ 'src/main.jsx' => [ 'css' => [ 'assets/main-abc123.css' ] ] ] ) );
			array_unshift( $this->created, self::MANIFEST );
		}
	}

	protected function tear_down(): void {
		foreach ( $this->created as $path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Only removes what set_up() made.
			is_dir( $path ) ? rmdir( $path ) : unlink( $path );
		}
		wp_dequeue_style( 'prm-theme-style' );
		wp_deregister_style( 'prm-theme-style' );
		wp_dequeue_script( 'prm-theme-script' );
		wp_deregister_script( 'prm-theme-script' );
		parent::tear_down();
	}

	public function test_the_main_stylesheet_url_has_no_version_query(): void {
		$manifest = json_decode( file_get_contents( self::MANIFEST ), true );
		$file     = $manifest['src/main.jsx']['css'][0];

		// Another test may have printed the page head; WordPress prints a style only once.
		wp_styles()->done = array_diff( wp_styles()->done, [ 'prm-theme-style' ] );
		rondo_theme_enqueue_assets();

		$this->assertTrue( wp_style_is( 'prm-theme-style', 'enqueued' ) );
		$this->assertNull( wp_styles()->registered['prm-theme-style']->ver );

		// The service worker and lazy chunks request this exact URL, so the page must too.
		$html = get_echo( 'wp_print_styles', [ [ 'prm-theme-style' ] ] );
		$this->assertMatchesRegularExpression( '#href=([\'"])' . preg_quote( RONDO_THEME_URL . '/dist/' . $file, '#' ) . '\1#', $html );
	}
}
