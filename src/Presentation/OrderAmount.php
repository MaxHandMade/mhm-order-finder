<?php
/**
 * Order total as text, in the store's own price format.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Presentation;

use WC_Order;

/**
 * Shared by the list and the detail presenter so both surfaces show the same
 * amount the same way.
 */
final class OrderAmount {

	/**
	 * Plain text: wc_price() returns markup and entities, and React prints
	 * both literally.
	 */
	public static function total( WC_Order $order ): string {
		$markup = wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) );

		return trim( html_entity_decode( wp_strip_all_tags( $markup ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
