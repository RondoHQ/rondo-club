<?php

namespace Tests\Wpunit;

use Rondo\REST\People;
use Tests\Support\RondoTestCase;

/**
 * Covers overlapping People characteristics and relationship-derived parents.
 */
class PeopleCharacteristicsFilterTest extends RondoTestCase {

	private int $child_relationship_type;
	private People $controller;

	protected function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->controller = new People();

		$term = term_exists( 'child', 'relationship_type' );
		if ( ! $term ) {
			$term = wp_insert_term( 'Child', 'relationship_type', [ 'slug' => 'child' ] );
		}
		$this->child_relationship_type = (int) ( is_array( $term ) ? $term['term_id'] : $term );
	}

	/**
	 * @param array<string,string> $filters Filter parameters.
	 * @return array<string,mixed>
	 */
	private function filtered_data( array $filters = [] ): array {
		$request = new \WP_REST_Request( 'GET' );
		$request->set_param( 'page', 1 );
		$request->set_param( 'per_page', 100 );
		$request->set_param( 'ownership', 'all' );
		$request->set_param( 'orderby', 'first_name' );
		$request->set_param( 'order', 'asc' );
		foreach ( $filters as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $this->controller->get_filtered_people( $request )->get_data();
	}

	private function add_current_child( int $parent_id, bool $former_child = false ): int {
		$child_id = $this->createPerson(
			[ 'post_title' => 'Child' ],
			[ 'former_member' => $former_child ]
		);
		\Rondo\Fields\Fields::update_for_post(
			$parent_id,
			'relationships',
			[
				[
					'related_person'    => $child_id,
					'relationship_type' => $this->child_relationship_type,
				],
			]
		);

		return $child_id;
	}

	public function test_overlapping_characteristics_combine_with_and(): void {
		$overlap_id = $this->createPerson(
			[ 'post_title' => 'Overlapping roles' ],
			[
				'first_name'          => 'Overlap',
				'spelactiviteit'      => 'Veldvoetbal',
				'knvb_id'             => 'KNVB123',
				'huidig_vrijwilliger' => true,
				'is_sponsor'          => true,
			]
		);
		$this->add_current_child( $overlap_id );

		$sponsor_only_id = $this->createPerson(
			[ 'post_title' => 'Sponsor only' ],
			[
				'first_name' => 'Sponsor',
				'is_sponsor' => true,
			]
		);

		$data = $this->filtered_data(
			[
				'spelend_lid'         => '1',
				'knvb_bekend'         => '1',
				'is_parent'           => '1',
				'huidig_vrijwilliger' => '1',
				'is_sponsor'          => '1',
			]
		);
		$ids  = array_column( $data['people'], 'id' );

		$this->assertContains( $overlap_id, $ids );
		$this->assertNotContains( $sponsor_only_id, $ids );

		$overlap = current( array_filter( $data['people'], static fn( $person ) => $person['id'] === $overlap_id ) );
		$this->assertSame(
			[
				'playing_member' => true,
				'knvb_known'     => true,
				'parent'         => true,
				'volunteer'      => true,
				'sponsor'        => true,
				'contact'        => false,
			],
			$overlap['characteristics']
		);
	}

	public function test_parent_filter_ignores_relationships_to_former_children(): void {
		$current_parent_id = $this->createPerson( [ 'post_title' => 'Current parent' ] );
		$former_parent_id  = $this->createPerson( [ 'post_title' => 'Former child parent' ] );
		$this->add_current_child( $current_parent_id );
		$this->add_current_child( $former_parent_id, true );

		$ids = array_column( $this->filtered_data( [ 'is_parent' => '1' ] )['people'], 'id' );

		$this->assertContains( $current_parent_id, $ids );
		$this->assertNotContains( $former_parent_id, $ids );
	}

	public function test_knvb_filter_supports_known_and_not_known(): void {
		$known_id   = $this->createPerson(
			[ 'post_title' => 'Known by KNVB' ],
			[ 'knvb_id' => 'KNOWN123' ]
		);
		$unknown_id = $this->createPerson( [ 'post_title' => 'Unknown by KNVB' ] );

		$known_ids   = array_column( $this->filtered_data( [ 'knvb_bekend' => '1' ] )['people'], 'id' );
		$unknown_ids = array_column( $this->filtered_data( [ 'knvb_bekend' => '0' ] )['people'], 'id' );

		$this->assertContains( $known_id, $known_ids );
		$this->assertNotContains( $unknown_id, $known_ids );
		$this->assertContains( $unknown_id, $unknown_ids );
		$this->assertNotContains( $known_id, $unknown_ids );
	}

	public function test_spelactiviteit_without_team_filter_only_excludes_current_players(): void {
		$team_id = self::factory()->post->create(
			[
				'post_type'   => 'team',
				'post_status' => 'publish',
				'post_title'  => 'AWC 1',
			]
		);

		$without_team_id = $this->createPerson(
			[ 'post_title' => 'Speler zonder team' ],
			[ 'spelactiviteit' => 'Veldvoetbal' ]
		);
		$player_id       = $this->createPerson(
			[ 'post_title' => 'Speler met team' ],
			[ 'spelactiviteit' => 'Veldvoetbal' ]
		);
		$staff_id        = $this->createPerson(
			[ 'post_title' => 'Trainer met spelactiviteit' ],
			[ 'spelactiviteit' => 'Veldvoetbal' ]
		);
		$no_activity_id  = $this->createPerson( [ 'post_title' => 'Geen spelactiviteit' ] );

		\Rondo\Fields\Fields::update_for_post(
			$player_id,
			'work_history',
			[
				[
					'team'        => $team_id,
					'entity_type' => 'team',
					'job_title'   => 'Speler',
					'is_current'  => true,
				],
			]
		);
		\Rondo\Fields\Fields::update_for_post(
			$staff_id,
			'work_history',
			[
				[
					'team'        => $team_id,
					'entity_type' => 'team',
					'job_title'   => 'Trainer',
					'is_current'  => true,
				],
			]
		);

		$ids = array_column( $this->filtered_data( [ 'spelactiviteit_no_team' => '1' ] )['people'], 'id' );

		$this->assertContains( $without_team_id, $ids );
		$this->assertNotContains( $player_id, $ids );
		$this->assertContains( $staff_id, $ids );
		$this->assertNotContains( $no_activity_id, $ids );
	}

	/** @return int A person with a playing activity and one position in the given team. */
	private function create_player( int $team_id, array $position = [] ): int {
		$id = $this->createPerson( [ 'post_title' => 'Speler' ], [ 'spelactiviteit' => 'Veldvoetbal' ] );
		\Rondo\Fields\Fields::update_for_post(
			$id,
			'work_history',
			[
				$position + [
					'team'        => $team_id,
					'entity_type' => 'team',
					'job_title'   => 'Speler',
					'is_current'  => true,
				],
			]
		);
		return $id;
	}

	private function without_team_ids(): array {
		return array_column( $this->filtered_data( [ 'spelactiviteit_no_team' => '1' ] )['people'], 'id' );
	}

	public function test_without_team_filter_keeps_its_rules_for_odd_stored_positions(): void {
		$team_id   = self::factory()->post->create( [ 'post_type' => 'team' ] );
		$commissie = self::factory()->post->create( [ 'post_type' => 'commissie' ] );

		$ended        = $this->create_player(
			$team_id,
			[
				'is_current' => false,
				'end_date'   => '20200630',
			]
			);
		$in_commissie = $this->create_player( $commissie );
		$no_flag      = $this->create_player( $team_id );
		delete_post_meta( $no_flag, 'work_history_0_is_current' );
		$no_rows = $this->create_player( $team_id );
		update_post_meta( $no_rows, 'work_history', '0' );
		$whole_value_staff = $this->create_player( $team_id );
		update_post_meta(
			$whole_value_staff,
			'work_history',
			[
				[
					'team'       => $team_id,
					'job_title'  => 'Trainer',
					'is_current' => 1,
				],
			]
		);

		$future = $this->create_player( $team_id, [ 'start_date' => '20990701' ] );
		// The flag decides, not the dates: an old end date alone does not end the role.
		$old_dates = $this->create_player( $team_id );
		update_post_meta( $old_dates, 'work_history_0_end_date', '30-06-2019' );
		$last_of_many = $this->create_player( $team_id );
		$rows         = array_fill(
			0,
			12,
			[
				'team'       => $team_id,
				'job_title'  => 'Speler',
				'is_current' => false,
			]
			);
		$rows[]       = [ 'is_current' => true ] + $rows[0];
		\Rondo\Fields\Fields::update_for_post( $last_of_many, 'work_history', $rows );

		$this->assertEqualsCanonicalizing( [ $ended, $in_commissie, $no_flag, $no_rows, $whole_value_staff ], $this->without_team_ids() );
		$this->assertEmpty( array_intersect( [ $future, $old_dates, $last_of_many ], $this->without_team_ids() ) );
	}

	public function test_without_team_filter_follows_every_change_directly(): void {
		$team_id   = self::factory()->post->create( [ 'post_type' => 'team' ] );
		$person_id = $this->create_player( $team_id );
		$this->assertNotContains( $person_id, $this->without_team_ids() );

		update_post_meta( $person_id, 'work_history_0_is_current', '0' );
		$this->assertContains( $person_id, $this->without_team_ids(), 'An ended role must show at once.' );
		update_post_meta( $person_id, 'work_history_0_is_current', '1' );
		$this->assertNotContains( $person_id, $this->without_team_ids(), 'A restored role must show at once.' );

		wp_trash_post( $team_id );
		$this->assertContains( $person_id, $this->without_team_ids(), 'A trashed team no longer counts.' );
		wp_untrash_post( $team_id );
		$this->assertNotContains( $person_id, $this->without_team_ids() );

		update_option( 'rondo_player_roles', [ 'Keeper' ] );
		$this->assertContains( $person_id, $this->without_team_ids(), 'Player roles are configurable.' );
	}

	public function test_without_team_filter_result_never_widens_access(): void {
		$team_id  = self::factory()->post->create( [ 'post_type' => 'team' ] );
		$own      = $this->create_player( $team_id, [ 'is_current' => false ] );
		$stranger = $this->create_player( $team_id, [ 'is_current' => false ] );
		$this->assertEqualsCanonicalizing( [ $own, $stranger ], $this->without_team_ids() );

		// The administrator's lookup above is now stored; a member still sees only their household.
		$member = self::factory()->user->create( [ 'role' => 'rondo_user' ] );
		update_user_meta( $member, 'rondo_linked_person_id', $own );
		wp_set_current_user( $member );
		$this->assertSame( [ $own ], $this->without_team_ids() );
	}

	public function test_without_team_filter_does_not_load_all_metadata_of_every_player(): void {
		$team_id = self::factory()->post->create( [ 'post_type' => 'team' ] );
		$players = [];
		for ( $i = 0; $i < 8; ++$i ) {
			$players[] = $this->create_player( $team_id );
			update_post_meta( end( $players ), 'large_unrelated_value', str_repeat( 'x', 1000 ) );
		}
		$without = $this->create_player( $team_id, [ 'is_current' => false ] );
		wp_cache_flush();

		$this->assertSame( [ $without ], $this->without_team_ids() );
		foreach ( $players as $id ) {
			$this->assertFalse( wp_cache_get( $id, 'post_meta' ), 'People who are not on the page must not have their metadata loaded.' );
		}

		$reads = 0;
		$count = static function ( $sql ) use ( &$reads ) {
			$reads += preg_match( '/work_history_[0-9]+_is_current/', $sql );
			return $sql;
		};
		add_filter( 'query', $count );
		$this->assertSame( [ $without ], $this->without_team_ids() );
		$this->assertSame( 0, $reads, 'The next page or sort order must reuse the outcome.' );
		remove_filter( 'query', $count );
	}

	public function test_sponsor_filters_follow_company_relationships(): void {
		$person_id  = $this->createPerson( [ 'post_title' => 'Nieuw sponsorcontact' ] );
		$sponsor_id = self::factory()->post->create(
			[
				'post_type'   => 'rondo_sponsor',
				'post_status' => 'publish',
				'post_title'  => 'Relatie BV',
			]
		);
		\Rondo\Fields\Fields::update_for_post( $sponsor_id, 'sponsor_role', 'businessclub' );
		\Rondo\Sponsors\Relations::set_contacts(
			$sponsor_id,
			[
				[
					'person_id'     => $person_id,
					'receives_pass' => true,
				],
			]
			);

		$sponsor_data      = $this->filtered_data( [ 'is_sponsor' => '1' ] );
		$businessclub_data = $this->filtered_data( [ 'is_businessclub_member' => '1' ] );

		$this->assertContains( $person_id, array_column( $sponsor_data['people'], 'id' ) );
		$this->assertContains( $person_id, array_column( $businessclub_data['people'], 'id' ) );
		$person = current( array_filter( $sponsor_data['people'], static fn( array $item ): bool => $item['id'] === $person_id ) );
		$this->assertTrue( $person['characteristics']['sponsor'] );
	}
}
