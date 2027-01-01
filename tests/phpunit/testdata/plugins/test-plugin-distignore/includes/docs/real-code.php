<?php

/**
 * Nested documentation example. The unanchored "docs" entry in .distignore matches at any depth, as in .gitignore, so this is excluded too.
 */

$city = 'Surat';

// This will cause a WordPress.WP.I18n.MissingTranslatorsComment error as it has no translators comment.
sprintf(
	__( 'Your city is %s.', 'test-plugin-distignore' ),
	$city
);
