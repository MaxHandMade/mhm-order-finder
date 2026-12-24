<?php
/**
 * Integration tests for the WooCommerce Order Finder admin page shell.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Admin;

use MHMOrderFinder\Admin\AdminPage;
use MHMOrderFinder\Search\Backfill;
use MHMOrderFinder\Search\CompanyFieldNotice;
use WP_UnitTestCase;

final class AdminPageTest extends WP_UnitTestCase {

	/**
	 * WordPress's own registry of parent-menu hook prefixes, put back after each test.
	 *
	 * @var array<string, string>
	 */
	private array $admin_page_hooks = array();

	/**
	 * Top-level admin menu, put back after each test.
	 *
	 * @var array<int|string, array<int, string>>
	 */
	private array $menu = array();

	public function set_up(): void {
		parent::set_up();
		$this->admin_page_hooks = $GLOBALS['admin_page_hooks'] ?? array();
		$this->menu             = $GLOBALS['menu'] ?? array();
	}

	public function tear_down(): void {
		$GLOBALS['admin_page_hooks'] = $this->admin_page_hooks;
		$GLOBALS['menu']             = $this->menu;
		wp_set_current_user( 0 );
		wp_dequeue_script( AdminPage::SCRIPT_HANDLE );
		wp_dequeue_style( AdminPage::STYLE_HANDLE );
		wp_dequeue_style( 'mhmorderfinder-ui-core-admin' );
		parent::tear_down();
	}

	public function test_assets_are_enqueued_only_on_the_order_finder_screen(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$this->register_under( 'woocommerce' );

		// Unrelated WP admin page must receive zero plugin assets.
		AdminPage::enqueue_assets( 'edit.php' );
		self::assertFalse( wp_script_is( AdminPage::SCRIPT_HANDLE, 'enqueued' ) );
		self::assertFalse( wp_style_is( AdminPage::STYLE_HANDLE, 'enqueued' ) );

		// Our screen receives both the React bundle and stylesheet.
		AdminPage::enqueue_assets( 'woocommerce_page_' . AdminPage::MENU_SLUG );
		self::assertTrue( wp_script_is( AdminPage::SCRIPT_HANDLE, 'enqueued' ) );
		self::assertTrue( wp_style_is( AdminPage::STYLE_HANDLE, 'enqueued' ) );
		self::assertTrue( wp_style_is( 'mhmorderfinder-ui-core-admin', 'enqueued' ) );
	}

	/**
	 * The prefix of the screen's hook comes from the parent menu, not from us.
	 *
	 * Turns red if: the hook is written by hand instead of taken from the
	 * registration, which leaves the screen empty when the parent differs.
	 */
	public function test_assets_follow_the_hook_wordpress_registered(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->register_under( 'renamed-parent' );

		AdminPage::enqueue_assets( 'renamed-parent_page_' . AdminPage::MENU_SLUG );

		self::assertTrue( wp_script_is( AdminPage::SCRIPT_HANDLE, 'enqueued' ) );
	}

	/**
	 * The screen shows indexing progress itself; the site-wide notice would
	 * say the same thing twice.
	 */
	public function test_the_site_wide_indexing_notice_stays_off_this_screen(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->register_under( 'woocommerce' );
		add_action( 'admin_notices', array( Backfill::class, 'render_notice' ) );

		do_action( 'load-woocommerce_page_' . AdminPage::MENU_SLUG );

		self::assertFalse( has_action( 'admin_notices', array( Backfill::class, 'render_notice' ) ) );
	}

	/**
	 * The company field is hidden by default, so almost every shop gets this
	 * notice. On other screens it would interrupt work it has nothing to do with.
	 */
	public function test_the_company_field_notice_appears_only_on_this_screen(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->register_under( 'woocommerce' );
		$notice = array( CompanyFieldNotice::class, 'render' );

		self::assertFalse( has_action( 'admin_notices', $notice ) );

		do_action( 'load-woocommerce_page_' . AdminPage::MENU_SLUG );

		self::assertNotFalse( has_action( 'admin_notices', $notice ) );
	}

	/**
	 * WooCommerce shows its menu only to users who may edit other people's
	 * orders. Under a parent the user cannot see, WordPress answers "The
	 * requested page does not exist" (measured 2026-12-23).
	 */
	public function test_staff_without_the_woocommerce_menu_get_their_own_entry(): void {
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( 'edit_shop_orders' );
		wp_set_current_user( $user->ID );
		$this->register_under( 'woocommerce' );

		self::assertContains( AdminPage::MENU_SLUG, array_column( $GLOBALS['menu'], 2 ) );

		AdminPage::enqueue_assets( 'toplevel_page_' . AdminPage::MENU_SLUG );
		self::assertTrue( wp_script_is( AdminPage::SCRIPT_HANDLE, 'enqueued' ) );
	}

	private function register_under( string $prefix ): void {
		$GLOBALS['admin_page_hooks']['woocommerce'] = $prefix;
		AdminPage::register_menu();
	}

	public function test_unauthorized_user_receives_no_admin_markup_or_assets(): void {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );

		AdminPage::enqueue_assets( 'woocommerce_page_' . AdminPage::MENU_SLUG );
		self::assertFalse( wp_script_is( AdminPage::SCRIPT_HANDLE, 'enqueued' ) );

		ob_start();
		AdminPage::render();
		$html = (string) ob_get_clean();

		self::assertSame( '', $html );
	}

	public function test_render_outputs_clean_mount_point_for_authorized_user(): void {
		$manager = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		wp_set_current_user( $manager );

		ob_start();
		AdminPage::render();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'id="mhmorderfinder-app"', $html );

		// Core moves admin notices next to the heading. Heading and marker are
		// outside the React root, so nothing is ever moved into or out of it.
		self::assertMatchesRegularExpression( '#<h1>[^<]+</h1><hr class="wp-header-end"><div id="mhmorderfinder-app"#', $html );

		// ui-core defines its colours under this class.
		self::assertStringContainsString( 'mhmui-admin', $html );
	}
}
