<?php
/**
 * The allowlist of searchable fields, extensible via Seam::SLOT_SEARCH_FIELDS.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Search;

use InvalidArgumentException;
use MHMOrderFinder\Seam;
use MHMOrderFinder\Security\MaskingPolicy;
use MHMUiCore\Seam\SlotRegistry;
use RuntimeException;

/**
 * Holds the seven built-in Lite 1.0 fields in contract priority order and
 * opens Seam::SLOT_SEARCH_FIELDS with fail-closed visibility enforcement
 * (Decision 07, Option 2A).
 *
 * When no add-on fills the slot, fields() returns the exact seven Lite fields
 * unchanged. Any externally registered field MUST declare non-DENY visibility
 * and supply its own candidate finder callable.
 */
final class FieldRegistry {

	/**
	 * Built-in and registered fields keyed by field name.
	 *
	 * @var array<string, Field>
	 */
	private array $fields = array();

	private bool $resolved = false;

	private bool $locked = false;

	public function __construct() {
		$built_ins = array(
			new Field( 'order_number', 1, 1, false, array( Normalizer::class, 'order_number' ), MaskingPolicy::VISIBILITY_ALLOW, MaskingPolicy::VISIBILITY_ALLOW ),
			new Field( 'tracking', 2, 6, false, array( Normalizer::class, 'tracking' ), MaskingPolicy::VISIBILITY_MASK, MaskingPolicy::VISIBILITY_ALLOW ),
			// K-001: a number typed without a prefix is the store's country.
			new Field( 'phone', 3, 6, false, array( self::class, 'normalize_phone' ), MaskingPolicy::VISIBILITY_MASK, MaskingPolicy::VISIBILITY_ALLOW ),
			new Field( 'email', 4, 3, false, array( Normalizer::class, 'email' ), MaskingPolicy::VISIBILITY_MASK, MaskingPolicy::VISIBILITY_ALLOW ),
			new Field( 'name', 5, 3, true, array( Normalizer::class, 'name' ), MaskingPolicy::VISIBILITY_ALLOW, MaskingPolicy::VISIBILITY_ALLOW ),
			new Field( 'company', 6, 3, true, array( Normalizer::class, 'company' ), MaskingPolicy::VISIBILITY_ALLOW, MaskingPolicy::VISIBILITY_ALLOW ),
			new Field( 'address', 7, 3, true, array( Normalizer::class, 'address' ), MaskingPolicy::VISIBILITY_MATCH_ONLY, MaskingPolicy::VISIBILITY_ALLOW ),
		);

		foreach ( $built_ins as $field ) {
			$this->fields[ $field->name() ] = $field;
		}
	}

	/**
	 * Search side of K-001: a number typed without a prefix is the store's.
	 *
	 * A term with no digit cannot be a phone; returning before the country
	 * lookup keeps an invalid term at zero database queries.
	 */
	public static function normalize_phone( string $raw ): string {
		if ( 1 !== preg_match( '/\d/', $raw ) ) {
			return '';
		}

		return Normalizer::phone( $raw, PhoneCountry::for_store() );
	}

	/**
	 * Equivalent spellings of a typed number, normalize_phone()'s value first.
	 *
	 * @return list<string>
	 */
	public static function phone_variants( string $raw ): array {
		if ( 1 !== preg_match( '/\d/', $raw ) ) {
			return array();
		}

		return Normalizer::phone_variants( $raw, PhoneCountry::for_store() );
	}

	/**
	 * Register an additional search field from a Seam::SLOT_SEARCH_FIELDS
	 * callback.
	 *
	 * Fail-closed contract:
	 *   - Cannot be called after the registry has finished resolving.
	 *   - Field name must be a lowercase slug and cannot overwrite an existing field.
	 *   - Visibility must not be DENY on both surfaces.
	 *   - A candidate finder callable is mandatory so unknown fields never fall
	 *     through to OrderRepository.
	 *
	 * @throws RuntimeException         When called after the registry is locked.
	 * @throws InvalidArgumentException When the field violates the extension contract.
	 */
	public function register( Field $field ): void {
		if ( $this->locked ) {
			throw new RuntimeException( 'FieldRegistry is locked and can only be extended inside Seam::SLOT_SEARCH_FIELDS.' );
		}

		$name = $field->name();

		if ( 1 !== preg_match( '/^[a-z][a-z0-9_]{1,49}$/', $name ) ) {
			throw new InvalidArgumentException( 'Search field name must be a lowercase identifier (2-50 chars).' );
		}

		if ( isset( $this->fields[ $name ] ) ) {
			throw new InvalidArgumentException( 'Cannot overwrite an already registered search field.' );
		}

		if (
			MaskingPolicy::VISIBILITY_DENY === $field->list_visibility()
			&& MaskingPolicy::VISIBILITY_DENY === $field->detail_visibility()
		) {
			throw new InvalidArgumentException( 'Registered search fields must declare an explicit non-DENY visibility policy.' );
		}

		if ( null === $field->finder() ) {
			throw new InvalidArgumentException( 'Externally registered search fields must supply a candidate finder callable.' );
		}

		$this->fields[ $name ] = $field;
	}

	/**
	 * Return all allowlisted fields in ascending priority order.
	 *
	 * @return list<Field>
	 */
	public function fields(): array {
		$this->resolve();

		$list = array_values( $this->fields );

		usort(
			$list,
			static fn( Field $a, Field $b ): int => $a->priority() <=> $b->priority()
		);

		return $list;
	}

	public function field( string $name ): ?Field {
		$this->resolve();

		return $this->fields[ $name ] ?? null;
	}

	/**
	 * Dispatch Seam::SLOT_SEARCH_FIELDS once, then lock the registry against
	 * further mutation.
	 */
	private function resolve(): void {
		if ( $this->resolved ) {
			return;
		}

		$this->resolved = true;

		if ( class_exists( SlotRegistry::class ) ) {
			try {
				Seam::registry()->run( Seam::SLOT_SEARCH_FIELDS, $this );
			} finally {
				$this->locked = true;
			}
		} else {
			$this->locked = true;
		}
	}
}
