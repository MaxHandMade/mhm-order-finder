<?php
/**
 * Source strings and the bundled Turkish catalog.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests;

use MHMOrderFinder\Admin\AdminPage;
use MHMOrderFinder\Search\Backfill;
use WP_UnitTestCase;

final class TranslationTest extends WP_UnitTestCase {

	/**
	 * Decision K-010: the product name is always "MHM Order Finder".
	 *
	 * Reads string literals, not the catalog: a string the extractor drops
	 * would otherwise escape the rule too.
	 *
	 * Turns red if: a string a user can see says "Order Finder" on its own.
	 */
	public function test_the_product_name_is_never_shortened(): void {
		$root  = dirname( __DIR__ );
		$files = array_merge(
			array( $root . '/mhm-order-finder.php', $root . '/uninstall.php' ),
			$this->files_in( $root . '/src', 'php' ),
			$this->files_in( $root . '/src-react', 'jsx' ),
			$this->files_in( $root . '/src-react', 'js' )
		);
		$short = array();
		$full  = 0;

		foreach ( $files as $file ) {
			preg_match_all( '/([\'"])((?:(?!\1)[^\\\\\n]|\\\\.)*)\1/', (string) file_get_contents( $file ), $literals );

			foreach ( $literals[2] as $literal ) {
				$full += substr_count( $literal, 'MHM Order Finder' );

				if ( preg_match( '/(?<!MHM )Order ?Finder\b/', $literal ) && ! str_contains( $literal, 'MHMOrderFinder' ) ) {
					$short[] = basename( $file ) . ': ' . $literal;
				}
			}
		}

		self::assertGreaterThan( 5, $full, 'The scan did not find the full name, so it proves nothing about the short one.' );
		self::assertSame( array(), $short );
	}

	/**
	 * Decision K-011: one title, in the plugin header and in readme.txt.
	 */
	public function test_the_title_is_the_same_in_the_header_and_the_readme(): void {
		$root   = dirname( __DIR__ );
		$title  = 'MHM Order Finder – Admin Order Search for WooCommerce';
		$header = get_file_data( $root . '/mhm-order-finder.php', array( 'name' => 'Plugin Name' ) );

		self::assertSame( $title, $header['name'] );
		self::assertStringStartsWith( '=== ' . $title . " ===\n", str_replace( "\r\n", "\n", (string) file_get_contents( $root . '/readme.txt' ) ) );
	}

	/**
	 * WordPress finds the screen's Turkish file by itself: right folder, right
	 * name, readable content.
	 *
	 * Turns red if: the .json is missing or named after another path, or the
	 * script is registered without its translations.
	 */
	public function test_the_react_screen_is_translated(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$hooks = $GLOBALS['admin_page_hooks'] ?? array();
		$menu  = $GLOBALS['menu'] ?? array();

		$GLOBALS['admin_page_hooks']['woocommerce'] = 'woocommerce';
		AdminPage::register_menu();
		AdminPage::enqueue_assets( 'woocommerce_page_' . AdminPage::MENU_SLUG );
		$script = wp_scripts()->registered[ AdminPage::SCRIPT_HANDLE ];

		add_filter( 'pre_determine_locale', static fn(): string => 'tr_TR' );
		$json = load_script_textdomain( AdminPage::SCRIPT_HANDLE, (string) $script->textdomain, (string) $script->translations_path );

		wp_deregister_script( AdminPage::SCRIPT_HANDLE );
		$GLOBALS['admin_page_hooks'] = $hooks;
		$GLOBALS['menu']             = $menu;

		self::assertIsString( $json, 'WordPress found no Turkish file for the React screen.' );
		$messages = json_decode( $json, true )['locale_data']['messages'];
		self::assertSame( array( 'Siparişleri ara' ), $messages['Search Orders'] );
		self::assertCount( 2, $messages['Showing %s matching order.'] );
	}

	/**
	 * The PHP side: WordPress loads the .l10n.php next to the .mo it is given.
	 *
	 * Turns red if: the compiled file is broken, or a plural form is lost.
	 */
	public function test_the_php_strings_are_translated(): void {
		$languages = dirname( __DIR__ ) . '/languages/mhm-order-finder-tr_TR';
		add_filter( 'pre_determine_locale', static fn(): string => 'tr_TR' );

		foreach ( array( 'php', 'mo' ) as $format ) {
			add_filter( 'translation_file_format', $use = static fn(): string => $format );
			unload_textdomain( 'mhm-order-finder' );
			self::assertTrue( load_textdomain( 'mhm-order-finder', $languages . '.mo', 'tr_TR' ), $format );

			self::assertSame( 'Sipariş bulunamadı.', __( 'Order not found.', 'mhm-order-finder' ), $format );
			$plural = _n(
				'MHM Order Finder is indexing %s existing order in the background so phone, name, company, address, and tracking searches cover your store history.',
				'MHM Order Finder is indexing %s existing orders in the background so phone, name, company, address, and tracking searches cover your store history.',
				5,
				'mhm-order-finder'
			);
			self::assertStringContainsString( '%s mevcut sipariş', $plural, $format );

			unload_textdomain( 'mhm-order-finder' );
			remove_filter( 'translation_file_format', $use );
		}
	}

	/**
	 * Any plugin may ask for the cron schedules before after_setup_theme. A
	 * translated label would then make WordPress report our text domain as
	 * loaded too early (measured 2026-12-24, once a Turkish file existed).
	 */
	public function test_the_cron_schedule_asks_for_no_translation(): void {
		$asked = array();
		add_filter(
			'gettext_mhm-order-finder',
			static function ( string $translation, string $text ) use ( &$asked ): string {
				$asked[] = $text;
				return $translation;
			},
			10,
			2
		);

		self::assertNotEmpty( Backfill::register_cron_schedule( array() ) );
		self::assertSame( array(), $asked );
	}

	/**
	 * @return list<string>
	 */
	private function files_in( string $dir, string $extension ): array {
		$found = array();

		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( $extension === $file->getExtension() && ! str_contains( $file->getFilename(), '.test.' ) ) {
				$found[] = $file->getPathname();
			}
		}

		return $found;
	}
}
