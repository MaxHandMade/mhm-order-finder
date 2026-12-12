<?php
/**
 * Property and round-trip tests for keyset Cursor pagination.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Search;

use MHM\OrderFinder\Search\Cursor;
use MHM\OrderFinder\Search\MatchedOrder;
use MHM\OrderFinder\Search\SortKey;
use PHPUnit\Framework\TestCase;

final class CursorTest extends TestCase {

	private function row( int $id, bool $exact, int $priority, int $created ): MatchedOrder {
		return new MatchedOrder( $id, array( 'email' ), $exact, $priority, $created );
	}

	/**
	 * Sorting and pagination must agree on EVERY pair, not just the ones
	 * someone thought to write down.
	 *
	 * Turns red if: Cursor::is_after() diverges from SortKey::compare() or
	 * Cursor::from()/parse() drops or alters any of the four key components.
	 */
	public function test_the_cursor_agrees_with_the_sort_on_every_pair(): void {
		$keys = array();

		foreach ( array( true, false ) as $exact ) {
			foreach ( array( 1, 4 ) as $priority ) {
				foreach ( array( 1_700_000_000, 1_900_000_000 ) as $created ) {
					foreach ( array( 10, 20 ) as $id ) {
						$keys[] = new SortKey( $exact, $priority, $created, $id );
					}
				}
			}
		}

		foreach ( $keys as $a ) {
			$cursor = Cursor::parse( Cursor::from( $a ) );
			self::assertNotNull( $cursor );

			foreach ( $keys as $b ) {
				if ( 0 === SortKey::compare( $a, $b ) ) {
					self::assertFalse( Cursor::is_after( $b, $cursor ) );
					continue;
				}

				self::assertSame(
					SortKey::compare( $a, $b ) < 0,
					Cursor::is_after( $b, $cursor ),
					'Sorting and the cursor disagree; pagination will repeat or skip rows.'
				);
			}
		}
	}

	public function test_a_cursor_round_trips_all_four_keys(): void {
		$row    = $this->row( 42, true, 2, 1_700_000_000 );
		$parsed = Cursor::parse( Cursor::from( $row ) );

		self::assertNotNull( $parsed );
		self::assertSame(
			array(
				'exact'    => true,
				'priority' => 2,
				'created'  => 1_700_000_000,
				'order_id' => 42,
			),
			$parsed->to_array()
		);
	}

	/**
	 * Turns red if: any of the four SortKey directions (exact DESC, priority
	 * ASC, created DESC, order_id DESC) is flipped.
	 */
	public function test_rows_before_or_at_the_cursor_are_excluded(): void {
		$cursor = Cursor::parse( Cursor::from( $this->row( 42, true, 2, 1_700_000_000 ) ) );
		self::assertNotNull( $cursor );

		// Same keys, lower id: comes after (order_id DESC).
		self::assertTrue( Cursor::is_after( $this->row( 41, true, 2, 1_700_000_000 ), $cursor ) );
		// The cursor row itself: not after.
		self::assertFalse( Cursor::is_after( $this->row( 42, true, 2, 1_700_000_000 ), $cursor ) );
		// Same exact and priority, older timestamp: comes after (created DESC).
		self::assertTrue( Cursor::is_after( $this->row( 99, true, 2, 1_600_000_000 ), $cursor ) );
		// Same exact and priority, newer timestamp: sorts before the cursor.
		self::assertFalse( Cursor::is_after( $this->row( 1, true, 2, 1_800_000_000 ), $cursor ) );
		// Better priority: sorts before the cursor (priority ASC).
		self::assertFalse( Cursor::is_after( $this->row( 99, true, 1, 1_700_000_000 ), $cursor ) );
		// Partial match always sorts after any exact one (exact DESC).
		self::assertTrue( Cursor::is_after( $this->row( 99, false, 1, 1_900_000_000 ), $cursor ) );
	}

	public function test_malformed_or_partial_cursors_are_rejected(): void {
		self::assertNull( Cursor::parse( '' ) );
		self::assertNull( Cursor::parse( 'not-a-cursor!!!' ) );
		self::assertNull( Cursor::parse( base64_encode( '{"order_id":1}' ) ) );
		self::assertNull(
			Cursor::parse(
				base64_encode( '{"exact":"yes","priority":1,"created":1,"order_id":1}' )
			)
		);
	}
}
