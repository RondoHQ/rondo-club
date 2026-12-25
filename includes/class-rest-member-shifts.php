<?php
/**
 * Member Shifts REST endpoints — the `/vrijwillig` surface from #4.
 *
 * Powers the self-service signup flow for logged-in members. Eligibility,
 * VOG/IVA hard-blocks and the overlap warning are all enforced server-side
 * so a frontend without these checks would still be safe.
 *
 * Endpoints:
 *   GET  /rondo/v1/my-shifts              — current user's assigned + completed shifts plus their counter
 *   GET  /rondo/v1/my-shifts/calendar     — downloadable iCalendar file for the current user's shifts
 *   GET  /rondo/v1/people/{id}/shifts      — person's active future shifts plus their two most recent past shifts
 *   GET  /rondo/v1/shifts/recent-signups   — 10 shifts with the most recent current signups
 *   GET  /rondo/v1/shifts/signups          — all shifts with current assignees
 *   GET  /rondo/v1/shifts/available       — open shifts the current user can sign up for
 *   POST /rondo/v1/shifts/{id}/signup     — add current user to a shift
 *   POST /rondo/v1/shifts/{id}/cancel     — remove current user from a shift (subject to cancellation rules)
 *
 * All endpoints resolve the calling user to their linked `person` via
 * `rondo_linked_person_id` user meta — matches the v30.0 provisioning convention.
 *
 * @package Rondo\REST
 */

namespace Rondo\REST;

use Rondo\Core\PostTitle;
use Rondo\Core\VolunteerStatus;
use Rondo\Fees\SeasonKey;
use Rondo\Fields\Fields;
use Rondo\Users\GuardianAccountService;
use Rondo\Volunteer\IvaStatus;
use Rondo\Volunteer\ShiftAssignments;
use Rondo\Volunteer\ShiftCancellationService;
use Rondo\Volunteer\ShiftSignupWindow;
use Rondo\Volunteer\ShiftEmailScheduler;
use Rondo\Volunteer\VolunteerEligibilityService;
use Rondo\Volunteer\VolunteerExemptionResolver;
use Rondo\Volunteer\VolunteerObligationCalculator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MemberShifts extends Base {

	use ShiftTransfers;

	/**
	 * Window (days ahead from "now") of available shifts to consider.
	 * Mirrors ShiftTemplateExpander::WINDOW_DAYS so nothing falls out of view.
	 */
	const AVAILABLE_WINDOW_DAYS = 93;

	/** Longest calendar range accepted by the API. */
	const CALENDAR_MAX_DAYS = 370;

	/** Members may cancel until this many days before a shift starts. */
	const CANCEL_DEADLINE_DAYS = 21;

	/** Grace period after signup for correcting an accidental click. */
	const CANCEL_GRACE_SECONDS = 30 * MINUTE_IN_SECONDS;

	/** Maximum time to wait for another write on the same shift. */
	const SHIFT_LOCK_TIMEOUT_SECONDS = 10;

	/** Locks older than this are treated as abandoned after a fatal request. */
	const SHIFT_LOCK_STALE_SECONDS = 15;

	/**
	 * Refresh one value from the persistent object cache.
	 *
	 * SiteGround's Memcached drop-in keeps a per-request runtime copy and only
	 * unsets it when a shared-cache delete succeeds. A waiter can therefore keep
	 * an old value after the lock owner has already deleted the shared key. The
	 * force flag bypasses that runtime copy without flushing unrelated caches.
	 *
	 * @param int|string $key   Cache key.
	 * @param string     $group Cache group.
	 */
	private function refresh_cache_value( $key, string $group ): void {
		wp_cache_get( $key, $group, true );
	}

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		add_filter( 'rest_prepare_dienst_shift', [ $this, 'add_assignee_display_names' ], 10, 2 );
		add_filter( 'rest_pre_insert_dienst_shift', [ $this, 'prevent_direct_assignee_writes' ], 10, 2 );
		add_filter( 'rest_pre_serve_request', [ $this, 'serve_my_shifts_calendar' ], 10, 4 );
	}

	/**
	 * Force assignment changes through the dedicated endpoints.
	 *
	 * `assigned_persons` is REST-writable, and writing it directly skips every
	 * rule that makes an assignment safe: capacity, certificates, the write lock,
	 * the signup timestamp the member needs in order to cancel, the confirmation
	 * mail, and the `vol` status flip. It also trips the template expander's
	 * manual-edit detection, permanently detaching a rolled-out shift from its
	 * sjabloon.
	 *
	 * Compares against stored values rather than rejecting the field's presence,
	 * so a client that round-trips an unchanged array keeps working. Both sides
	 * are normalised to int arrays first: native field relationship fields arrive as
	 * strings over REST, and `['5'] !== [5]` would refuse an unchanged payload.
	 *
	 * @param \stdClass|\WP_Error $prepared_post Prepared post object.
	 * @param \WP_REST_Request    $request       REST request.
	 * @return \stdClass|\WP_Error
	 */
	public function prevent_direct_assignee_writes( $prepared_post, \WP_REST_Request $request ) {
		if ( is_wp_error( $prepared_post ) || empty( $prepared_post->ID ) ) {
			return $prepared_post;
		}

		$fields    = \Rondo\Fields\RestFields::request_payload( $request, 'dienst_shift' );
		$meta      = $request->get_param( 'meta' );
		$submitted = null;

		if ( array_key_exists( 'assigned_persons', $fields ) ) {
			$submitted = $fields['assigned_persons'];
		} elseif ( is_array( $meta ) && array_key_exists( 'assigned_persons', $meta ) ) {
			$submitted = $meta['assigned_persons'];
		}

		if ( $submitted === null ) {
			return $prepared_post;
		}

		$normalise = static function ( $value ): array {
			return array_values( array_filter( array_map( 'intval', (array) $value ) ) );
		};

		$stored = $normalise( get_post_meta( (int) $prepared_post->ID, 'assigned_persons', true ) );
		if ( $normalise( $submitted ) === $stored ) {
			return $prepared_post;
		}

		return new \WP_Error(
			'rondo_use_assignee_endpoint',
			'Aanmeldingen wijzig je via de aanmeldingen van de inschrijftaak, niet door het veld rechtstreeks op te slaan.',
			[ 'status' => 403 ]
		);
	}

	/**
	 * Add temporary guardian names to the manager shift editor response.
	 */
	public function add_assignee_display_names( $response, $post ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data     = $response->get_data();
		$assigned = ShiftAssignments::person_ids( $post->ID );
		$names    = [];
		foreach ( $assigned as $person_id ) {
			$names[ $person_id ] = GuardianAccountService::display_name_for_person( $person_id );
		}
		$data['assigned_person_names']    = $names;
		$data['duty_assigned_person_ids'] = array_values( array_filter( $assigned, static fn( int $person_id ): bool => ShiftAssignments::is_duty_assignment( $post->ID, $person_id ) ) );
		$data['retroactive_person_ids']   = array_values( array_filter( $assigned, static fn( int $person_id ): bool => (bool) get_post_meta( $post->ID, '_shift_retroactive_at_' . $person_id, true ) ) );
		$data['can_record_attendance']    = $this->can_record_attendance( $post->ID );
		if ( $this->check_vrijwilligers_permission() ) {
			$data['no_shows']         = VolunteerObligationCalculator::no_shows( $post->ID );
			$data['can_mark_no_show'] = VolunteerObligationCalculator::no_show_window( $post->ID ) === true;
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		$response->set_data( $data );
		return $response;
	}

	/** Only load shifts with absence markers, newest first. */
	public function get_no_shows() {
		$shifts = get_posts(
			[
				'post_type'      => 'dienst_shift',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'meta_key'       => 'start_datetime',
				'orderby'        => 'meta_value',
				'order'          => 'DESC',
				'meta_query'     => [
					[
						'key'         => '^_no_show_[0-9]+$',
						'compare_key' => 'REGEXP',
						'compare'     => 'EXISTS',
					],
				],
			]
		);
		$rows   = [];
		foreach ( $shifts as $shift ) {
			if ( Fields::get_for_post( $shift->ID, 'status' ) === 'geannuleerd' && get_post_meta( $shift->ID, ShiftCancellationService::META_VARIANT, true ) !== ShiftCancellationService::VARIANT_CORRECTION ) {
				continue;
			}
			foreach ( VolunteerObligationCalculator::no_shows( $shift->ID ) as $id => $note ) {
				$rows[] = [
					'shift_id'       => $shift->ID,
					'title'          => PostTitle::plain( $shift->ID ),
					'start_datetime' => get_post_meta( $shift->ID, 'start_datetime', true ),
					'person_id'      => $id,
					'name'           => $this->sanitize_text( GuardianAccountService::display_name_for_person( $id ) ),
					'note'           => $note,
				];
			}
		}
		return new \WP_REST_Response( $rows, 200, [ 'Cache-Control' => 'private, no-store' ] );
	}

	/** Serialize absence changes with transfers and assignment edits. */
	public function mark_no_show( \WP_REST_Request $request ) {
		$shift_id  = (int) $request['id'];
		$person_id = (int) $request['person_id'];
		if ( get_post_type( $shift_id ) !== 'dienst_shift' || get_post_status( $shift_id ) !== 'publish' ) {
			return new \WP_Error( 'invalid_shift', 'Inschrijftaak bestaat niet.', [ 'status' => 404 ] );
		}
		return $this->with_shift_write_lock(
			$shift_id,
			function () use ( $shift_id, $person_id, $request ) {
				$result = [
					'shift_id'  => $shift_id,
					'person_id' => $person_id,
				];
				if ( $request['revert'] ) {
					if ( ! VolunteerObligationCalculator::unmark_no_show( $shift_id, $person_id ) ) {
						return new \WP_Error( 'no_show_missing', 'Geen no-show gevonden. Vernieuw de inschrijftaak.', [ 'status' => 409 ] );
					}
					return $result + [ 'reverted' => true ];
				}
				$saved = VolunteerObligationCalculator::mark_no_show( $shift_id, $person_id, get_current_user_id(), $request['note'] );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				do_action( 'rondo_volunteer_no_show_marked', $shift_id, $person_id, get_current_user_id() );
				return $result + [ 'marked' => true ];
			}
		);
	}

	/**
	 * Serialize writes to a shift's assigned-persons array.
	 *
	 * `assigned_persons` is a serialized WordPress meta value. Concurrent
	 * read-modify-write requests would otherwise overwrite each other. An
	 * autoload-disabled option gives us an atomic `add_option()` lock without a
	 * custom table and works independently of the configured object-cache backend.
	 *
	 * @param int      $shift_id Shift post ID.
	 * @param callable $callback Mutation to execute while holding the lock.
	 * @param int      $timeout_seconds Maximum lock wait; zero fails immediately for batch transfers.
	 * @return mixed Callback result or WP_Error when the lock stays busy.
	 */
	private function with_shift_write_lock( int $shift_id, callable $callback, int $timeout_seconds = self::SHIFT_LOCK_TIMEOUT_SECONDS ) {
		$lock_key = 'rondo_shift_write_lock_' . $shift_id;
		$deadline = microtime( true ) + $timeout_seconds;
		$token    = wp_generate_uuid4();

		do {
			// A request that already observed this option can retain that value in
			// its runtime cache after another PHP process releases the lock. Force
			// this request to consult the shared cache/database on every attempt.
			$this->refresh_cache_value( $lock_key, 'options' );

			$lock_value = [
				'token'      => $token,
				'created_at' => microtime( true ),
			];
			if ( add_option( $lock_key, $lock_value, '', false ) ) {
				try {
					// The request may have primed this shift's post-meta cache while
					// loading the available-shifts list before it waited for the lock.
					// Discard that snapshot so the mutation starts with the latest row.
					$this->refresh_cache_value( $shift_id, 'post_meta' );
					return $callback();
				} finally {
					$this->refresh_cache_value( $lock_key, 'options' );
					$current = get_option( $lock_key, [] );
					if ( is_array( $current ) && ( $current['token'] ?? '' ) === $token ) {
						delete_option( $lock_key );
					}
				}
			}

			$this->refresh_cache_value( $lock_key, 'options' );
			$current = get_option( $lock_key, [] );
			if (
				is_array( $current )
				&& isset( $current['created_at'], $current['token'] )
				&& (float) $current['created_at'] < microtime( true ) - self::SHIFT_LOCK_STALE_SECONDS
			) {
				$this->refresh_cache_value( $lock_key, 'options' );
				$latest = get_option( $lock_key, [] );
				if ( is_array( $latest ) && ( $latest['token'] ?? '' ) === $current['token'] ) {
					delete_option( $lock_key );
				}
			}

			usleep( 25000 );
		} while ( microtime( true ) < $deadline );

		return new \WP_Error(
			'shift_busy',
			'Deze inschrijftaak wordt op dit moment bijgewerkt. Probeer het opnieuw.',
			[ 'status' => 503 ]
		);
	}

	public function register_routes() {
		$this->register_shift_transfer_routes();
		// No-show endpoint (admin / coordinator only).
		register_rest_route(
			'rondo/v1',
			'/shifts/(?P<id>\d+)/no-show',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'mark_no_show' ],
				'permission_callback' => [ $this, 'check_vrijwilligers_permission' ],
				'args'                => [
					'id'        => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'person_id' => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'note'      => [
						'type'      => 'string',
						'maxLength' => 1000,
						'default'   => '',
					],
					'revert'    => [
						'type'     => 'boolean',
						'required' => false,
						'default'  => false,
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/no-shows',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_no_shows' ],
				'permission_callback' => [ $this, 'check_vrijwilligers_permission' ],
			]
		);

		register_rest_field(
			'dienst_shift',
			'cancellation',
			[
				'get_callback' => static function ( array $object ) {
					return ShiftCancellationService::details( (int) ( $object['id'] ?? 0 ) );
				},
				'schema'       => [
					'description' => 'Auditgegevens van een geannuleerde inschrijftaak.',
					'type'        => [ 'object', 'null' ],
					'context'     => [ 'view', 'edit' ],
					'readonly'    => true,
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/my-shifts',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_my_shifts' ],
				'permission_callback' => 'is_user_logged_in',
				'args'                => [
					'season' => [
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/my-shifts/calendar',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_my_shifts_calendar' ],
				'permission_callback' => 'is_user_logged_in',
			]
		);

		register_rest_route(
			'rondo/v1',
			'/people/(?P<person_id>\d+)/shifts',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_person_shifts' ],
				'permission_callback' => [ $this, 'check_person_access' ],
				'args'                => [
					'person_id' => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/available',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_available_shifts' ],
				'permission_callback' => 'is_user_logged_in',
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/recent-signups',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_recent_signups' ],
				'permission_callback' => [ $this, 'check_vrijwilligers_permission' ],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/signups',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_signups' ],
				'permission_callback' => [ $this, 'check_vrijwilligers_permission' ],
				'args'                => [
					'status' => [
						'required'          => false,
						'default'           => 'active',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => static fn( $value ): bool => in_array( $value, [ 'active', 'cancelled', 'all' ], true ),
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/calendar',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_shift_calendar' ],
				'permission_callback' => 'is_user_logged_in',
				'args'                => [
					'from'           => [
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'to'             => [
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'dienst_type_id' => [
						'required'          => false,
						'sanitize_callback' => 'absint',
					],
					'view'           => [
						'required'          => false,
						'default'           => 'signup',
						'sanitize_callback' => 'sanitize_key',
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/(?P<id>\d+)/signup',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'signup' ],
				'permission_callback' => 'is_user_logged_in',
				'args'                => [
					'id'            => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'force_overlap' => [
						'required' => false,
						'default'  => false,
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/(?P<id>\d+)/cancel',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'cancel' ],
				'permission_callback' => 'is_user_logged_in',
				'args'                => [
					'id' => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/(?P<id>\d+)/cancellation',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'cancel_shift' ],
				'permission_callback' => function () {
					return current_user_can( 'manage_options' ) || current_user_can( 'vrijwilligers' );
				},
				'args'                => [
					'id'                => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'correction_credit' => [ 'type' => 'boolean' ],
					'reason'            => [
						'required'          => false,
						'default'           => '',
						'sanitize_callback' => 'sanitize_textarea_field',
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/(?P<id>\d+)/assignees',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'add_assignee' ],
				'permission_callback' => [ $this, 'check_vrijwilligers_permission' ],
				'args'                => [
					'id'              => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'person_id'       => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'force_overlap'   => [
						'required' => false,
						'default'  => false,
					],
					'assignment_mode' => [
						'type'    => 'string',
						'default' => 'signup',
						'enum'    => [ 'signup', 'assigned' ],
					],
					'retroactive'     => [
						'type'    => 'boolean',
						'default' => false,
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/(?P<id>\d+)/assignable-people',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_assignable_people' ],
				'permission_callback' => [ $this, 'check_vrijwilligers_permission' ],
				'args'                => [
					'id'     => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'search' => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $param ) {
							return is_string( $param ) && mb_strlen( trim( $param ) ) >= 2;
						},
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/shifts/(?P<id>\d+)/assignees/(?P<person_id>\d+)',
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'remove_assignee' ],
				'permission_callback' => function () {
					return current_user_can( 'manage_options' ) || current_user_can( 'vrijwilligers' );
				},
				'args'                => [
					'id'        => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'person_id' => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);
	}

	/**
	 * Resolve the caller's linked person, or WP_Error.
	 */
	private function current_person_id(): int {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return 0;
		}
		return (int) get_user_meta( $user_id, 'rondo_linked_person_id', true );
	}

	public function get_my_shifts( \WP_REST_Request $request ) {
		$user_id   = get_current_user_id();
		$person_id = $this->current_person_id();
		if ( $person_id <= 0 ) {
			return new \WP_Error( 'no_person', 'Geen gekoppelde persoon gevonden voor dit account.', [ 'status' => 404 ] );
		}

		$season      = (string) ( $request->get_param( 'season' ) ?: SeasonKey::current() );
		$eligibility = new VolunteerEligibilityService();
		$calculator  = new VolunteerObligationCalculator();

		$pending_guardian = GuardianAccountService::pending_for_user( $user_id );
		$units            = $eligibility->get_eligible_units_for_person( $person_id, $season );
		if ( $pending_guardian && $pending_guardian['child_id'] === $person_id ) {
			$gezin_unit = $eligibility->get_gezin_unit_for_youth( $person_id, $season );
			$units      = $gezin_unit ? [ $gezin_unit ] : [];
		}
		$obligations = $units ? $calculator->decorate_units( $units, $season ) : [];
		$obligations = array_map(
			fn( array $obligation ): array => $this->add_unit_exemption( $obligation, $season ),
			$obligations
		);

		$shifts = $this->query_shifts_for_person( $person_id );

		return rest_ensure_response(
			[
				'person_id'      => $person_id,
				'season'         => $season,
				'obligations'    => $obligations,
				'exemption'      => $this->resolve_exemption_block( $person_id, $season ),
				'iva_status'     => IvaStatus::status( $person_id ),
				'iva_expires_at' => IvaStatus::expires_at( $person_id ),
				'shifts'         => $shifts,
				'identity'       => [
					'linked_person_name' => get_the_title( $person_id ),
					'is_youth'           => GuardianAccountService::is_youth_person( $person_id ),
					'pending_guardian'   => $pending_guardian,
				],
			]
		);
	}

	/**
	 * Build an iCalendar download for every non-cancelled shift assigned to the caller.
	 */
	public function get_my_shifts_calendar( \WP_REST_Request $request ) {
		$person_id = $this->current_person_id();
		if ( $person_id <= 0 ) {
			return new \WP_Error( 'no_person', 'Geen gekoppelde persoon gevonden voor dit account.', [ 'status' => 404 ] );
		}

		$shifts = [];
		foreach ( $this->query_shifts_for_person( $person_id, false, -1 ) as $shift ) {
			if ( $shift['status'] === 'geannuleerd' ) {
				continue;
			}

			try {
				$start = new \DateTimeImmutable( $shift['start_datetime'], wp_timezone() );
				$end   = new \DateTimeImmutable( $shift['end_datetime'], wp_timezone() );
			} catch ( \Exception $exception ) {
				continue;
			}

			$shifts[] = [
				'id'    => (int) $shift['id'],
				'title' => (string) ( $shift['dienst_type_name'] ?: $shift['title'] ),
				'start' => $start,
				'end'   => $end,
			];
		}

		$calendar = ShiftEmailScheduler::build_signup_calendar( $person_id, $shifts );
		return new \WP_REST_Response( $calendar, 200 );
	}

	/**
	 * Serve the calendar response without WordPress JSON encoding it.
	 *
	 * @param bool              $served  Whether the response was already served.
	 * @param \WP_REST_Response $result  REST response.
	 * @param \WP_REST_Request  $request REST request.
	 * @param \WP_REST_Server   $server  REST server.
	 */
	public function serve_my_shifts_calendar( $served, $result, $request, $server ): bool {
		if (
			$request->get_route() !== '/rondo/v1/my-shifts/calendar'
			|| ! $result instanceof \WP_REST_Response
			|| $result->get_status() !== 200
			|| ! is_string( $result->get_data() )
		) {
			return $served;
		}

		$calendar = $result->get_data();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="mijn-inschrijftaken.ics"' );
		header( 'Content-Length: ' . strlen( $calendar ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store, max-age=0' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- generated iCalendar text is escaped by ShiftEmailScheduler.
		echo $calendar;
		return true;
	}

	/**
	 * Return the active future shifts and two most recent past shifts for a person.
	 *
	 * This read-only profile response deliberately omits fellow-volunteer contact
	 * details and internal assignee IDs. Access follows the same person visibility
	 * rules as the rest of the person detail screen.
	 */
	public function get_person_shifts( \WP_REST_Request $request ) {
		$person_id = (int) $request->get_param( 'person_id' );
		$person    = get_post( $person_id );
		if ( ! $person || $person->post_type !== 'person' ) {
			return new \WP_Error( 'invalid_person', 'Persoon bestaat niet.', [ 'status' => 404 ] );
		}

		$season      = SeasonKey::current();
		$eligibility = new VolunteerEligibilityService();
		$units       = $eligibility->get_eligible_units_for_person( $person_id, $season );

		// A youth player has no personal duty, but their profile should still show
		// the shared family duty they trigger. This also preserves the multi-child
		// discount when the profile is opened from any member of the household.
		if ( empty( $units ) ) {
			$gezin_unit = $eligibility->get_gezin_unit_for_youth( $person_id, $season );
			$units      = $gezin_unit ? [ $gezin_unit ] : [];
		}

		$units       = ( new VolunteerObligationCalculator() )->decorate_units( $units, $season );
		$obligations = array_map(
			function ( array $obligation ) use ( $season ): array {
				$obligation = $this->add_unit_exemption( $obligation, $season );
				return [
					'kind'            => (string) ( $obligation['kind'] ?? '' ),
					'required_count'  => (int) ( $obligation['required_count'] ?? 0 ),
					'completed_count' => (int) ( $obligation['completed_count'] ?? 0 ),
					'child_count'     => (int) ( $obligation['child_count'] ?? 0 ),
					'exemption'       => $obligation['exemption'] ?? null,
				];
			},
			$units
		);

		$now      = current_datetime()->getTimestamp();
		$upcoming = [];
		$recent   = [];

		foreach ( $this->query_shifts_for_person( $person_id, false, -1, $now ) as $shift ) {
			$start = $this->shift_start_timestamp( (int) $shift['id'] );
			if ( $start === null ) {
				continue;
			}

			if ( $start >= $now ) {
				if ( in_array( $shift['status'], [ 'open', 'vol' ], true ) ) {
					$upcoming[] = $shift;
				}
				continue;
			}

			$recent[] = $shift;
		}

		usort(
			$upcoming,
			fn( array $a, array $b ): int => strcmp( $a['start_datetime'], $b['start_datetime'] )
		);
		usort(
			$recent,
			fn( array $a, array $b ): int => strcmp( $b['start_datetime'], $a['start_datetime'] )
		);

		return rest_ensure_response(
			[
				'can_transfer' => $this->check_shift_transfer_permission( $request ),
				'person_id'    => $person_id,
				'season'       => $season,
				'obligations'  => $obligations,
				'upcoming'     => $upcoming,
				'recent'       => array_slice( $recent, 0, 2 ),
			]
		);
	}

	/**
	 * Build shift summaries for current assignments.
	 *
	 * @param bool   $include_without_timestamp Include legacy assignments without signup metadata.
	 * @param string $status_filter             active, cancelled or all.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_signup_shift_summaries( bool $include_without_timestamp, string $status_filter = 'active', ?array $person_ids = null, array $date_query = [] ): array {
		if ( $person_ids === [] ) {
			return [];
		}
		$assignment_query = [
			[
				'key'     => 'assigned_persons',
				'compare' => 'EXISTS',
			],
		];
		if ( $person_ids !== null ) {
			$assignment_query = [ 'relation' => 'OR' ];
			foreach ( $person_ids as $person_id ) {
				foreach ( [ 'i:' . $person_id . ';', '"' . $person_id . '"' ] as $value ) {
					$assignment_query[] = [
						'key'     => 'assigned_persons',
						'value'   => $value,
						'compare' => 'LIKE',
					];
				}
			}
		}
		$query = new \WP_Query(
			[
				'post_type'        => 'dienst_shift',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- assignments must be inspected before the overview can be sorted.
				'posts_per_page'   => -1,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'post_status'      => [ 'publish' ],
				'meta_query'       => array_merge( [ $assignment_query ], $date_query ),
			]
		);

		ShiftAssignments::prime_related( wp_list_pluck( $query->posts, 'ID' ) );
		$shifts         = [];
		$seen_shift_ids = [];
		foreach ( $query->posts as $shift ) {
			if ( isset( $seen_shift_ids[ $shift->ID ] ) ) {
				continue;
			}
			$seen_shift_ids[ $shift->ID ] = true;

			$status       = (string) get_post_meta( $shift->ID, 'status', true );
			$is_cancelled = $status === 'geannuleerd';
			if ( ( $status_filter === 'active' && $is_cancelled ) || ( $status_filter === 'cancelled' && ! $is_cancelled ) ) {
				continue;
			}

			$assigned = ShiftAssignments::person_ids( $shift->ID );
			if ( $person_ids !== null ) {
				$assigned = array_intersect( $assigned, $person_ids );
			}
			$signups = [];
			foreach ( $assigned as $person_id ) {
				$timestamp = (int) get_post_meta( $shift->ID, '_shift_signup_at_' . $person_id, true );
				if ( $timestamp <= 0 && ! $include_without_timestamp ) {
					continue;
				}

				$name = $this->sanitize_text( GuardianAccountService::display_name_for_person( $person_id ) );
				if ( $name === '' ) {
					continue;
				}

				$signups[] = [
					'person_id'    => $person_id,
					'name'         => $name,
					'signed_up_at' => $timestamp > 0 ? wp_date( 'c', $timestamp ) : null,
					'timestamp'    => $timestamp,
				];
			}

			if ( empty( $signups ) ) {
				continue;
			}

			usort(
				$signups,
				static function ( array $a, array $b ): int {
					$timestamp_order = $b['timestamp'] <=> $a['timestamp'];
					return $timestamp_order !== 0 ? $timestamp_order : strcasecmp( $a['name'], $b['name'] );
				}
			);
			$summary = $this->format_shift_summary( $shift );
			if ( $summary === null ) {
				continue;
			}

			$latest_timestamp = $signups[0]['timestamp'];
			unset( $summary['assigned_person_ids'] );
			$summary['latest_signup_at'] = $signups[0]['signed_up_at'];
			$summary['latest_timestamp'] = $latest_timestamp;
			$summary['start_timestamp']  = $this->shift_start_timestamp( (int) $shift->ID ) ?? 0;
			$summary['signups']          = $signups;
			$shifts[]                    = $summary;
		}

		return $shifts;
	}

	/** Read only the visible people requested by a volunteer manager, within a date range. */
	public function get_signups_for_people( array $person_ids, string $date_from, string $date_to ) {
		if ( ! $this->check_vrijwilligers_permission() || ! is_user_logged_in() ) {
			return new \WP_Error( 'rondo_signups_forbidden', 'Geen toegang tot vrijwilligersinschrijvingen.', [ 'status' => 403 ] );
		}
		$access     = new \Rondo\Core\AccessControl();
		$person_ids = array_values( array_unique( array_filter( array_map( 'absint', $person_ids ), static fn( $id ) => get_post_type( $id ) === 'person' && get_post_status( $id ) === 'publish' && $access->user_can_access_post( $id ) ) ) );
		return $this->prepare_signup_shift_response(
			$this->get_signup_shift_summaries(
			true,
			'active',
			$person_ids,
			[
				[
					'key'     => 'start_datetime',
					'value'   => [ $date_from . ' 00:00:00', $date_to . ' 23:59:59' ],
					'compare' => 'BETWEEN',
					'type'    => 'DATETIME',
				],
			]
			)
			);
	}

	/**
	 * Remove values used only for server-side sorting.
	 *
	 * @param array<int, array<string, mixed>> $shifts Shift summaries.
	 * @return array<int, array<string, mixed>>
	 */
	private function prepare_signup_shift_response( array $shifts ): array {
		foreach ( $shifts as &$shift ) {
			unset( $shift['latest_timestamp'], $shift['start_timestamp'] );
			foreach ( $shift['signups'] as &$signup ) {
				unset( $signup['timestamp'] );
			}
			unset( $signup );
		}
		unset( $shift );

		return $shifts;
	}

	/**
	 * Return at most 10 shifts ordered by their latest current signup.
	 *
	 * A signup remains current only while the person is still present in the
	 * shift's `assigned_persons` value. Assignments without a signup timestamp
	 * are deliberately omitted from this recent-activity overview.
	 */
	public function get_recent_signups() {
		$shifts = $this->get_signup_shift_summaries( false );

		usort( $shifts, fn( array $a, array $b ): int => $b['latest_timestamp'] <=> $a['latest_timestamp'] );
		$shifts = $this->prepare_signup_shift_response( array_slice( $shifts, 0, 10 ) );

		return rest_ensure_response( [ 'shifts' => $shifts ] );
	}

	/**
	 * Return every shift with current assignees, nearest upcoming shift first.
	 *
	 * Past shifts follow the future shifts, with the most recent past shift first.
	 * Legacy assignments without signup timestamps remain visible here because
	 * this is a state overview rather than a recent-activity feed.
	 */
	public function get_signups( \WP_REST_Request $request ) {
		$status_filter = (string) $request->get_param( 'status' );
		$shifts        = $this->get_signup_shift_summaries( true, $status_filter ?: 'active' );
		$now           = current_datetime()->getTimestamp();

		usort(
			$shifts,
			static function ( array $a, array $b ) use ( $now ): int {
				$a_is_upcoming = $a['start_timestamp'] >= $now;
				$b_is_upcoming = $b['start_timestamp'] >= $now;
				if ( $a_is_upcoming !== $b_is_upcoming ) {
					return $a_is_upcoming ? -1 : 1;
				}

				return $a_is_upcoming
					? $a['start_timestamp'] <=> $b['start_timestamp']
					: $b['start_timestamp'] <=> $a['start_timestamp'];
			}
		);

		return rest_ensure_response( [ 'shifts' => $this->prepare_signup_shift_response( $shifts ) ] );
	}

	public function get_available_shifts( \WP_REST_Request $request ) {
		$person_id = $this->current_person_id();
		if ( $person_id <= 0 ) {
			return new \WP_Error( 'no_person', 'Geen gekoppelde persoon gevonden voor dit account.', [ 'status' => 404 ] );
		}

		// Owing an obligation is not a precondition for helping out. Every linked,
		// published person may claim a shift, including a former member who still
		// carries a current parent role.
		if ( ! ( new VolunteerEligibilityService() )->may_volunteer( $person_id ) ) {
			return rest_ensure_response(
				[
					'person_id'    => $person_id,
					'eligible'     => false,
					'shifts'       => [],
					'block_reason' => 'Geen geldig persoonsprofiel gevonden.',
				]
			);
		}

		$blocks  = $this->signup_blocks( $person_id );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$horizon = gmdate( 'Y-m-d H:i:s', strtotime( '+' . self::AVAILABLE_WINDOW_DAYS . ' days' ) );

		$query = new \WP_Query(
			[
				'post_type'        => 'dienst_shift',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- bounded by AVAILABLE_WINDOW_DAYS horizon, intentional cap.
				'posts_per_page'   => 200,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'post_status'      => [ 'publish' ],
				'meta_query'       => [
					'relation' => 'AND',
					[
						'key'     => 'start_datetime',
						'value'   => [ $now, $horizon ],
						'compare' => 'BETWEEN',
						'type'    => 'DATETIME',
					],
					$this->active_shift_status_meta_query( false ),
				],
				'orderby'          => 'meta_value',
				'meta_key'         => 'start_datetime',
				'order'            => 'ASC',
			]
		);

		ShiftAssignments::prime_related( wp_list_pluck( $query->posts, 'ID' ) );
		$out              = [];
		$effective_blocks = [];
		foreach ( $query->posts as $shift ) {
			$summary = $this->format_shift_summary( $shift );
			if ( $summary === null ) {
				continue;
			}

			$block_reason = $this->member_shift_block_reason( $shift->ID, $person_id, $blocks );
			if ( $block_reason !== null ) {
				if ( in_array( $block_reason, [ 'vog', 'iva' ], true ) ) {
					$effective_blocks[ $block_reason ] = true;
				}
				continue;
			}

			$fellow_volunteers = $this->format_fellow_volunteer_contacts( $summary['assigned_person_ids'], $person_id );

			$summary['is_signed_up']                = in_array( $person_id, $summary['assigned_person_ids'], true );
			$opens_at                               = ShiftSignupWindow::opens_at( $shift->ID );
			$summary['signup_opens_at']             = $opens_at ? $opens_at->format( 'Y-m-d' ) : null;
			$summary['can_signup']                  = $opens_at === null && ! $summary['is_signed_up'] && $summary['spots_remaining'] !== 0;
			$summary['fellow_volunteers']           = array_column( $fellow_volunteers, 'name' );
			$summary['can_cancel']                  = $summary['is_signed_up'] && $this->can_member_cancel( $shift->ID, $person_id );
			$summary['is_duty_assigned']            = ShiftAssignments::is_duty_assignment( $shift->ID, $person_id );
			$cancel_deadline                        = $this->cancel_deadline_timestamp( $shift->ID );
			$summary['signup_is_final_after_grace'] = $cancel_deadline !== null && time() > $cancel_deadline;
			unset( $summary['assigned_person_ids'] );

			$out[] = $summary;
		}

		return rest_ensure_response(
			[
				'person_id'     => $person_id,
				'eligible'      => true,
				'iva_status'    => IvaStatus::status( $person_id ),
				'block_reasons' => array_keys( $effective_blocks ),
				'shifts'        => $out,
			]
		);
	}

	/**
	 * Return shift coverage for the manager and signup calendars.
	 */
	public function get_shift_calendar( \WP_REST_Request $request ) {
		$view = (string) ( $request->get_param( 'view' ) ?: 'signup' );
		if ( ! in_array( $view, [ 'manage', 'signup' ], true ) ) {
			return new \WP_Error( 'invalid_calendar_view', 'Onbekende kalenderweergave.', [ 'status' => 400 ] );
		}

		if ( $view === 'manage' && ! current_user_can( 'manage_options' ) && ! current_user_can( 'vrijwilligers' ) ) {
			return new \WP_Error( 'rest_forbidden', 'Je hebt geen toegang tot de inschrijftakenkalender.', [ 'status' => 403 ] );
		}

		$range = $this->calendar_range( $request );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		[ $from, $to ] = $range;

		$person_id = 0;
		$blocks    = [];
		if ( $view === 'signup' ) {
			$person_id = $this->current_person_id();
			if ( $person_id <= 0 ) {
				return new \WP_Error( 'no_person', 'Geen gekoppelde persoon gevonden voor dit account.', [ 'status' => 404 ] );
			}
			if ( ! ( new VolunteerEligibilityService() )->may_volunteer( $person_id ) ) {
				return rest_ensure_response( $this->empty_calendar_response( $view, $from, $to ) );
			}
			$blocks = $this->signup_blocks( $person_id );
		}

		$query = new \WP_Query(
			[
				'post_type'        => 'dienst_shift',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- bounded by the validated calendar range.
				'posts_per_page'   => 1000,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'post_status'      => [ 'publish' ],
				'meta_query'       => [
					'relation' => 'AND',
					[
						'key'     => 'start_datetime',
						'value'   => [ $from->format( 'Y-m-d 00:00:00' ), $to->format( 'Y-m-d 23:59:59' ) ],
						'compare' => 'BETWEEN',
						'type'    => 'DATETIME',
					],
					$this->active_shift_status_meta_query( true, $view === 'manage' ),
				],
				'orderby'          => 'meta_value',
				'meta_key'         => 'start_datetime',
				'order'            => 'ASC',
			]
		);

		ShiftAssignments::prime_related( wp_list_pluck( $query->posts, 'ID' ) );
		$selected_type    = (int) $request->get_param( 'dienst_type_id' );
		$types            = [];
		$days             = [];
		$effective_blocks = [];
		foreach ( $query->posts as $shift ) {
			$summary = $this->format_shift_summary( $shift );
			if ( $summary === null ) {
				continue;
			}

			$type_id = (int) $summary['dienst_type_id'];
			if ( $view === 'signup' ) {
				$block_reason = $this->member_shift_block_reason( $shift->ID, $person_id, $blocks );
				if ( $block_reason !== null ) {
					if ( ( $selected_type <= 0 || $type_id === $selected_type ) && in_array( $block_reason, [ 'vog', 'iva' ], true ) ) {
						$effective_blocks[ $block_reason ] = true;
					}
					continue;
				}
			}

			if ( $type_id > 0 ) {
				$types[ $type_id ] = [
					'id'    => $type_id,
					'name'  => $this->sanitize_text( $summary['dienst_type_name'] ),
					'color' => sanitize_hex_color( $summary['dienst_type_color'] ) ?: '#6b7280',
				];
			}
			if ( $selected_type > 0 && $type_id !== $selected_type ) {
				continue;
			}

			$assigned_ids         = $summary['assigned_person_ids'];
			$is_filled            = $summary['capacity'] > 0 && $summary['assigned_count'] >= $summary['capacity'];
			$summary['is_filled'] = $is_filled;
			if ( $view === 'manage' ) {
				$summary['assigned_persons'] = $this->format_assigned_persons( $assigned_ids );
			}
			if ( $view === 'signup' ) {
				$fellow_volunteers                      = $this->format_fellow_volunteer_contacts( $assigned_ids, $person_id );
				$summary['is_signed_up']                = in_array( $person_id, $assigned_ids, true );
				$opens_at                               = ShiftSignupWindow::opens_at( $shift->ID );
				$summary['signup_opens_at']             = $opens_at ? $opens_at->format( 'Y-m-d' ) : null;
				$summary['can_signup']                  = $opens_at === null && $summary['status'] === 'open' && ! $summary['is_signed_up'] && $summary['spots_remaining'] !== 0;
				$summary['fellow_volunteers']           = array_column( $fellow_volunteers, 'name' );
				$summary['can_cancel']                  = $summary['is_signed_up'] && $this->can_member_cancel( $shift->ID, $person_id );
				$summary['is_duty_assigned']            = ShiftAssignments::is_duty_assignment( $shift->ID, $person_id );
				$cancel_deadline                        = $this->cancel_deadline_timestamp( $shift->ID );
				$summary['signup_is_final_after_grace'] = $cancel_deadline !== null && time() > $cancel_deadline;
			}
			unset( $summary['assigned_person_ids'] );

			$date = substr( $summary['start_datetime'], 0, 10 );
			if ( ! isset( $days[ $date ] ) ) {
				$days[ $date ] = [
					'date'            => $date,
					'state'           => 'locked',
					'shift_count'     => 0,
					'capacity'        => 0,
					'assigned_count'  => 0,
					'spots_remaining' => 0,
					'shifts'          => [],
				];
			}
			++$days[ $date ]['shift_count'];
			$required_capacity                 = max( 1, (int) $summary['capacity'] );
			$days[ $date ]['capacity']        += $required_capacity;
			$days[ $date ]['assigned_count']  += min( $required_capacity, (int) $summary['assigned_count'] );
			$days[ $date ]['spots_remaining'] += max( 0, $required_capacity - (int) $summary['assigned_count'] );
			$days[ $date ]['shifts'][]         = $summary;

			// A day is `locked` only while every dienst on it is still closed for
			// signup — otherwise the calendar would paint an unclaimable day red
			// and invite members to act on it.
			$is_locked = $view === 'signup' && ! empty( $summary['signup_opens_at'] );
			if ( ! $is_locked ) {
				if ( ! $is_filled ) {
					$days[ $date ]['state'] = 'open';
				} elseif ( $days[ $date ]['state'] === 'locked' ) {
					$days[ $date ]['state'] = 'full';
				}
			}
		}

		usort( $types, static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );

		return rest_ensure_response(
			[
				'view'          => $view,
				'from'          => $from->format( 'Y-m-d' ),
				'to'            => $to->format( 'Y-m-d' ),
				'dienst_types'  => array_values( $types ),
				'block_reasons' => array_keys( $effective_blocks ),
				'days'          => array_values( $days ),
			]
		);
	}

	/**
	 * Validate the requested calendar range in the WordPress timezone.
	 *
	 * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|\WP_Error
	 */
	private function calendar_range( \WP_REST_Request $request ) {
		$timezone = wp_timezone();
		$today    = current_datetime()->setTime( 0, 0, 0 );
		$from     = $this->parse_calendar_date( (string) $request->get_param( 'from' ), $timezone ) ?: $today;
		$to       = $this->parse_calendar_date( (string) $request->get_param( 'to' ), $timezone ) ?: $this->default_calendar_end( $from );

		if ( $request->get_param( 'from' ) && ! $this->parse_calendar_date( (string) $request->get_param( 'from' ), $timezone ) ) {
			return new \WP_Error( 'invalid_calendar_from', 'De begindatum is ongeldig.', [ 'status' => 400 ] );
		}
		if ( $request->get_param( 'to' ) && ! $this->parse_calendar_date( (string) $request->get_param( 'to' ), $timezone ) ) {
			return new \WP_Error( 'invalid_calendar_to', 'De einddatum is ongeldig.', [ 'status' => 400 ] );
		}
		if ( $to < $from ) {
			return new \WP_Error( 'invalid_calendar_range', 'De einddatum moet na de begindatum liggen.', [ 'status' => 400 ] );
		}
		if ( (int) $from->diff( $to )->format( '%a' ) > self::CALENDAR_MAX_DAYS ) {
			return new \WP_Error(
				'calendar_range_too_large',
				sprintf( 'De kalenderperiode mag maximaal %d dagen zijn.', self::CALENDAR_MAX_DAYS ),
				[ 'status' => 400 ]
			);
		}

		return [ $from, $to ];
	}

	/**
	 * End of the default calendar range: the club year of the season containing
	 * $from, which runs to 30 June.
	 *
	 * The club year is presented as August-June while `SeasonKey` defines the
	 * season as July-June. Only the *view* differs: a July dienst still belongs
	 * to its season for every rule, it simply falls outside the default range and
	 * needs an explicit `from` to reach.
	 */
	private function default_calendar_end( \DateTimeImmutable $from ): \DateTimeImmutable {
		$season   = \Rondo\Fees\SeasonKey::current( $from->format( 'Y-m-d' ) );
		$end_year = (int) substr( $season, 5, 4 );

		return $from->setDate( $end_year, 6, 30 );
	}

	private function parse_calendar_date( string $value, \DateTimeZone $timezone ): ?\DateTimeImmutable {
		if ( $value === '' ) {
			return null;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $timezone );
		return $date && $date->format( 'Y-m-d' ) === $value ? $date : null;
	}

	private function empty_calendar_response( string $view, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		return [
			'view'          => $view,
			'from'          => $from->format( 'Y-m-d' ),
			'to'            => $to->format( 'Y-m-d' ),
			'dienst_types'  => [],
			'block_reasons' => [],
			'days'          => [],
		];
	}

	/**
	 * Return the reason a shift is hidden from a member, or null when visible.
	 *
	 * Certificate reasons are also used to decide whether the member-facing
	 * warning banners are relevant to the shifts in the requested result set.
	 */
	private function member_shift_block_reason( int $shift_id, int $person_id, array $blocks ): ?string {
		return \Rondo\Volunteer\ShiftSignupEligibility::block_reason( $shift_id, $person_id, $blocks );
	}

	public function signup( \WP_REST_Request $request ) {
		$person_id = $this->current_person_id();
		$shift_id  = (int) $request->get_param( 'id' );
		$force     = filter_var( $request->get_param( 'force_overlap' ), FILTER_VALIDATE_BOOLEAN );

		if ( $person_id <= 0 ) {
			return new \WP_Error( 'no_person', 'Geen gekoppelde persoon.', [ 'status' => 404 ] );
		}
		if ( ! ( new VolunteerEligibilityService() )->may_volunteer( $person_id ) ) {
			return new \WP_Error( 'not_eligible', 'Geen geldig persoonsprofiel gevonden.', [ 'status' => 403 ] );
		}

		$shift = get_post( $shift_id );
		if ( ! $shift || $shift->post_type !== 'dienst_shift' ) {
			return new \WP_Error( 'invalid_shift', 'Inschrijftaak bestaat niet.', [ 'status' => 404 ] );
		}

		$certificate_error = $this->assert_person_may_take_shift( $person_id, $shift_id );
		if ( is_wp_error( $certificate_error ) ) {
			return $certificate_error;
		}

		// The season is planned in full but opened in halves, so the autumn does
		// not fill up with people who wanted a spring dienst. Coordinators are
		// not gated by this — see add_assignee().
		$opens_at = ShiftSignupWindow::opens_at( $shift_id );
		if ( $opens_at !== null ) {
			return new \WP_Error(
				'signup_not_open_yet',
				sprintf(
					'Inschrijven voor deze inschrijftaak kan vanaf %s.',
					wp_date( 'j F', $opens_at->getTimestamp() )
				),
				[
					'status'   => 409,
					'opens_at' => $opens_at->format( 'Y-m-d' ),
				]
			);
		}

		// Overlap check (warning, not block, unless force=false explicitly opted out).
		if ( ! $force ) {
			$overlap = $this->find_overlapping_shift( $person_id, $shift_id );
			if ( $overlap !== null ) {
				return new \WP_Error(
					'overlap_warning',
					sprintf( 'Deze inschrijftaak overlapt met een bestaande aanmelding (%s).', $overlap['title'] ),
					[
						'status'        => 409,
						'shift_id'      => $shift_id,
						'overlap_shift' => $overlap,
						'can_force'     => true,
					]
				);
			}
		}

		return $this->with_shift_write_lock(
			$shift_id,
			function () use ( $person_id, $shift_id ) {
				$status = (string) get_post_meta( $shift_id, 'status', true );
				if ( $status !== 'open' && $status !== 'vol' ) {
					return new \WP_Error( 'shift_closed', 'Deze inschrijftaak staat niet meer open.', [ 'status' => 409 ] );
				}

				$assigned = ShiftAssignments::person_ids( $shift_id );
				if ( in_array( $person_id, $assigned, true ) ) {
					return rest_ensure_response(
						[
							'shift_id'          => $shift_id,
							'already_signed_up' => true,
						]
					);
				}

				$capacity = (int) get_post_meta( $shift_id, 'capacity', true );
				if ( $capacity > 0 && count( $assigned ) >= $capacity ) {
					return new \WP_Error( 'shift_full', 'Deze inschrijftaak is vol.', [ 'status' => 409 ] );
				}

				$assigned[] = $person_id;
				$assigned   = array_values( array_unique( $assigned ) );
				update_post_meta( $shift_id, 'assigned_persons', $assigned );
				update_post_meta( $shift_id, '_shift_signup_at_' . $person_id, time() );
				GuardianAccountService::mark_shift_signup( $shift_id, $person_id, get_current_user_id() );
				ShiftEmailScheduler::queue_signup_confirmation( $person_id, $shift_id );

				if ( $capacity > 0 && count( $assigned ) >= $capacity ) {
					update_post_meta( $shift_id, 'status', 'vol' );
				}
				VolunteerObligationCalculator::invalidate_cache();

				return rest_ensure_response(
					[
						'shift_id'  => $shift_id,
						'signed_up' => true,
					]
				);
			}
		);
	}

	public function cancel( \WP_REST_Request $request ) {
		$person_id = $this->current_person_id();
		$shift_id  = (int) $request->get_param( 'id' );

		if ( $person_id <= 0 ) {
			return new \WP_Error( 'no_person', 'Geen gekoppelde persoon.', [ 'status' => 404 ] );
		}

		$shift = get_post( $shift_id );
		if ( ! $shift || $shift->post_type !== 'dienst_shift' ) {
			return new \WP_Error( 'invalid_shift', 'Inschrijftaak bestaat niet.', [ 'status' => 404 ] );
		}

		return $this->with_shift_write_lock(
			$shift_id,
			function () use ( $person_id, $shift_id ) {
				$status = (string) get_post_meta( $shift_id, 'status', true );
				if ( in_array( $status, [ 'geannuleerd', 'voltooid' ], true ) ) {
					return new \WP_Error( 'shift_closed', 'Een geannuleerde of voltooide inschrijftaak kan niet meer worden afgemeld.', [ 'status' => 409 ] );
				}

				$was_duty = ShiftAssignments::is_duty_assignment( $shift_id, $person_id );
				if ( ! in_array( $person_id, ShiftAssignments::person_ids( $shift_id ), true ) ) {
					return new \WP_Error( 'not_signed_up', 'Je bent niet aangemeld voor deze dienst.', [ 'status' => 409 ] );
				}
				if ( $was_duty && ! $this->can_member_cancel( $shift_id, $person_id ) ) {
					return new \WP_Error( 'shift_assignment_required', 'Afmelden van een toegewezen dienst kan tot drie weken voor aanvang. Regel daarna vervanging of ruil via de accommodatiemanager.', [ 'status' => 409 ] );
				}

				if ( ! $this->can_member_cancel( $shift_id, $person_id ) ) {
					return new \WP_Error(
						'shift_cancel_deadline_passed',
						'Afmelden kan tot 3 weken voor de inschrijftaak, of binnen 30 minuten na je aanmelding. Neem contact op met de vrijwilligerscoördinator.',
						[ 'status' => 409 ]
					);
				}

				$assigned = ShiftAssignments::person_ids( $shift_id );
				$filtered = array_values( array_diff( $assigned, [ $person_id ] ) );

				update_post_meta( $shift_id, 'assigned_persons', $filtered );
				update_post_meta( $shift_id, '_shift_declined_' . $person_id, time() );
				delete_post_meta( $shift_id, '_shift_assignment_mode_' . $person_id );
				delete_post_meta( $shift_id, '_shift_signup_at_' . $person_id );
				GuardianAccountService::unmark_shift_signup( $shift_id, $person_id );
				ShiftEmailScheduler::discard_signup_confirmation( $person_id, $shift_id );
				if ( $status === 'vol' ) {
					update_post_meta( $shift_id, 'status', 'open' );
				}
				VolunteerObligationCalculator::invalidate_cache();
				do_action( 'rondo_shift_member_cancelled', $shift_id, $person_id );

				return rest_ensure_response(
					[
						'shift_id'  => $shift_id,
						'cancelled' => true,
					]
				);
			}
		);
	}

	/**
	 * Cancel an entire shift and notify every retained assignee.
	 */
	public function cancel_shift( \WP_REST_Request $request ) {
		$shift_id = (int) $request->get_param( 'id' );
		$reason   = (string) $request->get_param( 'reason' );
		$shift    = get_post( $shift_id );
		if ( ! $shift || $shift->post_type !== 'dienst_shift' ) {
			return new \WP_Error( 'invalid_shift', 'Inschrijftaak bestaat niet.', [ 'status' => 404 ] );
		}

		$result = $this->with_shift_write_lock(
			$shift_id,
			function () use ( $shift_id, $reason, $request ) {
				$service = new ShiftCancellationService();
				return $service->cancel( $shift_id, $reason, get_current_user_id(), null, $request->get_param( 'correction_credit' ) );
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$mailer                  = new ShiftEmailScheduler();
		$result['notifications'] = $mailer->send_cancellation_notifications( $shift_id );

		return rest_ensure_response( $result );
	}

	/**
	 * Let a volunteer coordinator put someone on a shift.
	 *
	 * The member-facing rules are not relaxed: certificates, pool membership and
	 * capacity all still apply, because a coordinator arranging a dienst in the
	 * kantine is recording an agreement, not overriding policy. What they do get
	 * is the ability to act for a member who has no account, no e-mail, or only
	 * a phone.
	 *
	 * Deliberately mirrors signup(): eligibility outside the lock, the
	 * read-modify-write inside it.
	 */
	public function add_assignee( \WP_REST_Request $request ) {
		$shift_id  = (int) $request->get_param( 'id' );
		$person_id = (int) $request->get_param( 'person_id' );
		$mode      = (string) ( $request->get_param( 'assignment_mode' ) ?? 'signup' );
		$force     = filter_var( $request->get_param( 'force_overlap' ), FILTER_VALIDATE_BOOLEAN );

		$shift = get_post( $shift_id );
		if ( ! $shift || $shift->post_type !== 'dienst_shift' ) {
			return new \WP_Error( 'invalid_shift', 'Inschrijftaak bestaat niet.', [ 'status' => 404 ] );
		}

		$person = get_post( $person_id );
		if ( ! $person || $person->post_type !== 'person' || $person->post_status !== 'publish' ) {
			return new \WP_Error( 'invalid_person', 'Persoon bestaat niet.', [ 'status' => 404 ] );
		}

		if ( $request->get_param( 'retroactive' ) ) {
			if ( ! $this->check_person_access( $request ) ) {
				return new \WP_Error( 'rest_forbidden', 'Je hebt geen toegang tot deze persoon.', [ 'status' => 403 ] );
			}
			return $this->record_attendance( $shift_id, $person_id );
		}

		$status = (string) get_post_meta( $shift_id, 'status', true );
		if ( ! in_array( $status, [ 'open', 'vol' ], true ) ) {
			return new \WP_Error( 'shift_closed', 'Deze inschrijftaak staat niet meer open.', [ 'status' => 409 ] );
		}

		$start_at = $this->shift_start_timestamp( $shift_id );
		if ( $start_at === null || $start_at <= time() ) {
			return new \WP_Error(
				'shift_already_started',
				'Een inschrijftaak die al begonnen is kan niet meer worden ingevuld.',
				[ 'status' => 409 ]
			);
		}

		if ( ! ( new VolunteerEligibilityService() )->may_volunteer( $person_id ) ) {
			return new \WP_Error( 'not_eligible', 'Geen geldig persoonsprofiel gevonden.', [ 'status' => 403 ] );
		}

		$blocked = $this->assert_person_may_take_shift( $person_id, $shift_id );
		if ( is_wp_error( $blocked ) ) {
			return $blocked;
		}

		if ( ! $force ) {
			$overlap = $this->find_overlapping_shift( $person_id, $shift_id );
			if ( $overlap !== null ) {
				return new \WP_Error(
					'overlap_warning',
					sprintf( 'Deze persoon is al ingedeeld op een overlappende inschrijftaak (%s).', $overlap['title'] ),
					[
						'status'        => 409,
						'shift_id'      => $shift_id,
						'overlap_shift' => $overlap,
						'can_force'     => true,
					]
				);
			}
		}

		return $this->with_shift_write_lock( $shift_id, fn() => $this->commit_assignee( $shift_id, $person_id, $mode ) );
	}

	/** The planner rechecks its quota, availability and snapshot inside the same shift lock. */
	public function add_planned_assignee( int $shift_id, int $person_id, int $target_type, string $snapshot, callable $validate, int $plan_id = 0 ) {
		if ( ! $this->check_vrijwilligers_permission() ) {
			return new \WP_Error( 'rest_forbidden', 'Geen toegang tot indelen.', [ 'status' => 403 ] );
		}
		return $this->with_shift_write_lock(
			$shift_id,
			function () use ( $shift_id, $person_id, $target_type, $snapshot, $validate, $plan_id ) {
				if ( \Rondo\Volunteer\VolunteerPlanner::snapshot( $shift_id ) !== $snapshot ) {
					return new \WP_Error( 'plan_shift_changed', 'De dienst is gewijzigd. Maak een nieuw voorstel.', [ 'status' => 409 ] );
				}
				$valid = $validate();
				if ( is_wp_error( $valid ) ) {
					return $valid; }
				$original_type = (int) get_post_meta( $shift_id, 'dienst_type_id', true );
				if ( $target_type !== $original_type ) {
					if ( ShiftAssignments::person_ids( $shift_id ) || get_post_type( $target_type ) !== 'dienst_type' || get_post_status( $target_type ) !== 'publish' || get_post_meta( $target_type, 'iva_required', true ) ) {
						return new \WP_Error( 'plan_conversion_changed', 'Omzetten is niet meer mogelijk. Controleer de dienst.', [ 'status' => 409 ] );
					}
					\Rondo\Fields\Fields::update_for_post( $shift_id, 'dienst_type_id', $target_type );
				}
				$result = $this->commit_assignee( $shift_id, $person_id, 'assigned', $plan_id );
				if ( is_wp_error( $result ) && $target_type !== $original_type ) {
					\Rondo\Fields\Fields::update_for_post( $shift_id, 'dienst_type_id', $original_type );
				}
				return $result;
			}
			);
	}

	/** Finish an interrupted planner commit without replaying an already queued or sent email. */
	public function resume_planned_assignee( int $shift_id, int $person_id, int $plan_id ) {
		if ( ! $this->check_vrijwilligers_permission() ) {
			return new \WP_Error( 'rest_forbidden', 'Geen toegang tot indelen.', [ 'status' => 403 ] );
		}
		return $this->with_shift_write_lock(
			$shift_id,
			function () use ( $shift_id, $person_id, $plan_id ) {
				if ( (int) get_post_meta( $shift_id, '_shift_plan_id_' . $person_id, true ) !== $plan_id || ! in_array( $person_id, ShiftAssignments::person_ids( $shift_id ), true ) ) {
					return new \WP_Error( 'plan_resume_changed', 'De indeling is intussen gewijzigd.', [ 'status' => 409 ] );
				}
				// A cancellation followed by a new signup belongs to the member, not this old attempt.
				if ( get_post_meta( $shift_id, '_shift_declined_' . $person_id, true ) ) {
					return true;
				}
				update_post_meta( $shift_id, '_shift_assignment_mode_' . $person_id, 'assigned' );
				if ( ! get_post_meta( $shift_id, '_shift_assigned_at_' . $person_id, true ) ) {
					update_post_meta( $shift_id, '_shift_assigned_at_' . $person_id, time() );
					update_post_meta( $shift_id, '_shift_assigned_by_' . $person_id, get_current_user_id() );
				}
				ShiftEmailScheduler::queue_signup_confirmation( $person_id, $shift_id, true );
				return true;
			}
		);
	}

	/** Common capacity-checked commit and confirmation queue; caller holds the shift lock. */
	private function commit_assignee( int $shift_id, int $person_id, string $mode, int $plan_id = 0 ) {
		$status = (string) get_post_meta( $shift_id, 'status', true );
		if ( ! in_array( $status, [ 'open', 'vol' ], true ) ) {
			return new \WP_Error( 'shift_closed', 'Deze inschrijftaak staat niet meer open.', [ 'status' => 409 ] );
		}

		$assigned = ShiftAssignments::person_ids( $shift_id );
		$capacity = (int) get_post_meta( $shift_id, 'capacity', true );

		if ( in_array( $person_id, $assigned, true ) ) {
			return rest_ensure_response(
				[
					'shift_id'         => $shift_id,
					'person_id'        => $person_id,
					'already_assigned' => true,
					'assignment_mode'  => ShiftAssignments::is_duty_assignment( $shift_id, $person_id ) ? 'assigned' : 'signup',
					'assigned_count'   => count( $assigned ),
					'capacity'         => $capacity,
					'status'           => $status,
				]
			);
		}

		if ( $capacity > 0 && count( $assigned ) >= $capacity ) {
			return new \WP_Error( 'shift_full', 'Deze inschrijftaak is vol. Verhoog eerst de capaciteit.', [ 'status' => 409 ] );
		}

		$assigned[] = $person_id;
		$assigned   = array_values( array_unique( $assigned ) );
		$user_id    = get_current_user_id();

		if ( $plan_id > 0 ) {
			update_post_meta( $shift_id, '_shift_plan_id_' . $person_id, $plan_id ); }
		update_post_meta( $shift_id, 'assigned_persons', $assigned );
		// Explicit assignments have the same three-week deadline, without signup grace.
		update_post_meta( $shift_id, '_shift_assignment_mode_' . $person_id, $mode );
		update_post_meta( $shift_id, '_shift_signup_at_' . $person_id, time() );
		// Survives cancellation, unlike the signup timestamp, so the audit
		// trail of who arranged this outlives the assignment itself.
		update_post_meta( $shift_id, '_shift_assigned_by_' . $person_id, $user_id );
		update_post_meta( $shift_id, '_shift_assigned_at_' . $person_id, time() );
		GuardianAccountService::mark_shift_signup( $shift_id, $person_id, $user_id );
		ShiftEmailScheduler::queue_signup_confirmation( $person_id, $shift_id );

		$new_status = $status;
		if ( $capacity > 0 && count( $assigned ) >= $capacity ) {
			$new_status = 'vol';
			update_post_meta( $shift_id, 'status', 'vol' );
		}

		VolunteerObligationCalculator::invalidate_cache();

		do_action( 'rondo_shift_assignee_added', $shift_id, $person_id, $user_id );

		return rest_ensure_response(
			[
				'shift_id'        => $shift_id,
				'person_id'       => $person_id,
				'assigned'        => true,
				'assignment_mode' => $mode,
				'assigned_count'  => count( $assigned ),
				'capacity'        => $capacity,
				'status'          => $new_status,
				'notification'    => [
					'queued' => $this->person_has_email( $person_id ),
					'reason' => $this->person_has_email( $person_id ) ? null : 'no_email',
				],
			]
		);
	}
	/** Only finished, published, non-cancelled shifts accept historical attendance. */
	private function can_record_attendance( int $shift_id ): bool {
		if ( get_post_status( $shift_id ) !== 'publish' || ! in_array( Fields::get_for_post( $shift_id, 'status' ), [ 'open', 'vol', 'voltooid' ], true ) ) {
			return false;
		}
		$start = $this->shift_start_timestamp( $shift_id );
		$end   = (string) Fields::get_for_post( $shift_id, 'end_datetime' );
		if ( $start === null || $end === '' ) {
			return false;
		}
		try {
			$end_at = ( new \DateTimeImmutable( $end, wp_timezone() ) )->getTimestamp();
			return $end_at > $start && $end_at <= time();
		} catch ( \Exception $exception ) {
			return false;
		}
	}

	/** Record what happened, without applying today's signup requirements or sending mail. */
	private function record_attendance( int $shift_id, int $person_id ) {
		return $this->with_shift_write_lock(
			$shift_id,
			function () use ( $shift_id, $person_id ) {
				if ( ! $this->can_record_attendance( $shift_id ) ) {
					return new \WP_Error( 'attendance_unavailable', 'Achteraf registreren kan alleen bij een afgelopen, niet-geannuleerde inschrijftaak.', [ 'status' => 409 ] );
				}
				$assigned = ShiftAssignments::person_ids( $shift_id );
				$already  = in_array( $person_id, $assigned, true );
				if ( ! $already ) {
					$assigned[] = $person_id;
					$saved      = Fields::update_many_for_post(
						$shift_id,
						[
							'assigned_persons' => $assigned,
							'status'           => 'voltooid',
						]
						);
					if ( is_wp_error( $saved ) ) {
						return $saved;
					}
					update_post_meta( $shift_id, '_shift_retroactive_at_' . $person_id, time() );
					update_post_meta( $shift_id, '_shift_assigned_by_' . $person_id, get_current_user_id() );
					update_post_meta( $shift_id, '_shift_assigned_at_' . $person_id, time() );
					$this->log_attendance_change( $shift_id, $person_id, 'added' );
					VolunteerObligationCalculator::invalidate_cache();
				}
				return rest_ensure_response(
					[
						'shift_id'         => $shift_id,
						'person_id'        => $person_id,
						'retroactive'      => true,
						'already_assigned' => $already,
						'assigned_count'   => count( $assigned ),
						'capacity'         => (int) Fields::get_for_post( $shift_id, 'capacity' ),
						'notification'     => [
							'queued' => false,
							'reason' => 'retroactive',
						],
					]
				);
			}
		);
	}

	/** Append-only audit survives a corrected registration. */
	private function log_attendance_change( int $shift_id, int $person_id, string $action ): void {
		add_post_meta(
			$shift_id,
			'_shift_attendance_log',
			[
				'person_id'   => $person_id,
				'action'      => $action,
				'user_id'     => get_current_user_id(),
				'recorded_at' => time(),
			]
		);
	}

	/**
	 * Candidates a coordinator may put on this shift, with the reason each one
	 * cannot be added when that applies.
	 *
	 * Blocked people are returned rather than filtered out: a coordinator who
	 * cannot find Jan concludes the search is broken, where a greyed-out Jan with
	 * "geen geldige IVA" tells them what to do next.
	 *
	 * Names come from GuardianAccountService so a youth account held by a parent
	 * still reads as the child it belongs to.
	 */
	public function get_assignable_people( \WP_REST_Request $request ) {
		$shift_id = (int) $request->get_param( 'id' );
		$search   = trim( (string) $request->get_param( 'search' ) );

		$shift = get_post( $shift_id );
		if ( ! $shift || $shift->post_type !== 'dienst_shift' ) {
			return new \WP_Error( 'invalid_shift', 'Inschrijftaak bestaat niet.', [ 'status' => 404 ] );
		}

		$assigned   = ShiftAssignments::person_ids( $shift_id );
		$candidates = $this->search_person_ids( $search );
		_prime_post_caches( $candidates, false );
		$retroactive = $this->can_record_attendance( $shift_id );

		$people = [];
		foreach ( $candidates as $person_id ) {
			$name = $this->sanitize_text( GuardianAccountService::display_name_for_person( $person_id ) );
			if ( $name === '' ) {
				continue;
			}

			$block_reason = null;
			if ( ! ( new VolunteerEligibilityService() )->may_volunteer( $person_id ) ) {
				$block_reason = 'geen actief lid';
			} elseif ( ! $retroactive ) {
				$blocked = $this->assert_person_may_take_shift( $person_id, $shift_id );
				if ( is_wp_error( $blocked ) ) {
					$block_reason = $blocked->get_error_message();
				}
			}

			$people[] = [
				'id'               => $person_id,
				'name'             => $name,
				'leeftijdsgroep'   => (string) \Rondo\Fields\Fields::get_for_post( $person_id, 'leeftijdsgroep' ),
				'already_assigned' => in_array( $person_id, $assigned, true ),
				'blocked'          => $block_reason !== null,
				'block_reason'     => $block_reason,
			];
		}

		usort( $people, static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );

		return rest_ensure_response( [ 'people' => array_slice( $people, 0, 25 ) ] );
	}

	/**
	 * Person IDs matching a name search, club-wide.
	 *
	 * One WP_Query cannot OR a meta LIKE against a title search, so this runs the
	 * same shape of separate passes that global_search() uses, then merges.
	 *
	 * @return int[]
	 */
	private function search_person_ids( string $search ): array {
		$ids = [];

		foreach ( [ 'first_name', 'last_name' ] as $meta_key ) {
			$ids = array_merge(
				$ids,
				get_posts(
					[
						'post_type'      => 'person',
						'post_status'    => 'publish',
						'posts_per_page' => 25,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'meta_query'     => [
							[
								'key'     => $meta_key,
								'value'   => $search,
								'compare' => 'LIKE',
							],
						],
					]
				)
			);
		}

		$ids = array_merge(
			$ids,
			get_posts(
				[
					'post_type'      => 'person',
					'post_status'    => 'publish',
					'posts_per_page' => 25,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					's'              => $search,
				]
			)
		);

		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/** Does this person have somewhere to send the confirmation? */
	private function person_has_email( int $person_id ): bool {
		return \Rondo\People\CommunicationPolicy::primary_email( $person_id ) !== null;
	}

	/**
	 * Let a volunteer manager remove an assignee after the member deadline.
	 */
	public function remove_assignee( \WP_REST_Request $request ) {
		$shift_id  = (int) $request->get_param( 'id' );
		$person_id = (int) $request->get_param( 'person_id' );
		$shift     = get_post( $shift_id );
		if ( ! $shift || $shift->post_type !== 'dienst_shift' ) {
			return new \WP_Error( 'invalid_shift', 'Inschrijftaak bestaat niet.', [ 'status' => 404 ] );
		}

		$result = $this->with_shift_write_lock(
			$shift_id,
			function () use ( $person_id, $shift_id ) {
				$status = (string) get_post_meta( $shift_id, 'status', true );
				if ( get_post_meta( $shift_id, VolunteerObligationCalculator::NO_SHOW_META_PREFIX . $person_id, true ) ) {
					return new \WP_Error( 'no_show_registered', 'Maak eerst de no-show ongedaan.', [ 'status' => 409 ] );
				}
				if ( $this->can_record_attendance( $shift_id ) && get_post_meta( $shift_id, '_shift_retroactive_at_' . $person_id, true ) ) {
					$assigned = ShiftAssignments::person_ids( $shift_id );
					$saved    = Fields::update_many_for_post( $shift_id, [ 'assigned_persons' => array_values( array_diff( $assigned, [ $person_id ] ) ) ] );
					if ( is_wp_error( $saved ) ) {
						return $saved;
					}
					delete_post_meta( $shift_id, '_shift_retroactive_at_' . $person_id );
					$this->log_attendance_change( $shift_id, $person_id, 'removed' );
					VolunteerObligationCalculator::invalidate_cache();
					return [
						'shift_id'    => $shift_id,
						'person_id'   => $person_id,
						'removed'     => true,
						'retroactive' => true,
					];
				}
				if ( in_array( $status, [ 'geannuleerd', 'voltooid' ], true ) ) {
					return new \WP_Error( 'shift_closed', 'Aanmeldingen van een geannuleerde of voltooide inschrijftaak kunnen niet meer worden gewijzigd.', [ 'status' => 409 ] );
				}

				$assigned = ShiftAssignments::person_ids( $shift_id );
				if ( ! in_array( $person_id, $assigned, true ) ) {
					return new \WP_Error( 'assignee_not_found', 'Deze persoon is niet voor de inschrijftaak aangemeld.', [ 'status' => 404 ] );
				}

				update_post_meta( $shift_id, 'assigned_persons', array_values( array_diff( $assigned, [ $person_id ] ) ) );
				delete_post_meta( $shift_id, '_shift_signup_at_' . $person_id );
				delete_post_meta( $shift_id, '_shift_assigned_by_' . $person_id );
				delete_post_meta( $shift_id, '_shift_assigned_at_' . $person_id );
				delete_post_meta( $shift_id, '_shift_assignment_mode_' . $person_id );
				GuardianAccountService::unmark_shift_signup( $shift_id, $person_id );
				ShiftEmailScheduler::discard_signup_confirmation( $person_id, $shift_id );
				if ( (string) get_post_meta( $shift_id, 'status', true ) === 'vol' ) {
					update_post_meta( $shift_id, 'status', 'open' );
				}
				VolunteerObligationCalculator::invalidate_cache();

				return [
					'shift_id'  => $shift_id,
					'person_id' => $person_id,
					'removed'   => true,
				];
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! empty( $result['retroactive'] ) ) {
			return rest_ensure_response( $result );
		}

		$mailer                 = new ShiftEmailScheduler();
		$result['notification'] = $mailer->send_removal_notification( $shift_id, $person_id );
		$notification           = $result['notification'];
		update_post_meta( $shift_id, '_shift_email_removal_status_' . $person_id, $notification['sent'] ? 'sent' : $notification['reason'] );
		if ( $notification['sent'] ) {
			update_post_meta( $shift_id, '_shift_email_removal_sent_' . $person_id, current_time( 'mysql' ) );
		} else {
			delete_post_meta( $shift_id, '_shift_email_removal_sent_' . $person_id );
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Determine whether a member may still cancel their own signup.
	 */
	private function can_member_cancel( int $shift_id, int $person_id ): bool {
		$start_at = $this->shift_start_timestamp( $shift_id );
		if ( $start_at === null ) {
			return false;
		}

		$now = time();
		if ( $now >= $start_at ) {
			return false;
		}

		$deadline_at = $this->cancel_deadline_timestamp( $shift_id );
		if ( $now <= $deadline_at ) {
			return true;
		}

		if ( ShiftAssignments::is_duty_assignment( $shift_id, $person_id ) ) {
			return false; }
		$signup_at = (int) get_post_meta( $shift_id, '_shift_signup_at_' . $person_id, true );
		return $signup_at > 0 && $now <= $signup_at + self::CANCEL_GRACE_SECONDS;
	}

	private function cancel_deadline_timestamp( int $shift_id ): ?int {
		$start_at = $this->shift_start_timestamp( $shift_id );
		return $start_at === null ? null : $start_at - ( self::CANCEL_DEADLINE_DAYS * DAY_IN_SECONDS );
	}

	private function shift_start_timestamp( int $shift_id ): ?int {
		$start = (string) get_post_meta( $shift_id, 'start_datetime', true );
		if ( $start === '' ) {
			return null;
		}

		try {
			return ( new \DateTimeImmutable( $start, wp_timezone() ) )->getTimestamp();
		} catch ( \Exception $exception ) {
			return null;
		}
	}

	/**
	 * Certificate and pool requirements for one person on one shift.
	 *
	 * Shared by self-service signup and coordinator assignment so the two can
	 * never drift: a coordinator must not be able to place someone on a shift
	 * the member could not have claimed themselves. Both callers refuse; neither
	 * has an override.
	 *
	 * @return true|\WP_Error True when the person may take the shift.
	 */
	private function assert_person_may_take_shift( int $person_id, int $shift_id ) {
		$reason = \Rondo\Volunteer\ShiftSignupEligibility::block_reason( $shift_id, $person_id );
		$errors = [
			'vog'  => [ 'vog_required', 'Voor deze inschrijftaak is een geldige VOG vereist.' ],
			'iva'  => [ 'iva_required', 'Voor deze inschrijftaak is een goedgekeurd IVA-certificaat of diploma Sociale Hygiëne vereist.' ],
			'pool' => [ 'pool_membership_required', 'Deze inschrijftaak is alleen beschikbaar voor leden van de bijbehorende vrijwilligerspool.' ],
		];
		return $reason === null ? true : new \WP_Error( $errors[ $reason ][0], $errors[ $reason ][1], [ 'status' => 403 ] );
	}

	/**
	 * Compute the missing-cert reasons that gate signup for this person.
	 * Returns a subset of ['vog', 'iva'].
	 */
	private function signup_blocks( int $person_id ): array {
		return \Rondo\Volunteer\ShiftSignupEligibility::signup_blocks( $person_id );
	}

	private function resolve_exemption_block( int $person_id, string $season ): ?array {
		$reason = VolunteerExemptionResolver::resolve( $person_id, $season );
		if ( $reason === null ) {
			return null;
		}
		return [
			'reason'       => $reason,
			'reason_label' => VolunteerExemptionResolver::reason_label( $reason ),
		];
	}

	/**
	 * Add the exemption shared by an obligation unit to its member response.
	 */
	private function add_unit_exemption( array $obligation, string $season ): array {
		$match = VolunteerExemptionResolver::resolve_unit( $obligation, $season );
		if ( $match === null ) {
			$obligation['exemption'] = null;
			return $obligation;
		}

		$person_id               = (int) $match['person_id'];
		$obligation['exemption'] = [
			'person_id'    => $person_id,
			'person_name'  => $this->sanitize_text( get_the_title( $person_id ) ),
			'reason'       => $match['reason'],
			'reason_label' => VolunteerExemptionResolver::reason_label( $match['reason'] ),
		];

		return $obligation;
	}

	/**
	 * Return contact details for the other volunteers on a shift.
	 *
	 * Person IDs stay internal: members only need names to know who they will
	 * work with, not identifiers that can be used to enumerate person records.
	 *
	 * @param int[] $assigned_person_ids Assigned person post IDs.
	 * @return array<int, array{name: string, whatsapp_url: string|null}>
	 */
	private function format_fellow_volunteer_contacts( array $assigned_person_ids, int $current_person_id ): array {
		$contacts = [];
		foreach ( $assigned_person_ids as $assigned_person_id ) {
			$assigned_person_id = (int) $assigned_person_id;
			if ( $assigned_person_id <= 0 || $assigned_person_id === $current_person_id ) {
				continue;
			}

			$person = get_post( $assigned_person_id );
			if ( ! $person || $person->post_type !== 'person' || $person->post_status !== 'publish' ) {
				continue;
			}

			$name = $this->sanitize_text( GuardianAccountService::display_name_for_person( $assigned_person_id ) );
			if ( $name !== '' ) {
				$contacts[] = [
					'name'         => $name,
					'whatsapp_url' => $this->get_whatsapp_url( $assigned_person_id ),
				];
			}
		}

		return $contacts;
	}

	/**
	 * Names and profile ids for everyone assigned to a shift. Manager view only:
	 * the member-facing signup view must keep exposing names without person ids.
	 */
	private function format_assigned_persons( array $assigned_person_ids ): array {
		$persons = [];
		foreach ( $assigned_person_ids as $assigned_person_id ) {
			$assigned_person_id = (int) $assigned_person_id;
			if ( $assigned_person_id <= 0 ) {
				continue;
			}

			$person = get_post( $assigned_person_id );
			if ( ! $person || $person->post_type !== 'person' || $person->post_status !== 'publish' ) {
				continue;
			}

			$name = $this->sanitize_text( GuardianAccountService::display_name_for_person( $assigned_person_id ) );
			if ( $name !== '' ) {
				$persons[] = [
					'person_id' => $assigned_person_id,
					'name'      => $name,
				];
			}
		}

		return $persons;
	}

	/**
	 * Build a wa.me link from a person's primary mobile number.
	 */
	private function get_whatsapp_url( int $person_id ): ?string {
		$mobile = (string) \Rondo\Fields\Fields::get_for_post( $person_id, 'mobile_1' );
		if ( $mobile === '' ) {
			return null;
		}

		$mobile = preg_replace( '/[\x{200B}-\x{200D}\x{FEFF}\x{200E}\x{200F}\x{202A}-\x{202E}]/u', '', trim( $mobile ) );
		$digits = preg_replace( '/\D/', '', $mobile );
		if ( str_starts_with( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		} elseif ( str_starts_with( $digits, '0' ) ) {
			$digits = '31' . substr( $digits, 1 );
		}

		if ( ! preg_match( '/^\d{8,15}$/', $digits ) ) {
			return null;
		}

		return esc_url_raw( 'https://wa.me/' . $digits );
	}

	/**
	 * Format a shift post for both `get_my_shifts` and `get_available_shifts`.
	 *
	 * Accepts null because `WP_Query` resolves its result IDs with `get_post()`
	 * after the ID query has run. A shift deleted in between leaves a null in
	 * `$query->posts`, and every caller already skips a null summary — before
	 * this hint was widened, the null fataled here instead:
	 *
	 *   PHP Fatal error: Uncaught TypeError:
	 *   Rondo\REST\MemberShifts::format_shift_summary(): Argument #1 ($shift)
	 *   must be of type WP_Post, null given
	 */
	private function format_shift_summary( ?\WP_Post $shift ): ?array {
		if ( $shift === null ) {
			return null;
		}

		$dienst_type_id = (int) get_post_meta( $shift->ID, 'dienst_type_id', true );
		$start          = (string) get_post_meta( $shift->ID, 'start_datetime', true );
		$end            = (string) get_post_meta( $shift->ID, 'end_datetime', true );
		$capacity       = (int) get_post_meta( $shift->ID, 'capacity', true );
		$assigned       = ShiftAssignments::person_ids( $shift->ID );
		$status         = (string) get_post_meta( $shift->ID, 'status', true );

		if ( $start === '' || $end === '' ) {
			return null;
		}

		return [
			'id'                  => $shift->ID,
			'title'               => $this->sanitize_text( $shift->post_title ),
			'dienst_type_id'      => $dienst_type_id,
			// Plain text, not markup: the client renders this as a text node, so a
			// texturized `&#8211;` would show up on screen as literal entity text.
			'dienst_type_name'    => PostTitle::plain( $dienst_type_id ),
			'dienst_type_color'   => $dienst_type_id > 0 ? (string) get_post_meta( $dienst_type_id, 'color', true ) : '',
			'start_datetime'      => $start,
			'end_datetime'        => $end,
			'capacity'            => $capacity,
			'assigned_count'      => count( $assigned ),
			'assigned_person_ids' => $assigned,
			'spots_remaining'     => $capacity > 0 ? max( 0, $capacity - count( $assigned ) ) : -1,
			'status'              => $status ?: 'open',
			'cancellation'        => ShiftCancellationService::details( $shift->ID ),
		];
	}

	/**
	 * Match active shifts while honoring the registered `open` default.
	 *
	 * Older manually created shifts can lack a physical status row. Treating
	 * that absence as open mirrors Fields::get_for_post() and keeps those shifts
	 * visible while newly submitted defaults are materialized by the field API.
	 */
	private function active_shift_status_meta_query( bool $include_full, bool $include_completed = false ): array {
		return [
			'relation' => 'OR',
			[
				'key'     => 'status',
				'value'   => $include_full ? ( $include_completed ? [ 'open', 'vol', 'voltooid' ] : [ 'open', 'vol' ] ) : 'open',
				'compare' => $include_full ? 'IN' : '=',
			],
			[
				'key'     => 'status',
				'compare' => 'NOT EXISTS',
			],
		];
	}

	/**
	 * Query every shift the person is assigned to OR completed in.
	 */
	private function query_shifts_for_person( int $person_id, bool $include_member_details = true, int $posts_per_page = 200, ?int $profile_time = null ): array {
		$query = new \WP_Query(
			[
				'post_type'        => 'dienst_shift',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- per-person scope; profile overview intentionally requests every future shift.
				'posts_per_page'   => $posts_per_page,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'post_status'      => [ 'publish' ],
				'meta_query'       => [
					'relation' => 'OR',
					[
						'key'     => 'assigned_persons',
						'value'   => 'i:' . $person_id . ';',
						'compare' => 'LIKE',
					],
					[
						'key'     => 'assigned_persons',
						'value'   => '"' . $person_id . '"',
						'compare' => 'LIKE',
					],
				],
				'orderby'          => 'meta_value',
				'meta_key'         => 'start_datetime',
				'order'            => 'DESC',
			]
		);

		$out  = [];
		$past = 0;
		foreach ( $query->posts as $shift ) {
			if ( ! $shift ) {
				continue;
			}
			$assigned = ShiftAssignments::person_ids( $shift->ID );
			if ( ! in_array( $person_id, $assigned, true ) ) {
				continue; // LIKE match was a false positive on serialized data.
			}
			// Newest first. Only the profile truncates history; calendars need every shift.
			if ( $profile_time !== null ) {
				$start = $this->shift_start_timestamp( (int) $shift->ID );
				if ( $start === null ) {
					continue;
				}
				if ( $start >= $profile_time && ! in_array( get_post_meta( $shift->ID, 'status', true ) ?: 'open', [ 'open', 'vol' ], true ) ) {
					continue;
				}
			}
			$summary = $this->format_shift_summary( $shift );
			if ( $summary !== null ) {
				if ( $include_member_details ) {
					$fellow_volunteers = $this->format_fellow_volunteer_contacts( $summary['assigned_person_ids'], $person_id );

					$summary['fellow_volunteers']         = array_column( $fellow_volunteers, 'name' );
					$summary['fellow_volunteer_contacts'] = $fellow_volunteers;
					$summary['can_cancel']                = in_array( $summary['status'], [ 'open', 'vol' ], true ) && $this->can_member_cancel( $shift->ID, $person_id );
					$summary['is_duty_assigned']          = ShiftAssignments::is_duty_assignment( $shift->ID, $person_id );
				}
				unset( $summary['assigned_person_ids'] );
				$summary['no_show'] = (bool) get_post_meta( $shift->ID, '_no_show_' . $person_id, true );
				if ( $summary['no_show'] && ! empty( $summary['cancellation'] ) ) {
					$summary['cancellation']['credit_awarded'] = false;
				}
				$out[] = $summary;
				if ( $profile_time !== null && $start < $profile_time && ++$past === 2 ) {
					break;
				}
			}
		}

		return $out;
	}

	/**
	 * Detect a same-day overlap with another assignment for this person.
	 */
	private function find_overlapping_shift( int $person_id, int $candidate_shift_id ): ?array {
		$start = strtotime( (string) get_post_meta( $candidate_shift_id, 'start_datetime', true ) );
		$end   = strtotime( (string) get_post_meta( $candidate_shift_id, 'end_datetime', true ) );
		if ( $start === false || $end === false ) {
			return null;
		}

		$shifts = $this->query_shifts_for_person( $person_id );
		foreach ( $shifts as $shift ) {
			if ( (int) $shift['id'] === $candidate_shift_id ) {
				continue;
			}
			if ( in_array( $shift['status'], [ 'geannuleerd', 'voltooid' ], true ) ) {
				continue;
			}
			$shift_start = strtotime( $shift['start_datetime'] );
			$shift_end   = strtotime( $shift['end_datetime'] );
			if ( $shift_start === false || $shift_end === false ) {
				continue;
			}
			if ( $shift_start < $end && $shift_end > $start ) {
				return $shift;
			}
		}

		return null;
	}
}
