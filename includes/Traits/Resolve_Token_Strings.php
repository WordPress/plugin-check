<?php
/**
 * Trait WordPress\Plugin_Check\Traits\Resolve_Token_Strings
 *
 * @package plugin-check
 */

namespace WordPress\Plugin_Check\Traits;

/**
 * Trait to read PHP tokens and resolve the string value of expressions, constants included.
 *
 * @since 2.3.0
 */
trait Resolve_Token_Strings {

	/**
	 * Tokenizes a PHP file without whitespace and comments.
	 *
	 * @since 2.3.0
	 *
	 * @param string $file Absolute file path.
	 * @return array List of `array( int|string $id, string $text, int $line )`.
	 */
	private function get_significant_tokens( string $file ): array {
		$tokens = array();
		$line   = 1;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		foreach ( token_get_all( (string) file_get_contents( $file ) ) as $token ) {
			list( $id, $text ) = is_array( $token ) ? $token : array( $token, $token );

			if ( ! in_array( $id, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$tokens[] = array( $id, $text, $line );
			}

			$line += substr_count( $text, "\n" );
		}

		return $tokens;
	}

	/**
	 * Splits the expressions starting at the given index on top level commas.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens Significant tokens.
	 * @param int   $start  Index of the first token after the opening parenthesis or `=`.
	 * @return array List of expressions, each a list of tokens.
	 */
	private function get_expressions( array $tokens, int $start ): array {
		$expressions = array( array() );
		$depth       = 0;
		$count       = count( $tokens );

		for ( $i = $start; $i < $count; $i++ ) {
			$id = $tokens[ $i ][0];

			if ( 0 === $depth && ( ')' === $id || ';' === $id ) ) {
				break;
			}

			if ( 0 === $depth && ',' === $id ) {
				$expressions[] = array();
				continue;
			}

			if ( in_array( $id, array( '(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) {
				++$depth;
			} elseif ( in_array( $id, array( ')', ']', '}' ), true ) ) {
				--$depth;
			}

			$expressions[ count( $expressions ) - 1 ][] = $tokens[ $i ];
		}

		return $expressions;
	}

	/**
	 * Adds the `const` and `define()` values of one file.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens    Significant tokens.
	 * @param array $constants Expressions per constant name and declaring class.
	 */
	private function add_constants( array $tokens, array &$constants ) {
		$scopes = $this->get_class_scopes( $tokens );

		foreach ( $tokens as $i => $token ) {
			if ( T_CONST === $token[0] ) {
				// Each part is `[type] NAME = value`.
				foreach ( $this->get_expressions( $tokens, $i + 1 ) as $declaration ) {
					$equals = array_search( '=', array_column( $declaration, 0 ), true );
					if ( $equals ) {
						$constants[ $declaration[ $equals - 1 ][1] ][ $scopes[ $i ] ][] = array_slice( $declaration, $equals + 1 );
					}
				}
			} elseif ( 'define' === strtolower( ltrim( $token[1], '\\' ) ) && isset( $tokens[ $i + 1 ] ) && '(' === $tokens[ $i + 1 ][0] ) {
				$args = $this->get_expressions( $tokens, $i + 2 );
				if ( isset( $args[1][0] ) && 1 === count( $args[0] ) && T_CONSTANT_ENCAPSED_STRING === $args[0][0][0] ) {
					$constants[ substr( $args[0][0][1], 1, -1 ) ][''][] = $args[1];
				}
			}
		}
	}

	/**
	 * Maps every token to the class, interface or trait it is inside of.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens Significant tokens.
	 * @return string[] Class name per token index, empty outside of a class.
	 */
	private function get_class_scopes( array $tokens ): array {
		$scopes      = array();
		$pending     = '';
		$class_name  = '';
		$class_depth = 0;
		$depth       = 0;

		foreach ( $tokens as $i => $token ) {
			if ( in_array( $token[0], array( T_CLASS, T_INTERFACE, T_TRAIT ), true ) && isset( $tokens[ $i + 1 ] ) && T_STRING === $tokens[ $i + 1 ][0] ) {
				$pending = $tokens[ $i + 1 ][1];
			} elseif ( in_array( $token[0], array( '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) {
				++$depth;
				if ( '' !== $pending ) {
					$class_name  = $pending;
					$class_depth = $depth;
					$pending     = '';
				}
			} elseif ( '}' === $token[0] ) {
				if ( $depth === $class_depth ) {
					$class_name = '';
				}
				--$depth;
			}

			$scopes[ $i ] = $class_name;
		}

		return $scopes;
	}

	/**
	 * Resolves an expression made of string literals and constants.
	 *
	 * @since 2.3.0
	 *
	 * @param array  $expression List of tokens.
	 * @param array  $constants  Expressions per constant name and declaring class.
	 * @param string $class_name Class the expression is used in, for `self::` and `static::`.
	 * @param int    $depth      Current constant nesting level.
	 * @return string[] Possible values, empty if the expression can not be resolved.
	 */
	private function resolve_strings( array $expression, array $constants, string $class_name, int $depth = 0 ): array {
		$parts = array( array() );
		foreach ( $expression as $token ) {
			if ( '.' === $token[0] ) {
				$parts[] = array();
			} else {
				$parts[ count( $parts ) - 1 ][] = $token;
			}
		}

		$values = array( '' );
		foreach ( $parts as $part ) {
			if ( empty( $part ) || $depth > 3 ) {
				return array();
			}

			$options  = $this->resolve_part( $part, $constants, $class_name, $depth );
			$combined = array();
			foreach ( $values as $prefix ) {
				foreach ( $options as $option ) {
					$combined[] = $prefix . $option;
				}
			}
			$values = $combined;
		}

		return $values;
	}

	/**
	 * Resolves one concatenated part: a string literal or a constant.
	 *
	 * @since 2.3.0
	 *
	 * @param array  $part       List of tokens.
	 * @param array  $constants  Expressions per constant name and declaring class.
	 * @param string $class_name Class the part is used in.
	 * @param int    $depth      Current constant nesting level.
	 * @return string[] Possible values.
	 */
	private function resolve_part( array $part, array $constants, string $class_name, int $depth ): array {
		$last  = end( $part );
		$owner = '';

		if ( 1 === count( $part ) && T_CONSTANT_ENCAPSED_STRING === $last[0] ) {
			return array( substr( $last[1], 1, -1 ) );
		}

		if ( 3 === count( $part ) && T_DOUBLE_COLON === $part[1][0] ) {
			$segments = explode( '\\', $part[0][1] );
			$owner    = in_array( strtolower( $part[0][1] ), array( 'self', 'static' ), true ) ? $class_name : end( $segments );
		} elseif ( 1 !== count( $part ) ) {
			return array();
		}

		$declared = $constants[ ltrim( $last[1], '\\' ) ] ?? array();
		if ( isset( $declared[ $owner ] ) ) {
			$declared = array( $owner => $declared[ $owner ] );
		} elseif ( '' === $owner ) {
			// A bare name is never a class constant.
			$declared = array();
		}

		$options = array();

		// shortcut: namespaces are ignored, so classes with the same short name share their values.
		foreach ( $declared as $declaring_class => $values_of_class ) {
			foreach ( $values_of_class as $value ) {
				$options = array_merge( $options, $this->resolve_strings( $value, $constants, (string) $declaring_class, $depth + 1 ) );
			}
		}

		return $options;
	}
}
