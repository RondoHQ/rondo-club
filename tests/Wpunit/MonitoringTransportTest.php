<?php

namespace Tests\Wpunit;

use Rondo\MonitoringTransport;
use Rondo\PerformanceMonitoring;
use Sentry\Event;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Tests\Support\RondoTestCase;

/** The member's response is finished before the collector is contacted. */
class MonitoringTransportTest extends RondoTestCase {
	/** @var array Order of response and deliveries. */
	private array $log   = [];
	private float $delay = 0;

	public function set_up(): void {
		parent::set_up();
		require_once dirname( __DIR__, 2 ) . '/includes/class-monitoring-transport.php';
		require_once dirname( __DIR__, 2 ) . '/includes/class-performance-monitoring.php';
		delete_transient( 'rondo_monitoring_paused' );
	}

	private function transport(): MonitoringTransport {
		return new MonitoringTransport(
			function () {
				$this->log[] = 'connect';
				return new class( function ( Event $event ) {
					usleep( (int) ( $this->delay * 1000000 ) );
					$this->log[] = $event;
				} ) implements TransportInterface {
					public function __construct( private \Closure $record ) {}
					public function send( Event $event ): Result {
						( $this->record )( $event );
						return new Result( ResultStatus::success(), $event );
					}
					public function close( ?int $timeout = null ): Result {
						return new Result( ResultStatus::success() );
					}
				};
			},
			function () {
				$this->log[] = 'response';
			}
		);
	}

	public function test_transaction_waits_for_response_but_keeps_the_request_end_time(): void {
		$transport = $this->transport();
		\Sentry\init(
			[
				'dsn'                     => 'https://public@example.invalid/1',
				'traces_sample_rate'      => 1.0,
				'before_send_transaction' => [ PerformanceMonitoring::class, 'sanitize' ],
				'transport'               => $transport,
			]
		);
		$server = new \WP_REST_Server();
		$server->register_route( 'rondo/v1', '/rondo/v1/performance-test', [] );
		$request  = new \WP_REST_Request( 'GET', '/rondo/v1/performance-test' );
		$response = new \WP_REST_Response( [], 404 );
		PerformanceMonitoring::start( null, $server, $request );
		$this->assertSame( $response, PerformanceMonitoring::finish( $response, $server, $request ) );
		$finished = microtime( true );
		\Sentry\flush();
		$this->assertSame( [], $this->log );

		usleep( 50000 );
		$transport->deliver_queue();
		$this->assertCount( 3, $this->log );
		$this->assertSame( [ 'response', 'connect' ], array_slice( $this->log, 0, 2 ) );
		$this->assertLessThanOrEqual( $finished, $this->log[2]->getTimestamp() );
		$this->assertSame( 'GET /rondo/v1/performance-test', $this->log[2]->getTransaction() );
		$this->assertSame( 'not_found', $this->log[2]->getContexts()['trace']['status'] );

		$transport->deliver_queue();
		$this->assertCount( 3, $this->log );
		\Sentry\init( [ 'default_integrations' => false ] );
	}

	public function test_nothing_happens_without_events_and_late_events_are_sent_directly(): void {
		$transport = $this->transport();
		$transport->deliver_queue();
		$this->assertSame( [], $this->log );
		$late = Event::createEvent();
		$transport->send( $late );
		$this->assertSame( [ 'connect', $late ], $this->log );
	}

	public function test_slow_collector_pauses_transactions_but_never_errors(): void {
		$this->delay = 0.8;
		$transport   = $this->transport();
		$first       = Event::createTransaction();
		$skipped     = Event::createTransaction();
		$error       = Event::createEvent();
		$transport->send( $first );
		$transport->send( $skipped );
		$transport->send( $error );
		$transport->deliver_queue();
		$this->assertSame( [ 'response', 'connect', $first, $error ], $this->log );
	}

	public function test_fast_collector_does_not_pause(): void {
		$transport = $this->transport();
		$transport->send( Event::createTransaction() );
		$transport->send( Event::createTransaction() );
		$transport->deliver_queue();
		$this->assertCount( 4, $this->log );
		$this->assertFalse( get_transient( 'rondo_monitoring_paused' ) );
	}
}
