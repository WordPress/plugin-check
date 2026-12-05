<?php

/**
 * Shipped code, not listed in .distignore, so it is always scanned.
 */

$city = 'Surat';

// This will cause a WordPress.WP.I18n.MissingTranslatorsComment error as it has no translators comment.
sprintf(
	__( 'Your city is %s.', 'test-plugin-distignore' ),
	$city
);
