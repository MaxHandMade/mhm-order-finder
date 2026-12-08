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
}
