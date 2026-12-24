<?php

namespace Tests\Wpunit;

use Rondo\Core\PersonDerivedCache;
use Rondo\Core\VolunteerStatus;
use Rondo\Volunteer\VolunteerExemptionResolver;
use Tests\Support\RondoTestCase;

/** Cached exemptions follow every change they depend on immediately. */
class PersonDerivedCacheTest extends RondoTestCase {

	public function test_exemptions_follow_person_and_role_changes(): void {
		$person = self::factory()->post->create(
			[
				'post_type'   => 'person',
				'post_status' => 'publish',
			]
		);
		$units  = [
			'a' => [
				'kind'               => 'speler',
				'person_ids'         => [ $person ],
				'trigger_person_ids' => [ $person ],
				'required_count'     => 2,
			],
		];
		$season = '2026-2027';
		$this->assertSame( [ 'a' => null ], VolunteerExemptionResolver::resolve_units( $units, $season ) );
		$this->assertCount( 1, VolunteerExemptionResolver::partition_units( $units, $season )['active'] );

		update_post_meta( $person, 'vrijgesteld_handmatig', '1' );
		$this->assertSame( VolunteerExemptionResolver::REASON_MANUAL, VolunteerExemptionResolver::resolve_units( $units, $season )['a']['reason'] );
		$this->assertCount( 1, VolunteerExemptionResolver::partition_units( $units, $season )['exempt'] );

		delete_post_meta( $person, 'vrijgesteld_handmatig' );
		$this->assertNull( VolunteerExemptionResolver::resolve_units( $units, $season )['a'] );

		wp_trash_post( $person );
		$this->assertSame( [], VolunteerExemptionResolver::partition_units( $units, $season )['active'] );
	}

	public function test_result_is_reused_until_role_settings_change(): void {
		$runs    = 0;
		$compute = static function () use ( &$runs ): array {
			++$runs;
			return [ $runs ];
		};
		PersonDerivedCache::remember( 'test', 1, $compute );
		$this->assertSame( [ 1 ], PersonDerivedCache::remember( 'test', 1, $compute ) );
		$this->assertSame( [ 2 ], PersonDerivedCache::remember( 'test', 2, $compute ) );
		update_option( VolunteerStatus::OPTION_STAFF_ROLES, [ 'Nieuwe rol' ] );
		$this->assertSame( [ 3 ], PersonDerivedCache::remember( 'test', 1, $compute ) );
	}
}
