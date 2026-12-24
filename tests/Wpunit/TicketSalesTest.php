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
use Rondo\Tickets\TicketFloor;
use Rondo\Tickets\TicketRefunds;
use Rondo\Tickets\TicketReport;
use Rondo\Tickets\TicketWallet;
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
			'title'       => 'Clubweekend',
			'slug'        => 'clubweekend',
			'location'    => 'Sportpark',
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

	public function test_checkout_terms_are_editable_and_fall_back_to_the_standard_text(): void {
		$event = $this->event();
		$this->assertSame( EventCatalog::DEFAULT_TERMS, $event['terms'] );

		$event = EventCatalog::save( $event['id'], [ 'terms' => "Geen restitutie.\nVragen? <b>Mail ons</b>." ] + $event );
		$this->assertNotWPError( $event );
		$this->assertSame( "Geen restitutie.\nVragen? Mail ons.", $event['terms'] );

		// A page opened before this field existed must not reset the text.
		$input = $event;
		unset( $input['terms'] );
		$event = EventCatalog::save( $event['id'], $input );
		$this->assertSame( "Geen restitutie.\nVragen? Mail ons.", $event['terms'] );

		$event = EventCatalog::save( $event['id'], [ 'terms' => ' ' ] + $event );
		$this->assertSame( EventCatalog::DEFAULT_TERMS, $event['terms'] );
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

	private function bundle( array $event ): array {
		$event['combo']                      = true;
		$event['sessions'][0]['combo_price'] = 1000;
		$event['sessions'][1]['combo_price'] = 1200;
		$event['coupons']                    = [
			[
				'code'    => 'club10',
				'start'   => $event['sales_start'],
				'end'     => gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ) . 'T23:59',
				'percent' => 10,
				'uses'    => 1,
			],
		];
		$saved                               = EventCatalog::save( $event['id'], $event );
		$this->assertNotWPError( $saved );
		return $saved;
	}

	public function test_combo_requires_space_on_both_evenings_and_counts_towards_limits(): void {
		$e  = $this->event();
		$id = $e['id'];
		$this->assertWPError( TicketSales::quote( $e, [], time(), 1 ) );
		$this->assertWPError( EventCatalog::save( $id, [ 'combo' => true ] + $e ) );
		$e['sessions'][1]['capacity'] = 5;
		$e                            = $this->bundle( $e );
		$cart                         = [
			'combo' => 1,
			'items' => [],
			'total' => 2200,
		] + $this->cart( $e );
		$this->assertWPError( TicketSales::quote( $e, [ 'za' => [ 'entry' => 1 ] ], time(), 1 ) );
		$this->assertWPError( TicketSales::quote( $e, [ 'vr' => [ 'entry' => 10 ] ], time(), 1 ) );
		$this->assertWPError( TicketSales::reserve( $id, [ 'combo' => '1' ] + $cart ) );
		$this->assertNotWPError( TicketSales::reserve( $id, $cart ) );
		$this->assertWPError( TicketSales::reserve( $id, [ 'request' => bin2hex( random_bytes( 16 ) ) ] + $cart ) );
		$this->assertSame( 1, TicketSales::usage( $id )['vr']['entry'] );
		$this->assertSame( 1, TicketSales::usage( $id )['za']['entry'] );
		$this->assertCount( 1, TicketSales::orders( $id ) );
	}

	public function test_code_time_limits_reserved_uses_and_net_refund_per_evening(): void {
		$e    = $this->bundle( $this->event() );
		$id   = $e['id'];
		$rule = $e['coupons'][0];
		$this->assertWPError( EventCatalog::save( $id, [ 'coupons' => [ $rule, $rule ] ] + $e ) );
		$this->assertWPError( TicketSales::discount( $e, 'club10', EventCatalog::instant( $rule['start'] ) - 1 ) );
		$this->assertSame( 10, TicketSales::discount( $e, 'club10', EventCatalog::instant( $rule['end'] ) + 59 )['percent'] );
		$this->assertWPError( TicketSales::discount( $e, 'club10', EventCatalog::instant( $rule['end'] ) + 60 ) );
		$cart = [
			'combo'  => 1,
			'items'  => [
				'vr' => [
					'entry'  => 1,
					'locker' => 1,
				],
			],
			'coupon' => ' club10 ',
			'total'  => 3305,
		] + $this->cart( $e );
		$this->assertWPError( TicketSales::reserve( $id, [ 'coupon' => 'wrong' ] + $cart ) );
		$order = TicketSales::reserve( $id, $cart );
		$this->assertNotWPError( $order );
		$this->assertSame( 'CLUB10', Fields::get_for_post( $order, 'coupon' ) );
		$cart['request'] = bin2hex( random_bytes( 16 ) );
		$this->assertWPError( TicketSales::reserve( $id, $cart ) );
		Fields::update_for_post( $order, 'state', 'expired' );
		$order = TicketSales::reserve( $id, $cart );
		$this->assertNotWPError( $order );
		Fields::update_for_post( $order, 'state', 'paid' );
		$this->assertWPError( TicketSales::discount( $e, 'CLUB10', time() ) );
		wp_set_current_user( self::factory()->user->create() )->add_cap( 'financieel' );
		$this->assertSame( 2225, TicketRefunds::cancel_session( $id, 'vr', 'Storm' )['amount'] );
		$this->assertSame( [ 4 ], array_keys( TicketDelivery::tickets( $order ) ) );
	}

	public function test_wallet_and_pdf_share_one_use_per_evening(): void {
		$e                          = $this->festival();
		$e['sessions'][0]['closes'] = '23:59';
		$e['sessions'][1]['closes'] = '23:59';
		$e                          = $this->bundle( $e );
		$id                         = $e['id'];
		$quote                      = TicketSales::quote( $e, [], EventCatalog::instant( $e['sessions'][0]['day'] . 'T12:00' ), 1 );
		$order                      = TicketSales::create( $e, $quote, 'Koper', 'koper@example.org', wp_generate_uuid4() );
		Fields::update_for_post( $order, 'state', 'paid' );
		$tickets = TicketDelivery::tickets( $order );
		$this->assertCount( 2, $tickets );
		$apple  = TicketWallet::apple( $e, $tickets[1] );
		$google = TicketWallet::google( $e, $tickets[1], '1234', 'Club' );
		$this->assertSame( $tickets[1]['code'], $apple['barcodes'][0]['message'] );
		$this->assertSame( $tickets[1]['code'], $google['eventTicketObjects'][0]['barcode']['value'] );
		$this->assertStringNotContainsString( 'koper@example.org', wp_json_encode( [ $apple, $google ] ) );
		$this->assertSame( 'valid', TicketFloor::consume( $id, 'vr', 'entry', $apple['barcodes'][0]['message'], wp_generate_uuid4() )['status'] );
		$this->assertSame( 'used', TicketFloor::consume( $id, 'vr', 'entry', $google['eventTicketObjects'][0]['barcode']['value'], wp_generate_uuid4() )['status'] );
		$this->assertSame( 'valid', TicketFloor::consume( $id, 'za', 'entry', $tickets[2]['code'], wp_generate_uuid4() )['status'] );
		update_post_meta( $order, '_ticket_secret', bin2hex( random_bytes( 32 ) ) );
		$this->assertNotSame( $apple['serialNumber'], TicketWallet::apple( $e, TicketDelivery::tickets( $order )[1] )['serialNumber'] );
		$this->assertSame( 'invalid', TicketFloor::consume( $id, 'vr', 'entry', $tickets[1]['code'], wp_generate_uuid4() )['status'] );
	}

	public function test_only_verified_active_members_receive_the_better_price_or_private_access(): void {
		$e                                = $this->event();
		$e['sessions'][0]['member_price'] = 1000;
		$e['sessions'][1]['member_price'] = 1600;
		$e                                = EventCatalog::save( $e['id'], $e );
		wp_set_current_user( 0 );
		$this->assertSame( 5900, TicketSales::quote( $e, $this->cart( $e )['items'], time() )['total'] );
		$e    = EventCatalog::save( $e['id'], [ 'members_only' => true ] + $e );
		$cart = [ 'total' => 5400 ] + $this->cart( $e );
		$this->assertWPError( TicketSales::reserve( $e['id'], $cart ) );
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		$this->assertWPError( TicketSales::reserve( $e['id'], $cart ) );
		$person = self::factory()->post->create(
			[
				'post_type'   => 'person',
				'post_status' => 'publish',
			]
			);
		update_user_meta( $user, 'rondo_linked_person_id', $person );
		$this->assertFalse( TicketSales::member() );
		Fields::update_for_post( $person, 'type_lid', 'Bondslid' );
		$this->assertTrue( TicketSales::member() );
		$this->assertNotWPError( TicketSales::reserve( $e['id'], $cart ) );
		Fields::update_for_post( $person, 'former_member', true );
		$this->assertFalse( TicketSales::member() );
		$this->assertWPError( TicketSales::discount( $e, '', time() ) );
	}

	public function test_my_tickets_requires_a_purchase_with_the_current_account(): void {
		$server  = $this->bootRestControllers( [ TicketEvents::class ] );
		$e       = $this->event();
		$uid     = self::factory()->user->create( [ 'user_email' => 'koper@example.org' ] );
		$request = new \WP_REST_Request( 'GET', '/rondo/v1/my-tickets' );
		$request->set_param( 'author', $uid );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $server->dispatch( $request )->get_status() );
		$cart  = [
			'items' => [ 'vr' => [ 'entry' => 1 ] ],
			'total' => 1250,
		] + $this->cart( $e );
		$guest = TicketSales::reserve( $e['id'], $cart );
		Fields::update_for_post( $guest, 'state', 'paid' );
		wp_set_current_user( $uid );
		$this->assertSame( [], $server->dispatch( $request )->get_data() );
		$cart['request'] = bin2hex( random_bytes( 16 ) );
		$order           = TicketSales::reserve( $e['id'], $cart );
		$this->assertSame( [], $server->dispatch( $request )->get_data() );
		Fields::update_for_post( $order, 'state', 'paid' );
		$mine = $server->dispatch( $request )->get_data();
		$this->assertSame( [ $order ], array_column( $mine, 'id' ) );
		$this->assertSame( TicketDelivery::url( $order ), $mine[0]['url'] );
		$this->assertArrayNotHasKey( 'email', $mine[0] );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( [], $server->dispatch( $request )->get_data() );
		wp_update_post(
			[
				'ID'          => $order,
				'post_author' => get_current_user_id(),
			]
			);
		$this->assertSame( [], $server->dispatch( $request )->get_data() );
		$this->assertNotEmpty( TicketDelivery::tickets( $guest ) );
	}

	public function test_all_four_stations_are_independent_and_recovery_only_reads_the_original_use(): void {
		$server   = $this->bootRestControllers( [ TicketEvents::class ] );
		$event    = $this->festival();
		$id       = $event['id'];
		$operator = self::factory()->user->create( [ 'role' => 'rondo_entree' ] );
		$other    = self::factory()->user->create( [ 'role' => 'rondo_toegangscontrole' ] );
		foreach ( $event['sessions'] as &$row ) {
			$row['entry_staff']  = $operator . ',' . $other;
			$row['locker_staff'] = $operator . ',' . $other;
		}
		unset( $row );
		$event = EventCatalog::save( $id, $event );
		$this->assertNotWPError( $event );
		$quote = TicketSales::quote( $event, $this->cart( $event )['items'], EventCatalog::instant( $event['sessions'][0]['day'] . 'T12:00' ) );
		$order = TicketSales::create( $event, $quote, 'Proefkoper', 'koper@example.org', wp_generate_uuid4() );
		Fields::update_for_post( $order, 'state', 'paid' );
		$cards = TicketDelivery::tickets( $order );
		$this->assertCount( 6, $cards );
		$this->assertNotWPError( TicketRefunds::cancel_items( $order, [ 2 ], 1500, 'Ingetrokken' ) );
		$call = static function ( string $action, array $input ) use ( $server ) {
			$r = new \WP_REST_Request( 'POST', '/rondo/v1/ticket-stations/' . $action );
			$r->set_header( 'Content-Type', 'application/json' );
			$r->set_body( wp_json_encode( $input ) );
			return $server->dispatch( $r );
		};
		wp_set_current_user( $operator );
		$this->assertCount( 4, TicketFloor::stations( false ) );
		$this->assertSame( 'Ingetrokken', TicketFloor::consume( $id, 'vr', 'entry', $cards[2]['code'], wp_generate_uuid4() )['message'] );
		foreach ( [ 1, 3, 4, 6 ] as $number ) {
			$session = $number <= 3 ? 'vr' : 'za';
			$point   = $cards[ $number ]['kind'];
			$wrong   = $point === 'entry' ? 'locker' : 'entry';
			$day     = $session === 'vr' ? 'za' : 'vr';
			$code    = $cards[ $number ]['code'];
			$request = wp_generate_uuid4();
			$base    = [ 'event' => $id ] + compact( 'session', 'point', 'request' );
			$receipt = $base + compact( 'order' );
			$scan    = $base + compact( 'code' );
			$this->assertSame( 'Verkeerde avond', $call( 'scan', [ 'session' => $day ] + $scan )->get_data()['message'] );
			$this->assertSame( 'Verkeerd controlepunt', $call( 'scan', [ 'point' => $wrong ] + $scan )->get_data()['message'] );
			$this->assertSame( 'unknown', $call( 'recover', $receipt )->get_data()['status'] );
			$this->assertSame( 'valid', $call( 'scan', $scan )->get_data()['status'] );
			$recovered = $call( 'recover', $receipt )->get_data();
			$this->assertSame( 'recovered', $recovered['status'] );
			$this->assertStringContainsString( $cards[ $number ]['number'], $recovered['detail'] );
			$this->assertStringNotContainsString( 'Proefkoper', wp_json_encode( $recovered ) );
			foreach ( [ [ 'point' => $wrong ], [ 'session' => $day ], [ 'request' => wp_generate_uuid4() ], [ 'order' => $order + 100 ] ] as $patch ) {
				$this->assertSame( 'unknown', $call( 'recover', $patch + $receipt )->get_data()['status'] );
			}
			wp_set_current_user( $other );
			$this->assertSame( 'unknown', $call( 'recover', $receipt )->get_data()['status'] );
			$this->assertSame( 'used', $call( 'scan', $scan )->get_data()['status'] );
			wp_set_current_user( $operator );
		}
		foreach ( [ 'vr', 'za' ] as $day ) {
			$this->assertSame( [ 'admitted' => 1 ], TicketReport::station_counts( $id, $day, 'entry' ) );
			$this->assertSame(
				[
					'locker'  => 1,
					'issued'  => 1,
					'waiting' => 0,
				],
				TicketReport::station_counts( $id, $day, 'locker' )
				);
			$this->assertSame( 1, TicketReport::summary( $event )[ $day ]['admitted'] );
		}
		$this->assertSame( 400, $call( 'recover', [ 'request' => 'bad' ] + $receipt )->get_status() );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'rondo_toegangscontrole' ] ) );
		$this->assertSame( 403, $call( 'recover', $receipt )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $call( 'recover', $receipt )->get_status() );
	}


	private function festival(): array {
		$event = $this->event();
		$id    = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$user  = wp_set_current_user( $id );
		$user->add_cap( 'financieel' );
		$event['cash']        = true;
		$event['pin']         = true;
		$day                  = wp_date( 'Y-m-d', time(), new \DateTimeZone( 'Europe/Amsterdam' ) );
		$event['early_until'] = '';
		foreach ( $event['sessions'] as &$row ) {
			$row['day']        = $day;
			$row['scan_from']  = $day . 'T00:00';
			$row['scan_until'] = gmdate( 'Y-m-d', time() + 2 * DAY_IN_SECONDS ) . 'T02:00';
			$row['box']        = 1500;
			$row['lockers']    = 2;
		}
		unset( $row );
		$event = EventCatalog::save( $event['id'], $event );
		$this->assertNotWPError( $event );
		return $event;
	}

	private function desk( array $event, array $patch = [] ) {
		return TicketFloor::issue(
			$event['id'],
			$patch + [
				'method'   => 'pin',
				'total'    => 3400,
				'entry'    => 2,
				'locker'   => 2,
				'session'  => 'vr',
				'revision' => $event['revision'],
				'request'  => wp_generate_uuid4(),
			]
		);
	}

	public function test_cash_desk_payment_direct_admission_vouchers_and_closing_totals(): void {
		$e  = $this->festival();
		$id = $e['id'];
		$this->assertWPError( $this->desk( $e, [ 'method' => 'ideal' ] ) );
		$this->assertWPError( $this->desk( $e, [ 'total' => 1 ] ) );
		$sale = $this->desk( $e );
		$this->assertNotWPError( $sale );
		$order = $sale['id'];
		$this->assertSame( 'reserved', $sale['state'] );
		$this->assertSame( 'invalid', TicketFloor::sale( $order, 'admit' )['status'] );
		$this->assertWPError( TicketFloor::sale( $order, 'confirm', 1 ) );
		$this->assertSame( 'paid', TicketFloor::sale( $order, 'confirm', 3400 )['state'] );
		$cards = TicketDelivery::tickets( $order );
		$this->assertSame( 'valid', TicketFloor::sale( $order, 'admit' )['status'] );
		$this->assertSame( 'used', TicketFloor::sale( $order, 'admit' )['status'] );
		$this->assertSame( 'used', TicketFloor::consume( $id, 'vr', 'entry', $cards[1]['code'], wp_generate_uuid4() )['status'] );
		$this->assertSame( 'invalid', TicketFloor::consume( $id, 'vr', 'entry', $cards[3]['code'], wp_generate_uuid4() )['status'] );
		$this->assertSame( 'invalid', TicketFloor::consume( $id, 'za', 'locker', $cards[3]['code'], wp_generate_uuid4() )['status'] );
		foreach ( [ 'rondo-pass:demo', 'https://example.org/pay', $cards[3]['code'] . '0' ] as $invalid ) {
			$this->assertSame( 'invalid', TicketFloor::consume( $id, 'vr', 'locker', $invalid, wp_generate_uuid4() )['status'] );
		}
		$request = wp_generate_uuid4();
		$this->assertSame( 'valid', TicketFloor::consume( $id, 'vr', 'locker', $cards[3]['code'], $request )['status'] );
		$this->assertSame( 'recovered', TicketFloor::consume( $id, 'vr', 'locker', $cards[3]['code'], $request )['status'] );
		$this->assertSame( 'used', TicketFloor::consume( $id, 'vr', 'locker', $cards[3]['code'], wp_generate_uuid4() )['status'] );
		$this->assertWPError( TicketRefunds::cancel_items( $order, [ 3 ], 200, 'Gebruikt' ) );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertWPError( TicketFloor::sale( $order ) );
		$second = $this->desk(
			$e,
			[
				'method' => 'cash',
				'locker' => 0,
				'total'  => 3000,
			]
			);
		$this->assertSame( 'paid', TicketFloor::sale( $second['id'], 'confirm', 3000 )['state'] );
		$r = TicketReport::summary( $e )['vr'];
		$this->assertSame( 2, $r['admitted'] );
		$this->assertSame( 2, $r['locker'] );
		$this->assertSame( 1, $r['issued'] );
		$this->assertSame( 1, $r['waiting'] );
		$this->assertSame( 6400, $r['desk_gross'] );
		$this->assertSame( [ 'admitted' => 2 ], TicketReport::station_counts( $id, 'vr', 'entry' ) );
		$this->assertSame(
			[
				'locker'  => 2,
				'issued'  => 1,
				'waiting' => 1,
			],
			TicketReport::station_counts( $id, 'vr', 'locker' )
			);
		$this->assertCount( 2, $r['cashiers'] );
		$this->assertSame( 8, $r['online_left'] );
		TicketRetention::cleanup_event( $id, time() + 35 * DAY_IN_SECONDS );
		$this->assertEmpty( get_post_meta( $order, '_ticket_uses', true ) );
		$this->assertSame( 2, TicketReport::summary( $e )['vr']['admitted'] );
		$this->assertSame( [ 'admitted' => 2 ], TicketReport::station_counts( $id, 'vr', 'entry' ) );
		$this->assertSame(
			[
				'locker'  => 2,
				'issued'  => 1,
				'waiting' => 1,
			],
			TicketReport::station_counts( $id, 'vr', 'locker' )
			);
	}

	public function test_free_tickets_and_station_scope(): void {
		$e                               = $this->festival();
		$id                              = $e['id'];
		$user                            = self::factory()->user->create( [ 'role' => 'rondo_toegangscontrole' ] );
		$e['sessions'][0]['entry_staff'] = (string) $user;
		$e                               = EventCatalog::save( $id, $e );
		$input                           = [
			'entry'   => 2,
			'email'   => 'guest@example.org',
			'session' => 'vr',
			'request' => wp_generate_uuid4(),
		];
		add_filter( 'pre_wp_mail', '__return_true', 1 );
		try {
			$result = TicketFloor::issue( $id, $input, true );
			$this->assertNotWPError( $result );
			$this->assertTrue( $result['sent'] );
			$input['request'] = wp_generate_uuid4();
			$this->assertWPError( TicketFloor::issue( $id, $input, true ) );
		} finally {
			remove_filter( 'pre_wp_mail', '__return_true', 1 );
		}
		$cards = TicketDelivery::tickets( $result['id'] );
		$this->assertCount( 2, $cards );
		$this->assertEmpty( Fields::get_for_post( $result['id'], 'invoice_id' ) );
		$admin = get_current_user_id();
		wp_set_current_user( $user )->add_cap( 'toegangscontrole' );
		$this->assertCount( 1, TicketFloor::stations( false ) );
		$this->assertWPError( TicketFloor::consume( $id, 'za', 'entry', $cards[1]['code'], wp_generate_uuid4() ) );
		$this->assertWPError( TicketFloor::consume( $id, 'vr', 'locker', $cards[1]['code'], wp_generate_uuid4() ) );
		$this->assertSame( 'valid', TicketFloor::consume( $id, 'vr', 'entry', $cards[1]['code'], wp_generate_uuid4() )['status'] );
		$this->assertWPError( TicketRefunds::cancel_items( $result['id'], [ 2 ], 0, 'Ingetrokken' ) );
		wp_set_current_user( $admin );
		$report = TicketReport::summary( $e );
		$this->assertSame( 2, $report['vr']['guest'] );
		$this->assertSame( 1, $report['vr']['guest_used'] );
		$this->assertSame( 1, $report['vr']['admitted'] );
		$this->assertSame( 0, $report['vr']['gross'] );
		$this->assertSame( 10, $report['vr']['online_left'] );
		$this->assertSame( 2, $report['za']['stock']['guest'] );
		$this->assertNotWPError( TicketRefunds::cancel_items( $result['id'], [ 2 ], 0, 'Ingetrokken' ) );
		$this->assertSame( 'invalid', TicketFloor::consume( $id, 'vr', 'entry', $cards[2]['code'], wp_generate_uuid4() )['status'] );
	}

	public function test_cancel_one_evening_and_refund_once_through_sdk(): void {
		$event = $this->event();
		$user  = wp_set_current_user( self::factory()->user->create( [ 'role' => 'rondo_user' ] ) );
		$user->add_cap( 'evenementenbeheer' );
		$user->add_cap( 'financieel_read' );
		$id    = $event['id'];
		$order = TicketSales::reserve( $id, $this->cart( $event ) );
		$links = $this->links();
		TicketPayment::start( $order, $links );
		$links->paid = true;
		add_filter( 'pre_wp_mail', '__return_true', 1 );
		try {
			TicketPayment::check( $order, $links );
			$cards = TicketDelivery::tickets( $order );
			$this->assertWPError( TicketRefunds::cancel_session( $id, 'vr', 'Storm' ) );
			$this->assertWPError( TicketRefunds::cancel_items( $order, [ 1 ], 1250, 'Geen schrijfrecht' ) );
			$user->add_cap( 'financieel' );
			$this->assertSame( 2700, TicketRefunds::cancel_session( $id, 'vr', 'Storm' )['amount'] );
			$this->assertSame( 0, TicketRefunds::cancel_session( $id, 'vr', 'Storm' )['amount'] );
			$this->assertSame( array_slice( $cards, 3, null, true ), TicketDelivery::tickets( $order ) );
			$this->assertSame( 'Afgelast', TicketSales::offers( EventCatalog::get( $id ), time() )['vr']['status'] );
			$key     = array_key_first( TicketRefunds::all( $order ) );
			$payment = [
				'id'       => 'tr_example',
				'resource' => 'payment',
				'status'   => 'paid',
				'paidAt'   => gmdate( DATE_ATOM ),
				'mode'     => 'test',
				'amount'   => [
					'value'    => '59.00',
					'currency' => 'EUR',
				],
			];
			$refund  = [
				'id'        => 're_example',
				'resource'  => 'refund',
				'paymentId' => 'tr_example',
				'status'    => 'refunded',
				'amount'    => [
					'value'    => '27.00',
					'currency' => 'EUR',
				],
				'metadata'  => [ 'rondo' => $key ],
			];
			$client  = \Mollie\Api\MollieApiClient::fake(
				[
					\Mollie\Api\Http\Requests\GetPaymentLinkRequest::class => \Mollie\Api\Fake\MockResponse::ok( [ 'id' => 'pl_test' ] + $this->sdk_link() ),
					\Mollie\Api\Http\Requests\GetPaginatedPaymentLinkPaymentsRequest::class => \Mollie\Api\Fake\MockResponse::ok(
						[
							'_embedded' => [ 'payments' => [ $payment ] ],
							'_links'    => [ 'next' => null ],
							'count'     => 1,
						]
						),
					\Mollie\Api\Http\Requests\CreatePaymentRefundRequest::class => \Mollie\Api\Fake\MockResponse::ok( $refund ),
				]
			);
			$this->assertSame( 'confirmed', TicketRefunds::process( $order, $key, $client )['state'] );
			$this->assertSame( 'confirmed', TicketRefunds::process( $order, $key, $client )['state'] );
			$client->assertSentCount( 3 );
			$this->assertSame( 2700, TicketReport::summary( $event )['vr']['refunded'] );
			$this->assertWPError( TicketRefunds::cancel_items( $order, [ 4 ], 1, 'Verkeerd bedrag' ) );
			$this->assertSame( 1500, TicketRefunds::cancel_items( $order, [ 4 ], 1500, 'Uitzondering' )['amount'] );
			$this->assertWPError( TicketRefunds::cancel_items( $order, [ 4 ], 1500, 'Herhaald' ) );
			$this->assertSame( [ 5,6 ], array_keys( TicketDelivery::tickets( $order ) ) );
		} finally {
			remove_filter( 'pre_wp_mail', '__return_true', 1 );
		}
	}

	public function test_ideal_requires_provider_confirmation_and_cash_refund_needs_finance(): void {
		$e          = $this->festival();
		$e['ideal'] = true;
		$e          = EventCatalog::save( $e['id'], $e );
		$links      = $this->links();
		$input      = [
			'entry'    => 1,
			'session'  => 'vr',
			'total'    => 1500,
			'method'   => 'ideal',
			'request'  => wp_generate_uuid4(),
			'revision' => $e['revision'],
		];
		$sale       = TicketFloor::issue( $e['id'], $input, false, $links );
		$this->assertNotWPError( $sale );
		$this->assertSame( [ 'ideal' ], $links->payload['allowedMethods'] );
		$this->assertSame( 'https://example.org/test', $sale['pay'] );
		$this->assertWPError( TicketFloor::sale( $sale['id'], 'confirm', 1500 ) );
		$this->assertSame( 'invalid', TicketFloor::sale( $sale['id'], 'admit' )['status'] );
		$links->paid = true;
		$this->assertTrue( TicketPayment::check( $sale['id'], $links ) );
		$this->assertSame( 'valid', TicketFloor::sale( $sale['id'], 'admit' )['status'] );
		$manual = $this->desk( $e );
		$id     = $manual['id'];
		TicketFloor::sale( $id, 'confirm', 3400 );
		$record = TicketRefunds::cancel_items( $id, [ 1 ], 1500, 'Dubbele aankoop' );
		$this->assertTrue( TicketRefunds::pending( $id ) );
		$this->assertSame( 'requested', TicketRefunds::process( $id, $record['key'] )['state'] );
		$this->assertSame( 'confirmed', TicketRefunds::process( $id, $record['key'], null, true )['state'] );
		$this->assertFalse( TicketRefunds::pending( $id ) );
		$this->assertSame( 1500, TicketReport::summary( $e )['vr']['refunded'] );
	}

	public function test_lost_refund_response_only_reconciles_the_original_transfer(): void {
		$e = $this->event();
		wp_set_current_user( self::factory()->user->create() )->add_cap( 'financieel' );
		$order = TicketSales::reserve( $e['id'], $this->cart( $e ) );
		$links = $this->links();
		TicketPayment::start( $order, $links );
		$links->paid = true;
		add_filter( 'pre_wp_mail', '__return_true', 1 );
		try {
			TicketPayment::check( $order, $links );
			$key    = TicketRefunds::cancel_items( $order, [ 1 ], 1250, 'Uitzondering' )['key'];
			$client = \Mollie\Api\MollieApiClient::fake(
				[
					\Mollie\Api\Http\Requests\GetPaymentLinkRequest::class => \Mollie\Api\Fake\MockResponse::ok( [ 'id' => 'pl_test' ] + $this->sdk_link() ),
					\Mollie\Api\Http\Requests\GetPaginatedPaymentLinkPaymentsRequest::class => \Mollie\Api\Fake\MockResponse::ok(
						[
							'_embedded' => [
								'payments' => [
									[
										'id'       => 'tr_example',
										'resource' => 'payment',
										'paidAt'   => gmdate( DATE_ATOM ),
										'mode'     => 'test',
										'amount'   => [
											'value'    => '59.00',
											'currency' => 'EUR',
										],
									],
								],
							],
							'_links'    => [ 'next' => null ],
							'count'     => 1,
						]
					),
					\Mollie\Api\Http\Requests\CreatePaymentRefundRequest::class => static function () {
						throw new \RuntimeException( 'Antwoord verloren' );
					},
					\Mollie\Api\Http\Requests\GetPaginatedPaymentRefundsRequest::class => \Mollie\Api\Fake\MockResponse::ok(
						[
							'_embedded' => [
								'refunds' => [
									[
										'id'        => 're_example',
										'resource'  => 'refund',
										'paymentId' => 'tr_example',
										'status'    => 'refunded',
										'amount'    => [
											'value'    => '12.50',
											'currency' => 'EUR',
										],
										'metadata'  => [ 'rondo' => $key ],
									],
								],
							],
							'_links'    => [ 'next' => null ],
							'count'     => 1,
						]
					),
				]
			);
			$first  = TicketRefunds::process( $order, $key, $client );
			$this->assertTrue( $first['submitted'] );
			$this->assertTrue( $first['uncertain'] );
			$this->assertSame( 'confirmed', TicketRefunds::process( $order, $key, $client )['state'] );
			$this->assertSame( 1250, TicketReport::summary( $e )['vr']['refunded'] );
		} finally {
			remove_filter( 'pre_wp_mail', '__return_true', 1 );
		}
	}

	public function test_payment_during_closure_refunds_only_the_cancelled_evening(): void {
		$e = $this->event();
		wp_set_current_user( self::factory()->user->create() )->add_cap( 'financieel' );
		$id    = $e['id'];
		$order = TicketSales::reserve( $id, $this->cart( $e ) );
		$links = $this->links();
		TicketPayment::start( $order, $links );
		$this->assertSame( 0, TicketRefunds::cancel_session( $id, 'vr', 'Storm' )['amount'] );
		$links->paid = true;
		add_filter( 'pre_wp_mail', '__return_true', 1 );
		try {
			$this->assertTrue( TicketPayment::check( $order, $links ) );
			$this->assertTrue( TicketPayment::check( $order, $links ) );
		} finally {
			remove_filter( 'pre_wp_mail', '__return_true', 1 );
		}
		$this->assertCount( 1, TicketRefunds::all( $order ) );
		$this->assertSame( 2700, TicketReport::summary( $e )['vr']['outstanding'] );
		$this->assertSame( [ 4,5,6 ], array_keys( TicketDelivery::tickets( $order ) ) );
		TicketRetention::cleanup_event( $id, time() + 120 * DAY_IN_SECONDS );
		$this->assertNotEmpty( Fields::get_for_post( $order, 'email' ) );
	}
}
