<?php
/**
 * Deduplication and canonical contract ordering of per-field candidates.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

/**
 * Merges per-field candidate lists into unique MatchedOrder rows and sorts
 * them using SortKey::compare() (the single source of truth shared with Cursor).
 */
final class ResultSorter {

	/**
	 * Merge per-field candidates, deduplicate by order ID, and sort canonically.
	 *
	 * @param array<string, list<Candidate>> $by_field Field name => Candidate list.
	 * @param FieldRegistry                  $registry Field allowlist defining priorities and match modes.
	 * @return list<MatchedOrder>
	 */
	public static function merge( array $by_field, FieldRegistry $registry ): array {
		/** @var array<int, array{fields: list<string>, exact: bool, priority: int, created: int}> $rows */
		$rows = array();

		foreach ( $by_field as $field_name => $candidates ) {
			$field = $registry->field( $field_name );

			if ( null === $field ) {
				continue;
			}

			foreach ( $candidates as $candidate ) {
				$id = $candidate->order_id();

				if ( ! isset( $rows[ $id ] ) ) {
					$rows[ $id ] = array(
						'fields'   => array(),
						'exact'    => false,
						'priority' => PHP_INT_MAX,
						'created'  => $candidate->created_ts(),
					);
				}

				if ( ! in_array( $field_name, $rows[ $id ]['fields'], true ) ) {
					$rows[ $id ]['fields'][] = $field_name;
				}

				// An order is "exact" if ANY field matched it exactly, and its
				// sort priority is its BEST (lowest) field priority.
				if ( ! $field->is_partial() ) {
					$rows[ $id ]['exact'] = true;
				}

				$rows[ $id ]['priority'] = min( $rows[ $id ]['priority'], $field->priority() );

				if ( 0 === $rows[ $id ]['created'] && $candidate->created_ts() > 0 ) {
					$rows[ $id ]['created'] = $candidate->created_ts();
				}
			}
		}

		$matched = array();

		foreach ( $rows as $id => $row ) {
			$matched[] = new MatchedOrder(
				$id,
				$row['fields'],
				$row['exact'],
				$row['priority'],
				$row['created']
			);
		}

		usort(
			$matched,
			static fn( MatchedOrder $a, MatchedOrder $b ): int => SortKey::compare( $a->sort_key(), $b->sort_key() )
		);

		return $matched;
	}
}
