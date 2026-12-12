<?php
/**
 * Uninstall handler.
 *
 * The PRD is explicit: removing the plugin must never delete order or
 * customer data. WooCommerce owns that data; this plugin only adds its own
 * normalized shadow meta keys so search comparisons work identically across
 * HPOS and legacy storage. Anything removed here is strictly plugin-owned.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'mhmorderfinder_uninstall' ) ) {
	/**
	 * Remove plugin-owned normalized shadow meta from both legacy and HPOS tables.
	 */
	function mhmorderfinder_uninstall(): void {
		global $wpdb;

		$shadow_keys = array(
			'_mhmorderfinder_phone',
			'_mhmorderfinder_company',
			'_mhmorderfinder_name',
			'_mhmorderfinder_address',
			'_mhmorderfinder_tracking',
			'_mhmorderfinder_shadow_version',
		);

		foreach ( $shadow_keys as $key ) {
			delete_post_meta_by_key( $key );
		}

		$hpos_meta_table = $wpdb->prefix . 'wc_orders_meta';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall check for HPOS orders meta table; WooCommerce may be inactive at uninstall time.
		$table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos_meta_table ) )
		);

		if ( $table_exists === $hpos_meta_table ) {
			foreach ( $shadow_keys as $key ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of plugin-owned shadow meta rows in HPOS meta table.
				$wpdb->delete(
					$hpos_meta_table,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time uninstall cleanup keyed on indexed meta_key column.
					array( 'meta_key' => $key ),
					array( '%s' )
				);
			}
		}

		wp_clear_scheduled_hook( 'mhmorderfinder_backfill' );
		delete_metadata( 'user', 0, '_mhmorderfinder_dismissed_company_notice', '', true );
	}
}

mhmorderfinder_uninstall();
