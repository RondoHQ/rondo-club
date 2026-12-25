<?php
/** A current, shared quota and availability ledger for volunteer proposals. */
namespace Rondo\Volunteer;

use Rondo\Core\AccessControl;
use Rondo\Core\PostTitle;
use Rondo\Fees\SeasonKey;
use Rondo\People\CommunicationPolicy;
use Rondo\People\PersonColumns;
final class PlannerContext {
	public array $units          = [];
	public array $slots          = [];
	private array $busy          = [];
	private array $blocks        = [];
	private array $load          = [];
	private array $own_units     = [];
	private array $team_sources  = [];
	private array $pairing_teams = [];
	private array $families      = [];
	private array $companions    = [];
	private PlannerAvailability $availability;
	private string $season;
	private \DateTimeImmutable $now;
	public array $reasons = [];
	/** Facts that no reservation changes, looked up once per person instead of once per place to fill. */
	private array $excluded      = [];
	private array $type_reasons  = [];
	private array $presentations = [];
	/** @param int|null $only_person Build the ledger for this person's own duties only, instead of the whole club. */
	public function __construct( \DateTimeImmutable $now, int|array $exclude_plan = 0, ?array $exclude_row = null, ?string $season = null, ?int $only_person = null ) {
		$this->now          = $now;
		$this->availability = new PlannerAvailability();
		$season             = $season ?? SeasonKey::current( $now->format( 'Y-m-d' ) );
		$this->season       = $season;
		$eligibility        = new VolunteerEligibilityService();
		$units              = $only_person === null ? $eligibility->get_eligible_units( $season ) : $eligibility->get_units_containing( $only_person, $season );
		$units              = ( new VolunteerObligationCalculator() )->decorate_units( $units, $season );
		$exemptions         = VolunteerExemptionResolver::resolve_units( $units, $season );
		$can_view           = AccessControl::person_viewer();
		$members            = array_unique( array_map( 'intval', array_merge( [], ...array_column( $units, 'person_ids' ) ) ) );
		$hidden             = [];
		$available          = [];
		$credits            = [];
		$look_up            = static function () use ( $members, $eligibility, $can_view, $season, &$hidden, &$available, &$credits ): void {
			foreach ( $members as $id ) {
				$hidden[ $id ]    = get_current_user_id() > 0 && ! $can_view( $id );
				$available[ $id ] = $eligibility->may_volunteer( $id ) && CommunicationPolicy::primary_email( $id );
				$credits[ $id ]   = VolunteerDutyCredits::for_season( $id, $season );
			}
		};
		PersonColumns::with( $members, [ 'leeftijdsgroep', 'datum_overlijden', 'email_1', 'email_2', 'volunteer_duty_credits' ], $look_up );
		foreach ( $units as $index => $unit ) {
			if ( array_filter( $unit['person_ids'], static fn( $id ) => $hidden[ $id ] ) ) {
				continue;
			}
			// Keep family links for existing assignees too, even after their quota is filled.
			if ( $unit['kind'] === 'gezin' ) {
				foreach ( array_diff( $unit['person_ids'], $unit['trigger_person_ids'] ) as $parent ) {
					$this->team_sources[ $parent ] = array_unique( array_merge( $this->team_sources[ $parent ] ?? [], $unit['trigger_person_ids'] ) );
					$this->families[ $parent ][]   = $unit['unit_id'];
				}
			}
			if ( $exemptions[ $index ] !== null ) {
				continue;
			}
			$key                 = hash_hmac( 'sha256', $season . '|' . $unit['unit_id'], wp_salt( 'auth' ) );
			$unit['remaining']   = max( 0, $unit['required_count'] - $unit['completed_count'] - $unit['pending_count'] );
			$unit['half']        = [ 0, 0 ];
			$unit['candidates']  = $unit['kind'] === 'gezin' ? array_values( array_diff( $unit['person_ids'], $unit['trigger_person_ids'] ) ) : $unit['person_ids'];
			$unit['candidates']  = array_values( array_filter( $unit['candidates'], static fn( $id ) => $available[ $id ] ) );
			$this->units[ $key ] = $unit;
			if ( $unit['kind'] === 'speler' ) {
				$this->own_units[ (int) $unit['person_ids'][0] ] = $key;
			}
		}
		$year   = (int) substr( $season, 0, 4 );
		$shifts = get_posts(
		[
			'post_type'        => 'dienst_shift',
			'post_status'      => 'publish',
			'numberposts'      => -1,
			'suppress_filters' => true,
			'meta_query'       => [
				[
					'key'     => 'start_datetime',
					'value'   => [ "$year-07-01 00:00:00", ( $year + 1 ) . '-06-30 23:59:59' ],
					'compare' => 'BETWEEN',
					'type'    => 'DATETIME',
				],
			],
		]
		);
		$tokens = [];
		$people = [];
		foreach ( $this->units as $unit ) {
			$people = array_merge( $people, $unit['person_ids'] );
		}
		foreach ( array_unique( $people ) as $person ) {
			foreach ( $credits[ $person ] as $credit ) {
				$date                  = new \DateTimeImmutable( $credit['date'], wp_timezone() );
				$this->load[ $person ] = ( $this->load[ $person ] ?? 0 ) + 1;
				$tokens[ $person ][]   = [
					'completed' => true,
					'start'     => $date,
					'half'      => (int) $date->format( 'n' ) >= 7 ? 0 : 1,
				];
			}
		}
		foreach ( $shifts as $shift ) {
			$assigned = ShiftAssignments::person_ids( $shift->ID );
			if ( $only_person !== null ) {
				$assigned = array_intersect( $assigned, $people );
			}
			if ( ! $assigned ) {
				continue;
			}
			$interval  = PlannerAvailability::interval( $shift->ID );
			$status    = get_post_meta( $shift->ID, 'status', true );
			$completed = $status === 'voltooid' || ( $status === 'geannuleerd' && get_post_meta( $shift->ID, ShiftCancellationService::META_CREDIT, true ) );
			$start     = (string) get_post_meta( $shift->ID, 'start_datetime', true );
			$pending   = in_array( $status, [ 'open', 'vol', '' ], true ) && $start >= $now->format( 'Y-m-d H:i:s' );
			foreach ( $assigned as $person ) {
				$credited = $completed && ! get_post_meta( $shift->ID, '_no_show_' . $person, true );
				if ( ! $credited && ! $pending ) {
					continue;
				}
				$this->load[ $person ] = ( $this->load[ $person ] ?? 0 ) + 1;
				if ( ! $interval ) {
					continue;
				}
				if ( $pending ) {
					$this->busy[ $person ][] = $interval;
				}
				$tokens[ $person ][] = [
					'completed' => $completed,
					'start'     => $interval[0],
					'half'      => (int) $interval[0]->format( 'n' ) >= 7 ? 0 : 1,
				];
			}
		}
		foreach ( $tokens as $person => $items ) {
			usort( $items, static fn( $a, $b ) => (int) $b['completed'] <=> (int) $a['completed'] ?: $a['start'] <=> $b['start'] );
			$own       = $this->own_units[ $person ] ?? null;
			$own_count = $own ? $this->units[ $own ]['required_count'] : 0;
			foreach ( $items as $index => $item ) {
				if ( $own && $index < $own_count ) {
					++$this->units[ $own ]['half'][ $item['half'] ];
				}
				foreach ( $this->units as $key => $unit ) {
					if ( $unit['kind'] === 'gezin' && in_array( $person, $unit['person_ids'], true ) && $index >= $own_count ) {
						++$this->units[ $key ]['half'][ $item['half'] ];
					}
				}
			}
		}
		foreach ( VolunteerPlanner::plans( true ) as $plan ) {
			if ( in_array( $plan->ID, (array) $exclude_plan, true ) ) {
				continue;
			}
			$data = get_post_meta( $plan->ID, '_planner_data', true );
			foreach ( $data['rows'] ?? [] as $index => $row ) {
				if ( $exclude_row === [ $plan->ID, $index ] || ( $row['state'] ?? '' ) !== 'pending' || empty( $row['person_id'] ) ) {
					continue;
				}
				$span = PlannerAvailability::interval( (int) $row['shift_id'] );
				if ( in_array( (int) $row['person_id'], ShiftAssignments::person_ids( (int) $row['shift_id'] ), true ) ) {
					continue;
				}
				if ( $span && $span[0] > $now ) {
					$this->reserve( $row, $span );
				}
			}
		}
	}
	public function reserve( array $row, array $interval ): void {
		if ( SeasonKey::current( $interval[0]->format( 'Y-m-d' ) ) !== $this->season ) {
			return;
		}
		$key    = $row['unit'];
		$person = (int) $row['person_id'];
		if ( isset( $this->units[ $key ] ) ) {
			--$this->units[ $key ]['remaining'];
			++$this->units[ $key ]['half'][ (int) $interval[0]->format( 'n' ) >= 7 ? 0 : 1 ];
		}
		$this->slots[ $row['shift_id'] ]        = ( $this->slots[ $row['shift_id'] ] ?? 0 ) + 1;
		$this->busy[ $person ][]                = $interval;
		$this->load[ $person ]                  = ( $this->load[ $person ] ?? 0 ) + 1;
		$this->companions[ $row['shift_id'] ][] = $person;
	}

	/** Own teams and, for family duties, the current teams of the children. */
	private function pairing_teams( int $person ): array {
		if ( ! isset( $this->pairing_teams[ $person ] ) ) {
			$teams = [];
			foreach ( array_merge( [ $person ], $this->team_sources[ $person ] ?? [] ) as $source ) {
				if ( get_current_user_id() === 0 || AccessControl::can_view_person( (int) $source ) ) {
					$teams = array_merge( $teams, $this->availability->player_teams( (int) $source ) );
				}
			}
			$this->pairing_teams[ $person ] = array_unique( $teams );
		}
		return $this->pairing_teams[ $person ];
	}

	/** A pair is two different people from different family obligations. */
	private function can_pair( int $a, int $b ): bool {
		return $a !== $b
			&& ! array_intersect( $this->families[ $a ] ?? [], $this->families[ $b ] ?? [] )
			&& (bool) array_intersect( $this->pairing_teams( $a ), $this->pairing_teams( $b ) );
	}

	/** Prefer pairs only within the best fairness tier; never relax candidate rules. */
	public function choose_candidate( int $shift, array $options, int $free_slots ): ?array {
		if ( ! $options ) {
			return null;
		}
		$priority  = array_slice( $options[0]['score'], 0, -1 );
		$peers     = array_values( array_filter( $options, static fn( $option ) => array_slice( $option['score'], 0, -1 ) === $priority ) );
		$unpaired  = [];
		$occupants = array_unique( array_merge( ShiftAssignments::person_ids( $shift ), $this->companions[ $shift ] ?? [] ) );
		foreach ( $occupants as $person ) {
			foreach ( $unpaired as $index => $other ) {
				if ( $this->can_pair( (int) $person, $other ) ) {
					unset( $unpaired[ $index ] );
					continue 2;
				}
			}
			$unpaired[] = (int) $person;
		}
		foreach ( $peers as $option ) {
			foreach ( $unpaired as $other ) {
				if ( $this->can_pair( $option['person_id'], $other ) ) {
					return $option;
				}
			}
		}
		// Look ahead before filling an empty pair, so an unpaired first choice
		// does not prevent two equally eligible teammates from working together.
		if ( $free_slots >= 2 ) {
			$by_team = [];
			foreach ( $peers as $option ) {
				foreach ( $this->pairing_teams( $option['person_id'] ) as $team ) {
					$by_team[ $team ][] = $option['person_id'];
				}
			}
			foreach ( $peers as $option ) {
				foreach ( $this->pairing_teams( $option['person_id'] ) as $team ) {
					foreach ( $by_team[ $team ] as $other ) {
						if ( $this->can_pair( $option['person_id'], $other ) ) {
							return $option;
						}
					}
				}
			}
		}
		return $options[0];
	}
	/** Whether this person may still take this shift for this duty. */
	public function accepts( int $shift, int $type, int $person, string $unit ): bool {
		return in_array( $unit, array_column( $this->candidates( $shift, $type, $person ), 'unit' ), true );
	}
	/** The same candidate rules are enforced on generation, editing and publishing. */
	public function candidates( int $shift, ?int $type = null, ?int $only_person = null ): array {
		$this->reasons = [];
		$span          = PlannerAvailability::interval( $shift );
		if ( ! $span || $span[0] <= $this->now ) {
			return [];
		}
		$type       ??= (int) get_post_meta( $shift, 'dienst_type_id', true );
		$requires_iva = ShiftSignupEligibility::requires_iva( $shift, $type );
		$result       = [];
		$half         = (int) $span[0]->format( 'n' ) >= 7 ? 0 : 1;
		$assigned     = array_fill_keys( ShiftAssignments::person_ids( $shift ), true );
		$shift_meta   = get_post_meta( $shift );
		foreach ( $this->units as $key => $unit ) {
			if ( $unit['remaining'] <= 0 ) {
				continue;
			}
			foreach ( $unit['candidates'] as $person ) {
				$person = (int) $person;
				if ( $only_person !== null && $person !== $only_person ) {
					continue;
				}
				$this->excluded[ $person ] = $this->excluded[ $person ] ?? (bool) \Rondo\Fields\Fields::get_for_post( $person, 'planner_excluded' );
				if ( $this->excluded[ $person ] ) {
					$reason                   = 'Op de uitsluitlijst voor automatische indeling';
					$this->reasons[ $reason ] = ( $this->reasons[ $reason ] ?? 0 ) + 1;
					continue;
				}
				if ( $half === 0 && ! empty( $this->load[ $person ] ) ) {
					$reason                   = 'Al een dienst afgerond of ingepland dit seizoen';
					$this->reasons[ $reason ] = ( $this->reasons[ $reason ] ?? 0 ) + 1;
					continue;
				}
				$own = $this->own_units[ $person ] ?? null;
				if ( $unit['kind'] === 'gezin' && $own && $this->units[ $own ]['remaining'] > 0 ) {
					continue;
				}
				if ( isset( $assigned[ $person ] ) || ! empty( $shift_meta[ '_shift_declined_' . $person ][0] ) ) {
					continue;
				}
				$this->blocks[ $person ]                = $this->blocks[ $person ] ?? ShiftSignupEligibility::signup_blocks( $person );
				$missing_iva                            = $requires_iva && in_array( 'iva', $this->blocks[ $person ], true );
				$this->type_reasons[ $type ][ $person ] = $this->type_reasons[ $type ][ $person ] ?? (string) ShiftSignupEligibility::block_reason( $shift, $person, array_diff( $this->blocks[ $person ], [ 'iva' ] ), $type );
				$reason                                 = $this->type_reasons[ $type ][ $person ] ?: $this->availability->reason( $person, $span, $this->busy );
				if ( $reason ) {
					$this->reasons[ $reason ] = ( $this->reasons[ $reason ] ?? 0 ) + 1;
					continue;
				}
				$this->presentations[ $person ] = $this->presentations[ $person ] ?? [ PostTitle::plain( $person ), hash( 'sha256', $this->now->format( 'o-W' ) . '|' . $person ) ];
				[ $name, $tie_breaker ]         = $this->presentations[ $person ];

				$goal     = $half === 0 ? (int) ceil( $unit['required_count'] / 2 ) : (int) floor( $unit['required_count'] / 2 );
				$result[] = [
					'person_id' => $person,
					'name'      => $name,
					'unit'      => $key,
					'remaining' => $unit['remaining'],
					'score'     => [ $this->load[ $person ] ?? 0, (int) $missing_iva, $unit['half'][ $half ] < $goal ? 0 : 1, ( $unit['required_count'] - $unit['remaining'] ) / max( 1, $unit['required_count'] ), $tie_breaker ],
				];
			}
		}
		usort( $result, static fn( $a, $b ) => $a['score'] <=> $b['score'] );
		return $result;
	}
}
