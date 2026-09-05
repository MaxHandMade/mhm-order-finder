<?php
/**
 * The Lite/Pro seam: what the free core declares and a paid add-on fills.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests;

use ArrayObject;
use InvalidArgumentException;
use MHM\OrderFinder\Seam;
use ReflectionClass;
use WP_UnitTestCase;

/**
 * PRD 9.4 is the contract under test, and the decision that settled it is
 * docs/faz-1/01-seam-contract-decision.md in the -dev repository.
 *
 * The shape matters more than it looks. An extension point is the one place
 * where a mistake fails SILENTLY: an add-on bound to a name nobody declared
 * simply does nothing, on a paying customer's site, at runtime, with no error
 * anywhere. Every assertion below pins one way that silence could return.
 */
final class SeamContractTest extends WP_UnitTestCase {

	/**
	 * The three extension points PRD 9.4 names must be declared.
	 *
	 * Turns red if: any declare_slot() call is dropped, or a slot is renamed.
	 * A dropped declaration is invisible until an add-on tries to fill it.
	 */
	public function test_the_three_extension_points_the_prd_names_are_declared(): void {
		$registry = Seam::registry();

		self::assertTrue( $registry->is_declared( Seam::SLOT_SEARCH_FIELDS ) );
		self::assertTrue( $registry->is_declared( Seam::SLOT_ORDER_ACTIONS ) );
		self::assertTrue( $registry->is_declared( Seam::SLOT_ADMIN_SECTIONS ) );

		self::assertSame(
			array( 'register_search_fields', 'register_order_actions', 'register_admin_sections' ),
			array_keys( $registry->slots() ),
			'The declared set must be exactly PRD 9.4 - no more, no fewer.'
		);
	}

	/**
	 * The bridged hook names are this product's public surface, and they must
	 * carry no word from the ui-core package's own vocabulary.
	 *
	 * ui-core produced "<prefix>_seam_<slot>" until v0.9.0. That planted "seam"
	 * into every consumer's public API - and specifically the word the house's
	 * WordPress.org record attaches to a rejection, where pro_seam markers were
	 * read as crippleware. v0.9.0 made the infix opt-in; this plugin does not
	 * opt in.
	 *
	 * Turns red if: an infix is passed to the SlotRegistry constructor, or the
	 * prefix drifts from the single token phpcs.xml locks.
	 */
	public function test_the_bridged_hook_names_carry_no_infix(): void {
		$registry = Seam::registry();

		self::assertSame(
			'mhmorderfinder_register_search_fields',
			$registry->hook_name( Seam::SLOT_SEARCH_FIELDS )
		);
		self::assertSame(
			'mhmorderfinder_register_order_actions',
			$registry->hook_name( Seam::SLOT_ORDER_ACTIONS )
		);
		self::assertSame(
			'mhmorderfinder_register_admin_sections',
			$registry->hook_name( Seam::SLOT_ADMIN_SECTIONS )
		);
	}

	/**
	 * Filling a slot nobody declared must fail loudly.
	 *
	 * This is the whole argument for declaring slots up front. A typo in a Pro
	 * add-on either throws here, in development, or does nothing forever.
	 *
	 * Turns red if: the seam stops using SlotRegistry and hands out a plain
	 * array of hooks, or someone declares a catch-all slot.
	 */
	public function test_filling_a_slot_nobody_declared_fails_loudly(): void {
		$this->expectException( InvalidArgumentException::class );

		Seam::registry()->fill( 'register_quick_edit', static fn() => null );
	}

	/**
	 * An unfilled slot must leave the free core whole.
	 *
	 * The WordPress.org submission standard forbids crippleware: a feature the
	 * free plugin advertises may not be switched off pending payment. Slots are
	 * how Pro ADDS; they are never how Lite withholds. Running an empty slot is
	 * a no-op, not an error and not a missing feature.
	 *
	 * Turns red if: a slot declaration is removed (run() then throws), or the
	 * seam starts treating an empty slot as an exceptional state.
	 */
	public function test_an_unfilled_slot_leaves_the_free_core_whole(): void {
		$registry = Seam::registry();

		self::assertFalse( $registry->has_fills( Seam::SLOT_ADMIN_SECTIONS ) );

		$sections = new ArrayObject( array( 'summary' ) );
		$registry->run( Seam::SLOT_ADMIN_SECTIONS, $sections );

		self::assertSame(
			array( 'summary' ),
			$sections->getArrayCopy(),
			'An empty slot must not disturb what the free core already had.'
		);
	}

	/**
	 * A filled slot carries what the add-on registered.
	 *
	 * Turns red if: run() stops invoking its own fills - which is exactly what
	 * a refactor to "just call do_action()" would do, and the WordPress bridge
	 * below would keep that regression green on its own.
	 */
	public function test_a_filled_slot_carries_what_the_add_on_registered(): void {
		$registry = Seam::registry();
		$actions  = new ArrayObject( array( 'view' ) );

		$registry->fill(
			Seam::SLOT_ORDER_ACTIONS,
			static function ( ArrayObject $collected ): void {
				$collected->append( 'quick-edit' );
			}
		);

		$registry->run( Seam::SLOT_ORDER_ACTIONS, $actions );

		self::assertSame( array( 'view', 'quick-edit' ), $actions->getArrayCopy() );
	}

	/**
	 * A third party must reach the seam through the WordPress hook alone.
	 *
	 * Nobody outside this codebase should need to know SlotRegistry exists.
	 * PRD 9.4 published do_action() names; those names keep working because
	 * run() bridges to $wp_filter after calling its own fills.
	 *
	 * Turns red if: the bridge is dropped, or the hook name changes shape.
	 */
	public function test_a_third_party_reaches_the_seam_through_the_wordpress_hook_alone(): void {
		$fields = new ArrayObject( array( 'order_number' ) );

		add_action(
			'mhmorderfinder_register_search_fields',
			static function ( ArrayObject $collected ): void {
				$collected->append( 'vat_number' );
			}
		);

		Seam::registry()->run( Seam::SLOT_SEARCH_FIELDS, $fields );

		self::assertSame( array( 'order_number', 'vat_number' ), $fields->getArrayCopy() );
	}

	/**
	 * The seam must be declared before anything could fill it.
	 *
	 * A Pro add-on loads in the same request and hooks plugins_loaded too. If
	 * Lite declared its slots at, say, init, every Pro fill would throw. Lite
	 * declares at plugins_loaded priority 0 so it is first regardless.
	 *
	 * Turns red if: the declaration moves to a later hook or a later priority.
	 *
	 * Asserting only that the slots are declared BY NOW would not catch that:
	 * by the time a test runs, init has fired too, so a declaration moved to
	 * init would stay green while every Pro fill on plugins_loaded threw. The
	 * hook registration itself is what has to be pinned.
	 */
	public function test_the_seam_is_declared_before_anything_could_fill_it(): void {
		self::assertGreaterThan( 0, did_action( 'plugins_loaded' ) );

		self::assertSame(
			0,
			has_action( 'plugins_loaded', array( Seam::class, 'declare_slots' ) ),
			'The declaration must run at plugins_loaded priority 0, ahead of any add-on.'
		);

		self::assertTrue(
			Seam::registry()->is_declared( Seam::SLOT_SEARCH_FIELDS ),
			'The seam was not ready by the time plugins_loaded had run.'
		);
	}

	/**
	 * The free core must never ask whether a paid tier exists.
	 *
	 * ui-core ships Seam\Capabilities and the whole package is shipped, so the
	 * class is present in vendor/. Lite must not call it. $caps->has('x') is
	 * Mode::isPro() wearing a different shirt - the edition check the house's
	 * WordPress.org record was rejected over. Seam inversion runs the other
	 * way: Lite never asks; Pro adds at the extension point, and if it does not
	 * add, the feature is absent because nothing added it.
	 *
	 * This is an ABSENCE defect, so it needs its own probe: a linter flags a
	 * line that is there, never a question that should not have been asked.
	 *
	 * Turns red if: any file under src/ mentions Capabilities, or the seam
	 * grows a capabilities() accessor.
	 */
	public function test_the_free_core_never_asks_whether_a_paid_tier_exists(): void {
		$files = glob( dirname( __DIR__ ) . '/src/*.php' );
		self::assertNotEmpty( $files, 'Nothing under src/ was scanned; this probe would be vacuous.' );

		foreach ( $files as $file ) {
			$code = self::code_without_comments( $file );

			// Positive control: the probe must still be able to SEE code, or
			// its silence below would mean nothing.
			self::assertStringContainsString(
				'SlotRegistry',
				$code,
				sprintf( 'The probe read no code out of %s; its verdict would be vacuous.', basename( $file ) )
			);

			self::assertStringNotContainsString(
				'Capabilities',
				$code,
				sprintf( '%s asks whether a paid tier exists.', basename( $file ) )
			);
		}

		self::assertFalse(
			method_exists( Seam::class, 'capabilities' ),
			'The seam must not expose a capability accessor; see docs/faz-1/01-seam-contract-decision.md.'
		);
	}

	/**
	 * A file's code with every comment and docblock removed.
	 *
	 * The two probes that scan source are asking what the plugin DOES, not what
	 * it explains. Both decisions they pin - not calling Capabilities, not
	 * requiring Composer's autoloader - are documented in the very files being
	 * scanned, so a raw string search flags the explanation as the offence.
	 * Measured: it did, on the first run.
	 *
	 * @param string $file Absolute path.
	 * @return string
	 */
	private static function code_without_comments( string $file ): string {
		$code = '';

		foreach ( token_get_all( (string) file_get_contents( $file ) ) as $token ) {
			if ( ! is_array( $token ) ) {
				$code .= $token;
				continue;
			}

			if ( T_COMMENT === $token[0] || T_DOC_COMMENT === $token[0] ) {
				continue;
			}

			$code .= $token[1];
		}

		return $code;
	}

	/**
	 * The seam must load without Composer's autoloader.
	 *
	 * The release archive keeps only vendor/mhm/ui-core; vendor/autoload.php
	 * and vendor/composer/ are not shipped. A class reachable only through
	 * Composer would therefore be fatal in the distributed plugin while every
	 * gate here stayed green, because the gates run against a tree that still
	 * has a vendor directory.
	 *
	 * Turns red if: an autoload section is added to composer.json and relied
	 * on, or the plugin file starts requiring vendor/autoload.php.
	 */
	public function test_the_seam_loads_without_composers_autoloader(): void {
		$reflected = new ReflectionClass( Seam::class );

		self::assertSame(
			realpath( dirname( __DIR__ ) . '/src/Seam.php' ),
			realpath( (string) $reflected->getFileName() ),
			'Seam was loaded from somewhere other than this plugin src/ tree.'
		);

		$code = self::code_without_comments( MHMORDERFINDER_PLUGIN_FILE );

		// Positive control: the probe must still be able to see the plugin's
		// real require, or finding no Composer autoload would prove nothing.
		self::assertStringContainsString(
			'register.php',
			$code,
			'The probe read no require out of the plugin file; its verdict would be vacuous.'
		);

		self::assertStringNotContainsString(
			'vendor/autoload.php',
			$code,
			'The shipped archive has no vendor/autoload.php; requiring it is fatal after release.'
		);
	}
}
