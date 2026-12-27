Feature: Test that file paths are reported relative to the plugin.

  Background:
    Given a WP install with the Plugin Check plugin

  Scenario: Check a symlinked plugin directory
    Given a external/foo-bar-wp/foo-bar-wp.php file:
      """
      <?php
      /**
       * Plugin Name: Foo Bar WP
       * Plugin URI: https://foo-bar.com
       * Description: Custom plugin.
       * Version: 0.1.0
       * License: GPL-2.0+
       */

      echo mt_rand( 10, 100 );
      """
    And I run `ln -s {RUN_DIR}/external/foo-bar-wp {RUN_DIR}/linked`

    When I run the WP-CLI command `plugin check {RUN_DIR}/linked --fields=code,type --format=csv`
    Then STDOUT should contain:
      """
      FILE: foo-bar-wp.php
      """
    And STDOUT should contain:
      """
      trademarked_term,WARNING
      """
    And STDOUT should contain:
      """
      WordPress.WP.AlternativeFunctions.rand_mt_rand,ERROR
      """
    And STDOUT should not contain:
      """
      /foo-bar-wp.php
      """

  Scenario: Check a single file plugin in a symlinked plugins directory
    Given a wp-content/plugins/foo-single.php file:
      """
      <?php
      /**
       * Plugin Name: Foo Bar WP
       * Plugin URI: https://foo-bar.com
       * Description: Custom plugin.
       * Version: 0.1.0
       * License: GPL-2.0+
       */

      echo mt_rand( 10, 100 );
      """
    And I run `mv {RUN_DIR}/wp-content/plugins {RUN_DIR}/real-plugins`
    And I run `ln -s {RUN_DIR}/real-plugins {RUN_DIR}/wp-content/plugins`

    When I run the WP-CLI command `plugin check foo-single.php --fields=code,type --format=csv`
    Then STDOUT should contain:
      """
      FILE: foo-single.php
      """
    And STDOUT should not contain:
      """
      /foo-single.php
      """
    And STDOUT should not contain:
      """
      hello.php
      """

  Scenario: Check a plugin slug from the plugins directory
    Given a wp-content/plugins/foo-bar-wp/foo-bar-wp.php file:
      """
      <?php
      /**
       * Plugin Name: Foo Bar WP
       * Plugin URI: https://foo-bar.com
       * Description: Custom plugin.
       * Version: 0.1.0
       * License: GPL-2.0+
       */

      echo mt_rand( 10, 100 );
      """

    When I run `wp plugin check foo-bar-wp --fields=code,type --format=csv` from 'wp-content/plugins'
    Then STDOUT should contain:
      """
      FILE: foo-bar-wp.php
      """
    And STDOUT should contain:
      """
      WordPress.WP.AlternativeFunctions.rand_mt_rand,ERROR
      """
    And STDOUT should not contain:
      """
      /foo-bar-wp.php
      """

  Scenario: Check a plugin directory given as a relative path
    Given a foo-bar-wp/foo-bar-wp.php file:
      """
      <?php
      /**
       * Plugin Name: Foo Bar WP
       * Plugin URI: https://foo-bar.com
       * Description: Custom plugin.
       * Version: 0.1.0
       * License: GPL-2.0+
       */

      echo mt_rand( 10, 100 );
      """

    When I run the WP-CLI command `plugin check ./foo-bar-wp --fields=code,type --format=csv`
    Then STDOUT should contain:
      """
      FILE: foo-bar-wp.php
      """
    And STDOUT should contain:
      """
      WordPress.WP.AlternativeFunctions.rand_mt_rand,ERROR
      """
    And STDOUT should not contain:
      """
      /foo-bar-wp.php
      """
