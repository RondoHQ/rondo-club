<?php
/**
 * Custom Taxonomies Registration
 */

namespace Rondo\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Taxonomies {

	public function __construct() {
		add_action( 'init', [ $this, 'register_taxonomies' ] );

		add_filter( 'rondo_fields_validate_value', [ $this, 'validate_native_dossier_id' ], 10, 4 );
	}

	public function validate_native_dossier_id( $value, int $post_id, array $field, $old_value ) {
		if ( $field['canonical_name'] !== 'dossier_id' ) {
			return $value;
		}
		$result = $this->validate_unique_dossier_id( true, $value, $field, '', $post_id );
		return $result === true ? $value : new \WP_Error( 'rondo_duplicate_dossier_id', (string) $result, [ 'status' => 400 ] );
	}

	/**
	 * Register all custom taxonomies
	 */
	public function register_taxonomies() {
		$this->register_relationship_type_taxonomy();
		$this->register_seizoen_taxonomy();
		$this->register_clothing_category_taxonomy();

		// One-time cleanup: remove stale person_label, team_label, and commissie_label data
		$this->cleanup_removed_taxonomies();
	}

	/**
	 * Clean up removed taxonomies (person_label, team_label, commissie_label)
	 *
	 * Runs once after deployment to remove all person_label, team_label, and commissie_label
	 * terms and relationships from the database.
	 */
	private function cleanup_removed_taxonomies() {
		// Only run once (v2 includes commissie_label cleanup)
		if ( get_option( 'rondo_labels_cleaned_v2' ) === '1' ) {
			return;
		}

		global $wpdb;

		// Delete term relationships for person_label, team_label, and commissie_label
		$wpdb->query(
			"DELETE tr FROM {$wpdb->term_relationships} tr
			INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			WHERE tt.taxonomy IN ('person_label', 'team_label', 'commissie_label')"
		);

		// Delete term taxonomy entries for person_label, team_label, and commissie_label
		$wpdb->query(
			"DELETE FROM {$wpdb->term_taxonomy}
			WHERE taxonomy IN ('person_label', 'team_label', 'commissie_label')"
		);

		// Clean up orphaned terms (terms not in any term_taxonomy)
		$wpdb->query(
			"DELETE t FROM {$wpdb->terms} t
			LEFT JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
			WHERE tt.term_id IS NULL"
		);

		// Mark as cleaned (v2)
		update_option( 'rondo_labels_cleaned_v2', '1', false );
	}

	/**
	 * Register Relationship Type Taxonomy
	 */
	private function register_relationship_type_taxonomy() {
		$labels = [
			'name'          => _x( 'Relationship Types', 'taxonomy general name', 'rondo' ),
			'singular_name' => _x( 'Relationship Type', 'taxonomy singular name', 'rondo' ),
			'search_items'  => __( 'Search Relationship Types', 'rondo' ),
			'all_items'     => __( 'All Relationship Types', 'rondo' ),
			'edit_item'     => __( 'Edit Relationship Type', 'rondo' ),
			'update_item'   => __( 'Update Relationship Type', 'rondo' ),
			'add_new_item'  => __( 'Add New Relationship Type', 'rondo' ),
			'new_item_name' => __( 'New Relationship Type Name', 'rondo' ),
			'menu_name'     => __( 'Relationship Types', 'rondo' ),
		];

		$args = [
			'hierarchical'      => true,
			'labels'            => $labels,
			'show_ui'           => true,
			'show_admin_column' => false,
			'show_in_rest'      => true,
			'query_var'         => true,
			'rewrite'           => [ 'slug' => 'relationship-type' ],
		];

		register_taxonomy( 'relationship_type', [ 'person' ], $args );

		// Add default terms on activation
		$this->add_default_relationship_types();
	}

	/**
	 * Add default relationship types
	 */
	private function add_default_relationship_types() {
		$defaults = [
			'parent'  => 'Ouder / Verzorger',
			'child'   => 'Kind',
			'sibling' => 'Broer / Zus',
		];

		foreach ( $defaults as $slug => $name ) {
			if ( ! term_exists( $slug, 'relationship_type' ) ) {
				wp_insert_term( $name, 'relationship_type', [ 'slug' => $slug ] );
			}
		}

		// Set up default configurations (inverse mappings)
		$this->setup_default_relationship_configurations();
	}

	/**
	 * Set up default relationship type configurations
	 * Includes inverse mappings for symmetric and asymmetric types
	 */
	public function setup_default_relationship_configurations() {
		// Get all relationship type terms by slug
		$types     = [];
		$all_terms = get_terms(
			[
				'taxonomy'   => 'relationship_type',
				'hide_empty' => false,
			]
		);

		if ( ! is_wp_error( $all_terms ) ) {
			foreach ( $all_terms as $term ) {
				$types[ $term->slug ] = $term->term_id;
			}
		}

		// Symmetric relationships (same type as inverse)
		$symmetric = [ 'sibling' ];
		foreach ( $symmetric as $slug ) {
			if ( isset( $types[ $slug ] ) ) {
				$inverse = \Rondo\Fields\Fields::get_for_term( 'relationship_type', $types[ $slug ], 'inverse_relationship_type' );
				if ( ! $inverse ) {
					\Rondo\Fields\Fields::update_for_term( 'relationship_type', $types[ $slug ], 'inverse_relationship_type', $types[ $slug ] );
				}
			}
		}

		// Asymmetric relationships
		$asymmetric = [
			'parent' => 'child',
			'child'  => 'parent',
		];

		foreach ( $asymmetric as $from_slug => $to_slug ) {
			if ( isset( $types[ $from_slug ] ) && isset( $types[ $to_slug ] ) ) {
				$inverse = \Rondo\Fields\Fields::get_for_term( 'relationship_type', $types[ $from_slug ], 'inverse_relationship_type' );
				if ( ! $inverse ) {
					\Rondo\Fields\Fields::update_for_term( 'relationship_type', $types[ $from_slug ], 'inverse_relationship_type', $types[ $to_slug ] );
				}
			}
		}
	}

	/**
	 * Register Seizoen (Season) Taxonomy
	 *
	 * Used for categorizing discipline cases and potentially other post types by sports season.
	 * Format: Full years (e.g., 2024-2025)
	 */
	private function register_seizoen_taxonomy() {
		$labels = [
			'name'          => _x( 'Seizoenen', 'taxonomy general name', 'rondo' ),
			'singular_name' => _x( 'Seizoen', 'taxonomy singular name', 'rondo' ),
			'search_items'  => __( 'Search Seizoenen', 'rondo' ),
			'all_items'     => __( 'All Seizoenen', 'rondo' ),
			'edit_item'     => __( 'Edit Seizoen', 'rondo' ),
			'update_item'   => __( 'Update Seizoen', 'rondo' ),
			'add_new_item'  => __( 'Add New Seizoen', 'rondo' ),
			'new_item_name' => __( 'New Seizoen Name', 'rondo' ),
			'menu_name'     => __( 'Seizoenen', 'rondo' ),
		];

		$args = [
			'hierarchical'      => false,
			'labels'            => $labels,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'query_var'         => true,
			'rewrite'           => [ 'slug' => 'seizoen' ],
		];

		register_taxonomy( 'seizoen', [ 'discipline_case' ], $args );
	}

	/**
	 * Register Clothing Category taxonomy.
	 */
	private function register_clothing_category_taxonomy() {
		$labels = [
			'name'          => _x( 'Kledingcategorieen', 'taxonomy general name', 'rondo' ),
			'singular_name' => _x( 'Kledingcategorie', 'taxonomy singular name', 'rondo' ),
			'search_items'  => __( 'Search Clothing Categories', 'rondo' ),
			'all_items'     => __( 'All Clothing Categories', 'rondo' ),
			'edit_item'     => __( 'Edit Clothing Category', 'rondo' ),
			'update_item'   => __( 'Update Clothing Category', 'rondo' ),
			'add_new_item'  => __( 'Add New Clothing Category', 'rondo' ),
			'new_item_name' => __( 'New Clothing Category Name', 'rondo' ),
			'menu_name'     => __( 'Kledingcategorieen', 'rondo' ),
		];

		$args = [
			'hierarchical'      => false,
			'labels'            => $labels,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'query_var'         => true,
			'rewrite'           => [ 'slug' => 'clothing-category' ],
		];

		register_taxonomy( 'clothing_category', [ 'rondo_clothing_item' ], $args );
	}

	/**
	 * Set a season as the current season
	 * Clears any previous current season flag
	 *
	 * @param string $season_slug The season slug (e.g., '2024-2025')
	 * @return bool True on success, false on failure
	 */
	public function set_current_season( $season_slug ) {
		// Clear previous current season
		$previous_current = get_terms(
			[
				'taxonomy'   => 'seizoen',
				'hide_empty' => false,
				'meta_query' => [
					[
						'key'   => 'is_current_season',
						'value' => '1',
					],
				],
			]
		);

		if ( ! is_wp_error( $previous_current ) ) {
			foreach ( $previous_current as $term ) {
				delete_term_meta( $term->term_id, 'is_current_season' );
			}
		}

		// Set new current season
		$term = get_term_by( 'slug', $season_slug, 'seizoen' );
		if ( $term && ! is_wp_error( $term ) ) {
			update_term_meta( $term->term_id, 'is_current_season', '1' );
			return true;
		}

		return false;
	}

	/**
	 * Get the current season term
	 *
	 * @return WP_Term|null The current season term or null if not set
	 */
	public static function get_current_season() {
		$terms = get_terms(
			[
				'taxonomy'   => 'seizoen',
				'hide_empty' => false,
				'meta_query' => [
					[
						'key'   => 'is_current_season',
						'value' => '1',
					],
				],
			]
		);

		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			return $terms[0];
		}

		return null;
	}

	/**
	 * Validate that dossier_id is unique across discipline cases
	 *
	 * @param mixed  $valid      Whether the value is valid (true) or not (string error message)
	 * @param mixed  $value      The field value
	 * @param array  $field      The field array
	 * @param string $input_name The input name/key
	 * @return mixed True if valid, error message string if invalid
	 */
	public function validate_unique_dossier_id( $valid, $value, $field, $input_name, ?int $native_post_id = null ) {
		// Skip if already invalid or empty
		if ( ! $valid || empty( $value ) ) {
			return $valid;
		}

		// Get current post ID from various sources
		$post_id = $native_post_id ?? 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $post_id === 0 && isset( $_POST['post_ID'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$post_id = intval( $_POST['post_ID'] );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
		} elseif ( $post_id === 0 && isset( $_POST['post_id'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$post_id = intval( $_POST['post_id'] );
		}

		// Query for existing discipline cases with this dossier_id
		$existing = get_posts(
			[
				'post_type'      => 'discipline_case',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'post__not_in'   => $post_id ? [ $post_id ] : [],
				'meta_query'     => [
					[
						'key'   => 'dossier_id',
						'value' => $value,
					],
				],
			]
		);

		if ( ! empty( $existing ) ) {
			return __( 'Dit dossier-ID bestaat al. Elk dossier moet een uniek ID hebben.', 'rondo' );
		}

		return $valid;
	}
}
