<?php
/**
 * MinifiedFileSniff
 *
 * @package PluginCheck
 */

namespace PluginCheckCS\PluginCheck\Sniffs\CodeAnalysis;

use WordPressCS\WordPress\Sniff;

/**
 * Detects minified PHP files.
 *
 * @since 2.3.0
 */
final class MinifiedFileSniff extends Sniff {

	/**
	 * Number of consecutive statements and code blocks on a single line from which a file is considered minified.
	 *
	 * @since 2.3.0
	 *
	 * @var int
	 */
	const LIMIT_PER_LINE = 20;

	/**
	 * Returns an array of tokens this test wants to listen for.
	 *
	 * @since 2.3.0
	 *
	 * @return array<int|string>
	 */
	public function register() {
		return array(
			T_OPEN_TAG,
			T_OPEN_TAG_WITH_ECHO,
		);
	}

	/**
	 * Processes this test, when one of its tokens is encountered.
	 *
	 * Line length is not used, because arrays, HTML and SVG in readable files can be on very long lines.
	 *
	 * @since 2.3.0
	 *
	 * @param int $stackPtr The position of the current token in the stack.
	 * @return int Integer stack pointer to skip the rest of the file.
	 */
	public function process_token( $stackPtr ) {
		$line  = 0;
		$count = 0;

		for ( $i = $stackPtr; $i < $this->phpcsFile->numTokens; $i++ ) {
			// Only count consecutive code, so that short PHP tags between HTML on one line are allowed.
			if ( T_CLOSE_TAG === $this->tokens[ $i ]['code'] ) {
				$count = 0;
				continue;
			}

			if ( T_SEMICOLON !== $this->tokens[ $i ]['code'] && T_OPEN_CURLY_BRACKET !== $this->tokens[ $i ]['code'] ) {
				continue;
			}

			if ( $line !== $this->tokens[ $i ]['line'] ) {
				$line  = $this->tokens[ $i ]['line'];
				$count = 0;
			}

			++$count;

			if ( $count >= self::LIMIT_PER_LINE ) {
				$error = 'File appears to be minified. Replace it with its readable source file.';
				$this->phpcsFile->addError( $error, $i, 'Found' );
				break;
			}
		}

		return $this->phpcsFile->numTokens;
	}
}
