<?php

namespace Tests\Wpunit;

use Rondo\Collaboration\CommentTypes;
use Rondo\Core\AccessControl;
use Rondo\Core\WordPressAccess;
use Rondo\Fields\Fields;
use Rondo\REST\Lettermint;
use Rondo\REST\Todos;
use Rondo\REST\Users;
use Tests\Support\RondoTestCase;

/** An ordinary member must not reach other people's data or use the club's mail through helper routes. */
class MemberDataExposureTest extends RondoTestCase {
	private int $member;
	private int $own;
	private int $stranger;

	protected function set_up(): void {
		parent::set_up();
		( new \Rondo\Core\PostTypes() )->register_post_types();
		$this->bootRestControllers( [ Todos::class, Users::class, Lettermint::class, CommentTypes::class ] );
		new AccessControl();
		new WordPressAccess();
		$this->own      = $this->createPerson( [ 'post_title' => 'Eigen lid' ] );
		$this->stranger = $this->createPerson( [ 'post_title' => 'Vreemd lid' ], [ 'email_1' => 'vreemd@example.org' ] );
		$this->member   = $this->createRondoUser( [ 'user_email' => 'lid@example.org' ] );
		update_user_meta( $this->member, 'rondo_linked_person_id', $this->own );
		AccessControl::flush_visible_person_ids_cache();
		wp_set_current_user( $this->member );
	}

	private function send( string $method, string $route, array $params = [] ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	private function todo( int $author, array $people, array $meta = [], string $title = 'Taak' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'   => 'rondo_todo',
				'post_status' => 'rondo_open',
				'post_title'  => $title,
				'post_author' => $author,
				'meta_input'  => $meta,
			]
		);
		Fields::update_for_post( $id, 'related_persons', $people );
		return $id;
	}

	public function test_tasks_cannot_be_linked_to_people_the_member_may_not_see(): void {
		$route    = '/rondo/v1/people/' . $this->own . '/todos';
		$response = $this->send(
			'POST',
			$route,
			[
				'content'    => 'Bounce',
				'person_ids' => [ $this->own, $this->stranger ],
			]
		);
		$this->assertSame( 403, $response->get_status() );
		$this->assertStringNotContainsString( 'vreemd', strtolower( wp_json_encode( $response->get_data() ) ) );

		$created = $this->send( 'POST', $route, [ 'content' => 'Eigen taak' ] );
		$this->assertSame( 200, $created->get_status() );
		$id = $created->get_data()['id'];
		$this->assertSame( 403, $this->send( 'PUT', '/rondo/v1/todos/' . $id, [ 'person_ids' => [ $this->stranger ] ] )->get_status() );
		$this->assertSame( [ $this->own ], array_map( 'intval', Fields::get_for_post( $id, 'related_persons' ) ) );
	}

	public function test_existing_task_hides_but_keeps_people_outside_scope(): void {
		$id   = $this->todo( $this->member, [ $this->stranger, $this->own ], [], 'Bounce' );
		$data = $this->send( 'GET', '/rondo/v1/todos/' . $id )->get_data();
		$this->assertSame( [ $this->own ], array_column( $data['persons'], 'id' ) );
		$this->assertNull( $data['email_verification']['recipient'] );

		$this->assertSame( 200, $this->send( 'PUT', '/rondo/v1/todos/' . $id, [ 'person_ids' => [ $this->own ] ] )->get_status() );
		$this->assertEqualsCanonicalizing( [ $this->own, $this->stranger ], array_map( 'intval', Fields::get_for_post( $id, 'related_persons' ) ) );
	}

	public function test_member_assigns_only_to_self_while_kader_may_assign_anyone(): void {
		$other = $this->createRondoUser( [ 'user_email' => 'ander@example.org' ] );
		$route = '/rondo/v1/people/' . $this->own . '/todos';
		$body  = [
			'content'          => 'Klik hier',
			'assigned_user_id' => $other,
		];
		$this->assertSame( 403, $this->send( 'POST', $route, $body )->get_status() );
		$id = $this->todo( $this->member, [ $this->own ] );
		$this->assertSame( 403, $this->send( 'PUT', '/rondo/v1/todos/' . $id, $body )->get_status() );
		$this->assertSame( 200, $this->send( 'POST', $route, [ 'assigned_user_id' => $this->member ] + $body )->get_status() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'rondo_ledenadministratie' ] ) );
		$response = $this->send( 'POST', $route, $body );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $other, $response->get_data()['assigned_user_id'] );
		$this->assertArrayNotHasKey( 'email', $response->get_data()['assignee'] );
	}

	public function test_timeline_shows_only_own_or_assigned_tasks(): void {
		$staff    = self::factory()->user->create( [ 'role' => 'rondo_ledenadministratie' ] );
		$private  = $this->todo( $staff, [ $this->own, $this->stranger ] );
		$assigned = $this->todo( $staff, [ $this->own, $this->stranger ], [ 'assigned_user_id' => $this->member ] );
		$data     = $this->send( 'GET', '/rondo/v1/people/' . $this->own . '/timeline' )->get_data();
		$this->assertContains( $assigned, array_column( $data, 'id' ) );
		$this->assertNotContains( $private, array_column( $data, 'id' ) );
		$this->assertStringNotContainsString( 'Vreemd', wp_json_encode( $data ) );
	}

	public function test_account_search_is_for_staff(): void {
		$this->createRondoUser(
			[
				'display_name' => 'Zoekbaar',
				'user_email'   => 'zoek@example.org',
			]
		);
		$this->assertSame( 403, $this->send( 'GET', '/rondo/v1/users/search', [ 'q' => 'Zoek' ] )->get_status() );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'rondo_ledenadministratie' ] ) );
		$data = $this->send( 'GET', '/rondo/v1/users/search', [ 'q' => 'Zoek' ] )->get_data();
		$this->assertSame( [ 'zoek@example.org' ], array_column( $data, 'email' ) );
	}

	private function fake_lettermint_token(): void {
		add_filter(
			'pre_option',
			static fn( $value, $option ) => str_contains( $option, 'lettermint' ) && str_contains( $option, 'token' ) ? 'x' : $value,
			10,
			2
		);
	}

	public function test_verification_mail_only_goes_to_an_address_of_the_task(): void {
		$id     = $this->todo( $this->member, [ $this->own ] );
		$mailed = 0;
		$this->fake_lettermint_token();
		add_filter(
			'pre_http_request',
			static function () use ( &$mailed ) {
				++$mailed;
				return new \WP_Error( 'blocked' );
			}
		);
		$response = $this->send(
			'POST',
			'/rondo/v1/lettermint/verify-email',
			[
				'todo_id'   => $id,
				'recipient' => 'iemand@example.net',
			]
		);
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertSame( 'lettermint_recipient_forbidden', $response->get_data()['code'] );
		$this->assertSame( 0, $mailed );
	}

	public function test_core_account_routes_are_closed_and_login_details_need_the_verified_flow(): void {
		foreach ( [ 0, $this->member ] as $user ) {
			wp_set_current_user( $user );
			foreach ( [ '/wp/v2/users', '/WP/v2/Users/1' ] as $route ) {
				$this->assertSame( $user ? 403 : 401, $this->send( 'GET', $route )->get_status(), $route );
			}
		}
		$this->assertSame( 200, $this->send( 'GET', '/wp/v2/users/me' )->get_status() );
		foreach ( [ '/wp/v2/users/me', '/wp/v2/users/' . $this->member ] as $route ) {
			foreach ( [
				'email'    => 'slachtoffer@example.org',
				'password' => 'x',
				'name'     => 'Bestuur',
			] as $field => $value ) {
				$this->assertSame( 403, $this->send( 'POST', $route, [ $field => $value ] )->get_status(), $field );
			}
		}
		$this->assertSame( 'lid@example.org', get_userdata( $this->member )->user_email );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertSame( 200, $this->send( 'GET', '/wp/v2/users' )->get_status() );
	}

	public function test_verification_mail_never_reaches_a_deceased_member_the_sender_cannot_see(): void {
		$this->fake_lettermint_token();
		Fields::update_for_post( $this->stranger, 'datum_overlijden', '2026-01-01' );
		$id       = $this->todo( $this->member, [ $this->stranger ], [ \Rondo\Notifications\LettermintWebhook::META_RECIPIENT => 'vreemd@example.org' ] );
		$response = $this->send( 'POST', '/rondo/v1/lettermint/verify-email', [ 'todo_id' => $id ] );
		$this->assertSame( 'rondo_deceased_communication_blocked', $response->get_data()['code'] );
	}

	public function test_room_holder_finds_presenters_after_losing_the_role(): void {
		update_option( 'rondo_rooms_enabled', true );
		$search  = fn() => $this->send( 'GET', '/rondo/v1/users/search', [ 'q' => 'Zoek' ] )->get_status();
		$this->assertSame( 403, $search() );
		$booking = self::factory()->post->create( [ 'post_type' => \Rondo\Rooms\BookingService::BOOKING_POST_TYPE ] );
		Fields::update_for_post( $booking, 'holder_user_id', $this->member );
		Fields::update_for_post( $booking, 'status', 'confirmed' );
		Fields::update_for_post( $booking, 'start_datetime', gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) );
		Fields::update_for_post( $booking, 'end_datetime', gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS + 3600 ) );
		$this->assertSame( 200, $search() );
	}
}
