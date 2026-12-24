<?php
/** Event and order management. The buyer and provider endpoints have separate gates. */
namespace Rondo\REST;

use Rondo\Fields\Fields;
use Rondo\Tickets\EventCatalog;
use Rondo\Tickets\TicketDelivery;
use Rondo\Tickets\TicketPayment;
use Rondo\Tickets\TicketSales;
use Rondo\Tickets\TicketFloor;
use Rondo\Tickets\TicketReport;
use Rondo\Tickets\TicketRefunds;

final class TicketEvents extends Base {
	public function __construct() {
		parent::__construct();
		add_action( 'rest_api_init', [ $this,'register_routes' ] );
	}

	public function register_routes(): void {
		$manage  = [ EventCatalog::class, 'can_manage' ];
		$finance = [ TicketRefunds::class, 'finance' ];
		$report  = static fn()=>EventCatalog::can_manage() || TicketRefunds::finance();
		$scan    = [ TicketFloor::class, 'scanner' ];
		$desk    = [ TicketFloor::class, 'cashier' ];
		foreach ( [
			[ '/ticket-events', 'GET', 'catalog', $report ],
			[ '/ticket-stations', 'GET', 'stations', $scan ],
			[ '/ticket-stations/counts', 'GET', 'counts', $scan ],
			[ '/ticket-stations/scan', 'POST', 'scan', $scan ],
			[ '/ticket-stations/recover', 'POST', 'recover', $scan ],
			[ '/ticket-desk', 'GET', 'desk', $desk ],
			[ '/ticket-desk/(?P<event>\d+)', 'POST', 'sell', $desk ],
			[ '/ticket-desk/order/(?P<order>\d+)', 'POST', 'sale', $desk ],
			[ '/ticket-events/(?P<event>\d+)/guests', 'POST', 'guests', $manage ],
			[ '/ticket-events/(?P<event>\d+)/cancel', 'POST', 'cancel', $finance ],
			[ '/ticket-orders/(?P<order>\d+)/revoke', 'POST', 'revoke', $report ],
			[ '/ticket-orders/(?P<order>\d+)/refund', 'POST', 'refund', $finance ],
			[ '/ticket-events', 'POST', 'save', $manage ],
			[ '/ticket-events/(?P<event>\d+)/orders', 'GET', 'orders', $report ],
			[ '/ticket-orders/(?P<order>\d+)/resend', 'POST', 'resend', $manage ],
			[ '/ticket-orders/(?P<order>\d+)/check', 'POST', 'check', $manage ],
			[ '/ticket-orders/(?P<order>\d+)/hold', 'POST', 'hold', $manage ],
			[ '/my-tickets', 'GET', 'mine', static fn()=>is_user_logged_in() && ! \Rondo\Core\UserRoles::is_entree() ],
			[ '/ticket-events/(?P<event>\d+)/discount', 'POST', 'discount', '__return_true' ],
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
		$ids    = get_posts(
			[
				'post_type'      => EventCatalog::TYPE,
				'post_status'    => [ 'draft','publish' ],
				'fields'         => 'ids',
				'posts_per_page' => -1,
			]
			);
		$events = array_map( [ EventCatalog::class,'get' ], $ids );
		if ( ! EventCatalog::can_manage() ) {
			foreach ( $events as &$event ) {
				$event = array_intersect_key( $event, array_flip( [ 'id', 'title', 'sessions', 'published', 'first_deadline', 'early_until' ] ) );
				foreach ( $event['sessions'] as &$session ) {
					unset( $session['desk_staff'], $session['entry_staff'], $session['locker_staff'] );
				}
			}
			return [
				'events'       => $events,
				'finance_only' => true,
			];
		}
		$staff = [];
		foreach ( get_users(
			[
				'capability__in' => [ 'toegangscontrole', 'evenementenkassa' ],
				'fields'         => 'ID',
			]
			) as $id ) {
			$staff[] = [
				'id'   => (int) $id,
				'name' => get_userdata( $id )->display_name,
				'scan' => user_can( $id, 'toegangscontrole' ),
				'desk' => user_can( $id, 'evenementenkassa' ) && ! \Rondo\Core\UserRoles::is_entree( (int) $id ),
			];
		}
		return [
			'events'        => $events,
			'staff'         => $staff,
			'accounts'      => EventCatalog::accounts(),
			'default_terms' => EventCatalog::DEFAULT_TERMS,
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
		$event = EventCatalog::get( (int) $request->get_url_params()['event'] );
		if ( ! $event ) {
			return [];
		}
		$orders = [];
		$zone   = new \DateTimeZone( 'Europe/Amsterdam' );
		foreach ( TicketSales::orders( $event['id'] ) as $post ) {
			$data = Fields::all_for_post( $post->ID );
			unset( $data['account'], $data['buyer_user'] );
			if ( ! EventCatalog::can_manage() && $data['channel'] === 'guest' ) {
				$data['email'] = '';
			}
			$data['used']         = array_keys( get_post_meta( $post->ID, '_ticket_uses', true ) ?: [] );
			$data['refunds']      = TicketRefunds::all( $post->ID );
			$data['archived']     = (bool) get_post_meta( $post->ID, '_ticket_counts', true ) || ! TicketDelivery::token( $post->ID );
			$paid                 = get_post_meta( $post->ID, '_ticket_paid_at', true );
			$data['paid_at']      = $paid ? wp_date( 'Y-m-d\TH:i', strtotime( $paid ), $zone ) : '';
			$data['check_needed'] = $data['state'] === 'reserved' && (bool) get_post_meta( $post->ID, '_ticket_check_needed', true );
			$orders[]             = [
				'id'   => $post->ID,
				'date' => $post->post_date,
			] + $data;
		}
		return [
			'orders'  => $orders,
			'summary' => TicketReport::summary( $event ),
		];
	}

	public function stations(): array {
		return TicketFloor::stations( false );
	}

	public function desk(): array {
		return TicketFloor::stations( true );
	}

	public function counts( $request ) {
		$event = EventCatalog::get( (int) $request['event'] );
		$code  = sanitize_text_field( $request['session'] );
		$point = sanitize_text_field( $request['point'] );
		$s     = TicketFloor::session( $event, $code );
		if ( ! $s || ! $event['published'] || ! in_array( $point, [ 'entry','locker' ], true ) || ! TicketFloor::assigned( $s, $point ) || ! TicketFloor::active( $s ) ) {
			return EventCatalog::error( 'Controlepunt gesloten.', 403 );
		}
		return TicketReport::station_counts( $event['id'], $code, $point );
	}

	public function scan( $request ) {
		$input = $request->get_json_params();
		return TicketFloor::consume( (int) ( $input['event'] ?? 0 ), sanitize_text_field( $input['session'] ?? '' ), sanitize_text_field( $input['point'] ?? '' ), (string) ( $input['code'] ?? '' ), (string) ( $input['request'] ?? '' ) );
	}

	public function recover( $request ) {
		$input = $request->get_json_params();
		if ( ! is_array( $input ) || ! is_int( $input['event'] ?? null ) || ! is_int( $input['order'] ?? null ) || ! is_string( $input['session'] ?? null ) || ! is_string( $input['point'] ?? null ) || ! is_string( $input['request'] ?? null ) || ! wp_is_uuid( $input['request'], 4 ) ) {
			return EventCatalog::error( 'Ongeldige controlepoging.', 400 );
		}
		return TicketFloor::recover( $input['event'], $input['session'], $input['point'], $input['order'], $input['request'] );
	}

	public function sell( $request ) {
		return TicketFloor::issue( (int) $request->get_url_params()['event'], (array) $request->get_json_params() );
	}

	public function guests( $request ) {
		return TicketFloor::issue( (int) $request->get_url_params()['event'], (array) $request->get_json_params(), true );
	}

	public function sale( $request ) {
		return TicketFloor::sale( (int) $request->get_url_params()['order'], sanitize_key( $request['action'] ?? '' ), (int) $request['amount'] );
	}

	public function cancel( $request ) {
		return TicketRefunds::cancel_session( (int) $request->get_url_params()['event'], sanitize_text_field( $request['session'] ), sanitize_text_field( $request['reason'] ) );
	}

	public function revoke( $request ) {
		return TicketRefunds::cancel_items( (int) $request->get_url_params()['order'], (array) $request['numbers'], (int) $request['amount'], sanitize_text_field( $request['reason'] ) );
	}

	public function refund( $request ) {
		return TicketRefunds::process( (int) $request->get_url_params()['order'], sanitize_text_field( $request['key'] ), null, $request['confirmed'] === true );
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

	public function mine(): array {
		$user = get_current_user_id();
		if ( ! $user || \Rondo\Core\UserRoles::is_entree() ) {
			return [];
		}
		$orders = get_posts(
			[
				'post_type'      => EventCatalog::ORDER,
				'post_status'    => 'publish',
				'author'         => $user,
				'posts_per_page' => -1,
			]
		);
		$result = [];
		foreach ( $orders as $post ) {
			$id = $post->ID;
			if ( (int) Fields::get_for_post( $id, 'buyer_user' ) !== $user || Fields::get_for_post( $id, 'channel' ) !== 'online' || get_post_meta( $id, '_ticket_counts', true ) ) {
				continue;
			}
			$tickets = TicketDelivery::tickets( $id );
			if ( ! $tickets ) {
				continue;
			}
			$result[] = [
				'id'      => $id,
				'title'   => get_post_field( 'post_title', $post->post_parent, 'raw' ),
				'url'     => TicketDelivery::url( $id ),
				'tickets' => array_values( array_map( static fn( $ticket ) => array_diff_key( $ticket, [ 'code' => true ] ), $tickets ) ),
			];
		}
		return $result;
	}

	public function discount( $request ) {
		$input = $this->shop_input( $request );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		$event = EventCatalog::get( (int) $request->get_url_params()['event'] );
		if ( ! $event || ! $event['published'] ) {
			return EventCatalog::error( 'Verkoop niet beschikbaar.', 404 );
		}
		return TicketSales::discount( $event, $input['coupon'] ?? '', time() );
	}

	private function shop_input( $request ) {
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
		return $input;
	}

	public function checkout( $request ) {
		$input = $this->shop_input( $request );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		$id    = (int) $request->get_url_params()['event'];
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
