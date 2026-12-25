<?php
/**
 * Tournament editions, assignments and team registrations.
 *
 * @package Rondo\Tournaments
 */

namespace Rondo\Tournaments;

use Rondo\Fields\RepeaterKeys;
use DateTimeImmutable;
use Rondo\Core\VolunteerStatus;
use Rondo\Core\WorkHistory;
use Rondo\Fields\Fields;
use Rondo\Fields\NativeFieldStorage;
use Rondo\Notifications\EmailTemplate;
use Rondo\REST\Teams;
use Rondo\Users\UserProvisioning;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TournamentService {

	public const TOURNAMENT_POST_TYPE = 'rondo_tournament';
	public const ENTRY_POST_TYPE      = 'rondo_tourn_entry';

	private TournamentPaymentService $payments;
	private TournamentChangeNotificationService $change_notifications;

	public function __construct( ?TournamentPaymentService $payments = null, ?TournamentChangeNotificationService $change_notifications = null ) {
		$this->payments             = $payments ?? new TournamentPaymentService();
		$this->change_notifications = $change_notifications ?? new TournamentChangeNotificationService();
	}

	/** Return every tournament for a manager. */
	public function tournaments(): array {
		$ids = get_posts(
			[
				'post_type'        => self::TOURNAMENT_POST_TYPE,
				'post_status'      => [ 'draft', 'publish' ],
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => true,
			]
		);

		return array_map( fn( int $id ): array => $this->format_tournament( $id, true ), array_map( 'intval', $ids ) );
	}

	/** Read-only financial overview; deliberately excludes assignment/contact payloads and payment URLs. */
	public function payment_overview(): array {
		$entries    = get_posts(
			[
				'post_type'              => self::ENTRY_POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'orderby'                => [
					'date' => 'DESC',
					'ID'   => 'DESC',
				],
				'suppress_filters'       => true,
				'update_post_term_cache' => false,
				'meta_query'             => [
					[
						'key'   => 'registration_status',
						'value' => 'submitted',
					],
				],
			]
		);
		$rows       = [];
		$statistics = new \Rondo\Finance\InvoiceStatistics();
		foreach ( $entries as $entry ) {
			$fields        = Fields::all_for_post( $entry->ID );
			$tournament_id = (int) ( $fields['tournament_id'] ?? 0 );
			if ( get_post_type( $tournament_id ) !== self::TOURNAMENT_POST_TYPE || ! in_array( get_post_status( $tournament_id ), [ 'draft', 'publish' ], true ) ) {
				continue;
			}
			$payment    = $this->payments->payment_summary( $entry->ID, $fields );
			$invoice_id = (int) $payment['invoice_id'];
			$is_paid    = $payment['payment_state'] === 'paid';
			$paid_at    = $is_paid && $invoice_id ? $statistics->get_fully_paid_at( $invoice_id ) : null;
			$method     = $is_paid && $invoice_id ? (string) get_post_meta( $invoice_id, '_mollie_payment_method', true ) : '';
			if ( $is_paid && $invoice_id && get_post_meta( $invoice_id, '_manually_marked_paid_at', true ) ) {
				$method = 'manual';
			}
			$rows[] = [
				'id'                    => (int) $entry->ID,
				'parent_entry_id'       => (int) $entry->post_parent,
				'tournament_id'         => $tournament_id,
				'tournament_name'       => get_the_title( $tournament_id ),
				'team_name'             => (string) ( $fields['team_name_snapshot'] ?? '' ),
				'registration_status'   => 'submitted',
				'registered_team_count' => (int) ( $fields['registered_team_count'] ?? 0 ),
				'total_amount'          => (float) ( $fields['total_amount'] ?? 0 ),
				'payment_state'         => $payment['payment_state'],
				'paid_at'               => $paid_at ? $paid_at->format( DATE_ATOM ) : null,
				'payment_method'        => $method ?: null,
				'invoice_id'            => $invoice_id ?: null,
				'invoice_number'        => $invoice_id ? (string) Fields::get_for_post( $invoice_id, 'invoice_number' ) : '',
			];
		}
		return $rows;
	}

	/** Create a tournament or update its allowed operational fields. */
	public function save_tournament( array $payload, int $actor_user_id, int $tournament_id = 0 ) {
		$is_new             = $tournament_id <= 0;
		$current_tournament = [];
		$lifecycle_status   = 'draft';
		$current_version    = 1;
		if ( $tournament_id > 0 && get_post_type( $tournament_id ) !== self::TOURNAMENT_POST_TYPE ) {
			return new \WP_Error( 'rondo_tournament_not_found', __( 'Toernooi niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		if ( ! $is_new ) {
			$current_tournament = $this->format_tournament( $tournament_id, false );
			$lifecycle_status   = (string) $current_tournament['lifecycle_status'];
			$current_version    = max( 1, (int) $current_tournament['version'] );
			if ( $lifecycle_status === 'archived' ) {
				return new \WP_Error( 'rondo_tournament_archived', __( 'Een gearchiveerd toernooi is alleen-lezen.', 'rondo' ), [ 'status' => 409 ] );
			}
			if ( $lifecycle_status !== 'draft' ) {
				if ( array_key_exists( 'target_team_ids', $payload ) || array_key_exists( 'assignments', $payload ) ) {
					return new \WP_Error( 'rondo_tournament_assignments_locked', __( 'Teams en toewijzingen beheer je na publicatie via de afzonderlijke toewijzingsactie.', 'rondo' ), [ 'status' => 409 ] );
				}
				$expected_version = absint( $payload['version'] ?? 0 );
				if ( $expected_version !== $current_version ) {
					return new \WP_Error(
						'rondo_tournament_conflict',
						__( 'Een andere planner heeft dit toernooi intussen gewijzigd. Laad de actuele versie opnieuw.', 'rondo' ),
						[
							'status'  => 409,
							'current' => $this->format_tournament( $tournament_id, true ),
						]
					);
				}
			}
		}

		$name = sanitize_text_field( (string) ( $payload['name'] ?? '' ) );
		if ( $name === '' ) {
			return new \WP_Error( 'rondo_tournament_name_required', __( 'Geef het toernooi een naam.', 'rondo' ), [ 'status' => 400 ] );
		}

		$internal_deadline = $this->parse_datetime( $payload['internal_deadline'] ?? '', true );
		$external_deadline = $this->parse_datetime( $payload['external_deadline'] ?? '', true );
		if ( is_wp_error( $internal_deadline ) || is_wp_error( $external_deadline ) ) {
			return is_wp_error( $internal_deadline ) ? $internal_deadline : $external_deadline;
		}
		if ( $external_deadline <= $internal_deadline ) {
			return new \WP_Error( 'rondo_tournament_deadline_order', __( 'De externe deadline moet na de interne deadline liggen.', 'rondo' ), [ 'status' => 400 ] );
		}
		$payment_deadline = $this->parse_datetime( $payload['payment_deadline'] ?? $internal_deadline->format( DATE_RFC3339 ), true );
		if ( is_wp_error( $payment_deadline ) ) {
			return $payment_deadline;
		}
		if ( $payment_deadline > $external_deadline ) {
			return new \WP_Error( 'rondo_tournament_payment_deadline_order', __( 'De betaaldeadline mag niet na de deadline van de organisatie liggen.', 'rondo' ), [ 'status' => 400 ] );
		}
		$payment_reminder_days = $this->sanitize_payment_reminder_days( $payload['payment_reminder_days'] ?? [ 7, 2 ] );
		if ( is_wp_error( $payment_reminder_days ) ) {
			return $payment_reminder_days;
		}

		$pricing_rules = $this->sanitize_pricing_rules( $payload['pricing_rules'] ?? [] );
		if ( is_wp_error( $pricing_rules ) ) {
			return $pricing_rules;
		}
		$schedule = $this->sanitize_schedule( $payload['schedule'] ?? [] );
		if ( is_wp_error( $schedule ) ) {
			return $schedule;
		}

		$next    = [
			'name'                      => $name,
			'description'               => wp_kses_post( (string) ( $payload['description'] ?? '' ) ),
			'external_deadline'         => $external_deadline->format( 'Y-m-d H:i:s' ),
			'internal_deadline'         => $internal_deadline->format( 'Y-m-d H:i:s' ),
			'location'                  => sanitize_text_field( (string) ( $payload['location'] ?? '' ) ),
			'organizer'                 => sanitize_text_field( (string) ( $payload['organizer'] ?? '' ) ),
			'payment_deadline'          => $payment_deadline->format( 'Y-m-d H:i:s' ),
			'payment_reminder_days'     => $payment_reminder_days,
			'payment_reminder_day_rows' => array_map( static fn( int $days ): array => [ 'days_before' => $days ], $payment_reminder_days ),
			'pricing_rules'             => $pricing_rules,
			'schedule'                  => $schedule,
		];
		$changes = $is_new ? [] : $this->tournament_changes( $current_tournament, $next );
		if ( ! $is_new && empty( $changes ) ) {
			return $this->format_tournament( $tournament_id, true );
		}

		$pricing_changed = isset( $changes['pricing_rules'] );

		$save = function () use ( $actor_user_id, $current_version, $is_new, $lifecycle_status, $next, $pricing_changed, $tournament_id ) {
			if ( $lifecycle_status !== 'draft' ) {
				$locked_status  = (string) Fields::get_for_post( $tournament_id, 'lifecycle_status' );
				$locked_version = max( 1, (int) Fields::get_for_post( $tournament_id, 'version' ) );
				if ( $locked_status === 'archived' ) {
					return new \WP_Error( 'rondo_tournament_archived', __( 'Een gearchiveerd toernooi is alleen-lezen.', 'rondo' ), [ 'status' => 409 ] );
				}
				if ( $locked_version !== $current_version ) {
					return new \WP_Error(
						'rondo_tournament_conflict',
						__( 'Een andere planner heeft dit toernooi intussen gewijzigd. Laad de actuele versie opnieuw.', 'rondo' ),
						[
							'status'  => 409,
							'current' => $this->format_tournament( $tournament_id, true ),
						]
					);
				}
			}
			if ( $lifecycle_status !== 'draft' && $pricing_changed && $this->has_submitted_entries( $tournament_id ) ) {
				return new \WP_Error( 'rondo_tournament_pricing_locked', __( 'Tarieven en spelvormen kunnen niet meer worden gewijzigd omdat er al een definitieve inschrijving is.', 'rondo' ), [ 'status' => 409 ] );
			}
			$postarr = [
				'post_type'   => self::TOURNAMENT_POST_TYPE,
				'post_status' => $lifecycle_status === 'draft' ? 'draft' : 'publish',
				'post_title'  => $next['name'],
				'post_author' => $actor_user_id,
			];
			if ( $tournament_id > 0 ) {
				$postarr['ID'] = $tournament_id;
			}

			$saved_id = wp_insert_post( wp_slash( $postarr ), true );
			if ( is_wp_error( $saved_id ) ) {
				return $saved_id;
			}

			Fields::update_many_for_post(
				(int) $saved_id,
				[
					'created_by_user_id'    => $tournament_id > 0
						? (int) Fields::get_for_post( $tournament_id, 'created_by_user_id' )
						: $actor_user_id,
					'description'           => $next['description'],
					'external_deadline'     => $next['external_deadline'],
					'internal_deadline'     => $next['internal_deadline'],
					'lifecycle_status'      => $lifecycle_status,
					'location'              => $next['location'],
					'organizer'             => $next['organizer'],
					'payment_deadline'      => $next['payment_deadline'],
					'payment_reminder_days' => $next['payment_reminder_day_rows'],
					'pricing_rules'         => $next['pricing_rules'],
					'schedule'              => $next['schedule'],
					'version'               => $is_new ? 1 : $current_version + 1,
				]
			);
			return (int) $saved_id;
		};

		$saved_id = $lifecycle_status !== 'draft'
			? $this->with_tournament_lock( $tournament_id, $save )
			: $save();
		if ( is_wp_error( $saved_id ) ) {
			return $saved_id;
		}

		$activity_id = TournamentActivityLog::record(
			$saved_id,
			$is_new ? 'tournament_created' : ( $lifecycle_status === 'draft' ? 'tournament_updated' : 'tournament_published_updated' ),
			$actor_user_id,
			empty( $changes ) ? [] : [
				'changed_fields' => array_keys( $changes ),
				'changes'        => $changes,
			]
		);

		$result = $this->format_tournament( $saved_id, true );
		if ( $lifecycle_status !== 'draft' && $activity_id > 0 ) {
			$result['change'] = [
				'activity_id'    => $activity_id,
				'changed_fields' => array_keys( $changes ),
				'changes'        => $changes,
				'preview'        => $this->change_notifications->recipients( $saved_id ),
			];
		}
		return $result;
	}

	/** Format one tournament for the REST API. */
	public function format_tournament( int $tournament_id, bool $include_entries = false ): array {
		$post = get_post( $tournament_id );
		if ( ! $post || $post->post_type !== self::TOURNAMENT_POST_TYPE || $post->post_status === 'trash' ) {
			return [];
		}

		$fields = Fields::all_for_post( $tournament_id );
		$result = [
			'id'                         => $tournament_id,
			'name'                       => get_the_title( $tournament_id ),
			'organizer'                  => (string) ( $fields['organizer'] ?? '' ),
			'location'                   => (string) ( $fields['location'] ?? '' ),
			'description'                => (string) ( $fields['description'] ?? '' ),
			'internal_deadline'          => (string) ( $fields['internal_deadline'] ?? '' ),
			'external_deadline'          => (string) ( $fields['external_deadline'] ?? '' ),
			'external_status'            => (string) ( $fields['external_status'] ?? 'not_processed' ),
			'external_status_changed_at' => (string) ( $fields['external_status_changed_at'] ?? '' ),
			'payment_deadline'           => (string) ( $fields['payment_deadline'] ?? $fields['internal_deadline'] ?? '' ),
			'payment_reminder_days'      => $this->format_payment_reminder_days( $fields['payment_reminder_days'] ?? [] ),
			'pricing_rules'              => array_values( $fields['pricing_rules'] ?? [] ),
			'schedule'                   => array_values( $fields['schedule'] ?? [] ),
			'target_team_ids'            => array_values( array_map( 'intval', $fields['target_team_ids'] ?? [] ) ),
			'lifecycle_status'           => (string) ( $fields['lifecycle_status'] ?? 'draft' ),
			'published_at'               => (string) ( $fields['published_at'] ?? '' ),
			'published_by_user_id'       => (int) ( $fields['published_by_user_id'] ?? 0 ),
			'program_attachment_id'      => (int) ( $fields['program_attachment_id'] ?? 0 ) ?: null,
			'program_attachment_url'     => ! empty( $fields['program_attachment_id'] ) ? (string) wp_get_attachment_url( (int) $fields['program_attachment_id'] ) : '',
			'program_attachment_name'    => ! empty( $fields['program_attachment_id'] ) ? (string) get_the_title( (int) $fields['program_attachment_id'] ) : '',
			'program_url'                => (string) ( $fields['program_url'] ?? '' ),
			'program_message'            => (string) ( $fields['program_message'] ?? '' ),
			'program_sent_at'            => (string) ( $fields['program_sent_at'] ?? '' ),
			'version'                    => max( 1, (int) ( $fields['version'] ?? 1 ) ),
			'can_manage'                 => TournamentAccess::can_manage(),
		];

		if ( $include_entries ) {
			$entries                         = $this->entries_for_tournament( $tournament_id );
			$totals                          = $this->totals( $entries );
			$result['entry_count']           = $totals['overall']['selected_team_count'];
			$result['submitted_entry_count'] = $totals['overall']['submitted_entry_count'];
			$result['can_edit_pricing']      = $totals['overall']['submitted_entry_count'] === 0;
			$result['registered_team_count'] = $totals['overall']['registered_team_count'];
			$result['player_count']          = $totals['overall']['player_count'];
			$result['receivable_amount']     = $totals['overall']['receivable_amount'];
			$result['received_amount']       = $totals['overall']['received_amount'];
			$result['outstanding_amount']    = $totals['overall']['outstanding_amount'];
			$result['open_payment_count']    = $totals['overall']['open_payment_count'];
			$result['totals']                = $totals;
			$result['activity']              = TournamentActivityLog::recent( $tournament_id );
			$last_send                       = get_post_meta( $tournament_id, '_tournament_program_last_send', true );
			$result['program_last_send']     = is_array( $last_send ) ? [
				'sent_at'      => (string) ( $last_send['sent_at'] ?? '' ),
				'subject'      => (string) ( $last_send['subject'] ?? '' ),
				'sent_count'   => (int) ( $last_send['sent_count'] ?? 0 ),
				'failed_count' => (int) ( $last_send['failed_count'] ?? 0 ),
			] : null;
		}

		return $result;
	}

	/** Calculate authoritative totals for the whole tournament and per age group. */
	public function totals( array $entries ): array {
		$empty   = [
			'selected_team_count'   => 0,
			'submitted_entry_count' => 0,
			'registered_team_count' => 0,
			'player_count'          => 0,
			'receivable_amount'     => 0.0,
			'received_amount'       => 0.0,
			'outstanding_amount'    => 0.0,
			'open_payment_count'    => 0,
		];
		$overall = $empty;
		$by_age  = [];
		foreach ( $entries as $entry ) {
			$age_group = (string) ( $entry['age_group'] ?? '' ) ?: 'Onbekend';
			if ( ! isset( $by_age[ $age_group ] ) ) {
				$by_age[ $age_group ] = [
					'age_group'  => $age_group,
					'age_number' => (int) ( $entry['age_number'] ?? 0 ),
				] + $empty;
			}
			if ( empty( $entry['parent_entry_id'] ) ) {
				++$overall['selected_team_count'];
				++$by_age[ $age_group ]['selected_team_count'];
			}
			if ( ( $entry['registration_status'] ?? '' ) !== 'submitted' ) {
				continue;
			}
			if ( empty( $entry['parent_entry_id'] ) ) {
				++$overall['submitted_entry_count'];
				++$by_age[ $age_group ]['submitted_entry_count'];
			}
			foreach ( [ 'registered_team_count', 'player_count' ] as $field ) {
				$overall[ $field ]              += (int) ( $entry[ $field ] ?? 0 );
				$by_age[ $age_group ][ $field ] += (int) ( $entry[ $field ] ?? 0 );
			}
			$amount                                     = (float) ( $entry['total_amount'] ?? 0 );
			$overall['receivable_amount']              += $amount;
			$by_age[ $age_group ]['receivable_amount'] += $amount;
			if ( ( $entry['payment_state'] ?? '' ) === 'paid' ) {
				$overall['received_amount']              += $amount;
				$by_age[ $age_group ]['received_amount'] += $amount;
			} elseif ( $amount > 0 ) {
				$overall['outstanding_amount']              += $amount;
				$by_age[ $age_group ]['outstanding_amount'] += $amount;
				++$overall['open_payment_count'];
				++$by_age[ $age_group ]['open_payment_count'];
			}
		}
		usort(
			$by_age,
			static fn( array $left, array $right ): int => $right['age_number'] <=> $left['age_number']
		);
		return [
			'overall'      => $overall,
			'by_age_group' => array_values( $by_age ),
		];
	}

	/** Return the coordinator contact directory for signed-in members. */
	public function coordinators(): array {
		// This directory intentionally exposes only coordinator contact details,
		// including for members without access to the full person record.
		$person_ids = get_posts(
			[
				'post_type'        => 'person',
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'meta_query'       => [
					RepeaterKeys::clause(
						'work_history',
						'job_title',
						[
							'value'   => TournamentAccess::MANAGER_ROLE,
							'compare' => 'LIKE',
						]
						),
				],
				'no_found_rows'    => true,
				'suppress_filters' => true,
			]
		);
		$contacts   = [];
		foreach ( $person_ids as $person_id ) {
			$person_id = (int) $person_id;
			if ( Fields::get_for_post( $person_id, 'former_member' ) || ! TournamentAccess::is_coordinator( $person_id ) ) {
				continue;
			}
			$contacts[] = [
				'id'    => $person_id,
				'name'  => $this->person_name( $person_id, html_entity_decode( get_the_title( $person_id ), ENT_QUOTES, 'UTF-8' ) ),
				'email' => sanitize_email( (string) ( Fields::get_for_post( $person_id, 'email_1' ) ?: Fields::get_for_post( $person_id, 'email_2' ) ) ),
				'phone' => $this->person_mobile( $person_id ) ?: sanitize_text_field( (string) ( Fields::get_for_post( $person_id, 'telephone_1' ) ?: Fields::get_for_post( $person_id, 'telephone_2' ) ) ),
			];
		}
		usort( $contacts, static fn( array $left, array $right ): int => strnatcasecmp( $left['name'], $right['name'] ) );
		return $contacts;
	}

	/** Return team and kader options for the publication review. */
	public function assignment_options(): array {
		$teams      = [];
		$candidates = $this->kader_candidates_by_team();
		$counts     = Teams::get_all_member_counts( true );
		$team_ids   = get_posts(
			[
				'post_type'        => 'team',
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => true,
			]
		);

		_prime_post_caches( $team_ids, false, false );
		foreach ( $team_ids as $team_id ) {
			$team_id   = (int) $team_id;
			$age_group = $this->age_group_for_team( $team_id );
			if ( $age_group === '' ) {
				continue;
			}
			$teams[] = [
				'id'           => $team_id,
				'name'         => html_entity_decode( get_the_title( $team_id ), ENT_QUOTES, 'UTF-8' ),
				'age_group'    => $age_group,
				'age_number'   => $this->age_number( $age_group ),
				'player_count' => (int) ( $counts[ $team_id ]['players'] ?? 0 ),
				'assignees'    => array_values( $candidates[ $team_id ] ?? [] ),
			];
		}

		usort(
			$teams,
			static fn( array $left, array $right ): int => $left['age_number'] === $right['age_number']
				? strnatcasecmp( $left['name'], $right['name'] )
				: $right['age_number'] <=> $left['age_number']
		);

		return $teams;
	}

	/** Publish a tournament and create one shared entry per selected team. */
	public function publish( int $tournament_id, array $assignments, int $actor_user_id ) {
		return $this->with_tournament_lock( $tournament_id, fn() => $this->publish_locked( $tournament_id, $assignments, $actor_user_id ) );
	}

	private function publish_locked( int $tournament_id, array $assignments, int $actor_user_id ) {
		$tournament = $this->format_tournament( $tournament_id, false );
		if ( empty( $tournament ) ) {
			return new \WP_Error( 'rondo_tournament_not_found', __( 'Toernooi niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		if ( $tournament['lifecycle_status'] !== 'draft' ) {
			return new \WP_Error( 'rondo_tournament_already_published', __( 'Dit toernooi is al gepubliceerd.', 'rondo' ), [ 'status' => 409 ] );
		}
		if ( empty( $assignments ) ) {
			return new \WP_Error( 'rondo_tournament_assignments_required', __( 'Selecteer minimaal één team.', 'rondo' ), [ 'status' => 400 ] );
		}
		$payment_configuration = $this->payments->validate_configuration();
		if ( is_wp_error( $payment_configuration ) ) {
			return $payment_configuration;
		}

		$prepared = $this->prepare_assignments( $assignments );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$entry_results = [];
		foreach ( $prepared as $team_id => $item ) {
			$entry = $this->create_entry( $tournament_id, $item['team'], $item['person_ids'], $actor_user_id );
			if ( is_wp_error( $entry ) ) {
				return $entry;
			}
			$entry_results[] = $entry;
		}

		Fields::update_many_for_post(
			$tournament_id,
			[
				'lifecycle_status'     => 'open',
				'published_at'         => current_datetime()->format( 'Y-m-d H:i:s' ),
				'published_by_user_id' => $actor_user_id,
				'target_team_ids'      => array_map( 'intval', array_keys( $prepared ) ),
			]
		);
		wp_update_post(
			[
				'ID'          => $tournament_id,
				'post_status' => 'publish',
			]
			);
		TournamentActivityLog::record(
			$tournament_id,
			'tournament_published',
			$actor_user_id,
			[ 'entry_count' => count( $entry_results ) ]
		);

		$email_results = [];
		foreach ( $entry_results as $entry ) {
			$email_results[ $entry['id'] ] = $this->send_assignment_emails( $entry, $tournament );
		}

		return [
			'tournament' => $this->format_tournament( $tournament_id, true ),
			'entries'    => $entry_results,
			'emails'     => $email_results,
		];
	}

	/** Validate the complete selection before creating entries or sending mail. */
	private function prepare_assignments( array $assignments ) {
		if ( empty( $assignments ) ) {
			return new \WP_Error( 'rondo_tournament_assignments_required', __( 'Selecteer minimaal één team.', 'rondo' ), [ 'status' => 400 ] );
		}
		$available_by_team = [];
		foreach ( $this->assignment_options() as $team ) {
			$available_by_team[ (int) $team['id'] ] = $team;
		}

		$prepared = [];
		foreach ( $assignments as $assignment ) {
			$team_id = absint( $assignment['team_id'] ?? 0 );
			if ( ! is_array( $assignment ) ) {
				return new \WP_Error( 'rondo_tournament_assignees_invalid', __( 'Controleer de geselecteerde kaderleden.', 'rondo' ), [ 'status' => 400 ] );
			}
			$person_ids = $this->assignment_person_ids( $assignment, $available_by_team[ $team_id ]['assignees'] ?? [] );
			if ( ! isset( $available_by_team[ $team_id ] ) ) {
				return new \WP_Error( 'rondo_tournament_team_invalid', __( 'Een geselecteerd team bestaat niet meer.', 'rondo' ), [ 'status' => 400 ] );
			}
			$allowed_ids = array_map( static fn( array $candidate ): int => (int) $candidate['person_id'], $available_by_team[ $team_id ]['assignees'] );
			if ( empty( $person_ids ) || array_diff( $person_ids, $allowed_ids ) ) {
				/* translators: %s: team name. */
				$message = sprintf( __( 'Kies minimaal één actueel kaderlid voor %s.', 'rondo' ), $available_by_team[ $team_id ]['name'] );
				return new \WP_Error( 'rondo_tournament_assignees_invalid', $message, [ 'status' => 400 ] );
			}
			foreach ( $available_by_team[ $team_id ]['assignees'] as $candidate ) {
				if ( in_array( (int) $candidate['person_id'], $person_ids, true ) && ! is_email( $candidate['email'] ) ) {
					return new \WP_Error( 'rondo_tournament_email_missing', __( 'Vul eerst een e-mailadres in voor de geselecteerde kaderleden.', 'rondo' ), [ 'status' => 400 ] );
				}
			}
			$prepared[ $team_id ] = [
				'team'       => $available_by_team[ $team_id ],
				'person_ids' => $person_ids,
			];
		}

		return $prepared;
	}

	/** Keep older clients sending user_ids compatible with person-based invitations. */
	private function assignment_person_ids( array $selection, array $candidates ): array {
		if ( array_key_exists( 'person_ids', $selection ) ) {
			return is_array( $selection['person_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $selection['person_ids'] ) ) ) ) : [];
		}
		$users   = is_array( $selection['user_ids'] ?? null ) ? $selection['user_ids'] : [];
		$by_user = array_column( array_filter( $candidates, static fn( array $candidate ): bool => (int) $candidate['user_id'] > 0 ), 'person_id', 'user_id' );
		return array_values( array_unique( array_map( static fn( $id ): int => (int) ( $by_user[ absint( $id ) ] ?? 0 ), $users ) ) );
	}

	/** Add teams after publication; existing team registrations are never replaced. */
	public function invite_teams( int $tournament_id, array $assignments, int $actor_user_id ) {
		return $this->with_tournament_lock(
			$tournament_id,
			function () use ( $tournament_id, $assignments, $actor_user_id ) {
				$tournament = $this->format_tournament( $tournament_id, false );
				if ( empty( $tournament ) ) {
					return new \WP_Error( 'rondo_tournament_not_found', __( 'Toernooi niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
				}
				if ( ! $this->deadline_is_open( $tournament ) ) {
					return new \WP_Error( 'rondo_tournament_invitation_closed', __( 'Open het toernooi en verleng zo nodig de interne deadline voordat je extra teams uitnodigt.', 'rondo' ), [ 'status' => 409 ] );
				}
				$prepared = $this->prepare_assignments( $assignments );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				foreach ( $prepared as $team_id => $item ) {
					$existing_id = $this->find_entry( $tournament_id, $team_id );
					if ( $existing_id > 0 ) {
						$existing_entry = $this->format_entry( $existing_id );
						$current_ids    = $existing_entry['assigned_person_ids'];
						if ( array_diff( $item['person_ids'], $current_ids ) || array_diff( $current_ids, $item['person_ids'] ) ) {
							return new \WP_Error( 'rondo_tournament_team_already_invited', __( 'Dit team is al uitgenodigd. Gebruik Toewijzing wijzigen om kaderleden toe te voegen.', 'rondo' ), [ 'status' => 409 ] );
						}
					}
				}
				$entries    = [];
				$emails     = [];
				$target_ids = array_map( 'intval', $tournament['target_team_ids'] );
				foreach ( $prepared as $team_id => $item ) {
					$existing = $this->find_entry( $tournament_id, $team_id );
					$entry    = $this->create_entry( $tournament_id, $item['team'], $item['person_ids'], $actor_user_id );
					if ( is_wp_error( $entry ) ) {
						return $entry;
					}
					$entries[]    = $entry;
					$target_ids[] = $team_id;
					// Persist each addition so a partial failure remains safely retryable.
					Fields::update_for_post( $tournament_id, 'target_team_ids', array_values( array_unique( $target_ids ) ) );
					if ( ! $existing ) {
						Fields::update_for_post( $tournament_id, 'version', (int) Fields::get_for_post( $tournament_id, 'version' ) + 1 );
						TournamentActivityLog::record( $tournament_id, 'tournament_teams_invited', $actor_user_id, [ 'team_id' => $team_id ] );
					}
					// Successful receipts are skipped, including when a request is retried.
					$emails[ $entry['id'] ] = $this->send_assignment_emails( $entry, $tournament );
				}
				return [
					'tournament' => $this->format_tournament( $tournament_id, true ),
					'entries'    => $entries,
					'emails'     => $emails,
				];
			}
		);
	}

	/** Extend the internal response deadline for an open tournament. */
	public function extend_deadline( int $tournament_id, $value, int $actor_user_id = 0 ) {
		$tournament = $this->format_tournament( $tournament_id, false );
		if ( empty( $tournament ) ) {
			return new \WP_Error( 'rondo_tournament_not_found', __( 'Toernooi niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		if ( $tournament['lifecycle_status'] !== 'open' ) {
			return new \WP_Error( 'rondo_tournament_not_open', __( 'Alleen van een open toernooi kan de deadline worden verlengd.', 'rondo' ), [ 'status' => 409 ] );
		}

		$deadline = $this->parse_datetime( $value, true );
		if ( is_wp_error( $deadline ) ) {
			return $deadline;
		}
		$external = $this->parse_datetime( $tournament['external_deadline'] );
		if ( is_wp_error( $external ) || $deadline <= current_datetime() || $deadline >= $external ) {
			return new \WP_Error( 'rondo_tournament_deadline_invalid', __( 'Kies een toekomstige interne deadline vóór de deadline van de organisatie.', 'rondo' ), [ 'status' => 400 ] );
		}

		$before  = $tournament['internal_deadline'];
		$after   = $deadline->format( 'Y-m-d H:i:s' );
		$updated = $this->with_tournament_lock(
			$tournament_id,
			static function () use ( $after, $tournament_id ) {
				$current_version = max( 1, (int) Fields::get_for_post( $tournament_id, 'version' ) );
				Fields::update_many_for_post(
					$tournament_id,
					[
						'internal_deadline' => $after,
						'version'           => $current_version + 1,
					]
				);
				return true;
			}
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		TournamentActivityLog::record(
			$tournament_id,
			'deadline_changed',
			$actor_user_id,
			[
				'before' => $before,
				'after'  => $after,
			]
			);
		return $this->format_tournament( $tournament_id, true );
	}

	/** Update the one external-processing status for a published tournament. */
	public function update_external_status( int $tournament_id, string $status, int $actor_user_id ) {
		$tournament = $this->format_tournament( $tournament_id, false );
		if ( empty( $tournament ) ) {
			return new \WP_Error( 'rondo_tournament_not_found', __( 'Toernooi niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		if ( $tournament['lifecycle_status'] === 'draft' ) {
			return new \WP_Error( 'rondo_tournament_not_published', __( 'Publiceer het toernooi voordat je de externe voortgang bijwerkt.', 'rondo' ), [ 'status' => 409 ] );
		}
		if ( $tournament['lifecycle_status'] === 'archived' ) {
			return new \WP_Error( 'rondo_tournament_archived', __( 'Een gearchiveerd toernooi is alleen-lezen.', 'rondo' ), [ 'status' => 409 ] );
		}
		$status = sanitize_key( $status );
		if ( ! in_array( $status, [ 'not_processed', 'submitted', 'confirmed' ], true ) ) {
			return new \WP_Error( 'rondo_tournament_external_status_invalid', __( 'Kies een geldige externe voortgang.', 'rondo' ), [ 'status' => 400 ] );
		}
		$before = $tournament['external_status'];
		if ( $before !== $status ) {
			$changed_at = current_datetime()->format( 'Y-m-d H:i:s' );
			Fields::update_many_for_post(
				$tournament_id,
				[
					'external_status'            => $status,
					'external_status_changed_at' => $changed_at,
				]
			);
			TournamentActivityLog::record(
				$tournament_id,
				'external_status_changed',
				$actor_user_id,
				[
					'before' => $before,
					'after'  => $status,
				]
				);
		}
		return $this->format_tournament( $tournament_id, true );
	}

	/** Close, reopen or archive a published tournament. */
	public function update_lifecycle_status( int $tournament_id, string $status, int $actor_user_id ) {
		return $this->with_tournament_lock( $tournament_id, fn() => $this->update_lifecycle_status_locked( $tournament_id, $status, $actor_user_id ) );
	}

	private function update_lifecycle_status_locked( int $tournament_id, string $status, int $actor_user_id ) {
		$tournament = $this->format_tournament( $tournament_id, false );
		if ( empty( $tournament ) ) {
			return new \WP_Error( 'rondo_tournament_not_found', __( 'Toernooi niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		$status = sanitize_key( $status );
		if ( ! in_array( $status, [ 'open', 'closed', 'archived' ], true ) || $tournament['lifecycle_status'] === 'draft' ) {
			return new \WP_Error( 'rondo_tournament_status_invalid', __( 'Kies een geldige toernooistatus.', 'rondo' ), [ 'status' => 400 ] );
		}
		if ( $tournament['lifecycle_status'] === 'archived' && $status !== 'archived' ) {
			return new \WP_Error( 'rondo_tournament_archived', __( 'Een gearchiveerd toernooi is alleen-lezen.', 'rondo' ), [ 'status' => 409 ] );
		}
		if ( $tournament['lifecycle_status'] !== $status ) {
			Fields::update_for_post( $tournament_id, 'lifecycle_status', $status );
			TournamentActivityLog::record(
				$tournament_id,
				'lifecycle_status_changed',
				$actor_user_id,
				[
					'before' => $tournament['lifecycle_status'],
					'after'  => $status,
				]
				);
		}
		return $this->format_tournament( $tournament_id, true );
	}

	/** Move a tournament and all linked entries to the WordPress trash. */
	public function delete_tournament( int $tournament_id ) {
		return $this->with_tournament_lock( $tournament_id, fn() => $this->delete_tournament_locked( $tournament_id ) );
	}

	private function delete_tournament_locked( int $tournament_id ) {
		$post = get_post( $tournament_id );
		if ( ! $post || $post->post_type !== self::TOURNAMENT_POST_TYPE || $post->post_status === 'trash' ) {
			return new \WP_Error( 'rondo_tournament_not_found', __( 'Toernooi niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}

		$entry_ids = array_map(
			'intval',
			get_posts(
				[
					'post_type'        => self::ENTRY_POST_TYPE,
					'post_status'      => 'publish',
					'posts_per_page'   => -1,
					'fields'           => 'ids',
					'suppress_filters' => true,
					'meta_query'       => [
						[
							'key'   => 'tournament_id',
							'value' => $tournament_id,
						],
					],
				]
			)
		);

		$trashed_entry_ids = [];
		foreach ( $entry_ids as $entry_id ) {
			if ( ! wp_trash_post( $entry_id ) ) {
				foreach ( array_reverse( $trashed_entry_ids ) as $trashed_entry_id ) {
					wp_untrash_post( $trashed_entry_id );
				}
				return new \WP_Error( 'rondo_tournament_delete_failed', __( 'Het toernooi kon niet volledig worden verwijderd.', 'rondo' ), [ 'status' => 500 ] );
			}
			$trashed_entry_ids[] = $entry_id;
		}

		if ( ! wp_trash_post( $tournament_id ) ) {
			foreach ( array_reverse( $trashed_entry_ids ) as $trashed_entry_id ) {
				wp_untrash_post( $trashed_entry_id );
			}
			return new \WP_Error( 'rondo_tournament_delete_failed', __( 'Het toernooi kon niet worden verwijderd.', 'rondo' ), [ 'status' => 500 ] );
		}
		foreach ( $entry_ids as $entry_id ) {
			$this->payments->cancel_unpaid_payment( $entry_id );
		}

		return [
			'deleted'     => true,
			'id'          => $tournament_id,
			'entry_count' => count( $entry_ids ),
		];
	}

	/** Return all entries for one tournament. */
	public function entries_for_tournament( int $tournament_id ): array {
		$ids = get_posts(
			[
				'post_type'        => self::ENTRY_POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'meta_query'       => [
					[
						'key'   => 'tournament_id',
						'value' => $tournament_id,
					],
				],
			]
		);

		_prime_post_caches( $ids, false );
		$entries = array_map( fn( int $id ): array => $this->format_entry( $id ), array_map( 'intval', $ids ) );
		usort(
			$entries,
			static fn( array $left, array $right ): int => $left['age_number'] === $right['age_number']
				? ( strnatcasecmp( $left['team_name'], $right['team_name'] ) ?: $left['id'] <=> $right['id'] )
				: $right['age_number'] <=> $left['age_number']
		);
		return $entries;
	}

	/** Return entries assigned to one user. */
	public function entries_for_user( int $user_id ): array {
		$ids = get_posts(
			[
				'post_type'        => self::ENTRY_POST_TYPE,
				'post_status'      => 'publish',
				'post_parent'      => 0,
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => [
					'date' => 'DESC',
					'ID'   => 'ASC',
				],
				'suppress_filters' => true,
				'meta_query'       => TournamentAccess::assignment_query( $user_id ),
			]
		);

		$ids = array_filter( $ids, static fn( $id ): bool => TournamentAccess::is_assigned( (int) $id, $user_id ) );
		return array_map( fn( int $id ): array => $this->entry_with_additions( $id ), array_map( 'intval', $ids ) );
	}

	/** Format one shared team entry. */
	public function format_entry( int $entry_id ): array {
		$post = get_post( $entry_id );
		if ( ! $post || $post->post_type !== self::ENTRY_POST_TYPE || $post->post_status === 'trash' ) {
			return [];
		}

		$fields        = Fields::all_for_post( $entry_id );
		$tournament_id = (int) ( $fields['tournament_id'] ?? 0 );
		$tournament    = $this->format_tournament( $tournament_id, false );
		$age_group     = (string) ( $fields['age_group_snapshot'] ?? '' );
		$status        = (string) ( $fields['registration_status'] ?? 'open' );
		$payment       = $this->payments->payment_summary( $entry_id, $fields );
		$assignments   = TournamentAssignees::for_entry( $entry_id );
		foreach ( $assignments as &$assignee ) {
			$assignee['invitation_sent'] = TournamentAssignees::was_sent( $entry_id, $assignee, 'assignment' );
		}
		unset( $assignee );
		$contacts = $this->contact_candidates( $assignments );
		if ( $status === 'submitted' && in_array( $payment['payment_state'], [ 'error', 'expired' ], true ) ) {
			TournamentPaymentRetryScheduler::schedule( $entry_id );
		}

		return array_merge(
			[
				'id'                     => $entry_id,
				'parent_entry_id'        => (int) $post->post_parent,
				'can_add_teams'          => ! $post->post_parent && $status === 'submitted' && $this->deadline_is_open( $tournament ) && TournamentAccess::is_assigned( $entry_id ),
				'can_reopen'             => $status === 'submitted' && $payment['payment_state'] !== 'paid' && ! $this->addition_ids( $entry_id ),
				'tournament_id'          => $tournament_id,
				'tournament'             => $tournament,
				'team_id'                => (int) ( $fields['team_id'] ?? 0 ),
				'team_name'              => (string) ( $fields['team_name_snapshot'] ?? '' ),
				'age_group'              => $age_group,
				'age_number'             => $this->age_number( $age_group ),
				'assigned_user_ids'      => array_values( array_filter( array_map( static fn( array $row ): int => (int) ( $row['user_id'] ?? 0 ), $assignments ) ) ),
				'assigned_person_ids'    => array_values( array_map( static fn( array $row ): int => (int) ( $row['person_id'] ?? 0 ), $assignments ) ),
				'assignees'              => $assignments,
				'contact_candidates'     => $contacts,
				'contact_person_id'      => (int) ( $fields['contact_person_id'] ?? 0 ),
				'registration_status'    => $status,
				'draft_team_entries'     => array_values( $fields['draft_team_entries'] ?? [] ),
				'submitted_team_entries' => array_values( $fields['submitted_team_entries'] ?? [] ),
				'contact_name'           => (string) ( $fields['contact_name'] ?? '' ),
				'contact_email'          => (string) ( $fields['contact_email'] ?? '' ),
				'contact_mobile'         => (string) ( $fields['contact_mobile'] ?? '' ),
				'registered_team_count'  => (int) ( $fields['registered_team_count'] ?? 0 ),
				'player_count'           => (int) ( $fields['player_count'] ?? 0 ),
				'price_per_team'         => (float) ( $fields['price_per_team'] ?? 0 ),
				'total_amount'           => (float) ( $fields['total_amount'] ?? 0 ),
				'last_payment_email_at'  => (string) ( $fields['last_payment_email_at'] ?? '' ),
				'payment_reminder_log'   => array_values( $fields['payment_reminder_log'] ?? [] ),
				'planner_note'           => (string) ( $fields['planner_note'] ?? '' ),
				'submitted_at'           => (string) ( $fields['submitted_at'] ?? '' ),
				'submitted_by_user_id'   => (int) ( $fields['submitted_by_user_id'] ?? 0 ),
				'version'                => max( 1, (int) ( $fields['version'] ?? 1 ) ),
				'can_edit'               => $status === 'open' && $this->deadline_is_open( $tournament ),
			],
			$payment
		);
	}

	/** Save a shared draft with optimistic locking. */
	public function save_draft( int $entry_id, array $payload, int $actor_user_id ) {
		$entry = $this->format_entry( $entry_id );
		if ( empty( $entry ) ) {
			return new \WP_Error( 'rondo_tournament_entry_not_found', __( 'Inschrijfopdracht niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		if ( $entry['registration_status'] !== 'open' ) {
			return new \WP_Error( 'rondo_tournament_entry_submitted', __( 'Deze inschrijving is al definitief bevestigd.', 'rondo' ), [ 'status' => 409 ] );
		}
		if ( ! $this->deadline_is_open( $entry['tournament'] ) ) {
			return new \WP_Error( 'rondo_tournament_deadline_passed', __( 'De interne inschrijfdeadline is verstreken.', 'rondo' ), [ 'status' => 409 ] );
		}
		$expected_version = absint( $payload['version'] ?? 0 );
		if ( $expected_version !== (int) $entry['version'] ) {
			return new \WP_Error(
				'rondo_tournament_entry_conflict',
				__( 'Een ander kaderlid heeft deze inschrijving intussen gewijzigd. Laad de actuele versie opnieuw.', 'rondo' ),
				[
					'status'  => 409,
					'current' => $entry,
				]
				);
		}

		$teams = $this->sanitize_team_entries( $payload['team_entries'] ?? [], false );
		if ( is_wp_error( $teams ) ) {
			return $teams;
		}

		$contact_person_id = absint( $payload['contact_person_id'] ?? $entry['contact_person_id'] );
		$contact           = $contact_person_id > 0 ? $this->entry_contact_candidate( $entry, $contact_person_id ) : null;
		if ( is_wp_error( $contact ) ) {
			return $contact;
		}

		Fields::update_many_for_post(
			$entry_id,
			[
				'contact_email'      => $contact['email'] ?? '',
				'contact_mobile'     => $contact['mobile'] ?? '',
				'contact_name'       => $contact['name'] ?? '',
				'contact_person_id'  => $contact_person_id ?: null,
				'draft_team_entries' => $teams,
				'version'            => $entry['version'] + 1,
			]
		);
		update_post_meta( $entry_id, '_tournament_last_draft_user_id', $actor_user_id );
		update_post_meta( $entry_id, '_tournament_last_draft_at', current_datetime()->format( 'Y-m-d H:i:s' ) );
		TournamentActivityLog::record( $entry_id, 'draft_updated', $actor_user_id, [ 'version' => $entry['version'] + 1 ] );

		return $this->format_entry( $entry_id );
	}

	/** Validate and snapshot one registration, including its own price and contact. */
	private function submission_fields( array $entry, array $payload, int $actor_user_id ) {
		if ( ! $this->deadline_is_open( $entry['tournament'] ) ) {
			return new \WP_Error( 'rondo_tournament_deadline_passed', __( 'De interne inschrijfdeadline is verstreken.', 'rondo' ), [ 'status' => 409 ] );
		}
		if ( absint( $payload['version'] ?? 0 ) !== (int) $entry['version'] ) {
			return new \WP_Error(
				'rondo_tournament_entry_conflict',
				__( 'Een ander kaderlid heeft deze inschrijving intussen gewijzigd. Laad de actuele versie opnieuw.', 'rondo' ),
				[
					'status'  => 409,
					'current' => $entry,
				]
				);
		}
		$teams = $this->sanitize_team_entries( $payload['team_entries'] ?? $entry['draft_team_entries'], true );
		if ( is_wp_error( $teams ) ) {
			return $teams;
		}
		$contact = $this->entry_contact_candidate( $entry, absint( $payload['contact_person_id'] ?? $entry['contact_person_id'] ) );
		if ( is_wp_error( $contact ) ) {
			return $contact;
		}
		if ( ! $contact['complete'] ) {
			return new \WP_Error( 'rondo_tournament_contact_incomplete', __( 'De gekozen Rondo-persoon heeft nog geen geldig e-mailadres en mobiel nummer.', 'rondo' ), [ 'status' => 400 ] );
		}
		$pricing = $this->pricing_for_age( $entry['tournament']['pricing_rules'], (int) $entry['age_number'] );
		if ( $pricing === null ) {
			return new \WP_Error( 'rondo_tournament_price_missing', __( 'Voor deze leeftijdslaag is geen tarief ingesteld.', 'rondo' ), [ 'status' => 409 ] );
		}
		$price = (float) $pricing['amount'];
		return [
			'contact_email'          => $contact['email'],
			'contact_mobile'         => $contact['mobile'],
			'contact_name'           => $contact['name'],
			'contact_person_id'      => $contact['person_id'],
			'draft_team_entries'     => $teams,
			'player_count'           => array_sum( array_column( $teams, 'player_count' ) ),
			'payment_state'          => $price > 0 ? 'creating' : 'not_applicable',
			'price_per_team'         => $price,
			'registered_team_count'  => count( $teams ),
			'registration_status'    => 'submitted',
			'submitted_at'           => current_datetime()->format( 'Y-m-d H:i:s' ),
			'submitted_by_user_id'   => $actor_user_id,
			'submitted_team_entries' => $teams,
			'total_amount'           => $price * count( $teams ),
			'version'                => $entry['version'] + 1,
		];
	}

	/** Confirm a positive registration. */
	public function submit_entry( int $entry_id, array $payload, int $actor_user_id ) {
		$entry = $this->format_entry( $entry_id );
		if ( empty( $entry ) ) {
			return new \WP_Error( 'rondo_tournament_entry_not_found', __( 'Inschrijfopdracht niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		$result = $this->with_tournament_lock(
			(int) $entry['tournament_id'],
			function () use ( $entry_id, $payload, $actor_user_id ) {
				$entry = $this->format_entry( $entry_id );
				if ( empty( $entry ) ) {
					return new \WP_Error( 'rondo_tournament_entry_not_found', __( 'Inschrijfopdracht niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
				}
				if ( $entry['registration_status'] === 'submitted' ) {
					return true;
				}
				$fields = $this->submission_fields( $entry, $payload, $actor_user_id );
				if ( is_wp_error( $fields ) ) {
					return $fields;
				}
				$saved = Fields::update_many_for_post( $entry_id, $fields );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				TournamentActivityLog::record( $entry_id, 'entry_submitted', $actor_user_id, array_intersect_key( $fields, array_flip( [ 'registered_team_count', 'player_count', 'total_amount' ] ) ) );
				return true;
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$this->payments->ensure_payment( $entry_id, $actor_user_id );
		return $this->format_entry( $entry_id );
	}

	/** Append a separately payable registration; a request ID makes lost-response retries safe. */
	public function add_teams( int $entry_id, array $payload, int $actor_user_id ) {
		if ( ! TournamentAccess::is_assigned( $entry_id, $actor_user_id ) ) {
			return new \WP_Error( 'rondo_tournament_forbidden', __( 'Je bent niet toegewezen aan deze inschrijving.', 'rondo' ), [ 'status' => 403 ] );
		}
		$entry = $this->format_entry( $entry_id );
		if ( empty( $entry ) || $entry['parent_entry_id'] || $entry['registration_status'] !== 'submitted' ) {
			return new \WP_Error( 'rondo_tournament_addition_invalid', __( 'Extra teams kunnen alleen bij een bevestigde hoofdinschrijving worden aangemeld.', 'rondo' ), [ 'status' => 409 ] );
		}
		$request_id = $payload['request_id'] ?? '';
		if ( ! is_string( $request_id ) || ! wp_is_uuid( $request_id, 4 ) ) {
			return new \WP_Error( 'rondo_tournament_request_id_required', __( 'Een geldig aanvraagnummer is vereist.', 'rondo' ), [ 'status' => 400 ] );
		}
		// Include the actor and exact submitted data: a reused key must never create a different order.
		$fingerprint = hash( 'sha256', wp_json_encode( [ $actor_user_id, $payload['contact_person_id'] ?? null, $payload['team_entries'] ?? null ] ) );
		$result      = $this->with_tournament_lock(
			(int) $entry['tournament_id'],
			function () use ( $entry_id, $payload, $actor_user_id, $request_id, $fingerprint ) {
				$entry = $this->format_entry( $entry_id );
				if ( ! TournamentAccess::is_assigned( $entry_id, $actor_user_id ) || $entry['registration_status'] !== 'submitted' ) {
					return new \WP_Error( 'rondo_tournament_addition_invalid', __( 'Deze inschrijving kan niet worden aangevuld. Laad de pagina opnieuw.', 'rondo' ), [ 'status' => 409 ] );
				}
				foreach ( $this->addition_ids( $entry_id ) as $child_id ) {
					if ( get_post_meta( $child_id, '_tournament_addition_request', true ) === $request_id ) {
						return get_post_meta( $child_id, '_tournament_addition_fingerprint', true ) === $fingerprint
							? $child_id
							: new \WP_Error( 'rondo_tournament_request_conflict', __( 'Deze aanvraag is al gebruikt voor andere gegevens. Laad de pagina opnieuw.', 'rondo' ), [ 'status' => 409 ] );
					}
				}
				$payload['team_entries'] = $payload['team_entries'] ?? [];
				$fields                  = $this->submission_fields( $entry, $payload, $actor_user_id );
				if ( is_wp_error( $fields ) ) {
					return $fields;
				}
				$child_id = wp_insert_post(
					[
						'post_type'   => self::ENTRY_POST_TYPE,
						'post_status' => 'draft',
						'post_parent' => $entry_id,
						'post_title'  => wp_slash( get_the_title( $entry_id ) . ' · Aanvulling' ),
						'post_author' => $actor_user_id,
					],
					true
					);
				if ( is_wp_error( $child_id ) ) {
					return $child_id;
				}
				$fields['version']            = 1;
				$fields['tournament_id']      = $entry['tournament_id'];
				$fields['team_id']            = $entry['team_id'];
				$fields['team_name_snapshot'] = $entry['team_name'];
				$fields['age_group_snapshot'] = $entry['age_group'];
				$saved                        = Fields::update_many_for_post( $child_id, $fields );
				if ( is_wp_error( $saved ) ) {
					wp_trash_post( $child_id );
					return $saved;
				}
				update_post_meta( $child_id, '_tournament_addition_request', $request_id );
				update_post_meta( $child_id, '_tournament_addition_fingerprint', $fingerprint );
				$published = wp_update_post(
					[
						'ID'          => $child_id,
						'post_status' => 'publish',
					],
					true
					);
				if ( is_wp_error( $published ) ) {
					return $published;
				}
				Fields::update_for_post( $entry_id, 'version', $entry['version'] + 1 );
				TournamentActivityLog::record( $child_id, 'entry_submitted', $actor_user_id, [ 'parent_entry_id' => $entry_id ] );
				return (int) $child_id;
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$this->payments->ensure_payment( $result, $actor_user_id );
		return $this->entry_with_additions( $entry_id );
	}

	/** Native WordPress parent links keep supplements grouped without changing existing invoices. */
	private function addition_ids( int $entry_id ): array {
		return array_map(
			'intval',
			get_posts(
			[
				'post_type'        => self::ENTRY_POST_TYPE,
				'post_status'      => 'publish',
				'post_parent'      => $entry_id,
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			]
			)
			);
	}

	public function entry_with_additions( int $entry_id ): array {
		$entry = $this->format_entry( $entry_id );
		if ( $entry ) {
			$entry['additional_entries'] = array_map( fn( int $id ): array => $this->format_entry( $id ), $this->addition_ids( $entry_id ) );
		}
		return $entry;
	}

	/** Send a manager-triggered reminder for one unpaid submitted entry. */
	public function send_payment_reminder( int $entry_id ) {
		return TournamentPaymentEmail::send_manual_reminder( $entry_id );
	}

	/** Replace the assigned team staff for one published tournament entry. */
	public function update_entry_assignees( int $entry_id, array $user_ids, int $expected_version, int $actor_user_id ) {
		$entry      = $this->format_entry( $entry_id );
		$candidates = [];
		foreach ( $this->assignment_options() as $team ) {
			if ( $team['id'] === ( $entry['team_id'] ?? 0 ) ) {
				$candidates = $team['assignees'];
				break;
			}
		}
		$person_ids = $this->assignment_person_ids( [ 'user_ids' => $user_ids ], $candidates );
		if ( in_array( 0, $person_ids, true ) ) {
			return new \WP_Error( 'rondo_tournament_assignees_invalid', __( 'Kies alleen actuele kaderleden van dit team.', 'rondo' ), [ 'status' => 400 ] );
		}
		return $this->update_entry_people( $entry_id, $person_ids, $expected_version, $actor_user_id );
	}

	public function update_entry_people( int $entry_id, array $person_ids, int $expected_version, int $actor_user_id ) {
		$entry = $this->format_entry( $entry_id );
		if ( empty( $entry ) ) {
			return new \WP_Error( 'rondo_tournament_entry_not_found', __( 'Inschrijfopdracht niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		if ( $entry['parent_entry_id'] ) {
			return new \WP_Error( 'rondo_tournament_parent_assignments', __( 'Wijzig het kader bij de hoofdinschrijving.', 'rondo' ), [ 'status' => 409 ] );
		}
		if ( ! in_array( $entry['tournament']['lifecycle_status'] ?? '', [ 'open', 'closed' ], true ) ) {
			return new \WP_Error( 'rondo_tournament_assignment_readonly', __( 'De toewijzing van dit toernooi kan niet meer worden gewijzigd.', 'rondo' ), [ 'status' => 409 ] );
		}

		$person_ids = array_values( array_unique( array_filter( array_map( 'absint', $person_ids ) ) ) );
		if ( empty( $person_ids ) ) {
			return new \WP_Error( 'rondo_tournament_assignees_required', __( 'Kies minimaal één actueel kaderlid.', 'rondo' ), [ 'status' => 400 ] );
		}

		$result = $this->with_tournament_lock(
			(int) $entry['tournament_id'],
			function () use ( $actor_user_id, $entry_id, $expected_version, $person_ids ) {
				$locked_entry = $this->format_entry( $entry_id );
				if ( empty( $locked_entry ) ) {
					return new \WP_Error( 'rondo_tournament_entry_not_found', __( 'Inschrijfopdracht niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
				}
				if ( ! in_array( $locked_entry['tournament']['lifecycle_status'] ?? '', [ 'open', 'closed' ], true ) ) {
					return new \WP_Error( 'rondo_tournament_assignment_readonly', __( 'De toewijzing van dit toernooi kan niet meer worden gewijzigd.', 'rondo' ), [ 'status' => 409 ] );
				}
				if ( $expected_version !== (int) $locked_entry['version'] ) {
					return new \WP_Error(
						'rondo_tournament_assignment_conflict',
						__( 'Deze toewijzing of inschrijving is intussen gewijzigd. Laad de actuele versie opnieuw.', 'rondo' ),
						[
							'status'  => 409,
							'current' => $locked_entry,
						]
					);
				}

				$team_option = current(
					array_filter(
						$this->assignment_options(),
						static fn( array $team ): bool => (int) $team['id'] === (int) $locked_entry['team_id']
					)
				);
				$available   = is_array( $team_option ) ? array_values( $team_option['assignees'] ?? [] ) : [];
				$allowed_ids = array_map( static fn( array $candidate ): int => (int) $candidate['person_id'], $available );
				if ( array_diff( $person_ids, $allowed_ids ) ) {
					return new \WP_Error( 'rondo_tournament_assignees_invalid', __( 'Kies alleen actuele kaderleden van dit team.', 'rondo' ), [ 'status' => 400 ] );
				}

				$previous_ids = array_values( array_map( 'intval', $locked_entry['assigned_person_ids'] ) );
				$added_ids    = array_values( array_diff( $person_ids, $previous_ids ) );
				$removed_ids  = array_values( array_diff( $previous_ids, $person_ids ) );
				$selected     = array_values(
					array_filter(
						$available,
						static fn( array $candidate ): bool => in_array( (int) $candidate['person_id'], $person_ids, true )
					)
				);
				foreach ( $selected as $candidate ) {
					if ( in_array( (int) $candidate['person_id'], $added_ids, true ) && ! is_email( $candidate['email'] ) ) {
						return new \WP_Error( 'rondo_tournament_email_missing', __( 'Vul eerst een e-mailadres in voor de geselecteerde kaderleden.', 'rondo' ), [ 'status' => 400 ] );
					}
				}
				$snapshot_changed = $this->normalize_assignment_snapshots( $selected ) !== $this->normalize_assignment_snapshots( $locked_entry['assignees'] );
				if ( empty( $added_ids ) && empty( $removed_ids ) && ! $snapshot_changed && ! array_filter( $locked_entry['assignees'], static fn( array $row ): bool => empty( $row['invitation_sent'] ) ) ) {
					$locked_entry['assignment_update'] = [
						'added_count'          => 0,
						'removed_count'        => 0,
						'snapshot_refreshed'   => false,
						'email_sent_count'     => 0,
						'email_existing_count' => 0,
						'email_failed_count'   => 0,
					];
					return $locked_entry;
				}

				$updates = [
					'assignment_snapshot' => $selected,
					'version'             => (int) $locked_entry['version'] + 1,
				];
				if ( $locked_entry['registration_status'] === 'open' && (int) $locked_entry['contact_person_id'] > 0 ) {
					$selected_person_ids = array_map( static fn( array $candidate ): int => (int) ( $candidate['person_id'] ?? 0 ), $selected );
					if ( ! in_array( (int) $locked_entry['contact_person_id'], $selected_person_ids, true ) ) {
						$updates['contact_email']     = '';
						$updates['contact_mobile']    = '';
						$updates['contact_name']      = '';
						$updates['contact_person_id'] = null;
					}
				}

				$previous_snapshot = Fields::get_for_post( $entry_id, 'assignment_snapshot' ) ?: [];
				Fields::update_many_for_post( $entry_id, $updates );
				$this->index_assignments( $entry_id, $selected, $previous_snapshot );

				$updated                  = $this->format_entry( $entry_id );
				$email_entry              = $updated;
				$email_entry['assignees'] = array_values( array_filter( $updated['assignees'], static fn( array $row ): bool => in_array( (int) $row['person_id'], $added_ids, true ) || empty( $row['invitation_sent'] ) ) );
				$email_results            = $this->send_assignment_emails( $email_entry, $updated['tournament'] );
				$sent_count               = count( array_filter( $email_results, static fn( array $email ): bool => ! empty( $email['sent'] ) && empty( $email['existing'] ) ) );
				$existing_count           = count( array_filter( $email_results, static fn( array $email ): bool => ! empty( $email['existing'] ) ) );
				$failed_count             = count( array_filter( $email_results, static fn( array $email ): bool => empty( $email['sent'] ) ) );
				TournamentActivityLog::record(
					$entry_id,
					'entry_assignments_updated',
					$actor_user_id,
					[
						'added_person_ids'     => $added_ids,
						'removed_person_ids'   => $removed_ids,
						'snapshot_refreshed'   => $snapshot_changed,
						'email_sent_count'     => $sent_count,
						'email_existing_count' => $existing_count,
						'email_failed_count'   => $failed_count,
					]
				);
				$updated                      = $this->format_entry( $entry_id );
				$updated['assignment_update'] = [
					'added_count'          => count( $added_ids ),
					'removed_count'        => count( $removed_ids ),
					'snapshot_refreshed'   => $snapshot_changed,
					'email_sent_count'     => $sent_count,
					'email_existing_count' => $existing_count,
					'email_failed_count'   => $failed_count,
				];
				return $updated;
			}
		);

		return $result;
	}

	/** Save one planner-only operational note for a team entry. */
	public function update_planner_note( int $entry_id, string $note, int $actor_user_id ) {
		$entry = $this->format_entry( $entry_id );
		if ( empty( $entry ) ) {
			return new \WP_Error( 'rondo_tournament_entry_not_found', __( 'Inschrijfopdracht niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		if ( $entry['tournament']['lifecycle_status'] === 'archived' ) {
			return new \WP_Error( 'rondo_tournament_archived', __( 'Een gearchiveerd toernooi is alleen-lezen.', 'rondo' ), [ 'status' => 409 ] );
		}
		$before = $entry['planner_note'];
		$after  = sanitize_textarea_field( $note );
		if ( $before !== $after ) {
			Fields::update_for_post( $entry_id, 'planner_note', $after );
			TournamentActivityLog::record( $entry_id, 'planner_note_changed', $actor_user_id );
		}
		return $this->format_entry( $entry_id );
	}

	/** Reopen an unpaid submitted entry and retire its existing invoice. */
	public function reopen_entry( int $entry_id, int $actor_user_id ) {
		$entry = $this->format_entry( $entry_id );
		if ( empty( $entry ) ) {
			return new \WP_Error( 'rondo_tournament_entry_not_found', __( 'Inschrijfopdracht niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		return $this->with_tournament_lock(
			(int) $entry['tournament_id'],
			function () use ( $entry_id, $actor_user_id ) {
				$entry = $this->format_entry( $entry_id );
				if ( empty( $entry ) ) {
					return new \WP_Error( 'rondo_tournament_entry_not_found', __( 'Inschrijfopdracht niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
				}
				if ( $entry['registration_status'] !== 'submitted' ) {
					return new \WP_Error( 'rondo_tournament_entry_not_submitted', __( 'Alleen een definitieve inschrijving kan worden heropend.', 'rondo' ), [ 'status' => 409 ] );
				}
				if ( $this->addition_ids( $entry_id ) ) {
					return new \WP_Error( 'rondo_tournament_has_additions', __( 'Een hoofdinschrijving met aanvullingen kan niet worden heropend.', 'rondo' ), [ 'status' => 409 ] );
				}
				$cancelled = $this->payments->cancel_unpaid_payment( $entry_id );
				if ( is_wp_error( $cancelled ) ) {
					return $cancelled;
				}

				Fields::update_many_for_post(
					$entry_id,
					[
						'invoice_id'             => null,
						'last_payment_email_at'  => null,
						'payment_reminder_log'   => [],
						'payment_state'          => 'not_applicable',
						'player_count'           => 0,
						'price_per_team'         => 0,
						'registered_team_count'  => 0,
						'registration_status'    => 'open',
						'submitted_at'           => null,
						'submitted_by_user_id'   => 0,
						'submitted_team_entries' => [],
						'total_amount'           => 0,
						'version'                => (int) $entry['version'] + 1,
					]
				);
				delete_post_meta( $entry_id, '_tournament_payment_error' );
				foreach ( $entry['assignees'] as $assignee ) {
					delete_post_meta( $entry_id, TournamentAssignees::receipt_key( $assignee, 'payment' ) );
				}
				foreach ( $entry['assigned_user_ids'] as $user_id ) {
					delete_post_meta( $entry_id, '_tournament_payment_email_sent_' . (int) $user_id );
				}
				foreach ( $entry['tournament']['payment_reminder_days'] ?? [ 7, 2 ] as $days_before ) {
					delete_post_meta( $entry_id, '_tournament_payment_reminder_' . absint( $days_before ) . '_sent_at' );
				}
				update_post_meta( $entry_id, '_tournament_reopened_at', current_time( 'mysql' ) );
				update_post_meta( $entry_id, '_tournament_reopened_by_user_id', $actor_user_id );
				TournamentActivityLog::record( $entry_id, 'entry_reopened', $actor_user_id );
				return $this->format_entry( $entry_id );
			}
		);
	}

	private function create_entry( int $tournament_id, array $team, array $person_ids, int $actor_user_id ) {
		$existing = $this->find_entry( $tournament_id, (int) $team['id'] );
		if ( $existing > 0 ) {
			return $this->format_entry( $existing );
		}

		$entry_id = wp_insert_post(
			wp_slash(
				[
					'post_type'   => self::ENTRY_POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => get_the_title( $tournament_id ) . ' · ' . $team['name'],
					'post_author' => $actor_user_id,
				]
			),
			true
		);
		if ( is_wp_error( $entry_id ) ) {
			return $entry_id;
		}

		$candidates = [];
		foreach ( $team['assignees'] as $candidate ) {
			if ( in_array( (int) $candidate['person_id'], $person_ids, true ) ) {
				$candidates[] = $candidate;
			}
		}
		Fields::update_many_for_post(
			(int) $entry_id,
			[
				'age_group_snapshot'  => $team['age_group'],
				'assignment_snapshot' => $candidates,
				'registration_status' => 'open',
				'payment_state'       => 'not_applicable',
				'team_id'             => (int) $team['id'],
				'team_name_snapshot'  => $team['name'],
				'tournament_id'       => $tournament_id,
				'version'             => 1,
			]
		);
		$this->index_assignments( (int) $entry_id, $candidates );
		TournamentActivityLog::record( (int) $entry_id, 'entry_created', $actor_user_id, [ 'assigned_person_count' => count( $person_ids ) ] );

		return $this->format_entry( (int) $entry_id );
	}

	private function index_assignments( int $entry_id, array $assignments, array $previous = [] ): void {
		foreach ( $previous as $assignee ) {
			delete_post_meta( $entry_id, '_tournament_assigned_user_' . (int) ( $assignee['user_id'] ?? 0 ) );
			delete_post_meta( $entry_id, '_tournament_assigned_person_' . (int) ( $assignee['person_id'] ?? 0 ) );
		}
		foreach ( $assignments as $assignee ) {
			if ( (int) $assignee['user_id'] > 0 ) {
				update_post_meta( $entry_id, '_tournament_assigned_user_' . (int) $assignee['user_id'], 1 );
			}
			update_post_meta( $entry_id, '_tournament_assigned_person_' . (int) $assignee['person_id'], 1 );
		}
	}

	private function find_entry( int $tournament_id, int $team_id ): int {
		$ids = get_posts(
			[
				'post_type'        => self::ENTRY_POST_TYPE,
				'post_status'      => 'any',
				'post_parent'      => 0,
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_query'       => [
					'relation' => 'AND',
					[
						'key'   => 'tournament_id',
						'value' => $tournament_id,
					],
					[
						'key'   => 'team_id',
						'value' => $team_id,
					],
				],
			]
		);
		return empty( $ids ) ? 0 : (int) $ids[0];
	}

	private function kader_candidates_by_team(): array {
		$person_ids = get_posts(
			[
				'post_type'        => 'person',
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'meta_query'       => [
					[
						'key'     => 'work_history',
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					],
				],
			]
			);
		$person_ids = array_map( 'intval', $person_ids );
		$former     = NativeFieldStorage::read_post_columns( 'person', $person_ids, [ 'former_member' ] );
		$staff      = [];
		// Most people are players: find the staff first, then load only their records.
		foreach ( WorkHistory::positions_by_person( $person_ids, WorkHistory::POSITION_COLUMNS ) as $person_id => $history ) {
			if ( $former[ $person_id ]['former_member'] ) {
				continue;
			}
			$roles_by_team = [];
			foreach ( $history ?: [] as $position ) {
				if ( ! is_array( $position ) || ! VolunteerStatus::is_position_current( $position ) || ! VolunteerStatus::is_volunteer_position( $position ) ) {
					continue;
				}
				$team_id = (int) ( $position['team'] ?? $position['team_id'] ?? 0 );
				if ( get_post_type( $team_id ) !== 'team' ) {
					continue;
				}
				$role = sanitize_text_field( (string) ( $position['job_title'] ?? '' ) );
				if ( $role !== '' ) {
					$roles_by_team[ $team_id ][] = $role;
				}
			}
			if ( $roles_by_team ) {
				$staff[ $person_id ] = $roles_by_team;
			}
		}

		_prime_post_caches( array_keys( $staff ), false );
		$users   = TournamentAssignees::users_by_person( array_keys( $staff ) );
		$by_team = [];
		foreach ( $staff as $person_id => $roles_by_team ) {
			$user   = $users[ $person_id ] ?? null;
			$name   = $this->person_name( $person_id, $user ? (string) $user->display_name : get_the_title( $person_id ) );
			$email  = TournamentAssignees::email( $person_id, $user ? (int) $user->ID : 0 );
			$mobile = $this->person_mobile( $person_id );
			foreach ( $roles_by_team as $team_id => $roles ) {
				$by_team[ $team_id ][] = [
					'user_id'   => $user ? (int) $user->ID : 0,
					'person_id' => $person_id,
					'name'      => $name,
					'role'      => implode( ', ', array_values( array_unique( $roles ) ) ),
					'email'     => $email,
					'mobile'    => $mobile,
				];
			}
		}

		foreach ( $by_team as &$candidates ) {
			usort( $candidates, static fn( array $left, array $right ): int => strcasecmp( $left['name'], $right['name'] ) );
		}
		unset( $candidates );
		return $by_team;
	}

	private function normalize_assignment_snapshots( array $assignments ): array {
		return array_values(
			array_map(
				static fn( array $assignment ): array => [
					'user_id'   => (int) ( $assignment['user_id'] ?? 0 ),
					'person_id' => (int) ( $assignment['person_id'] ?? 0 ),
					'name'      => (string) ( $assignment['name'] ?? '' ),
					'role'      => (string) ( $assignment['role'] ?? '' ),
					'email'     => (string) ( $assignment['email'] ?? '' ),
					'mobile'    => (string) ( $assignment['mobile'] ?? '' ),
				],
				$assignments
			)
		);
	}

	/** Resolve the assigned Rondo people who may be the registration contact. */
	private function contact_candidates( array $assignments ): array {
		$candidates = [];
		foreach ( $assignments as $assignment ) {
			$person_id = (int) ( $assignment['person_id'] ?? 0 );
			$user_id   = (int) ( $assignment['user_id'] ?? 0 );
			if ( get_post_type( $person_id ) !== 'person' || $user_id <= 0 ) {
				continue;
			}

			$email = sanitize_email( (string) ( UserProvisioning::contact_email( $user_id ) ?? '' ) );
			if ( ! is_email( $email ) ) {
				$email = sanitize_email( (string) ( Fields::get_for_post( $person_id, 'email_1' ) ?: Fields::get_for_post( $person_id, 'email_2' ) ) );
			}
			$mobile       = $this->person_mobile( $person_id );
			$candidates[] = [
				'user_id'         => $user_id,
				'person_id'       => $person_id,
				'name'            => $this->person_name( $person_id, (string) ( $assignment['name'] ?? '' ) ),
				'role'            => (string) ( $assignment['role'] ?? '' ),
				'email'           => $email,
				'mobile'          => $mobile,
				'complete'        => is_email( $email ) && $mobile !== '',
				'is_current_user' => $user_id === get_current_user_id(),
			];
		}
		return $candidates;
	}

	/** Return one assigned contact candidate or a permission-safe validation error. */
	private function entry_contact_candidate( array $entry, int $person_id ) {
		if ( $person_id <= 0 ) {
			return new \WP_Error( 'rondo_tournament_contact_required', __( 'Kies een Rondo-persoon uit het toegewezen teamkader als contactpersoon.', 'rondo' ), [ 'status' => 400 ] );
		}
		foreach ( $entry['contact_candidates'] ?? [] as $candidate ) {
			if ( (int) ( $candidate['person_id'] ?? 0 ) === $person_id ) {
				return $candidate;
			}
		}
		return new \WP_Error( 'rondo_tournament_contact_invalid', __( 'De gekozen contactpersoon hoort niet bij het toegewezen teamkader.', 'rondo' ), [ 'status' => 400 ] );
	}

	private function person_mobile( int $person_id ): string {
		return sanitize_text_field( (string) ( Fields::get_for_post( $person_id, 'mobile_1' ) ?: Fields::get_for_post( $person_id, 'mobile_2' ) ) );
	}

	private function send_assignment_emails( array $entry, array $tournament ): array {
		$results = [];
		foreach ( $entry['assignees'] as $assignee ) {
			$user_id = (int) ( $assignee['user_id'] ?? 0 );
			$email   = sanitize_email( (string) ( $assignee['email'] ?? '' ) );
			if ( ! is_email( $email ) ) {
				$results[] = [
					'user_id'   => $user_id,
					'person_id' => (int) ( $assignee['person_id'] ?? 0 ),
					'sent'      => false,
				];
				continue;
			}
			$sent_key = TournamentAssignees::receipt_key( $assignee, 'assignment' );
			if ( TournamentAssignees::was_sent( $entry['id'], $assignee, 'assignment' ) ) {
				$results[] = [
					'user_id'  => $user_id,
					'sent'     => true,
					'existing' => true,
				];
				continue;
			}

			$url     = home_url( '/mijn-toernooien/' . $entry['id'] );
			$subject = sprintf( '%s: inschrijving voor %s', $tournament['name'], $entry['team_name'] );
			$message = sprintf(
				'<p>Hallo %s,</p><p>De inschrijving voor <strong>%s</strong> is aan het kader van <strong>%s</strong> toegewezen.</p><p>De interne deadline is <strong>%s</strong>.</p>%s',
				esc_html( (string) ( $assignee['name'] ?? '' ) ),
				esc_html( $tournament['name'] ),
				esc_html( $entry['team_name'] ),
				esc_html( wp_date( 'j F Y', strtotime( $tournament['internal_deadline'] ) ) ),
				wpautop( wp_kses_post( $tournament['description'] ) )
			);
			if ( $user_id <= 0 ) {
				$message .= '<p>Je hebt nog geen Rondo-account. Maak eerst een account aan om je team voor dit toernooi aan te melden. Gebruik het e-mailadres waarop je deze uitnodiging ontvangt en kies je eigen naam.</p><p>Na het aanmaken van je account vind je de uitnodiging onder <strong>Toernooien</strong>. Je kunt ook deze e-mail opnieuw openen en de inschrijving hieronder bekijken.</p>';
				$message .= '<p><a href="' . esc_url( $url ) . '">Open de inschrijving na het aanmaken van je account</a></p>';
			}
			$message = EmailTemplate::render(
				[
					'heading'   => $subject,
					'body_html' => $message,
					'cta_url'   => $user_id > 0 ? $url : home_url( '/activeren/' ),
					'cta_label' => $user_id > 0 ? 'Open de inschrijving in Rondo' : 'Rondo-account aanmaken',
				]
			);
			$sent    = wp_mail( $email, $subject, $message, [ 'Content-Type: text/html; charset=UTF-8' ] );
			if ( $sent ) {
				update_post_meta( $entry['id'], $sent_key, current_datetime()->format( 'Y-m-d H:i:s' ) );
			}
			$results[] = [
				'user_id'   => $user_id,
				'person_id' => (int) ( $assignee['person_id'] ?? 0 ),
				'sent'      => (bool) $sent,
			];
		}
		return $results;
	}

	/** Return participant-visible changes with sanitized before/after values. */
	private function tournament_changes( array $current, array $next ): array {
		$current_pricing  = $this->sanitize_pricing_rules( $current['pricing_rules'] ?? [] );
		$current_schedule = $this->sanitize_schedule( $current['schedule'] ?? [] );
		$before           = [
			'name'                  => (string) ( $current['name'] ?? '' ),
			'organizer'             => (string) ( $current['organizer'] ?? '' ),
			'location'              => (string) ( $current['location'] ?? '' ),
			'description'           => (string) ( $current['description'] ?? '' ),
			'internal_deadline'     => (string) ( $current['internal_deadline'] ?? '' ),
			'payment_deadline'      => (string) ( $current['payment_deadline'] ?? '' ),
			'external_deadline'     => (string) ( $current['external_deadline'] ?? '' ),
			'payment_reminder_days' => $this->format_payment_reminder_days( $current['payment_reminder_days'] ?? [] ),
			'pricing_rules'         => is_wp_error( $current_pricing ) ? array_values( $current['pricing_rules'] ?? [] ) : $current_pricing,
			'schedule'              => is_wp_error( $current_schedule ) ? array_values( $current['schedule'] ?? [] ) : $current_schedule,
		];
		$after            = [
			'name'                  => $next['name'],
			'organizer'             => $next['organizer'],
			'location'              => $next['location'],
			'description'           => $next['description'],
			'internal_deadline'     => $next['internal_deadline'],
			'payment_deadline'      => $next['payment_deadline'],
			'external_deadline'     => $next['external_deadline'],
			'payment_reminder_days' => $next['payment_reminder_days'],
			'pricing_rules'         => $next['pricing_rules'],
			'schedule'              => $next['schedule'],
		];

		$changes = [];
		foreach ( $after as $field => $value ) {
			if ( wp_json_encode( $before[ $field ] ) !== wp_json_encode( $value ) ) {
				$changes[ $field ] = [
					'before' => $before[ $field ],
					'after'  => $value,
				];
			}
		}
		return $changes;
	}

	/** Whether at least one team has a definitive registration. */
	private function has_submitted_entries( int $tournament_id ): bool {
		$ids = get_posts(
			[
				'post_type'        => self::ENTRY_POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_query'       => [
					'relation' => 'AND',
					[
						'key'   => 'tournament_id',
						'value' => $tournament_id,
					],
					[
						'key'   => 'registration_status',
						'value' => 'submitted',
					],
				],
			]
		);
		return ! empty( $ids );
	}

	/** Serialize tournament mutations, registration submissions and reminder dispatch. */
	public function with_tournament_lock( int $tournament_id, callable $callback ) {
		$key      = 'rondo_tournament_write_lock_' . $tournament_id;
		$acquired = add_option( $key, time(), '', false );
		if ( ! $acquired ) {
			$locked_at = (int) get_option( $key, 0 );
			if ( $locked_at > 0 && $locked_at < time() - 600 ) {
				delete_option( $key );
				$acquired = add_option( $key, time(), '', false );
			}
		}
		if ( ! $acquired ) {
			return new \WP_Error( 'rondo_tournament_write_locked', __( 'Dit toernooi wordt nu door iemand anders bijgewerkt. Probeer het over enkele seconden opnieuw.', 'rondo' ), [ 'status' => 409 ] );
		}
		try {
			return $callback();
		} finally {
			delete_option( $key );
		}
	}

	private function sanitize_pricing_rules( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return new \WP_Error( 'rondo_tournament_pricing_required', __( 'Voeg minimaal één tariefregel toe.', 'rondo' ), [ 'status' => 400 ] );
		}
		$rules = [];
		foreach ( $raw as $row ) {
			$min_age = absint( $row['min_age'] ?? 0 );
			$max_age = absint( $row['max_age'] ?? 0 );
			$amount  = (float) ( $row['amount'] ?? -1 );
			if ( $min_age <= 0 || $max_age < $min_age || $amount < 0 ) {
				return new \WP_Error( 'rondo_tournament_pricing_invalid', __( 'Controleer de leeftijdsgrenzen en bedragen.', 'rondo' ), [ 'status' => 400 ] );
			}
			$rules[] = [
				'min_age'     => $min_age,
				'max_age'     => $max_age,
				'amount'      => round( $amount, 2 ),
				'game_format' => sanitize_text_field( (string) ( $row['game_format'] ?? '' ) ),
			];
		}
		return $rules;
	}

	private function sanitize_payment_reminder_days( $raw ) {
		if ( ! is_array( $raw ) ) {
			return new \WP_Error( 'rondo_tournament_payment_reminders_invalid', __( 'Controleer de betaalherinneringen.', 'rondo' ), [ 'status' => 400 ] );
		}
		$days = [];
		foreach ( $raw as $row ) {
			$value = is_array( $row ) ? ( $row['days_before'] ?? null ) : $row;
			if ( ! is_numeric( $value ) || (int) $value < 0 || (int) $value > 60 ) {
				return new \WP_Error( 'rondo_tournament_payment_reminders_invalid', __( 'Een betaalherinnering moet 0 tot en met 60 dagen voor de deadline staan.', 'rondo' ), [ 'status' => 400 ] );
			}
			$days[] = (int) $value;
		}
		$days = array_values( array_unique( $days ) );
		rsort( $days, SORT_NUMERIC );
		return $days;
	}

	private function format_payment_reminder_days( $rows ): array {
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return [ 7, 2 ];
		}
		$days = array_map( static fn( $row ): int => absint( is_array( $row ) ? ( $row['days_before'] ?? 0 ) : $row ), $rows );
		$days = array_values( array_unique( $days ) );
		rsort( $days, SORT_NUMERIC );
		return $days;
	}

	private function sanitize_schedule( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return new \WP_Error( 'rondo_tournament_schedule_required', __( 'Voeg minimaal één toernooimoment toe.', 'rondo' ), [ 'status' => 400 ] );
		}
		$rows = [];
		foreach ( $raw as $row ) {
			$age_group      = sanitize_text_field( (string) ( $row['age_group'] ?? '' ) );
			$start_datetime = $this->parse_datetime( $row['start_datetime'] ?? '' );
			if ( $age_group === '' || is_wp_error( $start_datetime ) ) {
				return new \WP_Error( 'rondo_tournament_schedule_invalid', __( 'Controleer de leeftijd en datum van ieder toernooimoment.', 'rondo' ), [ 'status' => 400 ] );
			}
			$rows[] = [
				'age_group'      => $age_group,
				'location'       => sanitize_text_field( (string) ( $row['location'] ?? '' ) ),
				'start_datetime' => $start_datetime->format( DATE_RFC3339 ),
			];
		}
		return $rows;
	}

	private function sanitize_team_entries( $raw, bool $required ) {
		if ( ! is_array( $raw ) ) {
			$raw = [];
		}
		if ( $required && empty( $raw ) ) {
			return new \WP_Error( 'rondo_tournament_team_required', __( 'Schrijf minimaal één team in.', 'rondo' ), [ 'status' => 400 ] );
		}
		if ( count( $raw ) > 20 ) {
			return new \WP_Error( 'rondo_tournament_team_limit', __( 'Per Rondo-team kunnen maximaal twintig teams worden ingeschreven.', 'rondo' ), [ 'status' => 400 ] );
		}
		$rows = [];
		foreach ( array_values( $raw ) as $index => $row ) {
			$players = absint( $row['player_count'] ?? 0 );
			if ( $required && $players <= 0 ) {
				/* translators: %d: sequence number of the tournament team. */
				$message = sprintf( __( 'Vul het aantal spelers voor team %d in.', 'rondo' ), $index + 1 );
				return new \WP_Error( 'rondo_tournament_players_required', $message, [ 'status' => 400 ] );
			}
			$rows[] = [
				'sequence'     => $index + 1,
				'player_count' => $players,
			];
		}
		return $rows;
	}

	private function parse_datetime( $value, bool $date_is_end_of_day = false ) {
		$value = trim( (string) $value );
		if ( $value === '' ) {
			return new \WP_Error( 'rondo_tournament_datetime_required', __( 'Vul alle verplichte datums in.', 'rondo' ), [ 'status' => 400 ] );
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) === 1 ) {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
			if ( $date instanceof DateTimeImmutable && $date->format( 'Y-m-d' ) === $value ) {
				return $date_is_end_of_day ? $date->setTime( 23, 59, 59 ) : $date;
			}
		}
		try {
			return new DateTimeImmutable( $value, wp_timezone() );
		} catch ( \Exception $error ) {
			return new \WP_Error( 'rondo_tournament_datetime_invalid', __( 'Een datum is ongeldig.', 'rondo' ), [ 'status' => 400 ] );
		}
	}

	private function deadline_is_open( array $tournament ): bool {
		if ( ( $tournament['lifecycle_status'] ?? '' ) !== 'open' || empty( $tournament['internal_deadline'] ) ) {
			return false;
		}
		try {
			return current_datetime() <= new DateTimeImmutable( $tournament['internal_deadline'], wp_timezone() );
		} catch ( \Exception $error ) {
			return false;
		}
	}

	private function pricing_for_age( array $rules, int $age ): ?array {
		foreach ( $rules as $rule ) {
			if ( $age >= (int) ( $rule['min_age'] ?? 0 ) && $age <= (int) ( $rule['max_age'] ?? 0 ) ) {
				return $rule;
			}
		}
		return null;
	}

	private function age_group_for_team( int $team_id ): string {
		$seen = [];
		while ( $team_id > 0 && ! isset( $seen[ $team_id ] ) ) {
			$seen[ $team_id ] = true;
			$title            = html_entity_decode( get_the_title( $team_id ), ENT_QUOTES, 'UTF-8' );
			if ( preg_match( '/\b(?:J|M)?O\s?-?(\d{1,2})\b/iu', $title, $matches ) === 1 ) {
				return 'O' . (int) $matches[1];
			}
			$team_id = (int) wp_get_post_parent_id( $team_id );
		}
		return '';
	}

	private function age_number( string $age_group ): int {
		return preg_match( '/^O(\d{1,2})$/', $age_group, $matches ) === 1 ? (int) $matches[1] : 0;
	}

	private function person_name( int $person_id, string $fallback ): string {
		$parts = [
			Fields::get_for_post( $person_id, 'first_name' ),
			Fields::get_for_post( $person_id, 'infix' ),
			Fields::get_for_post( $person_id, 'last_name' ),
		];
		$name  = trim( implode( ' ', array_filter( array_map( 'strval', $parts ) ) ) );
		return $name !== '' ? $name : $fallback;
	}
}
