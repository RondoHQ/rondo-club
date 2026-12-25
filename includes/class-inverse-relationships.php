<?php
/**
 * Inverse Relationship Synchronization
 *
 * Automatically creates/updates/deletes inverse relationships when relationships are modified.
 */

namespace Rondo\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class InverseRelationships {

	/**
	 * Relationship type term IDs in the relationship_type taxonomy.
	 * Must match the actual term IDs stored in the database.
	 */
	const TYPE_PARENT  = 2;
	const TYPE_CHILD   = 3;
	const TYPE_SIBLING = 4;

	/**
	 * Track which posts are currently being processed to prevent infinite loops
	 */
	private $processing = [];

	/**
	 * Store old relationship values before they're updated
	 */
	private $old_relationships = [];

	public function __construct() {
		add_filter( 'rondo_fields_validate_value', [ $this, 'validate_native_relationships' ], 4, 4 );
		add_action( 'rondo_fields_saved_post', [ $this, 'sync_native_relationships' ], 20, 2 );
	}

	public function validate_native_relationships( $value, int $post_id, array $field, $old_value ) {
		if ( $field['canonical_name'] !== 'relationships' ) {
			return $value;
		}
		$this->old_relationships[ $post_id ] = $old_value;
		return $this->validate_relationships( $value, $post_id, $field );
	}

	public function sync_native_relationships( int $post_id, array $changes ): void {
		foreach ( $changes as $change ) {
			if ( ( $change[0]['canonical_name'] ?? '' ) === 'relationships' ) {
				$this->sync_inverse_relationships( $post_id );
				return;
			}
		}
	}

	/**
	 * Validate relationships before saving
	 *
	 * Removes self-relationships and duplicate relationships (same person + same type).
	 *
	 * @param mixed $value The value to be saved
	 * @param int $post_id The post ID
	 * @param array $field The field array
	 * @return array Cleaned relationships array
	 */
	public function validate_relationships( $value, $post_id, $field ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		// Ensure we have a valid integer post ID
		if ( is_object( $post_id ) && isset( $post_id->ID ) ) {
			$post_id = $post_id->ID;
		}
		$post_id = (int) $post_id;

		$cleaned     = [];
		$seen_combos = []; // Track person+type combinations we've seen

		foreach ( $value as $rel ) {
			if ( ! is_array( $rel ) ) {
				continue;
			}

			// Extract related person ID
			$related_person_id = null;
			if ( isset( $rel['related_person'] ) ) {
				if ( is_numeric( $rel['related_person'] ) ) {
					$related_person_id = (int) $rel['related_person'];
				} elseif ( is_object( $rel['related_person'] ) && isset( $rel['related_person']->ID ) ) {
					$related_person_id = (int) $rel['related_person']->ID;
				}
			}

			// Skip if no related person
			if ( ! $related_person_id ) {
				continue;
			}

			// Skip self-relationships
			if ( $related_person_id === $post_id ) {
				continue;
			}

			// Extract relationship type ID
			$relationship_type_id = null;
			if ( isset( $rel['relationship_type'] ) ) {
				if ( is_numeric( $rel['relationship_type'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type'];
				} elseif ( is_object( $rel['relationship_type'] ) && isset( $rel['relationship_type']->term_id ) ) {
					$relationship_type_id = (int) $rel['relationship_type']->term_id;
				} elseif ( is_array( $rel['relationship_type'] ) && isset( $rel['relationship_type']['term_id'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type']['term_id'];
				}
			}

			// Create a unique key for this person+type combination
			$combo_key = $related_person_id . '_' . $relationship_type_id;

			// Skip duplicates (same person with same relationship type)
			if ( isset( $seen_combos[ $combo_key ] ) ) {
				continue;
			}

			// Mark this combination as seen and add to cleaned list
			$seen_combos[ $combo_key ] = true;
			$cleaned[]                 = $rel;
		}

		return $cleaned;
	}

	/**
	 * Capture old relationships value before it's updated
	 */
	public function capture_old_relationships( $value, $post_id, $field ) {
		// Store the old value before it's overwritten
		$old_value                           = \Rondo\Fields\Fields::get_for_post( $post_id, 'relationships' );
		$this->old_relationships[ $post_id ] = $old_value;

		// Return the new value unchanged
		return $value;
	}

	/**
	 * Sync inverse relationships when relationships field is saved
	 */
	public function sync_inverse_relationships( $post_id ) {
		// Handle WP_Post object from REST API hooks
		if ( is_object( $post_id ) && isset( $post_id->ID ) ) {
			$post_id = $post_id->ID;
		}

		// Ensure we have a valid integer post ID
		if ( ! is_numeric( $post_id ) ) {
			return;
		}

		$post_id = (int) $post_id;

		// Only process person post types
		if ( get_post_type( $post_id ) !== 'person' ) {
			return;
		}

		// Skip autosaves and revisions
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Prevent infinite loops
		if ( isset( $this->processing[ $post_id ] ) ) {
			return;
		}

		// Get current relationships (new value)
		$current_relationships = \Rondo\Fields\Fields::get_for_post( $post_id, 'relationships' );
		if ( ! is_array( $current_relationships ) ) {
			$current_relationships = [];
		}

		// Get previous relationships (old value we captured)
		$previous_relationships = $this->old_relationships[ $post_id ] ?? [];
		if ( ! is_array( $previous_relationships ) ) {
			$previous_relationships = [];
		}

		// Clean up stored old value
		unset( $this->old_relationships[ $post_id ] );

		// Normalize relationship arrays for comparison
		$current_normalized  = $this->normalize_relationships( $current_relationships );
		$previous_normalized = $this->normalize_relationships( $previous_relationships );

		// Find added/updated relationships
		foreach ( $current_normalized as $current_rel ) {
			$related_person_id    = $current_rel['related_person'];
			$relationship_type_id = $current_rel['relationship_type'];

			if ( ! $related_person_id || ! $relationship_type_id ) {
				continue;
			}

			// Find matching previous relationship
			$previous_rel = null;
			foreach ( $previous_normalized as $prev_rel ) {
				if ( (int) $prev_rel['related_person'] === (int) $related_person_id ) {
					$previous_rel = $prev_rel;
					break;
				}
			}

			// Check if this is new or updated
			if ( ! $previous_rel || (int) $previous_rel['relationship_type'] !== (int) $relationship_type_id ) {
				// New or updated relationship - sync inverse
				$this->sync_single_inverse_relationship(
					$post_id,
					$related_person_id,
					$relationship_type_id,
					$current_rel['relationship_label'] ?? ''
				);

				// If type changed, remove old inverse
				if ( $previous_rel && (int) $previous_rel['relationship_type'] !== (int) $relationship_type_id ) {
					$this->remove_inverse_relationship(
						$related_person_id,
						$post_id,
						$previous_rel['relationship_type']
					);
				}
			}
		}

		// Find deleted relationships
		foreach ( $previous_normalized as $previous_rel ) {
			$related_person_id    = $previous_rel['related_person'];
			$relationship_type_id = $previous_rel['relationship_type'];

			if ( ! $related_person_id || ! $relationship_type_id ) {
				continue;
			}

			// Check if this relationship still exists
			$still_exists = false;
			foreach ( $current_normalized as $current_rel ) {
				if ( (int) $current_rel['related_person'] === (int) $related_person_id ) {
					$still_exists = true;
					break;
				}
			}

			if ( ! $still_exists ) {
				// Relationship was deleted - remove inverse
				$this->remove_inverse_relationship(
					$related_person_id,
					$post_id,
					$relationship_type_id
				);

				// If this was a parent-child relationship, handle sibling cleanup
				// TYPE_PARENT = "Parent" means "the related person is my parent"
				// So post_id is the child, related_person_id is the parent
				if ( $relationship_type_id === self::TYPE_PARENT ) {
					$this->remove_siblings_on_parent_removal( $post_id, $related_person_id );
				}
				// TYPE_CHILD = "Child" means "the related person is my child"
				// So post_id is the parent, related_person_id is the child
				elseif ( $relationship_type_id === self::TYPE_CHILD ) {
					$this->remove_siblings_on_parent_removal( $related_person_id, $post_id );
				}
			}
		}
	}

	/**
	 * Normalize relationship array for comparison
	 * Handles different native field return formats
	 */
	private function normalize_relationships( $relationships ) {
		$normalized = [];

		if ( ! is_array( $relationships ) ) {
			return $normalized;
		}

		foreach ( $relationships as $rel ) {
			if ( ! is_array( $rel ) ) {
				continue;
			}

			// Extract related person ID
			$related_person_id = null;
			if ( isset( $rel['related_person'] ) ) {
				if ( is_numeric( $rel['related_person'] ) ) {
					$related_person_id = (int) $rel['related_person'];
				} elseif ( is_object( $rel['related_person'] ) && isset( $rel['related_person']->ID ) ) {
					$related_person_id = (int) $rel['related_person']->ID;
				}
			}

			// Extract relationship type ID
			$relationship_type_id = null;
			if ( isset( $rel['relationship_type'] ) ) {
				if ( is_numeric( $rel['relationship_type'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type'];
				} elseif ( is_object( $rel['relationship_type'] ) && isset( $rel['relationship_type']->term_id ) ) {
					$relationship_type_id = (int) $rel['relationship_type']->term_id;
				} elseif ( is_array( $rel['relationship_type'] ) && isset( $rel['relationship_type']['term_id'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type']['term_id'];
				}
			}

			if ( $related_person_id && $relationship_type_id ) {
				$normalized[] = [
					'related_person'     => $related_person_id,
					'relationship_type'  => $relationship_type_id,
					'relationship_label' => $rel['relationship_label'] ?? '',
				];
			}
		}

		return $normalized;
	}

	/**
	 * Sync a single inverse relationship
	 */
	private function sync_single_inverse_relationship( $from_person_id, $to_person_id, $relationship_type_id, $relationship_label = '' ) {
		// Prevent infinite loops
		if ( isset( $this->processing[ $to_person_id ] ) ) {
			return;
		}

		// Validate person exists
		if ( ! get_post( $to_person_id ) || get_post_type( $to_person_id ) !== 'person' ) {
			return;
		}

		// Get relationship type term
		$term = get_term( $relationship_type_id, 'relationship_type' );
		if ( ! $term || is_wp_error( $term ) ) {
			return;
		}

		// Get inverse relationship type from canonical field
		// Use false parameter to get raw value (ID) instead of formatted value
		$inverse_type_id = \Rondo\Fields\Fields::get_for_term( 'relationship_type', $relationship_type_id, 'inverse_relationship_type' );

		if ( ! $inverse_type_id ) {
			// No inverse mapping defined - try to set it up for symmetric relationships
			$term_slug       = $term->slug ?? '';
			$symmetric_types = [ 'sibling' ];

			if ( in_array( $term_slug, $symmetric_types, true ) ) {
				// For symmetric relationships, inverse is the same type
				$inverse_type_id = $relationship_type_id;
			} else {
				// No inverse mapping defined - skip
				return;
			}
		}

		// Normalize to integer (handle native field return formats: id, array, object)
		if ( is_array( $inverse_type_id ) ) {
			// Could be array with term_id or array of IDs
			if ( isset( $inverse_type_id['term_id'] ) ) {
				$inverse_type_id = (int) $inverse_type_id['term_id'];
			} elseif ( isset( $inverse_type_id[0] ) && is_numeric( $inverse_type_id[0] ) ) {
				$inverse_type_id = (int) $inverse_type_id[0];
			} else {
				return;
			}
		} elseif ( is_object( $inverse_type_id ) ) {
			if ( isset( $inverse_type_id->term_id ) ) {
				$inverse_type_id = (int) $inverse_type_id->term_id;
			} elseif ( isset( $inverse_type_id->ID ) ) {
				$inverse_type_id = (int) $inverse_type_id->ID;
			} else {
				return;
			}
		} elseif ( is_numeric( $inverse_type_id ) ) {
			$inverse_type_id = (int) $inverse_type_id;
		} else {
			// Invalid format - skip
			return;
		}

		// Validate inverse term exists
		$inverse_term = get_term( $inverse_type_id, 'relationship_type' );
		if ( ! $inverse_term || is_wp_error( $inverse_term ) ) {
			return;
		}

		// Get existing relationships for the related person
		$related_person_relationships = \Rondo\Fields\Fields::get_for_post( $to_person_id, 'relationships' );
		if ( ! is_array( $related_person_relationships ) ) {
			$related_person_relationships = [];
		}

		// Check if inverse relationship already exists
		$inverse_exists = false;
		$inverse_index  = null;

		foreach ( $related_person_relationships as $index => $rel ) {
			$rel_person_id = null;
			if ( isset( $rel['related_person'] ) ) {
				if ( is_numeric( $rel['related_person'] ) ) {
					$rel_person_id = (int) $rel['related_person'];
				} elseif ( is_object( $rel['related_person'] ) && isset( $rel['related_person']->ID ) ) {
					$rel_person_id = (int) $rel['related_person']->ID;
				}
			}

			if ( $rel_person_id === $from_person_id ) {
				$inverse_exists = true;
				$inverse_index  = $index;
				break;
			}
		}

		// Prepare inverse relationship data
		$inverse_rel = [
			'related_person'     => $from_person_id,
			'relationship_type'  => $inverse_type_id,
			'relationship_label' => $relationship_label, // Keep same label
		];

		// Mark as processing to prevent infinite loop
		$this->processing[ $to_person_id ] = true;

		if ( $inverse_exists ) {
			// Update existing inverse relationship
			$related_person_relationships[ $inverse_index ] = $inverse_rel;
		} else {
			// Add new inverse relationship
			$related_person_relationships[] = $inverse_rel;
		}

		// Save relationships (this will trigger the hook again, but we're protected by $processing)
		\Rondo\Fields\Fields::update_for_post( $to_person_id, 'relationships', $related_person_relationships );

		// Unmark as processing
		unset( $this->processing[ $to_person_id ] );

		// After creating a parent-child or child-parent inverse relationship, sync siblings
		// Check if this is a parent-child relationship
		if ( $relationship_type_id === self::TYPE_PARENT || $relationship_type_id === self::TYPE_CHILD ) {
			// TYPE_PARENT = "Parent" means "the related person is my parent"
			// So from_person_id is the child, to_person_id is the parent
			if ( $relationship_type_id === self::TYPE_PARENT ) {
				$this->sync_siblings_from_parent( $from_person_id, $to_person_id );
			}
			// TYPE_CHILD = "Child" means "the related person is my child"
			// So from_person_id is the parent, to_person_id is the child
			elseif ( $relationship_type_id === self::TYPE_CHILD ) {
				$this->sync_siblings_from_parent( $to_person_id, $from_person_id );
			}
		}
	}

	/**
	 * Remove an inverse relationship
	 */
	private function remove_inverse_relationship( $from_person_id, $to_person_id, $relationship_type_id ) {
		// Prevent infinite loops
		if ( isset( $this->processing[ $from_person_id ] ) ) {
			return;
		}

		// Validate person exists
		if ( ! get_post( $from_person_id ) || get_post_type( $from_person_id ) !== 'person' ) {
			return;
		}

		// Get relationship type term
		$term = get_term( $relationship_type_id, 'relationship_type' );
		if ( ! $term || is_wp_error( $term ) ) {
			return;
		}

		// Get inverse relationship type from canonical field
		// Use false parameter to get raw value (ID) instead of formatted value
		$inverse_type_id = \Rondo\Fields\Fields::get_for_term( 'relationship_type', $relationship_type_id, 'inverse_relationship_type' );

		if ( ! $inverse_type_id ) {
			// No inverse mapping defined - try to set it up for symmetric relationships
			$term_slug       = $term->slug ?? '';
			$symmetric_types = [ 'sibling' ];

			if ( in_array( $term_slug, $symmetric_types, true ) ) {
				// For symmetric relationships, inverse is the same type
				$inverse_type_id = $relationship_type_id;
			} else {
				// No inverse mapping defined - skip
				return;
			}
		}

		// Normalize to integer (handle native field return formats: id, array, object)
		if ( is_array( $inverse_type_id ) ) {
			// Could be array with term_id or array of IDs
			if ( isset( $inverse_type_id['term_id'] ) ) {
				$inverse_type_id = (int) $inverse_type_id['term_id'];
			} elseif ( isset( $inverse_type_id[0] ) && is_numeric( $inverse_type_id[0] ) ) {
				$inverse_type_id = (int) $inverse_type_id[0];
			} else {
				return;
			}
		} elseif ( is_object( $inverse_type_id ) ) {
			if ( isset( $inverse_type_id->term_id ) ) {
				$inverse_type_id = (int) $inverse_type_id->term_id;
			} elseif ( isset( $inverse_type_id->ID ) ) {
				$inverse_type_id = (int) $inverse_type_id->ID;
			} else {
				return;
			}
		} elseif ( is_numeric( $inverse_type_id ) ) {
			$inverse_type_id = (int) $inverse_type_id;
		} else {
			// Invalid format - skip
			return;
		}

		// Validate inverse term exists
		$inverse_term = get_term( $inverse_type_id, 'relationship_type' );
		if ( ! $inverse_term || is_wp_error( $inverse_term ) ) {
			return;
		}

		// Get existing relationships for the related person
		$related_person_relationships = \Rondo\Fields\Fields::get_for_post( $from_person_id, 'relationships' );
		if ( ! is_array( $related_person_relationships ) ) {
			return;
		}

		// Find and remove inverse relationship
		$found = false;
		foreach ( $related_person_relationships as $index => $rel ) {
			$rel_person_id = null;
			if ( isset( $rel['related_person'] ) ) {
				if ( is_numeric( $rel['related_person'] ) ) {
					$rel_person_id = (int) $rel['related_person'];
				} elseif ( is_object( $rel['related_person'] ) && isset( $rel['related_person']->ID ) ) {
					$rel_person_id = (int) $rel['related_person']->ID;
				}
			}

			$rel_type_id = null;
			if ( isset( $rel['relationship_type'] ) ) {
				if ( is_numeric( $rel['relationship_type'] ) ) {
					$rel_type_id = (int) $rel['relationship_type'];
				} elseif ( is_object( $rel['relationship_type'] ) && isset( $rel['relationship_type']->term_id ) ) {
					$rel_type_id = (int) $rel['relationship_type']->term_id;
				} elseif ( is_array( $rel['relationship_type'] ) && isset( $rel['relationship_type']['term_id'] ) ) {
					$rel_type_id = (int) $rel['relationship_type']['term_id'];
				}
			}

			if ( $rel_person_id === $to_person_id && $rel_type_id === $inverse_type_id ) {
				// Found the inverse relationship - remove it
				unset( $related_person_relationships[ $index ] );
				$found = true;
				break;
			}
		}

		if ( $found ) {
			// Re-index array
			$related_person_relationships = array_values( $related_person_relationships );

			// Mark as processing to prevent infinite loop
			$this->processing[ $from_person_id ] = true;

			// Save relationships (this will trigger the hook again, but we're protected by $processing)
			\Rondo\Fields\Fields::update_for_post( $from_person_id, 'relationships', $related_person_relationships );

			// Unmark as processing
			unset( $this->processing[ $from_person_id ] );
		}
	}

	/**
	 * Auto-link siblings when parent-child relationships are created
	 *
	 * When a child is linked to a parent, this method finds all other children
	 * of the same parent and creates sibling relationships between them.
	 *
	 * @param int $child_id The child person ID
	 * @param int $parent_id The parent person ID
	 */
	private function sync_siblings_from_parent( $child_id, $parent_id ) {
		// Get all children of this parent (excluding the current child)
		$other_children = $this->get_children_of_parent( $parent_id, $child_id );

		if ( empty( $other_children ) ) {
			return;
		}

		// Create sibling relationships between current child and all other children
		foreach ( $other_children as $other_child_id ) {
			$this->sync_sibling_relationship( $child_id, $other_child_id );
		}
	}

	/**
	 * Get all children of a parent
	 *
	 * @param int $parent_id The parent person ID
	 * @param int|null $exclude_child_id Optional child ID to exclude from results
	 * @return array Array of child person IDs
	 */
	private function get_children_of_parent( $parent_id, $exclude_child_id = null ) {
		$children = [];

		// Only people who may refer to this parent; their relationships are checked below.
		$args = [
			'post_type'      => 'person',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			// The ID keeps the order of siblings fixed when people share a creation time.
			'orderby'        => [
				'date' => 'DESC',
				'ID'   => 'DESC',
			],
			'meta_query'     => \Rondo\Fields\RepeaterKeys::reference_query( 'relationships', 'related_person', (int) $parent_id ),
		];

		$people = get_posts( $args );

		if ( empty( $people ) ) {
			return $children;
		}
		_prime_post_caches( $people, false );

		// Check each person's relationships for Child (type 9) pointing to this parent
		foreach ( $people as $person_id ) {
			// Skip the excluded child
			if ( $exclude_child_id && $person_id === $exclude_child_id ) {
				continue;
			}

			$relationships = \Rondo\Fields\Fields::get_for_post( $person_id, 'relationships' );
			if ( ! is_array( $relationships ) ) {
				continue;
			}

			foreach ( $relationships as $rel ) {
				// Normalize relationship data
				$related_person_id = null;
				if ( isset( $rel['related_person'] ) ) {
					if ( is_numeric( $rel['related_person'] ) ) {
						$related_person_id = (int) $rel['related_person'];
					} elseif ( is_object( $rel['related_person'] ) && isset( $rel['related_person']->ID ) ) {
						$related_person_id = (int) $rel['related_person']->ID;
					}
				}

				$relationship_type_id = null;
				if ( isset( $rel['relationship_type'] ) ) {
					if ( is_numeric( $rel['relationship_type'] ) ) {
						$relationship_type_id = (int) $rel['relationship_type'];
					} elseif ( is_object( $rel['relationship_type'] ) && isset( $rel['relationship_type']->term_id ) ) {
						$relationship_type_id = (int) $rel['relationship_type']->term_id;
					} elseif ( is_array( $rel['relationship_type'] ) && isset( $rel['relationship_type']['term_id'] ) ) {
						$relationship_type_id = (int) $rel['relationship_type']['term_id'];
					}
				}

				// Check if this is a Parent relationship pointing to our parent
				// TYPE_PARENT means "the related person is my parent"
				if ( $relationship_type_id === self::TYPE_PARENT && $related_person_id === $parent_id ) {
					$children[] = $person_id;
					break; // Found relationship to parent, no need to check other relationships
				}
			}
		}

		return $children;
	}

	/**
	 * Create symmetric sibling relationships between two people
	 *
	 * @param int $person_a First person ID
	 * @param int $person_b Second person ID
	 */
	private function sync_sibling_relationship( $person_a, $person_b ) {
		// Get the sibling relationship type ID
		$sibling_term = get_term_by( 'slug', 'sibling', 'relationship_type' );
		if ( ! $sibling_term || is_wp_error( $sibling_term ) ) {
			return;
		}
		$sibling_type_id = $sibling_term->term_id;

		// Create A -> B sibling relationship
		$this->add_sibling_if_not_exists( $person_a, $person_b, $sibling_type_id );

		// Create B -> A sibling relationship
		$this->add_sibling_if_not_exists( $person_b, $person_a, $sibling_type_id );
	}

	/**
	 * Add a sibling relationship if it doesn't already exist
	 *
	 * @param int $from_person_id Person who will have the relationship added
	 * @param int $to_person_id The sibling they're related to
	 * @param int $sibling_type_id The sibling relationship type ID
	 */
	private function add_sibling_if_not_exists( $from_person_id, $to_person_id, $sibling_type_id ) {
		// Prevent infinite loops
		if ( isset( $this->processing[ $from_person_id ] ) ) {
			return;
		}

		$relationships = \Rondo\Fields\Fields::get_for_post( $from_person_id, 'relationships' );
		if ( ! is_array( $relationships ) ) {
			$relationships = [];
		}

		// Check if sibling relationship already exists
		$sibling_exists = false;
		foreach ( $relationships as $rel ) {
			$related_person_id = null;
			if ( isset( $rel['related_person'] ) ) {
				if ( is_numeric( $rel['related_person'] ) ) {
					$related_person_id = (int) $rel['related_person'];
				} elseif ( is_object( $rel['related_person'] ) && isset( $rel['related_person']->ID ) ) {
					$related_person_id = (int) $rel['related_person']->ID;
				}
			}

			$relationship_type_id = null;
			if ( isset( $rel['relationship_type'] ) ) {
				if ( is_numeric( $rel['relationship_type'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type'];
				} elseif ( is_object( $rel['relationship_type'] ) && isset( $rel['relationship_type']->term_id ) ) {
					$relationship_type_id = (int) $rel['relationship_type']->term_id;
				} elseif ( is_array( $rel['relationship_type'] ) && isset( $rel['relationship_type']['term_id'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type']['term_id'];
				}
			}

			if ( $related_person_id === $to_person_id && $relationship_type_id === $sibling_type_id ) {
				$sibling_exists = true;
				break;
			}
		}

		if ( ! $sibling_exists ) {
			// Add the sibling relationship
			$relationships[] = [
				'related_person'     => $to_person_id,
				'relationship_type'  => $sibling_type_id,
				'relationship_label' => '',
			];

			// Mark as processing to prevent infinite loop
			$this->processing[ $from_person_id ] = true;

			// Save relationships
			\Rondo\Fields\Fields::update_for_post( $from_person_id, 'relationships', $relationships );

			// Unmark as processing
			unset( $this->processing[ $from_person_id ] );
		}
	}

	/**
	 * Remove sibling relationships when parent-child relationships are removed
	 *
	 * This is called from remove_inverse_relationship after a parent-child link is removed.
	 * For v1 implementation: only remove sibling links if the child has NO remaining parent relationships.
	 *
	 * @param int $child_id The child person ID
	 * @param int $parent_id The parent person ID that was just removed
	 */
	private function remove_siblings_on_parent_removal( $child_id, $parent_id ) {
		// Check if child still has any parent relationships
		$relationships = \Rondo\Fields\Fields::get_for_post( $child_id, 'relationships' );
		if ( ! is_array( $relationships ) ) {
			$relationships = [];
		}

		$has_parent = false;
		foreach ( $relationships as $rel ) {
			$relationship_type_id = null;
			if ( isset( $rel['relationship_type'] ) ) {
				if ( is_numeric( $rel['relationship_type'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type'];
				} elseif ( is_object( $rel['relationship_type'] ) && isset( $rel['relationship_type']->term_id ) ) {
					$relationship_type_id = (int) $rel['relationship_type']->term_id;
				} elseif ( is_array( $rel['relationship_type'] ) && isset( $rel['relationship_type']['term_id'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type']['term_id'];
				}
			}

			// Check if this is a Parent relationship
			// TYPE_PARENT means "the related person is my parent"
			if ( $relationship_type_id === self::TYPE_PARENT ) {
				$has_parent = true;
				break;
			}
		}

		// If child still has parents, don't remove sibling relationships
		if ( $has_parent ) {
			return;
		}

		// Child has no more parents - remove all sibling relationships
		// Get the sibling relationship type ID
		$sibling_term = get_term_by( 'slug', 'sibling', 'relationship_type' );
		if ( ! $sibling_term || is_wp_error( $sibling_term ) ) {
			return;
		}
		$sibling_type_id = $sibling_term->term_id;

		// Remove all sibling relationships from this child
		$updated_relationships = [];
		$siblings_to_clean     = [];

		foreach ( $relationships as $rel ) {
			$relationship_type_id = null;
			if ( isset( $rel['relationship_type'] ) ) {
				if ( is_numeric( $rel['relationship_type'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type'];
				} elseif ( is_object( $rel['relationship_type'] ) && isset( $rel['relationship_type']->term_id ) ) {
					$relationship_type_id = (int) $rel['relationship_type']->term_id;
				} elseif ( is_array( $rel['relationship_type'] ) && isset( $rel['relationship_type']['term_id'] ) ) {
					$relationship_type_id = (int) $rel['relationship_type']['term_id'];
				}
			}

			if ( $relationship_type_id === $sibling_type_id ) {
				// This is a sibling relationship - don't keep it
				// But track the sibling so we can remove the inverse
				$related_person_id = null;
				if ( isset( $rel['related_person'] ) ) {
					if ( is_numeric( $rel['related_person'] ) ) {
						$related_person_id = (int) $rel['related_person'];
					} elseif ( is_object( $rel['related_person'] ) && isset( $rel['related_person']->ID ) ) {
						$related_person_id = (int) $rel['related_person']->ID;
					}
				}
				if ( $related_person_id ) {
					$siblings_to_clean[] = $related_person_id;
				}
			} else {
				// Keep non-sibling relationships
				$updated_relationships[] = $rel;
			}
		}

		// Update child's relationships (removing siblings)
		if ( count( $updated_relationships ) !== count( $relationships ) ) {
			$this->processing[ $child_id ] = true;
			\Rondo\Fields\Fields::update_for_post( $child_id, 'relationships', $updated_relationships );
			unset( $this->processing[ $child_id ] );
		}

		// Remove inverse sibling relationships from all siblings
		foreach ( $siblings_to_clean as $sibling_id ) {
			$sibling_relationships = \Rondo\Fields\Fields::get_for_post( $sibling_id, 'relationships' );
			if ( ! is_array( $sibling_relationships ) ) {
				continue;
			}

			$sibling_updated = [];
			$needs_update    = false;

			foreach ( $sibling_relationships as $rel ) {
				$related_person_id = null;
				if ( isset( $rel['related_person'] ) ) {
					if ( is_numeric( $rel['related_person'] ) ) {
						$related_person_id = (int) $rel['related_person'];
					} elseif ( is_object( $rel['related_person'] ) && isset( $rel['related_person']->ID ) ) {
						$related_person_id = (int) $rel['related_person']->ID;
					}
				}

				$relationship_type_id = null;
				if ( isset( $rel['relationship_type'] ) ) {
					if ( is_numeric( $rel['relationship_type'] ) ) {
						$relationship_type_id = (int) $rel['relationship_type'];
					} elseif ( is_object( $rel['relationship_type'] ) && isset( $rel['relationship_type']->term_id ) ) {
						$relationship_type_id = (int) $rel['relationship_type']->term_id;
					} elseif ( is_array( $rel['relationship_type'] ) && isset( $rel['relationship_type']['term_id'] ) ) {
						$relationship_type_id = (int) $rel['relationship_type']['term_id'];
					}
				}

				// If this is a sibling relationship pointing back to our child, skip it
				if ( $relationship_type_id === $sibling_type_id && $related_person_id === $child_id ) {
					$needs_update = true;
					continue;
				}

				$sibling_updated[] = $rel;
			}

			if ( $needs_update ) {
				$this->processing[ $sibling_id ] = true;
				\Rondo\Fields\Fields::update_for_post( $sibling_id, 'relationships', $sibling_updated );
				unset( $this->processing[ $sibling_id ] );
			}
		}
	}
}
