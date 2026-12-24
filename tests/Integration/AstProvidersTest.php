<?php
/**
 * Carrier names read from Advanced Shipment Tracking.
 *
 * The fake follows AST 4.1.1: wc_advanced_shipment_tracking() returns an object
 * whose public "actions" property has get_providers(), an array keyed by slug.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Integration;

use MHMOrderFinder\Integration\AstProviders;
use MHMOrderFinder\Presentation\OrderDetailPresenter;
use WC_Order;
use WP_UnitTestCase;

final class AstProvidersTest extends WP_UnitTestCase {

	public function tear_down(): void {
		unset( $GLOBALS['mhmof_fake_ast'] );
		parent::tear_down();
	}

	/**
	 * @param mixed $providers What get_providers() returns.
	 */
	private static function install_fake_ast( $providers ): void {
		self::install_fake_ast_object(
			(object) array(
				'actions' => new class( $providers ) {
					/** @var mixed */
					private $providers;

					/** @param mixed $providers */
					public function __construct( $providers ) {
						$this->providers = $providers;
					}

					/** @return mixed */
					public function get_providers() {
						return $this->providers;
					}
				},
			)
		);
	}

	/**
	 * @param mixed $ast What wc_advanced_shipment_tracking() returns.
	 */
	private static function install_fake_ast_object( $ast ): void {
		require_once __DIR__ . '/fake-ast.php';
		$GLOBALS['mhmof_fake_ast'] = $ast;
	}

	/**
	 * FIRST on purpose: a function cannot be undefined again, so this must run
	 * before any test loads the fake.
	 *
	 * Turns red if: the label needs AST to be active. Tracking data outlives
	 * the plugin that wrote it.
	 */
	public function test_without_ast_the_slug_is_returned(): void {
		self::assertFalse( function_exists( 'wc_advanced_shipment_tracking' ), 'The fake is already loaded; run this test first.' );
		self::assertSame( 'yurtici-kargo', AstProviders::label( 'yurtici-kargo' ) );
	}

	/**
	 * Turns red if: staff read AST's internal slug instead of the carrier name.
	 */
	public function test_a_known_slug_becomes_the_carrier_name(): void {
		self::install_fake_ast(
			array(
				'dhl'           => array( 'provider_name' => 'DHL' ),
				'yurtici-kargo' => array( 'provider_name' => 'Yurtiçi Kargo' ),
			)
		);

		self::assertSame( 'Yurtiçi Kargo', AstProviders::label( 'yurtici-kargo' ) );
		self::assertSame( 'unknown-carrier', AstProviders::label( 'unknown-carrier' ) );
		self::assertSame( '', AstProviders::label( '' ) );
	}

	/**
	 * Third-party data that may change shape without notice. A PHP warning here
	 * fails the test too: the suite turns warnings into exceptions.
	 *
	 * @dataProvider unusable_provider_lists
	 *
	 * @param mixed $providers What get_providers() returns.
	 */
	public function test_an_unusable_provider_list_falls_back_to_the_slug( $providers ): void {
		self::install_fake_ast( $providers );

		self::assertSame( 'dhl', AstProviders::label( 'dhl' ) );
	}

	/** @return array<string, array{mixed}> */
	public static function unusable_provider_lists(): array {
		return array(
			'null'               => array( null ),
			'false'              => array( false ),
			'empty'              => array( array() ),
			'row is a string'    => array( array( 'dhl' => 'DHL' ) ),
			'row has no name'    => array( array( 'dhl' => array( 'provider_url' => 'https://example.test' ) ) ),
			'name is an array'   => array( array( 'dhl' => array( 'provider_name' => array( 'DHL' ) ) ) ),
			'name is only space' => array( array( 'dhl' => array( 'provider_name' => '  ' ) ) ),
		);
	}

	/**
	 * AST leaves "actions" unset when it stops early, for example beside AST Pro.
	 *
	 * @dataProvider unusable_ast_objects
	 *
	 * @param mixed $ast What wc_advanced_shipment_tracking() returns.
	 */
	public function test_an_unusable_ast_object_falls_back_to_the_slug( $ast ): void {
		self::install_fake_ast_object( $ast );

		self::assertSame( 'dhl', AstProviders::label( 'dhl' ) );
	}

	/** @return array<string, array{mixed}> */
	public static function unusable_ast_objects(): array {
		return array(
			'null'             => array( null ),
			'no actions'       => array( new \stdClass() ),
			'null actions'     => array( (object) array( 'actions' => null ) ),
			'no get_providers' => array( (object) array( 'actions' => new \stdClass() ) ),
		);
	}

	/**
	 * The rows as AST 4.1.1 add_tracking_item() stores them: BOTH provider keys
	 * always exist, and the unused one is an empty string.
	 *
	 * Turns red if: the drawer shows a slug for a known carrier, or loses the
	 * name staff typed for a carrier AST does not know.
	 */
	public function test_the_drawer_shows_the_carrier_name_for_both_kinds_of_row(): void {
		self::install_fake_ast( array( 'yurtici-kargo' => array( 'provider_name' => 'Yurtiçi Kargo' ) ) );

		$order = new WC_Order();
		$order->update_meta_data(
			'_wc_shipment_tracking_items',
			array(
				array(
					'tracking_provider'        => 'yurtici-kargo',
					'custom_tracking_provider' => '',
					'tracking_number'          => '123456789012',
				),
				array(
					'tracking_provider'        => '',
					'custom_tracking_provider' => 'Mahalle Kuryesi',
					'tracking_number'          => 'MK-1',
				),
			)
		);
		$order->save();

		$detail = ( new OrderDetailPresenter() )->present( wc_get_order( $order->get_id() ) );

		self::assertSame( array( 'Yurtiçi Kargo', 'Mahalle Kuryesi' ), array_column( $detail['tracking'], 'provider' ) );
	}

	/**
	 * Turns red if: a typed name goes through the slug table and comes back as
	 * another carrier.
	 */
	public function test_a_typed_carrier_name_is_never_translated(): void {
		self::install_fake_ast( array( 'dhl' => array( 'provider_name' => 'DHL Express' ) ) );

		$order = new WC_Order();
		$order->update_meta_data(
			'_wc_shipment_tracking_items',
			array(
				array(
					'tracking_provider'        => '',
					'custom_tracking_provider' => 'dhl',
					'tracking_number'          => 'X1',
				),
			)
		);
		$order->save();

		$detail = ( new OrderDetailPresenter() )->present( wc_get_order( $order->get_id() ) );

		self::assertSame( 'dhl', $detail['tracking'][0]['provider'] );
	}
}
