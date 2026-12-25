<?php
/**
 * VolunteerExemptionResolver
 *
 * Single source of truth for whether a person is exempt from the
 * 2-diensten-per-jaar volunteer obligation. Consumed by the eligibility
 * derivation (#1) and the obligation counter (#6) so we never duplicate
 * the rules.
 *
 * Four auto-routes + one manual route:
 *   1. Active commissie member          (any commissie counts)
 *   2. Active staff role (trainer etc.) (configurable list, OPTION_STAFF_ROLES)
 *   3. Betaalde vrijwilliger             (native field betaalde_vrijwilliger flag)
 *   4. Handmatige vrijstelling           (native field vrijgesteld_handmatig + optional seizoen)
 *
 * The Sportlink `huidig-vrijwilliger` flag is intentionally NOT consulted —
 * we trust the explicit sources (commissie, work_history, native field flags) because
 * the Sportlink semantics are ambiguous.
 *
 * @package Rondo\Volunteer
 */

namespace Rondo\Volunteer;

use Rondo\Core\PersonDerivedCache;
use Rondo\Core\VolunteerStatus;
use Rondo\People\PersonColumns;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VolunteerExemptionResolver {

	/** Everything the rules read from a person. */
	public const PERSON_FIELDS = [ 'work_history', 'betaalde_vrijwilliger', 'vergoeding_tot', 'vrijgesteld_handmatig', 'vrijstelling_seizoen' ];

	const REASON_COMMISSIE = 'commissie';
	const REASON_STAFF     = 'staff';
	const REASON_PAID      = 'betaald';
	const REASON_MANUAL    = 'handmatig';

	/**
	 * Partition obligation units into active and exempt groups.
	 *
	 * Keeping this policy here gives the dashboard and statistics the same net
	 * workload without duplicating the family-wide exemption rules.
	 *
	 * @param array<int, array<string, mixed>> $units  Eligibility units.
	 * @param string                           $season Sports season.
	 * @return array{
	 *   active: array<int, array<string, mixed>>,
	 *   exempt: array<int, array<string, mixed>>,
	 *   required_count: int
	 * }
	 */
	public static function partition_units( array $units, string $season ): array {
		return PersonDerivedCache::remember( 'partition', [ $season, $units ], static fn() => self::with_people( $units, static fn() => self::compute_partition( $units, $season ) ) );
	}

	/**
	 * Resolve the exemptions of many units at once, see resolve_unit().
	 *
	 * @param array<int|string, array<string, mixed>> $units  Eligibility units.
	 * @param string                                  $season Sports season.
	 * @return array<int|string, array{person_id:int,reason:string}|null> By the keys of $units.
	 */
	public static function resolve_units( array $units, string $season ): array {
		$people = array_map(
			static fn( array $unit ): array => array_intersect_key(
				$unit,
				[
					'kind'               => true,
					'person_ids'         => true,
					'trigger_person_ids' => true,
				]
			),
			$units
		);
		return PersonDerivedCache::remember(
			'exemptions',
			[ $season, $people ],
			static function () use ( $people, $season ): array {
				return self::with_people( $people, static fn(): array => array_map( static fn( array $unit ): ?array => self::resolve_unit( $unit, $season ), $people ) );
			}
		);
	}

	/** Every person is read several times while resolving; fetch what the rules need beforehand. */
	private static function with_people( array $units, callable $work ): array {
		$person_ids = array_merge( [], ...array_values( array_map( static fn( array $unit ): array => (array) ( $unit['person_ids'] ?? [] ), $units ) ) );
		return PersonColumns::with( $person_ids, self::PERSON_FIELDS, $work );
	}

	private static function compute_partition( array $units, string $season ): array {
		$active         = [];
		$exempt         = [];
		$required_count = 0;

		foreach ( $units as $unit ) {
			$unit = self::sanitize_unit_person_ids( $unit );
			if ( $unit === null ) {
				continue;
			}

			if ( self::resolve_unit( $unit, $season ) !== null ) {
				$exempt[] = $unit;
				continue;
			}

			$active[]        = $unit;
			$required_count += max( 0, (int) ( $unit['required_count'] ?? 0 ) );
		}

		return [
			'active'         => $active,
			'exempt'         => $exempt,
			'required_count' => $required_count,
		];
	}

	/**
	 * Remove stale person references from a cached eligibility unit.
	 *
	 * @param array<string, mixed> $unit Eligibility unit.
	 * @return array<string, mixed>|null
	 */
	private static function sanitize_unit_person_ids( array $unit ): ?array {
		$person_ids = array_values(
			array_filter(
				array_map( 'intval', (array) ( $unit['person_ids'] ?? [] ) ),
				static fn( int $person_id ): bool => $person_id > 0 && get_post_type( $person_id ) === 'person' && get_post_status( $person_id ) !== 'trash'
			)
		);
		if ( empty( $person_ids ) ) {
			return null;
		}

		$unit['person_ids']         = $person_ids;
		$unit['trigger_person_ids'] = array_values(
			array_intersect(
				$person_ids,
				array_map( 'intval', (array) ( $unit['trigger_person_ids'] ?? [] ) )
			)
		);

		return $unit;
	}

	/**
	 * Determine whether a person is exempt from the 2-diensten-plicht for a given season.
	 *
	 * @param int    $person_id Person post ID.
	 * @param string $season    KNVB season string ("2026-2027"). Used for handmatige seizoen-specific vrijstellingen.
	 * @return bool True if exempt.
	 */
	public static function is_exempt( int $person_id, string $season ): bool {
		return self::resolve( $person_id, $season ) !== null;
	}

	/**
	 * Resolve exemption to one of the REASON_* constants, or null if not exempt.
	 *
	 * Routes are evaluated in priority order; the first matching reason wins.
	 *
	 * @param int    $person_id Person post ID.
	 * @param string $season    KNVB season string ("2026-2027").
	 * @return string|null One of self::REASON_* or null when the person owes diensten.
	 */
	public static function resolve( int $person_id, string $season ): ?string {
		if (
			$person_id <= 0
			|| get_post_type( $person_id ) !== 'person'
			|| get_post_status( $person_id ) === 'trash'
		) {
			return null;
		}

		$work_history = PersonColumns::field( $person_id, 'work_history' );
		$work_history = is_array( $work_history ) ? $work_history : [];

		if ( self::has_active_commissie_in_history( $work_history ) ) {
			return self::REASON_COMMISSIE;
		}

		if ( self::has_active_staff_role_in_history( $work_history ) ) {
			return self::REASON_STAFF;
		}

		if ( self::is_paid_volunteer( $person_id ) ) {
			return self::REASON_PAID;
		}

		if ( self::has_manual_exemption( $person_id, $season ) ) {
			return self::REASON_MANUAL;
		}

		return null;
	}

	/**
	 * Resolve the exemption that applies to an obligation unit.
	 *
	 * A gezin obligation belongs to the responsible adults together. If one of
	 * those adults is exempt, or a triggering child has any active volunteer role,
	 * the shared gezin obligation is exempt as well. A child's personal manual or
	 * paid exemption does not transfer to adults. Orphan units retain their own
	 * personal exemptions when no adult could be resolved.
	 *
	 * @param array  $unit   Eligibility unit from VolunteerEligibilityService.
	 * @param string $season KNVB season string ("2026-2027").
	 * @return array{person_id:int,reason:string}|null Matching person and reason.
	 */
	public static function resolve_unit( array $unit, string $season ): ?array {
		$person_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $unit['person_ids'] ?? [] ) ) ) ) );
		if ( empty( $person_ids ) ) {
			return null;
		}

		$child_ids = [];
		if ( ( $unit['kind'] ?? '' ) === VolunteerEligibilityService::UNIT_KIND_GEZIN ) {
			$trigger_ids = array_map( 'intval', (array) ( $unit['trigger_person_ids'] ?? [] ) );
			$child_ids   = array_values( array_intersect( $person_ids, $trigger_ids ) );
			$adults      = array_values( array_diff( $person_ids, $trigger_ids ) );
			if ( ! empty( $adults ) ) {
				$person_ids = $adults;
			}
		}

		foreach ( $person_ids as $person_id ) {
			$reason = self::resolve( $person_id, $season );
			if ( $reason !== null ) {
				return [
					'person_id' => $person_id,
					'reason'    => $reason,
				];
			}
		}

		foreach ( $child_ids as $child_id ) {
			$reason = self::resolve_child_volunteer_role( $child_id );
			if ( $reason !== null ) {
				return [
					'person_id' => $child_id,
					'reason'    => $reason,
				];
			}
		}

		return null;
	}

	/**
	 * Any active volunteering by a child covers the family's shared duty.
	 *
	 * Use actual roles, not the cached Sportlink volunteer flag. The configured
	 * staff list is not exhaustive for children: other team support roles count
	 * too, using the existing volunteer-role classification.
	 */
	private static function resolve_child_volunteer_role( int $person_id ): ?string {
		if ( get_post_type( $person_id ) !== 'person' || get_post_status( $person_id ) === 'trash' ) {
			return null;
		}

		$work_history = PersonColumns::field( $person_id, 'work_history' );
		$work_history = is_array( $work_history ) ? $work_history : [];
		if ( self::has_active_commissie_in_history( $work_history ) ) {
			return self::REASON_COMMISSIE;
		}
		if ( self::has_active_staff_role_in_history( $work_history ) ) {
			return self::REASON_STAFF;
		}
		foreach ( $work_history as $position ) {
			if ( VolunteerStatus::is_position_current( $position ) && VolunteerStatus::is_volunteer_position( $position ) ) {
				return self::REASON_STAFF;
			}
		}

		return null;
	}

	/**
	 * Build a human-readable label for an exemption reason.
	 *
	 * @param string $reason One of self::REASON_*.
	 * @return string Dutch label suitable for UI.
	 */
	public static function reason_label( string $reason ): string {
		switch ( $reason ) {
			case self::REASON_COMMISSIE:
				return 'Actief commissielid';
			case self::REASON_STAFF:
				return 'Actieve staf- of vrijwilligersrol';
			case self::REASON_PAID:
				return 'Betaalde vrijwilliger';
			case self::REASON_MANUAL:
				return 'Handmatige vrijstelling';
			default:
				return $reason;
		}
	}

	/**
	 * Route 1: is the person currently active in any commissie?
	 *
	 * Mirrors VolunteerStatus::is_volunteer_position() logic but only for
	 * commissie-typed work_history entries. Exempt commissies (rondo_vog_exempt_commissies)
	 * are intentionally still counted here — for the 2-diensten-plicht we care about
	 * actual commissie participation, not VOG scope.
	 */
	public static function has_active_commissie( int $person_id ): bool {
		$work_history = PersonColumns::field( $person_id, 'work_history' );
		if ( empty( $work_history ) || ! is_array( $work_history ) ) {
			return false;
		}

		return self::has_active_commissie_in_history( $work_history );
	}

	/**
	 * Check already-loaded work history for an active commissie position.
	 *
	 * @param array<int, array<string, mixed>> $work_history Person work history.
	 * @return bool Whether an active commissie position exists.
	 */
	private static function has_active_commissie_in_history( array $work_history ): bool {
		foreach ( $work_history as $position ) {
			if ( ! VolunteerStatus::is_position_current( $position ) ) {
				continue;
			}

			$entity_type = $position['entity_type'] ?? '';
			if ( $entity_type === 'commissie' ) {
				return true;
			}

			if ( ! empty( $position['team'] ) ) {
				$post_type = get_post_type( $position['team'] );
				if ( $post_type === 'commissie' ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Route 2: is the person currently in a staff role (trainer, leider, teammanager, …)?
	 *
	 * The list is configurable via VolunteerStatus::OPTION_STAFF_ROLES so the
	 * board can refine it without code changes.
	 */
	public static function has_active_staff_role( int $person_id ): bool {
		$work_history = PersonColumns::field( $person_id, 'work_history' );
		if ( empty( $work_history ) || ! is_array( $work_history ) ) {
			return false;
		}

		return self::has_active_staff_role_in_history( $work_history );
	}

	/**
	 * Check already-loaded work history for an active configured staff role.
	 *
	 * @param array<int, array<string, mixed>> $work_history Person work history.
	 * @return bool Whether an active staff role exists.
	 */
	private static function has_active_staff_role_in_history( array $work_history ): bool {
		$staff_roles = VolunteerStatus::get_staff_roles();
		if ( empty( $staff_roles ) ) {
			return false;
		}

		foreach ( $work_history as $position ) {
			if ( ! VolunteerStatus::is_position_current( $position ) ) {
				continue;
			}

			$job_title = trim( (string) ( $position['job_title'] ?? '' ) );
			if ( $job_title === '' ) {
				continue;
			}

			foreach ( $staff_roles as $staff_role ) {
				if ( strcasecmp( $job_title, (string) $staff_role ) === 0 ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Route 3: is the person flagged as a paid volunteer (and still within the optional end-date)?
	 */
	public static function is_paid_volunteer( int $person_id ): bool {
		$paid = PersonColumns::meta( $person_id, 'betaalde_vrijwilliger' );
		if ( ! self::truthy( $paid ) ) {
			return false;
		}

		$tot = trim( (string) PersonColumns::meta( $person_id, 'vergoeding_tot' ) );
		if ( $tot === '' ) {
			return true; // doorlopend
		}

		$today = gmdate( 'Y-m-d' );
		return $tot >= $today;
	}

	/**
	 * Route 4: is the person manually exempt for this season (or doorlopend)?
	 */
	public static function has_manual_exemption( int $person_id, string $season ): bool {
		$manual = PersonColumns::meta( $person_id, 'vrijgesteld_handmatig' );
		if ( ! self::truthy( $manual ) ) {
			return false;
		}

		$stored = trim( (string) PersonColumns::meta( $person_id, 'vrijstelling_seizoen' ) );

		// Empty seizoen = doorlopend.
		if ( $stored === '' ) {
			return true;
		}

		return $stored === $season;
	}

	/**
	 * native field/post_meta stores booleans inconsistently (0/1, '0'/'1', true/false, ''/'1').
	 */
	private static function truthy( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_numeric( $value ) ) {
			return (int) $value === 1;
		}
		if ( is_string( $value ) ) {
			$value = strtolower( trim( $value ) );
			return in_array( $value, [ '1', 'true', 'yes', 'ja' ], true );
		}
		return false;
	}
}
