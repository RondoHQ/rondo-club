<?php

namespace Tests\Wpunit;

use Tests\Support\RondoTestCase;

class AppShellStylesTest extends RondoTestCase {

	private const CORE_STYLES = [ 'wp-block-library', 'classic-theme-styles', 'global-styles', 'wp-block-styles-placeholder' ];

	protected function set_up(): void {
		parent::set_up();
		$this->reset_assets();
	}

	protected function tear_down(): void {
		$this->reset_assets();
		parent::tear_down();
	}

	private function reset_assets(): void {
		unset( $GLOBALS['wp_styles'], $GLOBALS['wp_scripts'] );
	}

	public function test_app_page_leaves_out_wordpress_block_and_global_styles(): void {
		ob_start();
		include get_template_directory() . '/index.php';
		$html = ob_get_clean();

		$this->assertStringContainsString( '<div id="root">', $html );
		$this->assertStringContainsString( 'window.rondoConfig', $html );
		foreach ( self::CORE_STYLES as $handle ) {
			$this->assertStringNotContainsString( $handle, $html );
		}
		$this->assertStringNotContainsString( '--wp--preset', $html );
	}

	public function test_other_pages_keep_the_wordpress_styles(): void {
		ob_start();
		wp_head();
		wp_footer();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'wp-block-library', $html );
		$this->assertStringContainsString( 'classic-theme-styles', $html );
		$this->assertStringContainsString( '--wp--preset', $html );
	}
}
