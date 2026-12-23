<?php
/**
 * Tests for the License_Utils trait.
 *
 * @package plugin-check
 */

use WordPress\Plugin_Check\Traits\License_Utils;

class License_Utils_Tests extends WP_UnitTestCase {

	use License_Utils;

	/**
	 * @dataProvider data_licenses_for_normalization
	 */
	public function test_license_normalization( $raw, $normalized ) {
		$result = $this->get_normalized_license( $raw );

		$this->assertSame( $normalized, $result );
	}

	/**
	 * @dataProvider data_license_identifiers
	 */
	public function test_license_identifier( $license, $validity ) {
		$result = $this->is_license_valid_identifier( $license );

		$this->assertSame( $validity, $result );
	}

	/**
	 * @dataProvider data_license_gpl_compatibility
	 */
	public function test_license_gpl_compatibility( $license, $validity ) {
		$result = $this->is_license_gpl_compatible( $license );

		$this->assertSame( $validity, $result );
	}

	/**
	 * @dataProvider data_raw_license_gpl_compatibility
	 */
	public function test_normalized_license_gpl_compatibility( $raw, $validity ) {
		$result = $this->is_license_gpl_compatible( $this->get_normalized_license( $raw ) );

		$this->assertSame( $validity, $result );
	}

	public function data_raw_license_gpl_compatibility() {
		return array(
			array( 'BSD-3-Clause', true ),
			array( 'BSD-2-Clause', true ),
			array( 'BSD 3 Clause', true ),
			array( 'BSD 2 Clause', true ),
			array( 'MIT', true ),
			array( 'Apache-2.0', true ),
			array( 'MPL-2.0', true ),
			array( 'GPL-2.0-or-later', true ),
			array( 'BSD-4-Clause', false ),
			array( 'BSD-3-Clause-No-Nuclear-License', false ),
			array( 'BSD-3-Clause-Clear', true ),
			array( 'BSD-3-Clause-License', true ),
			array( 'BSD-3-Clause OR GPL-2.0-or-later', true ),
			array( 'BSD 3 Clause No Nuclear License', false ),
			array( 'BSD-3-Clause No-Nuclear-License', false ),
			array( 'BSD-3-Clause-Clear-License', true ),
			array( 'BSD-3-Clause OR BSD-4-Clause', true ),
			array( 'BSD-2-Clause-Views', true ),
			array( 'BSD-2-Clause-Patent', true ),
			array( 'BSD 3 Clause License No Nuclear', false ),
			array( 'BSD-3-Clause License No-Nuclear', false ),
			array( 'BSD 3 Clause Clear No Nuclear', false ),
			array( 'BSD-3-Clause_No_Nuclear', false ),
			array( 'BSD-3-Clause (No Nuclear)', false ),
		);
	}

	public function data_licenses_for_normalization() {
		return array(
			array( 'GPLv2', 'GPL2' ),
			array( 'GPLv2 or later', 'GPL2' ),
			array( 'GPLv2  or  later', 'GPL2' ),
			array( 'GPLv2-or-later', 'GPL2' ),
			array( 'GPL v2 or later', 'GPL2' ),
			array( 'GPL-2.0', 'GPL2' ),
			array( 'GPL-2.0-or-later', 'GPL2' ),
			array( 'GNU General Public License v2.0 or later', 'GPL2' ),
			array( 'GPL-2.0+', 'GPL2' ),
			array( 'GNU General Public License (GPL) 2.0', 'GPL2' ),
			array( 'GPL version 2', 'GPL2' ),
			array( 'GPL version 2 or later', 'GPL2' ),

			array( 'GPLv3', 'GPL3' ),
			array( 'GPLv3 or later', 'GPL3' ),
			array( 'GPLv3  or  later', 'GPL3' ),
			array( 'GPLv3-or-later', 'GPL3' ),
			array( 'GPL v3 or later', 'GPL3' ),
			array( 'GPL-3.0', 'GPL3' ),
			array( 'GPL-3.0-or-later', 'GPL3' ),
			array( 'GNU General Public License v3.0 or later', 'GPL3' ),
			array( 'GPL-3.0+', 'GPL3' ),
			array( 'GNU General Public License (GPL) 3.0', 'GPL3' ),
			array( 'GPL version 3', 'GPL3' ),
			array( 'GPL version 3 or later', 'GPL3' ),

			array( 'Apache License, Version 2.0', 'Apache2' ),
			array( 'Apache License 2.0', 'Apache2' ),
			array( 'Apache License 2', 'Apache2' ),
			array( 'Apache 2.0', 'Apache2' ),
			array( 'Apache-2.0', 'Apache2' ),
			array( 'Apache 2', 'Apache2' ),

			array( 'MPL-1.0', 'MPL10' ),
			array( 'MPL-2.0', 'MPL20' ),

			array( 'The Unlicense', 'Unlicense' ),
			array( 'Unlicense', 'Unlicense' ),

			array( 'BlueOak-1.0.0', 'BlueOak' ),
			array( 'Blue Oak Model License 1.0.0', 'BlueOak' ),
			array( 'Blue Oak Model License', 'BlueOak' ),

			array( 'WTFPL', 'WTFPL' ),
			array( 'WTFPL v2', 'WTFPL' ),

			array( 'EUPL-1.1', 'EUPL' ),
			array( 'EUPL-1.2', 'EUPL' ),

			array( 'Do What The F*ck You Want To Public License', 'WTFPL' ),
			array( 'Do What The Fuck You Want To Public License', 'WTFPL' ),

			array( '0BSD', '0BSD' ),
			array( 'Zero-Clause BSD', '0BSD' ),
			array( 'BSD Zero Clause License', '0BSD' ),
			array( 'BSD-0-Clause', '0BSD' ),
			array( '0-clause BSD', '0BSD' ),
		);
	}

	public function data_license_identifiers() {
		return array(
			array( 'GPLv2', true ),
			array( 'GPL3', true ),
			array( 'mpl-2.0', true ),
			array( 'lgpl-3.0-or-later', true ),
			array( 'artistic-license-2.0 or MIT', true ),
			array( 'cc-by-sa-4.0 or cc-by-nc-4.0', true ),
			array( 'public-domain or unlicense', true ),
			array( 'EUPL-1.1', true ),
			array( 'EUPL-1.2', true ),
			array( 'AGPL-3.0-only', true ),
			array( 'BlueOak-1.0.0', true ),
			array( '0BSD', true ),

			array( 'MIT License', false ),
			array( 'GPL (v3)', false ),
			array( 'my_custom_license', false ),
			array( 'LGPL 3.0 or later', false ),
			array( 'GPL-2.0+ with font exception', false ),
		);
	}

	public function data_license_gpl_compatibility() {
		return array(
			array( 'GPL2', true ),
			array( 'GPL3', true ),
			array( 'MPL20', true ),
			array( 'MIT', true ),
			array( 'Apache2', true ),
			array( 'FreeBSD', true ),
			array( 'New BSD', true ),
			array( 'BSD-3-Clause', true ),
			array( 'BSD 3 Clause', true ),
			array( 'BSD3ClauseNoNuclearLicense', false ),
			array( 'BSD3Clause NoNuclearLicense', false ),
			array( 'BSD3ClauseLicense', true ),
			array( 'OpenLDAP', true ),
			array( 'Expat', true ),
			array( 'ISC', true ),
			array( 'CC0', true ),
			array( 'CC0-1.0', true ),
			array( 'CC0 1.0 Universal', true ),
			array( 'The Unlicense', true ),
			array( 'Unlicense', true ),
			array( 'WTFPL', true ),
			array( 'WTFPL v2', true ),
			array( 'Do What The F*ck You Want To Public License', true ),
			array( 'Do What The Fuck You Want To Public License', true ),
			array( 'EUPL-1.1', true ),
			array( 'EUPL-1.2', true ),
			array( 'BlueOak', true ),
			array( 'BlueOak-1.0.0', true ),
			array( '0BSD', true ),
			array( 'BSD2Clause', true ),
			array( 'BSD3Clause', true ),
			array( 'BSD-2-Clause', true ),
			array( 'BSD 2 Clause', true ),

			array( 'EPL', false ),
			array( 'MPL10', false ),
			array( 'YPL', false ),
			array( 'ZPL', false ),
			array( 'BSD4Clause', false ),
		);
	}
}
