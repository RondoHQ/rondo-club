<?php

namespace Tests\Support;

use Mollie\Api\Contracts\HttpAdapterContract;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\PendingRequest;
use Mollie\Api\Http\Response;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Traits\HasDefaultFactories;

/** An in-memory Mollie account that the real SDK talks to. */
class FakeMollie implements HttpAdapterContract {

	use HasDefaultFactories;

	/** @var array<string, array<string, mixed>> Payment links by ID. */
	public array $links = [];

	/** Answer every request with a server error. */
	public bool $down = false;

	/** Route all Mollie traffic of the theme to this account. */
	public static function install(): self {
		$fake = new self();
		add_filter(
			'rondo_mollie_api_client',
			static function () use ( $fake ) {
				$client = new MollieApiClient( $fake );
				$client->setApiKey( 'test_' . str_repeat( 'x', 30 ) );
				return $client;
			}
		);
		return $fake;
	}

	public function add( string $id, string $amount, bool $paid = false ): string {
		$this->links[ $id ] = [
			'resource'    => 'payment-link',
			'mode'        => 'test',
			'id'          => $id,
			'description' => 'Factuur',
			'amount'      => [
				'currency' => 'EUR',
				'value'    => $amount,
			],
			'archived'    => false,
			'paidAt'      => $paid ? '2026-11-12T08:00:00+00:00' : null,
			'_links'      => [ 'paymentLink' => [ 'href' => 'https://paymentlink.mollie.com/' . $id ] ],
		];
		return $id;
	}

	public function pay( string $id ): void {
		$this->links[ $id ]['paidAt'] = '2026-11-12T08:00:00+00:00';
	}

	/** Links that can still be paid. */
	public function payable(): array {
		return array_keys( array_filter( $this->links, static fn( $link ) => ! $link['archived'] && ! $link['paidAt'] ) );
	}

	public function sendRequest( PendingRequest $pending ): Response {
		return new Response( $this->respond( $pending )->createPsrResponse(), $pending->createPsrRequest(), $pending );
	}

	private function respond( PendingRequest $pending ): MockResponse {
		if ( $this->down ) {
			return MockResponse::error( 503, 'Service Unavailable', 'Down' );
		}
		$path = $pending->getUri()->getPath();
		$body = json_decode( (string) $pending->createPsrRequest()->getBody(), true ) ?: [];
		if ( ! preg_match( '#/payment-links(?:/([^/]+))?(/payments)?$#', $path, $match ) ) {
			return MockResponse::notFound();
		}
		$id = $match[1] ?? '';
		if ( $id === '' ) {
			$id                                = $this->add( 'pl_new' . ( count( $this->links ) + 1 ), $body['amount']['value'] );
			$this->links[ $id ]['description'] = $body['description'];
			return MockResponse::created( $this->links[ $id ] );
		}
		if ( ! isset( $this->links[ $id ] ) ) {
			return MockResponse::notFound();
		}
		if ( ! empty( $match[2] ) ) {
			return MockResponse::ok(
				[
					'count'     => 0,
					'_embedded' => [ 'payments' => [] ],
					'_links'    => (object) [],
				]
			);
		}
		if ( $pending->method() === 'PATCH' ) {
			if ( empty( $body['description'] ) ) {
				return MockResponse::unprocessableEntity( 'Description is required.', 'description' );
			}
			$this->links[ $id ]['archived'] = (bool) $body['archived'];
		}
		return MockResponse::ok( $this->links[ $id ] );
	}

	public function version(): ?string {
		return 'fake';
	}
}
