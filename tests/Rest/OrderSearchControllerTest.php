<?php
/**
 * End-to-end REST API integration tests covering Phase 0A visibility obligations.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Rest;

use MHM\OrderFinder\Rest\OrderSearchController;
use WC_Order;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

final class OrderSearchControllerTest extends WP_UnitTestCase {

	private const NO_ORDERS_ROLE = 'mhm_test_no_orders';

	private WP_REST_Server $server;

	public function set_up(): void {
		parent::set_up();

		if ( null === get_role( self::NO_ORDERS_ROLE ) ) {
			add_role( self::NO_ORDERS_ROLE, 'No Orders Test Role', array( 'read' => true ) );
		}

		global $wp_rest_server;
		$this->server   = new WP_REST_Server();
		$wp_rest_server = $this->server;

		OrderSearchController::hook();
		do_action( 'rest_api_init', $this->server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;

		wp_set_current_user( 0 );
		remove_role( self::NO_ORDERS_ROLE );
		parent::tear_down();
	}

	/**
	 * Dispatch a REST request and run WordPress's rest_post_dispatch filter
	 * just as WP_REST_Server::serve_request() does on real HTTP calls.
	 */
	private function dispatch_request( WP_REST_Request $request ): \WP_HTTP_Response {
		$response = $this->server->dispatch( $request );

		return apply_filters( 'rest_post_dispatch', rest_ensure_response( $response ), $this->server, $request );
	}

	private function create_sample_order(): WC_Order {
		$order = new WC_Order();
		$order->set_billing_first_name( 'Ayşe' );
		$order->set_billing_last_name( 'Işık' );
		$order->set_billing_company( 'MHMTEST-RestFirma Ltd' );
		$order->set_billing_phone( '0532 123 45 67' );
		$order->set_billing_email( 'ayse.rest@ornek-firma.test' );
		$order->set_billing_address_1( 'Gizli Bulvar No 77' );
		$order->set_billing_city( 'Bursa' );
		$order->set_total( '180.00' );
		$order->set_currency( 'TRY' );
		$order->update_meta_data(
			'_wc_shipment_tracking_items',
			array(
				array(
					'tracking_provider' => 'dhl',
					'tracking_number'   => 'JD01 4600 0107 1234 5678',
				),
			)
		);
		$order->update_meta_data( '_secret_gateway_key', 'SECRET-GATEWAY-SENTINEL-777' );
		$order->save();

		return $order;
	}

	/**
	 * Obligation #7: Search accepts POST body ONLY — GET must be rejected so
	 * PII never appears in URLs or server access logs.
	 */
	public function test_get_search_route_is_not_registered(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$request = new WP_REST_Request( 'GET', '/mhm-order-finder/v1/orders/search' );
		$request->set_param( 'term', '05321234567' );

		$response = $this->server->dispatch( $request );

		self::assertContains( $response->get_status(), array( 404, 405 ) );
	}

	/**
	 * Obligation #1 & #8: Unauthenticated search fails with 401 BEFORE any
	 * order SQL query executes and carries Cache-Control: no-store.
	 *
	 * Turns red if: permission_callback is loosened or queries run before auth.
	 */
	public function test_unauthenticated_search_is_rejected_before_any_order_query(): void {
		$this->create_sample_order();
		wp_set_current_user( 0 );

		$order_queries = array();
		$watch_queries = static function ( string $sql ) use ( &$order_queries ): string {
			if ( false !== stripos( $sql, 'wc_orders' ) || false !== stripos( $sql, 'shop_order' ) ) {
				$order_queries[] = $sql;
			}

			return $sql;
		};

		add_filter( 'query', $watch_queries );

		try {
			$request = new WP_REST_Request( 'POST', '/mhm-order-finder/v1/orders/search' );
			$request->set_body_params( array( 'term' => '0532 123 45 67' ) );
			$response = $this->dispatch_request( $request );
		} finally {
			remove_filter( 'query', $watch_queries );
		}

		self::assertSame( 401, $response->get_status() );
		self::assertSame( array(), $order_queries, 'Unauthenticated request triggered an order query.' );
		self::assertStringContainsString( 'no-store', (string) ( $response->get_headers()['Cache-Control'] ?? '' ) );
	}

	/**
	 * Obligation #3: A valid WordPress REST nonce alone does NOT grant access
	 * when the user lacks order capabilities.
	 */
	public function test_valid_nonce_without_order_capability_is_rejected_with_403(): void {
		$order     = $this->create_sample_order();
		$no_orders = self::factory()->user->create( array( 'role' => self::NO_ORDERS_ROLE ) );
		wp_set_current_user( $no_orders );

		$valid_nonce = wp_create_nonce( 'wp_rest' );
		self::assertNotFalse( wp_verify_nonce( $valid_nonce, 'wp_rest' ) );

		$search_req = new WP_REST_Request( 'POST', '/mhm-order-finder/v1/orders/search' );
		$search_req->set_header( 'X-WP-Nonce', $valid_nonce );
		$search_req->set_body_params( array( 'term' => 'MHMTEST-RestFirma' ) );

		$search_res = $this->dispatch_request( $search_req );
		self::assertSame( 403, $search_res->get_status() );
		self::assertStringContainsString( 'no-store', (string) ( $search_res->get_headers()['Cache-Control'] ?? '' ) );

		$detail_req = new WP_REST_Request( 'GET', '/mhm-order-finder/v1/orders/' . $order->get_id() );
		$detail_req->set_header( 'X-WP-Nonce', $valid_nonce );

		$detail_res = $this->dispatch_request( $detail_req );
		self::assertSame( 403, $detail_res->get_status() );
	}

	/**
	 * Obligations #4, #8, #10: Authorized POST search returns masked rows
	 * without full PII anywhere in the payload, carries Cache-Control: no-store,
	 * and proves negative controls across all seven fields.
	 */
	public function test_authorized_search_returns_masked_rows_no_store_and_proves_filtering(): void {
		$order = $this->create_sample_order();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$positive_terms = array(
			(string) $order->get_id(),
			'JD01-4600-0107-1234-5678',
			'+90 532 123 45 67',
			'ayse.rest@ornek-firma.test',
			'Ayşe Işık',
			'RestFirma',
			'Gizli Bulvar',
		);

		foreach ( $positive_terms as $term ) {
			$req = new WP_REST_Request( 'POST', '/mhm-order-finder/v1/orders/search' );
			$req->set_body_params( array( 'term' => $term ) );
			$res = $this->server->dispatch( $req );

			self::assertSame( 200, $res->get_status(), "Failed for term: {$term}" );
			self::assertStringContainsString( 'no-store', (string) ( $res->get_headers()['Cache-Control'] ?? '' ) );

			$data = $res->get_data();
			$json = (string) wp_json_encode( $data );

			self::assertNotEmpty( $data['rows'], "Expected hit for term: {$term}" );
			self::assertSame( $order->get_id(), $data['rows'][0]['id'] );
			self::assertArrayHasKey( 'ceiling_reached', $data );

			// Full PII MUST NEVER leak in list payloads.
			self::assertStringNotContainsString( '0532 123 45 67', $json );
			self::assertStringNotContainsString( 'ayse.rest@ornek-firma.test', $json );
			self::assertStringNotContainsString( 'JD01 4600 0107 1234 5678', $json );
			self::assertStringNotContainsString( 'Gizli Bulvar', $json );
			self::assertStringNotContainsString( 'SECRET-GATEWAY-SENTINEL-777', $json );
		}

		// Negative control (obligation #10): non-matching term returns zero rows.
		$miss_req = new WP_REST_Request( 'POST', '/mhm-order-finder/v1/orders/search' );
		$miss_req->set_body_params( array( 'term' => 'eslesmeyen-terim-99999@yok.test' ) );
		$miss_res = $this->server->dispatch( $miss_req );

		self::assertSame( 200, $miss_res->get_status() );
		self::assertSame( array(), $miss_res->get_data()['rows'] );
	}

	/**
	 * Empty/short/separator terms return 200 with zero order DB queries;
	 * oversized terms (>200) and invalid cursors return 400 without echoing
	 * the user's search term in the error payload (Obligation #7 + Decision 07 #3).
	 */
	public function test_boundary_terms_and_invalid_cursors_follow_error_contract(): void {
		global $wpdb;

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		foreach ( array( '', '   ', 'ab', '---' ) as $short ) {
			$before = $wpdb->num_queries;
			$req    = new WP_REST_Request( 'POST', '/mhm-order-finder/v1/orders/search' );
			$req->set_body_params( array( 'term' => $short ) );
			$res = $this->server->dispatch( $req );

			self::assertSame( 200, $res->get_status() );
			self::assertSame( $before, $wpdb->num_queries, "Short term '{$short}' hit the database." );
			self::assertSame( array(), $res->get_data()['rows'] );

			// Nothing was searched and nothing was counted, and the response says so:
			// "0 pending" would be a measurement nobody made.
			self::assertTrue( $res->get_data()['meta']['term_too_short'] );
			self::assertNull( $res->get_data()['meta']['backfill_pending'] );
		}

		// Oversized term (>200 chars) returns 400 and NEVER echoes the term.
		$secret_needle = 'SENSITIVE-PHONE-05329998877-';
		$huge_term     = str_repeat( $secret_needle, 10 );
		$long_req      = new WP_REST_Request( 'POST', '/mhm-order-finder/v1/orders/search' );
		$long_req->set_body_params( array( 'term' => $huge_term ) );
		$long_res      = $this->dispatch_request( $long_req );

		self::assertSame( 400, $long_res->get_status() );
		self::assertSame( 'mhmorderfinder_term_too_long', $long_res->get_data()['code'] );
		self::assertStringNotContainsString( $secret_needle, (string) wp_json_encode( $long_res->get_data() ) );
		self::assertStringContainsString( 'no-store', (string) ( $long_res->get_headers()['Cache-Control'] ?? '' ) );

		// Malformed cursor returns 400 without echoing the term.
		$bad_cursor_req = new WP_REST_Request( 'POST', '/mhm-order-finder/v1/orders/search' );
		$bad_cursor_req->set_body_params(
			array(
				'term'   => '05329998877',
				'cursor' => 'not-a-valid-cursor!!!',
			)
		);
		$bad_cursor_res = $this->dispatch_request( $bad_cursor_req );

		self::assertSame( 400, $bad_cursor_res->get_status() );
		self::assertSame( 'mhmorderfinder_invalid_cursor', $bad_cursor_res->get_data()['code'] );
		self::assertStringNotContainsString( '05329998877', (string) wp_json_encode( $bad_cursor_res->get_data() ) );
	}

	/**
	 * Obligation #2 & #5: Object-level read_shop_order denial blocks a
	 * shop_manager from viewing a specific order in BOTH detail (403) and
	 * search results (filtered out), while authorized detail returns the strict
	 * allowlist with no arbitrary meta dump.
	 */
	public function test_detail_enforces_object_level_capability_allowlist_and_404_for_missing_or_refund(): void {
		$allowed = $this->create_sample_order();

		$blocked = new WC_Order();
		$blocked->set_billing_company( 'MHMTEST-RestFirma Ltd' );
		$blocked->save();
		$blocked_id = $blocked->get_id();

		$refund = wc_create_refund(
			array(
				'order_id' => $allowed->get_id(),
				'amount'   => '10.00',
			)
		);
		self::assertNotInstanceOf( \WP_Error::class, $refund );

		$manager = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		wp_set_current_user( $manager );

		$deny_blocked = static function ( array $caps, string $cap, int $user_id, array $args ) use ( $blocked_id ): array {
			unset( $user_id );

			if ( in_array( $cap, array( 'read_shop_order', 'read_post' ), true ) && isset( $args[0] ) && (int) $args[0] === $blocked_id ) {
				return array( 'do_not_allow' );
			}

			return $caps;
		};

		add_filter( 'map_meta_cap', $deny_blocked, 99, 4 );

		try {
			// Detail for blocked order -> 403 even though user has edit_shop_orders.
			$blocked_res = $this->dispatch_request( new WP_REST_Request( 'GET', '/mhm-order-finder/v1/orders/' . $blocked_id ) );
			self::assertSame( 403, $blocked_res->get_status() );
			self::assertStringContainsString( 'no-store', (string) ( $blocked_res->get_headers()['Cache-Control'] ?? '' ) );

			// Search filters out the blocked order while returning the allowed one.
			$search_req = new WP_REST_Request( 'POST', '/mhm-order-finder/v1/orders/search' );
			$search_req->set_body_params( array( 'term' => 'MHMTEST-RestFirma' ) );
			$search_res = $this->server->dispatch( $search_req );

			$returned_ids = array_map(
				static fn( array $r ): int => $r['id'],
				$search_res->get_data()['rows']
			);
			self::assertContains( $allowed->get_id(), $returned_ids );
			self::assertNotContains( $blocked_id, $returned_ids );

			// Detail for allowed order -> 200 with allowlist fields and NO secret meta.
			$ok_res = $this->server->dispatch( new WP_REST_Request( 'GET', '/mhm-order-finder/v1/orders/' . $allowed->get_id() ) );
			self::assertSame( 200, $ok_res->get_status() );
			self::assertStringContainsString( 'no-store', (string) ( $ok_res->get_headers()['Cache-Control'] ?? '' ) );

			$detail = $ok_res->get_data();
			$json   = (string) wp_json_encode( $detail );
			self::assertSame( '0532 123 45 67', $detail['phone'] );
			self::assertSame( 'ayse.rest@ornek-firma.test', $detail['email'] );
			self::assertSame( 'Gizli Bulvar No 77', $detail['billing_address']['address_1'] );
			self::assertStringNotContainsString( 'SECRET-GATEWAY-SENTINEL-777', $json );
			self::assertStringNotContainsString( '_mhmorderfinder_', $json );

			// Non-existent order ID and WC_Order_Refund ID -> 404.
			$missing_res = $this->server->dispatch( new WP_REST_Request( 'GET', '/mhm-order-finder/v1/orders/99999999' ) );
			self::assertSame( 404, $missing_res->get_status() );

			$refund_res = $this->server->dispatch( new WP_REST_Request( 'GET', '/mhm-order-finder/v1/orders/' . $refund->get_id() ) );
			self::assertSame( 404, $refund_res->get_status() );
		} finally {
			remove_filter( 'map_meta_cap', $deny_blocked, 99 );
		}
	}
}
