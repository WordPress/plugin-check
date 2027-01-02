<?php
/**
 * UsageTrackingConsentSniff
 *
 * @package PluginCheck
 */

namespace PluginCheckCS\PluginCheck\Sniffs\CodeAnalysis;

use PHPCSUtils\Utils\PassedParameters;
use PHPCSUtils\Utils\TextStrings;
use WordPressCS\WordPress\AbstractFunctionParameterSniff;

/**
 * Detects usage tracking settings for which consent is given by default.
 *
 * Consent has to be an active choice by the user. This sniff looks for:
 *
 * - Usage tracking options which are enabled when no value has been saved yet.
 * - Usage tracking checkboxes which are always prechecked.
 *
 * @link https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#7-plugins-may-not-track-users-without-their-consent
 *
 * @since 2.3.0
 */
final class UsageTrackingConsentSniff extends AbstractFunctionParameterSniff {

	/**
	 * Pattern for names of settings that control the sharing of usage data.
	 *
	 * Names have to be specific. Words like "tracking", "analytics", "consent" or "opt-in" on their own
	 * are mostly used for features of the plugin, e.g. visitor statistics, order tracking or newsletters.
	 *
	 * Matched against a name in snake case.
	 *
	 * @since 2.3.0
	 *
	 * @var string
	 */
	const USAGE_TRACKING_PATTERN = '/(?:^|_)(?:
		allow_tracking
		| tracking_(?:allowed|opt_?in)
		| opt_?in_tracking
		| telemetry
		| usage_?(?:tracking|tracker|data|stats|statistics)
		| anonymous_(?:data|usage|stats|statistics|tracking)
		| (?:share|send|collect)_(?:usage|diagnostics?)
		| diagnostics?_(?:data|tracking|opt_?in)
		| opt_?in_diagnostics?
	)(?:_|$)/x';

	/**
	 * Pattern for names where an enabled setting does not mean that usage data is shared.
	 *
	 * Matched against a name in snake case.
	 *
	 * @since 2.3.0
	 *
	 * @var string
	 */
	const EXCLUDED_PATTERN = '/(?:^|_)(?:disable|disabled|disallow|deny|block|stop|no|not|opt_?out|hide|show|dismiss|dismissed|notice|nag|popup)(?:_|$)/';

	/**
	 * The group name for this group of functions.
	 *
	 * @since 2.3.0
	 *
	 * @var string
	 */
	protected $group_name = 'usage_tracking_option';

	/**
	 * List of functions to examine.
	 *
	 * @since 2.3.0
	 *
	 * @var array<string, int> Key is function name, value is the position of the option name.
	 *                         The default value is always the next parameter.
	 */
	protected $target_functions = array(
		'get_option'         => 1,
		'get_site_option'    => 1,
		'get_network_option' => 2,
	);

	/**
	 * Values which are commonly used for an enabled setting.
	 *
	 * @since 2.3.0
	 *
	 * @var array<string>
	 */
	private $enabled_values = array( 'true', '1', 'yes', 'on', 'enable', 'enabled', 'allow', 'allowed' );

	/**
	 * Returns an array of tokens this test wants to listen for.
	 *
	 * @since 2.3.0
	 *
	 * @return array<int|string>
	 */
	public function register() {
		return array_merge(
			parent::register(),
			array(
				T_INLINE_HTML,
				T_CONSTANT_ENCAPSED_STRING,
				T_DOUBLE_QUOTED_STRING,
				T_HEREDOC,
				T_NOWDOC,
			)
		);
	}

	/**
	 * Processes this test, when one of its tokens is encountered.
	 *
	 * @since 2.3.0
	 *
	 * @param int $stackPtr The position of the current token in the stack.
	 * @return int|void Integer stack pointer to skip forward or void to continue normal file processing.
	 */
	public function process_token( $stackPtr ) {
		if ( T_STRING === $this->tokens[ $stackPtr ]['code'] ) {
			return parent::process_token( $stackPtr );
		}

		return $this->process_markup( $stackPtr );
	}

	/**
	 * Process the parameters of a matched function.
	 *
	 * @since 2.3.0
	 *
	 * @param int    $stackPtr        The position of the current token in the stack.
	 * @param string $group_name      The name of the group which was matched.
	 * @param string $matched_content The token content (function name) which was matched in lowercase.
	 * @param array  $parameters      Array with information about the parameters.
	 * @return void
	 */
	public function process_parameters( $stackPtr, $group_name, $matched_content, $parameters ) {
		$position      = $this->target_functions[ $matched_content ];
		$option_param  = PassedParameters::getParameterFromStack( $parameters, $position, 'option' );
		$default_param = PassedParameters::getParameterFromStack( $parameters, $position + 1, 'default_value' );

		if ( false === $option_param || false === $default_param ) {
			return;
		}

		$default = strtolower( TextStrings::stripQuotes( $default_param['clean'] ) );

		if ( ! in_array( $default, $this->enabled_values, true ) || ! $this->is_usage_tracking_name( $option_param['clean'] ) ) {
			return;
		}

		$this->phpcsFile->addWarning(
			'The option %s appears to enable usage tracking by default. Usage data may only be sent after the user has actively opted in.',
			$stackPtr,
			'EnabledByDefault',
			array( $option_param['clean'] )
		);
	}

	/**
	 * Looks for prechecked usage tracking checkboxes in a piece of HTML.
	 *
	 * @since 2.3.0
	 *
	 * @param int $stackPtr The position of the first token of the HTML.
	 * @return int Stack pointer to skip to, as HTML with multiple lines consists of multiple tokens.
	 */
	private function process_markup( $stackPtr ) {
		$markup  = '';
		$offsets = array();
		$next    = $stackPtr;

		do {
			$offsets[ $next ] = strlen( $markup );
			$markup          .= $this->tokens[ $next ]['content'];
			++$next;
		} while ( isset( $this->tokens[ $next ] ) && $this->tokens[ $next ]['code'] === $this->tokens[ $stackPtr ]['code'] );

		if ( false === stripos( $markup, 'checked' ) ) {
			return $next;
		}

		// Quotes may be escaped inside of a PHP string. Replace the backslash to keep the offsets intact.
		$markup = str_replace( array( '\\"', "\\'" ), array( ' "', " '" ), $markup );

		preg_match_all( '/<input\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $markup, $matches, PREG_OFFSET_CAPTURE );

		foreach ( $matches[0] as $match ) {
			$name = $this->get_prechecked_tracking_name( $match[0] );

			if ( '' === $name ) {
				continue;
			}

			$tag_offset = $match[1];
			$tag_tokens = array_filter(
				$offsets,
				static function ( $offset ) use ( $tag_offset ) {
					return $offset <= $tag_offset;
				}
			);

			$this->phpcsFile->addWarning(
				'The checkbox "%s" appears to enable usage tracking and is prechecked. Usage data may only be sent after the user has actively opted in.',
				max( array_keys( $tag_tokens ) ),
				'PrecheckedCheckbox',
				array( $name )
			);
		}

		return $next;
	}

	/**
	 * Gets the name or ID of an input tag, if it is a prechecked usage tracking checkbox.
	 *
	 * @since 2.3.0
	 *
	 * @param string $tag The input tag.
	 * @return string The name or ID, or an empty string if the tag is something else.
	 */
	private function get_prechecked_tracking_name( $tag ) {
		preg_match_all( '/\s([a-z-]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/i', $tag, $matches, PREG_SET_ORDER );

		$attributes = array();
		foreach ( $matches as $match ) {
			$attributes[ strtolower( $match[1] ) ] = isset( $match[2] ) ? trim( $match[2], "\"' " ) : '';
		}

		if ( ! isset( $attributes['checked'], $attributes['type'] ) || 'checkbox' !== strtolower( $attributes['type'] ) ) {
			return '';
		}

		foreach ( array( 'name', 'id' ) as $attribute ) {
			if ( isset( $attributes[ $attribute ] ) && $this->is_usage_tracking_name( $attributes[ $attribute ] ) ) {
				return $attributes[ $attribute ];
			}
		}

		return '';
	}

	/**
	 * Checks whether a name belongs to a setting that controls the sharing of usage data.
	 *
	 * @since 2.3.0
	 *
	 * @param string $name Name of an option or a form field.
	 * @return bool True if the setting controls the sharing of usage data, false otherwise.
	 */
	private function is_usage_tracking_name( $name ) {
		// Convert camel case, kebab case and array notation to snake case.
		$name = preg_replace( '/(?<=[a-z0-9])(?=[A-Z])/', '_', $name );
		$name = strtolower( preg_replace( '/[^a-zA-Z0-9]+/', '_', $name ) );

		return preg_match( self::USAGE_TRACKING_PATTERN, $name ) && ! preg_match( self::EXCLUDED_PATTERN, $name );
	}
}
