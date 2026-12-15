<?php

namespace Tests\Wpunit;

use Rondo\Core\AutoTitle;
use Rondo\REST\People;
use Tests\Support\RondoTestCase;

/**
 * Covers the explicit Rondo person type used for external address-book contacts.
 */
class PersonTypeFilterTest extends RondoTestCase {

	private People $controller;

	protected function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->controller = new People();
	}

	private function filtered_ids( string $person_type = '', string $is_sponsor = '', string $is_businessclub_member = '' ): array {
		$request = new \WP_REST_Request( 'GET' );
		$request->set_param( 'page', 1 );
		$request->set_param( 'per_page', 100 );
		$request->set_param( 'ownership', 'all' );
		$request->set_param( 'orderby', 'first_name' );
		$request->set_param( 'order', 'asc' );
		$request->set_param( 'exclude_companies', true );
		if ( $person_type !== '' ) {
			$request->set_param( 'person_type', $person_type );
		}
		if ( $is_sponsor !== '' ) {
			$request->set_param( 'is_sponsor', $is_sponsor );
		}
		if ( $is_businessclub_member !== '' ) {
			$request->set_param( 'is_businessclub_member', $is_businessclub_member );
		}

		$response = $this->controller->get_filtered_people( $request );
		$data     = $response->get_data();

		return array_column( $data['people'], 'id' );
	}

	public function test_list_columns_keep_team_fallback_and_refresh_after_edits(): void {
		$team    = $this->createOrganization();
		$id      = $this->createPerson(
			[],
			[
				'first_name'   => 'Anna',
				'email_1'      => 'private@example.org',
				'work_history' => [
					[
						'team'       => $team,
						'job_title'  => 'Keeper',
						'is_current' => true,
					],
				],
			]
		);
		$request = new \WP_REST_Request( 'GET' );
		$request->set_query_params(
			[
				'page'         => 1,
				'per_page'     => 100,
				'ownership'    => 'all',
				'orderby'      => 'first_name',
				'order'        => 'asc',
				'list_columns' => 'first_name,team',
			]
		);
		$read = fn() => $this->controller->get_filtered_people( $request )->get_data()['people'][0];
		$row  = $read();
		$this->assertSame( $team, $row['team_id'] );
		$this->assertArrayNotHasKey( 'work_history', $row['fields'] );
		$this->assertArrayNotHasKey( 'email_1', $row['fields'] );
		$this->assertArrayNotHasKey( 'characteristics', $row );
		$this->assertSame( $row, $read() );
		update_post_meta( $id, 'first_name', 'Anne' );
		$this->assertSame( 'Anne', $read()['first_name'] );
		$request->set_param( 'list_columns', 'email' );
		$this->assertSame( 'private@example.org', $read()['fields']['email_1'] );
		$request->set_param( 'list_columns', '' );
		$this->assertArrayHasKey( 'work_history', $read()['fields'] );
	}

	public function test_contact_filter_only_returns_explicit_contacts(): void {
		$member_id  = $this->createPerson( [ 'post_title' => 'Bestaand lid' ], [ 'first_name' => 'Bestaand' ] );
		$contact_id = $this->createPerson(
			[ 'post_title' => 'Extern contact' ],
			[
				'first_name'  => 'Extern',
				'person_type' => 'contact',
			]
		);

		$ids = $this->filtered_ids( 'contact' );

		$this->assertContains( $contact_id, $ids );
		$this->assertNotContains( $member_id, $ids );
	}

	public function test_member_filter_keeps_legacy_people_without_person_type(): void {
		$legacy_id  = $this->createPerson( [ 'post_title' => 'Legacy lid' ], [ 'first_name' => 'Legacy' ] );
		$member_id  = $this->createPerson(
			[ 'post_title' => 'Expliciet lid' ],
			[
				'first_name'  => 'Expliciet',
				'person_type' => 'member',
			]
		);
		$contact_id = $this->createPerson(
			[ 'post_title' => 'Extern contact' ],
			[
				'first_name'  => 'Extern',
				'person_type' => 'contact',
			]
		);

		$ids = $this->filtered_ids( 'member' );

		$this->assertContains( $legacy_id, $ids );
		$this->assertContains( $member_id, $ids );
		$this->assertNotContains( $contact_id, $ids );
	}

	public function test_sponsor_filter_returns_contact_and_member_sponsors(): void {
		$contact_id        = $this->createPerson(
			[ 'post_title' => 'Extern contact' ],
			[
				'first_name'  => 'Extern',
				'person_type' => 'contact',
			]
		);
		$sponsor_id        = $this->createPerson(
			[ 'post_title' => 'Businessclublid' ],
			[
				'first_name'  => 'Businessclub',
				'person_type' => 'contact',
				'is_sponsor'  => 1,
			]
		);
		$member_sponsor_id = $this->createPerson(
			[ 'post_title' => 'Lid en sponsor' ],
			[
				'first_name'  => 'Dubbelrol',
				'person_type' => 'member',
				'is_sponsor'  => 1,
			]
		);

		$ids = $this->filtered_ids( '', '1' );

		$this->assertContains( $sponsor_id, $ids );
		$this->assertContains( $member_sponsor_id, $ids );
		$this->assertNotContains( $contact_id, $ids );
	}

	public function test_businessclub_filter_requires_active_sponsor_role_and_businessclub_variant(): void {
		$businessclub_id          = $this->createPerson(
			[ 'post_title' => 'Actief businessclublid' ],
			[
				'first_name'           => 'Businessclub',
				'person_type'          => 'contact',
				'is_sponsor'           => 1,
				'sponsor_pass_variant' => 'businessclub',
			]
		);
		$awc_sponsor_id           = $this->createPerson(
			[ 'post_title' => 'AWC sponsor' ],
			[
				'first_name'           => 'AWC',
				'person_type'          => 'contact',
				'is_sponsor'           => 1,
				'sponsor_pass_variant' => 'awc_sponsor',
			]
		);
		$inactive_businessclub_id = $this->createPerson(
			[ 'post_title' => 'Voormalig businessclublid' ],
			[
				'first_name'           => 'Voormalig',
				'person_type'          => 'contact',
				'is_sponsor'           => 0,
				'sponsor_pass_variant' => 'businessclub',
			]
		);

		$businessclub_ids = $this->filtered_ids( '', '', '1' );
		$other_ids        = $this->filtered_ids( '', '', '0' );

		$this->assertContains( $businessclub_id, $businessclub_ids );
		$this->assertNotContains( $awc_sponsor_id, $businessclub_ids );
		$this->assertNotContains( $inactive_businessclub_id, $businessclub_ids );
		$this->assertNotContains( $businessclub_id, $other_ids );
		$this->assertContains( $awc_sponsor_id, $other_ids );
		$this->assertContains( $inactive_businessclub_id, $other_ids );
	}

	public function test_hidden_company_contact_retains_its_title_fields_and_direct_access(): void {
		$contact_id = $this->createPerson(
			[ 'post_title' => 'Tijdelijke titel' ],
			[
				'company_name' => 'Voorbeeld BV',
				'person_type'  => 'contact',
			]
		);

		$auto_title = new AutoTitle();
		$auto_title->auto_generate_person_title_rest( get_post( $contact_id ), new \WP_REST_Request() );

		$this->assertSame( 'Voorbeeld BV', get_the_title( $contact_id ) );

		$this->assertNotContains( $contact_id, $this->filtered_ids() );
		$this->assertNotContains( $contact_id, $this->filtered_ids( 'contact' ) );
		$server  = $this->bootRestControllers( [ People::class ] );
		$default = $server->dispatch( new \WP_REST_Request( 'GET', '/rondo/v1/people/filtered' ) );
		$this->assertContains( $contact_id, array_column( $default->get_data()['people'], 'id' ), 'Other API consumers must still receive company contacts.' );
		$response = $server->dispatch( new \WP_REST_Request( 'GET', '/wp/v2/people/' . $contact_id ) );
		$this->assertSame( 200, $response->get_status() );
		$contact = $response->get_data();
		$this->assertSame( 'Voorbeeld BV', $contact['title']['rendered'] );
		$this->assertSame( 'Voorbeeld BV', $contact['fields']['company_name'] );
		$this->assertSame( 'publish', get_post_status( $contact_id ) );
	}

	public function test_company_exclusion_preserves_named_contacts_counts_and_pagination(): void {
		$company = [
			'company_name' => 'A Bedrijf',
			'person_type'  => 'contact',
		];
		$this->createPerson( [ 'post_title' => 'A Bedrijf' ], $company );
		$this->createPerson(
			[ 'post_title' => 'B Bedrijf' ],
			array_merge(
				$company,
				[
					'first_name' => '',
					'last_name'  => '',
				]
			)
		);
		$this->createPerson(
			[ 'post_title' => 'C Bedrijf' ],
			array_merge(
				$company,
				[
					'first_name' => '  ',
					'last_name'  => '  ',
				]
			)
		);
		$first_name = $this->createPerson( [ 'post_title' => 'D Contact' ], array_merge( $company, [ 'first_name' => 'D Contact' ] ) );
		$last_name  = $this->createPerson( [ 'post_title' => 'E Contact' ], array_merge( $company, [ 'last_name' => 'E Contact' ] ) );
		$legacy     = $this->createPerson( [ 'post_title' => 'F Legacy' ] );

		$this->assertEqualsCanonicalizing( [ $first_name, $last_name, $legacy ], $this->filtered_ids() );
		$this->assertEqualsCanonicalizing( [ $first_name, $last_name ], $this->filtered_ids( 'contact' ) );

		$server = $this->bootRestControllers( [ People::class ] );
		foreach ( [
			1 => $first_name,
			2 => $last_name,
			3 => $legacy,
		] as $page => $expected_id ) {
			$request = new \WP_REST_Request( 'GET', '/rondo/v1/people/filtered' );
			$request->set_query_params(
				[
					'page'              => $page,
					'per_page'          => 1,
					'exclude_companies' => true,
				]
			);
			$response = $server->dispatch( $request );
			$this->assertSame( 200, $response->get_status() );
			$data = $response->get_data();
			$this->assertSame( 3, $data['total'] );
			$this->assertSame( 3, $data['total_pages'] );
			$this->assertSame( [ $expected_id ], array_column( $data['people'], 'id' ) );
		}
	}

	public function test_rest_identity_validation_accepts_company_without_first_name(): void {
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param(
			'fields',
			[
				'first_name'   => '',
				'company_name' => 'Voorbeeld BV',
				'person_type'  => 'contact',
			]
		);

		$prepared = new \stdClass();
		$this->assertSame( $prepared, $this->controller->validate_person_identity( $prepared, $request ) );
	}

	public function test_rest_identity_validation_accepts_company_only_sponsor(): void {
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param(
			'fields',
			[
				'first_name'   => '',
				'company_name' => 'Sponsor BV',
				'person_type'  => 'contact',
				'is_sponsor'   => 1,
			]
		);

		$prepared = new \stdClass();
		$this->assertSame( $prepared, $this->controller->validate_person_identity( $prepared, $request ) );
	}

	public function test_rest_identity_validation_rejects_nameless_person(): void {
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param(
			'fields',
			[
				'first_name'   => '',
				'company_name' => '',
			]
		);

		$result = $this->controller->validate_person_identity( new \stdClass(), $request );

		$this->assertWPError( $result );
		$this->assertSame( 'rondo_person_name_required', $result->get_error_code() );
	}

	public function test_rest_identity_validation_rejects_company_only_member(): void {
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param(
			'fields',
			[
				'first_name'   => '',
				'company_name' => 'Voorbeeld BV',
				'person_type'  => 'member',
			]
		);

		$result = $this->controller->validate_person_identity( new \stdClass(), $request );

		$this->assertWPError( $result );
		$this->assertSame( 'rondo_company_only_contact_required', $result->get_error_code() );
	}
}
