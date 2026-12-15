<?php

namespace Tests\Wpunit;

use Rondo\REST\DisciplineCases;
use Rondo\REST\Invoices;
use Rondo\REST\People;
use Tests\Support\RondoTestCase;
use WP_REST_Request;

class DisciplineListTest extends RondoTestCase {
	protected function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->bootRestControllers( [ People::class, Invoices::class, DisciplineCases::class ] );
	}

	private function create_case( int $person, int $fee = 0 ): int {
		$id = self::factory()->post->create(
			[
				'post_type'   => 'discipline_case',
				'post_status' => 'publish',
			]
			);
		update_post_meta( $id, 'person', $person );
		update_post_meta( $id, 'administrative_fee', $fee );
		return $id;
	}

	public function test_person_filter_precedes_pagination_and_cached_rows_follow_metadata_and_access(): void {
		$user = wp_get_current_user();
		$user->add_cap( 'fairplay' );
		$person = $this->createPerson();
		$other  = $this->createPerson();
		$first  = $this->create_case( $person );
		for ( $i = 0; $i < 100; ++$i ) {
			$this->create_case( $other );
		}

		$url = '/rondo/v1/discipline-cases';
		$all = rest_do_request( $url )->get_data();
		$this->assertCount( 101, array_unique( array_column( $all, 'id' ) ) );
		$request              = new WP_REST_Request( 'GET', $url );
		$request['person_id'] = $person;
		$this->assertSame( [ $first ], array_column( rest_do_request( $request )->get_data(), 'id' ) );
		update_post_meta( $first, 'person', $other );
		$this->assertSame( [], rest_do_request( $request )->get_data() );
		$request['person_id'] = 0;
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
		$user->add_cap( 'fairplay', false );
		$this->assertSame( 403, rest_do_request( $url )->get_status() );
	}

	public function test_finance_count_excludes_zero_and_invoiced_cases_and_follows_invoice_changes(): void {
		$user = wp_get_current_user();
		$user->add_cap( 'financieel_read' );
		$person = $this->createPerson();
		$this->create_case( $person );
		$billable = $this->create_case( $person, 15 );
		$url      = '/rondo/v1/discipline-cases/uninvoiced-count';
		$this->assertSame( [ 'count' => 1 ], rest_do_request( $url )->get_data() );
		$invoice = self::factory()->post->create(
			[
				'post_type'   => 'rondo_invoice',
				'post_status' => 'rondo_sent',
			]
			);
		update_post_meta( $invoice, 'line_items', 1 );
		update_post_meta( $invoice, 'line_items_0_discipline_case', $billable );
		$this->assertSame( [ 'count' => 0 ], rest_do_request( $url )->get_data() );
		delete_post_meta( $invoice, 'line_items_0_discipline_case' );
		$this->assertSame( [ 'count' => 1 ], rest_do_request( $url )->get_data() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $url )->get_status() );
	}

	public function test_discipline_people_are_scoped_compact_and_opt_in(): void {
		$user = wp_get_current_user();
		$user->add_cap( 'fairplay' );
		$person = $this->createPerson(
			[],
			[
				'first_name' => 'Sam',
				'email_1'    => 'private@example.org',
			]
			);
		$ids    = [];
		for ( $i = 0; $i < 2; ++$i ) {
			$id = self::factory()->post->create(
				[
					'post_type'   => 'discipline_case',
					'post_status' => 'publish',
				]
				);
			\Rondo\Fields\Fields::update_for_post( $id, 'person', $person );
			$ids[] = $id;
		}

		$request = new WP_REST_Request( 'GET', '/wp/v2/discipline-cases' );
		$request->set_query_params(
			[
				'include' => $ids,
				'_fields' => 'id,fields',
			]
			);
		$plain = rest_do_request( $request )->get_data();
		$this->assertCount( 2, $plain );
		$this->assertArrayNotHasKey( 'discipline_person', $plain[0] );

		$request['_fields'] = 'id,fields,discipline_person';
		$rows               = rest_do_request( $request )->get_data();
		$this->assertCount( 2, $rows );
		$embedded = $rows[0]['discipline_person'];
		$this->assertSame( $embedded, $rows[1]['discipline_person'] );
		$this->assertSame( $person, $embedded['id'] );
		$this->assertSame( 'Sam', $embedded['person_summary']['first_name'] );
		$this->assertArrayNotHasKey( 'email_1', $embedded['person_summary'] );
		$this->assertArrayNotHasKey( 'fields', $embedded );
		$this->assertArrayNotHasKey( '_links', $embedded );

		$user->add_cap( 'fairplay', false );
		$this->assertArrayNotHasKey( 'discipline_person', rest_do_request( $request )->get_data()[0] );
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
