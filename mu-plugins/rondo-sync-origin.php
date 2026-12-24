<?php
/**
 * Plugin Name: Rondo Sync source restriction
 * Description: Require the Sync application password to originate from the configured server.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_authenticate_application_password_errors',
	static function ( $error, $user, $item ) {
		// Match the ID even after renaming, and the name after credential rotation.
		$sync_id = defined( 'RONDO_SYNC_APP_UUID' ) ? RONDO_SYNC_APP_UUID : '';
		if ( $item['name'] !== 'rondo-sync' && $sync_id !== $item['uuid'] ) {
			return;
		}

		// Nginx sets REMOTE_ADDR after checking the proxy. Never read forwarding headers here.
		$source = filter_var( $_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP );
		if ( ! $source || ! defined( 'RONDO_SYNC_SOURCE_IP' ) || RONDO_SYNC_SOURCE_IP !== $source ) {
			$error->add( 'rondo_sync_origin_denied', 'Authentication failed.' );
		}
	},
	10,
	3
);
