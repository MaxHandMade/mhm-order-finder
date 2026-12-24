<?php
/**
 * The text offered to the store owner under Settings -> Privacy -> Policy Guide.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Admin;

use MHMOrderFinder\Admin\PrivacyPolicy;
use MHMOrderFinder\Search\ShadowIndex;
use WP_UnitTestCase;

final class PrivacyPolicyTest extends WP_UnitTestCase {

	/**
	 * Turns red if: the class exists but nothing calls it, or it is called
	 * before admin_init, where WordPress refuses the text.
	 */
	public function test_the_text_is_offered_on_admin_init(): void {
		self::assertSame( 10, has_action( 'admin_init', array( PrivacyPolicy::class, 'add' ) ) );
	}

	/**
	 * Turns red if: WordPress does not receive the text under the plugin's name.
	 */
	public function test_wordpress_receives_the_text(): void {
		set_current_screen( 'dashboard' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';

		if ( 0 === did_action( 'admin_init' ) ) {
			// Only the fact that it ran matters; the real callbacks redirect and send headers.
			$callbacks = $GLOBALS['wp_filter']['admin_init'] ?? null;
			unset( $GLOBALS['wp_filter']['admin_init'] );
			do_action( 'admin_init' );
			$GLOBALS['wp_filter']['admin_init'] = $callbacks;
		}

		PrivacyPolicy::add();

		$property = new \ReflectionProperty( \WP_Privacy_Policy_Content::class, 'policy_content' );
		$ours     = array_values( array_filter( $property->getValue(), static fn( array $entry ): bool => 'MHM Order Finder' === $entry['plugin_name'] ) );

		self::assertCount( 1, $ours );
		self::assertSame( PrivacyPolicy::text(), $ours[0]['policy_text'] );
	}

	/**
	 * Turns red if: the text stops saying what is copied, where it is kept, that
	 * it is not sent anywhere, or when it goes away.
	 */
	public function test_the_text_states_what_is_kept_where_and_until_when(): void {
		$text = wp_strip_all_tags( PrivacyPolicy::text() );

		foreach ( array( 'phone number', 'name', 'company', 'address', 'tracking number', 'your own database', 'not sent', 'erase from an order is replaced', 'do not erase shipment tracking numbers', 'uninstall' ) as $fact ) {
			self::assertStringContainsString( $fact, $text );
		}
	}

	/**
	 * Turns red if: a new shadow field is indexed and the text does not say so.
	 */
	public function test_every_indexed_field_is_covered_by_the_text(): void {
		self::assertSame(
			array( ShadowIndex::META_PHONE, ShadowIndex::META_COMPANY, ShadowIndex::META_NAME, ShadowIndex::META_ADDRESS, ShadowIndex::META_TRACKING, ShadowIndex::META_VERSION ),
			ShadowIndex::all_meta_keys(),
			'The stored fields changed. Update PrivacyPolicy::text(), then this list.'
		);
	}
}
