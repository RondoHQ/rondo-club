<?php

namespace Tests\Wpunit;

use Rondo\REST\People;
use Tests\Support\RondoTestCase;

/** Paging through people who share a sort value must show everyone exactly once. */
class PeopleStableOrderTest extends RondoTestCase {

	/** @dataProvider sort_columns */
	public function test_pages_cover_everyone_once( string $orderby, string $order ): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$server = $this->bootRestControllers( [ People::class ] );
		$ids    = [];
		for ( $i = 0; $i < 45; $i++ ) {
			$ids[] = $this->createPerson(
				[ 'post_title' => 'Jan Jansen' ],
				[
					'first_name' => 'Jan',
					'last_name'  => 'Jansen',
				]
			);
		}

		$seen = [];
		foreach ( [ 1, 2, 3, 4, 5 ] as $page ) {
			$request = new \WP_REST_Request( 'GET', '/rondo/v1/people/filtered' );
			$request->set_query_params(
				[
					'page'     => $page,
					'per_page' => 10,
					'orderby'  => $orderby,
					'order'    => $order,
				]
			);
			$response = $server->dispatch( $request );
			$this->assertSame( 200, $response->get_status() );
			$seen = array_merge( $seen, array_column( $response->get_data()['people'], 'id' ) );
		}

		$this->assertSame( $ids, array_map( 'intval', $seen ) );
	}

	public static function sort_columns(): array {
		return [
			'first name'            => [ 'first_name', 'asc' ],
			'last name, descending' => [ 'last_name', 'desc' ],
			'organization'          => [ 'organization', 'asc' ],
			'birthdate'             => [ 'birthdate', 'desc' ],
			'age group'             => [ 'field_leeftijdsgroep', 'asc' ],
		];
	}
}
