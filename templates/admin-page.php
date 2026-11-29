<?php
/**
 * Template for the Admin page.
 *
 * @package plugin-check
 */

?>

<div class="wrap">

	<h1><?php esc_html_e( 'Plugin Check', 'plugin-check' ); ?></h1>

	<div class="plugin-check-content">

		<?php if ( ! empty( $available_plugins ) ) { ?>

			<form class="plugin-check__run">
				<div class="plugin-check__run-main">
					<h2>
						<label class="title" for="plugin-check__plugins-dropdown">
							<?php esc_html_e( 'Check the Plugin', 'plugin-check' ); ?>
						</label>
					</h2>

					<p id="plugin-check__description">
						<?php esc_html_e( 'Select a plugin to check it for best practices in several categories and security issues. For more information about the checks, use the Help tab at the top of this page.', 'plugin-check' ); ?>
					</p>

					<select id="plugin-check__plugins-dropdown" name="plugin_check_plugins" aria-describedby="plugin-check__description">
						<?php if ( 1 !== count( $available_plugins ) ) { ?>
							<option value=""><?php esc_html_e( 'Select Plugin', 'plugin-check' ); ?></option>
						<?php } ?>
						<?php foreach ( $available_plugins as $plugin_basename => $available_plugin ) { ?>
							<option value="<?php echo esc_attr( $plugin_basename ); ?>"<?php selected( $selected_plugin_basename, $plugin_basename ); ?>>
								<?php echo esc_html( $available_plugin['Name'] ); ?>
							</option>
						<?php } ?>
					</select>

					<input type="submit" value="<?php esc_attr_e( 'Check it!', 'plugin-check' ); ?>" id="plugin-check__submit" class="button button-primary" />
					<span id="plugin-check__spinner" class="spinner"></span>
				</div>

				<div class="notice notice-error inline is-hidden" role="alert" tabindex="-1" id="plugin-check__client-error"></div>

				<details class="plugin-check__options" id="plugin-check__options">
					<summary>
						<span class="plugin-check__options-label">
							<span class="plugin-check__chevron" aria-hidden="true"></span>
							<?php esc_html_e( 'Options', 'plugin-check' ); ?>
						</span>
						<span class="plugin-check__options-summary" id="plugin-check__options-summary"></span>
						<span class="plugin-check__options-edit" aria-hidden="true"><?php esc_html_e( 'Edit', 'plugin-check' ); ?></span>
					</summary>

					<div class="plugin-check__options-grid">
						<fieldset id="plugin-check__categories">
							<legend><?php esc_html_e( 'Categories', 'plugin-check' ); ?></legend>
							<?php foreach ( $categories as $category => $label ) : ?>
								<label for="<?php echo esc_attr( $category ); ?>">
									<input type="checkbox" id="<?php echo esc_attr( $category ); ?>" name="categories" value="<?php echo esc_attr( $category ); ?>" <?php checked( in_array( $category, $user_enabled_categories, true ) ); ?> />
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
						</fieldset>

						<fieldset id="plugin-check__types-container">
							<legend><?php esc_html_e( 'Types', 'plugin-check' ); ?></legend>
							<?php foreach ( $types as $type => $label ) : ?>
								<label for="<?php echo esc_attr( $type ); ?>">
									<input type="checkbox" id="<?php echo esc_attr( $type ); ?>" name="types" value="<?php echo esc_attr( $type ); ?>" checked="checked" />
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
						</fieldset>

						<fieldset id="plugin-check__ai-container">
							<legend><?php esc_html_e( 'AI Settings', 'plugin-check' ); ?></legend>
							<label>
								<input type="checkbox" value="use-ai" id="plugin-check__use-ai" data-label="<?php esc_attr_e( 'AI Analysis', 'plugin-check' ); ?>" />
								<?php esc_html_e( 'Enable AI Analysis', 'plugin-check' ); ?>
							</label>
						</fieldset>

						<fieldset id="plugin-check__pcpignore-container">
							<legend><?php esc_html_e( 'Custom Exclusions', 'plugin-check' ); ?></legend>
							<label>
								<input type="checkbox" value="use-pcpignore" id="plugin-check__use-pcpignore" data-label=".pcpignore" />
								<?php esc_html_e( 'Use .pcpignore custom exclusions', 'plugin-check' ); ?>
							</label>
							<?php if ( $has_experimental_checks ) { ?>
								<label>
									<input type="checkbox" value="include-experimental" id="plugin-check__include-experimental" data-label="<?php esc_attr_e( 'Experimental', 'plugin-check' ); ?>" />
									<?php esc_html_e( 'Include Experimental Checks', 'plugin-check' ); ?>
								</label>
							<?php } ?>
						</fieldset>
					</div>
				</details>
			</form>

		<?php } else { ?>

			<h2><?php esc_html_e( 'No plugins available.', 'plugin-check' ); ?></h2>

		<?php } ?>
	</div>

	<div id="plugin-check__export-controls" class="plugin-check__export-controls"></div>
	<div id="plugin-check__results"></div>

</div>
