<?php
/**
 * One searchable field's contract.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

use InvalidArgumentException;
use MHM\OrderFinder\Security\MaskingPolicy;

/**
 * Value object holding a single searchable field's allowlist definition,
 * visibility policy, and optional external candidate finder.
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

	private string $list_visibility;

	private string $detail_visibility;

	/**
	 * Optional external candidate finder for add-on registered fields.
	 *
	 * Built-in Lite fields leave this null and are queried by OrderRepository.
	 *
	 * @var (callable(string, bool, int): list<Candidate>)|null
	 */
	private $finder;

	/**
	 * @param string                                             $name              Field key, e.g. "phone".
	 * @param int                                                $priority          Lower sorts first (contract §3).
	 * @param int                                                $min_length        Below this, the field produces no query.
	 * @param bool                                               $partial           True for contains-matched text fields.
	 * @param callable(string): string                           $normalizer        Comparison form producer.
	 * @param string                                             $list_visibility   MaskingPolicy::VISIBILITY_* for list surface.
	 * @param string                                             $detail_visibility MaskingPolicy::VISIBILITY_* for detail surface.
	 * @param (callable(string, bool, int): list<Candidate>)|null $finder           Optional candidate finder for extension fields.
	 *
	 * @throws InvalidArgumentException When visibility levels or numeric bounds are invalid.
	 */
	public function __construct(
		string $name,
		int $priority,
		int $min_length,
		bool $partial,
		callable $normalizer,
		string $list_visibility = MaskingPolicy::VISIBILITY_DENY,
		string $detail_visibility = MaskingPolicy::VISIBILITY_DENY,
		?callable $finder = null
	) {
		if ( ! MaskingPolicy::is_valid_list_visibility( $list_visibility ) ) {
			throw new InvalidArgumentException( 'Invalid list visibility level.' );
		}

		if ( ! MaskingPolicy::is_valid_detail_visibility( $detail_visibility ) ) {
			throw new InvalidArgumentException( 'Invalid detail visibility level.' );
		}

		if ( $priority < 1 ) {
			throw new InvalidArgumentException( 'Field priority must be >= 1.' );
		}

		if ( $min_length < 1 ) {
			throw new InvalidArgumentException( 'Field min_length must be >= 1.' );
		}

		$this->name              = $name;
		$this->priority          = $priority;
		$this->min_length        = $min_length;
		$this->partial           = $partial;
		$this->normalizer        = $normalizer;
		$this->list_visibility   = $list_visibility;
		$this->detail_visibility = $detail_visibility;
		$this->finder            = $finder;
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

	public function list_visibility(): string {
		return $this->list_visibility;
	}

	public function detail_visibility(): string {
		return $this->detail_visibility;
	}

	/**
	 * Return the optional external candidate finder callback, or null for
	 * built-in Lite fields handled by OrderRepository.
	 *
	 * @return (callable(string, bool, int): list<Candidate>)|null
	 */
	public function finder(): ?callable {
		return $this->finder;
	}

	public function normalize( string $raw ): string {
		return ( $this->normalizer )( $raw );
	}
}
