<?php
/** Notifications and explicit delivery of the stored payroll export. */
namespace Rondo\Matches;

use Rondo\Users\UserProvisioning;
use Rondo\Core\UserRoles;

final class CompensationMail {
	private const SENT = '_match_payroll_mail_sent';

	private static function registration_email( int $user ): ?string {
		if ( ! $user || ( ! user_can( $user, 'manage_options' ) && ! UserRoles::can_view_finances( $user ) ) ) {
			return null;
		}
		return UserProvisioning::contact_email( $user );
	}

	public static function preferences( array $input, array $current ) {
		$user  = $input['notification_user'] ?? $current['notification_user'];
		$name  = $input['nmbrs_recipient_name'] ?? $current['nmbrs_recipient_name'];
		$email = $input['nmbrs_recipient_email'] ?? $current['nmbrs_recipient_email'];
		if ( ! is_int( $user ) || $user < 0 || ( $user && ! self::registration_email( $user ) ) ) {
			return CompensationService::error( 'Kies voor de melding een gebruiker met financiële toegang en een e-mailadres.' );
		}
		if ( ! is_string( $name ) || ! is_string( $email ) ) {
			return CompensationService::error( 'Ongeldige ontvanger.' );
		}
		$name  = sanitize_text_field( $name );
		$email = trim( $email );
		if ( ( $name !== '' || $email !== '' ) && ( $name === '' || ! is_email( $email ) ) ) {
			return CompensationService::error( 'Vul de naam en het e-mailadres van de Nmbrs-ontvanger in of laat beide leeg.' );
		}
		return [
			'notification_user'     => $user,
			'nmbrs_recipient_name'  => $name,
			'nmbrs_recipient_email' => $email,
		];
	}

	/** Called inside the registration lock, after the completed version is committed. */
	public static function completed( array $record ): string {
		$user = CompensationService::config()['notification_user'];
		if ( ! $user ) {
			return 'disabled';
		}
		$email = self::registration_email( $user );
		$team  = wp_strip_all_tags( get_the_title( $record['team_id'] ) );
		$body  = sprintf(
			"De wedstrijdregistratie van %s tegen %s op %s is afgerond. Je kunt de wedstrijd nu controleren bij de maandverwerking.\n\n%s",
			$team,
			$record['opponent_name'],
			implode( '-', array_reverse( explode( '-', $record['played_on'] ) ) ),
			home_url( '/financien/wedstrijdvergoedingen' )
		);
		return $email && wp_mail( $email, 'Wedstrijdregistratie afgerond voor ' . $team, $body ) ? 'sent' : 'failed';
	}

	/** Only expose the destination to managers reviewing the closed payroll batch. */
	public static function delivery( int $id ): array {
		$config = CompensationService::config();
		return [
			'name'    => $config['nmbrs_recipient_name'],
			'email'   => $config['nmbrs_recipient_email'],
			'sent_at' => get_post_meta( $id, self::SENT, true )['at'] ?? null,
		];
	}

	/** Use only the server-side recipient and immutable export. Never send SEPA files. */
	public static function send_payroll( array $batch, array $input ) {
		$id       = $batch['id'];
		$target   = self::delivery( $id );
		$suffix   = ( $batch['schema_version'] ?? '' ) === '2' ? '_payroll' : '';
		$file     = get_post_meta( $id, '_match_export' . $suffix, true );
		$expected = $suffix ? 'xlsx' : 'csv';
		if ( ! CompensationService::finance( true ) || $batch['scheme'] !== 'awc1' || $batch['phase'] !== 'closed' || get_post_meta( $id, '_match_processing' . $suffix, true ) ) {
			return CompensationService::error( 'Alleen een afgesloten, onverwerkte loonmaand kan worden verstuurd.', 409 );
		}
		if ( $target['sent_at'] ) {
			return CompensationService::error( 'Dit bestand is al verstuurd.', 409 );
		}
		if ( ! is_email( $target['email'] ) || ! $target['name'] || ( $input['expected_email'] ?? null ) !== $target['email'] || ( $input['confirmed'] ?? null ) !== true ) {
			return CompensationService::error( 'Controleer de ingestelde ontvanger en bevestig het versturen.', 409 );
		}
		if ( ! is_array( $file ) || ! str_ends_with( $file['filename'] ?? '', '.' . $expected ) || ! hash_equals( $file['sha256'] ?? '', hash( 'sha256', $file['content'] ?? '' ) ) ) {
			return CompensationService::error( 'Maak eerst een geldig Nmbrs-bestand aan.' );
		}
		$content = $suffix ? base64_decode( $file['content'], true ) : $file['content'];
		if ( ! $content ) {
			return CompensationService::error( 'Het Nmbrs-bestand kan niet worden gelezen.' );
		}
		// Lettermint uses the attachment's basename, including the extension.
		$directory = trailingslashit( sys_get_temp_dir() ) . 'rondo-' . wp_generate_uuid4();
		$path      = $directory . '/' . wp_basename( $file['filename'] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- wp_mail requires a local attachment in a private directory.
		if ( ! mkdir( $directory, 0700 ) ) {
			return CompensationService::error( 'De bijlage kon niet worden gemaakt.', 500 );
		}
		try {
			if ( file_put_contents( $path, $content ) !== strlen( $content ) ) {
				return CompensationService::error( 'De bijlage kon niet worden opgeslagen.', 500 );
			}
			$subject = sprintf( 'Nmbrs-bestand %s · %s · versie %d', get_the_title( $batch['team_id'] ), $batch['month'], $batch['version'] );
			$body    = sprintf( "Beste %s,\n\nIn de bijlage staat het Nmbrs-bestand voor de wedstrijdvergoedingen van %s over %s. Verwerk dit bestand één keer.\n\nMet vriendelijke groet,\n%s", $target['name'], get_the_title( $batch['team_id'] ), $batch['month'], get_bloginfo( 'name' ) );
			$sent    = [
				'at'    => current_datetime()->format( DATE_ATOM ),
				'actor' => get_current_user_id(),
				'email' => $target['email'],
			];
			if ( ! add_post_meta( $id, self::SENT, $sent, true ) ) {
				return CompensationService::error( 'Verzending al gestart of niet vastgelegd. Controleer de maand.', 409 );
			}
			if ( ! wp_mail( $target['email'], $subject, $body, [], [ $file['filename'] => $path ] ) ) {
				delete_post_meta( $id, self::SENT );
				return CompensationService::error( 'Verzenden mislukt. Controleer het adres en probeer opnieuw.', 502 );
			}
			return [ 'sent_at' => $sent['at'] ];
		} finally {
			wp_delete_file( $path );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only our empty, local temporary directory.
			rmdir( $directory );
		}
	}
}
