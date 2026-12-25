<?php

namespace Tests\Wpunit;

use DateTimeImmutable;
use Rondo\Narrowcasting\SportlinkMatchday;
use Tests\Support\RondoTestCase;

/**
 * Contract tests for the server-only Sportlink matchday adapter.
 */
class NarrowcastingSportlinkTest extends RondoTestCase {

	private const CLIENT_ID = 'ServerOnlyClient123';
	private const CLUB_CODE = 'BBKX38Z';

	/** @var callable|null */
	private $http_filter;

	protected function tear_down(): void {
		if ( $this->http_filter ) {
			remove_filter( 'pre_http_request', $this->http_filter, 10 );
		}

		delete_option( 'rondo_narrowcasting_sportlink_client_id' );
		delete_option( 'rondo_narrowcasting_sportlink_club_code' );
		delete_option( 'rondo_narrowcasting_matchday_cache' );
		delete_transient( 'rondo_narrowcasting_matchday_refresh_lock' );
		delete_transient( 'rondo_narrowcasting_manual_refresh_lock' );
		delete_transient( 'rondo_narrowcasting_sportlink_backoff' );
		parent::tear_down();
	}

	public function test_refresh_normalizes_matchday_data_without_exposing_the_client_id(): void {
		$service = new SportlinkMatchday( false );
		$saved   = $service->update_settings(
			[
				'client_id'          => self::CLIENT_ID,
				'club_relation_code' => self::CLUB_CODE,
			]
		);

		$this->assertTrue( $saved['client_id_configured'] );
		$this->assertSame( '••••••••', $saved['client_id_masked'] );
		$this->assertStringNotContainsString( self::CLIENT_ID, wp_json_encode( $saved ) );

		$today     = wp_date( 'Y-m-d', null, wp_timezone() );
		$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS, wp_timezone() );
		$this->mock_sportlink(
			[
				[
					'wedstrijdcode'            => 'match-100',
					'wedstrijddatum'           => $today . 'T12:30:00+0000',
					'thuisteamlogo'            => 'https://example.test/awc.png',
					'thuisteam'                => 'AWC JO13-1',
					'thuisteamclubrelatiecode' => self::CLUB_CODE,
					'uitteamlogo'              => 'https://example.test/bezoekers.png',
					'uitteam'                  => 'Bezoekers JO13-1',
					'uitteamclubrelatiecode'   => 'OTHER1',
					'veld'                     => 'Veld 2',
					'kleedkamerthuisteam'      => '3',
					'kleedkameruitteam'        => '4',
					'kleedkamerscheidsrechter' => 'S1',
					'status'                   => 'Te spelen',
				],
			],
			[],
			[
				[
					'wedstrijdcode'            => 'result-90',
					'wedstrijddatum'           => $yesterday . 'T15:00:00+0000',
					'thuisteam'                => 'AWC 1',
					'thuisteamclubrelatiecode' => self::CLUB_CODE,
					'uitteam'                  => 'Bezoekers 1',
					'uitteamclubrelatiecode'   => 'OTHER2',
					'uitslag'                  => '3 - 1',
					'status'                   => 'Gespeeld',
				],
			]
		);

		$feed = $service->refresh( true );

		$this->assertFalse( is_wp_error( $feed ) );
		$this->assertCount( 1, $feed['matches'] );
		$this->assertSame( 'home', $feed['matches'][0]['club_side'] );
		$this->assertSame( 'https://example.test/awc.png', $feed['matches'][0]['home_logo_url'] );
		$this->assertSame( 'https://example.test/bezoekers.png', $feed['matches'][0]['away_logo_url'] );
		$this->assertSame( 'Veld 2', $feed['matches'][0]['pitch'] );
		$this->assertSame( '3', $feed['matches'][0]['dressing_rooms']['home'] );
		$this->assertSame( 'S1', $feed['matches'][0]['dressing_rooms']['referee'] );
		$this->assertSame( '3 - 1', $feed['results'][0]['result'] );
		$this->assertSame( 'https://logoapi.voetbal.nl/logo.php?clubcode=' . self::CLUB_CODE, $feed['results'][0]['home_logo_url'] );
		$this->assertSame( 'https://logoapi.voetbal.nl/logo.php?clubcode=OTHER2', $feed['results'][0]['away_logo_url'] );
		$this->assertFalse( $feed['source']['stale'] );
		$this->assertStringNotContainsString( self::CLIENT_ID, wp_json_encode( $feed ) );
		$this->assertStringNotContainsString( self::CLIENT_ID, wp_json_encode( get_option( 'rondo_narrowcasting_matchday_cache' ) ) );
	}

	public function test_week_keeps_all_results_without_expanding_club_tv_or_losing_match_details(): void {
		$service = new SportlinkMatchday( false );
		$service->update_settings(
			[
				'client_id'          => self::CLIENT_ID,
				'club_relation_code' => self::CLUB_CODE,
			]
			);
		$today   = current_datetime()->format( 'Y-m-d' );
		$results = [];
		foreach ( range( 0, 15 ) as $index ) {
			$results[] = [
				'wedstrijdcode'            => 'played-' . $index,
				'wedstrijddatum'           => $today . 'T10:00:00+0200',
				'thuisteam'                => $index % 2 ? 'Bezoekers' : 'AWC',
				'thuisteamclubrelatiecode' => $index % 2 ? 'OTHER1' : self::CLUB_CODE,
				'uitteam'                  => $index % 2 ? 'AWC' : 'Bezoekers',
				'uitteamclubrelatiecode'   => $index % 2 ? self::CLUB_CODE : 'OTHER1',
				'uitslag'                  => '2 - 1',
				'status'                   => 'Gespeeld',
			];
		}
		$duplicate = array_merge(
			$results[0],
			[
				'veld'                => 'Veld 3',
				'kleedkamerthuisteam' => '2',
				'uitslag'             => '',
				'status'              => 'Te spelen',
			]
			);
		$future    = array_merge(
			$duplicate,
			[
				'wedstrijdcode'  => 'future',
				'wedstrijddatum' => current_datetime()->modify( '+6 days' )->format( 'Y-m-d' ) . 'T10:00:00+0200',
			]
			);
		$outside   = array_merge(
			$future,
			[
				'wedstrijdcode'  => 'outside',
				'wedstrijddatum' => current_datetime()->modify( '+7 days' )->format( 'Y-m-d' ) . 'T10:00:00+0200',
			]
			);
		$yesterday = array_merge(
			$results[0],
			[
				'wedstrijdcode'  => 'yesterday',
				'wedstrijddatum' => current_datetime()->modify( '-1 day' )->format( 'Y-m-d' ) . 'T10:00:00+0200',
			]
			);
		$this->mock_sportlink( [ $duplicate, $future, $outside ], [ $results[1], array_merge( $results[1], [ 'wedstrijdcode' => 'cancel-only' ] ) ], array_merge( $results, [ $yesterday ] ) );
		$tv = $service->refresh( true );
		$this->assertCount( 12, $tv['results'] );
		$week = $service->get_week_feed();
		$this->assertCount( 18, $week['matches'] );
		$by_id = array_column( $week['matches'], null, 'id' );
		$this->assertArrayNotHasKey( 'outside', $by_id );
		$this->assertArrayNotHasKey( 'yesterday', $by_id );
		$this->assertSame( '2 - 1', $by_id['played-0']['result'] );
		$this->assertSame( 'Veld 3', $by_id['played-0']['pitch'] );
		$this->assertSame( '2', $by_id['played-0']['dressing_rooms']['home'] );
		$this->assertSame( 'Gespeeld', $by_id['played-0']['status'] );
		$this->assertTrue( $by_id['played-1']['cancelled'] );
		$this->assertTrue( $by_id['cancel-only']['cancelled'] );
		$this->assertSame( 'away', $by_id['played-1']['club_side'] );
		$this->assertFalse( $week['stale'] );
		$cache = get_option( 'rondo_narrowcasting_matchday_cache' );
		$this->assertCount( 17, $cache['feeds']['results']['items'] );
		$old                                      = gmdate( DATE_RFC3339, time() - 2 * DAY_IN_SECONDS );
		$cache['feeds']['results']['fetched_at']  = $old;
		$cache['feeds']['results']['fresh_until'] = $old;
		update_option( 'rondo_narrowcasting_matchday_cache', $cache );
		$week = $service->get_week_feed();
		$this->assertSame( $old, $week['updated_at'] );
		$this->assertTrue( $week['stale'] );
		$this->assertTrue( $week['expired'] );
	}

	public function test_legacy_truncated_results_are_refreshed_even_before_the_old_ttl_expires(): void {
		$service = new SportlinkMatchday( false );
		$service->update_settings(
			[
				'client_id'          => self::CLIENT_ID,
				'club_relation_code' => self::CLUB_CODE,
			]
			);
		$this->mock_sportlink( [], [], [] );
		$service->refresh( true );
		$cache = get_option( 'rondo_narrowcasting_matchday_cache' );
		unset( $cache['feeds']['results']['complete'] );
		update_option( 'rondo_narrowcasting_matchday_cache', $cache );
		$this->assertTrue( $service->get_week_feed()['stale'] );
		$service->refresh();
		$this->assertFalse( $service->get_week_feed()['stale'] );
		$this->assertTrue( get_option( 'rondo_narrowcasting_matchday_cache' )['feeds']['results']['complete'] );
	}

	public function test_failed_refresh_preserves_last_known_good_payload(): void {
		$service = new SportlinkMatchday( false );
		$service->update_settings(
			[
				'client_id'          => self::CLIENT_ID,
				'club_relation_code' => self::CLUB_CODE,
			]
		);

		$today = wp_date( 'Y-m-d', null, wp_timezone() );
		$this->mock_sportlink(
			[
				[
					'wedstrijdcode'            => 'retained-match',
					'wedstrijddatum'           => $today . 'T10:00:00+0000',
					'thuisteam'                => 'AWC JO10-1',
					'thuisteamclubrelatiecode' => self::CLUB_CODE,
					'uitteam'                  => 'Bezoekers JO10-1',
					'uitteamclubrelatiecode'   => 'OTHER3',
				],
			],
			[],
			[]
		);
		$first = $service->refresh( true );
		$this->assertCount( 1, $first['matches'] );

		remove_filter( 'pre_http_request', $this->http_filter, 10 );
		$this->http_filter = static function () {
			return [
				'headers'  => [],
				'body'     => '{}',
				'response' => [
					'code'    => 200,
					'message' => 'OK',
				],
				'cookies'  => [],
			];
		};
		add_filter( 'pre_http_request', $this->http_filter, 10, 3 );

		$second = $service->refresh( true );

		$this->assertFalse( is_wp_error( $second ) );
		$this->assertCount( 1, $second['matches'] );
		$this->assertSame( 'retained-match', $second['matches'][0]['id'] );
		$this->assertStringContainsString( 'geen geldige JSON-feed', $second['source']['last_error'] );
		$this->assertStringNotContainsString( self::CLIENT_ID, $second['source']['last_error'] );
	}

	public function test_upcoming_saturday_feed_selects_that_matchday(): void {
		$service = new SportlinkMatchday( false );
		$service->update_settings(
			[
				'client_id'          => self::CLIENT_ID,
				'club_relation_code' => self::CLUB_CODE,
			]
		);

		$today    = new DateTimeImmutable( 'today', wp_timezone() );
		$saturday = (int) $today->format( 'N' ) === 6 ? $today : $today->modify( 'next saturday' );
		$other    = $saturday->modify( '+1 day' );
		$this->mock_sportlink(
			[
				[
					'wedstrijdcode'            => 'saturday-match',
					'wedstrijddatum'           => $saturday->format( 'Y-m-d' ) . 'T12:30:00+0200',
					'thuisteam'                => 'AWC JO13-1',
					'thuisteamclubrelatiecode' => self::CLUB_CODE,
					'uitteam'                  => 'Bezoekers JO13-1',
					'uitteamclubrelatiecode'   => 'OTHER1',
				],
				[
					'wedstrijdcode'            => 'other-match',
					'wedstrijddatum'           => $other->format( 'Y-m-d' ) . 'T12:30:00+0200',
					'thuisteam'                => 'AWC JO14-1',
					'thuisteamclubrelatiecode' => self::CLUB_CODE,
					'uitteam'                  => 'Bezoekers JO14-1',
					'uitteamclubrelatiecode'   => 'OTHER2',
				],
			],
			[],
			[]
		);
		$service->refresh( true );

		$feed = $service->get_upcoming_saturday_feed( false );

		$this->assertSame( $saturday->format( 'Y-m-d' ), $feed['target_date'] );
		$this->assertCount( 1, $feed['matches'] );
		$this->assertSame( 'saturday-match', $feed['matches'][0]['id'] );
	}

	public function test_access_candidates_include_only_home_matches_and_mark_the_active_window(): void {
		$service = new SportlinkMatchday( false );
		$service->update_settings(
			[
				'client_id'          => self::CLIENT_ID,
				'club_relation_code' => self::CLUB_CODE,
			]
		);

		$starts_at = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+30 minutes' );
		$future    = $starts_at->modify( '+2 days' );
		$this->mock_sportlink(
			[
				[
					'wedstrijdcode'            => 'home-access-match',
					'wedstrijddatum'           => $starts_at->format( DATE_RFC3339 ),
					'thuisteam'                => 'AWC 1',
					'thuisteamclubrelatiecode' => self::CLUB_CODE,
					'uitteam'                  => 'Bezoekers 1',
					'uitteamclubrelatiecode'   => 'OTHER1',
				],
				[
					'wedstrijdcode'            => 'future-access-match',
					'wedstrijddatum'           => $future->format( DATE_RFC3339 ),
					'thuisteam'                => 'AWC 2',
					'thuisteamclubrelatiecode' => self::CLUB_CODE,
					'uitteam'                  => 'Bezoekers 2',
					'uitteamclubrelatiecode'   => 'OTHER3',
				],
				[
					'wedstrijdcode'            => 'away-access-match',
					'wedstrijddatum'           => $starts_at->format( DATE_RFC3339 ),
					'thuisteam'                => 'Andere club 1',
					'thuisteamclubrelatiecode' => 'OTHER2',
					'uitteam'                  => 'AWC 2',
					'uitteamclubrelatiecode'   => self::CLUB_CODE,
				],
			],
			[],
			[]
		);
		$service->refresh( true );

		$feed = $service->get_access_candidates( false );

		$this->assertCount( 2, $feed['matches'] );
		$this->assertSame( 'home-access-match', $feed['matches'][0]['id'] );
		$this->assertTrue( $feed['matches'][0]['is_active'] );
		$this->assertTrue( $feed['matches'][0]['is_selectable'] );
		$this->assertFalse( $feed['matches'][1]['is_selectable'] );
		$this->assertSame( wp_date( 'Y-m-d' ), $feed['local_date'] );
	}

	public function test_cron_refreshes_feeds_that_expire_before_its_next_run(): void {
		$service = $this->service_with_feeds_expiring_in( 60 );
		$calls   = $this->count_sportlink_calls(
			static function () use ( $service ): void {
				$service->run_scheduled_refresh( new DateTimeImmutable( 'today 07:00', wp_timezone() ) );
			}
		);
		$this->assertSame( 3, $calls );

		// Move past the original expiry: the reader must find the feeds that cron renewed.
		$this->age_feeds( 61 );
		$calls = $this->count_sportlink_calls(
			static function () use ( $service ): void {
				$service->get_access_candidates();
			}
		);
		$this->assertSame( 0, $calls );
	}

	public function test_readers_do_not_refresh_a_feed_that_is_still_fresh(): void {
		$service = $this->service_with_feeds_expiring_in( 60 );
		$calls   = $this->count_sportlink_calls(
			static function () use ( $service ): void {
				$service->get_access_candidates();
				$service->get_feed();
			}
		);
		$this->assertSame( 0, $calls );
	}

	/** Return a configured service whose three cached feeds all expire in the given number of seconds. */
	private function service_with_feeds_expiring_in( int $seconds ): SportlinkMatchday {
		$service = new SportlinkMatchday( false );
		$service->update_settings(
			[
				'client_id'          => self::CLIENT_ID,
				'club_relation_code' => self::CLUB_CODE,
			]
		);
		$this->mock_sportlink( [], [], [] );
		$service->refresh( true );

		$cache = get_option( 'rondo_narrowcasting_matchday_cache' );
		foreach ( array_keys( $cache['feeds'] ) as $name ) {
			$cache['feeds'][ $name ]['fresh_until'] = gmdate( DATE_RFC3339, time() + $seconds );
		}
		update_option( 'rondo_narrowcasting_matchday_cache', $cache );

		return $service;
	}

	/** Shift the expiry of every cached feed, as if the given number of seconds had passed. */
	private function age_feeds( int $seconds ): void {
		$cache = get_option( 'rondo_narrowcasting_matchday_cache' );
		foreach ( $cache['feeds'] as $name => $feed ) {
			$cache['feeds'][ $name ]['fresh_until'] = gmdate( DATE_RFC3339, strtotime( $feed['fresh_until'] ) - $seconds );
		}
		update_option( 'rondo_narrowcasting_matchday_cache', $cache );
	}

	/** Count the outbound Sportlink requests made while the callback runs. */
	private function count_sportlink_calls( callable $callback ): int {
		$calls   = 0;
		$counter = static function ( $preempt ) use ( &$calls ) {
			++$calls;
			return $preempt;
		};
		add_filter( 'pre_http_request', $counter, 5 );
		$callback();
		remove_filter( 'pre_http_request', $counter, 5 );

		return $calls;
	}

	/** Install a deterministic pre_http_request response for each Club.Data endpoint. */
	private function mock_sportlink( array $matches, array $cancellations, array $results ): void {
		$this->http_filter = static function ( $preempt, $arguments, $url ) use ( $matches, $cancellations, $results ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$body = [];
			if ( str_ends_with( $path, '/programma' ) ) {
				$body = $matches;
			} elseif ( str_ends_with( $path, '/afgelastingen' ) ) {
				$body = $cancellations;
			} elseif ( str_ends_with( $path, '/uitslagen' ) ) {
				$body = $results;
			}

			$query  = wp_parse_url( $url, PHP_URL_QUERY );
			$params = [];
			wp_parse_str( is_string( $query ) ? $query : '', $params );
			$fields = array_filter( explode( ',', (string) ( $params['velden'] ?? '' ) ) );
			if ( $fields ) {
				$allowed = array_fill_keys( $fields, true );
				$body    = array_map( static fn( array $row ): array => array_intersect_key( $row, $allowed ), $body );
			}

			return [
				'headers'  => [],
				'body'     => wp_json_encode( $body ),
				'response' => [
					'code'    => 200,
					'message' => 'OK',
				],
				'cookies'  => [],
			];
		};
		add_filter( 'pre_http_request', $this->http_filter, 10, 3 );
	}

	public function test_overnight_cron_only_refreshes_expired_feeds(): void {
		$service = $this->service_with_feeds_expiring_in( 60 );
		$run     = static fn() => $service->run_scheduled_refresh( new DateTimeImmutable( 'today 23:00', wp_timezone() ) );
		$this->assertSame( 0, $this->count_sportlink_calls( $run ) );
		$this->age_feeds( 90 );
		$this->assertSame( 3, $this->count_sportlink_calls( $run ) );
	}

	public function test_rate_limit_stops_current_refresh_and_defers_next_refresh(): void {
		$service = $this->service_with_feeds_expiring_in( 60 );
		$limit   = static fn() => [
			'response' => [ 'code' => 429 ],
			'headers'  => [ 'retry-after' => '900' ],
			'body'     => '',
		];
		add_filter( 'pre_http_request', $limit, 20 );
		try {
			$refresh = static fn() => $service->refresh( true );
			$this->assertSame( 1, $this->count_sportlink_calls( $refresh ) );
			$this->assertSame( 0, $this->count_sportlink_calls( $refresh ) );
		} finally {
			remove_filter( 'pre_http_request', $limit, 20 );
		}
		delete_transient( 'rondo_narrowcasting_sportlink_backoff' );
		$this->assertSame( 3, $this->count_sportlink_calls( $refresh ) );
	}
}
