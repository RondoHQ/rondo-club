<?php
/**
 * Apple Wallet membership pass generation.
 */

namespace Rondo\Passes;

use PKPass\PKPass;
use Rondo\Config\ClubConfig;
use Rondo\Config\FinanceConfig;
use Rondo\Data\PrivateCredentialStorage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MembershipPassApple {

	const LEGACY_OPTION_CERT_PATH = 'rondo_membership_pass_apple_cert_path';

	/**
	 * Check whether minimum Apple pass config exists.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return class_exists( PKPass::class )
			&& $this->get_cert_path() !== ''
			&& $this->get_cert_password() !== ''
			&& $this->get_pass_type_identifier() !== ''
			&& $this->get_team_identifier() !== '';
	}

	/** Return a safe health summary for the configured signing certificate. */
	public function get_certificate_status(): array {
		$result    = [
			'configured'     => $this->is_configured(),
			'status'         => 'missing',
			'expires_at'     => null,
			'days_remaining' => null,
		];
		$cert_path = $this->get_cert_path();
		if ( ! class_exists( PKPass::class ) || $cert_path === '' || ! file_exists( $cert_path ) || $this->get_cert_password() === '' ) {
			return $result;
		}

		try {
			$pass   = new PKPass( $cert_path, $this->get_cert_password() );
			$method = new \ReflectionMethod( PKPass::class, 'readP12' );
			$method->setAccessible( true );
			$certs   = $method->invoke( $pass );
			$parsed  = is_array( $certs ) && isset( $certs['cert'] ) ? openssl_x509_parse( $certs['cert'] ) : false;
			$expires = is_array( $parsed ) ? (int) ( $parsed['validTo_time_t'] ?? 0 ) : 0;
			if ( $expires <= 0 ) {
				$result['status'] = 'unreadable';
				return $result;
			}

			$days_remaining           = (int) floor( ( $expires - time() ) / DAY_IN_SECONDS );
			$result['expires_at']     = gmdate( DATE_ATOM, $expires );
			$result['days_remaining'] = $days_remaining;
			$result['status']         = $days_remaining < 0 ? 'expired' : ( $days_remaining <= 45 ? 'expires_soon' : 'valid' );
			return $result;
		} catch ( \Throwable $error ) {
			$result['status'] = 'unreadable';
			return $result;
		}
	}

	/**
	 * Generate Apple Wallet pass for person.
	 *
	 * @param int   $person_id Person ID.
	 * @param array $options Generation options.
	 * @return array|\WP_Error
	 */
	public function generate_for_person( int $person_id, array $options = [] ) {
		if ( ! class_exists( PKPass::class ) ) {
			return new \WP_Error( 'membership_pass_apple_library_missing', 'Apple pass library ontbreekt (pkpass/pkpass niet geïnstalleerd).' );
		}

		$post = get_post( $person_id );
		if ( ! $post || $post->post_type !== 'person' ) {
			return new \WP_Error( 'membership_pass_person_not_found', 'Persoon niet gevonden.' );
		}

		$knvb_id        = (string) \Rondo\Fields\Fields::get_for_post( $person_id, 'knvb_id' );
		$requested_tier = sanitize_key( (string) ( $options['member_tier'] ?? '' ) );
		$member_tier    = MembershipPassService::resolve_person_member_tier( $person_id, $requested_tier );
		if ( $member_tier === '' ) {
			return new \WP_Error( 'membership_pass_ineligible_member', 'Dit lidtype komt niet in aanmerking voor een ledenpas.' );
		}

		$is_sponsor           = $member_tier === 'sponsor';
		$sponsor_pass_variant = $is_sponsor ? MembershipPassService::get_sponsor_pass_variant( $person_id ) : '';
		$member_label         = $is_sponsor
			? 'Sponsor'
			: ( $member_tier === 'verenigingslid' ? 'Verenigingslid' : 'Bondslid' );

		$cert_path = $this->get_cert_path();
		if ( $cert_path === '' || ! file_exists( $cert_path ) ) {
			return new \WP_Error( 'membership_pass_apple_cert_missing', 'Apple pas-certificaat niet gevonden op de server.' );
		}

		$qr_service = new MembershipPassQr();
		$qr_result  = $qr_service->issue_for_person( $person_id, [ 'member_tier' => $member_tier ] );
		if ( is_wp_error( $qr_result ) ) {
			return $qr_result;
		}

		$person_name       = $this->get_person_full_name( $person_id );
		$details           = $this->get_pass_work_details( $person_id, (string) ( $options['work'] ?? '' ) );
		$team_name         = $details['teams'] !== '' ? $details['teams'] : '-';
		$functions         = $details['functions'] !== '' ? $details['functions'] : '-';
		$company_name      = $is_sponsor
			? MembershipPassService::get_sponsor_company_name( $person_id )
			: trim( (string) \Rondo\Fields\Fields::get_for_post( $person_id, 'company_name' ) );
		$organization_name = $this->get_organization_name();
		$card_title        = $this->get_card_title( $organization_name, $member_tier, $sponsor_pass_variant );
		$card_fields       = $this->get_card_fields( $member_tier, $team_name, $functions, $company_name, $knvb_id );
		$serial            = 'person-' . $person_id;
		if ( $details['selection'] !== '' ) {
			$serial .= '-' . substr( hash( 'sha256', $details['selection'] ), 0, 12 );
		}

		$pass_data = [
			'formatVersion'      => 1,
			'passTypeIdentifier' => $this->get_pass_type_identifier(),
			'serialNumber'       => $serial,
			'teamIdentifier'     => $this->get_team_identifier(),
			'organizationName'   => $card_title,
			'description'        => $this->get_pass_description( $organization_name, $is_sponsor ),
			'logoText'           => $card_title,
			'foregroundColor'    => $is_sponsor ? 'rgb(17,24,39)' : 'rgb(255,255,255)',
			'labelColor'         => $is_sponsor ? 'rgb(55,65,81)' : 'rgb(255,255,255)',
			'backgroundColor'    => $this->get_background_color( $member_tier ),
			'generic'            => [
				'primaryFields'   => [
					[
						'key'   => 'member_name',
						'label' => strtoupper( $member_label ),
						'value' => $person_name,
					],
				],
				'secondaryFields' => $card_fields['secondary'],
				'auxiliaryFields' => $card_fields['auxiliary'],
			],
			'barcode'            => [
				'format'          => 'PKBarcodeFormatQR',
				'message'         => $qr_result['token'],
				'messageEncoding' => 'iso-8859-1',
			],
		];

		$pass = new PKPass( $cert_path, $this->get_cert_password() );

		try {
			$pass->setData( $pass_data );
			$this->add_default_images( $pass, $person_id, $member_tier, $sponsor_pass_variant );
			$binary = $pass->create( false );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'membership_pass_apple_generate_failed', 'Genereren van Apple pass mislukt: ' . $e->getMessage() );
		}

		if ( ! is_string( $binary ) || $binary === '' ) {
			return new \WP_Error( 'membership_pass_apple_generate_failed', 'Genereren van Apple pass mislukt: lege output.' );
		}

		return [
			'filename' => 'rondo-' . ( $is_sponsor ? 'toegangspas' : 'lidpas' ) . '-' . $person_id . '.pkpass',
			'content'  => $binary,
		];
	}

	public function generate_for_ticket( array $data ): string {
		if ( ! $this->is_configured() ) {
			return '';
		}
		try {
			$pass = new PKPass( $this->get_cert_path(), $this->get_cert_password() );
			$pass->setData(
				[
					'formatVersion'      => 1,
					'passTypeIdentifier' => $this->get_pass_type_identifier(),
					'teamIdentifier'     => $this->get_team_identifier(),
					'organizationName'   => $this->get_organization_name(),
					'logoText'           => $this->get_organization_name(),
					'foregroundColor'    => 'rgb(255,255,255)',
					'labelColor'         => 'rgb(255,255,255)',
					'backgroundColor'    => $this->get_background_color(),
				] + $data
			);
			$this->add_default_images( $pass, 0 );
			return (string) $pass->create( false );
		} catch ( \Throwable $error ) {
			return '';
		}
	}

	/** Generate an Apple Wallet pass for one reusable guest slot. */
	public function generate_for_guest( int $guest_pass_id ) {
		if ( ! class_exists( PKPass::class ) ) {
			return new \WP_Error( 'membership_pass_apple_library_missing', 'Apple pass library ontbreekt (pkpass/pkpass niet geïnstalleerd).' );
		}

		$guest_service = new GuestPassService();
		$guest         = $guest_service->get_pass_data( $guest_pass_id );
		if ( $guest === null || $guest['status'] !== 'active' || ! $guest_service->is_eligible_pass( $guest ) ) {
			return new \WP_Error( 'rondo_guest_pass_unavailable', 'Deze gastpas is niet beschikbaar.' );
		}

		$cert_path = $this->get_cert_path();
		if ( $cert_path === '' || ! file_exists( $cert_path ) ) {
			return new \WP_Error( 'membership_pass_apple_cert_missing', 'Apple pas-certificaat niet gevonden op de server.' );
		}

		$qr_result = ( new MembershipPassQr() )->issue_for_guest( $guest_pass_id );
		if ( is_wp_error( $qr_result ) ) {
			return $qr_result;
		}

		$organization_name = $this->get_organization_name();
		$pass_data         = [
			'formatVersion'      => 1,
			'passTypeIdentifier' => $this->get_pass_type_identifier(),
			'serialNumber'       => 'guest-pass-' . $guest_pass_id,
			'teamIdentifier'     => $this->get_team_identifier(),
			'organizationName'   => $organization_name,
			'description'        => $organization_name . ' gastpas',
			'logoText'           => $organization_name,
			'foregroundColor'    => 'rgb(255,255,255)',
			'labelColor'         => 'rgb(255,255,255)',
			'backgroundColor'    => $this->get_background_color(),
			'generic'            => [
				'primaryFields'   => [
					[
						'key'   => 'guest_name',
						'label' => 'GAST',
						'value' => $guest['guest_name'],
					],
				],
				'secondaryFields' => [
					[
						'key'   => 'host_name',
						'label' => 'GAST VAN',
						'value' => $guest['sponsor_name'] ?: $guest['host_name'],
					],
				],
				'auxiliaryFields' => [
					[
						'key'   => 'valid_for',
						'label' => 'GELDIG VOOR',
						'value' => $guest['valid_for'],
					],
				],
			],
			'barcode'            => [
				'format'          => 'PKBarcodeFormatQR',
				'message'         => $qr_result['token'],
				'messageEncoding' => 'iso-8859-1',
			],
		];

		$pass = new PKPass( $cert_path, $this->get_cert_password() );
		try {
			$pass->setData( $pass_data );
			$this->add_default_images( $pass, 0 );
			$binary = $pass->create( false );
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'rondo_guest_pass_apple_failed', 'Genereren van Apple gastpas mislukt: ' . $error->getMessage() );
		}

		if ( ! is_string( $binary ) || $binary === '' ) {
			return new \WP_Error( 'rondo_guest_pass_apple_failed', 'Genereren van Apple gastpas mislukt: lege output.' );
		}

		return [
			'filename' => 'rondo-gastpas-' . $guest_pass_id . '.pkpass',
			'content'  => $binary,
		];
	}

	/**
	 * Add pass image assets.
	 *
	 * @param PKPass $pass Pass instance.
	 * @param int    $person_id Person ID.
	 * @param string $member_tier Resolved pass tier.
	 * @param string $sponsor_pass_variant Sponsor pass variant.
	 */
	private function add_default_images( PKPass $pass, int $person_id, string $member_tier = '', string $sponsor_pass_variant = '' ) {
		$theme_dir = get_template_directory();
		$default   = $theme_dir . '/public/icons/apple-touch-icon-180x180.png';
		$logo_path = $this->get_logo_image_path( $member_tier, $sponsor_pass_variant );

		$thumbnail_path = $person_id > 0 ? $this->get_person_photo_path( $person_id ) : '';

		$default_bytes = $this->read_file_bytes( $default );
		$logo_bytes    = $this->read_file_bytes( $logo_path );

		if ( $default_bytes !== null ) {
			$pass->addFileContent( $default_bytes, 'icon.png' );
			$pass->addFileContent( $default_bytes, 'icon@2x.png' );
		}
		if ( $logo_bytes !== null ) {
			$pass->addFileContent( $logo_bytes, 'logo.png' );
			$pass->addFileContent( $logo_bytes, 'logo@2x.png' );
		}

		if ( $thumbnail_path !== '' ) {
			$thumbnail_bytes = $this->read_file_bytes( $thumbnail_path );
			if ( $thumbnail_bytes !== null ) {
				$pass->addFileContent( $thumbnail_bytes, 'thumbnail.png' );
				$pass->addFileContent( $thumbnail_bytes, 'thumbnail@2x.png' );
			}
		}
	}

	/**
	 * Resolve the local logo path for a pass tier.
	 *
	 * @param string $member_tier Resolved pass tier.
	 * @param string $sponsor_pass_variant Sponsor pass variant.
	 * @return string
	 */
	private function get_logo_image_path( string $member_tier = '', string $sponsor_pass_variant = '' ): string {
		$theme_dir = get_template_directory();
		$default   = $theme_dir . '/public/icons/apple-touch-icon-180x180.png';
		$config    = new FinanceConfig();

		if ( $member_tier === 'sponsor' && $sponsor_pass_variant === MembershipPassService::SPONSOR_PASS_VARIANT_BUSINESSCLUB ) {
			$logo_id = $config->get_businessclub_logo_id();
			if ( $logo_id > 0 ) {
				$path = get_attached_file( $logo_id );
				if ( is_string( $path ) && file_exists( $path ) ) {
					return $path;
				}
			}

			$businessclub_logo = $theme_dir . '/public/icons/businessclub-awc-logo.png';
			if ( file_exists( $businessclub_logo ) ) {
				return $businessclub_logo;
			}
		}

		$logo_id = $config->get_club_logo_id();
		if ( $logo_id > 0 ) {
			$path = get_attached_file( $logo_id );
			if ( is_string( $path ) && file_exists( $path ) ) {
				return $path;
			}
		}

		return $default;
	}

	/**
	 * Resolve local person photo path.
	 *
	 * @param int $person_id Person ID.
	 * @return string
	 */
	private function get_person_photo_path( int $person_id ): string {
		$thumb_id = get_post_thumbnail_id( $person_id );
		if ( ! $thumb_id ) {
			return '';
		}

		$path = get_attached_file( $thumb_id );
		if ( ! is_string( $path ) || ! file_exists( $path ) ) {
			return '';
		}

		return $path;
	}

	/**
	 * Read file bytes.
	 *
	 * @param string $path File path.
	 * @return string|null
	 */
	private function read_file_bytes( string $path ): ?string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$contents = @file_get_contents( $path );
		if ( ! is_string( $contents ) || $contents === '' ) {
			return null;
		}
		return $contents;
	}

	/**
	 * Resolve full person name with infix.
	 *
	 * @param int $person_id Person ID.
	 * @return string
	 */
	private function get_person_full_name( int $person_id ): string {
		$first_name = (string) \Rondo\Fields\Fields::get_for_post( $person_id, 'first_name' );
		$infix      = (string) \Rondo\Fields\Fields::get_for_post( $person_id, 'infix' );
		$last_name  = (string) \Rondo\Fields\Fields::get_for_post( $person_id, 'last_name' );

		$name = trim( preg_replace( '/\s+/', ' ', $first_name . ' ' . $infix . ' ' . $last_name ) );
		return $name !== '' ? $name : trim( (string) \Rondo\Fields\Fields::get_for_post( $person_id, 'company_name' ) );
	}

	/**
	 * Get selectable current work options for a person.
	 *
	 * @param int $person_id Person ID.
	 * @return array<int,array{key:string,label:string,team:string,function:string}>
	 */
	public function get_work_options_for_person( int $person_id ): array {
		return $this->build_current_work_entries( $person_id );
	}

	/**
	 * Resolve current teams and functions from work history.
	 *
	 * @param int $person_id Person ID.
	 * @return array{teams:string,functions:string,selection:string}
	 */
	private function get_current_work_details( int $person_id ): array {
		return $this->get_pass_work_details( $person_id, '' );
	}

	/**
	 * Resolve current work details for pass, optionally narrowed to one selection.
	 *
	 * @param int    $person_id Person ID.
	 * @param string $selected_key Selected work option key.
	 * @return array{teams:string,functions:string,selection:string}
	 */
	private function get_pass_work_details( int $person_id, string $selected_key ): array {
		$entries = $this->build_current_work_entries( $person_id );
		if ( $selected_key !== '' ) {
			foreach ( $entries as $entry ) {
				if ( hash_equals( $entry['key'], $selected_key ) ) {
					return [
						'teams'     => $entry['team'],
						'functions' => $entry['function'],
						'selection' => $entry['key'],
					];
				}
			}
		}

		$teams = [];
		$roles = [];
		foreach ( $entries as $entry ) {
			if ( $entry['team'] !== '' ) {
				$teams[ $entry['team'] ] = true;
			}
			if ( $entry['function'] !== '' ) {
				$roles[ $entry['function'] ] = true;
			}
		}

		return [
			'teams'     => implode( ' • ', array_keys( $teams ) ),
			'functions' => implode( ' • ', array_keys( $roles ) ),
			'selection' => '',
		];
	}

	/**
	 * Build active work entries for pass selection.
	 *
	 * @param int $person_id Person ID.
	 * @return array<int,array{key:string,label:string,team:string,function:string}>
	 */
	private function build_current_work_entries( int $person_id ): array {
		$work_history = \Rondo\Fields\Fields::get_for_post( $person_id, 'work_history' );
		if ( ! is_array( $work_history ) ) {
			return [];
		}

		$entries = [];

		foreach ( $work_history as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$is_current = ! empty( $entry['is_current'] );
			if ( ! $is_current ) {
				continue;
			}

			$job_title = isset( $entry['job_title'] ) ? trim( (string) $entry['job_title'] ) : '';
			$team_name = '';
			$team_id   = isset( $entry['team'] ) ? (int) $entry['team'] : 0;
			if ( $team_id > 0 ) {
				$title = get_the_title( $team_id );
				if ( is_string( $title ) && $title !== '' ) {
					$team_name = $this->normalize_team_name( $title );
				}
			}

			if ( $team_name === '' && $job_title === '' ) {
				continue;
			}

			$key_raw = $team_id . '|' . $team_name . '|' . $job_title;
			$key     = substr( hash( 'sha256', $key_raw ), 0, 16 );
			$label   = $team_name;
			if ( $job_title !== '' ) {
				$label = $label !== '' ? $label . ' — ' . $job_title : $job_title;
			}

			$entries[ $key ] = [
				'key'      => $key,
				'label'    => $label,
				'team'     => $team_name,
				'function' => $job_title,
			];
		}

		return array_values( $entries );
	}

	/**
	 * Normalize team names for wallet card readability.
	 *
	 * @param string $team_name Team title.
	 * @return string
	 */
	private function normalize_team_name( string $team_name ): string {
		if ( strtolower( $team_name ) === 'verenigingsbreed' ) {
			return 'Vereniging';
		}
		return $team_name;
	}

	/**
	 * Get configured certificate path.
	 *
	 * @return string
	 */
	private function get_cert_path(): string {
		$private_path = PrivateCredentialStorage::temporary_path( PrivateCredentialStorage::APPLE );
		if ( $private_path !== '' ) {
			return $private_path;
		}

		$config        = new FinanceConfig();
		$attachment_id = $config->get_membership_pass_apple_cert_attachment_id();
		if ( $attachment_id > 0 ) {
			$path = get_attached_file( $attachment_id );
			if ( is_string( $path ) && file_exists( $path ) ) {
				return $path;
			}
		}

		$legacy_path = (string) get_option( self::LEGACY_OPTION_CERT_PATH, '' );
		if ( $legacy_path !== '' ) {
			return $legacy_path;
		}
		return defined( 'RONDO_MEMBERSHIP_PASS_APPLE_CERT_PATH' ) ? (string) RONDO_MEMBERSHIP_PASS_APPLE_CERT_PATH : '';
	}

	/**
	 * Get configured certificate password.
	 *
	 * @return string
	 */
	private function get_cert_password(): string {
		$config = new FinanceConfig();
		$value  = $config->get_membership_pass_apple_cert_password();
		if ( $value !== '' ) {
			return $value;
		}
		return defined( 'RONDO_MEMBERSHIP_PASS_APPLE_CERT_PASSWORD' ) ? (string) RONDO_MEMBERSHIP_PASS_APPLE_CERT_PASSWORD : '';
	}

	/**
	 * Get configured pass type identifier.
	 *
	 * @return string
	 */
	private function get_pass_type_identifier(): string {
		$config = new FinanceConfig();
		$value  = $config->get_membership_pass_apple_pass_type_identifier();
		if ( $value !== '' ) {
			return $value;
		}
		return defined( 'RONDO_MEMBERSHIP_PASS_APPLE_PASS_TYPE_IDENTIFIER' ) ? (string) RONDO_MEMBERSHIP_PASS_APPLE_PASS_TYPE_IDENTIFIER : '';
	}

	/**
	 * Get configured Apple team identifier.
	 *
	 * @return string
	 */
	private function get_team_identifier(): string {
		$config = new FinanceConfig();
		$value  = $config->get_membership_pass_apple_team_identifier();
		if ( $value !== '' ) {
			return $value;
		}
		return defined( 'RONDO_MEMBERSHIP_PASS_APPLE_TEAM_IDENTIFIER' ) ? (string) RONDO_MEMBERSHIP_PASS_APPLE_TEAM_IDENTIFIER : '';
	}

	/**
	 * Get organization display name.
	 *
	 * @return string
	 */
	private function get_organization_name(): string {
		$config = new FinanceConfig();
		$name   = $config->get_membership_pass_apple_organization_name();
		if ( $name === '' ) {
			$name = $config->get_display_name();
		}
		return $name !== '' ? $name : get_bloginfo( 'name' );
	}

	/**
	 * Resolve the title shown at the top of the pass.
	 *
	 * @param string $organization_name Configured organization name.
	 * @param string $member_tier Resolved pass tier.
	 * @param string $sponsor_pass_variant Sponsor pass variant.
	 * @return string
	 */
	private function get_card_title( string $organization_name, string $member_tier, string $sponsor_pass_variant = '' ): string {
		if ( $member_tier !== 'sponsor' ) {
			return $organization_name;
		}

		return $sponsor_pass_variant === MembershipPassService::SPONSOR_PASS_VARIANT_AWC_SPONSOR
			? ClubConfig::get_sponsor_role_labels( ClubConfig::get_club_name() ?: $organization_name )['awc_sponsor']
			: ClubConfig::get_sponsor_role_labels( ClubConfig::get_club_name() ?: $organization_name )['businessclub'];
	}

	/**
	 * Resolve the Apple Wallet pass description.
	 *
	 * @param string $organization_name Configured organization name.
	 * @param bool   $is_sponsor Whether this is a sponsor pass.
	 * @return string
	 */
	private function get_pass_description( string $organization_name, bool $is_sponsor ): string {
		return $is_sponsor ? 'Rondo toegangspas' : $organization_name . ' lidmaatschapspas';
	}

	/**
	 * Build the detail fields for the Apple pass.
	 *
	 * @param string $member_tier Resolved pass tier.
	 * @param string $team_name Team label.
	 * @param string $functions Functions label.
	 * @param string $company_name Company name.
	 * @param string $knvb_id KNVB ID.
	 * @return array{secondary: array<int, array<string, string>>, auxiliary: array<int, array<string, string>>}
	 */
	private function get_card_fields( string $member_tier, string $team_name, string $functions, string $company_name, string $knvb_id ): array {
		$secondary = [
			[
				'key'   => $member_tier === 'sponsor' ? 'company' : 'team',
				'label' => $member_tier === 'sponsor' ? 'BEDRIJF' : 'TEAMS',
				'value' => $member_tier === 'sponsor' ? ( $company_name !== '' ? $company_name : '-' ) : $team_name,
			],
		];

		$auxiliary = [];
		if ( $member_tier !== 'sponsor' ) {
			$auxiliary[] = [
				'key'   => 'functions',
				'label' => 'FUNCTIES',
				'value' => $functions,
			];
		}
		if ( $member_tier === 'bondslid' && $knvb_id !== '' ) {
			$auxiliary[] = [
				'key'   => 'knvb_id',
				'label' => 'KNVB ID',
				'value' => $knvb_id,
			];
		}

		return [
			'secondary' => $secondary,
			'auxiliary' => $auxiliary,
		];
	}

	/**
	 * Resolve pass background color.
	 *
	 * @return string
	 */
	private function get_background_color( string $member_tier = '' ): string {
		$hex = ltrim( MembershipPassService::get_background_color_hex( $member_tier ), '#' );
		$r   = hexdec( substr( $hex, 0, 2 ) );
		$g   = hexdec( substr( $hex, 2, 2 ) );
		$b   = hexdec( substr( $hex, 4, 2 ) );

		return sprintf( 'rgb(%d,%d,%d)', $r, $g, $b );
	}
}
