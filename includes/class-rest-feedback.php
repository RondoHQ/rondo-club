<?php
/**
 * REST API Endpoints for Feedback Custom Post Type
 *
 * Provides CRUD operations for feedback (bug reports and feature requests)
 * via the REST API at rondo/v1/feedback.
 */

namespace Rondo\REST;

use Rondo\Feedback\NewFeedbackEmailSender;
use Rondo\Feedback\StatusService;
use Rondo\Feedback\FeedbackScreenshot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Feedback extends Base {

	/**
	 * Constructor
	 */
	public function __construct() {
		parent::__construct();
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		add_filter( 'rest_pre_serve_request', [ $this, 'serve_screenshot' ], 10, 3 );
		add_filter( 'rest_pre_dispatch', [ $this, 'guard_core_writes' ], 10, 3 );
	}

	/** Keep member writes on the domain routes where workflow policy is enforced. */
	public function guard_core_writes( $result, $server, $request ) {
		if ( current_user_can( 'manage_options' ) || in_array( $request->get_method(), [ 'GET', 'HEAD', 'OPTIONS' ], true ) ) {
			return $result;
		}
		$route   = $request->get_route();
		$blocked = (bool) preg_match( '#^/wp/v2/feedback(?:/|$)#i', $route );
		if ( preg_match( '#^/wp/v2/comments(?:/(\d+))?/?$#i', $route, $matches ) ) {
			$comment = ! empty( $matches[1] ) ? get_comment( (int) $matches[1] ) : null;
			$blocked = ( $comment && get_post_type( (int) $comment->comment_post_ID ) === 'rondo_feedback' )
				|| get_post_type( (int) $request->get_param( 'post' ) ) === 'rondo_feedback';
		}
		return $blocked ? new \WP_Error( 'rest_forbidden', 'Gebruik de Rondo-feedbackroutes om feedback te wijzigen.', [ 'status' => 403 ] ) : $result;
	}

	/**
	 * Register REST API routes
	 */
	public function register_routes() {
		// List feedback
		register_rest_route(
			'rondo/v1',
			'/feedback',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_feedback_list' ],
					'permission_callback' => [ $this, 'check_feedback_permission' ],
					'args'                => $this->get_list_args(),
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_feedback' ],
					'permission_callback' => function () {
						return is_user_logged_in();
					},
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/feedback/(?P<id>\d+)/screenshot',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_screenshot' ],
				'permission_callback' => [ $this, 'check_feedback_access' ],
			]
		);

		// Feedback comments (conversation thread)
		register_rest_route(
			'rondo/v1',
			'/feedback/(?P<id>\d+)/comments',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_feedback_comments' ],
					'permission_callback' => [ $this, 'check_feedback_access' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_feedback_comment' ],
					'permission_callback' => [ $this, 'check_feedback_access' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);

		// Single feedback operations
		register_rest_route(
			'rondo/v1',
			'/feedback/(?P<id>\d+)',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_feedback' ],
					'permission_callback' => [ $this, 'check_feedback_access' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
				[
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'update_feedback' ],
					'permission_callback' => [ $this, 'check_feedback_edit_access' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
				[
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'delete_feedback' ],
					'permission_callback' => [ $this, 'check_feedback_delete_access' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);
	}

	/**
	 * Get list endpoint query parameter arguments
	 *
	 * @return array Query parameter definitions.
	 */
	/**
	 * Allowed project values.
	 */
	private const ALLOWED_PROJECTS = [ 'rondo-club', 'rondo-sync', 'website' ];
	private const WORKFLOW_FIELDS  = [ 'status', 'priority', 'resolution_summary', 'decline_reason', 'project', 'agent_plan', 'agent_branch', 'pr_url' ];

	/** Reject privileged updates before any post, field or upload is changed. */
	private function check_workflow_fields( $request ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		foreach ( self::WORKFLOW_FIELDS as $field ) {
			if ( $request->has_param( $field ) ) {
				return new \WP_Error( 'rest_forbidden', 'Alleen beheerders kunnen workflowgegevens wijzigen.', [ 'status' => 403 ] );
			}
		}
		return true;
	}

	private function get_list_args() {
		return [
			'type'     => [
				'default'           => '',
				'validate_callback' => function ( $param ) {
					return empty( $param ) || in_array( $param, [ 'bug', 'feature_request' ], true );
				},
			],
			'project'  => [
				'default'           => '',
				'validate_callback' => function ( $param ) {
					return empty( $param ) || in_array( $param, self::ALLOWED_PROJECTS, true );
				},
			],
			'status'   => [
				'default'           => '',
				'validate_callback' => function ( $param ) {
					return empty( $param ) || in_array( $param, [ 'new', 'approved', 'in_progress', 'in_review', 'resolved', 'declined', 'needs_info', 'open' ], true );
				},
			],
			'priority' => [
				'default'           => '',
				'validate_callback' => function ( $param ) {
					return empty( $param ) || in_array( $param, [ 'low', 'medium', 'high', 'critical' ], true );
				},
			],
			'per_page' => [
				'default'           => 10,
				'validate_callback' => function ( $param ) {
					return is_numeric( $param ) && $param >= 1 && $param <= 100;
				},
				'sanitize_callback' => 'absint',
			],
			'page'     => [
				'default'           => 1,
				'validate_callback' => function ( $param ) {
					return is_numeric( $param ) && $param >= 1;
				},
				'sanitize_callback' => 'absint',
			],
			'orderby'  => [
				'default'           => 'date',
				'validate_callback' => function ( $param ) {
					return in_array( $param, [ 'date', 'title', 'priority', 'status' ], true );
				},
			],
			'order'    => [
				'default'           => 'desc',
				'validate_callback' => function ( $param ) {
					return in_array( strtolower( $param ), [ 'asc', 'desc' ], true );
				},
			],
		];
	}

	/**
	 * Check if user can access a feedback post
	 *
	 * Permission callback for single-feedback operations.
	 * Section readers can view feedback; submitters retain access to their own thread.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return bool True if user can access the feedback, false otherwise.
	 */
	public function check_feedback_access( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$feedback_id = $request->get_param( 'id' );
		$feedback    = get_post( $feedback_id );

		// Return false for non-existent posts
		if ( ! $feedback || $feedback->post_type !== 'rondo_feedback' ) {
			return false;
		}

		return $this->check_feedback_permission() || (int) $feedback->post_author === get_current_user_id();
	}

	/**
	 * Permission callback for editing a single feedback item.
	 *
	 * The read-level section capability is not a write grant: only the author
	 * and administrators may edit an item. Workflow fields inside the update
	 * handler stay administrator-only, as before.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return bool True if user can edit the feedback, false otherwise.
	 */
	public function check_feedback_edit_access( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$feedback = get_post( $request->get_param( 'id' ) );
		if ( ! $feedback || $feedback->post_type !== 'rondo_feedback' ) {
			return false;
		}

		return current_user_can( 'manage_options' ) || (int) $feedback->post_author === get_current_user_id();
	}

	/**
	 * Permission callback for deleting a single feedback item.
	 *
	 * Deletion is a force delete that bypasses the trash, so it is an
	 * administrator action, not part of the read-level section access.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return bool True if user can delete the feedback, false otherwise.
	 */
	public function check_feedback_delete_access( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$feedback = get_post( $request->get_param( 'id' ) );
		return $feedback && $feedback->post_type === 'rondo_feedback';
	}

	/**
	 * Get list of feedback
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response Response containing feedback list with pagination headers.
	 */
	public function get_feedback_list( $request ) {
		// Build query args after the feedback section permission check.
		$args = [
			'post_type'      => 'rondo_feedback',
			'post_status'    => 'publish',
			'posts_per_page' => $request->get_param( 'per_page' ),
			'paged'          => $request->get_param( 'page' ),
		];

		// Add meta query filters
		$meta_query = [];

		$type = $request->get_param( 'type' );
		if ( ! empty( $type ) ) {
			$meta_query[] = [
				'key'     => 'feedback_type',
				'value'   => $type,
				'compare' => '=',
			];
		}

		$status = $request->get_param( 'status' );
		if ( ! empty( $status ) ) {
			if ( $status === 'open' ) {
				// "open" is a pseudo-status that matches everything except resolved and declined
				$meta_query[] = [
					'key'     => 'status',
					'value'   => [ 'resolved', 'declined' ],
					'compare' => 'NOT IN',
				];
			} else {
				$meta_query[] = [
					'key'     => 'status',
					'value'   => $status,
					'compare' => '=',
				];
			}
		}

		$priority = $request->get_param( 'priority' );
		if ( ! empty( $priority ) ) {
			$meta_query[] = [
				'key'     => 'priority',
				'value'   => $priority,
				'compare' => '=',
			];
		}

		$project = $request->get_param( 'project' );
		if ( ! empty( $project ) ) {
			$meta_query[] = [
				'key'     => '_feedback_project',
				'value'   => $project,
				'compare' => '=',
			];
		}

		if ( ! empty( $meta_query ) ) {
			$args['meta_query'] = $meta_query;
		}

		// Handle ordering
		$orderby = $request->get_param( 'orderby' );
		$order   = strtoupper( $request->get_param( 'order' ) );

		if ( in_array( $orderby, [ 'priority', 'status' ], true ) ) {
			// For meta field ordering
			$args['meta_key'] = $orderby;
			$args['orderby']  = 'meta_value';
			$args['order']    = $order;
		} else {
			$args['orderby'] = $orderby;
			$args['order']   = $order;
		}

		// Execute query
		$query    = new \WP_Query( $args );
		$comments = StatusService::revision_comments( wp_list_pluck( $query->posts, 'ID' ) );
		$feedback = array_map( fn( $post ) => $this->format_feedback( $post, $comments[ $post->ID ] ), $query->posts );

		// Build response with pagination headers
		$response = rest_ensure_response( $feedback );
		$response->header( 'X-WP-Total', $query->found_posts );
		$response->header( 'X-WP-TotalPages', $query->max_num_pages );

		return $response;
	}

	/**
	 * Create new feedback
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing created feedback or error.
	 */
	public function create_feedback( $request ) {
		$title         = $request->get_param( 'title' );
		$feedback_type = $request->get_param( 'feedback_type' );

		// Validate required fields
		if ( empty( $title ) ) {
			return new \WP_Error(
				'rest_missing_param',
				__( 'Title is required.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'title' => 'Title is required' ],
				]
			);
		}

		if ( empty( $feedback_type ) ) {
			return new \WP_Error(
				'rest_missing_param',
				__( 'Feedback type is required.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'feedback_type' => 'Feedback type is required' ],
				]
			);
		}

		// Validate feedback_type value
		if ( ! in_array( $feedback_type, [ 'bug', 'feature_request' ], true ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'Invalid feedback type.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'feedback_type' => 'Must be "bug" or "feature_request"' ],
				]
			);
		}

		if ( current_user_can( 'manage_options' ) ) {
			foreach ( [
				'status'   => [ 'new', 'approved' ],
				'priority' => [ 'low', 'medium', 'high', 'critical' ],
				'project'  => self::ALLOWED_PROJECTS,
			] as $field => $allowed ) {
				if ( $request->has_param( $field ) && ! in_array( $request->get_param( $field ), $allowed, true ) ) {
					return new \WP_Error(
						'rest_invalid_param',
						'Ongeldige workflowwaarde.',
						[
							'status' => 400,
							'field'  => $field,
						]
						);
				}
			}
		}
		$screenshot = FeedbackScreenshot::upload( $request->get_file_params() );
		if ( is_wp_error( $screenshot ) ) {
			return $screenshot;
		}

		// Create the post
		$post_id = wp_insert_post(
			[
				'post_type'    => 'rondo_feedback',
				'post_title'   => sanitize_text_field( $title ),
				'post_content' => wp_kses_post( $request->get_param( 'content' ) ?? '' ),
				'post_status'  => 'publish',
				'post_author'  => get_current_user_id(),
			],
			true
		);

		if ( is_wp_error( $post_id ) ) {
			if ( $screenshot ) {
				wp_delete_file( FeedbackScreenshot::path( $screenshot ) );
			}
			return new \WP_Error(
				'rest_cannot_create',
				__( 'Failed to create feedback.', 'rondo' ),
				[ 'status' => 500 ]
			);
		}

		if ( $screenshot ) {
			$attached = FeedbackScreenshot::attach( $post_id, $screenshot );
			if ( is_wp_error( $attached ) ) {
				wp_delete_post( $post_id, true );
				return $attached;
			}
		}

		// Save canonical fields
		\Rondo\Fields\Fields::update_for_post( $post_id, 'feedback_type', $feedback_type );

		// Save project (post meta, defaults to rondo-club)
		$project = current_user_can( 'manage_options' ) ? $request->get_param( 'project' ) : 'rondo-club';
		if ( ! empty( $project ) && in_array( $project, self::ALLOWED_PROJECTS, true ) ) {
			update_post_meta( $post_id, '_feedback_project', $project );
		} else {
			update_post_meta( $post_id, '_feedback_project', 'rondo-club' );
		}

		// Determine default status: admins get 'approved', regular users get 'new'
		$default_status = current_user_can( 'manage_options' ) ? 'approved' : 'new';
		$initial_status = current_user_can( 'manage_options' ) ? ( $request->get_param( 'status' ) ?? $default_status ) : 'new';
		\Rondo\Fields\Fields::update_for_post( $post_id, 'status', $initial_status );
		\Rondo\Fields\Fields::update_for_post( $post_id, 'priority', current_user_can( 'manage_options' ) ? ( $request->get_param( 'priority' ) ?? 'medium' ) : 'medium' );
		if ( $initial_status === 'resolved' ) {
			update_post_meta( $post_id, '_feedback_resolved_at', current_time( 'mysql', true ) );
		}

		// Optional context fields
		$browser_info = $request->get_param( 'browser_info' );
		if ( ! empty( $browser_info ) ) {
			\Rondo\Fields\Fields::update_for_post( $post_id, 'browser_info', sanitize_text_field( $browser_info ) );
		}

		$app_version = $request->get_param( 'app_version' );
		if ( ! empty( $app_version ) ) {
			\Rondo\Fields\Fields::update_for_post( $post_id, 'app_version', sanitize_text_field( $app_version ) );
		}

		$url_context = $request->get_param( 'url_context' );
		if ( ! empty( $url_context ) ) {
			\Rondo\Fields\Fields::update_for_post( $post_id, 'url_context', esc_url_raw( $url_context ) );
		}

		// Bug-specific fields
		if ( $feedback_type === 'bug' ) {
			$steps_to_reproduce = $request->get_param( 'steps_to_reproduce' );
			if ( ! empty( $steps_to_reproduce ) ) {
				\Rondo\Fields\Fields::update_for_post( $post_id, 'steps_to_reproduce', sanitize_textarea_field( $steps_to_reproduce ) );
			}

			$expected_behavior = $request->get_param( 'expected_behavior' );
			if ( ! empty( $expected_behavior ) ) {
				\Rondo\Fields\Fields::update_for_post( $post_id, 'expected_behavior', sanitize_textarea_field( $expected_behavior ) );
			}

			$actual_behavior = $request->get_param( 'actual_behavior' );
			if ( ! empty( $actual_behavior ) ) {
				\Rondo\Fields\Fields::update_for_post( $post_id, 'actual_behavior', sanitize_textarea_field( $actual_behavior ) );
			}
		}

		// Feature-specific fields
		if ( $feedback_type === 'feature_request' ) {
			$use_case = $request->get_param( 'use_case' );
			if ( ! empty( $use_case ) ) {
				\Rondo\Fields\Fields::update_for_post( $post_id, 'use_case', sanitize_textarea_field( $use_case ) );
			}
		}

		if ( $initial_status === 'approved' ) {
			StatusService::record_approval( (int) $post_id );
		}

		// Notify the site administrator after all feedback fields are available.
		// Delivery failure must not prevent the feedback item from being created.
		( new NewFeedbackEmailSender() )->send( (int) $post_id );

		// Return formatted feedback
		$post = get_post( $post_id );
		return rest_ensure_response( $this->format_feedback( $post ) );
	}

	/** The binary file is streamed only after the normal feedback access check. */
	public function get_screenshot( $request ) {
		$file = get_post_meta( (int) $request['id'], FeedbackScreenshot::META, true );
		if ( ! is_array( $file ) || ! is_readable( FeedbackScreenshot::path( $file ) ) || get_post_status( (int) $request['id'] ) === 'trash' ) {
			return new \WP_Error( 'feedback_screenshot_missing', 'Deze screenshot is niet beschikbaar.', [ 'status' => 404 ] );
		}
		return new \WP_REST_Response( null, 200, [ 'Cache-Control' => 'private, no-store' ] );
	}

	public function serve_screenshot( $served, $result, $request ) {
		if ( $served || ! preg_match( '#^/rondo/v1/feedback/\d+/screenshot$#', $request->get_route() ) || $result->get_status() !== 200 || ! $this->check_feedback_access( $request ) ) {
			return $served;
		}
		if ( is_wp_error( $this->get_screenshot( $request ) ) ) {
			return $served;
		}
		$file   = get_post_meta( (int) $request['id'], FeedbackScreenshot::META, true );
		$handle = fopen( FeedbackScreenshot::path( $file ), 'rb' );
		if ( ! $handle ) {
			return $served;
		}
		header( 'Content-Type: ' . $file['type'] );
		header( 'Content-Disposition: inline; filename="screenshot.' . pathinfo( $file['file'], PATHINFO_EXTENSION ) . '"' );
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Security-Policy: sandbox' );
		fpassthru( $handle );
		fclose( $handle );
		return true;
	}

	/**
	 * Get a single feedback item
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing feedback or error.
	 */
	public function get_feedback( $request ) {
		$feedback_id = (int) $request->get_param( 'id' );
		$feedback    = get_post( $feedback_id );

		if ( ! $feedback || $feedback->post_type !== 'rondo_feedback' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Feedback not found.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		return rest_ensure_response( $this->format_feedback( $feedback ) );
	}

	/**
	 * Update a feedback item
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing updated feedback or error.
	 */
	public function update_feedback( $request ) {
		$feedback_id = (int) $request->get_param( 'id' );
		$feedback    = get_post( $feedback_id );

		if ( ! $feedback || $feedback->post_type !== 'rondo_feedback' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Feedback not found.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		$is_admin   = current_user_can( 'manage_options' );
		$permission = $this->check_workflow_fields( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$previous_revision = StatusService::content_revision( $feedback_id );

		$files = $request->get_file_params();
		if ( isset( $files['screenshot'] ) ) {
			if ( ! $is_admin && (int) $feedback->post_author !== get_current_user_id() ) {
				return new \WP_Error( 'rest_forbidden', 'Alleen de indiener en beheerders kunnen de screenshot wijzigen.', [ 'status' => 403 ] );
			}
			$validated = FeedbackScreenshot::validate( is_array( $files['screenshot'] ) ? $files['screenshot'] : [] );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
		}

		// Check field-level permissions for status and priority
		$new_status = $request->get_param( 'status' );

		$new_priority = $request->get_param( 'priority' );

		$resolution_summary = $request->get_param( 'resolution_summary' );

		$decline_reason = $request->get_param( 'decline_reason' );

		// Validate field values
		$feedback_type = $request->get_param( 'feedback_type' );
		if ( $feedback_type !== null && ! in_array( $feedback_type, [ 'bug', 'feature_request' ], true ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'Invalid feedback type.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'feedback_type' => 'Must be "bug" or "feature_request"' ],
				]
			);
		}

		if ( $new_status !== null && ! in_array( $new_status, StatusService::ALLOWED_STATUSES, true ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'Invalid status.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'status' => 'Must be "new", "approved", "in_progress", "in_review", "resolved", "declined", or "needs_info"' ],
				]
			);
		}

		if ( $new_priority !== null && ! in_array( $new_priority, [ 'low', 'medium', 'high', 'critical' ], true ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'Invalid priority.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'priority' => 'Must be "low", "medium", "high", or "critical"' ],
				]
			);
		}

		$screenshot = FeedbackScreenshot::upload( $files );
		if ( is_wp_error( $screenshot ) ) {
			return $screenshot;
		}
		$screenshot_saved = false;
		try {
			// Update post fields if provided
			$update_args = [ 'ID' => $feedback_id ];

			$title = $request->get_param( 'title' );
			if ( $title !== null ) {
				$update_args['post_title'] = sanitize_text_field( $title );
			}

			$content = $request->get_param( 'content' );
			if ( $content !== null ) {
				$update_args['post_content'] = wp_kses_post( $content );
			}

			if ( count( $update_args ) > 1 ) {
				wp_update_post( $update_args );
			}

			// Update canonical fields
			if ( $feedback_type !== null ) {
				\Rondo\Fields\Fields::update_for_post( $feedback_id, 'feedback_type', $feedback_type );
			}

			if ( $new_status !== null || $resolution_summary !== null || $decline_reason !== null ) {
				$status_for_update = $new_status !== null
					? $new_status
					: (string) ( \Rondo\Fields\Fields::get_for_post( $feedback_id, 'status' ) ?: 'new' );
				$status_update     = ( new StatusService() )->update(
					$feedback_id,
					$status_for_update,
					$resolution_summary !== null ? (string) $resolution_summary : '',
					$decline_reason !== null ? (string) $decline_reason : ''
				);
				if ( is_wp_error( $status_update ) ) {
					return $status_update;
				}
			}

			if ( $new_priority !== null ) {
				\Rondo\Fields\Fields::update_for_post( $feedback_id, 'priority', $new_priority );
			}

			// Optional context fields
			$browser_info = $request->get_param( 'browser_info' );
			if ( $browser_info !== null ) {
				\Rondo\Fields\Fields::update_for_post( $feedback_id, 'browser_info', sanitize_text_field( $browser_info ) );
			}

			$app_version = $request->get_param( 'app_version' );
			if ( $app_version !== null ) {
				\Rondo\Fields\Fields::update_for_post( $feedback_id, 'app_version', sanitize_text_field( $app_version ) );
			}

			$url_context = $request->get_param( 'url_context' );
			if ( $url_context !== null ) {
				\Rondo\Fields\Fields::update_for_post( $feedback_id, 'url_context', esc_url_raw( $url_context ) );
			}

			// Bug-specific fields
			$steps_to_reproduce = $request->get_param( 'steps_to_reproduce' );
			if ( $steps_to_reproduce !== null ) {
				\Rondo\Fields\Fields::update_for_post( $feedback_id, 'steps_to_reproduce', sanitize_textarea_field( $steps_to_reproduce ) );
			}

			$expected_behavior = $request->get_param( 'expected_behavior' );
			if ( $expected_behavior !== null ) {
				\Rondo\Fields\Fields::update_for_post( $feedback_id, 'expected_behavior', sanitize_textarea_field( $expected_behavior ) );
			}

			$actual_behavior = $request->get_param( 'actual_behavior' );
			if ( $actual_behavior !== null ) {
				\Rondo\Fields\Fields::update_for_post( $feedback_id, 'actual_behavior', sanitize_textarea_field( $actual_behavior ) );
			}

			// Feature-specific fields
			$use_case = $request->get_param( 'use_case' );
			if ( $use_case !== null ) {
				\Rondo\Fields\Fields::update_for_post( $feedback_id, 'use_case', sanitize_textarea_field( $use_case ) );
			}

			// Project meta
			$project = $request->get_param( 'project' );
			if ( $project !== null ) {
				if ( in_array( $project, self::ALLOWED_PROJECTS, true ) ) {
					update_post_meta( $feedback_id, '_feedback_project', $project );
				} else {
					return new \WP_Error(
						'rest_invalid_param',
						__( 'Invalid project.', 'rondo' ),
						[
							'status' => 400,
							'params' => [ 'project' => 'Must be "rondo-club", "rondo-sync", or "website"' ],
						]
					);
				}
			}

			// Agent meta fields (pr_url, agent_branch)
			$pr_url = $request->get_param( 'pr_url' );
			if ( $pr_url !== null ) {
				update_post_meta( $feedback_id, '_feedback_pr_url', esc_url_raw( $pr_url ) );
			}

			$agent_branch = $request->get_param( 'agent_branch' );
			if ( $agent_branch !== null ) {
				update_post_meta( $feedback_id, '_feedback_agent_branch', sanitize_text_field( $agent_branch ) );
			}

			$agent_plan = $request->get_param( 'agent_plan' );
			if ( $agent_plan !== null ) {
				update_post_meta( $feedback_id, '_feedback_agent_plan', wp_kses_post( $agent_plan ) );
			}

			if ( $screenshot ) {
				$attached = FeedbackScreenshot::attach( $feedback_id, $screenshot );
				if ( is_wp_error( $attached ) ) {
					return $attached;
				}
				$screenshot_saved = true;
			}

			// Return formatted updated feedback
			if ( $is_admin && $new_status === 'approved' ) {
				StatusService::record_approval( $feedback_id );
			} elseif ( ! hash_equals( $previous_revision, StatusService::content_revision( $feedback_id ) ) ) {
				StatusService::invalidate_approval( $feedback_id, ! ( $is_admin && $request->has_param( 'agent_plan' ) ) );
			}
			$feedback  = get_post( $feedback_id );
			$formatted = $this->format_feedback( $feedback );
			if ( isset( $status_update['resolution_email'] ) ) {
				$formatted['resolution_email'] = $status_update['resolution_email'];
			}

			return rest_ensure_response( $formatted );
		} finally {
			if ( $screenshot && ! $screenshot_saved ) {
				wp_delete_file( FeedbackScreenshot::path( $screenshot ) );
			}
		}
	}

	/**
	 * Delete a feedback item
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response indicating success or error.
	 */
	public function delete_feedback( $request ) {
		$feedback_id = (int) $request->get_param( 'id' );
		$feedback    = get_post( $feedback_id );

		if ( ! $feedback || $feedback->post_type !== 'rondo_feedback' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Feedback not found.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Defence in depth alongside the route permission callback: a force
		// delete must never run on read-level section access alone.
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Only administrators can delete feedback.', 'rondo' ),
				[ 'status' => 403 ]
			);
		}

		$result = wp_delete_post( $feedback_id, true ); // Force delete (bypass trash)

		if ( ! $result ) {
			return new \WP_Error(
				'rest_cannot_delete',
				__( 'Failed to delete feedback.', 'rondo' ),
				[ 'status' => 500 ]
			);
		}

		return rest_ensure_response(
			[
				'deleted' => true,
				'id'      => $feedback_id,
			]
		);
	}

	/**
	 * Get comments for a feedback item
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response Response containing feedback comments.
	 */
	public function get_feedback_comments( $request ) {
		$feedback_id = (int) $request->get_param( 'id' );

		$comments = get_comments(
			[
				'post_id' => $feedback_id,
				'type'    => 'rondo_fb_comment',
				'status'  => 'approve',
				'orderby' => 'comment_date',
				'order'   => 'ASC',
			]
		);

		$formatted = array_map( [ $this, 'format_feedback_comment' ], $comments );

		return rest_ensure_response( $formatted );
	}

	/**
	 * Create a comment on a feedback item
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing created comment or error.
	 */
	public function create_feedback_comment( $request ) {
		$feedback_id = (int) $request->get_param( 'id' );
		$content     = wp_kses_post( $request->get_param( 'content' ) );
		$author_type = sanitize_text_field( $request->get_param( 'author_type' ) ?: 'user' );
		if ( $author_type === 'agent' && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'rest_forbidden', 'Alleen beheerders kunnen namens een agent reageren.', [ 'status' => 403 ] );
		}

		if ( empty( $content ) ) {
			return new \WP_Error(
				'rest_missing_param',
				__( 'Comment content is required.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		if ( ! in_array( $author_type, [ 'user', 'agent' ], true ) ) {
			$author_type = 'user';
		}

		$user_id      = get_current_user_id();
		$comment_data = [
			'comment_post_ID'  => $feedback_id,
			'comment_content'  => $content,
			'comment_type'     => 'rondo_fb_comment',
			'user_id'          => $user_id,
			'comment_approved' => 1,
		];

		// Fill in author fields from user data to satisfy WordPress validation.
		if ( $user_id ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$comment_data['comment_author']       = $user->display_name;
				$comment_data['comment_author_email'] = $user->user_email;
			}
		}

		$comment_id = wp_insert_comment( $comment_data );

		if ( ! $comment_id ) {
			global $wpdb;
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'Rondo: Failed to insert feedback comment. DB error: ' . $wpdb->last_error . ' | Data: ' . wp_json_encode( $comment_data ) );
			return new \WP_Error(
				'rest_cannot_create',
				__( 'Failed to create comment.', 'rondo' ),
				[ 'status' => 500 ]
			);
		}

		update_comment_meta( $comment_id, '_author_type', $author_type );

		// Every new comment changes the material that was reviewed.
		StatusService::invalidate_approval( $feedback_id );

		$comment = get_comment( $comment_id );

		return rest_ensure_response( $this->format_feedback_comment( $comment ) );
	}

	/**
	 * Format a feedback comment for REST response
	 *
	 * @param \WP_Comment $comment The comment object.
	 * @return array Formatted comment data.
	 */
	private function format_feedback_comment( $comment ) {
		$author_type = get_comment_meta( $comment->comment_ID, '_author_type', true ) ?: 'user';

		return [
			'id'          => (int) $comment->comment_ID,
			'content'     => $comment->comment_content,
			'author_id'   => (int) $comment->user_id,
			'author_name' => get_the_author_meta( 'display_name', $comment->user_id ),
			'author_type' => $author_type,
			'created'     => $comment->comment_date,
		];
	}

	/**
	 * Format a feedback post for REST response
	 *
	 * @param \WP_Post           $post     The feedback post object.
	 * @param \WP_Comment[]|null $comments The item's revision comments, when already read for a list.
	 * @return array Formatted feedback data.
	 */
	private function format_feedback( $post, ?array $comments = null ) {
		$author    = get_user_by( 'id', $post->post_author );
		$person_id = $author ? (int) get_user_meta( $author->ID, 'rondo_linked_person_id', true ) : 0;
		if ( ! $person_id || get_post_type( $person_id ) !== 'person' || get_post_status( $person_id ) !== 'publish' || ! \Rondo\Core\AccessControl::can_view_person( $person_id ) ) {
			$person_id = null;
		}

		$screenshot = get_post_meta( $post->ID, FeedbackScreenshot::META, true );

		return [
			'id'                 => $post->ID,
			'title'              => $this->sanitize_text( $post->post_title ),
			'content'            => $this->sanitize_rich_content( $post->post_content ),
			'has_screenshot'     => (bool) $screenshot,
			'screenshot_version' => is_array( $screenshot ) ? hash( 'sha256', wp_json_encode( $screenshot ) ) : '',
			'content_revision'   => StatusService::content_revision( $post->ID, $comments ),
			'approved_revision'  => (string) get_post_meta( $post->ID, StatusService::META_APPROVED_REVISION, true ),
			'author'             => [
				'id'        => $author ? (int) $author->ID : 0,
				'name'      => $author ? $this->sanitize_text( $author->display_name ) : '',
				'email'     => $author ? sanitize_email( $author->user_email ) : '',
				'person_id' => $person_id,
			],
			'date'               => $post->post_date_gmt,
			'modified'           => $post->post_modified_gmt,
			'meta'               => [
				'feedback_type'      => \Rondo\Fields\Fields::get_for_post( $post->ID, 'feedback_type' ) ?: '',
				'status'             => \Rondo\Fields\Fields::get_for_post( $post->ID, 'status' ) ?: 'new',
				'priority'           => \Rondo\Fields\Fields::get_for_post( $post->ID, 'priority' ) ?: 'medium',
				'browser_info'       => $this->sanitize_text( \Rondo\Fields\Fields::get_for_post( $post->ID, 'browser_info' ) ?: '' ),
				'app_version'        => $this->sanitize_text( \Rondo\Fields\Fields::get_for_post( $post->ID, 'app_version' ) ?: '' ),
				'url_context'        => $this->sanitize_url( \Rondo\Fields\Fields::get_for_post( $post->ID, 'url_context' ) ?: '' ),
				'steps_to_reproduce' => $this->sanitize_text( \Rondo\Fields\Fields::get_for_post( $post->ID, 'steps_to_reproduce' ) ?: '' ),
				'expected_behavior'  => $this->sanitize_text( \Rondo\Fields\Fields::get_for_post( $post->ID, 'expected_behavior' ) ?: '' ),
				'actual_behavior'    => $this->sanitize_text( \Rondo\Fields\Fields::get_for_post( $post->ID, 'actual_behavior' ) ?: '' ),
				'use_case'           => $this->sanitize_text( \Rondo\Fields\Fields::get_for_post( $post->ID, 'use_case' ) ?: '' ),
				'project'            => $this->sanitize_text( get_post_meta( $post->ID, '_feedback_project', true ) ?: 'rondo-club' ),
				'resolved_at'        => $this->sanitize_text( get_post_meta( $post->ID, '_feedback_resolved_at', true ) ?: '' ),
				'resolution_summary' => $this->sanitize_text( get_post_meta( $post->ID, StatusService::META_RESOLUTION_SUMMARY, true ) ?: '' ),
				'declined_at'        => $this->sanitize_text( get_post_meta( $post->ID, '_feedback_declined_at', true ) ?: '' ),
				'decline_reason'     => $this->sanitize_text( get_post_meta( $post->ID, StatusService::META_DECLINE_REASON, true ) ?: '' ),
				'pr_url'             => $this->sanitize_url( get_post_meta( $post->ID, '_feedback_pr_url', true ) ?: '' ),
				'agent_branch'       => $this->sanitize_text( get_post_meta( $post->ID, '_feedback_agent_branch', true ) ?: '' ),
				'agent_plan'         => get_post_meta( $post->ID, '_feedback_agent_plan', true ) ?: '',
			],
		];
	}
}
