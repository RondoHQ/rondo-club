<?php
/**
 * Abstract Base REST API Class
 *
 * Provides shared infrastructure for domain-specific REST API classes.
 * Contains common permission checks and response formatting methods.
 */

namespace Rondo\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Base {

	/**
	 * Constructor
	 *
	 * Child classes should call parent::__construct() and register their routes.
	 */
	public function __construct() {
		// Base constructor is intentionally empty.
		// Child classes register their own routes via rest_api_init hook.
	}

	/**
	 * Check if user is logged in
	 *
	 * Permission callback for endpoints requiring authentication.
	 *
	 * @return bool True if user is logged in, false otherwise.
	 */
	public function check_user_approved() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		// All logged-in users can access data
		return true;
	}

	/**
	 * Check whether a REST request asks for a response field.
	 *
	 * WordPress applies `_fields` after `rest_prepare_*` filters. Expensive
	 * computed fields therefore need to inspect the request themselves, or they
	 * still do all their work before WordPress removes the unused value.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @param string           $field   Top-level response field.
	 * @return bool True when the field should be prepared.
	 */
	protected function request_includes_field( $request, string $field ): bool {
		$requested_fields = $request->get_param( '_fields' );

		if ( empty( $requested_fields ) ) {
			return true;
		}

		if ( is_string( $requested_fields ) ) {
			$requested_fields = wp_parse_list( $requested_fields );
		}

		if ( ! is_array( $requested_fields ) ) {
			return true;
		}

		return in_array( $field, array_map( 'trim', $requested_fields ), true );
	}

	public function check_commissies_permission(): bool {
		return \Rondo\Core\UserRoles::can_access_section( 'commissies' );
	}

	public function check_jubilarissen_permission(): bool {
		return \Rondo\Core\UserRoles::can_access_section( 'jubilarissen' );
	}

	public function check_feedback_permission(): bool {
		return \Rondo\Core\UserRoles::can_access_section( 'feedback' );
	}

	/**
	 * Check if user is admin
	 *
	 * Permission callback for admin-only endpoints.
	 *
	 * @return bool True if user has manage_options capability.
	 */
	public function check_admin_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Check if user is admin or has Toegangscontrole capability.
	 *
	 * @return bool True if user has manage_options or toegangscontrole capability.
	 */
	public function check_admin_or_toegangscontrole_permission() {
		return current_user_can( 'manage_options' ) || current_user_can( 'toegangscontrole' );
	}

	/**
	 * Check if the user may manage contributie and facturen — the write gate.
	 *
	 * `financieel` alone — no `manage_options` fallback, because
	 * UserRoles::register_role() grants the capability to the administrator role.
	 * The Financiën section of the UI is gated on exactly this capability, so every
	 * endpoint behind it must be too. Gating those on `manage_options` gave the
	 * penningmeester a menu full of empty screens.
	 *
	 * Use this for anything that creates, mutates, sends, or deletes. Read-only
	 * endpoints belong behind check_financieel_read_permission().
	 *
	 * @return bool True if user has financieel capability.
	 */
	public function check_financieel_permission() {
		return \Rondo\Core\UserRoles::can_manage_finances();
	}

	/**
	 * Check if the user may view contributie and facturen — the read gate.
	 *
	 * Satisfied by `financieel_read` or by `financieel`, which implies it.
	 *
	 * @return bool True if user may view finance data.
	 */
	public function check_financieel_read_permission() {
		return \Rondo\Core\UserRoles::can_view_finances();
	}

	/**
	 * Check if user is admin or has the Financieel capability.
	 *
	 * For endpoints shared between the admin settings screens and the contributie
	 * screens, such as the list of available werkfuncties.
	 *
	 * @return bool True if user has manage_options or financieel capability.
	 */
	public function check_admin_or_financieel_permission() {
		return current_user_can( 'manage_options' ) || current_user_can( 'financieel' );
	}

	/**
	 * Check if the current user can manage clothing.
	 *
	 * @return bool True if user has clothing capability.
	 */
	public function check_clothing_permission() {
		return \Rondo\Config\FeatureToggles::can_access( 'clothing' )
			&& ( current_user_can( 'manage_clothing' ) || current_user_can( 'manage_options' ) );
	}

	/**
	 * Check if the current user can manage membership administration.
	 *
	 * Used to gate the Onboarding screen (Leden → Onboarding) and the
	 * `POST /people/onboarding-email` endpoint. Admins always pass.
	 *
	 * @return bool True if user has ledenadministratie capability or is admin.
	 */
	public function check_ledenadministratie_permission() {
		return current_user_can( 'ledenadministratie' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Check if the current user may manage the volunteer programme.
	 */
	public function check_vrijwilligers_permission() {
		return current_user_can( 'vrijwilligers' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Check if the current user may manage VOG records and communications.
	 */
	public function check_vog_permission() {
		return current_user_can( 'vog' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Check if user can access a person
	 *
	 * Permission callback for person-specific endpoints.
	 * Verifies user is logged in and can access the person post.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return bool True if user can access the person, false otherwise.
	 */
	public function check_person_access( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$person_id      = $request->get_param( 'person_id' );
		$access_control = new \Rondo\Core\AccessControl();

		return $access_control->user_can_access_post( $person_id );
	}

	/**
	 * Check if user can edit a person
	 *
	 * Permission callback for person edit endpoints.
	 * Verifies user is logged in and has edit capability for the person post.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return bool True if user can edit the person, false otherwise.
	 */
	public function check_person_edit_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$person_id = $request->get_param( 'person_id' );
		$person    = get_post( $person_id );

		if ( ! $person || $person->post_type !== 'person' ) {
			return false;
		}

		// Check the record-specific people-editing scope. Sponsor managers may
		// edit sponsors, but never members or ordinary contacts. Volunteer
		// coordinators reach every person for contact details and photos.
		if ( ! \Rondo\Core\AccessControl::can_edit_person( $person_id ) ) {
			return false;
		}

		// Former members are read-only end-to-end for non-admins. The native field writes
		// are stopped by People::block_former_member_edits(), which this route
		// never passes through, so the same rule is applied here.
		if ( ! current_user_can( 'manage_options' ) && \Rondo\Fields\Fields::get_for_post( $person_id, 'former_member' ) ) {
			return false;
		}

		// Check if user can edit this person
		return current_user_can( 'edit_post', $person_id );
	}

	/**
	 * Check if user can edit a team
	 *
	 * Permission callback for team edit endpoints.
	 * Verifies user is logged in and has edit capability for the team post.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return bool True if user can edit the team, false otherwise.
	 */
	public function check_company_edit_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$team_id = $request->get_param( 'team_id' );
		$team    = get_post( $team_id );

		if ( ! $team || $team->post_type !== 'team' ) {
			return false;
		}

		// Check if user can edit this team
		return current_user_can( 'edit_post', $team_id );
	}

	/**
	 * Sanitize text for JSON API output
	 *
	 * Decodes HTML entities stored by WordPress into plain text.
	 * React automatically escapes text when rendering JSX, so XSS protection
	 * is handled client-side. We just need to return clean, decoded text.
	 *
	 * Note: Do NOT use esc_html() here - it's for PHP HTML templates, not JSON APIs.
	 * Using it causes double-encoding (& becomes &amp; which displays literally).
	 *
	 * @param string|null $text The text to decode.
	 * @return string Decoded text for JSON response.
	 */
	protected function sanitize_text( $text ) {
		if ( empty( $text ) ) {
			return '';
		}
		return html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Sanitize rich content allowing safe HTML
	 *
	 * Allows safe HTML tags (bold, italic, links, lists) but strips dangerous tags.
	 * Use for content fields that may contain user-formatted text.
	 *
	 * @param string|null $content The content to sanitize.
	 * @return string Sanitized content with safe HTML preserved.
	 */
	protected function sanitize_rich_content( $content ) {
		if ( empty( $content ) ) {
			return '';
		}
		return wp_kses_post( $content );
	}

	/**
	 * Sanitize URL for a JSON response
	 *
	 * Rejects unsafe protocols, but does not encode for HTML: esc_url() turns & into &#038;, and a
	 * browser reads everything after that # as a fragment, dropping every parameter but the first.
	 * Code that prints the value into HTML must still apply esc_url() there.
	 *
	 * @param string|null $url The URL to sanitize.
	 * @return string Sanitized URL or empty string if invalid/empty.
	 */
	protected function sanitize_url( $url ) {
		if ( empty( $url ) ) {
			return '';
		}
		return esc_url_raw( $url );
	}

	/**
	 * Format person for summary response
	 *
	 * Returns a minimal representation of a person for list views and relationships.
	 *
	 * @param WP_Post $post The person post object.
	 * @return array Formatted person data.
	 */
	protected function format_person_summary( $post ) {
		return [
			'id'                  => $post->ID,
			'name'                => $this->sanitize_text( $post->post_title ),
			'first_name'          => $this->sanitize_text( \Rondo\Fields\Fields::get_for_post( $post->ID, 'first_name' ) ),
			'infix'               => $this->sanitize_text( \Rondo\Fields\Fields::get_for_post( $post->ID, 'infix' ) ),
			'last_name'           => $this->sanitize_text( \Rondo\Fields\Fields::get_for_post( $post->ID, 'last_name' ) ),
			'thumbnail'           => $this->sanitize_url( get_the_post_thumbnail_url( $post->ID, 'thumbnail' ) ),
			'former_member'       => ( \Rondo\Fields\Fields::get_for_post( $post->ID, 'former_member' ) === true ),
			'huidig_vrijwilliger' => ( \Rondo\Fields\Fields::get_for_post( $post->ID, 'huidig_vrijwilliger' ) === true ),
		];
	}

	/**
	 * Format team for summary response
	 *
	 * Returns a minimal representation of a team for list views and relationships.
	 *
	 * @param WP_Post $post The team post object.
	 * @return array Formatted company data.
	 */
	protected function format_company_summary( $post ) {
		return [
			'id'        => $post->ID,
			'name'      => $this->sanitize_text( $post->post_title ),
			'thumbnail' => $this->sanitize_url( get_the_post_thumbnail_url( $post->ID, 'thumbnail' ) ),
			'website'   => $this->sanitize_url( \Rondo\Fields\Fields::get_for_post( $post->ID, 'website' ) ),
		];
	}

	// ----------------------------------------------------------------
	// Shared post sharing methods
	// ----------------------------------------------------------------

	/**
	 * Check if current user is the post owner or admin.
	 *
	 * Permission callback for sharing endpoints. Child classes should set
	 * $this->sharing_post_type to specify which post type to validate against.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return bool True if user can manage shares.
	 */
	public function check_post_owner( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$post_id = $request->get_param( 'id' );
		$post    = get_post( $post_id );

		if ( ! $post || ( isset( $this->sharing_post_type ) && $post->post_type !== $this->sharing_post_type ) ) {
			return false;
		}

		return (int) $post->post_author === get_current_user_id() || current_user_can( 'manage_options' );
	}

	/**
	 * Get list of users a post is shared with.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response Response containing share list.
	 */
	public function get_shares( $request ) {
		$post_id = $request->get_param( 'id' );
		$shares  = get_post_meta( $post_id, '_shared_with', true ) ?: [];

		$result = [];
		foreach ( $shares as $share ) {
			$user = get_user_by( 'ID', $share['user_id'] );
			if ( $user ) {
				$result[] = [
					'user_id'      => (int) $share['user_id'],
					'display_name' => $user->display_name,
					'email'        => $user->user_email,
					'avatar_url'   => get_avatar_url( $user->ID, [ 'size' => 48 ] ),
					'permission'   => $share['permission'],
				];
			}
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Share a post with a user.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response with success or error.
	 */
	public function add_share( $request ) {
		$post_id    = $request->get_param( 'id' );
		$user_id    = (int) $request->get_param( 'user_id' );
		$permission = $request->get_param( 'permission' ) ?: 'view';

		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			return new \WP_Error( 'invalid_user', __( 'User not found.', 'rondo' ), [ 'status' => 404 ] );
		}

		if ( $user_id === get_current_user_id() ) {
			return new \WP_Error( 'invalid_share', __( 'Cannot share with yourself.', 'rondo' ), [ 'status' => 400 ] );
		}

		$shares = get_post_meta( $post_id, '_shared_with', true ) ?: [];

		foreach ( $shares as $key => $share ) {
			if ( (int) $share['user_id'] === $user_id ) {
				$shares[ $key ]['permission'] = $permission;
				update_post_meta( $post_id, '_shared_with', $shares );
				return rest_ensure_response(
					[
						'success' => true,
						'message' => __( 'Share updated.', 'rondo' ),
					]
				);
			}
		}

		$shares[] = [
			'user_id'    => $user_id,
			'permission' => $permission,
		];
		update_post_meta( $post_id, '_shared_with', $shares );

		return rest_ensure_response(
			[
				'success' => true,
				'message' => __( 'Shared successfully.', 'rondo' ),
			]
		);
	}

	/**
	 * Remove a share from a user.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response Response with success status.
	 */
	public function remove_share( $request ) {
		$post_id = $request->get_param( 'id' );
		$user_id = (int) $request->get_param( 'user_id' );

		$shares = get_post_meta( $post_id, '_shared_with', true ) ?: [];
		$shares = array_filter(
			$shares,
			function ( $share ) use ( $user_id ) {
				return (int) $share['user_id'] !== $user_id;
			}
		);
		$shares = array_values( $shares );

		update_post_meta( $post_id, '_shared_with', $shares );

		return rest_ensure_response(
			[
				'success' => true,
				'message' => __( 'Share removed.', 'rondo' ),
			]
		);
	}

	// ----------------------------------------------------------------
	// Shared logo upload methods
	// ----------------------------------------------------------------

	/**
	 * Upload a logo image for an entity (team or commissie).
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @param string           $label   Label for error messages (e.g. 'team', 'commissie').
	 * @return \WP_REST_Response|\WP_Error Response with attachment ID and URL, or error.
	 */
	protected function upload_entity_logo( $request, string $label = 'entity' ) {
		$files = $request->get_file_params();

		if ( empty( $files['logo'] ) ) {
			return new \WP_Error(
				'no_file',
				__( 'No file uploaded.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$file = $files['logo'];

		// Validate file type
		$allowed_types = [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml' ];
		if ( ! in_array( $file['type'], $allowed_types, true ) ) {
			return new \WP_Error(
				'invalid_file_type',
				__( 'Only JPEG, PNG, GIF, WebP, and SVG files are allowed.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		// Validate file size (max 5MB)
		if ( $file['size'] > 5 * 1024 * 1024 ) {
			return new \WP_Error(
				'file_too_large',
				__( 'File size must be less than 5MB.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		// Generate a clean filename
		$ext       = pathinfo( $file['name'], PATHINFO_EXTENSION );
		$post_id   = $request->get_param( 'id' ) ?: $request->get_param( 'team_id' ) ?: $request->get_param( 'commissie_id' ) ?: 0;
		$file_name = sanitize_file_name( $label . '-logo-' . $post_id . '.' . $ext );

		$_FILES['logo']         = $file;
		$_FILES['logo']['name'] = $file_name;

		$attachment_id = media_handle_upload( 'logo', $post_id );

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		$attachment_url = wp_get_attachment_url( $attachment_id );

		return rest_ensure_response(
			[
				'success'       => true,
				'attachment_id' => $attachment_id,
				'url'           => $attachment_url,
			]
		);
	}

	/**
	 * Set or clear the logo for an entity.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @param string           $field_name Canonical field name for the logo.
	 * @return \WP_REST_Response|\WP_Error Response with success or error.
	 */
	protected function set_entity_logo( $request, string $field_name ) {
		$post_id       = $request->get_param( 'id' ) ?: $request->get_param( 'team_id' ) ?: $request->get_param( 'commissie_id' ) ?: 0;
		$attachment_id = $request->get_param( 'attachment_id' );

		if ( $attachment_id === null || $attachment_id === '' ) {
			// Clear the logo
			\Rondo\Fields\Fields::update_for_post( $post_id, $field_name, '' );
			return rest_ensure_response(
				[
					'success' => true,
					'message' => __( 'Logo removed.', 'rondo' ),
				]
			);
		}

		$attachment_id = (int) $attachment_id;
		if ( ! wp_get_attachment_url( $attachment_id ) ) {
			return new \WP_Error(
				'invalid_attachment',
				__( 'Invalid attachment ID.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		\Rondo\Fields\Fields::update_for_post( $post_id, $field_name, $attachment_id );

		return rest_ensure_response(
			[
				'success' => true,
				'url'     => wp_get_attachment_url( $attachment_id ),
			]
		);
	}
}
