<?php
/**
 * Tests for the Dist_Ignore_Utility class.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Checker\Check_Context;
use WordPress\Plugin_Check\Checker\Checks;
use WordPress\Plugin_Check\Checker\Checks\General\I18n_Usage_Check;
use WordPress\Plugin_Check\Utilities\Dist_Ignore_Utility;

class Dist_Ignore_Utility_Tests extends WP_UnitTestCase {

	/**
	 * Temporary plugin directories created by a test.
	 *
	 * @var array
	 */
	private $temp_dirs = array();

	public function tear_down() {
		foreach ( $this->temp_dirs as $dir ) {
			$this->remove_dir( $dir );
		}
		$this->temp_dirs = array();

		parent::tear_down();
	}

	public function test_get_exclusions() {
		$exclusions = Dist_Ignore_Utility::get_exclusions( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore' );

		// "/bin/" is anchored; "docs" is unanchored, so it matches at any depth.
		$this->assertSame(
			array( '/bin', '/docs', '/includes/docs' ),
			$exclusions['directories']
		);

		// "*.map" matches at any depth, "!/assets/keep.map" re-includes one,
		// and "src/**/*.scss" matches through any number of directories.
		$this->assertSame(
			array( '/.distignore', '/assets/app.js.map', '/src/styles/main.scss' ),
			$exclusions['files']
		);
		$this->assertSame( '', Dist_Ignore_Utility::get_warning() );
	}

	public function test_get_exclusions_without_ignore_file() {
		$exclusions = Dist_Ignore_Utility::get_exclusions( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-pcpignore' );

		$this->assertSame(
			array(
				'directories' => array(),
				'files'       => array(),
			),
			$exclusions
		);
		$this->assertSame( '', Dist_Ignore_Utility::get_warning() );
	}

	public function test_get_exclusions_for_single_file_plugin() {
		$exclusions = Dist_Ignore_Utility::get_exclusions( WP_PLUGIN_DIR . '/foo-single.php' );

		$this->assertSame(
			array(
				'directories' => array(),
				'files'       => array(),
			),
			$exclusions
		);
		$this->assertSame( '', Dist_Ignore_Utility::get_warning() );
	}

	public function test_apply_exclusions_skips_distignored_files() {
		$checks_to_run = array(
			new I18n_Usage_Check(),
		);

		add_filter(
			'wp_plugin_check_checks',
			function () {
				return array(
					'i18n_usage_check' => new I18n_Usage_Check(),
				);
			}
		);

		// Without exclusions, every PHP file with an i18n error is reported:
		// bin/build.php, docs/example.php, includes/docs/real-code.php and includes/shipped.php.
		$check_context   = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore/load.php' );
		$results_without = ( new Checks() )->run_checks( $check_context, $checks_to_run );

		$this->assertSame( 4, $results_without->get_error_count() );

		// With .distignore exclusions, only the shipped file is scanned.
		Dist_Ignore_Utility::apply_exclusions( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore' );

		$check_context = new Check_Context( UNIT_TESTS_PLUGIN_DIR . 'test-plugin-distignore/load.php' );
		$results_with  = ( new Checks() )->run_checks( $check_context, $checks_to_run );

		$this->assertSame( 1, $results_with->get_error_count() );
		$this->assertArrayHasKey( 'includes/shipped.php', $results_with->get_errors() );
	}

	public function test_get_exclusions_negation_inside_excluded_directory() {
		$plugin_dir = $this->make_plugin(
			array( '/bin/', '!/bin/keep.php' ),
			array( 'bin/keep.php', 'bin/build.php', 'bin/tools/run.php', 'load.php' )
		);

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		// bin/keep.php ships, so it must be scanned; the rest of bin is excluded.
		$this->assertSame( array( '/bin/tools' ), $exclusions['directories'] );
		$this->assertSame( array( '/bin/build.php' ), $exclusions['files'] );
	}

	public function test_get_exclusions_negation_not_matching_collapses_directory() {
		$plugin_dir = $this->make_plugin(
			array( '/bin/', '!/bin/keep.php' ),
			array( 'bin/build.php', 'load.php' )
		);

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		$this->assertSame( array( '/bin' ), $exclusions['directories'] );
		$this->assertSame( array(), $exclusions['files'] );
	}

	public function test_get_exclusions_last_matching_rule_wins() {
		$plugin_dir = $this->make_plugin(
			array( '!/bin/keep.php', '/bin/' ),
			array( 'bin/keep.php', 'bin/build.php', 'load.php' )
		);

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		$this->assertSame( array( '/bin' ), $exclusions['directories'] );
		$this->assertSame( array(), $exclusions['files'] );
	}

	public function test_get_exclusions_directory_rule_does_not_match_file() {
		$plugin_dir = $this->make_plugin(
			array( 'docs/' ),
			array( 'docs', 'lib/docs/readme.php', 'load.php' )
		);

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		$this->assertSame( array( '/lib/docs' ), $exclusions['directories'] );
		$this->assertSame( array(), $exclusions['files'] );
	}

	public function test_get_exclusions_question_mark() {
		$plugin_dir = $this->make_plugin(
			array( 'file?.txt' ),
			array( 'file1.txt', 'file10.txt', 'sub/file2.txt', 'load.php' )
		);

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		$this->assertSame( array( '/file1.txt', '/sub/file2.txt' ), $exclusions['files'] );
	}

	public function test_get_exclusions_leading_double_star() {
		$plugin_dir = $this->make_plugin(
			array( '**/fixtures' ),
			array( 'fixtures/a.php', 'a/b/fixtures/c.php', 'load.php' )
		);

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		$this->assertSame( array( '/a/b/fixtures', '/fixtures' ), $exclusions['directories'] );
	}

	public function test_get_exclusions_ignores_empty_patterns() {
		$plugin_dir = $this->make_plugin(
			array( '/', '!', '!/', '# comment' ),
			array( 'load.php' )
		);

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		$this->assertSame(
			array(
				'directories' => array(),
				'files'       => array(),
			),
			$exclusions
		);
		$this->assertSame( '', Dist_Ignore_Utility::get_warning() );
	}

	public function test_get_exclusions_skips_always_ignored_directories() {
		$plugin_dir = $this->make_plugin(
			array( '*.map' ),
			array( 'vendor/lib/a.map', 'node_modules/pkg/b.map', 'assets/c.map', 'load.php' )
		);

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		$this->assertSame( array( '/assets/c.map' ), $exclusions['files'] );
	}

	public function test_get_exclusions_does_not_follow_symlinked_directories() {
		$plugin_dir = $this->make_plugin(
			array( '*.map' ),
			array( 'assets/c.map', 'load.php' )
		);

		if ( ! @symlink( $plugin_dir, $plugin_dir . '/loop' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$this->markTestSkipped( 'Symlinks are not supported.' );
		}

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		$this->assertSame( array( '/assets/c.map' ), $exclusions['files'] );
	}

	public function test_get_exclusions_unreadable_file() {
		$plugin_dir = $this->make_plugin( array( '/bin/' ), array( 'bin/build.php', 'load.php' ) );

		add_filter( 'wp_plugin_check_distignore_is_readable', '__return_false' );

		$exclusions = Dist_Ignore_Utility::get_exclusions( $plugin_dir );

		$this->assertSame(
			array(
				'directories' => array(),
				'files'       => array(),
			),
			$exclusions
		);
		$this->assertStringContainsString( 'could not be read and was ignored', Dist_Ignore_Utility::get_warning() );
	}

	public function test_get_cached_exclusions_reuses_result_until_rules_change() {
		$plugin_dir = $this->make_plugin( array( '*.map' ), array( 'a.map', 'load.php' ) );

		$this->assertSame( array( '/a.map' ), Dist_Ignore_Utility::get_cached_exclusions( $plugin_dir )['files'] );

		// A file added after the first call is not in the cached list, so it is scanned.
		file_put_contents( $plugin_dir . '/b.map', '' );
		$this->assertSame( array( '/a.map' ), Dist_Ignore_Utility::get_cached_exclusions( $plugin_dir )['files'] );
		$this->assertSame( array( '/a.map', '/b.map' ), Dist_Ignore_Utility::get_exclusions( $plugin_dir )['files'] );

		// Changing the rules resolves them again.
		file_put_contents( $plugin_dir . '/.distignore', "*.map\n/load.php\n" );
		$this->assertSame( array( '/a.map', '/b.map', '/load.php' ), Dist_Ignore_Utility::get_cached_exclusions( $plugin_dir )['files'] );
	}

	public function test_get_cached_exclusions_unreadable_file() {
		$plugin_dir = $this->make_plugin( array( '*.map' ), array( 'a.map', 'load.php' ) );

		Dist_Ignore_Utility::get_cached_exclusions( $plugin_dir );

		add_filter( 'wp_plugin_check_distignore_is_readable', '__return_false' );

		$this->assertSame( array(), Dist_Ignore_Utility::get_cached_exclusions( $plugin_dir )['files'] );
		$this->assertStringContainsString( 'could not be read and was ignored', Dist_Ignore_Utility::get_warning() );
	}

	/**
	 * Creates a temporary plugin directory with a .distignore file and empty files.
	 *
	 * @param array $rules .distignore lines.
	 * @param array $files Relative file paths to create.
	 * @return string The plugin directory.
	 */
	private function make_plugin( array $rules, array $files ) {
		$plugin_dir = untrailingslashit( wp_normalize_path( get_temp_dir() ) ) . '/pcp-distignore-' . wp_generate_password( 8, false );
		wp_mkdir_p( $plugin_dir );
		$this->temp_dirs[] = $plugin_dir;

		file_put_contents( $plugin_dir . '/.distignore', implode( "\n", $rules ) . "\n" );

		foreach ( $files as $file ) {
			wp_mkdir_p( dirname( $plugin_dir . '/' . $file ) );
			file_put_contents( $plugin_dir . '/' . $file, '' );
		}

		return $plugin_dir;
	}

	/**
	 * Removes a directory recursively, without following symlinks.
	 *
	 * @param string $dir Directory to remove.
	 */
	private function remove_dir( $dir ) {
		foreach ( new FilesystemIterator( $dir, FilesystemIterator::SKIP_DOTS ) as $item ) {
			if ( $item->isDir() && ! $item->isLink() ) {
				$this->remove_dir( $item->getPathname() );
			} else {
				unlink( $item->getPathname() );
			}
		}
		rmdir( $dir );
	}
}
