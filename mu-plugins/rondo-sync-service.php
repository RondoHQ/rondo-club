<?php
/**
 * Plugin Name: Rondo Sync service account
 * Description: Limit the roleless Sync identity to its authenticated REST operations.
 */

defined( 'ABSPATH' ) || exit;

final class Rondo_Sync_Service {
	private static $authenticated = 0;
	private static $active        = null;

	// Match the complete method and path, including requests dispatched internally.
	private const ROUTES = [
		'GET'    => [
			'wp/v2/users/me(?:/application-passwords/introspect)?',
			'wp/v2/(?:people|teams|commissies|discipline-cases)(?:/\d+)?',
			'wp/v2/seizoen',
			'rondo/v1/(?:managed-commissies|volunteer-obligations|users|profile-change-log|photo-sync-jobs|sponsors)',
			'rondo/v1/(?:people/(?:filtered|find-by-email|\d+/(?:merge-target|photo-sync-job))|onboarding/simulation/\d+|twelve/(?:schedule|reports))',
		],
		'POST'   => [
			'wp/v2/(?:people|teams|commissies|discipline-cases|seizoen)',
			'rondo/v1/(?:capability-sync|profile-change-log/sync-status|people/parent-slot-observations|twelve/import)',
			'rondo/v1/people/\d+/(?:activities|todos|photo|photo-sync-job|parent-sync-status)',
			'rondo/v1/onboarding/(?:sources(?:/finish)?|observations/\d+)',
			'rondo/v1/sponsors(?:/\d+/(?:contacts|logo/upload))?',
		],
		'PUT'    => [ 'wp/v2/(?:people|teams|commissies|discipline-cases|todos)/\d+' ],
		'PATCH'  => [ 'wp/v2/people/\d+', 'rondo/v1/sponsors/\d+' ],
		'DELETE' => [ 'wp/v2/(?:people|commissies|discipline-cases|todos)/\d+', 'rondo/v1/sponsors/\d+', 'rondo/v1/people/\d+/photo' ],
	];

	public static function is_service( $user ) {
		return $user instanceof WP_User && $user->user_login === 'rondo-sync';
	}

	public static function authenticated( $user, $item ) {
		if ( self::is_service( $user ) && defined( 'RONDO_SYNC_APP_UUID' ) && RONDO_SYNC_APP_UUID === $item['uuid'] ) {
			self::$authenticated = $user->ID;
		}
	}

	public static function allowed( $request ) {
		foreach ( self::ROUTES[ $request->get_method() ] ?? [] as $pattern ) {
			if ( preg_match( '~^/' . $pattern . '/?$~D', $request->get_route() ) ) {
				return true;
			}
		}
		return false;
	}

	public static function guard( $response, $server, $request ) {
		$user = wp_get_current_user();
		if ( self::is_service( $user ) && ( self::$authenticated !== $user->ID || self::$active || ! self::allowed( $request ) ) ) {
			return new WP_Error( 'rondo_sync_denied', 'Request denied.', [ 'status' => 403 ] );
		}
		return $response;
	}

	public static function begin( $response, $handler, $request ) {
		$response = self::guard( $response, null, $request );
		if ( ! is_wp_error( $response ) && self::is_service( wp_get_current_user() ) ) {
			self::$active = $request;
		}
		return $response;
	}

	public static function finish( $response, $handler, $request ) {
		if ( self::$active === $request ) {
			self::$active = null;
		}
		return $response;
	}

	public static function capabilities( $caps, $required, $args, $user ) {
		if ( ! self::is_service( $user ) ) {
			return $caps;
		}
		if ( self::$authenticated !== $user->ID ) {
			return [];
		}
		// Club checks team and committee sections before WordPress matches a handler.
		$sections = [
			'teams'      => true,
			'commissies' => true,
		];
		if ( ! self::$active && doing_filter( 'rest_pre_dispatch' ) ) {
			return $sections;
		}
		if ( ! self::$active ) {
			return [];
		}

		$route = self::$active->get_route();
		$caps  = [ 'read' => true ] + $sections;
		if ( str_starts_with( $route, '/wp/v2/users/me' ) ) {
			return $caps;
		}

		// Existing Club handlers check manage_options for machine-only callbacks,
		// full member fields and former-member writes. Never persist it on the user.
		if ( str_starts_with( $route, '/rondo/v1/sponsors' ) ) {
			$caps['sponsorbeheer'] = true;
		} elseif ( str_starts_with( $route, '/rondo/v1/twelve/' ) && ! str_ends_with( $route, '/import' ) ) {
			$caps['kassaomzet'] = true;
		} elseif ( $route === '/rondo/v1/volunteer-obligations' ) {
			$caps['vrijwilligers'] = true;
		} elseif ( str_starts_with( $route, '/rondo/v1/' ) || str_starts_with( $route, '/wp/v2/people' ) ) {
			$caps['manage_options'] = true;
		}
		if ( str_contains( $route, '/photo' ) || str_ends_with( $route, '/logo/upload' ) ) {
			$caps['upload_files'] = true;
		}
		if ( rtrim( $route, '/' ) === '/wp/v2/seizoen' && self::$active->get_method() === 'POST' ) {
			// WordPress checks assign_terms for a non-hierarchical taxonomy.
			$caps[ get_taxonomy( 'seizoen' )->cap->assign_terms ] = true;
		}
		if ( str_starts_with( $route, '/wp/v2/discipline-cases' ) ) {
			$caps['edit_posts'] = true; // Assign season terms.
			$caps['fairplay']   = true;
		}
		foreach ( [
			'people'           => 'person',
			'teams'            => 'team',
			'commissies'       => 'commissie',
			'discipline-cases' => 'discipline_case',
			'todos'            => 'rondo_todo',
			'sponsors'         => 'rondo_sponsor',
		] as $base => $type ) {
			if ( ! preg_match( '~/' . $base . '(?:/|$)~', $route ) ) {
				continue;
			}
			$object = get_post_type_object( $type );
			if ( $object ) {
				foreach ( $object->cap as $cap ) {
					if ( str_contains( $cap, '_rondo_' ) ) {
						$caps[ $cap ] = true;
					}
				}
			}
		}
		return $caps;
	}
}

add_action(
	'wp_authenticate_application_password_errors',
	static function ( $error, $user, $item ) {
		if ( Rondo_Sync_Service::is_service( $user ) && ( ! defined( 'RONDO_SYNC_APP_UUID' ) || RONDO_SYNC_APP_UUID !== $item['uuid'] ) ) {
			$error->add( 'rondo_sync_credential_denied', 'Authentication failed.' );
		}
	},
	10,
	3
);
add_action( 'application_password_did_authenticate', [ Rondo_Sync_Service::class, 'authenticated' ], 10, 2 );
add_filter( 'rest_pre_dispatch', [ Rondo_Sync_Service::class, 'guard' ], 0, 3 );
add_filter( 'rest_request_before_callbacks', [ Rondo_Sync_Service::class, 'begin' ], 0, 3 );
add_filter( 'rest_request_after_callbacks', [ Rondo_Sync_Service::class, 'finish' ], PHP_INT_MAX, 3 );
add_filter( 'user_has_cap', [ Rondo_Sync_Service::class, 'capabilities' ], PHP_INT_MAX, 4 );

add_filter(
	'authenticate',
	static function ( $user ) {
		return Rondo_Sync_Service::is_service( $user ) ? new WP_Error( 'rondo_service_login', 'Login disabled.' ) : $user;
	},
	PHP_INT_MAX
);
add_filter(
	'allow_password_reset',
	static function ( $allow, $id ) {
		return Rondo_Sync_Service::is_service( get_userdata( $id ) ) ? false : $allow;
	},
	10,
	2
);
add_filter(
	'magic_login_pre_send_login_link',
	static function ( $result, $user ) {
		return Rondo_Sync_Service::is_service( $user ) ? new WP_Error( 'rondo_service_login', 'Login disabled.' ) : $result;
	},
	0,
	2
);
