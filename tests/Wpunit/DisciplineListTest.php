<?php

namespace Tests\Wpunit;

use Rondo\REST\Invoices;
use Rondo\REST\People;
use Tests\Support\RondoTestCase;
use WP_REST_Request;

class DisciplineListTest extends RondoTestCase {
	protected function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->bootRestControllers( [ People::class, Invoices::class ] );
	}

	public function test_compact_references_skip_account_fields(): void {
		$id = $this->createPerson( [], [ 'birthdate' => '2002-03-04' ] );
		foreach ( [ 'id,title', 'id,title,birth_year,is_deceased' ] as $fields ) {
			$request = new WP_REST_Request( 'GET', '/wp/v2/people' );
			$request->set_query_params(
				[
					'include' => [ $id ],
					'_fields' => $fields,
				]
				);
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$row = $response->get_data()[0];
			$this->assertSame( $id, $row['id'] );
			$this->assertArrayNotHasKey( 'linked_user_id', $row );
			if ( $fields !== 'id,title' ) {
				$this->assertSame( 2002, $row['birth_year'] );
				$this->assertFalse( $row['is_deceased'] );
			}
		}
	}

	public function test_person_summary_contains_only_name_parts_and_thumbnail(): void {
		$id      = $this->createPerson(
			[],
			[
				'first_name' => 'Sam',
				'infix'      => 'de',
				'last_name'  => 'Boer',
				'email_1'    => 'private@example.org',
			]
		);
		$request = new WP_REST_Request( 'GET', '/wp/v2/people' );
		$request->set_query_params(
			[
				'include' => [ $id ],
				'_fields' => 'id,title.rendered,person_summary',
			]
			);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$row = $response->get_data()[0];
		$this->assertSame( $id, $row['id'] );
		$summary = $row['person_summary'];
		$this->assertCount( 4, $summary );
		$this->assertSame( 'Sam', $summary['first_name'] );
		$this->assertSame( 'de', $summary['infix'] );
		$this->assertSame( 'Boer', $summary['last_name'] );
		$this->assertArrayHasKey( 'thumbnail', $summary );
		$this->assertArrayNotHasKey( 'linked_user_id', $row );
	}

	public function test_invoiced_cases_respect_person_scope_row_counts_and_serialized_rows(): void {
		$person  = $this->createPerson();
		$other   = $this->createPerson();
		$invoice = self::factory()->post->create(
			[
				'post_type'   => 'rondo_invoice',
				'post_status' => 'rondo_sent',
			]
			);
		update_post_meta( $invoice, 'person', $person );
		update_post_meta( $invoice, 'line_items', 3 );
		update_post_meta( $invoice, 'line_items_0_discipline_case', 17 );
		update_post_meta( $invoice, 'line_items_2_discipline_case', 17 );
		update_post_meta( $invoice, 'line_items_3_discipline_case', 99 );
		$second = self::factory()->post->create(
			[
				'post_type'   => 'rondo_invoice',
				'post_status' => 'rondo_paid',
			]
			);
		update_post_meta( $second, 'person', $other );
		update_post_meta( $second, 'line_items', [ [ 'discipline_case' => 28 ] ] );

		$request = new WP_REST_Request( 'GET', '/rondo/v1/invoices/invoiced-cases' );
		$request->set_param( 'person_id', $person );
		$this->assertSame( [ 17 ], rest_do_request( $request )->get_data()['case_ids'] );
		$all = rest_do_request( new WP_REST_Request( 'GET', '/rondo/v1/invoices/all-invoiced-cases' ) );
		$this->assertEqualsCanonicalizing( [ 17, 28 ], $all->get_data()['case_ids'] );
	}
}
