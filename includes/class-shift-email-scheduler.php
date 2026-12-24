<?php
/**
 * Scheduled reminder and survey emails for volunteer shifts.
 *
 * @package Rondo\Volunteer
 */

namespace Rondo\Volunteer;

use Rondo\Core\PostTitle;
use Rondo\Fields\Fields;
use Rondo\Fields\Registry;
use Rondo\Notifications\EmailTemplate;
use Rondo\Users\GuardianAccountService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ShiftEmailScheduler {

	const CRON_HOOK                         = 'rondo_shift_email_sweeper';
	const SIGNUP_CONFIRMATION_CRON_HOOK     = 'rondo_send_shift_signup_confirmation';
	const SIGNUP_CONFIRMATION_DELAY_SECONDS = 10 * MINUTE_IN_SECONDS;

	private const SIGNUP_CONFIRMATION_RETRY_SECONDS = 15 * MINUTE_IN_SECONDS;
	private const SIGNUP_CONFIRMATION_QUEUE_PREFIX  = '_shift_confirmation_queued_at_';
	private const CALENDAR_TIMEZONE                 = 'Europe/Amsterdam';
	private const DUTCH_WEEKDAYS                    = [
		1 => 'maandag',
		2 => 'dinsdag',
		3 => 'woensdag',
		4 => 'donderdag',
		5 => 'vrijdag',
		6 => 'zaterdag',
		7 => 'zondag',
	];
	private const DUTCH_MONTHS                      = [
		1  => 'januari',
		2  => 'februari',
		3  => 'maart',
		4  => 'april',
		5  => 'mei',
		6  => 'juni',
		7  => 'juli',
		8  => 'augustus',
		9  => 'september',
		10 => 'oktober',
		11 => 'november',
		12 => 'december',
	];

	/** A cron run may arrive late, but must never send an old reminder days later. */
	const DELIVERY_WINDOW_SECONDS = DAY_IN_SECONDS;

	private const REMINDER_DAYS = [ 14, 7, 2 ];

	private const DEFAULT_REMINDER_SUBJECT = 'Herinnering: {dienst} op {datum}';

	private const DEFAULT_REMINDER_BODY = "Hoi {naam},\n\nDit is een herinnering voor je inschrijftaak {dienst} op {datum} van {tijd} tot {eindtijd}.\n\nJe voert deze inschrijftaak uit samen met {medevrijwilligers}.";

	private const DEFAULT_SURVEY_SUBJECT = 'Hoe ging je inschrijftaak {dienst}?';

	private const DEFAULT_SURVEY_BODY = "Hoi {naam},\n\nBedankt voor je inzet bij {dienst}. We horen graag hoe de inschrijftaak is verlopen. Wil je onze korte enquête invullen?";

	private const DEFAULT_EARLY_CANCELLATION_SUBJECT = 'Je inschrijftaak {dienst} op {datum} gaat niet door';

	private const DEFAULT_EARLY_CANCELLATION_BODY = "Hoi {naam},\n\nJe inschrijftaak {dienst} op {datum} van {tijd} tot {eindtijd} gaat helaas niet door.\n\nDeze annulering is minimaal 48 uur voor aanvang doorgegeven. De inschrijftaak telt daarom niet mee voor je vrijwilligersplicht. Kies een nieuwe inschrijftaak via Rondo.";

	private const DEFAULT_LAST_MINUTE_CANCELLATION_SUBJECT = 'Je inschrijftaak {dienst} op {datum} gaat niet door';

	private const DEFAULT_LAST_MINUTE_CANCELLATION_BODY = "Hoi {naam},\n\nJe inschrijftaak {dienst} op {datum} van {tijd} tot {eindtijd} gaat helaas niet door.\n\nDeze annulering is minder dan 48 uur voor aanvang doorgegeven. De inschrijftaak telt daarom wel mee voor je vrijwilligersplicht. Je hoeft hiervoor geen nieuwe inschrijftaak te kiezen.";

	public function __construct() {
		add_action( 'init', [ $this, 'register_cron' ] );
		add_action( self::CRON_HOOK, [ $this, 'run_sweep' ] );
		add_action( self::SIGNUP_CONFIRMATION_CRON_HOOK, [ $this, 'send_signup_confirmation' ] );
	}

	/**
	 * Queue a shift for the member's next combined signup confirmation.
	 */
	public static function queue_signup_confirmation( int $person_id, int $shift_id, bool $recover = false ): void {
		if ( $person_id <= 0 || get_post_type( $shift_id ) !== 'dienst_shift' ) {
			return;
		}
		if ( $recover && ( get_post_meta( $shift_id, self::signup_confirmation_queue_key( $person_id ), true ) || get_post_meta( $shift_id, '_shift_email_assignment_sent_' . $person_id, true ) ) ) {
			return;
		}

		update_post_meta( $shift_id, self::signup_confirmation_queue_key( $person_id ), time() );
		self::schedule_signup_confirmation( $person_id, self::SIGNUP_CONFIRMATION_DELAY_SECONDS );
	}

	/**
	 * Remove a cancelled signup from a pending confirmation.
	 */
	public static function discard_signup_confirmation( int $person_id, int $shift_id ): void {
		delete_post_meta( $shift_id, self::signup_confirmation_queue_key( $person_id ) );
	}

	public function register_cron(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	public static function unregister_cron(): void {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
		}
	}

	/**
	 * Send one email for every shift the member planned during the delay window.
	 *
	 * @return int Number of confirmed shifts.
	 */
	public function send_signup_confirmation( int $person_id ): int {
		$shifts = $this->pending_signup_confirmations( $person_id );
		if ( empty( $shifts ) ) {
			return 0;
		}

		$email = $this->get_person_email( $person_id );
		if ( ! $email ) {
			$this->clear_signup_confirmation_queue( $person_id, $shifts );
			return 0;
		}

		// Explicit assignments each use their task type's template. Keep ordinary
		// signups in the existing combined email, even when both kinds are queued.
		$assignment_count = 0;
		$signups          = [];
		foreach ( $shifts as $shift ) {
			if ( ShiftAssignments::is_duty_assignment( $shift['id'], $person_id ) ) {
				$assignment_count += (int) $this->send_assignment_confirmation( $person_id, $shift );
			} else {
				$signups[] = $shift;
			}
		}
		$shifts = $signups;
		if ( empty( $shifts ) ) {
			return $assignment_count;
		}

		$name = GuardianAccountService::greeting_name_for_person( $person_id );

		$count   = count( $shifts );
		$subject = $count === 1
			? sprintf( 'Bevestiging: %s op %s', $shifts[0]['title'], $this->format_dutch_date( $shifts[0]['start'], false ) )
			: sprintf( 'Bevestiging van je %d inschrijftaken', $count );

		$list_items = [];
		foreach ( $shifts as $shift ) {
			$list_items[] = sprintf(
				'<li style="margin:0 0 12px;"><strong>%1$s</strong><br>%2$s, %3$s–%4$s</li>',
				esc_html( $shift['title'] ),
				esc_html( $this->format_dutch_date( $shift['start'] ) ),
				esc_html( wp_date( 'H:i', $shift['start']->getTimestamp(), wp_timezone() ) ),
				esc_html( wp_date( 'H:i', $shift['end']->getTimestamp(), wp_timezone() ) )
			);
		}

		$attachment = $this->create_signup_calendar_attachment( $person_id, $shifts );
		$body_html  = sprintf(
			'<p style="margin:0 0 16px;">Hoi %s,</p><p style="margin:0 0 16px;">Je aanmelding is bevestigd voor:</p><ul style="margin:0 0 16px;padding-left:22px;">%s</ul><p style="margin:0;">%s</p>',
			esc_html( $name ),
			implode( '', $list_items ),
			$attachment
				? 'In de bijlage staat een kalenderbestand waarmee je deze inschrijftaken direct aan je agenda kunt toevoegen.'
				: 'Je vindt je planning ook terug op de vrijwilligerspagina.'
		);
		$html       = EmailTemplate::render(
			[
				'eyebrow'      => 'Aanmelding bevestigd',
				'heading'      => $subject,
				'preheader'    => $subject,
				'body_html'    => $body_html,
				'cta_url'      => home_url( '/vrijwillig' ),
				'cta_label'    => 'Bekijk je inschrijftaken',
				'accent_color' => EmailTemplate::accent_color(),
			]
		);

		$attachments = $attachment ? [ $attachment ] : [];
		$sent        = wp_mail(
			$email,
			$subject,
			$html,
			[
				'Content-Type: text/html; charset=UTF-8',
				'X-Rondo-Email-Tag: shift-signup-confirmation',
			],
			$attachments
		);

		if ( $attachment ) {
			wp_delete_file( $attachment );
		}

		if ( ! $sent ) {
			self::schedule_signup_confirmation( $person_id, self::SIGNUP_CONFIRMATION_RETRY_SECONDS );
			return $assignment_count;
		}

		foreach ( $shifts as $shift ) {
			delete_post_meta( $shift['id'], self::signup_confirmation_queue_key( $person_id ) );
			update_post_meta( $shift['id'], '_shift_email_confirmation_sent_' . $person_id, current_time( 'mysql' ) );
			do_action( 'rondo_shift_email_sent', $shift['id'], $person_id, 'confirmation' );
		}

		return $count + $assignment_count;
	}

	/** Send the configurable duty notice with the same calendar attachment and retry policy. */
	private function send_assignment_confirmation( int $person_id, array $shift ): bool {
		$type_id = (int) Fields::get_for_post( $shift['id'], 'dienst_type_id' );
		$vars    = $this->template_variables( $type_id, $person_id, ShiftAssignments::person_ids( $shift['id'] ), $shift['start'], $shift['end'] );
		$parts   = [];
		foreach ( [ 'subject', 'body' ] as $part ) {
			$field    = 'assignment_email_' . $part;
			$template = (string) Fields::get_for_post( $type_id, $field );
			$template = trim( $template ) !== '' ? $template : Registry::resolve( 'dienst_type', $field )['default_value'];
			// Resolve companions at delivery time, after publication or later changes.
			if ( $part === 'body' && ! str_contains( $template, '{medevrijwilligers}' ) && $vars['medevrijwilligers'] !== 'nog niemand anders' ) {
				$template .= "\n\nJe bent voor deze dienst samen ingedeeld met {medevrijwilligers}.";
			}
			$parts[ $part ] = $this->substitute_variables( $template, $vars );
		}

		$parts['body'] = str_replace( 'Zelf afmelden via Rondo is voor deze toegewezen dienst niet mogelijk.', '', $parts['body'] );
		if ( ! str_contains( $parts['body'], 'tot drie weken voor aanvang' ) ) {
			$parts['body'] .= "\n\nZelf afmelden via Rondo kan tot drie weken voor aanvang. Daarna regel je vervanging of ruil via de accommodatiemanager.";
		}
		$attachment = $this->create_signup_calendar_attachment( $person_id, [ $shift ] );
		$body_html  = EmailTemplate::format_plain_text( $parts['body'] );
		if ( $attachment ) {
			$body_html .= '<p>In de bijlage staat een kalenderbestand waarmee je deze dienst aan je agenda kunt toevoegen.</p>';
		}
		$html = EmailTemplate::render(
			[
				'heading'   => $parts['subject'],
				'preheader' => $parts['subject'],
				'body_html' => $body_html,
				'cta_url'   => home_url( '/vrijwillig?tab=mine' ),
				'cta_label' => 'Bekijk je inschrijftaken',
			]
		);
		$sent = wp_mail(
			$this->get_person_email( $person_id ),
			$parts['subject'],
			$html,
			[ 'Content-Type: text/html; charset=UTF-8', 'X-Rondo-Email-Tag: shift-duty-assignment' ],
			$attachment ? [ $attachment ] : []
		);
		if ( $attachment ) {
			wp_delete_file( $attachment );
		}
		if ( ! $sent ) {
			self::schedule_signup_confirmation( $person_id, self::SIGNUP_CONFIRMATION_RETRY_SECONDS );
			return false;
		}

		delete_post_meta( $shift['id'], self::signup_confirmation_queue_key( $person_id ) );
		update_post_meta( $shift['id'], '_shift_email_assignment_sent_' . $person_id, current_time( 'mysql' ) );
		do_action( 'rondo_shift_email_sent', $shift['id'], $person_id, 'assignment' );
		return true;
	}

	/**
	 * Send all reminder/survey emails due within the current delivery window.
	 *
	 * @param \DateTimeImmutable|null $now Injectable clock for regression tests.
	 * @return int Number of emails sent.
	 */
	public function run_sweep( ?\DateTimeImmutable $now = null ): int {
		$now = $now ?: current_datetime();

		$query = new \WP_Query(
			[
				'post_type'        => 'dienst_shift',
				'post_status'      => 'publish',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- bounded 22-day shift window.
				'posts_per_page'   => 300,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'fields'           => 'ids',
				'meta_query'       => [
					[
						'key'     => 'start_datetime',
						'value'   => [ $now->modify( '-7 days' )->format( 'Y-m-d H:i:s' ), $now->modify( '+15 days' )->format( 'Y-m-d H:i:s' ) ],
						'compare' => 'BETWEEN',
						'type'    => 'DATETIME',
					],
				],
			]
		);

		$sent = 0;
		foreach ( $query->posts as $shift_id ) {
			// One malformed shift must not cost the rest of the batch its reminders.
			// On 2026-08-01 an assignee id of 0 threw out of process_shift(), the
			// exception escaped this loop, and every later shift was skipped without
			// a trace — the volunteers involved simply never heard anything. The id
			// itself is filtered now; this keeps the next surprise local to its shift.
			try {
				$sent += $this->process_shift( (int) $shift_id, $now );
			} catch ( \Throwable $error ) {
				error_log(
					sprintf(
						'[ShiftEmailScheduler] Shift %d: exception during sweep — %s',
						(int) $shift_id,
						$error->getMessage()
					)
				);
			}
		}

		return $sent;
	}

	/**
	 * Notify a person after a coordinator removes their assignment.
	 * The caller must first remove the assignment under the shift write lock.
	 *
	 * @return array{sent: bool, reason: string|null}
	 */
	public function send_removal_notification( int $shift_id, int $person_id ): array {
		$email = $this->get_person_email( $person_id );
		if ( ! $email ) {
			return [
				'sent'   => false,
				'reason' => 'no_email',
			];
		}

		$start   = $this->parse_datetime( (string) get_post_meta( $shift_id, 'start_datetime', true ) );
		$end     = $this->parse_datetime( (string) get_post_meta( $shift_id, 'end_datetime', true ) );
		$type_id = (int) get_post_meta( $shift_id, 'dienst_type_id', true );
		if ( ! $start || ! $end || $type_id <= 0 ) {
			return [
				'sent'   => false,
				'reason' => 'invalid_shift',
			];
		}

		$vars    = $this->template_variables( $type_id, $person_id, [], $start, $end );
		$subject = $this->substitute_variables( 'Je bent afgemeld voor {dienst} op {datum}', $vars );
		$body    = $this->substitute_variables(
			"Hoi {naam},\n\nEen coördinator heeft je afgemeld voor de inschrijftaak {dienst} op {datum} van {tijd} tot {eindtijd}.\n\nJe hoeft voor deze inschrijftaak niet te komen. Bekijk je overige inschrijftaken en je vrijwilligersplicht in Rondo.",
			$vars
		);
		$html    = EmailTemplate::render(
			[
				'eyebrow'   => 'Afgemeld voor inschrijftaak',
				'heading'   => $subject,
				'preheader' => $subject,
				'body_html' => EmailTemplate::format_plain_text( $body ),
				'cta_url'   => home_url( '/vrijwillig' ),
				'cta_label' => 'Bekijk je inschrijftaken',
			]
		);
		$sent    = wp_mail( $email, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8' ] );
		if ( $sent ) {
			do_action( 'rondo_shift_email_sent', $shift_id, $person_id, 'removal' );
		}
		return [
			'sent'   => (bool) $sent,
			'reason' => $sent ? null : 'send_failed',
		];
	}

	/**
	 * Immediately notify all retained assignees of a cancelled shift.
	 *
	 * Repeated calls only retry recipients whose earlier wp_mail() call failed.
	 *
	 * @return array{sent: int, already_sent: int, failed: int, no_email: int, failed_person_ids: int[], no_email_person_ids: int[]}
	 */
	public function send_cancellation_notifications( int $shift_id ): array {
		$result = [
			'sent'                => 0,
			'already_sent'        => 0,
			'failed'              => 0,
			'no_email'            => 0,
			'failed_person_ids'   => [],
			'no_email_person_ids' => [],
		];

		if ( (string) get_post_meta( $shift_id, 'status', true ) !== 'geannuleerd' ) {
			return $result;
		}

		$cancellation = ShiftCancellationService::details( $shift_id );
		$start        = $this->parse_datetime( (string) get_post_meta( $shift_id, 'start_datetime', true ) );
		$end          = $this->parse_datetime( (string) get_post_meta( $shift_id, 'end_datetime', true ) );
		$type_id      = (int) get_post_meta( $shift_id, 'dienst_type_id', true );
		$assigned     = $this->valid_assigned_person_ids( $shift_id );
		if ( ! $cancellation || $cancellation['variant'] === ShiftCancellationService::VARIANT_CORRECTION || ! $start || ! $end || $type_id <= 0 || empty( $assigned ) ) {
			return $result;
		}

		$is_last_minute   = $cancellation['variant'] === ShiftCancellationService::VARIANT_LAST_MINUTE;
		$subject_key      = $is_last_minute ? 'cancellation_last_minute_email_subject' : 'cancellation_early_email_subject';
		$body_key         = $is_last_minute ? 'cancellation_last_minute_email_body' : 'cancellation_early_email_body';
		$subject_template = (string) get_post_meta( $type_id, $subject_key, true );
		$body_template    = (string) get_post_meta( $type_id, $body_key, true );
		if ( $subject_template === '' ) {
			$subject_template = $is_last_minute ? self::DEFAULT_LAST_MINUTE_CANCELLATION_SUBJECT : self::DEFAULT_EARLY_CANCELLATION_SUBJECT;
		}
		if ( $body_template === '' ) {
			$body_template = $is_last_minute ? self::DEFAULT_LAST_MINUTE_CANCELLATION_BODY : self::DEFAULT_EARLY_CANCELLATION_BODY;
		}
		if ( $cancellation['reason'] !== '' ) {
			$body_template .= "\n\nReden: " . $cancellation['reason'];
		}

		foreach ( $assigned as $person_id ) {
			$sent_meta_key = '_shift_email_cancellation_sent_' . $person_id;
			if ( get_post_meta( $shift_id, $sent_meta_key, true ) ) {
				++$result['already_sent'];
				continue;
			}

			$email = $this->get_person_email( $person_id );
			if ( ! $email ) {
				++$result['no_email'];
				$result['no_email_person_ids'][] = $person_id;
				continue;
			}

			$vars    = $this->template_variables( $type_id, $person_id, $assigned, $start, $end );
			$subject = $this->substitute_variables( $subject_template, $vars );
			$body    = $this->substitute_variables( $body_template, $vars );
			$html    = EmailTemplate::render(
				[
					'eyebrow'      => 'Geannuleerde inschrijftaak',
					'heading'      => $subject,
					'preheader'    => $subject,
					'body_html'    => EmailTemplate::format_plain_text( $body ),
					'cta_url'      => $is_last_minute ? '' : home_url( '/vrijwillig' ),
					'cta_label'    => $is_last_minute ? '' : 'Kies een nieuwe inschrijftaak',
					'accent_color' => EmailTemplate::accent_color(),
				]
			);

			update_post_meta( $shift_id, $sent_meta_key, current_time( 'mysql' ) );
			if ( ! wp_mail( $email, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8' ] ) ) {
				delete_post_meta( $shift_id, $sent_meta_key );
				++$result['failed'];
				$result['failed_person_ids'][] = $person_id;
				continue;
			}

			++$result['sent'];
			do_action( 'rondo_shift_email_sent', $shift_id, $person_id, 'cancellation' );
		}

		return $result;
	}

	private function process_shift( int $shift_id, \DateTimeImmutable $now ): int {
		$status = (string) get_post_meta( $shift_id, 'status', true );
		if ( $status === 'geannuleerd' ) {
			return 0;
		}

		$start = $this->parse_datetime( (string) get_post_meta( $shift_id, 'start_datetime', true ) );
		$end   = $this->parse_datetime( (string) get_post_meta( $shift_id, 'end_datetime', true ) );
		if ( ! $start || ! $end ) {
			return 0;
		}

		$type_id = (int) get_post_meta( $shift_id, 'dienst_type_id', true );
		if ( $type_id <= 0 || get_post_type( $type_id ) !== 'dienst_type' ) {
			return 0;
		}

		$assigned = $this->valid_assigned_person_ids( $shift_id );
		if ( empty( $assigned ) ) {
			return 0;
		}

		$sent = 0;
		foreach ( self::REMINDER_DAYS as $days ) {
			$send_at = $start->modify( '-' . $days . ' days' );
			if ( ! $this->is_due( $now, $send_at ) ) {
				continue;
			}

			foreach ( $assigned as $person_id ) {
				$sent += (int) $this->send_to_person( $shift_id, $type_id, $person_id, $assigned, 'reminder_' . $days, $start, $end );
			}
		}

		$survey_url = esc_url_raw( (string) get_post_meta( $type_id, 'survey_url', true ) );
		if ( ( $survey_url !== '' || (int) Fields::get_for_post( $type_id, 'survey_id' ) > 0 ) && $this->is_due( $now, $end->modify( '+1 day' ) ) ) {
			foreach ( $assigned as $person_id ) {
				if ( get_post_meta( $shift_id, '_no_show_' . $person_id, true ) ) {
					continue;
				}
				$sent += (int) $this->send_to_person( $shift_id, $type_id, $person_id, $assigned, 'survey', $start, $end, $survey_url );
			}
		}

		return $sent;
	}

	private function send_to_person(
		int $shift_id,
		int $type_id,
		int $person_id,
		array $assigned,
		string $delivery,
		\DateTimeImmutable $start,
		\DateTimeImmutable $end,
		string $survey_url = ''
	): bool {
		$sent_meta_key = '_shift_email_' . $delivery . '_sent_' . $person_id;
		if ( get_post_meta( $shift_id, $sent_meta_key, true ) ) {
			return false;
		}

		$email = $this->get_person_email( $person_id );
		if ( ! $email ) {
			return false;
		}

		$is_survey     = $delivery === 'survey';
		$survey_invite = null;
		$survey_id     = (int) Fields::get_for_post( $type_id, 'survey_id' );
		if ( $is_survey && $survey_id > 0 ) {
			$survey_invite = \Rondo\Surveys\Surveys::shift_invitation( $survey_id, $shift_id, $person_id, $email );
			if ( is_wp_error( $survey_invite ) ) {
				return false;
			}
			$survey_url = \Rondo\Surveys\Surveys::url( $survey_id, $survey_invite['token'] );
		}
		$subject = (string) get_post_meta( $type_id, $is_survey ? 'survey_email_subject' : 'reminder_email_subject', true );
		$body    = (string) get_post_meta( $type_id, $is_survey ? 'survey_email_body' : 'reminder_email_body', true );
		$subject = $subject !== '' ? $subject : ( $is_survey ? self::DEFAULT_SURVEY_SUBJECT : self::DEFAULT_REMINDER_SUBJECT );
		$body    = $body !== '' ? $body : ( $is_survey ? self::DEFAULT_SURVEY_BODY : self::DEFAULT_REMINDER_BODY );

		$vars    = $this->template_variables( $type_id, $person_id, $assigned, $start, $end );
		$subject = $this->substitute_variables( $subject, $vars );
		$body    = $this->substitute_variables( $body, $vars );

		$body_html = EmailTemplate::format_plain_text( $body );
		if ( ! $is_survey ) {
			$body_html .= $this->instruction_links_html( $type_id );
		}

		$html = EmailTemplate::render(
			[
				'eyebrow'      => $is_survey ? 'Enquête inschrijftaak' : 'Herinnering inschrijftaak',
				'heading'      => $subject,
				'preheader'    => $subject,
				'body_html'    => $body_html,
				'cta_url'      => $survey_url,
				'cta_label'    => $is_survey ? 'Vul de enquête in' : '',
				'accent_color' => EmailTemplate::accent_color(),
			]
		);

		update_post_meta( $shift_id, $sent_meta_key, current_time( 'mysql' ) );
		$result = wp_mail( $email, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8' ] );
		if ( ! $result ) {
			delete_post_meta( $shift_id, $sent_meta_key );
			return false;
		}

		if ( $survey_invite ) {
			\Rondo\Surveys\Surveys::locked(
				'survey:' . $survey_id,
				static function () use ( $survey_invite, $survey_id ) {
					$invite            = \Rondo\Surveys\Surveys::read( $survey_invite['id'], \Rondo\Surveys\Surveys::INVITE );
					$invite['status']  = 'sent';
					$invite['sent_at'] = gmdate( 'c' );
					\Rondo\Surveys\Surveys::write( \Rondo\Surveys\Surveys::INVITE, $invite, $invite['id'], $survey_id );
				}
				);
		}
		do_action( 'rondo_shift_email_sent', $shift_id, $person_id, $delivery );
		return true;
	}

	/** Link only already-public instructions attached to this task type. */
	private function instruction_links_html( int $type_id ): string {
		$links = [];
		foreach ( get_posts(
			[
				'post_type'        => 'taakuitleg',
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'orderby'          => 'title',
				'order'            => 'ASC',
				// Same public visibility as the /uitleg page, including in cron.
				'suppress_filters' => true,
			]
		) as $instruction ) {
			$types = array_map( 'intval', (array) Fields::get_for_post( $instruction->ID, 'dienst_types' ) );
			if ( ! in_array( $type_id, $types, true ) || $instruction->post_name === '' || $instruction->post_password !== '' ) {
				continue;
			}
			$links[] = sprintf( '<li><a href="%s">%s</a></li>', esc_url( PublicTaakuitlegPage::get_public_url( $instruction->post_name ) ), esc_html( PostTitle::plain( $instruction->ID ) ) );
		}
		return $links ? '<h2>Taakuitleg</h2><p>Lees voor je dienst de uitleg:</p><ul>' . implode( '', $links ) . '</ul>' : '';
	}

	private function template_variables(
		int $type_id,
		int $person_id,
		array $assigned,
		\DateTimeImmutable $start,
		\DateTimeImmutable $end
	): array {
		$name = GuardianAccountService::greeting_name_for_person( $person_id );

		$fellow_names = [];
		foreach ( $assigned as $assigned_person_id ) {
			if ( (int) $assigned_person_id === $person_id || get_post_type( $assigned_person_id ) !== 'person' ) {
				continue;
			}
			$fellow_names[] = GuardianAccountService::display_name_for_person( (int) $assigned_person_id );
		}

		return [
			'naam'              => $name,
			'dienst'            => PostTitle::plain( $type_id ),
			'datum'             => $this->format_dutch_date( $start ),
			'tijd'              => wp_date( 'H:i', $start->getTimestamp(), wp_timezone() ),
			'eindtijd'          => wp_date( 'H:i', $end->getTimestamp(), wp_timezone() ),
			'medevrijwilligers' => empty( $fellow_names ) ? 'nog niemand anders' : implode( ', ', $fellow_names ),
		];
	}

	private function substitute_variables( string $template, array $vars ): string {
		foreach ( $vars as $key => $value ) {
			$template = str_replace( '{' . $key . '}', (string) $value, $template );
		}
		return $template;
	}

	private function get_person_email( int $person_id ): ?string {
		return \Rondo\People\CommunicationPolicy::primary_email( $person_id );
	}

	/** @return int[] Existing person post IDs assigned to a shift. */
	private function valid_assigned_person_ids( int $shift_id ): array {
		$person_ids = ShiftAssignments::person_ids( $shift_id );

		return array_values(
			array_filter(
				$person_ids,
				static fn ( int $person_id ): bool => get_post_type( $person_id ) === 'person'
			)
		);
	}

	private static function signup_confirmation_queue_key( int $person_id ): string {
		return self::SIGNUP_CONFIRMATION_QUEUE_PREFIX . $person_id;
	}

	private static function schedule_signup_confirmation( int $person_id, int $delay ): void {
		$args = [ $person_id ];
		if ( wp_next_scheduled( self::SIGNUP_CONFIRMATION_CRON_HOOK, $args ) === false ) {
			wp_schedule_single_event( time() + $delay, self::SIGNUP_CONFIRMATION_CRON_HOOK, $args );
		}
	}

	/**
	 * @return array<int, array{id: int, title: string, start: \DateTimeImmutable, end: \DateTimeImmutable}>
	 */
	private function pending_signup_confirmations( int $person_id ): array {
		$queue_key = self::signup_confirmation_queue_key( $person_id );
		$query     = new \WP_Query(
			[
				'post_type'        => 'dienst_shift',
				'post_status'      => 'publish',
				'posts_per_page'   => 100,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'fields'           => 'ids',
				'meta_query'       => [
					[
						'key'     => $queue_key,
						'compare' => 'EXISTS',
					],
				],
			]
		);

		$shifts = [];
		foreach ( $query->posts as $shift_id ) {
			$shift_id = (int) $shift_id;
			$status   = (string) get_post_meta( $shift_id, 'status', true );
			$assigned = ShiftAssignments::person_ids( $shift_id );
			$start    = $this->parse_datetime( (string) get_post_meta( $shift_id, 'start_datetime', true ) );
			$end      = $this->parse_datetime( (string) get_post_meta( $shift_id, 'end_datetime', true ) );
			$type_id  = (int) get_post_meta( $shift_id, 'dienst_type_id', true );

			if ( ! in_array( $status, [ 'open', 'vol' ], true ) || ! in_array( $person_id, $assigned, true ) || ! $start || ! $end || get_post_type( $type_id ) !== 'dienst_type' ) {
				delete_post_meta( $shift_id, $queue_key );
				continue;
			}

			$shifts[] = [
				'id'    => $shift_id,
				'title' => PostTitle::plain( $type_id ),
				'start' => $start,
				'end'   => $end,
			];
		}

		usort(
			$shifts,
			static fn( array $left, array $right ): int => $left['start']->getTimestamp() <=> $right['start']->getTimestamp()
		);

		return $shifts;
	}

	private function clear_signup_confirmation_queue( int $person_id, array $shifts ): void {
		foreach ( $shifts as $shift ) {
			delete_post_meta( $shift['id'], self::signup_confirmation_queue_key( $person_id ) );
		}
	}

	/**
	 * @param array<int, array{id: int, title: string, start: \DateTimeImmutable, end: \DateTimeImmutable}> $shifts Shift data.
	 */
	private function create_signup_calendar_attachment( int $person_id, array $shifts ): ?string {
		$calendar = self::build_signup_calendar( $person_id, $shifts );
		$dir      = trailingslashit( get_temp_dir() ) . 'rondo-shift-confirmations';
		if ( ! wp_mkdir_p( $dir ) ) {
			return null;
		}

		$path = trailingslashit( $dir ) . 'inschrijftaken-' . $person_id . '-' . wp_generate_uuid4() . '.ics';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary calendar attachment.
		if ( file_put_contents( $path, $calendar ) === false ) {
			return null;
		}

		return $path;
	}

	/**
	 * @param array<int, array{id: int, title: string, start: \DateTimeImmutable, end: \DateTimeImmutable}> $shifts Shift data.
	 */
	public static function build_signup_calendar( int $person_id, array $shifts ): string {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host  = $host !== '' ? $host : 'rondo.club';
		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Rondo Club//Vrijwilligerstaken//NL',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::escape_ical_text( get_bloginfo( 'name' ) . ' inschrijftaken' ),
			'X-WR-TIMEZONE:' . self::CALENDAR_TIMEZONE,
			'BEGIN:VTIMEZONE',
			'TZID:' . self::CALENDAR_TIMEZONE,
			'X-LIC-LOCATION:' . self::CALENDAR_TIMEZONE,
			'BEGIN:DAYLIGHT',
			'TZOFFSETFROM:+0100',
			'TZOFFSETTO:+0200',
			'TZNAME:CEST',
			'DTSTART:19700329T020000',
			'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU',
			'END:DAYLIGHT',
			'BEGIN:STANDARD',
			'TZOFFSETFROM:+0200',
			'TZOFFSETTO:+0100',
			'TZNAME:CET',
			'DTSTART:19701025T030000',
			'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU',
			'END:STANDARD',
			'END:VTIMEZONE',
		];
		$url   = home_url( '/vrijwillig' );

		foreach ( $shifts as $shift ) {
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:rondo-shift-' . $shift['id'] . '-' . $person_id . '@' . $host;
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
			$lines[] = 'DTSTART;TZID=' . self::CALENDAR_TIMEZONE . ':' . $shift['start']->format( 'Ymd\THis' );
			$lines[] = 'DTEND;TZID=' . self::CALENDAR_TIMEZONE . ':' . $shift['end']->format( 'Ymd\THis' );
			$lines[] = 'SUMMARY:' . self::escape_ical_text( $shift['title'] );
			$lines[] = 'DESCRIPTION:' . self::escape_ical_text( 'Bekijk je inschrijftaken in Rondo: ' . $url );
			$lines[] = 'URL:' . $url;
			$lines[] = 'STATUS:CONFIRMED';
			$lines[] = 'TRANSP:OPAQUE';
			$lines[] = 'END:VEVENT';
		}

		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( [ self::class, 'fold_ical_line' ], $lines ) ) . "\r\n";
	}

	private static function escape_ical_text( string $value ): string {
		return str_replace(
			[ '\\', "\r\n", "\r", "\n", ',', ';' ],
			[ '\\\\', '\\n', '\\n', '\\n', '\\,', '\\;' ],
			$value
		);
	}

	private function format_dutch_date( \DateTimeImmutable $date, bool $include_weekday = true ): string {
		$parts = [];
		if ( $include_weekday ) {
			$parts[] = self::DUTCH_WEEKDAYS[ (int) $date->format( 'N' ) ];
		}
		$parts[] = $date->format( 'j' );
		$parts[] = self::DUTCH_MONTHS[ (int) $date->format( 'n' ) ];
		$parts[] = $date->format( 'Y' );
		return implode( ' ', $parts );
	}

	private static function fold_ical_line( string $line ): string {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}

		$characters = preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY );
		if ( $characters === false ) {
			$characters = str_split( $line );
		}

		$segments = [];
		$current  = '';
		foreach ( $characters as $character ) {
			$limit = empty( $segments ) ? 75 : 74;
			if ( $current !== '' && strlen( $current . $character ) > $limit ) {
				$segments[] = $current;
				$current    = $character;
				continue;
			}
			$current .= $character;
		}
		if ( $current !== '' ) {
			$segments[] = $current;
		}

		return implode( "\r\n ", $segments );
	}

	private function is_due( \DateTimeImmutable $now, \DateTimeImmutable $send_at ): bool {
		$elapsed = $now->getTimestamp() - $send_at->getTimestamp();
		return $elapsed >= 0 && $elapsed < self::DELIVERY_WINDOW_SECONDS;
	}

	private function parse_datetime( string $value ): ?\DateTimeImmutable {
		if ( $value === '' ) {
			return null;
		}
		try {
			return new \DateTimeImmutable( $value, wp_timezone() );
		} catch ( \Exception $exception ) {
			return null;
		}
	}
}
