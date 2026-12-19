<?php
/**
 * Country calling codes for the phone comparison form.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

use WC_Order;

/**
 * Decision K-001 (2026-12-19, product owner): a phone number written without
 * an international prefix belongs to a country - the order's billing country
 * when it is stored, the store's country when it is searched.
 *
 * The codes come from WooCommerce's own table (i18n/phone.php), never from a
 * list kept here. Normalizer stays free of WordPress; this class is the seam.
 */
final class PhoneCountry {

	/**
	 * Calling code for a country, e.g. "+90" for TR; "" when unknown.
	 */
	public static function for_country( string $country ): string {
		$countries = self::countries();

		if ( null === $countries || '' === $country ) {
			return '';
		}

		$code = $countries->get_country_calling_code( strtoupper( $country ) );

		return is_string( $code ) ? $code : '';
	}

	/**
	 * Calling code of the store's base country - the side a search is typed in.
	 */
	public static function for_store(): string {
		$countries = self::countries();

		if ( null === $countries ) {
			return '';
		}

		return self::for_country( (string) $countries->get_base_country() );
	}

	/**
	 * Calling code of the order's billing country, the store's when it has none.
	 *
	 * Read in 'edit' context: a display filter on the getter must not decide
	 * what is stored for search.
	 */
	public static function for_order( WC_Order $order ): string {
		$country = (string) $order->get_billing_country( 'edit' );

		return '' !== $country ? self::for_country( $country ) : self::for_store();
	}

	private static function countries(): ?\WC_Countries {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$countries = WC()->countries;

		return $countries instanceof \WC_Countries ? $countries : null;
	}
}
