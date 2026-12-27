<?php
/**
 * Plugin Name: PCP Inactive Admin E2E Fixture
 * Description: Synthetic static check findings; no code runs on activation.
 * Version: 1.0.0
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: inactive-fixture
 *
 * @package inactive-fixture
 */

/**
 * I am bad (marker for the existing Behat add-on fixture).
 *
 * @param mixed $value Deliberately unescaped test value.
 */
function pcp_inactive_fixture_unescaped( $value ) {
	echo $value; // Deliberate static finding; never called.
}
