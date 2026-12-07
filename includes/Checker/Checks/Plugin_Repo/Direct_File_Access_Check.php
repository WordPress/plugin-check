<?php
/**
 * Class Direct_File_Access_Check.
 *
 * @package plugin-check
 */

namespace WordPress\Plugin_Check\Checker\Checks\Plugin_Repo;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\ParserFactory;
use WordPress\Plugin_Check\Checker\Check_Categories;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks\Abstract_File_Check;
use WordPress\Plugin_Check\Traits\Amend_Check_Result;
use WordPress\Plugin_Check\Traits\Find_Uninstall;
use WordPress\Plugin_Check\Traits\Stable_Check;

/**
 * Check for direct file access protection in PHP files.
 *
 * Files that only contain a PHP class the risk of something funky happening
 * when directly accessed is pretty small. For files that contain procedural code,
 * functions and function calls, the chance of security risks is a lot bigger.
 *
 * This check verifies that PHP files have proper guards to prevent direct access,
 * using checks like: if ( ! defined( 'ABSPATH' ) ) exit;
 *
 * @since 1.8.0
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 */
class Direct_File_Access_Check extends Abstract_File_Check {

	use Amend_Check_Result;
	use Find_Uninstall;
	use Stable_Check;

	/**
	 * Gets the categories for the check.
	 *
	 * Every check must have at least one category.
	 *
	 * @since 1.8.0
	 *
	 * @return array The categories for the check.
	 */
	public function get_categories() {
		return array(
			Check_Categories::CATEGORY_SECURITY,
			Check_Categories::CATEGORY_PLUGIN_REPO,
		);
	}

	/**
	 * Amends the given result by running the check on the given list of files.
	 *
	 * @since 1.8.0
	 *
	 * @param Check_Result $result The check result to amend, including the plugin context to check.
	 * @param array        $files  List of absolute file paths.
	 */
	protected function check_files( Check_Result $result, array $files ) {
		// Only check PHP files.
		$php_files = self::filter_files_by_extension( $files, 'php' );

		$plugin_path = $result->plugin()->path();

		foreach ( $php_files as $file ) {
			// Skip uninstall.php files - they have their own check.
			if ( $this->is_uninstall_file( $file, $plugin_path ) ) {
				continue;
			}

			if ( ! $this->has_direct_access_protection( $file ) ) {
				if ( ! $this->is_valid_for_direct_access( $file ) ) {
					$this->add_result_error_for_file(
						$result,
						__( 'PHP file should prevent direct access. Add a check like: if ( ! defined( \'ABSPATH\' ) ) exit;', 'plugin-check' ),
						'missing_direct_file_access_protection',
						$file,
						0,
						0,
						'https://developer.wordpress.org/plugins/wordpress-org/common-issues/#direct-file-access',
						6
					);
				}
			}
		}
	}

	/**
	 * Removes PHP tag, comments, namespace and use statements from file contents.
	 *
	 * @since 1.8.0
	 *
	 * @param string $contents The file contents to clean.
	 * @return string Cleaned file contents.
	 */
	private function clean_file_contents( $contents ) {
		// Remove the opening PHP tag if present.
		$contents = preg_replace( '/^<\?php\s*/i', '', $contents );

		// Remove all comments.
		$contents = preg_replace( '/\/\*.*?\*\//s', '', $contents );
		$contents = preg_replace( '/\/\/.*$/m', '', $contents );
		$contents = preg_replace( '/#.*$/m', '', $contents );
		$contents = preg_replace( '/^\s*\*.*$/m', '', $contents );

		// Remove namespace and use statements (they don't execute code).
		$contents = preg_replace( '/namespace\s+[^{;]+(?:;|\{)/i', '', $contents );
		$contents = preg_replace( '/use\s+[^;]+;/i', '', $contents );

		return $contents;
	}

	/**
	 * Checks if a file has proper direct access protection.
	 *
	 * @since 1.8.0
	 *
	 * @param string $file The file path to check.
	 * @return bool True if the file has protection, false otherwise.
	 */
	private function has_direct_access_protection( $file ) {
		$contents = file_get_contents( $file );
		if ( false === $contents ) {
			return false;
		}

		// Try AST-based detection first for more accurate results.
		$parser = ( new ParserFactory() )->create( ParserFactory::PREFER_PHP7 );
		try {
			$ast = $parser->parse( $contents );
			if ( null !== $ast ) {
				if ( $this->has_direct_access_protection_ast( $ast ) ) {
					return true;
				}
			}
		} catch ( Error $e ) {
			// Fall through to token-based detection.
		}

		// Fallback to token-based detection.
		return $this->has_direct_access_protection_tokens( $contents );
	}

	/**
	 * Checks if AST contains proper direct access protection using AST parsing.
	 *
	 * @since 1.9.0
	 *
	 * @param array $ast The parsed AST nodes.
	 * @return bool True if protection found, false otherwise.
	 */
	private function has_direct_access_protection_ast( array $ast ) {
		$protected_vars = array( 'ABSPATH', 'WPINC' );

		foreach ( $ast as $node ) {
			$class = get_class( $node );

			// Everything after a `namespace Foo;` declaration is nested inside one Namespace_ node.
			if ( 'PhpParser\Node\Stmt\Namespace_' === $class ) {
				// @phpstan-ignore-next-line Access to property $stmts on PhpParser\Node\Stmt\Namespace_.
				if ( $this->has_direct_access_protection_ast( $node->stmts ) ) {
					return true;
				}
				continue;
			}

			if ( 'PhpParser\Node\Stmt\Expression' === $class ) {
				if ( $this->is_protection_expression( $node->expr, $protected_vars ) ) {
					return true;
				}
			}

			if ( 'PhpParser\Node\Stmt\If_' === $class ) {
				if ( $this->is_protection_if_statement( $node, $protected_vars ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Checks if an expression is a protection pattern (defined() || exit).
	 * Matches the internal scanner's approach.
	 *
	 * @since 1.9.0
	 *
	 * @param Expr  $expr            The expression to check.
	 * @param array $protected_vars  Array of protected variable names.
	 * @return bool True if protection pattern, false otherwise.
	 */
	private function is_protection_expression( $expr, array $protected_vars ) {
		$class = get_class( $expr );
		if ( 'PhpParser\Node\Expr\BinaryOp\BooleanOr' === $class ) {
			// @phpstan-ignore-next-line Access to property $left on PhpParser\Node\Expr\BinaryOp\BooleanOr.
			if ( ! empty( $expr->left ) && ! empty( $expr->right ) ) {
				// @phpstan-ignore-next-line Access to property $right on PhpParser\Node\Expr\BinaryOp\BooleanOr.
				if ( $this->check_defined_expr( $expr->left, $protected_vars ) ) {
					// @phpstan-ignore-next-line Access to property $right on PhpParser\Node\Expr\BinaryOp\BooleanOr.
					if ( $this->is_this_an_exit( $expr->right ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * Checks if an If statement is a protection pattern (if ( ! defined() ) exit).
	 * Matches the internal scanner's approach.
	 *
	 * @since 1.9.0
	 *
	 * @param Stmt\If_ $node          The If statement node.
	 * @param array    $protected_vars Array of protected variable names.
	 * @return bool True if protection pattern, false otherwise.
	 */
	private function is_protection_if_statement( Stmt\If_ $node, array $protected_vars ) {
		$class = get_class( $node->cond );
		if ( 'PhpParser\Node\Expr\BooleanNot' === $class ) {
			// @phpstan-ignore-next-line Access to property $expr on PhpParser\Node\Expr\BooleanNot.
			if ( $this->check_defined_expr( $node->cond->expr, $protected_vars ) ) {
				if ( ! empty( $node->stmts ) ) {
					$continue = false;
					foreach ( $node->stmts as $stmt ) {
						// @phpstan-ignore-next-line Access to property $expr on statement.
						if ( ! empty( $stmt->expr ) && $this->is_this_an_exit( $stmt->expr ) ) {
							$continue = true;
						}
					}
					if ( $continue ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * Checks if an expression is a defined() call with protected variable.
	 * Matches the internal scanner's check_defined_expr() method exactly.
	 * Works with both regular and named arguments (PHP 8+).
	 *
	 * @since 1.9.0
	 *
	 * @param Expr  $expr            The expression to check.
	 * @param array $protected_vars  Array of protected variable names.
	 * @return bool True if defined() check, false otherwise.
	 */
	private function check_defined_expr( $expr, array $protected_vars ) {
		$class = get_class( $expr );
		if ( 'PhpParser\Node\Expr\FuncCall' === $class ) {
			// @phpstan-ignore-next-line Access to property $name on PhpParser\Node\Expr\FuncCall.
			if ( ! empty( $expr->name ) && $expr->name instanceof Node\Name && 'defined' === strtolower( $expr->name->toString() ) ) {
				// @phpstan-ignore-next-line Access to property $args on PhpParser\Node\Expr\FuncCall.
				if ( ! empty( $expr->args[0]->value ) && 'PhpParser\Node\Scalar\String_' === get_class( $expr->args[0]->value ) ) {
					// @phpstan-ignore-next-line Access to property $value on PhpParser\Node\Scalar\String_.
					if ( ! empty( $expr->args[0]->value->value ) ) {
						// @phpstan-ignore-next-line Access to property $value on PhpParser\Node\Scalar\String_.
						if ( in_array( $expr->args[0]->value->value, $protected_vars, true ) ) {
							return true;
						}
					}
				}
			}
		}

		return false;
	}

	/**
	 * Checks if an expression is an exit/die call.
	 * Matches the internal scanner's is_this_an_exit() method.
	 *
	 * @since 1.9.0
	 *
	 * @param Expr $expr The expression to check.
	 * @return bool True if exit/die call, false otherwise.
	 */
	private function is_this_an_exit( $expr ) {
		$class = get_class( $expr );
		if ( 'PhpParser\Node\Expr\Exit_' === $class ) {
			return true;
		}
		if ( 'PhpParser\Node\Expr\FuncCall' === $class ) {
			// @phpstan-ignore-next-line Access to property $name on PhpParser\Node\Expr\FuncCall.
			if ( ! empty( $expr->name ) && $expr->name instanceof Node\Name ) {
				$name = $expr->name->toString();
				if ( 'exit' === $name || 'die' === $name ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Checks if a file has proper direct access protection using PHP tokens.
	 *
	 * This is the fallback when the AST check finds nothing, for example when the file cannot be parsed.
	 * It reads PHP tokens instead of raw text, so the words exit, die, defined or wp_die inside strings,
	 * comments, variable names and property names never count. Only the first 50 lines are checked.
	 *
	 * Accepted guards, for the ABSPATH and WPINC constants:
	 * - `defined( 'ABSPATH' ) || exit;` and the `or die` form.
	 * - `if ( ! defined( 'ABSPATH' ) ) exit;`.
	 * - `if ( ! defined( 'ABSPATH' ) ) { ... }` when the block contains an exit, die or wp_die() call.
	 *
	 * @since 1.9.0
	 * @since 2.2.0 Reads PHP tokens instead of regular expressions.
	 *
	 * @param string $contents The file contents.
	 * @return bool True if protection found, false otherwise.
	 */
	private function has_direct_access_protection_tokens( $contents ) {
		$tokens = $this->get_guard_tokens( $contents );
		$count  = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			if ( $this->is_expression_guard( $tokens, $i ) || $this->is_statement_guard( $tokens, $i ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Gets the tokens of the first 50 lines of a file, without whitespace and comments.
	 *
	 * Every token becomes `array( id, text )`, single characters included, so that callers can read
	 * `$token[0]` for every token.
	 *
	 * @since 2.2.0
	 *
	 * @param string $contents The file contents.
	 * @return array<int, array{0: int|string, 1: string}> The tokens.
	 */
	private function get_guard_tokens( $contents ) {
		$beginning = implode( "\n", array_slice( explode( "\n", $contents ), 0, 50 ) );
		$tokens    = array();

		foreach ( token_get_all( $beginning ) as $token ) {
			if ( ! is_array( $token ) ) {
				$tokens[] = array( $token, $token );
			} elseif ( ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$tokens[] = $token;
			}
		}

		return $tokens;
	}

	/**
	 * Checks if the tokens at a position are an expression guard, such as `defined( 'ABSPATH' ) || exit;`.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, array{0: int|string, 1: string}> $tokens The tokens, without whitespace and comments.
	 * @param int                                         $index The position to check.
	 * @return bool True if an expression guard starts at the position, false otherwise.
	 */
	private function is_expression_guard( array $tokens, $index ) {
		$end = $this->get_defined_guard_call_end( $tokens, $index );

		return false !== $end
			&& isset( $tokens[ $end + 1 ] )
			&& in_array( $tokens[ $end ][0], array( T_BOOLEAN_OR, T_LOGICAL_OR ), true )
			&& $this->is_exit_token( $tokens, $end + 1 );
	}

	/**
	 * Checks if the tokens at a position are a statement guard.
	 *
	 * Accepts `if ( ! defined( 'ABSPATH' ) ) exit;` and `if ( ! defined( 'ABSPATH' ) ) { ... }`, where the
	 * block contains an exit, die or wp_die() call.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, array{0: int|string, 1: string}> $tokens The tokens, without whitespace and comments.
	 * @param int                                         $index The position to check.
	 * @return bool True if a statement guard starts at the position, false otherwise.
	 */
	private function is_statement_guard( array $tokens, $index ) {
		if ( T_IF !== $tokens[ $index ][0] || ! isset( $tokens[ $index + 2 ] ) || '(' !== $tokens[ $index + 1 ][0] || '!' !== $tokens[ $index + 2 ][0] ) {
			return false;
		}

		$call = $index + 3;
		if ( isset( $tokens[ $call ] ) && T_NS_SEPARATOR === $tokens[ $call ][0] ) {
			++$call;
		}

		$end = $this->get_defined_guard_call_end( $tokens, $call );
		if ( false === $end || ! isset( $tokens[ $end + 1 ] ) || ')' !== $tokens[ $end ][0] ) {
			return false;
		}

		return $this->is_exit_token( $tokens, $end + 1 )
			|| ( '{' === $tokens[ $end + 1 ][0] && $this->block_has_exit( $tokens, $end + 2 ) );
	}

	/**
	 * Gets the position after a `defined( 'ABSPATH' )` or `defined( 'WPINC' )` call in a token list.
	 *
	 * Named arguments, such as `defined( constant_name: 'ABSPATH' )`, are accepted. The constant name is
	 * matched without regard to case, as the previous regular expressions did.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, array{0: int|string, 1: string}> $tokens The tokens, without whitespace and comments.
	 * @param int                                         $index The position of the function name token.
	 * @return int|false The position of the token after the closing parenthesis, or false if there is no such call.
	 */
	private function get_defined_guard_call_end( array $tokens, $index ) {
		if ( ! $this->is_global_function_call( $tokens, $index, 'defined' ) ) {
			return false;
		}

		$position = $index + 2;

		// PHP 8 named argument.
		if ( isset( $tokens[ $position + 1 ] ) && T_STRING === $tokens[ $position ][0] && 'constant_name' === strtolower( $tokens[ $position ][1] ) && ':' === $tokens[ $position + 1 ][0] ) {
			$position += 2;
		}

		if ( ! isset( $tokens[ $position + 1 ] ) || T_CONSTANT_ENCAPSED_STRING !== $tokens[ $position ][0] || ')' !== $tokens[ $position + 1 ][0] ) {
			return false;
		}

		$constant = trim( $tokens[ $position ][1], '\'"' );
		if ( 0 !== strcasecmp( $constant, 'ABSPATH' ) && 0 !== strcasecmp( $constant, 'WPINC' ) ) {
			return false;
		}

		return $position + 2;
	}

	/**
	 * Checks if a block of tokens contains an exit, die or wp_die() call.
	 *
	 * Reads from the token after the opening brace to the matching closing brace. An exit inside a nested
	 * block still counts. Words inside strings and variable names are not exit tokens, so they do not count.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, array{0: int|string, 1: string}> $tokens The tokens, without whitespace and comments.
	 * @param int                                         $index The position of the first token inside the block.
	 * @return bool True if the block contains an exit or die statement or a wp_die() call, false otherwise.
	 */
	private function block_has_exit( array $tokens, $index ) {
		$count = count( $tokens );
		$depth = 0;

		for ( $i = $index; $i < $count; $i++ ) {
			$id = $tokens[ $i ][0];

			if ( '{' === $id || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
				++$depth;
			} elseif ( '}' === $id ) {
				if ( 0 === $depth ) {
					return false;
				}
				--$depth;
			} elseif ( in_array( $id, array( T_FUNCTION, T_FN, T_CLASS, T_INTERFACE, T_TRAIT ), true ) ) {
				// Code in a function, closure or class declared here does not run with the guard.
				$i = $this->skip_declaration( $tokens, $i );
			} elseif ( $this->is_exit_token( $tokens, $i ) || $this->is_global_function_call( $tokens, $i, 'wp_die' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Gets the position of the last token of a function, closure, arrow function or class declaration.
	 *
	 * Skips the parameters and the body, so that an exit inside them is not mistaken for an exit of the
	 * guard. A `Foo::class` constant is not a declaration, and its position is returned as it is.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, array{0: int|string, 1: string}> $tokens The tokens, without whitespace and comments.
	 * @param int                                         $index The position of the function, fn, class, interface or trait token.
	 * @return int The position of the last token of the declaration.
	 */
	private function skip_declaration( array $tokens, $index ) {
		if ( T_CLASS === $tokens[ $index ][0] && $index > 0 && T_DOUBLE_COLON === $tokens[ $index - 1 ][0] ) {
			return $index;
		}

		$count = count( $tokens );
		$depth = 0;
		$arrow = T_FN === $tokens[ $index ][0];

		for ( $i = $index + 1; $i < $count; $i++ ) {
			$id = $tokens[ $i ][0];

			if ( in_array( $id, array( '{', '(', '[', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) {
				++$depth;
			} elseif ( in_array( $id, array( '}', ')', ']' ), true ) ) {
				if ( 0 === $depth ) {
					// A closing token of the outer code, so the declaration ended before it.
					return $i - 1;
				}
				--$depth;
				if ( 0 === $depth && '}' === $id && ! $arrow ) {
					return $i;
				}
			} elseif ( 0 === $depth && ( ';' === $id || ( $arrow && ',' === $id ) ) ) {
				return $i;
			}
		}

		return $count;
	}

	/**
	 * Checks if a token is an exit or die statement.
	 *
	 * PHP reads the words exit and die as the same token wherever they appear. So a method name, such as
	 * `Handler::exit()`, a method declaration and a named argument, such as `log( exit: false )`, are not
	 * exit statements.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, array{0: int|string, 1: string}> $tokens The tokens, without whitespace and comments.
	 * @param int                                         $index The position of the token to check.
	 * @return bool True if the token is an exit or die statement, false otherwise.
	 */
	private function is_exit_token( array $tokens, $index ) {
		if ( ! isset( $tokens[ $index ] ) || T_EXIT !== $tokens[ $index ][0] || $this->follows_non_call_token( $tokens, $index ) ) {
			return false;
		}

		$is_named_argument = isset( $tokens[ $index + 1 ] )
			&& ':' === $tokens[ $index + 1 ][0]
			&& $index > 0
			&& in_array( $tokens[ $index - 1 ][0], array( '(', ',' ), true );

		return ! $is_named_argument;
	}

	/**
	 * Checks if the token before a name shows that the name is a member or a declaration, not a plain call.
	 *
	 * That is the case after `->`, `?->`, `::`, `function`, `function &` and `new`.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, array{0: int|string, 1: string}> $tokens The tokens, without whitespace and comments.
	 * @param int                                         $start The position of the first token of the name.
	 * @return bool True if the name is a member or declaration name, false otherwise.
	 */
	private function follows_non_call_token( array $tokens, $start ) {
		if ( $start < 1 ) {
			return false;
		}

		$previous = $tokens[ $start - 1 ][0];

		// A by-reference declaration: function &name().
		if ( '&' === $previous && $start > 1 && T_FUNCTION === $tokens[ $start - 2 ][0] ) {
			return true;
		}

		$not_a_call = array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW );
		if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
			$not_a_call[] = constant( 'T_NULLSAFE_OBJECT_OPERATOR' );
		}

		return in_array( $previous, $not_a_call, true );
	}

	/**
	 * Checks if a token starts a call to a global function with the given name.
	 *
	 * Accepts `name(` and `\name(`. A method, a static method, a namespaced function, a function
	 * declaration or a `new` expression with the same name is not a call to the global function.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, array{0: int|string, 1: string}> $tokens The tokens, without whitespace and comments.
	 * @param int                                         $index The position of the token to check.
	 * @param string                                      $name  The function name, in lower case.
	 * @return bool True if the token is a call to the global function, false otherwise.
	 */
	private function is_global_function_call( array $tokens, $index, $name ) {
		if ( ! isset( $tokens[ $index ], $tokens[ $index + 1 ] ) || '(' !== $tokens[ $index + 1 ][0] ) {
			return false;
		}

		$token = $tokens[ $index ];
		$start = $index;

		if ( T_STRING === $token[0] ) {
			if ( strtolower( $token[1] ) !== $name ) {
				return false;
			}

			// PHP 7.4 reads \name as a separator and a string. A separator after a name is a namespaced call.
			if ( $index > 0 && T_NS_SEPARATOR === $tokens[ $index - 1 ][0] ) {
				$start = $index - 1;
				if ( $start > 0 && in_array( $tokens[ $start - 1 ][0], array( T_STRING, T_NS_SEPARATOR, T_NAMESPACE ), true ) ) {
					return false;
				}
			}
		} elseif ( ! defined( 'T_NAME_FULLY_QUALIFIED' ) || constant( 'T_NAME_FULLY_QUALIFIED' ) !== $token[0] || strtolower( $token[1] ) !== '\\' . $name ) {
			// PHP 8 reads \name as one token.
			return false;
		}

		return ! $this->follows_non_call_token( $tokens, $start );
	}

	/**
	 * Checks if a file is valid for direct access
	 *
	 * Files that only contain class/namespace definitions are generally safe for direct access.
	 * Files with procedural code (functions, hooks, defines) should always have guards.
	 *
	 * @since 1.8.0
	 *
	 * @param string        $file    The file path to check.
	 * @param array<string> $visited Optional. Real paths of files already being checked through includes. Default empty array.
	 * @return bool True if the file is safe for direct access, false otherwise.
	 */
	private function is_valid_for_direct_access( $file, array $visited = array() ) {
		$contents = file_get_contents( $file );
		if ( false === $contents ) {
			return false;
		}

		$real_path = realpath( $file );
		$visited[] = false !== $real_path ? $real_path : $file;

		$parser = ( new ParserFactory() )->create( ParserFactory::PREFER_PHP7 );
		try {
			$ast = $parser->parse( $contents );
			if ( null === $ast ) {
				return $this->is_valid_for_direct_access_regex( $contents );
			}

			return $this->is_ast_valid_for_direct_access( $ast, $file, $visited );
		} catch ( Error $e ) {
			return $this->is_valid_for_direct_access_regex( $contents );
		}
	}

	/**
	 * Checks if AST only contains structural code (safe for direct access).
	 *
	 * @since 1.9.0
	 *
	 * @param array         $ast     The parsed AST nodes.
	 * @param string        $file    The path of the file the AST belongs to.
	 * @param array<string> $visited Real paths of files already being checked through includes.
	 * @return bool True if the AST only contains structural code, false otherwise.
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	private function is_ast_valid_for_direct_access( array $ast, $file, array $visited ) {
		$safe_node_types = array(
			Stmt\Nop::class,
			Stmt\Declare_::class,
			Stmt\Namespace_::class,
			Stmt\Use_::class,
			Stmt\GroupUse::class,
			Stmt\Class_::class,
			Stmt\Interface_::class,
			Stmt\Trait_::class,
			Stmt\Enum_::class,
		);

		$has_assignments = false;
		$has_returns     = false;

		foreach ( $ast as $node ) {
			$node_class = get_class( $node );

			if ( in_array( $node_class, $safe_node_types, true ) ) {
				if ( $node instanceof Stmt\Namespace_ && ! empty( $node->stmts ) ) {
					if ( ! $this->is_ast_valid_for_direct_access( $node->stmts, $file, $visited ) ) {
						return false;
					}
				}
				continue;
			}

			if ( $node instanceof Stmt\Function_ ) {
				return false;
			}

			if ( $node instanceof Stmt\Return_ ) {
				if ( $this->is_safe_return_expression( $node->expr ) ) {
					$has_returns = true;
					continue;
				}
				return false;
			}

			if ( $node instanceof Stmt\Expression ) {
				if ( $node->expr instanceof Expr\Include_ ) {
					if ( $this->is_safe_include( $node->expr, $file, $visited ) ) {
						continue;
					}
					return false;
				}

				if ( $this->is_safe_expression( $node->expr ) ) {
					continue;
				}
				if ( $this->is_asset_assignment( $node->expr ) ) {
					$has_assignments = true;
					continue;
				}
				return false;
			}

			if ( $node instanceof Stmt\If_ ) {
				if ( $this->is_safe_if_statement( $node ) ) {
					continue;
				}
				return false;
			}

			return false;
		}

		if ( $has_assignments && $has_returns ) {
			return true;
		}

		return true;
	}

	/**
	 * Checks if an include/require statement is safe for direct access.
	 *
	 * An include is safe if its target path can be resolved statically and the included file
	 * is itself either protected against direct access or safe for direct access.
	 *
	 * @since 2.2.0
	 *
	 * @param Expr\Include_ $expr    The include expression.
	 * @param string        $file    The path of the file containing the include.
	 * @param array<string> $visited Real paths of files already being checked through includes.
	 * @return bool True if the include is safe, false otherwise.
	 */
	private function is_safe_include( Expr\Include_ $expr, $file, array $visited ) {
		$path = $this->resolve_include_path( $expr->expr, $file );
		if ( null === $path ) {
			return false;
		}

		if ( ! path_is_absolute( $path ) ) {
			$path = dirname( $file ) . '/' . $path;
		}

		$target = realpath( $path );
		if ( false === $target || ! is_file( $target ) ) {
			return false;
		}

		// Include cycle - the file is already being checked.
		if ( in_array( $target, $visited, true ) ) {
			return true;
		}

		return $this->has_direct_access_protection( $target ) || $this->is_valid_for_direct_access( $target, $visited );
	}

	/**
	 * Statically resolves the path of an include/require statement.
	 *
	 * Supports string literals, __DIR__, __FILE__, dirname() and concatenations of those.
	 *
	 * @since 2.2.0
	 *
	 * @param Expr   $expr The include path expression.
	 * @param string $file The path of the file containing the include.
	 * @return string|null The resolved path, or null if it cannot be resolved statically.
	 */
	private function resolve_include_path( $expr, $file ) {
		if ( $expr instanceof Node\Scalar\String_ ) {
			return $expr->value;
		}

		if ( $expr instanceof Node\Scalar\MagicConst\Dir ) {
			return dirname( $file );
		}

		if ( $expr instanceof Node\Scalar\MagicConst\File ) {
			return $file;
		}

		if ( $expr instanceof Expr\BinaryOp\Concat ) {
			$left  = $this->resolve_include_path( $expr->left, $file );
			$right = $this->resolve_include_path( $expr->right, $file );
			if ( null === $left || null === $right ) {
				return null;
			}
			return $left . $right;
		}

		if ( $expr instanceof Expr\FuncCall && 'dirname' === $this->get_function_name( $expr ) ) {
			return $this->resolve_dirname_include_path( $expr, $file );
		}

		return null;
	}

	/**
	 * Statically resolves a dirname() call in the path of an include/require statement.
	 *
	 * @since 2.2.0
	 *
	 * @param Expr\FuncCall $expr The dirname() call expression.
	 * @param string        $file The path of the file containing the include.
	 * @return string|null The resolved path, or null if it cannot be resolved statically.
	 */
	private function resolve_dirname_include_path( Expr\FuncCall $expr, $file ) {
		$args = $expr->getArgs();
		if ( count( $args ) < 1 || count( $args ) > 2 ) {
			return null;
		}

		$path = $this->resolve_include_path( $args[0]->value, $file );
		if ( null === $path ) {
			return null;
		}

		if ( ! isset( $args[1] ) ) {
			return dirname( $path );
		}

		if ( ! ( $args[1]->value instanceof Node\Scalar\LNumber ) || $args[1]->value->value < 1 ) {
			return null;
		}
		return dirname( $path, $args[1]->value->value );
	}

	/**
	 * Checks if an expression is an asset file assignment (variable = array/string).
	 *
	 * @since 1.9.0
	 *
	 * @param Expr $expr The expression to check.
	 * @return bool True if asset assignment, false otherwise.
	 */
	private function is_asset_assignment( $expr ) {
		if ( ! ( $expr instanceof Expr\Assign ) ) {
			return false;
		}

		return $this->is_safe_expression( $expr->expr );
	}

	/**
	 * Checks if an expression is safe (doesn't execute code).
	 *
	 * @since 1.9.0
	 *
	 * @param Expr|null $expr The expression to check.
	 * @return bool True if the expression is safe, false otherwise.
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	private function is_safe_expression( $expr ) {
		if ( null === $expr ) {
			return true;
		}

		if ( $this->is_safe_scalar( $expr ) ) {
			return true;
		}

		if ( $this->is_safe_encapsed_string( $expr ) ) {
			return true;
		}

		if ( $expr instanceof Expr\ConstFetch ) {
			return true;
		}

		if ( $this->is_safe_array( $expr ) ) {
			return true;
		}

		if ( $this->is_safe_function_call( $expr ) ) {
			return true;
		}

		if ( $this->is_safe_concat( $expr ) ) {
			return true;
		}

		if ( $this->is_unsafe_expression( $expr ) ) {
			return false;
		}

		return false;
	}

	/**
	 * Checks if expression is a safe scalar value.
	 *
	 * @since 1.9.0
	 *
	 * @param Expr $expr The expression to check.
	 * @return bool True if safe scalar, false otherwise.
	 */
	private function is_safe_scalar( $expr ) {
		$class = get_class( $expr );
		return 'PhpParser\Node\Scalar\String_' === $class
			|| 'PhpParser\Node\Scalar\LNumber' === $class
			|| 'PhpParser\Node\Scalar\DNumber' === $class
			|| 'PhpParser\Node\Scalar\EncapsedStringPart' === $class;
	}

	/**
	 * Checks if expression is a safe encapsed string.
	 *
	 * @since 1.9.0
	 *
	 * @param Expr $expr The expression to check.
	 * @return bool True if safe encapsed string, false otherwise.
	 */
	private function is_safe_encapsed_string( $expr ) {
		if ( 'PhpParser\Node\Scalar\Encapsed' !== get_class( $expr ) ) {
			return false;
		}

		// Type assertion: $expr is PhpParser\Node\Scalar\Encapsed which has a $parts property.
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase,Generic.Commenting.DocComment.MissingShort
		if ( ! isset( $expr->parts ) || ! is_array( $expr->parts ) ) {
			return false;
		}

		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		foreach ( $expr->parts as $part ) {
			if ( ! $this->is_safe_expression( $part ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Checks if expression is a safe array.
	 *
	 * @since 1.9.0
	 *
	 * @param Expr $expr The expression to check.
	 * @return bool True if safe array, false otherwise.
	 */
	private function is_safe_array( $expr ) {
		if ( ! ( $expr instanceof Expr\Array_ ) ) {
			return false;
		}

		foreach ( $expr->items as $item ) {
			if ( null !== $item && null !== $item->value && ! $this->is_safe_expression( $item->value ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Checks if expression is a safe function call.
	 *
	 * @since 1.9.0
	 *
	 * @param Expr $expr The expression to check.
	 * @return bool True if safe function call, false otherwise.
	 */
	private function is_safe_function_call( $expr ) {
		if ( ! ( $expr instanceof Expr\FuncCall ) ) {
			return false;
		}

		$function_name = $this->get_function_name( $expr );
		if ( null === $function_name || ! in_array( $function_name, $this->get_allowed_functions(), true ) ) {
			return false;
		}

		foreach ( $expr->args as $arg ) {
			if ( null !== $arg->value && ! $this->is_safe_expression( $arg->value ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Checks if expression is a safe concatenation.
	 *
	 * @since 1.9.0
	 *
	 * @param Expr $expr The expression to check.
	 * @return bool True if safe concatenation, false otherwise.
	 */
	private function is_safe_concat( $expr ) {
		if ( ! ( $expr instanceof Expr\BinaryOp\Concat ) ) {
			return false;
		}

		return $this->is_safe_expression( $expr->left ) && $this->is_safe_expression( $expr->right );
	}

	/**
	 * Checks if expression is unsafe (executes code).
	 *
	 * @since 1.9.0
	 *
	 * @param Expr $expr The expression to check.
	 * @return bool True if unsafe, false otherwise.
	 */
	private function is_unsafe_expression( $expr ) {
		return $expr instanceof Expr\Assign
			|| $expr instanceof Expr\AssignOp
			|| $expr instanceof Expr\MethodCall
			|| $expr instanceof Expr\StaticCall
			|| $expr instanceof Expr\Exit_;
	}

	/**
	 * Checks if an If statement is safe (only contains safe function calls and returns).
	 *
	 * @since 1.9.0
	 *
	 * @param Stmt\If_ $node The If statement node.
	 * @return bool True if safe, false otherwise.
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	private function is_safe_if_statement( Stmt\If_ $node ) {
		if ( ! $this->is_safe_condition( $node->cond ) ) {
			return false;
		}

		if ( empty( $node->stmts ) ) {
			return true;
		}

		foreach ( $node->stmts as $stmt ) {
			if ( $stmt instanceof Stmt\Return_ ) {
				if ( ! $this->is_safe_return_expression( $stmt->expr ) ) {
					return false;
				}
				continue;
			}

			if ( $stmt instanceof Stmt\If_ ) {
				if ( ! $this->is_safe_if_statement( $stmt ) ) {
					return false;
				}
				continue;
			}

			return false;
		}

		if ( ! empty( $node->elseifs ) ) {
			foreach ( $node->elseifs as $elseif ) {
				if ( ! $this->is_safe_elseif_statement( $elseif ) ) {
					return false;
				}
			}
		}

		if ( null !== $node->else ) {
			foreach ( $node->else->stmts as $stmt ) {
				if ( $stmt instanceof Stmt\Return_ ) {
					if ( ! $this->is_safe_return_expression( $stmt->expr ) ) {
						return false;
					}
					continue;
				}

				if ( $stmt instanceof Stmt\If_ ) {
					if ( ! $this->is_safe_if_statement( $stmt ) ) {
						return false;
					}
					continue;
				}

				return false;
			}
		}

		return true;
	}

	/**
	 * Checks if an ElseIf statement is safe.
	 *
	 * @since 1.9.0
	 *
	 * @param Stmt\ElseIf_ $node The ElseIf statement node.
	 * @return bool True if safe, false otherwise.
	 */
	private function is_safe_elseif_statement( Stmt\ElseIf_ $node ) {
		if ( ! $this->is_safe_condition( $node->cond ) ) {
			return false;
		}

		if ( empty( $node->stmts ) ) {
			return true;
		}

		foreach ( $node->stmts as $stmt ) {
			if ( $stmt instanceof Stmt\Return_ ) {
				if ( ! $this->is_safe_return_expression( $stmt->expr ) ) {
					return false;
				}
				continue;
			}

			if ( $stmt instanceof Stmt\If_ ) {
				if ( ! $this->is_safe_if_statement( $stmt ) ) {
					return false;
				}
				continue;
			}

			return false;
		}

		return true;
	}

	/**
	 * Checks if a condition expression is safe (only safe function calls).
	 *
	 * @since 1.9.0
	 *
	 * @param Expr $cond The condition expression.
	 * @return bool True if safe, false otherwise.
	 */
	private function is_safe_condition( $cond ) {
		if ( $cond instanceof Expr\BooleanNot ) {
			return $this->is_safe_condition( $cond->expr );
		}

		if ( $cond instanceof Expr\BinaryOp\BooleanAnd || $cond instanceof Expr\BinaryOp\BooleanOr ) {
			return $this->is_safe_condition( $cond->left ) && $this->is_safe_condition( $cond->right );
		}

		if ( $cond instanceof Expr\FuncCall ) {
			$function_name = $this->get_function_name( $cond );
			return null !== $function_name && in_array( $function_name, $this->get_allowed_functions(), true );
		}

		return false;
	}

	/**
	 * Checks if a return expression is safe.
	 *
	 * @since 1.9.0
	 *
	 * @param Expr|null $expr The expression to check.
	 * @return bool True if the return expression is safe, false otherwise.
	 */
	private function is_safe_return_expression( $expr ) {
		return $this->is_safe_expression( $expr );
	}

	/**
	 * Gets the function name from a function call expression.
	 *
	 * @since 1.9.0
	 *
	 * @param Expr\FuncCall $node The function call node.
	 * @return string|null The function name, or null if not found.
	 */
	private function get_function_name( Expr\FuncCall $node ) {
		if ( $node->name instanceof Node\Name ) {
			return $node->name->toString();
		}
		return null;
	}

	/**
	 * Gets the list of allowed functions that don't require guards.
	 *
	 * @since 1.9.0
	 *
	 * @return array List of allowed function names.
	 */
	private function get_allowed_functions() {
		return array(
			'class_exists',
			'function_exists',
			'interface_exists',
			'trait_exists',
			'defined',
		);
	}

	/**
	 * Fallback method using regex for files that can't be parsed.
	 *
	 * @since 1.9.0
	 *
	 * @param string $contents The file contents.
	 * @return bool True if the file is safe for direct access, false otherwise.
	 */
	private function is_valid_for_direct_access_regex( $contents ) {
		$contents = $this->clean_file_contents( $contents );

		if ( $this->is_asset_file( $contents ) ) {
			return true;
		}

		if ( $this->has_procedural_code( $contents ) ) {
			return false;
		}

		if ( $this->has_only_safe_function_calls( $contents ) ) {
			return true;
		}

		if ( $this->has_only_class_definitions( $contents ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Checks if file only contains return statements (asset files - safe).
	 *
	 * @since 1.8.0
	 *
	 * @param string $contents The cleaned file contents.
	 * @return bool True if file is an asset file, false otherwise.
	 */
	private function is_asset_file( $contents ) {
		$without_assignments  = preg_replace( '/\$[a-zA-Z_][a-zA-Z0-9_]*\s*=\s*[^;]+;/', '', $contents );
		$without_returns      = preg_replace( '/return\s+[^;]+;/', '', $without_assignments );
		$without_array_assign = preg_replace( '/\$[a-zA-Z_][a-zA-Z0-9_]*\s*=\s*array\s*\([^)]*\)\s*;/', '', $without_returns );
		$cleaned              = preg_replace( '/\s+/', ' ', trim( $without_array_assign ) );

		return empty( $cleaned ) || preg_match( '/^(<\?php)?\s*$/', $cleaned );
	}

	/**
	 * Checks if file contains procedural code that should have guards.
	 *
	 * @since 1.8.0
	 *
	 * @param string $contents The cleaned file contents.
	 * @return bool True if file has procedural code, false otherwise.
	 */
	private function has_procedural_code( $contents ) {
		if ( preg_match( '/\bdefine\s*\(/i', $contents ) ) {
			return true;
		}

		if ( preg_match( '/\badd_action\s*\(/i', $contents ) || preg_match( '/\badd_filter\s*\(/i', $contents ) ) {
			return true;
		}

		if ( preg_match( '/^\s*function\s+\w+\s*\(/im', $contents ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Checks if file only contains safe function calls with return statements.
	 *
	 * @since 1.8.0
	 *
	 * @param string $contents The cleaned file contents.
	 * @return bool True if file has only safe function calls, false otherwise.
	 */
	private function has_only_safe_function_calls( $contents ) {
		$safe_if_count      = preg_match_all( '/if\s*\([^)]*(?:class_exists|function_exists|interface_exists|trait_exists|defined)\s*\(/i', $contents );
		$return_count       = preg_match_all( '/return\s*;/', $contents );
		$all_function_calls = preg_match_all( '/\b(?!class_exists|function_exists|interface_exists|trait_exists|defined|return|if|else|elseif|isset|empty|unset|array|list|echo|print)\w+\s*\(/i', $contents );

		return $safe_if_count > 0 && $return_count >= $safe_if_count && 0 === $all_function_calls;
	}

	/**
	 * Checks if file contains only class/interface/trait definitions.
	 *
	 * @since 1.8.0
	 *
	 * @param string $contents The cleaned file contents.
	 * @return bool True if file has only class definitions, false otherwise.
	 */
	private function has_only_class_definitions( $contents ) {
		return (bool) preg_match( '/(?:^|\s)(?:final\s+)?(?:abstract\s+)?(?:class|interface|trait)\s+\w+/i', $contents );
	}

	/**
	 * Gets the description for the check.
	 *
	 * Every check must have a short description explaining what the check does.
	 *
	 * @since 1.8.0
	 *
	 * @return string Description.
	 */
	public function get_description(): string {
		return __( 'Checks that PHP files have proper guards to prevent direct file access.', 'plugin-check' );
	}

	/**
	 * Gets the documentation URL for the check.
	 *
	 * Every check must have a URL with further information about the check.
	 *
	 * @since 1.8.0
	 *
	 * @return string The documentation URL.
	 */
	public function get_documentation_url(): string {
		return __( 'https://developer.wordpress.org/plugins/wordpress-org/common-issues/#direct-file-access', 'plugin-check' );
	}
}
