<?php
/**
 * WordPress admin menu registration and React shell asset enqueueing.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Admin;

use MHMOrderFinder\Rest\OrderSearchController;
use MHMOrderFinder\Search\Backfill;
use MHMOrderFinder\Search\CompanyFieldNotice;
use MHMOrderFinder\Search\SearchService;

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

	/**
	 * Hook WordPress gave the screen; empty until it is registered.
	 */
	private static string $hook_suffix = '';

	public static function hook(): void {
		add_action( 'admin_menu', array( self::class, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	/**
	 * Register the Order Finder screen under WooCommerce, or as its own entry
	 * for staff who do not get the WooCommerce menu (WooCommerce does the same
	 * with its reports, see WC_Admin_Menus::can_view_woocommerce_menu_item()).
	 */
	public static function register_menu(): void {
		$title  = __( 'MHM Order Finder', 'mhm-order-finder' );
		$render = array( self::class, 'render' );

		if ( current_user_can( 'edit_others_shop_orders' ) ) {
			$hook_suffix = add_submenu_page( 'woocommerce', $title, $title, 'edit_shop_orders', self::MENU_SLUG, $render );
		} else {
			$hook_suffix = add_menu_page( $title, $title, 'edit_shop_orders', self::MENU_SLUG, $render, 'dashicons-search', 55.7 );
		}

		// add_submenu_page() answers false when the user may not open the screen.
		self::$hook_suffix = is_string( $hook_suffix ) ? $hook_suffix : '';

		if ( '' !== self::$hook_suffix ) {
			add_action( 'load-' . self::$hook_suffix, array( self::class, 'prepare_notices' ) );
		}
	}

	/**
	 * This screen reports indexing progress itself and keeps the figure current.
	 * The company field notice concerns searching, so it appears only here.
	 */
	public static function prepare_notices(): void {
		remove_action( 'admin_notices', array( Backfill::class, 'render_notice' ) );
		add_action( 'admin_notices', array( CompanyFieldNotice::class, 'render' ) );
	}

	/**
	 * Enqueue ui-core styles, plugin styles, and the React admin bundle ONLY on
	 * the Order Finder screen.
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( '' === self::$hook_suffix || self::$hook_suffix !== $hook_suffix ) {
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
					'pageSize'        => SearchService::PAGE_SIZE,
					'maxTermLength'   => OrderSearchController::MAX_TERM_LENGTH,
					'backfillPending' => Backfill::pending_count(),
				)
			);
		}
	}

	/**
	 * Render the heading and the empty React mount point (zero PII in
	 * server-rendered HTML).
	 *
	 * Core moves admin notices to the `wp-header-end` marker. Heading and marker
	 * stay outside the mount point so that notices never land inside React.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		printf(
			'<div class="wrap mhmui-admin mhmof-wrap"><h1>%s</h1><hr class="wp-header-end"><div id="mhmorderfinder-app" class="mhmof-app"></div></div>',
			esc_html__( 'MHM Order Finder', 'mhm-order-finder' )
		);
	}
}
