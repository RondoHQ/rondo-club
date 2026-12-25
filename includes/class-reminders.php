<?php
/**
 * Reminders System
 *
 * Handles date-based reminders and notifications
 */

namespace Rondo\Collaboration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Reminders {

	/**
	 * Available notification channels
	 */
	private $channels = [];

	public function __construct() {
		// Register per-user cron hook (new system)
		add_action( 'rondo_user_reminder', [ $this, 'process_user_reminders' ] );

		// Register legacy cron hook (deprecated, kept for backward compatibility)
		add_action( 'rondo_daily_reminder_check', [ $this, 'process_daily_reminders' ] );

		// Add custom cron schedule if needed
		add_filter( 'cron_schedules', [ $this, 'add_cron_schedules' ] );

		// Initialize notification channels
		$this->channels = [
			new \RONDO_Email_Channel(),
		];
	}

	/**
	 * Schedule reminder cron job for a specific user
	 *
	 * @param int $user_id User ID
	 * @return bool|WP_Error True on success, WP_Error on failure
	 */
	public function schedule_user_reminder( $user_id ) {
		// Get user's preferred notification time
		$preferred_time = get_user_meta( $user_id, 'rondo_notification_time', true );
		if ( empty( $preferred_time ) ) {
			$preferred_time = '09:00';
		}

		// Parse time
		list($hour, $minute) = explode( ':', $preferred_time );
		$hour                = (int) $hour;
		$minute              = (int) $minute;

		// Calculate next occurrence in WordPress timezone
		$now      = new \DateTime( 'now', wp_timezone() );
		$next_run = clone $now;
		$next_run->setTime( $hour, $minute, 0 );

		// If time has passed today, schedule for tomorrow
		if ( $next_run <= $now ) {
			$next_run->modify( '+1 day' );
		}

		// Unschedule existing cron for this user (if any)
		$this->unschedule_user_reminder( $user_id );

		// Schedule the cron job (recurring daily)
		$scheduled = wp_schedule_event(
			$next_run->getTimestamp(),
			'daily',
			'rondo_user_reminder',
			[ $user_id ]
		);

		if ( $scheduled === false ) {
			return new \WP_Error(
				'cron_schedule_failed',
				// translators: %d is the WordPress user ID.
			sprintf( __( 'Failed to schedule reminder cron for user %d.', 'rondo' ), $user_id )
			);
		}

		return true;
	}

	/**
	 * Unschedule reminder cron job for a specific user
	 *
	 * @param int $user_id User ID
	 * @return bool True on success
	 */
	public function unschedule_user_reminder( $user_id ) {
		$timestamp = wp_next_scheduled( 'rondo_user_reminder', [ $user_id ] );

		if ( $timestamp !== false ) {
			wp_unschedule_event( $timestamp, 'rondo_user_reminder', [ $user_id ] );
		}

		return true;
	}

	/**
	 * Schedule reminder cron jobs for all users who should receive reminders
	 *
	 * @return int Number of users scheduled
	 */
	public function schedule_all_user_reminders() {
		$users_to_notify = $this->get_all_users_to_notify();
		$scheduled_count = 0;

		foreach ( $users_to_notify as $user_id ) {
			$result = $this->schedule_user_reminder( $user_id );
			if ( $result === true ) {
				++$scheduled_count;
			}
		}

		return $scheduled_count;
	}

	/**
	 * Process reminders for a specific user (called by per-user cron)
	 *
	 * @param int $user_id User ID
	 */
	public function process_user_reminders( $user_id ) {
		// Verify user exists
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		// Get weekly digest for this user
		$digest_data = $this->get_weekly_digest( $user_id );

		// Check if there are any dates or todos to notify about
		$has_dates = ! empty( $digest_data['today'] ) ||
					! empty( $digest_data['tomorrow'] ) ||
					! empty( $digest_data['rest_of_week'] );

		$has_todos = ! empty( $digest_data['todos']['today'] ) ||
					! empty( $digest_data['todos']['tomorrow'] ) ||
					! empty( $digest_data['todos']['rest_of_week'] );

		// Get queued mention notifications
		$mentions = \RONDO_Mention_Notifications::get_queued_mentions( $user_id );

		// Get recent workspace activity (notes on shared contacts in user's workspaces)
		$workspace_activity = $this->get_workspace_activity( $user_id );

		// Add collaborative data to digest
		$digest_data['mentions']           = $mentions;
		$digest_data['workspace_activity'] = $workspace_activity;

		// Check if there's any content at all
		$has_collab = ! empty( $mentions ) || ! empty( $workspace_activity );

		if ( ! $has_dates && ! $has_todos && ! $has_collab ) {
			return;
		}

		// Send via all enabled channels
		foreach ( $this->channels as $channel ) {
			if ( $channel->is_enabled_for_user( $user_id ) ) {
				$channel->send( $user_id, $digest_data );
			}
		}

		// Update expired work history (only once per day, not per user)
		// Use a transient to ensure this only runs once per day
		$transient_key = 'rondo_work_history_updated_' . gmdate( 'Y-m-d' );
		if ( get_transient( $transient_key ) === false ) {
			$this->update_expired_work_history();
			set_transient( $transient_key, true, DAY_IN_SECONDS );
		}
	}

	/**
	 * Get recent activity on contacts in user's workspaces (last 24 hours)
	 *
	 * @param int $user_id User ID
	 * @return array Recent notes on workspace contacts by other users
	 */
	private function get_workspace_activity( $user_id ) {
		// Get user's workspace memberships
		$memberships = get_user_meta( $user_id, '_workspace_memberships', true );
		if ( ! is_array( $memberships ) || empty( $memberships ) ) {
			return [];
		}

		$workspace_ids = array_keys( $memberships );

		// Get workspace terms
		$term_slugs = array_map(
			function ( $id ) {
				return 'workspace-' . $id;
			},
			$workspace_ids
		);
		$terms      = get_terms(
			[
				'taxonomy'   => 'workspace_access',
				'slug'       => $term_slugs,
				'hide_empty' => false,
			]
		);
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return [];
		}
		$term_ids = wp_list_pluck( $terms, 'term_id' );

		// Get contacts in these workspaces
		$contacts = get_posts(
			[
				'post_type'      => [ 'person', 'team' ],
				'posts_per_page' => -1,
				'tax_query'      => [
					[
						'taxonomy' => 'workspace_access',
						'field'    => 'term_id',
						'terms'    => $term_ids,
					],
				],
				'fields'         => 'ids',
			]
		);
		if ( empty( $contacts ) ) {
			return [];
		}

		// Get shared notes from last 24 hours by OTHER users
		$since    = gmdate( 'Y-m-d H:i:s', strtotime( '-24 hours' ) );
		$comments = get_comments(
			[
				'post__in'       => $contacts,
				'type'           => 'rondo_note',
				'author__not_in' => [ $user_id ], // Not user's own notes
				'date_query'     => [
					'after' => $since,
				],
				'meta_query'     => [
					[
						'key'   => '_note_visibility',
						'value' => 'shared',
					],
				],
				'number'         => 10, // Limit to recent 10
			]
		);

		$activity = [];
		foreach ( $comments as $comment ) {
			$author = get_userdata( $comment->user_id );
			$post   = get_post( $comment->comment_post_ID );
			if ( ! $author || ! $post ) {
				continue;
			}

			$activity[] = [
				'author'     => $author->display_name,
				'post_title' => $post->post_title,
				'post_type'  => $post->post_type,
				'post_url'   => home_url( ( $post->post_type === 'person' ? '/people/' : '/teams/' ) . $post->ID ),
				'preview'    => wp_trim_words( wp_strip_all_tags( $comment->comment_content ), 20 ),
				'date'       => $comment->comment_date,
			];
		}

		return $activity;
	}

	/**
	 * Add custom cron schedules
	 */
	public function add_cron_schedules( $schedules ) {
		$schedules['rondo_twice_daily'] = [
			'interval' => 12 * HOUR_IN_SECONDS,
			'display'  => __( 'Twice Daily', 'rondo' ),
		];

		return $schedules;
	}

	/**
	 * Get upcoming reminders
	 */
	public function get_upcoming_reminders( $days_ahead = 30 ) {
		global $wpdb;

		$today    = new \DateTime( 'today', wp_timezone() );
		$end_date = ( clone $today )->modify( "+{$days_ahead} days" );

		$today_str    = $today->format( 'Y-m-d' );
		$end_date_str = $end_date->format( 'Y-m-d' );
		$current_year = (int) $today->format( 'Y' );

		// Cache the date selection only. Contact visibility and photos stay live.
		$key                   = 'window_' . get_current_user_id() . '_' . (int) $days_ahead;
		$salt                  = [ wp_cache_get_last_changed( 'posts' ), $today_str, $end_date_str ];
		$people_with_birthdays = wp_cache_get_salted( $key, 'rondo_birthdays', $salt );
		if ( ! is_array( $people_with_birthdays ) ) {
			$people_with_birthdays = $this->birthday_rows( $today_str, $end_date_str, $current_year );
			if ( ! $wpdb->last_error ) {
				wp_cache_set_salted( $key, $people_with_birthdays, 'rondo_birthdays', $salt, 5 * MINUTE_IN_SECONDS );
			}
		}

		// Batch-load thumbnails for matched people
		$person_ids = wp_list_pluck( $people_with_birthdays, 'ID' );
		if ( ! empty( $person_ids ) ) {
			_prime_post_caches( $person_ids, false );
			\Rondo\People\RosterPerson::prime_thumbnails( $person_ids );
		}

		$upcoming = [];
		foreach ( $people_with_birthdays as $person ) {
			$next_occ = new \DateTime( $person->next_occurrence, wp_timezone() );
			$name     = html_entity_decode( $person->post_title, ENT_QUOTES, 'UTF-8' );

			$upcoming[] = [
				'id'              => $person->ID,
				'title'           => $name,
				'date_value'      => $this->canonical_date_value( $person->birthdate ),
				'next_occurrence' => $person->next_occurrence,
				'days_until'      => (int) $today->diff( $next_occ )->days,
				'is_recurring'    => true,
				'year_unknown'    => false,
				'related_people'  => [
					[
						'id'        => $person->ID,
						'name'      => $name,
						'thumbnail' => get_the_post_thumbnail_url( $person->ID, 'thumbnail' ),
					],
				],
			];
		}

		return $upcoming;
	}

	private function birthday_rows( string $today_str, string $end_date_str, int $current_year ): array {
		global $wpdb;
		// Use SQL date math to filter birthdays within the window, avoiding full table scan.
		// Calculates next birthday occurrence (this year or next) and filters in the DB.
		//
		// Birthdates are stored in two shapes: the canonical compact 'Ymd' the field registry
		// writes, and legacy dashed 'Y-m-d' rows. Strip the separators before slicing off the
		// month/day so both shapes resolve to the same MMDD.
		//
		// A 29 February birthday has no 29 February to land on in a common year. It falls back to
		// 1 March, matching what calculate_next_occurrence() already does in PHP, where setDate()
		// overflows 29 February into 1 March. The fallback is deliberately scoped to '0229' only,
		// so a genuinely malformed MMDD stays NULL and drops out instead of becoming a 1 March
		// birthday.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, birthdate,
					CASE WHEN this_year >= %s THEN this_year ELSE next_year END AS next_occurrence
				FROM (
					SELECT ID, post_title, birthdate,
						COALESCE(
							STR_TO_DATE(CONCAT(%d, mmdd), '%%Y%%m%%d'),
							STR_TO_DATE(CONCAT(%d, mmdd_fallback), '%%Y%%m%%d')
						) AS this_year,
						COALESCE(
							STR_TO_DATE(CONCAT(%d, mmdd), '%%Y%%m%%d'),
							STR_TO_DATE(CONCAT(%d, mmdd_fallback), '%%Y%%m%%d')
						) AS next_year
					FROM (
						SELECT p.ID, p.post_title, pm.meta_value AS birthdate,
							RIGHT(REPLACE(pm.meta_value, '-', ''), 4) AS mmdd,
							CASE
								WHEN RIGHT(REPLACE(pm.meta_value, '-', ''), 4) = '0229' THEN '0301'
								ELSE RIGHT(REPLACE(pm.meta_value, '-', ''), 4)
							END AS mmdd_fallback
						FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
						LEFT JOIN {$wpdb->postmeta} fm ON p.ID = fm.post_id AND fm.meta_key = 'former_member'
						WHERE p.post_type = 'person'
						AND p.post_status = 'publish'
						AND pm.meta_key = 'birthdate'
						AND (
							pm.meta_value REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'
							OR pm.meta_value REGEXP '^[0-9]{8}$'
						)
						AND (fm.meta_value IS NULL OR fm.meta_value = '' OR fm.meta_value = '0')
					) AS parsed
				) AS birthdays
				HAVING next_occurrence BETWEEN %s AND %s
				ORDER BY next_occurrence ASC",
				$today_str,
				$current_year,
				$current_year,
				$current_year + 1,
				$current_year + 1,
				$today_str,
				$end_date_str
			)
		);
	}

	/**
	 * Consumers receive canonical Y-m-d dates; only storage keeps the compact
	 * Ymd shape. `new Date('20110802')` is an invalid date in the browser, so a
	 * compact value leaking into a reminder payload crashes the dashboard.
	 */
	private function canonical_date_value( string $date_value ): string {
		if ( preg_match( '/^\d{8}$/', $date_value ) ) {
			return substr( $date_value, 0, 4 ) . '-' . substr( $date_value, 4, 2 ) . '-' . substr( $date_value, 6, 2 );
		}
		return $date_value;
	}

	/**
	 * Calculate the next occurrence of a date
	 */
	public function calculate_next_occurrence( $date_string, $is_recurring ) {
		try {
			$date = \DateTime::createFromFormat( 'Y-m-d', $date_string, wp_timezone() );

			if ( ! $date ) {
				// Try alternative formats
				$date = \DateTime::createFromFormat( 'Ymd', $date_string, wp_timezone() );
			}

			if ( ! $date ) {
				return null;
			}

			$today = new \DateTime( 'today', wp_timezone() );

			if ( ! $is_recurring ) {
				// One-time date: only return if today or in the future
				return $date >= $today ? $date : null;
			}

			// Recurring: find next occurrence (same month/day, this year or next).
			// A 29 February date overflows into 1 March in a common year, which is the intended
			// fallback and matches the birthday query.
			$month = (int) $date->format( 'm' );
			$day   = (int) $date->format( 'd' );
			$year  = (int) $today->format( 'Y' );

			$this_year = ( clone $date )->setDate( $year, $month, $day );

			if ( $this_year >= $today ) {
				return $this_year;
			}

			// Already passed this year. Recompute next year's occurrence from the original month
			// and day rather than adding a year to $this_year: for 29 February the latter would
			// add a year to the overflowed 1 March and miss the leap day when next year has one.
			return ( clone $date )->setDate( $year + 1, $month, $day );

		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Process daily reminders (cron job)
	 *
	 * @deprecated Use process_user_reminders() with per-user cron jobs instead.
	 *             This method is kept for backward compatibility and will reschedule
	 *             all user cron jobs when called.
	 */
	public function process_daily_reminders() {
		// Legacy method - reschedule all user cron jobs for per-user timing
		$this->schedule_all_user_reminders();

		// Also run work history update
		$this->update_expired_work_history();
	}

	/**
	 * Get weekly digest for a user (today, tomorrow, rest of week)
	 *
	 * @param int $user_id User ID
	 * @return array Digest data with today, tomorrow, rest_of_week, and todos keys
	 */
	public function get_weekly_digest( $user_id ) {
		$today       = new \DateTime( 'today', wp_timezone() );
		$tomorrow    = ( clone $today )->modify( '+1 day' );
		$end_of_week = ( clone $today )->modify( '+7 days' );

		// Use direct database query to bypass access control filters
		// This is needed for cron jobs that run without a logged-in user
		global $wpdb;

		// Query people with birthdate meta, excluding former members
		$people_with_birthdays = $wpdb->get_results(
			"SELECT p.ID, p.post_title, pm.meta_value as birthdate
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
			LEFT JOIN {$wpdb->postmeta} fm ON p.ID = fm.post_id AND fm.meta_key = 'former_member'
			WHERE p.post_type = 'person'
			AND p.post_status = 'publish'
			AND pm.meta_key = 'birthdate'
			AND pm.meta_value != ''
			AND (fm.meta_value IS NULL OR fm.meta_value = '' OR fm.meta_value = '0')"
		);

		// Get todos for the user
		$todos = $this->get_user_todos_for_digest( $user_id, $today, $end_of_week );

		$digest = [
			'today'        => [],
			'tomorrow'     => [],
			'rest_of_week' => [],
			'todos'        => $todos,
		];

		// Select on date first. Only the few people with a birthday this week are worth loading
		// and checking for access; doing that for the whole club costs a query per person.
		$birthdays = [];
		foreach ( $people_with_birthdays as $person ) {
			// Calculate next occurrence (always recurring for birthdays).
			// This also validates the stored value: it accepts both the canonical compact 'Ymd'
			// and legacy dashed 'Y-m-d' shapes, and returns null for anything unparseable.
			$next_occurrence = $this->calculate_next_occurrence( $person->birthdate, true );

			if ( $next_occurrence && $next_occurrence <= $end_of_week ) {
				$birthdays[] = [ $person, $next_occurrence ];
			}
		}

		if ( $birthdays ) {
			_prime_post_caches( array_column( array_column( $birthdays, 0 ), 'ID' ), false );
			$can_view  = \Rondo\Core\AccessControl::person_viewer( $user_id );
			$birthdays = array_filter( $birthdays, static fn( array $birthday ): bool => $can_view( (int) $birthday[0]->ID ) );
			\Rondo\People\RosterPerson::prime_thumbnails( array_column( array_column( $birthdays, 0 ), 'ID' ) );
		}

		foreach ( $birthdays as [ $person, $next_occurrence ] ) {
			$date_item = [
				'id'              => $person->ID,
				'title'           => html_entity_decode( $person->post_title, ENT_QUOTES, 'UTF-8' ) . ' - Verjaardag',
				'date_value'      => $this->canonical_date_value( $person->birthdate ),
				'next_occurrence' => $next_occurrence->format( 'Y-m-d' ),
				'days_until'      => (int) $today->diff( $next_occurrence )->days,
				'is_recurring'    => true,
				'year_unknown'    => false,
				'related_people'  => [
					[
						'id'        => $person->ID,
						'name'      => html_entity_decode( $person->post_title, ENT_QUOTES, 'UTF-8' ),
						'thumbnail' => get_the_post_thumbnail_url( $person->ID, 'thumbnail' ),
					],
				],
			];

			// Categorize by when it occurs
			$occurrence_date = $next_occurrence->format( 'Y-m-d' );
			$today_date      = $today->format( 'Y-m-d' );
			$tomorrow_date   = $tomorrow->format( 'Y-m-d' );

			if ( $occurrence_date === $today_date ) {
				$digest['today'][] = $date_item;
			} elseif ( $occurrence_date === $tomorrow_date ) {
				$digest['tomorrow'][] = $date_item;
			} else {
				$digest['rest_of_week'][] = $date_item;
			}
		}

		// Sort each section by next occurrence (only for date sections)
		foreach ( [ 'today', 'tomorrow', 'rest_of_week' ] as $key ) {
			if ( ! empty( $digest[ $key ] ) ) {
				usort(
					$digest[ $key ],
					function ( $a, $b ) {
						return strcmp( $a['next_occurrence'], $b['next_occurrence'] );
					}
				);
			}
		}

		return $digest;
	}

	/**
	 * Get user todos for digest (today, tomorrow, rest of week)
	 *
	 * @param int $user_id User ID
	 * @param DateTime $today Today's date
	 * @param DateTime $end_of_week End of week date
	 * @return array Todos grouped by today, tomorrow, rest_of_week
	 */
	private function get_user_todos_for_digest( $user_id, $today, $end_of_week ) {
		$access_control = new \Rondo\Core\AccessControl();
		$tomorrow       = ( clone $today )->modify( '+1 day' );

		$todos = [
			'today'        => [],
			'tomorrow'     => [],
			'rest_of_week' => [],
		];

		// Get person IDs that the user can access
		global $wpdb;

		$person_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} 
             WHERE post_type = 'person' 
             AND post_status = 'publish'
             AND post_author = %d",
				$user_id
			)
		);

		if ( empty( $person_ids ) ) {
			return $todos;
		}

		// Get incomplete todos with due dates in the week
		$todo_comments = get_comments(
			[
				'post__in'   => $person_ids,
				'type'       => 'rondo_todo',
				'status'     => 'approve',
				'meta_query' => [
					'relation' => 'AND',
					[
						'key'     => 'is_completed',
						'value'   => '0',
						'compare' => '=',
					],
					[
						'key'     => 'due_date',
						'value'   => '',
						'compare' => '!=',
					],
				],
			]
		);

		foreach ( $todo_comments as $comment ) {
			$due_date_str = get_comment_meta( $comment->comment_ID, 'due_date', true );

			if ( empty( $due_date_str ) ) {
				continue;
			}

			try {
				$due_date = \DateTime::createFromFormat( 'Y-m-d', $due_date_str, wp_timezone() );

				if ( ! $due_date ) {
					continue;
				}

				// Skip if due date is after end of week
				if ( $due_date > $end_of_week ) {
					continue;
				}

				// Get person info
				$person_post = get_post( $comment->comment_post_ID );
				if ( ! $person_post ) {
					continue;
				}

				$todo_item = [
					'id'               => $comment->comment_ID,
					'content'          => $comment->comment_content,
					'due_date'         => $due_date_str,
					'person_id'        => $comment->comment_post_ID,
					'person_name'      => html_entity_decode( get_the_title( $comment->comment_post_ID ), ENT_QUOTES, 'UTF-8' ),
					'person_thumbnail' => get_the_post_thumbnail_url( $comment->comment_post_ID, 'thumbnail' ),
					'is_overdue'       => $due_date < $today,
				];

				// Categorize by when it's due
				$due_date_formatted = $due_date->format( 'Y-m-d' );
				$today_formatted    = $today->format( 'Y-m-d' );
				$tomorrow_formatted = $tomorrow->format( 'Y-m-d' );

				if ( $due_date_formatted <= $today_formatted ) {
					// Include overdue todos in today
					$todos['today'][] = $todo_item;
				} elseif ( $due_date_formatted === $tomorrow_formatted ) {
					$todos['tomorrow'][] = $todo_item;
				} else {
					$todos['rest_of_week'][] = $todo_item;
				}
			} catch ( Exception $e ) {
				continue;
			}
		}

		// Sort each section by due date
		foreach ( $todos as $key => $items ) {
			usort(
				$todos[ $key ],
				function ( $a, $b ) {
					return strcmp( $a['due_date'], $b['due_date'] );
				}
			);
		}

		return $todos;
	}

	/**
	 * Get all users who should receive reminders
	 * (users who have created people with birthdate data)
	 *
	 * @return array User IDs
	 */
	public function get_all_users_to_notify() {
		// Use direct database query to bypass access control filters
		// Cron jobs need to see all birthdate reminders regardless of user
		global $wpdb;

		// Get all unique authors of person posts that have a birthdate set
		$user_ids = $wpdb->get_col(
			"SELECT DISTINCT p.post_author
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
			WHERE p.post_type = 'person'
			AND p.post_status = 'publish'
			AND pm.meta_key = 'birthdate'
			AND pm.meta_value != ''"
		);

		return array_map( 'intval', $user_ids );
	}

	/**
	 * Update work history entries where is_current is true but end_date has passed
	 */
	private function update_expired_work_history() {
		global $wpdb;

		// Load only people who can need an update: someone with a position that is flagged current
		// and has an end date. Whether that date has passed is decided below. Rows stored whole
		// instead of numbered (see NativeFieldStorage::read()) cannot be searched, so keep those.
		$person_ids = $wpdb->get_col(
			"SELECT ended.post_id
			FROM {$wpdb->postmeta} ended
			INNER JOIN {$wpdb->postmeta} flagged ON flagged.post_id = ended.post_id
				AND flagged.meta_key = REPLACE( ended.meta_key, '_end_date', '_is_current' )
			WHERE ended.meta_key LIKE 'work\\_history\\_%\\_end\\_date'
			AND ended.meta_value NOT IN ( '', '0' )
			AND flagged.meta_value NOT IN ( '', '0' )
			UNION
			SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'work_history' AND meta_value LIKE 'a:%'"
		);
		if ( ! $person_ids ) {
			return;
		}

		$people = get_posts(
			[
				'post_type'      => 'person',
				'post__in'       => $person_ids,
				'posts_per_page' => -1,
				'post_status'    => 'publish',
			]
		);

		$today         = new \DateTime( 'today', wp_timezone() );
		$updated_count = 0;

		foreach ( $people as $person ) {
			$work_history = \Rondo\Fields\Fields::get_for_post( $person->ID, 'work_history' ) ?: [];

			if ( empty( $work_history ) ) {
				continue;
			}

			$needs_update = false;

			foreach ( $work_history as $index => $job ) {
				// Check if job is marked as current but has an end_date that has passed
				if ( ! empty( $job['is_current'] ) && ! empty( $job['end_date'] ) ) {
					$end_date = \DateTime::createFromFormat( 'Y-m-d', $job['end_date'], wp_timezone() );

					if ( $end_date && $end_date < $today ) {
						// End date has passed, mark as not current
						$work_history[ $index ]['is_current'] = false;
						$needs_update                         = true;
					}
				}
			}

			if ( $needs_update ) {
				\Rondo\Fields\Fields::update_for_post( $person->ID, 'work_history', $work_history );
				++$updated_count;
			}
		}

		// Log if any updates were made (optional, for debugging)
		if ( $updated_count > 0 ) {
			error_log( sprintf( 'PRM: Updated %d person(s) with expired work history entries', $updated_count ) );
		}
	}


	/**
	 * Get reminders for a specific user
	 */
	public function get_user_reminders( $user_id, $days_ahead = 30 ) {
		$all_reminders = $this->get_upcoming_reminders( $days_ahead );

		// Filter to only include reminders for people this user can access
		$access_control = new \Rondo\Core\AccessControl();
		$user_reminders = [];

		foreach ( $all_reminders as $reminder ) {
			foreach ( $reminder['related_people'] as $person ) {
				if ( $access_control->user_can_access_post( $person['id'], $user_id ) ) {
					$user_reminders[] = $reminder;
					break; // Only add once per reminder
				}
			}
		}

		return $user_reminders;
	}
}
