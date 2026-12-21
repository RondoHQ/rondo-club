<?php

namespace Tests\Wpunit;

use Rondo\Data\InverseRelationships;
use Rondo\Fields\Fields;
use Rondo\Volunteer\RelationshipQualityChecker;
use Tests\Support\RondoTestCase;

/** The batched reader and the regular field reader find the same implausible relations. */
class RelationshipQualityCheckerTest extends RondoTestCase {

	private function person( string $name, ?string $birthdate, string $age_group = '' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'   => 'person',
				'post_status' => 'publish',
				'post_title'  => $name,
			]
		);
		if ( $birthdate ) {
			Fields::update_for_post( $id, 'birthdate', $birthdate );
		}
		if ( $age_group !== '' ) {
			update_post_meta( $id, 'leeftijdsgroep', $age_group );
		}
		return $id;
	}

	private function relate( int $person, int $other, int $type ): void {
		$count = (int) get_post_meta( $person, 'relationships', true );
		update_post_meta( $person, 'relationships', $count + 1 );
		update_post_meta( $person, "relationships_{$count}_related_person", $other );
		update_post_meta( $person, "relationships_{$count}_relationship_type", $type );
	}

	private function pairs(): array {
		RelationshipQualityChecker::invalidate_cache();
		return ( new RelationshipQualityChecker() )->find_suspect_pairs();
	}

	public function test_batched_and_regular_reads_agree(): void {
		$parent  = $this->person( 'Ouder', '1980-01-01' );
		$child   = $this->person( 'Kind', '2012-01-01' );
		$young   = $this->person( 'Jonge ouder', '2005-01-01' );
		$group   = $this->person( 'Jeugdlid', null, 'Onder 12' );
		$sibling = $this->person( 'Oudere zus', '1950-01-01' );
		$unknown = $this->person( 'Onbekend', null );
		$this->relate( $child, $parent, InverseRelationships::TYPE_PARENT );
		$this->relate( $child, $young, InverseRelationships::TYPE_PARENT );
		$this->relate( $child, $sibling, InverseRelationships::TYPE_SIBLING );
		$this->relate( $child, $unknown, InverseRelationships::TYPE_PARENT );
		$this->relate( $young, $child, InverseRelationships::TYPE_CHILD );
		$this->relate( $group, $young, InverseRelationships::TYPE_PARENT );

		$batched = $this->pairs();
		$this->assertCount( 3, $batched );
		$this->assertSame(
			[ RelationshipQualityChecker::REASON_AGE_GAP_TOO_SMALL, RelationshipQualityChecker::REASON_AGE_GAP_TOO_SMALL, RelationshipQualityChecker::REASON_SIBLING_GAP ],
			array_column( $batched, 'reason' )
		);

		// A metadata filter switches to the regular field reader.
		$filter  = static fn( $value ) => $value;
		add_filter( 'get_post_metadata', $filter );
		$regular = $this->pairs();
		remove_filter( 'get_post_metadata', $filter );
		$drop_age = static function ( array $pair ): array {
			unset( $pair['age_gap_years'] );
			return $pair;
		};
		$this->assertSame( array_map( $drop_age, $regular ), array_map( $drop_age, $batched ) );
	}
}
