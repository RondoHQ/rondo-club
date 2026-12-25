<?php

namespace Tests\Wpunit;

use Rondo\REST\MemberShifts;
use Rondo\Fields\Fields;
use Rondo\Volunteer\ShiftEmailScheduler;
use Tests\Support\RondoTestCase;
use WP_REST_Request;

/**
 * Coordinator-side assignment: putting someone on a shift on their behalf.
 *
 * The member-facing rules are not relaxed for coordinators — a coordinator
 * records an agreement, they do not override policy — so the certificate, pool
 * and capacity refusals are asserted here as well as in the member flow.
 */
class ShiftAssignmentByCoordinatorTest extends RondoTestCase {

	private int $shift_id;
	private int $person_id;
	private int $dienst_type_id;

	protected function set_up(): void {
		parent::set_up();

		$this->bootRestControllers( [ MemberShifts::class ] );

		$this->dienst_type_id = self::factory()->post->create(
			[
				'post_type'   => 'dienst_type',
				'post_status' => 'publish',
				'post_title'  => 'Kantinedienst',
			]
		);

		$this->shift_id  = $this->create_shift( '+14 days', 2 );
		$this->person_id = $this->createPerson(
			[ 'post_title' => 'Jan Jansen' ],
			[
				'first_name' => 'Jan',
				'last_name'  => 'Jansen',
				'email_1'    => 'jan@example.com',
				'type-lid'   => 'Senior',
			]
		);
	}

	private function create_shift( string $offset, int $capacity, string $status = 'open' ): int {
		$shift_id = self::factory()->post->create(
			[
				'post_type'   => 'dienst_shift',
				'post_status' => 'publish',
				'post_title'  => 'Kantinedienst',
			]
		);

		$start = gmdate( 'Y-m-d H:i:s', strtotime( $offset . ' 10:00' ) );
		$end   = gmdate( 'Y-m-d H:i:s', strtotime( $offset . ' 14:00' ) );

		update_post_meta( $shift_id, 'dienst_type_id', $this->dienst_type_id );
		update_post_meta( $shift_id, 'start_datetime', $start );
		update_post_meta( $shift_id, 'end_datetime', $end );
		update_post_meta( $shift_id, 'capacity', $capacity );
		update_post_meta( $shift_id, 'status', $status );
		update_post_meta( $shift_id, 'assigned_persons', [] );

		return $shift_id;
	}

	private function as_coordinator(): int {
		$user_id = self::factory()->user->create( [ 'role' => 'rondo_vrijwilligers' ] );
		wp_set_current_user( $user_id );
		return $user_id;
	}

	private function add_assignee( int $shift_id, int $person_id, array $extra = [] ) {
		$request = new WP_REST_Request( 'POST', '/rondo/v1/shifts/' . $shift_id . '/assignees' );
		$request->set_param( 'person_id', $person_id );
		foreach ( $extra as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	public function test_no_show_note_is_private_and_reversible_without_removing_signup(): void {
		$shift = $this->create_shift( '-1 day', 2, 'voltooid' );
		update_post_meta( $shift, 'assigned_persons', [ $this->person_id ] );
		$mark              = new WP_REST_Request( 'POST', "/rondo/v1/shifts/$shift/no-show" );
		$mark['person_id'] = $this->person_id;
		$mark['note']      = '<b>Gebeld</b>, geen antwoord.';
		$list              = new WP_REST_Request( 'GET', '/rondo/v1/shifts/no-shows' );
		$editor            = new WP_REST_Request( 'GET', "/wp/v2/dienst-shifts/$shift" );
		$member            = $this->createRondoUser();
		wp_set_current_user( $member );
		$this->assertSame( 403, rest_do_request( $mark )->get_status() );
		$this->assertSame( 403, rest_do_request( $list )->get_status() );
		$this->as_coordinator();
		$this->assertTrue( rest_do_request( $editor )->get_data()['can_mark_no_show'] );
		$this->assertSame( 200, rest_do_request( $mark )->get_status() );
		$this->assertSame( 409, rest_do_request( $mark )->get_status() );
		$rows = rest_do_request( $list )->get_data();
		$this->assertCount( 1, $rows );
		$this->assertSame( $this->person_id, $rows[0]['person_id'] );
		$this->assertSame( 'Gebeld, geen antwoord.', $rows[0]['note'] );
		$this->assertSame( $rows[0]['note'], rest_do_request( $editor )->get_data()['no_shows'][ $this->person_id ] );
		wp_set_current_user( $member );
		$this->assertArrayNotHasKey( 'no_shows', rest_do_request( $editor )->get_data() );
		$this->as_coordinator();
		$mark['revert'] = true;
		$this->assertSame( 200, rest_do_request( $mark )->get_status() );
		$this->assertSame( [], rest_do_request( $list )->get_data() );
		$this->assertSame( [ $this->person_id ], \Rondo\Volunteer\ShiftAssignments::person_ids( $shift ) );
	}

	public function test_no_show_requires_a_current_or_recent_shift_and_an_assignment(): void {
		$this->as_coordinator();
		foreach ( [ [ '+1 day', 'open', 400 ], [ '-1 day', 'geannuleerd', 400 ], [ '-5 days', 'voltooid', 410 ] ] as [ $day, $status, $expected ] ) {
			$shift = $this->create_shift( $day, 1, $status );
			update_post_meta( $shift, 'assigned_persons', [ $this->person_id ] );
			$request              = new WP_REST_Request( 'POST', "/rondo/v1/shifts/$shift/no-show" );
			$request['person_id'] = $this->person_id;
			$this->assertSame( $expected, rest_do_request( $request )->get_status() );
		}
		$shift                = $this->create_shift( '-1 day', 1, 'voltooid' );
		$request              = new WP_REST_Request( 'POST', "/rondo/v1/shifts/$shift/no-show" );
		$request['person_id'] = $this->person_id;
		$this->assertSame( 'person_not_assigned', rest_do_request( $request )->get_data()['code'] );
	}

	public function test_coordinator_can_assign_a_member(): void {
		$user_id  = $this->as_coordinator();
		$response = $this->add_assignee( $this->shift_id, $this->person_id );

		$this->assertSame( 200, $response->get_status() );

		$assigned = array_map( 'intval', (array) get_post_meta( $this->shift_id, 'assigned_persons', true ) );
		$this->assertSame( [ $this->person_id ], $assigned );

		// The member keeps a signup timestamp, so they can still cancel.
		$this->assertGreaterThan( 0, (int) get_post_meta( $this->shift_id, '_shift_signup_at_' . $this->person_id, true ) );
		// And the audit trail records who arranged it.
		$this->assertSame(
			$user_id,
			(int) get_post_meta( $this->shift_id, '_shift_assigned_by_' . $this->person_id, true )
		);
	}

	public function test_plain_member_may_not_assign_anyone(): void {
		wp_set_current_user( $this->createRondoUser() );

		$this->assertSame( 403, $this->add_assignee( $this->shift_id, $this->person_id )->get_status() );
	}

	/** A volunteer coordinator can edit times on a shift created by another user. */
	public function test_coordinator_can_update_another_authors_shift_times(): void {
		update_option( 'timezone_string', 'Europe/Amsterdam' );

		$other_author = self::factory()->user->create( [ 'role' => 'rondo_user' ] );
		wp_update_post(
			[
				'ID'          => $this->shift_id,
				'post_author' => $other_author,
			]
		);

		$this->as_coordinator();
		$this->assertTrue( current_user_can( 'edit_post', $this->shift_id ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/dienst-shifts/' . $this->shift_id );
		$request->set_param(
			'fields',
			[
				'start_datetime' => '2026-08-30T08:45:00+02:00',
				'end_datetime'   => '2026-08-30T11:45:00+02:00',
			]
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( '2026-08-30 08:45:00', get_post_meta( $this->shift_id, 'start_datetime', true ) );
		$this->assertSame( '2026-08-30 11:45:00', get_post_meta( $this->shift_id, 'end_datetime', true ) );
		$this->assertSame( '2026-08-30T08:45:00+02:00', $response->get_data()['fields']['start_datetime'] );
		$this->assertSame( '2026-08-30T11:45:00+02:00', $response->get_data()['fields']['end_datetime'] );
	}

	public function test_assigning_twice_is_idempotent(): void {
		$this->as_coordinator();

		$this->add_assignee( $this->shift_id, $this->person_id );
		$second = $this->add_assignee( $this->shift_id, $this->person_id );

		$this->assertSame( 200, $second->get_status() );
		$this->assertTrue( $second->get_data()['already_assigned'] );
		$this->assertCount( 1, (array) get_post_meta( $this->shift_id, 'assigned_persons', true ) );
	}

	public function test_capacity_is_enforced_and_flips_status_to_vol(): void {
		$this->as_coordinator();

		$second_person = $this->createPerson( [ 'post_title' => 'Piet Pietersen' ], [ 'first_name' => 'Piet' ] );
		$third_person  = $this->createPerson( [ 'post_title' => 'Kees Keizer' ], [ 'first_name' => 'Kees' ] );

		$this->add_assignee( $this->shift_id, $this->person_id );
		$filling = $this->add_assignee( $this->shift_id, $second_person );

		$this->assertSame( 200, $filling->get_status() );
		$this->assertSame( 'vol', get_post_meta( $this->shift_id, 'status', true ) );

		$overflow = $this->add_assignee( $this->shift_id, $third_person );
		$this->assertSame( 409, $overflow->get_status() );
		$this->assertSame( 'shift_full', $overflow->as_error()->get_error_code() );
	}

	public function test_certificates_are_not_waived_for_coordinators(): void {
		update_post_meta( $this->dienst_type_id, 'iva_required', true );
		$this->as_coordinator();

		$response = $this->add_assignee( $this->shift_id, $this->person_id );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'iva_required', $response->as_error()->get_error_code() );
	}

	public function test_iva_waiver_on_the_shift_still_applies(): void {
		update_post_meta( $this->dienst_type_id, 'iva_required', true );
		update_post_meta( $this->shift_id, 'iva_waived', true );
		$this->as_coordinator();

		$this->assertSame( 200, $this->add_assignee( $this->shift_id, $this->person_id )->get_status() );
	}

	public function test_past_and_closed_shifts_are_refused(): void {
		$this->as_coordinator();

		$past = $this->create_shift( '-3 days', 2 );
		$this->assertSame( 409, $this->add_assignee( $past, $this->person_id )->get_status() );

		$cancelled = $this->create_shift( '+10 days', 2, 'geannuleerd' );
		$this->assertSame( 409, $this->add_assignee( $cancelled, $this->person_id )->get_status() );

		$completed = $this->create_shift( '+10 days', 2, 'voltooid' );
		$this->assertSame( 409, $this->add_assignee( $completed, $this->person_id )->get_status() );
	}

	public function test_retroactive_helper_counts_above_capacity_without_mail_or_current_certificates(): void {
		$user_id = $this->as_coordinator();
		$past    = $this->create_shift( '-3 days', 1, 'voltooid' );
		$first   = $this->createPerson( [ 'post_title' => 'Eerder ingepland' ] );
		update_post_meta( $past, 'assigned_persons', [ $first ] );
		update_post_meta( $past, 'template_id', 123 );
		update_post_meta( $this->dienst_type_id, 'vog_required', true );
		update_post_meta( $this->dienst_type_id, 'iva_required', true );
		update_post_meta( $this->dienst_type_id, 'required_pool', 999 );
		update_post_meta( $this->dienst_type_id, '_rondo_seed_key', 'kantine_bar' );
		$unit       = [
			'unit_id'        => 'speler:' . $this->person_id,
			'kind'           => 'speler',
			'person_ids'     => [ $this->person_id ],
			'required_count' => 2,
		];
		$season     = \Rondo\Fees\SeasonKey::current( substr( get_post_meta( $past, 'start_datetime', true ), 0, 10 ) );
		$calculator = new \Rondo\Volunteer\VolunteerObligationCalculator();
		$this->assertSame( 0, $calculator->progress_for_unit( $unit, $season )['completed_count'] );
		$mail_calls = 0;
		$trap       = static function ( $result ) use ( &$mail_calls ) {
			++$mail_calls;
			return true;
		};
		add_filter( 'pre_wp_mail', $trap );
		try {
			$response = $this->add_assignee( $past, $this->person_id, [ 'retroactive' => true ] );
		} finally {
			remove_filter( 'pre_wp_mail', $trap );
		}
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( 0, $mail_calls );
		$this->assertSame( [ $first, $this->person_id ], \Rondo\Volunteer\ShiftAssignments::person_ids( $past ) );
		$this->assertSame( 1, (int) get_post_meta( $past, 'capacity', true ) );
		$this->assertSame( 'voltooid', get_post_meta( $past, 'status', true ) );
		$this->assertSame( 123, (int) get_post_meta( $past, 'template_id', true ) );
		$this->assertEmpty( get_post_meta( $past, '_shift_customized', true ) );
		$this->assertSame( $user_id, (int) get_post_meta( $past, '_shift_assigned_by_' . $this->person_id, true ) );
		$this->assertFalse( $response->get_data()['notification']['queued'] );
		$this->assertSame( '', get_post_meta( $past, '_shift_signup_at_' . $this->person_id, true ) );
		$this->assertFalse( wp_next_scheduled( ShiftEmailScheduler::SIGNUP_CONFIRMATION_CRON_HOOK, [ $this->person_id ] ) );
		$this->assertSame( 1, $calculator->progress_for_unit( $unit, $season )['completed_count'] );
		$staffing = \Rondo\Twelve\Activity::staffing( substr( get_post_meta( $past, 'start_datetime', true ), 0, 10 ) );
		$this->assertSame( 2, $staffing['11']['min'] );
		$this->assertSame( 2, $staffing['11']['max'] );
		$get = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/dienst-shifts/' . $past ) );
		$this->assertSame( [ $this->person_id ], $get->get_data()['retroactive_person_ids'] );
		$this->assertTrue( $get->get_data()['can_record_attendance'] );
	}

	public function test_retroactive_registration_requires_finished_published_non_cancelled_shift(): void {
		$this->as_coordinator();
		$running = $this->create_shift( '-1 day', 2 );
		update_post_meta( $running, 'end_datetime', current_datetime()->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ) );
		$cancelled        = $this->create_shift( '-3 days', 2, 'geannuleerd' );
		$future_completed = $this->create_shift( '+3 days', 2, 'voltooid' );
		$draft            = $this->create_shift( '-3 days', 2 );
		wp_update_post(
			[
				'ID'          => $draft,
				'post_status' => 'draft',
			]
			);
		$invalid = $this->create_shift( '-3 days', 2 );
		delete_post_meta( $invalid, 'end_datetime' );
		foreach ( [ $this->shift_id, $running, $cancelled, $future_completed, $draft, $invalid ] as $shift ) {
			$this->assertSame( 409, $this->add_assignee( $shift, $this->person_id, [ 'retroactive' => true ] )->get_status() );
			$this->assertSame( [], \Rondo\Volunteer\ShiftAssignments::person_ids( $shift ) );
		}
	}

	public function test_retroactive_registration_is_manager_only_and_does_not_relax_future_signups(): void {
		$past = $this->create_shift( '-3 days', 2, 'voltooid' );
		wp_set_current_user( $this->createRondoUser() );
		$this->assertSame( 403, $this->add_assignee( $past, $this->person_id, [ 'retroactive' => true ] )->get_status() );
		$this->as_coordinator();
		update_post_meta( $this->dienst_type_id, 'iva_required', true );
		$this->assertSame( 403, $this->add_assignee( $this->shift_id, $this->person_id )->get_status() );
		$request = new WP_REST_Request( 'GET', '/rondo/v1/shifts/' . $past . '/assignable-people' );
		$request->set_param( 'search', 'Jan' );
		$people = rest_get_server()->dispatch( $request )->get_data()['people'];
		$this->assertFalse( array_column( $people, null, 'id' )[ $this->person_id ]['blocked'] );
	}

	public function test_retroactive_retry_preserves_existing_signup_and_no_show(): void {
		$this->as_coordinator();
		$past = $this->create_shift( '-3 days', 1 );
		$this->assertSame( 200, $this->add_assignee( $past, $this->person_id, [ 'retroactive' => true ] )->get_status() );
		$at    = get_post_meta( $past, '_shift_retroactive_at_' . $this->person_id, true );
		$again = $this->add_assignee( $past, $this->person_id, [ 'retroactive' => true ] );
		$this->assertTrue( $again->get_data()['already_assigned'] );
		$this->assertSame( 'voltooid', get_post_meta( $past, 'status', true ) );
		$this->assertSame( $at, get_post_meta( $past, '_shift_retroactive_at_' . $this->person_id, true ) );
		$this->assertCount( 1, get_post_meta( $past, '_shift_attendance_log', false ) );
		$original = $this->create_shift( '-5 days', 1, 'voltooid' );
		update_post_meta( $original, 'assigned_persons', [ $this->person_id ] );
		update_post_meta( $original, '_no_show_' . $this->person_id, true );
		update_post_meta( $original, '_shift_assignment_mode_' . $this->person_id, 'assigned' );
		$again = $this->add_assignee( $original, $this->person_id, [ 'retroactive' => true ] );
		$this->assertTrue( $again->get_data()['already_assigned'] );
		$this->assertEmpty( get_post_meta( $original, '_shift_retroactive_at_' . $this->person_id, true ) );
		$this->assertSame( 'assigned', get_post_meta( $original, '_shift_assignment_mode_' . $this->person_id, true ) );
		$this->assertTrue( (bool) get_post_meta( $original, '_no_show_' . $this->person_id, true ) );
	}

	public function test_retroactive_correction_removes_only_new_helper_without_mail_and_keeps_audit(): void {
		$this->as_coordinator();
		$past  = $this->create_shift( '-3 days', 1, 'voltooid' );
		$first = $this->createPerson( [ 'post_title' => 'Eerder ingepland' ] );
		update_post_meta( $past, 'assigned_persons', [ $first ] );
		$this->add_assignee( $past, $this->person_id, [ 'retroactive' => true ] );
		$request  = new WP_REST_Request( 'DELETE', '/rondo/v1/shifts/' . $past . '/assignees/' . $this->person_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['retroactive'] );
		$this->assertArrayNotHasKey( 'notification', $response->get_data() );
		$this->assertSame( [ $first ], \Rondo\Volunteer\ShiftAssignments::person_ids( $past ) );
		$this->assertSame( 'voltooid', get_post_meta( $past, 'status', true ) );
		$this->assertEmpty( get_post_meta( $past, '_shift_retroactive_at_' . $this->person_id, true ) );
		$this->assertSame( [ 'added', 'removed' ], array_column( get_post_meta( $past, '_shift_attendance_log', false ), 'action' ) );
		$request = new WP_REST_Request( 'DELETE', '/rondo/v1/shifts/' . $past . '/assignees/' . $first );
		$this->assertSame( 409, rest_get_server()->dispatch( $request )->get_status() );
	}

	public function test_overlap_warns_once_then_proceeds_when_forced(): void {
		$this->as_coordinator();

		$this->add_assignee( $this->shift_id, $this->person_id );

		// Same window, different shift.
		$overlapping = $this->create_shift( '+14 days', 2 );

		$warned = $this->add_assignee( $overlapping, $this->person_id );
		$this->assertSame( 409, $warned->get_status() );
		$this->assertSame( 'overlap_warning', $warned->as_error()->get_error_code() );

		$forced = $this->add_assignee( $overlapping, $this->person_id, [ 'force_overlap' => true ] );
		$this->assertSame( 200, $forced->get_status() );
	}

	public function test_missing_email_is_reported_rather_than_silently_ignored(): void {
		$this->as_coordinator();
		$no_email = $this->createPerson( [ 'post_title' => 'Geen Mail' ], [ 'first_name' => 'Geen' ] );

		$response = $this->add_assignee( $this->shift_id, $no_email );

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['notification']['queued'] );
		$this->assertSame( 'no_email', $response->get_data()['notification']['reason'] );
	}

	public function test_assigning_does_not_detach_the_shift_from_its_template(): void {
		$template_id = self::factory()->post->create(
			[
				'post_type'   => 'shift_template',
				'post_status' => 'publish',
			]
		);
		update_post_meta( $this->shift_id, 'template_id', $template_id );

		$this->as_coordinator();
		$this->add_assignee( $this->shift_id, $this->person_id );

		$this->assertSame(
			'',
			(string) get_post_meta( $this->shift_id, '_shift_customized', true ),
			'a coordinator assignment must not count as a manual edit of the shift'
		);
	}

	public function test_removing_an_assignee_clears_the_audit_meta(): void {
		$this->as_coordinator();
		$this->add_assignee( $this->shift_id, $this->person_id );

		$request = new WP_REST_Request(
			'DELETE',
			'/rondo/v1/shifts/' . $this->shift_id . '/assignees/' . $this->person_id
		);
		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );

		$this->assertSame( '', (string) get_post_meta( $this->shift_id, '_shift_assigned_by_' . $this->person_id, true ) );
		$this->assertSame( 'open', get_post_meta( $this->shift_id, 'status', true ) );
	}

	/** The generic REST route must not be a second, unguarded way in. */
	public function test_writing_assigned_persons_directly_is_refused(): void {
		$this->as_coordinator();

		// Send the complete editor payload so the 403 proves the assignment guard,
		// rather than unrelated field validation, produced the response.
		$request = new WP_REST_Request( 'POST', '/wp/v2/dienst-shifts/' . $this->shift_id );
		$request->set_param(
			'fields',
			[
				'dienst_type_id'   => $this->dienst_type_id,
				'start_datetime'   => (string) get_post_meta( $this->shift_id, 'start_datetime', true ),
				'end_datetime'     => (string) get_post_meta( $this->shift_id, 'end_datetime', true ),
				'status'           => 'open',
				'capacity'         => 2,
				'assigned_persons' => [ $this->person_id ],
			]
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'rondo_use_assignee_endpoint', $response->as_error()->get_error_code() );
		$this->assertSame( [], (array) get_post_meta( $this->shift_id, 'assigned_persons', true ) );
	}

	/**
	 * Relationship IDs may arrive as strings over REST, and the shift editor
	 * round-trips the whole canonical fields object. Comparing raw values would
	 * refuse that unchanged round-trip and break every ordinary shift edit.
	 */
	public function test_unchanged_assigned_persons_may_ride_along_as_strings(): void {
		$this->as_coordinator();
		$this->add_assignee( $this->shift_id, $this->person_id );

		$request = new WP_REST_Request( 'POST', '/wp/v2/dienst-shifts/' . $this->shift_id );
		$request->set_param(
			'fields',
			[
				// What the editor actually sends back, required fields included.
				'dienst_type_id'   => $this->dienst_type_id,
				'start_datetime'   => wp_date( DATE_RFC3339, strtotime( (string) get_post_meta( $this->shift_id, 'start_datetime', true ) ) ),
				'end_datetime'     => wp_date( DATE_RFC3339, strtotime( (string) get_post_meta( $this->shift_id, 'end_datetime', true ) ) ),
				'status'           => 'open',
				'capacity'         => 2,
				// Unchanged, but string-typed as relationship IDs can be over REST.
				'assigned_persons' => [ (string) $this->person_id ],
				'notes'            => 'Bijgewerkte notitie',
			]
		);

		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
	}

	public function test_assignable_people_reports_block_reasons_instead_of_hiding(): void {
		update_post_meta( $this->dienst_type_id, 'iva_required', true );
		$this->as_coordinator();

		$request = new WP_REST_Request( 'GET', '/rondo/v1/shifts/' . $this->shift_id . '/assignable-people' );
		$request->set_param( 'search', 'Jansen' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$people = $response->get_data()['people'];
		$match  = array_values( array_filter( $people, fn( $p ) => $p['id'] === $this->person_id ) );

		$this->assertNotEmpty( $match, 'a blocked person must still be listed' );
		$this->assertTrue( $match[0]['blocked'] );
		$this->assertNotEmpty( $match[0]['block_reason'] );
	}

	/** Every match is read in the loop, so the matches have to be fetched together. */
	public function test_assignable_people_query_count_does_not_grow_with_matches(): void {
		$this->as_coordinator();
		$assigned = $this->create_matching_person( 'Anna' );
		$deceased = $this->create_matching_person( 'Bert', [ 'datum_overlijden' => '20260101' ] );
		update_post_meta( $this->shift_id, 'assigned_persons', [ $assigned ] );

		[ $few_queries, $few ] = $this->search_assignable_with_cold_cache( 'Zoekmans' );
		$this->assertSame(
			[
				$this->assignable_row( $assigned, 'Anna Zoekmans', true ),
				$this->assignable_row( $deceased, 'Bert Zoekmans', false, 'geen actief lid' ),
			],
			$few
		);

		$expected = $few;
		foreach ( [ 'Cor', 'Dirk', 'Emma', 'Fien', 'Gijs', 'Hans', 'Iris', 'Joop' ] as $first_name ) {
			$expected[] = $this->assignable_row( $this->create_matching_person( $first_name ), $first_name . ' Zoekmans', false );
		}

		[ $many_queries, $many ] = $this->search_assignable_with_cold_cache( 'Zoekmans' );
		$this->assertSame( $expected, $many );
		$this->assertSame( $few_queries, $many_queries, 'Ten matches must not take more queries than two.' );
	}

	private function create_matching_person( string $first_name, array $meta = [] ): int {
		return $this->createPerson(
			[ 'post_title' => $first_name . ' Zoekmans' ],
			array_merge(
				[
					'first_name'     => $first_name,
					'last_name'      => 'Zoekmans',
					'type-lid'       => 'Senior',
					'leeftijdsgroep' => 'Senioren',
				],
				$meta
			)
		);
	}

	private function assignable_row( int $id, string $name, bool $already_assigned, ?string $block_reason = null ): array {
		return [
			'id'               => $id,
			'name'             => $name,
			'leeftijdsgroep'   => 'Senioren',
			'already_assigned' => $already_assigned,
			'blocked'          => $block_reason !== null,
			'block_reason'     => $block_reason,
		];
	}

	/** @return array{0:int,1:array} Number of queries and the people returned. */
	private function search_assignable_with_cold_cache( string $search ): array {
		global $wpdb;

		$request = new WP_REST_Request( 'GET', '/rondo/v1/shifts/' . $this->shift_id . '/assignable-people' );
		$request->set_param( 'search', $search );

		wp_cache_flush();
		$before   = (int) $wpdb->num_queries;
		$response = rest_get_server()->dispatch( $request );
		$queries  = (int) $wpdb->num_queries - $before;

		$this->assertSame( 200, $response->get_status() );

		return [ $queries, $response->get_data()['people'] ];
	}

	public function test_duty_assignment_can_cancel_early_but_has_no_last_minute_signup_grace(): void {
		foreach ( [ 14, 35 ] as $days ) {
			$this->as_coordinator();
			$shift_id = $this->create_shift( '+' . $days . ' days', 2 );
			$response = $this->add_assignee( $shift_id, $this->person_id, [ 'assignment_mode' => 'assigned' ] );
			$this->assertSame( 200, $response->get_status() );
			$member = $this->createRondoUser();
			update_user_meta( $member, 'rondo_linked_person_id', $this->person_id );
			wp_set_current_user( $member );
			$mine = rest_do_request( new WP_REST_Request( 'GET', '/rondo/v1/my-shifts' ) )->get_data()['shifts'];
			$rows = array_values( array_filter( $mine, static fn( $row ) => $row['id'] === $shift_id ) );
			$this->assertTrue( $rows[0]['is_duty_assigned'] );
			$this->assertSame( $days > 21, $rows[0]['can_cancel'] );
			$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'POST', '/rondo/v1/shifts/' . $shift_id . '/signup' ) )->get_status() );
			$cancel = rest_do_request( new WP_REST_Request( 'POST', '/rondo/v1/shifts/' . $shift_id . '/cancel' ) );
			if ( $days > 21 ) {
				$this->assertSame( 200, $cancel->get_status() );
				$this->assertEmpty( get_post_meta( $shift_id, 'assigned_persons', true ) );
				$this->assertNotEmpty( get_post_meta( $shift_id, '_shift_declined_' . $this->person_id, true ) );
			} else {
				$this->assertSame( 409, $cancel->get_status() );
				$this->assertSame( 'shift_assignment_required', $cancel->get_data()['code'] );
				$this->assertSame( [ $this->person_id ], get_post_meta( $shift_id, 'assigned_persons', true ) );
			}
		}
	}

	public function test_regular_indeling_keeps_cancellation_rights_and_cannot_be_silently_converted(): void {
		$this->as_coordinator();
		$this->add_assignee( $this->shift_id, $this->person_id );
		$retry = $this->add_assignee( $this->shift_id, $this->person_id, [ 'assignment_mode' => 'assigned' ] );
		$this->assertSame( 'signup', $retry->get_data()['assignment_mode'] );
		$member = $this->createRondoUser();
		update_user_meta( $member, 'rondo_linked_person_id', $this->person_id );
		wp_set_current_user( $member );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'POST', '/rondo/v1/shifts/' . $this->shift_id . '/cancel' ) )->get_status() );
	}

	public function test_coordinator_can_remove_a_duty_and_readd_without_a_lock_or_stale_email(): void {
		$this->as_coordinator();
		$this->add_assignee( $this->shift_id, $this->person_id, [ 'assignment_mode' => 'assigned' ] );
		$remove = rest_do_request( new WP_REST_Request( 'DELETE', '/rondo/v1/shifts/' . $this->shift_id . '/assignees/' . $this->person_id ) );
		$this->assertSame( 200, $remove->get_status() );
		$this->assertSame( '', get_post_meta( $this->shift_id, '_shift_assignment_mode_' . $this->person_id, true ) );
		$this->assertSame( 0, ( new ShiftEmailScheduler() )->send_signup_confirmation( $this->person_id ) );
		$this->add_assignee( $this->shift_id, $this->person_id );
		$this->assertSame( 'signup', get_post_meta( $this->shift_id, '_shift_assignment_mode_' . $this->person_id, true ) );
	}

	public function test_duty_mode_is_validated_and_requires_coordinator_permission(): void {
		$this->as_coordinator();
		$this->assertSame( 400, $this->add_assignee( $this->shift_id, $this->person_id, [ 'assignment_mode' => 'invalid' ] )->get_status() );
		wp_set_current_user( $this->createRondoUser() );
		$this->assertSame( 403, $this->add_assignee( $this->shift_id, $this->person_id, [ 'assignment_mode' => 'assigned' ] )->get_status() );
		$this->assertSame( [], get_post_meta( $this->shift_id, 'assigned_persons', true ) );
	}

	public function test_assignment_mail_fields_roundtrip_with_native_storage_and_permissions(): void {
		$this->as_coordinator();
		$request = new WP_REST_Request( 'POST', '/wp/v2/dienst-types/' . $this->dienst_type_id );
		$request->set_param(
			'fields',
			[
				'assignment_email_subject' => 'Dienst {dienst}',
				'assignment_email_body'    => "Hoi {naam},\n\nRegel vervanging.",
			]
			);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'Dienst {dienst}', $response->get_data()['fields']['assignment_email_subject'] );
		$this->assertSame( "Hoi {naam},\n\nRegel vervanging.", get_post_meta( $this->dienst_type_id, 'assignment_email_body', true ) );
		$this->assertSame( 'field_dienst_type_assignment_email_body', get_post_meta( $this->dienst_type_id, '_assignment_email_body', true ) );
		wp_set_current_user( $this->createRondoUser() );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_mixed_signup_and_duty_mails_use_separate_templates_and_retry_only_failures(): void {
		$this->as_coordinator();
		$this->add_assignee( $this->shift_id, $this->person_id, [ 'assignment_mode' => 'assigned' ] );
		$regular = $this->create_shift( '+15 days', 2 );
		$this->add_assignee( $regular, $this->person_id );
		Fields::update_for_post( $this->dienst_type_id, 'assignment_email_subject', 'Toegewezen: {dienst}' );
		Fields::update_for_post( $this->dienst_type_id, 'assignment_email_body', "Hoi {naam},\n\nJe dienst is op {datum} van {tijd} tot {eindtijd}. <script>test</script>" );

		$mail = [];
		$fail = true;
		add_filter(
			'pre_wp_mail',
			static function ( $result, $atts ) use ( &$mail, &$fail ) {
				$atts['calendar'] = file_get_contents( $atts['attachments'][0] );
				$mail[]           = $atts;
				return ! ( $fail && str_starts_with( $atts['subject'], 'Toegewezen:' ) );
			},
			10,
			2
			);
		wp_clear_scheduled_hook( ShiftEmailScheduler::SIGNUP_CONFIRMATION_CRON_HOOK, [ $this->person_id ] );
		$scheduler = new ShiftEmailScheduler();
		$this->assertSame( 1, $scheduler->send_signup_confirmation( $this->person_id ) );
		$this->assertCount( 2, $mail );
		$this->assertSame( 'Toegewezen: Kantinedienst', $mail[0]['subject'] );
		$this->assertStringContainsString( 'Hoi Jan,', $mail[0]['message'] );
		$this->assertStringNotContainsString( '<script>', $mail[0]['message'] );
		$this->assertStringNotContainsString( '{datum}', $mail[0]['message'] );
		$this->assertSame( 1, substr_count( $mail[0]['calendar'], 'BEGIN:VEVENT' ) );
		$this->assertSame( 1, substr_count( $mail[1]['calendar'], 'BEGIN:VEVENT' ) );
		$this->assertStringStartsWith( 'Bevestiging:', $mail[1]['subject'] );
		$this->assertStringContainsString( 'Je aanmelding is bevestigd', $mail[1]['message'] );
		$this->assertSame( '', get_post_meta( $this->shift_id, '_shift_email_assignment_sent_' . $this->person_id, true ) );
		$this->assertGreaterThanOrEqual( time() + 14 * MINUTE_IN_SECONDS, wp_next_scheduled( ShiftEmailScheduler::SIGNUP_CONFIRMATION_CRON_HOOK, [ $this->person_id ] ) );

		$fail = false;
		$this->assertSame( 1, $scheduler->send_signup_confirmation( $this->person_id ) );
		$this->assertCount( 3, $mail );
		$this->assertNotEmpty( get_post_meta( $this->shift_id, '_shift_email_assignment_sent_' . $this->person_id, true ) );
		$this->assertSame( 0, $scheduler->send_signup_confirmation( $this->person_id ) );
		$this->assertCount( 3, $mail );
	}

	public function test_assignment_mail_defaults_explain_responsibility_and_cancellation_discards_notice(): void {
		$this->as_coordinator();
		$this->add_assignee( $this->shift_id, $this->person_id, [ 'assignment_mode' => 'assigned' ] );
		Fields::update_for_post( $this->dienst_type_id, 'assignment_email_body', '' );
		$mail = [];
		add_filter(
			'pre_wp_mail',
			static function ( $result, $atts ) use ( &$mail ) {
				$mail[] = $atts;
				return true;
			},
			10,
			2
			);
		$this->assertSame( 1, ( new ShiftEmailScheduler() )->send_signup_confirmation( $this->person_id ) );
		$this->assertStringStartsWith( 'Dienst toegewezen:', $mail[0]['subject'] );
		$this->assertStringContainsString( 'eindverantwoordelijk', $mail[0]['message'] );
		$this->assertStringContainsString( 'accommodatiemanager', $mail[0]['message'] );
		$this->assertStringContainsString( 'Zelf afmelden', $mail[0]['message'] );

		$cancelled = $this->create_shift( '+15 days', 2 );
		$this->add_assignee( $cancelled, $this->person_id, [ 'assignment_mode' => 'assigned' ] );
		update_post_meta( $cancelled, 'status', 'geannuleerd' );
		$this->assertSame( 0, ( new ShiftEmailScheduler() )->send_signup_confirmation( $this->person_id ) );
		$this->assertCount( 1, $mail );
	}

	public function test_assignment_mail_names_current_companions_in_default_and_custom_templates_once(): void {
		$this->as_coordinator();
		$other = $this->createPerson(
			[ 'post_title' => 'Bram & Co' ],
			[
				'first_name' => 'Bram & Co',
				'email_1'    => 'bram@example.org',
			]
			);
		$this->assertSame( 200, $this->add_assignee( $this->shift_id, $this->person_id, [ 'assignment_mode' => 'assigned' ] )->get_status() );
		$this->assertSame( 200, $this->add_assignee( $this->shift_id, $other, [ 'assignment_mode' => 'assigned' ] )->get_status() );
		$mail = [];
		add_filter(
			'pre_wp_mail',
			static function ( $result, $atts ) use ( &$mail ) {
				$mail[] = $atts;
				return true;
			},
			10,
			2
			);
		foreach ( [ '', 'Hoi {naam}, je bent ingedeeld.', 'Hoi {naam}, je werkt met {medevrijwilligers}.' ] as $template ) {
			Fields::update_for_post( $this->dienst_type_id, 'assignment_email_body', $template );
			ShiftEmailScheduler::queue_signup_confirmation( $this->person_id, $this->shift_id );
			$this->assertSame( 1, ( new ShiftEmailScheduler() )->send_signup_confirmation( $this->person_id ) );
			$message = end( $mail )['message'];
			$this->assertSame( 1, substr_count( html_entity_decode( wp_strip_all_tags( $message ) ), 'Bram & Co' ) );
			$this->assertStringNotContainsString( '{medevrijwilligers}', $message );
			$this->assertStringNotContainsString( 'bram@example.org', $message );
		}
	}

	public function test_assignment_mail_omits_companion_removed_before_delivery(): void {
		$this->as_coordinator();
		$other = $this->createPerson(
			[ 'post_title' => 'Removed Buddy' ],
			[
				'first_name' => 'Removed Buddy',
				'email_1'    => 'buddy@example.org',
			]
			);
		$this->add_assignee( $this->shift_id, $this->person_id, [ 'assignment_mode' => 'assigned' ] );
		$this->add_assignee( $this->shift_id, $other, [ 'assignment_mode' => 'assigned' ] );
		update_post_meta( $this->shift_id, 'assigned_persons', [ $this->person_id ] );
		$mail = [];
		add_filter(
			'pre_wp_mail',
			static function ( $result, $atts ) use ( &$mail ) {
				$mail[] = $atts;
				return true;
			},
			10,
			2
			);
		$this->assertSame( 1, ( new ShiftEmailScheduler() )->send_signup_confirmation( $this->person_id ) );
		$this->assertCount( 1, $mail );
		$this->assertStringNotContainsString( 'Removed Buddy', $mail[0]['message'] );
		$this->assertStringNotContainsString( 'samen ingedeeld', $mail[0]['message'] );
	}
}
