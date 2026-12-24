<?php
/**
 * Plugin Name: Rondo administrator two-factor policy
 * Description: Require WordPress Two Factor for administrator browser sessions.
 */
defined( 'ABSPATH' ) || exit;

function rondo_requires_admin_2fa( $user ) {
	return $user instanceof WP_User && in_array( 'administrator', (array) $user->roles, true );
}

// Showcase mail stays blocked. Only a Two Factor code for the pinned demo
// administrator can use the local relay. No mail credentials live on demo.
add_filter(
	'two_factor_token_email_message',
	static function ( $message, $token, $id ) {
		if ( ! get_option( 'rondo_is_demo_site', false ) || ! get_option( 'rondo_demo_showcase_manifest', false ) ) {
			return $message;
		}
		$user = get_userdata( $id );
		if ( ! rondo_requires_admin_2fa( $user ) || ! preg_match( '/^[0-9]{8}$/D', $token ) ) {
			return $message;
		}
		$relay = static function ( $pre, $atts ) use ( &$relay, $message, $token, $user ) {
			remove_filter( 'pre_wp_mail', $relay, 2 );
			if ( $pre !== false || $atts['message'] !== $message || array_values( (array) $atts['to'] ) !== [ $user->user_email ] ) {
				return $pre;
			}
			$socket = stream_socket_client( 'unix:///run/rondo-demo-code.sock', $errno, $error, 2 );
			if ( ! $socket ) {
				return false;
			}
			stream_set_timeout( $socket, 10 );
			$request = wp_json_encode( [ $user->user_email, $token ] ) . "\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Unix socket, not a file.
			$success = fwrite( $socket, $request ) === strlen( $request ) && fgets( $socket, 16 ) === "OK\n";
			fclose( $socket );
			return $success;
		};
		add_filter( 'pre_wp_mail', $relay, 2, 2 );
		return $message;
	},
	PHP_INT_MAX,
	3
);

// Bootstrap email codes without overriding a verified authenticator configuration.
add_filter(
	'two_factor_enabled_providers_for_user',
	static function ( $enabled, $id ) {
		$user = get_userdata( $id );
		if ( ! rondo_requires_admin_2fa( $user ) ) {
			return $enabled;
		}
		$supported = Two_Factor_Core::get_supported_providers_for_user( $user );
		if ( in_array( 'Two_Factor_Totp', $enabled, true ) && isset( $supported['Two_Factor_Totp'] )
			&& $supported['Two_Factor_Totp']->is_available_for_user( $user ) ) {
			return $enabled;
		}
		return array_values( array_unique( array_merge( [ 'Two_Factor_Email' ], $enabled ) ) );
	},
	PHP_INT_MAX,
	2
);

// A magic link and an email code would both prove access to the same mailbox.
add_filter(
	'magic_login_pre_send_login_link',
	static function ( $result, $user ) {
		return rondo_requires_admin_2fa( $user ) ? new WP_Error( 'rondo_admin_password_required', 'Gebruik je wachtwoord en verificatiecode om in te loggen.' ) : $result;
	},
	0,
	2
);
add_action(
	'magic_login_before_login',
	static function ( $user ) {
		if ( rondo_requires_admin_2fa( $user ) ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}
	},
	0
);

// Also cover plugins issuing cookies outside wp_signon. Allow cookie deletion and
// existing verified sessions. Application passwords do not issue browser cookies.
add_filter(
	'send_auth_cookies',
	static function ( $send, $expire, $expiration, $id, $scheme, $token ) {
		if ( ! $send || ! $id || ! rondo_requires_admin_2fa( get_userdata( $id ) ) ) {
			return $send;
		}
		$session = WP_Session_Tokens::get_instance( $id )->get( $token );
		return ! empty( $session['two-factor-login'] ) && ! empty( $session['two-factor-provider'] );
	},
	PHP_INT_MAX,
	6
);
