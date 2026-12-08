<?php
/**
 * End-to-end order search orchestrator with keyset pagination.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

/**
 * Coordinates the Phase 1B search pipeline:
 *   Query (gate) -> OrderRepository (HPOS/legacy) -> ResultSorter (dedupe/sort)
 *   -> Cursor (keyset pagination) -> bounded page slice.
 *
 * Terms that fail the Query gate return immediately with zero database queries.
 */
final class SearchService {

	public const PAGE_SIZE = 25;

	public const MAX_PAGE_SIZE = 200;

	public const CANDIDATE_CEILING = 1000;

	private FieldRegistry $registry;

	private OrderRepository $repository;

	private int $candidate_ceiling;

	public function __construct(
		?FieldRegistry $registry = null,
		?OrderRepository $repository = null,
		int $candidate_ceiling = self::CANDIDATE_CEILING
	) {
		$this->registry          = null !== $registry ? $registry : new FieldRegistry();
		$this->repository        = null !== $repository ? $repository : new OrderRepository();
		$this->candidate_ceiling = max( 1, $candidate_ceiling );
	}

	/**
	 * Search allowlisted fields for $term with keyset pagination.
	 *
	 * @param string      $term   Raw user search term.
	 * @param string|null $cursor Opaque cursor token from the previous page.
	 * @param int         $limit  Requested page size (clamped to 1..MAX_PAGE_SIZE).
	 * @return array{rows: list<MatchedOrder>, next_cursor: ?string, has_more: bool}
	 */
	public function search( string $term, ?string $cursor = null, int $limit = self::PAGE_SIZE ): array {
		$empty = array(
			'rows'        => array(),
			'next_cursor' => null,
			'has_more'    => false,
		);

		$query = Query::for( $term, $this->registry );

		if ( $query->is_empty() ) {
			return $empty;
		}

		$cursor_key = null;
		if ( null !== $cursor && '' !== $cursor ) {
			$cursor_key = Cursor::parse( $cursor );

			if ( null === $cursor_key ) {
				return $empty;
			}
		}

		$page_size = max( 1, min( $limit, self::MAX_PAGE_SIZE ) );
		$by_field  = array();

		foreach ( $query->searchable() as $field_name => $normalized_value ) {
			$field = $this->registry->field( $field_name );

			if ( null === $field ) {
				continue;
			}

			$by_field[ $field_name ] = $this->repository->find(
				$field_name,
				$normalized_value,
				$field->is_partial(),
				$this->candidate_ceiling
			);
		}

		$merged = ResultSorter::merge( $by_field, $this->registry );

		if ( null !== $cursor_key ) {
			$merged = array_values(
				array_filter(
					$merged,
					static fn( MatchedOrder $row ): bool => Cursor::is_after( $row, $cursor_key )
				)
			);
		}

		$has_more = count( $merged ) > $page_size;
		$rows     = array_slice( $merged, 0, $page_size );
		$last     = ( $has_more && array() !== $rows ) ? $rows[ count( $rows ) - 1 ] : null;

		return array(
			'rows'        => $rows,
			'next_cursor' => null !== $last ? Cursor::from( $last ) : null,
			'has_more'    => $has_more,
		);
	}
}
