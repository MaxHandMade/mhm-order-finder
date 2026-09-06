<?php
/**
 * The seam between this free plugin and a paid add-on.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder;

use MHMUiCore\Seam\SlotRegistry;
use RuntimeException;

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
	 * 🔴 THE SLOTS ARE DECLARED HERE, NOT ON A HOOK, AND THAT IS THE FIX FOR A
	 * REAL DEFECT.
	 *
	 * This class used to declare on plugins_loaded priority 0 and claim that
	 * put it "ahead of any add-on regardless of plugin load order". An
	 * independent audit showed the claim was false and the code below is what
	 * replaced it. WordPress sorts active_plugins on activation
	 * (wp-admin/includes/plugin.php, sort($current)), and
	 * "mhm-order-finder-pro/..." sorts BEFORE "mhm-order-finder/..." because
	 * "-" is 0x2D and "/" is 0x2F. The Pro file is therefore included first,
	 * registers its plugins_loaded callback first, and at equal priority
	 * WordPress calls it first. A Pro filling at priority 0 met a registry that
	 * had not opened: InvalidArgumentException, white screen, on a paying
	 * customer's site. A Pro that guarded with is_declared() would have gone
	 * silently dead instead - the failure this seam exists to prevent.
	 *
	 * No priority number fixes that, because any number can be tied. Declaring
	 * on first use does: whoever asks first gets an open registry, and hook
	 * order stops being part of the contract.
	 *
	 * @return SlotRegistry
	 */
	public static function registry(): SlotRegistry {
		if ( null === self::$registry ) {
			/*
			 * A Pro add-on that does NOT bundle ui-core gets SlotRegistry only
			 * once THIS plugin's register.php has run. Plugin files sort with
			 * "mhm-order-finder-pro/" before "mhm-order-finder/", so at
			 * plugins_loaded priority 0 that has not happened yet, and the
			 * `new` below would fatal with "Class not found" - a message that
			 * says nothing about what to do.
			 *
			 * It still fatals. But it fatals saying which line of the contract
			 * was broken, on the add-on author's first activation rather than
			 * in a support ticket. Loading ui-core from here instead would
			 * defeat the version arbitration the whole loader exists for.
			 */
			if ( ! class_exists( SlotRegistry::class ) ) {
				throw new RuntimeException(
					'mhm/ui-core has not booted yet. Fill the seam at plugins_loaded priority 1 or later: '
					. 'the package boots at priority 0, and an add-on loaded before this plugin runs first at equal priority.'
				);
			}

			// No infix: see the class docblock.
			$registry = new SlotRegistry( 'mhmorderfinder' );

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

			self::$registry = $registry;
		}

		return self::$registry;
	}

	/**
	 * Open the seam early, so its state does not depend on who asked first.
	 *
	 * Wired to plugins_loaded priority 0. This is no longer load-bearing -
	 * registry() declares on first use - but it keeps the seam in one
	 * predictable state from early in the request whether or not anything
	 * touches it, which makes a debugging session read the same way every time.
	 *
	 * 🔴 A NOTE FOR THE PRO AUTHOR: fill at plugins_loaded priority >= 1, not
	 * 0. Declaration order is handled, but ui-core itself boots at priority 0,
	 * and if the Pro add-on does not bundle its own copy of the package then
	 * SlotRegistry is only loaded once THIS plugin's register.php has run. At
	 * priority 0, with the Pro file loaded first, that has not happened yet.
	 *
	 * @return void
	 */
	public static function declare_slots(): void {
		self::registry();
	}
}
