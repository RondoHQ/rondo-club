<?php

namespace Tests\Wpunit;

use Rondo\Core\DatabaseLock;
use Rondo\REST\MemberShifts;
use Rondo\Volunteer\VolunteerPlanner;
use Tests\Support\RondoTestCase;

/** Only one process at a time may change a shift or work on a volunteer plan. */
class DatabaseLockTest extends RondoTestCase {

	private function attempt( string $name, int $wait = 0 ): string {
		return DatabaseLock::run( $name, $wait, static fn() => 'worked', static fn() => 'busy' );
	}

	public function test_work_waits_for_another_process(): void {
		$other = $this->holdLockElsewhere( 'example' );
		$this->assertSame( 'busy', $this->attempt( 'example' ) );
		$this->assertSame( 'worked', $this->attempt( 'another example' ) );
		$other->close();
		$this->assertSame( 'worked', $this->attempt( 'example', 2 ), 'A holder that disappears leaves no lock behind.' );
	}

	public function test_work_cannot_start_the_same_work_again(): void {
		$this->assertSame( 'busy', DatabaseLock::run( 'example', 0, fn() => $this->attempt( 'example' ), static fn() => null ) );
		$this->assertSame( 'worked', $this->attempt( 'example' ) );
	}

	public function test_a_lock_is_released_when_the_work_fails(): void {
		try {
			DatabaseLock::run( 'example', 0, static fn() => throw new \RuntimeException( 'failed' ), static fn() => null );
			$this->fail( 'The error must reach the caller.' );
		} catch ( \RuntimeException $error ) {
			$this->assertSame( 'failed', $error->getMessage() );
		}
		$other = $this->holdLockElsewhere( 'example' );
		$other->close();
	}

	public function test_planner_and_shift_changes_refuse_while_another_process_is_busy(): void {
		$planner = $this->holdLockElsewhere( 'volunteer-planner' );
		$result  = ( new VolunteerPlanner() )->generate();
		$planner->close();
		$this->assertWPError( $result );
		$this->assertStringContainsString( 'Er wordt al een voorstel verwerkt', $result->get_error_message() );

		$shift  = self::factory()->post->create( [ 'post_type' => 'dienst_shift' ] );
		$other  = $this->holdLockElsewhere( 'shift-' . $shift );
		$method = new \ReflectionMethod( MemberShifts::class, 'with_shift_write_lock' );
		$result = $method->invoke( new MemberShifts(), $shift, static fn() => 'worked', 0 );
		$this->assertWPError( $result );
		$this->assertSame( 503, $result->get_error_data()['status'] );
		$other->close();
		$this->assertSame( 'worked', $method->invoke( new MemberShifts(), $shift, static fn() => 'worked', 2 ) );
	}
}
