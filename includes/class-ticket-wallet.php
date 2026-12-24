<?php
/** Wallet passes are alternate presentations of the same single-use code. */
namespace Rondo\Tickets;

use Rondo\Passes\MembershipPassApple;
use Rondo\Passes\MembershipPassGoogle;

final class TicketWallet {
	public static function available(): array {
		$options = [];
		if ( ( new MembershipPassApple() )->is_configured() ) {
			$options['apple'] = 'Apple Wallet';
		}
		if ( ( new MembershipPassGoogle() )->is_configured() ) {
			$options['google'] = 'Google Wallet';
		}
		return $options;
	}

	private static function serial( array $ticket ): string {
		return 'ticket-' . $ticket['number'] . '-' . substr( hash( 'sha256', $ticket['code'] ), 0, 20 );
	}

	public static function apple( array $event, array $ticket ): array {
		return [
			'serialNumber' => self::serial( $ticket ),
			'description'  => $event['title'] . ' · ' . $ticket['label'],
			'eventTicket'  => [
				'primaryFields'   => [
					[
						'key'   => 'event',
						'label' => $ticket['label'],
						'value' => $event['title'],
					],
				],
				'secondaryFields' => [
					[
						'key'   => 'date',
						'label' => 'WANNEER',
						'value' => $ticket['when'],
					],
					[
						'key'   => 'venue',
						'label' => 'LOCATIE',
						'value' => $event['location'],
					],
				],
			],
			'barcodes'     => [
				[
					'format'          => 'PKBarcodeFormatQR',
					'message'         => $ticket['code'],
					'messageEncoding' => 'iso-8859-1',
					'altText'         => $ticket['number'],
				],
			],
		];
	}

	public static function google( array $event, array $ticket, string $issuer, string $name ): array {
		$localized = static fn( string $value )=> [
			'defaultValue' => [
				'language' => 'nl-NL',
				'value'    => $value,
			],
		];
		$class     = $issuer . '.event_' . $event['id'] . '_' . substr( hash( 'sha256', home_url() . $ticket['start'] ), 0, 20 );
		return [
			'eventTicketClasses' => [
				[
					'id'           => $class,
					'issuerName'   => $name,
					'reviewStatus' => 'UNDER_REVIEW',
					'eventName'    => $localized( $event['title'] ),
					'venue'        => [ 'name' => $localized( $event['location'] ) ],
					'dateTime'     => [ 'start' => $ticket['start'] ],
				],
			],
			'eventTicketObjects' => [
				[
					'id'           => $issuer . '.' . self::serial( $ticket ) . '-' . substr( $class, -8 ),
					'classId'      => $class,
					'state'        => 'ACTIVE',
					'ticketNumber' => $ticket['number'],
					'ticketType'   => $localized( $ticket['label'] ),
					'barcode'      => [
						'type'  => 'QR_CODE',
						'value' => $ticket['code'],
					],
				],
			],
		];
	}

	public static function output( string $provider, array $event, array $ticket ): void {
		if ( $provider === 'apple' ) {
			$pass = ( new MembershipPassApple() )->generate_for_ticket( self::apple( $event, $ticket ) );
			if ( $pass ) {
				header( 'Content-Type: application/vnd.apple.pkpass' );
				header( 'Content-Disposition: attachment; filename="ticket-' . sanitize_file_name( $ticket['number'] ) . '.pkpass"' );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Signed binary pass.
				echo $pass;
				exit;
			}
		} elseif ( $provider === 'google' ) {
			$url = ( new MembershipPassGoogle() )->get_add_to_wallet_url_for_ticket( $event, $ticket );
			if ( $url ) {
				// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Fixed Google Wallet origin.
				wp_redirect( $url );
				exit;
			}
		}
		wp_die( 'Wallet is tijdelijk niet beschikbaar. Gebruik de QR-code of de pdf van je kaart.', 'Kaartverkoop', [ 'response' => 503 ] );
	}
}
