<?php
/** Event and order management. The buyer and provider endpoints have separate gates. */
namespace Rondo\REST;

use Rondo\Fields\Fields;
use Rondo\Tickets\EventCatalog;
use Rondo\Tickets\TicketDelivery;
use Rondo\Tickets\TicketPayment;
use Rondo\Tickets\TicketSales;

final class TicketEvents extends Base {
	public function __construct() {
		parent::__construct();
		add_action( 'rest_api_init', [ $this,'register_routes' ] );
	}

	public function register_routes(): void {
		$manage = [ EventCatalog::class, 'can_manage' ];
		foreach ( [
			[ '/ticket-events', 'GET', 'catalog', $manage ],
			[ '/ticket-events', 'POST', 'save', $manage ],
			[ '/ticket-events/(?P<event>\d+)/orders', 'GET', 'orders', $manage ],
			[ '/ticket-orders/(?P<order>\d+)/resend', 'POST', 'resend', $manage ],
			[ '/ticket-orders/(?P<order>\d+)/check', 'POST', 'check', $manage ],
			[ '/ticket-orders/(?P<order>\d+)/hold', 'POST', 'hold', $manage ],
			[ '/ticket-events/(?P<event>\d+)/checkout', 'POST', 'checkout', '__return_true' ],
			[ '/ticket-orders/(?P<order>\d+)/payment', 'POST', 'payment', '__return_true' ],
		] as [ $path, $method, $action, $permission ] ) {
			register_rest_route(
				'rondo/v1',
				$path,
				[
					'methods'             => $method,
					'callback'            => [ $this,$action ],
					'permission_callback' => $permission,
				]
				);
		}
	}

	public function catalog(): array {
		$ids = get_posts(
			[
				'post_type'      => EventCatalog::TYPE,
				'post_status'    => [ 'draft','publish' ],
				'fields'         => 'ids',
				'posts_per_page' => -1,
			]
			);
		return [
			'events'   => array_map( [ EventCatalog::class,'get' ], $ids ),
			'accounts' => EventCatalog::accounts(),
		];
	}

	public function save( $request ) {
		$data = $request->get_json_params();
		if ( ! is_array( $data ) ) {
			return EventCatalog::error( 'Ongeldige invoer.' );
		}
		return EventCatalog::save( (int) ( $data['id'] ?? 0 ), $data );
	}

	public function orders( $request ): array {
		$orders = [];
		$zone   = new \DateTimeZone( 'Europe/Amsterdam' );
		foreach ( TicketSales::orders( (int) $request['event'] ) as $post ) {
			$data = Fields::all_for_post( $post->ID );
			unset( $data['account'] );
			$paid                 = get_post_meta( $post->ID, '_ticket_paid_at', true );
			$data['paid_at']      = $paid ? wp_date( 'Y-m-d\TH:i', strtotime( $paid ), $zone ) : '';
			$data['check_needed'] = $data['state'] === 'reserved' && (bool) get_post_meta( $post->ID, '_ticket_check_needed', true );
			$orders[]             = [
				'id'   => $post->ID,
				'date' => $post->post_date,
			] + $data;
		}
		return $orders;
	}

	public function hold( $request ) {
		$id = (int) $request->get_url_params()['order'];
		if ( get_post_type( $id ) !== EventCatalog::ORDER || ! is_bool( $request['hold'] ) ) {
			return EventCatalog::error( 'Ongeldige bestelling.' );
		}
		return [ 'ok' => Fields::update_for_post( $id, 'retention_hold', $request['hold'] ) ];
	}

	public function resend( $request ) {
		$id    = (int) $request['order'];
		$email = sanitize_email( $request['email'] ?? '' );
		if ( get_post_type( $id ) !== EventCatalog::ORDER || ! is_email( $email ) || ! TicketDelivery::send( $id, $email ) ) {
			return EventCatalog::error( 'Verzending mislukt. Controleer het adres en de betaling.' );
		}
		return [ 'ok' => true ];
	}

	public function check( $request ) {
		return TicketPayment::check( (int) $request['order'] ) ? [ 'ok' => true ] : EventCatalog::error( 'Controleer de betaling bij Mollie.' );
	}

	public function checkout( $request ) {
		$id    = (int) $request->get_url_params()['event'];
		$input = $request->get_json_params();
		if ( ! is_array( $input ) || ! is_string( $input['nonce'] ?? null ) || ! wp_verify_nonce( $input['nonce'] ?? '', 'ticket_checkout_' . $id ) ) {
			return EventCatalog::error( 'Vernieuw de pagina en probeer opnieuw.', 403 );
		}
		$limit    = 'ticket_attempts_' . wp_hash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) . '|' . $id );
		$attempts = (int) get_transient( $limit );
		if ( $attempts >= 15 ) {
			return EventCatalog::error( 'Te veel pogingen. Probeer het over een minuut opnieuw.', 429 );
		}
		set_transient( $limit, $attempts + 1, MINUTE_IN_SECONDS );
		$order = TicketSales::reserve( $id, $input );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$result = TicketPayment::start( $order );
		if ( is_wp_error( $result ) && Fields::get_for_post( $order, 'state' ) === 'expired' ) {
			delete_transient( 'rondo_ticket_submit_' . $input['request'] );
		}
		return $result;
	}

	/** The callback can trigger a read from Mollie, never set the local status directly. */
	public function payment( $request ) {
		$id   = (int) $request->get_url_params()['order'];
		$link = (string) get_post_meta( $id, '_ticket_link', true );
		if ( ! $link || ! is_string( $request['id'] ) || ! hash_equals( $link, $request['id'] ) ) {
			return EventCatalog::error( 'Onbekende betaling.', 404 );
		}
		return TicketPayment::check( $id ) ? [ 'ok' => true ] : EventCatalog::error( 'Betaling nog niet gecontroleerd.', 503 );
	}
}
