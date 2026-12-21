<?php
/** Standalone purchase and delivery pages outside the authenticated React application. */
namespace Rondo\Tickets;

use Rondo\Pages\PublicPageChrome;
use Rondo\Fields\Fields;

final class TicketShop {
	public function __construct() {
		add_action( 'template_redirect', [ $this,'route' ], 0 );
		add_action( 'init', [ TicketRetention::class, 'schedule' ] );
		add_action( 'rondo_ticket_refund', [ TicketRefunds::class, 'process' ], 10, 2 );
		add_action( 'rondo_ticket_cleanup', [ TicketRetention::class, 'cleanup' ] );
		add_action( 'rondo_ticket_reconcile', [ TicketPayment::class, 'check' ] );
		add_action( 'rondo_check_ticket_order', [ TicketPayment::class,'retry' ] );
	}

	public function route(): void {
		global $wp;
		$path = trim( (string) $wp->request, '/' );
		if ( ! str_starts_with( $path, 'tickets/' ) ) {
			return;
		}
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		status_header( 200 );
		if ( preg_match( '#^tickets/bestelling/([1-9][0-9]*)/([0-9]+)/([a-f0-9]{64})(?:/(pdf|betalen|apple|google))?$#D', $path, $m ) ) {
			$this->delivery( (int) $m[1], (int) $m[2], $m[3], $m[4] ?? '' );
		} elseif ( preg_match( '#^tickets/([a-z0-9-]+)(/voorbeeld)?$#D', $path, $m ) ) {
			$post    = get_page_by_path( $m[1], OBJECT, [ EventCatalog::TYPE ] );
			$event   = $post ? EventCatalog::get( $post->ID ) : null;
			$preview = isset( $m[2] );
			if ( $event && ( $preview ? EventCatalog::can_manage() : $event['published'] ) ) {
				$this->shop( $event, $preview );
			}
		}
		wp_die( 'Deze pagina is niet beschikbaar.', 'Kaartverkoop', [ 'response' => 404 ] );
	}

	private function header( array $event ): void {
		$b = PublicPageChrome::branding();
		PublicPageChrome::header( $event['title'], $b['accent_color'], $b['accent_background_color'], $b['logo_url'], $event['image'] ?: $b['logo_url'] );
		?>
		<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Standalone page outside the theme asset pipeline. ?>
		<link rel="stylesheet" href="<?php echo esc_url( get_theme_file_uri( 'public/tickets.css' ) . '?v=' . wp_get_theme()->get( 'Version' ) ); ?>">
		<main class="shop">
		<header>
			<?php
			if ( $b['logo_url'] ) :
				?>
				<img width="44" src="<?php echo esc_url( $b['logo_url'] ); ?>" alt=""><?php endif; ?>
			<strong><?php echo esc_html( $b['name'] ); ?></strong>
		</header>
		<?php
		if ( $event['image'] ) :
			?>
			<img class="campaign" src="<?php echo esc_url( $event['image'] ); ?>" alt=""><?php endif; ?>
		<h1><?php echo esc_html( $event['title'] ); ?></h1>
		<p><?php echo esc_html( implode( ' · ', array_filter( [ $event['location'],$event['address'] ] ) ) ); ?></p>
		<?php
	}

	private function footer( array $event ): void {
		?>
		<footer>
		<?php if ( $event['contact'] ) : ?>
			Vragen? <a href="mailto:<?php echo esc_attr( $event['contact'] ); ?>"><?php echo esc_html( $event['contact'] ); ?></a>
		<?php endif; ?>
		</footer></main>
		<?php
		PublicPageChrome::footer();
		exit;
	}

	private function datetime( string $value ): string {
		return wp_date( 'd-m-Y · H:i', EventCatalog::instant( $value ), new \DateTimeZone( 'Europe/Amsterdam' ) );
	}

	private function stepper( string $kind, string $label, string $name, int $price, int $max ): void {
		?>
		<div class="product">
			<div><strong><?php echo esc_html( $label ); ?></strong><br><span class="unit-price">€ <?php echo esc_html( number_format( $price / 100, 2, ',', '.' ) ); ?></span></div>
			<?php if ( $max ) : ?>
			<div class="quantity">
				<button type="button" aria-label="<?php echo esc_attr( 'Minder ' . $label . ' ' . $name ); ?>" data-step="-1">−</button>
				<input type="number" aria-label="<?php echo esc_attr( $label . ' ' . $name ); ?>" name="<?php echo esc_attr( $kind ); ?>" data-price="<?php echo (int) $price; ?>" min="0" max="<?php echo (int) $max; ?>" inputmode="numeric" value="0" readonly>
				<button type="button" aria-label="<?php echo esc_attr( 'Meer ' . $label . ' ' . $name ); ?>" data-step="1">+</button>
			</div>
			<?php else : ?>
				<strong>Uitverkocht</strong>
			<?php endif; ?>
			<output></output>
		</div>
		<?php
	}

	private function shop( array $event, bool $preview ): void {
		if ( ! $preview && $event['members_only'] && ! TicketSales::member() ) {
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( wp_login_url( $event['url'] ) );
				exit;
			}
			wp_die( 'Deze verkoop is alleen voor actieve leden.', 'Kaartverkoop', [ 'response' => 403 ] );
		}
		$this->header( $event );
		$now     = time();
		$start   = EventCatalog::instant( $event['sales_start'] );
		$offers  = TicketSales::offers( $event, $preview ? $start : $now );
		$user    = wp_get_current_user();
		$enabled = false;
		?>
		<?php
		if ( $preview ) :
			?>
			<p class="notice">Voorbeeld bij verkoopstart · Betalen is uitgeschakeld.</p><?php endif; ?>
		<?php
		if ( $start > $now ) :
			?>
			<p class="notice">Start verkoop op <?php echo esc_html( $this->datetime( $event['sales_start'] ) ); ?> uur</p><?php endif; ?>
		<?php if ( $event['early_until'] && ( $preview || $now < EventCatalog::instant( $event['early_until'] ) + 60 ) ) : ?>
			<p class="notice">Early Bird t/m <?php echo esc_html( $this->datetime( $event['early_until'] ) ); ?> uur</p>
		<?php endif; ?>
		<?php if ( ! $preview && ! is_user_logged_in() && array_filter( array_column( $event['sessions'], 'member_price' ) ) ) : ?>
			<p class="notice"><a href="<?php echo esc_url( wp_login_url( $event['url'] ) ); ?>">Log in voor ledenprijzen</a> of bestel hieronder als gast.</p>
		<?php endif; ?>
		<form method="post" id="tickets" data-discount="<?php echo esc_url( rest_url( 'rondo/v1/ticket-events/' . $event['id'] . '/discount' ) ); ?>" data-url="<?php echo esc_url( rest_url( 'rondo/v1/ticket-events/' . $event['id'] . '/checkout' ) ); ?>" data-revision="<?php echo esc_attr( $event['revision'] ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'ticket_checkout_' . $event['id'] ) ); ?>" data-auth="<?php echo esc_attr( is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '' ); ?>" data-request="<?php echo esc_attr( bin2hex( random_bytes( 16 ) ) ); ?>">
		<?php if ( $event['combo'] && count( $offers ) === 2 && ( $preview || min( array_column( $offers, 'max' ) ) ) ) : ?>
			<section>
				<h2>Beide avonden</h2>
				<p><?php echo esc_html( implode( ' + ', array_column( $offers, 'name' ) ) ); ?> · Eén kaart per avond</p>
				<?php $this->stepper( 'combo', 'Combiticket', 'beide avonden', array_sum( array_column( $offers, 'combo' ) ), $preview ? $event['limit'] : min( array_column( $offers, 'max' ) ) ); ?>
			</section>
		<?php endif; ?>
		<?php foreach ( $offers as $key => $offer ) : ?>
			<section data-combo="<?php echo (int) $offer['combo']; ?>" data-session="<?php echo esc_attr( $key ); ?>">
				<h2><?php echo esc_html( $offer['name'] ); ?></h2>
				<p class="when">
				<?php
				echo esc_html(
					implode(
					' · ',
					array_filter(
					[
						$offer['day'] ? implode( '-', array_reverse( explode( '-', $offer['day'] ) ) ) : 'Datum volgt',
						$offer['opens'] ? 'Open om ' . $offer['opens'] . ' uur' : '',
						$offer['ends'] ? 'Tot ' . $offer['ends'] . ' uur' : '',
					]
					)
					)
								);
				?>
				</p>
				<p><?php echo esc_html( $offer['program'] ); ?></p>
				<?php
				if ( $offer['box'] ) :
					?>
					<p>Aan de kassa € <?php echo esc_html( number_format( $offer['box'] / 100, 2, ',', '.' ) ); ?></p><?php endif; ?>
				<?php if ( $offer['status'] && ! $preview ) : ?>
					<p class="notice"><?php echo esc_html( $offer['status'] . ' · Entree € ' . number_format( $offer['entry'] / 100, 2, ',', '.' ) ); ?></p>
				<?php else : ?>
					<?php
					$enabled = true;
					if ( ! $preview && $offer['available'] <= $event['limit'] ) {
						echo '<p>' . esc_html( 'Nog beschikbaar: ' . $offer['available'] ) . '</p>';
					}
					$this->stepper( 'entry', $offer['member'] ? 'Entree ledenprijs' : ( $offer['early'] ? 'Entree Early Bird' : 'Entree' ), $offer['name'], $offer['entry'], $preview ? $event['limit'] : $offer['max'] );
					if ( $offer['has_lockers'] || ( $preview && $offer['locker'] ) ) {
						$this->stepper( 'locker', 'Kluisje', $offer['name'], $offer['locker'], $preview ? $event['limit'] : $offer['available_lockers'] );
					}
					?>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
		<p><?php echo esc_html( $event['info'] ); ?></p>
		<?php if ( $enabled ) : ?>
			<section>
				<h2>Je gegevens</h2>
				<?php if ( $event['coupons'] && ! $preview ) : ?>
					<details>
						<summary>Heb je een kortingscode?</summary>
						<label>Code<input name="coupon" type="text" autocomplete="off" maxlength="32"></label>
						<button type="button" id="apply">Toepassen</button>
						<p role="status" id="discount-result"></p>
					</details>
				<?php endif; ?>
				<label>Naam<input name="buyer" type="text" autocomplete="name" required maxlength="120" value="<?php echo esc_attr( $user->display_name ); ?>"></label>
				<label>E-mailadres voor je kaarten<input name="email" type="email" autocomplete="email" required maxlength="254" value="<?php echo esc_attr( $user->user_email ); ?>"></label>
				<p>Je kunt kaarten doorgeven. Bij eigen annulering krijg je geen geld terug. Bij afgelasting krijg je het bedrag van die avond inclusief kluisjes terug.</p>
				<div class="sum" aria-live="polite">Totaal <strong id="total">€ 0,00</strong></div>
				<p>Je hebt <?php echo (int) $event['minutes']; ?> minuten om te betalen.</p>
				<p id="message" role="alert"></p>
				<?php
				if ( ! $preview ) :
					?>
					<button type="submit" disabled>Naar betaaloverzicht</button><?php endif; ?>
			</section>
		<?php endif; ?>
		</form>
		<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Standalone page outside the theme asset pipeline. ?>
		<script src="<?php echo esc_url( get_theme_file_uri( 'public/tickets.js' ) . '?v=' . wp_get_theme()->get( 'Version' ) ); ?>" defer></script>
		<?php
		$this->footer( $event );
	}

	private function payment( array $event, int $id ): void {
		$data = Fields::all_for_post( $id );
		$this->header( $event );
		?>
		<section>
			<h2>Bestelling #<?php echo (int) $id; ?></h2>
			<?php foreach ( $data['lines'] as $line ) : ?>
				<p><?php echo esc_html( $line['quantity'] . ' × ' . $line['label'] . ' · € ' . number_format( $line['quantity'] * $line['price'] / 100, 2, ',', '.' ) ); ?></p>
			<?php endforeach; ?>
			<p>Je ontvangt je kaarten op <?php echo esc_html( $data['email'] ); ?>.</p>
			<p class="notice" id="timer" role="timer" data-expires="<?php echo (int) $data['expires']; ?>">Je kaarten zijn tijdelijk gereserveerd.</p>
			<nav><a href="<?php echo esc_url( get_post_meta( $id, '_ticket_checkout', true ) ); ?>" rel="noreferrer">Betaal € <?php echo esc_html( number_format( $data['total'] / 100, 2, ',', '.' ) ); ?> via Mollie</a></nav>
		</section>
		<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Standalone page outside the theme asset pipeline. ?>
		<script src="<?php echo esc_url( get_theme_file_uri( 'public/tickets.js' ) . '?v=' . wp_get_theme()->get( 'Version' ) ); ?>" defer></script>
		<?php
		$this->footer( $event );
	}

	private function delivery( int $id, int $n, string $token, string $action ): void {
		if ( get_post_type( $id ) !== EventCatalog::ORDER || ! hash_equals( TicketDelivery::token( $id, $n ), $token ) ) {
			return;
		}
		$event   = EventCatalog::get( (int) wp_get_post_parent_id( $id ) );
		$tickets = TicketDelivery::tickets( $id );
		if ( ! $event || ( $n && ! isset( $tickets[ $n ] ) ) ) {
			return;
		}
		if ( in_array( $action, [ 'apple', 'google' ], true ) ) {
			if ( ! $n || $tickets[ $n ]['used'] || get_post_meta( $id, '_ticket_counts', true ) || ! isset( TicketWallet::available()[ $action ] ) ) {
				return;
			}
			TicketWallet::output( $action, $event, $tickets[ $n ] );
		}
		if ( $action === 'pdf' && $n ) {
			TicketDelivery::pdf( $event, $tickets[ $n ] );
		}
		$state = Fields::get_for_post( $id, 'state' );
		if ( $state === 'reserved' && ! $n && $action === 'betalen' && time() < Fields::get_for_post( $id, 'expires' ) ) {
			$this->payment( $event, $id );
		}
		if ( $state === 'reserved' ) {
			header( 'Refresh: 6' );
		}
		$this->header( $event );
		if ( ! $tickets ) {
			$message = match ( $state ) {
				'paid'=>'Er zijn geen geldige kaarten meer in deze bestelling.',
				'expired'=>'De betaaltermijn is verstreken. Je kunt opnieuw bestellen.',
				'review'=>'Neem contact op met de organisatie over je betaling.',
				default=>'We controleren je betaling. Betaal niet opnieuw. Je ontvangt je kaarten ook per e-mail.',
			};
			echo '<section>' . esc_html( $message ) . '</section>';
		} else {
			?>
			<p class="notice">De eerste geldige scan telt. Deel alleen een losse kaart.</p>
			<?php $wallets = get_post_meta( $id, '_ticket_counts', true ) ? [] : TicketWallet::available(); ?>
			<?php foreach ( $n ? [ $tickets[ $n ] ] : $tickets as $ticket ) : ?>
				<section class="ticket">
					<h2><?php echo esc_html( $ticket['label'] ); ?></h2>
					<p><?php echo esc_html( $ticket['when'] ); ?></p>
					<?php if ( $ticket['used'] ) : ?>
						<p class="notice">Al gebruikt</p>
					<?php endif; ?>
					<img width="270" alt="QR-code" src="<?php echo esc_attr( TicketDelivery::qr( $ticket['code'] ) ); ?>">
					<p>Nr. <?php echo esc_html( $ticket['number'] ); ?></p>
					<nav>
						<a href="<?php echo esc_url( $ticket['url'] . 'pdf/' ); ?>">Download pdf</a>
						<?php foreach ( $ticket['used'] ? [] : $wallets as $provider => $label ) : ?>
							<a rel="noreferrer" href="<?php echo esc_url( $ticket['url'] . $provider . '/' ); ?>"><?php echo esc_html( $label ); ?></a>
						<?php endforeach; ?>
						<a rel="noreferrer" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( $ticket['url'] ) ); ?>">WhatsApp</a>
						<a href="<?php echo esc_attr( 'mailto:?body=' . rawurlencode( $ticket['url'] ) ); ?>">E-mail</a>
					</nav>
				</section>
			<?php endforeach; ?>
			<?php
		}
		$this->footer( $event );
	}
}
