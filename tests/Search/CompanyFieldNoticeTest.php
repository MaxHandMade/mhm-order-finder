<?php
/**
 * Tests for the checkout company field prerequisite notice.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Search;

use MHM\OrderFinder\Search\CompanyFieldNotice;
use WP_UnitTestCase;

final class CompanyFieldNoticeTest extends WP_UnitTestCase {

	public function tear_down(): void {
		unset( $_GET['action'], $_GET[ CompanyFieldNotice::DISMISS_NONCE ] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Turns red if: the notice appears when the field is already on, which
	 * trains people to dismiss it.
	 */
	public function test_no_notice_when_the_company_field_is_enabled(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		update_option( 'woocommerce_checkout_company_field', 'optional' );
		self::assertFalse( CompanyFieldNotice::is_needed( $user_id ) );

		update_option( 'woocommerce_checkout_company_field', 'required' );
		self::assertFalse( CompanyFieldNotice::is_needed( $user_id ) );
	}

	public function test_a_notice_is_needed_when_the_company_field_is_hidden(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		update_option( 'woocommerce_checkout_company_field', 'hidden' );
		self::assertTrue( CompanyFieldNotice::is_needed( $user_id ) );

		// WooCommerce defaults to 'hidden' when the option has never been saved.
		delete_option( 'woocommerce_checkout_company_field' );
		self::assertTrue( CompanyFieldNotice::is_needed( $user_id ) );
	}

	public function test_dismissing_the_notice_hides_it_for_that_user_only(): void {
		$user_a = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user_b = self::factory()->user->create( array( 'role' => 'administrator' ) );

		update_option( 'woocommerce_checkout_company_field', 'hidden' );

		self::assertTrue( CompanyFieldNotice::is_needed( $user_a ) );
		self::assertTrue( CompanyFieldNotice::is_needed( $user_b ) );

		CompanyFieldNotice::dismiss( $user_a );

		self::assertFalse( CompanyFieldNotice::is_needed( $user_a ) );
		self::assertTrue( CompanyFieldNotice::is_needed( $user_b ) );
	}

	/**
	 * An unprivileged user (without manage_woocommerce) cannot dismiss the
	 * notice through handle_dismiss(), even with a valid nonce.
	 *
	 * Turns red if: the current_user_can('manage_woocommerce') guard is removed.
	 */
	public function test_handle_dismiss_rejects_unauthorized_user(): void {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		update_option( 'woocommerce_checkout_company_field', 'hidden' );

		$_GET['action']                            = CompanyFieldNotice::DISMISS_ACTION;
		$_GET[ CompanyFieldNotice::DISMISS_NONCE ] = wp_create_nonce( CompanyFieldNotice::DISMISS_ACTION );

		// Trap wp_redirect before exit() can terminate PHPUnit with code 0.
		$forbid_redirect = static function (): string {
			self::fail( 'Unauthorized user triggered wp_safe_redirect() in handle_dismiss().' );
		};

		add_filter( 'wp_redirect', $forbid_redirect, PHP_INT_MAX );

		try {
			CompanyFieldNotice::handle_dismiss();
		} finally {
			remove_filter( 'wp_redirect', $forbid_redirect, PHP_INT_MAX );
		}

		self::assertTrue(
			CompanyFieldNotice::is_needed( $subscriber ),
			'Unauthorized user was allowed to dismiss the company field notice.'
		);
	}

	/**
	 * A privileged user cannot dismiss the notice without a valid nonce.
	 *
	 * Turns red if: the wp_verify_nonce() guard is removed from handle_dismiss().
	 */
	public function test_handle_dismiss_rejects_missing_and_invalid_nonce(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		update_option( 'woocommerce_checkout_company_field', 'hidden' );

		$forbid_redirect = static function (): string {
			self::fail( 'Missing or invalid nonce triggered wp_safe_redirect() in handle_dismiss().' );
		};

		add_filter( 'wp_redirect', $forbid_redirect, PHP_INT_MAX );

		try {
			// Missing nonce.
			$_GET['action'] = CompanyFieldNotice::DISMISS_ACTION;
			unset( $_GET[ CompanyFieldNotice::DISMISS_NONCE ] );
			CompanyFieldNotice::handle_dismiss();
			self::assertTrue(
				CompanyFieldNotice::is_needed( $admin ),
				'handle_dismiss() accepted a request with no nonce.'
			);

			// Invalid nonce.
			$_GET[ CompanyFieldNotice::DISMISS_NONCE ] = 'not-a-valid-nonce';
			CompanyFieldNotice::handle_dismiss();
			self::assertTrue(
				CompanyFieldNotice::is_needed( $admin ),
				'handle_dismiss() accepted a request with an invalid nonce.'
			);
		} finally {
			remove_filter( 'wp_redirect', $forbid_redirect, PHP_INT_MAX );
		}
	}

	/**
	 * An authorized user with a valid nonce dismisses the notice and redirects
	 * with the action and nonce query arguments stripped.
	 */
	public function test_handle_dismiss_accepts_authorized_request_with_valid_nonce(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		update_option( 'woocommerce_checkout_company_field', 'hidden' );

		$_GET['action']                            = CompanyFieldNotice::DISMISS_ACTION;
		$_GET[ CompanyFieldNotice::DISMISS_NONCE ] = wp_create_nonce( CompanyFieldNotice::DISMISS_ACTION );

		$redirected_to = null;
		$intercept     = static function ( string $location ) use ( &$redirected_to ): string {
			$redirected_to = $location;
			throw new \RuntimeException( 'redirect_intercepted' );
		};

		add_filter( 'wp_redirect', $intercept, PHP_INT_MAX );

		try {
			CompanyFieldNotice::handle_dismiss();
			self::fail( 'Expected handle_dismiss() to trigger wp_safe_redirect() for a valid request.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'redirect_intercepted', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $intercept, PHP_INT_MAX );
		}

		self::assertFalse( CompanyFieldNotice::is_needed( $admin ) );
		self::assertIsString( $redirected_to );
		self::assertStringNotContainsString( CompanyFieldNotice::DISMISS_ACTION, $redirected_to );
		self::assertStringNotContainsString( CompanyFieldNotice::DISMISS_NONCE, $redirected_to );
	}
}
