<?php
namespace Rondo\REST;

use Rondo\Core\AccessControl;
use Rondo\Core\Taxonomies;
use Rondo\VOG\VOGEmail;

defined( 'ABSPATH' ) || exit;

/** Scoped read models for Fairplay and the finance dashboard. */
final class DisciplineCases extends Base {
	private const CACHE_GROUP = 'rondo_discipline_v1';

	public function __construct() {
		parent::__construct();
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		$id = [
			'type'    => 'integer',
			'minimum' => 1,
		];
		register_rest_route(
			'rondo/v1',
			'/discipline-cases',
			[
				'methods'             => 'GET',
				'permission_callback' => static fn() => current_user_can( 'fairplay' ),
				'callback'            => [ $this, 'listing' ],
				'args'                => [
					'person_id' => $id,
					'seizoen'   => $id,
				],
			]
		);
		register_rest_route(
			'rondo/v1',
			'/discipline-cases/uninvoiced-count',
			[
				'methods'             => 'GET',
				'permission_callback' => [ $this, 'check_financieel_read_permission' ],
				'callback'            => [ $this, 'uninvoiced_count' ],
			]
		);
	}

	public function listing( $request ) {
		$person = (int) $request['person_id'];
		$season = (int) $request['seizoen'];
		if ( $person && ! AccessControl::can_view_person( $person ) ) {
			return new \WP_Error( 'rest_forbidden', 'Geen toegang tot deze persoon.', [ 'status' => 403 ] );
		}
		return $this->cached( [ 'list', $person, $season ], fn() => $this->rows( $season, $person, ! $person ) );
	}

	public function uninvoiced_count() {
		$season = (int) ( Taxonomies::get_current_season()->term_id ?? 0 );
		return $this->cached(
			[ 'count', $season ],
			function () use ( $season ) {
				$invoices = rest_do_request( '/rondo/v1/invoices/all-invoiced-cases' );
				if ( $invoices->is_error() ) {
					return $invoices;
				}
				$invoiced = array_fill_keys( $invoices->get_data()['case_ids'], true );
				$rows     = $this->rows( $season, 0, false );
				if ( ! is_array( $rows ) ) {
					return $rows;
				}
				$count = 0;
				foreach ( $rows as $row ) {
					$fields  = $row['fields'];
					$charged = $fields['is_charged'] ?? false;
					// Match isDoorbelastNVT and isDoorbelastException in the list.
					if ( isset( $invoiced[ $row['id'] ] ) || $charged === 'exception'
						|| ( ! $charged && (float) ( $fields['administrative_fee'] ?? 0 ) === 0.0 ) ) {
						continue;
					}
					++$count;
				}
				return [ 'count' => $count ];
			}
		);
	}

	/** WordPress rotates these generations on post, metadata and taxonomy writes. */
	private function cached( array $params, callable $build ) {
		$user      = wp_get_current_user();
		$key       = md5(
			wp_json_encode(
			[
				$params,
				$user->ID,
				$user->allcaps,
				get_user_locale(),
				wp_cache_get_last_changed( 'posts' ),
				wp_cache_get_last_changed( 'terms' ),
				get_option( VOGEmail::OPTION_EXEMPT_DISCIPLINE_TEAMS, [] ),
			]
			)
			);
		$cacheable = AccessControl::get_permitted_age_groups() === null;
		$data      = $cacheable ? wp_cache_get( $key, self::CACHE_GROUP ) : false;
		if ( $data === false ) {
			$data = $build();
			if ( ! is_array( $data ) ) {
				return $data;
			}
			if ( $cacheable ) {
				wp_cache_set( $key, $data, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS );
			}
		}
		return new \WP_REST_Response( $data, 200, [ 'Cache-Control' => 'private, no-store' ] );
	}

	/** Retain the native collection's permissions, field serializers and charging exceptions. */
	private function rows( int $season, int $person, bool $names ) {
		$rows = [];
		$page = 1;
		do {
			$request = new \WP_REST_Request( 'GET', '/wp/v2/discipline-cases' );
			$request->set_query_params(
				[
					'page'     => $page,
					'per_page' => 100,
					'_fields'  => $names ? 'id,fields,discipline_person' : 'id,fields',
					'orderby'  => 'date',
					'order'    => 'desc',
				]
				);
			if ( $season ) {
				$request['seizoen'] = $season;
			}
			$filter = static function ( $args, $query ) use ( $person, $request ) {
				if ( $request !== $query ) {
					return $args;
				}
				// Cases from a single sync can share a timestamp across page boundaries.
				$args['orderby'] = [
					'date' => 'DESC',
					'ID'   => 'DESC',
				];
				if ( $person ) {
					$args['meta_query'][] = [
						'key'   => 'person',
						'value' => $person,
					];
				}
				return $args;
			};
			add_filter( 'rest_discipline_case_query', $filter, 10, 2 );
			try {
				$result = rest_do_request( $request );
			} finally {
				remove_filter( 'rest_discipline_case_query', $filter );
			}
			if ( $result->is_error() ) {
				return $result;
			}
			$items = rest_filter_response_fields( $result, rest_get_server(), $request )->get_data();
			array_push( $rows, ...$items );
			++$page;
		} while ( $page <= (int) ( $result->get_headers()['X-WP-TotalPages'] ?? 1 ) );
		return $rows;
	}
}
