<?php
/**
 * One searchable field's contract.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

/**
 * Value object holding a single searchable field's allowlist definition.
 */
final class Field {

	private string $name;

	private int $priority;

	private int $min_length;

	private bool $partial;

	/**
	 * Comparison form producer.
	 *
	 * @var callable(string): string
	 */
	private $normalizer;

	/**
	 * @param string                   $name       Field key, e.g. "phone".
	 * @param int                      $priority   Lower sorts first (contract §3).
	 * @param int                      $min_length Below this, the field produces no query.
	 * @param bool                     $partial    True for contains-matched text fields.
	 * @param callable(string): string $normalizer Comparison form producer.
	 */
	public function __construct( string $name, int $priority, int $min_length, bool $partial, callable $normalizer ) {
		$this->name       = $name;
		$this->priority   = $priority;
		$this->min_length = $min_length;
		$this->partial    = $partial;
		$this->normalizer = $normalizer;
	}

	public function name(): string {
		return $this->name;
	}

	public function priority(): int {
		return $this->priority;
	}

	public function min_length(): int {
		return $this->min_length;
	}

	public function is_partial(): bool {
		return $this->partial;
	}

	public function normalize( string $raw ): string {
		return ( $this->normalizer )( $raw );
	}
}
