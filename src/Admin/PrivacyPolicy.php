<?php
/**
 * Suggested text for the site's privacy policy.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Admin;

/**
 * Tells the store owner, under Settings -> Privacy -> Policy Guide, that a
 * second copy of some order details exists.
 *
 * There is no exporter or eraser of our own on purpose: WooCommerce exports the
 * original values, and its eraser saves the order, which rewrites the copy
 * (ShadowIndexTest::test_erasing_an_order_clears_its_shadow).
 */
final class PrivacyPolicy {

	public static function hook(): void {
		add_action( 'admin_init', array( self::class, 'add' ) );
	}

	public static function add(): void {
		wp_add_privacy_policy_content( 'MHM Order Finder', self::text() );
	}

	/**
	 * The policy text. The first two paragraphs are for the store owner only.
	 */
	public static function text(): string {
		return '<p class="privacy-policy-tutorial">'
			. esc_html__( 'To find orders, this plugin keeps a simplified copy of these order details: billing phone number, customer name, company, billing address and city, and shipment tracking number.', 'mhm-order-finder' )
			. ' '
			. esc_html__( 'The copy is stored with the order in your own database and is not sent anywhere.', 'mhm-order-finder' )
			. '</p><p class="privacy-policy-tutorial">'
			. esc_html__( 'The copy follows the order: what the WooCommerce tools erase from an order is replaced in the copy too. They do not erase shipment tracking numbers. When you uninstall the plugin, every copy is deleted.', 'mhm-order-finder' )
			. '</p><p><strong class="privacy-policy-tutorial">'
			. esc_html__( 'Suggested text:', 'mhm-order-finder' )
			. ' </strong>'
			. esc_html__( 'We keep a searchable copy of the contact and delivery details in your order, so that our staff can find it when you contact us. It is kept for as long as the order itself.', 'mhm-order-finder' )
			. '</p>';
	}
}
