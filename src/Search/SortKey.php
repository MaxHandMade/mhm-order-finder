<?php
/**
 * Single source of truth for search result ordering and keyset pagination.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

/**
 * The contract's four-component sort key:
 *   1. Match level (exact before partial)
 *   2. Field priority (ascending: 1 before 7)
 *   3. Order creation timestamp (descending: newer first)
 *   4. Real WooCommerce order ID (descending: higher ID first)
 *
 * Both ResultSorter and Cursor delegate comparison here so sorting and
 * keyset pagination can never drift apart.
 */
final class SortKey {

	private bool $exact;

	private int $priority;

	private int $created;

	private int $order_id;

	public function __construct( bool $exact, int $priority, int $created, int $order_id ) {
		$this->exact    = $exact;
		$this->priority = $priority;
		$this->created  = $created;
		$this->order_id = $order_id;
	}

	public function is_exact(): bool {
		return $this->exact;
	}

	public function priority(): int {
		return $this->priority;
	}

	public function created_ts(): int {
		return $this->created;
	}

	public function order_id(): int {
		return $this->order_id;
	}

	/**
	 * Serialize the four key components in canonical contract order.
	 *
	 * @return array{exact: bool, priority: int, created: int, order_id: int}
	 */
	public function to_array(): array {
		return array(
			'exact'    => $this->exact,
			'priority' => $this->priority,
			'created'  => $this->created,
			'order_id' => $this->order_id,
		);
	}

	/**
	 * Compare two sort keys in contract order (< 0 means $a sorts before $b).
	 */
	public static function compare( self $a, self $b ): int {
		if ( $a->exact !== $b->exact ) {
			return $a->exact ? -1 : 1;
		}

		if ( $a->priority !== $b->priority ) {
			return $a->priority <=> $b->priority;
		}

		if ( $a->created !== $b->created ) {
			return $b->created <=> $a->created;
		}

		return $b->order_id <=> $a->order_id;
	}
}
