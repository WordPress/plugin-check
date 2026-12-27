<?php
/**
 * Plugin Name: PCP Admin E2E Fixture
 * Description: Deliberate findings for Plugin Check's isolated test site.
 * Version: 1.0.0
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: pcp-e2e-fixture
 *
 * @package plugin-check
 */

/**
 * I am bad (marker for the existing Behat add-on fixture).
 *
 * @param mixed $value Deliberately unescaped test value.
 */
function pcp_e2e_fixture_unescaped( $value ) {
	echo $value; // Deliberate late-escaping finding; never called.
}
