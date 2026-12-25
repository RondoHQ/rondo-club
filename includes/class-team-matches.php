<?php
/**
 * Season programme and subscription calendars for teams.
 */

namespace Rondo\Teams;

use DateTimeImmutable;
use Rondo\Fields\Fields;
use Rondo\Narrowcasting\SportlinkMatchday;

class TeamMatches {

	private const CACHE_KEY        = '_rondo_team_matches_cache';
	private const TTL              = 15 * MINUTE_IN_SECONDS;
	private const DURATION_VERSION = 1;

	/** Longest a stored schedule may be shown while the newest one is being fetched. */
	private const STORED_MAX_AGE = 6 * HOUR_IN_SECONDS;

	/** Planned elapsed minutes, including maximum KNVB breaks (2026/27 rules). */
	public static function duration_minutes( array $team, array $directory ): ?int {
		$durations = [];
		foreach ( $directory as $row ) {
			if ( $team['teamcode'] <= 0 || (int) ( $row['teamcode'] ?? 0 ) !== $team['teamcode'] || ! empty( $row['local_names'] ) || ( $row['teamsoort'] ?? '' ) !== 'bond' || ( $row['competitiesoort'] ?? '' ) !== 'regulier' ) {
				continue;
			}
			$competition = mb_strtolower( (string) ( $row['competitienaam'] ?? '' ) );
			// Tournaments, small-sided senior football and futsal have different schedules.
			if ( ( $row['kalespelsoort'] ?? '' ) !== 'VE' || preg_match( '/7\s*[xv]\s*7|9\s*[xv]\s*9|toernooi|walking|g-voetbal/i', $competition ) ) {
				return null;
			}
			$age_text = (string) ( $row['leeftijdscategorie'] ?? '' ) . ' ' . $competition;
			preg_match( '/(?:onder\s*|\b[jm]?o)(\d{1,2})\b/i', $age_text, $age_match );
			$age = (int) ( $age_match[1] ?? 0 );
			preg_match( '/(?:divisie\s*(\d+)|(\d+)e?\s+divisie)/i', (string) ( $row['klasse'] ?? '' ), $division_match );
			$division = (int) ( ( $division_match[1] ?? '' ) ?: ( $division_match[2] ?? 0 ) );
			$girls    = ( $row['geslacht'] ?? '' ) === 'vrouw';
			$minutes  = [
				8  => 54,
				9  => 54,
				10 => 64,
				11 => 79,
				12 => 79,
				13 => 75,
				14 => 85,
				15 => 85,
				16 => 95,
				17 => 95,
				19 => 105,
				20 => 105,
				21 => 105,
				23 => 105,
			][ $age ] ?? null;
			if ( $age === 0 && str_contains( mb_strtolower( (string) ( $row['leeftijdscategorie'] ?? '' ) ), 'senior' ) ) {
				$minutes = 105;
			}
			if ( ! $girls && $division > 0 && ( ( $age === 13 && $division <= 2 ) || ( in_array( $age, [ 15, 17 ], true ) && $division <= 3 ) ) ) {
				$minutes += 10;
			}
			if ( $minutes === null ) {
				return null;
			}
			$durations[] = $minutes;
		}
		$durations = array_unique( $durations );
		return count( $durations ) === 1 ? reset( $durations ) : null;
	}

	/** Resolve the current season in the WordPress timezone. */
	public static function season(): array {
		$today = new DateTimeImmutable( 'today', wp_timezone() );
		$year  = (int) $today->format( 'Y' ) - ( (int) $today->format( 'n' ) < 7 ? 1 : 0 );
		return [
			'key'   => $year . '-' . ( $year + 1 ),
			'start' => $year . '-07-01',
			'end'   => ( $year + 1 ) . '-07-01',
		];
	}

	/** Match names exactly, ignoring presentation-only whitespace and case. */
	private static function name_key( string $value ): string {
		return mb_strtolower( trim( preg_replace( '/\s+/u', ' ', str_replace( [ '’', '‘' ], "'", html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) ) ) ) );
	}

	/** Read the club directory without ever exposing the server credential. */
	private function directory() {
		$key    = 'rondo_team_match_directory';
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$source = new SportlinkMatchday( false );
		$rows   = [];
		foreach ( [ 'NEE', 'JA' ] as $local_names ) {
			$result = $source->request( 'teams', [ 'gebruiklokaleteamgegevens' => $local_names ] );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			foreach ( $result as $row ) {
				$row['local_names'] = $local_names === 'JA';
				$rows[]             = $row;
			}
		}
		set_transient( $key, $rows, HOUR_IN_SECONDS );
		return $rows;
	}

	/** Resolve canonical union names or club-local names; never guess between teams. */
	public function resolve_team( int $team_id, array $directory ): ?array {
		$name       = self::name_key( get_the_title( $team_id ) );
		$public_id  = (string) Fields::get_for_post( $team_id, 'publicteamid' );
		$is_local   = str_starts_with( $public_id, 'CT' );
		$activity   = mb_strtolower( (string) Fields::get_for_post( $team_id, 'activiteit' ) );
		$candidates = [];
		foreach ( $directory as $row ) {
			if ( (bool) $row['local_names'] !== $is_local || self::name_key( (string) ( $row['teamnaam'] ?? '' ) ) !== $name ) {
				continue;
			}
			if ( ! $is_local && ( $row['teamsoort'] ?? '' ) !== 'bond' ) {
				continue;
			}
			$day_mismatch = false;
			foreach ( [ 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag', 'zondag' ] as $day ) {
				if ( str_contains( $activity, $day ) && ! str_contains( mb_strtolower( (string) ( $row['spelsoort'] ?? '' ) ), $day ) && ( $row['teamsoort'] ?? '' ) === 'bond' ) {
					$day_mismatch = true;
				}
			}
			if ( $day_mismatch ) {
				continue;
			}
			$union              = (int) ( $row['teamcode'] ?? -1 );
			$local              = (int) ( $row['lokaleteamcode'] ?? -1 );
			$key                = $union > 0 ? 'team:' . $union : 'local:' . $local;
			$candidates[ $key ] = [
				'teamcode'       => $union,
				'lokaleteamcode' => $local,
			];
		}
		if ( count( $candidates ) !== 1 ) {
			return null;
		}
		$match        = reset( $candidates );
		$match['ids'] = [];
		foreach ( $directory as $row ) {
			if ( $match['teamcode'] > 0 && (int) ( $row['teamcode'] ?? -1 ) === $match['teamcode'] ) {
				$match['ids'][] = $match['teamcode'];
				if ( (int) ( $row['lokaleteamcode'] ?? -1 ) > 0 ) {
					$match['ids'][] = (int) $row['lokaleteamcode'];
				}
			}
		}
		if ( $match['lokaleteamcode'] > 0 ) {
			$match['ids'][] = $match['lokaleteamcode'];
		}
		$match['ids'] = array_values( array_unique( $match['ids'] ) );
		return $match;
	}

	/** The Sportlink identity a stored schedule belongs to. */
	private static function identity( int $team_id ): string {
		return (string) Fields::get_for_post( $team_id, 'publicteamid' ) . '|' . (string) Fields::get_for_post( $team_id, 'activiteit' );
	}

	/** Read the stored schedule, unless it belongs to another season or Sportlink team. */
	private static function stored( int $team_id ): array {
		$cache = get_post_meta( $team_id, self::CACHE_KEY, true );
		return is_array( $cache ) && ( $cache['season'] ?? '' ) === self::season()['key'] && ( $cache['identity'] ?? '' ) === self::identity( $team_id ) ? $cache : [];
	}

	/** The last fetched schedule, or null when it is missing or too old. Never calls Sportlink and never writes. */
	public function get_stored_feed( int $team_id ): ?array {
		$cache   = self::stored( $team_id );
		$updated = strtotime( (string) ( $cache['updated_at'] ?? '' ) );
		return $updated && time() - $updated < self::STORED_MAX_AGE ? $this->response( $cache ) : null;
	}

	/** Fetch a whole season, retaining history and last-known-good data on outages. */
	public function get_feed( int $team_id ) {
		$season   = self::season();
		$identity = self::identity( $team_id );
		$cache    = self::stored( $team_id );
		if ( ( $cache['retry_after'] ?? 0 ) > time() && ( ( ( $cache['duration_version'] ?? 0 ) === self::DURATION_VERSION && isset( $cache['matchdays'] ) ) || ! empty( $cache['stale'] ) ) ) {
			return $this->response( $cache );
		}
		$lock = 'rondo_team_matches_lock_' . $team_id;
		if ( get_transient( $lock ) ) {
			// Another request is fetching: tell the page that this is still the previous schedule.
			return $cache ? $this->response( $cache ) + [ 'refreshing' => true ] : new \WP_Error( 'rondo_matches_loading', 'Het wedstrijdprogramma wordt opgehaald. Probeer het zo opnieuw.', [ 'status' => 503 ] );
		}
		set_transient( $lock, 1, MINUTE_IN_SECONDS );
		try {
			$directory = $this->directory();
			if ( is_wp_error( $directory ) ) {
				return $this->failed_refresh( $team_id, $cache );
			}
			$team = $this->resolve_team( $team_id, $directory );
			if ( ! $team ) {
				if ( $cache ) {
					return $this->failed_refresh( $team_id, $cache );
				}
				return [
					'season'     => $season['key'],
					'matched'    => false,
					'matches'    => [],
					'stale'      => false,
					'updated_at' => null,
				];
			}
			$profile = $season['key'] === KnvbMatchdays::data()['season'] ? KnvbMatchdays::resolve( $team, $directory ) : null;
			if ( is_wp_error( $profile ) ) {
				return $this->failed_refresh( $team_id, $cache );
			}
			$duration = self::duration_minutes( $team, $directory );
			$today    = new DateTimeImmutable( 'today', wp_timezone() );
			$monday   = $today->modify( 'monday this week' );
			$start    = new DateTimeImmutable( $season['start'], wp_timezone() );
			$offset   = (int) floor( (int) $monday->diff( $start )->format( '%r%a' ) / 7 );
			$params   = [
				'teamcode'                  => $team['teamcode'],
				'aantaldagen'               => 380,
				'aantalregels'              => 500,
				'weekoffset'                => $offset,
				'thuis'                     => 'JA',
				'uit'                       => 'JA',
				'eigenwedstrijden'          => 'JA',
				'gebruiklokaleteamgegevens' => 'JA',
			];
			if ( $team['teamcode'] <= 0 ) {
				$params['lokaleteamcode'] = $team['lokaleteamcode'];
			}
			$source = new SportlinkMatchday( false );
			$items  = [];
			foreach ( [ 'programma', 'uitslagen' ] as $endpoint ) {
				$rows = $source->request( $endpoint, $params );
				if ( is_wp_error( $rows ) || count( $rows ) >= 500 ) {
					return $this->failed_refresh( $team_id, $cache );
				}
				foreach ( $rows as $row ) {
					// Sportlink also returns unrelated local fixtures for a team-filtered request.
					if ( ! in_array( (int) ( $row['thuisteamid'] ?? -1 ), $team['ids'], true ) && ! in_array( (int) ( $row['uitteamid'] ?? -1 ), $team['ids'], true ) ) {
						continue;
					}
					if ( empty( $row['wedstrijdcode'] ) ) {
						continue;
					}
					$item = $source->normalize_fixture( $row, true );
					if ( ! $item || $item['date'] < $season['start'] || $item['date'] >= $season['end'] ) {
						continue;
					}
					$item['cancelled']        = $item['cancelled'] || preg_match( '/vervallen|geannuleerd|uitgesteld/i', $item['status'] ) === 1;
					$item['home']             = in_array( (int) ( $row['thuisteamid'] ?? -1 ), $team['ids'], true );
					$item['time_known']       = preg_match( '/^\d{1,2}:\d{2}$/', trim( (string) ( $row['aanvangstijd'] ?? '' ) ) ) === 1;
					$item['competition']      = sanitize_text_field( (string) ( $row['competitiesoort'] ?? '' ) );
					$item['duration_minutes'] = $duration;
					$item['location']         = implode( ', ', array_filter( [ $item['location'], sanitize_text_field( (string) ( $row['plaats'] ?? '' ) ) ] ) );
					$items[ $item['id'] ]     = $item;
				}
			}
			$previous = array_column( $cache['matches'] ?? [], null, 'id' );
			foreach ( $previous as $id => $old ) {
				if ( ! isset( $items[ $id ] ) ) {
					// Keep disappeared upcoming events as cancellation tombstones for subscribers.
					if ( $old['date'] >= $today->format( 'Y-m-d' ) ) {
						$old['cancelled'] = true;
						$old['status']    = 'Vervallen';
					}
					$items[ $id ] = $old;
				}
			}
			foreach ( $items as $id => &$item ) {
				$old = $previous[ $id ] ?? [];
				// Retained history and cancellation tombstones also gain an end time once.
				if ( ! array_key_exists( 'duration_minutes', $item ) ) {
					$item['duration_minutes'] = $duration;
				}
				// Expiring logo URLs do not change a calendar event's revision.
				$keys                = [ 'starts_at', 'home_team', 'away_team', 'location', 'pitch', 'status', 'cancelled', 'result', 'time_known', 'competition', 'duration_minutes' ];
				$changed             = array_intersect_key( $item, array_flip( $keys ) ) !== array_intersect_key( $old, array_flip( $keys ) );
				$item['sequence']    = (int) ( $old['sequence'] ?? 0 ) + ( $old && $changed ? 1 : 0 );
				$item['modified_at'] = $changed ? gmdate( DATE_RFC3339 ) : $old['modified_at'];
			}
			unset( $item );
			usort( $items, static fn( $a, $b ) => strcmp( $a['starts_at'], $b['starts_at'] ) );
			$cache = [
				'duration_version' => self::DURATION_VERSION,
				'season'           => $season['key'],
				'identity'         => $identity,
				'matched'          => true,
				'matches'          => array_values( $items ),
				'matchdays'        => KnvbMatchdays::reconcile( KnvbMatchdays::candidates( $profile, $season['key'] ), $items, $cache['matchdays'] ?? [], $today->format( 'Y-m-d' ) ),
				'stale'            => false,
				'updated_at'       => gmdate( DATE_RFC3339 ),
				'retry_after'      => time() + self::TTL,
			];
			update_post_meta( $team_id, self::CACHE_KEY, $cache );
			return $this->response( $cache );
		} finally {
			delete_transient( $lock );
		}
	}

	/** A failed source request must never replace a subscribed calendar with an empty one. */
	private function failed_refresh( int $team_id, array $cache ) {
		if ( ! $cache ) {
			return new \WP_Error( 'rondo_matches_unavailable', 'Sportlink is tijdelijk niet beschikbaar. Probeer het later opnieuw.', [ 'status' => 503 ] );
		}
		$cache['stale']       = true;
		$cache['retry_after'] = time() + MINUTE_IN_SECONDS;
		update_post_meta( $team_id, self::CACHE_KEY, $cache );
		return $this->response( $cache );
	}

	/** Expose only match data and freshness, never internal identity/cache keys. */
	private function response( array $cache ): array {
		return array_intersect_key( $cache, array_flip( [ 'season', 'matched', 'matches', 'matchdays', 'stale', 'updated_at' ] ) );
	}

	/** Reuse the same shareable subscription URL on team and household pages. */
	public static function calendar_url( int $team_id ): string {
		return add_query_arg( 'token', self::token( $team_id ), rest_url( 'rondo/v1/teams/' . $team_id . '/matches.ics' ) );
	}

	/** A stable, team-scoped capability link usable without WordPress cookies. */
	public static function token( int $team_id ): string {
		return hash_hmac( 'sha256', 'team-matches|' . $team_id . '|' . (string) Fields::get_for_post( $team_id, 'publicteamid' ), wp_salt( 'auth' ) );
	}

	/** Escape RFC 5545 TEXT values. */
	private static function escape( string $value ): string {
		return str_replace( [ '\\', "\r\n", "\r", "\n", ';', ',' ], [ '\\\\', '\\n', '\\n', '\\n', '\\;', '\\,' ], $value );
	}

	/** Generate a subscription with stable UIDs, revisions and explicit cancellations. */
	public static function calendar( int $team_id, array $feed ): string {
		$lines = [ 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Rondo Club//Teamwedstrijden//NL', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' . self::escape( html_entity_decode( get_the_title( $team_id ), ENT_QUOTES, 'UTF-8' ) . ' wedstrijden' ), 'X-WR-TIMEZONE:' . wp_timezone_string(), 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H' ];
		foreach ( $feed['matches'] as $item ) {
			$start   = new DateTimeImmutable( $item['starts_at'] );
			$stamp   = gmdate( 'Ymd\THis\Z', strtotime( $item['modified_at'] ) );
			$summary = $item['home_team'] . ' - ' . $item['away_team'];
			if ( $item['result'] !== '' ) {
				$summary .= ' (' . $item['result'] . ')';
			}
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:rondo-match-' . $item['id'] . '-' . $team_id . '@' . wp_parse_url( home_url(), PHP_URL_HOST );
			$lines[] = 'DTSTAMP:' . $stamp;
			$lines[] = 'LAST-MODIFIED:' . $stamp;
			$lines[] = 'SEQUENCE:' . $item['sequence'];
			$lines[] = $item['time_known'] ? 'DTSTART:' . gmdate( 'Ymd\THis\Z', $start->getTimestamp() ) : 'DTSTART;VALUE=DATE:' . $start->format( 'Ymd' );
			if ( $item['time_known'] && ! empty( $item['duration_minutes'] ) ) {
				$lines[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', $start->getTimestamp() + $item['duration_minutes'] * MINUTE_IN_SECONDS );
			}
			$lines[] = 'SUMMARY:' . self::escape( $summary );
			$lines[] = 'LOCATION:' . self::escape( $item['location'] );
			$lines[] = 'DESCRIPTION:' . self::escape( implode( "\n", array_filter( [ $item['competition'], $item['status'], $item['pitch'] ? 'Veld: ' . $item['pitch'] : '', ! $item['time_known'] ? 'Aanvangstijd nog niet bekend.' : '', ! empty( $item['duration_minutes'] ) ? 'Geplande duur: ' . $item['duration_minutes'] . ' minuten inclusief rust en eventuele time-outs; exclusief blessuretijd en verlenging.' : 'Wedstrijdduur niet bekend.' ] ) ) );
			$lines[] = 'STATUS:' . ( $item['cancelled'] ? 'CANCELLED' : 'CONFIRMED' );
			$lines[] = 'END:VEVENT';
		}
		foreach ( $feed['matchdays'] ?? [] as $item ) {
			$stamp   = gmdate( 'Ymd\THis\Z', strtotime( $item['modified_at'] ) );
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:rondo-matchday-' . $team_id . '-' . $item['date'] . '@' . wp_parse_url( home_url(), PHP_URL_HOST );
			$lines[] = 'DTSTAMP:' . $stamp;
			$lines[] = 'LAST-MODIFIED:' . $stamp;
			$lines[] = 'SEQUENCE:' . $item['sequence'];
			$lines[] = 'DTSTART;VALUE=DATE:' . str_replace( '-', '', $item['date'] );
			$lines[] = 'DTEND;VALUE=DATE:' . str_replace( '-', '', $item['end_date'] );
			$lines[] = 'SUMMARY:' . self::escape( html_entity_decode( get_the_title( $team_id ), ENT_QUOTES, 'UTF-8' ) . ' - ' . $item['label'] . ' (voorlopig)' );
			$lines[] = 'DESCRIPTION:' . self::escape( 'Nog geen wedstrijd ingepland. Tegenstander en aanvangstijd volgen zodra de wedstrijd is vastgesteld.' . "\nKNVB Oost 2026/27: " . $item['source_text'] . "\n" . KnvbMatchdays::data()['source'] );
			$lines[] = 'STATUS:' . ( $item['cancelled'] ? 'CANCELLED' : 'TENTATIVE' );
			$lines[] = 'TRANSP:TRANSPARENT';
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		$folded  = [];
		foreach ( $lines as $line ) {
			while ( strlen( $line ) > 75 ) {
				$part     = mb_strcut( $line, 0, 75, 'UTF-8' );
				$folded[] = $part;
				$line     = ' ' . substr( $line, strlen( $part ) );
			}
			$folded[] = $line;
		}
		return implode( "\r\n", $folded ) . "\r\n";
	}
}
