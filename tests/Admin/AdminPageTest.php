<?php
/**
 * Integration tests for the WooCommerce Order Finder admin page shell.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Admin;

use MHM\OrderFinder\Admin\AdminPage;
use WP_UnitTestCase;

final class AdminPageTest extends WP_UnitTestCase {

	public function tear_down(): void {
		wp_set_current_user( 0 );
		wp_dequeue_script( AdminPage::SCRIPT_HANDLE );
		wp_dequeue_style( AdminPage::STYLE_HANDLE );
		wp_dequeue_style( 'mhmorderfinder-ui-core-admin' );
		parent::tear_down();
	}

	public function test_assets_are_enqueued_only_on_the_order_finder_screen(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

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
	}
}
