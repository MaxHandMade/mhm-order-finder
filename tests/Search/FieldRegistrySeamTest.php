<?php
/**
 * Contract tests for Seam::SLOT_SEARCH_FIELDS fail-closed extensibility.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Search;

use InvalidArgumentException;
use MHM\OrderFinder\Search\Candidate;
use MHM\OrderFinder\Search\Field;
use MHM\OrderFinder\Search\FieldRegistry;
use MHM\OrderFinder\Search\SearchService;
use MHM\OrderFinder\Seam;
use MHM\OrderFinder\Security\MaskingPolicy;
use RuntimeException;
use WP_UnitTestCase;

final class FieldRegistrySeamTest extends WP_UnitTestCase {

	public function test_unfilled_slot_leaves_the_seven_lite_fields_intact(): void {
		$registry = new FieldRegistry();
		$names    = array_map( static fn( Field $f ): string => $f->name(), $registry->fields() );

		self::assertSame(
			array( 'order_number', 'tracking', 'phone', 'email', 'name', 'company', 'address' ),
			$names
		);
	}

	/**
	 * Decision 07 #2A: a third-party/Pro callback hooked to
	 * mhmorderfinder_register_search_fields can register an explicit field
	 * with visibility policy + finder and SearchService executes it.
	 */
	public function test_extension_can_register_a_custom_field_via_the_seam_hook(): void {
		$hook     = Seam::registry()->hook_name( Seam::SLOT_SEARCH_FIELDS );
		$callback = static function ( FieldRegistry $registry ): void {
			$registry->register(
				new Field(
					'erp_invoice',
					8,
					4,
					false,
					static fn( string $raw ): string => strtoupper( trim( $raw ) ),
					MaskingPolicy::VISIBILITY_MASK,
					MaskingPolicy::VISIBILITY_ALLOW,
					static function ( string $value ): array {
						if ( 'ERP-2026-42' === $value ) {
							return array( new Candidate( 9001, 1_770_000_000 ) );
						}

						return array();
					}
				)
			);
		};

		add_action( $hook, $callback );

		try {
			$registry = new FieldRegistry();
			$field    = $registry->field( 'erp_invoice' );

			self::assertNotNull( $field );
			self::assertSame( MaskingPolicy::VISIBILITY_MASK, $field->list_visibility() );

			$service = new SearchService( $registry );
			$hit     = $service->search( 'erp-2026-42' );
			self::assertCount( 1, $hit['rows'] );
			self::assertSame( 9001, $hit['rows'][0]->order_id() );
			self::assertSame( array( 'erp_invoice' ), $hit['rows'][0]->matched_fields() );

			// Negative control: non-matching value returns zero rows.
			$miss = $service->search( 'erp-9999-99' );
			self::assertSame( array(), $miss['rows'] );
		} finally {
			remove_action( $hook, $callback );
		}
	}

	/**
	 * Fail-closed: an external field without a finder or with DENY/DENY
	 * visibility or overwriting a built-in field is rejected loudly.
	 */
	public function test_invalid_external_registrations_fail_closed(): void {
		$registry = new FieldRegistry();

		// Missing finder callable.
		try {
			$registry->register(
				new Field(
					'bad_no_finder',
					8,
					3,
					false,
					static fn( string $raw ): string => $raw,
					MaskingPolicy::VISIBILITY_ALLOW,
					MaskingPolicy::VISIBILITY_ALLOW
				)
			);
			self::fail( 'Expected InvalidArgumentException when finder is missing.' );
		} catch ( InvalidArgumentException $e ) {
			self::assertStringContainsString( 'finder', $e->getMessage() );
		}

		// Both surfaces DENY (undeclared visibility).
		try {
			$registry->register(
				new Field(
					'bad_deny',
					8,
					3,
					false,
					static fn( string $raw ): string => $raw,
					MaskingPolicy::VISIBILITY_DENY,
					MaskingPolicy::VISIBILITY_DENY,
					static fn(): array => array()
				)
			);
			self::fail( 'Expected InvalidArgumentException when visibility is DENY/DENY.' );
		} catch ( InvalidArgumentException $e ) {
			self::assertStringContainsString( 'visibility', $e->getMessage() );
		}

		// Overwriting a built-in Lite field.
		try {
			$registry->register(
				new Field(
					'phone',
					3,
					6,
					false,
					static fn( string $raw ): string => $raw,
					MaskingPolicy::VISIBILITY_MASK,
					MaskingPolicy::VISIBILITY_ALLOW,
					static fn(): array => array()
				)
			);
			self::fail( 'Expected InvalidArgumentException when overwriting a built-in field.' );
		} catch ( InvalidArgumentException $e ) {
			self::assertStringContainsString( 'overwrite', $e->getMessage() );
		}
	}

	/**
	 * Immutability rule (PRD 9.4): once resolved, FieldRegistry rejects late
	 * registration attempts.
	 */
	public function test_registry_is_locked_after_resolution(): void {
		$registry = new FieldRegistry();
		$registry->fields();

		$this->expectException( RuntimeException::class );

		$registry->register(
			new Field(
				'late_field',
				9,
				3,
				false,
				static fn( string $raw ): string => $raw,
				MaskingPolicy::VISIBILITY_MASK,
				MaskingPolicy::VISIBILITY_ALLOW,
				static fn(): array => array()
			)
		);
	}
}
