<?php
namespace Tests\Wpunit;

use Rondo\Media\MemberMedia;
use Rondo\Media\MemberMediaMigration;
use Rondo\Passes\MembershipPassQr;
use Rondo\REST\Api;
use Rondo\REST\Base;
use Rondo\REST\MembershipPasses;
use Rondo\REST\People;
use Tests\Support\RondoTestCase;

/** URLs in JSON must work as they are; HTML entities break every parameter after the first. */
class RestUrlSanitizationTest extends RondoTestCase {
	private array $attachments = [];

	protected function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->bootRestControllers( [ Api::class, People::class, MembershipPasses::class ] );
	}

	protected function tear_down(): void {
		foreach ( $this->attachments as $id ) {
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	private function sanitize( ?string $url ): string {
		$controller = new class() extends Base {
			public function __construct() {}
			public function register_routes() {}
			public function url( $url ) {
				return $this->sanitize_url( $url );
			}
		};
		return $controller->url( $url );
	}

	/** Private member photo whose original is $width px wide, with real derivatives. */
	private function photo( int $person, int $width ): int {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$file  = wp_upload_dir()['path'] . '/synthetic-' . wp_generate_uuid4() . '.png';
		$image = imagecreatetruecolor( $width, $width );
		imagepng( $image, $file );
		$id = wp_insert_attachment(
			[
				'post_title'     => 'Synthetic portrait',
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
				'post_parent'    => $person,
			],
			$file
		);
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
		$this->attachments[] = $id;
		set_post_thumbnail( $person, $id );
		$this->assertTrue( MemberMediaMigration::migrate( $id ) );
		return $id;
	}

	/** Resolve a photo URL as a browser and MemberMedia::serve() do. */
	private function requested_size( string $url ): string {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return $query['size'] ?? 'full';
	}

	private function listed_thumbnail( string $route, array $params, int $person ): string {
		$request = new \WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$json   = json_decode( wp_json_encode( $response->get_data() ), true );
		$people = array_column( $json['people'], null, 'id' );
		$this->assertArrayHasKey( $person, $people );
		return $people[ $person ]['thumbnail'];
	}

	public function test_url_keeps_literal_ampersands(): void {
		$url = 'https://example.org/?a=1&b=2&size=thumbnail';
		$this->assertSame( $url, $this->sanitize( $url ) );
		$this->assertSame( 'https://example.org/logo-150x150.png', $this->sanitize( 'https://example.org/logo-150x150.png' ) );
		$this->assertSame( '/wp-content/logo.png', $this->sanitize( '/wp-content/logo.png' ) );
		$this->assertSame( '', $this->sanitize( '' ) );
		$this->assertSame( '', $this->sanitize( null ) );
	}

	/** @dataProvider unsafe_urls */
	public function test_unsafe_url_is_rejected( string $url ): void {
		$this->assertSame( '', $this->sanitize( $url ) );
	}

	public static function unsafe_urls(): array {
		return [
			'javascript'         => [ 'javascript:alert(1)' ],
			'mixed case'         => [ ' JaVaScRiPt:alert(1)' ],
			'embedded tab'       => [ "java\tscript:alert(1)" ],
			'entity in protocol' => [ 'javascript&#58;alert(1):x' ],
			'data'               => [ 'data:text/html;base64,PHNjcmlwdD4=' ],
			'vbscript'           => [ 'vbscript:msgbox(1)' ],
		];
	}

	public function test_markup_characters_are_removed(): void {
		$this->assertStringNotContainsString( '"', $this->sanitize( 'https://example.org/"onerror="x' ) );
		$this->assertStringNotContainsString( '<', $this->sanitize( 'https://example.org/<script>' ) );
	}

	public function test_people_list_and_search_request_the_thumbnail(): void {
		$person = $this->createPerson( [ 'post_title' => 'Zwaluwtest Vogel' ], [ 'first_name' => 'Zwaluwtest' ] );
		$id     = $this->photo( $person, 400 );

		foreach (
			[
				$this->listed_thumbnail( '/rondo/v1/people/filtered', [ 'per_page' => 100 ], $person ),
				$this->listed_thumbnail( '/rondo/v1/search', [ 'q' => 'Zwaluwtest' ], $person ),
			] as $url
		) {
			$this->assertSame( MemberMedia::delivery_url( $id, 'thumbnail' ), $url );
			$this->assertSame( 'thumbnail', $this->requested_size( $url ) );
		}
		$this->assertStringEndsWith( '-150x150.png', MemberMedia::file( $id, 'thumbnail' ) );
	}

	public function test_small_original_and_missing_photo_still_work(): void {
		$small = $this->createPerson( [ 'post_title' => 'Klein' ] );
		$none  = $this->createPerson( [ 'post_title' => 'Geen foto' ] );
		$id    = $this->photo( $small, 100 );
		$url   = $this->listed_thumbnail( '/rondo/v1/people/filtered', [ 'per_page' => 100 ], $small );
		$this->assertSame( 'full', $this->requested_size( $url ) );
		$this->assertIsString( MemberMedia::file( $id, $this->requested_size( $url ) ) );
		$this->assertSame( '', $this->listed_thumbnail( '/rondo/v1/people/filtered', [ 'per_page' => 100 ], $none ) );
	}

	public function test_pass_scanner_keeps_the_full_photo_for_identification(): void {
		$person = $this->createPerson( [ 'post_title' => 'Actief lid' ], [ 'type-lid' => 'Bondslid' ] );
		$this->photo( $person, 400 );
		$issued  = ( new MembershipPassQr() )->issue_for_person( $person );
		$request = new \WP_REST_Request( 'POST', '/rondo/v1/membership-passes/verify' );
		$request->set_param( 'token', $issued['token'] );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( 'thumbnail', $this->requested_size( $data['person']['thumbnail'] ) );
		$this->assertSame( 'full', $this->requested_size( $data['person']['photo_thumbnail'] ) );
	}
}
