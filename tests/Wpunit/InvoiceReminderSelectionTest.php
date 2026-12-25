<?php

namespace Tests\Wpunit;

use Rondo\Finance\InvoiceReminderScheduler;
use Tests\Support\RondoTestCase;

/** Which invoices the daily reminder sweep looks at, in which order, and what that costs. */
class InvoiceReminderSelectionTest extends RondoTestCase {

	/** @param array<string, string[]> $meta Every row of each key; an empty list means the key is missing. */
	private function invoice( array $meta = [], string $status = 'rondo_sent', string $date = '2026-01-01 00:00:00' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'   => 'rondo_invoice',
				'post_status' => $status,
				'post_date'   => $date,
			]
		);
		delete_post_meta( $id, 'invoice_type' );
		foreach ( $meta as $key => $values ) {
			foreach ( $values as $value ) {
				add_post_meta( $id, $key, $value );
			}
		}
		return $id;
	}

	/** Run the sweep and return the invoices it processed: `_invoice_kind` is the first thing it reads. */
	private function processed(): array {
		$ids    = [];
		$record = static function ( $value, $id, $key ) use ( &$ids ) {
			if ( $key === '_invoice_kind' ) {
				$ids[] = (int) $id;
				return 'credit';
			}
			return $value;
		};
		add_filter( 'get_post_metadata', $record, 10, 3 );
		( new \ReflectionMethod( InvoiceReminderScheduler::class, 'process_invoices' ) )->invoke( new InvoiceReminderScheduler() );
		remove_filter( 'get_post_metadata', $record, 10 );
		return $ids;
	}

	private function rows_read(): int {
		global $wpdb;
		return (int) array_sum( $wpdb->get_col( "SHOW SESSION STATUS LIKE 'Handler_read%'", 1 ) );
	}

	public function test_every_combination_of_type_plan_and_payment_link(): void {
		// Type rows => [ is a membership, can be reminded through its Mollie link ].
		$types = [
			[ [], false, true ],
			[ [ '' ], false, true ],
			[ [ '0' ], false, false ],
			[ [ 'membership' ], true, false ],
			[ [ 'Membership' ], true, false ],
			[ [ 'discipline' ], false, true ],
			[ [ 'manual' ], false, true ],
			[ [ 'manual ' ], false, true ],
			[ [ 'MANUAL' ], false, true ],
			[ [ 'tournament' ], false, false ],
			[ [ 'membership', 'membership' ], true, false ],
			[ [ 'membership', 'manual' ], true, true ],
			[ [ 'tournament', '' ], false, true ],
		];

		$expected = [];
		foreach ( $types as [ $type, $is_membership, $by_link ] ) {
			foreach ( [ [], [ '' ], [ '0' ], [ 'full' ], [ 'monthly_8', 'full' ] ] as $plan ) {
				foreach ( [ [], [ '' ], [ '0' ], [ 'pl_a' ], [ 'pl_a', 'pl_b' ] ] as $link ) {
					$id = $this->invoice(
						[
							'invoice_type'            => $type,
							'_installment_plan'       => $plan,
							'_mollie_payment_link_id' => $link,
						]
					);
					// A row counts as present whatever it holds, also when it is empty.
					if ( ( $is_membership && ! $plan ) || ( $by_link && $link ) ) {
						$expected[] = $id;
					}
				}
			}
		}

		$this->assertSame( $expected, $this->processed() );
	}

	public function test_only_sent_and_overdue_invoices_newest_first(): void {
		$membership = [ 'invoice_type' => [ 'membership' ] ];
		$manual     = [
			'invoice_type'            => [ 'manual' ],
			'_mollie_payment_link_id' => [ 'pl_a' ],
		];
		foreach ( [ 'rondo_draft', 'rondo_paid', 'rondo_cancelled', 'trash' ] as $status ) {
			$this->invoice( $membership, $status );
		}
		$old_manual     = $this->invoice( $manual, 'rondo_sent', '2026-01-01 00:00:00' );
		$new_membership = $this->invoice( $membership, 'rondo_sent', '2026-03-01 00:00:00' );
		$overdue        = $this->invoice( $membership, 'rondo_overdue', '2026-02-01 00:00:00' );
		$legacy         = $this->invoice( [ '_mollie_payment_link_id' => [ 'pl_b' ] ], 'rondo_sent', '2026-01-20 00:00:00' );
		$oldest         = $this->invoice( $manual, 'rondo_overdue', '2025-12-01 00:00:00' );

		$this->assertSame( [ $new_membership, $overdue, $legacy, $old_manual, $oldest ], $this->processed() );
	}

	public function test_no_invoices(): void {
		$this->assertSame( [], $this->processed() );
	}

	public function test_selection_does_not_multiply_the_meta_rows_of_an_invoice(): void {
		$other = [];
		foreach ( range( 1, 40 ) as $n ) {
			$other[ '_other_' . $n ] = [ 'x' ];
		}
		foreach ( range( 1, 10 ) as $n ) {
			$this->invoice( [ 'invoice_type' => [ 'membership' ] ] + $other );
			$this->invoice(
				[
					'invoice_type'            => [ 'manual' ],
					'_mollie_payment_link_id' => [ 'pl_' . $n ],
				] + $other
			);
		}
		wp_cache_flush();

		$before = $this->rows_read();
		$this->assertCount( 20, $this->processed() );
		$read = $this->rows_read() - $before;

		// 20 invoices hold about 850 meta rows; the former single query read tens of thousands.
		$this->assertLessThan( 4000, $read );
	}
}
