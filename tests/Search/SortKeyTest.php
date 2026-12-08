<?php
/**
 * Contract tests for SortKey, MatchedOrder, and ResultSorter.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Search;

use MHM\OrderFinder\Search\Candidate;
use MHM\OrderFinder\Search\FieldRegistry;
use MHM\OrderFinder\Search\ResultSorter;
use MHM\OrderFinder\Search\SortKey;
use PHPUnit\Framework\TestCase;

final class SortKeyTest extends TestCase {

	/**
	 * Exact beats partial EVEN WHEN the partial match has a lower (better)
	 * priority number.
	 *
	 * Without this test, checking exact vs partial on (company=6 vs email=4)
	 * is vacuous because the priority key alone would produce the same order.
	 */
	public function test_exact_beats_partial_even_when_partial_has_better_priority(): void {
		$partial_high_priority = new SortKey( false, 1, 1_900_000_000, 999 );
		$exact_low_priority    = new SortKey( true, 4, 1_000_000_000, 1 );

		self::assertLessThan(
			0,
			SortKey::compare( $exact_low_priority, $partial_high_priority ),
			'An exact match must always sort before a partial match regardless of priority.'
		);
		self::assertGreaterThan(
			0,
			SortKey::compare( $partial_high_priority, $exact_low_priority )
		);
	}

	public function test_compare_breaks_ties_by_priority_then_date_desc_then_id_desc(): void {
		$better_priority = new SortKey( true, 2, 1_000_000_000, 10 );
		$worse_priority  = new SortKey( true, 3, 1_900_000_000, 99 );
		self::assertLessThan( 0, SortKey::compare( $better_priority, $worse_priority ) );

		$newer = new SortKey( true, 3, 1_900_000_000, 10 );
		$older = new SortKey( true, 3, 1_700_000_000, 99 );
		self::assertLessThan( 0, SortKey::compare( $newer, $older ) );

		$higher_id = new SortKey( true, 3, 1_700_000_000, 30 );
		$lower_id  = new SortKey( true, 3, 1_700_000_000, 10 );
		self::assertLessThan( 0, SortKey::compare( $higher_id, $lower_id ) );

		self::assertSame( 0, SortKey::compare( $lower_id, new SortKey( true, 3, 1_700_000_000, 10 ) ) );
	}

	/**
	 * One order matching in three fields appears once, keeping every reason.
	 */
	public function test_an_order_matching_several_fields_appears_once(): void {
		$merged = ResultSorter::merge(
			array(
				'email'   => array( new Candidate( 10, 1_700_000_000 ) ),
				'company' => array( new Candidate( 10, 1_700_000_000 ) ),
				'phone'   => array( new Candidate( 10, 1_700_000_000 ) ),
			),
			new FieldRegistry()
		);

		self::assertCount( 1, $merged );
		self::assertSame( 10, $merged[0]->order_id() );
		self::assertTrue( $merged[0]->is_exact() );
		self::assertSame( 3, $merged[0]->best_priority() );
		self::assertEqualsCanonicalizing(
			array( 'email', 'company', 'phone' ),
			$merged[0]->matched_fields()
		);
	}

	/**
	 * The sort priority of a multi-field match is its HIGHEST (lowest number) field.
	 */
	public function test_a_multi_field_match_sorts_by_its_best_field(): void {
		$merged = ResultSorter::merge(
			array(
				'company' => array(
					new Candidate( 10, 1_700_000_000 ),
					new Candidate( 20, 1_700_000_000 ),
				),
				'phone'   => array(
					new Candidate( 20, 1_700_000_000 ),
				),
			),
			new FieldRegistry()
		);

		// 20 matched phone (exact, priority 3) as well as company (partial, 6), so it outranks 10.
		self::assertSame( 20, $merged[0]->order_id() );
		self::assertSame( 3, $merged[0]->best_priority() );
		self::assertTrue( $merged[0]->is_exact() );

		self::assertSame( 10, $merged[1]->order_id() );
		self::assertSame( 6, $merged[1]->best_priority() );
		self::assertFalse( $merged[1]->is_exact() );
	}

	/**
	 * Newer first, then higher real order ID - the contract's last two keys.
	 */
	public function test_ties_break_by_date_then_by_real_order_id(): void {
		$merged = ResultSorter::merge(
			array(
				'email' => array(
					new Candidate( 10, 1_700_000_000 ),
					new Candidate( 20, 1_900_000_000 ),
					new Candidate( 30, 1_700_000_000 ),
				),
			),
			new FieldRegistry()
		);

		self::assertSame(
			array( 20, 30, 10 ),
			array_map(
				static fn( $m ): int => $m->order_id(),
				$merged
			)
		);
	}

	/**
	 * Turns red if: sorting stops being deterministic.
	 */
	public function test_the_order_is_stable_across_repeated_runs(): void {
		$input = array(
			'email' => array(
				new Candidate( 10, 1 ),
				new Candidate( 20, 1 ),
				new Candidate( 30, 1 ),
				new Candidate( 40, 1 ),
				new Candidate( 50, 1 ),
			),
		);

		$first = array_map(
			static fn( $m ): int => $m->order_id(),
			ResultSorter::merge( $input, new FieldRegistry() )
		);

		self::assertSame( array( 50, 40, 30, 20, 10 ), $first );

		for ( $i = 0; $i < 5; $i++ ) {
			self::assertSame(
				$first,
				array_map(
					static fn( $m ): int => $m->order_id(),
					ResultSorter::merge( $input, new FieldRegistry() )
				)
			);
		}
	}
}
