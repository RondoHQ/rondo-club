<?php
/** Board summaries reuse existing record and section permissions. */

namespace Rondo\Dashboard;

use Rondo\Core\AccessControl;
use Rondo\People\PersonAggregates;
use Rondo\Fees\SeasonKey;
use Rondo\Fields\Formatter;
use Rondo\Fields\NativeFieldStorage;
use Rondo\Volunteer\VolunteerStatistics;
use Rondo\VOG\VOGRequirement;

final class BoardDashboard {

	/** Return only the board blocks the current user may read. */
	public static function overview(): array {
		if ( ! RoleDashboard::context()['board'] ) {
			return [];
		}
		$data = [];
		if ( current_user_can( 'ledenadministratie' ) ) {
			$data['membership'] = self::membership();
		}
		if ( current_user_can( 'vrijwilligers' ) ) {
			$data['volunteers'] = ( new VolunteerStatistics() )->upcoming_shortages();
		}
		if ( current_user_can( 'vog' ) ) {
			$data['vog'] = self::vog_counts();
		}
		return $data;
	}

	/** Membership dates describe the current season to today, not historical snapshots. */
	private static function membership(): array {
		$season = SeasonKey::current();
		$start  = substr( $season, 0, 4 ) . '-07-01';
		$today  = current_datetime()->format( 'Y-m-d' );
		$data   = [
			'season'       => $season,
			'from'         => $start,
			'to'           => $today,
			'active'       => 0,
			'joined'       => 0,
			'left'         => 0,
			'left_unknown' => 0,
		];
		$ids    = DashboardPeople::ids();
		if ( AccessControl::visible_person_ids_or_null() !== null ) {
			$ids = array_values( array_filter( $ids, [ AccessControl::class, 'can_view_person' ] ) );
		}
		return PersonAggregates::remember( 'membership', $ids, [ $season, $today ], static fn() => self::membership_counts( $ids, $data ) );
	}

	private static function membership_counts( array $ids, array $data ): array {
		$start  = $data['from'];
		$today  = $data['to'];
		$people = NativeFieldStorage::read_post_columns( 'person', $ids, [ 'type_lid', 'spelactiviteit', 'lid_sinds', 'lid_tot', 'former_member' ] );
		foreach ( $people as $person ) {
			$type     = strtolower( trim( (string) $person['type_lid'] ) );
			$activity = trim( (string) $person['spelactiviteit'] );
			// Retain former playing association members for season departures.
			if ( ! in_array( $type, [ 'bondslid', 'oud bondslid' ], true ) ) {
				continue;
			}
			$dates = Formatter::for_wire(
				'person',
				[
					'lid_sinds' => $person['lid_sinds'],
					'lid_tot'   => $person['lid_tot'],
				]
				);
			if ( $activity === '' || $activity === '-' ) {
				// Without historical activity, a departed association member cannot be classified.
				if ( $dates['lid_tot'] && $dates['lid_tot'] >= $start && $dates['lid_tot'] <= $today ) {
					++$data['left_unknown'];
				}
				continue;
			}
			if ( $type === 'bondslid' && ! $person['former_member'] && ( ! $dates['lid_sinds'] || $dates['lid_sinds'] <= $today ) && ( ! $dates['lid_tot'] || $dates['lid_tot'] >= $today ) ) {
				++$data['active'];
			}
			foreach ( [
				'joined' => 'lid_sinds',
				'left'   => 'lid_tot',
			] as $key => $field ) {
				$date = $dates[ $field ];
				if ( is_string( $date ) && $date >= $start && $date <= $today ) {
					++$data[ $key ];
				}
			}
		}
		return $data;
	}

	/** Match the VOG overview: only visible volunteers with a VOG-required role count. */
	public static function vog_counts(): array {
		$counts = [
			'not_submitted_to_justis' => 0,
			'submitted_to_justis'     => 0,
			'expiring_soon'           => 0,
		];
		if ( ! current_user_can( 'vog' ) ) {
			return $counts;
		}
		$cutoff = gmdate( 'Y-m-d', strtotime( '-3 years' ) );
		$soon   = gmdate( 'Y-m-d', strtotime( '+30 days -3 years' ) );
		$ids    = VOGRequirement::get_required_person_ids();
		if ( AccessControl::visible_person_ids_or_null() !== null ) {
			$ids = array_values( array_filter( $ids, [ AccessControl::class, 'can_view_person' ] ) );
		}
		return PersonAggregates::remember( 'vog', $ids, [ $cutoff, $soon ], static fn() => self::count_vog_statuses( $ids, $counts, $cutoff, $soon ) );
	}

	private static function count_vog_statuses( array $ids, array $counts, string $cutoff, string $soon ): array {
		$columns   = NativeFieldStorage::read_post_columns( 'person', $ids, [ 'former_member', 'datum_vog' ] );
		$submitted = NativeFieldStorage::post_meta_snapshot( $ids, [ 'vog_justis_submitted_date' ] );
		foreach ( $columns as $id => $person ) {
			if ( $person['former_member'] ) {
				continue;
			}
			$date = Formatter::for_wire( 'person', [ 'datum_vog' => $person['datum_vog'] ] )['datum_vog'];
			if ( ! $date || $date <= $cutoff ) {
				$sent = $submitted === null ? get_post_meta( $id, 'vog_justis_submitted_date', true ) : maybe_unserialize( $submitted[ $id ]['vog_justis_submitted_date'][0] ?? '' );
				$key  = $sent ? 'submitted_to_justis' : 'not_submitted_to_justis';
				++$counts[ $key ];
			} elseif ( $date <= $soon ) {
				++$counts['expiring_soon'];
			}
		}
		return $counts;
	}
}
