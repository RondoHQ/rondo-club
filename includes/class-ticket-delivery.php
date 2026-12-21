<?php
/** Stable per-item codes and a separately scoped buyer link. */
namespace Rondo\Tickets;

use Rondo\Fields\Fields;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRGdImagePNG;

final class TicketDelivery {
	public static function token( int $order, int $number = 0 ): string {
		$secret = get_post_meta( $order, '_ticket_secret', true );
		if ( ! $secret ) {
			return '';
		}
		return hash_hmac( 'sha256', $order . '/' . $number, $secret );
	}

	public static function url( int $order, int $number = 0 ): string {
		return home_url( '/tickets/bestelling/' . $order . '/' . $number . '/' . self::token( $order, $number ) . '/' );
	}

	/** One stable ordinal per purchased item. The order's lines never change once reserved. */
	public static function tickets( int $order ): array {
		if ( get_post_type( $order ) !== EventCatalog::ORDER || Fields::get_for_post( $order, 'state' ) !== 'paid' || ! self::token( $order ) ) {
			return [];
		}
		$event = EventCatalog::get( (int) wp_get_post_parent_id( $order ) );
		if ( ! $event ) {
			return [];
		}
		$sessions = array_column( $event['sessions'], null, 'code' );
		$tickets  = [];
		$void     = TicketRefunds::voided( $order );
		$uses     = get_post_meta( $order, '_ticket_uses', true ) ?: [];
		foreach ( TicketSales::items( $order ) as $n => $line ) {
			$s = $sessions[ $line['session'] ] ?? null;
			if ( isset( $void[ $n ] ) || ! $s || $s['cancelled'] ) {
				continue;
			}
			$tickets[ $n ] = [
				'kind'   => $line['kind'],
				'used'   => isset( $uses[ $n ] ),
				'label'  => $line['label'],
				'number' => $order . '-' . $n,
				'start'  => wp_date( DATE_ATOM, EventCatalog::instant( $s['day'] . 'T' . $s['opens'] ), new \DateTimeZone( 'Europe/Amsterdam' ) ),
				'when'   => implode( '-', array_reverse( explode( '-', $s['day'] ) ) ) . ' · ' . $s['opens'] . ' uur',
				'url'    => self::url( $order, $n ),
				'code'   => 'rondo-ticket:' . $order . ':' . $n . ':' . self::token( $order, $n ),
			];
		}
		return $tickets;
	}

	/** A claim older than ten minutes belongs to a request that stopped halfway. */
	private static function is_sending( int $order, string $state ): bool {
		return $state === 'sending' && time() - (int) get_post_meta( $order, '_ticket_mail_claimed', true ) < 10 * MINUTE_IN_SECONDS;
	}

	public static function send( int $order, string $address = '' ): bool {
		$data = EventCatalog::locked(
			static function () use ( $order, $address ) {
				wp_cache_delete( $order, 'post_meta' );
				$data = Fields::all_for_post( $order );
				if ( $data['state'] !== 'paid' || ! $data['email'] || self::is_sending( $order, $data['mail_state'] ) || ( ! $address && $data['mail_state'] === 'sent' ) ) {
					return false;
				}
				if ( ! self::tickets( $order ) ) {
					Fields::update_for_post( $order, 'mail_state', 'revoked' );
					return false;
				}
				if ( $address && $address !== $data['email'] ) {
					if ( ! is_email( $address ) ) {
						return false;
					}
					// Revoke previously misdirected links, including individual tickets.
					update_post_meta( $order, '_ticket_secret', bin2hex( random_bytes( 32 ) ) );
					$data['email'] = $address;
				}
				$result = Fields::update_many_for_post(
				$order,
				[
					'mail_state' => 'sending',
					'email'      => $data['email'],
				]
				);
				update_post_meta( $order, '_ticket_mail_claimed', time() );
				return is_wp_error( $result ) ? false : $data;
			}
			);
		if ( ! is_array( $data ) ) {
			return false;
		}
		$event = EventCatalog::get( (int) wp_get_post_parent_id( $order ) );
		$body  = [ 'Hallo ' . $data['buyer'] . ',', '', $data['channel'] === 'guest' ? 'Je ontvangt vrijkaarten voor ' . $event['title'] . '.' : 'Je betaling voor ' . $event['title'] . ' is ontvangen.', 'Bekijk en deel je kaarten via je persoonlijke link:', self::url( $order ), '' ];
		foreach ( $data['lines'] as $line ) {
			$body[] = $line['quantity'] . ' × ' . $line['label'] . ' · € ' . number_format( $line['quantity'] * $line['price'] / 100, 2, ',', '.' );
		}
		if ( TicketRefunds::voided( $order ) ) {
			$body[] = 'Dit is je oorspronkelijke bestelling. De persoonlijke link toont alleen de nog geldige kaarten.';
		}
		$body[] = 'Totaal € ' . number_format( $data['total'] / 100, 2, ',', '.' );
		$body[] = $event['location'] . ' ' . $event['address'];
		$body[] = $event['info'];
		$body[] = $event['confirmation'];
		$body[] = 'Deel alleen de losse kaart. De eerste geldige scan telt.';
		$body[] = 'Vragen? ' . $event['contact'];
		$sent   = false;
		try {
			$sent = (bool) wp_mail( $data['email'], 'Je kaarten voor ' . $event['title'] . ' (#' . $order . ')', implode( "\n", $body ) );
		} finally {
			Fields::update_for_post( $order, 'mail_state', $sent ? 'sent' : 'failed' );
		}
		return $sent;
	}

	public static function qr( string $code ): string {
		$options = new QROptions(
			[
				'outputInterface' => QRGdImagePNG::class,
				'outputBase64'    => true,
				'scale'           => 7,
			]
			);
		return ( new QRCode( $options ) )->render( $code );
	}

	public static function pdf( array $event, array $ticket ): void {
		$pdf = new \Mpdf\Mpdf(
			[
				'tempDir' => get_temp_dir() . 'rondo-ticket-pdf',
				'format'  => 'A5',
			]
			);
		$pdf->WriteHTML( '<h1>' . esc_html( $event['title'] ) . '</h1><h2>' . esc_html( $ticket['label'] ) . '</h2><p>' . esc_html( $ticket['when'] ) . '</p><p>' . esc_html( $event['location'] . ' ' . $event['address'] ) . '</p><img width="260" src="' . self::qr( $ticket['code'] ) . '"><p>Nr. ' . esc_html( $ticket['number'] ) . '</p><p>De eerste geldige scan telt.</p>' );
		// mPDF's built-in download response overwrites the private cache policy.
		$content = $pdf->OutputBinaryData();
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="kaart-' . sanitize_file_name( $ticket['number'] ) . '.pdf"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF generated from escaped fields.
		echo $content;
		exit;
	}
}
