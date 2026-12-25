<?php
namespace Tests\Wpunit;

use Rondo\Fields\Fields;
use Rondo\REST\MemberShifts;
use Rondo\REST\VolunteerPlans;
use Rondo\Volunteer\VolunteerPlanner;
use Rondo\Volunteer\ShiftAssignments;
use Rondo\Volunteer\PlannerAvailability;
use Rondo\Volunteer\PlannerContext;
use Rondo\Fees\SeasonKey;
use Rondo\Volunteer\VolunteerEligibilityService;
use Rondo\Training\Schedules;
use Tests\Support\RondoTestCase;

class VolunteerPlannerTest extends RondoTestCase {
	private VolunteerPlanner $planner;
	private int $type;
	private array $mail = [];

	protected function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'Europe/Amsterdam' );
		wp_set_current_user( $this->createRondoUser( [ 'role' => 'rondo_vrijwilligers' ] ) );
		VolunteerPlanner::register();
		$this->planner = new VolunteerPlanner();
		$this->bootRestControllers( [ MemberShifts::class,VolunteerPlans::class ] );
		$this->type = self::factory()->post->create(
			[
				'post_type'   => 'dienst_type',
				'post_status' => 'publish',
				'post_title'  => 'Keukendienst',
			]
			);
		update_option( VolunteerPlanner::EMAIL, 'planning@example.org' );
		add_filter(
			'pre_wp_mail',
			function ( $pre, $atts ) {
				$this->mail[] = $atts;
				return true;
			},
			10,
			2
			);
	}

	private function family( string $name ): int {
		$parent = $this->createPerson(
			[ 'post_title' => $name ],
			[
				'first_name' => $name,
				'email_1'    => strtolower( $name ) . '@example.org',
			]
			);
		$child  = $this->createPerson( [ 'post_title' => $name . ' kind' ], [ 'leeftijdsgroep' => 'Onder 10' ] );
		Fields::update_for_post(
			$parent,
			'relationships',
			[
				[
					'related_person'    => $child,
					'relationship_type' => 3,
				],
			]
			);
		Fields::update_for_post(
			$child,
			'relationships',
			[
				[
					'related_person'    => $parent,
					'relationship_type' => 2,
				],
			]
			);
		return $parent;
	}
	private function shift( int $days = 25, ?int $type = null, array $assigned = [], int $capacity = 1 ): int {
		$start = current_datetime()->modify( '+' . $days . ' days' )->setTime( 12, 0 );
		$id    = self::factory()->post->create(
			[
				'post_type'   => 'dienst_shift',
				'post_status' => 'publish',
				'post_title'  => 'Dienst',
			]
			);
		foreach ( [
			'start_datetime'   => $start->format( 'Y-m-d H:i:s' ),
			'end_datetime'     => $start->modify( '+2 hours' )->format( 'Y-m-d H:i:s' ),
			'dienst_type_id'   => $type ?? $this->type,
			'capacity'         => $capacity,
			'assigned_persons' => $assigned,
			'status'           => 'open',
		] as $key => $value ) {
			update_post_meta( $id, $key, $value );}
		return $id;
	}
	private function request( string $path, string $method = 'GET', array $params = [] ): \WP_REST_Response {
		$r = new \WP_REST_Request( $method, '/rondo/v1/volunteer-plans' . $path );
		$r->set_body_params( $params );
		return rest_do_request( $r );
	}
	private function plan(): int {
		$id = $this->planner->generate();
		$this->assertIsInt( $id );
		return $id;}

	private function team(): int {
		return self::factory()->post->create(
			[
				'post_type'   => 'team',
				'post_status' => 'publish',
			]
			);
	}

	private function set_team( int $person, int $team, array $extra = [] ): void {
		Fields::update_for_post(
			$person,
			'work_history',
			[
				array_merge(
				[
					'team'       => $team,
					'job_title'  => 'Teamspeler',
					'is_current' => true,
				],
				$extra
			),
			]
			);
	}

	private function child_of( int $parent ): int {
		return (int) Fields::get_for_post( $parent, 'relationships' )[0]['related_person'];
	}

	public function test_exclusion_blocks_only_one_parent_and_preserves_the_family_obligation(): void {
		$parent = $this->family( 'Anne' );
		$child  = $this->child_of( $parent );
		$other  = $this->createPerson( [ 'post_title' => 'Bram' ], [ 'email_1' => 'bram@example.org' ] );
		Fields::update_for_post(
			$child,
			'relationships',
			[
				[
					'related_person'    => $parent,
					'relationship_type' => 2,
				],
				[
					'related_person'    => $other,
					'relationship_type' => 2,
				],
			]
			);
		Fields::update_for_post(
			$other,
			'relationships',
			[
				[
					'related_person'    => $child,
					'relationship_type' => 3,
				],
			]
			);
		$shift = $this->shift();
		$this->assertEqualsCanonicalizing( [ $parent, $other ], array_column( ( new PlannerContext( current_datetime() ) )->candidates( $shift ), 'person_id' ) );
		Fields::update_for_post( $parent, 'planner_excluded', true );
		$this->assertSame( [ $other ], array_column( ( new PlannerContext( current_datetime() ) )->candidates( $shift ), 'person_id' ) );
		$plan_id = $this->plan();
		$data    = VolunteerPlanner::data( $plan_id );
		$this->assertSame( $other, $data['rows'][0]['person_id'] );
		$this->assertFalse( \Rondo\Volunteer\VolunteerExemptionResolver::is_exempt( $parent, SeasonKey::current() ) );
		Fields::update_for_post( $parent, 'planner_excluded', false );
		$this->assertContains( $parent, array_column( ( new PlannerContext( current_datetime(), $plan_id ) )->candidates( $shift ), 'person_id' ) );
	}

	public function test_excluding_a_draft_candidate_blocks_editing_and_publication_without_mail(): void {
		$parent = $this->family( 'Anne' );
		$shift  = $this->shift();
		$id     = $this->plan();
		$this->assertSame( $parent, VolunteerPlanner::data( $id )['rows'][0]['person_id'] );
		$this->mail = [];
		Fields::update_for_post( $parent, 'planner_excluded', true );
		$this->assertSame( [], $this->planner->candidates( $id, 0 ) );
		$this->planner->publish( $id, 1, false );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$this->assertEmpty( $this->mail );
		$this->assertNotEmpty( VolunteerPlanner::data( $id )['rows'][0]['issue'] );
	}

	public function test_exclusion_does_not_remove_existing_assignments_or_prevent_self_signup(): void {
		$parent = $this->family( 'Anne' );
		$shift  = $this->shift( 25, null, [ $parent ] );
		Fields::update_for_post( $parent, 'planner_excluded', true );
		$this->assertTrue( ( new VolunteerEligibilityService() )->may_volunteer( $parent ) );
		$this->plan();
		$this->assertSame( [ $parent ], ShiftAssignments::person_ids( $shift ) );
	}

	public function test_candidate_facts_are_read_once_and_still_skip_excluded_and_assigned_people(): void {
		$excluded = $this->family( 'Anne' );
		$assigned = $this->family( 'Bea' );
		$free     = $this->family( 'Carla' );
		Fields::update_for_post( $excluded, 'planner_excluded', true );
		// A cancelled duty does not use up the quota, so only the assignment itself can skip Bea.
		$first = $this->shift( 25, null, [ $assigned ], 2 );
		update_post_meta( $first, 'status', 'geannuleerd' );
		$second  = $this->shift( 26 );
		$context = new PlannerContext( current_datetime() );
		$reads   = [];
		$count   = static function ( $value, $id, $key ) use ( &$reads ) {
			if ( in_array( $key, [ 'planner_excluded', 'assigned_persons' ], true ) ) {
				$reads[ $key ][ $id ] = ( $reads[ $key ][ $id ] ?? 0 ) + 1;
			}
			return $value;
		};
		add_filter( 'get_post_metadata', $count, 10, 3 );
		$options        = [ $context->candidates( $first ) ];
		$excluded_reads = $reads['planner_excluded'];
		$options[]      = $context->candidates( $second );
		remove_filter( 'get_post_metadata', $count, 10 );

		$this->assertSame( [ $free ], array_column( $options[0], 'person_id' ) );
		$this->assertEqualsCanonicalizing( [ $assigned, $free ], array_column( $options[1], 'person_id' ) );
		$this->assertSame( 1, $context->reasons['Op de uitsluitlijst voor automatische indeling'] );
		$this->assertEqualsCanonicalizing( [ $excluded, $assigned, $free ], array_keys( $excluded_reads ) );
		$this->assertSame( $excluded_reads, $reads['planner_excluded'], 'The second shift must not read the exclusion list again.' );
		$this->assertSame(
			[
				$first  => 1,
				$second => 1,
			],
			$reads['assigned_persons']
			);

		// The answer is remembered per planning run only.
		Fields::update_for_post( $excluded, 'planner_excluded', false );
		$this->assertContains( $excluded, array_column( ( new PlannerContext( current_datetime() ) )->candidates( $second ), 'person_id' ) );
	}

	/** A player with a complete schedule and no evening conflicts. */
	private function evening_player(): array {
		$shift = $this->shift();
		$start = PlannerAvailability::interval( $shift )[0]->setTime( 20, 0 );
		update_post_meta( $shift, 'start_datetime', $start->format( 'Y-m-d H:i:s' ) );
		update_post_meta( $shift, 'end_datetime', $start->setTime( 23, 59 )->format( 'Y-m-d H:i:s' ) );
		$person = $this->createPerson(
			[ 'post_title' => 'Jeugdspeler' ],
			[
				'email_1'        => 'jeugd@example.org',
				'leeftijdsgroep' => 'Onder 19',
				'birthdate'      => $start->modify( '-17 years' )->format( 'Y-m-d' ),
			]
			);
		$team   = $this->team();
		$this->set_team( $person, $team );
		$training = self::factory()->post->create(
			[
				'post_type'   => 'rondo_training',
				'post_status' => 'private',
			]
			);
		Fields::update_for_post( $training, 'season', SeasonKey::current( $start->format( 'Y-m-d' ) ) );
		Fields::update_for_post(
			$training,
			'blocks',
			[
				[
					'block_id' => 'youth',
					'team_ids' => [ $team ],
					'day'      => 1,
					'start'    => '10:00',
					'duration' => 90,
				],
			]
			);
		update_option( Schedules::ACTIVE, $training );
		update_post_meta(
			$team,
			'_rondo_team_matches_cache',
			[
				'season'           => SeasonKey::current( $start->format( 'Y-m-d' ) ),
				'identity'         => '|',
				'retry_after'      => time() + HOUR_IN_SECONDS,
				'duration_version' => 1,
				'matched'          => true,
				'stale'            => false,
				'matchdays'        => [],
				'matches'          => [],
			]
			);
		return [ $person, $shift ];
	}

	public function test_generation_leaves_late_shifts_open_for_minors_and_allows_2200(): void {
		[ $person, $shift ] = $this->evening_player();
		$id                 = $this->plan();
		$this->assertEmpty( VolunteerPlanner::data( $id )['rows'][0]['person_id'] );
		$this->assertSame( [], $this->planner->candidates( $id, 0 ) );
		$this->assertWPError( $this->planner->edit( $id, 1, 0, $person ) );
		$start = PlannerAvailability::interval( $shift )[0];
		update_post_meta( $shift, 'end_datetime', $start->setTime( 22, 0 )->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( [ $person ], array_column( ( new PlannerContext( current_datetime(), $id ) )->candidates( $shift ), 'person_id' ) );
	}

	public function test_publication_rechecks_age_for_a_previously_valid_evening_draft(): void {
		[ $person, $shift ] = $this->evening_player();
		$start              = PlannerAvailability::interval( $shift )[0];
		Fields::update_for_post( $person, 'birthdate', $start->modify( '-18 years' )->format( 'Y-m-d' ) );
		$id = $this->plan();
		$this->assertSame( $person, VolunteerPlanner::data( $id )['rows'][0]['person_id'] );
		// Simulate an older proposal, or a corrected birthdate after generation.
		Fields::update_for_post( $person, 'birthdate', $start->modify( '-17 years' )->format( 'Y-m-d' ) );
		$this->mail = [];
		$this->planner->publish( $id, 1, false );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$this->assertEmpty( $this->mail );
		$this->assertNotEmpty( VolunteerPlanner::data( $id )['rows'][0]['issue'] );
	}

	/** Deliberately give the first hash-ranked candidate no teammate. */
	public function test_pairs_parents_via_child_teams_before_filling_an_empty_shift(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$this->family( 'Cato' );
		$shift   = $this->shift( 25, null, [], 2 );
		$options = ( new PlannerContext( current_datetime() ) )->candidates( $shift );
		$this->assertCount( 3, $options );
		$team = $this->team();
		foreach ( [ 1, 2 ] as $index ) {
			$this->set_team( $this->child_of( $options[ $index ]['person_id'] ), $team );
		}
		$data = VolunteerPlanner::data( $this->plan() );
		$this->assertSame( [ $options[1]['person_id'], $options[2]['person_id'] ], array_column( $data['rows'], 'person_id' ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$this->assertTrue( $this->planner->publish( $this->plan(), 1, false ) );
		$this->assertEqualsCanonicalizing( [ $options[1]['person_id'], $options[2]['person_id'] ], ShiftAssignments::person_ids( $shift ) );
	}

	public function test_single_remaining_place_prefers_teammate_of_existing_assignee(): void {
		$assigned = $this->family( 'Assigned' );
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$shift   = $this->shift( 25, null, [ $assigned ], 2 );
		$options = ( new PlannerContext( current_datetime() ) )->candidates( $shift );
		$team    = $this->team();
		$this->set_team( $this->child_of( $assigned ), $team );
		$this->set_team( $this->child_of( $options[1]['person_id'] ), $team );
		$this->assertSame( $options[1]['person_id'], VolunteerPlanner::data( $this->plan() )['rows'][0]['person_id'] );
	}

	public function test_parent_can_match_through_a_second_child(): void {
		$assigned = $this->family( 'Assigned' );
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$shift           = $this->shift( 25, null, [ $assigned ], 2 );
		$options         = ( new PlannerContext( current_datetime() ) )->candidates( $shift );
		$parent          = $options[1]['person_id'];
		$child           = $this->createPerson( [ 'post_title' => 'Second child' ], [ 'leeftijdsgroep' => 'Onder 12' ] );
		$relationships   = Fields::get_for_post( $parent, 'relationships' );
		$relationships[] = [
			'related_person'    => $child,
			'relationship_type' => 3,
		];
		Fields::update_for_post( $parent, 'relationships', $relationships );
		Fields::update_for_post(
			$child,
			'relationships',
			[
				[
					'related_person'    => $parent,
					'relationship_type' => 2,
				],
			]
			);
		$team = $this->team();
		$this->set_team( $this->child_of( $assigned ), $team );
		$this->set_team( $this->child_of( $parent ), $this->team() );
		$this->set_team( $child, $team );
		$this->assertSame( $parent, VolunteerPlanner::data( $this->plan() )['rows'][0]['person_id'] );
	}

	public function test_pending_companion_counts_without_overwriting_a_manually_open_place(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$this->family( 'Cato' );
		$shift   = $this->shift( 25, null, [], 2 );
		$options = ( new PlannerContext( current_datetime() ) )->candidates( $shift );
		$id      = $this->plan();
		$this->assertTrue( $this->planner->edit( $id, 1, 1, 0 ) );
		$team = $this->team();
		$this->set_team( $this->child_of( $options[0]['person_id'] ), $team );
		$this->set_team( $this->child_of( $options[2]['person_id'] ), $team );
		$context = new PlannerContext( current_datetime() );
		$this->assertSame( $options[2]['person_id'], $context->choose_candidate( $shift, $context->candidates( $shift ), 1 )['person_id'] );
		$replacement = $this->planner->generate( null, true );
		$rows        = VolunteerPlanner::data( $replacement )['rows'];
		$this->assertSame( [ $options[0]['person_id'], 0 ], array_column( $rows, 'person_id' ) );
		$this->assertSame( 'Handmatig open gelaten', $rows[1]['issue'] );
		$this->assertSame( [ $replacement ], array_column( VolunteerPlanner::plans( true ), 'ID' ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
	}

	public function test_refresh_pairs_a_new_gap_with_the_retained_candidate(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$this->family( 'Cato' );
		$shift   = $this->shift( 25, null, [], 2 );
		$options = ( new PlannerContext( current_datetime() ) )->candidates( $shift );
		$id      = $this->plan();
		$data    = VolunteerPlanner::data( $id );
		// A legacy proposal reserves one place and leaves the other unplanned.
		$data['rows'] = [ $data['rows'][0] ];
		update_post_meta( $id, '_planner_data', $data );
		$team = $this->team();
		$this->set_team( $this->child_of( $options[0]['person_id'] ), $team );
		$this->set_team( $this->child_of( $options[2]['person_id'] ), $team );
		$replacement = $this->planner->generate( null, true );
		$rows        = VolunteerPlanner::data( $replacement )['rows'];
		$this->assertSame( [ $options[0]['person_id'], $options[2]['person_id'] ], array_column( $rows, 'person_id' ) );
		$this->assertSame( [ $replacement ], array_column( VolunteerPlanner::plans( true ), 'ID' ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
	}

	public function test_pairing_never_moves_a_lower_priority_person_ahead_of_an_open_obligation(): void {
		$assigned = $this->family( 'Assigned' );
		$busy     = $this->family( 'Busy' );
		$free     = $this->family( 'Free' );
		$team     = $this->team();
		$this->set_team( $this->child_of( $assigned ), $team );
		$this->set_team( $this->child_of( $busy ), $team );
		$this->shift( 30, null, [ $busy ] );
		$shift = $this->shift( 25, null, [ $assigned ], 2 );
		$rows  = VolunteerPlanner::data( $this->plan() )['rows'];
		$this->assertCount( 1, $rows );
		$this->assertSame( $shift, $rows[0]['shift_id'] );
		$this->assertSame( $free, $rows[0]['person_id'] );
	}

	public function test_historical_child_team_does_not_displace_normal_fallback(): void {
		$assigned = $this->family( 'Assigned' );
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$shift   = $this->shift( 25, null, [ $assigned ], 2 );
		$options = ( new PlannerContext( current_datetime() ) )->candidates( $shift );
		$team    = $this->team();
		$this->set_team( $this->child_of( $assigned ), $team );
		$this->set_team( $this->child_of( $options[1]['person_id'] ), $team, [ 'end_date' => current_datetime()->modify( '-1 day' )->format( 'Y-m-d' ) ] );
		$this->assertSame( $options[0]['person_id'], VolunteerPlanner::data( $this->plan() )['rows'][0]['person_id'] );
	}

	public function test_existing_pairs_do_not_keep_pulling_in_a_third_teammate(): void {
		$a = $this->family( 'AssignedA' );
		$b = $this->family( 'AssignedB' );
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$shift   = $this->shift( 25, null, [ $a, $b ], 3 );
		$options = ( new PlannerContext( current_datetime() ) )->candidates( $shift );
		$team    = $this->team();
		foreach ( [ $a, $b, $options[1]['person_id'] ] as $person ) {
			$this->set_team( $this->child_of( $person ), $team );
		}
		$this->assertSame( $options[0]['person_id'], VolunteerPlanner::data( $this->plan() )['rows'][0]['person_id'] );
	}

	public function test_unavailable_teammate_is_skipped_and_capacity_is_still_filled(): void {
		$assigned = $this->family( 'Assigned' );
		$blocked  = $this->family( 'Blocked' );
		$fallback = $this->family( 'Fallback' );
		$team     = $this->team();
		$this->set_team( $this->child_of( $assigned ), $team );
		$this->set_team( $this->child_of( $blocked ), $team );
		$shift = $this->shift( 25, null, [ $assigned ], 2 );
		$this->shift( 25, null, [ $blocked ] );
		$this->assertSame( $fallback, VolunteerPlanner::data( $this->plan() )['rows'][0]['person_id'] );
	}

	public function test_players_are_paired_from_current_teams_with_availability_checks(): void {
		$people = [];
		foreach ( [ 'Anne', 'Bram', 'Cato' ] as $name ) {
			$people[] = $this->createPerson(
				[ 'post_title' => $name ],
				[
					'first_name'     => $name,
					'email_1'        => strtolower( $name ) . '@example.org',
					'leeftijdsgroep' => 'Senioren',
				]
				);
		}
		usort( $people, static fn( $a, $b ) => strcmp( hash( 'sha256', current_datetime()->format( 'o-W' ) . '|' . $a ), hash( 'sha256', current_datetime()->format( 'o-W' ) . '|' . $b ) ) );
		$solo_team = $this->team();
		$pair_team = $this->team();
		$this->set_team( $people[0], $solo_team );
		$this->set_team( $people[1], $pair_team );
		$this->set_team( $people[2], $pair_team );
		$training = self::factory()->post->create(
			[
				'post_type'   => 'rondo_training',
				'post_status' => 'private',
			]
			);
		Fields::update_for_post( $training, 'season', SeasonKey::current() );
		Fields::update_for_post(
			$training,
			'blocks',
			[
				[
					'block_id' => 'teams',
					'team_ids' => [ $solo_team, $pair_team ],
					'day'      => 1,
					'start'    => '18:00',
					'duration' => 90,
				],
			]
			);
		update_option( Schedules::ACTIVE, $training );
		foreach ( [ $solo_team, $pair_team ] as $team ) {
			update_post_meta(
				$team,
				'_rondo_team_matches_cache',
				[
					'season'           => SeasonKey::current(),
					'identity'         => '|',
					'retry_after'      => time() + HOUR_IN_SECONDS,
					'duration_version' => 1,
					'matched'          => true,
					'stale'            => false,
					'matchdays'        => [],
					'matches'          => [],
				]
				);
		}
		$this->shift( 25, null, [], 2 );
		$this->assertSame( [ $people[1], $people[2] ], array_column( VolunteerPlanner::data( $this->plan() )['rows'], 'person_id' ) );
	}

	public function test_draft_is_private_balances_families_and_does_not_assign_or_mail_members(): void {
		$a       = $this->family( 'Anne' );
		$b       = $this->family( 'Bram' );
		$near    = $this->shift( 2 );
		$later   = $this->shift( 25 );
		$outside = $this->shift( 60 );
		$id      = $this->plan();
		$data    = VolunteerPlanner::data( $id );
		$this->assertSame( VolunteerPlanner::TYPE, get_post_type( $id ) );
		$this->assertSame( 'private', get_post_status( $id ) );
		$this->assertFalse( current_user_can( 'do_not_allow' ) );
		$this->assertFalse( current_user_can( 'edit_post', $id ) );
		$this->assertSame( [ $id ], [ $this->planner->generate() ] );
		$this->assertCount( 2, $data['rows'] );
		$this->assertEqualsCanonicalizing( [ $a,$b ], array_column( $data['rows'], 'person_id' ) );
		$this->assertEqualsCanonicalizing( [ $near,$later ], array_column( $data['rows'], 'shift_id' ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $near ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $outside ) );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( [ 'planning@example.org' ], $this->mail[0]['to'] );
		$this->assertStringContainsString( '/vrijwilligers/voorstellen?plan=' . $id, $this->mail[0]['message'] );
		$this->assertSame( 0, $this->planner->view( $id )['coverage']['filled'] );
	}

	public function test_refresh_consolidates_legacy_drafts_and_preserves_choices_without_assigning(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$first_shift  = $this->shift( 15 );
		$first        = $this->plan();
		$first_data   = VolunteerPlanner::data( $first );
		$second_shift = $this->shift( 16 );
		// Reproduce two legacy drafts reserving different days of the same weekend.
		$second                   = self::factory()->post->create(
			[
				'post_type'   => VolunteerPlanner::TYPE,
				'post_status' => 'private',
			]
			);
		$second_data              = $first_data;
		$second_data['rows']      = [];
		$second_data['shift_ids'] = [ $second_shift ];
		update_post_meta( $second, '_planner_data', $second_data );
		update_post_meta( $second, '_planner_phase', 'draft' );
		$combined = $this->planner->generate( null, true );
		$data     = VolunteerPlanner::data( $combined );
		$this->assertEqualsCanonicalizing( [ $first_shift, $second_shift ], array_column( $data['rows'], 'shift_id' ) );
		$this->assertSame( $first_data['rows'][0]['person_id'], $data['rows'][0]['person_id'] );
		$this->assertCount( 2, array_unique( array_column( $data['rows'], 'person_id' ) ) );
		$this->assertSame( [ $combined ], array_column( VolunteerPlanner::plans( true ), 'ID' ) );
		$this->assertSame( $first_data, get_post_meta( $first, '_planner_data', true ) );
		$this->assertSame( $combined, $this->planner->view( $first )['superseded_by'] );
		$this->assertSame( 'closed', VolunteerPlanner::data( $first )['phase'] );
		$this->assertWPError( $this->planner->publish( $first, 1, false ) );
		$this->assertWPError( $this->planner->discard( $first, 1 ) );
		$this->assertSame( $first_data, get_post_meta( $first, '_planner_data', true ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $first_shift ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $second_shift ) );
		$again = $this->planner->generate( null, true );
		$this->assertSame( $data['rows'], VolunteerPlanner::data( $again )['rows'] );
		$this->assertSame( $again, $this->planner->view( $first )['superseded_by'] );
		$this->assertTrue( $this->planner->publish( $again, 1, false ) );
		$this->assertCount( 1, ShiftAssignments::person_ids( $first_shift ) );
		$this->assertCount( 1, ShiftAssignments::person_ids( $second_shift ) );
	}

	public function test_refresh_preserves_manual_open_slots_and_drops_filled_or_deleted_shifts(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$open    = $this->shift( 15 );
		$filled  = $this->shift( 16 );
		$deleted = $this->shift( 17 );
		$id      = $this->plan();
		$this->assertTrue( $this->planner->edit( $id, 1, 0, 0 ) );
		$data = VolunteerPlanner::data( $id );
		update_post_meta( $filled, 'assigned_persons', [ $data['rows'][1]['person_id'] ] );
		wp_delete_post( $deleted, true );
		$latest = $this->planner->generate( null, true );
		$rows   = VolunteerPlanner::data( $latest )['rows'];
		$this->assertCount( 1, $rows );
		$this->assertSame( $open, $rows[0]['shift_id'] );
		$this->assertSame( 0, $rows[0]['person_id'] );
		$this->assertSame( 'Handmatig open gelaten', $rows[0]['issue'] );
	}

	public function test_refresh_refuses_an_interrupted_publication_and_keeps_its_recovery_available(): void {
		$this->family( 'Anne' );
		$this->shift();
		$id                       = $this->plan();
		$data                     = VolunteerPlanner::data( $id );
		$data['rows'][0]['state'] = 'publishing';
		update_post_meta( $id, '_planner_data', $data );
		$this->assertWPError( $this->planner->generate( null, true ) );
		$this->assertSame( [ $id ], array_column( VolunteerPlanner::plans( true ), 'ID' ) );
		$this->assertSame( $data, VolunteerPlanner::data( $id ) );
	}

	public function test_refresh_reserves_manual_choice_on_later_day_before_filling_new_earlier_gap(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$later   = $this->shift( 20 );
		$id      = $this->plan();
		$options = $this->planner->candidates( $id, 0 );
		$choice  = $options[1]['person_id'];
		$this->assertTrue( $this->planner->edit( $id, 1, 0, $choice ) );
		$earlier = $this->shift( 2 );
		$new     = $this->planner->generate( null, true, false );
		$rows    = array_column( VolunteerPlanner::data( $new )['rows'], null, 'shift_id' );
		$this->assertSame( $choice, $rows[ $later ]['person_id'] );
		$this->assertNotSame( $choice, $rows[ $earlier ]['person_id'] );
		$this->assertCount( 1, $this->mail );
	}

	public function test_failed_snapshot_write_does_not_supersede_existing_choices(): void {
		$this->family( 'Anne' );
		$this->shift();
		$id   = $this->plan();
		$data = VolunteerPlanner::data( $id );
		$fail = static fn( $check, $object, $key ) => $key === '_planner_data' ? false : $check;
		add_filter( 'add_post_metadata', $fail, 10, 3 );
		try {
			$this->planner->generate( null, true );
			$this->fail( 'A failed snapshot write must abort generation.' );
		} catch ( \RuntimeException $error ) {
			$this->assertStringContainsString( 'opgeslagen', $error->getMessage() );
		} finally {
			remove_filter( 'add_post_metadata', $fail, 10 );
		}
		$this->assertSame( $data, VolunteerPlanner::data( $id ) );
		$this->assertSame( [ $id ], array_column( VolunteerPlanner::plans( true ), 'ID' ) );
	}

	public function test_refresh_keeps_published_history_and_never_reopens_old_reservations(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$filled                   = $this->shift( 15 );
		$open                     = $this->shift( 16 );
		$id                       = $this->plan();
		$data                     = VolunteerPlanner::data( $id );
		$data['rows'][0]['state'] = 'published';
		$data['phase']            = 'partial';
		update_post_meta( $id, '_planner_data', $data );
		update_post_meta( $filled, 'assigned_persons', [ $data['rows'][0]['person_id'] ] );
		$new    = $this->planner->generate( null, true );
		$latest = VolunteerPlanner::data( $new );
		$this->assertSame( [ $open ], array_column( $latest['rows'], 'shift_id' ) );
		$this->assertSame( $data['rows'][1]['person_id'], $latest['rows'][0]['person_id'] );
		$this->assertSame( $data, get_post_meta( $id, '_planner_data', true ) );
		$this->assertTrue( $this->planner->discard( $new, 1 ) );
		$this->assertEmpty( VolunteerPlanner::plans( true ) );
		$this->assertWPError( $this->planner->publish( $id, 1, false ) );
		$this->assertSame( [ $data['rows'][0]['person_id'] ], ShiftAssignments::person_ids( $filled ) );
	}

	public function test_publish_rechecks_and_queues_once_and_can_be_cancelled_before_three_weeks(): void {
		$parent = $this->family( 'Anne' );
		$shift  = $this->shift();
		$id     = $this->plan();
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$this->assertSame( [ $parent ], ShiftAssignments::person_ids( $shift ) );
		$this->assertTrue( ShiftAssignments::is_duty_assignment( $shift, $parent ) );
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( 'published', VolunteerPlanner::data( $id )['phase'] );
		$this->assertSame( $id, (int) get_post_meta( $shift, '_shift_plan_id_' . $parent, true ) );
		$member = $this->createRondoUser();
		update_user_meta( $member, 'rondo_linked_person_id', $parent );
		wp_set_current_user( $member );
		$r = rest_do_request( new \WP_REST_Request( 'POST', '/rondo/v1/shifts/' . $shift . '/cancel' ) );
		$this->assertSame( 200, $r->get_status(), wp_json_encode( $r->get_data() ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$this->assertNotEmpty( get_post_meta( $shift, '_shift_declined_' . $parent, true ) );
		$this->assertNotFalse( wp_next_scheduled( VolunteerPlanner::REPAIR ) );
		wp_set_current_user( $this->createRondoUser( [ 'role' => 'rondo_vrijwilligers' ] ) );
		$new  = $this->planner->generate( null, true );
		$rows = VolunteerPlanner::data( $new )['rows'];
		$this->assertSame( 0, $rows[0]['person_id'] );
	}

	public function test_stale_quota_and_revision_cannot_publish_or_overwrite(): void {
		$parent = $this->family( 'Anne' );
		$shift  = $this->shift();
		$id     = $this->plan();
		$this->assertWPError( $this->planner->edit( $id, 99, 0, 0 ) );
		$this->shift( 30, null, [ $parent ] );
		$this->shift( 31, null, [ $parent ] );
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$row = VolunteerPlanner::data( $id )['rows'][0];
		$this->assertSame( 'pending', $row['state'] );
		$this->assertNotEmpty( $row['issue'] );
	}

	public function test_volunteer_without_iva_is_proposed_and_assigned_to_the_original_bar_duty(): void {
		$parent      = $this->family( 'Anne' );
		$experienced = $this->family( 'Bram' );
		Fields::update_for_post( $experienced, 'datum_iva', '2024-01-01' );
		Fields::update_for_post( $experienced, 'iva_approved', true );
		$completed = $this->shift( 0, null, [ $experienced ] );
		update_post_meta( $completed, 'status', 'voltooid' );
		update_post_meta( $this->type, 'iva_required', true );
		$shift = $this->shift();
		$id    = $this->plan();
		$rows  = VolunteerPlanner::data( $id )['rows'];
		$row   = $rows[0];
		$this->assertTrue( $this->planner->view( $id )['rows'][0]['iva_missing'] );
		$this->assertSame( $this->type, $row['target_type'] );
		$this->assertSame( $parent, $row['person_id'] );
		$this->assertSame( $this->type, (int) get_post_meta( $shift, 'dienst_type_id', true ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$path   = '/' . $id . '/publish';
		$params = [ 'revision' => 1 ];
		$this->assertSame( 409, $this->request( $path, 'POST', $params )->get_status() );
		$params['accepted_iva_rows'] = [ 1 ];
		$this->assertSame( 409, $this->request( $path, 'POST', $params )->get_status() );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$params['accepted_iva_rows'] = [ 0 ];
		$this->assertSame( 200, $this->request( $path, 'POST', $params )->get_status() );
		$this->assertSame( $this->type, (int) get_post_meta( $shift, 'dienst_type_id', true ) );
		$this->assertSame( [ $parent ], ShiftAssignments::person_ids( $shift ) );
	}

	public function test_bar_keeps_its_type_and_prefers_iva_at_equal_workload(): void {
		$qualified = $this->family( 'Anne' );
		$first     = $this->family( 'Bram' );
		$occupied  = $this->family( 'Cato' );
		Fields::update_for_post( $qualified, 'datum_iva', '2024-01-01' );
		Fields::update_for_post( $qualified, 'iva_approved', true );
		update_post_meta( $this->type, 'iva_required', true );
		$partial = $this->shift( 20, null, [ $occupied ], 2 );
		$empty   = $this->shift( 21, null, [], 2 );
		$rows    = VolunteerPlanner::data( $this->plan() )['rows'];
		$this->assertSame( [ $partial, $empty, $empty ], array_column( $rows, 'shift_id' ) );
		$this->assertSame( [ $this->type, $this->type, $this->type ], array_column( $rows, 'target_type' ) );
		$this->assertSame( $qualified, $rows[0]['person_id'] );
		$this->assertContains( $first, array_column( array_slice( $rows, 1 ), 'person_id' ) );
	}

	public function test_december_blocks_completed_and_planned_duties_and_january_allows_second_duty(): void {
		$done    = $this->family( 'Done' );
		$planned = $this->family( 'Planned' );
		$fresh   = $this->family( 'Fresh' );
		$shifts  = [];
		foreach ( [
			[ '2032-10-15', [ $done ], 'voltooid' ],
			[ '2033-03-10', [ $planned ], 'open' ],
			[ '2032-12-31', [], 'open' ],
			[ '2033-01-01', [], 'open' ],
		] as [ $date, $people, $status ] ) {
			$shift = $this->shift( 0, null, $people );
			update_post_meta( $shift, 'start_datetime', $date . ' 12:00:00' );
			update_post_meta( $shift, 'end_datetime', $date . ' 14:00:00' );
			update_post_meta( $shift, 'status', $status );
			$shifts[ $date ] = $shift;
		}
		$context  = new PlannerContext( new \DateTimeImmutable( '2032-12-20', wp_timezone() ) );
		$december = $context->candidates( $shifts['2032-12-31'] );
		$january  = $context->candidates( $shifts['2033-01-01'] );
		$this->assertSame( [ $fresh ], array_column( $december, 'person_id' ) );
		$this->assertSame( $fresh, $january[0]['person_id'] );
		$this->assertEqualsCanonicalizing( [ $done, $planned, $fresh ], array_column( $january, 'person_id' ) );
	}

	public function test_certificates_quota_other_drafts_and_changed_shifts_remain_guarded(): void {
		$parent = $this->family( 'Anne' );
		Fields::update_for_post( $parent, 'vrijgesteld_handmatig', true );
		$shift = $this->shift();
		$id    = $this->plan();
		$this->assertSame( 0, VolunteerPlanner::data( $id )['rows'][0]['person_id'] );
		Fields::update_for_post( $parent, 'vrijgesteld_handmatig', false );
		$id2 = $this->planner->generate( null, true );
		$this->assertSame( $parent, VolunteerPlanner::data( $id2 )['rows'][0]['person_id'] );
		$id3 = $this->planner->generate( null, true );
		$this->assertSame( $parent, VolunteerPlanner::data( $id3 )['rows'][0]['person_id'] );
		$this->assertWPError( $this->planner->publish( $id2, 1, false ) );
		update_post_meta( $shift, 'capacity', 2 );
		$this->assertTrue( $this->planner->publish( $id3, 1, false ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$this->assertStringContainsString( 'gewijzigd', VolunteerPlanner::data( $id3 )['rows'][0]['issue'] );
	}

	public function test_editing_closing_and_private_routes_preserve_existing_assignments(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$shift    = $this->shift();
		$id       = $this->plan();
		$response = $this->request( '/' . $id );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'private, no-store', $response->get_headers()['Cache-Control'] );
		$options = $this->request( '/' . $id . '/rows/0/candidates' )->get_data();
		$this->assertCount( 2, $options );
		$change = $this->request(
			'/' . $id . '/rows/0',
			'PUT',
			[
				'revision'  => 1,
				'person_id' => $options[1]['person_id'],
			]
			);
		$this->assertSame( 200, $change->get_status() );
		$this->assertSame( 409, $this->request( '/' . $id . '/publish', 'POST', [ 'revision' => 1 ] )->get_status() );
		$this->assertTrue( $this->planner->discard( $id, 2 ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		wp_set_current_user( $this->createRondoUser() );
		$this->assertSame( 403, $this->request( '/' . $id )->get_status() );
		$this->assertSame( 403, $this->request( '', 'POST' )->get_status() );
		$this->assertSame( 403, $this->request( '/' . $id . '/publish', 'POST', [ 'revision' => 3 ] )->get_status() );
	}

	public function test_coordinator_reminder_is_once_after_two_days_and_wednesday_schedule_is_weekly(): void {
		$this->family( 'Anne' );
		$this->shift();
		$id                 = $this->plan();
		$data               = VolunteerPlanner::data( $id );
		$data['created_at'] = current_datetime()->modify( '-3 days' )->format( DATE_ATOM );
		update_post_meta( $id, '_planner_data', $data );
		$this->planner->remind();
		$this->planner->remind();
		$this->assertCount( 2, $this->mail );
		$this->assertStringContainsString( 'Herinnering', $this->mail[1]['subject'] );
		$next = VolunteerPlanner::next_run( new \DateTimeImmutable( '2026-10-25 20:00:00', wp_timezone() ) );
		$this->assertSame( '2026-10-28 09:00', $next->format( 'Y-m-d H:i' ) );
		$this->assertSame( '2026-11-04 09:00', VolunteerPlanner::next_run( $next )->format( 'Y-m-d H:i' ) );
	}
	public function test_publication_is_chunked_and_continues_without_duplicate_assignments(): void {
		for ( $n = 0;$n < 11;++$n ) {
			$this->family( 'Family' . $n );
			$this->shift( $n + 1 ); }
		$id = $this->plan();
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$data = VolunteerPlanner::data( $id );
		$this->assertTrue( $data['publish_more'] );
		$this->assertCount( 10, array_filter( $data['rows'], static fn( $row )=>$row['state'] === 'published' ) );
		$this->assertTrue( $this->planner->publish( $id, 2, false ) );
		$data = VolunteerPlanner::data( $id );
		$this->assertFalse( $data['publish_more'] );
		$this->assertSame( 'published', $data['phase'] );
		$this->assertSame( 11, $this->planner->view( $id )['coverage']['filled'] );
	}
	public function test_selected_duties_publish_all_their_candidates_and_preserve_deselected_choices(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$this->family( 'Cora' );
		$selected = $this->shift( 20, null, [], 2 );
		$excluded = $this->shift( 21 );
		$id       = $this->plan();
		$before   = VolunteerPlanner::data( $id );
		$response = $this->request(
			'/' . $id . '/publish',
			'POST',
			[
				'revision'  => 1,
				'shift_ids' => [ $selected ],
			]
			);
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertCount( 2, ShiftAssignments::person_ids( $selected ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $excluded ) );
		$after = VolunteerPlanner::data( $id );
		$this->assertSame( $before['rows'][2], $after['rows'][2] );
		$this->assertSame( 'partial', $after['phase'] );
		$this->assertFalse( $after['publish_more'] );
		$this->assertNull( $response->get_data()['publish_shift_ids'] );
		foreach ( $before['rows'] as $row ) {
			$queued = get_post_meta( $row['shift_id'], '_shift_confirmation_queued_at_' . $row['person_id'], true );
			$this->assertSame( $row['shift_id'] === $selected, ! empty( $queued ) );
		}
		$this->assertTrue( $this->planner->publish( $id, 2, false, [ $excluded ] ) );
		$this->assertCount( 1, ShiftAssignments::person_ids( $excluded ) );
		$this->assertSame( 'published', VolunteerPlanner::data( $id )['phase'] );
	}

	public function test_candidates_in_the_same_shift_can_be_published_separately(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$shift    = $this->shift( 20, null, [], 2 );
		$id       = $this->plan();
		$before   = VolunteerPlanner::data( $id );
		$response = $this->request(
			'/' . $id . '/publish',
			'POST',
			[
				'revision'    => 1,
				'row_indices' => [ 1 ],
			]
			);
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( [ $before['rows'][1]['person_id'] ], ShiftAssignments::person_ids( $shift ) );
		$after = VolunteerPlanner::data( $id );
		$this->assertSame( 'pending', $after['rows'][0]['state'] );
		$this->assertSame( $before['rows'][0]['person_id'], $after['rows'][0]['person_id'] );
		$this->assertEmpty( get_post_meta( $shift, '_shift_confirmation_queued_at_' . $before['rows'][0]['person_id'], true ) );
		$this->assertNull( $response->get_data()['publish_row_indices'] );
		$response = $this->request(
			'/' . $id . '/publish',
			'POST',
			[
				'revision'    => 2,
				'row_indices' => [ 0 ],
			]
			);
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 2, ShiftAssignments::person_ids( $shift ) );
		$this->assertSame( 'published', $response->get_data()['phase'] );
	}

	public function test_iva_confirmation_only_applies_to_the_selected_candidate(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		update_post_meta( $this->type, 'iva_required', true );
		$shift  = $this->shift( 20, null, [], 2 );
		$id     = $this->plan();
		$params = [
			'revision'          => 1,
			'row_indices'       => [ 1 ],
			'accepted_iva_rows' => [ 0 ],
		];
		$this->assertSame( 409, $this->request( '/' . $id . '/publish', 'POST', $params )->get_status() );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$params['accepted_iva_rows'] = [ 1 ];
		$response                    = $this->request( '/' . $id . '/publish', 'POST', $params );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertCount( 1, ShiftAssignments::person_ids( $shift ) );
		$this->assertSame( 'pending', VolunteerPlanner::data( $id )['rows'][0]['state'] );
	}

	public function test_invalid_row_selection_does_not_change_the_proposal(): void {
		$this->family( 'Anne' );
		$shift  = $this->shift();
		$id     = $this->plan();
		$before = VolunteerPlanner::data( $id );
		foreach ( [ [], [ 1 ], [ -1 ], [ 'invalid' ] ] as $selection ) {
			$response = $this->request(
				'/' . $id . '/publish',
				'POST',
				[
					'revision'    => 1,
					'row_indices' => $selection,
				]
				);
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( $before, VolunteerPlanner::data( $id ) );
			$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		}
	}

	public function test_row_selection_survives_batches_without_publishing_other_candidates(): void {
		for ( $n = 0; $n < 12; ++$n ) {
			$this->family( 'Family' . $n );
		}
		$shift    = $this->shift( 20, null, [], 12 );
		$id       = $this->plan();
		$selected = range( 1, 11 );
		$this->assertTrue( $this->planner->publish( $id, 1, false, null, [], $selected ) );
		$this->assertSame( $selected, $this->planner->view( $id )['publish_row_indices'] );
		$this->assertTrue( $this->planner->view( $id )['publish_more'] );
		$this->assertWPError( $this->planner->publish( $id, 2, false, [ $shift ] ) );
		$this->assertWPError( $this->planner->publish( $id, 2, false, null, [], range( 0, 11 ) ) );
		$this->assertTrue( $this->planner->publish( $id, 2, false ) );
		$this->assertCount( 11, ShiftAssignments::person_ids( $shift ) );
		$this->assertSame( 'pending', VolunteerPlanner::data( $id )['rows'][0]['state'] );
	}

	public function test_invalid_selection_does_not_assign_or_change_the_proposal(): void {
		$this->family( 'Anne' );
		$shift  = $this->shift();
		$id     = $this->plan();
		$before = VolunteerPlanner::data( $id );
		foreach ( [ [], [ $id ], [ $shift, $id ], [ -1 ], [ 'invalid' ] ] as $selection ) {
			$response = $this->request(
				'/' . $id . '/publish',
				'POST',
				[
					'revision'  => 1,
					'shift_ids' => $selection,
				]
				);
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( $before, VolunteerPlanner::data( $id ) );
			$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		}
	}

	public function test_selection_survives_batches_and_cannot_be_changed_while_publication_is_running(): void {
		$shifts = [];
		for ( $n = 0; $n < 13; ++$n ) {
			$this->family( 'Family' . $n );
			$shifts[] = $this->shift( $n + 1 );
		}
		$id        = $this->plan();
		$selection = array_slice( $shifts, 1, 11 );
		$this->assertTrue( $this->planner->publish( $id, 1, false, $selection ) );
		$this->assertTrue( $this->planner->view( $id )['publish_more'] );
		$this->assertSame( $selection, $this->planner->view( $id )['publish_shift_ids'] );
		$this->assertWPError( $this->planner->publish( $id, 2, false, $shifts ) );
		$this->assertWPError( $this->planner->edit( $id, 2, 0, 0 ) );
		$this->assertWPError( $this->planner->discard( $id, 2 ) );
		$this->assertWPError( $this->planner->generate( null, true, false ) );
		// A retry without a selection must use the saved scope, never fall back to all duties.
		$this->assertTrue( $this->planner->publish( $id, 2, false ) );
		$data = VolunteerPlanner::data( $id );
		$this->assertFalse( $data['publish_more'] );
		$this->assertSame( 'partial', $data['phase'] );
		$this->assertSame( 11, $this->planner->view( $id )['coverage']['filled'] );
		$this->assertEmpty( ShiftAssignments::person_ids( $shifts[0] ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shifts[12] ) );
		$this->assertTrue( $this->planner->publish( $id, 3, false, [ $shifts[0], $shifts[12] ] ) );
		$this->assertSame( 'published', VolunteerPlanner::data( $id )['phase'] );
	}

	public function test_deselected_conversion_needs_no_approval_and_remains_unchanged(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		update_post_meta( $this->type, 'iva_required', true );
		$luik       = self::factory()->post->create(
			[
				'post_type'   => 'dienst_type',
				'post_status' => 'publish',
				'post_title'  => 'Kantine luik',
			]
			);
		$conversion = $this->shift( 20 );
		$regular    = $this->shift( 21, $luik );
		$id         = $this->plan();
		// This pending conversion was created by the previous version of the planner.
		$data                           = VolunteerPlanner::data( $id );
		$data['rows'][0]['target_type'] = $luik;
		update_post_meta( $id, '_planner_data', $data );
		$this->assertTrue( $this->planner->publish( $id, 1, false, [ $regular ] ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $conversion ) );
		$this->assertSame( $this->type, (int) get_post_meta( $conversion, 'dienst_type_id', true ) );
		$this->assertCount( 1, ShiftAssignments::person_ids( $regular ) );
		$this->assertWPError( $this->planner->publish( $id, 2, false, [ $conversion ] ) );
		$renewed = $this->planner->generate( null, true, false );
		$rows    = VolunteerPlanner::data( $renewed )['rows'];
		$this->assertSame( $this->type, $rows[0]['target_type'] );
		$this->assertTrue( $this->planner->publish( $renewed, 1, false, [ $conversion ], [ 0 ] ) );
		$this->assertSame( $this->type, (int) get_post_meta( $conversion, 'dienst_type_id', true ) );
	}

	public function test_selection_saved_before_interruption_is_used_when_resuming(): void {
		$parent = $this->family( 'Anne' );
		$this->family( 'Bram' );
		$selected                  = $this->shift( 20 );
		$excluded                  = $this->shift( 21 );
		$id                        = $this->plan();
		$data                      = VolunteerPlanner::data( $id );
		$data['publish_shift_ids'] = [ $selected ];
		$data['phase']             = 'partial';
		$data['rows'][0]['state']  = 'publishing';
		$parent                    = $data['rows'][0]['person_id'];
		update_post_meta( $id, '_planner_data', $data );
		update_post_meta( $selected, '_shift_plan_id_' . $parent, $id );
		update_post_meta( $selected, 'assigned_persons', [ $parent ] );
		$this->assertWPError( $this->planner->publish( $id, 1, false, [ $excluded ] ) );
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$this->assertSame( [ $parent ], ShiftAssignments::person_ids( $selected ) );
		$this->assertNotEmpty( get_post_meta( $selected, '_shift_confirmation_queued_at_' . $parent, true ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $excluded ) );
		$this->assertSame( $data['rows'][1], VolunteerPlanner::data( $id )['rows'][1] );
	}
	public function test_certificate_requirement_changed_after_draft_is_enforced_on_publication(): void {
		$this->family( 'Anne' );
		$shift = $this->shift();
		$id    = $this->plan();
		update_post_meta( $this->type, 'vog_required', true );
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$this->assertEmpty( ShiftAssignments::person_ids( $shift ) );
		$this->assertNotEmpty( VolunteerPlanner::data( $id )['rows'][0]['issue'] );
	}
	public function test_interrupted_commit_resumes_confirmation_queue_without_a_second_assignment(): void {
		$parent                   = $this->family( 'Anne' );
		$shift                    = $this->shift();
		$id                       = $this->plan();
		$data                     = VolunteerPlanner::data( $id );
		$data['phase']            = 'partial';
		$data['rows'][0]['state'] = 'publishing';
		update_post_meta( $id, '_planner_data', $data );
		update_post_meta( $id, '_planner_phase', 'partial' );
		update_post_meta( $shift, '_shift_plan_id_' . $parent, $id );
		update_post_meta( $shift, 'assigned_persons', [ $parent ] );
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$this->assertSame( [ $parent ], ShiftAssignments::person_ids( $shift ) );
		$this->assertTrue( ShiftAssignments::is_duty_assignment( $shift, $parent ) );
		$this->assertNotFalse( wp_next_scheduled( \Rondo\Volunteer\ShiftEmailScheduler::SIGNUP_CONFIRMATION_CRON_HOOK, [ $parent ] ) );
		$this->assertSame( 'published', VolunteerPlanner::data( $id )['phase'] );
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$this->assertSame( [ $parent ], ShiftAssignments::person_ids( $shift ) );
	}

	/** Change a stored value like another request does: this request's own cache is not told. */
	private function write_from_another_request( int $post_id, string $key, $value ): void {
		global $wpdb;
		$wpdb->delete(
			$wpdb->postmeta,
			[
				'post_id'  => $post_id,
				'meta_key' => $key,
			]
		);
		$wpdb->insert(
			$wpdb->postmeta,
			[
				'post_id'    => $post_id,
				'meta_key'   => $key,
				'meta_value' => maybe_serialize( $value ),
			]
		);
	}

	private function after_first_assignment( callable $callback ): void {
		$done = false;
		add_action(
			'rondo_shift_assignee_added',
			static function () use ( &$done, $callback ) {
				if ( ! $done ) {
					$done = true;
					$callback();
				}
			}
		);
	}

	public function test_every_row_sees_what_members_changed_after_the_previous_row(): void {
		update_post_meta( $this->type, 'vog_required', true );
		foreach ( [ 'Anne', 'Bram', 'Cato', 'Dirk', 'Emma', 'Fleur' ] as $offset => $name ) {
			Fields::update_for_post( $this->family( $name ), 'datum_vog', current_datetime()->format( 'Y-m-d' ) );
			$this->shift( 20 + $offset );
		}
		$id     = $this->plan();
		$people = array_column( VolunteerPlanner::data( $id )['rows'], 'person_id' );
		$this->assertCount( 6, array_unique( array_filter( $people ) ) );
		$signed_up = $this->shift( 21 );
		$cancelled = $this->shift( 24, null, [ $people[4] ] );
		$child     = $this->child_of( $people[3] );
		$this->after_first_assignment(
			function () use ( $people, $signed_up, $cancelled, $child ) {
				$this->write_from_another_request( $signed_up, 'assigned_persons', [ $people[1] ] );
				$this->write_from_another_request( $people[2], 'datum-vog', '2010-01-01' );
				$this->write_from_another_request( $child, 'former_member', '1' );
				$this->write_from_another_request( $cancelled, 'assigned_persons', [] );
			}
		);

		$this->assertTrue( $this->planner->publish( $id, 1, false ) );

		$rows = VolunteerPlanner::data( $id )['rows'];
		$this->assertSame( [ 'published', 'pending', 'pending', 'pending', 'published', 'published' ], array_column( $rows, 'state' ) );
		foreach ( $rows as $row ) {
			$this->assertSame( $row['state'] === 'published' ? [ $row['person_id'] ] : [], ShiftAssignments::person_ids( $row['shift_id'] ) );
			$this->assertSame( $row['state'] === 'pending', $row['issue'] !== '' );
		}
	}

	public function test_rows_of_one_request_count_against_each_other(): void {
		$parent = $this->family( 'Anne' );
		$this->shift( 20 );
		$this->shift( 20 );
		$this->shift( 22 );
		$this->shift( 23 );
		$id   = $this->plan();
		$data = VolunteerPlanner::data( $id );
		foreach ( $data['rows'] as &$row ) {
			$row['person_id'] = $parent;
			$row['unit']      = $data['rows'][0]['unit'];
			$row['issue']     = '';
		}
		unset( $row );
		update_post_meta( $id, '_planner_data', $data );
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$states = array_column( VolunteerPlanner::data( $id )['rows'], 'state' );
		$this->assertSame( [ 'published', 'pending' ], array_slice( $states, 0, 2 ), 'The second duty overlaps the first.' );
		$this->assertSame( 'pending', $states[3], 'The family owes two duties.' );
	}

	public function test_second_publisher_is_refused_between_two_rows(): void {
		$this->family( 'Anne' );
		$this->family( 'Bram' );
		$this->shift( 20 );
		$this->shift( 21 );
		$id     = $this->plan();
		$second = null;
		$this->after_first_assignment(
			static function () use ( $id, &$second ) {
				$second = ( new VolunteerPlanner() )->publish( $id, 1, false );
			}
		);
		$this->assertTrue( $this->planner->publish( $id, 1, false ) );
		$this->assertWPError( $second );
		$this->assertSame( 'published', VolunteerPlanner::data( $id )['phase'] );
	}

	/** Person IDs whose stored value was looked up while the callback ran, one entry per lookup. */
	private function lookups( string $meta_key, callable $callback ): array {
		$people = [];
		$spy    = static function ( $value, $post_id, $key ) use ( &$people, $meta_key ) {
			if ( $key === $meta_key ) {
				$people[] = (int) $post_id;
			}
			return $value;
		};
		add_filter( 'get_post_metadata', $spy, 10, 3 );
		$callback();
		remove_filter( 'get_post_metadata', $spy, 10 );
		return $people;
	}

	public function test_publication_only_checks_the_chosen_people_and_derives_the_club_once(): void {
		foreach ( [ 'Anne', 'Bram', 'Cato', 'Dirk', 'Emma', 'Fleur' ] as $name ) {
			$this->family( $name );
		}
		$this->shift( 20 );
		$this->shift( 21 );
		$this->shift( 22 );
		$id     = $this->plan();
		$chosen = array_column( VolunteerPlanner::data( $id )['rows'], 'person_id' );
		$passes = 0;
		$count  = static function ( $size ) use ( &$passes ) {
			++$passes;
			return $size;
		};
		add_filter( 'rondo_eligibility_person_meta_batch_size', $count );
		$checked = $this->lookups( 'planner_excluded', fn() => $this->planner->publish( $id, 1, false ) );
		remove_filter( 'rondo_eligibility_person_meta_batch_size', $count );
		$this->assertSame( 'published', VolunteerPlanner::data( $id )['phase'] );
		$this->assertEqualsCanonicalizing( $chosen, array_unique( $checked ) );
		$this->assertSame( 1, $passes );
	}

	public function test_generation_looks_up_each_person_once_for_all_places(): void {
		foreach ( [ 'Anne', 'Bram', 'Cato' ] as $name ) {
			$this->family( $name );
		}
		$this->shift( 20, null, [], 2 );
		$this->shift( 21 );
		$generate = fn() => $this->assertIsInt( $this->planner->generate( null, true ) );
		$first    = $this->lookups( 'planner_excluded', $generate );
		$this->assertCount( 3, array_unique( $first ) );
		$single = count( $first );
		$this->shift( 22 );
		$this->shift( 23, null, [], 3 );
		$this->assertCount( $single, $this->lookups( 'planner_excluded', $generate ) );
	}

	public function test_one_persons_ledger_equals_the_club_ledger(): void {
		$address  = [
			[
				'postal_code'  => '1234AB',
				'house_number' => '7',
			],
		];
		$playing  = $this->family( 'Anne' );
		$coparent = $this->family( 'Bram' );
		Fields::update_for_post( $playing, 'leeftijdsgroep', 'Senioren' );
		$link   = static fn( int $person, int $type ): array => [
			'related_person'    => $person,
			'relationship_type' => $type,
		];
		$shared = $this->createPerson( [], [ 'leeftijdsgroep' => 'Onder 12' ] );
		Fields::update_for_post( $shared, 'relationships', [ $link( $playing, 2 ), $link( $coparent, 2 ) ] );
		$sibling = $this->createPerson( [], [ 'leeftijdsgroep' => 'Onder 8' ] );
		Fields::update_for_post( $sibling, 'relationships', [ $link( $coparent, 2 ), $link( $playing, 2 ) ] );
		Fields::update_for_post( $playing, 'relationships', [ $link( $this->child_of( $playing ), 3 ), $link( $shared, 3 ), $link( $sibling, 3 ) ] );
		$this->createPerson(
			[],
			[
				'leeftijdsgroep' => 'Onder 9',
				'addresses'      => $address,
			]
		);
		$this->createPerson(
			[],
			[
				'email_1'   => 'housemate@example.org',
				'addresses' => $address,
			]
		);
		$this->createPerson( [], [ 'leeftijdsgroep' => 'Onder 7' ] );
		$busy = $this->shift( 21, null, [ $coparent ] );
		$this->shift( 22, null, [ $playing ] );

		$service = new VolunteerEligibilityService();
		$season  = SeasonKey::current( substr( get_post_meta( $busy, 'start_datetime', true ), 0, 10 ) );
		$units   = $service->get_eligible_units( $season );
		$kinds   = array_count_values( array_column( $units, 'data_quality' ) );
		$this->assertSame( [ 3, 1, 1 ], [ $kinds['ok'], $kinds['address_fallback'], $kinds['orphan'] ] );
		$club   = new PlannerContext( current_datetime(), 0, null, $season );
		$shifts = [ $busy, $this->shift( 21 ), $this->shift( 25 ) ];
		foreach ( array_unique( array_merge( ...array_column( $units, 'person_ids' ) ) ) as $person ) {
			$this->assertEqualsCanonicalizing(
				array_values( array_filter( $units, static fn( $unit ) => in_array( $person, $unit['person_ids'], true ) ) ),
				$service->get_units_containing( $person, $season )
			);
			$own = new PlannerContext( current_datetime(), 0, null, $season, $person );
			foreach ( $shifts as $shift ) {
				$mine = static fn( PlannerContext $context ) => array_column( array_filter( $context->candidates( $shift ), static fn( $option ) => $option['person_id'] === $person ), 'remaining', 'unit' );
				$this->assertEquals( $mine( $club ), $mine( $own ) );
			}
		}
	}
}
