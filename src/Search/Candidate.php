<?php
/**
 * Lightweight search candidate carrying order ID and creation timestamp.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

/**
 * Value object returned by OrderRepository so ResultSorter can sort without
 * hydrating every candidate via wc_get_order().
 */
final class Candidate {

	private int $order_id;

	private int $created_ts;

	public function __construct( int $order_id, int $created_ts ) {
		$this->order_id   = $order_id;
		$this->created_ts = $created_ts;
	}

	public function order_id(): int {
		return $this->order_id;
	}

	public function created_ts(): int {
		return $this->created_ts;
	}
}
