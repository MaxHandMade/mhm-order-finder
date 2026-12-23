<?php
/**
 * End-to-end integration tests for SearchService across HPOS and legacy modes.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Search;

use MHMOrderFinder\Search\MatchedOrder;
use MHMOrderFinder\Search\SearchService;
use WC_Order;
use WP_UnitTestCase;

final class SearchServiceTest extends WP_UnitTestCase {

	/**
	 * "Produces no query" is measured via $wpdb->num_queries, not asserted in prose.
	 *
	 * Turns red if: SearchService queries the database before checking Query::is_empty().
	 */
	public function test_an_empty_or_invalid_term_runs_no_database_query(): void {
		global $wpdb;

		$service = new SearchService();

		foreach ( array( '', '   ', "\t", '---', '()', 'ab' ) as $term ) {
			$before = $wpdb->num_queries;
			$result = $service->search( $term );

			self::assertSame( $before, $wpdb->num_queries, "Term '{$term}' reached the database." );
			self::assertSame( array(), $result['rows'] );
			self::assertNull( $result['next_cursor'] );
			self::assertFalse( $result['has_more'] );
		}
	}

	/**
	 * Two pages must neither repeat NOR SKIP.
	 *
	 * 30 orders sharing a company term, created on DIFFERENT days so the date
	 * key is genuinely exercised across the page boundary.
	 */
	public function test_two_pages_cover_every_row_exactly_once(): void {
		$expected_ids = array();

		for ( $i = 1; $i <= 30; $i++ ) {
			$order = new WC_Order();
			$order->set_billing_company( 'MHMTEST-Sayfali Ltd' );
			$order->set_date_created( sprintf( '2026-05-%02d 10:00:00', $i ) );
			$order->save();
			$expected_ids[] = $order->get_id();
		}

		$service = new SearchService();

		$first  = $service->search( 'MHMTEST-Sayfali' );
		$second = $service->search( 'MHMTEST-Sayfali', $first['next_cursor'] );

		$ids_1 = array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $first['rows'] );
		$ids_2 = array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $second['rows'] );

		self::assertCount( 25, $ids_1 );
		self::assertTrue( $first['has_more'] );
		self::assertNotNull( $first['next_cursor'] );

		self::assertCount( 5, $ids_2 );
		self::assertFalse( $second['has_more'] );
		self::assertNull( $second['next_cursor'] );

		self::assertSame( array(), array_values( array_intersect( $ids_1, $ids_2 ) ), 'A row appeared twice across pages.' );

		$combined = array_merge( $ids_1, $ids_2 );
		self::assertCount( 30, array_unique( $combined ), 'A row was skipped across pages.' );
		self::assertSame( array_reverse( $expected_ids ), $combined, 'Orders must be sorted newest day to oldest day.' );
	}

	/**
	 * When a brand-new order arrives while the user is reading page 1, keyset
	 * pagination must not repeat the last row of page 1 onto page 2.
	 */
	public function test_new_order_arriving_between_pages_causes_no_duplicate(): void {
		for ( $i = 1; $i <= 28; $i++ ) {
			$order = new WC_Order();
			$order->set_billing_company( 'MHMTEST-Hareketli Ltd' );
			$order->set_date_created( sprintf( '2026-04-%02d 12:00:00', $i ) );
			$order->save();
		}

		$service = new SearchService();
		$page_1  = $service->search( 'MHMTEST-Hareketli' );
		$ids_1   = array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $page_1['rows'] );

		// A newer order arrives after page 1 is rendered.
		$late = new WC_Order();
		$late->set_billing_company( 'MHMTEST-Hareketli Ltd' );
		$late->set_date_created( '2026-04-30 12:00:00' );
		$late->save();

		$page_2 = $service->search( 'MHMTEST-Hareketli', $page_1['next_cursor'] );
		$ids_2  = array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $page_2['rows'] );

		self::assertSame( array(), array_values( array_intersect( $ids_1, $ids_2 ) ), 'Keyset pagination repeated a row when a new order arrived.' );
		self::assertCount( 3, $ids_2 );
	}

	/**
	 * End-to-end search merges multiple fields, deduplicates, and ranks exact
	 * matches ahead of partial ones across Turkish spellings.
	 */
	public function test_multi_field_search_dedupes_and_ranks_exact_before_partial(): void {
		$exact_email = new WC_Order();
		$exact_email->set_billing_email( 'mhmtest-ortak@example.test' );
		$exact_email->set_billing_company( 'MHMTEST-ORTAK@EXAMPLE.TEST Ltd' );
		$exact_email->set_date_created( '2026-01-01 10:00:00' );
		$exact_email->save();

		$partial_company = new WC_Order();
		$partial_company->set_billing_company( 'Info mhmtest-ortak@example.test Group' );
		$partial_company->set_date_created( '2026-09-01 10:00:00' );
		$partial_company->save();

		$result = ( new SearchService() )->search( 'MHMTEST-ORTAK@EXAMPLE.TEST' );

		self::assertCount( 2, $result['rows'] );
		self::assertSame( $exact_email->get_id(), $result['rows'][0]->order_id() );
		self::assertTrue( $result['rows'][0]->is_exact() );
		self::assertEqualsCanonicalizing(
			array( 'email', 'company' ),
			$result['rows'][0]->matched_fields()
		);

		self::assertSame( $partial_company->get_id(), $result['rows'][1]->order_id() );
		self::assertFalse( $result['rows'][1]->is_exact() );
	}

	/**
	 * Gate-level top-k preservation check: capping candidates at a ceiling
	 * still returns the exact same first page as an uncapped query because
	 * ORDER BY runs before LIMIT.
	 */
	public function test_candidate_ceiling_preserves_exact_top_k_first_page(): void {
		for ( $i = 1; $i <= 35; $i++ ) {
			$order = new WC_Order();
			$order->set_billing_company( 'MHMTEST-TopK Ltd' );
			$order->set_date_created( gmdate( 'Y-m-d H:i:s', 1_770_000_000 + ( $i * 3600 ) ) );
			$order->save();
		}

		$capped   = ( new SearchService( null, null, 30 ) )->search( 'MHMTEST-TopK' );
		$uncapped = ( new SearchService( null, null, 200 ) )->search( 'MHMTEST-TopK' );

		$capped_ids   = array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $capped['rows'] );
		$uncapped_ids = array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $uncapped['rows'] );

		self::assertCount( SearchService::PAGE_SIZE, $capped_ids );
		self::assertSame( $uncapped_ids, $capped_ids, 'Candidate ceiling altered the top-25 page.' );
		self::assertSame( 1000, SearchService::CANDIDATE_CEILING );
	}

	public function test_malformed_cursor_returns_empty_result(): void {
		$order = new WC_Order();
		$order->set_billing_company( 'MHMTEST-CursorCheck' );
		$order->save();

		$result = ( new SearchService() )->search( 'MHMTEST-CursorCheck', 'not-a-valid-cursor' );

		self::assertSame( array(), $result['rows'] );
		self::assertNull( $result['next_cursor'] );
		self::assertFalse( $result['has_more'] );
		self::assertFalse( $result['ceiling_reached'] );
	}

	/**
	 * Decision 07 #1: SearchService reports ceiling_reached=true whenever any
	 * field hits the candidate ceiling, and false when below it.
	 *
	 * Turns red if: ceiling_reached is hardcoded to false.
	 */
	public function test_ceiling_reached_flag_reflects_candidate_truncation(): void {
		for ( $i = 1; $i <= 5; $i++ ) {
			$order = new WC_Order();
			$order->set_billing_company( 'MHMTEST-CeilingFlag Ltd' );
			$order->set_date_created( gmdate( 'Y-m-d H:i:s', 1_771_000_000 + ( $i * 3600 ) ) );
			$order->save();
		}

		$truncated = ( new SearchService( null, null, 3 ) )->search( 'MHMTEST-CeilingFlag' );
		self::assertTrue( $truncated['ceiling_reached'] );
		self::assertCount( 3, $truncated['rows'] );

		$complete = ( new SearchService( null, null, 20 ) )->search( 'MHMTEST-CeilingFlag' );
		self::assertFalse( $complete['ceiling_reached'] );
		self::assertCount( 5, $complete['rows'] );
	}

	/**
	 * Object-level access filtering runs before page slicing so denied orders
	 * never leak, page size stays full, and pagination remains stable.
	 */
	public function test_can_view_predicate_filters_unauthorized_orders_without_breaking_pagination(): void {
		$ids = array();

		for ( $i = 1; $i <= 5; $i++ ) {
			$order = new WC_Order();
			$order->set_billing_company( 'MHMTEST-CanView Ltd' );
			$order->set_date_created( gmdate( 'Y-m-d H:i:s', 1_772_000_000 + ( $i * 3600 ) ) );
			$order->save();
			$ids[] = $order->get_id();
		}

		// Deny the 2nd newest order ($ids[3]).
		$denied_id = $ids[3];
		$can_view  = static fn( int $order_id ): bool => $order_id !== $denied_id;
		$service   = new SearchService();

		$page_1 = $service->search( 'MHMTEST-CanView', null, 2, $can_view );
		$page_2 = $service->search( 'MHMTEST-CanView', $page_1['next_cursor'], 2, $can_view );

		$seen = array_merge(
			array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $page_1['rows'] ),
			array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $page_2['rows'] )
		);

		self::assertCount( 2, $page_1['rows'] );
		self::assertTrue( $page_1['has_more'] );
		self::assertCount( 2, $page_2['rows'] );
		self::assertFalse( $page_2['has_more'] );
		self::assertNotContains( $denied_id, $seen );
		self::assertSame( array( $ids[4], $ids[2], $ids[1], $ids[0] ), $seen );
	}

	/**
	 * One subscriber, two ways of writing the number (Phase 2, G2). Measured
	 * 2026-12-24: none of these pairs found each other.
	 *
	 * Turns red if: only the canonical spelling of the term is queried.
	 *
	 * @dataProvider equivalent_phone_spellings
	 */
	public function test_equivalent_phone_spellings_find_the_same_order( string $country, string $stored, string $typed ): void {
		update_option( 'woocommerce_default_country', $country );

		$order = new WC_Order();
		$order->set_billing_country( $country );
		$order->set_billing_phone( $stored );
		$order->save();

		$rows = ( new SearchService() )->search( $typed )['rows'];

		self::assertSame(
			array( $order->get_id() ),
			array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $rows ),
			"Stored '{$stored}', typed '{$typed}'."
		);
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function equivalent_phone_spellings(): array {
		return array(
			'TR, trunk zero kept after the code (typed)'  => array( 'TR', '0532 123 45 67', '+90 0532 123 45 67' ),
			'TR, trunk zero kept after the code (stored)' => array( 'TR', '+90 0532 123 45 67', '0532 123 45 67' ),
			'IN, subscriber starts with the code (stored)' => array( 'IN', '9123456789', '+91 91234 56789' ),
			'IN, subscriber starts with the code (typed)' => array( 'IN', '+91 91234 56789', '9123456789' ),
			'IT, zero is part of the number (typed)'      => array( 'IT', '06 1234 5678', '+39 06 1234 5678' ),
			'IT, zero is part of the number (stored)'     => array( 'IT', '+39 06 1234 5678', '06 1234 5678' ),
		);
	}

	/**
	 * Tolerance for spelling must not become tolerance for the number.
	 */
	public function test_a_different_subscriber_is_not_matched(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();

		foreach ( array( '0532 123 45 68', '+90 0532 123 45 68', '532 123 45', '+44 532 123 45 67' ) as $typed ) {
			self::assertSame( array(), ( new SearchService() )->search( $typed )['rows'], $typed );
		}
	}
}
