<?php
/**
 * The allowlist of searchable fields.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

/**
 * Exactly seven fields, in contract priority order.
 *
 * Lite does not let an administrator name arbitrary meta keys. Tax is absent
 * (no verifiable third-party candidate); SKU and customer notes are outside
 * Lite 1.0. Adding a field here is a contract change, not a setting.
 *
 * This registry is deliberately CLOSED in Phase 1B: Seam::SLOT_SEARCH_FIELDS is
 * declared, but dispatching it belongs to Phase 1C alongside the visibility and
 * masking contract (docs/faz-1/03-field-registry-is-closed-in-1b.md).
 */
final class FieldRegistry {

	/**
	 * Return all allowlisted Lite fields in priority order.
	 *
	 * @return list<Field>
	 */
	public function fields(): array {
		return array(
			new Field( 'order_number', 1, 1, false, array( Normalizer::class, 'order_number' ) ),
			new Field( 'tracking', 2, 6, false, array( Normalizer::class, 'tracking' ) ),
			new Field( 'phone', 3, 6, false, array( Normalizer::class, 'phone' ) ),
			new Field( 'email', 4, 3, false, array( Normalizer::class, 'email' ) ),
			new Field( 'name', 5, 3, true, array( Normalizer::class, 'name' ) ),
			new Field( 'company', 6, 3, true, array( Normalizer::class, 'company' ) ),
			new Field( 'address', 7, 3, true, array( Normalizer::class, 'address' ) ),
		);
	}

	public function field( string $name ): ?Field {
		foreach ( $this->fields() as $field ) {
			if ( $field->name() === $name ) {
				return $field;
			}
		}

		return null;
	}
}
