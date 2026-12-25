<?php
/**
 * Deliver monitoring after the member has received the response.
 *
 * @package Rondo
 */

namespace Rondo;

use Sentry\Event;
use Sentry\EventType;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

/**
 * Hold finished, sanitized events until the end of the request.
 *
 * The SDK posts every event synchronously. Without this queue the member waits
 * for the collector, up to the full HTTP timeout when it does not answer.
 */
class MonitoringTransport implements TransportInterface {
	/** A slower delivery than this pauses performance measurements. */
	private const SLOW_SECONDS = 0.75;
	private const PAUSE        = 'rondo_monitoring_paused';

	/** @var Event[]|null Events waiting for the response, null once it is finished. */
	private $queue = [];
	/** @var callable Creates the SDK transport; only called when there is something to send. */
	private $connect;
	/** @var callable Hands the complete response to the client. */
	private $finish_response;
	/** @var TransportInterface|null SDK transport. */
	private $transport;

	/**
	 * @param callable $connect         Returns the SDK transport.
	 * @param callable $finish_response Completes the response, normally fastcgi_finish_request().
	 */
	public function __construct( callable $connect, callable $finish_response ) {
		$this->connect         = $connect;
		$this->finish_response = $finish_response;
	}

	/**
	 * Deliver after every shutdown handler, including the SDK's fatal error handler.
	 *
	 * Handlers registered during shutdown run last, so output from other handlers still
	 * reaches the client.
	 */
	public function register(): void {
		register_shutdown_function(
			function () {
				register_shutdown_function( [ $this, 'deliver_queue' ] );
			}
		);
	}

	/**
	 * Queue an event, or send it directly when the response is already finished.
	 *
	 * @param Event $event Sanitized event.
	 * @return Result
	 */
	public function send( Event $event ): Result {
		if ( $this->queue === null ) {
			return $this->deliver( $event );
		}
		// PHP would otherwise stop at the final output when the client is gone, before we deliver.
		ignore_user_abort( true );
		$this->queue[] = $event;
		return new Result( ResultStatus::success(), $event );
	}

	/**
	 * Nothing to close; an SDK flush must not end the response early.
	 *
	 * @param int|null $timeout Unused.
	 * @return Result
	 */
	public function close( ?int $timeout = null ): Result {
		unset( $timeout );
		return new Result( ResultStatus::success() );
	}

	/** Finish the response first, then contact the collector. */
	public function deliver_queue(): void {
		$events      = $this->queue ?? [];
		$this->queue = null;
		if ( ! $events ) {
			return;
		}
		( $this->finish_response )();
		foreach ( $events as $event ) {
			$this->deliver( $event );
		}
	}

	/**
	 * Send one event, without letting a slow collector occupy a PHP worker per measurement.
	 *
	 * Errors are rare and valuable, so they are always attempted.
	 *
	 * @param Event $event Sanitized event.
	 * @return Result
	 */
	private function deliver( Event $event ): Result {
		if ( $event->getType() === EventType::transaction() && get_transient( self::PAUSE ) ) {
			return new Result( ResultStatus::skipped(), $event );
		}
		$this->transport = $this->transport ?? ( $this->connect )();
		$started         = microtime( true );
		$result          = $this->transport->send( $event );
		if ( microtime( true ) - $started >= self::SLOW_SECONDS ) {
			set_transient( self::PAUSE, 1, MINUTE_IN_SECONDS );
		}
		return $result;
	}
}
