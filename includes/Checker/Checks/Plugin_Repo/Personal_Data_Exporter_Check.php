<?php
/**
 * Class Personal_Data_Exporter_Check.
 *
 * @package plugin-check
 */

namespace WordPress\Plugin_Check\Checker\Checks\Plugin_Repo;

use WordPress\Plugin_Check\Checker\Check_Categories;
use WordPress\Plugin_Check\Checker\Check_Result;
use WordPress\Plugin_Check\Checker\Checks\Abstract_File_Check;
use WordPress\Plugin_Check\Traits\Amend_Check_Result;
use WordPress\Plugin_Check\Traits\Experimental_Check;
use WordPress\Plugin_Check\Traits\Resolve_Token_Strings;

/**
 * Check to detect personal data handling without a registered exporter callback.
 *
 * Plugins that collect or store personal data are expected to register an
 * exporter callback via the `wp_privacy_personal_data_exporters` filter so
 * that WordPress's built-in Personal Data Export tool can include the plugin's
 * data in the generated ZIP.
 *
 * The check only reports data that can be linked to a user or an email address,
 * because that is how WordPress requests an export: meta with a personal looking
 * key, database tables with personal looking columns, extra profile fields, and
 * an eraser registered without an exporter.
 *
 * It is experimental for now. Opt in with `--include-experimental`.
 *
 * @since 2.3.0
 * @link https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-exporter-to-your-plugin/
 */
class Personal_Data_Exporter_Check extends Abstract_File_Check {

	use Amend_Check_Result;
	use Experimental_Check;
	use Resolve_Token_Strings;

	/**
	 * Meta write functions: object type (empty means it is the first argument) and key argument position.
	 *
	 * @since 2.3.0
	 * @var array
	 */
	const META_FUNCTIONS = array(
		'add_user_meta'       => array( 'user', 1 ),
		'update_user_meta'    => array( 'user', 1 ),
		'update_user_option'  => array( 'user', 1 ),
		'add_comment_meta'    => array( 'comment', 1 ),
		'update_comment_meta' => array( 'comment', 1 ),
		'add_post_meta'       => array( 'post', 1 ),
		'update_post_meta'    => array( 'post', 1 ),
		'register_post_meta'  => array( 'post', 1 ),
		'add_metadata'        => array( '', 2 ),
		'update_metadata'     => array( '', 2 ),
		'register_meta'       => array( '', 1 ),
	);

	/**
	 * User and comment meta keys that look personal.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const PERSONAL_KEY_PATTERN = '/email|(?<![a-z])e[_-]mail|phone|first_?name|last_?name|(?<!ip_)(?<!ip)(?<!mac_)address|avatar|profile|billing|oauth/i';

	/**
	 * Post meta keys that look personal. Stricter, because post meta mostly describes content.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const PERSONAL_POST_KEY_PATTERN = '/(?:^|[_-])(?:e[_-]?mail|phone)$/i';

	/**
	 * User meta keys that core's own exporter already includes.
	 *
	 * @since 2.3.0
	 * @var string[]
	 */
	const CORE_EXPORTED_KEYS = array( 'first_name', 'last_name', 'nickname', 'description' );

	/**
	 * Functions and wrapper methods that add a callback to a hook.
	 *
	 * @since 2.3.0
	 * @var string[]
	 */
	const HOOK_ADDERS = array( 'add_filter', 'add_action', 'addfilter', 'addaction' );

	/**
	 * Keys that only store user interface state. Only used for the profile screen rule.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const UI_KEY_PATTERN = '/dismiss|notice|hidden|closed|collapsed|per_page|screen_(?:option|layout)|metabox|meta-box|columns|tour|welcome/i';

	/**
	 * Personal looking column definition inside a `CREATE TABLE` statement.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const PERSONAL_COLUMN_PATTERN = '/(?:^|[(,\n]|\\\\n)(?:\s|\\\\t)*`?(?:(?:\w+_)?(?:email|phone|first_name|last_name)|user_id)`?\s+(?:var)?(?:char|text|tinytext|mediumtext|longtext|int|bigint|mediumint|smallint)\b/i';

	/**
	 * Filter names that add data to a personal data export.
	 *
	 * @since 2.3.0
	 * @var string[]
	 */
	const EXPORTER_HOOKS = array(
		'wp_privacy_personal_data_exporters',
		'wp_privacy_additional_user_profile_data',
	);

	/**
	 * Bundled libraries and test directories that are not the plugin's own runtime code.
	 *
	 * @since 2.3.0
	 * @var string
	 */
	const SKIPPED_PATHS_PATTERN = '#^tests/|(?:^|/)(?:vendor|vendor_prefixed|vendor-prefixed|action-scheduler|freemius)/#i';

	/**
	 * Gets the categories for the check.
	 *
	 * Every check must have at least one category.
	 *
	 * @since 2.3.0
	 *
	 * @return array The categories for the check.
	 */
	public function get_categories() {
		return array( Check_Categories::CATEGORY_PLUGIN_REPO );
	}

	/**
	 * Amends the given result by running the check on the given list of files.
	 *
	 * @since 2.3.0
	 *
	 * @param Check_Result $result The check result to amend, including the plugin context to check.
	 * @param array        $files  List of absolute file paths.
	 */
	protected function check_files( Check_Result $result, array $files ) {
		$plugin_path = wp_normalize_path( $result->plugin()->path() );
		$paths       = array();

		foreach ( self::filter_files_by_extension( $files, 'php' ) as $file ) {
			if ( ! preg_match( self::SKIPPED_PATHS_PATTERN, str_replace( $plugin_path, '', wp_normalize_path( $file ) ) ) ) {
				$paths[] = $file;
			}
		}

		// Tokens of only one file are kept at a time, as big plugins would run out of memory otherwise.
		$declarations = $this->find_declarations( $paths );
		if ( null === $declarations ) {
			return;
		}

		$matches = $declarations['matches'];

		foreach ( $paths as $file ) {
			$tokens = $this->get_significant_tokens( $file );
			$lines  = array_merge(
				$this->find_personal_meta_writes( $tokens, $declarations['constants'], $declarations['has_profile_field'] ),
				$this->find_personal_columns( $tokens )
			);

			foreach ( $lines as $line ) {
				$matches[] = array( $file, $line );
			}
		}

		foreach ( $matches as list( $file, $line ) ) {
			$this->add_result_warning_for_file(
				$result,
				__( 'This plugin may store personal data, but no personal data exporter was found. Register one via the <code>wp_privacy_personal_data_exporters</code> filter so that site administrators can fulfill data export requests.', 'plugin-check' ),
				'missing_personal_data_exporter',
				$file,
				$line,
				0,
				$this->get_documentation_url(),
				5
			);
		}
	}

	/**
	 * Collects what has to be known from all files before matches can be searched.
	 *
	 * @since 2.3.0
	 *
	 * @param string[] $paths Absolute file paths.
	 * @return array|null Constants, profile field flag and hook matches, or null if an exporter is registered.
	 */
	private function find_declarations( array $paths ) {
		$declarations = array(
			'constants'         => array(),
			'has_profile_field' => false,
			'matches'           => array(),
		);

		foreach ( $paths as $file ) {
			$tokens = $this->get_significant_tokens( $file );

			// Hook names can be passed through wrappers, loaders, constants or arrays, so any literal counts.
			foreach ( $tokens as $i => $token ) {
				if ( T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
					continue;
				}

				$hook = substr( $token[1], 1, -1 );

				if ( in_array( $hook, self::EXPORTER_HOOKS, true ) ) {
					return null;
				}

				if ( 'wp_privacy_personal_data_erasers' === $hook || ( 'user_contactmethods' === $hook && $this->is_added_hook( $tokens, $i ) ) ) {
					$declarations['matches'][] = array( $file, $token[2] );
				} elseif ( ( 'show_user_profile' === $hook || 'edit_user_profile' === $hook ) && $this->is_added_hook( $tokens, $i ) ) {
					$declarations['has_profile_field'] = true;
				}
			}

			$this->add_constants( $tokens, $declarations['constants'] );
		}

		return $declarations;
	}

	/**
	 * Checks whether the string at the given index is the hook name of an added callback.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens Significant tokens.
	 * @param int   $index  Current token index.
	 * @return bool
	 */
	private function is_added_hook( array $tokens, int $index ): bool {
		return '(' === ( $tokens[ $index - 1 ][0] ?? null )
			&& in_array( strtolower( ltrim( $tokens[ $index - 2 ][1] ?? '', '\\' ) ), self::HOOK_ADDERS, true );
	}

	/**
	 * Returns the lines of meta writes that store personal data.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens            Significant tokens.
	 * @param array $constants         Expressions per constant name.
	 * @param bool  $has_profile_field Whether the plugin adds fields to the profile screen.
	 * @return int[] Line numbers.
	 */
	private function find_personal_meta_writes( array $tokens, array $constants, bool $has_profile_field ): array {
		$lines  = array();
		$scopes = $this->get_class_scopes( $tokens );

		foreach ( $tokens as $i => $token ) {
			$name = strtolower( ltrim( $token[1], '\\' ) );

			if ( ! isset( self::META_FUNCTIONS[ $name ] ) || ! $this->is_global_function_call( $tokens, $i ) ) {
				continue;
			}

			if ( $this->is_personal_meta_write( $name, $this->get_expressions( $tokens, $i + 2 ), $constants, $scopes[ $i ], $has_profile_field ) ) {
				$lines[] = $token[2];
			}
		}

		return $lines;
	}

	/**
	 * Checks whether a meta write call stores personal data.
	 *
	 * In a plugin that adds profile screen fields, every user meta write counts, unresolved keys
	 * included, as such fields are often saved in a loop. Only user interface keys are ignored there.
	 *
	 * @since 2.3.0
	 *
	 * @param string $name              Meta function name.
	 * @param array  $args              Argument expressions.
	 * @param array  $constants         Expressions per constant name.
	 * @param string $class_name        Class the call is in.
	 * @param bool   $has_profile_field Whether the plugin adds fields to the profile screen.
	 * @return bool
	 */
	private function is_personal_meta_write( string $name, array $args, array $constants, string $class_name, bool $has_profile_field ): bool {
		list( $type, $key_position ) = self::META_FUNCTIONS[ $name ];

		if ( '' === $type ) {
			$type = $this->resolve_strings( $args[0], $constants, $class_name )[0] ?? '';
		}

		if ( ! in_array( $type, array( 'user', 'comment', 'post' ), true ) || ! isset( $args[ $key_position ] ) ) {
			return false;
		}

		$keys = $this->resolve_strings( $args[ $key_position ], $constants, $class_name );

		if ( $this->is_core_exported( $name, $type, $keys ) ) {
			return false;
		}

		$pattern = 'post' === $type ? self::PERSONAL_POST_KEY_PATTERN : self::PERSONAL_KEY_PATTERN;

		if ( preg_grep( $pattern, $keys ) ) {
			return true;
		}

		return $has_profile_field && 'user' === $type && ! preg_grep( self::UI_KEY_PATTERN, $keys );
	}

	/**
	 * Checks whether core's own exporter already includes the meta.
	 *
	 * @since 2.3.0
	 *
	 * @param string   $name Meta function name.
	 * @param string   $type Meta object type.
	 * @param string[] $keys Possible meta keys.
	 * @return bool
	 */
	private function is_core_exported( string $name, string $type, array $keys ): bool {
		// `update_user_option()` prefixes the key, so core does not export those.
		return 'user' === $type && 'update_user_option' !== $name && $keys && ! array_diff( $keys, self::CORE_EXPORTED_KEYS );
	}

	/**
	 * Returns the lines of personal looking columns in `CREATE TABLE` statements.
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens Significant tokens.
	 * @return int[] Line numbers.
	 */
	private function find_personal_columns( array $tokens ): array {
		$lines    = array();
		$in_table = false;

		foreach ( $tokens as list( $id, $text, $line ) ) {
			if ( ';' === $id ) {
				$in_table = false;
				continue;
			}

			if ( T_CONSTANT_ENCAPSED_STRING === $id ) {
				$text = substr( $text, 1, -1 );
			} elseif ( T_ENCAPSED_AND_WHITESPACE !== $id ) {
				continue;
			}

			$in_table = $in_table || false !== stripos( $text, 'CREATE TABLE' );

			if ( $in_table && preg_match_all( self::PERSONAL_COLUMN_PATTERN, $text, $found, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $found[0] as list( $column, $offset ) ) {
					// The match can start on the line break before the column.
					$lines[] = $line + substr_count( substr( $text, 0, $offset + strlen( $column ) ), "\n" );
				}
			}
		}

		return $lines;
	}

	/**
	 * Checks whether the token at the given index is a call of a global function.
	 *
	 * Excludes method calls (`->method`, `?->method`), static calls (`Class::method`),
	 * declarations and namespaced calls (`\My\function`).
	 *
	 * @since 2.3.0
	 *
	 * @param array $tokens Significant tokens.
	 * @param int   $index  Current token index.
	 * @return bool
	 */
	private function is_global_function_call( array $tokens, int $index ): bool {
		if ( ! isset( $tokens[ $index + 1 ] ) || '(' !== $tokens[ $index + 1 ][0] ) {
			return false;
		}

		$previous = $tokens[ $index - 1 ][0] ?? null;
		$excluded = array( T_FUNCTION, T_NEW, T_OBJECT_OPERATOR, T_DOUBLE_COLON );

		// PHP 8.0+ only.
		if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
			$excluded[] = constant( 'T_NULLSAFE_OBJECT_OPERATOR' );
		}

		if ( T_NS_SEPARATOR === $previous ) {
			// PHP 7.4 splits `\My\function` into separate tokens.
			return ! in_array( $tokens[ $index - 2 ][0] ?? null, array( T_STRING, T_NAMESPACE ), true );
		}

		return ! in_array( $previous, $excluded, true );
	}

	/**
	 * Gets the description for the check.
	 *
	 * Every check must have a short description explaining what the check does.
	 *
	 * @since 2.3.0
	 *
	 * @return string Description.
	 */
	public function get_description(): string {
		return __( 'Detects plugins that may store personal data without registering a personal data exporter.', 'plugin-check' );
	}

	/**
	 * Gets the documentation URL for the check.
	 *
	 * Every check must have a URL with further information about the check.
	 *
	 * @since 2.3.0
	 *
	 * @return string The documentation URL.
	 */
	public function get_documentation_url(): string {
		return 'https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-exporter-to-your-plugin/';
	}
}
