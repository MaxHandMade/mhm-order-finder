<?php
/**
 * WordPress admin menu registration and React shell asset enqueueing.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Admin;

use MHM\OrderFinder\Rest\OrderSearchController;
use MHM\OrderFinder\Search\Backfill;
use MHM\OrderFinder\Search\SearchService;

/**
 * Registers the WooCommerce -> Order Finder admin screen and loads its React
 * bundle strictly on that screen.
 *
 * Security invariant (PRD 6.4, 14; Faz 0A obligation #6):
 *   - Requires `edit_shop_orders` both at menu registration and render time.
 *   - Outputs zero order or customer PII in the initial HTML or localized
 *     script config; all order data flows exclusively through the authenticated
 *     mhm-order-finder/v1 REST endpoints.
 */
final class AdminPage {

	public const MENU_SLUG = 'mhm-order-finder';

	public const SCRIPT_HANDLE = 'mhmorderfinder-order-finder';

	public const STYLE_HANDLE = 'mhmorderfinder-admin';

	public static function hook(): void {
		add_action( 'admin_menu', array( self::class, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	/**
	 * Register the Order Finder screen under WooCommerce.
	 */
	public static function register_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Order Finder', 'mhm-order-finder' ),
			__( 'Order Finder', 'mhm-order-finder' ),
			'edit_shop_orders',
			self::MENU_SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Enqueue ui-core styles, plugin styles, and the React admin bundle ONLY on
	 * the Order Finder screen.
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( 'woocommerce_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$base_url = plugin_dir_url( MHMORDERFINDER_PLUGIN_FILE );

		if ( function_exists( 'mhmuicore_asset_url' ) && function_exists( 'mhmuicore_version' ) ) {
			wp_enqueue_style(
				'mhmorderfinder-ui-core-admin',
				mhmuicore_asset_url( 'react/admin.css' ),
				array(),
				mhmuicore_version()
			);
		}

		wp_enqueue_style(
			self::STYLE_HANDLE,
			$base_url . 'assets/admin/order-finder.css',
			array(),
			MHMORDERFINDER_VERSION
		);

		if ( function_exists( 'mhmuicore_enqueue_react_page' ) ) {
			mhmuicore_enqueue_react_page(
				array(
					'page'          => 'order-finder',
					'base_dir'      => plugin_dir_path( MHMORDERFINDER_PLUGIN_FILE ),
					'base_url'      => $base_url,
					'handle_prefix' => 'mhmorderfinder-',
					'version'       => MHMORDERFINDER_VERSION,
					'text_domain'   => 'mhm-order-finder',
					'build_dir'     => 'assets/admin/',
				)
			);

			wp_localize_script(
				self::SCRIPT_HANDLE,
				'mhmOrderFinderConfig',
				array(
					'restBase'        => '/' . OrderSearchController::REST_NAMESPACE,
					'pageSize'        => SearchService::PAGE_SIZE,
					'maxTermLength'   => OrderSearchController::MAX_TERM_LENGTH,
					'backfillPending' => Backfill::pending_count(),
				)
			);
		}
	}

	/**
	 * Render the empty React mount point (zero PII in server-rendered HTML).
	 */
	public static function render(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		echo '<div class="wrap mhmof-wrap"><div id="mhmorderfinder-app" class="mhmof-app"></div></div>';
	}
}
