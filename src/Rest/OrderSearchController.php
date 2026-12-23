<?php
/**
 * REST API controller for read-only order search and authorized order detail.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Rest;

use MHM\OrderFinder\Presentation\OrderDetailPresenter;
use MHM\OrderFinder\Presentation\OrderListPresenter;
use MHM\OrderFinder\Search\Backfill;
use MHM\OrderFinder\Search\Cursor;
use MHM\OrderFinder\Search\FieldRegistry;
use MHM\OrderFinder\Search\Query;
use MHM\OrderFinder\Search\SearchService;
use MHM\OrderFinder\Security\AccessPolicy;
use WC_Order;
use WP_Error;
use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Registers the mhm-order-finder/v1 read-only REST endpoints:
 *   - POST /mhm-order-finder/v1/orders/search  (masked list rows, POST body only)
 *   - GET  /mhm-order-finder/v1/orders/{id}    (object-authorized allowlist detail)
 *
 * Security invariants (PRD 6.4, 10, 12; Decision 07):
 *   - Search accepts POST body ONLY so PII terms never appear in URLs or access logs;
 *     a term in the query string is refused, not ignored, so a caller notices.
 *   - Unauthenticated / unprivileged requests fail before any order query runs.
 *   - Every order returned on list or detail enforces object-level read_shop_order.
 *   - Every success AND error response under this namespace carries Cache-Control: no-store.
 *   - Error payloads never echo the user's search term or sensitive order values.
 */
final class OrderSearchController {

	public const REST_NAMESPACE = 'mhm-order-finder/v1';

	public const MAX_TERM_LENGTH = 200;

	private AccessPolicy $access;

	private FieldRegistry $registry;

	private SearchService $search;

	private OrderListPresenter $list_presenter;

	private OrderDetailPresenter $detail_presenter;

	public function __construct(
		?AccessPolicy $access = null,
		?FieldRegistry $registry = null,
		?SearchService $search = null,
		?OrderListPresenter $list_presenter = null,
		?OrderDetailPresenter $detail_presenter = null
	) {
		$this->access           = null !== $access ? $access : new AccessPolicy();
		$this->registry         = null !== $registry ? $registry : new FieldRegistry();
		$this->search           = null !== $search ? $search : new SearchService( $this->registry );
		$this->list_presenter   = null !== $list_presenter ? $list_presenter : new OrderListPresenter( $this->access );
		$this->detail_presenter = null !== $detail_presenter ? $detail_presenter : new OrderDetailPresenter();
	}

	/**
	 * Wire REST route registration and no-store cache headers.
	 */
	public static function hook(): void {
		add_action( 'rest_api_init', array( self::class, 'register_default_routes' ) );
		add_filter( 'rest_post_dispatch', array( self::class, 'add_no_store_headers' ), 10, 3 );
	}

	/**
	 * Instantiate the default controller and register its REST routes.
	 */
	public static function register_default_routes(): void {
		( new self() )->register_routes();
	}

	/**
	 * Attach Cache-Control: no-store to every response (success or error)
	 * served by this plugin's REST namespace.
	 *
	 * @param WP_HTTP_Response $response Dispatched response.
	 * @param WP_REST_Server   $server   REST server instance.
	 * @param WP_REST_Request  $request  Incoming request.
	 */
	public static function add_no_store_headers( WP_HTTP_Response $response, WP_REST_Server $server, WP_REST_Request $request ): WP_HTTP_Response {
		unset( $server );

		$route = (string) $request->get_route();

		// WordPress matches routes case-insensitively; so must this.
		if ( 0 === stripos( $route, '/' . self::REST_NAMESPACE . '/' ) ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
			$response->header( 'Pragma', 'no-cache' );
		}

		return $response;
	}

	/**
	 * Register the search (POST) and detail (GET) endpoints.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/orders/search',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_search' ),
				'permission_callback' => array( $this, 'check_search_permission' ),
				'args'                => array(
					'term'   => array(
						'required'          => true,
						'validate_callback' => static fn( $value ): bool => is_string( $value ),
					),
					'cursor' => array(
						'required'          => false,
						'default'           => null,
						'validate_callback' => static fn( $value ): bool => null === $value || is_string( $value ),
					),
					'limit'  => array(
						'required'          => false,
						'default'           => SearchService::PAGE_SIZE,
						'validate_callback' => static fn( $value ): bool => is_numeric( $value )
							&& (int) $value >= 1
							&& (int) $value <= SearchService::MAX_PAGE_SIZE,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/orders/(?P<id>[1-9][0-9]*)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_detail' ),
				'permission_callback' => array( $this, 'check_detail_permission' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'validate_callback' => static fn( $value ): bool => is_numeric( $value ) && (int) $value > 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Permission callback for POST /orders/search.
	 *
	 * Runs before any order query executes.
	 *
	 * @return true|WP_Error
	 */
	public function check_search_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'mhmorderfinder_unauthorized',
				__( 'Authentication is required to search orders.', 'mhm-order-finder' ),
				array( 'status' => 401 )
			);
		}

		if ( ! $this->access->can_search() ) {
			return new WP_Error(
				'mhmorderfinder_forbidden',
				__( 'You do not have permission to search orders.', 'mhm-order-finder' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Permission callback for GET /orders/{id}.
	 *
	 * Rejects unauthenticated and generally unprivileged users before any DB
	 * lookup so non-managers cannot probe order ID existence. For managers,
	 * object-level read_shop_order is enforced once the order's existence is
	 * verified in handle_detail() (yielding 404 for non-existent orders and
	 * 403 for existing orders denied by map_meta_cap).
	 *
	 * @return true|WP_Error
	 */
	public function check_detail_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'mhmorderfinder_unauthorized',
				__( 'Authentication is required to view order details.', 'mhm-order-finder' ),
				array( 'status' => 401 )
			);
		}

		if ( ! $this->access->can_search() ) {
			return new WP_Error(
				'mhmorderfinder_forbidden',
				__( 'You do not have permission to view order details.', 'mhm-order-finder' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Handle POST /mhm-order-finder/v1/orders/search.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_search( WP_REST_Request $request ) {
		if ( array_key_exists( 'term', $request->get_query_params() ) ) {
			return new WP_Error(
				'mhmorderfinder_term_in_url',
				__( 'Send the search term in the request body, not in the URL.', 'mhm-order-finder' ),
				array( 'status' => 400 )
			);
		}

		$raw_term = (string) $request->get_param( 'term' );
		$term     = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/u', '', $raw_term ) );

		if ( mb_strlen( $term, 'UTF-8' ) > self::MAX_TERM_LENGTH ) {
			return new WP_Error(
				'mhmorderfinder_term_too_long',
				__( 'Search term exceeds the maximum allowed length.', 'mhm-order-finder' ),
				array( 'status' => 400 )
			);
		}

		$raw_cursor = $request->get_param( 'cursor' );
		$cursor     = is_string( $raw_cursor ) && '' !== $raw_cursor ? $raw_cursor : null;

		if ( null !== $cursor && null === Cursor::parse( $cursor ) ) {
			return new WP_Error(
				'mhmorderfinder_invalid_cursor',
				__( 'The pagination cursor is invalid.', 'mhm-order-finder' ),
				array( 'status' => 400 )
			);
		}

		$limit = (int) $request->get_param( 'limit' );
		if ( $limit < 1 || $limit > SearchService::MAX_PAGE_SIZE ) {
			$limit = SearchService::PAGE_SIZE;
		}

		// Empty, separator-only, or below-minimum terms MUST produce zero DB queries.
		if ( Query::for( $term, $this->registry )->is_empty() ) {
			return self::no_store_response(
				array(
					'rows'            => array(),
					'next_cursor'     => null,
					'has_more'        => false,
					'ceiling_reached' => false,
					'meta'            => array(
						'limit'            => $limit,
						'backfill_pending' => null,
						'term_too_short'   => true,
					),
				),
				200
			);
		}

		$result = $this->search->search(
			$term,
			$cursor,
			$limit,
			fn( int $order_id ): bool => $this->access->can_view_order( $order_id ) && null !== self::find_order( $order_id )
		);

		$rows = array();

		foreach ( $result['rows'] as $match ) {
			$order = self::find_order( $match->order_id() );

			if ( null === $order ) {
				continue;
			}

			$rows[] = $this->list_presenter->present( $order, $match, $this->registry );
		}

		return self::no_store_response(
			array(
				'rows'            => $rows,
				'next_cursor'     => $result['next_cursor'],
				'has_more'        => $result['has_more'],
				'ceiling_reached' => $result['ceiling_reached'],
				'meta'            => array(
					'limit'            => $limit,
					'backfill_pending' => Backfill::pending_count(),
					'term_too_short'   => false,
				),
			),
			200
		);
	}

	/**
	 * Handle GET /mhm-order-finder/v1/orders/{id}.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_detail( WP_REST_Request $request ) {
		// The path decides: get_param() would let ?id= override it.
		$order = self::find_order( absint( $request->get_url_params()['id'] ?? 0 ) );

		if ( null === $order ) {
			return new WP_Error(
				'mhmorderfinder_order_not_found',
				__( 'Order not found.', 'mhm-order-finder' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $this->access->can_view_order( $order->get_id() ) ) {
			return new WP_Error(
				'mhmorderfinder_forbidden',
				__( 'You do not have permission to view this order.', 'mhm-order-finder' ),
				array( 'status' => 403 )
			);
		}

		return self::no_store_response(
			$this->detail_presenter->present( $order ),
			200
		);
	}

	/**
	 * Load an order this plugin may present on either surface.
	 *
	 * The type is checked as well as the class: subscriptions and other order
	 * types extend WC_Order.
	 */
	private static function find_order( int $order_id ): ?WC_Order {
		$order = wc_get_order( $order_id );

		if (
			! $order instanceof WC_Order
			|| 'shop_order' !== $order->get_type()
			|| in_array( $order->get_status(), array( 'trash', 'auto-draft' ), true )
		) {
			return null;
		}

		return $order;
	}

	/**
	 * Build a WP_REST_Response carrying Cache-Control: no-store directly so
	 * even in-process dispatch() calls (not only serve_request()) receive the
	 * no-store directive.
	 *
	 * @param array<string, mixed> $data   Response payload.
	 * @param int                  $status HTTP status code.
	 */
	private static function no_store_response( array $data, int $status ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}
}
