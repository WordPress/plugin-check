<?php
/**
 * Template for one group of results: a file, or a check.
 *
 * @package plugin-check
 */

?>
<details class="plugin-check__group" data-key="{{ data.key }}" <# if ( data.open ) { #>open<# } #>>
	<summary>
		<span class="plugin-check__chevron" aria-hidden="true"></span>
		<span class="plugin-check__path">
			<span class="plugin-check__path-dir">{{ data.dir }}</span><span class="plugin-check__path-base">{{ data.base }}</span>
		</span>
		<# if ( data.isDev ) { #>
			<span class="plugin-check__tag"><?php esc_html_e( 'development file', 'plugin-check' ); ?></span>
		<# } #>
		<span class="plugin-check__badges">
			<# if ( data.errorLabel ) { #>
				<span class="plugin-check__badge plugin-check__badge--error">{{ data.errorLabel }}</span>
			<# } #>
			<# if ( data.warningLabel ) { #>
				<span class="plugin-check__badge plugin-check__badge--warning">{{ data.warningLabel }}</span>
			<# } #>
		</span>
	</summary>
	<ul class="plugin-check__issues">{{{ data.rows }}}</ul>
	<# if ( data.moreLabel ) { #>
		<div class="plugin-check__more">
			<button type="button" class="button" data-show-more="{{ data.key }}">{{ data.moreLabel }}</button>
		</div>
	<# } #>
</details>
