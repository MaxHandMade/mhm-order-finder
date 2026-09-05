<?php
/**
 * The seam between this free plugin and a paid add-on.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder;

use MHMUiCore\Seam\SlotRegistry;

/**
 * The extension points PRD 9.4 publishes, declared in one place, up front.
 *
 * WHAT A SLOT IS, AND WHAT IT IS NOT
 *
 * A slot is somewhere a Pro add-on ADDS. It is never somewhere Lite withholds.
 * Every feature this plugin advertises works with all three slots empty: the
 * search runs, results render, an order opens. If a slot's emptiness ever
 * switched a feature off, that would be crippleware, which the WordPress.org
 * submission standard forbids and which the house already carries a rejection
 * over. The direction is the whole point - Lite never asks whether a paid tier
 * is present; Pro adds, and if nothing adds, the feature is simply absent
 * because nothing added it.
 *
 * For the same reason this class does NOT expose ui-core's Seam\Capabilities.
 * A `$caps->has( 'quick_edit' )` call is the free core asking "is the paid tier
 * here?" - Mode::isPro() wearing a different shirt, the exact shape a reviewer
 * greps for. The class ships in vendor/ because the package ships whole; it is
 * not called from here. Reopening that decision means editing
 * docs/faz-1/01-seam-contract-decision.md, not quietly adding an accessor.
 *
 * WHY DECLARE UP FRONT
 *
 * SlotRegistry rejects a fill for a slot nobody declared. That turns a typo in
 * an add-on into an exception during development instead of silence on a
 * paying customer's site - an extension point is precisely where a mistake
 * costs the most to notice late.
 *
 * WHY THE HOOK NAMES HAVE NO INFIX
 *
 * hook_name() bridges each slot to `mhmorderfinder_<slot>`. Those names are
 * this product's public surface: what a third party writes in add_action(),
 * what the documentation lists, what a reviewer greps. ui-core produced
 * `<prefix>_seam_<slot>` until v0.9.0, planting its own vocabulary into every
 * consumer's API; this plugin takes the plain shape the submission standard
 * endorses and passes no infix.
 */
final class Seam {

	public const SLOT_SEARCH_FIELDS = 'register_search_fields';

	public const SLOT_ORDER_ACTIONS = 'register_order_actions';

	public const SLOT_ADMIN_SECTIONS = 'register_admin_sections';

	/**
	 * The one registry for this product.
	 *
	 * @var SlotRegistry|null
	 */
	private static $registry = null;

	/**
	 * The registry Lite declares into and Pro fills.
	 *
	 * @return SlotRegistry
	 */
	public static function registry(): SlotRegistry {
		if ( null === self::$registry ) {
			// No infix: see the class docblock.
			self::$registry = new SlotRegistry( 'mhmorderfinder' );
		}

		return self::$registry;
	}

	/**
	 * Declare every slot, before anything could fill one.
	 *
	 * Wired to plugins_loaded priority 0. A Pro add-on loads in the same
	 * request and hooks plugins_loaded too; declaring at 0 puts this ahead of
	 * it regardless of plugin load order, so a fill never arrives at a
	 * registry that has not opened yet.
	 *
	 * @return void
	 */
	public static function declare_slots(): void {
		$registry = self::registry();

		if ( $registry->is_declared( self::SLOT_SEARCH_FIELDS ) ) {
			return;
		}

		$registry->declare_slot(
			self::SLOT_SEARCH_FIELDS,
			'Add a field the search accepts. Receives the field registry.'
		);
		$registry->declare_slot(
			self::SLOT_ORDER_ACTIONS,
			'Add a row action offered on a found order. Receives the action collection.'
		);
		$registry->declare_slot(
			self::SLOT_ADMIN_SECTIONS,
			'Add a section to the order detail view. Receives the section collection.'
		);
	}
}
