<?php
/**
 * People REST API Endpoints
 *
 * Handles REST API endpoints related to people domain.
 */

namespace Rondo\REST;

use Rondo\CustomFields\Manager;
use Rondo\Core\SponsorStatus;
use Rondo\Finance\MembershipContributionSummary;
use Rondo\Fields\Registry;
use Rondo\Passes\MembershipPassService;
use Rondo\People\ParentRelationshipService;
use Rondo\People\PhotoSync;
use Rondo\Sponsors\Relations as SponsorRelations;
use Rondo\Volunteer\PeopleShiftProgress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class People extends Base {

	/**
	 * Post type for sharing permission checks.
	 */
	protected $sharing_post_type = 'person';

	/**
	 * Constructor
	 *
	 * Register routes and filters for people endpoints.
	 */
	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );

		// Add computed fields (is_deceased) to person REST responses
		add_filter( 'rest_prepare_person', [ $this, 'add_person_computed_fields' ], 20, 3 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'attach_discipline_people' ], 10, 3 );

		// Reject native field edits on persons marked former_member=true. Sportlink
		// rejects writes to their historical member profile, but a former member
		// who is still a current parent may update the contact fields backed by the
		// child's Sportlink parent slot. Admins (incl. the sync service user) remain
		// exempt so forward sync can refresh former-member parent records.
		add_filter( 'rest_pre_insert_person', [ $this, 'block_former_member_edits' ], 10, 2 );
		add_filter( 'rest_pre_insert_person', [ $this, 'enforce_person_field_scope' ], 15, 2 );
		add_filter( 'rest_pre_insert_person', [ $this, 'validate_sponsor_pass_variant' ], 18, 2 );
		add_filter( 'rest_pre_insert_person', [ $this, 'validate_person_identity' ], 20, 2 );

		// Allow callers to filter person list endpoints by former_member via
		// a ?former_member=0 (or =1) query param. Used by rondo-sync's
		// change detector to skip former members at the database level
		// instead of pulling them all into JS and filtering there.
		add_filter( 'rest_person_query', [ $this, 'filter_by_former_member' ], 20, 2 );
	}

	/**
	 * Register custom REST routes for people domain
	 */
	public function register_routes() {
		register_rest_route(
			'rondo/v1',
			'/people/(?P<person_id>\d+)/role-engagements',
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'update_role_engagement' ],
				'permission_callback' => [ $this, 'check_role_engagement_write' ],
				'args'                => [
					'person_id'       => [
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					'role_key'        => [
						'type'     => 'string',
						'required' => true,
					],
					'engagement_type' => [
						'type'     => 'string',
						'enum'     => array_keys( \Rondo\People\RoleEngagements::LABELS ),
						'required' => true,
					],
					'version'         => [
						'type'     => 'string',
						'required' => true,
					],
				],
			]
			);
		register_rest_route(
			'rondo/v1',
			'/people/(?P<person_id>\d+)/parents',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'add_parent' ],
				'permission_callback' => [ $this, 'check_ledenadministratie_permission' ],
				'args'                => [
					'person_id' => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'mode'      => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/people/(?P<person_id>\d+)/household-parent',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'add_household_parent' ],
				'permission_callback' => 'is_user_logged_in',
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
			'/people/(?P<person_id>\d+)/parent-sync-status',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_parent_sync_status' ],
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'args'                => [
					'person_id' => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'parent_id' => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'state'     => [
						'required' => true,
						'enum'     => [ 'pending', 'synced', 'error' ],
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/people/parent-slot-observations',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'observe_parent_slots' ],
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'args'                => [
					'observations' => [
						'required' => true,
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 100,
						'items'    => [
							'type'       => 'object',
							'required'   => [ 'person_id', 'knvb_id', 'observed_at', 'slots' ],
							'properties' => [
								'person_id'   => [
									'type'    => 'integer',
									'minimum' => 1,
								],
								'knvb_id'     => [
									'type'      => 'string',
									'minLength' => 1,
								],
								'observed_at' => [
									'type'   => 'string',
									'format' => 'date-time',
								],
								'slots'       => [
									'type'     => 'array',
									'minItems' => 2,
									'maxItems' => 2,
									'items'    => [
										'type'       => 'object',
										'required'   => [ 'slot', 'email', 'name' ],
										'properties' => [
											'slot'  => [
												'type' => 'integer',
												'enum' => [ 1, 2 ],
											],
											'email' => [ 'type' => 'string' ],
											'name'  => [ 'type' => 'string' ],
										],
									],
								],
							],
						],
					],
				],
			]
		);

		// Guided, admin-only person merge. Preview and execution use the same
		// service plan so the confirmation screen cannot drift from the write.
		register_rest_route(
			'rondo/v1',
			'/people/(?P<primary_id>\d+)/merge-preview',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'preview_person_merge' ],
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'args'                => [
					'primary_id'   => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'duplicate_id' => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/people/(?P<primary_id>\d+)/merge',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'merge_people' ],
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'args'                => [
					'primary_id'       => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'duplicate_id'     => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'resolutions'      => [
						'default' => [],
						'type'    => 'object',
					],
					'confirmed'        => [
						'required' => true,
						'type'     => 'boolean',
					],
					'override_knvb_id' => [
						'default' => false,
						'type'    => 'boolean',
					],
				],
			]
		);

		// Allows trusted integrations to repair their local WordPress ID mapping
		// after an administrator merges away the post they previously tracked.
		register_rest_route(
			'rondo/v1',
			'/people/(?P<person_id>\d+)/merge-target',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_person_merge_target' ],
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'args'                => [
					'person_id' => [
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		// Personal household scope, independent of broader management privileges.
		register_rest_route(
			'rondo/v1',
			'/people/household',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_household' ],
				'permission_callback' => 'is_user_logged_in',
			]
		);

		// Dates by person
		register_rest_route(
			'rondo/v1',
			'/people/(?P<person_id>\d+)/dates',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_dates_by_person' ],
				'permission_callback' => [ $this, 'check_person_access' ],
				'args'                => [
					'person_id' => [
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/photo-sync-jobs',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => static function ( $request ) {
					return PhotoSync::pending( (int) $request['page'], (int) $request['per_page'] );
				},
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'args'                => [
					'page'     => [
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					],
					'per_page' => [
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 50,
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/people/(?P<person_id>\d+)/photo-sync-job',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static function ( $request ) {
						return PhotoSync::job( (int) $request['person_id'], rest_sanitize_boolean( $request->get_param( 'include_file' ) ) );
					},
					'permission_callback' => [ $this, 'check_admin_permission' ],
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static function ( $request ) {
						return PhotoSync::transition( (int) $request['person_id'], (array) $request->get_json_params() );
					},
					'permission_callback' => [ $this, 'check_admin_permission' ],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/people/(?P<person_id>\d+)/photo',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'upload_person_photo' ],
					'args'                => [
						'person_id' => [
							'validate_callback' => static fn( $param ) => is_numeric( $param ),
						],
					],
					'permission_callback' => [ $this, 'check_person_edit_permission' ],
				],
				[
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'delete_person_photo' ],
					'permission_callback' => fn( $request ) => current_user_can( 'manage_options' ) && $this->check_person_edit_permission( $request ),
					'args'                => [
						'knvb_id' => [
							'type'      => 'string',
							'required'  => true,
							'minLength' => 1,
						],
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/people/(?P<person_id>\d+)/household-photo',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => fn( $request ) => $this->can_edit_household_photo( (int) $request['person_id'] ),
				'callback'            => function ( $request ) {
					$request->set_param( 'source', 'manual' );
					return $this->upload_person_photo( $request );
				},
			]
		);

		// Sharing endpoints
		register_rest_route(
			'rondo/v1',
			'/people/(?P<id>\d+)/shares',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_shares' ],
					'permission_callback' => [ $this, 'check_post_owner' ],
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'add_share' ],
					'permission_callback' => [ $this, 'check_post_owner' ],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/people/(?P<id>\d+)/shares/(?P<user_id>\d+)',
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'remove_share' ],
				'permission_callback' => [ $this, 'check_post_owner' ],
			]
		);

		// Onboarding email send endpoint
		register_rest_route(
			'rondo/v1',
			'/people/onboarding-email',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'send_onboarding_emails' ],
				'permission_callback' => [ $this, 'check_ledenadministratie_permission' ],
				'args'                => [
					'person_ids' => [
						'required'          => true,
						'validate_callback' => function ( $param ) {
							if ( ! is_array( $param ) || empty( $param ) ) {
								return false;
							}
							foreach ( $param as $id ) {
								if ( ! is_numeric( $id ) ) {
									return false;
								}
							}
							return true;
						},
						'sanitize_callback' => function ( $param ) {
							return array_map( 'intval', $param );
						},
					],
					'type'       => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ 'lid', 'vrijwilliger' ], true );
						},
					],
				],
			]
		);

		// Bulk update endpoint
		register_rest_route(
			'rondo/v1',
			'/people/bulk-update',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'bulk_update_people' ],
				'permission_callback' => [ $this, 'check_bulk_update_permission' ],
				'args'                => [
					'ids'     => [
						'required'          => true,
						'validate_callback' => function ( $param ) {
							if ( ! is_array( $param ) || empty( $param ) ) {
								return false;
							}
							foreach ( $param as $id ) {
								if ( ! is_numeric( $id ) ) {
									return false;
								}
							}
							return true;
						},
						'sanitize_callback' => function ( $param ) {
							return array_map( 'intval', $param );
						},
					],
					'updates' => [
						'required'          => true,
						'validate_callback' => function ( $param ) {
							if ( ! is_array( $param ) || empty( $param ) ) {
								return false;
							}
							// Must have at least one supported update type
							$has_update = array_key_exists( 'organization_id', $param );
							if ( ! $has_update ) {
								return false;
							}
							// Validate organization_id if provided (can be int or null)
							if ( array_key_exists( 'organization_id', $param ) ) {
								$org_id = $param['organization_id'];
								if ( $org_id !== null ) {
									if ( ! is_numeric( $org_id ) ) {
										return false;
									}
									// Validate organization exists as published team post
									$org = get_post( (int) $org_id );
									if ( ! $org || $org->post_type !== 'team' || $org->post_status !== 'publish' ) {
										return false;
									}
								}
							}
							return true;
						},
					],
				],
			]
		);

		// Filtered people with server-side pagination, filtering, and sorting
		register_rest_route(
			'rondo/v1',
			'/people/filtered',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_filtered_people' ],
				'permission_callback' => [ $this, 'check_user_approved' ],
				'args'                => [
					'list_columns'              => [
						'type'      => 'string',
						'maxLength' => 4096,
					],
					'exclude_companies'         => [
						'type'    => 'boolean',
						'default' => false,
					],
					'shift_status'              => [
						'type' => 'string',
						'enum' => PeopleShiftProgress::STATUSES,
					],
					'include_shift_progress'    => [
						'type'    => 'boolean',
						'default' => false,
					],
					'page'                      => [
						'default'           => 1,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param ) && (int) $param > 0;
						},
						'sanitize_callback' => 'absint',
					],
					'per_page'                  => [
						'default'           => 100,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param ) && (int) $param > 0 && (int) $param <= 100;
						},
						'sanitize_callback' => 'absint',
					],
					'ownership'                 => [
						'default'           => 'all',
						'validate_callback' => function ( $param ) {
							return in_array( $param, [ 'mine', 'shared', 'all' ], true );
						},
					],
					'modified_days'             => [
						'default'           => null,
						'validate_callback' => function ( $param ) {
							return $param === null || $param === '' || ( is_numeric( $param ) && (int) $param > 0 );
						},
						'sanitize_callback' => function ( $param ) {
							return $param === null || $param === '' ? null : absint( $param );
						},
					],
					'orderby'                   => [
						'default'           => 'first_name',
						'validate_callback' => [ $this, 'validate_orderby_param' ],
					],
					'order'                     => [
						'default'           => 'asc',
						'validate_callback' => function ( $param ) {
							return in_array( strtolower( $param ), [ 'asc', 'desc' ], true );
						},
						'sanitize_callback' => function ( $param ) {
							return strtolower( $param );
						},
					],
					'first_name'                => [
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'last_name'                 => [
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'birth_year_from'           => [
						'description'       => 'Filter by birth year (minimum year, inclusive)',
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $value ) {
							return $value >= 1900 && $value <= 2100;
						},
					],
					'birth_year_to'             => [
						'description'       => 'Filter by birth year (maximum year, inclusive)',
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $value ) {
							return $value >= 1900 && $value <= 2100;
						},
					],
					'birth_month'               => [
						'description'       => 'Filter by birth month (1-12)',
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $value ) {
							return $value >= 1 && $value <= 12;
						},
					],
					// Custom field filters
					'huidig_vrijwilliger'       => [
						'description'       => 'Filter by current volunteer status (1=yes, 0=no, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1', '0' ], true );
						},
					],
					'financiele_blokkade'       => [
						'description'       => 'Filter by financial block status (1=yes, 0=no, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1', '0' ], true );
						},
					],
					'type_lid'                  => [
						'description'       => 'Filter by member type',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'person_type'               => [
						'description'       => 'Filter by Rondo person type (member or contact)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', 'member', 'contact' ], true );
						},
					],
					'is_sponsor'                => [
						'description'       => 'Filter by active sponsor role (1=yes, 0=no, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1', '0' ], true );
						},
					],
					'knvb_bekend'               => [
						'description'       => 'Filter by KNVB registration (1=known, 0=not known, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1', '0' ], true );
						},
					],
					'has_rondo_account'         => [
						'description' => 'Filter by existing linked Rondo account (1=with, 0=without, empty=all)',
						'type'        => 'string',
						'default'     => '',
						'enum'        => [ '', '1', '0' ],
					],
					'child_team'                => [
						'description' => 'Filter parents by a current player team of their children',
						'type'        => 'integer',
						'minimum'     => 1,
					],
					'is_parent'                 => [
						'description'       => 'Filter for people with a current child relationship (1=parent/guardian, empty=all)',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'is_businessclub_member'    => [
						'description'       => 'Filter by active Businessclub membership (1=yes, 0=no, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1', '0' ], true );
						},
					],
					'foto_missing'              => [
						'description'       => 'Filter for people without photo date (1=missing, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'vog_missing'               => [
						'description'       => 'Filter for people without VOG date (1=missing, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'vog_required'              => [
						'description'       => 'Filter for current volunteers with at least one active role that requires a VOG',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'vog_older_than_years'      => [
						'description'       => 'Filter for VOG older than N years',
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $value ) {
							return $value >= 1 && $value <= 10;
						},
					],
					'vog_email_status'          => [
						'description'       => 'Filter by VOG email status (sent, not_sent, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', 'sent', 'not_sent' ], true );
						},
					],
					'vog_type'                  => [
						'description'       => 'Filter by VOG type (nieuw=no VOG, vernieuwing=expired VOG)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', 'nieuw', 'vernieuwing' ], true );
						},
					],
					'leeftijdsgroep'            => [
						'description'       => 'Filter by one or more comma-separated age groups (matches any selected group)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'vog_expiring_within_days'  => [
						'description'       => 'Filter for VOG expiring within N days (valid but expiring soon)',
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $value ) {
							return $value >= 1 && $value <= 365;
						},
					],
					'vog_justis_status'         => [
						'description'       => 'Filter by VOG Justis status (submitted, not_submitted, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', 'submitted', 'not_submitted' ], true );
						},
					],
					'vog_reminder_status'       => [
						'description'       => 'Filter by VOG reminder status (sent, not_sent, empty=all)',
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', 'sent', 'not_sent' ], true );
						},
					],
					'include_former'            => [
						'description'       => 'Include former members in results (1=include, empty=exclude)',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'include_deceased'          => [
						'description'       => 'Include deceased people in results (1=include, empty=exclude). Also includes former members.',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'lid_tot_future'            => [
						'description'       => 'Filter for people with lid-tot date in the future (1=future only, empty=all)',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'lid_tot_season'            => [
						'description'       => 'Filter for people with lid-tot date in the current sports season (1 Jul – 30 Jun). 1=only this season, empty=all. Auto-includes former members.',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'lid_sinds_season'          => [
						'description'       => 'Filter for people with lid-sinds date in the current sports season (1 Jul – 30 Jun) — i.e. members who joined this season. 1=only this season, empty=all.',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'wacht_op_overschrijving'   => [
						'description'       => 'Filter for people waiting on KNVB transfer (1=only waiting, empty=all)',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'spelactiviteit_no_team'    => [
						'description'       => 'Filter for people with spelactiviteit but no team (1=filter, empty=all)',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'spelend_lid'               => [
						'description'       => 'Filter by playing-member status: spelactiviteit set and not "-" (1=yes, 0=no, empty=all)',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1', '0' ], true );
						},
					],
					'onboarding_new_members'    => [
						'description'       => 'New members (lid-sinds <= 30 days ago) who have not yet received an onboarding email. 1=filter, empty=all.',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
					'onboarding_new_volunteers' => [
						'description'       => 'New volunteers (vrijwilliger-sinds <= 60 days ago, huidig-vrijwilliger=1) who have not yet received an onboarding email. 1=filter, empty=all.',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return in_array( $value, [ '', '1' ], true );
						},
					],
				],
			]
		);

		// Filter options endpoint
		register_rest_route(
			'rondo/v1',
			'/people/filter-options',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_filter_options' ],
				'permission_callback' => [ $this, 'check_user_approved' ],
			]
		);
	}

	/** Preview a recoverable person merge. */
	public function preview_person_merge( $request ) {
		$service = new \Rondo\Data\PersonMergeService();
		$result  = $service->preview( (int) $request['primary_id'], (int) $request['duplicate_id'] );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/** Execute a previously reviewed person merge. */
	public function merge_people( $request ) {
		if ( $request->get_param( 'confirmed' ) !== true ) {
			return new \WP_Error(
				'rondo_person_merge_confirmation_required',
				__( 'Bevestig dat je de samenvoeging hebt gecontroleerd.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$resolutions = $request->get_param( 'resolutions' );
		if ( ! is_array( $resolutions ) ) {
			$resolutions = [];
		}
		$resolutions = array_map( 'sanitize_key', $resolutions );

		$service = new \Rondo\Data\PersonMergeService();
		$result  = $service->merge(
			(int) $request['primary_id'],
			(int) $request['duplicate_id'],
			$resolutions,
			get_current_user_id(),
			$request->get_param( 'override_knvb_id' ) === true
		);
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/** Resolve a trashed merge source to its current published survivor. */
	public function get_person_merge_target( $request ) {
		$source_id = (int) $request['person_id'];
		$current   = $source_id;
		$visited   = [];

		for ( $depth = 0; $depth < 20; $depth++ ) {
			if ( isset( $visited[ $current ] ) ) {
				break;
			}
			$visited[ $current ] = true;
			$target_id           = (int) get_post_meta( $current, '_rondo_merged_into_person_id', true );
			if ( $target_id <= 0 ) {
				break;
			}

			$target = get_post( $target_id );
			if ( $target && $target->post_type === 'person' && $target->post_status === 'publish' ) {
				return rest_ensure_response(
					[
						'person_id'             => $source_id,
						'merged_into_person_id' => $target_id,
					]
				);
			}

			$current = $target_id;
		}

		return new \WP_Error(
			'rondo_person_merge_target_not_found',
			__( 'Voor deze persoon is geen actief samengevoegd profiel gevonden.', 'rondo' ),
			[ 'status' => 404 ]
		);
	}

	/** Return the linked person, minor children, and their other parents/guardians. */
	public function get_household() {
		$context = $this->personal_household_context();
		$ids     = $context['person_ids'];
		if ( empty( $ids ) ) {
			return rest_ensure_response( [] );
		}

		$posts = get_posts(
			[
				'post_type'        => 'person',
				'post_status'      => 'publish',
				'post__in'         => $ids,
				'posts_per_page'   => count( $ids ),
				'orderby'          => 'post__in',
				'suppress_filters' => true,
			]
		);

		$fields                  = [
			'first_name',
			'infix',
			'last_name',
			'email_1',
			'email_2',
			'mobile_1',
			'mobile_2',
			'telephone_1',
			'telephone_2',
			'addresses',
			'birthdate',
			'leeftijdsgroep',
			'knvb_id',
			'lid_sinds',
			'datum_vog',
		];
		$contribution_person_ids = array_values(
			array_filter(
				$ids,
				static fn( int $person_id ): bool => ( $context['roles'][ $person_id ] ?? 'child' ) !== 'other_parent'
			)
		);
		$contributions           = MembershipContributionSummary::for_people( $contribution_person_ids );
		$people                  = [];
		foreach ( $posts as $post ) {
			$role           = $context['roles'][ $post->ID ] ?? 'child';
			$visible_fields = $role === 'other_parent'
				? [ 'first_name', 'infix', 'last_name', 'email_1', 'email_2', 'mobile_1', 'mobile_2', 'telephone_1', 'telephone_2', 'addresses' ]
				: $fields;
			$people[]       = [
				'id'                   => $post->ID,
				'household_role'       => $role,
				'thumbnail'            => get_the_post_thumbnail_url( $post->ID, 'medium' ) ?: null,
				'can_edit_photo'       => $role !== 'other_parent' && $this->can_edit_household_photo( (int) $post->ID ),
				'photo_sync_status'    => $role === 'other_parent' ? null : PhotoSync::status( (int) $post->ID ),
				'teams'                => $this->personal_team_memberships( (int) $post->ID ),
				'can_add_parent'       => (bool) ( $context['can_add_parent'][ $post->ID ] ?? false ),
				'fields'               => \Rondo\Fields\RestFields::for_post_fields( 'person', $post->ID, $visible_fields ),
				'membership_pass'      => $role === 'other_parent' ? null : MembershipPassService::get_person_pass_summary( (int) $post->ID ),
				'contribution'         => $role === 'other_parent' ? null : ( $contributions[ $post->ID ] ?? null ),
				'sponsor_organization' => $role === 'other_parent' ? null : $this->personal_sponsor_organization( (int) $post->ID ),
			];
		}

		return rest_ensure_response( $people );
	}

	/** Allow photo self-service only for a writable person in the personal household. */
	public function can_edit_household_photo( int $person_id ): bool {
		if ( ! is_user_logged_in() || ! in_array( $person_id, \Rondo\Core\AccessControl::get_visible_person_ids(), true ) ) {
			return false;
		}
		$person = get_post( $person_id );
		return $person && $person->post_type === 'person' && $person->post_status === 'publish'
			&& ! \Rondo\People\CommunicationPolicy::is_deceased( $person_id )
			&& ! (bool) \Rondo\Fields\Fields::get_for_post( $person_id, 'former_member' );
	}

	/** Return only current team names and public fixture links for an already-scoped household person. */
	private function personal_team_memberships( int $person_id ): array {
		$teams = [];
		$today = current_datetime()->format( 'Ymd' );
		foreach ( \Rondo\Fields\Fields::get_for_post( $person_id, 'work_history' ) ?: [] as $position ) {
			$team_id = (int) ( $position['team'] ?? 0 );
			if ( ! $team_id || isset( $teams[ $team_id ] ) || \Rondo\Core\WorkHistory::is_inactive_without_end_date( $position ) ) {
				continue;
			}
			$start = str_replace( '-', '', (string) ( $position['start_date'] ?? '' ) );
			$end   = str_replace( '-', '', (string) ( $position['end_date'] ?? '' ) );
			// Explicit dates take precedence over an outdated is_current flag.
			if ( ( $start !== '' && $start > $today ) || ( $end !== '' && $end < $today ) ) {
				continue;
			}
			$team = get_post( $team_id );
			if ( ! $team || $team->post_type !== 'team' || $team->post_status !== 'publish' ) {
				continue;
			}
			$teams[ $team_id ] = [
				'id'           => $team_id,
				'name'         => html_entity_decode( get_the_title( $team_id ), ENT_QUOTES, 'UTF-8' ),
				'calendar_url' => \Rondo\Teams\TeamMatches::calendar_url( $team_id ),
			];
		}
		usort( $teams, static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );
		return array_values( $teams );
	}

	/** Build the narrowly scoped data graph behind the personal household page. */
	private function personal_household_context(): array {
		$visible_ids = \Rondo\Core\AccessControl::get_visible_person_ids();
		$self_id     = (int) get_user_meta( get_current_user_id(), 'rondo_linked_person_id', true );
		$child_ids   = array_values( array_diff( $visible_ids, [ $self_id ] ) );
		$roles       = [];

		if ( $self_id > 0 && in_array( $self_id, $visible_ids, true ) ) {
			$roles[ $self_id ] = 'self';
		}
		foreach ( $child_ids as $child_id ) {
			$roles[ $child_id ] = 'child';
		}

		$other_parent_ids = [];
		$can_add_parent   = [];
		foreach ( $child_ids as $child_id ) {
			$parent_ids = [];
			foreach ( \Rondo\Fields\Fields::get_for_post( $child_id, 'relationships' ) ?: [] as $relationship ) {
				$type = $relationship['relationship_type'] ?? 0;
				if ( is_object( $type ) ) {
					$type = $type->term_id ?? 0;
				} elseif ( is_array( $type ) ) {
					$type = $type['term_id'] ?? 0;
				}
				if ( (int) $type !== \Rondo\Data\InverseRelationships::TYPE_PARENT ) {
					continue;
				}

				$related = $relationship['related_person'] ?? 0;
				if ( is_object( $related ) ) {
					$related = $related->ID ?? 0;
				} elseif ( is_array( $related ) ) {
					$related = $related['ID'] ?? $related['id'] ?? 0;
				}
				$parent_id = absint( $related );
				if ( $parent_id > 0 && get_post_status( $parent_id ) === 'publish' ) {
					$parent_ids[] = $parent_id;
				}
			}

			$parent_ids = array_values( array_unique( $parent_ids ) );
			foreach ( array_diff( $parent_ids, [ $self_id ] ) as $parent_id ) {
				$other_parent_ids[]  = $parent_id;
				$roles[ $parent_id ] = 'other_parent';
			}

			$can_add_parent[ $child_id ] = count( array_diff( $parent_ids, [ $self_id ] ) ) === 0
				&& trim( (string) \Rondo\Fields\Fields::get_for_post( $child_id, 'knvb_id' ) ) !== ''
				&& ! (bool) \Rondo\Fields\Fields::get_for_post( $child_id, 'former_member' );
		}

		$other_parent_ids = array_values( array_unique( $other_parent_ids ) );

		return [
			'person_ids'     => array_values( array_unique( array_merge( $visible_ids, $other_parent_ids ) ) ),
			'child_ids'      => $child_ids,
			'roles'          => $roles,
			'can_add_parent' => $can_add_parent,
		];
	}

	/** Return the active organization behind a person's sponsor pass. */
	private function personal_sponsor_organization( int $person_id ): ?array {
		$relationship = SponsorRelations::pass_relationship_for_person( $person_id );
		$sponsor_id   = (int) ( $relationship['sponsor_id'] ?? 0 );
		$sponsor      = $sponsor_id ? get_post( $sponsor_id ) : null;

		if ( ! $sponsor || $sponsor->post_type !== 'rondo_sponsor' || $sponsor->post_status !== 'publish' ) {
			return null;
		}

		$fields = \Rondo\Fields\Fields::all_for_post( $sponsor_id );
		if ( (string) ( $fields['sponsor_type'] ?? 'organization' ) !== 'organization' ) {
			return null;
		}
		if ( ! \Rondo\Core\AccessControl::can_manage_sponsor_self_service( $sponsor_id ) ) {
			return null;
		}

		return [
			'id'                  => $sponsor_id,
			'name'                => $this->sanitize_text( get_the_title( $sponsor ) ),
			'logo_url'            => get_the_post_thumbnail_url( $sponsor, 'medium_large' ) ?: null,
			'sponsor_role'        => (string) ( $fields['sponsor_role'] ?? '' ),
			'club_tv_opt_out'     => (bool) ( $fields['club_tv_opt_out'] ?? false ),
			'can_edit_logo'       => true,
			'can_manage_presence' => true,
		];
	}

	/** Remove the verified import and its unshared private files. */
	public function delete_person_photo( $request ) {
		$person_id = (int) $request->get_url_params()['person_id'];
		return PhotoSync::locked(
			$person_id,
			static function () use ( $person_id, $request ) {
				if ( ! $person_id || $person_id !== (int) $request['person_id'] || get_post_status( $person_id ) !== 'publish'
					|| $request['knvb_id'] !== (string) \Rondo\Fields\Fields::get_for_post( $person_id, 'knvb_id' ) ) {
					return PhotoSync::error( 'identity', 'Het gekoppelde profiel is gewijzigd.' );
				}
				$outcome = \Rondo\Media\SportlinkPhotoRemoval::remove( $person_id, $request['knvb_id'] );
				if ( is_wp_error( $outcome ) ) {
					return $outcome;
				}
				return rest_ensure_response(
					[
						'success' => true,
						'outcome' => $outcome,
					]
				);
			}
		);
	}

	/**
	 * Upload person photo with proper filename based on person's name
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return WP_REST_Response|WP_Error Response with attachment info or error.
	 */
	public function upload_person_photo( $request ) {
		$person_id = (int) $request['person_id'];
		$source    = $request->get_param( 'source' ) ?: 'manual';
		if ( ! in_array( $source, [ 'manual', 'sportlink' ], true ) ) {
			return new \WP_Error( 'invalid_source', 'Onbekende fotobron.', [ 'status' => 400 ] );
		}
		if ( $source === 'sportlink' && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'forbidden_source', 'Alleen de beheerder mag Sportlink-foto’s importeren.', [ 'status' => 403 ] );
		}
		return PhotoSync::locked(
			$person_id,
			function () use ( $request, $person_id, $source ) {
				if ( $source === 'sportlink' && PhotoSync::protects_photo( $person_id ) ) {
					return rest_ensure_response(
						[
							'success' => true,
							'skipped' => true,
							'reason'  => 'manual_photo_protected',
						]
						);
				}
				$status = PhotoSync::status( $person_id );
				if ( $source === 'manual' && ( $status['state'] ?? '' ) === 'sending' ) {
					return PhotoSync::error( 'sending', 'Wacht op de controle van de lopende fotoverzending.' );
				}
				return $this->store_person_photo( $request, $source );
			}
		);
	}

	/** Store one photo under the per-person lock. */
	private function store_person_photo( $request, string $source ) {
		$person_id = (int) $request->get_param( 'person_id' );

		// Verify person exists
		$person = get_post( $person_id );
		if ( ! $person || $person->post_type !== 'person' ) {
			return new \WP_Error( 'person_not_found', __( 'Person not found.', 'rondo' ), [ 'status' => 404 ] );
		}

		// Check for uploaded file
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) ) {
			return new \WP_Error( 'no_file', __( 'No file uploaded.', 'rondo' ), [ 'status' => 400 ] );
		}

		$file = $files['file'];
		if ( (int) ( $file['size'] ?? 0 ) > 5 * MB_IN_BYTES ) {
			return new \WP_Error( 'photo_too_large', 'Afbeelding moet kleiner zijn dan 5 MB.', [ 'status' => 400 ] );
		}

		// Validate file type
		$allowed_types = [ 'image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp' ];
		if ( ! in_array( $file['type'], $allowed_types, true ) ) {
			return new \WP_Error( 'invalid_type', __( 'Invalid file type. Please upload an image.', 'rondo' ), [ 'status' => 400 ] );
		}

		$extension = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		$filename  = 'member-' . bin2hex( random_bytes( 16 ) ) . '.' . $extension;

		// Load required files
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Prepare file array with new filename
		$file_array = [
			'name'     => $filename,
			'type'     => $file['type'],
			'tmp_name' => $file['tmp_name'],
			'error'    => $file['error'],
			'size'     => $file['size'],
		];

		// Handle the upload
		$attachment_id = \Rondo\Media\MemberMediaMigration::upload( $file_array, $person_id );

		if ( is_wp_error( $attachment_id ) ) {
			return new \WP_Error( 'upload_failed', $attachment_id->get_error_message(), [ 'status' => 500 ] );
		}

		// Set as featured image
		$previous_attachment_id = (int) get_post_thumbnail_id( $person_id );
		if ( ! set_post_thumbnail( $person_id, $attachment_id ) ) {
			return new \WP_Error( 'photo_not_saved', 'De profielfoto kon niet worden ingesteld.', [ 'status' => 500 ] );
		}
		if ( $source === 'manual' ) {
			PhotoSync::queue( $person_id, (int) $attachment_id );
		} else {
			update_post_meta( $attachment_id, '_rondo_sportlink_photo_person', $person_id );
		}
		\Rondo\Users\ProfileChangeLog::record_photo( $person_id, $previous_attachment_id, (int) $attachment_id, $source === 'sportlink' ? 'sportlink' : 'rondo' );

		return rest_ensure_response(
			[
				'success'       => true,
				'attachment_id' => $attachment_id,
				'filename'      => $filename,
				'thumbnail_url' => get_the_post_thumbnail_url( $person_id, 'thumbnail' ),
				'full_url'      => get_the_post_thumbnail_url( $person_id, 'full' ),
			]
		);
	}

	/**
	 * Add computed fields to person REST response
	 * This includes is_deceased and birth_year
	 *
	 * @param WP_REST_Response $response The REST response object.
	 * @param WP_Post $post The post object.
	 * @param WP_REST_Request $request The REST request object.
	 * @return WP_REST_Response Modified response with computed fields.
	 */
	/** Add an existing or new parent/guardian to a Sportlink-backed child. */
	public function add_parent( $request ) {
		$service = new ParentRelationshipService();
		$result  = $service->add_parent( (int) $request->get_param( 'person_id' ), $request->get_params() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response( $result, 201 );
	}

	/** Add a new second parent/guardian to one of the current user's minor children. */
	public function add_household_parent( $request ) {
		$child_id = (int) $request->get_param( 'person_id' );
		$context  = $this->personal_household_context();

		if ( ! in_array( $child_id, $context['child_ids'], true ) ) {
			return new \WP_Error(
				'rondo_household_parent_forbidden',
				__( 'Je kunt alleen een ouder/verzorger toevoegen aan je eigen minderjarige kind.', 'rondo' ),
				[ 'status' => 403 ]
			);
		}

		if ( empty( $context['can_add_parent'][ $child_id ] ) ) {
			return new \WP_Error(
				'rondo_household_parent_unavailable',
				__( 'Bij dit kind kan geen andere ouder/verzorger worden toegevoegd.', 'rondo' ),
				[ 'status' => 409 ]
			);
		}

		$params         = $request->get_params();
		$params['mode'] = 'new';
		$result         = ( new ParentRelationshipService() )->add_parent( $child_id, $params );
		if ( is_wp_error( $result ) ) {
			if ( $result->get_error_code() === 'rondo_parent_email_exists' ) {
				return new \WP_Error(
					'rondo_household_parent_email_exists',
					__( 'Dit e-mailadres is al bij Rondo bekend. Neem contact op met de ledenadministratie om de bestaande persoon te laten koppelen.', 'rondo' ),
					[ 'status' => 409 ]
				);
			}
			return $result;
		}

		return new \WP_REST_Response( $result, 201 );
	}

	/** Import complete parent-slot observations; never acknowledge queued writes. */
	public function observe_parent_slots( $request ) {
		$service = new ParentRelationshipService();
		$results = [];
		foreach ( $request->get_param( 'observations' ) as $observation ) {
			$slot_numbers = array_column( $observation['slots'], 'slot' );
			sort( $slot_numbers );
			if ( $slot_numbers !== [ 1, 2 ] ) {
				return new \WP_Error( 'rondo_parent_observation_slots', 'Both distinct source slots are required.', [ 'status' => 400 ] );
			}
		}
		foreach ( $request->get_param( 'observations' ) as $observation ) {
			$result    = $service->observe_parent_slots( $observation['person_id'], $observation['knvb_id'], $observation['observed_at'], $observation['slots'] );
			$results[] = [ 'person_id' => $observation['person_id'] ] + ( is_wp_error( $result ) ? [ 'error' => $result->get_error_code() ] : $result );
		}
		return rest_ensure_response( [ 'results' => $results ] );
	}

	/** Receive the verified Sportlink slot status from rondo-sync. */
	public function update_parent_sync_status( $request ) {
		$child_id  = (int) $request->get_param( 'person_id' );
		$parent_id = (int) $request->get_param( 'parent_id' );
		if ( get_post_type( $child_id ) !== 'person' || get_post_type( $parent_id ) !== 'person' ) {
			return new \WP_Error( 'rondo_parent_status_not_found', __( 'Kind of ouder/verzorger is niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}

		$slot  = $request->get_param( 'slot' );
		$slot  = $slot === null ? null : absint( $slot );
		$saved = ( new ParentRelationshipService() )->set_sync_status(
			$child_id,
			$parent_id,
			sanitize_key( (string) $request->get_param( 'state' ) ),
			$slot,
			(string) $request->get_param( 'message' )
		);
		if ( ! $saved ) {
			return new \WP_Error( 'rondo_parent_status_invalid', __( 'De synchronisatiestatus kon niet worden opgeslagen.', 'rondo' ), [ 'status' => 400 ] );
		}
		return rest_ensure_response( [ 'updated' => true ] );
	}

	public function check_role_engagement_write( $request ): bool {
		return $this->check_user_approved() && \Rondo\People\RoleEngagements::can_view()
			&& \Rondo\Core\AccessControl::can_edit_people()
			&& $this->check_person_access( $request ) && $this->check_person_edit_permission( $request );
	}

	public function update_role_engagement( $request ) {
		$result = \Rondo\People\RoleEngagements::update( (int) $request['person_id'], $request['role_key'], $request['engagement_type'], $request['version'] );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Resolve only the people on this page, through the same scoped collection
	 * as the people picker. Leave other consumers (including finance) unchanged.
	 */
	public function attach_discipline_people( $response, $handler, $request ) {
		if ( untrailingslashit( $request->get_route() ) !== '/wp/v2/discipline-cases'
			|| $request->get_method() !== 'GET'
			|| ! ( $response instanceof \WP_REST_Response ) || $response->is_error()
			|| ! in_array( 'discipline_person', wp_parse_list( $request['_fields'] ?? [] ), true )
			|| ! current_user_can( 'fairplay' ) ) {
			return $response;
		}

		$cases = $response->get_data();
		$ids   = wp_parse_id_list( array_filter( array_column( array_column( $cases, 'fields' ), 'person' ) ) );
		if ( ! $ids ) {
			return $response;
		}

		$people = new \WP_REST_Request( 'GET', '/wp/v2/people' );
		$people->set_query_params(
			[
				'include'  => array_values( $ids ),
				'per_page' => 100,
				'_fields'  => 'id,title.rendered,person_summary',
			]
		);
		$result = rest_do_request( $people );
		if ( $result->is_error() ) {
			return $response;
		}

		// Nested REST dispatch does not run WordPress's final _fields filter.
		$rows  = rest_filter_response_fields( $result, rest_get_server(), $people )->get_data();
		$by_id = array_column( $rows, null, 'id' );
		foreach ( $cases as $index => $case ) {
			$cases[ $index ]['discipline_person'] = $by_id[ $case['fields']['person'] ?? 0 ] ?? null;
		}
		$response->set_data( $cases );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/** Resolve the profile header and role history in one batch, including legacy untyped IDs. */
	private function profile_work_entities( array $history ): array {
		$ids = array_filter( wp_parse_id_list( array_column( $history, 'team_id' ) ) );
		if ( ! $ids ) {
			return [];
		}
		_prime_post_caches( $ids, false );
		$access   = new \Rondo\Core\AccessControl( false );
		$entities = [];
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || $post->post_status !== 'publish' || ! in_array( $post->post_type, [ 'team', 'commissie' ], true )
				|| ! $access->user_can_access_post( $id ) ) {
				continue;
			}
			$entities[] = [
				'id'   => $id,
				'type' => $post->post_type,
				'name' => get_the_title( $post ),
				'logo' => get_the_post_thumbnail_url( $post, 'full' ) ?: null,
			];
		}
		return $entities;
	}

	/** Keep the same people collection scope as the compact relationship lookup. */
	private function profile_relatives( array $relationships ): array {
		$ids  = array_filter( wp_parse_id_list( array_column( $relationships, 'related_person_id' ) ) );
		$rows = [];
		foreach ( array_chunk( $ids, 100 ) as $chunk ) {
			$request = new \WP_REST_Request( 'GET', '/wp/v2/people' );
			$request->set_query_params(
				[
					'include'  => $chunk,
					'per_page' => 100,
					'_fields'  => 'id,birth_year,is_deceased',
				]
				);
			$result = rest_do_request( $request );
			if ( ! $result->is_error() ) {
				array_push( $rows, ...rest_filter_response_fields( $result, rest_get_server(), $request )->get_data() );
			}
		}
		return $rows;
	}

	public function add_person_computed_fields( $response, $post, $request ) {
		// Return early if response is an error (e.g., unauthorized access)
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = $response->get_data();

		// Opt-in for compact tables. The standard people controller still scopes
		// which posts are readable and RestFields applies the field permissions.
		$requested = wp_parse_list( $request->get_param( '_fields' ) ?? [] );
		if ( in_array( 'person_summary', $requested, true ) ) {
			$data['person_summary']              = \Rondo\Fields\RestFields::for_post_fields(
				'person',
				(int) $post->ID,
				[ 'first_name', 'infix', 'last_name' ]
			);
			$data['person_summary']['thumbnail'] = get_the_post_thumbnail_url( $post->ID, 'thumbnail' ) ?: null;
		}
		if ( ! $requested || in_array( 'is_deceased', $requested, true ) ) {
			$data['is_deceased'] = \Rondo\People\CommunicationPolicy::is_deceased( (int) $post->ID );
		}
		if ( ! $requested || in_array( 'birth_year', $requested, true ) ) {
			// Get birth year from birthdate field on person
			$data['birth_year'] = null;
			$birthdate          = \Rondo\Fields\Fields::get_for_post( $post->ID, 'birthdate' );
			if ( $birthdate ) {
				$year = (int) gmdate( 'Y', strtotime( $birthdate ) );
				if ( $year > 0 ) {
					$data['birth_year'] = $year;
				}
			}
		}
		if ( $requested && ! array_diff( $requested, [ 'id', 'title', 'title.rendered', 'person_summary', 'birth_year', 'is_deceased', '_links', '_embedded' ] ) ) {
			$response->set_data( $data );
			return $response;
		}

		if ( $request->get_param( 'profile_references' ) && $request->get_method() === 'GET'
			&& (int) $request['id'] === (int) $post->ID && isset( $data['fields'] ) ) {
			$data['work_entities']     = $this->profile_work_entities( (array) ( $data['fields']['work_history'] ?? [] ) );
			$data['profile_relatives'] = $this->profile_relatives( (array) ( $data['fields']['relationships'] ?? [] ) );
		}

		if ( isset( $data['fields']['work_history'] ) && \Rondo\People\RoleEngagements::can_view() ) {
			$data['role_engagements'] = \Rondo\People\RoleEngagements::for_person( (int) $post->ID );
		}

		$is_former_member          = (bool) \Rondo\Fields\Fields::get_for_post( $post->ID, 'former_member' );
		$data['is_current_parent'] = $is_former_member && $this->has_current_child_relationship( $post->ID );

		// Computed data stays outside the editable domain-field payload.
		if ( isset( $data['fields']['relationships'] ) ) {
			$data['children_teams'] = ( new ParentRelationshipService() )->get_children_teams( (int) $post->ID );
		}

		// Expose contributie exclusion flag only to users who may view finance data.
		// Writing it still requires 'financieel' — see the auth_callback in PostTypes.
		if ( \Rondo\Core\UserRoles::can_view_finances() ) {
			$data['exclude_from_contributie'] = (bool) get_post_meta( $post->ID, '_exclude_from_contributie', true );
		}

		// Expose provisioning status for admin AccountCard (Plan 205-02).
		// Primary lookup: _rondo_wp_user_id post meta (set by UserProvisioning::provision()).
		$linked_user_id = (int) get_post_meta( $post->ID, '_rondo_wp_user_id', true ) ?: 0;

		// Fallback lookup: find a WP user with rondo_linked_person_id pointing to this person.
		// This covers admins who linked themselves via Settings without going through provisioning,
		// and any case where update_linked_person was called before the bidirectional fix.
		if ( ! $linked_user_id ) {
			$linked_users = get_users(
				[
					'meta_key'   => 'rondo_linked_person_id',
					'meta_value' => $post->ID,
					'number'     => 1,
					'fields'     => 'ids',
				]
			);
			if ( ! empty( $linked_users ) ) {
				$linked_user_id = (int) $linked_users[0];
				// Backfill the post meta so subsequent requests skip this lookup.
				update_post_meta( $post->ID, \Rondo\Users\UserProvisioning::META_USER_ID, $linked_user_id );
			}
		}

		$data['linked_user_id']        = $linked_user_id ?: null;
		$data['welcome_email_sent_at'] = get_post_meta( $post->ID, '_welcome_email_sent_at', true ) ?: null;
		$data['photo_sync_status']     = PhotoSync::status( (int) $post->ID );
		$data['parent_sync_statuses']  = ( new ParentRelationshipService() )->get_sync_statuses( (int) $post->ID );

		// Expose linked user roles for admin AccountCard.
		if ( $data['linked_user_id'] && current_user_can( 'manage_options' ) ) {
			$user = get_user_by( 'ID', $data['linked_user_id'] );
			if ( $user ) {
				$available_roles                  = \Rondo\Core\UserRoles::get_all_roles();
				$available_roles['administrator'] = [ __( 'Admin', 'rondo' ), [] ];
				$data['linked_user_roles']        = array_values(
					array_intersect( (array) $user->roles, array_keys( $available_roles ) )
				);
				$data['linked_user_role_labels']  = [];

				foreach ( $data['linked_user_roles'] as $role_slug ) {
					$data['linked_user_role_labels'][ $role_slug ] = $available_roles[ $role_slug ][0];
				}

				if ( class_exists( '\\user_switching' ) ) {
					$switch_url = \user_switching::maybe_switch_url( $user );
					if ( $switch_url ) {
						$data['linked_user_switch_url'] = add_query_arg(
							'redirect_to',
							rawurlencode( home_url( '/' ) ),
							wp_specialchars_decode( $switch_url )
						);
					}
				}
			}
		}

		$response->set_data( $data );

		return $response;
	}

	/**
	 * Delegate current-parent eligibility to the shared relationship service.
	 */
	private function has_current_child_relationship( int $person_id ): bool {
		return ( new ParentRelationshipService() )->has_current_child( $person_id );
	}

	/**
	 * Block native field edits on persons marked former_member=true, except for the
	 * former_member toggle itself. A former member with a current child may also
	 * change the contact fields represented by that child's Sportlink parent slot.
	 * Admins (including the rondo-sync service user, which authenticates with
	 * manage_options) bypass the check so the sync can still write to
	 * former-member records.
	 *
	 * Filter signature: rest_pre_insert_{$post_type}. Runs before WordPress
	 * persists a REST insert/update; returning WP_Error aborts the write.
	 *
	 * @param stdClass $prepared_post Sanitized post data ready for insert.
	 * @param WP_REST_Request $request The originating request.
	 * @return stdClass|WP_Error Original $prepared_post to allow, WP_Error to block.
	 */
	public function block_former_member_edits( $prepared_post, $request ) {
		// Skip on create (no existing ID) — this hook is about edits.
		if ( is_wp_error( $prepared_post ) || empty( $prepared_post->ID ) ) {
			return $prepared_post;
		}

		// Admins (incl. the sync service user) are exempt.
		if ( current_user_can( 'manage_options' ) ) {
			return $prepared_post;
		}

		// Existing post's former_member state.
		$is_former = (bool) \Rondo\Fields\Fields::get_for_post( $prepared_post->ID, 'former_member' );
		if ( ! $is_former ) {
			return $prepared_post;
		}

		if ( $this->changed_core_post_fields( $prepared_post, (int) $prepared_post->ID ) || $request->has_param( 'featured_media' ) || $request->has_param( 'meta' ) ) {
			return $this->former_member_readonly_error();
		}

		$fields = \Rondo\Fields\RestFields::request_payload( $request, 'person' );
		if ( empty( $fields ) ) {
			// Non-native field write (e.g., title-only edit) on a former member is
			// also blocked — there's nothing legitimate to change here.
			return $this->former_member_readonly_error();
		}

		// Identify which canonical fields the request actually changes vs. current.
		$current_fields = \Rondo\Fields\Fields::all_for_post( $prepared_post->ID ) ?: [];
		$changed_keys   = [];
		foreach ( $fields as $key => $new_value ) {
			$current = $current_fields[ $key ] ?? null;
			// Loose serialized comparison handles arrays, post relations,
			// native field date-picker formats, etc., without false positives on
			// type coercion.
			if ( maybe_serialize( $new_value ) !== maybe_serialize( $current ) ) {
				$changed_keys[] = $key;
			}
		}

		$allowed_changes = [ 'former_member' ];
		if ( $this->has_current_child_relationship( (int) $prepared_post->ID ) ) {
			$allowed_changes = array_merge(
				$allowed_changes,
				\Rondo\Core\AccessControl::PARENT_SLOT_CONTACT_WRITE_FIELDS
			);
		}

		$other_changes = array_diff( $changed_keys, $allowed_changes );
		if ( empty( $other_changes ) ) {
			return $prepared_post;
		}

		return $this->former_member_readonly_error( $other_changes );
	}

	/**
	 * Require either a personal first name or a company name.
	 *
	 * native field's first_name field is optional so company-only contacts can be saved,
	 * but a person record must never become entirely nameless.
	 *
	 * @param stdClass        $prepared_post Sanitized post data ready for insert.
	 * @param WP_REST_Request $request       Originating REST request.
	 * @return stdClass|WP_Error
	 */
	public function validate_person_identity( $prepared_post, $request ) {
		if ( is_wp_error( $prepared_post ) ) {
			return $prepared_post;
		}

		$fields = \Rondo\Fields\RestFields::request_payload( $request, 'person' );
		if ( empty( $fields ) ) {
			return $prepared_post;
		}

		$post_id      = ! empty( $prepared_post->ID ) ? (int) $prepared_post->ID : 0;
		$first_name   = array_key_exists( 'first_name', $fields ) ? $fields['first_name'] : ( $post_id ? \Rondo\Fields\Fields::get_for_post( $post_id, 'first_name' ) : '' );
		$company_name = array_key_exists( 'company_name', $fields ) ? $fields['company_name'] : ( $post_id ? \Rondo\Fields\Fields::get_for_post( $post_id, 'company_name' ) : '' );
		$person_type  = array_key_exists( 'person_type', $fields ) ? $fields['person_type'] : ( $post_id ? \Rondo\Fields\Fields::get_for_post( $post_id, 'person_type' ) : 'member' );

		if ( trim( (string) $first_name ) === '' && trim( (string) $company_name ) === '' ) {
			return new \WP_Error(
				'rondo_person_name_required',
				__( 'Vul een voornaam of bedrijfsnaam in.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		if ( trim( (string) $first_name ) === '' && $person_type !== 'contact' ) {
			return new \WP_Error(
				'rondo_company_only_contact_required',
				__( 'Alleen contacten en sponsors mogen uitsluitend een bedrijfsnaam hebben.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		return $prepared_post;
	}

	/**
	 * Require an explicit valid pass variant whenever the sponsor role is active.
	 *
	 * @param stdClass        $prepared_post Sanitized post data ready for insert.
	 * @param WP_REST_Request $request       Originating REST request.
	 * @return stdClass|WP_Error
	 */
	public function validate_sponsor_pass_variant( $prepared_post, $request ) {
		if ( is_wp_error( $prepared_post ) ) {
			return $prepared_post;
		}

		$fields = \Rondo\Fields\RestFields::request_payload( $request, 'person' );
		if ( empty( $fields ) ) {
			return $prepared_post;
		}

		$post_id              = ! empty( $prepared_post->ID ) ? (int) $prepared_post->ID : 0;
		$current_is_sponsor   = $post_id ? SponsorStatus::is_sponsor( $post_id ) : false;
		$requested_is_sponsor = array_key_exists( 'is_sponsor', $fields )
			? SponsorStatus::value_is_true( $fields['is_sponsor'] )
			: $current_is_sponsor;
		$has_variant          = array_key_exists( 'sponsor_pass_variant', $fields );
		$variant              = $has_variant ? sanitize_key( (string) $fields['sponsor_pass_variant'] ) : '';
		$allowed              = [
			MembershipPassService::SPONSOR_PASS_VARIANT_BUSINESSCLUB,
			MembershipPassService::SPONSOR_PASS_VARIANT_AWC_SPONSOR,
		];

		if ( $has_variant && $variant !== '' && ! in_array( $variant, $allowed, true ) ) {
			return $this->sponsor_pass_variant_error();
		}

		$current_variant   = $post_id ? MembershipPassService::get_sponsor_pass_variant( $post_id ) : '';
		$effective_variant = $has_variant ? $variant : $current_variant;
		if ( $requested_is_sponsor && ! in_array( $effective_variant, $allowed, true ) ) {
			return $this->sponsor_pass_variant_error();
		}

		return $prepared_post;
	}

	/**
	 * Build the validation error for a missing or invalid Sponsor pass variant.
	 *
	 * @return WP_Error
	 */
	private function sponsor_pass_variant_error() {
		return new \WP_Error(
			'rondo_sponsor_pass_variant_required',
			sprintf(
				/* translators: 1: Businessclub label, 2: sponsor label. */
				__( 'Kies %1$s of %2$s als pasvariant.', 'rondo' ),
				\Rondo\Config\ClubConfig::get_sponsor_role_labels()['businessclub'],
				\Rondo\Config\ClubConfig::get_sponsor_role_labels()['awc_sponsor']
			),
			[ 'status' => 400 ]
		);
	}

	/**
	 * Keep partial people-editors inside the fields their capability owns.
	 *
	 * Two capabilities grant person edit without granting full people management,
	 * and a role can hold both:
	 *
	 * - `sponsorbeheer` owns the sponsor fields, and may create contact+sponsor
	 *   records outright.
	 * - `vrijwilligers` owns the contact fields on any person.
	 *
	 * The allowed set is therefore the **union** of what the caller's capabilities
	 * grant. Enforcing them as two independent guards would deadlock: each would
	 * refuse what the other allows, and a user holding both could edit nothing.
	 *
	 * Core REST create permissions are capability-based and have no post ID yet,
	 * so record creation is handled separately and stays sponsor-only.
	 *
	 * @param stdClass        $prepared_post Sanitized post data ready for insert.
	 * @param WP_REST_Request $request       Originating REST request.
	 * @return stdClass|WP_Error
	 */
	public function enforce_person_field_scope( $prepared_post, $request ) {
		if ( is_wp_error( $prepared_post ) || \Rondo\Core\AccessControl::can_edit_people() ) {
			return $prepared_post;
		}

		$may_manage_sponsors = \Rondo\Core\AccessControl::can_manage_sponsors();
		$may_edit_contact    = \Rondo\Core\AccessControl::can_edit_person_contact();

		if ( ! $may_manage_sponsors && ! $may_edit_contact ) {
			return $prepared_post; // No partial editing capability — core caps already decided.
		}

		$fields  = \Rondo\Fields\RestFields::request_payload( $request, 'person' );
		$post_id = ! empty( $prepared_post->ID ) ? (int) $prepared_post->ID : 0;

		if ( $post_id === 0 ) {
			// Sponsor contacts are created through /rondo/v1/sponsors/{id}/contacts,
			// which creates the person and relationship together. Partial people
			// editors never mint standalone person records through wp/v2.
			return $this->person_field_scope_error();
		}

		// A record's own identity fields stay with its owner: a sponsor manager
		// may not un-sponsor a record or change its type.
		$is_sponsor_record = SponsorStatus::is_sponsor( $post_id );
		if ( $may_manage_sponsors && $is_sponsor_record ) {
			$current_type = sanitize_key( (string) get_post_meta( $post_id, 'person_type', true ) );
			if ( array_key_exists( 'is_sponsor', $fields ) && ! SponsorStatus::value_is_true( $fields['is_sponsor'] ) ) {
				return $this->person_field_scope_error();
			}
			if ( array_key_exists( 'person_type', $fields )
				&& sanitize_key( (string) $fields['person_type'] ) !== $current_type ) {
				return $this->person_field_scope_error();
			}
		}

		$allowed_fields = $this->allowed_person_fields( $post_id, $may_manage_sponsors, $may_edit_contact );

		if ( $allowed_fields === null ) {
			return $this->person_field_scope_error();
		}

		if ( $allowed_fields === self::ALL_FIELDS_ALLOWED ) {
			return $prepared_post;
		}

		// Judge the request on what it changes. An unchanged field arriving in a
		// request must not be read as an attempted edit.
		$blocked_fields = array_values(
			array_diff( $this->changed_field_keys( $post_id, $fields ), $allowed_fields )
		);

		if ( ! empty( $blocked_fields ) ) {
			return $this->person_field_scope_error( $blocked_fields );
		}

		// With `edit_post` granted, core post fields are otherwise wide open —
		// `status: draft` alone would hide a member from every list in the app.
		$blocked_core = $this->changed_core_post_fields( $prepared_post, $post_id );
		if ( ! empty( $blocked_core ) ) {
			return $this->person_field_scope_error( $blocked_core );
		}

		return $prepared_post;
	}

	/** Sentinel: every field may be written (a sponsor-only record, for its manager). */
	private const ALL_FIELDS_ALLOWED = [ '*' ];

	/**
	 * The union of person fields the caller's capabilities may write.
	 *
	 * @param int  $post_id             Person being edited.
	 * @param bool $may_manage_sponsors Caller holds `sponsorbeheer`.
	 * @param bool $may_edit_contact    Caller holds `vrijwilligers`.
	 * @return string[]|null Allowed field names, ALL_FIELDS_ALLOWED, or null when
	 *                       the record is out of scope entirely.
	 */
	private function allowed_person_fields( int $post_id, bool $may_manage_sponsors, bool $may_edit_contact ) {
		$allowed = [];

		if ( $may_manage_sponsors && SponsorStatus::is_sponsor( $post_id ) ) {
			// A sponsor-only record is wholly the sponsor manager's — they created
			// it. A dual-role member is not: there the sponsor fields are the grant.
			if ( ! SponsorStatus::is_dual_role( $post_id ) ) {
				return self::ALL_FIELDS_ALLOWED;
			}

			$allowed = array_merge( $allowed, [ 'company_name', 'is_sponsor', 'sponsor_pass_variant' ] );
		}

		if ( $may_edit_contact ) {
			$allowed = array_merge( $allowed, \Rondo\Core\AccessControl::CONTACT_WRITE_FIELDS );
		}

		return empty( $allowed ) ? null : array_values( array_unique( $allowed ) );
	}

	/**
	 * native field keys whose submitted value differs from what is stored.
	 *
	 * @param int   $post_id Person post ID.
	 * @param array $fields     Submitted native field payload.
	 * @return string[]
	 */
	private function changed_field_keys( int $post_id, array $fields ): array {
		$current = \Rondo\Fields\Fields::all_for_post( $post_id ) ?: [];
		$changed = [];

		foreach ( $fields as $key => $new_value ) {
			if ( maybe_serialize( $new_value ) !== maybe_serialize( $current[ $key ] ?? null ) ) {
				$changed[] = $key;
			}
		}

		return $changed;
	}

	/**
	 * Core post fields the request would change. Partial editors may change none.
	 *
	 * @param stdClass $prepared_post Prepared post object.
	 * @param int      $post_id       Existing person post ID.
	 * @return string[]
	 */
	private function changed_core_post_fields( $prepared_post, int $post_id ): array {
		$existing = get_post( $post_id );
		if ( ! $existing ) {
			return [];
		}

		$blocked = [];
		foreach ( [ 'post_status', 'post_title', 'post_author', 'post_name', 'post_type', 'post_content', 'post_excerpt', 'post_password', 'post_date', 'post_date_gmt', 'post_parent', 'menu_order', 'comment_status', 'ping_status' ] as $field ) {
			if ( isset( $prepared_post->$field ) && (string) $prepared_post->$field !== (string) $existing->$field ) {
				$blocked[] = $field;
			}
		}

		return $blocked;
	}

	/**
	 * Build the person field-scope error.
	 *
	 * @param array $blocked_fields Fields outside the caller's allowlist.
	 * @return WP_Error
	 */
	private function person_field_scope_error( array $blocked_fields = [] ) {
		$data = [ 'status' => 403 ];
		if ( ! empty( $blocked_fields ) ) {
			$data['blocked_fields'] = array_values( $blocked_fields );
		}

		return new \WP_Error(
			'rondo_person_field_scope',
			__( 'Je mag alleen de velden bewerken die bij jouw rol horen.', 'rondo' ),
			$data
		);
	}

	/**
	 * Build the standard WP_Error returned when a non-admin tries to edit
	 * a former member's data.
	 *
	 * @param array $blocked_fields Names of the fields the caller tried to change.
	 * @return WP_Error
	 */
	protected function former_member_readonly_error( array $blocked_fields = [] ) {
		$message = __(
			'Deze persoon is gemarkeerd als oud-lid en kan niet worden bewerkt. Zet eerst "Oud-lid" uit als je de gegevens wilt aanpassen.',
			'rondo'
		);
		$data    = [ 'status' => 403 ];
		if ( ! empty( $blocked_fields ) ) {
			$data['blocked_fields'] = array_values( $blocked_fields );
		}
		return new \WP_Error( 'rondo_former_member_readonly', $message, $data );
	}

	/**
	 * Server-side filter on the ?former_member=0|1 query param for GET
	 * /wp/v2/people. Pushes the predicate into the meta query instead of
	 * making clients fetch everything and filter client-side.
	 *
	 * - `former_member=0` (or `false`, `no`) → only members whose
	 *   former_member meta is NOT '1'. Matches "no value at all" too, so
	 *   newly-created persons that haven't been touched yet show up.
	 * - `former_member=1` (or `true`, `yes`) → only members where
	 *   former_member meta is '1'.
	 * - Any other value (incl. missing param) → no filter applied.
	 *
	 * @param array $args WP_Query args being built for this REST call.
	 * @param WP_REST_Request $request
	 * @return array
	 */
	public function filter_by_former_member( $args, $request ) {
		$param = $request->get_param( 'former_member' );
		if ( $param === null || $param === '' ) {
			return $args;
		}

		$truthy = [ '1', 1, 'true', true, 'yes' ];
		$falsy  = [ '0', 0, 'false', false, 'no' ];

		if ( in_array( $param, $truthy, true ) ) {
			$args['meta_query'] = array_merge(
				$args['meta_query'] ?? [],
				[
					[
						'key'   => 'former_member',
						'value' => '1',
					],
				]
				);
			return $args;
		}

		if ( in_array( $param, $falsy, true ) ) {
			$args['meta_query'] = array_merge(
				$args['meta_query'] ?? [],
				[
					[
						'relation' => 'OR',
						[
							'key'     => 'former_member',
							'compare' => 'NOT EXISTS',
						],
						[
							'key'     => 'former_member',
							'value'   => '1',
							'compare' => '!=',
						],
					],
				]
				);
			return $args;
		}

		return $args;
	}

	/**
	 * Check if current user can bulk update the specified people
	 *
	 * Verifies that the current user owns all posts in the request.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return bool|WP_Error True if user owns all posts, WP_Error otherwise.
	 */
	public function check_bulk_update_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'You must be logged in to perform this action.', 'rondo' ),
				[ 'status' => 401 ]
			);
		}

		$ids             = $request->get_param( 'ids' );
		$current_user_id = get_current_user_id();
		$is_admin        = current_user_can( 'manage_options' );

		foreach ( $ids as $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post || $post->post_type !== 'person' ) {
				return new \WP_Error(
					'rest_invalid_id',
					// translators: %d is the person post ID.
				sprintf( __( 'Person with ID %d not found.', 'rondo' ), $post_id ),
					[ 'status' => 404 ]
				);
			}

			// Must be post author or admin
			if ( (int) $post->post_author !== $current_user_id && ! $is_admin ) {
				return new \WP_Error(
					'rest_forbidden',
					// translators: %d is the person post ID.
				sprintf( __( 'You do not have permission to update person with ID %d.', 'rondo' ), $post_id ),
					[ 'status' => 403 ]
				);
			}
		}

		return true;
	}

	/**
	 * Bulk update multiple people
	 *
	 * Updates organization for multiple people at once.
	 *
	 * Supported updates:
	 * - organization_id: Team post ID to set as current employer (null to clear)
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return WP_REST_Response Response with success/failure details.
	 */
	public function bulk_update_people( $request ) {
		$ids     = $request->get_param( 'ids' );
		$updates = $request->get_param( 'updates' );

		$updated = [];
		$failed  = [];

		foreach ( $ids as $post_id ) {
			try {
				// Update organization assignment if provided
				if ( array_key_exists( 'organization_id', $updates ) ) {
					$org_id = $updates['organization_id'];

					// Get current work_history
					$work_history = \Rondo\Fields\Fields::get_for_post( $post_id, 'work_history' ) ?: [];

					if ( $org_id === null ) {
						// Clear current organization: set is_current=false on all entries
						foreach ( $work_history as &$job ) {
							$job['is_current'] = false;
						}
						unset( $job ); // Unset reference to avoid issues
					} else {
						// Check if team already exists in work history
						$found = false;
						foreach ( $work_history as &$job ) {
							$job['is_current'] = ( (int) $job['team'] === (int) $org_id );
							if ( (int) $job['team'] === (int) $org_id ) {
								$found = true;
							}
						}
						unset( $job ); // Unset reference to avoid issues

						// If team not in history, add new entry
						if ( ! $found ) {
							$work_history[] = [
								'team'       => $org_id,
								'job_title'  => '',
								'start_date' => '',
								'end_date'   => '',
								'is_current' => true,
							];
						}
					}

					\Rondo\Fields\Fields::update_for_post( $post_id, 'work_history', $work_history );
				}

				$updated[] = $post_id;
			} catch ( Exception $e ) {
				$failed[] = [
					'id'    => $post_id,
					'error' => $e->getMessage(),
				];
			}
		}

		return rest_ensure_response(
			[
				'success' => empty( $failed ),
				'updated' => $updated,
				'failed'  => $failed,
			]
		);
	}

	/**
	 * Send onboarding emails to a batch of people.
	 *
	 * Skips people who already received the email; records a timestamp on
	 * successful sends so they drop out of the onboarding list. People with no
	 * email are reported back so the caller can flag them — they do not fail
	 * the whole batch.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response
	 */
	public function send_onboarding_emails( $request ) {
		$person_ids = $request->get_param( 'person_ids' );
		$type       = $request->get_param( 'type' );

		$sender  = new \Rondo\Notifications\OnboardingEmailSender();
		$results = [];
		$counts  = [
			'sent'         => 0,
			'already_sent' => 0,
			'no_email'     => 0,
			'send_failed'  => 0,
			'not_found'    => 0,
			'invalid_type' => 0,
		];

		foreach ( $person_ids as $person_id ) {
			$result    = $sender->send( (int) $person_id, $type );
			$results[] = $result;
			if ( isset( $counts[ $result['status'] ] ) ) {
				++$counts[ $result['status'] ];
			}
		}

		return rest_ensure_response(
			[
				'success' => $counts['send_failed'] === 0 && $counts['invalid_type'] === 0,
				'type'    => $type,
				'counts'  => $counts,
				'results' => $results,
			]
		);
	}

	/**
	 * Validate a canonical orderby parameter or a bounded legacy alias.
	 *
	 * @param string $param The orderby value to validate.
	 * @return bool True if valid, false otherwise.
	 */
	public function validate_orderby_param( $param ) {
		return $this->resolve_orderby_definition( (string) $param ) !== null;
	}

	/**
	 * Resolve an order identifier to its canonical public name and storage metadata.
	 *
	 * The public source of truth is `field_{canonical_name}`. During the compatibility
	 * window, `custom_{storage_name}` is accepted and normalized through the registry.
	 *
	 * @return array{identifier:string,storage_name:?string,type:?string}|null
	 */
	private function resolve_orderby_definition( string $param ): ?array {
		$built_in_fields = [
			'first_name',
			'last_name',
			'modified',
			'birthdate',
			'organization',
		];
		if ( in_array( $param, $built_in_fields, true ) ) {
			return [
				'identifier'   => $param,
				'storage_name' => null,
				'type'         => null,
			];
		}

		$is_canonical = strpos( $param, 'field_' ) === 0;
		$is_legacy    = strpos( $param, 'custom_' ) === 0;
		if ( ! $is_canonical && ! $is_legacy ) {
			return null;
		}

		$identifier = substr( $param, 6 + ( $is_legacy ? 1 : 0 ) );

		// `date_time_picker` stores `Y-m-d H:i:s`, so the default text ORDER BY
		// below already sorts it chronologically — the same reason `date_picker`
		// (stored as `Ymd`) needs no branch of its own. Leaving it out made every
		// VOG list sort a hard 400: the "1e email", "Justis" and "Herinnering"
		// columns are all `date_time_picker`.
		$sortable_types = [ 'text', 'textarea', 'number', 'date', 'date_picker', 'date_time_picker', 'select', 'email', 'url', 'true_false' ];

		try {
			$definition = Registry::resolve( 'person', $identifier );
			if ( ! in_array( $definition['type'], $sortable_types, true ) ) {
				return null;
			}

			return [
				'identifier'   => 'field_' . $definition['canonical_name'],
				'storage_name' => $definition['storage_name'],
				'type'         => $definition['type'],
			];
		} catch ( \InvalidArgumentException $error ) {
			// Dynamic definitions join the native registry in Phase F. Until then,
			// their immutable canonical field name is the compatibility storage key.
		}

		$manager = new Manager();
		$fields  = $manager->get_fields( 'person', false );
		foreach ( $fields as $field ) {
			$canonical_name = isset( $field['rondo_canonical_name'] )
				? (string) $field['rondo_canonical_name']
				: str_replace( '-', '_', (string) $field['name'] );
			$matches        = $is_canonical ? $canonical_name === $identifier : $field['name'] === $identifier;
			if ( $matches && in_array( $field['type'], $sortable_types, true ) ) {
				return [
					'identifier'   => 'field_' . $canonical_name,
					'storage_name' => (string) $field['name'],
					'type'         => (string) $field['type'],
				];
			}
		}

		return null;
	}

	/**
	 * Resolve both supported person/account links, ignoring deleted users.
	 *
	 * @return int[] Person IDs with an existing account. Callers must apply access controls.
	 */
	private function get_people_with_accounts(): array {
		$user_ids = get_users( [ 'fields' => 'ID' ] );
		if ( empty( $user_ids ) ) {
			return [];
		}

		update_meta_cache( 'user', $user_ids );
		$person_ids = [];
		foreach ( $user_ids as $user_id ) {
			$person_id = (int) get_user_meta( $user_id, 'rondo_linked_person_id', true );
			if ( $person_id > 0 ) {
				$person_ids[] = $person_id;
			}
		}

		$post_links = get_posts(
			[
				'post_type'        => 'person',
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_query'       => [
					[
						'key'     => \Rondo\Users\UserProvisioning::META_USER_ID,
						'value'   => $user_ids,
						'compare' => 'IN',
						'type'    => 'NUMERIC',
					],
				],
			]
		);

		return array_values( array_unique( array_map( 'intval', array_merge( $person_ids, $post_links ) ) ) );
	}

	/** Resolve compound columns and preserve the canonical REST field allowlist. */
	private static function directory_fields( array $columns ): array {
		$dependencies = [
			'first_name'      => [ 'wacht_op_overschrijving' ],
			'team'            => [ 'work_history' ],
			'characteristics' => [ 'spelactiviteit', 'knvb_id', 'huidig_vrijwilliger', 'person_type' ],
			'type_lid'        => [ 'person_type', 'is_sponsor', 'isparent', 'knvb_id' ],
			'email'           => [ 'email_1', 'email_2' ],
			'phone'           => [ 'mobile_1', 'mobile_2', 'telephone_1', 'telephone_2' ],
		];
		$names        = $columns;
		foreach ( $columns as $column ) {
			if ( in_array( $column, [ 'address', 'postal_code', 'city', 'country' ], true ) ) {
				$names[] = 'addresses';
			}
			$names = array_merge( $names, $dependencies[ $column ] ?? [] );
		}
		return array_keys( array_intersect_key( Registry::fields_for( 'person' ), array_flip( $names ) ) );
	}

	/**
	 * Get filtered and paginated people
	 *
	 * Returns people with server-side filtering, sorting, and pagination.
	 * Uses optimized $wpdb queries with JOINs to fetch data in minimal queries.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response Response with people array and pagination info.
	 */
	public function get_filtered_people( $request ) {
		global $wpdb;

		$shift_status = (string) $request->get_param( 'shift_status' );
		$with_shifts  = $shift_status !== '' || $request->get_param( 'include_shift_progress' );
		if ( $with_shifts && ! PeopleShiftProgress::can_view() ) {
			return new \WP_Error( 'rondo_shift_progress_forbidden', 'Alleen Bestuur en Vrijwilligers mogen dit overzicht bekijken.', [ 'status' => 403 ] );
		}
		$shift_progress = $with_shifts ? ( new PeopleShiftProgress() )->for_season() : [];

		// Extract validated parameters
		$page             = (int) $request->get_param( 'page' );
		$per_page         = (int) $request->get_param( 'per_page' );
		$ownership        = $request->get_param( 'ownership' );
		$modified_days    = $request->get_param( 'modified_days' );
		$birth_year_from  = $request->get_param( 'birth_year_from' );
		$birth_year_to    = $request->get_param( 'birth_year_to' );
		$birth_month      = $request->get_param( 'birth_month' );
		$orderby          = (string) $request->get_param( 'orderby' );
		$order_definition = $this->resolve_orderby_definition( $orderby );
		if ( $order_definition === null ) {
			$order_definition = $this->resolve_orderby_definition( 'first_name' );
		}
		$orderby           = $order_definition['identifier'];
		$order             = strtoupper( $request->get_param( 'order' ) );
		$first_name_filter = trim( (string) $request->get_param( 'first_name' ) );
		$last_name_filter  = trim( (string) $request->get_param( 'last_name' ) );

		// Custom field filter parameters
		$huidig_vrijwilliger       = $request->get_param( 'huidig_vrijwilliger' );
		$financiele_blokkade       = $request->get_param( 'financiele_blokkade' );
		$type_lid                  = $request->get_param( 'type_lid' );
		$person_type               = $request->get_param( 'person_type' );
		$is_sponsor                = $request->get_param( 'is_sponsor' );
		$knvb_bekend               = $request->get_param( 'knvb_bekend' );
		$is_parent                 = $request->get_param( 'is_parent' );
		$has_rondo_account         = (string) $request->get_param( 'has_rondo_account' );
		$is_businessclub_member    = $request->get_param( 'is_businessclub_member' );
		$foto_missing              = $request->get_param( 'foto_missing' );
		$vog_missing               = $request->get_param( 'vog_missing' );
		$vog_required              = $request->get_param( 'vog_required' );
		$vog_older_than_years      = $request->get_param( 'vog_older_than_years' );
		$vog_expiring_within_days  = $request->get_param( 'vog_expiring_within_days' );
		$vog_email_status          = $request->get_param( 'vog_email_status' );
		$vog_type                  = $request->get_param( 'vog_type' );
		$leeftijdsgroep            = $request->get_param( 'leeftijdsgroep' );
		$vog_justis_status         = $request->get_param( 'vog_justis_status' );
		$vog_reminder_status       = $request->get_param( 'vog_reminder_status' );
		$include_former            = $request->get_param( 'include_former' );
		$include_deceased          = $request->get_param( 'include_deceased' );
		$lid_tot_future            = $request->get_param( 'lid_tot_future' );
		$lid_tot_season            = $request->get_param( 'lid_tot_season' );
		$lid_sinds_season          = $request->get_param( 'lid_sinds_season' );
		$spelactiviteit_no_team    = $request->get_param( 'spelactiviteit_no_team' );
		$spelend_lid               = $request->get_param( 'spelend_lid' );
		$wacht_op_overschrijving   = $request->get_param( 'wacht_op_overschrijving' );
		$onboarding_new_members    = $request->get_param( 'onboarding_new_members' );
		$onboarding_new_volunteers = $request->get_param( 'onboarding_new_volunteers' );

		// Cancellation-this-season filter implies former members must be visible:
		// once lid-tot has passed, Sportlink flips `former_member` to '1', and the
		// default people query hides those. Auto-flip include_former so the user
		// sees every cancellation in the season window, not just the not-yet-expired ones.
		if ( $lid_tot_season === '1' ) {
			$include_former = '1';
		}

		// Deceased people are normally former members. Selecting them should be
		// sufficient on its own instead of requiring two coupled UI filters.
		if ( $include_deceased === '1' ) {
			$include_former = '1';
		}

		// Filtering or sorting on a field the caller may not read would hand them
		// its value through result membership and result order. Drop both silently:
		// erroring would confirm the field exists just as loudly.
		if ( \Rondo\Core\AccessControl::field_is_hidden( 'financiele_blokkade' ) ) {
			$financiele_blokkade = null;
		}
		if ( $order_definition['storage_name'] !== null
			&& \Rondo\Core\AccessControl::field_is_hidden( $order_definition['storage_name'] ) ) {
			$order_definition = $this->resolve_orderby_definition( 'first_name' );
			$orderby          = 'first_name';
		}

		// Double-check access control (permission_callback should have caught this,
		// but custom $wpdb queries bypass pre_get_posts hooks, so we verify explicitly)
		if ( ! is_user_logged_in() ) {
			return rest_ensure_response(
				[
					'people'      => [],
					'total'       => 0,
					'page'        => $page,
					'total_pages' => 0,
				]
			);
		}

		$offset = ( $page - 1 ) * $per_page;

		// Check if VOG-only user (should only see volunteers)
		$current_user_id = get_current_user_id();
		$volunteers_only = \Rondo\Core\AccessControl::is_vog_only_user( $current_user_id );

		// Build query components
		$select_fields  = 'p.ID, p.post_title, p.post_modified, p.post_author';
		$join_clauses   = [];
		$where_clauses  = [
			"p.post_type = 'person'",
			"p.post_status = 'publish'",
		];
		$prepare_values = [];

		// Former member handling
		$join_clauses[] = "LEFT JOIN {$wpdb->postmeta} fm ON p.ID = fm.post_id AND fm.meta_key = 'former_member'";
		if ( $include_former !== '1' ) {
			// Default: exclude former members
			$where_clauses[] = "(fm.meta_value IS NULL OR fm.meta_value = '' OR fm.meta_value = '0')";
		}
		$select_fields .= ', fm.meta_value AS is_former_member';

		// Deceased people stay available for historical lookup, but are excluded
		// from normal lists and CSV exports unless explicitly requested.
		$join_clauses[] = "LEFT JOIN {$wpdb->postmeta} deceased ON p.ID = deceased.post_id AND deceased.meta_key = 'datum-overlijden'";
		if ( $include_deceased !== '1' ) {
			$where_clauses[] = "(deceased.meta_value IS NULL OR deceased.meta_value = '')";
		}
		$select_fields .= ', deceased.meta_value AS date_of_death';

		// Always JOIN meta for first_name, infix, and last_name (needed for display and sorting)
		$join_clauses['fn'] = "LEFT JOIN {$wpdb->postmeta} fn ON p.ID = fn.post_id AND fn.meta_key = 'first_name'";
		$join_clauses['ix'] = "LEFT JOIN {$wpdb->postmeta} ix ON p.ID = ix.post_id AND ix.meta_key = 'infix'";
		$join_clauses['ln'] = "LEFT JOIN {$wpdb->postmeta} ln ON p.ID = ln.post_id AND ln.meta_key = 'last_name'";
		$join_clauses['tm'] = "LEFT JOIN {$wpdb->postmeta} tm ON p.ID = tm.post_id AND tm.meta_key = 'team'";
		$select_fields     .= ', fn.meta_value AS first_name, ix.meta_value AS infix, ln.meta_value AS last_name';
		$select_fields     .= ', tm.meta_value AS team_id';

		// Legacy company-only contacts remain available by ID, but do not belong
		// in the people directory or its CSV export. Apply this before pagination
		// and counting; people with a company and either personal name stay visible.
		// Other consumers, including the invoice address book, still need them.
		if ( $request->get_param( 'exclude_companies' ) ) {
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} company ON p.ID = company.post_id AND company.meta_key = 'company_name'";
			$where_clauses[] = "(TRIM(COALESCE(company.meta_value, '')) = '' OR TRIM(COALESCE(fn.meta_value, '')) != '' OR TRIM(COALESCE(ln.meta_value, '')) != '')";
		}

		if ( $first_name_filter !== '' ) {
			$where_clauses[]  = 'fn.meta_value LIKE %s';
			$prepare_values[] = '%' . $wpdb->esc_like( $first_name_filter ) . '%';
		}
		if ( $last_name_filter !== '' ) {
			$where_clauses[]  = "CONCAT_WS(' ', NULLIF(ix.meta_value, ''), ln.meta_value) LIKE %s";
			$prepare_values[] = '%' . $wpdb->esc_like( $last_name_filter ) . '%';
		}

		$has_birthdate_join    = false;
		$birthdate_value_sql   = "CASE
			WHEN br.meta_value REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' OR br.meta_value REGEXP '^[0-9]{8}$' THEN br.meta_value
			WHEN bd.meta_value REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' OR bd.meta_value REGEXP '^[0-9]{8}$' THEN bd.meta_value
			ELSE NULL
		END";
		$ensure_birthdate_join = static function () use ( &$has_birthdate_join, &$join_clauses, $wpdb ) {
			if ( ! $has_birthdate_join ) {
				$join_clauses[]     = "LEFT JOIN {$wpdb->postmeta} bd ON p.ID = bd.post_id AND bd.meta_key = '_birthdate'";
				$join_clauses[]     = "LEFT JOIN {$wpdb->postmeta} br ON p.ID = br.post_id AND br.meta_key = 'birthdate'";
				$has_birthdate_join = true;
			}
		};

		// VOG-only users can only see volunteers
		if ( $volunteers_only ) {
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} vog_hv ON p.ID = vog_hv.post_id AND vog_hv.meta_key = 'huidig-vrijwilliger'";
			$where_clauses[] = "(vog_hv.meta_value = '1')";
		}

		// Use the same age-group/team/household boundary as individual records.
		$visible    = \Rondo\Core\AccessControl::visible_person_ids_or_null( $current_user_id );
		$child_team = (int) $request->get_param( 'child_team' );
		if ( $child_team > 0 ) {
			$matching_ids = ( new ParentRelationshipService() )->get_parent_ids_for_team( $child_team );
			$visible      = $visible === null ? $matching_ids : array_values( array_intersect( $visible, $matching_ids ) );
			$visible      = $visible ?: [ 0 ];
		}
		if ( $has_rondo_account !== '' ) {
			$account_ids = $this->get_people_with_accounts();
			$args        = [
				'post_type'        => 'person',
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			];
			if ( $has_rondo_account === '1' ) {
				$args['post__in'] = $account_ids ?: [ 0 ];
			} else {
				$args['post__not_in'] = $account_ids;
			}
			$matching_ids = get_posts( $args );
			$visible      = $visible === null ? $matching_ids : array_values( array_intersect( $visible, $matching_ids ) );
			$visible      = $visible ?: [ 0 ];
		}
		if ( $visible !== null ) {
			$id_placeholders = implode( ', ', array_fill( 0, count( $visible ), '%d' ) );
			$where_clauses[] = "p.ID IN ($id_placeholders)";
			$prepare_values  = array_merge( $prepare_values, $visible );
		}

		// Ownership filter
		if ( $ownership === 'mine' ) {
			$where_clauses[]  = 'p.post_author = %d';
			$prepare_values[] = get_current_user_id();
		} elseif ( $ownership === 'shared' ) {
			$where_clauses[]  = 'p.post_author != %d';
			$prepare_values[] = get_current_user_id();
		}

		// Modified date filter
		if ( $modified_days !== null ) {
			$date_threshold   = gmdate( 'Y-m-d H:i:s', strtotime( "-{$modified_days} days" ) );
			$where_clauses[]  = 'p.post_modified >= %s';
			$prepare_values[] = $date_threshold;
		}

		// Birth year filter (supports denormalized _birthdate and direct birthdate meta)
		if ( $birth_year_from !== null || $birth_year_to !== null ) {
			$ensure_birthdate_join();
			$birth_year_expr = "CAST(SUBSTRING(REPLACE($birthdate_value_sql, '-', ''), 1, 4) AS UNSIGNED)";

			if ( $birth_year_from !== null && $birth_year_to !== null ) {
				// Range filter
				$where_clauses[]  = "$birth_year_expr BETWEEN %d AND %d";
				$prepare_values[] = $birth_year_from;
				$prepare_values[] = $birth_year_to;
			} elseif ( $birth_year_from !== null ) {
				// Minimum year only (treat as exact match for single year)
				$where_clauses[]  = "$birth_year_expr = %d";
				$prepare_values[] = $birth_year_from;
			} else {
				// Maximum year only (treat as exact match for single year)
				$where_clauses[]  = "$birth_year_expr = %d";
				$prepare_values[] = $birth_year_to;
			}
		}

		// Birth month filter (1-12) on normalized birthdate value.
		if ( $birth_month !== null ) {
			$ensure_birthdate_join();
			$where_clauses[]  = "CAST(SUBSTRING(REPLACE($birthdate_value_sql, '-', ''), 5, 2) AS UNSIGNED) = %d";
			$prepare_values[] = $birth_month;
		}

		// Custom field filters
		// Note: These use hardcoded field names for the specific Sportlink integration fields

		// Huidig vrijwilliger (current volunteer) - boolean filter
		if ( $huidig_vrijwilliger !== null && $huidig_vrijwilliger !== '' ) {
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} hv ON p.ID = hv.post_id AND hv.meta_key = 'huidig-vrijwilliger'";
			$where_clauses[] = $huidig_vrijwilliger === '1'
				? "(hv.meta_value = '1')"
				: "(hv.meta_value IS NULL OR hv.meta_value = '' OR hv.meta_value = '0')";
		}

		// VOG overviews include only volunteers with at least one active,
		// non-exempt role. This remains separate from volunteer status itself.
		if ( $vog_required === '1' ) {
			$required_person_ids = \Rondo\VOG\VOGRequirement::get_required_person_ids();
			if ( empty( $required_person_ids ) ) {
				$where_clauses[] = '1 = 0';
			} else {
				$id_placeholders = implode( ', ', array_fill( 0, count( $required_person_ids ), '%d' ) );
				$where_clauses[] = "p.ID IN ($id_placeholders)";
				$prepare_values  = array_merge( $prepare_values, $required_person_ids );
			}
		}

		// Financiele blokkade (financial block) - boolean filter
		if ( $financiele_blokkade !== null && $financiele_blokkade !== '' ) {
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} fb ON p.ID = fb.post_id AND fb.meta_key = 'financiele-blokkade'";
			$where_clauses[] = $financiele_blokkade === '1'
				? "(fb.meta_value = '1' OR fb.meta_value = 'Ja')"
				: "(fb.meta_value IS NULL OR fb.meta_value = '' OR fb.meta_value = '0' OR fb.meta_value = 'Nee')";
		}

		// Type lid (member type) - select filter
		if ( ! empty( $type_lid ) ) {
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} tl ON p.ID = tl.post_id AND tl.meta_key = 'type-lid'";
			$where_clauses[]  = 'tl.meta_value = %s';
			$prepare_values[] = $type_lid;
		}

		// Rondo person type. Legacy records without this field are members/parents.
		if ( ! empty( $person_type ) ) {
			$join_clauses[] = "LEFT JOIN {$wpdb->postmeta} pt ON p.ID = pt.post_id AND pt.meta_key = 'person_type'";
			if ( $person_type === 'contact' ) {
				$where_clauses[]  = 'pt.meta_value = %s';
				$prepare_values[] = $person_type;
			} else {
				$where_clauses[] = "(pt.meta_value IS NULL OR pt.meta_value = '' OR pt.meta_value = 'member')";
			}
		}

		// Sponsor contact status is relationship-derived and can overlap either person type.
		if ( $is_sponsor !== null && $is_sponsor !== '' ) {
			$sponsor_person_ids = SponsorRelations::active_person_ids();
			if ( empty( $sponsor_person_ids ) ) {
				if ( $is_sponsor === '1' ) {
					$where_clauses[] = '1 = 0';
				}
			} else {
				$id_placeholders = implode( ', ', array_fill( 0, count( $sponsor_person_ids ), '%d' ) );
				$where_clauses[] = $is_sponsor === '1'
					? "p.ID IN ($id_placeholders)"
					: "p.ID NOT IN ($id_placeholders)";
				$prepare_values  = array_merge( $prepare_values, $sponsor_person_ids );
			}
		}

		// KNVB registration is present when the canonical KNVB ID has a value.
		if ( $knvb_bekend !== null && $knvb_bekend !== '' ) {
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} kb ON p.ID = kb.post_id AND kb.meta_key = 'knvb-id'";
			$where_clauses[] = $knvb_bekend === '1'
				? "(kb.meta_value IS NOT NULL AND kb.meta_value != '')"
				: "(kb.meta_value IS NULL OR kb.meta_value = '')";
		}

		// Parent/guardian is a relationship-derived role, not a stored person flag.
		if ( $is_parent === '1' ) {
			$parent_ids = $this->get_current_parent_ids();
			if ( empty( $parent_ids ) ) {
				$where_clauses[] = '1 = 0';
			} else {
				$id_placeholders = implode( ', ', array_fill( 0, count( $parent_ids ), '%d' ) );
				$where_clauses[] = "p.ID IN ($id_placeholders)";
				$prepare_values  = array_merge( $prepare_values, $parent_ids );
			}
		}

		// Businessclub membership follows the active sponsor company's role.
		if ( $is_businessclub_member !== null && $is_businessclub_member !== '' ) {
			$businessclub_person_ids = SponsorRelations::active_person_ids( 'businessclub' );
			if ( empty( $businessclub_person_ids ) ) {
				if ( $is_businessclub_member === '1' ) {
					$where_clauses[] = '1 = 0';
				}
			} else {
				$id_placeholders = implode( ', ', array_fill( 0, count( $businessclub_person_ids ), '%d' ) );
				$where_clauses[] = $is_businessclub_member === '1'
					? "p.ID IN ($id_placeholders)"
					: "p.ID NOT IN ($id_placeholders)";
				$prepare_values  = array_merge( $prepare_values, $businessclub_person_ids );
			}
		}

		// Resolve selected age groups through the native, access-scoped post query.
		if ( ! empty( $leeftijdsgroep ) ) {
			$age_groups = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $leeftijdsgroep ) ) ) ) );
			$age_ids    = empty( $age_groups ) ? [] : get_posts(
				[
					'post_type'        => 'person',
					'post_status'      => 'publish',
					'posts_per_page'   => -1,
					'fields'           => 'ids',
					'suppress_filters' => false,
					'meta_query'       => [
						[
							'key'     => 'leeftijdsgroep',
							'value'   => $age_groups,
							'compare' => 'IN',
						],
					],
				]
			);
			if ( empty( $age_ids ) ) {
				$where_clauses[] = '1 = 0';
			} else {
				$id_placeholders = implode( ', ', array_fill( 0, count( $age_ids ), '%d' ) );
				$where_clauses[] = "p.ID IN ($id_placeholders)";
				$prepare_values  = array_merge( $prepare_values, $age_ids );
			}
		}

		// Datum foto (photo date) - missing filter
		if ( $foto_missing === '1' ) {
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} df ON p.ID = df.post_id AND df.meta_key = 'datum-foto'";
			$where_clauses[] = "(df.meta_value IS NULL OR df.meta_value = '')";
		}

		// Compare both native compact and legacy ISO VOG dates in the same shape.
		$vog_date_sql = "REPLACE(dv.meta_value, '-', '')";

		// Datum VOG filtering based on vog_type
		if ( $vog_type === 'nieuw' ) {
			// Only show people WITHOUT a VOG date
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} dv ON p.ID = dv.post_id AND dv.meta_key = 'datum-vog'";
			$where_clauses[] = "(dv.meta_value IS NULL OR dv.meta_value = '')";
		} elseif ( $vog_type === 'vernieuwing' && $vog_older_than_years !== null ) {
			// Only show people WITH an expired VOG date
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} dv ON p.ID = dv.post_id AND dv.meta_key = 'datum-vog'";
			$cutoff_date      = gmdate( 'Ymd', strtotime( "-{$vog_older_than_years} years" ) );
			$where_clauses[]  = "(dv.meta_value IS NOT NULL AND dv.meta_value != '' AND $vog_date_sql <= %s)";
			$prepare_values[] = $cutoff_date;
		} elseif ( $vog_missing === '1' && $vog_older_than_years !== null ) {
			// Default: OR both conditions (show all needing VOG)
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} dv ON p.ID = dv.post_id AND dv.meta_key = 'datum-vog'";
			$cutoff_date      = gmdate( 'Ymd', strtotime( "-{$vog_older_than_years} years" ) );
			$where_clauses[]  = "((dv.meta_value IS NULL OR dv.meta_value = '') OR ($vog_date_sql <= %s))";
			$prepare_values[] = $cutoff_date;
		} elseif ( $vog_missing === '1' ) {
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} dv ON p.ID = dv.post_id AND dv.meta_key = 'datum-vog'";
			$where_clauses[] = "(dv.meta_value IS NULL OR dv.meta_value = '')";
		} elseif ( $vog_older_than_years !== null ) {
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} dv ON p.ID = dv.post_id AND dv.meta_key = 'datum-vog'";
			$cutoff_date      = gmdate( 'Ymd', strtotime( "-{$vog_older_than_years} years" ) );
			$where_clauses[]  = "(dv.meta_value IS NOT NULL AND dv.meta_value != '' AND $vog_date_sql <= %s)";
			$prepare_values[] = $cutoff_date;
		} elseif ( $vog_expiring_within_days !== null ) {
			// Find people whose VOG is still valid but will expire within N days.
			// VOG validity = 3 years. Expiry = datum-vog + 3 years.
			// We want: today < expiry <= today + N days
			// Which means: today - 3 years < datum-vog <= today + N days - 3 years
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} dv ON p.ID = dv.post_id AND dv.meta_key = 'datum-vog'";
			$expired_date     = gmdate( 'Ymd', strtotime( '-3 years' ) );
			$expiring_date    = gmdate( 'Ymd', strtotime( "+{$vog_expiring_within_days} days -3 years" ) );
			$where_clauses[]  = "(dv.meta_value IS NOT NULL AND dv.meta_value != '' AND $vog_date_sql > %s AND $vog_date_sql <= %s)";
			$prepare_values[] = $expired_date;
			$prepare_values[] = $expiring_date;
		}

		// VOG email status filter (sent/not_sent based on vog_email_sent_date meta field)
		if ( $vog_email_status !== null && $vog_email_status !== '' ) {
			$join_clauses[] = "LEFT JOIN {$wpdb->postmeta} ves ON p.ID = ves.post_id AND ves.meta_key = 'vog_email_sent_date'";

			if ( $vog_email_status === 'sent' ) {
				$where_clauses[] = "(ves.meta_value IS NOT NULL AND ves.meta_value != '')";
			} elseif ( $vog_email_status === 'not_sent' ) {
				$where_clauses[] = "(ves.meta_value IS NULL OR ves.meta_value = '')";
			}
		}

		// VOG Justis status filter (submitted/not_submitted based on vog_justis_submitted_date meta field)
		if ( $vog_justis_status !== null && $vog_justis_status !== '' ) {
			$join_clauses[] = "LEFT JOIN {$wpdb->postmeta} vjs ON p.ID = vjs.post_id AND vjs.meta_key = 'vog_justis_submitted_date'";

			if ( $vog_justis_status === 'submitted' ) {
				$where_clauses[] = "(vjs.meta_value IS NOT NULL AND vjs.meta_value != '')";
			} elseif ( $vog_justis_status === 'not_submitted' ) {
				$where_clauses[] = "(vjs.meta_value IS NULL OR vjs.meta_value = '')";
			}
		}

		// VOG Reminder status filter (sent/not_sent based on vog_reminder_sent_date meta field)
		if ( $vog_reminder_status !== null && $vog_reminder_status !== '' ) {
			$join_clauses[] = "LEFT JOIN {$wpdb->postmeta} vrs ON p.ID = vrs.post_id AND vrs.meta_key = 'vog_reminder_sent_date'";

			if ( $vog_reminder_status === 'sent' ) {
				$where_clauses[] = "(vrs.meta_value IS NOT NULL AND vrs.meta_value != '')";
			} elseif ( $vog_reminder_status === 'not_sent' ) {
				$where_clauses[] = "(vrs.meta_value IS NULL OR vrs.meta_value = '')";
			}
		}

		// Lid-tot (membership end date) future filter
		if ( $lid_tot_future === '1' ) {
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} lt ON p.ID = lt.post_id AND lt.meta_key = 'lid-tot'";
			$today            = gmdate( 'Y-m-d' );
			$where_clauses[]  = "(lt.meta_value IS NOT NULL AND lt.meta_value != '' AND lt.meta_value >= %s)";
			$prepare_values[] = $today;
		}

		// Lid-tot cancelled-this-season filter (Dutch sports season: 1 Jul – 30 Jun).
		// Window: members whose lid-tot falls inside the season that contains today.
		if ( $lid_tot_season === '1' && $lid_tot_future !== '1' ) {
			[ $season_start, $season_end ] = $this->get_current_season_window();
			$join_clauses[]                = "LEFT JOIN {$wpdb->postmeta} lt ON p.ID = lt.post_id AND lt.meta_key = 'lid-tot'";
			$where_clauses[]               = "(lt.meta_value IS NOT NULL AND lt.meta_value != '' AND lt.meta_value >= %s AND lt.meta_value <= %s)";
			$prepare_values[]              = $season_start;
			$prepare_values[]              = $season_end;
		}

		// Lid-sinds new-this-season filter (Dutch sports season: 1 Jul – 30 Jun).
		// Window: members whose lid-sinds falls inside the season that contains today.
		// Does NOT auto-include former members — by default we want current members who joined this season,
		// not people who joined and already cancelled.
		if ( $lid_sinds_season === '1' ) {
			[ $season_start, $season_end ] = $this->get_current_season_window();
			$join_clauses[]                = "LEFT JOIN {$wpdb->postmeta} ls ON p.ID = ls.post_id AND ls.meta_key = 'lid-sinds'";
			$where_clauses[]               = "(ls.meta_value IS NOT NULL AND ls.meta_value != '' AND ls.meta_value >= %s AND ls.meta_value <= %s)";
			$prepare_values[]              = $season_start;
			$prepare_values[]              = $season_end;
		}

		// Spelactiviteit without team filter
		// Shows people who have a spelactiviteit value but no current PLAYER role in a team.
		// Volunteer/staff roles in teams should NOT exclude a person from this filter.
		if ( $spelactiviteit_no_team === '1' ) {
			$person_ids = $this->get_spelactiviteit_without_team_person_ids();
			if ( empty( $person_ids ) ) {
				$where_clauses[] = '1 = 0';
			} else {
				$id_placeholders = implode( ', ', array_fill( 0, count( $person_ids ), '%d' ) );
				$where_clauses[] = "p.ID IN ($id_placeholders)";
				$prepare_values  = array_merge( $prepare_values, $person_ids );
			}
		}

		// Spelend lid — playing members have a spelactiviteit value other than empty or '-'.
		// 1 = playing (value set and not '-'), 0 = not playing (no value or '-').
		if ( $spelend_lid !== null && $spelend_lid !== '' ) {
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} sl ON p.ID = sl.post_id AND sl.meta_key = 'spelactiviteit'";
			$where_clauses[] = $spelend_lid === '1'
				? "(sl.meta_value IS NOT NULL AND sl.meta_value != '' AND sl.meta_value != '-')"
				: "(sl.meta_value IS NULL OR sl.meta_value = '' OR sl.meta_value = '-')";
		}

		// Wacht op overschrijving — members transferred in from another club whose
		// KNVB transfer hasn't been processed yet (Sportlink Tooltip "Actie van
		// een ander (overschrijving)").
		if ( $wacht_op_overschrijving === '1' ) {
			$join_clauses[]  = "LEFT JOIN {$wpdb->postmeta} wo ON p.ID = wo.post_id AND wo.meta_key = 'wacht_op_overschrijving'";
			$where_clauses[] = "(wo.meta_value = '1')";
		}

		// Onboarding: new members.
		// lid-sinds within the last 30 days AND no onboarding-email-lid-sent timestamp.
		// Current volunteers are excluded: volunteer onboarding owns their welcome,
		// including when they have been a volunteer longer than 60 days.
		if ( $onboarding_new_members === '1' ) {
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} ols ON p.ID = ols.post_id AND ols.meta_key = 'lid-sinds'";
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} oles ON p.ID = oles.post_id AND oles.meta_key = 'onboarding-email-lid-sent'";
			$cutoff           = current_datetime()->modify( '-30 days' )->format( 'Ymd' );
			$where_clauses[]  = '(ols.meta_value IS NOT NULL AND ols.meta_value != \'\' AND ols.meta_value >= %s)';
			$where_clauses[]  = '(oles.meta_value IS NULL OR oles.meta_value = \'\')';
			$where_clauses[]  = "NOT EXISTS (
				SELECT 1
				FROM {$wpdb->postmeta} member_ohv
				WHERE member_ohv.post_id = p.ID
					AND member_ohv.meta_key = 'huidig-vrijwilliger'
					AND member_ohv.meta_value = '1'
			)";
			$prepare_values[] = $cutoff;
		}

		// Onboarding: new volunteers.
		// vrijwilliger-sinds within last 60 days AND huidig-vrijwilliger=1 AND no onboarding-email-vrijwilliger-sent timestamp.
		if ( $onboarding_new_volunteers === '1' ) {
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} ovs ON p.ID = ovs.post_id AND ovs.meta_key = 'vrijwilliger-sinds'";
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} ohv ON p.ID = ohv.post_id AND ohv.meta_key = 'huidig-vrijwilliger'";
			$join_clauses[]   = "LEFT JOIN {$wpdb->postmeta} oves ON p.ID = oves.post_id AND oves.meta_key = 'onboarding-email-vrijwilliger-sent'";
			$cutoff           = current_datetime()->modify( '-60 days' )->format( 'Ymd' );
			$where_clauses[]  = '(ovs.meta_value IS NOT NULL AND ovs.meta_value != \'\' AND ovs.meta_value >= %s)';
			$where_clauses[]  = "(ohv.meta_value = '1')";
			$where_clauses[]  = '(oves.meta_value IS NULL OR oves.meta_value = \'\')';
			$prepare_values[] = $cutoff;
		}

		// Build ORDER BY clause (columns are whitelisted in args validation)
		// ORDER and orderby are safe - validated against whitelist
		switch ( $orderby ) {
			case 'first_name':
				$order_clause = "ORDER BY COALESCE(NULLIF(fn.meta_value, ''), p.post_title) $order, ln.meta_value $order";
				break;
			case 'last_name':
				$order_clause = "ORDER BY COALESCE(NULLIF(ln.meta_value, ''), p.post_title) $order, fn.meta_value $order";
				break;
			case 'modified':
				$order_clause = "ORDER BY p.post_modified $order";
				break;
			case 'organization':
				$order_clause = "ORDER BY
					(tm.meta_value IS NULL OR tm.meta_value = '') ASC,
					tm.meta_value $order,
					fn.meta_value ASC";
				break;
			case 'birthdate':
				$ensure_birthdate_join();
				$order_clause = "ORDER BY
					($birthdate_value_sql IS NULL) ASC,
					CAST(REPLACE($birthdate_value_sql, '-', '') AS UNSIGNED) $order,
					fn.meta_value ASC";
				break;
			case 'field_datum_vog':
				// native field date field - not a custom field from Manager, so handle explicitly
				// Check if 'dv' alias already exists from VOG filtering (lines 1114-1149)
				// to avoid duplicate JOINs on the same table
				$has_dv_join = false;
				foreach ( $join_clauses as $join ) {
					if ( strpos( $join, ' dv ON ' ) !== false && strpos( $join, "meta_key = 'datum-vog'" ) !== false ) {
						$has_dv_join = true;
						break;
					}
				}
				if ( ! $has_dv_join ) {
					$join_clauses[] = "LEFT JOIN {$wpdb->postmeta} dv ON p.ID = dv.post_id AND dv.meta_key = 'datum-vog'";
				}
				$order_clause = "ORDER BY COALESCE(dv.meta_value, '') $order, fn.meta_value ASC";
				break;
			case 'field_lid_sinds':
			case 'field_lid_tot':
			case 'field_vrijwilliger_sinds':
			case 'field_datum_foto':
				// native field date fields (not from Manager)
				$field_name     = $order_definition['storage_name'];
				$join_clauses[] = $wpdb->prepare(
					"LEFT JOIN {$wpdb->postmeta} cf ON p.ID = cf.post_id AND cf.meta_key = %s",
					$field_name
				);
				$order_clause   = "ORDER BY STR_TO_DATE(REPLACE(cf.meta_value, '-', ''), '%%Y%%m%%d') $order, fn.meta_value ASC";
				break;
			case 'field_isparent':
			case 'field_huidig_vrijwilliger':
			case 'field_financiele_blokkade':
				// Boolean canonical fields
				$field_name     = $order_definition['storage_name'];
				$join_clauses[] = $wpdb->prepare(
					"LEFT JOIN {$wpdb->postmeta} cf ON p.ID = cf.post_id AND cf.meta_key = %s",
					$field_name
				);
				$order_clause   = "ORDER BY CAST(COALESCE(cf.meta_value, '0') AS UNSIGNED) $order, fn.meta_value ASC";
				break;
			case 'field_freescout_id':
				// Numeric canonical field
				$field_name     = $order_definition['storage_name'];
				$join_clauses[] = $wpdb->prepare(
					"LEFT JOIN {$wpdb->postmeta} cf ON p.ID = cf.post_id AND cf.meta_key = %s",
					$field_name
				);
				$order_clause   = "ORDER BY CAST(cf.meta_value AS DECIMAL(10,2)) $order, fn.meta_value ASC";
				break;
			case 'field_knvb_id':
			case 'field_type_lid':
				// Text canonical fields
				$field_name     = $order_definition['storage_name'];
				$join_clauses[] = $wpdb->prepare(
					"LEFT JOIN {$wpdb->postmeta} cf ON p.ID = cf.post_id AND cf.meta_key = %s",
					$field_name
				);
				$order_clause   = "ORDER BY COALESCE(cf.meta_value, '') $order, fn.meta_value ASC";
				break;
			case 'field_leeftijdsgroep':
				// canonical field with custom age group sorting logic
				$field_name     = $order_definition['storage_name'];
				$join_clauses[] = $wpdb->prepare(
					"LEFT JOIN {$wpdb->postmeta} cf ON p.ID = cf.post_id AND cf.meta_key = %s",
					$field_name
				);
				// Custom sort for leeftijdsgroep: Onder 6 < Onder 7 < ... < Onder 19 < Senioren
				$order_clause = "ORDER BY
					CASE
						WHEN cf.meta_value LIKE 'Onder %' THEN CAST(SUBSTRING(cf.meta_value, 7) AS UNSIGNED)
						WHEN cf.meta_value LIKE 'Senioren%' THEN 99
						ELSE 100
					END $order,
					CASE
						WHEN cf.meta_value LIKE '%Meiden%' OR cf.meta_value LIKE '%Vrouwen%' THEN 1
						ELSE 0
					END $order,
					fn.meta_value ASC";
				break;
			default:
				if ( strpos( $orderby, 'field_' ) === 0 && $order_definition['storage_name'] !== null ) {
					$field_name = $order_definition['storage_name'];
					$field_type = $order_definition['type'];

					// Add LEFT JOIN for the custom field meta
					$join_clauses[] = $wpdb->prepare(
						"LEFT JOIN {$wpdb->postmeta} cf ON p.ID = cf.post_id AND cf.meta_key = %s",
						$field_name
					);

					// Build type-appropriate ORDER BY clause
					// Always include first_name as secondary sort for consistent ordering
					if ( $field_name === 'leeftijdsgroep' ) {
						// Custom sort for leeftijdsgroep: Onder 6 < Onder 7 < ... < Onder 19 < Senioren
						// Extract numeric part from "Onder X" values, treat "Senioren" as 99
						$order_clause = "ORDER BY
							CASE
								WHEN cf.meta_value LIKE 'Onder %' THEN CAST(SUBSTRING(cf.meta_value, 7) AS UNSIGNED)
								WHEN cf.meta_value LIKE 'Senioren%' THEN 99
								ELSE 100
							END $order,
							CASE
								WHEN cf.meta_value LIKE '%Meiden%' OR cf.meta_value LIKE '%Vrouwen%' THEN 1
								ELSE 0
							END $order,
							fn.meta_value ASC";
					} elseif ( $field_type === 'number' ) {
						// Numeric sort with NULLS LAST
						$order_clause = "ORDER BY CAST(cf.meta_value AS DECIMAL(10,2)) $order, fn.meta_value ASC";
					} elseif ( $field_type === 'date' ) {
						// Date sort (native field stores dates as Y-m-d format) with NULLS LAST
						// Double %% to escape for wpdb->prepare()
						$order_clause = "ORDER BY STR_TO_DATE(cf.meta_value, '%%Y-%%m-%%d') $order, fn.meta_value ASC";
					} elseif ( $field_type === 'true_false' ) {
						// Boolean sort (native field stores as 1 or 0/empty) - cast to integer
						$order_clause = "ORDER BY CAST(COALESCE(cf.meta_value, '0') AS UNSIGNED) $order, fn.meta_value ASC";
					} else {
						// Text-based sort (text, textarea, select, email, url) with NULLS LAST
						$order_clause = "ORDER BY COALESCE(cf.meta_value, '') $order, fn.meta_value ASC";
					}
				} else {
					// Fallback to first_name
					$order_clause = "ORDER BY fn.meta_value $order";
				}
		}

		// People can share every value above. Without a unique last column MySQL may
		// order them differently per page, which skips some and repeats others.
		$order_clause .= ', p.ID ASC';

		// Combine clauses
		$join_sql  = implode( ' ', $join_clauses );
		$where_sql = implode( ' AND ', $where_clauses );

		// Main query with DISTINCT (needed when filtering by taxonomy to avoid duplicates)
		$main_sql = "SELECT DISTINCT $select_fields
					 FROM {$wpdb->posts} p
					 $join_sql
					 WHERE $where_sql
					 $order_clause";

		// Add pagination
		$prepare_values[] = $shift_status !== '' ? PHP_INT_MAX : $per_page;
		$prepare_values[] = $shift_status !== '' ? 0 : $offset;
		$paginated_sql    = $main_sql . ' LIMIT %d OFFSET %d';

		// Prepare and execute main query
		$prepared_sql = $wpdb->prepare( $paginated_sql, $prepare_values );
		$columns      = wp_parse_list( $request->get_param( 'list_columns' ) ?? [] );
		$list_fields  = $columns ? self::directory_fields( $columns ) : [];
		// Only the common directory columns qualify. Custom fields, contact details,
		// shift data and plugin-filtered values always use the live serializer.
		$basic      = [ 'first_name', 'last_name', 'team', 'leeftijdsgroep', 'huidig_vrijwilliger', 'birthdate', 'company_name', 'characteristics', 'modified' ];
		$cache_page = $columns && ! array_diff( $columns, $basic ) && ! $with_shifts && ! has_filter( 'get_post_metadata' );
		if ( $cache_page ) {
			// Re-evaluate both row access (the prepared SQL) and the exact field
			// visibility before every lookup, including after a role change.
			$definitions = array_intersect_key( Registry::fields_for( 'person' ), array_flip( $list_fields ) );
			$visible     = array_fill_keys( array_filter( array_column( $definitions, 'storage_name' ) ), true );
			if ( \Rondo\Core\AccessControl::is_scoped_member() ) {
				$visible = \Rondo\Core\AccessControl::filter_member_visible_fields( $visible );
			}
			$visible  = \Rondo\Core\AccessControl::filter_sensitive_fields( $visible );
			$page_key = $current_user_id . '_' . md5( $prepared_sql . wp_json_encode( [ $columns, $visible ] ) );
			$salt     = [ wp_cache_get_last_changed( 'posts' ), wp_cache_get_last_changed( 'terms' ), current_time( 'Ymd' ) ];
			$cached   = wp_cache_get_salted( $page_key, 'rondo_directory_v1', $salt );
			if ( is_array( $cached ) ) {
				return rest_ensure_response( $cached );
			}
		}
		$results  = $wpdb->get_results( $prepared_sql );
		$query_ok = ! $wpdb->last_error;

		if ( $shift_status !== '' ) {
			// Preserve the existing query's access rules and ordering, including
			// wpdb placeholder escaping, then filter before paging/enrichment.
			$results = array_values(
				array_filter(
					$results,
					static fn( $row ) => ( $shift_progress[ (int) $row->ID ]['status'] ?? null ) === $shift_status
				)
			);
			$total   = count( $results );
			$results = array_slice( $results, $offset, $per_page );
		} else {
			// Display-only LEFT JOINs cannot change the distinct person count.
			$count_joins = $join_clauses;
			foreach ( [ 'fn', 'ix', 'ln', 'tm' ] as $alias ) {
				if ( ! str_contains( $where_sql, $alias . '.' ) ) {
					unset( $count_joins[ $alias ] );
				}
			}
			$count_join_sql       = implode( ' ', $count_joins );
			$count_prepare_values = array_slice( $prepare_values, 0, -2 );
			$count_sql            = "SELECT COUNT(DISTINCT p.ID)
									 FROM {$wpdb->posts} p
									 $count_join_sql
									 WHERE $where_sql";

			if ( ! empty( $count_prepare_values ) ) {
				$prepared_count_sql = $wpdb->prepare( $count_sql, $count_prepare_values );
			} else {
				$prepared_count_sql = $count_sql;
			}
			$total    = (int) $wpdb->get_var( $prepared_count_sql );
			$query_ok = $query_ok && ! $wpdb->last_error;
		}

		// The custom SQL bypasses WP_Query's post and meta cache priming.
		// Only load the final page, after access checks and shift filtering.
		if ( $results ) {
			$page_ids = array_map( 'intval', wp_list_pluck( $results, 'ID' ) );
			_prime_post_caches( $page_ids, false );
			\Rondo\People\RosterPerson::prime_thumbnails( $page_ids );
		}
		$with_characteristics = ! $columns || in_array( 'characteristics', $columns, true );

		$children_by_parent = $with_characteristics && $results ? ( new ParentRelationshipService() )->current_children_by_parent( $page_ids ) : [];
		$people             = [];
		foreach ( $results as $row ) {
			$person = [
				'id'            => (int) $row->ID,
				'name'          => $this->sanitize_text( $row->post_title ?: '' ),
				'first_name'    => $this->sanitize_text( $row->first_name ?: '' ),
				'infix'         => $this->sanitize_text( $row->infix ?: '' ),
				'last_name'     => $this->sanitize_text( $row->last_name ?: '' ),
				'team_id'       => is_numeric( $row->team_id ) ? (int) $row->team_id : null,
				'modified'      => $row->post_modified,
				'former_member' => ( $row->is_former_member === '1' ),
				'is_deceased'   => trim( (string) $row->date_of_death ) !== '',
				// These are fetched post-query to avoid complex JOINs
				'thumbnail'     => $this->sanitize_url( get_the_post_thumbnail_url( $row->ID, 'thumbnail' ) ),
			];

			$person['fields'] = $columns
				? \Rondo\Fields\RestFields::for_post_fields( 'person', (int) $row->ID, $list_fields )
				: \Rondo\Fields\RestFields::for_post( 'person', (int) $row->ID );
			// The table displays only the first current team when no primary team is set.
			if ( in_array( 'team', $columns, true ) && ! in_array( 'work_history', $columns, true ) ) {
				if ( ! $person['team_id'] ) {
					foreach ( $person['fields']['work_history'] ?? [] as $job ) {
						if ( ! empty( $job['is_current'] ) && ! empty( $job['team_id'] ) ) {
							$person['team_id'] = (int) $job['team_id'];
							break;
						}
					}
				}
				unset( $person['fields']['work_history'] );
			}
			if ( $with_characteristics ) {
				$person['characteristics'] = $this->get_person_characteristics( (int) $row->ID, $person['fields'], isset( $children_by_parent[ $row->ID ] ) );
			} elseif ( in_array( 'type_lid', $columns, true ) ) {
				$person['characteristics'] = [ 'sponsor' => SponsorStatus::is_sponsor( (int) $row->ID ) ];
			}

			if ( $with_shifts ) {
				$person['shift_progress'] = $shift_progress[ (int) $row->ID ] ?? null;
			}

			$people[] = $person;
		}

		$data = [
			'people'      => $people,
			'total'       => $total,
			'page'        => $page,
			'total_pages' => (int) ceil( $total / $per_page ),
			...( $with_shifts ? [ 'shift_season' => \Rondo\Fees\SeasonKey::current() ] : [] ),
		];
		if ( $cache_page && $query_ok ) {
			wp_cache_set_salted( $page_key, $data, 'rondo_directory_v1', $salt, MINUTE_IN_SECONDS );
		}
		return rest_ensure_response( $data );
	}

	/**
	 * Find people with a playing activity but no current player role in a team.
	 *
	 * Only the three position columns this rule needs are read, because loading all
	 * metadata of every playing member exhausts memory in a large club. The IDs are
	 * kept until any person, team or metadata changes; they are the same for every
	 * user, and the caller still applies the user's own access rules.
	 *
	 * @return int[] Person post IDs.
	 */
	private function get_spelactiviteit_without_team_person_ids(): array {
		global $wpdb;

		$player_roles = array_map( 'strval', \Rondo\Core\VolunteerStatus::get_player_roles() );
		$cache_key    = 'without_team_' . md5( wp_json_encode( $player_roles ) );
		$use_cache    = ! has_filter( 'get_post_metadata' );
		// Taken before reading, so a change made meanwhile invalidates this result.
		$salt   = wp_cache_get_last_changed( 'posts' );
		$cached = $use_cache ? wp_cache_get_salted( $cache_key, 'rondo_directory_v1', $salt ) : false;
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$candidate_ids = get_posts(
			[
				'post_type'      => 'person',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => [
					[
						'key'     => 'spelactiviteit',
						'value'   => '',
						'compare' => '!=',
					],
				],
			]
		);

		if ( empty( $candidate_ids ) ) {
			return [];
		}

		$team_ids = get_posts(
			[
				'post_type'      => 'team',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			]
		);

		$team_lookup        = array_fill_keys( array_map( 'intval', $team_ids ), true );
		$player_role_lookup = array_fill_keys( $player_roles, true );
		$person_ids         = [];

		$positions = \Rondo\Core\WorkHistory::positions_by_person( $candidate_ids, [ 'team', 'job_title', 'is_current' ] );
		foreach ( $positions as $candidate_id => $work_history ) {
			$has_current_player_team = false;

			if ( is_array( $work_history ) ) {
				foreach ( $work_history as $position ) {
					$team_id   = (int) ( $position['team'] ?? 0 );
					$job_title = (string) ( $position['job_title'] ?? '' );

					if (
						! empty( $position['is_current'] )
						&& isset( $team_lookup[ $team_id ] )
						&& isset( $player_role_lookup[ $job_title ] )
					) {
						$has_current_player_team = true;
						break;
					}
				}
			}

			if ( ! $has_current_player_team ) {
				$person_ids[] = (int) $candidate_id;
			}
		}

		if ( $use_cache && ! $wpdb->last_error ) {
			wp_cache_set_salted( $cache_key, $person_ids, 'rondo_directory_v1', $salt, HOUR_IN_SECONDS );
		}
		return $person_ids;
	}

	/**
	 * Find current parents/guardians through their child relationships.
	 *
	 * @return int[] Person post IDs.
	 */
	private function get_current_parent_ids(): array {
		$candidate_ids = get_posts(
			[
				'post_type'      => 'person',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => [
					[
						'key'     => 'relationships',
						'compare' => 'EXISTS',
					],
				],
			]
		);

		$parents = [];
		$service = new ParentRelationshipService();
		foreach ( array_chunk( $candidate_ids, 200 ) as $batch ) {
			_prime_post_caches( $batch, false );
			array_push( $parents, ...array_keys( $service->current_children_by_parent( $batch ) ) );
		}
		return $parents;
	}

	/**
	 * Build the independent roles and statuses shown in the People list.
	 *
	 * @param int   $person_id Person post ID.
	 * @param array $fields    REST-formatted native fields.
	 * @param bool $is_parent Whether the person has a current child.
	 * @return array<string,bool>
	 */
	private function get_person_characteristics( int $person_id, array $fields, bool $is_parent ): array {
		$spelactiviteit = trim( (string) ( $fields['spelactiviteit'] ?? '' ) );

		return [
			'playing_member' => $spelactiviteit !== '' && $spelactiviteit !== '-',
			'knvb_known'     => trim( (string) ( $fields['knvb_id'] ?? '' ) ) !== '',
			'parent'         => $is_parent,
			'volunteer'      => (bool) ( $fields['huidig_vrijwilliger'] ?? false ),
			'sponsor'        => SponsorStatus::is_sponsor( $person_id ),
			'contact'        => ( $fields['person_type'] ?? '' ) === 'contact',
		];
	}

	/**
	 * Get dynamic filter configuration
	 *
	 * Maps filter keys to their meta_key and sort method.
	 * This makes adding future dynamic filters trivial.
	 *
	 * @return array Filter configuration.
	 */
	/**
	 * Return [start, end] dates (Y-m-d strings) for the Dutch sports season
	 * that contains "today" — 1 July through 30 June.
	 *
	 * Before 1 July: season ran (year-1)-07-01 .. year-06-30
	 * On/after 1 July: season runs year-07-01 .. (year+1)-06-30
	 *
	 * @return array{0:string,1:string} Tuple of [season_start, season_end].
	 */
	private function get_current_season_window(): array {
		$today_year  = (int) gmdate( 'Y' );
		$today_month = (int) gmdate( 'n' );

		if ( $today_month < 7 ) {
			return [ ( $today_year - 1 ) . '-07-01', $today_year . '-06-30' ];
		}

		return [ $today_year . '-07-01', ( $today_year + 1 ) . '-06-30' ];
	}

	private function get_dynamic_filter_config() {
		return [
			'age_groups'   => [
				'meta_key'    => 'leeftijdsgroep',
				'sort_method' => 'sort_age_groups',
			],
			'member_types' => [
				'meta_key'    => 'type-lid',
				'sort_method' => 'sort_member_types',
			],
		];
	}

	/**
	 * Get filter options with counts
	 *
	 * Returns dynamic filter options for the People list.
	 * Each option includes the value and count of matching people.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response Response with filter options and counts.
	 */
	public function get_filter_options( $request ) {
		global $wpdb;

		// Double-check access control (permission_callback should have caught this)
		if ( ! is_user_logged_in() ) {
			return rest_ensure_response(
				[
					'total'        => 0,
					'age_groups'   => [],
					'member_types' => [],
				]
			);
		}

		// Get total count of published person posts
		$total = (int) $wpdb->get_var(
			"SELECT COUNT(*)
			 FROM {$wpdb->posts}
			 WHERE post_type = 'person'
			   AND post_status = 'publish'"
		);

		$result = [
			'total'       => $total,
			'child_teams' => ( new ParentRelationshipService() )->get_child_team_options(),
		];

		// Get filter configuration
		$filters = $this->get_dynamic_filter_config();

		// Query each filter
		foreach ( $filters as $filter_key => $config ) {
			$meta_key    = $config['meta_key'];
			$sort_method = $config['sort_method'];

			// Query DISTINCT meta_values with COUNT using GROUP BY
			$sql = $wpdb->prepare(
				"SELECT pm.meta_value AS value, COUNT(DISTINCT p.ID) AS count
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				 WHERE p.post_type = 'person'
				   AND p.post_status = 'publish'
				   AND pm.meta_key = %s
				   AND pm.meta_value != ''
				 GROUP BY pm.meta_value
				 HAVING count > 0",
				$meta_key
			);

			$rows = $wpdb->get_results( $sql );

			// Convert to array with value and count
			$options = [];
			foreach ( $rows as $row ) {
				$options[] = [
					'value' => $row->value,
					'count' => (int) $row->count,
				];
			}

			// Apply sort method
			if ( method_exists( $this, $sort_method ) ) {
				$options = $this->$sort_method( $options );
			}

			$result[ $filter_key ] = $options;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Sort age groups intelligently
	 *
	 * Sorts age groups youngest to oldest with smart numeric extraction.
	 * - "Onder 6" before "Onder 7", etc.
	 * - Within same number, base value before gender variant (e.g., "Onder 9" before "Onder 9 Meiden")
	 * - Non-numeric values (e.g., "Senioren", "Senioren Vrouwen") sort to end
	 * - Among non-numeric, base before gender variant
	 *
	 * @param array $options Array of options with value and count.
	 * @return array Sorted array.
	 */
	private function sort_age_groups( $options ) {
		usort(
			$options,
			function ( $a, $b ) {
				$a_value = $a['value'];
				$b_value = $b['value'];

				// Extract numeric part from "Onder X" pattern
				$a_has_number = preg_match( '/(\d+)/', $a_value, $a_matches );
				$b_has_number = preg_match( '/(\d+)/', $b_value, $b_matches );

				$a_number = $a_has_number ? (int) $a_matches[1] : 9999;
				$b_number = $b_has_number ? (int) $b_matches[1] : 9999;

				// Primary sort: by number (youngest to oldest)
				if ( $a_number !== $b_number ) {
					return $a_number - $b_number;
				}

				// Secondary sort: gender variants after base groups
				$a_has_gender = strpos( $a_value, 'Meiden' ) !== false || strpos( $a_value, 'Vrouwen' ) !== false;
				$b_has_gender = strpos( $b_value, 'Meiden' ) !== false || strpos( $b_value, 'Vrouwen' ) !== false;

				if ( $a_has_gender !== $b_has_gender ) {
					return $a_has_gender ? 1 : -1;
				}

				// Tertiary sort: alphabetical
				return strcmp( $a_value, $b_value );
			}
		);

		return $options;
	}

	/**
	 * Sort member types in priority order
	 *
	 * Sorts member types in meaningful priority order.
	 * Values not in priority array sort to end (allows new types from sync to appear automatically).
	 *
	 * @param array $options Array of options with value and count.
	 * @return array Sorted array.
	 */
	private function sort_member_types( $options ) {
		$priority = [
			'Junior'             => 1,
			'Senior'             => 2,
			'Donateur'           => 3,
			'Lid van Verdienste' => 4,
		];

		usort(
			$options,
			function ( $a, $b ) use ( $priority ) {
				$a_priority = $priority[ $a['value'] ] ?? 99;
				$b_priority = $priority[ $b['value'] ] ?? 99;

				if ( $a_priority !== $b_priority ) {
					return $a_priority - $b_priority;
				}

				// Same priority: alphabetical
				return strcmp( $a['value'], $b['value'] );
			}
		);

		return $options;
	}
}
