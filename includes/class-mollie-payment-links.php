<?php
/**
 * Lifecycle of the Mollie payment links issued for one invoice.
 *
 * A link stays payable until it is archived, so every link that was ever issued keeps its
 * `_mollie_pid_{id}` lookup. A late payment can then always be traced to its invoice.
 *
 * @package Rondo\Finance
 */

namespace Rondo\Finance;

use Mollie\Api\Exceptions\NotFoundException;
use Rondo\Fields\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Issues, reuses and archives payment links, and serializes payment changes per invoice. */
class MolliePaymentLinks {

	/** Installment number per link; 0 is a direct link for the whole invoice. */
	private const LOOKUP = '_mollie_pid_';

	/** Amount and account a link was issued for, and whether it was archived. */
	private const TERMS = '_mollie_terms_';

	/** Marks a link whose payment has been applied to the invoice. */
	private const SETTLED = '_mollie_settled_';

	/** Received payments that could not be applied and need a person to look at them. */
	public const REVIEWS = '_mollie_payment_reviews';

	private const LOCK_WAIT_SECONDS = 15;

	/** Invoices locked by this request, so nested calls do not wait for themselves. */
	private static array $held = [];

	/** Run one payment change at a time for an invoice, starting from its current stored state. */
	public static function locked( int $invoice_id, callable $operation ) {
		$name = 'invoice-' . $invoice_id;
		if ( isset( self::$held[ $name ] ) ) {
			return $operation();
		}
		$handle = self::acquire( $name );
		if ( ! $handle ) {
			return new \WP_Error( 'invoice_busy', __( 'Deze factuur wordt op dit moment verwerkt. Probeer het zo opnieuw.', 'rondo' ), [ 'status' => 409 ] );
		}
		self::$held[ $name ] = true;
		try {
			clean_post_cache( $invoice_id );
			return $operation();
		} finally {
			unset( self::$held[ $name ] );
			fclose( $handle );
		}
	}

	/**
	 * Take a lock shared by all PHP workers on this single-host deployment.
	 *
	 * The operating system releases it when the process ends, also after a crash.
	 *
	 * @return resource|null
	 */
	public static function acquire( string $name ) {
		$handle = fopen( get_temp_dir() . 'rondo-' . md5( ABSPATH ) . '-' . $name . '.lock', 'c' );
		if ( ! $handle ) {
			return null;
		}
		$deadline = microtime( true ) + self::LOCK_WAIT_SECONDS;
		while ( ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
			if ( microtime( true ) >= $deadline ) {
				fclose( $handle );
				return null;
			}
			usleep( 50000 );
		}
		return $handle;
	}

	/** Amounts are compared in cents. */
	public static function cents( $amount ): int {
		return (int) round( (float) $amount * 100 );
	}

	/** What a payment for this installment (0: the whole invoice) should amount to. */
	public static function due_amount( int $invoice_id, int $installment ): float {
		$amount = $installment > 0 ? get_post_meta( $invoice_id, '_installment_' . $installment . '_amount', true ) : '';
		if ( $amount !== '' && $amount !== false ) {
			return (float) $amount + (float) get_post_meta( $invoice_id, '_installment_' . $installment . '_admin_fee', true );
		}
		return (float) Fields::get_for_post( $invoice_id, 'total_amount' );
	}

	/** The Mollie account an invoice is paid to. */
	public static function account_id( int $invoice_id ): string {
		$account_id = (string) get_post_meta( $invoice_id, '_payment_account_id', true );
		if ( $account_id === '' ) {
			$type       = (string) get_post_meta( $invoice_id, 'invoice_type', true );
			$account_id = (string) FinanceServices::mollie()->get_default_mollie_account_id( $type ?: 'manual' );
		}
		return $account_id;
	}

	/** Whether any installment of this invoice has been paid. */
	public static function has_paid_installment( int $invoice_id ): bool {
		for ( $n = self::installment_limit( $invoice_id ); $n > 0; $n-- ) {
			if ( get_post_meta( $invoice_id, '_installment_' . $n . '_status', true ) === 'betaald' ) {
				return true;
			}
		}
		return false;
	}

	/** Whether every installment of the chosen plan has been paid. */
	public static function is_plan_complete( int $invoice_id ): bool {
		$count = (int) get_post_meta( $invoice_id, '_installment_count', true );
		for ( $n = $count; $n > 0; $n-- ) {
			if ( get_post_meta( $invoice_id, '_installment_' . $n . '_status', true ) !== 'betaald' ) {
				return false;
			}
		}
		return $count > 0;
	}

	/** Highest installment number that may have stored data. */
	public static function installment_limit( int $invoice_id ): int {
		return max( 8, (int) get_post_meta( $invoice_id, '_installment_count', true ) );
	}

	/** Remember a newly created link and what it was issued for. */
	public static function remember( int $invoice_id, string $link_id, int $installment, float $amount, string $account_id ): void {
		update_post_meta( $invoice_id, self::LOOKUP . $link_id, $installment );
		update_post_meta(
			$invoice_id,
			self::TERMS . $link_id,
			[
				'cents'   => self::cents( $amount ),
				'account' => $account_id,
			]
		);
	}

	/** Account a link was issued on, or an empty string for links issued before this was stored. */
	public static function link_account( int $invoice_id, string $link_id ): string {
		$terms = get_post_meta( $invoice_id, self::TERMS . $link_id, true );
		return is_array( $terms ) ? (string) ( $terms['account'] ?? '' ) : '';
	}

	/**
	 * Decide whether an issued link still asks for the right amount on the right account.
	 *
	 * A link that no longer fits is archived. Links from before the terms were stored are
	 * checked with Mollie once.
	 *
	 * @return bool|\WP_Error
	 */
	public static function is_reusable( int $invoice_id, string $link_id, int $installment, float $amount, string $account_id ) {
		$terms = get_post_meta( $invoice_id, self::TERMS . $link_id, true );
		if ( ! is_array( $terms ) ) {
			try {
				$link = self::fetch( $link_id, $account_id );
			} catch ( NotFoundException $e ) {
				return false;
			} catch ( \Throwable $e ) {
				return new \WP_Error( 'mollie_api_error', __( 'De bestaande betaallink kon niet worden gecontroleerd. Probeer het opnieuw.', 'rondo' ), [ 'status' => 502 ] );
			}
			if ( $link->archived ) {
				return false;
			}
			self::remember( $invoice_id, $link_id, $installment, self::link_cents( $link ) / 100, $account_id );
			$terms = get_post_meta( $invoice_id, self::TERMS . $link_id, true );
		}
		if ( ! empty( $terms['archived'] ) ) {
			return false;
		}
		if ( $terms['cents'] === self::cents( $amount ) && $terms['account'] === $account_id ) {
			return true;
		}
		self::archive( $invoice_id, $link_id );
		return false;
	}

	/** Amount of a link as Mollie reports it, or 0 when it is missing or not in euros. */
	public static function link_cents( object $link ): int {
		return ( $link->amount->currency ?? '' ) === 'EUR' ? self::cents( $link->amount->value ?? 0 ) : 0;
	}

	/** Every link issued for this invoice whose payment has not been applied and that may still be payable. */
	public static function open_ids( int $invoice_id ): array {
		$ids = [];
		foreach ( array_keys( get_post_meta( $invoice_id ) ?: [] ) as $key ) {
			if ( str_starts_with( $key, self::LOOKUP ) ) {
				$ids[ substr( $key, strlen( self::LOOKUP ) ) ] = (int) get_post_meta( $invoice_id, $key, true );
			}
		}
		// Direct links, and links whose lookup was removed, from before every link was remembered.
		$direct = (string) get_post_meta( $invoice_id, '_mollie_payment_link_id', true );
		if ( $direct !== '' ) {
			$ids += [ $direct => 0 ];
		}
		for ( $n = self::installment_limit( $invoice_id ); $n > 0; $n-- ) {
			$id = (string) get_post_meta( $invoice_id, '_installment_' . $n . '_mollie_payment_id', true );
			if ( $id === '' ) {
				continue;
			}
			$ids += [ $id => $n ];
		}
		return array_filter(
			$ids,
			static function ( $id ) use ( $invoice_id ) {
				$terms = get_post_meta( $invoice_id, self::TERMS . $id, true );
				return str_starts_with( $id, 'pl_' ) && empty( $terms['archived'] ) && ! self::is_settled( $invoice_id, $id );
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Archive every open link so it can no longer be paid, and forget it as the current link.
	 *
	 * The lookups stay, so a payment that slips through is still recognized.
	 *
	 * @return bool False when Mollie could not confirm that every link is archived.
	 */
	public static function retire_all( int $invoice_id ): bool {
		$complete = true;
		foreach ( self::open_ids( $invoice_id ) as $link_id => $installment ) {
			if ( ! metadata_exists( 'post', $invoice_id, self::LOOKUP . $link_id ) ) {
				update_post_meta( $invoice_id, self::LOOKUP . $link_id, $installment );
			}
			$complete = self::archive( $invoice_id, $link_id ) && $complete;
		}
		delete_post_meta( $invoice_id, '_mollie_payment_link_id' );
		for ( $n = self::installment_limit( $invoice_id ); $n > 0; $n-- ) {
			if ( get_post_meta( $invoice_id, '_installment_' . $n . '_status', true ) !== 'betaald' ) {
				delete_post_meta( $invoice_id, '_installment_' . $n . '_mollie_payment_id' );
				delete_post_meta( $invoice_id, '_installment_' . $n . '_payment_link' );
			}
		}
		return $complete;
	}

	/**
	 * Archive one link.
	 *
	 * Mollie only deletes links that were never opened, so archiving is the way to stop payments.
	 */
	public static function archive( int $invoice_id, string $link_id ): bool {
		try {
			$account_id     = self::link_account( $invoice_id, $link_id ) ?: self::account_id( $invoice_id );
			$link           = self::fetch( $link_id, $account_id );
			$link->archived = true;
			// The SDK's archive() omits the description that its update request requires.
			$archived = (bool) MollieClient::with_retry( fn() => $link->update() )?->archived;
		} catch ( NotFoundException $e ) {
			$archived = true;
		} catch ( \Throwable $e ) {
			error_log( 'Mollie: could not archive payment link ' . $link_id . ' of invoice ' . $invoice_id . ': ' . $e->getMessage() );
			$archived = false;
		}
		if ( $archived ) {
			$terms = get_post_meta( $invoice_id, self::TERMS . $link_id, true );
			update_post_meta( $invoice_id, self::TERMS . $link_id, [ 'archived' => true ] + ( is_array( $terms ) ? $terms : [] ) );
		}
		return $archived;
	}

	/** Read a payment link from the account it belongs to. */
	public static function fetch( string $link_id, string $account_id ): object {
		$client = MollieClient::for_account( $account_id );
		return MollieClient::with_retry( fn() => $client->paymentLinks->get( $link_id ) );
	}

	/** Whether the payment of this link has been applied. */
	public static function is_settled( int $invoice_id, string $link_id ): bool {
		return metadata_exists( 'post', $invoice_id, self::SETTLED . $link_id );
	}

	/**
	 * Whether a paid link is the one that an older version already applied.
	 *
	 * Older versions could issue several links for one installment and did not record which one
	 * was paid. The stored payment time tells them apart; a later payment is a second one.
	 */
	public static function was_applied_before( int $invoice_id, string $link_id, object $link, int $installment ): bool {
		$prefix  = $installment > 0 ? '_installment_' . $installment . '_mollie_' : '_mollie_';
		$reviews = self::all_reviews( $invoice_id );
		foreach ( array_keys( get_post_meta( $invoice_id ) ?: [] ) as $key ) {
			$other = str_starts_with( $key, self::SETTLED ) ? substr( $key, strlen( self::SETTLED ) ) : '';
			if ( $other !== '' && ! isset( $reviews[ $other ] ) && (int) get_post_meta( $invoice_id, self::LOOKUP . $other, true ) === $installment ) {
				return false;
			}
		}
		$applied_at = strtotime( (string) get_post_meta( $invoice_id, $prefix . 'paid_at', true ) );
		$paid_at    = strtotime( (string) ( $link->paidAt ?? '' ) );
		if ( $applied_at && $paid_at ) {
			return abs( $applied_at - $paid_at ) <= 5 * MINUTE_IN_SECONDS;
		}

		// Without a stored time, the current link of something that Mollie settled is the best evidence.
		if ( $installment > 0 ) {
			return get_post_meta( $invoice_id, '_installment_' . $installment . '_status', true ) === 'betaald'
				&& get_post_meta( $invoice_id, '_installment_' . $installment . '_mollie_payment_id', true ) === $link_id;
		}
		return get_post_status( $invoice_id ) === 'rondo_paid'
			&& get_post_meta( $invoice_id, '_mollie_payment_link_id', true ) === $link_id
			&& ! get_post_meta( $invoice_id, '_manually_marked_paid_at', true )
			&& ! self::has_paid_installment( $invoice_id );
	}

	/** Record that the payment of this link has been applied. */
	public static function mark_settled( int $invoice_id, string $link_id ): void {
		update_post_meta( $invoice_id, self::SETTLED . $link_id, gmdate( DATE_ATOM ) );
	}

	/** Keep a received payment visible when it does not match what is owed. */
	public static function add_review( int $invoice_id, string $link_id, object $link, string $reason ): void {
		$reviews = self::all_reviews( $invoice_id );
		if ( isset( $reviews[ $link_id ] ) ) {
			return;
		}
		$reviews[ $link_id ] = [
			'amount'  => self::link_cents( $link ) / 100,
			'paid_at' => (string) ( $link->paidAt ?? '' ),
			'reason'  => $reason,
		];
		update_post_meta( $invoice_id, self::REVIEWS, $reviews );
		error_log( 'Mollie webhook: payment ' . $link_id . ' for invoice ' . $invoice_id . ' needs review (' . $reason . ')' );
	}

	/** Received payments that still need a person, keyed by link. */
	public static function reviews( int $invoice_id ): array {
		return array_filter( self::all_reviews( $invoice_id ), static fn( $review ) => empty( $review['handled_at'] ) );
	}

	/** Record that someone dealt with the received payments, so that reminders continue. */
	public static function close_reviews( int $invoice_id ): void {
		$reviews = self::all_reviews( $invoice_id );
		foreach ( self::reviews( $invoice_id ) as $link_id => $review ) {
			$reviews[ $link_id ] = $review + [
				'handled_at' => gmdate( DATE_ATOM ),
				'handled_by' => get_current_user_id(),
			];
		}
		update_post_meta( $invoice_id, self::REVIEWS, $reviews );
	}

	private static function all_reviews( int $invoice_id ): array {
		$reviews = get_post_meta( $invoice_id, self::REVIEWS, true );
		return is_array( $reviews ) ? $reviews : [];
	}
}
