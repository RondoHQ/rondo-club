<?php
/**
 * REST API Endpoints for Invoice Custom Post Type
 *
 * Provides CRUD operations for invoices (facturen) via the REST API at rondo/v1/invoices.
 * Reads require 'financieel_read' (implied by 'financieel'); every write requires 'financieel'.
 */

namespace Rondo\REST;

use Rondo\Finance\InvoiceNumbering;
use Rondo\Finance\InvoicePdfGenerator;
use Rondo\Finance\InvoiceEmailSender;
use Rondo\Finance\InvoiceStatistics;
use Rondo\Finance\InvoiceOverdueStatus;
use Rondo\Finance\PublicPaymentPage;
use Rondo\Finance\RabobankOAuth;
use Rondo\Finance\RabobankPayment;
use Rondo\Finance\MolliePayment;
use Rondo\Finance\MolliePaymentLinks;
use Rondo\Finance\MollieWebhook;
use Rondo\Finance\FinanceServices;
use Rondo\Config\FinanceConfig;
use Rondo\Fields\NativeFieldStorage;
use Rondo\Fields\Registry;
use Rondo\Fields\RepeaterKeys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Invoices extends Base {
	private const LIST_STATUSES = [ 'rondo_draft', 'rondo_sent', 'rondo_paid', 'rondo_overdue', 'rondo_cancelled' ];

	private InvoiceStatistics $invoice_statistics;

	/**
	 * Constructor
	 */
	public function __construct() {
		parent::__construct();
		$this->invoice_statistics = new InvoiceStatistics();
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register REST API routes
	 */
	public function register_routes() {
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/sepa-export',
			[
				'methods'             => [ 'GET', 'POST' ],
				'permission_callback' => [ $this, 'check_financieel_permission' ],
				'callback'            => function ( $request ) {
					$id       = (int) $request['id'];
					$account  = $id > 0 && get_post_type( $id ) === 'rondo_invoice' ? $this->get_invoice_payment_account( $id ) : [];
					$result   = $request->get_method() === 'GET'
						? \Rondo\Finance\CreditSepaExport::prepare( $id, $account )
						: \Rondo\Finance\CreditSepaExport::create( $id, $request->get_json_params() ?: [], $account );
					$response = is_wp_error( $result ) ? rest_convert_error_to_response( $result ) : rest_ensure_response( $result );
					$response->header( 'Cache-Control', 'private, no-store' );
					return $response;
				},
			]
		);

		foreach ( [ 'preview', 'create' ] as $action ) {
			register_rest_route(
				'rondo/v1',
				'/invoices/credits' . ( $action === 'preview' ? '/preview' : '' ),
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'callback'            => static function ( $request ) use ( $action ) {
						return rest_ensure_response( \Rondo\Finance\CreditNotes::$action( $request->get_json_params() ?: [] ) );
					},
				]
				);
		}

		// Recent payment totals and average paid-invoice lead time.
		register_rest_route(
			'rondo/v1',
			'/invoices/statistics',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_invoice_statistics' ],
					'permission_callback' => [ $this, 'check_financieel_read_permission' ],
					'args'                => [
						'invoice_type' => [
							'required'          => false,
							'sanitize_callback' => 'sanitize_key',
							'validate_callback' => static fn( $value ): bool => empty( $value ) || in_array( $value, [ 'membership', 'discipline', 'manual', 'tournament', 'ticket' ], true ),
						],
					],
				],
			]
		);

		// Get invoiced discipline case IDs for a person
		register_rest_route(
			'rondo/v1',
			'/invoices/invoiced-cases',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_invoiced_case_ids' ],
					'permission_callback' => [ $this, 'check_financieel_read_permission' ],
					'args'                => [
						'person_id' => [
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
							'sanitize_callback' => 'absint',
						],
					],
				],
			]
		);

		// Get discipline case IDs that already have invoices (all persons)
		register_rest_route(
			'rondo/v1',
			'/invoices/all-invoiced-cases',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_all_invoiced_case_ids' ],
					'permission_callback' => [ $this, 'check_financieel_read_permission' ],
				],
			]
		);

		// Bulk create invoices from discipline case IDs
		register_rest_route(
			'rondo/v1',
			'/invoices/bulk',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'bulk_create_invoices' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
				],
			]
		);

		// Preview next invoice number
		register_rest_route(
			'rondo/v1',
			'/invoices/next-number',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_next_invoice_number' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'invoice_type' => [
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return empty( $param ) || in_array( $param, [ 'manual', 'discipline', 'membership', 'tournament', 'ticket' ], true );
							},
						],
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/invoices/open-count',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_open_count' ],
				'permission_callback' => [ $this, 'check_financieel_read_permission' ],
			]
		);

		// List invoices
		register_rest_route(
			'rondo/v1',
			'/invoices',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_invoice_list' ],
					'permission_callback' => [ $this, 'check_financieel_read_permission' ],
					'args'                => [
						'status'       => [
							'default'           => '',
							'validate_callback' => function ( $param ) {
								return empty( $param ) || in_array( $param, [ 'draft', 'sent', 'paid', 'overdue', 'cancelled' ], true );
							},
						],
						'person_id'    => [
							'default'           => 0,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
							'sanitize_callback' => 'absint',
						],
						'type'         => [
							'default'           => '',
							'validate_callback' => function ( $param ) {
								return empty( $param ) || in_array( $param, [ 'membership', 'discipline', 'manual', 'tournament', 'ticket' ], true );
							},
						],
						'payment_plan' => [
							'default'           => '',
							'validate_callback' => function ( $param ) {
								return empty( $param ) || in_array( $param, [ 'full', 'quarterly_3', 'monthly_8' ], true );
							},
						],
					],
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_invoice' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
				],
			]
		);

		// Single invoice operations
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_invoice' ],
					'permission_callback' => [ $this, 'check_financieel_read_permission' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
				[
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'delete_invoice' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);

		// Update invoice status
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/status',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'update_invoice_status' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);

		// Add line item to a draft invoice (manual correction/discount)
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/draft-line-items',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'add_draft_line_item' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id'          => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
						'description' => [
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						],
						'amount'      => [
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);

		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/draft-details',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'update_draft_invoice' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);

		// Generate PDF for invoice
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/generate-pdf',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'generate_pdf' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);

		// Download invoice PDF
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/pdf',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'download_pdf' ],
					'permission_callback' => [ $this, 'check_financieel_read_permission' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);

		// Send invoice via email
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/send',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'send_invoice' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id'        => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
						'recipient' => [
							'required'          => false,
							'sanitize_callback' => 'sanitize_email',
							'validate_callback' => function ( $param ) {
								return empty( $param ) || is_email( $param );
							},
						],
					],
				],
			]
		);

		// Schedule (or clear) a future automatic send date for a draft invoice
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/schedule',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'schedule_invoice' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id'                  => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
						'scheduled_send_date' => [
							'required'          => false,
							'sanitize_callback' => 'sanitize_text_field',
						],
					],
				],
			]
		);

		// Resend invoice via email
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/resend',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'resend_invoice' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id'        => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
						'recipient' => [
							'required'          => false,
							'sanitize_callback' => 'sanitize_email',
							'validate_callback' => function ( $param ) {
								return empty( $param ) || is_email( $param );
							},
						],
					],
				],
			]
		);

		// Regenerate payment link for invoice
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/regenerate-payment-link',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'regenerate_payment_link' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);

		// Sign off received payments that did not match the invoice
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/close-payment-reviews',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'close_payment_reviews' ],
				'permission_callback' => [ $this, 'check_financieel_permission' ],
			]
		);

		// Download invoice QR code
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/qr',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'download_qr' ],
					'permission_callback' => [ $this, 'check_financieel_read_permission' ],
					'args'                => [
						'id' => [
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						],
					],
				],
			]
		);

		// Reset payment state (test mode only)
		register_rest_route(
			'rondo/v1',
			'/invoices/(?P<id>\d+)/reset-payment-state',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'reset_payment_state' ],
					'permission_callback' => [ $this, 'check_financieel_permission' ],
					'args'                => [
						'id' => [
							'validate_callback' => fn( $p ) => is_numeric( $p ),
						],
					],
				],
			]
		);

			// Toggle installments disabled flag
			register_rest_route(
				'rondo/v1',
				'/invoices/(?P<id>\d+)/toggle-installments',
				[
					[
						'methods'             => \WP_REST_Server::CREATABLE,
						'callback'            => [ $this, 'toggle_installments' ],
						'permission_callback' => [ $this, 'check_financieel_permission' ],
						'args'                => [
							'id'       => [
								'validate_callback' => fn( $p ) => is_numeric( $p ),
							],
							'disabled' => [
								'required'          => true,
								'type'              => 'boolean',
								'sanitize_callback' => 'rest_sanitize_boolean',
							],
						],
					],
				]
			);

			// Update membership discounts on sent/unpaid invoices
			register_rest_route(
				'rondo/v1',
				'/invoices/(?P<id>\d+)/membership-discount',
				[
					[
						'methods'             => \WP_REST_Server::CREATABLE,
						'callback'            => [ $this, 'update_membership_discount' ],
						'permission_callback' => [ $this, 'check_financieel_permission' ],
						'args'                => [
							'id'                      => [
								'validate_callback' => fn( $p ) => is_numeric( $p ),
							],
							'family_discount_percent' => [
								'required'          => false,
								'validate_callback' => fn( $p ) => is_numeric( $p ),
							],
							'entry_discount_percent'  => [
								'required'          => false,
								'validate_callback' => fn( $p ) => is_numeric( $p ),
							],
						],
					],
				]
			);
	}

	/**
	 * Get rolling payment totals and paid-invoice lead time.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_invoice_statistics( $request ): \WP_REST_Response {
		$invoice_type = sanitize_key( (string) $request->get_param( 'invoice_type' ) );

		return rest_ensure_response( ( new InvoiceStatistics() )->calculate( null, $invoice_type ?: null ) );
	}

	/**
	 * Get discipline case IDs that already have invoices for a person
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response Response containing array of discipline case IDs.
	 */
	public function get_invoiced_case_ids( $request ) {
		$person_id = (int) $request->get_param( 'person_id' );

		// Query all invoices for this person (all non-trash statuses)
		$args = [
			'post_type'      => 'rondo_invoice',
			'post_status'    => self::LIST_STATUSES,
			'posts_per_page' => -1,
			'meta_query'     => [
				[
					'key'     => 'person',
					'value'   => $person_id,
					'compare' => '=',
				],
			],
		];

		return $this->invoiced_case_ids( $args );
	}

	/**
	 * Get all discipline case IDs that already have invoices (across all persons)
	 *
	 * @return \WP_REST_Response Response containing array of discipline case IDs.
	 */
	public function get_all_invoiced_case_ids() {
		// Query all invoices (all non-trash statuses, all persons)
		$args = [
			'post_type'      => 'rondo_invoice',
			'post_status'    => self::LIST_STATUSES,
			'posts_per_page' => -1,
		];

		return $this->invoiced_case_ids( $args );
	}

	/** Read only the line counts and case references for the selected invoices. */
	private function invoiced_case_ids( array $args ): \WP_REST_Response {
		$query = new \WP_Query(
			$args + [
				'fields'        => 'ids',
				'no_found_rows' => true,
			]
			);
		$ids   = $query->posts;
		$keys  = RepeaterKeys::keys( 'line_items', 'discipline_case' );
		$meta  = $keys ? NativeFieldStorage::post_meta_snapshot( $ids, array_merge( [ 'line_items' ], $keys ) ) : null;
		if ( $meta === null && $ids ) {
			_prime_post_caches( $ids, false );
		}
		$definition = Registry::resolve( 'rondo_invoice', 'line_items' );
		$case_ids   = [];
		foreach ( $ids as $id ) {
			$snapshot   = $meta === null ? null : ( $meta[ $id ] ?? [ 'line_items' => [ 0 ] ] );
			$line_items = NativeFieldStorage::read_post( $id, $definition, $snapshot );
			foreach ( $line_items as $item ) {
				if ( ! empty( $item['discipline_case'] ) ) {
					$case_ids[] = (int) $item['discipline_case'];
				}
			}
		}

		// Return unique case IDs
		$case_ids = array_values( array_unique( $case_ids ) );

		return rest_ensure_response( [ 'case_ids' => $case_ids ] );
	}

	/**
	 * Bulk create invoices from an array of discipline case IDs
	 *
	 * Groups cases by person and creates one invoice per person.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response Response containing created invoices and any errors.
	 */
	public function bulk_create_invoices( $request ) {
		$case_ids = $request->get_param( 'case_ids' );

		// Validate: non-empty array
		if ( empty( $case_ids ) || ! is_array( $case_ids ) ) {
			return new \WP_Error(
				'rest_missing_param',
				__( 'case_ids is required and must be a non-empty array.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		// Validate: all numeric
		foreach ( $case_ids as $id ) {
			if ( ! is_numeric( $id ) ) {
				return new \WP_Error(
					'rest_invalid_param',
					__( 'All case_ids must be numeric.', 'rondo' ),
					[ 'status' => 400 ]
				);
			}
		}

		// Load each discipline case and group by person
		$cases_by_person = [];

		foreach ( $case_ids as $case_id ) {
			$case_id = (int) $case_id;
			$case    = get_post( $case_id );

			if ( ! $case || $case->post_type !== 'discipline_case' ) {
				continue; // Skip invalid cases
			}

			// Skip discipline cases for teams configured as charging exceptions.
			if ( $this->is_discipline_case_charging_exception( $case_id ) ) {
				continue;
			}

			$person_id = (int) \Rondo\Fields\Fields::get_for_post( $case_id, 'person' );

			if ( empty( $person_id ) ) {
				continue; // Skip cases without a person
			}

			if ( ! isset( $cases_by_person[ $person_id ] ) ) {
				$cases_by_person[ $person_id ] = [];
			}

			$cases_by_person[ $person_id ][] = $case;
		}

		if ( empty( $cases_by_person ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'No valid discipline cases found.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		// Create one invoice per person group
		$created_invoices = [];
		$errors           = [];

		foreach ( $cases_by_person as $person_id => $person_cases ) {
			// Build line items for this person's cases
			$line_items = [];

			foreach ( $person_cases as $case ) {
				$fields      = \Rondo\Fields\Fields::all_for_post( $case->ID );
				$description = ! empty( $fields['match_description'] ) ? $fields['match_description'] : ( $fields['sanction_description'] ?? '' );
				$amount      = (float) ( $fields['administrative_fee'] ?? 0 );

				$line_items[] = [
					'discipline_case_id' => $case->ID,
					'description'        => $description,
					'amount'             => $amount,
				];
			}

			// Build a WP_REST_Request and call create_invoice
			$sub_request = new \WP_REST_Request( 'POST', '/rondo/v1/invoices' );
			$sub_request->set_param( 'person_id', $person_id );
			$sub_request->set_param( 'line_items', $line_items );
			$sub_request->set_param( 'invoice_type', 'discipline' );

			$result = $this->create_invoice( $sub_request );

			if ( is_wp_error( $result ) ) {
				$errors[] = [
					'person_id' => $person_id,
					'error'     => $result->get_error_message(),
				];
			} else {
				$created_invoices[] = $result->get_data();
			}
		}

		return rest_ensure_response(
			[
				'invoices' => $created_invoices,
				'errors'   => $errors,
			]
		);
	}

	/**
	 * Check whether a discipline case belongs to a team that is exempt from charging.
	 *
	 * @param int $case_id Discipline case post ID.
	 * @return bool True when case should be treated as exception.
	 */
	private function is_discipline_case_charging_exception( int $case_id ): bool {
		$vog_email    = new \Rondo\VOG\VOGEmail();
		$exempt_teams = $vog_email->get_exempt_discipline_teams();
		if ( empty( $exempt_teams ) ) {
			return false;
		}

		$home_team = \Rondo\Fields\Fields::get_for_post( $case_id, 'home_team' );
		$away_team = \Rondo\Fields\Fields::get_for_post( $case_id, 'away_team' );

		$team_id = 0;
		if ( is_numeric( $home_team ) && (int) $home_team > 0 ) {
			$team_id = (int) $home_team;
		} elseif ( is_numeric( $away_team ) && (int) $away_team > 0 ) {
			$team_id = (int) $away_team;
		}

		if ( $team_id > 0 && in_array( $team_id, $exempt_teams, true ) ) {
			return true;
		}

		// Fallback: match by team_name text when home/away team IDs are missing.
		$team_name = \Rondo\Fields\Fields::get_for_post( $case_id, 'team_name' );
		if ( ! is_string( $team_name ) || trim( $team_name ) === '' ) {
			return false;
		}
		$team_name = trim( wp_strip_all_tags( $team_name ) );

		foreach ( $exempt_teams as $exempt_team_id ) {
			$title = get_the_title( (int) $exempt_team_id );
			if ( ! is_string( $title ) || $title === '' ) {
				continue;
			}
			if ( strcasecmp( trim( $title ), $team_name ) === 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get preview of the next invoice number.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response
	 */
	public function get_next_invoice_number( $request ) {
		$invoice_type = sanitize_key( (string) ( $request->get_param( 'invoice_type' ) ?: 'manual' ) );
		if ( ! in_array( $invoice_type, [ 'manual', 'discipline', 'membership', 'tournament', 'ticket' ], true ) ) {
			$invoice_type = 'manual';
		}

		return rest_ensure_response(
			[
				'invoice_number' => InvoiceNumbering::generate_next( $invoice_type, false ),
			]
		);
	}

	/** Count the same stored statuses shown in the list without formatting invoices. */
	public function get_open_count() {
		$this->check_overdue_invoices();
		$query = new \WP_Query(
			[
				'post_type'      => 'rondo_invoice',
				'post_status'    => self::LIST_STATUSES,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'none',
				'no_found_rows'  => true,
				'meta_query'     => [
					[
						'key'     => 'status',
						'value'   => [ 'sent', 'overdue' ],
						'compare' => 'IN',
					],
				],
			]
		);

		return rest_ensure_response( [ 'count' => $query->post_count ] );
	}

	/**
	 * Get list of invoices
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response Response containing invoice list.
	 */
	public function get_invoice_list( $request ) {
		// Update overdue invoices before returning list
		$this->check_overdue_invoices();

		// Build query args
		$args = [
			'post_type'      => 'rondo_invoice',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];

		// Filter by status if provided
		$status = $request->get_param( 'status' );
		if ( ! empty( $status ) ) {
			$args['post_status'] = 'rondo_' . $status;
		} else {
			$args['post_status'] = self::LIST_STATUSES;
		}

		// Initialize meta_query — filters are composed via AND relation
		$args['meta_query'] = [];

		// Filter by person if provided
		$person_id = $request->get_param( 'person_id' );
		if ( ! empty( $person_id ) ) {
			$args['meta_query'][] = [
				'key'     => 'person',
				'value'   => $person_id,
				'compare' => '=',
			];
		}

		// Filter by invoice type if provided
		$type = $request->get_param( 'type' );
		if ( ! empty( $type ) ) {
			if ( $type === 'discipline' ) {
				// Include null/empty invoice_type for legacy discipline invoices
				$args['meta_query'][] = [
					'relation' => 'OR',
					[
						'key'   => 'invoice_type',
						'value' => 'discipline',
					],
					[
						'key'     => 'invoice_type',
						'compare' => 'NOT EXISTS',
					],
					[
						'key'   => 'invoice_type',
						'value' => '',
					],
				];
			} else {
				$args['meta_query'][] = [
					'key'   => 'invoice_type',
					'value' => $type,
				];
			}
		}

		// Filter by payment plan if provided
		$payment_plan = $request->get_param( 'payment_plan' );
		if ( ! empty( $payment_plan ) ) {
			$args['meta_query'][] = [
				'key'   => '_installment_plan',
				'value' => $payment_plan,
			];
		}

		// Add AND relation when multiple meta_query clauses exist
		if ( count( $args['meta_query'] ) > 1 ) {
			$args['meta_query']['relation'] = 'AND';
		}

		// Remove empty meta_query to avoid WP_Query warnings
		if ( empty( $args['meta_query'] ) ) {
			unset( $args['meta_query'] );
		}

		$view = $request->get_param( 'view' );
		if ( in_array( $view, [ 'contribution', 'dashboard', 'table' ], true ) ) {
			$args['fields']        = 'ids';
			$args['no_found_rows'] = true;
			$ids                   = ( new \WP_Query( $args ) )->posts;
			if ( $view === 'dashboard' ) {
				return rest_ensure_response( $this->dashboard_totals( $ids ) );
			}
			if ( $view === 'table' ) {
				return rest_ensure_response( $this->invoice_table( $ids, $request->get_param( 'table_status' ) ) );
			}
			return rest_ensure_response( $this->contribution_invoices( $ids ) );
		}

		// Execute query
		$query   = new \WP_Query( $args );
		$persons = NativeFieldStorage::read_post_columns( 'rondo_invoice', wp_list_pluck( $query->posts, 'ID' ), [ 'person' ] );
		_prime_post_caches( array_unique( array_filter( array_map( 'intval', array_column( $persons, 'person' ) ) ) ), false );
		$invoices = array_map( [ $this, 'format_invoice' ], $query->posts );

		return rest_ensure_response( $invoices );
	}

	/** Use stored status, just like the table. Include drafts in their own counter only. */
	private function dashboard_totals( array $ids ): array {
		$counts  = [
			'draft'   => 0,
			'sent'    => 0,
			'overdue' => 0,
		];
		$amounts = [
			'sent'    => 0.0,
			'overdue' => 0.0,
		];
		foreach ( NativeFieldStorage::read_post_columns( 'rondo_invoice', $ids, [ 'status', 'total_amount' ] ) as $row ) {
			$status = $row['status'] ?: 'draft';
			if ( isset( $counts[ $status ] ) ) {
				++$counts[ $status ];
			}
			if ( isset( $amounts[ $status ] ) ) {
				$amounts[ $status ] += (float) $row['total_amount'];
			}
		}
		return [
			'byStatus'       => $counts,
			'amountByStatus' => $amounts,
		];
	}

	/** Filter on the same field as the client before fetching payment and customer details. */
	private function invoice_table( array $ids, $status ): array {
		$links = NativeFieldStorage::read_post_columns( 'rondo_invoice', $ids, [ 'status', 'person' ] );
		if ( $status !== null && $status !== '' ) {
			$links = array_filter(
				$links,
				static fn( $row ) => $status === 'unpaid'
					? ! in_array( $row['status'], [ 'paid', 'cancelled' ], true )
					: $row['status'] === $status
			);
		}
		if ( ! $links ) {
			return [];
		}
		$ids = array_keys( $links );
		_prime_post_caches( $ids, false );
		$person_ids = array_unique( array_filter( array_map( 'intval', array_column( $links, 'person' ) ) ) );
		$people     = [];
		if ( $person_ids ) {
			_prime_post_caches( $person_ids, false, false );
			$columns = NativeFieldStorage::read_post_columns( 'person', $person_ids, [ 'first_name', 'infix', 'last_name', 'company_name' ] );
			foreach ( $columns as $id => $fields ) {
				if ( get_post_type( $id ) !== 'person' ) {
					continue;
				}
				$fields['company_name'] = trim( (string) $fields['company_name'] );
				$people[ $id ]          = [ 'id' => $id ] + array_map( [ $this, 'sanitize_text' ], $fields );
			}
		}

		$rows = [];
		foreach ( $links as $id => $link ) {
			$post = get_post( $id );
			if ( $post && $post->post_type === 'rondo_invoice' ) {
				$rows[] = $this->format_invoice( $post, true, $people[ (int) $link['person'] ] ?? null );
			}
		}
		return $rows;
	}

	/** Only linked membership and discipline amounts are used for contribution reconciliation. */
	private function contribution_invoices( array $ids ): array {
		$rows   = NativeFieldStorage::read_post_columns( 'rondo_invoice', $ids, [ 'person', 'invoice_type', 'total_amount' ] );
		$rows   = array_filter( $rows, static fn( $row ) => $row['person'] && in_array( $row['invoice_type'], [ 'membership', 'discipline' ], true ) );
		$people = array_unique( array_map( 'intval', array_column( $rows, 'person' ) ) );
		if ( ! $people ) {
			return [];
		}
		_prime_post_caches( $people, false, false );
		$companies = NativeFieldStorage::read_post_columns( 'person', $people, [ 'company_name' ] );
		$output    = [];
		foreach ( $rows as $row ) {
			$id     = (int) $row['person'];
			$person = get_post( $id );
			if ( ! $person || $person->post_type !== 'person' ) {
				continue;
			}
			$company  = trim( (string) $companies[ $id ]['company_name'] );
			$output[] = [
				'person'       => [
					'id'   => $id,
					'name' => $this->sanitize_text( $company !== '' ? $company : $person->post_title ),
				],
				'invoice_type' => $row['invoice_type'],
				'total_amount' => (float) $row['total_amount'],
			];
		}
		return $output;
	}

	/**
	 * Get a single invoice
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing invoice or error.
	 */
	public function get_invoice( $request ) {
		$invoice_id = (int) $request->get_param( 'id' );
		$invoice    = get_post( $invoice_id );

		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Invoice not found.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		InvoiceOverdueStatus::refresh( $invoice_id );
		return rest_ensure_response( $this->format_invoice_detail( get_post( $invoice_id ) ) );
	}

	/**
	 * Create new invoice
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing created invoice or error.
	 */
	public function create_invoice( $request ) {
		$payload = $this->prepare_invoice_payload( $request, 'manual' );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$payload = $this->add_discipline_admin_fee( $payload );

		$invoice_number = InvoiceNumbering::generate_next( $payload['invoice_type'] );
		$post_id        = wp_insert_post(
			[
				'post_type'   => 'rondo_invoice',
				'post_title'  => $invoice_number,
				'post_status' => 'rondo_draft',
				'post_author' => get_current_user_id(),
			]
		);

		if ( is_wp_error( $post_id ) ) {
			return new \WP_Error(
				'rest_cannot_create',
				__( 'Failed to create invoice.', 'rondo' ),
				[ 'status' => 500 ]
			);
		}

		\Rondo\Fields\Fields::update_for_post( $post_id, 'invoice_number', $invoice_number );
		\Rondo\Fields\Fields::update_for_post( $post_id, 'status', 'draft' );
		$this->persist_invoice_payload( $post_id, $payload );

		$invoice = get_post( $post_id );
		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Add the configured administration fee to a new discipline invoice.
	 *
	 * Existing fee rows are preserved so copied invoices do not receive the fee twice.
	 * Credit invoices never receive a positive administration surcharge.
	 *
	 * @param array $payload Normalized invoice payload.
	 * @return array
	 */
	private function add_discipline_admin_fee( array $payload ): array {
		if ( $payload['invoice_type'] !== 'discipline' || $payload['invoice_kind'] !== 'normal' ) {
			return $payload;
		}

		foreach ( $payload['line_items'] as $item ) {
			$description = strtolower( trim( (string) ( $item['description'] ?? '' ) ) );
			if ( empty( $item['discipline_case'] ) && $description === 'administratiekosten' ) {
				return $payload;
			}
		}

		$admin_fee = ( new FinanceConfig() )->get_admin_fee();
		if ( $admin_fee <= 0 ) {
			return $payload;
		}

		$payload['line_items'][]  = [
			'discipline_case' => null,
			'description'     => 'Administratiekosten',
			'amount'          => $admin_fee,
		];
		$payload['total_amount'] += $admin_fee;

		return $payload;
	}

	/**
	 * Update all editable details on a draft invoice.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_draft_invoice( $request ) {
		$invoice_id = (int) $request->get_param( 'id' );
		if ( get_post_meta( $invoice_id, '_credit_calculation', true ) ) {
			return new \WP_Error( 'credit_locked', 'Verwijder dit concept en maak een nieuwe creditnota om de berekening te wijzigen.', [ 'status' => 409 ] );
		}

		$invoice = get_post( $invoice_id );

		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Invoice not found.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		if ( $invoice->post_status !== 'rondo_draft' ) {
			return new \WP_Error(
				'invoice_not_draft',
				__( 'Alleen conceptfacturen kunnen volledig worden bewerkt.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$invoice_type = (string) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_type' );
		$payload      = $this->prepare_invoice_payload( $request, $invoice_type ?: 'manual' );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$this->persist_invoice_payload( $invoice_id, $payload );
		$this->clear_pdf( $invoice_id );

		$invoice = get_post( $invoice_id );
		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Delete a draft invoice
	 *
	 * Permanently deletes a draft invoice, cleaning up associated files (PDF, QR code),
	 * clearing payment data, and resetting linked discipline cases so the invoice number
	 * can be reused by generate_next().
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response confirming deletion or error.
	 */
	public function delete_invoice( $request ) {
		$invoice_id = (int) $request->get_param( 'id' );

		// Validate invoice exists and is correct post type
		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Factuur niet gevonden.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Guard: only draft invoices can be deleted
		if ( $invoice->post_status !== 'rondo_draft' ) {
			return new \WP_Error(
				'invoice_not_draft',
				__( 'Alleen conceptfacturen kunnen worden verwijderd.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		// A test send may have issued a link. Deleting the invoice removes the only trace of it.
		( new MolliePayment() )->archive_payment_links( $invoice_id );
		if ( MolliePaymentLinks::open_ids( $invoice_id )
			&& FinanceServices::mollie()->get_mollie_api_key_for_account( MolliePaymentLinks::account_id( $invoice_id ) ) !== '' ) {
			return new \WP_Error(
				'payment_link_open',
				__( 'De betaallink van dit concept kon niet worden gesloten. Probeer het later opnieuw.', 'rondo' ),
				[ 'status' => 502 ]
			);
		}

		// Clean up PDF file from disk
		$this->clear_pdf( $invoice_id );

		// Clean up QR code file from disk
		$this->clear_qr_code( $invoice_id );

		// Clear payment provider data
		delete_post_meta( $invoice_id, '_rabobank_payment_request_id' );

		// Reset linked discipline cases (is_charged back to empty)
		$line_items = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'line_items' );
		if ( $line_items && is_array( $line_items ) ) {
			foreach ( $line_items as $item ) {
				if ( ! empty( $item['discipline_case'] ) && get_post_type( (int) $item['discipline_case'] ) === 'discipline_case' ) {
					\Rondo\Fields\Fields::update_for_post( (int) $item['discipline_case'], 'is_charged', '' );
				}
			}
		}

		// Force delete (skip trash) so the invoice number is freed for generate_next()
		wp_delete_post( $invoice_id, true );

		return rest_ensure_response(
			[
				'deleted' => true,
				'id'      => $invoice_id,
			]
		);
	}

	/**
	 * Update invoice status
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing updated invoice or error.
	 */
	public function update_invoice_status( $request ) {
		$invoice_id = (int) $request->get_param( 'id' );
		$status     = $request->get_param( 'status' );

		// Validate invoice exists
		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Invoice not found.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Validate status
		if ( empty( $status ) ) {
			return new \WP_Error(
				'rest_missing_param',
				__( 'Status is required.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'status' => 'Status is required' ],
				]
			);
		}

		if ( ! in_array( $status, [ 'draft', 'sent', 'paid', 'overdue', 'cancelled' ], true ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'Invalid status.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'status' => 'Must be "draft", "sent", "paid", "overdue", or "cancelled"' ],
				]
			);
		}

		if ( $invoice->post_status === 'rondo_cancelled' && $status !== 'cancelled' && get_post_meta( $invoice_id, '_credit_calculation', true ) ) {
			return new \WP_Error( 'credit_cancelled', 'Maak een nieuwe creditnota; een vervallen creditnota kan niet worden heropend.', [ 'status' => 409 ] );
		}

		// Paid invoices cannot be cancelled — mark them unpaid first.
		if ( $status === 'cancelled' && $invoice->post_status === 'rondo_paid' ) {
			return new \WP_Error(
				'invoice_paid',
				__( 'Betaalde facturen kunnen niet vervallen. Markeer de factuur eerst als onbetaald.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		// Map status to post_status
		$post_status = 'rondo_' . $status;

		// Update post status
		wp_update_post(
			[
				'ID'          => $invoice_id,
				'post_status' => $post_status,
			]
		);

		// Update native field status field
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'status', $status );

			// If transitioning to "sent", set sent_date and calculate due_date.
			// Skip when reverting from paid/cancelled → sent to preserve original dates.
			$is_reverting_from_paid = ( in_array( $invoice->post_status, [ 'rondo_paid', 'rondo_cancelled' ], true ) && $status === 'sent' );
		if ( $status === 'sent' && ! $is_reverting_from_paid ) {
			$sent_date = current_time( 'Ymd' );
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'sent_date', $sent_date );
			$sender_user_id = get_current_user_id();
			if ( $sender_user_id > 0 ) {
				if ( ! get_post_meta( $invoice_id, '_invoice_sent_by_user_id', true ) ) {
					update_post_meta( $invoice_id, '_invoice_sent_by_user_id', $sender_user_id );
				}
				update_post_meta( $invoice_id, '_invoice_last_sent_by_user_id', $sender_user_id );
			}

			// Calculate due date
			$finance_config    = new FinanceConfig();
			$payment_term_days = $finance_config->get_payment_term_days();
			$due_date          = date( 'Ymd', strtotime( "+{$payment_term_days} days" ) );
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'due_date', $due_date );
		}

			// If transitioning to paid, store audit trail for manual payment marking.
		if ( $status === 'paid' ) {
			update_post_meta( $invoice_id, '_manually_marked_paid_at', current_time( 'mysql' ) );
			$current_user_id = get_current_user_id();
			if ( $current_user_id > 0 ) {
				update_post_meta( $invoice_id, '_manually_marked_paid_by', $current_user_id );
			}

			// Clear any previous "marked unpaid" audit trail.
			delete_post_meta( $invoice_id, '_manually_marked_unpaid_at' );
			delete_post_meta( $invoice_id, '_manually_marked_unpaid_by' );

			// Archive the links before forgetting them, so the invoice cannot be paid twice.
			( new MolliePayment() )->archive_payment_links( $invoice_id );

			// Remove payment artifacts (link/QR/provider IDs).
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', '' );
			delete_post_meta( $invoice_id, '_rabobank_payment_request_id' );
			$this->clear_qr_code( $invoice_id );
		}

			// If transitioning to cancelled (vervallen), store audit trail and disable payment routes.
		if ( $status === 'cancelled' ) {
			update_post_meta( $invoice_id, '_cancelled_at', current_time( 'mysql' ) );
			$current_user_id = get_current_user_id();
			if ( $current_user_id > 0 ) {
				update_post_meta( $invoice_id, '_cancelled_by', $current_user_id );
			}

			// Archive Mollie payment links (full + installments) so the invoice can no longer be paid.
			( new MolliePayment() )->archive_payment_links( $invoice_id );

			// Remove payment artifacts (link/QR/provider IDs). The _payment_token is kept so the
			// public payment page can show a "vervallen" message instead of a broken-link error.
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', '' );
			delete_post_meta( $invoice_id, '_rabobank_payment_request_id' );
			$this->clear_qr_code( $invoice_id );
		} elseif ( $invoice->post_status === 'rondo_cancelled' ) {
			// Leaving cancelled — clear the cancellation audit trail.
			delete_post_meta( $invoice_id, '_cancelled_at' );
			delete_post_meta( $invoice_id, '_cancelled_by' );
		}

			// If transitioning from paid to sent/overdue (marking as unpaid), store audit trail.
		if ( in_array( $status, [ 'sent', 'overdue' ], true ) && $invoice->post_status === 'rondo_paid' ) {
			update_post_meta( $invoice_id, '_manually_marked_unpaid_at', current_time( 'mysql' ) );
			$current_user_id = get_current_user_id();
			if ( $current_user_id > 0 ) {
				update_post_meta( $invoice_id, '_manually_marked_unpaid_by', $current_user_id );
			}

			// Clear the "marked paid" audit trail since the invoice is no longer paid.
			delete_post_meta( $invoice_id, '_manually_marked_paid_at' );
			delete_post_meta( $invoice_id, '_manually_marked_paid_by' );
		}

			// Return updated invoice
			$invoice = get_post( $invoice_id );
			return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Add a manual line item to a draft invoice.
	 *
	 * Used for post-creation corrections, including positive surcharges
	 * or negative discounts.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing updated invoice or error.
	 */
	public function add_draft_line_item( $request ) {
		$invoice_id = (int) $request->get_param( 'id' );
		if ( get_post_meta( $invoice_id, '_credit_calculation', true ) ) {
			return new \WP_Error( 'credit_locked', 'Verwijder dit concept en maak een nieuwe creditnota om de berekening te wijzigen.', [ 'status' => 409 ] );
		}

		$description = sanitize_text_field( (string) $request->get_param( 'description' ) );
		$amount      = round( (float) $request->get_param( 'amount' ), 2 );

		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Factuur niet gevonden.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		if ( $invoice->post_status !== 'rondo_draft' ) {
			return new \WP_Error(
				'invoice_not_draft',
				__( 'Alleen conceptfacturen kunnen worden aangepast.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		if ( trim( $description ) === '' ) {
			return new \WP_Error(
				'invalid_description',
				__( 'Omschrijving is verplicht.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		if ( abs( $amount ) < 0.01 ) {
			return new \WP_Error(
				'invalid_amount',
				__( 'Bedrag moet groter dan 0 zijn.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$line_items = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'line_items' );
		if ( ! is_array( $line_items ) ) {
			$line_items = [];
		}

		$line_items[] = [
			'discipline_case' => null,
			'description'     => $description,
			'amount'          => $amount,
		];

		$new_total = 0.0;
		foreach ( $line_items as $item ) {
			$new_total += (float) ( $item['amount'] ?? 0 );
		}
		$new_total = round( $new_total, 2 );

		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'line_items', $line_items );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'total_amount', $new_total );

		// Existing PDF can have stale totals after manual correction.
		$this->clear_pdf( $invoice_id );

		$invoice = get_post( $invoice_id );
		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Generate PDF for an invoice
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing updated invoice or error.
	 */
	public function generate_pdf( $request ) {
		$invoice_id = (int) $request->get_param( 'id' );

		// Validate invoice exists
		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Invoice not found.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Generate PDF
		$result = InvoicePdfGenerator::generate( $invoice_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Return updated invoice detail (now includes pdf_path)
		$invoice = get_post( $invoice_id );
		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Download invoice PDF
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return void Serves PDF file directly, exits script.
	 */
	public function download_pdf( $request ) {
		$invoice_id = (int) $request->get_param( 'id' );

		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Invoice not found.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		$pdf_path = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'pdf_path' );
		if ( empty( $pdf_path ) ) {
			return new \WP_Error(
				'rest_no_pdf',
				__( 'No PDF generated for this invoice.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Resolve through InvoiceStorage: private location first, legacy
		// uploads as fallback, and never outside the invoice directory.
		$full_path = \Rondo\Finance\InvoiceStorage::resolve( (string) $pdf_path );

		if ( $full_path === null ) {
			return new \WP_Error(
				'rest_file_not_found',
				__( 'PDF file not found on disk.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Get invoice number for filename
		$invoice_number = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_number' );
		$filename       = 'factuur-' . $invoice_number . '.pdf';

		// Serve PDF file directly
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $full_path ) );
		readfile( $full_path );
		exit;
	}

	/**
	 * Download invoice QR code
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return void|\WP_Error Serves QR PNG file directly, exits script.
	 */
	public function download_qr( $request ) {
		$invoice_id = (int) $request->get_param( 'id' );

		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Invoice not found.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		$qr_path = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'qr_code_path' );
		if ( empty( $qr_path ) ) {
			return new \WP_Error(
				'rest_no_qr',
				__( 'No QR code available for this invoice.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		$full_path = \Rondo\Finance\InvoiceStorage::resolve( (string) $qr_path );

		if ( $full_path === null ) {
			return new \WP_Error(
				'rest_file_not_found',
				__( 'QR code file not found on disk.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		$invoice_number = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_number' );
		$filename       = 'qr-' . $invoice_number . '.png';

		header( 'Content-Type: image/png' );
		header( 'Content-Disposition: inline; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $full_path ) );
		readfile( $full_path );
		exit;
	}

	/**
	 * Send invoice via email
	 *
	 * Orchestrates the full send flow: PDF generation, payment link creation,
	 * email delivery, and status transition to Sent.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing updated invoice or error.
	 */
	public function send_invoice( $request ) {
		$id      = (int) $request->get_param( 'id' );
		$reports = get_post_meta( $id, \Rondo\Twelve\BusinessclubInvoicing::REPORTS, true );
		if ( ! $reports ) {
			return $this->send_invoice_once( $request );
		}
		foreach ( (array) $reports as $report_id ) {
			if ( (int) get_post_meta( $report_id, \Rondo\Twelve\BusinessclubInvoicing::CLAIM, true ) !== $id
				|| get_post_meta( $report_id, \Rondo\Twelve\BusinessclubInvoicing::BILLED, true ) ) {
				return new \WP_Error( 'twelve_invoice_allocation', 'De omzetregels zijn niet meer beschikbaar voor dit concept.', [ 'status' => 409 ] );
			}
		}
		$expected = (float) get_post_meta( $id, '_twelve_total_amount', true );
		$items    = (array) \Rondo\Fields\Fields::get_for_post( $id, 'line_items' );
		$actual   = (float) \Rondo\Fields\Fields::get_for_post( $id, 'total_amount' );
		$sum      = array_sum( array_column( $items, 'amount' ) );
		if ( abs( $actual - $expected ) > 0.005 || abs( $sum - $expected ) > 0.005 ) {
			return new \WP_Error( 'twelve_invoice_changed', 'De bedragen wijken af van de gereserveerde omzet. Verwijder het concept en maak een nieuw concept.', [ 'status' => 409 ] );
		}
		$key = 'rondo_twelve_send_lock_' . $id;
		if ( ! add_option( $key, wp_generate_uuid4(), '', false ) ) {
			return new \WP_Error( 'twelve_send_busy', 'Deze factuur wordt al verstuurd.', [ 'status' => 409 ] );
		}
		try {
			return $this->send_invoice_once( $request );
		} finally {
			delete_option( $key );
		}
	}

	/** A second click, or the scheduled sender, waits and then finds that the invoice is no longer a draft. */
	private function send_invoice_once( $request ) {
		return MolliePaymentLinks::locked( (int) $request->get_param( 'id' ), fn() => $this->send_invoice_unlocked( $request ) );
	}

	private function send_invoice_unlocked( $request ) {

		$invoice_id     = (int) $request->get_param( 'id' );
		$test_recipient = $this->get_test_email_recipient( $request );
		$is_test_send   = $test_recipient !== '';

		// Validate invoice exists
		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Factuur niet gevonden.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Check invoice is in draft status
		if ( $invoice->post_status !== 'rondo_draft' ) {
			return new \WP_Error(
				'invoice_not_draft',
				__( 'Alleen conceptfacturen kunnen worden verstuurd.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		// Enforce the schedule before creating payment links, PDFs, or sending mail.
		if ( ! $is_test_send && $this->is_invoice_send_pending( $invoice_id ) ) {
			return new \WP_Error(
				'invoice_send_scheduled',
				__( 'Deze factuur staat ingepland voor een toekomstige datum. Annuleer eerst de inplanning als je de factuur nu wilt versturen.', 'rondo' ),
				[ 'status' => 409 ]
			);
		}

		$credit_validation = \Rondo\Finance\CreditNotes::validate_draft( $invoice_id );
		if ( is_wp_error( $credit_validation ) ) {
			return $credit_validation;
		}

		// Create payment link + QR code BEFORE PDF generation so QR is embedded in PDF.
		// Membership invoices use the public payment page (/betaling/{token}) for plan selection,
		// so skip direct Mollie/Rabobank payment link creation — it would overwrite the token URL.
		$invoice_type   = get_post_meta( $invoice_id, 'invoice_type', true );
		$finance_config = new FinanceConfig();
		$invoice_kind   = get_post_meta( $invoice_id, '_invoice_kind', true ) ?: 'normal';
		$sender_user_id = get_current_user_id();

		if ( $invoice_kind === 'credit' ) {
			// Credit invoices should not create payment links; they represent a financial adjustment.
			( new MolliePayment() )->archive_payment_links( $invoice_id );
			delete_post_meta( $invoice_id, '_rabobank_payment_request_id' );
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', '' );
			$this->clear_qr_code( $invoice_id );
		} elseif ( $invoice_type === 'membership' ) {
			// Membership invoices: QR points to /betaling/{token} plan selection page, or to a
			// direct link when installments are disabled for this invoice.
			$payment_url = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'payment_link' );
			if ( empty( $payment_url ) && FinanceServices::mollie()->get_active_payment_provider() === 'mollie' ) {
				$payment_url = ( new MolliePayment() )->create_payment_link( $invoice_id );
				if ( is_wp_error( $payment_url ) ) {
					return $payment_url;
				}
			}
			if ( ! empty( $payment_url ) ) {
				$qr_result = \Rondo\Finance\QrCodeGenerator::generate( $payment_url, $invoice_id );
				if ( is_wp_error( $qr_result ) ) {
					error_log( 'QR code generation failed for invoice ' . $invoice_id . ': ' . $qr_result->get_error_message() );
				}
			}
		} else {
			// Discipline/other invoices: create direct Mollie/Rabobank payment link + QR.
			$active_provider = FinanceServices::mollie()->get_active_payment_provider();

			if ( $active_provider === 'mollie' ) {
				$mollie_payment = new MolliePayment();
				$payment_result = $mollie_payment->create_payment_link( $invoice_id );
				if ( is_wp_error( $payment_result ) ) {
					error_log( 'Mollie payment link creation failed for invoice ' . $invoice_id . ': ' . $payment_result->get_error_message() );
					return $payment_result;
				} elseif ( ! empty( $payment_result ) ) {
					$qr_result = \Rondo\Finance\QrCodeGenerator::generate( $payment_result, $invoice_id );
					if ( is_wp_error( $qr_result ) ) {
						error_log( 'QR code generation failed for invoice ' . $invoice_id . ': ' . $qr_result->get_error_message() );
					}
				}
			} else {
				$oauth = new RabobankOAuth();
				if ( $oauth->is_connected() ) {
					$payment        = new RabobankPayment( $oauth );
					$payment_result = $payment->create_payment_request( $invoice_id );
					if ( is_wp_error( $payment_result ) ) {
						error_log( 'Rabobank payment link creation failed for invoice ' . $invoice_id . ': ' . $payment_result->get_error_message() );
						return $payment_result;
					}
				}
			}
		}

		// Always (re)generate PDF so QR code and payment link are included
		$pdf_result = InvoicePdfGenerator::generate( $invoice_id );
		if ( is_wp_error( $pdf_result ) ) {
			return $pdf_result;
		}

		// Build email options — redirect to current user in test mode
		$email_options = [];
		if ( $this->is_test_mode_active( $invoice_id ) ) {
			$current_user = wp_get_current_user();
			if ( ! empty( $current_user->user_email ) ) {
				$email_options['override_email'] = $current_user->user_email;
				$email_options['skip_bcc']       = true;
			}
		}
		if ( $is_test_send ) {
			$email_options['override_email'] = $test_recipient;
			$email_options['skip_bcc']       = true;
		}

		$custom_email_subject = (string) get_post_meta( $invoice_id, '_email_subject', true );
		$custom_email_body    = (string) get_post_meta( $invoice_id, '_email_body_override', true );
		if ( trim( $custom_email_subject ) !== '' ) {
			$email_options['subject'] = $custom_email_subject;
		}
		if ( trim( $custom_email_body ) !== '' ) {
			$email_options['template'] = $custom_email_body;
		}

		// Select email template based on invoice kind (credit first) then invoice type
		if ( $invoice_kind === 'credit' && empty( $email_options['template'] ) ) {
			$email_options['template'] = $finance_config->get_credit_email_template();
		}

		$invoice_type = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_type' );
		if ( $invoice_type === 'membership' && empty( $email_options['template'] ) ) {
			$email_options['template'] = $finance_config->get_membership_email_template();
		}

		// Send email via InvoiceEmailSender
		$email_result = InvoiceEmailSender::send( $invoice_id, $email_options );
		if ( is_wp_error( $email_result ) ) {
			return $email_result;
		}

		if ( $is_test_send ) {
			return rest_ensure_response(
				[
					'success'   => true,
					'test_send' => true,
					'recipient' => $test_recipient,
					'invoice'   => $this->format_invoice_detail( get_post( $invoice_id ) ),
				]
			);
		}

		// Transition status to Sent
		wp_update_post(
			[
				'ID'          => $invoice_id,
				'post_status' => 'rondo_sent',
			]
		);

		// Update native field status field
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'status', 'sent' );

		// Clear any pending scheduled-send date now that the invoice is sent.
		delete_post_meta( $invoice_id, '_scheduled_send_date' );
		delete_post_meta( $invoice_id, '_scheduled_send_by_user_id' );

		// Set sent_date
		$sent_date = current_time( 'Ymd' );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'sent_date', $sent_date );

		// Persist who sent the invoice.
		if ( $sender_user_id > 0 ) {
			if ( ! get_post_meta( $invoice_id, '_invoice_sent_by_user_id', true ) ) {
				update_post_meta( $invoice_id, '_invoice_sent_by_user_id', $sender_user_id );
			}
			update_post_meta( $invoice_id, '_invoice_last_sent_by_user_id', $sender_user_id );
		}

		// Calculate and set due_date
		$due_date_override = (string) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'due_date' );
		if ( preg_match( '/^\d{8}$/', $due_date_override ) ) {
			$due_date = $due_date_override;
		} else {
			$config            = new FinanceConfig();
			$payment_term_days = $config->get_payment_term_days();
			$due_date          = date( 'Ymd', strtotime( "+{$payment_term_days} days" ) );
		}
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'due_date', $due_date );

		// Mark linked discipline cases as charged via Rondo
		$line_items = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'line_items' );
		if ( $line_items && is_array( $line_items ) ) {
			foreach ( $line_items as $item ) {
				if ( ! empty( $item['discipline_case'] ) && get_post_type( (int) $item['discipline_case'] ) === 'discipline_case' ) {
					\Rondo\Fields\Fields::update_for_post( (int) $item['discipline_case'], 'is_charged', 'rondo' );
				}
			}
		}

		// Return updated invoice detail
		$invoice = get_post( $invoice_id );
		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Whether a draft must wait for its send date in the WordPress site timezone.
	 *
	 * @param int $invoice_id Invoice post ID.
	 * @return bool
	 */
	private function is_invoice_send_pending( int $invoice_id ): bool {
		$scheduled = (string) get_post_meta( $invoice_id, '_scheduled_send_date', true );
		return get_post_status( $invoice_id ) === 'rondo_draft' && $scheduled > current_time( 'Ymd' );
	}

	/**
	 * Schedule (or clear) the future automatic send date for a draft invoice.
	 *
	 * An empty scheduled_send_date clears the schedule. A future date queues the
	 * invoice for the daily scheduled-send cron sweeper
	 * (InvoiceScheduledSendScheduler), which runs the normal send flow on that day.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function schedule_invoice( $request ) {
		$invoice_id = (int) $request->get_param( 'id' );
		$invoice    = get_post( $invoice_id );

		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error( 'rest_not_found', __( 'Factuur niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}

		if ( $invoice->post_status !== 'rondo_draft' ) {
			return new \WP_Error(
				'invoice_not_draft',
				__( 'Alleen conceptfacturen kunnen worden ingepland.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$raw = (string) $request->get_param( 'scheduled_send_date' );

		// Empty value clears any existing schedule.
		if ( trim( $raw ) === '' ) {
			delete_post_meta( $invoice_id, '_scheduled_send_date' );
			delete_post_meta( $invoice_id, '_scheduled_send_by_user_id' );
			return rest_ensure_response( $this->format_invoice_detail( get_post( $invoice_id ) ) );
		}

		$ymd = self::normalize_scheduled_send_date( $raw );
		if ( $ymd === '' ) {
			return new \WP_Error( 'invalid_date', __( 'Ongeldige verzenddatum.', 'rondo' ), [ 'status' => 400 ] );
		}

		if ( $ymd < current_time( 'Ymd' ) ) {
			return new \WP_Error(
				'date_in_past',
				__( 'De verzenddatum moet vandaag of in de toekomst liggen.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$this->set_invoice_schedule( $invoice_id, $ymd );

		return rest_ensure_response( $this->format_invoice_detail( get_post( $invoice_id ) ) );
	}

	/**
	 * Save a validated send date and start the configured payment term on that day.
	 *
	 * @param int    $invoice_id Invoice post ID.
	 * @param string $ymd Validated send date in Ymd format.
	 */
	private function set_invoice_schedule( int $invoice_id, string $ymd ): void {
		$send_date = \DateTimeImmutable::createFromFormat( '!Ymd', $ymd, wp_timezone() );
		$term_days = ( new FinanceConfig() )->get_payment_term_days();
		$due_date  = $send_date->modify( "+{$term_days} days" )->format( 'Ymd' );

		update_post_meta( $invoice_id, '_scheduled_send_date', $ymd );
		update_post_meta( $invoice_id, '_scheduled_send_by_user_id', get_current_user_id() );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'due_date', $due_date );
		$this->clear_pdf( $invoice_id );
	}

	/**
	 * Normalize a date input (Y-m-d or Ymd) to a valid Ymd string, or '' if invalid.
	 *
	 * @param string $value Raw date value.
	 * @return string
	 */
	private static function normalize_scheduled_send_date( string $value ): string {
		$value = trim( $value );
		if ( preg_match( '/^\d{8}$/', $value ) ) {
			$ymd = $value;
		} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			$ymd = str_replace( '-', '', $value );
		} else {
			return '';
		}

		$year  = (int) substr( $ymd, 0, 4 );
		$month = (int) substr( $ymd, 4, 2 );
		$day   = (int) substr( $ymd, 6, 2 );
		if ( ! checkdate( $month, $day, $year ) ) {
			return '';
		}

		return $ymd;
	}

	/**
	 * Resend invoice email
	 *
	 * Allows re-sending the invoice email for sent or overdue invoices.
	 * Uses the existing InvoiceEmailSender service to send the email again.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing updated invoice or error.
	 */
	public function resend_invoice( $request ) {
		$invoice_id     = (int) $request->get_param( 'id' );
		$sender_user_id = get_current_user_id();
		$test_recipient = $this->get_test_email_recipient( $request );
		$is_test_send   = $test_recipient !== '';

		// Validate invoice exists
		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Factuur niet gevonden.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Check invoice status is sent or overdue
		if ( ! in_array( $invoice->post_status, [ 'rondo_sent', 'rondo_overdue' ], true ) ) {
			return new \WP_Error(
				'invoice_not_sent',
				__( 'Alleen verstuurde of verlopen facturen kunnen opnieuw worden verstuurd.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		// Build email options — redirect to current user in test mode
		$email_options = [];
		if ( $this->is_test_mode_active( $invoice_id ) ) {
			$current_user = wp_get_current_user();
			if ( ! empty( $current_user->user_email ) ) {
				$email_options['override_email'] = $current_user->user_email;
				$email_options['skip_bcc']       = true;
			}
		}
		if ( $is_test_send ) {
			$email_options['override_email'] = $test_recipient;
			$email_options['skip_bcc']       = true;
		}

		$custom_email_subject = (string) get_post_meta( $invoice_id, '_email_subject', true );
		$custom_email_body    = (string) get_post_meta( $invoice_id, '_email_body_override', true );
		if ( trim( $custom_email_subject ) !== '' ) {
			$email_options['subject'] = $custom_email_subject;
		}
		if ( trim( $custom_email_body ) !== '' ) {
			$email_options['template'] = $custom_email_body;
		}

		// Select email template based on invoice kind (credit first) then invoice type
		$invoice_kind = get_post_meta( $invoice_id, '_invoice_kind', true ) ?: 'normal';
		$invoice_type = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_type' );
		$config       = new FinanceConfig();

		if ( $invoice_kind === 'credit' && empty( $email_options['template'] ) ) {
			$email_options['template'] = $config->get_credit_email_template();
		}
		if ( $invoice_type === 'membership' && empty( $email_options['template'] ) ) {
			$email_options['template'] = $config->get_membership_email_template();
		}

		// Ensure payment link and QR code exist before resending
		$existing_payment_link = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'payment_link' );
		if ( $invoice_kind !== 'credit' && empty( $existing_payment_link ) ) {
			$active_provider = FinanceServices::mollie()->get_active_payment_provider();
			if ( $active_provider === 'mollie' ) {
				$mollie_payment = new MolliePayment();
				$payment_result = $mollie_payment->create_payment_link( $invoice_id );
				if ( is_wp_error( $payment_result ) ) {
					return $payment_result;
				}
				if ( ! empty( $payment_result ) ) {
					\Rondo\Finance\QrCodeGenerator::generate( $payment_result, $invoice_id );
				}
			}
		}

		// Send email via InvoiceEmailSender
		$email_result = InvoiceEmailSender::send( $invoice_id, $email_options );
		if ( is_wp_error( $email_result ) ) {
			return $email_result;
		}

		if ( $is_test_send ) {
			return rest_ensure_response(
				[
					'success'   => true,
					'test_send' => true,
					'recipient' => $test_recipient,
					'invoice'   => $this->format_invoice_detail( get_post( $invoice_id ) ),
				]
			);
		}

		// Track who performed the resend.
		if ( $sender_user_id > 0 ) {
			if ( ! get_post_meta( $invoice_id, '_invoice_sent_by_user_id', true ) ) {
				update_post_meta( $invoice_id, '_invoice_sent_by_user_id', $sender_user_id );
			}
			update_post_meta( $invoice_id, '_invoice_last_sent_by_user_id', $sender_user_id );
		}

		// Return updated invoice detail
		$invoice = get_post( $invoice_id );
		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Resolve an optional test recipient from the request payload.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return string
	 */
	private function get_test_email_recipient( \WP_REST_Request $request ): string {
		$recipient = sanitize_email( (string) $request->get_param( 'recipient' ) );
		return is_email( $recipient ) ? $recipient : '';
	}

	/**
	 * Regenerate payment link for an invoice
	 *
	 * Clears the existing payment link and creates a new one for any unpaid invoice.
	 * For Mollie, clears the stored payment ID to bypass idempotency.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing updated invoice or error.
	 */
	public function regenerate_payment_link( \WP_REST_Request $request ) {
		$invoice_id = (int) $request->get_param( 'id' );

		// Validate invoice exists
		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Factuur niet gevonden.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Only unpaid invoices can have payment links regenerated
		$status = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'status' );
		if ( $status === 'paid' ) {
			return new \WP_Error(
				'invoice_paid',
				__( 'Betaalde facturen kunnen geen nieuwe betaallink krijgen.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}
		if ( $status === 'cancelled' ) {
			return new \WP_Error(
				'invoice_cancelled',
				__( 'Vervallen facturen kunnen geen nieuwe betaallink krijgen.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$active_provider = FinanceServices::mollie()->get_active_payment_provider();

		if ( $active_provider === 'mollie' ) {
			$result = MolliePaymentLinks::locked( $invoice_id, fn() => $this->replace_payment_link( $invoice_id ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			// Generate branded QR code from new payment URL (non-blocking)
			if ( ! empty( $result ) ) {
				$qr_result = \Rondo\Finance\QrCodeGenerator::generate( $result, $invoice_id );
				if ( is_wp_error( $qr_result ) ) {
					error_log( 'QR code generation failed for invoice ' . $invoice_id . ': ' . $qr_result->get_error_message() );
				}
			}
		} else {
			$oauth = new RabobankOAuth();
			if ( ! $oauth->is_connected() ) {
				return new \WP_Error(
					'rabobank_not_connected',
					__( 'Rabobank is niet gekoppeld.', 'rondo' ),
					[ 'status' => 400 ]
				);
			}
			$payment = new RabobankPayment( $oauth );
			$result  = $payment->create_payment_request( $invoice_id );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		// Regenerate PDF to reflect new payment link and QR code state
		$pdf_result = InvoicePdfGenerator::generate( $invoice_id );
		if ( is_wp_error( $pdf_result ) ) {
			return $pdf_result;
		}

		// Return updated invoice
		$invoice = get_post( $invoice_id );
		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/** Mark received payments that did not match the invoice as dealt with. */
	public function close_payment_reviews( \WP_REST_Request $request ) {
		$invoice = get_post( (int) $request->get_param( 'id' ) );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error( 'invoice_not_found', __( 'Factuur niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}
		$result = MolliePaymentLinks::locked( $invoice->ID, static fn() => MolliePaymentLinks::close_reviews( $invoice->ID ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Replace the payment link of an unpaid invoice.
	 *
	 * @return string|\WP_Error New payment URL.
	 */
	private function replace_payment_link( int $invoice_id ) {
		$synced = ( new MollieWebhook() )->sync_open_links( $invoice_id );
		if ( is_wp_error( $synced ) ) {
			return $synced;
		}
		if ( $synced ) {
			return new \WP_Error( 'payment_received', __( 'Er blijkt al een betaling te zijn ontvangen. Vernieuw de pagina om de actuele stand te zien.', 'rondo' ), [ 'status' => 409 ] );
		}

		// Members choose a plan and pay installments through the payment page, so keep it. A paid plan
		// that was reopened by hand, for example after a chargeback, needs a link for the whole amount.
		$reopened = MolliePaymentLinks::is_plan_complete( $invoice_id );
		$token    = (string) get_post_meta( $invoice_id, '_payment_token', true );
		if ( ! $reopened && $token !== '' && ! get_post_meta( $invoice_id, '_disable_installments', true ) ) {
			$url = home_url( '/betaling/' . $token );
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', $url );
			return $url;
		}
		if ( ! $reopened && MolliePaymentLinks::has_paid_installment( $invoice_id ) ) {
			return new \WP_Error( 'installment_paid', __( 'Er zijn al termijnen betaald. Een link voor het volledige bedrag zou te veel in rekening brengen.', 'rondo' ), [ 'status' => 409 ] );
		}

		MolliePaymentLinks::retire_all( $invoice_id );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', '' );
		return ( new MolliePayment() )->create_payment_link( $invoice_id );
	}

	/**
	 * Toggle installments disabled flag for a membership invoice.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error Response or error.
	 */
	public function toggle_installments( \WP_REST_Request $request ) {
		$invoice_id = (int) $request->get_param( 'id' );
		$invoice    = get_post( $invoice_id );

		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error( 'not_found', 'Factuur niet gevonden.', [ 'status' => 404 ] );
		}

		$disabled = (bool) $request->get_param( 'disabled' );

		if ( $disabled ) {
			$cleared = MolliePaymentLinks::locked(
				$invoice_id,
				static function () use ( $invoice_id ) {
					$synced = ( new MollieWebhook() )->sync_open_links( $invoice_id );
					if ( is_wp_error( $synced ) ) {
						return $synced;
					}
					if ( $synced || MolliePaymentLinks::has_paid_installment( $invoice_id ) ) {
						return new \WP_Error( 'installment_paid', __( 'Er zijn al termijnen betaald. Termijnbetaling kan niet meer worden uitgeschakeld.', 'rondo' ), [ 'status' => 409 ] );
					}
					return PublicPaymentPage::clear_plan( $invoice_id )
						?: new \WP_Error( 'mollie_archive_failed', __( 'De bestaande betaallink kon niet worden gesloten. Probeer het later opnieuw.', 'rondo' ), [ 'status' => 502 ] );
				}
			);
			if ( is_wp_error( $cleared ) ) {
				return $cleared;
			}
			update_post_meta( $invoice_id, '_disable_installments', '1' );
			// Clear betaling page token — send_invoice() creates a direct Mollie link instead.
			delete_post_meta( $invoice_id, '_payment_token' );
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', '' );
			$this->clear_qr_code( $invoice_id );
		} else {
			delete_post_meta( $invoice_id, '_disable_installments' );
			// Generate betaling page token so member can choose a payment plan.
			PublicPaymentPage::generate_token( $invoice_id );
		}

		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Update family/entry discount percentages on a sent/unpaid membership invoice.
	 *
	 * Guardrails:
	 * - membership invoices only
	 * - sent/overdue only (not draft/paid)
	 * - blocked when a paid installment exists
	 * - blocked when installment Mollie payment links were already issued
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error Response or error.
	 */
	public function update_membership_discount( \WP_REST_Request $request ) {
		$invoice_id              = (int) $request->get_param( 'id' );
		$has_family_param        = $request->get_param( 'family_discount_percent' ) !== null;
		$has_entry_param         = $request->get_param( 'entry_discount_percent' ) !== null;
		$family_discount_percent = $has_family_param ? round( (float) $request->get_param( 'family_discount_percent' ), 2 ) : null;
		$entry_discount_percent  = $has_entry_param ? round( (float) $request->get_param( 'entry_discount_percent' ), 2 ) : null;

		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error( 'not_found', __( 'Factuur niet gevonden.', 'rondo' ), [ 'status' => 404 ] );
		}

		$invoice_type = (string) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_type' );
		if ( $invoice_type !== 'membership' ) {
			return new \WP_Error(
				'invalid_invoice_type',
				__( 'Alleen contributiefacturen kunnen hier worden aangepast.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$status = (string) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'status' );
		if ( ! in_array( $status, [ 'sent', 'overdue' ], true ) ) {
			return new \WP_Error(
				'invoice_status_invalid',
				__( 'Alleen verstuurde of verlopen contributiefacturen kunnen worden aangepast.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		if ( ! $has_family_param && ! $has_entry_param ) {
			return new \WP_Error(
				'missing_discount_param',
				__( 'Geef minimaal één korting op om aan te passen.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}
		if ( $has_family_param && ( $family_discount_percent < 0 || $family_discount_percent > 100 ) ) {
			return new \WP_Error(
				'invalid_family_discount_percent',
				__( 'Gezinskorting moet tussen 0 en 100 liggen.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}
		if ( $has_entry_param && ( $entry_discount_percent < 0 || $entry_discount_percent > 100 ) ) {
			return new \WP_Error(
				'invalid_entry_discount_percent',
				__( 'Instapkorting moet tussen 0 en 100 liggen.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$installment_block = $this->get_membership_discount_installment_block( $invoice_id );
		if ( $installment_block !== null ) {
			return new \WP_Error(
				$installment_block['code'],
				$installment_block['message'],
				[ 'status' => 400 ]
			);
		}

		$line_items = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'line_items' );
		if ( ! is_array( $line_items ) || empty( $line_items ) ) {
			return new \WP_Error( 'missing_line_items', __( 'Factuurregels ontbreken.', 'rondo' ), [ 'status' => 400 ] );
		}

		$family_line_index           = -1;
		$entry_line_index            = -1;
		$current_family_rate_percent = 0.0;
		$current_family_discount_abs = 0.0;
		$current_entry_rate_percent  = 0.0;
		$current_entry_discount_abs  = 0.0;
		$base_line_index             = -1;
		$base_amount                 = 0.0;

		foreach ( $line_items as $index => $item ) {
			$description = (string) ( $item['description'] ?? '' );
			$amount      = (float) ( $item['amount'] ?? 0 );

			if ( $base_line_index < 0 && $amount > 0 && stripos( trim( $description ), 'Contributie ' ) === 0 ) {
				$base_line_index = (int) $index;
				$base_amount     = $amount;
			}

			if ( preg_match( '/^Gezinskorting\s*\(([\d\.,]+)%\)/i', trim( $description ), $matches ) ) {
				$family_line_index           = (int) $index;
				$current_family_discount_abs = abs( $amount );
				$current_family_rate_percent = (float) str_replace( ',', '.', $matches[1] );
			}

			if ( preg_match( '/^Instapkorting\s*\(([\d\.,]+)%\)/i', trim( $description ), $matches ) ) {
				$entry_line_index           = (int) $index;
				$current_entry_discount_abs = abs( $amount );
				$current_entry_rate_percent = (float) str_replace( ',', '.', $matches[1] );
			}
		}

		if ( $base_amount <= 0 && $current_family_discount_abs > 0 && $current_family_rate_percent > 0 ) {
			$base_amount = round( $current_family_discount_abs / ( $current_family_rate_percent / 100 ), 2 );
		}
		if ( $base_amount <= 0 && $current_entry_discount_abs > 0 && $current_entry_rate_percent > 0 ) {
			$base_amount = round( $current_entry_discount_abs / ( $current_entry_rate_percent / 100 ), 2 );
		}

		if ( $base_amount <= 0 ) {
			return new \WP_Error(
				'missing_base_fee',
				__( 'Kon basis contributiebedrag niet bepalen voor kortingsherberekening.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		$effective_family_percent = $has_family_param ? $family_discount_percent : $current_family_rate_percent;
		$effective_entry_percent  = $has_entry_param ? $entry_discount_percent : $current_entry_rate_percent;
		$family_discount_abs      = round( $base_amount * ( $effective_family_percent / 100 ), 2 );
		$fee_after_family         = round( $base_amount - $family_discount_abs, 2 );
		$entry_discount_abs       = round( $fee_after_family * ( $effective_entry_percent / 100 ), 2 );

		$updated_line_items = $line_items;
		if ( $family_line_index >= 0 ) {
			unset( $updated_line_items[ $family_line_index ] );
		}
		if ( $entry_line_index >= 0 ) {
			unset( $updated_line_items[ $entry_line_index ] );
		}
		$updated_line_items = array_values( $updated_line_items );

		$insert_index = $base_line_index >= 0 ? $base_line_index + 1 : count( $updated_line_items );
		if ( $family_discount_abs > 0 ) {
			$family_label        = 'Gezinskorting (' . $this->format_percentage_label( $effective_family_percent ) . '%)';
			$family_discount_row = [
				'discipline_case' => null,
				'description'     => $family_label,
				'amount'          => -$family_discount_abs,
			];
			array_splice( $updated_line_items, $insert_index, 0, [ $family_discount_row ] );
			++$insert_index;
		}
		if ( $entry_discount_abs > 0 ) {
			$entry_label        = 'Instapkorting (' . $this->format_percentage_label( $effective_entry_percent ) . '%) - omdat je later in het seizoen start';
			$entry_discount_row = [
				'discipline_case' => null,
				'description'     => $entry_label,
				'amount'          => -$entry_discount_abs,
			];
			array_splice( $updated_line_items, $insert_index, 0, [ $entry_discount_row ] );
		}

		$updated_line_items = array_values( $updated_line_items );
		$new_total          = 0.0;
		foreach ( $updated_line_items as $item ) {
			$new_total += (float) ( $item['amount'] ?? 0 );
		}
		$new_total = round( $new_total, 2 );

		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'line_items', $updated_line_items );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'total_amount', $new_total );

		// A direct link asks for the old total; the next send, reminder or the button creates a new one.
		if ( get_post_meta( $invoice_id, '_mollie_payment_link_id', true ) ) {
			( new MolliePayment() )->archive_payment_links( $invoice_id );
			$token = (string) get_post_meta( $invoice_id, '_payment_token', true );
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', $token !== '' ? home_url( '/betaling/' . $token ) : '' );
			$this->clear_qr_code( $invoice_id );
		}

		// Existing PDF contains outdated totals; force explicit regeneration.
		$this->clear_pdf( $invoice_id );

		$invoice = get_post( $invoice_id );
		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Explain why a membership discount cannot use the normal correction flow.
	 *
	 * @param int $invoice_id Invoice post ID.
	 * @return array{code:string,message:string}|null Block details, or null when safe.
	 */
	private function get_membership_discount_installment_block( int $invoice_id ): ?array {
		$installment_count = (int) get_post_meta( $invoice_id, '_installment_count', true );
		$check_up_to       = max( $installment_count, 8 );
		for ( $n = 1; $n <= $check_up_to; $n++ ) {
			$installment_status = (string) get_post_meta( $invoice_id, '_installment_' . $n . '_status', true );
			if ( $installment_status === 'betaald' ) {
				return [
					'code'    => 'installment_paid',
					'message' => __( 'Deze factuur heeft al betaalde termijn(en) en kan niet meer via dit formulier worden aangepast.', 'rondo' ),
				];
			}

			$issued_payment_link_id = (string) get_post_meta( $invoice_id, '_installment_' . $n . '_mollie_payment_id', true );
			if ( $issued_payment_link_id !== '' ) {
				return [
					'code'    => 'installment_link_issued',
					'message' => __( 'Deze factuur heeft al een actieve termijnbetaallink en kan niet meer via dit formulier worden aangepast.', 'rondo' ),
				];
			}
		}

		return null;
	}

	/**
	 * Check whether the active payment provider is in test/sandbox mode
	 *
	 * Used to gate the reset-payment-state endpoint so it is never
	 * available in production/live environments.
	 *
	 * @return bool True if the active provider is in test/sandbox mode.
	 */
	private function is_test_mode_active( int $invoice_id = 0 ): bool {
		$config   = new FinanceConfig();
		$settings = $config->get_all_settings();
		$provider = $settings['active_payment_provider'] ?? '';

		if ( $provider === 'mollie' ) {
			$mollie     = FinanceServices::mollie();
			$account_id = $invoice_id > 0
				? (string) get_post_meta( $invoice_id, '_payment_account_id', true )
				: $mollie->get_default_mollie_account_id( 'manual' );

			if ( $account_id === '' ) {
				$default_account = $mollie->get_default_mollie_account( 'manual' );
				$account_id      = is_array( $default_account ) ? (string) ( $default_account['id'] ?? '' ) : '';
			}

			if ( $account_id === '' ) {
				return false;
			}

			$account = $mollie->get_mollie_account_by_id( $account_id );
			return is_array( $account ) && ( $account['environment'] ?? '' ) === 'test';
		}

		if ( $provider === 'rabobank' ) {
			return ( $settings['rabobank_environment'] ?? '' ) === 'sandbox';
		}

		return false;
	}

	/**
	 * Reset payment state for an invoice (test mode only)
	 *
	 * Clears all payment-related data (payment link, provider payment IDs,
	 * QR code) and resets a paid invoice back to sent status.
	 * Returns 403 when the active payment provider is not in test/sandbox mode.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response|\WP_Error Response containing updated invoice or error.
	 */
	public function reset_payment_state( \WP_REST_Request $request ) {
		$invoice_id = (int) $request->get_param( 'id' );

		// Validate invoice exists
		$invoice = get_post( $invoice_id );
		if ( ! $invoice || $invoice->post_type !== 'rondo_invoice' ) {
			return new \WP_Error(
				'rest_not_found',
				__( 'Factuur niet gevonden.', 'rondo' ),
				[ 'status' => 404 ]
			);
		}

		// Guard: only available in test/sandbox mode
		if ( ! $this->is_test_mode_active( $invoice_id ) ) {
			return new \WP_Error(
				'test_mode_required',
				__( 'Betaalstatus resetten is alleen beschikbaar in testmodus.', 'rondo' ),
				[ 'status' => 403 ]
			);
		}

		// Clear Mollie payment data
		( new MolliePayment() )->archive_payment_links( $invoice_id );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'payment_link', '' );

		// Clear Mollie payment detail meta (stored by webhook on payment confirmation)
		delete_post_meta( $invoice_id, '_mollie_payment_method' );
		delete_post_meta( $invoice_id, '_mollie_paid_at' );
		delete_post_meta( $invoice_id, '_mollie_dashboard_url' );
		delete_post_meta( $invoice_id, '_mollie_consumer_name' );
		delete_post_meta( $invoice_id, '_mollie_consumer_account' );
		delete_post_meta( $invoice_id, '_mollie_payment_details' );

		// Clear per-installment Mollie payment detail meta
		$installment_count = (int) get_post_meta( $invoice_id, '_installment_count', true );
		for ( $n = 1; $n <= $installment_count; $n++ ) {
			delete_post_meta( $invoice_id, '_installment_' . $n . '_mollie_method' );
			delete_post_meta( $invoice_id, '_installment_' . $n . '_mollie_paid_at' );
			delete_post_meta( $invoice_id, '_installment_' . $n . '_mollie_dashboard_url' );
		}

		// Clear Rabobank payment data (also clear payment_link — idempotent)
		delete_post_meta( $invoice_id, '_rabobank_payment_request_id' );

		// Clear QR code file and field
		$this->clear_qr_code( $invoice_id );

		// Clear PDF file and field
		$this->clear_pdf( $invoice_id );

		// Clear sending dates
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'sent_date', '' );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'due_date', '' );
		delete_post_meta( $invoice_id, 'sent_date' );
		delete_post_meta( $invoice_id, 'due_date' );
		delete_post_meta( $invoice_id, '_invoice_sent_by_user_id' );
		delete_post_meta( $invoice_id, '_invoice_last_sent_by_user_id' );

		// Reset invoice status back to draft (concept)
		wp_update_post(
			[
				'ID'          => $invoice_id,
				'post_status' => 'rondo_draft',
			]
		);
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'status', 'draft' );

		// Reset discipline cases doorbelast back to "Nee"
		$line_items = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'line_items' );
		if ( $line_items && is_array( $line_items ) ) {
			foreach ( $line_items as $item ) {
				if ( ! empty( $item['discipline_case'] ) && get_post_type( (int) $item['discipline_case'] ) === 'discipline_case' ) {
					\Rondo\Fields\Fields::update_for_post( (int) $item['discipline_case'], 'is_charged', '' );
				}
			}
		}

		// Return updated invoice
		$invoice = get_post( $invoice_id );
		return rest_ensure_response( $this->format_invoice_detail( $invoice ) );
	}

	/**
	 * Check for overdue invoices and update their status
	 *
	 * Runs on every list request to keep invoice statuses current.
	 */
	private function check_overdue_invoices() {
		$args = [
			'post_type'      => 'rondo_invoice',
			'post_status'    => [ 'rondo_sent', 'rondo_overdue' ],
			'posts_per_page' => -1,
		];

		$query = new \WP_Query( $args );

		foreach ( $query->posts as $invoice ) {
			InvoiceOverdueStatus::refresh( (int) $invoice->ID );
		}
	}

	/**
	 * Format an invoice for summary response (list view)
	 *
	 * @param \WP_Post $post The invoice post object.
	 * @return array Formatted invoice data.
	 */
	private function format_invoice( $post, bool $table = false, ?array $person = null ) {
		$status               = \Rondo\Fields\Fields::get_for_post( $post->ID, 'status' );
		$reminder_1_sent_at   = (string) get_post_meta( $post->ID, '_invoice_reminder_1_sent_at', true ) ?: null;
		$reminder_2_sent_at   = (string) get_post_meta( $post->ID, '_invoice_reminder_2_sent_at', true ) ?: null;
		$sent_by_user_id      = (int) get_post_meta( $post->ID, '_invoice_sent_by_user_id', true );
		$last_sent_by_user_id = (int) get_post_meta( $post->ID, '_invoice_last_sent_by_user_id', true );
		$reminder_sent_at     = null;
		$paid_at              = null;

		if ( $status === 'paid' ) {
			$resolved_paid_at = $this->invoice_statistics->get_fully_paid_at( $post->ID );
			$paid_at          = $resolved_paid_at ? $resolved_paid_at->format( DATE_ATOM ) : null;
		}

		if ( $reminder_1_sent_at && $reminder_2_sent_at ) {
			$reminder_sent_at = ( strtotime( $reminder_2_sent_at ) >= strtotime( $reminder_1_sent_at ) ) ? $reminder_2_sent_at : $reminder_1_sent_at;
		} elseif ( $reminder_2_sent_at ) {
			$reminder_sent_at = $reminder_2_sent_at;
		} elseif ( $reminder_1_sent_at ) {
			$reminder_sent_at = $reminder_1_sent_at;
		}

		// Count how many reminders have been sent (0, 1, or 2).
		$reminder_count = 0;
		if ( $reminder_1_sent_at ) {
			++$reminder_count;
		}
		if ( $reminder_2_sent_at ) {
			++$reminder_count;
		}

		$row = [
			'id'                     => $post->ID,
			'invoice_number'         => \Rondo\Fields\Fields::get_for_post( $post->ID, 'invoice_number' ),
			'person'                 => $table ? $person : $this->get_invoice_person_summary( $post->ID ),
			'customer_name'          => (string) get_post_meta( $post->ID, '_customer_name', true ),
			'invoice_kind'           => get_post_meta( $post->ID, '_invoice_kind', true ) ?: 'normal',
			'total_amount'           => (float) \Rondo\Fields\Fields::get_for_post( $post->ID, 'total_amount' ),
			'status'                 => $status,
			'sent_date'              => get_post_meta( $post->ID, 'sent_date', true ) ?: null,
			'scheduled_send_date'    => get_post_meta( $post->ID, '_scheduled_send_date', true ) ?: null,
			'scheduled_send_pending' => $this->is_invoice_send_pending( $post->ID ),
			'created'                => $post->post_date,
			'invoice_type'           => \Rondo\Fields\Fields::get_for_post( $post->ID, 'invoice_type' ) ?: null,
			'installment_plan'       => get_post_meta( $post->ID, '_installment_plan', true ) ?: null,
			'installment_count'      => (int) get_post_meta( $post->ID, '_installment_count', true ) ?: null,
			'paid_installments'      => $this->count_paid_installments( $post->ID ),
			'paid_at'                => $paid_at,
			'reminder_sent_at'       => $reminder_sent_at,
			'reminder_count'         => $reminder_count,
			'sent_by'                => $this->get_user_summary_by_id( $sent_by_user_id ?: $last_sent_by_user_id ),
		];
		if ( $table ) {
			return $row;
		}

		$installment_due_date = InvoiceOverdueStatus::next_unpaid_due_date( (int) $post->ID );
		$raw_payment_link     = \Rondo\Fields\Fields::get_for_post( $post->ID, 'payment_link' ) ?: null;
		$payment_link         = ( $status === 'paid' ) ? null : $raw_payment_link;
		return $row + [
			'customer_attention' => (string) get_post_meta( $post->ID, '_customer_attention', true ),
			'customer_email'     => (string) get_post_meta( $post->ID, '_customer_email', true ),
			'customer_cc_email'  => (string) get_post_meta( $post->ID, '_customer_cc_email', true ),
			'customer_address'   => (string) get_post_meta( $post->ID, '_customer_address', true ),
			'season'             => \Rondo\Finance\PersonFinanceHistory::invoice_season( $post->ID ),
			'post_status'        => $post->post_status,
			'due_date'           => $installment_due_date !== null ? str_replace( '-', '', $installment_due_date ) : ( get_post_meta( $post->ID, 'due_date', true ) ?: null ),
			'payment_link'       => $payment_link,
			'payment_account'    => $this->get_invoice_payment_account( $post->ID ),
		];
	}

	/**
	 * Count how many installments are marked as paid for an invoice.
	 *
	 * @param int $post_id Invoice post ID.
	 * @return int Number of paid installments (0 if no installment plan).
	 */
	private function count_paid_installments( int $post_id ): int {
		$count = (int) get_post_meta( $post_id, '_installment_count', true );
		if ( $count <= 0 ) {
			return 0;
		}

		$paid = 0;
		for ( $n = 1; $n <= $count; $n++ ) {
			if ( get_post_meta( $post_id, '_installment_' . $n . '_status', true ) === 'betaald' ) {
				++$paid;
			}
		}

		return $paid;
	}

	/**
	 * Get WordPress user summary by ID.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array|null User summary data or null if user not found.
	 */
	private function get_user_summary_by_id( int $user_id ) {
		if ( $user_id <= 0 ) {
			return null;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return null;
		}

		return [
			'id'   => $user->ID,
			'name' => $this->sanitize_text( (string) $user->display_name ),
		];
	}

	/**
	 * Format an invoice for detail response (single view)
	 *
	 * Clear QR code file and field for an invoice.
	 *
	 * Used when switching to a provider that doesn't support QR codes (e.g. Mollie),
	 * or when regenerating a payment link to avoid stale QR codes.
	 *
	 * @param int $invoice_id The invoice post ID.
	 */
	private function clear_qr_code( $invoice_id ) {
		$qr_path = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'qr_code_path' );
		if ( ! empty( $qr_path ) ) {
			// Only ever unlink a path InvoiceStorage resolves inside the
			// invoice directory; a stored traversal value deletes nothing.
			$full_path = \Rondo\Finance\InvoiceStorage::resolve( (string) $qr_path );
			if ( $full_path !== null ) {
				unlink( $full_path );
			}
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'qr_code_path', '' );
		}
	}

	/**
	 * Clear PDF file and field for an invoice.
	 *
	 * Used when resetting an invoice to draft state, so the PDF can be
	 * regenerated fresh on next send.
	 *
	 * @param int $invoice_id The invoice post ID.
	 */
	private function clear_pdf( $invoice_id ) {
		$pdf_path = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'pdf_path' );
		if ( ! empty( $pdf_path ) ) {
			$full_path = \Rondo\Finance\InvoiceStorage::resolve( (string) $pdf_path );
			if ( $full_path !== null ) {
				unlink( $full_path );
			}
			\Rondo\Fields\Fields::update_for_post( $invoice_id, 'pdf_path', '' );
		}
	}

	/**
	 * Format percentage for labels without trailing zeros.
	 *
	 * @param float $value Percentage value.
	 * @return string Formatted value (e.g. "25" or "12.5").
	 */
	private function format_percentage_label( float $value ): string {
		$formatted = number_format( $value, 2, '.', '' );
		$formatted = rtrim( rtrim( $formatted, '0' ), '.' );
		return $formatted === '' ? '0' : $formatted;
	}

	/**
	 * Validate and normalize editable invoice payload.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @param string           $fallback_invoice_type Invoice type fallback.
	 * @return array|\WP_Error
	 */
	private function prepare_invoice_payload( $request, string $fallback_invoice_type ) {
		$person_id           = (int) $request->get_param( 'person_id' );
		$line_items          = $request->get_param( 'line_items' );
		$invoice_kind        = $request->get_param( 'invoice_kind' ) === 'credit' ? 'credit' : 'normal';
		$invoice_type        = sanitize_key( (string) ( $request->get_param( 'invoice_type' ) ?: $fallback_invoice_type ) );
		$customer_name       = sanitize_text_field( (string) $request->get_param( 'customer_name' ) );
		$customer_attention  = sanitize_text_field( (string) $request->get_param( 'customer_attention' ) );
		$customer_email      = sanitize_email( (string) $request->get_param( 'customer_email' ) );
		$customer_cc_email   = sanitize_email( (string) $request->get_param( 'customer_cc_email' ) );
		$customer_address    = sanitize_textarea_field( (string) $request->get_param( 'customer_address' ) );
		$due_date_override   = preg_replace( '/[^0-9]/', '', (string) $request->get_param( 'payment_terms_due_date' ) );
		$payment_account_id  = sanitize_key( (string) $request->get_param( 'payment_account_id' ) );
		$email_subject       = sanitize_text_field( (string) $request->get_param( 'email_subject' ) );
		$email_body_override = wp_kses_post( (string) $request->get_param( 'email_body_override' ) );
		$custom_fields       = $request->get_param( 'custom_fields' );

		// Optional future automatic send date. Only kept when today or later.
		$scheduled_send_date = self::normalize_scheduled_send_date( (string) $request->get_param( 'scheduled_send_date' ) );
		if ( $scheduled_send_date !== '' && $scheduled_send_date < current_time( 'Ymd' ) ) {
			$scheduled_send_date = '';
		}

		if ( empty( $line_items ) || ! is_array( $line_items ) ) {
			return new \WP_Error(
				'rest_missing_param',
				__( 'Line items are required.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'line_items' => 'Line items are required' ],
				]
			);
		}

		$rows         = [];
		$total_amount = 0.0;
		foreach ( $line_items as $item ) {
			$amount             = (float) ( $item['amount'] ?? 0 );
			$discipline_case_id = ! empty( $item['discipline_case_id'] )
				? absint( $item['discipline_case_id'] )
				: absint( $item['discipline_case']['id'] ?? 0 );

			$rows[]        = [
				'discipline_case' => $discipline_case_id > 0 ? $discipline_case_id : null,
				'description'     => sanitize_text_field( $item['description'] ?? '' ),
				'amount'          => $amount,
			];
			$total_amount += $amount;
		}

		if ( empty( $rows ) ) {
			return new \WP_Error(
				'rest_missing_param',
				__( 'At least one line item is required.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		if ( $person_id > 0 ) {
			$person = get_post( $person_id );
			if ( ! $person || $person->post_type !== 'person' ) {
				return new \WP_Error(
					'rest_invalid_param',
					__( 'Invalid person ID.', 'rondo' ),
					[
						'status' => 400,
						'params' => [ 'person_id' => 'Person does not exist' ],
					]
				);
			}
		}

		if ( $person_id <= 0 && ( $customer_name === '' || $customer_address === '' ) ) {
			return new \WP_Error(
				'rest_missing_param',
				__( 'Customer name and address are required when no member is linked.', 'rondo' ),
				[ 'status' => 400 ]
			);
		}

		if ( (string) $request->get_param( 'customer_email' ) !== '' && $customer_email === '' ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'Invalid customer email address.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'customer_email' => 'Invalid email address' ],
				]
			);
		}

		if ( (string) $request->get_param( 'customer_cc_email' ) !== '' && $customer_cc_email === '' ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'Invalid customer CC email address.', 'rondo' ),
				[
					'status' => 400,
					'params' => [ 'customer_cc_email' => 'Invalid email address' ],
				]
			);
		}

		if ( ! in_array( $invoice_type, [ 'discipline', 'membership', 'manual' ], true ) ) {
			$invoice_type = $fallback_invoice_type;
		}

		$selected_payment_account = $this->resolve_payment_account_for_payload( $invoice_type, $payment_account_id );
		if ( is_wp_error( $selected_payment_account ) ) {
			return $selected_payment_account;
		}

		$normalized_custom_fields = [];
		if ( is_array( $custom_fields ) ) {
			foreach ( array_slice( $custom_fields, 0, 2 ) as $field ) {
				$label = sanitize_text_field( (string) ( $field['label'] ?? '' ) );
				$text  = sanitize_textarea_field( (string) ( $field['text'] ?? '' ) );
				if ( $label !== '' || $text !== '' ) {
					$normalized_custom_fields[] = [
						'label' => $label,
						'text'  => $text,
					];
				}
			}
		}

		return [
			'person_id'           => $person_id > 0 ? $person_id : null,
			'invoice_kind'        => $invoice_kind,
			'invoice_type'        => $invoice_type,
			'customer_name'       => $customer_name,
			'customer_attention'  => $customer_attention,
			'customer_email'      => $customer_email,
			'customer_cc_email'   => $customer_cc_email,
			'customer_address'    => $customer_address,
			'due_date_override'   => preg_match( '/^\d{8}$/', $due_date_override ) ? $due_date_override : '',
			'payment_account'     => $selected_payment_account,
			'email_subject'       => $email_subject,
			'email_body_override' => $email_body_override,
			'scheduled_send_date' => $scheduled_send_date,
			'custom_fields'       => $normalized_custom_fields,
			'line_items'          => $rows,
			'total_amount'        => $total_amount,
		];
	}

	/**
	 * Persist normalized invoice payload to fields and post meta.
	 *
	 * @param int   $invoice_id Invoice post ID.
	 * @param array $payload Normalized payload.
	 * @return void
	 */
	private function persist_invoice_payload( int $invoice_id, array $payload ): void {
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'person', $payload['person_id'] );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'invoice_type', $payload['invoice_type'] );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'total_amount', $payload['total_amount'] );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'line_items', $payload['line_items'] );
		\Rondo\Fields\Fields::update_for_post( $invoice_id, 'due_date', $payload['due_date_override'] );

		update_post_meta( $invoice_id, '_invoice_kind', $payload['invoice_kind'] );
		update_post_meta( $invoice_id, '_customer_name', $payload['customer_name'] );
		update_post_meta( $invoice_id, '_customer_attention', $payload['customer_attention'] );
		update_post_meta( $invoice_id, '_customer_email', $payload['customer_email'] );
		update_post_meta( $invoice_id, '_customer_cc_email', $payload['customer_cc_email'] );
		update_post_meta( $invoice_id, '_customer_address', $payload['customer_address'] );
		$payment_account = is_array( $payload['payment_account'] ?? null ) ? $payload['payment_account'] : [];
		update_post_meta( $invoice_id, '_payment_account_id', (string) ( $payment_account['id'] ?? '' ) );
		update_post_meta( $invoice_id, '_payment_account_internal_name', (string) ( $payment_account['internal_name'] ?? '' ) );
		update_post_meta( $invoice_id, '_payment_account_account_holder', (string) ( $payment_account['account_holder'] ?? '' ) );
		update_post_meta( $invoice_id, '_payment_account_iban', (string) ( $payment_account['iban'] ?? '' ) );
		update_post_meta( $invoice_id, '_payment_account_linked_provider', (string) ( $payment_account['linked_provider'] ?? '' ) );
		update_post_meta( $invoice_id, '_email_subject', $payload['email_subject'] );
		update_post_meta( $invoice_id, '_email_body_override', $payload['email_body_override'] );

		// Optional scheduled automatic send date.
		if ( ! empty( $payload['scheduled_send_date'] ) ) {
			if ( $payload['scheduled_send_date'] !== get_post_meta( $invoice_id, '_scheduled_send_date', true ) ) {
				$this->set_invoice_schedule( $invoice_id, $payload['scheduled_send_date'] );
			}
		} else {
			delete_post_meta( $invoice_id, '_scheduled_send_date' );
			delete_post_meta( $invoice_id, '_scheduled_send_by_user_id' );
		}

		update_post_meta( $invoice_id, '_custom_fields', wp_json_encode( $payload['custom_fields'] ) );
	}

	/**
	 * Resolve a payment-account snapshot from request payload and invoice type.
	 *
	 * @param string $invoice_type Invoice type slug.
	 * @param string $payment_account_id Requested account ID.
	 * @return array<string, string>|\WP_Error
	 */
	private function resolve_payment_account_for_payload( string $invoice_type, string $payment_account_id ) {
		$requested_account_id = $invoice_type === 'manual' ? $payment_account_id : '';

		return FinanceServices::mollie()->get_payment_account_snapshot_for_invoice_type( $invoice_type, $requested_account_id );
	}

	/**
	 * Resolve the stored/snapshotted payment account for an invoice.
	 *
	 * @param int $invoice_id Invoice post ID.
	 * @return array<string, string>
	 */
	private function get_invoice_payment_account( int $invoice_id ): array {
		$invoice_type    = (string) \Rondo\Fields\Fields::get_for_post( $invoice_id, 'invoice_type' );
		$account_id      = (string) get_post_meta( $invoice_id, '_payment_account_id', true );
		$internal_name   = (string) get_post_meta( $invoice_id, '_payment_account_internal_name', true );
		$account_holder  = (string) get_post_meta( $invoice_id, '_payment_account_account_holder', true );
		$iban            = (string) get_post_meta( $invoice_id, '_payment_account_iban', true );
		$linked_provider = (string) get_post_meta( $invoice_id, '_payment_account_linked_provider', true );

		if ( $account_id !== '' || $internal_name !== '' || $account_holder !== '' || $iban !== '' ) {
			return [
				'id'              => $account_id,
				'internal_name'   => $internal_name,
				'account_holder'  => $account_holder,
				'iban'            => $iban,
				'linked_provider' => $linked_provider,
			];
		}

		$default = FinanceServices::mollie()->get_payment_account_snapshot_for_invoice_type( $invoice_type ?: 'manual' );

		if ( is_array( $default ) ) {
			return $default;
		}

		$fc = new FinanceConfig();
		return [
			'id'              => '',
			'internal_name'   => '',
			'account_holder'  => $fc->get_org_name(),
			'iban'            => $fc->get_iban(),
			'linked_provider' => '',
		];
	}

	/**
	 * @param \WP_Post $post The invoice post object.
	 * @return array Formatted invoice data with full details.
	 */
	private function format_invoice_detail( $post ) {
		$invoice = $this->format_invoice( $post );

		// Add line items with discipline case details
		$line_items      = \Rondo\Fields\Fields::get_for_post( $post->ID, 'line_items' );
		$formatted_items = [];

		if ( $line_items && is_array( $line_items ) ) {
			foreach ( $line_items as $item ) {
				$formatted_item = [
					'description' => $this->sanitize_text( $item['description'] ?? '' ),
					'amount'      => (float) ( $item['amount'] ?? 0 ),
				];

				// Add discipline case summary if linked
				if ( ! empty( $item['discipline_case'] ) ) {
					$case = get_post( $item['discipline_case'] );
					if ( $case && $case->post_type === 'discipline_case' ) {
						$formatted_item['discipline_case'] = [
							'id'                   => $case->ID,
							'dossier_id'           => \Rondo\Fields\Fields::get_for_post( $case->ID, 'dossier_id' ) ?: '',
							'match_description'    => \Rondo\Fields\Fields::get_for_post( $case->ID, 'match_description' ) ?: '',
							'charge_description'   => \Rondo\Fields\Fields::get_for_post( $case->ID, 'charge_description' ) ?: '',
							'sanction_description' => \Rondo\Fields\Fields::get_for_post( $case->ID, 'sanction_description' ) ?: '',
						];
					} else {
						$formatted_item['discipline_case'] = null;
					}
				} else {
					$formatted_item['discipline_case'] = null;
				}

				$formatted_items[] = $formatted_item;
			}
		}

		$invoice['credit_source_invoice_id'] = (int) get_post_meta( $post->ID, '_credit_source_invoice_id', true );
		$invoice['credit_calculation']       = get_post_meta( $post->ID, '_credit_calculation', true ) ?: null;
		$invoice['linked_credits']           = \Rondo\Finance\CreditNotes::linked( $post->ID );
		$invoice['line_items']               = $formatted_items;
		$invoice['pdf_path']                 = \Rondo\Fields\Fields::get_for_post( $post->ID, 'pdf_path' ) ?: null;
		$invoice['qr_code_path']             = \Rondo\Fields\Fields::get_for_post( $post->ID, 'qr_code_path' ) ?: null;
		$invoice['email_subject']            = (string) get_post_meta( $post->ID, '_email_subject', true );
		$invoice['email_body_override']      = (string) get_post_meta( $post->ID, '_email_body_override', true );
		$invoice['payment_adjusted_at']      = (string) get_post_meta( $post->ID, '_credit_payment_adjustment_recorded_at', true ) ?: null;
		$custom_fields_raw                   = (string) get_post_meta( $post->ID, '_custom_fields', true );
		$custom_fields                       = json_decode( $custom_fields_raw, true );
		$invoice['custom_fields']            = is_array( $custom_fields ) ? $custom_fields : [];

		// Add installment data for multi-installment invoices
		$plan  = get_post_meta( $post->ID, '_installment_plan', true ) ?: null;
		$count = (int) get_post_meta( $post->ID, '_installment_count', true );

		$installments = [];
		if ( $count >= 1 && $plan && $plan !== 'full' ) {
			for ( $n = 1; $n <= $count; $n++ ) {
				$amount           = (float) get_post_meta( $post->ID, '_installment_' . $n . '_amount', true );
				$admin_fee        = (float) get_post_meta( $post->ID, '_installment_' . $n . '_admin_fee', true );
				$mollie_paid_at   = (string) get_post_meta( $post->ID, '_installment_' . $n . '_mollie_paid_at', true ) ?: null;
				$recorded_paid_at = (string) get_post_meta( $post->ID, '_installment_' . $n . '_paid_at', true ) ?: null;
				$installments[]   = [
					'number'               => $n,
					'amount'               => $amount + $admin_fee,
					'status'               => (string) get_post_meta( $post->ID, '_installment_' . $n . '_status', true ) ?: 'pending',
					'due_date'             => (string) get_post_meta( $post->ID, '_installment_' . $n . '_due_date', true ) ?: null,
					'paid_at'              => $mollie_paid_at ?: $recorded_paid_at,
					'sent_at'              => (string) get_post_meta( $post->ID, '_installment_' . $n . '_sent_at', true ) ?: null,
					'mollie_method'        => (string) get_post_meta( $post->ID, '_installment_' . $n . '_mollie_method', true ) ?: null,
					'mollie_paid_at'       => $mollie_paid_at,
					'mollie_dashboard_url' => (string) get_post_meta( $post->ID, '_installment_' . $n . '_mollie_dashboard_url', true ) ?: null,
				];
			}
		}

		$invoice['installment_plan']     = $plan;
		$invoice['installment_count']    = $count;
		$invoice['installments']         = $installments;
		$invoice['disable_installments'] = (bool) get_post_meta( $post->ID, '_disable_installments', true );
		$discount_block                  = $this->get_membership_discount_installment_block( $post->ID );
		$invoice['membership_discount_adjustment_block_reason'] = $discount_block['message'] ?? null;

		// Mollie payment details (stored by webhook on payment confirmation)
		$invoice['mollie_payment_method']   = (string) get_post_meta( $post->ID, '_mollie_payment_method', true ) ?: null;
		$invoice['mollie_paid_at']          = (string) get_post_meta( $post->ID, '_mollie_paid_at', true ) ?: null;
		$invoice['mollie_dashboard_url']    = (string) get_post_meta( $post->ID, '_mollie_dashboard_url', true ) ?: null;
		$invoice['mollie_consumer_name']    = (string) get_post_meta( $post->ID, '_mollie_consumer_name', true ) ?: null;
		$invoice['mollie_consumer_account'] = (string) get_post_meta( $post->ID, '_mollie_consumer_account', true ) ?: null;

		// Received payments that did not match what was owed.
		$invoice['payment_reviews'] = array_values( MolliePaymentLinks::reviews( $post->ID ) );

		// Manual payment audit trail.
		$invoice['manually_marked_paid_at'] = (string) get_post_meta( $post->ID, '_manually_marked_paid_at', true ) ?: null;
		$invoice['manually_marked_paid_by'] = $this->get_user_summary_by_id( (int) get_post_meta( $post->ID, '_manually_marked_paid_by', true ) );

		// Manual "unpaid" audit trail.
		$invoice['manually_marked_unpaid_at'] = (string) get_post_meta( $post->ID, '_manually_marked_unpaid_at', true ) ?: null;
		$invoice['manually_marked_unpaid_by'] = $this->get_user_summary_by_id( (int) get_post_meta( $post->ID, '_manually_marked_unpaid_by', true ) );

		// Cancellation (vervallen) audit trail.
		$invoice['cancelled_at'] = (string) get_post_meta( $post->ID, '_cancelled_at', true ) ?: null;
		$invoice['cancelled_by'] = $this->get_user_summary_by_id( (int) get_post_meta( $post->ID, '_cancelled_by', true ) );

		return $invoice;
	}

	/**
	 * Get person summary for invoice
	 *
	 * @param int $invoice_id The invoice post ID.
	 * @return array|null Person summary data or null if no valid person linked.
	 */
	private function get_invoice_person_summary( $invoice_id ) {
		$person_id = \Rondo\Fields\Fields::get_for_post( $invoice_id, 'person' );

		if ( empty( $person_id ) ) {
			return null;
		}

		$person = get_post( $person_id );

		if ( ! $person || $person->post_type !== 'person' ) {
			return null;
		}

		return $this->format_invoice_person_summary( $person );
	}

	/**
	 * Format a linked person as the customer shown on an invoice.
	 *
	 * Company contacts use the company as the primary customer name while the
	 * personal name remains available as contact_name for secondary display.
	 *
	 * @param \WP_Post $person Linked person post.
	 * @return array Invoice customer summary.
	 */
	protected function format_invoice_person_summary( $person ) {
		$summary      = $this->format_person_summary( $person );
		$company_name = trim( (string) \Rondo\Fields\Fields::get_for_post( $person->ID, 'company_name' ) );

		if ( $company_name === '' ) {
			return $summary;
		}

		$contact_name = implode(
			' ',
			array_filter(
				[
					\Rondo\Fields\Fields::get_for_post( $person->ID, 'first_name' ),
					\Rondo\Fields\Fields::get_for_post( $person->ID, 'infix' ),
					\Rondo\Fields\Fields::get_for_post( $person->ID, 'last_name' ),
				]
			)
		);

		$summary['name']         = $this->sanitize_text( $company_name );
		$summary['company_name'] = $this->sanitize_text( $company_name );
		$summary['contact_name'] = $this->sanitize_text( $contact_name ) ?: null;

		return $summary;
	}
}
