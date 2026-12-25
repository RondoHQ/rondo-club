<?php

namespace Tests\Wpunit;

use Rondo\Fees\FeeCache;
use Rondo\Fees\FeeCacheInvalidator;
use Rondo\Fees\FeeServices;
use Rondo\Fees\SeasonKey;
use Rondo\Fields\Fields;
use Rondo\REST\Fees;
use Tests\Support\RondoTestCase;

/** A rebuild of all fees must store exactly what the per-person calculation stores. */
class FeeRebuildTest extends RondoTestCase {

	private \WP_REST_Server $server;
	private string $key;

	protected function set_up(): void {
		parent::set_up();
		FeeServices::reset();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->key    = FeeServices::fee_cache()->get_fee_cache_meta_key();
		$this->server = $this->bootRestControllers( [ Fees::class ] );
		FeeServices::settings()->save_categories_for_season(
			[
				'pupil'    => $this->category( 100, [ 'Onder 10' ], true ),
				'junior'   => $this->category( 180, [ 'Onder 17' ], true ),
				'senior'   => $this->category( 240, [ 'Senioren' ], false ),
				'donateur' => [ 'matching_werkfuncties' => [ 'Donateur' ] ] + $this->category( 57, [ 'Geen' ], false ),
			],
			SeasonKey::current()
		);
	}

	private function category( int $amount, array $age_classes, bool $is_youth ): array {
		return [
			'label'                 => 'Categorie',
			'amount'                => $amount,
			'age_classes'           => $age_classes,
			'is_youth'              => $is_youth,
			'sort_order'            => 10,
			'matching_teams'        => [],
			'matching_werkfuncties' => [],
		];
	}

	private function member( string $age_class, ?string $house_number = null, array $fields = [], string $postal_code = '1234 AB' ): int {
		$fields += [
			'first_name'     => 'Anne',
			'infix'          => "van 't",
			'last_name'      => 'Meer',
			'leeftijdsgroep' => $age_class,
			'spelactiviteit' => 'Veld - Algemeen',
			'lid_sinds'      => '2001-01-01',
		];
		if ( $house_number !== null ) {
			$fields['addresses'] = [
				[
					'house_number' => $house_number,
					'postal_code'  => $postal_code,
				],
				[
					'house_number' => '99',
					'postal_code'  => '9999 ZZ',
				],
			];
		}
		return $this->createPerson( [], $fields );
	}

	/** Every branch of the calculator, including people who share an address without counting for the discount. */
	private function club(): array {
		$year     = substr( SeasonKey::current(), 0, 4 );
		$ids      = [
			$this->member( 'Onder 10', '12' ),
			$this->member( 'Onder 17', '12', [], '1234ab' ),
			$this->member( 'Senioren', '12' ),
			$this->member( 'Onder 10', '12', [ 'lid_sinds' => $year . '-11-01' ] ),
			$this->member( 'Onder 10', '12', [ 'spelactiviteit' => '' ] ),
			$this->member(
				'Onder 10',
				'12',
				[
					'former_member' => true,
					'lid_tot'       => $year . '-09-01',
				]
			),
			$this->member(
				'Onder 10',
				'12',
				[
					'former_member' => true,
					'lid_tot'       => '2005-01-01',
				]
			),
			$this->member( 'Onder 10', '12A' ),
			$this->member( 'Onder 10' ),
			$this->member(
				'',
				null,
				[
					'spelactiviteit' => '',
					'work_history'   => [
						[
							'job_title'  => 'Donateur',
							'is_current' => true,
						],
					],
				]
			),
		];
		$excluded = $this->member( 'Onder 17', '12' );
		update_post_meta( $excluded, '_exclude_from_contributie', '1' );
		return array_merge( $ids, [ $excluded ] );
	}

	/** Stored fees by person, without the time of calculation. */
	private function stored( array $ids ): array {
		$fees = [];
		foreach ( $ids as $id ) {
			$rows = get_post_meta( $id, $this->key, false );
			$this->assertLessThanOrEqual( 1, count( $rows ) );
			if ( $rows ) {
				unset( $rows[0]['calculated_at'] );
				$fees[ $id ] = $rows[0];
			}
		}
		return $fees;
	}

	private function fee_list(): array {
		$response = $this->server->dispatch( new \WP_REST_Request( 'GET', '/rondo/v1/fees' ) );
		$this->assertSame( 200, $response->get_status() );
		$members = [];
		foreach ( $response->get_data()['members'] as $member ) {
			unset( $member['calculated_at'], $member['from_cache'] );
			$members[ $member['id'] ] = $member;
		}
		return $members;
	}

	/** Fill the cache through the single-person path and return what it stored. */
	private function calculate_one_by_one( array $ids ): array {
		foreach ( $ids as $id ) {
			if ( ! Fields::get_for_post( $id, 'former_member' ) || FeeServices::person_context()->is_former_member_in_season( $id ) ) {
				FeeServices::fee_cache()->get_fee_for_person_cached( $id );
			}
		}
		return $this->stored( $ids );
	}

	public function test_rebuild_stores_the_same_fees_as_the_single_person_calculation(): void {
		$ids      = $this->club();
		$expected = $this->calculate_one_by_one( $ids );
		$list     = $this->fee_list();
		$this->assertCount( 8, $expected );
		$this->assertSame( [ 2, 1, 3 ], array_column( [ $expected[ $ids[0] ], $expected[ $ids[1] ], $expected[ $ids[3] ] ], 'family_position' ) );
		$this->assertSame( "Anne van 't Meer", $expected[ $ids[0] ]['family_members'][0]['name'] );

		$this->assertSame( 8, FeeServices::fee_cache()->clear_all_fee_caches( SeasonKey::current() ) );
		$this->assertSame( [], $this->stored( $ids ) );
		$this->assertEquals( $list, $this->fee_list() );
		$this->assertSame( $expected, $this->stored( $ids ) );
	}

	public function test_recalculation_stores_the_same_positions_and_fees(): void {
		$ids = $this->club();
		FeeServices::family_grouping()->recalculate_family_positions_for_person( $ids[0] );
		FeeServices::family_grouping()->recalculate_family_positions_for_person( $ids[7] );
		$expected  = $this->calculate_one_by_one( $ids );
		$positions = array_map( static fn( $id ) => get_post_meta( $id, '_family_discount_position', true ) . '/' . get_post_meta( $id, '_family_discount_rate', true ), $ids );
		$this->assertSame( [ '2/0.25', '1/0', '/0', '3/0.5', '/0', '/0', '/0', '1/0' ], array_slice( $positions, 0, 8 ) );

		$request = new \WP_REST_Request( 'POST', '/rondo/v1/fees/recalculate' );
		$this->assertSame( 8, $this->server->dispatch( $request )->get_data()['cleared_count'] );
		$this->assertSame( $expected, $this->stored( $ids ) );
		foreach ( $ids as $index => $id ) {
			$this->assertSame( [ $positions[ $index ] === '/' ? '0' : explode( '/', $positions[ $index ] )[1] ], get_post_meta( $id, '_family_discount_rate', false ) );
			$this->assertSame( [ explode( '/', $positions[ $index ] )[0] ], get_post_meta( $id, '_family_discount_position', false ) );
		}
	}

	public function test_rebuild_does_not_query_per_person(): void {
		global $wpdb;
		$count = function () use ( $wpdb ): int {
			FeeServices::fee_cache()->clear_all_fee_caches( SeasonKey::current() );
			wp_cache_flush();
			$before = $wpdb->num_queries;
			$this->fee_list();
			return $wpdb->num_queries - $before;
		};
		$this->club();
		$small = $count();
		for ( $i = 0; $i < 4; ++$i ) {
			$this->club();
		}
		$this->assertCount( 40, $this->fee_list() );
		$this->assertSame( $small, $count() );
		$this->assertLessThan( 60, $small );
	}

	public function test_rebuild_replaces_outdated_versions_and_keeps_valid_fees(): void {
		[ $valid, $outdated, $removed ] = [ $this->member( 'Senioren' ), $this->member( 'Senioren' ), $this->member( 'Senioren' ) ];
		$this->calculate_one_by_one( [ $valid, $outdated, $removed ] );
		foreach ( [
			$valid    => [ 'final_fee' => 1.0 ],
			$outdated => [
				'final_fee'     => 1.0,
				'cache_version' => 1,
			],
			$removed  => [ 'cache_version' => 1 ],
		] as $id => $change ) {
			update_post_meta( $id, $this->key, array_merge( get_post_meta( $id, $this->key, true ), $change ) );
		}
		update_post_meta( $removed, '_exclude_from_contributie', '1' );

		$fees = FeeServices::fee_cache()->get_fees_for_people( [ $valid, $outdated, $removed ] );
		$this->assertSame( [ $valid, $outdated ], array_keys( $fees ) );
		$this->assertSame( [ 1.0, true ], [ $fees[ $valid ]['final_fee'], $fees[ $valid ]['from_cache'] ] );
		$this->assertSame( [ 240.0, false ], [ $fees[ $outdated ]['final_fee'], $fees[ $outdated ]['from_cache'] ] );
		$this->assertArrayNotHasKey( $removed, $this->stored( [ $removed ] ) );
	}

	public function test_later_changes_are_calculated_from_current_data(): void {
		new FeeCacheInvalidator();
		$ids = $this->club();
		$this->fee_list();

		Fields::update_for_post( $ids[2], 'leeftijdsgroep', 'Onder 17' );
		Fields::update_for_post( $ids[1], 'addresses', [] );
		$stored = $this->stored( $ids );
		foreach ( [ 0, 1, 2, 3 ] as $cleared ) {
			$this->assertArrayNotHasKey( $ids[ $cleared ], $stored );
		}

		$fees = $this->fee_list();
		$this->assertSame( [ 180.0, 180.0, 75.0 ], [ $fees[ $ids[1] ]['final_fee'], $fees[ $ids[2] ]['final_fee'], $fees[ $ids[0] ]['final_fee'] ] );
		$this->assertSame( $this->stored( $ids ), $this->calculate_one_by_one( $ids ) );
	}

	public function test_an_interrupted_rebuild_stores_nothing_wrong_and_leaves_no_batch_behind(): void {
		$ids   = [ $this->member( 'Onder 10', '12' ), $this->member( 'Onder 17', '12' ) ];
		$calls = 0;
		$cache = new FeeCache(
			static function ( int $id, ?string $date, ?string $season ) use ( &$calls ): ?array {
				if ( ++$calls === 2 ) {
					throw new \RuntimeException( 'interrupted' );
				}
				return FeeServices::fee_calculator()->calculate_full_fee( $id, $date, $season );
			}
		);
		try {
			$cache->get_fees_for_people( $ids );
			$this->fail( 'The rebuild was not interrupted.' );
		} catch ( \RuntimeException $error ) {
			$this->assertSame( [], $this->stored( $ids ) );
		}

		Fields::update_for_post( $ids[1], 'addresses', [] );
		$this->assertSame( 1, FeeServices::fee_cache()->get_fee_for_person_cached( $ids[0] )['family_size'] );
	}

	public function test_metadata_filters_and_long_histories_use_the_regular_reader(): void {
		$ids      = $this->club();
		$expected = $this->calculate_one_by_one( $ids );
		update_post_meta( $ids[2], 'work_history', 201 );
		FeeServices::fee_cache()->clear_all_fee_caches( SeasonKey::current() );
		FeeServices::fee_cache()->get_fees_for_people( $ids );
		$this->assertSame( $expected, $this->stored( $ids ) );

		$filter = static fn( $value, $id, $key ) => $id === $ids[2] && $key === 'leeftijdsgroep' ? 'Onder 10' : $value;
		add_filter( 'get_post_metadata', $filter, 10, 3 );
		FeeServices::fee_cache()->clear_all_fee_caches( SeasonKey::current() );
		$fees = FeeServices::fee_cache()->get_fees_for_people( $ids );
		remove_filter( 'get_post_metadata', $filter, 10 );
		$this->assertSame( 'pupil', $fees[ $ids[2] ]['category'] );
		$this->assertSame( 4, $fees[ $ids[0] ]['family_size'] );
	}

	public function test_the_recalculation_job_covers_everyone_without_a_current_user(): void {
		$invalidator = new FeeCacheInvalidator();
		$ids         = $this->club();
		$invalidator->recalculate_all_fees_background( SeasonKey::current() );
		$expected = $this->stored( $ids );
		$this->assertCount( 8, $expected );

		update_post_meta( $ids[2], $this->key, [ 'final_fee' => 1.0 ] + get_post_meta( $ids[2], $this->key, true ) );
		wp_set_current_user( 0 );
		do_action( 'rondo_recalculate_all_fees', SeasonKey::current() );
		$this->assertSame( $expected, $this->stored( $ids ) );
	}

	public function test_a_scoped_viewer_stores_fees_based_on_the_whole_household(): void {
		$ids      = $this->club();
		$expected = $this->calculate_one_by_one( $ids );
		FeeServices::fee_cache()->clear_all_fee_caches( SeasonKey::current() );

		// VOG rights without Fair Play limit the list to volunteers, also with finance rights.
		$scope = [ $ids[0], $ids[3], $ids[5], $ids[7], $ids[8] ];
		foreach ( $scope as $id ) {
			update_post_meta( $id, 'huidig-vrijwilliger', '1' );
		}
		$user = self::factory()->user->create_and_get( [ 'role' => 'rondo_user' ] );
		$user->add_cap( 'vog' );
		$user->add_cap( 'financieel_read' );
		wp_set_current_user( $user->ID );
		$visible = array_keys( $this->fee_list() );

		sort( $visible );
		$stored = $this->stored( $ids );
		$this->assertSame( $scope, $visible );
		$this->assertSame( $visible, array_keys( $stored ) );
		// The hidden Onder 17 sibling still takes the first position.
		$this->assertSame( 2, $stored[ $ids[0] ]['family_position'] );
		$this->assertSame( array_intersect_key( $expected, $stored ), $stored );
	}

	public function test_failed_batch_insert_does_not_leave_a_cached_fee_or_a_held_lock(): void {
		$id = $this->createPerson();
		update_post_meta( $id, $this->key, 'old' );
		get_post_meta( $id, $this->key, true );
		$block = static function ( $query ) {
			global $wpdb;
			return str_starts_with( $query, "INSERT INTO {$wpdb->postmeta} " ) ? '' : $query;
		};
		add_filter( 'query', $block );
		try {
			FeeCache::with_rebuild_lock(
				fn() => \Rondo\Fields\NativeFieldStorage::replace_derived_post_meta( $this->key, [ $id ], [ $id => 'new' ] )
			);
			$this->fail( 'A failed insert must stop the rebuild.' );
		} catch ( \RuntimeException $error ) {
			$this->assertSame( 'Could not store derived fee data.', $error->getMessage() );
		} finally {
			remove_filter( 'query', $block );
		}
		$this->assertFalse( metadata_exists( 'post', $id, $this->key ) );
		$this->assertTrue( FeeCache::with_rebuild_lock( static fn() => true ) );
	}

	/** Save settings the way the settings page does. */
	private function save_settings( array $settings, string $season ): void {
		$request = new \WP_REST_Request( 'POST', '/rondo/v1/membership-fees/settings' );
		$request->set_body_params( $settings + [ 'season' => $season ] );
		$this->assertSame( 200, $this->server->dispatch( $request )->get_status() );
	}

	private function fee( int $id, string $season ): float {
		FeeServices::reset();
		return (float) FeeServices::fee_cache()->get_fee_for_person_cached( $id, $season )['final_fee'];
	}

	public function test_saving_settings_replaces_stored_fees(): void {
		$season = SeasonKey::current();
		$eldest = $this->member( 'Onder 17', '12' );
		$second = $this->member( 'Onder 10', '12' );
		( new FeeCacheInvalidator() )->recalculate_all_fees_background( $season );
		$this->assertSame( [ 180.0, 75.0 ], [ $this->fee( $eldest, $season ), $this->fee( $second, $season ) ] );

		$categories                     = FeeServices::settings()->get_categories_for_season( $season );
		$categories['pupil']['amount']  = 120;
		$categories['junior']['amount'] = 200;
		$this->save_settings( [ 'categories' => $categories ], $season );
		$this->assertSame( [ 200.0, 90.0 ], [ $this->fee( $eldest, $season ), $this->fee( $second, $season ) ] );

		$discount = [
			'second_child_percent' => 50,
			'third_child_percent'  => 50,
		];
		$this->save_settings( [ 'family_discount' => $discount ], $season );
		$this->assertSame( 60.0, $this->fee( $second, $season ) );
		$this->assertNotFalse( wp_next_scheduled( 'rondo_recalculate_all_fees', [ $season ] ) );

		do_action( 'rondo_recalculate_all_fees', $season );
		$this->assertSame( [ 200.0, 60.0 ], [ $this->fee( $eldest, $season ), $this->fee( $second, $season ) ] );
	}

	public function test_saving_unchanged_settings_keeps_stored_fees(): void {
		$season = SeasonKey::current();
		$id     = $this->member( 'Onder 10', '12' );
		$this->fee( $id, $season );
		$stored = get_post_meta( $id, $this->key, true );
		$this->save_settings( [ 'categories' => FeeServices::settings()->get_categories_for_season( $season ) ], $season );
		$this->assertNotEmpty( $stored );
		$this->assertSame( $stored, get_post_meta( $id, $this->key, true ) );
		$this->assertFalse( wp_next_scheduled( 'rondo_recalculate_all_fees', [ $season ] ) );
	}

	public function test_settings_of_next_season_do_not_change_current_fees(): void {
		$season = SeasonKey::current();
		$next   = SeasonKey::next();
		$this->member( 'Onder 17', '12' );
		$second = $this->member( 'Onder 10', '12' );
		( new FeeCacheInvalidator() )->recalculate_all_fees_background( $season );
		FeeServices::settings()->save_categories_for_season( FeeServices::settings()->get_categories_for_season( $season ), $next );
		$this->assertSame( 75.0, $this->fee( $second, $next ) );

		$discount = [
			'second_child_percent' => 40,
			'third_child_percent'  => 50,
		];
		$this->save_settings( [ 'family_discount' => $discount ], $next );
		do_action( 'rondo_recalculate_all_fees', $next );
		$this->assertSame( 60.0, $this->fee( $second, $next ) );

		// The current fee is also right when it has to be calculated again.
		$this->assertSame( 75.0, $this->fee( $second, $season ) );
		FeeServices::fee_cache()->clear_fee_cache( $second, $season );
		$this->assertSame( 75.0, $this->fee( $second, $season ) );
	}
}
