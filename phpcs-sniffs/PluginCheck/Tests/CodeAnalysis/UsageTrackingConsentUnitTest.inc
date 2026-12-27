<?php

// Options which are enabled by default.
get_option( 'my_plugin_allow_tracking', 'yes' ); // Warning.
get_option( 'my_plugin_telemetry', true ); // Warning.
get_site_option( "my-plugin-usage-tracking", 1 ); // Warning.
get_option( 'my_plugin_usagetracking', 1 ); // Warning.
get_network_option( null, 'myPluginUsageData', 'on' ); // Warning.
get_option( default_value: '1', option: 'my_plugin_share_usage' ); // Warning.
get_option( $prefix . '_tracking_opt_in', TRUE ); // Warning.
get_option( MY_PLUGIN_ANONYMOUS_DATA_OPTION, 'enabled' ); // Warning.
checked( get_option( 'my_plugin_allow_tracking', 'yes' ), 'yes' ); // Warning.

// Options which are not enabled by default.
get_option( 'my_plugin_allow_tracking' );
get_option( 'my_plugin_allow_tracking', 'no' );
get_option( 'my_plugin_allow_tracking', false );
get_option( 'my_plugin_allow_tracking', $default );
get_network_option( 1, 'my_plugin_allow_tracking' );

// Options for something else.
get_option( 'my_plugin_order_tracking', 'yes' );
get_option( 'my_plugin_analytics', 'yes' );
get_option( 'my_plugin_newsletter_opt_in', 'yes' );
get_option( 'my_plugin_disable_telemetry', 'yes' );
get_option( 'my_plugin_usage_tracking_notice', 'yes' );
get_option( 'my_plugin_tracking_opt_out', 'yes' );
$settings->get_option( 'my_plugin_allow_tracking', 'yes' );
My_Plugin::get_option( 'my_plugin_allow_tracking', 'yes' );

// Markup in strings.
echo '<input type="checkbox" name="my_plugin_allow_tracking" value="1" checked>'; // Warning.
echo "<input type=\"checkbox\" name=\"my_plugin_settings[usage_tracking]\" checked=\"checked\" />"; // Warning.
echo '<p>Text</p>
	<input checked type="checkbox" id="my-plugin-opt-in-diagnostic">'; // Warning.
echo '<input type="checkbox" name="my_plugin_allow_tracking" value="1">';
echo '<input type="checkbox" name="my_plugin_allow_tracking" data-checked="1" class="checked">';
echo '<input type="radio" name="my_plugin_allow_tracking" value="0" checked>';
echo '<input type="checkbox" name="my_plugin_disable_telemetry" checked>';
echo '<input type="checkbox" name="my_plugin_deactivate_tracking" checked> Send anonymously';
echo '<input type="checkbox" name="my_plugin_allow_tracking"> Not <b>checked</b>';

echo <<<HTML
<label>
	<input type="checkbox" name="{$prefix}_telemetry" checked> <!-- Warning. -->
</label>
HTML;
?>
<label>
	<input type="checkbox" name="my_plugin_send_usage" value="1" checked> <!-- Warning. -->
</label>
<input
	type="checkbox"
	id="my-plugin-telemetry"
	checked="checked"
/> <!-- Warning on the first line of the tag. -->
<input type="checkbox" name="my_plugin_allow_tracking" <?php checked( get_option( 'my_plugin_allow_tracking' ), 'yes' ); ?>>
<input type="checkbox" name="my_plugin_allow_tracking" <?php checked( get_option( 'my_plugin_allow_tracking', 'yes' ), 'yes' ); // Warning. ?>>
<input type="checkbox" name="show_preview" data-no-track="true" checked>
<input type="checkbox" name="storefront_tracking_email" checked>
