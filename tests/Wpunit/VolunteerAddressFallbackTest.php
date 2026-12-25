<?php

namespace Tests\Wpunit;

use Rondo\Volunteer\VolunteerEligibilityService;
use Tests\Support\RondoTestCase;

/**
 * A youth member without linked parents falls back to the adults who share
 * their primary address (addresses_0_*).
 */
class VolunteerAddressFallbackTest extends RondoTestCase {

	/**
	 * Create a person with address rows, written in the order given.
	 *
	 * @param array<int, array<string, string>> $addresses Components keyed by address index.
	 */
	private function person( ?string $leeftijdsgroep, array $addresses ): int {
		$person_id = $this->createPerson( [ 'post_title' => 'Test Persoon' ] );
		if ( $leeftijdsgroep !== null ) {
			update_post_meta( $person_id, 'leeftijdsgroep', $leeftijdsgroep );
		}
		$this->add_addresses( $person_id, $addresses );
		return $person_id;
	}

	private function add_addresses( int $person_id, array $addresses ): void {
		update_post_meta( $person_id, 'addresses', count( $addresses ) );
		foreach ( $addresses as $index => $address ) {
			foreach ( $address as $component => $value ) {
				add_post_meta( $person_id, "addresses_{$index}_{$component}", $value );
			}
		}
	}

	private function address( string $postal_code, string $house_number = '12', string $addition = '' ): array {
		return [
			'postal_code'           => $postal_code,
			'house_number'          => $house_number,
			'house_number_addition' => $addition,
		];
	}

	/** The gezin unit that a youth member triggers, computed without the cached view. */
	private function gezin_unit( int $youth_id ): array {
		VolunteerEligibilityService::invalidate_cache();
		foreach ( ( new VolunteerEligibilityService() )->get_eligible_units() as $unit ) {
			if ( in_array( $youth_id, $unit['trigger_person_ids'], true ) ) {
				return $unit;
			}
		}
		$this->fail( 'The youth member has no gezin unit.' );
	}

	public function test_adult_at_the_same_primary_address_forms_a_fallback_unit(): void {
		$adult_id = $this->person( null, [ $this->address( '6500 AB', '12', 'a' ) ] );
		$this->person( null, [ $this->address( '6500 AB', '14' ) ] );
		$youth_id = $this->person( 'Onder 12', [ $this->address( '6500 AB', '12', 'a' ) ] );

		$unit = $this->gezin_unit( $youth_id );

		$this->assertSame( 'address_fallback', $unit['data_quality'] );
		$this->assertSame( 'gezin-adr-6500AB-12a', $unit['unit_id'] );
		$this->assertSame( [ $adult_id, $youth_id ], $unit['person_ids'] );
	}

	public function test_adult_matching_only_on_a_second_address_is_not_a_housemate(): void {
		$this->person( null, [ $this->address( '6501 AB' ), $this->address( '6500 AB' ) ] );
		$youth_id = $this->person( 'Onder 12', [ $this->address( '6500 AB' ) ] );

		$unit = $this->gezin_unit( $youth_id );

		$this->assertSame( 'orphan', $unit['data_quality'] );
		$this->assertSame( [ $youth_id ], $unit['person_ids'] );
	}

	public function test_missing_addition_and_lowercase_postcode_still_match(): void {
		$adult_id = $this->person(
			null,
			[
				[
					'postal_code'  => '6500ab',
					'house_number' => '12',
				],
			]
		);
		$youth_id = $this->person( 'Onder 12', [ $this->address( '6500 AB' ) ] );

		$unit = $this->gezin_unit( $youth_id );

		$this->assertSame( 'address_fallback', $unit['data_quality'] );
		$this->assertSame( [ $adult_id, $youth_id ], $unit['person_ids'] );
	}

	public function test_housemates_stay_in_person_id_order(): void {
		$first_id  = $this->person( null, [] );
		$second_id = $this->person( null, [] );
		$third_id  = $this->person( null, [] );
		$youth_id  = $this->person( 'Onder 12', [ $this->address( '6500 AB' ) ] );

		// Metadata written in another order than the person IDs.
		foreach ( [ $third_id, $first_id, $second_id ] as $person_id ) {
			$this->add_addresses( $person_id, [ $this->address( '6500 AB' ) ] );
		}

		$this->assertSame( [ $first_id, $second_id, $third_id, $youth_id ], $this->gezin_unit( $youth_id )['person_ids'] );
	}

	public function test_address_lookup_reads_exact_meta_keys(): void {
		$this->person( null, [ $this->address( '6500 AB' ) ] );
		$youth_id = $this->person( 'Onder 12', [ $this->address( '6500 AB' ) ] );

		$address_queries = [];
		$collect         = function ( $query ) use ( &$address_queries ) {
			if ( str_contains( $query, 'pm.meta_key' ) && str_contains( $query, 'addresses' ) ) {
				$address_queries[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $collect );
		$this->gezin_unit( $youth_id );
		remove_filter( 'query', $collect );

		$this->assertCount( 1, $address_queries, 'One address query per eligibility pass' );
		$this->assertStringNotContainsString( "LIKE 'addresses", $address_queries[0] );
		$this->assertStringContainsString( "'addresses_0_postal_code'", $address_queries[0] );
		// MySQL returns this small fixture in ID order anyway; a larger club needs the clause.
		$this->assertStringContainsString( 'ORDER BY pm.post_id', $address_queries[0] );
	}
}
