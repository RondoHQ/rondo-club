<?php

namespace Tests\Wpunit;

use Rondo\REST\Volunteer;
use Rondo\Volunteer\VolunteerEligibilityService;
use Rondo\Volunteer\VolunteerObligationCalculator;
use Tests\Support\RondoTestCase;

/**
 * Query-scaling coverage for ID-only queries followed by post-meta reads.
 */
class MetadataPrimingPerformanceTest extends RondoTestCase {

	private function create_shift( array $assigned_person_ids ): int {
		$shift_id = self::factory()->post->create(
			[
				'post_type'   => 'dienst_shift',
				'post_status' => 'publish',
				'post_title'  => 'Metadata priming test',
			]
		);

		update_post_meta( $shift_id, 'start_datetime', '2026-09-01 10:00:00' );
		update_post_meta( $shift_id, 'status', 'voltooid' );
		update_post_meta( $shift_id, 'capacity', 2 );
		update_post_meta( $shift_id, 'assigned_persons', $assigned_person_ids );

		return $shift_id;
	}

	/**
	 * One registered 'default' makes core scan every registered key on each read of an empty value.
	 */
	public function test_no_post_meta_registration_enables_the_core_default_scan(): void {
		( new \Rondo\Core\PostTypes() )->register_post_types();

		$this->assertFalse( has_filter( 'default_post_metadata', 'filter_default_metadata' ) );
	}

	private function count_cold_queries( callable $callback ): int {
		global $wpdb;

		wp_cache_flush();
		$before = (int) $wpdb->num_queries;
		$callback();

		return (int) $wpdb->num_queries - $before;
	}

	private function invoke_private( object $object, string $method, array $arguments = [] ) {
		$reflection = new \ReflectionMethod( $object, $method );
		$reflection->setAccessible( true );

		return $reflection->invokeArgs( $object, $arguments );
	}

	private function assert_query_count_is_constant( int $single, int $many, string $context ): void {
		$this->assertGreaterThan( 0, $single );
		$this->assertLessThanOrEqual(
			$single + 1,
			$many,
			sprintf( '%s should bulk-prime caches instead of adding queries per record.', $context )
		);
	}

	public function test_shift_capacity_query_count_does_not_scale_with_shift_count(): void {
		$person_id = $this->createPerson( [ 'post_title' => 'Vrijwilliger' ] );
		$this->create_shift( [ $person_id ] );
		$volunteer = new Volunteer();

		$single = $this->count_cold_queries(
			fn() => $this->invoke_private( $volunteer, 'get_shift_capacity_stats', [ '2026-2027' ] )
		);

		for ( $index = 0; $index < 7; ++$index ) {
			$this->create_shift( [ $person_id ] );
		}

		$many = $this->count_cold_queries(
			fn() => $this->invoke_private( $volunteer, 'get_shift_capacity_stats', [ '2026-2027' ] )
		);

		$this->assert_query_count_is_constant( $single, $many, 'Shift capacity' );
	}

	public function test_no_email_query_count_does_not_scale_with_person_count(): void {
		$this->createPerson( [ 'post_title' => 'Geen e-mail 1' ] );
		$volunteer = new Volunteer();

		$single = $this->count_cold_queries(
			fn() => $this->invoke_private( $volunteer, 'get_no_email_person_ids' )
		);

		for ( $index = 2; $index <= 8; ++$index ) {
			$this->createPerson( [ 'post_title' => 'Geen e-mail ' . $index ] );
		}

		$many = $this->count_cold_queries(
			fn() => $this->invoke_private( $volunteer, 'get_no_email_person_ids' )
		);

		$this->assert_query_count_is_constant( $single, $many, 'No-email diagnostics' );
	}

	public function test_eligibility_query_count_does_not_scale_with_person_count(): void {
		$this->createPerson( [ 'post_title' => 'Speler 1' ], [ 'leeftijdsgroep' => 'Senioren' ] );
		$service = new VolunteerEligibilityService();

		$single = $this->count_cold_queries(
			fn() => $this->invoke_private( $service, 'compute_eligibility_view', [ '2026-2027' ] )
		);

		for ( $index = 2; $index <= 8; ++$index ) {
			$this->createPerson( [ 'post_title' => 'Speler ' . $index ], [ 'leeftijdsgroep' => 'Senioren' ] );
		}

		$many = $this->count_cold_queries(
			fn() => $this->invoke_private( $service, 'compute_eligibility_view', [ '2026-2027' ] )
		);

		$this->assert_query_count_is_constant( $single, $many, 'Volunteer eligibility' );
	}

	public function test_eligibility_result_is_stable_across_meta_batches(): void {
		for ( $index = 1; $index <= 4; ++$index ) {
			$this->createPerson( [ 'post_title' => 'Batch speler ' . $index ], [ 'leeftijdsgroep' => 'Senioren' ] );
		}
		$service = new VolunteerEligibilityService();
		$default = $this->invoke_private( $service, 'compute_eligibility_view', [ '2026-2027' ] );
		$filter  = static fn(): int => 1;

		add_filter( 'rondo_eligibility_person_meta_batch_size', $filter );
		try {
			$batched = $this->invoke_private( $service, 'compute_eligibility_view', [ '2026-2027' ] );
		} finally {
			remove_filter( 'rondo_eligibility_person_meta_batch_size', $filter );
		}

		$this->assertSame( $default, $batched );
	}

	public function test_obligation_tally_query_count_does_not_scale_with_shift_count(): void {
		$person_id = $this->createPerson( [ 'post_title' => 'Speler' ] );
		$this->create_shift( [ $person_id ] );
		$calculator = new VolunteerObligationCalculator();

		$single = $this->count_cold_queries(
			fn() => $this->invoke_private( $calculator, 'tally_per_person', [ [ $person_id ], '2026-2027' ] )
		);

		for ( $index = 0; $index < 7; ++$index ) {
			$this->create_shift( [ $person_id ] );
		}

		$many = $this->count_cold_queries(
			fn() => $this->invoke_private( $calculator, 'tally_per_person', [ [ $person_id ], '2026-2027' ] )
		);

		$this->assert_query_count_is_constant( $single, $many, 'Obligation tally' );
	}

	public function test_decorating_cold_units_runs_one_shared_shift_query(): void {
		$units = [];
		for ( $index = 1; $index <= 8; ++$index ) {
			$person_id = $this->createPerson( [ 'post_title' => 'Speler ' . $index ] );
			$this->create_shift( [ $person_id ] );
			$units[] = [
				'unit_id'        => 'speler_' . $person_id,
				'kind'           => VolunteerEligibilityService::UNIT_KIND_SPELER,
				'person_ids'     => [ $person_id ],
				'required_count' => 2,
			];
		}

		VolunteerObligationCalculator::invalidate_cache();
		$shift_queries = 0;
		$counter       = static function ( \WP_Query $query ) use ( &$shift_queries ): void {
			if ( $query->get( 'post_type' ) === 'dienst_shift' ) {
				++$shift_queries;
			}
		};
		add_action( 'pre_get_posts', $counter );

		try {
			$calculator = new VolunteerObligationCalculator();
			$calculator->decorate_units( $units, '2026-2027' );
			$cold_shift_queries = $shift_queries;
			$calculator->decorate_units( $units, '2026-2027' );
		} finally {
			remove_action( 'pre_get_posts', $counter );
		}

		$this->assertSame( 1, $cold_shift_queries );
		$this->assertSame( $cold_shift_queries, $shift_queries, 'Warm unit caches should not scan shifts again.' );
	}

	public function test_unit_progress_is_cached_as_one_set(): void {
		$units = [];
		for ( $index = 1; $index <= 8; ++$index ) {
			$person_id = $this->createPerson( [ 'post_title' => 'Speler ' . $index ] );
			for ( $shift = 0; $shift < $index; ++$shift ) {
				$this->create_shift( [ $person_id ] );
			}
			$units[] = [
				'unit_id'        => 'speler_' . $person_id,
				'kind'           => VolunteerEligibilityService::UNIT_KIND_SPELER,
				'person_ids'     => [ $person_id ],
				'required_count' => 2,
			];
		}

		$calculator = new VolunteerObligationCalculator();
		$individual = array_map( fn( array $unit ): array => $calculator->progress_for_unit( $unit, '2026-2027' ), $units );

		$reads  = 0;
		$writes = 0;
		// The read filter carries the transient name in its own name, so watch every hook.
		$watch = static function ( string $hook, $name = null ) use ( &$reads, &$writes ): void {
			$reads  += (int) str_starts_with( $hook, 'pre_transient_rondo_vobligation_' );
			$writes += (int) ( $hook === 'set_transient' && str_starts_with( (string) $name, 'rondo_vobligation_' ) );
		};
		add_action( 'all', $watch, 10, 2 );

		try {
			$cold = $calculator->decorate_units( $units, '2026-2027' );
			$this->assertSame( [ 1, 1 ], [ $reads, $writes ], 'A cold set should read and write one transient.' );

			$warm = $calculator->decorate_units( $units, '2026-2027' );
			$this->assertSame( [ 2, 1 ], [ $reads, $writes ], 'A warm set should read one transient and write none.' );
		} finally {
			remove_action( 'all', $watch, 10 );
		}

		$this->assertSame( $cold, $warm );
		foreach ( $individual as $index => $progress ) {
			$this->assertSame( $progress, array_intersect_key( $cold[ $index ], $progress ) );
		}
	}

	/** Compare the cold query count for one record with the count for eight. */
	private function assert_does_not_scale( callable $add_record, callable $callback, string $context ): void {
		$add_record( 1 );
		$single = $this->count_cold_queries( $callback );
		for ( $index = 2; $index <= 8; ++$index ) {
			$add_record( $index );
		}
		$this->assert_query_count_is_constant( $single, $this->count_cold_queries( $callback ), $context );
	}

	public function test_exemption_query_count_does_not_scale_with_unit_count(): void {
		$units = [];
		$this->assert_does_not_scale(
			function ( int $index ) use ( &$units ): void {
				$person_id = $this->createPerson( [ 'post_title' => 'Plichtig ' . $index ] );
				$units[]   = [
					'kind'               => 'persoon',
					'person_ids'         => [ $person_id ],
					'trigger_person_ids' => [ $person_id ],
					'required_count'     => 2,
				];
			},
			function () use ( &$units ): void {
				$this->assertCount( count( $units ), \Rondo\Volunteer\VolunteerExemptionResolver::partition_units( $units, '2026-2027' )['active'] );
			},
			'Exemption partitioning'
		);
	}

	public function test_expanded_eligibility_reads_people_in_one_batch_when_the_units_are_cached(): void {
		$ids = [];
		for ( $index = 1; $index <= 8; ++$index ) {
			$ids[] = $this->createPerson(
				[ 'post_title' => 'Speler ' . $index ],
				[
					'leeftijdsgroep' => 'Senioren',
					'first_name'     => 'Speler',
					'last_name'      => (string) $index,
				]
			);
		}
		$request = new \WP_REST_Request( 'GET', '/rondo/v1/volunteer-eligibility' );
		$request->set_param( 'season', '2026-2027' );
		$request->set_param( 'with_persons', '1' );
		$volunteer = new Volunteer();
		$run       = static fn(): array => $volunteer->get_eligibility( $request )->get_data();
		$run();
		$expected  = $run();

		// Keep the derived caches, but forget the people: a new request that finds the units ready-made.
		foreach ( $ids as $id ) {
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
		}
		$person_queries = [];
		$log            = static function ( string $query ) use ( &$person_queries, $ids ): string {
			if ( preg_match( '/FROM \S+(posts|postmeta) WHERE (ID|post_id) (=|IN)/i', $query ) && preg_match( '/\b(' . implode( '|', $ids ) . ')\b/', $query ) ) {
				$person_queries[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $log );
		try {
			$actual = $run();
		} finally {
			remove_filter( 'query', $log );
		}

		$this->assertSame( $expected, $actual );
		$people = array_merge( [], ...array_column( $actual['units'], 'persons' ) );
		$this->assertEqualsCanonicalizing( $ids, array_column( $people, 'id' ) );
		$this->assertLessThanOrEqual( 2, count( $person_queries ), 'At most two person queries: ' . implode( "\n", $person_queries ) );
	}

	public function test_admission_stats_query_count_does_not_scale_with_admission_count(): void {
		$expected = 0;
		$this->assert_does_not_scale(
			function () use ( &$expected ): void {
				$id = self::factory()->post->create(
					[
						'post_type'   => 'rondo_admission',
						'post_status' => 'publish',
					]
				);
				update_post_meta( $id, 'event_id', 77 );
				update_post_meta( $id, 'pass_type', 'guest' );
				++$expected;
			},
			function () use ( &$expected ): void {
				$this->assertSame( $expected, ( new \Rondo\Access\AdmissionService() )->get_stats( 77 )['counts']['guest'] );
			},
			'Admission statistics'
		);
	}

	public function test_clothing_assignment_query_count_does_not_scale_with_person_count(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$expected = [];
		$this->assert_does_not_scale(
			function ( int $index ) use ( &$expected ): void {
				$person_id = $this->createPerson( [ 'post_title' => 'Drager ' . $index ], [ 'first_name' => 'Drager' . $index ] );
				$item_id   = self::factory()->post->create(
					[
						'post_type'  => 'rondo_clothing_item',
						'post_title' => 'Shirt ' . $index,
					]
				);
				$id        = self::factory()->post->create( [ 'post_type' => 'rondo_clothing_txn' ] );
				update_post_meta( $id, '_clothing_person_id', $person_id );
				update_post_meta( $id, '_clothing_item_id', $item_id );
				$expected[ $id ] = [ $person_id, 'Drager ' . $index, 'Drager' . $index, $item_id, 'Shirt ' . $index ];
			},
			function () use ( &$expected ): void {
				$actual = [];
				foreach ( ( new \Rondo\REST\Clothing() )->get_assignments( new \WP_REST_Request() )->get_data() as $row ) {
					$actual[ $row['id'] ] = [ $row['person_id'], $row['person_name'], $row['first_name'], $row['item_id'], $row['item_name'] ];
				}
				ksort( $actual );
				$this->assertSame( $expected, $actual );
			},
			'Clothing assignments'
		);
	}

	public function test_invoice_statistics_query_count_does_not_scale_with_invoice_count(): void {
		$this->assert_does_not_scale(
			function (): void {
				$id = self::factory()->post->create(
					[
						'post_type'   => 'rondo_invoice',
						'post_status' => 'rondo_sent',
					]
				);
				update_post_meta( $id, 'total_amount', 100 );
				update_post_meta( $id, 'invoice_type', 'membership' );
			},
			static fn() => ( new \Rondo\Finance\InvoiceStatistics() )->calculate(),
			'Invoice statistics'
		);
	}

	public function test_tournament_staff_query_count_does_not_scale_with_player_count(): void {
		$team_id = self::factory()->post->create(
			[
				'post_type'   => 'team',
				'post_status' => 'publish',
				'post_title'  => 'JO13-1',
			]
		);
		$add     = function ( string $name, string $role ) use ( $team_id ): int {
			$person_id = $this->createPerson( [ 'post_title' => $name ] );
			\Rondo\Fields\Fields::update_for_post(
				$person_id,
				'work_history',
				[
					[
						'team_id'     => $team_id,
						'entity_type' => 'team',
						'job_title'   => $role,
						'start_date'  => '2020-01-01',
						'is_current'  => true,
					],
				]
			);
			return $person_id;
		};
		$coach   = $add( 'Coach', 'Trainer' );
		$this->assert_does_not_scale(
			static fn( int $index ) => $add( 'Speler ' . $index, 'Teamspeler' ),
			function () use ( $team_id, $coach ): void {
				$teams = array_column( ( new \Rondo\Tournaments\TournamentService() )->assignment_options(), null, 'id' );
				$this->assertSame( [ $coach ], array_column( $teams[ $team_id ]['assignees'], 'person_id' ) );
			},
			'Tournament staff'
		);
	}
}
