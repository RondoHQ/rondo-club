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

	private function get( string $path ): \WP_REST_Response {
		return $this->server->dispatch( new WP_REST_Request( 'GET', '/rondo/v1/' . $path ) );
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
