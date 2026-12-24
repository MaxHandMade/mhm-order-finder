<?php
/**
 * Admin notice explaining the WooCommerce checkout company field prerequisite.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Search;

/**
 * WooCommerce defaults woocommerce_checkout_company_field to 'hidden', which
 * means customers cannot enter a company name and company search runs over
 * empty data unless the store enables the field.
 *
 * This plugin deliberately does NOT alter checkout settings without permission.
 * Instead, it informs store managers and lets each user dismiss the notice if
 * the store intentionally does not collect company names.
 */
final class CompanyFieldNotice {

	public const DISMISS_META_KEY = '_mhmorderfinder_dismissed_company_notice';

	public const DISMISS_ACTION = 'mhmorderfinder_dismiss_company_notice';

	public const DISMISS_NONCE = '_mhmorderfinder_nonce';

	/**
	 * Only the dismiss action: AdminPage shows the notice on its own screen.
	 */
	public static function hook(): void {
		add_action( 'admin_init', array( self::class, 'handle_dismiss' ) );
	}

	/**
	 * Determine whether the notice should be shown to the given (or current) user.
	 */
	public static function is_needed( ?int $user_id = null ): bool {
		$setting = (string) get_option( 'woocommerce_checkout_company_field', 'hidden' );

		if ( 'hidden' !== $setting ) {
			return false;
		}

		$resolved_user_id = null !== $user_id ? $user_id : get_current_user_id();

		if ( $resolved_user_id > 0 && '1' === (string) get_user_meta( $resolved_user_id, self::DISMISS_META_KEY, true ) ) {
			return false;
		}

		return true;
	}

	public static function dismiss( int $user_id ): void {
		if ( $user_id > 0 ) {
			update_user_meta( $user_id, self::DISMISS_META_KEY, '1' );
		}
	}

	/**
	 * Handle the per-user dismiss action with capability and nonce checks.
	 */
	public static function handle_dismiss(): void {
		if ( ! isset( $_GET['action'] ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_GET['action'] ) );

		if ( self::DISMISS_ACTION !== $action ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$nonce = isset( $_GET[ self::DISMISS_NONCE ] )
			? sanitize_text_field( wp_unslash( $_GET[ self::DISMISS_NONCE ] ) )
			: '';

		if ( ! wp_verify_nonce( $nonce, self::DISMISS_ACTION ) ) {
			return;
		}

		self::dismiss( get_current_user_id() );

		wp_safe_redirect( remove_query_arg( array( 'action', self::DISMISS_NONCE ) ) );
		exit;
	}

	/**
	 * Render the informational admin notice when needed.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::is_needed() ) {
			return;
		}

		$dismiss_url = wp_nonce_url(
			add_query_arg( 'action', self::DISMISS_ACTION ),
			self::DISMISS_ACTION,
			self::DISMISS_NONCE
		);

		printf(
			'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__(
				'To search orders by company name, enable the Company Name field in WooCommerce checkout settings. While it is hidden, customers cannot enter a company name and most existing orders will have this field empty.',
				'mhm-order-finder'
			),
			esc_url( $dismiss_url ),
			esc_html__( 'Dismiss', 'mhm-order-finder' )
		);
	}
}
