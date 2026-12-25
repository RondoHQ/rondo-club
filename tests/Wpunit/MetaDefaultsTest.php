<?php

namespace Tests\Wpunit;

use Rondo\Fields\MetaDefaults;
use Tests\Support\RondoTestCase;

class MetaDefaultsTest extends RondoTestCase {

	private const HOOK = 'default_post_metadata';
	private const CORE = 'filter_default_metadata';

	private array $registered_keys;

	public function set_up(): void {
		parent::set_up();
		$this->registered_keys = $GLOBALS['wp_meta_keys'];
	}

	public function tear_down(): void {
		$GLOBALS['wp_meta_keys'] = $this->registered_keys;
		parent::tear_down();
	}

	/** The rondo callback answers exactly what core's own callback answers. */
	private function assert_same_as_core( $expected, int $id, $key, bool $single ): void {
		foreach ( [ $single ? '' : [], 'earlier filter' ] as $value ) {
			$core = filter_default_metadata( $value, $id, $key, $single, 'post' );
			$this->assertSame( $core, MetaDefaults::filter( $value, $id, $key, $single, 'post' ) );
		}
		$this->assertSame( $expected, get_metadata( 'post', $id, $key, $single ) );
	}

	public static function registrations(): array {
		return [
			'absent key'                    => [ [], '', [] ],
			'registered without a default'  => [ [ 'person' => [] ], '', [] ],
			'subtype default'               => [ [ 'person' => [ 'default' => 'a' ] ], 'a', [ 'a' ] ],
			'default of another subtype'    => [ [ 'team' => [ 'default' => 'a' ] ], '', [] ],
			'falsy default'                 => [ [ 'person' => [ 'default' => '' ] ], '', [ '' ] ],
			'default for every subtype'     => [ [ '' => [ 'default' => 'a' ] ], 'a', [ 'a' ] ],
			'empty subtype takes priority'  => [
				[
					'person' => [ 'default' => 'own' ],
					''       => [ 'default' => 'shared' ],
				],
				'shared',
				[ 'shared' ],
			],
			'empty subtype without default' => [
				[
					''       => [],
					'person' => [ 'default' => 'own' ],
				],
				'own',
				[ 'own' ],
			],
		];
	}

	/** @dataProvider registrations */
	public function test_matches_core( array $registrations, $single, array $multiple ): void {
		$id = $this->createPerson();
		foreach ( $registrations as $subtype => $args ) {
			$this->assertTrue(
				register_meta(
				'post',
				'md_key',
				$args + [
					'object_subtype' => $subtype,
					'type'           => 'string',
					'single'         => true,
				]
				)
				);
		}
		$this->assert_same_as_core( $single, $id, 'md_key', true );
		$this->assert_same_as_core( $multiple, $id, 'md_key', false );

		update_post_meta( $id, 'md_key', 'stored' );
		$this->assertSame( 'stored', get_post_meta( $id, 'md_key', true ) );
	}

	public function test_null_default_still_counts_as_a_default(): void {
		$id = $this->createPerson();
		// register_meta() refuses null for most types, but core reads it with array_key_exists().
		$GLOBALS['wp_meta_keys']['post']['person']['md_key'] = [ 'default' => null ];
		$this->assert_same_as_core( null, $id, 'md_key', true );
		$this->assert_same_as_core( [ null ], $id, 'md_key', false );
	}

	public function test_numeric_key_matches_core(): void {
		$id = $this->createPerson();
		register_post_meta(
			'person',
			'123',
			[
				'type'    => 'string',
				'single'  => true,
				'default' => 'a',
			]
			);
		foreach ( [ '123', 123 ] as $key ) {
			$this->assertSame(
				filter_default_metadata( '', $id, $key, true, 'post' ),
				MetaDefaults::filter( '', $id, $key, true, 'post' )
			);
		}
	}

	public function test_late_registration_and_unregistration_take_effect(): void {
		$id = $this->createPerson();
		$this->assert_same_as_core( '', $id, 'md_key', true );
		$this->assertFalse( has_filter( self::HOOK, self::CORE ) );

		register_post_meta(
			'person',
			'md_key',
			[
				'type'    => 'string',
				'single'  => true,
				'default' => 'late',
			]
			);
		$this->assertSame( 10, has_filter( self::HOOK, self::CORE ), 'register_meta() hooks core again.' );
		$this->assert_same_as_core( 'late', $id, 'md_key', true );
		$this->assertFalse( has_filter( self::HOOK, self::CORE ), 'The next read removes it.' );
		$this->assertSame( 10, has_filter( self::HOOK, [ MetaDefaults::class, 'filter' ] ) );
		$this->assert_same_as_core( 'late', $id, 'md_key', true );

		unregister_post_meta( 'person', 'md_key' );
		$this->assert_same_as_core( '', $id, 'md_key', true );
	}

	public function test_no_defaults_while_wordpress_is_installing(): void {
		$id = $this->createPerson();
		register_post_meta(
			'person',
			'md_key',
			[
				'type'    => 'string',
				'single'  => true,
				'default' => 'a',
			]
			);
		$before = wp_installing( true );
		try {
			$this->assert_same_as_core( '', $id, 'md_key', true );
		} finally {
			wp_installing( $before );
		}
	}

	public function test_without_any_registered_post_meta(): void {
		$id = $this->createPerson();
		unset( $GLOBALS['wp_meta_keys']['post'] );
		$this->assert_same_as_core( '', $id, 'md_key', true );
		$GLOBALS['wp_meta_keys'] = null;
		$this->assert_same_as_core( '', $id, 'md_key', true );
	}

	/** Every key the theme registers, on a post of every type, plus a post that does not exist. */
	public function test_every_registered_key_matches_core(): void {
		$keys = [ 'md_key' ];
		foreach ( $GLOBALS['wp_meta_keys']['post'] as $registered ) {
			$keys = array_merge( $keys, array_keys( $registered ) );
		}
		$ids = [ 0, PHP_INT_MAX ];
		foreach ( array_keys( $GLOBALS['wp_meta_keys']['post'] ) as $type ) {
			$ids[] = self::factory()->post->create( [ 'post_type' => $type ?: 'post' ] );
		}
		$this->assertGreaterThan( 300, count( $keys ) );
		foreach ( $ids as $id ) {
			foreach ( array_unique( $keys ) as $key ) {
				foreach ( [ true, false ] as $single ) {
					$value = $single ? '' : [];
					$this->assertSame(
						filter_default_metadata( $value, $id, $key, $single, 'post' ),
						MetaDefaults::filter( $value, $id, $key, $single, 'post' ),
						"$key on post $id"
					);
				}
			}
		}
	}
}
