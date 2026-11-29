<?php
/**
 * Template for one result.
 *
 * @package plugin-check
 */

?>
<li class="plugin-check__issue">
	<span class="plugin-check__type plugin-check__type--{{ data.type.toLowerCase() }}">{{ data.typeLabel }}</span>
	<span class="plugin-check__loc">
		<# if ( parseInt( data.line, 10 ) ) { #>
			<?php
			/* translators: 1: Line number, 2: Column number. */
			echo esc_html( sprintf( __( 'Line %1$s:%2$s', 'plugin-check' ), '{{ data.line }}', '{{ data.column }}' ) );
			?>
		<# } else { #>
			<?php esc_html_e( 'File', 'plugin-check' ); ?>
		<# } #>
	</span>
	<div class="plugin-check__issue-body">
		<# if ( data.showFile ) { #>
			<div class="plugin-check__path">
				<span class="plugin-check__path-dir">{{ data.dir }}</span><span class="plugin-check__path-base">{{ data.base }}</span>
			</div>
		<# } #>
		<p class="plugin-check__message">{{{ data.message }}}</p>
		<# if ( data.showCode ) { #>
			<button type="button" class="plugin-check__code" data-copy="{{ data.code }}" title="<?php esc_attr_e( 'Copy check code', 'plugin-check' ); ?>">{{ data.code }}</button>
		<# } #>
		<# if ( data.ai_analysis ) { #>
			<div>
				<# if ( data.ai_analysis.is_false_positive ) { #>
					<span class="plugin-check__ai-analysis plugin-check__ai-analysis--false-positive" title="<?php esc_attr_e( 'AI Analysis', 'plugin-check' ); ?>">
						<span class="plugin-check__ai-analysis-icon" aria-hidden="true">✨</span>
						<?php esc_html_e( 'AI: Potential false positive', 'plugin-check' ); ?>
						<# if ( data.ai_analysis.confidence ) { #>
							(<?php esc_html_e( 'Confidence', 'plugin-check' ); ?>: {{Math.round(data.ai_analysis.confidence * 100)}}%)
						<# } #>
					</span>
				<# } else { #>
					<span class="plugin-check__ai-analysis plugin-check__ai-analysis--valid" title="<?php esc_attr_e( 'AI Analysis', 'plugin-check' ); ?>">
						<span class="plugin-check__ai-analysis-icon" aria-hidden="true">✨</span>
						<?php esc_html_e( 'AI: Valid issue', 'plugin-check' ); ?>
						<# if ( data.ai_analysis.confidence ) { #>
							(<?php esc_html_e( 'Confidence', 'plugin-check' ); ?>: {{Math.round(data.ai_analysis.confidence * 100)}}%)
						<# } #>
					</span>
				<# } #>
			</div>
			<# if ( data.ai_analysis.reasoning ) { #>
				<em class="plugin-check__ai-reasoning">{{{data.ai_analysis.reasoning}}}</em>
			<# } #>
			<# if ( data.ai_analysis.recommendation ) { #>
				<span class="plugin-check__ai-recommendation"><strong><?php esc_html_e( 'Recommendation', 'plugin-check' ); ?>:</strong> {{{data.ai_analysis.recommendation}}}</span>
			<# } #>
		<# } #>
	</div>
	<span class="plugin-check__links">
		<# if ( data.docs ) { #>
			<a href="{{ data.docs }}" target="_blank">
				<?php esc_html_e( 'Learn more', 'plugin-check' ); ?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'plugin-check' ); ?></span>
				<span aria-hidden="true" class="dashicons dashicons-external"></span>
			</a>
		<# } #>
		<# if ( data.link ) { #>
			<a href="{{ data.link }}" target="_blank">
				<?php esc_html_e( 'View in code editor', 'plugin-check' ); ?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'plugin-check' ); ?></span>
				<span aria-hidden="true" class="dashicons dashicons-external"></span>
			</a>
		<# } #>
	</span>
</li>
