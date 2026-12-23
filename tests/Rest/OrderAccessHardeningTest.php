<?php

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Rest;

use MHM\OrderFinder\Rest\OrderSearchController;
use MHM\OrderFinder\Search\Candidate;
use MHM\OrderFinder\Search\Field;
use MHM\OrderFinder\Search\FieldRegistry;
use MHM\OrderFinder\Search\SearchService;
use MHM\OrderFinder\Security\MaskingPolicy;
use WC_Order;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * Regressions from the 2026-12-17 independent audit of access, masking and REST.
 *
 * @package MHM\OrderFinder
 */
final class OrderAccessHardeningTest extends WP_UnitTestCase {

	private const ROUTE = '/mhm-order-finder/v1/orders';

	private WP_REST_Server $server;

	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$this->server   = new WP_REST_Server();
		$wp_rest_server = $this->server;

		OrderSearchController::hook();
		do_action( 'rest_api_init', $this->server );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;

		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function create_order( string $company ): WC_Order {
		$order = new WC_Order();
		$order->set_billing_company( $company );
		$order->set_billing_email( 'ayse@ornek-firma.test' );
		$order->save();

		return $order;
	}

	/**
	 * @param array<string, mixed> $body  JSON body.
	 * @param array<string, mixed> $query URL query parameters.
	 */
	private function search( array $body, array $query = array(), string $route = self::ROUTE . '/search' ): \WP_HTTP_Response {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( (object) $body ) );
		$request->set_query_params( $query );

		return apply_filters( 'rest_post_dispatch', rest_ensure_response( $this->server->dispatch( $request ) ), $this->server, $request );
	}

	/**
	 * The contract keeps search terms out of URLs because URLs reach access
	 * logs. Refusing GET is not enough: get_param() also reads the query string
	 * of a POST.
	 */
	public function test_a_term_in_the_query_string_is_refused_even_on_post(): void {
		$this->create_order( 'MHMTEST-UrlFirma' );

		$only_url = $this->search( array(), array( 'term' => 'ayse@ornek-firma.test' ) );
		self::assertSame( 400, $only_url->get_status() );
		self::assertStringNotContainsString( 'ayse@ornek', (string) wp_json_encode( $only_url->get_data() ) );

		$both = $this->search( array( 'term' => 'MHMTEST-UrlFirma' ), array( 'term' => 'ayse@ornek-firma.test' ) );
		self::assertSame( 400, $both->get_status() );

		self::assertCount( 1, $this->search( array( 'term' => 'MHMTEST-UrlFirma' ) )->get_data()['rows'] );
	}

	/**
	 * WordPress gives the query string priority over the URL path, so ?id=
	 * would answer /orders/1 with order 2.
	 */
	public function test_detail_answers_for_the_order_in_the_path(): void {
		$path  = $this->create_order( 'MHMTEST-YolFirma' );
		$other = $this->create_order( 'MHMTEST-BaskaFirma' );

		$request = new WP_REST_Request( 'GET', self::ROUTE . '/' . $path->get_id() );
		$request->set_query_params( array( 'id' => (string) $other->get_id() ) );

		self::assertSame( $path->get_id(), $this->server->dispatch( $request )->get_data()['id'] );
	}

	/**
	 * REST routes match case-insensitively, so the no-store rule has to as well.
	 */
	public function test_error_responses_are_not_cacheable_on_a_differently_cased_route(): void {
		$response = $this->search( array( 'term' => str_repeat( 'x', 201 ) ), array(), '/MHM-Order-Finder/v1/orders/search' );

		self::assertSame( 400, $response->get_status() );
		self::assertStringContainsString( 'no-store', (string) ( $response->get_headers()['Cache-Control'] ?? '' ) );
	}

	/**
	 * Subscriptions and other order types extend WC_Order; the class check alone
	 * lets them through.
	 */
	public function test_other_order_types_are_neither_listed_nor_opened(): void {
		$order = $this->create_order( 'MHMTEST-AbonelikFirma' );
		$id    = $order->get_id();

		$as_subscription = static function ( string $class_name, string $type, int $order_id ) use ( $id ): string {
			return $order_id === $id ? Fake_Subscription::class : $class_name;
		};

		add_filter( 'woocommerce_order_class', $as_subscription, 10, 3 );

		try {
			wp_cache_flush();
			self::assertInstanceOf( Fake_Subscription::class, wc_get_order( $id ), 'The fixture must really produce another order type.' );

			$detail = $this->server->dispatch( new WP_REST_Request( 'GET', self::ROUTE . '/' . $id ) );
			self::assertSame( 404, $detail->get_status() );
			self::assertSame( array(), $this->search( array( 'term' => 'MHMTEST-AbonelikFirma' ) )->get_data()['rows'] );
		} finally {
			remove_filter( 'woocommerce_order_class', $as_subscription, 10 );
		}
	}

	/**
	 * Object-level checks cost database queries, so a page must not pay for
	 * every candidate behind it.
	 */
	public function test_visibility_is_checked_only_until_the_page_is_full(): void {
		$service = new SearchService( $this->registry_with( MaskingPolicy::VISIBILITY_ALLOW, 50 ) );
		$checked = 0;

		$result = $service->search(
			'mhmtest',
			null,
			5,
			static function ( int $order_id ) use ( &$checked ): bool {
				++$checked;

				return 0 === $order_id % 2;
			}
		);

		self::assertCount( 5, $result['rows'] );
		self::assertTrue( $result['has_more'] );
		self::assertLessThanOrEqual( 12, $checked, 'Six visible rows among alternating candidates need at most twelve checks.' );
	}

	/**
	 * Stopping early must not lose or repeat rows on the following pages.
	 */
	public function test_filtered_pages_cover_every_visible_order_exactly_once(): void {
		$service = new SearchService( $this->registry_with( MaskingPolicy::VISIBILITY_ALLOW, 50 ) );
		$visible = static fn( int $order_id ): bool => 0 === $order_id % 3;
		$seen    = array();
		$cursor  = null;
		$pages   = 0;

		do {
			$page   = $service->search( 'mhmtest', $cursor, 5, $visible );
			$cursor = $page['next_cursor'];
			++$pages;

			foreach ( $page['rows'] as $row ) {
				$seen[] = $row->order_id();
			}
		} while ( null !== $cursor && $pages < 10 );

		self::assertSame( range( 3, 48, 3 ), $seen );
		self::assertSame( 4, $pages );
		self::assertFalse( $page['has_more'] );
	}

	public function test_a_field_denied_on_the_list_is_never_searched(): void {
		$called  = false;
		$service = new SearchService( $this->registry_with( MaskingPolicy::VISIBILITY_DENY, 3, $called ) );

		self::assertSame( array(), $service->search( 'mhmtest' )['rows'] );
		self::assertFalse( $called, 'A denied field must not influence which orders are returned.' );
	}

	/**
	 * @param bool $called Set to true when the field's finder runs.
	 */
	private function registry_with( string $list_visibility, int $count, bool &$called = false ): FieldRegistry {
		$registry = new FieldRegistry();
		$registry->register(
			new Field(
				'custom_ref',
				8,
				3,
				false,
				static fn( string $raw ): string => $raw,
				$list_visibility,
				MaskingPolicy::VISIBILITY_ALLOW,
				static function () use ( $count, &$called ): array {
					$called = true;

					return array_map( static fn( int $i ): Candidate => new Candidate( $i, 1_700_000_000 - $i ), range( 1, $count ) );
				}
			)
		);

		return $registry;
	}

	/**
	 * A filter or a bad import can leave several addresses in one field; only a
	 * single mailbox has a domain that is safe to show.
	 */
	public function test_a_value_holding_more_than_one_address_is_fully_masked(): void {
		foreach ( array( 'a@example.test, b@example.test', 'ayse@example.test veli@ornek.test', '"a@b"@example.test', 'ayse@example.test Gizli Sokak 5', 'ayse@example.test/05321234567', 'x@05321234567', 'x@0532.123.4567', 'ayse@localhost' ) as $raw ) {
			self::assertSame( '••••', MaskingPolicy::email( $raw ), $raw );
		}

		self::assertSame( 'a•••@example.test', MaskingPolicy::email( ' ayse@example.test ' ) );
		self::assertSame( 'a•••@posta.çiçek-evi.com.tr', MaskingPolicy::email( 'ayse@posta.çiçek-evi.com.tr' ) );
	}
}

/**
 * Stand-in for an order type such as a subscription.
 */
final class Fake_Subscription extends WC_Order {

	public function get_type() {
		return 'mhmtest_subscription';
	}
}
