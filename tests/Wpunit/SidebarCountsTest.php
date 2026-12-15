<?php

namespace Tests\Wpunit;

use Rondo\Fees\FeeServices;
use Rondo\Fields\Fields;
use Rondo\REST\Fees;
use Rondo\REST\Invoices;
use Tests\Support\RondoTestCase;
use WP_REST_Request;

class SidebarCountsTest extends RondoTestCase {
	private \WP_REST_Server $server;

	protected function set_up(): void {
		parent::set_up();
		$this->server = $this->bootRestControllers( [ Fees::class, Invoices::class ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	private function get( string $path, array $params = [] ): \WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/rondo/v1/' . $path );
		$request->set_query_params( $params );
		return $this->server->dispatch( $request );
	}

	public function test_contribution_views_preserve_zero_fees_and_linked_amounts(): void {
		$params = [ 'view' => 'contribution' ];
		$id     = $this->createPerson();
		FeeServices::fee_cache()->save_fee_cache(
			$id,
			[
				'category'  => 'senioren',
				'base_fee'  => 100,
				'final_fee' => 0,
			]
			);
		$year = substr( \Rondo\Fees\SeasonKey::current(), 0, 4 );
		$key  = "_nikki_{$year}_saldo";
		update_post_meta( $id, $key, '0' );
		$fee = $this->get( 'fees', $params )->get_data()['members'][0];
		$this->assertEquals( 0, $fee['final_fee'] );
		$this->assertSame( 0.0, $fee['nikki_saldo'] );
		$this->assertNull( $fee['nikki_total'] );
		$this->assertArrayNotHasKey( 'invoice_id', $fee );
		update_post_meta( $id, $key, '12.50' );
		$this->assertSame( 12.5, $this->get( 'fees', $params )->get_data()['members'][0]['nikki_saldo'] );
		foreach ( [ 'membership', 'discipline' ] as $type ) {
			$invoice = self::factory()->post->create(
				[
					'post_type'   => 'rondo_invoice',
					'post_status' => 'rondo_draft',
				]
				);
			Fields::update_for_post( $invoice, 'person', $id );
			Fields::update_for_post( $invoice, 'invoice_type', $type );
			Fields::update_for_post( $invoice, 'total_amount', 12.5 );
		}
		$rows = $this->get( 'invoices', $params )->get_data();
		$this->assertCount( 2, $rows );
		foreach ( $rows as $row ) {
			$this->assertSame( $id, $row['person']['id'] );
			$this->assertSame( 12.5, $row['total_amount'] );
			$this->assertArrayNotHasKey( 'customer_email', $row );
		}
		wp_set_current_user( $this->createRondoUser() );
		foreach ( [ 'fees', 'invoices' ] as $path ) {
			$this->assertSame( 403, $this->get( $path, $params )->get_status() );
		}
	}

	public function test_table_filters_on_stored_status_and_dashboard_returns_only_totals(): void {
		$id = $this->createPerson();
		foreach ( [ 'draft', 'sent', 'overdue', 'cancelled', 'paid' ] as $status ) {
			$invoice = self::factory()->post->create(
				[
					'post_type'   => 'rondo_invoice',
					'post_status' => 'rondo_' . $status,
				]
				);
			Fields::update_for_post( $invoice, 'person', $id );
			Fields::update_for_post( $invoice, 'status', $status );
			Fields::update_for_post( $invoice, 'total_amount', 12.5 );
		}
		$params = [ 'view' => 'table' ];
		$this->assertCount( 5, $this->get( 'invoices', $params )->get_data() );
		$this->assertCount( 1, $this->get( 'invoices', $params + [ 'table_status' => 'paid' ] )->get_data() );
		$rows = $this->get( 'invoices', $params + [ 'table_status' => 'unpaid' ] )->get_data();
		$this->assertEqualsCanonicalizing( [ 'draft', 'sent', 'overdue' ], array_column( $rows, 'status' ) );
		$this->assertSame( $id, $rows[0]['person']['id'] );
		$this->assertArrayNotHasKey( 'payment_link', $rows[0] );
		$this->assertArrayNotHasKey( 'customer_email', $rows[0] );
		$this->assertSame(
			[
				'byStatus'       => [
					'draft'   => 1,
					'sent'    => 1,
					'overdue' => 1,
				],
				'amountByStatus' => [
					'sent'    => 12.5,
					'overdue' => 12.5,
				],
			],
			$this->get( 'invoices', [ 'view' => 'dashboard' ] )->get_data()
		);
	}

	public function test_dashboard_fee_amounts_and_current_season_invoice_presence(): void {
		$season = \Rondo\Fees\SeasonKey::current();
		$year   = substr( $season, 0, 4 );
		$fee    = [
			'category'  => 'senioren',
			'base_fee'  => 100,
			'final_fee' => 100,
		];
		$nikki  = $this->createPerson();
		$member = $this->createPerson();
		FeeServices::fee_cache()->save_fee_cache( $nikki, $fee );
		FeeServices::fee_cache()->save_fee_cache( $member, $fee );
		update_post_meta( $nikki, "_nikki_{$year}_total", 100 );
		update_post_meta( $nikki, "_nikki_{$year}_saldo", 42 );
		$params = [ 'view' => 'dashboard' ];
		$data   = $this->get( 'fees', $params )->get_data();
		$this->assertArrayNotHasKey( 'members', $data );
		$this->assertSame( 1, $data['uninvoiced'] );
		$this->assertEquals( 58, $data['received'] );
		$this->assertEquals( 42, $data['outstanding'] );
		$invoice = self::factory()->post->create(
			[
				'post_type'   => 'rondo_invoice',
				'post_status' => 'rondo_draft',
			]
			);
		Fields::update_for_post( $invoice, 'person', $member );
		Fields::update_for_post( $invoice, 'invoice_type', 'membership' );
		update_post_meta( $invoice, '_invoice_season', $season );
		$this->assertSame( 0, $this->get( 'fees', $params )->get_data()['uninvoiced'] );
		wp_set_current_user( $this->createRondoUser() );
		$this->assertSame( 403, $this->get( 'fees', $params )->get_status() );
		$this->assertSame( 403, $this->get( 'invoices', $params )->get_status() );
		$this->assertSame( 403, $this->get( 'invoices', [ 'view' => 'table' ] )->get_status() );
	}

	public function test_dashboard_and_season_summary_share_discounts_and_positive_fee_counts(): void {
		$cache = FeeServices::fee_cache();
		foreach ( [ 0, 40 ] as $final ) {
			$id = $this->createPerson();
			$cache->save_fee_cache(
				$id,
				[
					'category'               => 'junior',
					'base_fee'               => 100,
					'family_discount_amount' => 20,
					'final_fee'              => $final,
				]
			);
		}
		$dashboard = $this->get( 'fees', [ 'view' => 'dashboard' ] )->get_data();
		$summary   = $dashboard['summary'];
		$this->assertArrayNotHasKey( 'members', $summary );
		$this->assertSame( 1, $dashboard['paying_count'] );
		$this->assertSame( $this->get( 'fees/paying-count' )->get_data()['count'], $dashboard['paying_count'] );
		$this->assertSame( $summary, $this->get( 'fees/summary' )->get_data() );
		$this->assertSame( 1, $summary['pending_invoice_count'] );
		$this->assertSame( 2, $summary['total'] );
		$this->assertEquals(
			[
				'count'              => 2,
				'base_fee'           => 200,
				'family_discount'    => 40,
				'fee_after_discount' => 160,
				'prorata_amount'     => 120,
				'final_fee'          => 40,
			],
			$summary['aggregates']['junior']
		);
	}

	public function test_badges_require_finance_read_access(): void {
		wp_set_current_user( $this->createRondoUser() );
		foreach ( [ 'fees/paying-count', 'invoices/open-count' ] as $path ) {
			$this->assertSame( 403, $this->get( $path )->get_status() );
		}
	}

	public function test_invoice_count_only_includes_sent_and_overdue(): void {
		$this->assertSame( [ 'count' => 0 ], $this->get( 'invoices/open-count' )->get_data() );
		foreach ( [ 'sent', 'overdue', 'draft', 'paid' ] as $status ) {
			$id = self::factory()->post->create(
				[
					'post_type'   => 'rondo_invoice',
					'post_status' => 'rondo_' . $status,
				]
			);
			Fields::update_for_post( $id, 'status', $status );
		}
		$this->assertSame( [ 'count' => 2 ], $this->get( 'invoices/open-count' )->get_data() );
	}

	public function test_zero_count_is_reused_and_fee_rules_and_metadata_invalidate_it(): void {
		$id  = $this->createPerson();
		$fee = [
			'category'  => 'senioren',
			'base_fee'  => 50,
			'final_fee' => 0,
		];
		FeeServices::fee_cache()->save_fee_cache( $id, $fee );
		$reads   = 0;
		$observe = static function ( $value, $post_id, $key ) use ( $id, &$reads ) {
			if ( $post_id === $id && $key === 'former_member' ) {
				++$reads;
			}
			return $value;
		};
		add_filter( 'get_post_metadata', $observe, 10, 3 );
		try {
			$this->assertSame( [ 'count' => 0 ], $this->get( 'fees/paying-count' )->get_data() );
			$this->assertGreaterThan( 0, $reads );
			$reads = 0;
			$this->assertSame( [ 'count' => 0 ], $this->get( 'fees/paying-count' )->get_data() );
			$this->assertSame( 0, $reads );

			update_option( 'rondo_family_discount_' . \Rondo\Fees\SeasonKey::current(), [ 'second_child_percent' => 17 ] );
			$this->assertSame( [ 'count' => 0 ], $this->get( 'fees/paying-count' )->get_data() );
			$this->assertGreaterThan( 0, $reads );

			$fee['final_fee'] = 50;
			FeeServices::fee_cache()->save_fee_cache( $id, $fee );
			$this->assertSame( [ 'count' => 1 ], $this->get( 'fees/paying-count' )->get_data() );
		} finally {
			remove_filter( 'get_post_metadata', $observe );
		}
	}

	public function test_badge_checks_former_membership_and_overnight_role_expiry(): void {
		$cache  = FeeServices::fee_cache();
		$fee    = [
			'category'  => 'donateur',
			'final_fee' => 57,
		];
		$season = \Rondo\Fees\SeasonKey::current();
		$start  = substr( $season, 0, 4 ) . '-07-01';
		foreach ( [ $start, '2000-06-30', '' ] as $end ) {
			$id = $this->createPerson(
				[],
				[
					'former_member' => true,
					'lid_sinds'     => '1999-01-01',
					'lid_tot'       => $end,
				]
				);
			$cache->save_fee_cache( $id, $fee );
		}
		$key = $cache->get_fee_cache_meta_key( $season );
		foreach ( [ '-1 day', '+1 day' ] as $offset ) {
			$id = $this->createPerson();
			update_post_meta( $id, 'work_history', 1 );
			update_post_meta( $id, 'work_history_0_end_date', current_datetime()->modify( $offset )->format( 'Ymd' ) );
			$cache->save_fee_cache( $id, $fee );
			$stored                  = get_post_meta( $id, $key, true );
			$stored['calculated_at'] = current_datetime()->modify( '-2 days' )->format( 'Y-m-d H:i:s' );
			update_post_meta( $id, $key, $stored );
		}
		// Only the member who left on July 1 and the role ending tomorrow remain.
		$this->assertSame( [ 'count' => 2 ], $this->get( 'fees/paying-count' )->get_data() );
	}

	public function test_fee_count_matches_positive_current_fees_and_ignores_forecast_parameters(): void {
		foreach ( [ 0, 25.5, 120 ] as $amount ) {
			$id = $this->createPerson();
			FeeServices::fee_cache()->save_fee_cache(
				$id,
				[
					'category'               => 'senioren',
					'base_fee'               => $amount,
					'family_discount_amount' => 0.0,
					'final_fee'              => $amount,
				]
			);
		}
		$request = new WP_REST_Request( 'GET', '/rondo/v1/fees/paying-count' );
		$request->set_param( 'forecast', true );
		$this->assertSame( [ 'count' => 2 ], $this->server->dispatch( $request )->get_data() );
	}
}
