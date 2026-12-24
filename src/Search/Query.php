<?php
/**
 * One user search term, resolved against the field allowlist.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Search;

/**
 * THE GATE IS HERE, BEFORE ANY DATABASE WORK.
 *
 * The contract says a term that cannot match must produce no order query at
 * all - and Phase 0A measured WooCommerce's native search doing the opposite,
 * returning every order for an empty term. A field whose normalized value has
 * no letter/digit or is shorter than its minimum simply does not appear in
 * searchable().
 */
final class Query {

	private string $term;

	/**
	 * Field name => normalized comparison value.
	 *
	 * @var array<string, string>
	 */
	private array $searchable;

	/**
	 * @param string                $term       Trimmed raw user input.
	 * @param array<string, string> $searchable Field name => normalized value.
	 */
	private function __construct( string $term, array $searchable ) {
		$this->term       = $term;
		$this->searchable = $searchable;
	}

	public static function for( string $term, FieldRegistry $registry ): self {
		$trimmed    = trim( $term );
		$searchable = array();

		if ( '' !== $trimmed ) {
			foreach ( $registry->fields() as $field ) {
				$value = $field->normalize( $trimmed );

				// A value with no letter and no digit is punctuation, not a
				// search: '---' normalizes to itself and would otherwise clear
				// a 3-character minimum.
				if ( 1 !== preg_match( '/[\p{L}\p{N}]/u', $value ) ) {
					continue;
				}

				// Phone length counts the digits the user TYPED: the "+" and the
				// country code the normalizer may add (K-001) are not input, and
				// must not lift "12345" over the 6-digit minimum.
				// A partial match looks for each word, so spaces are not input either.
				if ( 'phone' === $field->name() ) {
					$measurable = (string) preg_replace( '/\D+/u', '', $trimmed );
				} else {
					$measurable = $field->is_partial() ? str_replace( ' ', '', $value ) : $value;
				}

				if ( mb_strlen( $measurable, 'UTF-8' ) >= $field->min_length() ) {
					$searchable[ $field->name() ] = $value;
				}
			}
		}

		return new self( $trimmed, $searchable );
	}

	public function term(): string {
		return $this->term;
	}

	/**
	 * Field queries that passed all contract gates.
	 *
	 * @return array<string, string>
	 */
	public function searchable(): array {
		return $this->searchable;
	}

	/**
	 * Every value one field may match: the normalized value first, then, for a
	 * phone, the other spellings of the same number. Empty when the field did
	 * not pass the gates.
	 *
	 * @return list<string>
	 */
	public function values( string $field ): array {
		if ( ! isset( $this->searchable[ $field ] ) ) {
			return array();
		}

		return 'phone' === $field ? FieldRegistry::phone_variants( $this->term ) : array( $this->searchable[ $field ] );
	}

	public function is_empty(): bool {
		return array() === $this->searchable;
	}
}
