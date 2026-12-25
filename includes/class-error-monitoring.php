<?php
/**
 * Early, privacy-minimal error monitoring.
 *
 * @package Rondo
 */

namespace Rondo;

use Sentry\ClientBuilder;
use Sentry\Event;

/** Collect PHP errors without transmitting request or member data. */
class ErrorMonitoring {
	/** Initialize the SDK from deployment configuration. */
	public static function boot() {
		require_once __DIR__ . '/class-performance-monitoring.php';
		$theme   = get_file_data( dirname( __DIR__ ) . '/style.css', [ 'Version' => 'Version' ] );
		$options = [
			'dsn'                     => RONDO_GLITCHTIP_DSN,
			'environment'             => defined( 'RONDO_GLITCHTIP_ENVIRONMENT' ) ? RONDO_GLITCHTIP_ENVIRONMENT : 'production',
			'release'                 => 'rondo-club@' . $theme['Version'],
			'send_default_pii'        => false,
			'max_breadcrumbs'         => 0,
			'attach_stacktrace'       => true,
			'context_lines'           => 0,
			'error_types'             => E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR,
			'http_timeout'            => 2,
			'http_connect_timeout'    => 1,
			'traces_sample_rate'      => PerformanceMonitoring::enabled() ? 0.1 : 0.0,
			'before_send_transaction' => [ PerformanceMonitoring::class, 'sanitize' ],
			'before_send'             => [ self::class, 'sanitize_event' ],
		];
		// PHP-FPM can finish the response first; elsewhere the SDK keeps sending directly.
		$transport = null;
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			require_once __DIR__ . '/class-monitoring-transport.php';
			$transport = new MonitoringTransport( static fn() => ClientBuilder::create( $options )->getTransport(), 'fastcgi_finish_request' );
		}
		\Sentry\init( $options + [ 'transport' => $transport ] );
		if ( $transport ) {
			$transport->register();
		}
		PerformanceMonitoring::boot();
	}

	/**
	 * Return an allowlisted diagnostic event; raw messages stay in local logs.
	 *
	 * @param Event $event Original SDK event.
	 * @return Event
	 */
	public static function sanitize_event( Event $event ): Event {
		$clean = Event::createEvent( $event->getId() );
		$clean->setTimestamp( $event->getTimestamp() );
		$clean->setLevel( $event->getLevel() );
		$clean->setRelease( $event->getRelease() );
		$clean->setEnvironment( $event->getEnvironment() );
		$exceptions = $event->getExceptions();
		foreach ( $exceptions as $exception ) {
			$exception->setValue( 'Rondo PHP error; details in private server logs' );
			$exception->setMechanism( null );
			$stack = $exception->getStacktrace();
			if ( $stack ) {
				foreach ( $stack->getFrames() as $frame ) {
					$frame->setVars( [] );
					$frame->setPreContext( [] );
					$frame->setPostContext( [] );
					$frame->setContextLine( null );
				}
			}
		}
		$clean->setExceptions( $exceptions );
		return $clean;
	}
}
