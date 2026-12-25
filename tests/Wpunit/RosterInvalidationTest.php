<?php

namespace Tests\Wpunit;

use Rondo\Core\UserRoles;
use Rondo\Fields\Fields;
use Rondo\Fields\Registry;
use Rondo\REST\Api;
use Rondo\REST\Teams;
use Rondo\Teams\RosterIndex;
use Tests\Support\RondoTestCase;
use WP_REST_Request;

/** The Kaderlijst and the member counts are rebuilt when, and only when, their input changes. */
class RosterInvalidationTest extends RondoTestCase {

	private Api $api;
	private int $team;
	private int $coach;

	protected function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->api   = new Api();
		$this->team  = $this->createOrganization( [ 'post_title' => 'JO10-1' ] );
		$this->coach = $this->createPerson(
			[],
			[
				'first_name'     => 'Anna',
				'last_name'      => 'Trainer',
				'email_1'        => 'anna@example.com',
				'leeftijdsgroep' => 'Senioren',
				'work_history'   => [ $this->job( 'Trainer' ), $this->job( 'Keeper' ) ],
			]
		);
	}

	/** @dataProvider unrelated_changes */
	public function test_unrelated_change_rebuilds_nothing( callable $change ): void {
		$roster = $this->roster();
		$counts = Teams::get_all_member_counts();
		$this->assertCount( 1, $roster );
		$this->assertSame( 1, $counts[ $this->team ]['players'] );

		$change( $this );

		$this->assertSame( 0, $this->reads( fn() => $this->assertSame( $roster, $this->roster() ) ), 'The Kaderlijst was rebuilt.' );
		$this->assertSame( 0, $this->reads( fn() => $this->assertSame( $counts, Teams::get_all_member_counts() ) ), 'The member counts were rebuilt.' );
		$this->assertSame( $roster, $this->roster( true ) );
		$this->assertSame( $counts, Teams::get_all_member_counts( true ) );
	}

	public static function unrelated_changes(): array {
		return [
			'person field'  => [ static fn( $test ) => Fields::update_for_post( $test->coach, 'gender', 'Female' ) ],
			'repeater'      => [ static fn( $test ) => Fields::update_for_post( $test->coach, 'addresses', [ [ 'city' => 'Wijchen' ] ] ) ],
			'person resave' => [
				static fn( $test ) => wp_update_post(
					[
						'ID'         => $test->coach,
						'post_title' => 'Anders',
					]
				),
			],
			'fee cache'     => [ static fn( $test ) => update_post_meta( $test->coach, 'rondo_fee_cache_2026-2027', [ 1 ] ) ],
			'private meta'  => [ static fn( $test ) => update_post_meta( $test->coach, '_rondo_wp_user_id', 5 ) ],
			'draft person'  => [ static fn( $test ) => $test->createPerson( [ 'post_status' => 'draft' ] ) ],
			'other type'    => [
				static fn( $test ) => add_post_meta(
					self::factory()->post->create( [ 'post_type' => 'rondo_todo' ] ),
					'something_new',
					'x'
				),
			],
		];
	}

	/** Proves the ignore list: any person field the Kaderlijst really reads must rebuild it. */
	public function test_every_key_read_while_building_invalidates_the_roster(): void {
		$read  = [];
		$trace = static function ( $value, $id, $key ) use ( &$read ) {
			if ( $key !== '' && get_post_type( $id ) === 'person' ) {
				$read[ $key ] = true;
			}
			return $value;
		};
		add_filter( 'get_post_metadata', $trace, 10, 3 );
		$this->roster( true );
		remove_filter( 'get_post_metadata', $trace );

		$this->assertArrayHasKey( 'telephone_2', $read );
		$this->assertArrayHasKey( 'work_history_1_team_name_text', $read );
		foreach ( array_merge( array_keys( $read ), [ 'leeftijdsgroep', 'a_field_added_later', 'a_field_0_added_later' ] ) as $key ) {
			$this->roster();
			update_post_meta( $this->coach, $key, get_post_meta( $this->coach, $key, true ) . '1' );
			$this->assertGreaterThan( 0, $this->reads( fn() => $this->roster() ), $key );
		}
	}

	/** The complement of the previous test: no registered field is silently unclassified. */
	public function test_every_other_registered_field_leaves_the_roster_unchanged(): void {
		$used = [ 'first_name', 'infix', 'last_name', 'work_history', 'email_1', 'email_2', 'mobile_1', 'mobile_2', 'telephone_1', 'telephone_2', 'former_member', 'leeftijdsgroep' ];
		foreach ( Registry::fields_for( 'person' ) as $field ) {
			if ( in_array( $field['canonical_name'], $used, true ) || $field['storage_name'] === null ) {
				continue;
			}
			$before = $this->roster();
			update_post_meta( $this->coach, $field['storage_name'], '1' );
			$this->assertSame( 0, $this->reads( fn() => $this->roster() ), $field['canonical_name'] );
			$this->assertSame( $before, $this->roster( true ), $field['canonical_name'] );
		}
	}

	/** @dataProvider relevant_changes */
	public function test_relevant_change_shows_in_the_next_response( callable $change, bool $roster_changes, bool $counts_change ): void {
		$roster = $this->roster();
		$counts = Teams::get_all_member_counts();

		$change( $this );

		$next = $this->roster();
		$this->assertSame( $roster_changes, $next !== $roster );
		$this->assertSame( $this->roster( true ), $next );
		$next = Teams::get_all_member_counts();
		$this->assertSame( $counts_change, $next !== $counts );
		$this->assertSame( Teams::get_all_member_counts( true ), $next );
	}

	public static function relevant_changes(): array {
		$fields = [];
		foreach ( [ 'first_name', 'infix', 'last_name', 'email_1', 'email_2', 'mobile_1', 'mobile_2', 'telephone_1', 'telephone_2' ] as $field ) {
			$fields[ $field ] = [ static fn( $test ) => Fields::update_for_post( $test->coach, $field, 'Nieuw' ), true, false ];
		}
		$row = static fn( string $column, $value ) => static fn( $test ) => update_post_meta( $test->coach, 'work_history_0_' . $column, $value );
		return $fields + [
			'history'            => [ static fn( $test ) => Fields::update_for_post( $test->coach, 'work_history', [ $test->job( 'Trainer' ) ] ), true, true ],
			'history cleared'    => [ static fn( $test ) => Fields::update_for_post( $test->coach, 'work_history', [] ), true, true ],
			'direct title'       => [ static fn( $test ) => update_post_meta( $test->coach, 'work_history_1_job_title', 'Leider' ), true, true ],
			'direct end date'    => [ static fn( $test ) => update_post_meta( $test->coach, 'work_history_1_end_date', '20200101' ), true, true ],
			'direct team'        => [ static fn( $test ) => delete_post_meta( $test->coach, 'work_history_1_team' ), true, true ],
			'direct status'      => [ static fn( $test ) => update_post_meta( $test->coach, 'work_history_1_is_current', '0' ), true, true ],
			'direct start date'  => [ $row( 'start_date', '20240101' ), true, false ],
			'direct description' => [ $row( 'description', 'Hoofdtrainer' ), true, false ],
			'bulk delete by key' => [ static fn() => delete_post_meta_by_key( 'email_1' ), true, false ],
			'former member'      => [ static fn( $test ) => update_post_meta( $test->coach, 'former_member', '1' ), true, true ],
			'trash'              => [ static fn( $test ) => wp_trash_post( $test->coach ), true, true ],
			'draft'              => [
				static fn( $test ) => wp_update_post(
					[
						'ID'          => $test->coach,
						'post_status' => 'draft',
					]
				),
				true,
				true,
			],
			'other post type'    => [
				static fn( $test ) => wp_update_post(
					[
						'ID'        => $test->coach,
						'post_type' => 'post',
					]
				),
				true,
				true,
			],
			'delete'             => [ static fn( $test ) => wp_delete_post( $test->coach, true ), true, true ],
			'new person'         => [ static fn( $test ) => $test->createPerson( [], [ 'work_history' => [ $test->job( 'Keeper' ), $test->job( 'Trainer' ) ] ] ), true, true ],
		];
	}

	public function test_publishing_again_restores_the_person(): void {
		$roster = $this->roster();
		$counts = Teams::get_all_member_counts();
		wp_trash_post( $this->coach );
		$this->assertSame( [], $this->roster() );
		$this->assertSame( [], Teams::get_all_member_counts() );
		wp_untrash_post( $this->coach );
		wp_publish_post( $this->coach );
		$this->assertSame( $roster, $this->roster() );
		$this->assertSame( $counts, Teams::get_all_member_counts() );
	}

	public function test_write_during_a_roster_rebuild_is_not_hidden(): void {
		$late = function ( $option ) use ( &$late ) {
			if ( str_starts_with( $option, '_transient_rondo_kaderlijst_' ) ) {
				remove_action( 'add_option', $late );
				Fields::update_for_post( $this->coach, 'first_name', 'Later' );
			}
		};
		add_action( 'add_option', $late );
		$this->assertSame( 'Anna', $this->roster()[0]['fields']['first_name'] );
		$this->assertFalse( has_action( 'add_option', $late ) );
		$this->assertSame( 'Later', $this->roster()[0]['fields']['first_name'] );
	}

	public function test_write_during_a_count_is_not_hidden(): void {
		update_post_meta( $this->coach, 'gender', 'Female' );
		RosterIndex::fill( [ $this->coach ] );
		wp_cache_set_last_changed( 'posts' );
		wp_cache_set_last_changed( 'rondo_roster_counts' );
		$late = function ( $sql ) use ( &$late ) {
			if ( str_contains( $sql, "'_rondo_roster_v1'" ) ) {
				remove_filter( 'query', $late );
				// The list of people is already chosen: this result still counts the coach.
				update_post_meta( $this->coach, 'former_member', '1' );
			}
			return $sql;
		};
		add_filter( 'query', $late );
		$this->assertArrayHasKey( $this->team, Teams::get_all_member_counts() );
		$this->assertFalse( has_filter( 'query', $late ) );
		$this->assertSame( [], Teams::get_all_member_counts() );
	}

	public function test_counts_follow_the_date_without_a_write(): void {
		// These zones are 25 hours apart, so the local date always differs.
		update_option( 'timezone_string', 'Pacific/Pago_Pago' );
		update_post_meta( $this->coach, 'work_history_1_end_date', current_time( 'Ymd' ) );
		$this->assertSame( 1, Teams::get_all_member_counts()[ $this->team ]['players'] );
		update_option( 'timezone_string', 'Pacific/Kiritimati' );
		$this->assertSame( 0, Teams::get_all_member_counts()[ $this->team ]['players'] );
	}

	public function test_warm_roster_never_crosses_access_scopes(): void {
		$other = $this->createPerson( [], [ 'work_history' => [ $this->job( 'Leider' ) ] ] );
		$this->assertCount( 2, $this->roster() );
		$admin  = get_current_user_id();
		$member = $this->createRondoUser();
		update_user_meta( $member, 'rondo_linked_person_id', $other );

		wp_set_current_user( $member );
		$this->assertFalse( current_user_can( UserRoles::KADERLIJST_CAPABILITY ) );
		$own = $this->roster();
		$this->assertSame( [ $other ], array_column( $own, 'id' ) );
		$this->assertArrayNotHasKey( 'work_history', $own[0]['fields'] );

		wp_set_current_user( $admin );
		$this->assertSame( 0, $this->reads( fn() => $this->assertCount( 2, $this->roster() ) ) );
	}

	public function test_empty_club(): void {
		wp_delete_post( $this->coach, true );
		$this->assertSame( [], $this->roster() );
		$this->assertSame( [], Teams::get_all_member_counts() );
	}

	private function job( string $title ): array {
		return [
			'team'       => $this->team,
			'job_title'  => $title,
			'start_date' => '2025-01-01',
			'is_current' => true,
		];
	}

	private function roster( bool $refresh = false ): array {
		$request = new WP_REST_Request( 'GET', '/rondo/v1/kaderlijst/people' );
		$request->set_param( 'refresh', $refresh );
		return $this->api->get_kaderlijst_people( $request )->get_data()['people'];
	}

	/** Number of selection queries for either result. */
	private function reads( callable $work ): int {
		$reads = 0;
		$count = static function ( $sql ) use ( &$reads ) {
			$reads += (int) ( str_contains( $sql, 'wh_jt' ) || ( str_contains( $sql, "'work_history'" ) && str_contains( $sql, 'SIGNED' ) ) );
			return $sql;
		};
		add_filter( 'query', $count );
		$work();
		remove_filter( 'query', $count );
		return $reads;
	}
}
