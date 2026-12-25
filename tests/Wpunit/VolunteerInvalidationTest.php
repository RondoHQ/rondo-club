<?php

namespace Tests\Wpunit;

use Rondo\Core\PersonDerivedCache;
use Rondo\Core\VolunteerStatus;
use Rondo\Data\InverseRelationships;
use Rondo\People\PersonColumns;
use Rondo\People\RoleEngagements;
use Rondo\REST\Volunteer;
use Rondo\VOG\VOGRequirement;
use Rondo\Volunteer\PeopleShiftProgress;
use Rondo\Volunteer\PlannerContext;
use Rondo\Volunteer\RelationshipQualityChecker;
use Rondo\Volunteer\VolunteerCacheInvalidator;
use Rondo\Volunteer\VolunteerEligibilityService;
use Rondo\Volunteer\VolunteerExemptionResolver;
use Rondo\Volunteer\VolunteerObligationCalculator;
use Rondo\Volunteer\VolunteerStatistics;
use Rondo\Volunteer\WeekendVolunteerMail;
use Tests\Support\RondoTestCase;

/**
 * Club-wide volunteer results survive unrelated writes, follow every relevant one, and are
 * calculated without loading complete person records.
 */
class VolunteerInvalidationTest extends RondoTestCase {

	private const SEASON = '2026-2027';

	private int $parent;
	private int $child;
	private int $neighbour;
	private int $orphan;
	private int $player;
	private int $nameless;
	private int $team;
	private int $committee;
	private int $shift;

	protected function tear_down(): void {
		wp_using_ext_object_cache( false );
		parent::tear_down();
	}

	private function member( string $name, array $meta ): int {
		return self::factory()->post->create(
			[
				'post_type'   => 'person',
				'post_status' => 'publish',
				'post_title'  => $name,
				'meta_input'  => $meta,
			]
		);
	}

	private static function rows( string $name, array $rows ): array {
		$meta = [ $name => count( $rows ) ];
		foreach ( $rows as $index => $row ) {
			foreach ( $row as $part => $value ) {
				$meta[ "{$name}_{$index}_{$part}" ] = $value;
			}
		}
		return $meta;
	}

	private static function role( int $entity, string $type, string $title ): array {
		return [
			'team'        => $entity,
			'entity_type' => $type,
			'job_title'   => $title,
			'start_date'  => '20200101',
			'end_date'    => '',
			'is_current'  => 1,
		];
	}

	private static function address( string $postal_code ): array {
		return self::rows(
			'addresses',
			[
				[
					'postal_code'           => $postal_code,
					'house_number'          => '1',
					'house_number_addition' => '',
				],
				[
					'postal_code'           => '9999ZZ',
					'house_number'          => '9',
					'house_number_addition' => '',
				],
			]
		);
	}

	private function create_club(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->team      = self::factory()->post->create(
			[
				'post_type'  => 'team',
				'post_title' => 'JO13-1',
			]
		);
		$this->committee = self::factory()->post->create(
			[
				'post_type'  => 'commissie',
				'post_title' => 'Jeugdcommissie',
			]
		);
		$this->parent    = $this->member( 'Ouder', [ 'birthdate' => '19800101' ] );
		$this->child     = $this->member(
			'Kind',
			[
				'leeftijdsgroep' => 'Onder 13',
				'birthdate'      => '20140101',
				'email_1'        => 'kind@example.org',
			]
			+ self::rows(
				'relationships',
				[
					[
						'related_person'    => $this->parent,
						'relationship_type' => InverseRelationships::TYPE_PARENT,
					],
				]
			)
			+ self::rows( 'work_history', [ self::role( $this->team, 'team', 'Speler' ) ] )
		);
		$this->neighbour = $this->member( 'Buur', self::address( '1234AB' ) + self::rows( 'work_history', [ self::role( $this->committee, 'commissie', 'Secretaris' ) ] ) );
		$this->orphan    = $this->member( 'Wees', [ 'leeftijdsgroep' => 'Onder 9' ] + self::address( '1234AB' ) );
		$this->player    = $this->member(
			'Speler',
			[
				'leeftijdsgroep'      => 'Senioren',
				'huidig-vrijwilliger' => '1',
			]
			+ self::rows( 'work_history', [ self::role( $this->team, 'team', 'Fluitist' ) ] )
		);
		$this->nameless  = $this->member( 'Zonder leeftijdsgroep', [ 'spelactiviteit' => 'Veld' ] );
		$this->shift     = self::factory()->post->create(
			[
				'post_type'  => 'dienst_shift',
				'meta_input' => [
					'start_datetime'   => '2026-09-12 10:00:00',
					'end_datetime'     => '2026-09-12 12:00:00',
					'status'           => 'voltooid',
					'capacity'         => 2,
					'assigned_persons' => [ $this->parent ],
				],
			]
		);
	}

	/** Every result that is derived from many people. */
	private function results(): array {
		$view       = ( new VolunteerEligibilityService() )->get_eligibility_view( self::SEASON );
		$statistics = ( new VolunteerStatistics() )->for_season( self::SEASON );
		$roles      = RoleEngagements::statistics();
		unset( $statistics['generated_at'], $roles['as_of'] );
		return [
			'view'       => $view,
			'units'      => ( new VolunteerObligationCalculator() )->decorate_units( $view['units'], self::SEASON ),
			'exemptions' => VolunteerExemptionResolver::resolve_units( $view['units'], self::SEASON ),
			'progress'   => ( new PeopleShiftProgress() )->for_season( self::SEASON ),
			'partition'  => VolunteerExemptionResolver::partition_units( $view['units'], self::SEASON ),
			'statistics' => $statistics,
			'roles'      => $roles,
			'suspects'   => ( new RelationshipQualityChecker() )->find_suspect_pairs(),
			'no_email'   => ( new \ReflectionMethod( Volunteer::class, 'get_no_email_person_ids' ) )->invoke( new Volunteer() ),
			'vog'        => VOGRequirement::get_required_person_ids(),
		];
	}

	/** The same results without anything stored. */
	private function recalculated(): array {
		PersonDerivedCache::invalidate();
		VolunteerObligationCalculator::invalidate_cache();
		VOGRequirement::invalidate_cache();
		wp_cache_flush();
		return $this->results();
	}

	public static function relevant_changes(): array {
		$meta  = static fn( string $person, string $key, $value ): array => [ static fn( self $test ) => update_post_meta( $test->$person, $key, $value ) ];
		$list  = [
			'age group'                   => $meta( 'child', 'leeftijdsgroep', 'Onder 17' ),
			'age group of a child changes the attribution of its parent' => $meta( 'orphan', 'leeftijdsgroep', 'Senioren' ),
			'former member'               => $meta( 'child', 'former_member', '1' ),
			'date of death'               => $meta( 'player', 'datum-overlijden', '20261001' ),
			'playing activity'            => $meta( 'nameless', 'spelactiviteit', '-' ),
			'current volunteer'           => $meta( 'player', 'huidig-vrijwilliger', '0' ),
			'paid volunteer'              => $meta( 'parent', 'betaalde_vrijwilliger', '1' ),
			'manual exemption'            => $meta( 'player', 'vrijgesteld_handmatig', '1' ),
			'birthdate'                   => $meta( 'parent', 'birthdate', '20040101' ),
			'e-mail address'              => $meta( 'child', 'email_1', '' ),
			'second e-mail address'       => $meta( 'player', 'email_2', 'speler@example.org' ),
			'postal code'                 => $meta( 'neighbour', 'addresses_0_postal_code', '5678CD' ),
			'house number'                => $meta( 'orphan', 'addresses_0_house_number', '2' ),
			'house number addition'       => $meta( 'orphan', 'addresses_0_house_number_addition', 'A' ),
			'addresses removed'           => $meta( 'orphan', 'addresses', 0 ),
			'relationship type'           => $meta( 'child', 'relationships_0_relationship_type', InverseRelationships::TYPE_SIBLING ),
			'related person'              => [ static fn( self $test ) => update_post_meta( $test->child, 'relationships_0_related_person', $test->neighbour ) ],
			'relationships removed'       => $meta( 'child', 'relationships', 0 ),
			'job title'                   => $meta( 'player', 'work_history_0_job_title', 'Trainer' ),
			'role end date'               => $meta( 'player', 'work_history_0_end_date', '20210101' ),
			'role start date'             => $meta( 'player', 'work_history_0_start_date', '20990101' ),
			'role entity'                 => [ static fn( self $test ) => update_post_meta( $test->player, 'work_history_0_team', $test->committee ) ],
			'role entity type'            => $meta( 'player', 'work_history_0_entity_type', 'commissie' ),
			'role removed'                => [ static fn( self $test ) => delete_post_meta( $test->player, 'work_history' ) ],
			'role classification'         => [
				static function ( self $test ): void {
					$role = RoleEngagements::for_person( $test->neighbour );
					RoleEngagements::update( $test->neighbour, $role['roles'][0]['role_key'], 'employee', $role['version'] );
				},
			],
			'duty credit'                 => [
				static fn( self $test ) => \Rondo\Fields\Fields::update_for_post(
					$test->player,
					'volunteer_duty_credits',
					[
						[
							'date'      => '2026-10-01',
							'reason'    => 'Correctie',
							'reference' => 'a',
						],
					]
				),
			],
			'person created'              => [ static fn( self $test ) => $test->member( 'Nieuw', [ 'leeftijdsgroep' => 'Senioren' ] ) ],
			'person drafted'              => [
				static fn( self $test ) => wp_update_post(
					[
						'ID'          => $test->player,
						'post_status' => 'draft',
					]
				),
			],
			'person published directly'   => [
				static function ( self $test ): void {
					wp_publish_post( $test->pending_member );
				},
			],
			'person trashed'              => [ static fn( self $test ) => wp_trash_post( $test->player ) ],
			'person deleted'              => [ static fn( self $test ) => wp_delete_post( $test->parent, true ) ],
			'name of a suspect relation'  => [
				static function ( self $test ): void {
					wp_update_post(
						[
							'ID'         => $test->suspect,
							'post_title' => 'Andere naam',
						]
					);
				},
			],
			'one key removed everywhere'  => [ static fn( self $test ) => delete_post_meta_by_key( 'leeftijdsgroep' ) ],
			'team renamed'                => [
				static fn( self $test ) => wp_update_post(
					[
						'ID'         => $test->team,
						'post_title' => 'JO14-1',
					]
				),
			],
			'team deleted'                => [ static fn( self $test ) => wp_delete_post( $test->team, true ) ],
			'staff roles'                 => [ static fn( self $test ) => update_option( VolunteerStatus::OPTION_STAFF_ROLES, [ 'Fluitist' ] ) ],
			'player roles'                => [ static fn( self $test ) => update_option( VolunteerStatus::OPTION_PLAYER_ROLES, [ 'Speler', 'Fluitist' ] ) ],
			'shift assignee'              => [ static fn( self $test ) => update_post_meta( $test->shift, 'assigned_persons', [ $test->player ] ) ],
			'shift status'                => [ static fn( self $test ) => update_post_meta( $test->shift, 'status', 'geannuleerd' ) ],
			'shift moved to other season' => [ static fn( self $test ) => update_post_meta( $test->shift, 'start_datetime', '2025-09-12 10:00:00' ) ],
			'absence'                     => [ static fn( self $test ) => update_post_meta( $test->shift, '_no_show_' . $test->parent, 1 ) ],
			'shift trashed'               => [ static fn( self $test ) => wp_trash_post( $test->shift ) ],
		];
		$cases = [];
		foreach ( $list as $name => [ $change ] ) {
			$cases[ $name . ', options' ]                 = [ $change, false ];
			$cases[ $name . ', persistent object cache' ] = [ $change, true ];
		}
		return $cases;
	}

	public int $pending_member = 0;
	public int $suspect        = 0;

	/** @dataProvider relevant_changes */
	public function test_next_result_after_a_relevant_change_equals_a_full_recalculation( callable $change, bool $persistent ): void {
		$this->create_club();
		$this->pending_member = $this->member( 'Concept', [ 'leeftijdsgroep' => 'Senioren' ] );
		wp_update_post(
			[
				'ID'          => $this->pending_member,
				'post_status' => 'draft',
			]
		);
		$this->suspect = $this->member(
			'Verdacht',
			[ 'birthdate' => '20100101' ] + self::rows(
				'relationships',
				[
					[
						'related_person'    => $this->child,
						'relationship_type' => InverseRelationships::TYPE_CHILD,
					],
				]
			)
		);
		wp_using_ext_object_cache( $persistent );

		$before = $this->results();
		$this->assertEqualsWithDelta( $before, $this->results(), 0.001 );
		$change( $this );
		$after = $this->results();

		$this->assertNotEqualsWithDelta( $before, $after, 0.001, 'The change must matter, or this case proves nothing.' );
		$this->assertEqualsWithDelta( $this->recalculated(), $after, 0.001 );
	}

	private static function unrelated_keys(): array {
		return ( new \ReflectionClassConstant( VolunteerCacheInvalidator::class, 'UNRELATED_PERSON_META' ) )->getValue();
	}

	public function test_unrelated_fields_change_no_result(): void {
		$this->create_club();
		$before = $this->recalculated();
		foreach ( [ $this->parent, $this->child, $this->neighbour, $this->orphan, $this->player, $this->nameless ] as $person ) {
			foreach ( self::unrelated_keys() as $key ) {
				update_post_meta( $person, $key, '20200101' );
				update_post_meta( $person, '_' . $key, 'field_x' );
			}
			update_post_meta( $person, 'rondo_fee_cache_' . self::SEASON, [ 'fee' => 1 ] );
		}
		$this->assertEqualsWithDelta( $before, $this->recalculated(), 0.001 );
	}

	public function test_unrelated_writes_keep_the_stored_results(): void {
		$this->create_club();
		$this->results();
		$version = PersonDerivedCache::version();
		$shifts  = VolunteerObligationCalculator::generation();

		foreach ( self::unrelated_keys() as $key ) {
			update_post_meta( $this->player, $key, 'x' );
			delete_post_meta( $this->player, $key );
		}
		update_post_meta( $this->player, '_nickname', 'field_nickname' );
		update_post_meta( $this->player, 'rondo_fee_cache_' . self::SEASON, [ 'fee' => 1 ] );
		wp_update_post( [ 'ID' => $this->player ] );
		foreach ( [ 'rondo_todo', 'rondo_invoice', 'dienst_type' ] as $type ) {
			$post = self::factory()->post->create( [ 'post_type' => $type ] );
			update_post_meta( $post, 'work_history', '1' );
			wp_delete_post( $post, true );
		}
		$this->assertSame( $version, PersonDerivedCache::version() );
		$this->assertSame( $shifts, VolunteerObligationCalculator::generation() );

		$queries = $this->logged_queries( fn() => ( new VolunteerEligibilityService() )->get_eligibility_view( self::SEASON ) );
		$this->assertSame( [], $queries, 'The stored overview must be used.' );
	}

	public function test_unknown_person_fields_invalidate_by_default(): void {
		$person  = $this->member( 'Lid', [] );
		$version = PersonDerivedCache::version();
		update_post_meta( $person, 'a_field_added_next_year', '1' );
		$this->assertNotSame( $version, PersonDerivedCache::version() );
		$version = PersonDerivedCache::version();
		delete_post_meta_by_key( 'a_field_added_next_year' );
		$this->assertNotSame( $version, PersonDerivedCache::version() );
	}

	public function test_import_without_object_cache_writes_the_generation_once_until_it_is_read(): void {
		global $wpdb;
		$person  = $this->member( 'Lid', [] );
		$version = PersonDerivedCache::version();
		$writes  = count(
			array_filter(
				$this->logged_queries(
					static function () use ( $person ): void {
						for ( $index = 0; $index < 20; $index++ ) {
							update_post_meta( $person, 'leeftijdsgroep', 'Onder ' . $index );
						}
					}
				),
				static fn( string $sql ): bool => str_contains( $sql, 'UPDATE' ) && str_contains( $sql, 'rondo_eligibility_cache_generation' )
			)
		);
		$this->assertSame( 1, $writes );

		// Another request asks for a generation, which this one has not noticed.
		$wpdb->update( $wpdb->options, [ 'option_value' => 'other-request' ], [ 'option_name' => 'rondo_eligibility_cache_generation' ] );
		update_post_meta( $person, 'leeftijdsgroep', 'Senioren' );
		$this->assertSame( '', (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'rondo_eligibility_cache_generation'" ) );
		$this->assertNotSame( $version, PersonDerivedCache::version() );
	}

	/** @dataProvider object_caches */
	public function test_club_without_people( bool $persistent ): void {
		wp_using_ext_object_cache( $persistent );
		$results = $this->results();
		foreach ( [ 'units', 'exemptions', 'progress', 'suspects', 'no_email', 'vog' ] as $name ) {
			$this->assertSame( [], $results[ $name ], $name );
		}
		$this->assertSame( [], $results['view']['units'] );
		$this->assertEquals( $results, $this->results() );
	}

	/** @dataProvider object_caches */
	public function test_change_during_a_calculation_is_never_hidden_by_its_result( bool $persistent ): void {
		$this->create_club();
		wp_using_ext_object_cache( $persistent );
		$late   = 0;
		$change = function ( $value ) use ( &$late ) {
			// The calculation is ready and about to be stored.
			if ( ! $late++ ) {
				update_post_meta( $this->player, 'leeftijdsgroep', 'Onder 12' );
				update_post_meta( $this->child, 'birthdate', '19790101' );
			}
			return $value;
		};
		foreach ( [
			[ static fn() => VolunteerEligibilityService::cache_key( self::SEASON ), static fn() => ( new VolunteerEligibilityService() )->get_eligibility_view( self::SEASON ) ],
			[ static fn() => RelationshipQualityChecker::CACHE_PREFIX . md5( PersonDerivedCache::version() ), static fn() => ( new RelationshipQualityChecker() )->find_suspect_pairs() ],
		] as [ $cache_key, $read ] ) {
			update_post_meta( $this->player, 'leeftijdsgroep', 'Senioren' );
			update_post_meta( $this->child, 'birthdate', '20140101' );
			$late = 0;
			$key  = $cache_key();
			add_filter( 'pre_set_transient_' . $key, $change );
			$outdated = $read();
			remove_filter( 'pre_set_transient_' . $key, $change );
			$this->assertGreaterThan( 0, $late );
			$this->assertNotEquals( $outdated, $read() );
		}

		$result = PersonDerivedCache::remember(
			'race',
			'',
			function () {
				$value = [ get_post_meta( $this->player, 'leeftijdsgroep', true ) ];
				update_post_meta( $this->player, 'leeftijdsgroep', 'Onder 10' );
				return $value;
			}
		);
		$this->assertNotSame( [ 'Onder 10' ], $result );
		$this->assertSame( [ 'Onder 10' ], PersonDerivedCache::remember( 'race', '', fn() => [ get_post_meta( $this->player, 'leeftijdsgroep', true ) ] ) );
	}

	public static function object_caches(): array {
		return [
			'options'                 => [ false ],
			'persistent object cache' => [ true ],
		];
	}

	public function test_a_new_day_starts_with_a_new_calculation(): void {
		$this->create_club();
		// Two zones that are always on different days.
		update_option( 'gmt_offset', '-12' );
		$today = current_time( 'Ymd' );
		update_post_meta( $this->player, 'work_history_0_job_title', 'Trainer' );
		update_post_meta( $this->player, 'work_history_0_end_date', gmdate( 'Ymd', strtotime( $today . ' +1 day' ) ) );
		$before = $this->results();
		update_option( 'gmt_offset', '14' );
		$after = $this->results();
		$this->assertNotEquals( $before['exemptions'], $after['exemptions'] );
		$this->assertEqualsWithDelta( $this->recalculated(), $after, 0.001 );
	}

	/** SQL of a callback. */
	private function logged_queries( callable $callback ): array {
		$queries = [];
		$log     = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $log );
		$callback();
		remove_filter( 'query', $log );
		return $queries;
	}

	public function test_calculations_never_load_complete_person_records(): void {
		$this->create_club();
		$full = function (): array {
			return array_filter(
				$this->logged_queries( fn() => $this->recalculated() ),
				static fn( string $sql ): bool => preg_match( '/FROM \S*postmeta WHERE post_id IN \(([\d,]+)\)/', $sql, $match )
					&& array_filter( explode( ',', $match[1] ), static fn( string $id ): bool => get_post_type( (int) $id ) === 'person' )
			);
		};
		$this->assertSame( [], $full() );

		// Without persistent object cache every unit has its own transient rows.
		wp_using_ext_object_cache( true );
		$one = count( $this->logged_queries( fn() => $this->recalculated() ) );
		for ( $index = 0; $index < 8; $index++ ) {
			$parent = $this->member( 'Ouder ' . $index, [ 'leeftijdsgroep' => 'Senioren' ] );
			$this->member(
				'Kind ' . $index,
				[ 'leeftijdsgroep' => 'Onder 12' ] + self::rows(
					'relationships',
					[
						[
							'related_person'    => $parent,
							'relationship_type' => InverseRelationships::TYPE_PARENT,
						],
					]
				)
			);
		}
		$this->assertLessThanOrEqual( $one, count( $this->logged_queries( fn() => $this->recalculated() ) ) );
	}

	public function test_shared_columns_are_read_once_and_again_after_a_relevant_change(): void {
		$person = $this->member( 'Lid', [ 'leeftijdsgroep' => 'Onder 9' ] );
		$read   = static fn(): string => PersonColumns::with( [ $person ], [ 'leeftijdsgroep' ], static fn(): string => PersonColumns::meta( $person, 'leeftijdsgroep' ) );
		PersonColumns::shared(
			function () use ( $person, $read ): void {
				$this->assertSame( 'Onder 9', $read() );
				$this->assertSame( [], preg_grep( '/postmeta/', $this->logged_queries( $read ) ) );
				update_post_meta( $person, 'leeftijdsgroep', 'Onder 10' );
				$this->assertSame( 'Onder 10', $read(), 'This result would be stored as newer than the change.' );
			}
		);
	}

	/** These read people after the calculations, which no longer leave complete records behind. */
	public function test_results_with_personal_details_do_not_query_per_person(): void {
		$this->create_club();
		$this->bootRestControllers( [ Volunteer::class ] );
		wp_using_ext_object_cache( true );
		$request = new \WP_REST_Request( 'GET', '/rondo/v1/volunteer-eligibility' );
		$request->set_query_params(
			[
				'season'       => self::SEASON,
				'with_persons' => '1',
			]
		);
		$now   = new \DateTimeImmutable( '2026-10-01 12:00:00', wp_timezone() );
		$reads = [
			'households'         => static fn() => rest_do_request( $request ),
			'planner'            => static fn() => new PlannerContext( $now, 0, null, self::SEASON ),
			'weekend recipients' => static fn() => ( new WeekendVolunteerMail() )->recipients( self::SEASON ),
		];
		$count = function () use ( $reads ): array {
			return array_map(
				function ( callable $read ): int {
					$this->recalculated();
					PersonDerivedCache::invalidate();
					wp_cache_flush();
					return count( $this->logged_queries( $read ) );
				},
				$reads
			);
		};
		$one   = $count();
		for ( $index = 0; $index < 8; $index++ ) {
			$this->member(
				'Speler ' . $index,
				[
					'leeftijdsgroep' => 'Senioren',
					'email_1'        => "speler{$index}@example.org",
				]
			);
		}
		$many = $count();
		foreach ( $one as $name => $queries ) {
			$this->assertLessThanOrEqual( $queries + 1, $many[ $name ], $name );
		}
	}

	/** @return array<string, array{0: array<string, mixed>}> */
	public static function stored_values(): array {
		return [
			'nothing stored'         => [ [] ],
			'legacy complete rows'   => [ [ 'work_history' => [ self::role( 5, 'team', 'Speler' ) ] ] ],
			'more rows than counted' => [ [ 'work_history' => 1 ] + self::rows( 'work_history', [ self::role( 5, 'team', 'Speler' ), self::role( 6, 'team', 'Trainer' ) ] ) ],
			'missing rows'           => [ [ 'work_history' => 3 ] ],
			'invalid counts'         => [
				[
					'work_history'  => 'abc',
					'relationships' => '-2',
					'addresses'     => '',
				],
			],
			'count with text'        => [ [ 'work_history' => '2x' ] + self::rows( 'work_history', [ self::role( 5, 'team', 'Speler' ), self::role( 6, 'team', 'Trainer' ) ] ) ],
			'many rows'              => [ self::rows( 'work_history', array_fill( 0, 9, self::role( 5, 'team', 'Speler' ) ) ) ],
			'very many rows'         => [ [ 'work_history' => 300 ] + self::rows( 'relationships', [ [ 'related_person' => 'a:1:{i:0;i:7;}' ] ] ) ],
			'odd scalars'            => [
				[
					'leeftijdsgroep'   => [ 'Onder 9' ],
					'former_member'    => '0',
					'datum-overlijden' => ' ',
				],
			],
		];
	}

	/** @dataProvider stored_values */
	public function test_columns_read_the_same_as_the_ordinary_readers( array $meta ): void {
		$person = $this->member( 'Lid', $meta );
		add_post_meta( $person, 'leeftijdsgroep', 'dubbel' );
		$other    = $this->member( 'Ander', [ 'former_member' => '1' ] );
		$fields   = [ 'work_history', 'relationships', 'addresses', 'leeftijdsgroep', 'former_member', 'datum_overlijden' ];
		$parts    = [
			'work_history'  => array_flip( \Rondo\Core\WorkHistory::POSITION_COLUMNS ),
			'relationships' => array_flip( [ 'related_person', 'relationship_type' ] ),
			'addresses'     => array_flip( [ 'postal_code', 'house_number', 'house_number_addition' ] ),
		];
		$read     = static function ( callable $field, callable $raw ) use ( $person, $other, $fields, $parts ): array {
			$values = [];
			foreach ( [ $person, $other ] as $id ) {
				foreach ( $fields as $name ) {
					$value                  = $field( $id, $name );
					$values[ $id ][ $name ] = isset( $parts[ $name ] ) ? array_map( static fn( array $row ): array => array_intersect_key( $row, $parts[ $name ] ), $value ) : $value;
				}
				foreach ( [ 'leeftijdsgroep', 'former_member', 'datum-overlijden', 'nickname' ] as $key ) {
					$values[ $id ][ $key . ' raw' ] = $raw( $id, $key );
				}
			}
			return $values;
		};
		$columns  = static fn(): array => $read( [ PersonColumns::class, 'field' ], [ PersonColumns::class, 'meta' ] );
		$ordinary = $read( [ \Rondo\Fields\Fields::class, 'get_for_post' ], static fn( int $id, string $key ) => get_post_meta( $id, $key, true ) );

		$this->assertSame( $ordinary, PersonColumns::with( [ $person ], $fields, $columns ) );
		$this->assertSame( $ordinary, $columns() );
		update_post_meta( $other, 'former_member', '0' );
		$this->assertSame( '0', PersonColumns::meta( $other, 'former_member' ), 'Nothing is remembered outside with().' );
	}
}
