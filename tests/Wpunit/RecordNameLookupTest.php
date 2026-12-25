<?php

namespace Tests\Wpunit;

use Rondo\Fields\Fields;
use Rondo\Onboarding\Foundation;
use Rondo\Sponsors\ActivityLog;
use Rondo\Surveys\Followup;
use Rondo\Surveys\Surveys;
use Rondo\Users\ActivationLog;
use Rondo\Users\ProfileChangeLog;
use Rondo\VOG\VogSubmissions;
use Tests\Support\RondoTestCase;

/** Private records share a title, so saving one may not search past all earlier ones for a free name. */
class RecordNameLookupTest extends RondoTestCase {

	protected function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		add_filter( 'pre_wp_mail', '__return_false' );
		Foundation::register();
	}

	/** Count the queries WordPress uses to check whether a post name is free. */
	private function name_lookups( callable $callback ): int {
		$lookups = 0;
		$count   = static function ( $query ) use ( &$lookups ) {
			$lookups += (int) preg_match( '/^SELECT post_name FROM \S+ WHERE post_name = /', $query );
			return $query;
		};
		add_filter( 'query', $count );
		try {
			$callback();
		} finally {
			remove_filter( 'query', $count );
		}
		return $lookups;
	}

	/** Save five records of the same kind and expect one name check for each. */
	private function assert_constant_lookups( string $type, callable $create ): void {
		$lookups = [];
		$ids     = [];
		for ( $n = 0; $n < 5; ++$n ) {
			$lookups[] = $this->name_lookups(
				function () use ( $create, $n, &$ids ) {
					$ids[] = $create( $n );
				}
			);
		}
		$this->assertContainsOnly( 'int', $ids );
		$this->assertSame( [ $type ], array_values( array_unique( array_map( 'get_post_type', $ids ) ) ) );
		$this->assertCount( 1, array_unique( array_map( 'get_the_title', $ids ) ), 'The records must share a title, or this test proves nothing.' );
		$this->assertCount( 5, array_unique( array_map( static fn( $id ) => get_post_field( 'post_name', $id ), $ids ) ) );
		$this->assertSame( [ 1, 1, 1, 1, 1 ], $lookups );
	}

	/** @dataProvider survey_types */
	public function test_survey_records( string $type ): void {
		$survey = Surveys::write( Surveys::TYPE, [ 'title' => 'Enquête' ] );
		$this->assert_constant_lookups( $type, static fn( $n ) => Surveys::write( $type, [ 'n' => $n ], 0, $survey ) );
	}

	public static function survey_types(): array {
		return [
			'answer'     => [ Surveys::RESPONSE ],
			'invitation' => [ Surveys::INVITE ],
			'follow-up'  => [ Followup::ACTION ],
		];
	}

	public function test_profile_change_log(): void {
		$person = $this->createPerson();
		$change = [
			'person_id' => $person,
			'field'     => 'mobile_1',
			'old'       => '',
			'new'       => '+31612345678',
		];
		$this->assert_constant_lookups( ProfileChangeLog::POST_TYPE, static fn() => ProfileChangeLog::record( 'phones', [ $change ], false, 1 ) );
	}

	public function test_sponsor_activity_log(): void {
		$sponsor = self::factory()->post->create( [ 'post_type' => 'rondo_sponsor' ] );
		$person  = $this->createPerson( [ 'post_title' => 'Emma' ] );
		$this->assert_constant_lookups( ActivityLog::POST_TYPE, static fn() => ActivityLog::record( $sponsor, 'logo_changed', 1, $person ) );
	}

	public function test_activation_log(): void {
		$this->assert_constant_lookups( ActivationLog::POST_TYPE, static fn() => ActivationLog::record_failure( 'test', 'Mislukt', [], 'emma@example.com' ) );
	}

	public function test_vog_submissions(): void {
		$person = $this->createPerson();
		$this->assert_constant_lookups( VogSubmissions::TYPE, static fn() => VogSubmissions::create( $person, 1, 'digital', [], [] ) );
	}

	public function test_onboarding_rounds(): void {
		$people = [];
		for ( $n = 0; $n < 5; ++$n ) {
			$people[] = $this->createPerson(
				[],
				[
					'knvb_id'   => 'TEST00' . $n,
					'lid_sinds' => '2026-01-01',
				]
			);
			Foundation::observe( $people[ $n ], $this->observation( $people[ $n ], 'preregistration', -20 ) );
		}
		$this->assert_constant_lookups(
			Foundation::TYPE,
			fn( $n ) => Foundation::observe( $people[ $n ], $this->observation( $people[ $n ], 'definitive', -10 ) )['round_id']
		);
	}

	private function observation( int $person, string $state, int $offset ): array {
		return [
			'observation_id'   => wp_generate_uuid4(),
			'knvb_id'          => Fields::get_for_post( $person, 'knvb_id' ),
			'observed_at'      => gmdate( 'c', time() + $offset ),
			'membership_state' => $state,
			'snapshot_hash'    => Foundation::snapshot_hash( $person ),
			'coverage'         => array_fill_keys( Foundation::COVERAGE, true ),
		];
	}

	public function test_an_update_keeps_the_existing_name(): void {
		$new = Surveys::write( Surveys::RESPONSE, [ 'n' => 1 ] );
		$old = self::factory()->post->create(
			[
				'post_type'   => Surveys::RESPONSE,
				'post_status' => 'private',
				'post_name'   => 'enquete-2',
			]
		);
		foreach ( [ $new, $old ] as $id ) {
			$name = get_post_field( 'post_name', $id );
			$this->assertSame( $id, Surveys::write( Surveys::RESPONSE, [ 'n' => 2 ], $id ) );
			$this->assertSame( $name, get_post_field( 'post_name', $id ) );
			$this->assertSame( 2, Surveys::read( $id, Surveys::RESPONSE )['n'] );
		}
		$this->assertSame( 'enquete-2', get_post_field( 'post_name', $old ) );
	}
}
