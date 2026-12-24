<?php
/**
 * Contract tests for Field, FieldRegistry, and Query.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Search;

use MHMOrderFinder\Search\FieldRegistry;
use MHMOrderFinder\Search\Query;
use PHPUnit\Framework\TestCase;

final class QueryTest extends TestCase {

	private function registry(): FieldRegistry {
		return new FieldRegistry();
	}

	/**
	 * The contract's hard boundary: a query that cannot match must not become a
	 * database query at all. Phase 0A measured WooCommerce's native search doing
	 * the opposite - an empty search returned every order.
	 *
	 * Turns red if: empty or whitespace-only terms bypass both the early-exit
	 * empty guard and the letter-or-digit gate and produce field queries.
	 */
	public function test_an_empty_or_whitespace_term_produces_no_field_queries(): void {
		foreach ( array( '', '   ', "\t" ) as $term ) {
			self::assertTrue( Query::for( $term, $this->registry() )->is_empty() );
			self::assertSame( array(), Query::for( $term, $this->registry() )->searchable() );
		}
	}

	/**
	 * A separator-only term normalizes to punctuation, which is not a search.
	 *
	 * Turns red if: the letter-or-digit gate is removed. v1 shipped without it
	 * and '---' produced email and text field queries.
	 */
	public function test_a_separator_only_term_produces_no_field_queries(): void {
		foreach ( array( '---', '()', '  -- ', '...' ) as $term ) {
			self::assertTrue(
				Query::for( $term, $this->registry() )->is_empty(),
				"Separator-only term produced a query: {$term}"
			);
		}
	}

	/**
	 * The phone minimum counts DIGITS, not the "+" the normalizer adds.
	 *
	 * Turns red if: the gate measures strlen of the normalized value, which
	 * makes a 5-digit number pass a 6-digit minimum.
	 */
	public function test_the_phone_minimum_counts_digits_not_the_plus(): void {
		self::assertArrayNotHasKey( 'phone', Query::for( '12345', $this->registry() )->searchable() );
		self::assertArrayHasKey( 'phone', Query::for( '123456', $this->registry() )->searchable() );
	}

	/**
	 * Per-field minimums, from the contract table.
	 *
	 * "ab" is long enough for nothing; "abc" reaches email, name, company and
	 * address (min 3) but not tracking (6), phone (6) or order_number (digits).
	 */
	public function test_each_field_applies_its_own_minimum_length(): void {
		self::assertSame( array(), Query::for( 'ab', $this->registry() )->searchable() );

		$three = Query::for( 'abc', $this->registry() )->searchable();
		self::assertArrayHasKey( 'email', $three );
		self::assertArrayHasKey( 'name', $three );
		self::assertArrayHasKey( 'company', $three );
		self::assertArrayHasKey( 'address', $three );
		self::assertArrayNotHasKey( 'order_number', $three );
		self::assertArrayNotHasKey( 'tracking', $three );
		self::assertArrayNotHasKey( 'phone', $three );

		$one_digit = Query::for( '#7', $this->registry() )->searchable();
		self::assertSame( array( 'order_number' => '7' ), $one_digit );

		$tracking = Query::for( 'JD01-46', $this->registry() )->searchable();
		self::assertSame( 'JD0146', $tracking['tracking'] );
		self::assertArrayNotHasKey( 'phone', $tracking );
	}

	/**
	 * A phone-like digit term reaches phone and tracking with each field's own
	 * normalized form. Written with spaces it is not an order number (S04);
	 * as one run of digits it is.
	 */
	public function test_a_phone_like_term_reaches_numeric_and_tracking_fields(): void {
		$fields = Query::for( '0532 123 45 67', $this->registry() )->searchable();

		self::assertSame( '+905321234567', $fields['phone'] );
		self::assertSame( '05321234567', $fields['tracking'] );
		self::assertArrayNotHasKey( 'order_number', $fields );

		$digits = Query::for( '05321234567', $this->registry() )->searchable();
		self::assertSame( '05321234567', $digits['order_number'] );
		self::assertSame( '+905321234567', $digits['phone'] );
	}

	/**
	 * Turns red if: a field is added to, removed from, or reordered in the
	 * Lite search surface.
	 */
	public function test_the_lite_surface_is_exactly_seven_fields(): void {
		$names = array_map(
			static fn( $field ): string => $field->name(),
			$this->registry()->fields()
		);

		self::assertSame(
			array( 'order_number', 'tracking', 'phone', 'email', 'name', 'company', 'address' ),
			$names,
			'Tax is not in the contract (no candidate); SKU and customer notes are outside 1.0; tracking, name and address were added on 2026-09-06. Adding a field is a contract change.'
		);
	}

	/**
	 * Only name, company and address are partial (`contains`) matches. Every
	 * identifier field (order_number, tracking, phone, email) is exact.
	 */
	public function test_only_the_three_text_fields_match_partially(): void {
		$expected_partial = array( 'name', 'company', 'address' );

		foreach ( $this->registry()->fields() as $field ) {
			self::assertSame(
				in_array( $field->name(), $expected_partial, true ),
				$field->is_partial(),
				$field->name() . ' has the wrong match mode.'
			);
		}
	}

	public function test_field_lookup_returns_the_matching_field_or_null(): void {
		$registry = $this->registry();

		$phone = $registry->field( 'phone' );
		self::assertNotNull( $phone );
		self::assertSame( 3, $phone->priority() );
		self::assertSame( 6, $phone->min_length() );

		self::assertNull( $registry->field( 'tax_number' ) );
	}

	public function test_term_preserves_trimmed_raw_input(): void {
		$query = Query::for( '  #1234  ', $this->registry() );

		self::assertSame( '#1234', $query->term() );
		self::assertFalse( $query->is_empty() );
	}

	/**
	 * Every word is looked for on its own, so "a e" would match almost any order.
	 *
	 * Turns red if: the space counts towards the 3-character minimum.
	 */
	public function test_a_space_does_not_count_towards_the_minimum(): void {
		$registry = new FieldRegistry();

		self::assertSame( array(), array_intersect( array( 'name', 'company', 'address' ), array_keys( Query::for( 'a e', $registry )->searchable() ) ) );
		self::assertArrayHasKey( 'name', Query::for( 'a el', $registry )->searchable() );
	}
}
