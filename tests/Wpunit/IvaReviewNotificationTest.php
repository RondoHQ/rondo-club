<?php

namespace Tests\Wpunit;

use Rondo\Collaboration\CommentTypes;
use Rondo\Core\UserRoles;
use Rondo\Fields\Fields;
use Rondo\REST\Volunteer;
use Rondo\Users\UserProvisioning;
use Rondo\Volunteer\IvaReviewNotificationEmailSender;
use Tests\Support\RondoTestCase;

class IvaReviewNotificationTest extends RondoTestCase {

	/** @var array<int, array<string, mixed>> */
	private array $sent_mail = [];

	protected function set_up(): void {
		parent::set_up();

		add_filter(
			'pre_wp_mail',
			function ( $short_circuit, $atts ) {
				$this->sent_mail[] = $atts;
				return true;
			},
			10,
			2
		);
	}

	public function test_upload_notification_reaches_each_unique_iva_approver_address(): void {
		$person_id = $this->createPerson( [ 'post_title' => 'Xander Notté' ] );

		$this->create_approver( 'approver-one@example.invalid', 'beheer@example.com' );
		$this->create_approver( 'approver-two@example.invalid', 'beheer@example.com' );

		$regular_user = self::factory()->user->create( [ 'user_email' => 'regular@example.com' ] );
		update_user_meta( $regular_user, UserProvisioning::META_CONTACT_EMAIL, 'regular@example.com' );

		$result = ( new IvaReviewNotificationEmailSender() )->send( $person_id );

		$manager_messages = array_values(
			array_filter(
				$this->sent_mail,
				fn( array $mail ): bool => in_array( 'beheer@example.com', (array) $mail['to'], true )
			)
		);
		$regular_messages = array_values(
			array_filter(
				$this->sent_mail,
				fn( array $mail ): bool => in_array( 'regular@example.com', (array) $mail['to'], true )
			)
		);

		$this->assertSame( 'sent', $result['status'] );
		$this->assertCount( 1, $manager_messages, 'Shared approver addresses must receive only one message.' );
		$this->assertCount( 0, $regular_messages, 'Users without IVA approval rights must not be notified.' );
		$this->assertSame( 'Nieuw bewijs verantwoord alcohol schenken van Xander Notté', $manager_messages[0]['subject'] );
		$this->assertStringContainsString( 'Bekijk en keur goed', $manager_messages[0]['message'] );
		$this->assertStringContainsString(
			esc_url( home_url( '/vrijwilligers/iva?review=' . $person_id ) ),
			$manager_messages[0]['message']
		);

		$email_logs  = get_comments(
			[
				'post_id' => $person_id,
				'type'    => CommentTypes::TYPE_EMAIL,
				'status'  => 'approve',
			]
		);
		$review_logs = array_filter(
			$email_logs,
			fn( $comment ): bool => get_comment_meta( $comment->comment_ID, 'email_template_type', true ) === 'iva_review_requested'
		);
		$this->assertNotEmpty( $review_logs );
	}

	public function test_a_resubmitted_upload_does_not_notify_the_approvers_again(): void {
		$person_id = $this->createPerson( [ 'post_title' => 'Jorrit Rutten' ] );
		$this->create_approver( 'approver-throttle@example.invalid', 'throttle@example.com' );

		$sender = new IvaReviewNotificationEmailSender();

		$this->assertSame( 'sent', $sender->send( $person_id )['status'] );

		// Reproduces the reported behaviour: four uploads inside four seconds,
		// each of which used to mail every approver.
		$repeats = [ $sender->send( $person_id ), $sender->send( $person_id ), $sender->send( $person_id ) ];
		foreach ( $repeats as $repeat ) {
			$this->assertSame( 'throttled', $repeat['status'] );
			$this->assertSame( 0, $repeat['sent'] );
		}

		$this->assertSame(
			1,
			$this->messages_to( 'throttle@example.com' ),
			'A resubmit within the throttle window must not send another mail.'
		);
	}

	public function test_a_later_upload_notifies_the_approvers_again(): void {
		$person_id = $this->createPerson( [ 'post_title' => 'Hans Velvis' ] );
		$this->create_approver( 'approver-later@example.invalid', 'later@example.com' );

		$sender = new IvaReviewNotificationEmailSender();
		$this->assertSame( 'sent', $sender->send( $person_id )['status'] );

		// An approver asked for a better scan and the member uploads again the
		// next day — that has to reach them.
		update_post_meta(
			$person_id,
			IvaReviewNotificationEmailSender::META_NOTIFIED_AT,
			time() - ( IvaReviewNotificationEmailSender::THROTTLE_SECONDS + 60 )
		);

		$this->assertSame( 'sent', $sender->send( $person_id )['status'] );
		$this->assertSame( 2, $this->messages_to( 'later@example.com' ) );
	}

	public function test_a_failed_send_does_not_suppress_the_next_attempt(): void {
		$person_id = $this->createPerson( [ 'post_title' => 'Bart Schraven' ] );
		$this->create_approver( 'approver-failed@example.invalid', 'failed@example.com' );

		// Priority 20 so this runs after the recorder in set_up() and has the
		// final say over what wp_mail() returns.
		$fail   = fn() => false;
		add_filter( 'pre_wp_mail', $fail, 20 );
		$result = ( new IvaReviewNotificationEmailSender() )->send( $person_id );
		remove_filter( 'pre_wp_mail', $fail, 20 );

		$this->assertSame( 'send_failed', $result['status'] );
		$this->assertSame(
			'',
			get_post_meta( $person_id, IvaReviewNotificationEmailSender::META_NOTIFIED_AT, true ),
			'A send that reached nobody must not leave a stamp that blocks the retry.'
		);

		$this->assertSame( 'sent', ( new IvaReviewNotificationEmailSender() )->send( $person_id )['status'] );
	}

	public function test_an_upload_queues_one_event_and_mails_nobody_yet(): void {
		$person_id = $this->person_with_certificate();
		$this->create_approver( 'approver-queue@example.invalid', 'queue@example.com' );

		$sender = new IvaReviewNotificationEmailSender();
		$this->assertSame( 'queued', $sender->queue( $person_id )['status'] );
		$this->assertSame( 'queued', $sender->queue( $person_id )['status'] );

		$this->assertCount( 0, $this->sent_mail );
		$this->assertSame( 1, $this->waiting_events( $person_id ) );
	}

	public function test_cron_mails_a_pending_certificate_once_and_logs_the_uploader(): void {
		$uploader = $this->createRondoUser();
		wp_set_current_user( $uploader );
		$person_id = $this->person_with_certificate();
		$this->create_approver( 'approver-cron@example.invalid', 'cron@example.com' );
		( new IvaReviewNotificationEmailSender() )->queue( $person_id );

		wp_set_current_user( 0 );
		$this->run_cron( $person_id );
		$this->run_cron( $person_id );

		$this->assertSame( 1, $this->messages_to( 'cron@example.com' ) );
		$logs = get_comments(
			[
				'post_id' => $person_id,
				'type'    => CommentTypes::TYPE_EMAIL,
			]
		);
		$this->assertNotEmpty( $logs );
		foreach ( $logs as $log ) {
			$this->assertSame( $uploader, (int) $log->user_id );
		}
	}

	public function test_an_upload_after_the_mail_follows_the_throttle_at_upload_time(): void {
		$person_id = $this->person_with_certificate();
		$this->create_approver( 'approver-again@example.invalid', 'again@example.com' );
		$sender = new IvaReviewNotificationEmailSender();
		$sender->queue( $person_id );
		$this->run_cron( $person_id );

		$this->assertSame( 'throttled', $sender->queue( $person_id )['status'] );
		$this->assertSame( 0, $this->waiting_events( $person_id ), 'A resubmit must not be mailed by a later cron run.' );

		update_post_meta( $person_id, IvaReviewNotificationEmailSender::META_NOTIFIED_AT, time() - IvaReviewNotificationEmailSender::THROTTLE_SECONDS - 60 );
		$this->assertSame( 'queued', $sender->queue( $person_id )['status'] );
		$this->run_cron( $person_id );
		$this->assertSame( 2, $this->messages_to( 'again@example.com' ) );
	}

	/** @dataProvider changes_before_cron */
	public function test_cron_mails_nobody_when_there_is_nothing_left_to_review( callable $change ): void {
		$person_id = $this->person_with_certificate();
		$this->create_approver( 'approver-stale@example.invalid', 'stale@example.com' );
		( new IvaReviewNotificationEmailSender() )->queue( $person_id );

		$change( $person_id );
		$this->sent_mail = [];
		$this->run_cron( $person_id );

		$this->assertCount( 0, $this->sent_mail );
	}

	public static function changes_before_cron(): array {
		return [
			'approved'            => [ static fn( int $id ) => Fields::update_for_post( $id, 'iva_approved', 1 ) ],
			'certificate cleared' => [ static fn( int $id ) => Fields::update_for_post( $id, 'iva_certificaat', null ) ],
			'certificate deleted' => [ static fn( int $id ) => wp_delete_attachment( (int) get_post_meta( $id, 'iva-certificaat', true ), true ) ],
			'person trashed'      => [ static fn( int $id ) => wp_trash_post( $id ) ],
			'person deleted'      => [ static fn( int $id ) => wp_delete_post( $id, true ) ],
		];
	}

	public function test_a_decision_by_an_approver_cancels_the_waiting_mail(): void {
		$person_id = $this->person_with_certificate();
		$this->create_approver( 'approver-decided@example.invalid', 'decided@example.com' );

		// Withdrawing leaves the certificate pending, so the status alone cannot stop the mail.
		foreach ( [ true, false ] as $approve ) {
			( new IvaReviewNotificationEmailSender() )->queue( $person_id );
			$request = new \WP_REST_Request( 'POST', '/rondo/v1/iva/' . $person_id . '/approve' );
			$request->set_param( 'person_id', $person_id );
			$request->set_param( 'approve', $approve );
			( new Volunteer() )->approve_iva( $request );
			$this->assertSame( 0, $this->waiting_events( $person_id ) );
		}
		$this->run_cron( $person_id );

		$this->assertSame( 0, $this->messages_to( 'decided@example.com' ) );
	}

	public function test_a_failed_schedule_mails_directly(): void {
		$person_id = $this->person_with_certificate();
		$this->create_approver( 'approver-direct@example.invalid', 'direct@example.com' );

		add_filter( 'pre_schedule_event', '__return_false' );
		$result = ( new IvaReviewNotificationEmailSender() )->queue( $person_id );
		remove_filter( 'pre_schedule_event', '__return_false' );

		$this->assertSame( 'sent', $result['status'] );
		$this->assertSame( 1, $this->messages_to( 'direct@example.com' ) );
	}

	private function person_with_certificate(): int {
		$person_id = $this->createPerson();
		$file_id   = wp_insert_attachment(
			[
				'post_mime_type' => 'image/png',
				'post_title'     => 'Bewijs',
				'post_status'    => 'private',
				'post_parent'    => $person_id,
			]
		);
		Fields::update_for_post( $person_id, 'iva_certificaat', $file_id );
		Fields::update_for_post( $person_id, 'datum_iva', gmdate( 'Y-m-d' ) );
		Fields::update_for_post( $person_id, 'iva_approved', 0 );

		return $person_id;
	}

	/** Run every waiting event for this person the way wp-cron.php does. */
	private function run_cron( int $person_id ): void {
		foreach ( _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks[ IvaReviewNotificationEmailSender::HOOK ] ?? [] as $event ) {
				if ( $event['args'] === [ $person_id ] ) {
					wp_unschedule_event( $timestamp, IvaReviewNotificationEmailSender::HOOK, $event['args'] );
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
					do_action_ref_array( IvaReviewNotificationEmailSender::HOOK, $event['args'] );
				}
			}
		}
	}

	private function waiting_events( int $person_id ): int {
		$count = 0;
		foreach ( _get_cron_array() as $hooks ) {
			foreach ( $hooks[ IvaReviewNotificationEmailSender::HOOK ] ?? [] as $event ) {
				$count += (int) ( $event['args'] === [ $person_id ] );
			}
		}
		return $count;
	}

	private function messages_to( string $email ): int {
		return count(
			array_filter(
				$this->sent_mail,
				fn( array $mail ): bool => in_array( $email, (array) $mail['to'], true )
			)
		);
	}

	private function create_approver( string $user_email, string $contact_email ): int {
		$user_id = self::factory()->user->create( [ 'user_email' => $user_email ] );
		$user    = get_userdata( $user_id );
		$user->add_cap( UserRoles::IVA_APPROVE_CAPABILITY );
		update_user_meta( $user_id, UserProvisioning::META_CONTACT_EMAIL, $contact_email );

		return $user_id;
	}
}
