<?php

namespace Tests\Wpunit;

use Rondo\Fields\Fields;
use Rondo\Finance\InstallmentEmailSender;
use Rondo\Finance\InstallmentPaymentService;
use Rondo\Finance\InvoiceReminderScheduler;
use Rondo\Finance\InvoiceReminderSender;
use Rondo\Finance\MolliePayment;
use Rondo\Finance\MolliePaymentLinks;
use Rondo\Finance\MollieWebhook;
use Rondo\Finance\PublicPaymentPage;
use Rondo\REST\Invoices;
use Tests\Support\FakeMollie;
use Tests\Support\RondoTestCase;
use WP_REST_Request;

/** An invoice becomes paid only by the right amount, once, and every received payment stays traceable. */
class MolliePaymentFlowTest extends RondoTestCase {

	private const QUARTERLY = [
		1 => [
			'amount'    => 40.0,
			'admin_fee' => 1.0,
			'due_date'  => '2099-10-01',
		],
		2 => [
			'amount'    => 40.0,
			'admin_fee' => 1.0,
			'due_date'  => '2099-11-01',
		],
		3 => [
			'amount'    => 40.0,
			'admin_fee' => 1.0,
			'due_date'  => '2099-12-01',
		],
	];

	private const FULL = [
		1 => [
			'amount'    => 120.0,
			'admin_fee' => 0.0,
		],
	];

	private FakeMollie $mollie;

	private \WP_REST_Server $server;

	protected function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->mollie = FakeMollie::install();
		$this->server = $this->bootRestControllers( [ Invoices::class, MollieWebhook::class ] );
	}

	private function invoice( string $type = 'membership', string $status = 'sent' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'   => 'rondo_invoice',
				'post_status' => 'rondo_' . $status,
			]
		);
		Fields::update_for_post( $id, 'invoice_number', '2026C' . $id );
		Fields::update_for_post( $id, 'invoice_type', $type );
		Fields::update_for_post( $id, 'status', $status );
		Fields::update_for_post( $id, 'total_amount', 120.0 );
		update_post_meta( $id, '_payment_account_id', 'account' );
		if ( $type === 'membership' ) {
			update_post_meta( $id, '_payment_token', 'token' . $id );
		}
		return $id;
	}

	private function dispatch( string $method, string $route, array $params = [] ): \WP_REST_Response {
		$request = new WP_REST_Request( $method, '/rondo/v1' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $this->server->dispatch( $request );
	}

	private function webhook( string $link ): int {
		return $this->dispatch( 'POST', '/mollie/webhook', [ 'id' => $link ] )->get_status();
	}

	private function link( int $invoice, int $n ): string {
		return (string) get_post_meta( $invoice, '_installment_' . $n . '_mollie_payment_id', true );
	}

	private function installment_status( int $invoice, int $n ): string {
		return (string) get_post_meta( $invoice, '_installment_' . $n . '_status', true );
	}

	private function reasons( int $invoice ): array {
		return array_values( array_column( MolliePaymentLinks::reviews( $invoice ), 'reason' ) );
	}

	public function test_installments_are_paid_one_by_one_and_complete_the_invoice(): void {
		$id = $this->invoice();
		PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY );
		foreach ( [ 1, 2, 3 ] as $n ) {
			$link = $this->link( $id, $n );
			$this->assertNotSame( '', $link );
			$this->assertSame( '41.00', $this->mollie->links[ $link ]['amount']['value'] );
			$this->mollie->pay( $link );
			$this->assertSame( 200, $this->webhook( $link ) );
			$this->assertSame( 200, $this->webhook( $link ) );
			$this->assertSame( 'betaald', $this->installment_status( $id, $n ) );
			$this->assertSame( $n === 3 ? 'rondo_paid' : 'rondo_sent', get_post_status( $id ) );
		}
		$this->assertSame( [], $this->reasons( $id ) );
		$this->assertCount( 3, $this->mollie->links );
	}

	public function test_installment_link_never_pays_the_whole_invoice_after_switching_plans(): void {
		$id = $this->invoice();
		PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY );
		$old = $this->link( $id, 1 );
		PublicPaymentPage::start_plan( $id, 'full', self::FULL );
		$new = $this->link( $id, 1 );

		$this->assertSame( [ $new ], $this->mollie->payable() );

		// Mollie completes a checkout that was already open when the link was archived.
		$this->mollie->pay( $old );
		$this->assertSame( 200, $this->webhook( $old ) );
		$this->assertSame( 'rondo_sent', get_post_status( $id ) );
		$this->assertSame( 'pending', $this->installment_status( $id, 1 ) );
		$this->assertSame( [ 'amount' ], $this->reasons( $id ) );
	}

	public function test_submitting_the_same_plan_twice_uses_one_link(): void {
		$id    = $this->invoice();
		$first = PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY );
		$this->assertStringContainsString( 'https://paymentlink.mollie.com/', $first );
		$this->assertSame( $first, PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY ) );
		$this->assertCount( 1, $this->mollie->links );
	}

	public function test_plan_cannot_change_after_a_payment_whose_webhook_is_missing(): void {
		$id = $this->invoice();
		PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY );
		$this->mollie->pay( $this->link( $id, 1 ) );

		$this->assertTrue( PublicPaymentPage::start_plan( $id, 'full', self::FULL ) );
		$this->assertSame( 'quarterly_3', get_post_meta( $id, '_installment_plan', true ) );
		$this->assertSame( 'betaald', $this->installment_status( $id, 1 ) );
	}

	public function test_plan_stays_when_its_link_cannot_be_closed(): void {
		$id = $this->invoice();
		PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY );
		$link               = $this->link( $id, 1 );
		$this->mollie->down = true;

		$this->assertWPError( PublicPaymentPage::start_plan( $id, 'full', self::FULL ) );
		$this->assertSame( 'quarterly_3', get_post_meta( $id, '_installment_plan', true ) );
		$this->assertSame( $link, $this->link( $id, 1 ) );
	}

	public function test_second_payment_for_a_paid_invoice_is_reported(): void {
		$id = $this->invoice( 'manual' );
		( new MolliePayment() )->create_payment_link( $id );
		$link = get_post_meta( $id, '_mollie_payment_link_id', true );
		$this->mollie->pay( $link );
		$this->webhook( $link );
		$this->assertSame( 'rondo_paid', get_post_status( $id ) );

		$extra = $this->mollie->add( 'pl_extra', '120.00', true );
		MolliePaymentLinks::remember( $id, $extra, 0, 120, 'account' );
		$this->webhook( $extra );
		$this->webhook( $extra );
		$this->assertSame( [ 'duplicate' ], $this->reasons( $id ) );
	}

	public function test_full_payment_on_top_of_a_paid_installment_is_reported_as_surplus(): void {
		$id = $this->invoice();
		PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY );
		$this->mollie->pay( $this->link( $id, 1 ) );
		$this->webhook( $this->link( $id, 1 ) );

		$full = $this->mollie->add( 'pl_full', '120.00', true );
		MolliePaymentLinks::remember( $id, $full, 0, 120, 'account' );
		$this->webhook( $full );
		$this->assertSame( 'rondo_paid', get_post_status( $id ) );
		$this->assertSame( [ 'surplus' ], $this->reasons( $id ) );
	}

	public function test_payment_in_another_currency_is_not_applied(): void {
		$id = $this->invoice( 'manual' );
		( new MolliePayment() )->create_payment_link( $id );
		$link = get_post_meta( $id, '_mollie_payment_link_id', true );
		$this->mollie->pay( $link );
		$this->mollie->links[ $link ]['amount']['currency'] = 'JPY';
		$this->webhook( $link );
		$this->assertSame( 'rondo_sent', get_post_status( $id ) );
		$this->assertSame( [ 'amount' ], $this->reasons( $id ) );
	}

	public function test_links_from_before_this_version_still_settle(): void {
		$direct = $this->invoice( 'manual' );
		update_post_meta( $direct, '_mollie_payment_link_id', $this->mollie->add( 'pl_old1', '120.00', true ) );
		$installment = $this->invoice();
		update_post_meta( $installment, '_installment_plan', 'quarterly_3' );
		update_post_meta( $installment, '_installment_count', 3 );
		update_post_meta( $installment, '_installment_1_amount', 40 );
		update_post_meta( $installment, '_installment_1_admin_fee', 1 );
		update_post_meta( $installment, '_installment_1_status', 'sent' );
		update_post_meta( $installment, '_installment_1_mollie_payment_id', $this->mollie->add( 'pl_old2', '41.00', true ) );
		update_post_meta( $installment, '_mollie_pid_pl_old2', 1 );

		$this->webhook( 'pl_old1' );
		$this->webhook( 'pl_old2' );
		$this->assertSame( 'rondo_paid', get_post_status( $direct ) );
		$this->assertSame( 'betaald', $this->installment_status( $installment, 1 ) );
		$this->assertSame( [], $this->reasons( $direct ) + $this->reasons( $installment ) );
	}

	public function test_webhook_asks_mollie_to_retry_only_when_the_payment_could_not_be_checked(): void {
		$id = $this->invoice( 'manual' );
		( new MolliePayment() )->create_payment_link( $id );
		$link = get_post_meta( $id, '_mollie_payment_link_id', true );

		$this->assertSame( 200, $this->webhook( 'pl_unknown' ) );
		$this->assertSame( 200, $this->webhook( $link ) );
		$this->mollie->down = true;
		$this->assertSame( 503, $this->webhook( $link ) );
	}

	public function test_changed_amount_replaces_the_direct_link(): void {
		$id    = $this->invoice( 'manual', 'draft' );
		$first = ( new MolliePayment() )->create_payment_link( $id );
		$this->assertSame( $first, ( new MolliePayment() )->create_payment_link( $id ) );

		Fields::update_for_post( $id, 'total_amount', 150.0 );
		$this->assertNotSame( $first, ( new MolliePayment() )->create_payment_link( $id ) );
		$this->assertCount( 1, $this->mollie->payable() );
		$this->assertSame( '150.00', $this->mollie->links[ $this->mollie->payable()[0] ]['amount']['value'] );
	}

	public function test_marking_an_invoice_paid_by_hand_closes_its_link(): void {
		$id = $this->invoice( 'manual' );
		( new MolliePayment() )->create_payment_link( $id );
		$response = $this->dispatch( 'POST', '/invoices/' . $id . '/status', [ 'status' => 'paid' ] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [], $this->mollie->payable() );
	}

	public function test_deleting_a_draft_closes_its_link(): void {
		$id = $this->invoice( 'manual', 'draft' );
		( new MolliePayment() )->create_payment_link( $id );
		$request = new WP_REST_Request( 'DELETE' );
		$request->set_param( 'id', $id );
		$this->assertNotWPError( ( new Invoices() )->delete_invoice( $request ) );
		$this->assertSame( [], $this->mollie->payable() );
		$this->assertNull( get_post( $id ) );
	}

	public function test_new_link_for_a_membership_invoice_keeps_the_payment_page(): void {
		$id = $this->invoice();
		PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY );
		$this->mollie->pay( $this->link( $id, 1 ) );
		$this->webhook( $this->link( $id, 1 ) );

		$url = ( new \ReflectionMethod( Invoices::class, 'replace_payment_link' ) )->invoke( new Invoices(), $id );
		$this->assertSame( home_url( '/betaling/token' . $id ), $url );

		update_post_meta( $id, '_disable_installments', '1' );
		$result = ( new \ReflectionMethod( Invoices::class, 'replace_payment_link' ) )->invoke( new Invoices(), $id );
		$this->assertWPError( $result );
		$this->assertSame( 'installment_paid', $result->get_error_code() );
	}

	public function test_no_reminder_for_a_payment_that_rondo_missed(): void {
		$id = $this->invoice( 'manual' );
		( new MolliePayment() )->create_payment_link( $id );
		Fields::update_for_post( $id, 'sent_date', gmdate( 'Ymd', time() - 20 * DAY_IN_SECONDS ) );
		$run = static fn() => ( new \ReflectionMethod( InvoiceReminderScheduler::class, 'process_invoices' ) )->invoke( new InvoiceReminderScheduler() );

		$this->mollie->down = true;
		$run();
		$this->assertSame( '', get_post_meta( $id, '_invoice_reminder_1_sent_at', true ) );

		$this->mollie->down = false;
		$this->mollie->pay( get_post_meta( $id, '_mollie_payment_link_id', true ) );
		$run();
		$this->assertSame( '', get_post_meta( $id, '_invoice_reminder_1_sent_at', true ) );
		$this->assertSame( 'rondo_paid', get_post_status( $id ) );
	}

	public function test_paid_installment_is_not_mailed_or_reopened(): void {
		$id = $this->invoice();
		PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY );
		$this->mollie->pay( $this->link( $id, 1 ) );

		$this->assertWPError( InstallmentEmailSender::send_installment_email( $id, 1 ) );
		$this->assertSame( 'betaald', $this->installment_status( $id, 1 ) );
		$this->assertWPError( InstallmentPaymentService::create_payment( $id, 1 ) );
	}

	public function test_reported_payment_pauses_installment_mail_until_it_is_dealt_with(): void {
		$id = $this->invoice();
		PublicPaymentPage::start_plan( $id, 'quarterly_3', self::QUARTERLY );
		MolliePaymentLinks::add_review(
			$id,
			'pl_x',
			(object) [
				'amount' => (object) [
					'currency' => 'EUR',
					'value'    => '10.00',
				],
			],
			'amount'
			);

		$result = InstallmentEmailSender::send_installment_email( $id, 1 );
		$this->assertSame( 'payment_review', $result->get_error_code() );
		$detail = $this->dispatch( 'GET', '/invoices/' . $id )->get_data();
		$this->assertSame( 10.0, (float) $detail['payment_reviews'][0]['amount'] );

		$closed = $this->dispatch( 'POST', '/invoices/' . $id . '/close-payment-reviews' );
		$this->assertSame( 200, $closed->get_status() );
		$this->assertSame( [], $closed->get_data()['payment_reviews'] );
		$result = InstallmentEmailSender::send_installment_email( $id, 1 );
		$this->assertNotSame( 'payment_review', is_wp_error( $result ) ? $result->get_error_code() : '' );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertSame( 403, $this->dispatch( 'POST', '/invoices/' . $id . '/close-payment-reviews' )->get_status() );
	}

	/** A plan as the previous version left it: installment 2 was mailed with link A and then with link B. */
	private function legacy_plan( string $status, string $paid_at = '' ): int {
		$id = $this->invoice();
		update_post_meta( $id, '_installment_plan', 'quarterly_3' );
		update_post_meta( $id, '_installment_count', 3 );
		foreach ( self::QUARTERLY as $n => $values ) {
			foreach ( $values as $key => $value ) {
				update_post_meta( $id, '_installment_' . $n . '_' . $key, $value );
			}
			update_post_meta( $id, '_installment_' . $n . '_status', [ 'betaald', $status, 'pending' ][ $n - 1 ] );
		}
		update_post_meta( $id, '_mollie_pid_' . $this->mollie->add( 'pl_a', '41.00' ), 2 );
		update_post_meta( $id, '_mollie_pid_' . $this->mollie->add( 'pl_b', '41.00' ), 2 );
		update_post_meta( $id, '_installment_2_mollie_payment_id', 'pl_b' );
		if ( $paid_at !== '' ) {
			update_post_meta( $id, '_installment_2_mollie_paid_at', $paid_at );
		}
		return $id;
	}

	public function test_installment_paid_through_an_older_link_before_this_version_is_no_double_payment(): void {
		$id = $this->legacy_plan( 'betaald', '2026-11-12T08:00:07+00:00' );
		$this->mollie->pay( 'pl_a' );

		InstallmentEmailSender::send_installment_email( $id, 3 );
		$this->assertSame( [], $this->reasons( $id ) );
		$this->assertNotSame( '', $this->link( $id, 3 ) );
		$this->assertSame( [ $this->link( $id, 3 ) ], $this->mollie->payable() );

		// The other link was paid as well after all.
		$this->mollie->pay( 'pl_b' );
		$this->webhook( 'pl_b' );
		$this->assertSame( [ 'duplicate' ], $this->reasons( $id ) );
	}

	public function test_paying_one_of_two_old_links_closes_the_other(): void {
		$id = $this->legacy_plan( 'sent' );
		$this->mollie->pay( 'pl_a' );
		$this->webhook( 'pl_a' );
		$this->assertSame( 'betaald', $this->installment_status( $id, 2 ) );
		$this->assertSame( [ $this->link( $id, 3 ) ], $this->mollie->payable() );

		$this->mollie->pay( 'pl_b' );
		$this->webhook( 'pl_b' );
		$this->assertSame( [ 'duplicate' ], $this->reasons( $id ) );
	}

	public function test_old_payment_does_not_undo_marking_an_invoice_unpaid(): void {
		$id = $this->invoice( 'manual', 'paid' );
		update_post_meta( $id, '_mollie_payment_link_id', $this->mollie->add( 'pl_old', '120.00', true ) );
		update_post_meta( $id, '_mollie_paid_at', '2026-11-12T08:00:00+00:00' );
		$this->assertSame( 200, $this->dispatch( 'POST', '/invoices/' . $id . '/status', [ 'status' => 'sent' ] )->get_status() );

		$url = ( new \ReflectionMethod( Invoices::class, 'replace_payment_link' ) )->invoke( new Invoices(), $id );
		$this->assertNotWPError( $url );
		$this->assertSame( 'rondo_sent', get_post_status( $id ) );
		$new = get_post_meta( $id, '_mollie_payment_link_id', true );
		$this->assertNotSame( 'pl_old', $new );
		$this->mollie->pay( $new );
		$this->webhook( $new );
		$this->assertSame( 'rondo_paid', get_post_status( $id ) );
		$this->assertSame( [], $this->reasons( $id ) );
	}

	public function test_paid_plan_that_is_marked_unpaid_can_be_paid_again(): void {
		$id = $this->invoice();
		PublicPaymentPage::start_plan( $id, 'full', self::FULL );
		$this->mollie->pay( $this->link( $id, 1 ) );
		$this->webhook( $this->link( $id, 1 ) );
		$this->dispatch( 'POST', '/invoices/' . $id . '/status', [ 'status' => 'sent' ] );
		$this->assertSame( 'rondo_sent', get_post_status( $id ) );

		( new \ReflectionMethod( Invoices::class, 'replace_payment_link' ) )->invoke( new Invoices(), $id );
		$link = get_post_meta( $id, '_mollie_payment_link_id', true );
		$this->assertSame( [ $link ], $this->mollie->payable() );
		$this->mollie->pay( $link );
		$this->webhook( $link );
		$this->assertSame( 'rondo_paid', get_post_status( $id ) );
		$this->assertSame( [], $this->reasons( $id ) );
	}

	public function test_reminder_creates_a_link_when_the_previous_one_was_closed(): void {
		update_option( \Rondo\Finance\MollieConfig::OPTION_ACTIVE_PAYMENT_PROVIDER, 'mollie' );
		$id                 = $this->invoice( 'manual' );
		$this->mollie->down = true;
		$this->assertWPError( InvoiceReminderSender::send_reminder_1( $id ) );
		$this->assertSame( '', get_post_meta( $id, '_invoice_reminder_1_sent_at', true ) );

		$this->mollie->down = false;
		update_post_meta( $id, '_customer_name', 'Klant' );
		update_post_meta( $id, '_customer_email', 'klant@example.org' );
		add_filter( 'pre_wp_mail', '__return_true' );
		$this->assertTrue( InvoiceReminderSender::send_reminder_1( $id ) );
		$this->assertCount( 1, $this->mollie->payable() );
	}
}
