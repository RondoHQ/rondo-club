<?php

namespace Tests\Wpunit;

use Rondo\Data\InverseRelationships;
use Rondo\Fields\Fields;
use Rondo\People\ParentRelationshipService;
use Tests\Support\RondoTestCase;

/** Family lookups read only plausible people, and still find everyone the full check would. */
class FamilyLookupPerformanceTest extends RondoTestCase {

	private function children_of( int $parent, ?int $except = null ): array {
		return ( new \ReflectionMethod( InverseRelationships::class, 'get_children_of_parent' ) )
			->invoke( new InverseRelationships(), $parent, $except );
	}

	private function people_with( string $email ): array {
		return ( new \ReflectionMethod( ParentRelationshipService::class, 'find_people_by_email' ) )
			->invoke( new ParentRelationshipService(), $email );
	}

	/** Store raw rows, as old imports did, without the field layer. */
	private function person_with_rows( array $rows, $count = null, array $post = [] ): int {
		$person = $this->createPerson( $post );
		update_post_meta( $person, 'relationships', $count ?? count( $rows ) );
		foreach ( $rows as $index => [ $related, $type ] ) {
			update_post_meta( $person, "relationships_{$index}_related_person", $related );
			update_post_meta( $person, "relationships_{$index}_relationship_type", $type );
		}
		return $person;
	}

	public function test_children_are_found_in_every_stored_shape(): void {
		$parent = $this->createPerson();
		$other  = $this->createPerson();
		$type   = InverseRelationships::TYPE_PARENT;
		$found  = [
			$this->person_with_rows( [ [ $parent, $type ] ] ),
			$this->person_with_rows( [ [ $other, $type ], [ $other, 99 ], [ $parent, (string) $type ] ] ),
			$this->person_with_rows( [ [ " {$parent} ", $type ] ] ),
			$this->person_with_rows( [ [ "00{$parent}", $type ] ] ),
			$this->person_with_rows( [ [ "{$parent}.0", $type ] ] ),
			$this->person_with_rows( [ [ [ 'ID' => $parent ], $type ] ] ),
			$this->person_with_rows( [ [ [ (string) $parent ], [ $type ] ] ] ),
			$this->person_with_rows( [ [ $parent, $type ] ], '1.0' ),
		];
		foreach ( [ $parent, (string) $parent ] as $id ) {
			$person = $this->createPerson();
			update_post_meta(
				$person,
				'relationships',
				[
					[
						'related_person'    => $id,
						'relationship_type' => $type,
					],
				]
			);
			$found[] = $person;
		}
		// Not children: another type, another person, a removed row and an unpublished person.
		$this->person_with_rows( [ [ $parent, InverseRelationships::TYPE_CHILD ] ] );
		$this->person_with_rows( [ [ (int) "{$parent}1", $type ] ] );
		$this->person_with_rows( [ [ $parent, $type ] ], 0 );
		$this->person_with_rows( [ [ $parent, $type ] ], null, [ 'post_status' => 'draft' ] );

		$this->assertEqualsCanonicalizing( $found, $this->children_of( $parent ) );
		$this->assertNotContains( $found[0], $this->children_of( $parent, $found[0] ) );
	}

	public function test_people_with_the_same_creation_time_have_a_fixed_order(): void {
		$parent   = $this->createPerson();
		$post     = [ 'post_date' => '2026-01-02 03:04:05' ];
		$children = [];
		for ( $i = 0; $i < 4; $i++ ) {
			$children[] = $this->person_with_rows( [ [ $parent, InverseRelationships::TYPE_PARENT ] ], null, $post );
		}
		$this->assertSame( array_reverse( $children ), $this->children_of( $parent ) );

		foreach ( $children as $child ) {
			update_post_meta( $child, 'email_1', 'family@example.org' );
		}
		$this->assertSame( $children, $this->people_with( 'family@example.org' ) );
	}

	public function test_an_empty_club_has_no_matches(): void {
		$this->assertSame( [], $this->children_of( 123 ) );
		$this->assertSame( [], $this->people_with( 'nobody@example.org' ) );
	}

	public function test_an_oversized_repeater_is_still_searched(): void {
		$parent = $this->createPerson();
		$type   = InverseRelationships::TYPE_PARENT;
		$child  = $this->person_with_rows( [ 299 => [ $parent, $type ] ], 300 );
		$whole  = $this->createPerson();
		update_post_meta(
			$whole,
			'relationships',
			[
				[
					'related_person'    => $parent,
					'relationship_type' => $type,
				],
			]
		);
		$this->assertEqualsCanonicalizing( [ $child, $whole ], $this->children_of( $parent ) );
	}

	public function test_email_matching_is_unchanged(): void {
		$first  = $this->createPerson( [], [ 'email_1' => "o'neill_x@example.org" ] );
		$second = $this->createPerson( [ 'post_status' => 'draft' ] );
		update_post_meta( $second, 'email_1', "  O'Neill_X@Example.org\n" );
		$third = $this->createPerson( [], [ 'email_2' => "o'neill_x@example.org" ] );
		// Not matches: a longer address, a wildcard lookalike and a secondary address behind a primary one.
		$this->createPerson( [], [ 'email_1' => "jo'neill_x@example.org" ] );
		$this->createPerson( [], [ 'email_1' => "o'neillax@example.org" ] );
		$this->createPerson(
			[],
			[
				'email_1' => 'other@example.org',
				'email_2' => "o'neill_x@example.org",
			]
		);
		$this->assertEqualsCanonicalizing( [ $first, $second, $third ], $this->people_with( " O'NEILL_x@example.org " ) );
	}

	public function test_values_supplied_by_a_metadata_filter_are_still_found(): void {
		$parent = $this->createPerson();
		$child  = $this->createPerson();
		$filter = static function ( $value, $id, $key ) use ( $child, $parent ) {
			if ( (int) $id !== $child ) {
				return $value;
			}
			$virtual = [
				'email_1'       => 'virtual@example.org',
				'relationships' => [
					[
						'related_person'    => $parent,
						'relationship_type' => InverseRelationships::TYPE_PARENT,
					],
				],
			];
			return isset( $virtual[ $key ] ) ? [ $virtual[ $key ] ] : $value;
		};
		add_filter( 'get_post_metadata', $filter, 10, 3 );
		$this->assertSame( [ $child ], $this->children_of( $parent ) );
		$this->assertSame( [ $child ], $this->people_with( 'virtual@example.org' ) );
	}

	public function test_lookups_do_not_grow_with_the_club(): void {
		global $wpdb;
		$parent = $this->createPerson();
		$other  = $this->createPerson();
		$child  = $this->person_with_rows( [ [ $parent, InverseRelationships::TYPE_PARENT ] ] );
		update_post_meta( $child, 'email_1', 'child@example.org' );
		for ( $i = 0; $i < 40; $i++ ) {
			$person = $this->person_with_rows( [ [ $other, InverseRelationships::TYPE_PARENT ] ] );
			update_post_meta( $person, 'email_1', "club{$i}@example.org" );
		}
		wp_cache_flush();
		$before = $wpdb->num_queries;
		$this->assertSame( [ $child ], $this->children_of( $parent ) );
		$this->assertSame( [ $child ], $this->people_with( 'child@example.org' ) );
		$this->assertLessThan( 15, $wpdb->num_queries - $before );
	}

	/** The relationship service addresses its types by fixed term ID. */
	private function fixed_types(): void {
		global $wpdb;
		$types = [
			InverseRelationships::TYPE_PARENT  => [ 'parent', InverseRelationships::TYPE_CHILD ],
			InverseRelationships::TYPE_CHILD   => [ 'child', InverseRelationships::TYPE_PARENT ],
			InverseRelationships::TYPE_SIBLING => [ 'sibling', InverseRelationships::TYPE_SIBLING ],
		];
		foreach ( $types as $id => [ $slug ] ) {
			$old = get_term_by( 'slug', $slug, 'relationship_type' );
			if ( $old ) {
				wp_delete_term( $old->term_id, 'relationship_type' );
			}
			$wpdb->delete( $wpdb->term_taxonomy, [ 'term_id' => $id ] );
			$wpdb->replace(
				$wpdb->terms,
				[
					'term_id' => $id,
					'name'    => $slug,
					'slug'    => $slug,
				]
			);
			$wpdb->insert(
				$wpdb->term_taxonomy,
				[
					'term_id'     => $id,
					'taxonomy'    => 'relationship_type',
					'description' => '',
				]
			);
		}
		wp_cache_flush();
		foreach ( $types as $id => [ , $inverse ] ) {
			Fields::update_for_term( 'relationship_type', $id, 'inverse_relationship_type', $inverse );
		}
	}

	public function test_adding_and_removing_children_keeps_siblings_in_step(): void {
		$this->fixed_types();
		new InverseRelationships();
		$parent = $this->createPerson();
		$kids   = [ $this->createPerson(), $this->createPerson(), $this->createPerson() ];
		$rows   = array_map(
			static fn( $id ) => [
				'related_person'    => $id,
				'relationship_type' => InverseRelationships::TYPE_CHILD,
			],
			$kids
		);
		$this->assertTrue( Fields::update_for_post( $parent, 'relationships', $rows ) );
		foreach ( $kids as $kid ) {
			$links = array_column( Fields::get_for_post( $kid, 'relationships' ), 'relationship_type', 'related_person' );
			$want  = [ $parent => InverseRelationships::TYPE_PARENT ]
				+ array_fill_keys( array_diff( $kids, [ $kid ] ), InverseRelationships::TYPE_SIBLING );
			ksort( $links );
			ksort( $want );
			$this->assertSame( $want, $links );
		}
		$this->assertTrue( Fields::update_for_post( $parent, 'relationships', [] ) );
		foreach ( $kids as $kid ) {
			$this->assertSame( [], Fields::get_for_post( $kid, 'relationships' ) );
		}
	}
}
