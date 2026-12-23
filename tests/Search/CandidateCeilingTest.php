<?php
/**
 * Heavy 1500-order candidate ceiling measurement benchmark (@group ceiling).
 *
 * Excluded from default `composer run gates` via phpunit.xml so normal gate
 * runs stay fast; executed explicitly via:
 *   vendor/bin/phpunit --group ceiling
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Search;

use Automattic\WooCommerce\Utilities\OrderUtil;
use MHMOrderFinder\Search\MatchedOrder;
use MHMOrderFinder\Search\SearchService;
use MHMOrderFinder\Search\ShadowIndex;
use MHMOrderFinder\Security\AccessPolicy;
use WP_UnitTestCase;

/**
 * @group ceiling
 */
final class CandidateCeilingTest extends WP_UnitTestCase {

	private const FIXTURE_SIZE = 1500;

	private const SHARED_TERM = 'mhmtest-tavan-olcum-firma';

	/**
	 * Seed 1500 orders sharing one company term across 1500 distinct hourly
	 * timestamps directly into the active storage tables so the benchmark
	 * measures real DB queries without 10-minute WP hook overhead.
	 */
	private function seed_orders_for_active_storage(): void {
		global $wpdb;

		$use_hpos = class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
		$base_ts  = 1_750_000_000;

		if ( $use_hpos ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$meta_table   = $wpdb->prefix . 'wc_orders_meta';

			$max_id   = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id), 0) FROM {$orders_table}" );
			$start_id = max( $max_id + 1, 50000 );

			for ( $offset = 0; $offset < self::FIXTURE_SIZE; $offset += 250 ) {
				$order_values = array();
				$meta_values  = array();
				$end          = min( $offset + 250, self::FIXTURE_SIZE );

				for ( $i = $offset; $i < $end; $i++ ) {
					$id  = $start_id + $i;
					$gmt = gmdate( 'Y-m-d H:i:s', $base_ts + ( $i * 3600 ) );

					$order_values[] = $wpdb->prepare(
						"(%d, 'wc-completed', 'TRY', 'shop_order', 0, 'ceiling@example.test', %s, %s, 100.00)",
						$id,
						$gmt,
						$gmt
					);

					$meta_values[] = $wpdb->prepare(
						'(%d, %s, %s)',
						$id,
						ShadowIndex::META_COMPANY,
						self::SHARED_TERM . ' #' . $i
					);
				}

				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from $wpdb->prepare() chunks.
				$wpdb->query(
					"INSERT INTO {$orders_table} (id, status, currency, type, customer_id, billing_email, date_created_gmt, date_updated_gmt, total_amount) VALUES "
					. implode( ',', $order_values )
				);

				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from $wpdb->prepare() chunks.
				$wpdb->query(
					"INSERT INTO {$meta_table} (order_id, meta_key, meta_value) VALUES "
					. implode( ',', $meta_values )
				);
			}

			return;
		}

		// Legacy posts + postmeta.
		$max_id   = (int) $wpdb->get_var( "SELECT COALESCE(MAX(ID), 0) FROM {$wpdb->posts}" );
		$start_id = max( $max_id + 1, 50000 );

		for ( $offset = 0; $offset < self::FIXTURE_SIZE; $offset += 250 ) {
			$post_values = array();
			$meta_values = array();
			$end         = min( $offset + 250, self::FIXTURE_SIZE );

			for ( $i = $offset; $i < $end; $i++ ) {
				$id  = $start_id + $i;
				$gmt = gmdate( 'Y-m-d H:i:s', $base_ts + ( $i * 3600 ) );

				$post_values[] = $wpdb->prepare(
					"(%d, 0, %s, %s, '', 'Order', '', 'wc-completed', 'closed', 'closed', '', %s, '', '', %s, %s, '', 0, '', 0, 'shop_order', '', 0)",
					$id,
					$gmt,
					$gmt,
					'order-ceiling-' . $id,
					$gmt,
					$gmt
				);

				$meta_values[] = $wpdb->prepare(
					'(%d, %s, %s)',
					$id,
					ShadowIndex::META_COMPANY,
					self::SHARED_TERM . ' #' . $i
				);
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from $wpdb->prepare() chunks.
			$wpdb->query(
				"INSERT INTO {$wpdb->posts} (ID, post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, comment_status, ping_status, post_password, post_name, to_ping, pinged, post_modified, post_modified_gmt, post_content_filtered, post_parent, guid, menu_order, post_type, post_mime_type, comment_count) VALUES "
				. implode( ',', $post_values )
			);

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from $wpdb->prepare() chunks.
			$wpdb->query(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES "
				. implode( ',', $meta_values )
			);
		}
	}

	/**
	 * Measure ceilings 500, 1000, and 2000 against the pre-registered decision
	 * rule:
	 *   1. Exact top-25 preservation against an uncapped run
	 *   2. Constant query count independent of ceiling
	 *   3. Wall-clock < 300ms and peak memory increase < 8MB
	 */
	public function test_measure_candidate_ceilings_against_preregistered_rule(): void {
		global $wpdb;

		$this->seed_orders_for_active_storage();

		$mode = ( class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() )
			? 'HPOS'
			: 'legacy';

		// Uncapped ground truth (2000 > 1500 fixture size).
		$baseline     = ( new SearchService( null, null, 5000 ) )->search( self::SHARED_TERM );
		$baseline_ids = array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $baseline['rows'] );
		self::assertCount( SearchService::PAGE_SIZE, $baseline_ids );

		$query_counts = array();
		$report_lines = array( "\n[CEILING BENCHMARK] mode={$mode} fixture=" . self::FIXTURE_SIZE );

		foreach ( array( 500, 1000, 2000 ) as $ceiling ) {
			$service = new SearchService( null, null, $ceiling );

			// Warmup run.
			$service->search( self::SHARED_TERM );

			$durations_ms = array();
			$mem_deltas   = array();
			$queries_run  = 0;
			$capped_ids   = array();

			for ( $run = 0; $run < 5; $run++ ) {
				gc_collect_cycles();
				memory_reset_peak_usage();
				$q_before = $wpdb->num_queries;
				$m_before = memory_get_usage();
				$t_start  = hrtime( true );

				$result = $service->search( self::SHARED_TERM );

				$elapsed_ms = ( hrtime( true ) - $t_start ) / 1_000_000.0;
				$mem_delta  = max( 0, memory_get_peak_usage() - $m_before );

				$durations_ms[] = $elapsed_ms;
				$mem_deltas[]   = $mem_delta;
				$queries_run    = $wpdb->num_queries - $q_before;

				if ( 0 === $run ) {
					$capped_ids = array_map( static fn( MatchedOrder $r ): int => $r->order_id(), $result['rows'] );
				}
				unset( $result );
			}

			sort( $durations_ms );
			$median_ms = $durations_ms[2];
			$max_ms    = $durations_ms[4];
			$max_kb    = max( $mem_deltas ) / 1024.0;
			$top_k_ok  = ( $baseline_ids === $capped_ids );

			$query_counts[ $ceiling ] = $queries_run;

			$report_lines[] = sprintf(
				'  ceiling=%-4d | top25_exact=%s | queries=%d | median=%.2fms | max=%.2fms | max_mem_delta=%.1fKB',
				$ceiling,
				$top_k_ok ? 'YES' : 'NO',
				$queries_run,
				$median_ms,
				$max_ms,
				$max_kb
			);

			self::assertTrue( $top_k_ok, "Ceiling {$ceiling} altered the top-25 page." );
			self::assertLessThan( 300.0, $max_ms, "Ceiling {$ceiling} exceeded 300ms wall-clock budget." );
			self::assertLessThan( 8 * 1024 * 1024, max( $mem_deltas ), "Ceiling {$ceiling} exceeded 8MB memory budget." );
		}

		self::assertCount(
			1,
			array_unique( array_values( $query_counts ) ),
			'Query count must stay constant regardless of candidate ceiling.'
		);

		fwrite( STDERR, implode( "\n", $report_lines ) . "\n" );
	}

	/**
	 * Worst case of the object-level check: a role that may search but may read
	 * none of the matches, so the service walks the whole candidate list before
	 * it can say "nothing". Cold object cache, a full ceiling of candidates.
	 *
	 * Budget from the Phase 2 plan (G3): 5 seconds.
	 */
	public function test_measure_a_role_that_may_see_none_of_the_candidates(): void {
		global $wpdb;

		$this->seed_orders_for_active_storage();

		$hpos = OrderUtil::custom_orders_table_usage_is_enabled();

		if ( $hpos ) {
			// WooCommerce keeps a placeholder post for every HPOS order; the
			// capability check reads it.
			$wpdb->query(
				"INSERT INTO {$wpdb->posts} (ID, post_author, post_status, post_type, post_date, post_date_gmt, post_modified, post_modified_gmt, post_content, post_title, post_excerpt, to_ping, pinged, post_content_filtered)
				SELECT id, 1, 'draft', 'shop_order_placehold', date_created_gmt, date_created_gmt, date_created_gmt, date_created_gmt, '', '', '', '', '', '' FROM {$wpdb->prefix}wc_orders WHERE id >= 50000"
			);
		}

		add_role( 'mhmtest_none', 'Searches, reads nothing', array( 'read' => true, 'edit_shop_orders' => true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'mhmtest_none' ) ) );

		$policy  = new AccessPolicy();
		$service = new SearchService();
		$checked = 0;
		$times   = array();
		$queries = 0;
		$memory  = 0;

		self::assertTrue( $policy->can_search() );

		for ( $run = 0; $run < 3; $run++ ) {
			wp_cache_flush();
			wp_get_current_user()->get_role_caps();
			gc_collect_cycles();
			memory_reset_peak_usage();

			$checked  = 0;
			$q_before = $wpdb->num_queries;
			$m_before = memory_get_usage();
			$started  = hrtime( true );

			$result = $service->search(
				self::SHARED_TERM,
				null,
				SearchService::PAGE_SIZE,
				static function ( int $order_id ) use ( $policy, &$checked ): bool {
					++$checked;
					return $policy->can_view_order( $order_id );
				}
			);

			$times[] = ( hrtime( true ) - $started ) / 1_000_000.0;
			$queries = $wpdb->num_queries - $q_before;
			$memory  = max( $memory, memory_get_peak_usage() - $m_before );

			self::assertSame( array(), $result['rows'] );
			self::assertTrue( $result['ceiling_reached'] );
		}

		remove_role( 'mhmtest_none' );

		self::assertSame( SearchService::CANDIDATE_CEILING, $checked );
		self::assertLessThan( 5000.0, max( $times ) );

		fwrite(
			STDERR,
			sprintf(
				"\n[RESTRICTED ROLE] mode=%s checked=%d queries=%d max=%.0fms memory=%.1fMB\n",
				$hpos ? 'HPOS' : 'legacy',
				$checked,
				$queries,
				max( $times ),
				$memory / 1048576
			)
		);
	}
}
