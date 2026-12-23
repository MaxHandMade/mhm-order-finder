<?php
/**
 * End-to-end order search orchestrator with keyset pagination.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Search;

use MHMOrderFinder\Security\MaskingPolicy;

/**
 * Coordinates the search pipeline:
 *   Query (gate) -> OrderRepository / Field finder -> ResultSorter (dedupe/sort)
 *   -> Cursor (keyset pagination) -> optional object-level access filter
 *   -> bounded page slice.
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
	 * @param string                   $term     Raw user search term.
	 * @param string|null              $cursor   Opaque cursor token from the previous page.
	 * @param int                      $limit    Requested page size (clamped to 1..MAX_PAGE_SIZE).
	 * @param (callable(int): bool)|null $can_view Optional object-level order visibility predicate.
	 * @return array{rows: list<MatchedOrder>, next_cursor: ?string, has_more: bool, ceiling_reached: bool}
	 */
	public function search(
		string $term,
		?string $cursor = null,
		int $limit = self::PAGE_SIZE,
		?callable $can_view = null
	): array {
		$empty = array(
			'rows'            => array(),
			'next_cursor'     => null,
			'has_more'        => false,
			'ceiling_reached' => false,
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

		$page_size       = max( 1, min( $limit, self::MAX_PAGE_SIZE ) );
		$by_field        = array();
		$ceiling_reached = false;

		foreach ( $query->searchable() as $field_name => $normalized_value ) {
			$field = $this->registry->field( $field_name );

			// A field hidden on the list must not decide which orders the list shows.
			if ( null === $field || MaskingPolicy::VISIBILITY_DENY === $field->list_visibility() ) {
				continue;
			}

			$finder = $field->finder();

			if ( null !== $finder ) {
				$candidates = $finder( $normalized_value, $field->is_partial(), $this->candidate_ceiling );
			} else {
				$candidates = $this->repository->find(
					$field_name,
					$normalized_value,
					$field->is_partial(),
					$this->candidate_ceiling,
					array_slice( $query->values( $field_name ), 1 )
				);
			}

			if ( count( $candidates ) >= $this->candidate_ceiling ) {
				$ceiling_reached = true;
			}

			$by_field[ $field_name ] = $candidates;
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

		// Checking an order costs database queries, so stop at the first visible row
		// beyond the page: it proves has_more and nothing after it is shown.
		$rows     = array();
		$has_more = false;

		foreach ( $merged as $row ) {
			if ( null !== $can_view && ! $can_view( $row->order_id() ) ) {
				continue;
			}

			if ( count( $rows ) === $page_size ) {
				$has_more = true;
				break;
			}

			$rows[] = $row;
		}

		$last = ( $has_more && array() !== $rows ) ? $rows[ count( $rows ) - 1 ] : null;

		return array(
			'rows'            => $rows,
			'next_cursor'     => null !== $last ? Cursor::from( $last ) : null,
			'has_more'        => $has_more,
			'ceiling_reached' => $ceiling_reached,
		);
	}
}
