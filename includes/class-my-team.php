<?php
/**
 * Household team rosters with staff contacts and coaching-scoped player contacts.
 *
 * @package Rondo\Teams
 */

namespace Rondo\Teams;

use Rondo\Fields\RepeaterKeys;
use Rondo\Core\AccessControl;
use Rondo\Core\VolunteerStatus;
use Rondo\Fields\Fields;
use Rondo\People\RosterPerson;
use Rondo\Volunteer\VolunteerEligibilityService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MyTeam {

	/** Coaching roles only; the volunteer-exemption list also contains unrelated roles. */
	private const STAFF_ROLES = [
		'trainer',
		'coach',
		'trainer/coach',
		'hoofdtrainer',
		'assistent-trainer',
		'assistent-coach',
		'assistent-trainer/coach',
		'leider',
		'teamleider',
		'teammanager',
	];

	/** Resolve access from the linked person, never from a requested user or team ID. */
	public static function teams_for_user( ?int $user_id = null ): array {
		$user_id   = $user_id ?? get_current_user_id();
		$person_id = $user_id > 0 ? (int) get_user_meta( $user_id, 'rondo_linked_person_id', true ) : 0;
		if ( ! RosterPerson::is_published_person( $person_id ) ) {
			return [];
		}

		$teams        = [];
		$player_roles = array_map( [ self::class, 'normalize_role' ], VolunteerStatus::get_player_roles() );
		// Reuse the personal household boundary: self and linked minor children only.
		foreach ( AccessControl::get_visible_person_ids( $user_id ) as $member_id ) {
			if ( ! RosterPerson::is_published_person( $member_id ) || Fields::get_for_post( $member_id, 'former_member' ) ) {
				continue;
			}
			foreach ( Fields::get_for_post( $member_id, 'work_history' ) ?: [] as $position ) {
				$role     = self::normalize_role( $position['job_title'] ?? '' );
				$is_staff = $member_id === $person_id && in_array( $role, self::STAFF_ROLES, true );
				if ( ! RosterPerson::is_current_position( $position ) || ( ! $is_staff && ! in_array( $role, $player_roles, true ) ) ) {
					continue;
				}
				$team_id = (int) ( $position['team'] ?? 0 );
				$team    = get_post( $team_id );
				if ( ! $team || $team->post_type !== 'team' || $team->post_status !== 'publish' ) {
					continue;
				}
				$teams[ $team_id ] = [
					'id'                => $team_id,
					'name'              => html_entity_decode( get_the_title( $team_id ), ENT_QUOTES, 'UTF-8' ),
					'can_view_contacts' => $is_staff || ( $teams[ $team_id ]['can_view_contacts'] ?? false ),
				];
			}
		}
		usort( $teams, static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );
		return $teams;
	}

	/**
	 * Return player identities and staff contacts, adding player contacts for coaches.
	 *
	 * This grants no general person access. The internal roster scan bypasses the
	 * household query filter only after resolving current team assignments. Both
	 * player membership and contact access are checked separately for each team.
	 */
	public static function rosters(): array {
		$teams = self::teams_for_user();
		if ( ! $teams ) {
			return [];
		}
		$by_team = [];
		foreach ( $teams as $team ) {
			$by_team[ $team['id'] ] = $team + [
				'calendar_url' => TeamMatches::calendar_url( $team['id'] ),
				'players'      => [],
				'staff'        => [],
			];
		}
		$candidates = get_posts(
			[
				'post_type'        => 'person',
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'fields'           => 'ids',
				'meta_query'       => [ RepeaterKeys::teams( array_keys( $by_team ) ) ],
			]
		);
		$people     = RosterIndex::current_candidates( $candidates, array_keys( $by_team ) );
		if ( $people ) {
			_prime_post_caches( $people, false );
			RosterPerson::prime_thumbnails( $people );
		}
		$player_roles = array_map( [ self::class, 'normalize_role' ], VolunteerStatus::get_player_roles() );
		$parents      = new VolunteerEligibilityService();
		$parent_ids   = [];
		foreach ( $people as $person_id ) {
			if ( Fields::get_for_post( $person_id, 'former_member' ) ) {
				continue;
			}
			$player         = null;
			$player_contact = null;
			$staff_contact  = null;
			foreach ( Fields::get_for_post( $person_id, 'work_history' ) ?: [] as $position ) {
				$team_id = (int) ( $position['team'] ?? 0 );
				$role    = trim( $position['job_title'] ?? '' );
				if ( ! isset( $by_team[ $team_id ] ) || ! RosterPerson::is_current_position( $position ) || $role === '' ) {
					continue;
				}
				// Staff contacts are available to every viewer of this team, never their parents' contacts.
				if ( ! in_array( self::normalize_role( $role ), $player_roles, true ) ) {
					if ( $staff_contact === null ) {
						$staff_contact              = RosterPerson::contact( $person_id );
						$staff_contact['thumbnail'] = get_the_post_thumbnail_url( $person_id, 'thumbnail' ) ?: null;
					}
					$roles                                      = $by_team[ $team_id ]['staff'][ $person_id ]['roles'] ?? [];
					$roles[]                                    = $role;
					$by_team[ $team_id ]['staff'][ $person_id ] = $staff_contact + [ 'roles' => array_values( array_unique( $roles ) ) ];
					continue;
				}
				if ( $player === null ) {
					$player              = RosterPerson::identity( $person_id );
					$player['thumbnail'] = get_the_post_thumbnail_url( $person_id, 'thumbnail' ) ?: null;
				}
				if ( ! $by_team[ $team_id ]['can_view_contacts'] ) {
					$by_team[ $team_id ]['players'][ $person_id ] = $player;
					continue;
				}
				if ( $player_contact === null ) {
					$player_contact              = RosterPerson::contact( $person_id );
					$player_contact['thumbnail'] = $player['thumbnail'];
					$parent_ids[ $person_id ]    = $parents->find_parents( $person_id );
				}
				$by_team[ $team_id ]['players'][ $person_id ] = $player_contact;
			}
		}
		// Only coach-authorized players have parent IDs. Never add contacts
		// to a second team where the same player is visible by name only.
		$contacts = [];
		$ids      = array_unique( array_merge( ...array_values( $parent_ids ) ) );
		if ( $ids ) {
			_prime_post_caches( $ids, false );
			foreach ( $ids as $id ) {
				if ( RosterPerson::is_published_person( $id ) ) {
					$contacts[ $id ] = RosterPerson::contact( $id );
				}
			}
		}
		foreach ( $by_team as &$team ) {
			if ( $team['can_view_contacts'] ) {
				foreach ( $team['players'] as $id => &$entry ) {
					$entry['parents'] = [];
					foreach ( $parent_ids[ $id ] ?? [] as $parent_id ) {
						if ( isset( $contacts[ $parent_id ] ) ) {
							$entry['parents'][] = $contacts[ $parent_id ];
						}
					}
				}
				unset( $entry );
			}
			usort( $team['players'], static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );
			usort( $team['staff'], static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );
		}
		unset( $team );
		return array_values( $by_team );
	}

	private static function normalize_role( string $role ): string {
		return strtolower( trim( $role ) );
	}
}
