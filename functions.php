<?php
/**
 * Rondo Club Theme Functions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reconstruct Authorization header from PHP_AUTH_* variables.
 *
 * Some Apache/CGI configurations strip the Authorization header before it reaches PHP,
 * but still populate PHP_AUTH_USER and PHP_AUTH_PW. WordPress REST API Application
 * Password authentication only looks for the Authorization header, not these variables.
 *
 * This fix reconstructs the header so WordPress can authenticate REST API requests.
 */
if ( ! isset( $_SERVER['HTTP_AUTHORIZATION'] ) && isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
	$_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode( $_SERVER['PHP_AUTH_USER'] . ':' . $_SERVER['PHP_AUTH_PW'] );
}

// Load Composer autoloader for PSR-4 classes
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

/**
 * Register a fallback autoloader for Rondo classes.
 *
 * Composer classmaps can become stale on deployments where autoload regeneration
 * fails. This loader lazily builds a class map from includes/class-*.php and only
 * resolves Rondo classes that Composer did not load.
 */
function rondo_register_fallback_autoloader() {
	spl_autoload_register(
		static function ( $class ) {
			if ( strpos( $class, 'Rondo\\' ) !== 0 ) {
				return;
			}

			static $classmap = null;
			if ( $classmap === null ) {
				$classmap = [];
				$files    = glob( __DIR__ . '/includes/class-*.php' );
				if ( $files === false ) {
					$files = [];
				}

				foreach ( $files as $file ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					$contents = file_get_contents( $file );
					if ( $contents === false ) {
						continue;
					}

					if ( ! preg_match( '/^\s*namespace\s+([^;]+);/m', $contents, $namespace_match ) ) {
						continue;
					}

					$namespace = trim( $namespace_match[1] );
					if ( $namespace !== 'Rondo' && strpos( $namespace, 'Rondo\\' ) !== 0 ) {
						continue;
					}

					if ( preg_match_all( '/^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z_][A-Za-z0-9_]*)/m', $contents, $class_matches ) ) {
						foreach ( $class_matches[1] as $short_name ) {
							$classmap[ $namespace . '\\' . $short_name ] = $file;
						}
					}

					if ( preg_match_all( '/^\s*interface\s+([A-Za-z_][A-Za-z0-9_]*)/m', $contents, $interface_matches ) ) {
						foreach ( $interface_matches[1] as $short_name ) {
							$classmap[ $namespace . '\\' . $short_name ] = $file;
						}
					}

					if ( preg_match_all( '/^\s*trait\s+([A-Za-z_][A-Za-z0-9_]*)/m', $contents, $trait_matches ) ) {
						foreach ( $trait_matches[1] as $short_name ) {
							$classmap[ $namespace . '\\' . $short_name ] = $file;
						}
					}

					if ( preg_match_all( '/^\s*enum\s+([A-Za-z_][A-Za-z0-9_]*)/m', $contents, $enum_matches ) ) {
						foreach ( $enum_matches[1] as $short_name ) {
							$classmap[ $namespace . '\\' . $short_name ] = $file;
						}
					}
				}
			}

			if ( isset( $classmap[ $class ] ) && file_exists( $classmap[ $class ] ) ) {
				require_once $classmap[ $class ];
			}
		}
	);
}
rondo_register_fallback_autoloader();

/**
 * Backward-compatible room feature availability helper.
 *
 * @deprecated 35.4.0 Use Rondo\Config\FeatureToggles directly.
 */
function rondo_rooms_enabled(): bool {
	return \Rondo\Config\FeatureToggles::is_available( 'rooms' );
}

// PSR-4 namespaced class imports
use Rondo\Core\PostTypes;
use Rondo\Core\Taxonomies;
use Rondo\Core\AutoTitle;
use Rondo\Core\PhoneNormalizer;
use Rondo\Core\VolunteerStatus;
use Rondo\Core\AccessControl;
use Rondo\Core\UserRoles;
use Rondo\Config\FeatureToggles;
use Rondo\Abilities\Registrar as AbilityRegistrar;
use Rondo\REST\Api;
use Rondo\REST\People;
use Rondo\REST\Teams;
use Rondo\REST\Sponsors as RESTSponsors;
use Rondo\REST\Commissies;
use Rondo\REST\Todos;
use Rondo\REST\Feedback as RESTFeedback;
use Rondo\REST\Invoices as RESTInvoices;
use Rondo\REST\MembershipPasses as RESTMembershipPasses;
use Rondo\REST\AccessEvents as RESTAccessEvents;
use Rondo\REST\GuestPasses as RESTGuestPasses;
use Rondo\REST\Clothing as RESTClothing;
use Rondo\Notifications\EmailChannel;
use Rondo\Notifications\LettermintMailer;
use Rondo\Notifications\LettermintWebhook;
use Rondo\Collaboration\CommentTypes;
use Rondo\Collaboration\MentionNotifications;
use Rondo\Collaboration\Reminders;
use Rondo\Export\VCard as VCardExport;
use Rondo\Data\InverseRelationships;
use Rondo\Data\FormerMemberWorkHistory;
use Rondo\Data\PersonDeletionGuard;
use Rondo\Data\TodoMigration;
use Rondo\CustomFields\Manager as CustomFieldsManager;
use Rondo\CustomFields\Validation as CustomFieldsValidation;
use Rondo\Fields\RestFields;
use Rondo\REST\CustomFields as RESTCustomFields;
use Rondo\REST\UserSettings as RESTUserSettings;
use Rondo\REST\Users as RESTUsers;
use Rondo\REST\Reminders as RESTReminders;
use Rondo\REST\Vog as RESTVog;
use Rondo\REST\Volunteer as RESTVolunteer;
use Rondo\REST\MemberShifts as RESTMemberShifts;
use Rondo\REST\Fees as RESTFees;
use Rondo\REST\Lettermint as RESTLettermint;
use Rondo\REST\Capabilities as RESTCapabilities;
use Rondo\REST\FinanceSettings as RESTFinanceSettings;
use Rondo\REST\Narrowcasting as RESTNarrowcasting;
use Rondo\REST\Rooms as RESTRooms;
use Rondo\REST\Tournaments as RESTTournaments;
use Rondo\REST\TwelveReports as RESTTwelveReports;
use Rondo\VOG\VOGEmail;
use Rondo\Fees\FeeCacheInvalidator;
use Rondo\Config\ClubConfig;
use Rondo\Config\FinanceConfig;
use Rondo\Finance\InvoiceNumbering;
use Rondo\Finance\InvoicePdfGenerator;
use Rondo\Finance\InvoiceEmailSender;
use Rondo\Finance\RabobankOAuth;
use Rondo\Finance\RabobankPayment;
use Rondo\Finance\MolliePayment;
use Rondo\Finance\MollieWebhook;
use Rondo\Finance\InstallmentPaymentService;
use Rondo\Finance\InstallmentEmailSender;
use Rondo\Finance\InstallmentScheduler;
use Rondo\Finance\InvoiceReminderScheduler;
use Rondo\Finance\InvoiceScheduledSendScheduler;
use Rondo\Finance\PublicPaymentPage;
use Rondo\Finance\BulkInvoiceCreator;
use Rondo\Finance\QrCodeGenerator;
use Rondo\Demo\DemoExport;
use Rondo\Demo\DemoAnonymizer;
use Rondo\Demo\DemoImport;
use Rondo\Demo\DemoProtection;
use Rondo\Passes\MembershipPassService;
use Rondo\Passes\PublicGuestPassPage;
use Rondo\Volunteer\PublicTaakuitlegPage;

define( 'RONDO_THEME_DIR', get_template_directory() );
define( 'RONDO_THEME_URL', get_template_directory_uri() );
$rondo_theme_data = get_file_data( RONDO_THEME_DIR . '/style.css', [ 'Version' => 'Version' ] );
define( 'RONDO_THEME_VERSION', $rondo_theme_data['Version'] );
unset( $rondo_theme_data );

// Plugin constants (now part of theme)
define( 'RONDO_VERSION', RONDO_THEME_VERSION );
define( 'RONDO_PLUGIN_DIR', RONDO_THEME_DIR . '/includes' );
define( 'RONDO_PLUGIN_URL', RONDO_THEME_URL . '/includes' );

/**
 * Backward compatibility class aliases.
 *
 * Only aliases that are still referenced in production code or tests are kept.
 * Unused aliases were removed in v32.6.0.
 */
// Core classes — used in tests and production code
class_alias( PostTypes::class, 'RONDO_Post_Types' );
class_alias( Taxonomies::class, 'RONDO_Taxonomies' );
class_alias( AccessControl::class, 'RONDO_Access_Control' );
class_alias( UserRoles::class, 'RONDO_User_Roles' );

// REST classes — used in tests
class_alias( Api::class, 'RONDO_REST_API' );
class_alias( People::class, 'RONDO_REST_People' );
class_alias( Teams::class, 'RONDO_REST_Teams' );
class_alias( Todos::class, 'RONDO_REST_Todos' );

// Notifications — used in class-reminders.php
class_alias( EmailChannel::class, 'RONDO_Email_Channel' );
class_alias( MentionNotifications::class, 'RONDO_Mention_Notifications' );
class_alias( Reminders::class, 'RONDO_Reminders' );

// Collaboration — used in class-comment-types.php
class_alias( \Rondo\Collaboration\Mentions::class, 'RONDO_Mentions' );

/**
 * Check if current request is a REST API request
 */
function rondo_is_rest_request() {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return true;
	}

	// Check for REST API URL pattern before REST_REQUEST is defined
	$rest_prefix = rest_get_url_prefix();
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';

	return strpos( $request_uri, '/' . $rest_prefix . '/' ) !== false;
}

/**
 * Determine whether a REST error is unexpected enough to log.
 *
 * Authentication failures, permission denials, business-rule warnings, and a
 * client probing beyond the final collection page are normal 4xx responses.
 * Validation and server errors remain visible in debug.log.
 *
 * @param WP_Error $error REST callback error.
 * @return bool Whether the error should be logged.
 */
function rondo_should_log_rest_error( $error ) {
	if ( ! is_wp_error( $error ) ) {
		return false;
	}

	$expected_codes = [
		'overlap_warning',
		'rest_cannot_edit',
		'rest_forbidden',
		'rest_forbidden_age_group',
		'rest_forbidden_context',
		'rest_not_logged_in',
		'rest_post_invalid_page_number',
		'rondo_invalid_shift_copy_date',
		'rondo_shift_copy_date_in_past',
		'rondo_shift_copy_same_date',
		'rondo_shift_copy_source_empty',
	];

	return ! in_array( $error->get_error_code(), $expected_codes, true );
}

/**
 * Initialize the CRM functionality with conditional class loading
 */
function rondo_init() {
	new \Rondo\Twelve\BusinessclubInvoicing();
	new \Rondo\Twelve\MatchArchive();
	new \Rondo\Twelve\MarginRepository();
	add_action( 'init', [ \Rondo\Twelve\BrowserImport::class, 'retire_pdf_import' ] );
	// Prevent double initialization
	static $initialized = false;
	if ( $initialized ) {
		return;
	}

	// Core classes - always needed for WordPress integration
	\Rondo\Data\SecretMigration::run();
	new PostTypes();
	new \Rondo\Surveys\Surveys();
	new \Rondo\Alv\Alv();
	new \Rondo\Surveys\PublicSurveyPage();
	new Taxonomies();
	new \Rondo\Fields\FieldSchema();
	new AbilityRegistrar();
	new FormerMemberWorkHistory();
	\Rondo\People\PersonAggregates::register_hooks();
	new \Rondo\Volunteer\VolunteerCacheInvalidator();
	\Rondo\Dashboard\BoardDashboard::register_hooks();
	\Rondo\Teams\RosterIndex::register_hooks();
	\Rondo\Teams\KaderlijstCache::register_hooks();
	new AccessControl();
	new \Rondo\Core\WordPressAccess();
	new \Rondo\Media\MemberMedia();
	new PersonDeletionGuard();
	new \Rondo\Finance\PersonBankAccount();
	new \Rondo\Matches\CompensationService();
	new \Rondo\Matches\CompensationAgreements();
	new UserRoles();
	\Rondo\Users\CapabilitySync::register_hooks();
	new LettermintMailer();
	new DemoProtection();
	// Must load on every request: core password-reset mail is addressed to user_email,
	// which for a household member is an undeliverable placeholder.
	new \Rondo\Users\ContactEmailRouter();
	// Lets members sign in with their KNVB-ID or real email instead of a generated username.
	new \Rondo\Users\LoginResolver();
	// Turns the Magic Login email form into the single login/activation entry point.
	new \Rondo\Users\MagicLoginActivation();
	new \Rondo\Users\AccountSwitcher();
	new \Rondo\Users\LoginStatistics();
	// First-party OIDC provider for FreeScout login and durable exact-email proof.
	new \Rondo\Identity\OidcIdentity();
	new \Rondo\Identity\OidcProvider();
	// Immutable member self-service audit trail and its 24-month retention job.
	new \Rondo\Users\ProfileChangeLog();
	new \Rondo\Users\ActivationLog();
	new \Rondo\VOG\VogSubmissions();
	// Must load on every request: WP-Cron mails the approvers after an IVA upload.
	\Rondo\Volunteer\IvaReviewNotificationEmailSender::register_hooks();
	new \Rondo\Feedback\FeedbackScreenshot();
	new \Rondo\Sponsors\ActivityLog();
	new \Rondo\Integrations\FreeScout\ProvisioningEvents();

	// Skip loading heavy classes for non-relevant requests
	$is_admin = is_admin();
	$is_rest  = rondo_is_rest_request();
	$is_cron  = defined( 'DOING_CRON' ) && DOING_CRON;

	// Non-sending onboarding records; no scheduler or mail hooks are registered.
	add_action( 'init', [ \Rondo\Onboarding\Foundation::class, 'register' ] );
	add_action( 'init', [ \Rondo\Onboarding\Dispatch::class, 'register' ] );

	// Classes needed for content creation/editing (admin, REST, or cron)
	if ( $is_admin || $is_rest || $is_cron ) {
		new \Rondo\Narrowcasting\SportlinkMatchday();
		new \Rondo\Access\AdmissionService();
		new AutoTitle();
		new PhoneNormalizer();
		new VolunteerStatus();
		new InverseRelationships();
		new CommentTypes();
		new MentionNotifications();

		// Initialize custom field validation (unique constraint).
		new CustomFieldsValidation();

		// Initialize fee cache invalidation hooks
		new FeeCacheInvalidator();

		// Seed volunteer-policy fixtures (dienst_types + pool commissies).
		new \Rondo\Volunteer\VolunteerSeeder();

		// Hourly shift-completion cron.
		new \Rondo\Volunteer\ShiftScheduler();
		new \Rondo\Volunteer\VolunteerPolicyHistory();

		// Hourly member reminders and post-shift survey emails.
		new \Rondo\Volunteer\ShiftEmailScheduler();
		new \Rondo\Volunteer\ShiftChangeNotification();
		new \Rondo\Volunteer\WeekendVolunteerMail();
		new \Rondo\Volunteer\VolunteerPlanner();

		// Enforce the audited, mail-aware cancellation flow for assigned shifts.
		new \Rondo\Volunteer\ShiftCancellationService();

		// Daily template-expander cron (rolling three-month window).
		new \Rondo\Volunteer\ShiftTemplateExpander();
	}

	// Direct profile visits dispatch these same permission-checked reads internally.
	if ( $is_rest || rondo_profile_id() ) {
		rondo_register_profile_controllers();
	}

	// REST API classes - only for REST requests
	if ( $is_rest ) {
		new \Rondo\MonitoringTunnel();
		new Api();
		new Teams();
		new \Rondo\REST\TeamMatches();
		new \Rondo\REST\ClubDirectory();
		new \Rondo\REST\Training();
		new \Rondo\REST\SportparkClosures();
		new \Rondo\REST\Onboarding();
		new Commissies();
		new Todos();
		new RESTCustomFields();
		new RESTFeedback();
		new \Rondo\REST\Communication();
		new \Rondo\REST\SurveyController();
		new \Rondo\REST\NewsletterController();
		new RESTInvoices();
		new \Rondo\REST\DisciplineCases();
		new RESTMembershipPasses();
		new RESTAccessEvents();
		new RESTGuestPasses();
		if ( FeatureToggles::is_available( 'clothing' ) ) {
			new RESTClothing();
		}
		new RESTUserSettings();
		new \Rondo\REST\AccountSwitcher();
		new \Rondo\REST\AppAccess();
		new RESTUsers();
		new RESTReminders();
		new \Rondo\REST\VogSubmissions();
		new RESTVolunteer();
		new \Rondo\REST\VolunteerAssignments();
		new \Rondo\REST\VolunteerPlans();
		new \Rondo\Volunteer\ShiftDayCopier();
		new RESTLettermint();
		new RESTCapabilities();
		new RESTFinanceSettings();
		new RESTNarrowcasting();
		if ( FeatureToggles::is_available( 'rooms' ) ) {
			new RESTRooms();
		}
		new \Rondo\REST\TicketEvents();
		new RESTTournaments();
		new RESTTwelveReports();
		new \Rondo\REST\KantineMargins();
		new \Rondo\REST\MemberProfile();
		new \Rondo\REST\BankAccounts();
		new \Rondo\REST\MatchCompensation();
		new \Rondo\REST\Oidc();
		new \Rondo\REST\FreeScoutIntegration();
		new RabobankOAuth();
		new RabobankPayment();
		new MollieWebhook();
		new LettermintWebhook();

		// Log actionable REST API errors to debug.log.
		add_filter(
			'rest_request_after_callbacks',
			function ( $response, $handler, $request ) {
				if ( rondo_should_log_rest_error( $response ) ) {
					error_log(
						sprintf(
							'REST API error: %s %s — %s (code: %s)',
							$request->get_method(),
							$request->get_route(),
							$response->get_error_message(),
							$response->get_error_code()
						)
					);
				}
				return $response;
			},
			10,
			3
		);
	}

	// Reminders - only for admin or cron
	if ( $is_admin || $is_cron ) {
		new Reminders();
	}

	// Bulk invoice creator — registers WP-Cron hook for batch processing
	new BulkInvoiceCreator();

	// Public payment page - register rewrite rules and template_redirect handler
	new PublicPaymentPage();

	// Authenticated Apple and Google Wallet actions for personal membership passes.
	new MembershipPassService();
	new \Rondo\Tickets\TicketShop();
	new PublicGuestPassPage();

	// Public self-service account activation - /activeren
	new \Rondo\Users\ActivationPage();
	// Public one-time verification page for member email changes.
	new \Rondo\Users\EmailChangePage();

	// Public taakuitleg landing page - /uitleg/{slug} (QR target, no auth)
	new PublicTaakuitlegPage();

	// Installment scheduler — daily cron sweeper for installment emails and reminders
	new InstallmentScheduler();

	// Invoice reminder scheduler — daily cron sweeper for membership and discipline invoice reminders
	new InvoiceReminderScheduler();

	// Invoice scheduled-send sweeper — daily cron that sends drafts queued for a future date
	new InvoiceScheduledSendScheduler();

	// Tournament payment reminders — daily sweeper for configured pre-deadline moments.
	new \Rondo\Tournaments\TournamentPaymentReminderScheduler();
	// Failed tournament payment links retry automatically with increasing backoff.
	new \Rondo\Tournaments\TournamentPaymentRetryScheduler();

	$initialized = true;
}
// Initialize early for REST requests and once more after plugins load.
add_action( 'after_setup_theme', 'rondo_init', 5 );
add_action( 'plugins_loaded', 'rondo_init', 5 );

/**
 * Track when an authenticated user was last active.
 *
 * Stores a UTC datetime and throttles writes to once per 5 minutes per user
 * to avoid excessive database writes on frequent requests.
 *
 * @return void
 */
function rondo_track_user_last_active() {
	if ( ! is_user_logged_in() ) {
		return;
	}

	if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}

	$user_id = get_current_user_id();
	if ( $user_id <= 0 ) {
		return;
	}

	$now_ts       = time();
	$last_seen_ts = (int) get_user_meta( $user_id, 'rondo_last_active_ts', true );

	// Update at most once every 5 minutes per user.
	if ( $last_seen_ts > 0 && ( $now_ts - $last_seen_ts ) < 300 ) {
		return;
	}

	update_user_meta( $user_id, 'rondo_last_active', gmdate( 'Y-m-d H:i:s', $now_ts ) );
	update_user_meta( $user_id, 'rondo_last_active_ts', $now_ts );
}
add_action( 'init', 'rondo_track_user_last_active', 20 );

/**
 * Allow membership pass config uploads (.p12 and .json) for financial users.
 *
 * @param array $mimes Existing mime map.
 * @return array
 */
function rondo_membership_pass_upload_mimes( $mimes ) {
	if ( current_user_can( 'financieel' ) || current_user_can( 'manage_options' ) ) {
		$mimes['p12']  = 'application/x-pkcs12';
		$mimes['json'] = 'application/json';
	}

	return $mimes;
}
add_filter( 'upload_mimes', 'rondo_membership_pass_upload_mimes' );



/**
 * Migrate WordPress options from stadion_ prefix to rondo_ prefix.
 *
 * Runs once after the v1.1 rebrand. Copies old option values to new option names
 * (only if the new option doesn't already have a value), then deletes the old options.
 */
function rondo_migrate_options() {
	if ( get_option( 'rondo_options_migrated' ) ) {
		return;
	}

	$option_map = [
		'stadion_vog_from_email'        => 'rondo_vog_from_email',
		'stadion_vog_from_name'         => 'rondo_vog_from_name',
		'stadion_vog_template_new'      => 'rondo_vog_template_new',
		'stadion_vog_template_renewal'  => 'rondo_vog_template_renewal',
		'stadion_vog_exempt_commissies' => 'rondo_vog_exempt_commissies',
		'stadion_club_name'             => 'rondo_club_name',
		'stadion_freescout_url'         => 'rondo_freescout_url',
	];

	foreach ( $option_map as $old_key => $new_key ) {
		$old_value = get_option( $old_key );
		if ( $old_value !== false ) {
			// Only copy if the new option doesn't already have a value.
			$new_value = get_option( $new_key );
			if ( $new_value === false || $new_value === '' ) {
				update_option( $new_key, $old_value );
			}
			delete_option( $old_key );
		}
	}

	// Migrate user meta keys from stadion_ to rondo_.
	$user_meta_keys = [
		'stadion_linked_person_id'          => 'rondo_linked_person_id',
		'stadion_notification_channels'     => 'rondo_notification_channels',
		'stadion_notification_time'         => 'rondo_notification_time',
		'stadion_mention_notifications'     => 'rondo_mention_notifications',
		'stadion_color_scheme'              => 'rondo_color_scheme',
		'stadion_dashboard_visible_cards'   => 'rondo_dashboard_visible_cards',
		'stadion_dashboard_card_order'      => 'rondo_dashboard_card_order',
		'stadion_people_list_preferences'   => 'rondo_people_list_preferences',
		'stadion_people_list_column_order'  => 'rondo_people_list_column_order',
		'stadion_people_list_column_widths' => 'rondo_people_list_column_widths',
	];

	$user_ids = get_users( [ 'fields' => 'ID' ] );
	foreach ( $user_ids as $uid ) {
		foreach ( $user_meta_keys as $old_meta => $new_meta ) {
			$old_value = get_user_meta( $uid, $old_meta, true );
			if ( $old_value !== '' && $old_value !== false ) {
				$new_value = get_user_meta( $uid, $new_meta, true );
				if ( $new_value === '' || $new_value === false ) {
					update_user_meta( $uid, $new_meta, $old_value );
				}
				delete_user_meta( $uid, $old_meta );
			}
		}
	}

	update_option( 'rondo_options_migrated', '1' );
}
add_action( 'admin_init', 'rondo_migrate_options' );
add_action( 'rest_api_init', 'rondo_migrate_options' );

// Load WP-CLI commands if WP-CLI is available
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once RONDO_PLUGIN_DIR . '/class-wp-cli.php';
	\WP_CLI::add_command( 'rondo fields', \Rondo\Fields\FieldsCli::class );
	\WP_CLI::add_command( 'rondo sponsors migrate', \Rondo\Sponsors\MigrationCli::class );
	new TodoMigration();

	// Class alias for backward compatibility
	if ( ! class_exists( 'RONDO_Demo_Export' ) ) {
		class_alias( DemoExport::class, 'RONDO_Demo_Export' );
	}
	if ( ! class_exists( 'RONDO_Demo_Anonymizer' ) ) {
		class_alias( DemoAnonymizer::class, 'RONDO_Demo_Anonymizer' );
	}
	if ( ! class_exists( 'RONDO_Demo_Import' ) ) {
		class_alias( DemoImport::class, 'RONDO_Demo_Import' );
	}
}

/**
 * Theme setup
 */
function rondo_theme_setup() {
	// Add theme support
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support(
		'html5',
		[
			'search-form',
			'comment-form',
			'comment-list',
			'gallery',
			'caption',
			'style',
			'script',
		]
	);

	// Register nav menus (optional, React handles navigation)
	register_nav_menus(
		[
			'primary' => __( 'Primary Menu', 'rondo' ),
		]
	);
}
add_action( 'after_setup_theme', 'rondo_theme_setup' );

/**
 * Set default page title for SPA (React will update it dynamically)
 */
function rondo_theme_document_title_parts( $title ) {
	// Only modify title on frontend (not admin)
	if ( is_admin() ) {
		return $title;
	}

	// Set a default title - React will update it when routes change
	$club_name      = \Rondo\Config\ClubConfig::get_club_name();
	$title['title'] = ! empty( $club_name ) ? $club_name : 'Rondo Club';
	$title['site']  = '';

	return $title;
}
add_filter( 'document_title_parts', 'rondo_theme_document_title_parts', 20 );

/** A direct SPA profile load, excluding list and edit routes. */
function rondo_profile_id(): int {
	$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
	return preg_match( '#^/people/([1-9]\d*)/?$#', (string) $path, $matches ) ? (int) $matches[1] : 0;
}

/** Include the same field and response filters for internal and external requests. */
function rondo_register_profile_controllers(): void {
	new RestFields();
	new People();
	new RESTSponsors();
	new RESTVog();
	new RESTMemberShifts();
	new RESTFees();
}

/** Preload the profile entry for a direct visit, never its lazy dialogs. */
function rondo_initial_modules( array $manifest, bool $profile = false ): array {
	$queue = [ 'src/main.jsx' ];
	if ( $profile ) {
		$queue[] = 'src/pages/People/PersonDetail.jsx';
	}
	$files = [];
	while ( $queue ) {
		$key = array_shift( $queue );
		if ( isset( $files[ $key ] ) || empty( $manifest[ $key ]['file'] ) ) {
			continue;
		}
		$files[ $key ] = $manifest[ $key ]['file'];
		foreach ( $manifest[ $key ]['imports'] ?? [] as $dependency ) {
			$queue[] = $dependency;
		}
	}

	return array_values( array_unique( $files ) );
}

/**
 * A stalled module import never reaches React's error boundary. Reload an
 * untouched page once per history entry when no download has finished for a
 * while. Run before the bundle itself, since it too may be the request that
 * never responds. Lazy pages start the same watch for their own chunk.
 */
function rondo_load_recovery(): void {
	wp_print_inline_script_tag(
		<<<'JS'
(() => {
  // A slow connection also needs long for this document, so wait longer there.
  const patience = () => Math.min(30000, Math.max(6000,
    20 * (performance.getEntriesByType('navigation')[0]?.responseEnd || 0)));
  window.rondoWatchLoad = () => {
    const initialUrl = location.href;
    const listeners = new AbortController();
    let lastArrival = performance.now();
    const arrivals = new PerformanceObserver(() => { lastArrival = performance.now(); });
    const cancel = () => {
      clearTimeout(timer);
      arrivals.disconnect();
      listeners.abort();
    };
    const check = () => {
      const wait = lastArrival + patience() - performance.now();
      if (wait > 0) {
        timer = setTimeout(check, wait);
        return;
      }
      cancel();
      if (history.state?.rondoLoadRetried || location.href !== initialUrl ||
          document.hidden || !navigator.onLine) return;
      history.replaceState({ ...history.state, rondoLoadRetried: true }, '');
      location.reload();
    };
    let timer = setTimeout(check, patience());
    arrivals.observe({ type: 'resource' });
    for (const event of ['pointerdown', 'keydown', 'input', 'pagehide']) {
      window.addEventListener(event, cancel, { capture: true, signal: listeners.signal });
    }
    return cancel;
  };
  window.rondoEntryLoaded = window.rondoWatchLoad();
})();
JS
	);
}

/**
 * Tell the browser which hashed file belongs to each name the build imports.
 * Without this map the app cannot start, so the release check requires it.
 *
 * @param string $path Import map written by the build. Builds made before it was used have none.
 */
function rondo_print_import_map( string $path = RONDO_THEME_DIR . '/dist/importmap.json' ): void {
	$map = is_readable( $path ) ? wp_json_file_decode( $path, [ 'associative' => true ] ) : null;
	if ( ! empty( $map['imports'] ) && is_array( $map['imports'] ) ) {
		wp_print_inline_script_tag( wp_json_encode( $map, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), [ 'type' => 'importmap' ] );
	}
}

/**
 * Enqueue scripts and styles
 */
function rondo_theme_enqueue_assets() {
	$dist_dir = RONDO_THEME_DIR . '/dist';
	$dist_url = RONDO_THEME_URL . '/dist';

	// Check if we have built assets (Vite puts manifest in .vite subdirectory)
	$manifest_path = $dist_dir . '/.vite/manifest.json';
	if ( ! file_exists( $manifest_path ) ) {
		// Fallback to root dist directory
		$manifest_path = $dist_dir . '/manifest.json';
	}

	if ( file_exists( $manifest_path ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$manifest = json_decode( file_get_contents( $manifest_path ), true );

		// Enqueue the main JS file
		if ( isset( $manifest['src/main.jsx'] ) ) {
			$main_js = $manifest['src/main.jsx'];

			if ( isset( $main_js['css'] ) ) {
				foreach ( $main_js['css'] as $css_file ) {
					wp_enqueue_style(
						'prm-theme-style',
						$dist_url . '/' . $css_file,
						[],
						null // The filename has a content hash. A version query makes browsers download the same file again.
					);
				}
			}

			if ( isset( $main_js['file'] ) ) {
				// Must come before the first modulepreload: older browsers ignore a later map.
				// Not priority 1, because this function itself runs during that priority.
				add_action( 'wp_head', 'rondo_print_import_map', 2, 0 );

				// Discover the route together with its shell, before the entry module runs.
				$profile = is_user_logged_in() && rondo_profile_id();
				$modules = rondo_initial_modules( $manifest, $profile );
				add_action(
					'wp_head',
					static function () use ( $modules, $dist_url ) {
						foreach ( $modules as $file ) {
							printf( '<link rel="modulepreload" href="%s">' . "\n", esc_url( $dist_url . '/' . $file ) );
						}
					},
					3
				);

				if ( is_user_logged_in() ) {
					add_action( 'wp_head', 'rondo_load_recovery', 3 );
				}

				wp_enqueue_script(
					'prm-theme-script',
					$dist_url . '/' . $main_js['file'],
					[],
					null, // Don't add version query string - Vite hashes filenames for cache busting. Query strings break ES module deduplication.
					true
				);

				// Localize script with WordPress data
				wp_localize_script( 'prm-theme-script', 'rondoConfig', rondo_get_js_config() );
			}
		}
	} elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		// Development mode - load from Vite dev server.
		add_action(
			'wp_head',
			function () {
				// Vite HMR requires direct script tags, cannot use wp_enqueue_script.
				// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript, WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<script type="module" src="http://localhost:5173/@vite/client"></script>';
				// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript, WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<script type="module" src="http://localhost:5173/src/main.jsx"></script>';
			}
		);
	} else {
		// Production mode but no build found - show error.
		add_action(
			'wp_head',
			function () {
				// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript, WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<script>console.error("Rondo Club: Build files not found. Please run npm run build.");</script>';
			}
		);
	}
}
add_action( 'wp_enqueue_scripts', 'rondo_theme_enqueue_assets' );

/**
 * Refresh a REST nonce using the current login cookie, as WordPress's own
 * rest-nonce AJAX action does. No REST nonce is required here: recovering an
 * invalid nonce is the purpose of this authenticated, read-only action.
 */
function rondo_refresh_rest_session() {
	nocache_headers();
	wp_send_json_success(
		[
			'userId' => get_current_user_id(),
			'nonce'  => wp_create_nonce( 'wp_rest' ),
		]
	);
}
add_action( 'wp_ajax_rondo_rest_session', 'rondo_refresh_rest_session' );

/**
 * Get the deployed build timestamp, or null when no production build exists.
 *
 * @return string|null
 */
function rondo_get_build_time() {
	$manifest_path = RONDO_THEME_DIR . '/dist/.vite/manifest.json';
	return file_exists( $manifest_path ) ? gmdate( 'c', filemtime( $manifest_path ) ) : null;
}

/**
 * Get JavaScript configuration
 */
function rondo_get_js_config() {
	$user    = wp_get_current_user();
	$user_id = get_current_user_id();

	// Get user's linked person ID (for filtering current user from attendee lists)
	$linked_person_id = $user_id ? (int) get_user_meta( $user_id, 'rondo_linked_person_id', true ) : null;

	// Club configuration
	$club_settings = \Rondo\Config\ClubConfig::get_all_settings();

	return [
		'apiUrl'              => rest_url(),
		'sessionRefreshUrl'   => add_query_arg( 'action', 'rondo_rest_session', admin_url( 'admin-ajax.php' ) ),
		'nonce'               => wp_create_nonce( 'wp_rest' ),
		'siteUrl'             => home_url(),
		'siteName'            => get_bloginfo( 'name' ),
		'userId'              => $user_id,
		'userLogin'           => $user ? $user->user_login : '',
		'isLoggedIn'          => is_user_logged_in(),
		'isAdmin'             => current_user_can( 'manage_options' ),
		'loginUrl'            => wp_login_url(),
		'logoutUrl'           => wp_logout_url( home_url() ),
		'adminUrl'            => admin_url(),
		'themeUrl'            => RONDO_THEME_URL,
		'version'             => RONDO_THEME_VERSION,
		'errorMonitoring'     => [
			'tunnel'             => wp_make_link_relative( rest_url( 'rondo/v1/diagnostics' ) ),
			'performanceEnabled' => ! defined( 'RONDO_GLITCHTIP_REACT_PERFORMANCE' ) || RONDO_GLITCHTIP_REACT_PERFORMANCE,
			'dsn'                => defined( 'RONDO_GLITCHTIP_REACT_DSN' ) ? RONDO_GLITCHTIP_REACT_DSN : '',
			'environment'        => defined( 'RONDO_GLITCHTIP_ENVIRONMENT' ) ? RONDO_GLITCHTIP_ENVIRONMENT : 'production',
		],
		'buildTime'           => rondo_get_build_time(),
		'currentUserPersonId' => $linked_person_id ?: null,
		'clubName'            => $club_settings['club_name'],
		'feedbackNotice'      => $club_settings['feedback_notice'],
		'volunteerSignupInfo' => $club_settings['volunteer_signup_info'],
		'freescoutUrl'        => $club_settings['freescout_url'],
		'isDemo'              => (bool) get_option( 'rondo_is_demo_site', false ),
		'isDemoUser'          => (bool) get_option( 'rondo_is_demo_site', false ) && $user && $user->user_login === 'demo',
		'featureToggles'      => FeatureToggles::get_all(),
	];
}

/**
 * Add config to head for initial page load
 */
function rondo_theme_add_config_to_head() {
	$config = rondo_get_js_config();
	echo '<script>window.rondoConfig = ' . wp_json_encode( $config ) . ';</script>';
}
add_action( 'wp_head', 'rondo_theme_add_config_to_head', 0 );

/**
 * Prime the signed-in profile from WordPress core's REST preloader. Only 200
 * responses are available. Never fetch secondary data for an inaccessible person.
 */
function rondo_profile_snapshot( int $id, array $account ): array {
	if ( ! $id || empty( $account['is_kader'] ) || ! is_user_logged_in() || get_current_user_id() !== (int) ( $account['id'] ?? 0 ) ) {
		return [];
	}

	$path   = "/wp/v2/people/{$id}?_embed=true&profile_references=1";
	$person = rest_preload_api_request( [], $path )[ $path ]['body'] ?? [];
	if ( ( $person['id'] ?? null ) !== $id || ! isset( $person['fields'] ) ) {
		return [];
	}

	$path     = "/rondo/v1/people/{$id}/shifts";
	$snapshot = [
		'userId' => get_current_user_id(),
		'person' => $person,
		'shifts' => rest_preload_api_request( [], $path )[ $path ]['body'] ?? null,
	];

	if ( ! empty( $account['can_access_financieel'] ) && ! isset( $_GET['financeSeason'] ) ) {
		$path                = "/rondo/v1/fees/person/{$id}/history?view=profile";
		$snapshot['finance'] = rest_preload_api_request( [], $path )[ $path ]['body'] ?? null;
	}

	return $snapshot;
}

/** Only the private app shell needs the initial account snapshot. */
function rondo_render_account_data() {
	if ( ! is_user_logged_in() ) {
		return;
	}
	$data = RESTUserSettings::get_current_user_data( get_current_user_id() );
	$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	if ( $json ) {
		echo '<script>window.__rondoAccount = ' . $json . ';</script>';
	}
	$id = rondo_profile_id();
	if ( ! $id || empty( $data['is_kader'] ) ) {
		return;
	}

	try {
		$snapshot = rondo_profile_snapshot( $id, $data );
	} catch ( Throwable $exception ) {
		// A failed internal read must not prevent the regular app and REST fallback loading.
		error_log( 'Rondo profile preload failed: ' . get_class( $exception ) );
		return;
	}

	if ( $snapshot ) {
		$json = wp_json_encode( $snapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( $json ) {
			wp_print_inline_script_tag( 'window.__rondoProfile = ' . $json . ';' );
		}
	}
}


/**
 * Output PWA meta tags for iOS and Android support
 *
 * The manifest itself is served by rondo_render_manifest() rather than emitted
 * as a static file by the build, so its name can follow the WordPress site
 * title. Meta tags are injected here because WordPress uses PHP templates, not
 * an index.html the build can transform.
 */
function rondo_pwa_meta_tags() {
	$theme_url = RONDO_THEME_URL;

	// Fixed brand color (electric-cyan from Phase 162)
	$brand_color_light = '#0891b2';
	$brand_color_dark  = '#06b6d4';
	?>
	<!-- PWA Meta Tags -->
	<meta name="mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-status-bar-style" content="default">
	<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( rondo_pwa_app_name() ); ?>">

	<!-- Apple Touch Icon (must be opaque; iOS mattes transparency on black) -->
	<link rel="apple-touch-icon" href="<?php echo esc_url( $theme_url . '/public/icons/apple-touch-icon-180x180.png' ); ?>">

	<!-- Manifest -->
	<link rel="manifest" href="<?php echo esc_url( home_url( '/manifest.webmanifest' ) ); ?>">

	<!-- Theme Color (fixed brand colors) -->
	<meta name="theme-color" media="(prefers-color-scheme: light)" content="<?php echo $brand_color_light; ?>">
	<meta name="theme-color" media="(prefers-color-scheme: dark)" content="<?php echo $brand_color_dark; ?>">
	<?php
}
add_action( 'wp_head', 'rondo_pwa_meta_tags', 2 );

/**
 * Resolve the installed-app name.
 *
 * The WordPress site title already carries the right value per deployment
 * ("AWC Rondo" on production, "Rondo Demo" on demo), so nothing club-specific
 * has to be baked into the build.
 *
 * @return string
 */
function rondo_pwa_app_name() {
	$name = trim( (string) get_bloginfo( 'name' ) );

	return $name !== '' ? $name : 'Rondo';
}

/**
 * Serve the web app manifest at /manifest.webmanifest.
 *
 * Served from PHP rather than built as a static file for three reasons: the
 * name follows the site title, the icon URLs are absolute instead of relative
 * to the build directory, and the response carries the correct
 * application/manifest+json content type (SiteGround serves the built
 * .webmanifest with no content type at all).
 */
function rondo_render_manifest() {
	if ( ! get_query_var( 'rondo_manifest' ) ) {
		return;
	}

	header( 'Content-Type: application/manifest+json; charset=utf-8' );
	header( 'Cache-Control: public, max-age=3600' );

	echo rondo_build_manifest(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded above.
	exit;
}
add_action( 'template_redirect', 'rondo_render_manifest', 0 );

/**
 * Serve the generated service worker from the site root.
 *
 * Browsers only allow a worker to control paths below its own directory unless
 * the static response carries Service-Worker-Allowed. SiteGround did not apply
 * the theme-level header reliably, so /sw.js is routed through WordPress and
 * receives root scope naturally.
 */
function rondo_render_service_worker() {
	if ( ! get_query_var( 'rondo_service_worker' ) ) {
		return;
	}

	$worker_path = RONDO_THEME_DIR . '/dist/sw.js';
	if ( ! is_readable( $worker_path ) ) {
		status_header( 404 );
		exit;
	}

	header( 'Content-Type: application/javascript; charset=utf-8' );
	header( 'Cache-Control: no-cache, max-age=0, must-revalidate' );
	header( 'Service-Worker-Allowed: /' );
	header( 'X-Content-Type-Options: nosniff' );

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local generated build artifact.
	echo file_get_contents( $worker_path ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JavaScript response body.
	exit;
}
add_action( 'template_redirect', 'rondo_render_service_worker', 0 );

/**
 * Build the manifest document.
 *
 * Separate from the route so it can be asserted on without exiting the request.
 *
 * @return string JSON encoded manifest.
 */
function rondo_build_manifest() {
	$name  = rondo_pwa_app_name();
	$icons = RONDO_THEME_URL . '/public/icons';

	// Members install this to reach the club's data, so the crest — not the
	// Rondo mark — is what belongs on the home screen. Background matches the
	// icon tile so the Android splash reads as one surface.
	$manifest = [
		'id'               => '/',
		'name'             => $name,
		'short_name'       => $name,
		'description'      => rondo_pwa_app_description(),
		'lang'             => 'nl',
		'dir'              => 'ltr',
		'start_url'        => '/',
		'scope'            => '/',
		'display'          => 'standalone',
		'display_override' => [ 'standalone', 'minimal-ui' ],
		'orientation'      => 'any',
		'theme_color'      => '#0891b2',
		'background_color' => '#CCE1D7',
		'categories'       => [ 'sports', 'productivity' ],
		'icons'            => [
			[
				'src'     => $icons . '/icon-192x192.png',
				'sizes'   => '192x192',
				'type'    => 'image/png',
				'purpose' => 'any',
			],
			[
				'src'     => $icons . '/icon-512x512.png',
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'any',
			],
			[
				'src'     => $icons . '/icon-512x512-maskable.png',
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'maskable',
			],
		],
	];

	return wp_json_encode( $manifest );
}

/**
 * Build the manifest description from the configured club name.
 *
 * @return string
 */
function rondo_pwa_app_description() {
	$club_name = trim( \Rondo\Config\ClubConfig::get_club_name() );

	if ( $club_name === '' ) {
		return 'Ledenadministratie en vrijwilligersbeheer';
	}

	/* translators: %s: club name. */
	return sprintf( 'Ledenadministratie en vrijwilligersbeheer voor %s', $club_name );
}

/**
 * Add Rondo favicon to frontend pages.
 */
function rondo_site_favicon() {
	$icon_url = RONDO_THEME_URL . '/public/icons/rondo-logo.png';
	echo '<link rel="icon" type="image/png" sizes="192x192" href="' . esc_url( $icon_url ) . '">' . "\n";
	echo '<link rel="icon" type="image/svg+xml" href="' . esc_url( RONDO_THEME_URL . '/favicon.svg' ) . '">' . "\n";
}
add_action( 'wp_head', 'rondo_site_favicon', 3 );

/**
 * Hide admin bar on frontend - it interferes with the SPA interface
 */
function rondo_theme_remove_admin_bar() {
	if ( ! is_admin() ) {
		show_admin_bar( false );
	}
}
add_action( 'after_setup_theme', 'rondo_theme_remove_admin_bar' );

/**
 * Block non-admin users from accessing wp-admin.
 *
 * Redirects users without manage_options capability to the app home page.
 * Exempts frontend action requests, AJAX requests, WP-CLI, and cron to avoid
 * breaking functionality that intentionally enters through wp-admin.
 */
function rondo_should_block_wp_admin() {
	global $pagenow;

	if ( $pagenow === 'admin-post.php' ) {
		return false;
	}

	if ( wp_doing_ajax() ) {
		return false;
	}

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return false;
	}

	if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
		return false;
	}

	if ( current_user_can( 'manage_options' ) ) {
		return false;
	}

	return true;
}

/** Block non-admin users from backend screens. */
function rondo_block_wp_admin() {
	if ( ! rondo_should_block_wp_admin() ) {
		return;
	}

	wp_safe_redirect( home_url( '/' ) );
	exit;
}
add_action( 'admin_init', 'rondo_block_wp_admin' );

/**
 * Redirect WordPress backend URLs to SPA frontend routes
 *
 * Handles URLs like ?post_type=person&p=123 → /people/123
 */
function rondo_redirect_backend_urls() {
	// Don't redirect admin, login, or API requests.
	if ( is_admin() || $GLOBALS['pagenow'] === 'wp-login.php' ) {
		return;
	}

	// Check for post_type and p query parameters (WordPress backend URL format)
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$post_type = isset( $_GET['post_type'] ) ? sanitize_key( $_GET['post_type'] ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$post_id = isset( $_GET['p'] ) ? absint( $_GET['p'] ) : 0;

	if ( ! $post_type || ! $post_id ) {
		return;
	}

	// Map post types to frontend routes
	$route_map = [
		'person'    => 'people',
		'team'      => 'teams',
		'commissie' => 'commissies',
	];

	if ( ! isset( $route_map[ $post_type ] ) ) {
		return;
	}

	// Build the SPA URL
	$spa_path     = '/' . $route_map[ $post_type ] . '/' . $post_id;
	$redirect_url = home_url( $spa_path );

	// Perform the redirect (301 permanent)
	wp_redirect( $redirect_url, 301 );
	exit;
}
add_action( 'template_redirect', 'rondo_redirect_backend_urls', 0 ); // Priority 0 to run before other redirects

/**
 * Redirect all frontend requests to index.php (SPA)
 */
function rondo_theme_template_redirect() {
	// Don't redirect admin, login, or API requests.
	if ( is_admin() || $GLOBALS['pagenow'] === 'wp-login.php' ) {
		return;
	}

	// Don't redirect REST API requests
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	// Don't redirect AJAX requests
	if ( wp_doing_ajax() ) {
		return;
	}

	// Get the request URI
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';

	// Remove query string for matching
	$path = trim( $request_uri, '/' );

	// If this is a request for our app routes, serve index.php
	// This includes: /, /people, /people/:id, /teams, /teams/:id, /dates, /dates/:id, /settings, /login
	$app_routes = [
		'evenementen',
		'people',
		'teams',
		'commissies',
		'dates',
		'settings',
		'narrowcasting',
		'presenteren',
		'display',
		'login',
	];

	$is_app_route = false;

	// Check if it's the root path.
	if ( empty( $path ) || $path === '/' ) {
		$is_app_route = true;
	}

	// Check if it starts with any of our app route prefixes.
	foreach ( $app_routes as $route ) {
		if ( $route === $path || strpos( $path, $route . '/' ) === 0 ) {
			$is_app_route = true;
			break;
		}
	}

	// Also handle 404s on frontend (WordPress might return 404 for our routes)
	if ( $is_app_route || ( is_404() && ! is_admin() ) ) {
		// Set status to 200 so React Router can handle it
		status_header( 200 );
		// Clear any 404 query flags
		global $wp_query;
		$wp_query->is_404 = false;
		// Load index.php for React Router
		include get_template_directory() . '/index.php';
		exit;
	}
}
add_action( 'template_redirect', 'rondo_theme_template_redirect', 1 );

/**
 * Handle client-side routing - return index.php for all routes
 */
function rondo_theme_rewrite_rules() {
	add_rewrite_rule( '^app/?', 'index.php', 'top' );
	add_rewrite_rule( '^app/(.+)/?', 'index.php', 'top' );

	// Web app manifest — served by rondo_render_manifest().
	add_rewrite_rule( '^manifest\.webmanifest$', 'index.php?rondo_manifest=1', 'top' );

	// Root-scoped service worker — served by rondo_render_service_worker().
	add_rewrite_rule( '^sw\.js$', 'index.php?rondo_service_worker=1', 'top' );
}
add_action( 'init', 'rondo_theme_rewrite_rules' );

/**
 * Register the query var backing the manifest route.
 *
 * @param array $vars Registered query vars.
 * @return array
 */
function rondo_pwa_query_vars( $vars ) {
	$vars[] = 'rondo_manifest';
	$vars[] = 'rondo_service_worker';

	return $vars;
}
add_filter( 'query_vars', 'rondo_pwa_query_vars' );

/**
 * Flush rewrite rules once after a deploy that adds new public routes.
 *
 * Rewrite rules are normally only flushed on theme activation. A plain rsync
 * deploy (the usual path) does not re-activate the theme, so new rewrite rules
 * — like the /uitleg/{slug} taakuitleg page — would 404 until someone visits
 * Settings → Permalinks. Bumping this version flushes exactly once on the first
 * request after deploy, mirroring rondo_maybe_add_postmeta_indexes().
 *
 * Runs late on `init` so every add_rewrite_rule() call has already registered.
 */
function rondo_maybe_flush_rewrite_rules() {
	$rewrite_version = '11'; // Bump when adding/changing a rewrite rule.
	if ( get_option( 'rondo_rewrite_rules_version' ) === $rewrite_version ) {
		return;
	}

	// Front-end requests do not load the file-writing API, so a nominal hard
	// flush would otherwise update only the database and leave .htaccess stale.
	if ( ! function_exists( 'save_mod_rewrite_rules' ) ) {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
	}

	flush_rewrite_rules();
	update_option( 'rondo_rewrite_rules_version', $rewrite_version, true );
}
add_action( 'init', 'rondo_maybe_flush_rewrite_rules', 99 );
add_action( 'init', 'rondo_maybe_add_postmeta_indexes' );

/**
 * Theme activation - includes CRM initialization
 */
function rondo_theme_activation() {
	// Trigger post type registration (Composer autoloader handles class loading)
	$post_types = new PostTypes();
	$post_types->register_post_types();

	$taxonomies = new Taxonomies();
	$taxonomies->register_taxonomies();

	// Register custom user role (class constructor handles registration via hook)
	new UserRoles();

	// Schedule per-user reminder cron jobs
	$reminders = new Reminders();
	$reminders->schedule_all_user_reminders();

	// Also handle theme-specific rewrite rules
	rondo_theme_rewrite_rules();

	// Register public payment page rewrite rules
	$payment_page = new PublicPaymentPage();
	$payment_page->register_rewrite_rules();

	$guest_pass_page = new PublicGuestPassPage();
	$guest_pass_page->register_rewrite_rules();

	$email_change_page = new \Rondo\Users\EmailChangePage();
	$email_change_page->register_rewrite_rules();

	$oidc_provider = new \Rondo\Identity\OidcProvider();
	$oidc_provider->register_rewrite_rules();

	// Flush only after every public route has been registered.
	flush_rewrite_rules();

	// Add custom postmeta indexes for dashboard performance.
	rondo_maybe_add_postmeta_indexes();
}
add_action( 'after_switch_theme', 'rondo_theme_activation' );

/**
 * Add composite indexes to wp_postmeta for frequently queried meta keys.
 *
 * WordPress only has (meta_id, post_id, meta_key) indexes on postmeta. Dashboard
 * queries that filter by meta_key + meta_value benefit from a composite index.
 * Person list joins also need post_id + meta_key to avoid scanning every field
 * of a person once for each joined field (including the pagination count).
 * Runs once per version bump via an option check, and on theme activation.
 */
function rondo_maybe_add_postmeta_indexes() {
	$index_version = '2';
	if ( get_option( 'rondo_postmeta_index_version' ) === $index_version ) {
		return;
	}

	global $wpdb;

	$indexes = [
		'rondo_meta_key_value'   => "ALTER TABLE {$wpdb->postmeta} ADD INDEX rondo_meta_key_value (meta_key(40), meta_value(20))",
		'rondo_post_id_meta_key' => "ALTER TABLE {$wpdb->postmeta} ADD INDEX rondo_post_id_meta_key (post_id, meta_key(191)), ALGORITHM=INPLACE, LOCK=NONE",
	];

	foreach ( $indexes as $name => $sql ) {
		// Check if index already exists.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = %s AND index_name = %s',
				$wpdb->postmeta,
				$name
			)
		);

		if ( ! $existing ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$added = $wpdb->query( $sql );
			if ( $added === false ) {
				// Leave the previous version in place so a failed migration retries.
				return;
			}
		}
	}

	update_option( 'rondo_postmeta_index_version', $index_version, true );
}

/**
 * Theme deactivation - cleanup CRM functionality
 */
function rondo_theme_deactivation() {
	// Clear all per-user reminder cron jobs
	wp_clear_scheduled_hook( 'rondo_user_reminder' );

	// Clear legacy scheduled hook (for backward compatibility)
	wp_clear_scheduled_hook( 'rondo_daily_reminder_check' );
	wp_clear_scheduled_hook( 'rondo_profile_change_cleanup' );
	wp_clear_scheduled_hook( 'rondo_activation_log_cleanup' );

	// Clear volunteer shift lifecycle hooks.
	\Rondo\Volunteer\ShiftScheduler::unregister_cron();
	\Rondo\Volunteer\VolunteerPolicyHistory::unregister_cron();
	\Rondo\Volunteer\ShiftEmailScheduler::unregister_cron();
	\Rondo\Volunteer\WeekendVolunteerMail::unregister_cron();
	wp_clear_scheduled_hook( \Rondo\Volunteer\VolunteerPlanner::HOOK );
	wp_clear_scheduled_hook( \Rondo\Volunteer\VolunteerPlanner::REPAIR );
	wp_clear_scheduled_hook( \Rondo\Volunteer\VolunteerPlanner::REMINDER );
	\Rondo\Volunteer\ShiftTemplateExpander::unregister_cron();

	// Remove custom user role (must call directly since switch_theme hook already fired)
	$user_roles = new UserRoles();
	$user_roles->remove_role();

	// Flush rewrite rules
	flush_rewrite_rules();
}
add_action( 'switch_theme', 'rondo_theme_deactivation' );

/**
 * Unschedule user reminder cron when user is deleted
 */
function rondo_user_deleted( $user_id ) {
	$reminders = new Reminders();
	$reminders->unschedule_user_reminder( $user_id );
}
add_action( 'delete_user', 'rondo_user_deleted' );

/**
 * Add type="module" to script tags
 *
 * @param string $tag    Script tag HTML.
 * @param string $handle Script handle.
 * @param string $src    Script source URL.
 * @return string Modified script tag.
 */
function rondo_theme_script_type( $tag, $handle, $src ) {
	if ( $handle === 'prm-theme-script' ) {
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Modifying enqueued script tag.
		return '<script type="module" src="' . esc_url( $src ) . '"></script>';
	}
	return $tag;
}
add_filter( 'script_loader_tag', 'rondo_theme_script_type', 10, 3 );

/**
 * Disable WordPress emojis (performance)
 */
function rondo_theme_disable_emojis() {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
}
add_action( 'init', 'rondo_theme_disable_emojis' );

/**
 * Clean up WordPress head
 */
function rondo_theme_cleanup_head() {
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );
}
add_action( 'init', 'rondo_theme_cleanup_head' );

/**
 * Leave WordPress's block, classic-theme and global styles out of the app page.
 *
 * The React app renders no blocks and brings its own CSS. Only index.php calls
 * this, so login, wp-admin and other PHP-rendered pages keep their styles. The
 * two core rules that did affect the app now live in src/index.css.
 */
function rondo_shell_skip_block_styles(): void {
	remove_action( 'wp_enqueue_scripts', 'wp_common_block_scripts_and_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_classic_theme_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
	remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
	remove_action( 'wp_head', 'wp_print_font_faces', 50 );
}

/**
 * Reset VOG tracking fields when datum-vog is updated
 *
 * When a new VOG date is set, clear the email sent and Justis submitted
 * tracking fields since the VOG request process is now complete.
 *
 * @param mixed  $value   The new value.
 * @param int    $post_id The post ID.
 * @param array  $field   The field array.
 * @param mixed  $original The original value.
 * @return mixed The value (unchanged).
 */
function rondo_reset_vog_tracking_on_datum_update( $post_id, $canonical_name, $value, $original ) {
	if ( $canonical_name === 'datum_vog' && $value !== $original && ! empty( $value ) ) {
		delete_post_meta( $post_id, 'vog_email_sent_date' );
		delete_post_meta( $post_id, 'vog_justis_submitted_date' );
		delete_post_meta( $post_id, 'vog_reminder_sent_date' );
	}
}
add_action( 'rondo_fields_updated', 'rondo_reset_vog_tracking_on_datum_update', 10, 4 );

/**
 * Convert a hex colour to an [r, g, b] array.
 *
 * @param string $hex Hex colour, with or without leading '#', 3 or 6 digits.
 * @return int[] RGB components; falls back to the Rondo cyan on invalid input.
 */
function rondo_login_hex_to_rgb( $hex ) {
	$hex = ltrim( trim( (string) $hex ), '#' );
	if ( strlen( $hex ) === 3 ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
		$hex = '0891b2';
	}
	return [
		(int) hexdec( substr( $hex, 0, 2 ) ),
		(int) hexdec( substr( $hex, 2, 2 ) ),
		(int) hexdec( substr( $hex, 4, 2 ) ),
	];
}

/**
 * Mix a hex colour with another hex colour.
 *
 * @param string $hex    Base colour, e.g. '#0891b2'.
 * @param string $mix    Colour to mix in, e.g. '#ffffff'.
 * @param float  $weight Share of the mix colour, 0–1.
 * @return string Resulting hex colour.
 */
function rondo_login_mix_color( $hex, $mix, $weight ) {
	$base_rgb = rondo_login_hex_to_rgb( $hex );
	$mix_rgb  = rondo_login_hex_to_rgb( $mix );
	$out      = [];
	foreach ( [ 0, 1, 2 ] as $i ) {
		$out[] = (int) round( $base_rgb[ $i ] * ( 1 - $weight ) + $mix_rgb[ $i ] * $weight );
	}
	return sprintf( '#%02x%02x%02x', $out[0], $out[1], $out[2] );
}

/**
 * Custom login page styling, using the club's configured logo and accent colour.
 */
function rondo_login_styles() {
	$branding = \Rondo\Pages\PublicPageChrome::branding();

	// Club accent colour (falls back to the Rondo cyan), with derived shades and tints.
	$brand_color          = $branding['accent_color'];
	$brand_color_dark     = rondo_login_mix_color( $brand_color, '#000000', 0.15 );
	$brand_color_darkest  = rondo_login_mix_color( $brand_color, '#000000', 0.35 );
	$brand_color_light    = rondo_login_mix_color( $brand_color, '#ffffff', 0.55 );
	$brand_color_lightest = rondo_login_mix_color( $brand_color, '#ffffff', 0.88 );
	$brand_color_border   = rondo_login_mix_color( $brand_color, '#ffffff', 0.72 );
	$brand_rgb            = implode( ', ', rondo_login_hex_to_rgb( $brand_color ) );

	// The site title is the application name ("AWC Rondo"), distinct from the
	// club name that branding() prefers for payment pages and emails.
	$display_name = get_bloginfo( 'name' );

	// Club logo if configured, otherwise the Rondo logo.
	$logo_url = $branding['logo_url'] ?: RONDO_THEME_URL . '/public/icons/rondo-logo.png';
	?>
	<style type="text/css">
		/* Background gradient */
		body.login {
			background: linear-gradient(135deg, <?php echo esc_attr( $brand_color_lightest ); ?> 0%, <?php echo esc_attr( $brand_color_light ); ?> 50%, <?php echo esc_attr( $brand_color_border ); ?> 100%);
			font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
		}

		/* Login form container */
		#login {
			padding: 8% 0 0;
		}

		/* Logo */
		#login h1 a {
			background-image: url('<?php echo esc_url( $logo_url ); ?>');
			background-size: contain;
			background-position: center center;
			background-repeat: no-repeat;
			width: 84px;
			height: 84px;
			margin-bottom: 20px;
		}

		/* App name below logo */
		#login h1::after {
			content: '<?php echo esc_js( $display_name ); ?>';
			display: block;
			text-align: center;
			font-size: 28px;
			font-weight: 600;
			color: <?php echo esc_attr( $brand_color_darkest ); ?>;
			margin-top: 10px;
			letter-spacing: -0.5px;
		}

		/* Form box */
		.login form {
			background: #ffffff;
			border: 1px solid <?php echo esc_attr( $brand_color_border ); ?>;
			border-radius: 12px;
			box-shadow: 0 10px 25px rgba(<?php echo esc_attr( $brand_rgb ); ?>, 0.1);
			padding: 26px 24px;
		}

		/* Input fields */
		.login input[type="text"],
		.login input[type="password"] {
			border: 1px solid <?php echo esc_attr( $brand_color_border ); ?>;
			border-radius: 8px;
			padding: 10px 14px;
			font-size: 15px;
			transition: border-color 0.2s, box-shadow 0.2s;
		}

		.login input[type="text"]:focus,
		.login input[type="password"]:focus {
			border-color: <?php echo esc_attr( $brand_color ); ?>;
			box-shadow: 0 0 0 3px rgba(<?php echo esc_attr( $brand_rgb ); ?>, 0.15);
			outline: none;
		}

		/* Labels */
		.login label {
			color: <?php echo esc_attr( $brand_color_darkest ); ?>;
			font-weight: 500;
			font-size: 14px;
		}

		/* Submit button container */
		.login .submit {
			margin-top: 20px 0 !important;
		}

		/* Submit button */
		.login .button-primary,
		.login #wp-submit,
		.wp-core-ui .button-primary {
			background: linear-gradient(135deg, <?php echo esc_attr( $brand_color_light ); ?> 0%, <?php echo esc_attr( $brand_color ); ?> 100%) !important;
			border: none !important;
			border-radius: 8px !important;
			box-shadow: 0 4px 12px rgba(<?php echo esc_attr( $brand_rgb ); ?>, 0.3) !important;
			color: #ffffff !important;
			font-weight: 600 !important;
			font-size: 15px !important;
			padding: 10px 20px !important;
			text-shadow: none !important;
			transition: all 0.2s !important;
			width: 100%;
			height: auto !important;
		}

		.login .button-primary:hover,
		.login .button-primary:focus,
		.login #wp-submit:hover,
		.login #wp-submit:focus,
		.wp-core-ui .button-primary:hover,
		.wp-core-ui .button-primary:focus {
			background: linear-gradient(135deg, <?php echo esc_attr( $brand_color ); ?> 0%, <?php echo esc_attr( $brand_color_dark ); ?> 100%) !important;
			box-shadow: 0 6px 16px rgba(<?php echo esc_attr( $brand_rgb ); ?>, 0.4) !important;
			border-color: transparent !important;
		}

		.login .button-primary:active,
		.login #wp-submit:active {
			transform: translateY(1px);
		}

		/* Keep password generation secondary to saving, using the club branding. */
		.login .button.wp-generate-pw {
			background: #ffffff;
			border: 1px solid <?php echo esc_attr( $brand_color_border ); ?>;
			border-radius: 8px;
			box-shadow: none;
			color: <?php echo esc_attr( $brand_color_dark ); ?>;
			font-size: 15px;
			font-weight: 600;
			line-height: 1.5;
			padding: 10px 20px;
			width: 100%;
			min-height: 44px;
			height: auto;
			margin-bottom: 12px;
			white-space: normal;
		}

		.login .button.wp-generate-pw:hover {
			background: <?php echo esc_attr( $brand_color_lightest ); ?>;
			border-color: <?php echo esc_attr( $brand_color ); ?>;
			color: <?php echo esc_attr( $brand_color_darkest ); ?>;
		}

		.login .button.wp-generate-pw:focus-visible {
			border-color: <?php echo esc_attr( $brand_color ); ?>;
			outline: 2px solid <?php echo esc_attr( $brand_color ); ?>;
			outline-offset: 3px;
			box-shadow: none;
		}

		/* Remember me is always on (see rondo_force_remember_me), so hide the checkbox */
		.login .forgetmenot {
			display: none;
		}

		.login input[type="checkbox"] {
			accent-color: <?php echo esc_attr( $brand_color ); ?>;
		}

		/* Explain what the magic login button does */
		.login .continue-with-magic-login::after {
			content: "Vul je e-mailadres in en klik op deze knop: je ontvangt een e-mail met een link waarmee je zonder wachtwoord direct inlogt.";
			display: block;
			margin-top: 10px;
			font-size: 12px;
			line-height: 1.5;
			color: #64748b;
			text-align: center;
		}

		/* Links */
		.login #nav {
			text-align: center;
			padding: 0;
			margin-top: 16px;
		}

		.login #nav a,
		.login #backtoblog a {
			color: <?php echo esc_attr( $brand_color_dark ); ?>;
			text-decoration: none;
			font-size: 13px;
			font-weight: 600;
			transition: color 0.2s;
		}

		.login #nav a:hover,
		.login #backtoblog a:hover {
			color: <?php echo esc_attr( $brand_color_darkest ); ?>;
			text-decoration: underline;
		}

		/* Activation hint for members without an account, below the login box.
			Selectors carry the .login prefix to out-rank the `.login *` reset
			in WordPress core's login.css. */
		.login .rondo-activation-hint {
			background: #ffffff;
			border: 1px solid <?php echo esc_attr( $brand_color_border ); ?>;
			border-radius: 12px;
			padding: 16px 20px;
			margin: 24px auto 0;
			max-width: 320px;
			box-sizing: border-box;
			font-size: 13px;
			line-height: 1.5;
			color: <?php echo esc_attr( $brand_color_darkest ); ?>;
		}

		.login .rondo-activation-hint h2 {
			margin: 0 0 6px;
			font-size: 15px;
			font-weight: 600;
			color: <?php echo esc_attr( $brand_color_darkest ); ?>;
		}

		.login .rondo-activation-hint p {
			margin: 0;
		}

		.login .rondo-activation-hint a {
			color: <?php echo esc_attr( $brand_color_dark ); ?>;
			font-weight: 600;
		}

		/* Language switcher */
		.login .language-switcher .button {
			background: #ffffff;
			border: 1px solid <?php echo esc_attr( $brand_color_border ); ?>;
			border-radius: 8px;
			color: <?php echo esc_attr( $brand_color_dark ); ?>;
			font-weight: 600;
		}

		.login .language-switcher .button:hover,
		.login .language-switcher .button:focus {
			background: <?php echo esc_attr( $brand_color_lightest ); ?>;
			border-color: <?php echo esc_attr( $brand_color ); ?>;
			color: <?php echo esc_attr( $brand_color_darkest ); ?>;
		}

		.login .language-switcher select {
			border: 1px solid <?php echo esc_attr( $brand_color_border ); ?>;
			border-radius: 8px;
		}

		/* The magic login form explains itself; hide the instruction message it
			inherits from core, but keep the "check your inbox" confirmation. */
		.login-action-magic_login #login .message:not(.magic_login_block_login_success) {
			display: none;
		}

		/* Error/message boxes */
		.login .message,
		.login .success {
			border-left-color: <?php echo esc_attr( $brand_color ); ?>;
			background: <?php echo esc_attr( $brand_color_lightest ); ?>;
		}

		/* Notice info message styling */
		.login .notice.notice-info.message {
			border-left-color: <?php echo esc_attr( $brand_color ); ?> !important;
			margin-top: 20px !important;
		}

		.login #login_error {
			border-left-color: #dc2626;
		}

		/* Privacy policy link */
		.login .privacy-policy-page-link a {
			color: <?php echo esc_attr( $brand_color_dark ); ?>;
		}

		/* Hide "Go to site" for cleaner look */
		#backtoblog {
			display: none;
		}
	</style>
	<?php
}
add_action( 'login_enqueue_scripts', 'rondo_login_styles' );

/**
 * Add favicon to login page, preferring the club's configured logo.
 */
function rondo_login_favicon() {
	$branding = \Rondo\Pages\PublicPageChrome::branding();
	$icon_url = $branding['logo_url'] ?: RONDO_THEME_URL . '/public/icons/rondo-logo.png';
	echo '<link rel="icon" sizes="192x192" href="' . esc_url( $icon_url ) . '">';
}
add_action( 'login_head', 'rondo_login_favicon' );

/**
 * Dutch translations for the Magic Login plugin.
 *
 * The plugin ships only German and French translations, so on this nl_NL site
 * its login-page strings ("or", "Send me the login link", …) fall back to
 * English. Translate them here until the plugin provides Dutch itself.
 *
 * @param string $translation Translated text.
 * @param string $text        Original text.
 * @param string $domain      Text domain.
 * @return string
 */
function rondo_magic_login_dutch( $translation, $text, $domain ) {
	if ( ! str_starts_with( determine_locale(), 'nl' ) ) {
		return $translation;
	}

	// Login accepts a username too, but members only know their e-mail address,
	// so the login screen presents the field as e-mail only.
	if ( $domain === 'default' ) {
		if ( ( $GLOBALS['pagenow'] ?? '' ) === 'wp-login.php' && $text === 'Username or Email Address' ) {
			return 'E-mailadres';
		}
		return $translation;
	}

	if ( $domain !== 'magic-login' ) {
		return $translation;
	}

	$strings = [
		'Log In'                                      => 'Inloggen',
		'Log in'                                      => 'Inloggen',
		'or'                                          => 'of',
		'Send me the login link'                      => 'Mail mij een inloglink',
		'Username or Email Address'                   => 'E-mailadres',
		'Username'                                    => 'E-mailadres',
		'Please enter your username. You will receive an email message to log in.' => 'Vul je e-mailadres in. Je ontvangt een e-mail met een inloglink.',
		'Please check your inbox for the login link. If you did not receive a login email, check your spam folder too.' => 'Controleer je inbox voor de inloglink. Geen e-mail ontvangen? Kijk dan ook in je spammap.',
		'If an account matches your request, please check your inbox for the login link. If you did not receive a login email, check your spam folder too.' => 'Als er een account bestaat voor deze gegevens, ontvang je een e-mail met de inloglink. Geen e-mail ontvangen? Kijk dan ook in je spammap.',
		'We have already sent several login emails recently. Please check your inbox and spam folder before requesting another link.' => 'We hebben recent al meerdere inlogmails gestuurd. Controleer je inbox en spammap voordat je een nieuwe link aanvraagt.',
		'There is no account with that username or email address.' => 'Er is geen account met dat e-mailadres.',
		'There is no account with that username.'     => 'Er is geen account met dat e-mailadres.',
		'Invalid login code.'                         => 'Ongeldige inlogcode.',
		'Invalid magic login token. <a href="%s">Try signing in instead</a>?' => 'Ongeldige of verlopen inloglink. <a href="%s">Probeer opnieuw in te loggen</a>.',
		'Unable to process your request. Please try again.' => 'We konden je verzoek niet verwerken. Probeer het opnieuw.',
		'Login link will expire in %1$s %2$s.'        => 'De inloglink verloopt over %1$s %2$s.',
		'Please enter the code sent to your email.'   => 'Vul de code in die naar je e-mail is gestuurd.',
		'Please check your phone for the login link.' => 'Controleer je telefoon voor de inloglink.',
	];

	return $strings[ $text ] ?? $translation;
}
add_filter( 'gettext_magic-login', 'rondo_magic_login_dutch', 10, 3 );

/** Texts of the login screens only; hooking them everywhere costs time on every translated string. */
function rondo_login_texts() {
	add_filter( 'gettext_default', 'rondo_magic_login_dutch', 10, 3 );
	add_filter( 'gettext_default', 'rondo_registration_message_filter', 20, 3 );
	add_filter( 'gettext_default', 'rondo_change_register_notice_text', 20, 3 );
}
add_action( 'login_init', 'rondo_login_texts' );

/**
 * Point members without an account to the activation page, below the login box.
 *
 * Rendered in the login footer, then moved into #login with a small script so
 * it sits directly under the form and its navigation links.
 */
function rondo_login_activation_hint() {
	// Only on the main login screen — it is noise on the magic login form and
	// its confirmation, the lost-password flow, and other wp-login actions.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the wp-login action, no state change.
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login';
	if ( ! in_array( $action, [ 'login', '' ], true ) ) {
		return;
	}

	$branding = \Rondo\Pages\PublicPageChrome::branding();
	?>
	<div class="rondo-activation-hint" id="rondo-activation-hint">
		<h2>Nog geen account?</h2>
		<p>
			Als je lid bent van <?php echo esc_html( $branding['name'] ); ?> maar nog geen
			<?php echo esc_html( get_bloginfo( 'name' ) ); ?> account hebt, ga dan naar
			<a href="<?php echo esc_url( home_url( '/activeren' ) ); ?>">de activatiepagina en maak je account aan</a>.
		</p>
	</div>
	<script type="text/javascript">
		(function () {
			var hint  = document.getElementById( 'rondo-activation-hint' );
			var login = document.getElementById( 'login' );
			if ( hint && login ) {
				login.appendChild( hint );
			}
		})();
	</script>
	<?php
}
add_action( 'login_footer', 'rondo_login_activation_hint' );

/**
 * Always keep users logged in: the "remember me" checkbox is hidden via the
 * login CSS, and the flag is forced here for every login submission. Magic
 * Login links already remember unconditionally.
 */
function rondo_force_remember_me() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- wp-login.php owns this form; we only force a flag.
	if ( ! empty( $_POST ) ) {
		$_POST['rememberme'] = 'forever';
	}
}
add_action( 'login_init', 'rondo_force_remember_me' );

/**
 * Change login logo URL to homepage
 */
function rondo_login_logo_url() {
	return home_url( '/' );
}
add_filter( 'login_headerurl', 'rondo_login_logo_url' );

/**
 * Change login logo title
 */
function rondo_login_logo_title() {
	return get_bloginfo( 'name' );
}
add_filter( 'login_headertext', 'rondo_login_logo_title' );

/**
 * Redirect users to homepage after login
 */
function rondo_login_redirect( $redirect_to, $request, $user ) {
	if ( $user instanceof \WP_User && UserRoles::is_entree( $user->ID ) ) {
		return home_url( '/lidpas-scanner' );
	}
	// WordPress passes the requested destination for both GET and login-form POSTs.
	if ( is_string( $request ) && $request !== '' ) {
		return wp_validate_redirect( $request, home_url( '/' ) );
	}

	// Redirect all users to the homepage
	return home_url( '/' );
}
add_filter( 'login_redirect', 'rondo_login_redirect', 10, 3 );

// Disable admin notifications after password resets; keep user reset emails enabled.
remove_action( 'after_password_reset', 'wp_password_change_notification' );

/**
 * Disable admin color scheme picker for all users
 */
remove_action( 'admin_color_scheme_picker', 'admin_color_scheme_picker' );

/**
 * Modify registration confirmation message to include approval notice
 * Uses gettext filter to intercept WordPress core translation string
 *
 * @param string $translated_text Translated text.
 * @param string $text            Original text.
 * @param string $domain          Text domain.
 * @return string Modified text.
 */
function rondo_registration_message_filter( $translated_text, $text, $domain ) {
	// Only filter on login/registration pages.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checking URL context only.
	$is_register = isset( $_GET['action'] ) && $_GET['action'] === 'register';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checking URL context only.
	$is_confirmed = isset( $_GET['checkemail'] ) && $_GET['checkemail'] === 'registered';

	if ( ! is_admin() && ( $is_register || $is_confirmed ) ) {
		if ( $text === 'Registration confirmation will be emailed to you.' ) {
			return 'Registration confirmation will be emailed to you. Your account is then subject to approval.';
		}
	}
	return $translated_text;
}

/**
 * Change "Register For This Site" to "Register for Rondo Club"
 *
 * @param string $translated_text Translated text.
 * @param string $text            Original text.
 * @param string $domain          Text domain.
 * @return string Modified text.
 */
function rondo_change_register_notice_text( $translated_text, $text, $domain ) {
	if ( $text === 'Register For This Site' ) {
		return 'Register for Rondo Club';
	}
	return $translated_text;
}

/**
 * Change login page titles
 */
function rondo_login_page_titles() {
	?>
	<script>
		(function() {
			// Change page titles based on action
			var urlParams = new URLSearchParams(window.location.search);
			var action = urlParams.get('action');
			
			// Get the main heading (h1 or form title)
			var heading = document.querySelector('#login h1, .login form h1, .login h1');
			if (!heading) {
				// Try to find any heading in the login form
				heading = document.querySelector('.login form label, .login form .title');
			}
			
			// Change title based on page
			if (action === 'register') {
				// Registration page
				var title = document.querySelector('.login form h1, .login h1, #login h1');
				if (title) {
					title.textContent = 'Register for Rondo Club';
				}
				// Also check for any other title elements
				var formTitle = document.querySelector('.login form .title, .login .title');
				if (formTitle) {
					formTitle.textContent = 'Register for Rondo Club';
				}
			} else if (action === 'lostpassword' || action === 'retrievepassword') {
				// Lost password page
				var title = document.querySelector('.login form h1, .login h1, #login h1');
				if (title) {
					title.textContent = 'Lost your password for Rondo Club?';
				}
				var formTitle = document.querySelector('.login form .title, .login .title');
				if (formTitle) {
					formTitle.textContent = 'Lost your password for Rondo Club?';
				}
			} else {
				// Login page (default)
				var title = document.querySelector('.login form h1, .login h1, #login h1');
				if (title && !title.textContent.includes('Register') && !title.textContent.includes('Lost')) {
					title.textContent = 'Log in to Rondo Club';
				}
				var formTitle = document.querySelector('.login form .title, .login .title');
				if (formTitle && !formTitle.textContent.includes('Register') && !formTitle.textContent.includes('Lost')) {
					formTitle.textContent = 'Log in to Rondo Club';
				}
			}

			// Also check for page title in document title
			if (action === 'register') {
				document.title = 'Register for Rondo Club';
			} else if (action === 'lostpassword' || action === 'retrievepassword') {
				document.title = 'Lost your password for Rondo Club?';
			} else {
				document.title = 'Log in to Rondo Club';
			}
		})();
	</script>
	<?php
}
add_action( 'login_footer', 'rondo_login_page_titles' );

/**
 * Debug log rotation - runs daily via WP-Cron
 */
add_action( 'rondo_rotate_debug_log', 'rondo_rotate_debug_log' );
function rondo_rotate_debug_log() {
	$log_dir  = WP_CONTENT_DIR;
	$log_file = $log_dir . '/debug.log';
	$date     = date( 'Y-m-d' );

	// Only rotate if log exists and has content
	if ( file_exists( $log_file ) && filesize( $log_file ) > 0 ) {
		// Rotate current log
		$rotated = $log_dir . '/debug-' . $date . '.log';
		rename( $log_file, $rotated );

		// Create fresh empty log
		touch( $log_file );
		chmod( $log_file, 0644 );

		// Delete logs older than 7 days
		$files = glob( $log_dir . '/debug-*.log' );
		$now   = time();
		foreach ( $files as $file ) {
			if ( $now - filemtime( $file ) > 7 * DAY_IN_SECONDS ) {
				unlink( $file );
			}
		}
	}
}

// Schedule daily rotation if not already scheduled
if ( ! wp_next_scheduled( 'rondo_rotate_debug_log' ) ) {
	wp_schedule_event( strtotime( 'tomorrow midnight' ), 'daily', 'rondo_rotate_debug_log' );
}

/**
 * Warm the anniversary data cache daily at 00:01.
 *
 * Rebuilds the shared transient so the first dashboard load of the day
 * doesn't have to compute anniversary data on the fly.
 */
function rondo_warm_anniversary_cache() {
	$reminders_rest = new \Rondo\REST\Reminders();
	$data           = $reminders_rest->get_upcoming_anniversaries_data( 365, 20 );
	set_transient( 'rondo_anniversaries_365', $data, DAY_IN_SECONDS );
}
add_action( 'rondo_warm_anniversary_cache', 'rondo_warm_anniversary_cache' );

if ( ! wp_next_scheduled( 'rondo_warm_anniversary_cache' ) ) {
	// Schedule for 00:01 local time tomorrow.
	$rondo_tomorrow = new DateTimeImmutable( 'tomorrow 00:01', wp_timezone() );
	wp_schedule_event( $rondo_tomorrow->getTimestamp(), 'daily', 'rondo_warm_anniversary_cache' );
}
