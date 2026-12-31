<?php
/**
 * Class WordPress\Plugin_Check\Utilities\PHPCS_Json_Report
 *
 * @package plugin-check
 */

namespace WordPress\Plugin_Check\Utilities;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Reports\Json;

/**
 * PHP_CodeSniffer JSON report that is valid for files that are not UTF-8 encoded.
 *
 * Messages can quote code from the scanned file. The default JSON report encodes each message on
 * its own and outputs nothing for a message with invalid UTF-8. This drops the message and, when
 * another message follows in the same file, makes the whole report invalid JSON.
 *
 * @since 2.3.0
 */
class PHPCS_Json_Report extends Json {

	/**
	 * Generates the report for a single processed file.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @since 2.3.0
	 *
	 * @param array $report      Prepared report data.
	 * @param File  $phpcsFile   The file being reported on.
	 * @param bool  $showSources Whether to show the source codes.
	 * @param int   $width       Maximum allowed line width.
	 * @return bool Always true, as every file is part of the report.
	 *
	 * @phpcs:disable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Parameter names match the parent method.
	 */
	public function generateFileReport( $report, File $phpcsFile, $showSources = false, $width = 80 ) {
		$messages = array();

		foreach ( $report['messages'] as $line => $line_messages ) {
			foreach ( $line_messages as $column => $column_messages ) {
				foreach ( $column_messages as $message ) {
					$message['message'] = str_replace( array( "\n", "\r", "\t" ), array( '\n', '\r', '\t' ), $message['message'] );
					$message['line']    = $line;
					$message['column']  = $column;

					$messages[] = $message;
				}
			}
		}

		$file_report = array(
			'errors'   => $report['errors'],
			'warnings' => $report['warnings'],
			'messages' => $messages,
		);

		// The parent class combines the file reports and removes the last comma.
		echo $this->encode( (string) $report['filename'] ) . ':' . $this->encode( $file_report ) . ','; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		return true;
	}

	/**
	 * Encodes a value as JSON and replaces invalid UTF-8 with the Unicode replacement character.
	 *
	 * @since 2.3.0
	 *
	 * @param mixed $value Value to encode.
	 * @return string JSON.
	 */
	private function encode( $value ): string {
		return (string) wp_json_encode( $value, JSON_INVALID_UTF8_SUBSTITUTE );
	}
}
