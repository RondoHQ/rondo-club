<?php
namespace Tests\Wpunit;

use Rondo\Fields\Fields;
use Rondo\Finance\FinanceServices;
use Rondo\Finance\MollieConfig;
use Rondo\REST\TicketEvents;
use Rondo\Tickets\EventCatalog;
use Rondo\Tickets\TicketDelivery;
use Rondo\Tickets\TicketPayment;
use Rondo\Tickets\TicketSales;
use Rondo\Tickets\TicketRetention;
use Tests\Support\RondoTestCase;

class TicketSalesTest extends RondoTestCase {
	private function event(): array {
		$accounts = FinanceServices::mollie()->normalize_accounts_for_storage(
			[
				[
					'id'             => 'test',
					'internal_name'  => 'Test',
					'account_holder' => 'Club',
					'iban'           => 'NL00TEST',
					'api_key'        => 'test_fake',
				],
			]
			);
		update_option( MollieConfig::OPTION_MOLLIE_ACCOUNTS, $accounts );
		$day   = gmdate( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );
		$row   = [
			'day'          => $day,
			'opens'        => '20:00',
			'closes'       => '20:00',
			'capacity'     => 14,
			'door'         => 2,
			'guests'       => 2,
			'lockers'      => 1,
			'locker_price' => 200,
		];
		$data  = [
			'title'       => 'AWC Lustrum',
			'slug'        => 'lustrum',
			'location'    => 'AWC',
			'account'     => 'test',
			'published'   => true,
			'contact'     => 'vragen@example.org',
			'sales_start' => '2020-01-02T10:00',
			'early_until' => $day . 'T18:00',
			'sessions'    => [
				[
					'code'    => 'vr',
					'name'    => 'Vrijdag',
					'early'   => 1250,
					'regular' => 1500,
				] + $row,
				[
					'code'    => 'za',
					'name'    => 'Zaterdag',
					'early'   => 1500,
					'regular' => 1750,
				] + $row,
			],
		];
		$event = EventCatalog::save( 0, $data );
		$this->assertNotWPError( $event );
		$this->assertTrue( $event['published'] );
		$this->assertSame( $day, $event['sessions'][0]['day'] );
		return $event;
	}

	private function cart( array $event ): array {
		return [
			'buyer'    => 'Testkoper',
			'email'    => 'koper@example.org',
			'revision' => $event['revision'],
			'items'    => [
				'vr' => [
					'entry'  => 2,
					'locker' => 1,
				],
				'za' => [
					'entry'  => 2,
					'locker' => 1,
				],
			],
			'total'    => 5900,
			'request'  => bin2hex( random_bytes( 16 ) ),
		];
	}

	public function test_catalog_is_private_and_draft_accepts_missing_information(): void {
		$server  = $this->bootRestControllers( [ TicketEvents::class ] );
		$request = new \WP_REST_Request( 'GET', '/rondo/v1/ticket-events' );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $server->dispatch( $request )->get_status() );
		$id   = self::factory()->user->create( [ 'role' => 'rondo_user' ] );
		$user = wp_set_current_user( $id );
		$this->assertSame( 403, $server->dispatch( $request )->get_status() );
		$user->add_cap( 'evenementenbeheer' );
		$this->assertSame( 200, $server->dispatch( $request )->get_status() );
		$input = [
			'title'    => 'Feest',
			'sessions' => [
				[
					'code'     => 'x',
					'name'     => 'Avond',
					'capacity' => '',
				],
			],
		];
		$draft = EventCatalog::save( 0, $input );
		$this->assertNotWPError( $draft );
		$this->assertFalse( $draft['published'] );
		$this->assertWPError( TicketSales::reserve( $draft['id'], [] ) );
		$this->assertWPError( EventCatalog::save( $draft['id'], [ 'published' => true ] + $draft ) );
		$this->assertWPError( EventCatalog::save( 0, $input ) );
		$this->assertFalse( get_post_type_object( EventCatalog::TYPE )->public );
	}

	public function test_prices_cutovers_extension_and_session_limits(): void {
		$event                       = $this->event();
		$event['sales_start']        = '2027-01-02T10:00';
		$event['early_until']        = '2027-01-31T23:59';
		$event['sessions'][0]['day'] = '2027-04-02';
		$event['sessions'][1]['day'] = '2027-04-03';
		$items                       = $this->cart( $event )['items'];
		$start                       = EventCatalog::instant( $event['sales_start'] );
		$end                         = EventCatalog::instant( '2027-02-01T00:00' );
		$this->assertWPError( TicketSales::quote( $event, $items, $start - 1 ) );
		$this->assertSame( 5900, TicketSales::quote( $event, $items, $start )['total'] );
		$this->assertSame( 5900, TicketSales::quote( $event, $items, $end - 1 )['total'] );
		$this->assertSame( 6900, TicketSales::quote( $event, $items, $end )['total'] );
		$event['early_until'] = '2027-02-14T23:59';
		$this->assertSame( 5900, TicketSales::quote( $event, $items, $end )['total'] );
		$this->assertWPError( TicketSales::quote( $event, [ 'vr' => [ 'locker' => 1 ] ], $start ) );
		$this->assertWPError( TicketSales::quote( $event, [ 'vr' => [ 'entry' => 11 ] ], $start ) );
		$this->assertSame(
			27500,
			TicketSales::quote(
			$event,
			[
				'vr' => [ 'entry' => 10 ],
				'za' => [ 'entry' => 10 ],
			],
			$start
			)['total']
			);
		$offers = TicketSales::offers( $event, EventCatalog::instant( '2027-04-02T20:00' ) );
		$this->assertSame( 0, $offers['vr']['max'] );
		$this->assertSame( 10, $offers['za']['max'] );
	}

	public function test_guest_order_inventory_and_confirmed_delivery(): void {
		$event = $this->event();
		wp_set_current_user( 0 );
		$cart = $this->cart( $event );
		$this->assertWPError( TicketSales::reserve( $event['id'], [ 'total' => 1 ] + $cart ) );
		$order = TicketSales::reserve( $event['id'], $cart );
		$this->assertNotWPError( $order );
		$this->assertSame( [], TicketDelivery::tickets( $order ) );
		$this->assertWPError( TicketSales::reserve( $event['id'], $this->cart( $event ) ) );
		$this->assertSame(
			[
				'entry'  => 2,
				'locker' => 1,
			],
			TicketSales::usage( $event['id'] )['vr']
			);
		$event['sessions'][0]['capacity'] = 5;
		$this->assertWPError( EventCatalog::save( $event['id'], $event ) );
		$links    = $this->links();
		$checkout = TicketPayment::start( $order, $links );
		$this->assertSame( '59.00', $links->amount->value );
		$this->assertSame( $checkout['expires'], strtotime( $links->payload['expiresAt'] ) );
		$this->assertSame( TicketDelivery::url( $order ) . 'betalen/', $checkout['checkout'] );
		$this->assertSame( 'https://example.org/test', get_post_meta( $order, '_ticket_checkout', true ) );
		$this->assertTrue( TicketPayment::check( $order, $links ) );
		$this->assertSame( [], TicketDelivery::tickets( $order ) );
		$sent = 0;
		$mail = static function () use ( &$sent ) {
			++$sent;
			return true;
		};
		add_filter( 'pre_wp_mail', $mail, 1 );
		try {
			$links->paid          = true;
			$links->amount->value = '1.00';
			$this->assertFalse( TicketPayment::check( $order, $links ) );
			$links->amount->value = '59.00';
			$this->assertTrue( TicketPayment::check( $order, $links ) );
			$tickets = TicketDelivery::tickets( $order );
			$this->assertCount( 6, array_unique( array_column( $tickets, 'code' ) ) );
			$this->assertStringStartsWith( 'data:image/png;base64,', TicketDelivery::qr( $tickets[1]['code'] ) );
			$this->assertNotSame( TicketDelivery::token( $order ), TicketDelivery::token( $order, 1 ) );
			$this->assertTrue( TicketPayment::check( $order, $links ) );
			$this->assertSame( $tickets, TicketDelivery::tickets( $order ) );
			$this->assertSame( 1, $sent );
			$invoice = Fields::get_for_post( $order, 'invoice_id' );
			$this->assertSame( 'rondo_paid', get_post_status( $invoice ) );
			$this->assertMatchesRegularExpression( '/^\d{4}K\d+$/', get_post_field( 'post_title', $invoice ) );
			$this->assertSame( 'ticket', Fields::get_for_post( $invoice, 'invoice_type' ) );
			$this->assertTrue( TicketDelivery::send( $order, 'nieuw@example.org' ) );
			$this->assertNotSame( $tickets[1]['url'], TicketDelivery::tickets( $order )[1]['url'] );
		} finally {
			remove_filter( 'pre_wp_mail', $mail, 1 );
		}
	}

	private function links(): object {
		return new class() {
			public $id = 'pl_test';
			public $amount;
			public $paid     = false;
			public $pending  = false;
			public $archived = false;
			public $payload;

			public function create( $data ) {
				$this->payload = $data;
				$this->amount  = (object) $data['amount'];
				return $this;
			}

			// phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Match Mollie SDK.
			public function getCheckoutUrl() {
				return 'https://example.org/test';
			}

			public function get( $id ) {
				return $this;
			}

			// phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Match Mollie SDK.
			public function isPaid() {
				return $this->paid;
			}

			public function update() {
				return $this;
			}

			public function payments() {
				return $this->pending ? [ $this ] : [];
			}

			public function __call( $name, $args ) {
				if ( in_array( $name, [ 'isCanceled', 'isExpired', 'isFailed' ], true ) ) {
					return false;
				}
				throw new \LogicException();
			}
		};
	}

	public function test_expiry_waits_for_pending_payments_and_late_success_needs_review(): void {
		$event = $this->event();
		$order = TicketSales::reserve( $event['id'], $this->cart( $event ) );
		$links = $this->links();
		TicketPayment::start( $order, $links );
		Fields::update_for_post( $order, 'expires', time() - 1 );
		$links->pending = true;
		$this->assertFalse( TicketPayment::check( $order, $links ) );
		$this->assertTrue( $links->archived );
		$this->assertSame( 'reserved', Fields::get_for_post( $order, 'state' ) );
		$this->assertWPError( TicketSales::reserve( $event['id'], $this->cart( $event ) ) );
		$links->pending = false;
		$this->assertTrue( TicketPayment::check( $order, $links ) );
		$this->assertSame( [], TicketSales::usage( $event['id'] ) );
		$next = TicketSales::reserve( $event['id'], $this->cart( $event ) );
		$this->assertNotWPError( $next );
		$links->paid = true;
		$this->assertFalse( TicketPayment::check( $order, $links ) );
		$this->assertSame( 'review', Fields::get_for_post( $order, 'state' ) );
		$this->assertSame( [], TicketDelivery::tickets( $order ) );
		$this->assertSame( 1, TicketSales::usage( $event['id'] )['vr']['locker'] );
	}

	public function test_failed_mail_can_resume_and_contact_cleanup_respects_hold(): void {
		$event = $this->event();
		$order = TicketSales::reserve( $event['id'], $this->cart( $event ) );
		$links = $this->links();
		TicketPayment::start( $order, $links );
		$links->paid = true;
		add_filter( 'pre_wp_mail', '__return_false', 1 );
		try {
			$this->assertTrue( TicketPayment::check( $order, $links ) );
			$this->assertSame( 'failed', Fields::get_for_post( $order, 'mail_state' ) );
		} finally {
			remove_filter( 'pre_wp_mail', '__return_false', 1 );
		}
		$tickets = TicketDelivery::tickets( $order );
		$invoice = Fields::get_for_post( $order, 'invoice_id' );
		add_filter( 'pre_wp_mail', '__return_true', 1 );
		try {
			$this->assertTrue( TicketPayment::check( $order, $links ) );
			$this->assertSame( 'sent', Fields::get_for_post( $order, 'mail_state' ) );
			$this->assertSame( $tickets, TicketDelivery::tickets( $order ) );
		} finally {
			remove_filter( 'pre_wp_mail', '__return_true', 1 );
		}
		$until = EventCatalog::instant( $event['sessions'][1]['day'] . 'T23:59' ) + 90 * DAY_IN_SECONDS;
		TicketRetention::cleanup_event( $event['id'], $until - 1 );
		$this->assertNotEmpty( Fields::get_for_post( $order, 'email' ) );
		Fields::update_for_post( $order, 'retention_hold', true );
		TicketRetention::cleanup_event( $event['id'], $until );
		$this->assertNotEmpty( Fields::get_for_post( $order, 'email' ) );
		Fields::update_for_post( $order, 'retention_hold', false );
		TicketRetention::cleanup_event( $event['id'], $until + 1 );
		$this->assertEmpty( Fields::get_for_post( $order, 'email' ) );
		$this->assertSame( [], TicketDelivery::tickets( $order ) );
		$this->assertSame( 'rondo_paid', get_post_status( $invoice ) );
		$this->assertSame( 2, TicketSales::usage( $event['id'] )['vr']['entry'] );
	}

	public function test_expired_unpaid_order_cleanup_and_revision_guard(): void {
		$event   = $this->event();
		$cart    = $this->cart( $event );
		$updated = EventCatalog::save( $event['id'], $event );
		$this->assertNotWPError( $updated );
		$this->assertWPError( EventCatalog::save( $event['id'], $event ) );
		$this->assertWPError( TicketSales::reserve( $event['id'], $cart ) );
		$order = TicketSales::reserve( $event['id'], $this->cart( $updated ) );
		$until = Fields::get_for_post( $order, 'expires' ) + 7 * DAY_IN_SECONDS;
		TicketRetention::cleanup_event( $event['id'], $until );
		$this->assertNotNull( get_post( $order ) );
		Fields::update_for_post( $order, 'state', 'expired' );
		TicketRetention::cleanup_event( $event['id'], $until - 1 );
		$this->assertNotNull( get_post( $order ) );
		TicketRetention::cleanup_event( $event['id'], $until );
		$this->assertNull( get_post( $order ) );
	}

	public function test_mollie_sdk_serializes_one_payment_and_recovers_a_paid_order(): void {
		$event  = $this->event();
		$order  = TicketSales::reserve( $event['id'], $this->cart( $event ) );
		$paid   = '2026-12-21T11:00:00+00:00';
		$link   = $this->sdk_link();
		$client = \Mollie\Api\MollieApiClient::fake(
			[
				\Mollie\Api\Http\Requests\CreatePaymentLinkRequest::class => \Mollie\Api\Fake\MockResponse::created( $link ),
				\Mollie\Api\Http\Requests\GetPaymentLinkRequest::class => \Mollie\Api\Fake\MockResponse::ok( $link + [ 'paidAt' => $paid ] ),
			]
		);
		$this->assertNotWPError( TicketPayment::start( $order, $client->paymentLinks ) );
		add_filter( 'pre_wp_mail', '__return_true', 1 );
		try {
			$this->assertTrue( TicketPayment::check( $order, $client->paymentLinks ) );
			$this->assertTrue( TicketPayment::check( $order, $client->paymentLinks ) );
		} finally {
			remove_filter( 'pre_wp_mail', '__return_true', 1 );
		}
		$client->assertSentCount( 2 );
		$invoice = Fields::get_for_post( $order, 'invoice_id' );
		$this->assertSame( $paid, get_post_meta( $invoice, '_mollie_paid_at', true ) );
		$this->assertCount( 6, TicketDelivery::tickets( $order ) );
	}

	private function sdk_link(): array {
		return [
			'description' => 'Kaartbestelling',
			'id'          => 'pl_example',
			'resource'    => 'payment-link',
			'mode'        => 'test',
			'amount'      => [
				'currency' => 'EUR',
				'value'    => '59.00',
			],
			'_links'      => [ 'paymentLink' => [ 'href' => 'https://example.org/checkout' ] ],
		];
	}

	public function test_sdk_closes_an_unpaid_link_before_returning_stock(): void {
		$event  = $this->event();
		$order  = TicketSales::reserve( $event['id'], $this->cart( $event ) );
		$link   = $this->sdk_link();
		$client = \Mollie\Api\MollieApiClient::fake(
			[
				\Mollie\Api\Http\Requests\CreatePaymentLinkRequest::class => \Mollie\Api\Fake\MockResponse::created( $link ),
				\Mollie\Api\Http\Requests\GetPaymentLinkRequest::class => \Mollie\Api\Fake\MockResponse::ok( $link ),
				\Mollie\Api\Http\Requests\UpdatePaymentLinkRequest::class => \Mollie\Api\Fake\MockResponse::ok( $link + [ 'archived' => true ] ),
				\Mollie\Api\Http\Requests\GetPaginatedPaymentLinkPaymentsRequest::class => \Mollie\Api\Fake\MockResponse::ok(
					[
						'_embedded' => [ 'payments' => [] ],
						'count'     => 0,
						'_links'    => [ 'next' => null ],
					]
				),
			]
		);
		$this->assertNotWPError( TicketPayment::start( $order, $client->paymentLinks ) );
		Fields::update_for_post( $order, 'expires', time() - 1 );
		$this->assertTrue( TicketPayment::check( $order, $client->paymentLinks ) );
		$client->assertSentCount( 4 );
		$this->assertSame( 'expired', Fields::get_for_post( $order, 'state' ) );
		$this->assertSame( [], TicketSales::usage( $event['id'] ) );
	}
}
