<?php
/**
 * One deduplicated order match and every field that matched it.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

/**
 * Carries an order's ID, every matched allowlisted field name, and its
 * canonical SortKey for sorting and keyset pagination.
 */
final class MatchedOrder {

	/**
	 * Matched field keys.
	 *
	 * @var list<string>
	 */
	private array $fields;

	private SortKey $sort_key;

	/**
	 * @param int          $order_id Real WooCommerce order ID.
	 * @param list<string> $fields   Field names that matched.
	 * @param bool         $exact    True if any matched field was exact.
	 * @param int          $priority Best (lowest) field priority across matched fields.
	 * @param int          $created  Order creation Unix timestamp (UTC).
	 */
	public function __construct( int $order_id, array $fields, bool $exact, int $priority, int $created ) {
		$this->fields   = $fields;
		$this->sort_key = new SortKey( $exact, $priority, $created, $order_id );
	}

	public function order_id(): int {
		return $this->sort_key->order_id();
	}

	/**
	 * Return every field name that matched this order.
	 *
	 * @return list<string>
	 */
	public function matched_fields(): array {
		return $this->fields;
	}

	public function is_exact(): bool {
		return $this->sort_key->is_exact();
	}

	public function best_priority(): int {
		return $this->sort_key->priority();
	}

	public function date_created_ts(): int {
		return $this->sort_key->created_ts();
	}

	public function sort_key(): SortKey {
		return $this->sort_key;
	}
}
