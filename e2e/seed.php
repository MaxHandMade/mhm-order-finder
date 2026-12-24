<?php
/**
 * Test shop: users, store address and invented orders.
 *
 * Run by e2e/setup.sh through `wp eval-file`, which does not accept a
 * strict_types declaration. The same shop is used for the WordPress.org
 * screenshots, so nothing here may be a real person.
 *
 * @package MHMOrderFinder
 */

defined( 'ABSPATH' ) || exit( 1 );

foreach ( array(
	'e2e_manager' => 'shop_manager',
	// Reaches wp-admin, but may not touch orders.
	'e2e_editor'  => 'editor',
) as $login => $user_role ) {
	$user_id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => getenv( 'E2E_PASSWORD' ),
			'user_email'   => $login . '@example.test',
			'role'         => $user_role,
			'display_name' => ucwords( str_replace( '_', ' ', $user_role ) ),
		)
	);

	if ( is_wp_error( $user_id ) ) {
		WP_CLI::error( $user_id );
	}
}

// Turkey, so that a number without a country code is a Turkish one.
update_option( 'woocommerce_default_country', 'TR:TR34' );
update_option( 'woocommerce_currency', 'TRY' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_checkout_company_field', 'optional' );
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );

// No mail server here, and nobody to write to.
add_filter( 'pre_wp_mail', '__return_true' );

/*
 * First name, last name, company, phone, email, street, city, state, status,
 * total, carrier, tracking number.
 */
$rows = array(
	array( 'Ayşe', 'Yılmaz', 'Yılmaz Tekstil', '0532 123 45 67', 'ayse.yilmaz@example.com', 'Bağdat Caddesi 12', 'Kadıköy', 'TR34', 'processing', 1249.90, 'Yurtiçi Kargo', '104512345678' ),
	array( 'Mehmet', 'Demir', '', '0533 555 01 02', 'mehmet.demir@example.com', 'Atatürk Bulvarı 45', 'Çankaya', 'TR06', 'completed', 389.50, 'Aras Kargo', '2210098765432' ),
	array( 'Elif', 'Yılmaz', '', '0535 555 01 03', 'elif.yilmaz@example.com', 'Kordon Boyu 8', 'Konak', 'TR35', 'completed', 742.00, '', '' ),
	array( 'Can', 'Öztürk', 'Öztürk Mobilya', '0536 555 01 04', 'can@ozturkmobilya.example', 'Sanayi Sokak 3', 'Nilüfer', 'TR16', 'on-hold', 5120.00, '', '' ),
	array( 'Zeynep', 'Kaya', '', '0537 555 01 05', 'zeynep.kaya@example.com', 'Lara Yolu 77', 'Muratpaşa', 'TR07', 'refunded', 210.25, '', '' ),
	array( 'Burak', 'Yılmaz', 'Yılmaz Otomotiv', '0538 555 01 06', 'burak@yilmazoto.example', 'Organize Sanayi 21', 'Selçuklu', 'TR42', 'pending', 980.75, '', '' ),
);

foreach ( $rows as $index => $row ) {
	$order = new WC_Order();
	$order->set_billing_first_name( $row[0] );
	$order->set_billing_last_name( $row[1] );
	$order->set_billing_company( $row[2] );
	$order->set_billing_phone( $row[3] );
	$order->set_billing_email( $row[4] );
	$order->set_billing_address_1( $row[5] );
	$order->set_billing_city( $row[6] );
	$order->set_billing_state( $row[7] );
	$order->set_billing_country( 'TR' );
	$order->set_shipping_first_name( $row[0] );
	$order->set_shipping_last_name( $row[1] );
	$order->set_shipping_address_1( $row[5] );
	$order->set_shipping_city( $row[6] );
	$order->set_shipping_state( $row[7] );
	$order->set_shipping_country( 'TR' );
	$order->set_payment_method_title( 'Bank transfer' );
	$order->set_date_created( time() - $index * DAY_IN_SECONDS );

	$item = new WC_Order_Item_Product();
	$item->set_name( 'Sample product' );
	$item->set_quantity( 1 );
	$item->set_subtotal( $row[9] );
	$item->set_total( $row[9] );
	$order->add_item( $item );
	$order->set_total( $row[9] );

	if ( '' !== $row[11] ) {
		// The shape Advanced Shipment Tracking stores for a carrier typed by hand.
		$order->update_meta_data(
			'_wc_shipment_tracking_items',
			array(
				array(
					'tracking_provider'        => '',
					'custom_tracking_provider' => $row[10],
					'tracking_number'          => $row[11],
					'date_shipped'             => time(),
					'tracking_id'              => md5( $row[11] ),
				),
			)
		);
	}

	$order->set_status( $row[8] );
	$order->save();
}

$pending = \MHMOrderFinder\Search\Backfill::pending_count();

if ( 0 !== $pending ) {
	WP_CLI::error( "{$pending} seeded orders are not indexed." );
}

WP_CLI::log( count( $rows ) . ' orders, all indexed.' );
