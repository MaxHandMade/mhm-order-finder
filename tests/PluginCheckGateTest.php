<?php
/**
 * Whether the Plugin Check gate can tell "clean" from "did not look".
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests;

use WP_UnitTestCase;

/**
 * Runs bin/check-plugin-check.php against a WP-CLI stand-in.
 *
 * The real tool runs in its own CI job. What it cannot show there is how the
 * gate behaves on the answers it never gets on a healthy day: a crash, a blind
 * run, a finding in the dependency. The stand-in gives those answers, and
 * refuses to answer at all unless the files were staged where the real tool
 * would read them.
 */
final class PluginCheckGateTest extends WP_UnitTestCase {

	private const PROBE = '{"file":"%szz-gate-probe.php","line":9,"type":"ERROR","code":"WordPress.Security.EscapeOutput.OutputNotEscaped","message":"probe"}';

	/**
	 * One archive for every test; building it is the slow part.
	 *
	 * @var string
	 */
	private static $zip = '';

	/**
	 * Throwaway WordPress root.
	 *
	 * @var string
	 */
	private $wp = '';

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		self::$zip = sys_get_temp_dir() . '/of-pcp-' . uniqid() . '.zip';
		exec( 'php ' . escapeshellarg( dirname( __DIR__ ) . '/bin/build-release.php' ) . ' --output ' . escapeshellarg( self::$zip ) );
	}

	public static function tear_down_after_class(): void {
		unlink( self::$zip );
		parent::tear_down_after_class();
	}

	public function set_up(): void {
		parent::set_up();

		$this->wp = sys_get_temp_dir() . '/of-pcp-' . uniqid();
		mkdir( $this->wp . '/wp-content/plugins/plugin-check', 0777, true );
		file_put_contents( $this->wp . '/wp-load.php', '<?php' );
		file_put_contents( $this->wp . '/wp-content/plugins/plugin-check/plugin.php', "<?php\n/**\n * Version: 0.0.1\n */\n" );
		file_put_contents(
			$this->wp . '/wp-stub.php',
			'<?php
$slug = $argv[3];
$dir  = __DIR__ . "/wp-content/plugins/" . $slug;
$main = "mhm-order-finder" === $slug ? "/vendor/mhm/ui-core/bootstrap.php" : "/mhm/ui-core/bootstrap.php";
if ( ! is_file( $dir . "/" . $slug . ".php" ) || ! is_file( $dir . $main ) || ! is_file( $dir . "/zz-gate-probe.php" ) ) {
	echo "nothing staged for " . $slug;
	exit( 1 );
}
echo file_get_contents( __DIR__ . "/" . $slug . ".answer" );
'
		);

		$this->answer( 'mhm-order-finder', '[' . sprintf( self::PROBE, '' ) . ']' );
		$this->answer( 'mhm-order-finder-dependencies', '[' . sprintf( self::PROBE, '' ) . ']' );
	}

	public function tear_down(): void {
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $this->wp, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
		}

		rmdir( $this->wp );
		parent::tear_down();
	}

	private function answer( string $slug, string $output ): void {
		file_put_contents( $this->wp . '/' . $slug . '.answer', $output );
	}

	/**
	 * @return array{code:int, out:string}
	 */
	private function run_gate(): array {
		$lines = array();
		$code  = 0;
		exec(
			'php ' . escapeshellarg( dirname( __DIR__ ) . '/bin/check-plugin-check.php' )
			. ' --wp=' . escapeshellarg( $this->wp )
			. ' --zip=' . escapeshellarg( self::$zip )
			. ' --wp-bin=' . escapeshellarg( $this->wp . '/wp-stub.php' ) . ' 2>&1',
			$lines,
			$code
		);

		return array(
			'code' => $code,
			'out'  => implode( "\n", $lines ),
		);
	}

	public function test_clean_answers_pass_and_leave_nothing_behind(): void {
		$result = $this->run_gate();

		self::assertSame( 0, $result['code'], $result['out'] );
		self::assertSame(
			array( 'plugin-check' ),
			array_values( array_diff( scandir( $this->wp . '/wp-content/plugins' ), array( '.', '..' ) ) )
		);
	}

	/**
	 * Warnings are not tolerated either: none is left, so none is accepted.
	 */
	public function test_a_warning_fails(): void {
		$this->answer(
			'mhm-order-finder',
			'[' . sprintf( self::PROBE, '' ) . ',{"file":"src/Plugin.php","line":7,"type":"WARNING","code":"Some.Rule","message":"why"}]'
		);

		$result = $this->run_gate();

		self::assertSame( 1, $result['code'], $result['out'] );
		self::assertStringContainsString( 'src/Plugin.php:7 WARNING Some.Rule', $result['out'] );
	}

	/**
	 * Plugin Check skips every vendor directory, so the dependency is checked
	 * from a copy. A finding there must be reported at the path that ships.
	 */
	public function test_a_finding_in_the_shipped_dependency_fails(): void {
		$this->answer(
			'mhm-order-finder-dependencies',
			'[' . sprintf( self::PROBE, '' ) . ',{"file":"mhm/ui-core/src/Loader.php","line":3,"type":"ERROR","code":"Some.Rule","message":"why"}]'
		);

		$result = $this->run_gate();

		self::assertSame( 1, $result['code'], $result['out'] );
		self::assertStringContainsString( 'vendor/mhm/ui-core/src/Loader.php:3 ERROR Some.Rule', $result['out'] );
	}

	/**
	 * The copy has no readme and a made-up header; that says nothing about us.
	 */
	public function test_findings_about_the_copy_itself_are_ignored(): void {
		$this->answer(
			'mhm-order-finder-dependencies',
			'[' . sprintf( self::PROBE, '' ) . ',{"file":"readme.txt","line":0,"type":"ERROR","code":"no_plugin_readme","message":"why"}]'
		);

		self::assertSame( 0, $this->run_gate()['code'] );
	}

	/**
	 * @dataProvider provide_answers_that_measure_nothing
	 */
	public function test_an_answer_that_measured_nothing_is_not_clean( string $slug, string $output ): void {
		$this->answer( $slug, $output );

		$result = $this->run_gate();

		self::assertSame( 2, $result['code'], $result['out'] );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function provide_answers_that_measure_nothing(): array {
		$other = '[{"file":"src/Plugin.php","line":7,"type":"ERROR","code":"Some.Rule","message":"why"}]';

		return array(
			'success without seeing the probe' => array( 'mhm-order-finder', 'Success: Checks complete. No errors found.' ),
			'findings without the probe'       => array( 'mhm-order-finder', $other ),
			'blind to the dependency'          => array( 'mhm-order-finder-dependencies', 'Success: Checks complete. No errors found.' ),
			'out of memory'                    => array( 'mhm-order-finder', 'PHP Fatal error: Allowed memory size exhausted' ),
			'empty'                            => array( 'mhm-order-finder', '' ),
		);
	}

	public function test_a_missing_plugin_check_is_not_clean(): void {
		unlink( $this->wp . '/wp-content/plugins/plugin-check/plugin.php' );

		self::assertSame( 2, $this->run_gate()['code'] );
	}

	/**
	 * On a development site that directory is the working copy.
	 */
	public function test_an_existing_plugin_directory_is_never_replaced(): void {
		$existing = $this->wp . '/wp-content/plugins/mhm-order-finder';
		mkdir( $existing );
		file_put_contents( $existing . '/work.txt', 'mine' );

		self::assertSame( 2, $this->run_gate()['code'] );
		self::assertSame( 'mine', file_get_contents( $existing . '/work.txt' ) );
	}
}
