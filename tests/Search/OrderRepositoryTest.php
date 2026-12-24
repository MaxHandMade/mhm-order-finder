<?php
/**
 * Storage-mode-agnostic integration tests for OrderRepository and Candidate.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Search;

use InvalidArgumentException;
use MHMOrderFinder\Search\Candidate;
use MHMOrderFinder\Search\Normalizer;
use MHMOrderFinder\Search\OrderRepository;
use WC_Order;
use WP_UnitTestCase;

/**
 * Every test here runs under BOTH legacy (MHMORDERFINDER_HPOS=0) and HPOS
 * (MHMORDERFINDER_HPOS=1). Every query parameter also has a non-matching
 * negative control because wc_get_orders() silently drops unknown filters and
 * returns all orders.
 */
final class OrderRepositoryTest extends WP_UnitTestCase {

	private function repo(): OrderRepository {
		return new OrderRepository();
	}

	/**
	 * Extract order IDs from candidates.
	 *
	 * @param list<Candidate> $candidates Candidate rows.
	 * @return list<int>
	 */
	private static function ids( array $candidates ): array {
		return array_map(
			static fn( Candidate $c ): int => $c->order_id(),
			$candidates
		);
	}

	public function test_order_number_finds_exact_order_and_ignores_refunds(): void {
		$order = new WC_Order();
		$order->set_total( '50.00' );
		$order->save();

		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount'   => '10.00',
			)
		);

		self::assertNotInstanceOf( \WP_Error::class, $refund );

		$hits = $this->repo()->find( 'order_number', (string) $order->get_id(), false, 200 );
		self::assertSame( array( $order->get_id() ), self::ids( $hits ) );

		// Refund ID must NOT be returned as an order.
		self::assertSame(
			array(),
			$this->repo()->find( 'order_number', (string) $refund->get_id(), false, 200 ),
			'OrderRepository returned a WC_Order_Refund for order_number search.'
		);

		// Negative control: non-existent ID returns nothing.
		self::assertSame(
			array(),
			$this->repo()->find( 'order_number', '99999999', false, 200 )
		);
	}

	/**
	 * The measured product case: the customer typed a local number.
	 */
	public function test_a_locally_formatted_phone_is_found_by_its_e164_form(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();

		$hits = $this->repo()->find( 'phone', Normalizer::phone( '+90 532 123 45 67' ), false, 200 );
		self::assertContains( $order->get_id(), self::ids( $hits ) );

		// Negative control.
		self::assertSame(
			array(),
			$this->repo()->find( 'phone', Normalizer::phone( '+90 532 999 99 99' ), false, 200 )
		);
	}

	public function test_email_matches_exact_case_insensitively_and_rejects_non_matches(): void {
		$order = new WC_Order();
		$order->set_billing_email( 'Musteri@Ornek.Test' );
		$order->save();

		$hits = $this->repo()->find( 'email', Normalizer::email( '  musteri@ornek.test ' ), false, 200 );
		self::assertContains( $order->get_id(), self::ids( $hits ) );

		// Negative control (guards against wc_get_orders dropping billing_email).
		self::assertSame(
			array(),
			$this->repo()->find( 'email', 'yok-boyle-bir-eposta@ornek.test', false, 200 )
		);
	}

	public function test_tracking_finds_multi_parcel_order_without_duplicates(): void {
		$order = new WC_Order();
		$order->update_meta_data(
			'_wc_shipment_tracking_items',
			array(
				array( 'tracking_number' => 'JD01 4600 0107 1234 5678' ),
				array( 'tracking_number' => '1Z999AA10123456784' ),
			)
		);
		$order->save();

		$hits_a = $this->repo()->find( 'tracking', Normalizer::tracking( 'jd01-4600-0107-1234-5678' ), false, 200 );
		$hits_b = $this->repo()->find( 'tracking', Normalizer::tracking( '1Z999AA10123456784' ), false, 200 );

		self::assertSame( array( $order->get_id() ), self::ids( $hits_a ) );
		self::assertSame( array( $order->get_id() ), self::ids( $hits_b ) );

		// Negative control.
		self::assertSame(
			array(),
			$this->repo()->find( 'tracking', Normalizer::tracking( 'ZZ000000000000' ), false, 200 )
		);
	}

	/**
	 * The measured Turkish case, end to end through the normalizer.
	 */
	public function test_a_turkish_company_is_found_by_its_own_spelling(): void {
		$order = new WC_Order();
		$order->set_billing_company( 'MHMTEST-İstanbul Işık Ltd' );
		$order->save();

		$hits = $this->repo()->find( 'company', Normalizer::company( 'Işık' ), true, 200 );
		self::assertContains( $order->get_id(), self::ids( $hits ) );
	}

	/**
	 * Decisions K-002/K-003 (2026-12-19), end to end through the database in
	 * both directions and all three text fields: Turkish spelled with or
	 * without its letters finds the same order.
	 *
	 * Turns red if: the letter fold is dropped on either the stored or the
	 * searched side.
	 */
	public function test_turkish_and_ascii_spellings_find_each_other_across_text_fields(): void {
		$plain = new WC_Order();
		$plain->set_billing_first_name( 'IBRAHIM' );
		$plain->set_billing_last_name( 'CICEK' );
		$plain->set_billing_company( 'MHMTEST-Seker Ozel Ltd' );
		$plain->set_billing_address_1( 'Uzum Ogul Sk 1' );
		$plain->set_billing_city( 'Izmir' );
		$plain->save();

		$turkish = new WC_Order();
		$turkish->set_billing_first_name( 'İbrahim' );
		$turkish->set_billing_last_name( 'Çiçek' );
		$turkish->set_billing_company( 'MHMTEST-Şeker Özel Ltd' );
		$turkish->set_billing_address_1( 'Üzüm Oğul Sk 1' );
		$turkish->set_billing_city( 'İzmir' );
		$turkish->save();

		$repo = $this->repo();

		foreach ( array( 'ibrahim çiçek', 'IBRAHIM CICEK', 'İbrahim Çiçek' ) as $term ) {
			$ids = self::ids( $repo->find( 'name', Normalizer::name( $term ), true, 200 ) );
			self::assertContains( $plain->get_id(), $ids, "name: {$term}" );
			self::assertContains( $turkish->get_id(), $ids, "name: {$term}" );
		}

		foreach ( array( 'seker ozel', 'ŞEKER ÖZEL' ) as $term ) {
			$ids = self::ids( $repo->find( 'company', Normalizer::company( $term ), true, 200 ) );
			self::assertContains( $plain->get_id(), $ids, "company: {$term}" );
			self::assertContains( $turkish->get_id(), $ids, "company: {$term}" );
		}

		foreach ( array( 'uzum ogul', 'ÜZÜM OĞUL' ) as $term ) {
			$ids = self::ids( $repo->find( 'address', Normalizer::address( $term ), true, 200 ) );
			self::assertContains( $plain->get_id(), $ids, "address: {$term}" );
			self::assertContains( $turkish->get_id(), $ids, "address: {$term}" );
		}
	}

	/**
	 * Shadow comparisons stay collation-independent for every letter the
	 * normalizer keeps apart. An accent-insensitive DB collation (e.g.
	 * utf8mb4_unicode_520_ci) would otherwise collapse "Café" into "Cafe".
	 *
	 * Turns red if: utf8mb4_bin comparison is removed from find_by_shadow_meta().
	 */
	public function test_letters_the_normalizer_keeps_apart_do_not_collide_in_the_database(): void {
		$plain = new WC_Order();
		$plain->set_billing_first_name( 'Rene' );
		$plain->set_billing_last_name( 'Pena' );
		$plain->set_billing_company( 'MHMTEST-Cafe Ltd' );
		$plain->set_billing_address_1( 'Rue Elysee 1' );
		$plain->set_billing_city( 'Paris' );
		$plain->save();

		$accented = new WC_Order();
		$accented->set_billing_first_name( 'René' );
		$accented->set_billing_last_name( 'Peña' );
		$accented->set_billing_company( 'MHMTEST-Café Ltd' );
		$accented->set_billing_address_1( 'Rue Élysée 1' );
		$accented->set_billing_city( 'Paris' );
		$accented->save();

		$repo = $this->repo();

		self::assertContains( $accented->get_id(), self::ids( $repo->find( 'name', Normalizer::name( 'René Peña' ), true, 200 ) ) );
		self::assertNotContains( $plain->get_id(), self::ids( $repo->find( 'name', Normalizer::name( 'René Peña' ), true, 200 ) ) );
		self::assertNotContains( $accented->get_id(), self::ids( $repo->find( 'name', Normalizer::name( 'Rene Pena' ), true, 200 ) ) );
		self::assertNotContains( $plain->get_id(), self::ids( $repo->find( 'company', Normalizer::company( 'Café' ), true, 200 ) ) );
		self::assertNotContains( $accented->get_id(), self::ids( $repo->find( 'company', Normalizer::company( 'Cafe' ), true, 200 ) ) );
		self::assertNotContains( $plain->get_id(), self::ids( $repo->find( 'address', Normalizer::address( 'Élysée' ), true, 200 ) ) );
		self::assertNotContains( $accented->get_id(), self::ids( $repo->find( 'address', Normalizer::address( 'Elysee' ), true, 200 ) ) );
	}

	/**
	 * Email candidates with identical creation timestamps exceeding the ceiling
	 * must break ties by highest ID DESC BEFORE LIMIT is applied.
	 *
	 * Turns red if: find_by_email() omits the ID DESC tie-breaker in orderby.
	 */
	public function test_email_candidates_break_same_timestamp_ties_by_highest_id_before_limit(): void {
		$email     = 'same-ts-tiebreak@example.test';
		$timestamp = '2026-07-01 12:00:00';
		$created   = array();

		for ( $i = 0; $i < 4; $i++ ) {
			$order = new WC_Order();
			$order->set_billing_email( $email );
			$order->set_date_created( $timestamp );
			$order->save();
			$created[] = $order->get_id();
		}

		sort( $created );
		$expected_top_two = array( $created[3], $created[2] );

		$captured_sql = array();
		$capture      = static function ( string $sql ) use ( &$captured_sql ): string {
			$captured_sql[] = $sql;
			return $sql;
		};

		add_filter( 'query', $capture );

		try {
			$hits = $this->repo()->find( 'email', $email, false, 2 );
		} finally {
			remove_filter( 'query', $capture );
		}

		self::assertSame( $expected_top_two, self::ids( $hits ) );

		$limit_queries = array_values(
			array_filter(
				$captured_sql,
				static fn( string $sql ): bool => false !== stripos( $sql, 'ORDER BY' ) && false !== stripos( $sql, 'LIMIT' )
			)
		);

		self::assertNotEmpty( $limit_queries, 'Expected an ORDER BY ... LIMIT query for email candidate lookup.' );
		self::assertMatchesRegularExpression(
			'/ORDER BY\s+.*(?:date_created_gmt|post_date)\s+DESC\s*,\s*.*id\s+DESC/i',
			$limit_queries[0],
			'Email lookup must apply date DESC, ID DESC before LIMIT.'
		);
	}

	public function test_name_and_address_search_end_to_end_with_negative_controls(): void {
		$order = new WC_Order();
		$order->set_billing_first_name( 'Ayşe' );
		$order->set_billing_last_name( 'Işık' );
		$order->set_billing_address_1( 'İstiklal Cad. 10' );
		$order->set_billing_city( 'İstanbul' );
		$order->save();

		self::assertContains(
			$order->get_id(),
			self::ids( $this->repo()->find( 'name', Normalizer::name( 'AYŞE IŞIK' ), true, 200 ) )
		);
		self::assertSame(
			array(),
			$this->repo()->find( 'name', Normalizer::name( 'olmayan-isim-xyz' ), true, 200 )
		);

		self::assertContains(
			$order->get_id(),
			self::ids( $this->repo()->find( 'address', Normalizer::address( 'İSTİKLAL' ), true, 200 ) )
		);
		self::assertSame(
			array(),
			$this->repo()->find( 'address', Normalizer::address( 'olmayan-adres-xyz' ), true, 200 )
		);
	}

	/**
	 * Staff type the surname first, or the street after the town.
	 *
	 * Turns red if: the words must stand in the stored order, or one matching
	 * word is enough.
	 */
	public function test_the_words_of_a_term_match_in_any_order(): void {
		$order = new WC_Order();
		$order->set_billing_first_name( 'Ayşe' );
		$order->set_billing_last_name( 'Yılmaz' );
		$order->set_billing_address_1( 'Bağdat Caddesi 12' );
		$order->set_billing_city( 'Kadıköy' );
		$order->save();

		$find = fn( string $field, string $value ): array => self::ids( $this->repo()->find( $field, $value, true, 200 ) );

		self::assertSame( array( $order->get_id() ), $find( 'name', Normalizer::name( 'Yılmaz Ayşe' ) ) );
		self::assertSame( array( $order->get_id() ), $find( 'address', Normalizer::address( 'Kadıköy Bağdat' ) ) );
		self::assertSame( array(), $find( 'name', Normalizer::name( 'Yılmaz Fatma' ) ) );
	}

	/**
	 * LIKE wildcards in user input must be escaped literally.
	 *
	 * Turns red if: $wpdb->esc_like() is removed from contains queries.
	 */
	public function test_sql_like_wildcards_in_search_terms_are_escaped(): void {
		$order = new WC_Order();
		$order->set_billing_company( 'MHMTEST-1000-Alpha' );
		$order->save();

		self::assertNotContains(
			$order->get_id(),
			self::ids( $this->repo()->find( 'company', Normalizer::company( '100%' ), true, 200 ) ),
			'Unescaped % wildcard matched 1000.'
		);
		self::assertNotContains(
			$order->get_id(),
			self::ids( $this->repo()->find( 'company', Normalizer::company( '10_0' ), true, 200 ) ),
			'Unescaped _ wildcard matched 1000.'
		);
	}

	public function test_candidates_carry_their_creation_time(): void {
		$order = new WC_Order();
		$order->set_billing_company( 'MHMTEST-Timestamp-Co' );
		$order->set_date_created( '2026-06-15 12:30:00' );
		$order->save();

		$fresh    = wc_get_order( $order->get_id() );
		$expected = $fresh->get_date_created()->getTimestamp();

		$hits = $this->repo()->find( 'company', Normalizer::company( 'MHMTEST-Timestamp-Co' ), true, 200 );
		self::assertCount( 1, $hits );
		self::assertEqualsWithDelta( $expected, $hits[0]->created_ts(), 2 );

		// Verify email path also hydrates accurate created_ts.
		$order->set_billing_email( 'ts-check@example.test' );
		$order->save();

		$email_hits = $this->repo()->find( 'email', 'ts-check@example.test', false, 200 );
		self::assertCount( 1, $email_hits );
		self::assertEqualsWithDelta( $expected, $email_hits[0]->created_ts(), 2 );
	}

	/**
	 * ORDER BY date_created_gmt DESC, id DESC must run BEFORE LIMIT so the
	 * candidate ceiling never drops the newest orders.
	 */
	public function test_limit_keeps_the_newest_orders_first(): void {
		$old = new WC_Order();
		$old->set_billing_company( 'MHMTEST-OrderBy-Co' );
		$old->set_date_created( '2026-01-01 10:00:00' );
		$old->save();

		$mid = new WC_Order();
		$mid->set_billing_company( 'MHMTEST-OrderBy-Co' );
		$mid->set_date_created( '2026-05-01 10:00:00' );
		$mid->save();

		$newest = new WC_Order();
		$newest->set_billing_company( 'MHMTEST-OrderBy-Co' );
		$newest->set_date_created( '2026-10-01 10:00:00' );
		$newest->save();

		$hits = $this->repo()->find( 'company', Normalizer::company( 'MHMTEST-OrderBy-Co' ), true, 2 );

		self::assertSame( array( $newest->get_id(), $mid->get_id() ), self::ids( $hits ) );
	}

	/**
	 * Trashed orders are not results on ANY field.
	 */
	public function test_a_trashed_order_is_not_returned_by_any_field(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 777 88 99' );
		$order->set_billing_email( 'trashed-check@example.test' );
		$order->set_billing_first_name( 'Silinen' );
		$order->set_billing_last_name( 'Müşteri' );
		$order->set_billing_company( 'MHMTEST-Trashed-Co' );
		$order->set_billing_address_1( 'Silinen Cad. 1' );
		$order->set_billing_city( 'Ankara' );
		$order->update_meta_data(
			'_wc_shipment_tracking_items',
			array( array( 'tracking_number' => 'TRASHED123456' ) )
		);
		$order->save();

		$id = $order->get_id();
		$order->delete( false );

		$repo = $this->repo();
		self::assertSame( array(), $repo->find( 'order_number', (string) $id, false, 200 ) );
		self::assertSame( array(), $repo->find( 'tracking', Normalizer::tracking( 'TRASHED123456' ), false, 200 ) );
		self::assertSame( array(), $repo->find( 'phone', Normalizer::phone( '0532 777 88 99' ), false, 200 ) );
		self::assertSame( array(), $repo->find( 'email', 'trashed-check@example.test', false, 200 ) );
		self::assertSame( array(), $repo->find( 'name', Normalizer::name( 'Silinen Müşteri' ), true, 200 ) );
		self::assertSame( array(), $repo->find( 'company', Normalizer::company( 'MHMTEST-Trashed-Co' ), true, 200 ) );
		self::assertSame( array(), $repo->find( 'address', Normalizer::address( 'Silinen Cad' ), true, 200 ) );
	}

	public function test_unknown_field_throws_invalid_argument_exception(): void {
		$this->expectException( InvalidArgumentException::class );

		$this->repo()->find( 'tax_number', '1234567890', false, 200 );
	}
}
