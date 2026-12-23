<?php
/**
 * Keyset pagination cursor carrying the full SortKey.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

/**
 * Encodes and validates opaque keyset cursors for SearchService pagination.
 *
 * Phase 0A measured that a cursor carrying only order_id repeats rows across
 * pages whenever earlier sort keys differ. Carrying the full SortKey and
 * delegating comparison to SortKey::compare() guarantees pagination and sorting
 * agree on every pair.
 */
final class Cursor {

	/**
	 * Every key required in a valid cursor payload.
	 *
	 * @var list<string>
	 */
	private const KEYS = array( 'exact', 'priority', 'created', 'order_id' );

	/**
	 * Encode a SortKey or MatchedOrder into an opaque cursor token.
	 */
	public static function from( SortKey|MatchedOrder $source ): string {
		$key = $source instanceof MatchedOrder ? $source->sort_key() : $source;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Opaque keyset pagination token encoding.
		return base64_encode( (string) wp_json_encode( $key->to_array() ) );
	}

	/**
	 * Decode and strictly validate a cursor token back into a SortKey.
	 */
	public static function parse( string $raw ): ?SortKey {
		if ( '' === $raw ) {
			return null;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Opaque keyset pagination token decoding.
		$json = base64_decode( $raw, true );

		if ( false === $json ) {
			return null;
		}

		$data = json_decode( $json, true );

		if ( ! is_array( $data ) ) {
			return null;
		}

		// Every key or nothing: build the extracted payload from KEYS so a
		// missing key fails cleanly instead of producing PHP warnings.
		$values = array();

		foreach ( self::KEYS as $key ) {
			if ( ! array_key_exists( $key, $data ) ) {
				return null;
			}

			$values[ $key ] = $data[ $key ];
		}

		if (
			! is_bool( $values['exact'] )
			|| ! is_int( $values['priority'] )
			|| ! is_int( $values['created'] )
			|| ! is_int( $values['order_id'] )
		) {
			return null;
		}

		return new SortKey(
			$values['exact'],
			$values['priority'],
			$values['created'],
			$values['order_id']
		);
	}

	/**
	 * Report whether a row sorts strictly after the cursor position.
	 *
	 * Delegates directly to SortKey::compare() so sorting and pagination share
	 * a single comparison definition.
	 */
	public static function is_after( SortKey|MatchedOrder $row, SortKey $cursor ): bool {
		$row_key = $row instanceof MatchedOrder ? $row->sort_key() : $row;

		return SortKey::compare( $cursor, $row_key ) < 0;
	}
}
