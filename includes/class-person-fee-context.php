<?php
/**
 * Person Fee Context
 *
 * Person-data helpers that the fee system needs: current team membership
 * derived from the work_history native field repeater, effective werkfuncties list
 * with donateur normalisation, and the former-member-in-season eligibility
 * check used by fee snapshots and invoicing.
 *
 * Extracted from {@see MembershipFees} in Phase 218 of the v33.0 Fee
 * Service Decomposition milestone, as part of retiring the god class.
 * These helpers are narrow fee-context accessors — they stay together
 * because FeeCalculator, FamilyGroupingService and the snapshot tool all
 * need them side by side.
 *
 * Zero constructor dependencies: all methods read canonical fields directly,
 * or from the rows of the batch that {@see PersonFeeContext::preload()} read.
 * Any service can instantiate `new PersonFeeContext()` freely.
 *
 * @package Rondo\Fees
 */

namespace Rondo\Fees;

use Rondo\Fields\Fields;
use Rondo\Fields\NativeFieldStorage;
use Rondo\Fields\Registry;
use Rondo\People\PersonName;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Person fee context helpers.
 */
class PersonFeeContext {

	/**
	 * Job title values (lowercased) that count as "player" roles for fee
	 * category matching. Staff roles (Trainer, Teammanager, etc.) are
	 * deliberately excluded so they don't get assigned team-based fees.
	 */
	private const PLAYER_JOB_TITLES = [
		'teamspeler',
		'verdediger',
		'middenvelder',
		'aanvaller',
		'keeper',
		'zondag recranten',
		'zaterdag recreanten',
	];

	/** Everything a fee depends on: canonical field name => storage keys outside the numbered positions. */
	private const FEE_FIELDS = [
		'former_member'  => [ 'former_member' ],
		'lid_sinds'      => [ 'lid-sinds' ],
		'lid_tot'        => [ 'lid-tot' ],
		'spelactiviteit' => [ 'spelactiviteit' ],
		'leeftijdsgroep' => [ 'leeftijdsgroep' ],
		'work_history'   => [ 'work_history' ],
		// Names of the other children in a discounted household.
		'first_name'     => [ 'first_name' ],
		'infix'          => [ 'infix' ],
		'last_name'      => [ 'last_name' ],
		// Only the first address decides the household.
		'addresses'      => [ 'addresses', 'addresses_0_postal_code', 'addresses_0_house_number', 'addresses_0_house_number_addition' ],
	];

	private const FEE_META = [ '_exclude_from_contributie', '_family_discount_rate', '_family_discount_position' ];

	/** People with longer histories use the regular reader, to bound the number of SQL placeholders. */
	private const MAX_PRELOADED_POSITIONS = 200;

	/**
	 * Raw metadata rows of the current batch, keyed by person ID.
	 *
	 * @var array<int, array<string, array<string>>>
	 */
	private array $preloaded = [];

	/**
	 * Read only the metadata that fees need for a batch of people, replacing the previous batch.
	 *
	 * Pass an empty list when done: the rows do not follow later changes.
	 *
	 * @param int[]    $person_ids Person post IDs.
	 * @param string[] $extra_keys Other raw keys to read through {@see self::meta()}.
	 */
	public function preload( array $person_ids, array $extra_keys = [] ): void {
		$this->preloaded = [];
		$keys            = array_merge( self::FEE_META, $extra_keys, ...array_values( self::FEE_FIELDS ) );
		$meta            = NativeFieldStorage::post_meta_snapshot( $person_ids, $keys );
		if ( $meta === null ) {
			_prime_post_caches( $person_ids, false );
		}
		if ( ! $meta ) {
			return;
		}

		$most = 0;
		foreach ( $person_ids as $person_id ) {
			$meta[ $person_id ]['work_history'] ??= [ '0' ];
			$meta[ $person_id ]['addresses']    ??= [ '0' ];
			$positions                            = (int) $meta[ $person_id ]['work_history'][0];
			if ( $positions > self::MAX_PRELOADED_POSITIONS ) {
				unset( $meta[ $person_id ] );
			} else {
				$most = max( $most, $positions );
			}
		}

		$keys = [];
		for ( $i = 0; $i < $most; ++$i ) {
			array_push( $keys, "work_history_{$i}_team", "work_history_{$i}_job_title", "work_history_{$i}_is_current", "work_history_{$i}_end_date" );
		}
		$positions = NativeFieldStorage::post_meta_snapshot( array_keys( $meta ), $keys );
		if ( $positions === null ) {
			return;
		}
		foreach ( $positions as $person_id => $rows ) {
			$meta[ $person_id ] += $rows;
		}
		$this->preloaded = $meta;
	}

	/** Read a canonical field, from the preloaded batch when possible. */
	public function field( int $person_id, string $name ) {
		if ( ! isset( $this->preloaded[ $person_id ], self::FEE_FIELDS[ $name ] ) ) {
			return Fields::get_for_post( $person_id, $name );
		}
		return NativeFieldStorage::read_post( $person_id, Registry::resolve( 'person', $name ), $this->preloaded[ $person_id ] );
	}

	/** Read a single raw value that belongs to the fee calculation, from the preloaded batch when possible. */
	public function meta( int $person_id, string $key ) {
		return isset( $this->preloaded[ $person_id ] )
			? maybe_unserialize( $this->preloaded[ $person_id ][ $key ][0] ?? '' )
			: get_post_meta( $person_id, $key, true );
	}

	/** Format a person's name like {@see PersonName::get()}, from the preloaded batch when possible. */
	public function name( int $person_id ): string {
		return PersonName::format(
			(string) $this->field( $person_id, 'first_name' ),
			(string) $this->field( $person_id, 'infix' ),
			(string) $this->field( $person_id, 'last_name' )
		);
	}

	/**
	 * Check whether a work_history row represents a current position.
	 *
	 * @param array<string,mixed> $job   A single work_history row.
	 * @param int                 $today Timestamp for today's date.
	 * @return bool True when the row is considered current.
	 */
	private function is_current_work_history_entry( array $job, int $today ): bool {
		if ( \Rondo\Core\WorkHistory::is_inactive_without_end_date( $job ) ) {
			return false;
		}

		if ( ! empty( $job['is_current'] ) ) {
			if ( ! empty( $job['end_date'] ) ) {
				$end_date = strtotime( (string) $job['end_date'] );
				return $end_date !== false && $end_date > $today;
			}
			return true;
		}

		if ( empty( $job['end_date'] ) ) {
			return true;
		}

		$end_date = strtotime( (string) $job['end_date'] );
		return $end_date !== false && $end_date > $today;
	}

	/**
	 * Get effective werkfuncties for a person.
	 *
	 * Uses current work_history job titles as the source of truth for
	 * fee matching.
	 *
	 * @param int $person_id The person post ID.
	 * @param array|null $work_history Optional preloaded positions.
	 * @return array<string> List of unique werkfuncties.
	 */
	public function get_effective_werkfuncties( int $person_id, ?array $work_history = null ): array {
		$work_history ??= $this->field( $person_id, 'work_history' ) ?: [];
		if ( empty( $work_history ) ) {
			return [];
		}

		$today   = strtotime( 'today' );
		$derived = [];
		foreach ( $work_history as $job ) {
			if ( ! is_array( $job ) ) {
				continue;
			}

			if ( ! $this->is_current_work_history_entry( $job, $today ) ) {
				continue;
			}

			$job_title = trim( (string) ( $job['job_title'] ?? '' ) );
			if ( $job_title === '' ) {
				continue;
			}

			$derived[] = $job_title;
		}

		return array_values( array_unique( $derived ) );
	}

	/**
	 * Normalize werkfuncties for fee matching.
	 *
	 * "Donateur" is treated as a donateur-only signal: when combined with
	 * any other function, it is removed from matching so active roles can
	 * determine the fee category.
	 *
	 * @param array<string> $werkfuncties Raw werkfuncties list.
	 * @return array<string> Normalized list used for category matching.
	 */
	public function normalize_werkfuncties_for_fee_match( array $werkfuncties ): array {
		$normalized = [];
		foreach ( $werkfuncties as $functie ) {
			$functie = trim( (string) $functie );
			if ( $functie !== '' ) {
				$normalized[] = $functie;
			}
		}

		$normalized = array_values( array_unique( $normalized ) );

		if ( count( $normalized ) > 1 ) {
			$normalized = array_values(
				array_filter(
					$normalized,
					function ( string $functie ): bool {
						return strcasecmp( $functie, 'Donateur' ) !== 0;
					}
				)
			);
		}

		return $normalized;
	}

	/**
	 * Get current team IDs for a person.
	 *
	 * Retrieves team IDs from the work_history native field repeater where the
	 * person is currently active (is_current flag or end_date in future /
	 * not set).
	 *
	 * For fee calculation purposes, only includes teams where the person
	 * has a player role (Teamspeler, positional roles, recreational
	 * player). Staff roles like Trainer, Teammanager, etc. are excluded
	 * to prevent non-players from being assigned team-based fees.
	 *
	 * @param int $person_id The person post ID.
	 * @param array|null $work_history Optional preloaded positions.
	 * @return array<int> Array of unique team IDs.
	 */
	public function get_current_teams( int $person_id, ?array $work_history = null ): array {
		$work_history ??= $this->field( $person_id, 'work_history' ) ?: [];
		$team_ids       = [];

		if ( empty( $work_history ) ) {
			return [];
		}

		$today = strtotime( 'today' );

		foreach ( $work_history as $job ) {
			// Skip if no team reference
			if ( ! isset( $job['team'] ) || empty( $job['team'] ) ) {
				continue;
			}

			// Only include player roles — skip staff (trainers, managers, etc.)
			$job_title = strtolower( trim( $job['job_title'] ?? '' ) );
			if ( ! in_array( $job_title, self::PLAYER_JOB_TITLES, true ) ) {
				continue;
			}

			$team_id  = (int) $job['team'];
			$job_post = get_post( $team_id );

			// Verify the post is actually a team
			if ( ! $job_post || $job_post->post_type !== 'team' ) {
				continue;
			}

			$is_current = $this->is_current_work_history_entry( $job, $today );

			if ( $is_current && ! in_array( $team_id, $team_ids, true ) ) {
				$team_ids[] = $team_id;
			}
		}

		return $team_ids;
	}

	/**
	 * Check if a former member should be included in the season's fee list.
	 *
	 * A former member qualifies only when their membership interval overlaps
	 * the requested season. Both lid-sinds and lid-tot are required: without a
	 * trustworthy end date, automatic invoicing would risk charging someone who
	 * left before the season started.
	 *
	 * @param int         $person_id The person post ID.
	 * @param string|null $season    Optional season key, defaults to current season.
	 * @return bool True if former member qualifies for season, false otherwise.
	 */
	public function is_former_member_in_season( int $person_id, ?string $season = null ): bool {
		// Only applies to former members
		$is_former = (bool) $this->field( $person_id, 'former_member' );
		if ( ! $is_former ) {
			return false;
		}

		return $this->membership_overlaps_season(
			$this->field( $person_id, 'lid_sinds' ),
			$this->field( $person_id, 'lid_tot' ),
			$season ?? SeasonKey::current()
		);
	}

	/** Require a verified membership interval for former members. */
	public function membership_overlaps_season( $start, $end, string $season ): bool {
		$lid_sinds = $this->parse_membership_date( $start );
		$lid_tot   = $this->parse_membership_date( $end );

		if ( $lid_sinds === null || $lid_tot === null ) {
			return false;
		}

		$season_start_year = (int) substr( $season, 0, 4 );
		$season_end_year   = (int) substr( $season, 5, 4 );
		$season_start      = sprintf( '%04d-07-01', $season_start_year );
		$season_end        = sprintf( '%04d-07-01', $season_end_year );

		return $lid_sinds < $season_end && $lid_tot >= $season_start;
	}

	/**
	 * Normalize a canonical or compact membership date for comparisons.
	 *
	 * @param mixed $value Raw field value.
	 * @return string|null Date in Y-m-d format, or null when unavailable/invalid.
	 */
	private function parse_membership_date( $value ): ?string {
		$compact = str_replace( '-', '', trim( (string) $value ) );
		if ( preg_match( '/^\d{8}$/', $compact ) !== 1 ) {
			return null;
		}

		$date = \DateTimeImmutable::createFromFormat( '!Ymd', $compact, wp_timezone() );
		if ( $date === false || $date->format( 'Ymd' ) !== $compact ) {
			return null;
		}

		return $date->format( 'Y-m-d' );
	}
}
