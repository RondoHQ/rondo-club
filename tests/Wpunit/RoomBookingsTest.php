<?php

namespace Tests\Wpunit;

use Rondo\Core\VolunteerStatus;
use Rondo\Core\PostTypes;
use Rondo\Fields\Fields;
use Rondo\REST\Narrowcasting;
use Rondo\REST\Rooms;
use Rondo\Rooms\BookingEligibility;
use Rondo\Rooms\BookingService;
use Tests\Support\RondoTestCase;
use WP_REST_Request;

/** End-to-end coverage for room eligibility, privacy, conflicts, and presentation access. */
class RoomBookingsTest extends RondoTestCase {

	private BookingService $service;

	protected function set_up(): void {
		parent::set_up();
		delete_option( \Rondo\Config\FeatureToggles::OPTION_NAME );
		update_option( 'rondo_rooms_enabled', true );
		$this->service = new BookingService();
	}

	protected function tear_down(): void {
		delete_option( \Rondo\Config\FeatureToggles::OPTION_NAME );
		delete_option( 'rondo_rooms_enabled' );
		parent::tear_down();
	}

	public function test_feature_flag_defaults_off_and_hides_rest_routes(): void {
		delete_option( 'rondo_rooms_enabled' );
		$this->assertFalse( \rondo_rooms_enabled() );
		$this->assertSame( 'off', rondo_get_js_config()['featureToggles']['rooms'] );

		$server = $this->bootRestControllers( [ Rooms::class ] );
		$this->assertSame( 404, $this->dispatch( $server, 'GET', '/rondo/v1/rooms' )->get_status() );
	}

	public function test_commission_volunteer_can_book_and_availability_stays_private(): void {
		$holder_id    = $this->createRondoUser( [ 'display_name' => 'Commissielid' ] );
		$commissie_id = self::factory()->post->create(
			[
				'post_type'   => 'commissie',
				'post_status' => 'publish',
				'post_title'  => 'Grote Clubactie',
			]
		);
		$this->link_user_with_roles( $holder_id, [ $this->position( $commissie_id, 'commissie', 'Voorzitter' ) ] );
		$room_id = $this->create_room();
		$times   = $this->future_times();

		$booking = $this->service->create_booking(
			[
				'room_id'              => $room_id,
				'start_datetime'       => $times['start'],
				'end_datetime'         => $times['end'],
				'purpose'              => 'Overleg lotenverkoop',
				'booking_context_type' => 'commissie',
				'commissie_id'         => $commissie_id,
			],
			$holder_id
		);

		$this->assertIsArray( $booking );
		$this->assertSame( 'Grote Clubactie', $booking['context_label'] );
		$this->assertSame( 'Commissielid', $booking['holder_name'] );
		$availability = $this->service->availability(
			new \DateTimeImmutable( $times['start'] ),
			( new \DateTimeImmutable( $times['end'] ) )->modify( '+1 hour' )
		);
		$this->assertCount( 1, $availability );
		$this->assertArrayNotHasKey( 'holder_name', $availability[0] );
		$this->assertArrayNotHasKey( 'purpose', $availability[0] );
		$this->assertSame( 'created', $this->service->activity( $booking['id'] )[0]['action'] );
	}

	public function test_board_role_can_book_without_a_commission_and_keeps_existing_booking_after_role_removal(): void {
		$server    = $this->bootRestControllers( [ Rooms::class ] );
		$holder_id = $this->createRondoUser();
		$user      = get_userdata( $holder_id );
		$user->add_role( 'rondo_bestuur' );
		wp_set_current_user( $holder_id );
		$contexts = $this->dispatch( $server, 'GET', '/rondo/v1/rooms/booking-contexts' );
		$this->assertSame( 200, $contexts->get_status() );
		$this->assertSame( [ 'board' ], array_column( $contexts->get_data(), 'type' ) );
		$this->assertSame( 'Bestuur', $contexts->get_data()[0]['label'] );

		$times   = $this->future_times();
		$payload = [
			'room_id'              => $this->create_room(),
			'start_datetime'       => $times['start'],
			'end_datetime'         => $times['end'],
			'purpose'              => 'Bestuursoverleg',
			'booking_context_type' => 'board',
		];
		$request = new WP_REST_Request( 'POST', '/rondo/v1/rooms/bookings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $payload ) );
		$response = $server->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );
		$booking = $response->get_data();
		$this->assertSame( 'board', $booking['booking_context_type'] );
		$this->assertSame( 'Bestuur', $booking['context_label'] );
		$this->assertEmpty( $booking['commissie_id'] );
		$this->assertEmpty( $booking['age_group_key'] );
		$this->assertEmpty( $booking['eligibility_team_id'] );

		$user->remove_role( 'rondo_bestuur' );
		$this->assertSame( [], BookingEligibility::for_user( $holder_id ) );
		$updated = $this->service->update_booking( $booking['id'], [ 'purpose' => 'Bestaand overleg bijgewerkt' ], $holder_id, false );
		$this->assertIsArray( $updated );
		$this->assertSame( 'Bestuur', $updated['context_label'] );
		$this->assertSame( 'Bestaand overleg bijgewerkt', $updated['purpose'] );
		$denied = $this->service->create_booking( $payload, $holder_id );
		$this->assertWPError( $denied );
		$this->assertSame( 'rondo_room_context_forbidden', $denied->get_error_code() );
	}

	public function test_board_context_uses_holder_role_not_manager_or_admin_permissions(): void {
		$manager_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$holder_id  = $this->createRondoUser();
		$times      = $this->future_times();
		$payload    = [
			'room_id'              => $this->create_room(),
			'start_datetime'       => $times['start'],
			'end_datetime'         => $times['end'],
			'purpose'              => 'Bestuursoverleg',
			'holder_user_id'       => $holder_id,
			'booking_context_type' => 'board',
		];
		$this->assertSame( [], BookingEligibility::for_user( $manager_id ) );
		$this->assertSame( [], BookingEligibility::for_user( $holder_id ) );
		$denied = $this->service->create_booking( $payload, $holder_id );
		$this->assertWPError( $denied );
		$this->assertSame( 'rondo_room_context_forbidden', $denied->get_error_code() );

		get_userdata( $manager_id )->add_role( 'rondo_bestuur' );
		$denied = $this->service->create_booking( $payload, $manager_id, true );
		$this->assertWPError( $denied );
		$this->assertSame( 'rondo_room_context_forbidden', $denied->get_error_code() );

		get_userdata( $manager_id )->remove_role( 'rondo_bestuur' );
		get_userdata( $holder_id )->add_role( 'rondo_bestuur' );
		$booking = $this->service->create_booking( $payload, $manager_id, true );
		$this->assertIsArray( $booking );
		$this->assertSame( $holder_id, $booking['holder_user_id'] );
		$this->assertSame( 'Bestuur', $booking['context_label'] );
		$denied = $this->service->update_booking( $booking['id'], [ 'holder_user_id' => $manager_id ], $manager_id, true );
		$this->assertWPError( $denied );
		$this->assertSame( 'rondo_room_context_forbidden', $denied->get_error_code() );
	}

	public function test_board_can_create_and_move_a_booking_outside_hours_but_not_ignore_conflicts_or_duration(): void {
		$holder_id = $this->createRondoUser();
		get_userdata( $holder_id )->add_role( 'rondo_bestuur' );
		$room_id = $this->create_room();
		$start   = current_datetime()->modify( '+1 day' )->setTime( 20, 0 );
		Fields::update_for_post(
			$room_id,
			'opening_hours',
			[
				[
					'day'        => (int) $start->format( 'N' ),
					'start_time' => '09:00',
					'end_time'   => '17:00',
				],
			]
			);
		$payload = [
			'room_id'              => $room_id,
			'start_datetime'       => $start->format( DATE_RFC3339 ),
			'end_datetime'         => $start->modify( '+1 hour' )->format( DATE_RFC3339 ),
			'purpose'              => 'Avondoverleg',
			'booking_context_type' => 'board',
		];
		$server  = $this->bootRestControllers( [ Rooms::class, \Rondo\REST\UserSettings::class ] );
		wp_set_current_user( $holder_id );
		$me = $this->dispatch( $server, 'GET', '/rondo/v1/user/me' );
		$this->assertSame( 200, $me->get_status() );
		$this->assertTrue( $me->get_data()['can_book_rooms_outside_hours'] );
		$request = new WP_REST_Request( 'POST', '/rondo/v1/rooms/bookings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $payload ) );
		$response = $server->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );
		$booking  = $response->get_data();
		$conflict = $this->service->create_booking( $payload, $holder_id );
		$this->assertWPError( $conflict );
		$this->assertSame( 'rondo_room_conflict', $conflict->get_error_code() );
		$updated = $this->service->update_booking(
			$booking['id'],
			[
				'start_datetime' => $start->modify( '+1 hour' )->format( DATE_RFC3339 ),
				'end_datetime'   => $start->modify( '+2 hours' )->format( DATE_RFC3339 ),
			],
			$holder_id,
			false
			);
		$this->assertIsArray( $updated );
		$this->assertSame( $start->modify( '+1 hour' )->format( DATE_RFC3339 ), $updated['start_datetime'] );
		Fields::update_for_post( $room_id, 'maximum_duration_minutes', 30 );
		$denied = $this->service->create_booking( $payload, $holder_id );
		$this->assertSame( 'rondo_room_duration_invalid', $denied->get_error_code() );
		get_userdata( $holder_id )->remove_role( 'rondo_bestuur' );
		$denied = $this->service->update_booking( $booking['id'], [ 'purpose' => 'Geen bestuursrol meer' ], $holder_id, false );
		$this->assertSame( 'rondo_room_closed', $denied->get_error_code() );
	}

	public function test_opening_hours_exception_cannot_be_forged_or_borrowed_from_the_holder(): void {
		$holder_id = $this->createRondoUser();
		get_userdata( $holder_id )->add_role( 'rondo_bestuur' );
		$start   = current_datetime()->modify( '+1 day' )->setTime( 20, 0 );
		$room_id = $this->create_room();
		Fields::update_for_post(
			$room_id,
			'opening_hours',
			[
				[
					'day'        => (int) $start->format( 'N' ),
					'start_time' => '09:00',
					'end_time'   => '17:00',
				],
			]
			);
		$payload = [
			'room_id'                      => $room_id,
			'start_datetime'               => $start->format( DATE_RFC3339 ),
			'end_datetime'                 => $start->modify( '+1 hour' )->format( DATE_RFC3339 ),
			'purpose'                      => 'Avondoverleg',
			'booking_context_type'         => 'board',
			'holder_user_id'               => $holder_id,
			'override_opening_hours'       => true,
			'can_book_rooms_outside_hours' => true,
		];
		$server  = $this->bootRestControllers( [ Rooms::class, \Rondo\REST\UserSettings::class ] );
		foreach ( [ 'rondo_user', 'rondo_accommodatiebeheerder', 'administrator' ] as $role ) {
			$actor_id = self::factory()->user->create( [ 'role' => $role ] );
			wp_set_current_user( $actor_id );
			$this->assertFalse( $this->dispatch( $server, 'GET', '/rondo/v1/user/me' )->get_data()['can_book_rooms_outside_hours'] );
			$request = new WP_REST_Request( 'POST', $role === 'rondo_user' ? '/rondo/v1/rooms/bookings' : '/rondo/v1/rooms/manage/bookings' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $payload ) );
			$response = $server->dispatch( $request );
			$this->assertSame( 409, $response->get_status(), $role );
			$this->assertSame( 'rondo_room_closed', $response->get_data()['code'] );
		}
	}

	public function test_board_extension_outside_hours_preserves_conflicts_limits_and_current_role_checks(): void {
		$holder_id = $this->createRondoUser();
		$user      = get_userdata( $holder_id );
		$user->add_role( 'rondo_bestuur' );
		$room_id = $this->create_room();
		$now     = current_datetime();
		$start   = $now->setTime( (int) $now->format( 'H' ), (int) floor( (int) $now->format( 'i' ) / 15 ) * 15 );
		$end     = $start->modify( '+30 minutes' );
		Fields::update_for_post(
			$room_id,
			'opening_hours',
			[
				[
					'day'        => (int) $now->modify( '+1 day' )->format( 'N' ),
					'start_time' => '09:00',
					'end_time'   => '17:00',
				],
			]
			);
		$payload = [
			'room_id'              => $room_id,
			'start_datetime'       => $start->format( DATE_RFC3339 ),
			'end_datetime'         => $end->format( DATE_RFC3339 ),
			'purpose'              => 'Actief overleg',
			'booking_context_type' => 'board',
			'holder_user_id'       => $holder_id,
		];
		$booking = $this->service->create_booking( $payload, $holder_id, true );
		$this->assertIsArray( $booking );
		$user->remove_role( 'rondo_bestuur' );
		$denied = $this->service->extend_booking( $booking['id'], $holder_id );
		$this->assertSame( 'rondo_room_extension_limit', $denied->get_error_code() );
		$user->add_role( 'rondo_bestuur' );
		$following = $this->service->create_booking(
			array_merge(
			$payload,
			[
				'start_datetime' => $end->format( DATE_RFC3339 ),
				'end_datetime'   => $end->modify( '+1 hour' )->format( DATE_RFC3339 ),
			]
			),
			$holder_id,
			true
			);
		$this->assertIsArray( $following );
		$denied = $this->service->extend_booking( $booking['id'], $holder_id );
		$this->assertSame( 'rondo_room_conflict', $denied->get_error_code() );
		$this->assertIsArray( $this->service->cancel_booking( $following['id'], $holder_id, 'Test vrijgave', true ) );
		$this->assertIsArray( $this->service->extend_booking( $booking['id'], $holder_id ) );
		Fields::update_for_post( $room_id, 'maximum_duration_minutes', 30 );
		$denied = $this->service->extend_booking( $booking['id'], $holder_id );
		$this->assertSame( 'rondo_room_extension_limit', $denied->get_error_code() );
	}

	public function test_blank_entity_type_uses_the_linked_commission_type(): void {
		$holder_id    = $this->createRondoUser();
		$commissie_id = self::factory()->post->create(
			[
				'post_type'   => 'commissie',
				'post_status' => 'publish',
				'post_title'  => 'Ledenadministratie',
			]
		);
		$this->link_user_with_roles( $holder_id, [ $this->position( $commissie_id, '', 'Voorzitter' ) ] );

		$contexts = BookingEligibility::for_user( $holder_id );

		$this->assertCount( 1, $contexts );
		$this->assertSame( 'commissie', $contexts[0]['type'] );
		$this->assertSame( $commissie_id, $contexts[0]['commissie_id'] );
	}

	public function test_accommodation_role_can_operate_but_cannot_permanently_delete_bookings(): void {
		$manager_id   = self::factory()->user->create( [ 'role' => 'rondo_accommodatiebeheerder' ] );
		$capabilities = PostTypes::capability_map( BookingService::BOOKING_POST_TYPE );

		$this->assertTrue( user_can( $manager_id, 'accommodatiebeheer' ) );
		$this->assertTrue( user_can( $manager_id, $capabilities['edit_posts'] ) );
		$this->assertFalse( user_can( $manager_id, $capabilities['delete_posts'] ) );
	}

	public function test_player_position_does_not_qualify_and_manager_cannot_bypass_it(): void {
		$holder_id = $this->createRondoUser();
		$team_id   = $this->createOrganization( [ 'post_title' => 'AWC O12-1' ] );
		$this->link_user_with_roles( $holder_id, [ $this->position( $team_id, 'team', VolunteerStatus::get_player_roles()[0] ) ] );
		$this->assertSame( [], BookingEligibility::for_user( $holder_id ) );

		$times  = $this->future_times();
		$result = $this->service->create_booking(
			[
				'room_id'              => $this->create_room(),
				'start_datetime'       => $times['start'],
				'end_datetime'         => $times['end'],
				'purpose'              => 'Onbevoegd overleg',
				'holder_user_id'       => $holder_id,
				'booking_context_type' => 'age_group',
				'age_group_key'        => 'O12',
			],
			self::factory()->user->create( [ 'role' => 'administrator' ] ),
			true
		);

		$this->assertWPError( $result );
		$this->assertSame( 'rondo_room_context_forbidden', $result->get_error_code() );
	}

	public function test_team_staff_gets_year_group_from_current_player_roster(): void {
		$holder_id = $this->createRondoUser();
		$team_id   = $this->createOrganization( [ 'post_title' => 'Naam zonder jaarlaag' ] );
		$this->link_user_with_roles( $holder_id, [ $this->position( $team_id, 'team', 'Trainer' ) ] );
		$player_id = $this->createPerson( [ 'post_title' => 'Speler' ], [ 'leeftijdsgroep' => 'Onder 12' ] );
		Fields::update_for_post( $player_id, 'work_history', [ $this->position( $team_id, 'team', VolunteerStatus::get_player_roles()[0] ) ] );

		$contexts = BookingEligibility::for_user( $holder_id );
		$this->assertCount( 1, $contexts );
		$this->assertSame( 'O12', $contexts[0]['age_group_key'] );
		$this->assertSame( 'O12 jaarlaagoverleg', $contexts[0]['label'] );
	}

	public function test_overlapping_booking_is_rejected_but_management_block_is_allowed_without_holder(): void {
		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$room_id  = $this->create_room();
		$times    = $this->future_times();
		$block    = [
			'room_id'        => $room_id,
			'start_datetime' => $times['start'],
			'end_datetime'   => $times['end'],
			'purpose'        => 'Onderhoud',
			'booking_type'   => 'management_block',
		];
		$created  = $this->service->create_booking( $block, $admin_id, true );
		$this->assertIsArray( $created );
		$this->assertSame( 0, $created['holder_user_id'] );

		$conflict = $this->service->create_booking( $block + [ 'purpose' => 'Tweede blokkade' ], $admin_id, true );
		$this->assertWPError( $conflict );
		$this->assertSame( 'rondo_room_conflict', $conflict->get_error_code() );
	}

	public function test_active_booking_extends_only_after_the_following_booking_is_cancelled(): void {
		$admin_id  = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$room_id   = $this->create_room();
		$current   = current_datetime();
		$start     = $current->setTime( (int) $current->format( 'H' ), (int) floor( (int) $current->format( 'i' ) / 15 ) * 15 );
		$end       = $start->modify( '+30 minutes' );
		$active    = $this->service->create_booking(
			[
				'room_id'        => $room_id,
				'start_datetime' => $start->modify( '-15 minutes' )->format( DATE_RFC3339 ),
				'end_datetime'   => $end->format( DATE_RFC3339 ),
				'purpose'        => 'Actieve blokkade',
				'booking_type'   => 'management_block',
			],
			$admin_id,
			true
		);
		$following = $this->service->create_booking(
			[
				'room_id'        => $room_id,
				'start_datetime' => $end->format( DATE_RFC3339 ),
				'end_datetime'   => $end->modify( '+30 minutes' )->format( DATE_RFC3339 ),
				'purpose'        => 'Volgende blokkade',
				'booking_type'   => 'management_block',
			],
			$admin_id,
			true
		);

		$this->assertIsArray( $active );
		$this->assertIsArray( $following );
		$blocked = $this->service->extend_booking( $active['id'], $admin_id );
		$this->assertWPError( $blocked );
		$this->assertSame( 'rondo_room_conflict', $blocked->get_error_code() );
		$this->assertIsArray( $this->service->cancel_booking( $following['id'], $admin_id, 'Ruimte vrijgegeven', true ) );
		$extended = $this->service->extend_booking( $active['id'], $admin_id );
		$this->assertIsArray( $extended );
		$this->assertNotEmpty( $extended['extended_until'] );
	}

	public function test_controlled_display_only_allows_booking_holder_to_join(): void {
		$server       = $this->bootRestControllers( [ Narrowcasting::class ] );
		$device_token = 'room-presentation-device-token';
		$display_id   = self::factory()->post->create(
			[
				'post_type'   => 'rondo_display',
				'post_status' => 'publish',
				'post_title'  => 'Scherm bestuurskamer',
			]
		);
		Fields::update_many_for_post(
			$display_id,
			[
				'device_id'            => 'rondo-pi-room-001',
				'device_secret_hash'   => hash_hmac( 'sha256', $device_token, wp_salt( 'auth' ) ),
				'pairing_status'       => 'paired',
				'presentation_enabled' => true,
			]
		);
		$room_id      = $this->create_room( $display_id );
		$holder_id    = $this->createRondoUser();
		$commissie_id = self::factory()->post->create(
			[
				'post_type'   => 'commissie',
				'post_status' => 'publish',
				'post_title'  => 'Bestuur',
			]
		);
		$this->link_user_with_roles( $holder_id, [ $this->position( $commissie_id, 'commissie', 'Bestuurslid' ) ] );
		$current = current_datetime();
		$now     = $current->setTime( (int) $current->format( 'H' ), (int) floor( (int) $current->format( 'i' ) / 15 ) * 15 );
		$this->assertIsArray(
			$this->service->create_booking(
				[
					'room_id'              => $room_id,
					'start_datetime'       => $now->modify( '-15 minutes' )->format( DATE_RFC3339 ),
					'end_datetime'         => $now->modify( '+45 minutes' )->format( DATE_RFC3339 ),
					'purpose'              => 'Bestuursoverleg',
					'holder_user_id'       => $holder_id,
					'booking_context_type' => 'commissie',
					'commissie_id'         => $commissie_id,
				],
				self::factory()->user->create( [ 'role' => 'administrator' ] ),
				true
			)
		);

		wp_set_current_user( 0 );
		$session = $this->dispatch(
			$server,
			'POST',
			'/rondo/v1/narrowcasting/devices/me/presentation/session',
			[],
			[ 'X-Rondo-Device-Token' => $device_token ]
		);
		$this->assertSame( 200, $session->get_status() );
		$this->assertSame( 'Bestuurskamer', $session->get_data()['room_name'] );

		wp_set_current_user( $this->createRondoUser() );
		$denied = $this->dispatch( $server, 'POST', '/rondo/v1/narrowcasting/presentation/join', [ 'code' => $session->get_data()['code'] ] );
		$this->assertSame( 403, $denied->get_status() );

		wp_set_current_user( $holder_id );
		$joined = $this->dispatch( $server, 'POST', '/rondo/v1/narrowcasting/presentation/join', [ 'code' => $session->get_data()['code'] ] );
		$this->assertSame( 200, $joined->get_status() );
		$this->assertSame( 'Bestuurskamer', $joined->get_data()['room_name'] );
		$this->assertNotEmpty( $joined->get_data()['entitlement_ends_at'] );
	}

	public function test_rest_routes_keep_booking_details_private_and_manager_routes_capability_gated(): void {
		$server       = $this->bootRestControllers( [ Rooms::class ] );
		$holder_id    = $this->createRondoUser();
		$commissie_id = self::factory()->post->create(
			[
				'post_type'   => 'commissie',
				'post_status' => 'publish',
				'post_title'  => 'Toernooicommissie',
			]
		);
		$this->link_user_with_roles( $holder_id, [ $this->position( $commissie_id, 'commissie', 'Coördinator' ) ] );
		$times   = $this->future_times();
		$booking = $this->service->create_booking(
			[
				'room_id'              => $this->create_room(),
				'start_datetime'       => $times['start'],
				'end_datetime'         => $times['end'],
				'purpose'              => 'Toernooiplanning',
				'private_notes'        => 'Alleen voor de organisatie',
				'booking_context_type' => 'commissie',
				'commissie_id'         => $commissie_id,
			],
			$holder_id
		);
		$this->assertIsArray( $booking );

		wp_set_current_user( $this->createRondoUser() );
		$availability = $this->dispatch(
			$server,
			'GET',
			'/rondo/v1/rooms/availability',
			[
				'start' => $times['start'],
				'end'   => ( new \DateTimeImmutable( $times['end'] ) )->modify( '+1 hour' )->format( DATE_RFC3339 ),
			]
		);
		$this->assertSame( 200, $availability->get_status() );
		$this->assertArrayNotHasKey( 'holder_name', $availability->get_data()[0] );
		$this->assertSame( 403, $this->dispatch( $server, 'GET', '/rondo/v1/rooms/bookings/' . $booking['id'] )->get_status() );
		$this->assertSame(
			403,
			$this->dispatch(
			$server,
			'GET',
			'/rondo/v1/rooms/manage/bookings',
			[
				'start' => $times['start'],
				'end'   => $times['end'],
			]
			)->get_status()
			);

		wp_set_current_user( $holder_id );
		$own = $this->dispatch( $server, 'GET', '/rondo/v1/rooms/bookings/' . $booking['id'] );
		$this->assertSame( 200, $own->get_status() );
		$this->assertSame( 'Alleen voor de organisatie', $own->get_data()['private_notes'] );
	}

	public function test_number_of_queries_does_not_grow_with_old_bookings(): void {
		$display_id = self::factory()->post->create( [ 'post_type' => 'rondo_display' ] );
		$room_id    = $this->create_room( $display_id );
		$admin_id   = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$start      = current_datetime()->modify( '+1 day' )->setTime( 10, 0 );
		$block      = $this->block( $room_id, $start, $start->modify( '+1 hour' ) );
		$this->assertIsArray( $this->service->create_booking( $block, $admin_id, true ) );

		$reads  = [
			'availability' => fn() => $this->assertCount( 1, $this->service->availability( $start->setTime( 0, 0 ), $start->modify( '+1 day' )->setTime( 0, 0 ) ) ),
			'mine'         => fn() => $this->assertSame( [], $this->service->bookings_between( $start->modify( '-10 years' ), $start->modify( '+10 years' ), $admin_id ) ),
			'display'      => fn() => $this->assertFalse( $this->service->presentation_entitlement_for_display( $display_id )['allowed'] ),
			'conflict'     => fn() => $this->assertWPError( $this->service->create_booking( $block, $admin_id, true ) ),
		];
		$before = array_map( [ $this, 'count_queries' ], $reads );
		for ( $days = 2; $days < 14; $days++ ) {
			$this->store_booking( $room_id, $start->modify( "-$days days" ), $start->modify( "-$days days +1 hour" ) );
		}
		$this->assertSame( $before, array_map( [ $this, 'count_queries' ], $reads ) );
	}

	/** @dataProvider overlap_cases */
	public function test_period_reads_keep_exact_boundaries( array $booking, array $period, bool $overlaps ): void {
		$this->use_amsterdam_time();
		$booking += [ 2 => '' ];
		$id       = $this->store_booking(
			$this->create_room(),
			new \DateTimeImmutable( $booking[0], wp_timezone() ),
			new \DateTimeImmutable( $booking[1], wp_timezone() ),
			[ 'extended_until' => $booking[2] ]
		);
		$found    = $this->service->bookings_between( new \DateTimeImmutable( $period[0] ), new \DateTimeImmutable( $period[1] ) );
		$this->assertSame( $overlaps ? [ $id ] : [], array_column( $found, 'id' ) );
	}

	/** Bookings are in club time; periods carry their own timezone. */
	public static function overlap_cases(): array {
		$day    = [ '2027-06-10T00:00:00+02:00', '2027-06-11T00:00:00+02:00' ];
		$spring = [ '2027-03-28T00:00:00+01:00', '2027-03-29T00:00:00+02:00' ];
		$autumn = [ '2027-10-31T00:00:00+02:00', '2027-11-01T00:00:00+01:00' ];
		return [
			'ends when the day starts'         => [ [ '2027-06-09 23:00:00', '2027-06-10 00:00:00' ], $day, false ],
			'ends just after the day starts'   => [ [ '2027-06-09 23:00:00', '2027-06-10 00:05:00' ], $day, true ],
			'starts just before the day ends'  => [ [ '2027-06-10 23:55:00', '2027-06-11 01:00:00' ], $day, true ],
			'starts when the day ends'         => [ [ '2027-06-11 00:00:00', '2027-06-11 01:00:00' ], $day, false ],
			'starts and ends at midnight'      => [ [ '2027-06-10 00:00:00', '2027-06-11 00:00:00' ], $day, true ],
			'covers several days'              => [ [ '2027-06-07 10:00:00', '2027-06-14 10:00:00' ], $day, true ],
			'extended into the day'            => [ [ '2027-06-09 21:00:00', '2027-06-09 23:00:00', '2027-06-10 01:00:00' ], $day, true ],
			'extended until the day starts'    => [ [ '2027-06-09 21:00:00', '2027-06-09 23:00:00', '2027-06-10 00:00:00' ], $day, false ],
			'period in another timezone'       => [ [ '2027-06-10 00:00:00', '2027-06-10 01:00:00' ], [ '2027-06-09T22:30:00Z', '2027-06-09T22:45:00Z' ], true ],
			'after a period in another zone'   => [ [ '2027-06-10 01:00:00', '2027-06-10 02:00:00' ], [ '2027-06-09T22:30:00Z', '2027-06-09T23:00:00Z' ], false ],
			'spring: ends when the day starts' => [ [ '2027-03-27 23:00:00', '2027-03-28 00:00:00' ], $spring, false ],
			'spring: over the clock change'    => [ [ '2027-03-28 01:30:00', '2027-03-28 03:30:00' ], $spring, true ],
			'spring: last hour'                => [ [ '2027-03-28 23:00:00', '2027-03-29 00:00:00' ], $spring, true ],
			'spring: starts when the day ends' => [ [ '2027-03-29 00:00:00', '2027-03-29 01:00:00' ], $spring, false ],
			'spring: before the change'        => [ [ '2027-03-28 03:00:00', '2027-03-28 04:00:00' ], [ '2027-03-28T00:00:00Z', '2027-03-28T01:00:00Z' ], false ],
			'autumn: ends when the day starts' => [ [ '2027-10-30 23:00:00', '2027-10-31 00:00:00' ], $autumn, false ],
			'autumn: over the clock change'    => [ [ '2027-10-31 01:30:00', '2027-10-31 03:30:00' ], $autumn, true ],
			'autumn: last hour'                => [ [ '2027-10-31 23:00:00', '2027-11-01 00:00:00' ], $autumn, true ],
			'autumn: starts when the day ends' => [ [ '2027-11-01 00:00:00', '2027-11-01 01:00:00' ], $autumn, false ],
			'autumn: second 02:30'             => [ [ '2027-10-31 01:00:00', '2027-10-31 03:00:00' ], [ '2027-10-31T01:30:00Z', '2027-10-31T01:45:00Z' ], true ],
		];
	}

	/** @dataProvider conflict_cases */
	public function test_conflicts_cover_buffers_extensions_and_clock_changes( array $existing, array $wanted, int $buffer, bool $conflicts ): void {
		$this->use_amsterdam_time();
		$zone    = wp_timezone();
		$room_id = $this->create_room();
		Fields::update_for_post( $room_id, 'changeover_buffer_minutes', $buffer );
		$this->store_booking(
			$room_id,
			new \DateTimeImmutable( $existing[0], $zone ),
			new \DateTimeImmutable( $existing[1], $zone ),
			[
				'extended_until' => $existing[2] ?? '',
				'status'         => $existing[3] ?? 'confirmed',
			]
		);
		$block  = $this->block( $room_id, new \DateTimeImmutable( $wanted[0], $zone ), new \DateTimeImmutable( $wanted[1], $zone ) );
		$admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$other  = $this->service->create_booking( [ 'room_id' => $this->create_room() ] + $block, $admin, true );
		$result = $this->service->create_booking( $block, $admin, true );
		$this->assertIsArray( $other, 'Another room is never in the way.' );
		$this->assertSame( $conflicts ? 'rondo_room_conflict' : '', is_wp_error( $result ) ? $result->get_error_code() : '' );

		// Moving a booking to this time gives the same answer.
		if ( $conflicts ) {
			$moved = $this->service->update_booking( $other['id'], [ 'room_id' => $room_id ], $admin, true );
			$this->assertWPError( $moved );
			$this->assertSame( 'rondo_room_conflict', $moved->get_error_code() );
		}
	}

	public static function conflict_cases(): array {
		return [
			'back to back at midnight'          => [ [ '2027-06-09 22:00:00', '2027-06-10 00:00:00' ], [ '2027-06-10 00:00:00', '2027-06-10 01:00:00' ], 0, false ],
			'buffer reaches the previous day'   => [ [ '2027-06-09 22:00:00', '2027-06-10 00:00:00' ], [ '2027-06-10 00:00:00', '2027-06-10 01:00:00' ], 15, true ],
			'buffer ends the day before'        => [ [ '2027-06-09 22:00:00', '2027-06-09 23:45:00' ], [ '2027-06-10 00:00:00', '2027-06-10 01:00:00' ], 30, true ],
			'buffer reaches the next day'       => [ [ '2027-06-11 00:00:00', '2027-06-11 01:00:00' ], [ '2027-06-10 22:00:00', '2027-06-10 23:45:00' ], 30, true ],
			'buffer is exactly free'            => [ [ '2027-06-11 00:00:00', '2027-06-11 01:00:00' ], [ '2027-06-10 22:00:00', '2027-06-10 23:30:00' ], 30, false ],
			'buffer of more than a day'         => [ [ '2027-06-08 10:00:00', '2027-06-08 11:00:00' ], [ '2027-06-10 08:00:00', '2027-06-10 09:00:00' ], 2880, true ],
			'inside a booking of several days'  => [ [ '2027-06-07 10:00:00', '2027-06-14 10:00:00' ], [ '2027-06-10 10:00:00', '2027-06-10 11:00:00' ], 0, true ],
			'extended past midnight'            => [ [ '2027-06-09 21:00:00', '2027-06-09 23:00:00', '2027-06-10 01:00:00' ], [ '2027-06-10 00:30:00', '2027-06-10 02:00:00' ], 0, true ],
			'cancelled'                         => [ [ '2027-06-10 10:00:00', '2027-06-10 11:00:00', '', 'cancelled' ], [ '2027-06-10 10:00:00', '2027-06-10 11:00:00' ], 0, false ],
			'over the spring clock change'      => [ [ '2027-03-28 01:30:00', '2027-03-28 03:30:00' ], [ '2027-03-28 03:15:00', '2027-03-28 04:00:00' ], 0, true ],
			'after the spring clock change'     => [ [ '2027-03-28 01:00:00', '2027-03-28 03:00:00' ], [ '2027-03-28 03:00:00', '2027-03-28 04:00:00' ], 0, false ],
			'buffer over the autumn change'     => [ [ '2027-10-30 22:00:00', '2027-10-31 00:00:00' ], [ '2027-10-31 03:00:00', '2027-10-31 04:00:00' ], 245, true ],
			'buffer just free over that change' => [ [ '2027-10-30 22:00:00', '2027-10-31 00:00:00' ], [ '2027-10-31 03:00:00', '2027-10-31 04:00:00' ], 240, false ],
		];
	}

	public function test_conflict_check_sees_a_booking_made_while_waiting_for_the_lock(): void {
		global $wpdb;
		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$room_id  = $this->create_room();
		$start    = current_datetime()->modify( '+1 day' )->setTime( 10, 0 );
		$first    = $this->block( $room_id, $start, $start->modify( '+1 hour' ) );
		$this->assertIsArray( $this->service->create_booking( $first, $admin_id, true ) );
		// This refused request leaves a cached answer for the whole day behind.
		$this->assertWPError( $this->service->create_booking( $first, $admin_id, true ) );

		// Another process books the afternoon; the caches of this one do not notice.
		$afternoon = $start->setTime( 15, 0 );
		$wpdb->insert(
			$wpdb->posts,
			[
				'post_type'   => BookingService::BOOKING_POST_TYPE,
				'post_status' => 'publish',
				'post_date'   => current_time( 'mysql' ),
			]
		);
		$other_id = $wpdb->insert_id;
		foreach (
			[
				'room_id'        => $room_id,
				'status'         => 'confirmed',
				'start_datetime' => $afternoon->format( 'Y-m-d H:i:s' ),
				'end_datetime'   => $afternoon->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ),
			] as $key => $value
		) {
			$wpdb->insert(
				$wpdb->postmeta,
				[
					'post_id'    => $other_id,
					'meta_key'   => $key,
					'meta_value' => $value,
				]
			);
		}

		$denied = $this->service->create_booking( $this->block( $room_id, $afternoon, $afternoon->modify( '+1 hour' ) ), $admin_id, true );
		$this->assertWPError( $denied );
		$this->assertSame( 'rondo_room_conflict', $denied->get_error_code() );
	}

	/** @dataProvider display_cases */
	public function test_display_access_follows_the_current_booking( string $start, string $end, string $extended, array $fields, bool $allowed ): void {
		$display_id = self::factory()->post->create( [ 'post_type' => 'rondo_display' ] );
		$room_id    = $this->create_room( $display_id );
		Fields::update_for_post( $room_id, 'access_before_minutes', 15 );
		$now = current_datetime();
		$this->store_booking(
			$room_id,
			$now->modify( $start ),
			$now->modify( $end ),
			$fields + [ 'extended_until' => $extended ? $now->modify( $extended )->format( 'Y-m-d H:i:s' ) : '' ]
		);
		$this->assertSame( $allowed, $this->service->presentation_entitlement_for_display( $display_id )['allowed'] );
	}

	public static function display_cases(): array {
		return [
			'running'                    => [ '-30 minutes', '+30 minutes', '', [], true ],
			'running for days'           => [ '-3 days', '+3 days', '', [], true ],
			'within the access window'   => [ '+10 minutes', '+1 hour', '', [], true ],
			'starts later'               => [ '+3 hours', '+4 hours', '', [], false ],
			'started early by a manager' => [ '+3 hours', '+4 hours', '', [ 'presentation_override' => 'force_on' ], true ],
			'early start, days ahead'    => [ '+3 days', '+4 days', '', [ 'presentation_override' => 'force_on' ], true ],
			'extended'                   => [ '-2 days', '-1 day', '+30 minutes', [], true ],
			'just ended'                 => [ '-1 hour', '-1 minute', '', [], false ],
			'cancelled'                  => [ '-30 minutes', '+30 minutes', '', [ 'status' => 'cancelled' ], false ],
			'stopped by a manager'       => [ '-30 minutes', '+30 minutes', '', [ 'presentation_override' => 'force_off' ], false ],
		];
	}

	private function use_amsterdam_time(): void {
		update_option( 'timezone_string', 'Europe/Amsterdam' );
	}

	private function count_queries( callable $callback ): int {
		global $wpdb;
		wp_cache_flush();
		$before = (int) $wpdb->num_queries;
		$callback();
		return (int) $wpdb->num_queries - $before;
	}

	private function block( int $room_id, \DateTimeImmutable $start, \DateTimeImmutable $end ): array {
		return [
			'room_id'        => $room_id,
			'start_datetime' => $start->format( DATE_RFC3339 ),
			'end_datetime'   => $end->format( DATE_RFC3339 ),
			'purpose'        => 'Blokkade',
			'booking_type'   => 'management_block',
		];
	}

	/** Store a booking without the checks that a new booking has to pass. */
	private function store_booking( int $room_id, \DateTimeImmutable $start, \DateTimeImmutable $end, array $fields = [] ): int {
		$id = self::factory()->post->create( [ 'post_type' => BookingService::BOOKING_POST_TYPE ] );
		Fields::update_many_for_post(
			$id,
			$fields + [
				'room_id'        => $room_id,
				'start_datetime' => $start->format( 'Y-m-d H:i:s' ),
				'end_datetime'   => $end->format( 'Y-m-d H:i:s' ),
				'booking_type'   => 'management_block',
				'status'         => 'confirmed',
			]
		);
		return $id;
	}

	private function create_room( int $display_id = 0 ): int {
		$result = $this->service->save_room(
			[
				'name'                    => 'Bestuurskamer',
				'display_id'              => $display_id,
				'presentation_controlled' => $display_id > 0,
				'opening_hours'           => array_map(
					static fn( int $day ): array => [
						'day'        => $day,
						'start_time' => '00:00',
						'end_time'   => '23:59',
					],
					range( 1, 7 )
				),
			],
		);
		$this->assertIsArray( $result );
		return $result['id'];
	}

	private function link_user_with_roles( int $user_id, array $roles ): int {
		$person_id = $this->createPerson( [ 'post_title' => get_userdata( $user_id )->display_name ] );
		Fields::update_for_post( $person_id, 'work_history', $roles );
		update_user_meta( $user_id, 'rondo_linked_person_id', $person_id );
		return $person_id;
	}

	private function position( int $entity_id, string $entity_type, string $job_title ): array {
		return [
			'team'        => $entity_id,
			'entity_type' => $entity_type,
			'job_title'   => $job_title,
			'start_date'  => '2020-01-01',
			'end_date'    => '',
			'is_current'  => true,
		];
	}

	private function future_times(): array {
		$start = current_datetime()->modify( '+1 day' )->setTime( 10, 0 );
		return [
			'start' => $start->format( DATE_RFC3339 ),
			'end'   => $start->modify( '+1 hour' )->format( DATE_RFC3339 ),
		];
	}

	private function dispatch( \WP_REST_Server $server, string $method, string $route, array $params = [], array $headers = [] ): \WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );
		if ( $method === 'GET' ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		return $server->dispatch( $request );
	}
}
