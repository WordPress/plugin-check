<?php

$var            = 'This file contains https://127.0.0.1/example url.'; // Error.
$sample_url     = 'Sample URL is http://docker.local/example here.'; // Error.
$custom_url     = 'Custom URL https://docker.localhost/example here.'; // Error.
$custom_content = file_get_contents("http://127.0.0.1/api.php?url=$url"); // Error.

wp_register_script( 'custom-js', 'https://127.0.0.1/dist/custom.js' ); // Error.
wp_enqueue_script( 'custom-js', 'https://127.0.0.1/dist/custom.js' ); // Error.
wp_register_style( 'custom-css', 'http://localhost/dist/custom.css' ); // Error.
wp_enqueue_style( 'custom-css', 'http://LOCALHOST/dist/custom.css' ); // Error.

$important_links = array(
  'view-pro'      => array(
    'link' => esc_url( 'https://staging.local/resources' ), // Error.
  ),
);

// This file contains https://localhost/test-plugin-localhost-with-errors url. Good.

/*
 * Another comment https://localhost/test-plugin-localhost-with-errors URL.
 */

$multiple_urls = 'Custom URL https://docker.localhost/example and https://localhost/example.php here.'; // Error.
?>

<img src="<?php echo "http://localhost/image.png"; ?>" alt="" /><!-- Error. -->

<p>URL in inline HTML is http://localhost/example2.php bad.</p><!-- Error. -->

<?php

$multiline_string = 'A multi-line string with URLs
	https://docker.localhost/example and
	https://localhost/example.php here.'; // Errors.

$multiline_string = <<<'TEXT'
	Another multi-line string with URLs
	https://docker.localhost/example and
	https://localhost/example.php here.
TEXT; // Errors.

$with_port          = 'http://localhost:8080/api'; // Error.
$port_only          = 'http://localhost:3000'; // Error.
$no_path            = 'http://localhost'; // Error.
$ip_with_port       = 'https://127.0.0.1:8000/status'; // Error.
$protocol_relative  = '//localhost:8080/api'; // Error.
$subdomain_port     = 'http://docker.local:8080'; // Error.
$query_string       = 'http://docker.local?foo=bar'; // Error.
$end_of_sentence    = 'The URL is http://localhost.'; // Error.
$interpolated_port  = "http://localhost:$port/api"; // Error.
$interpolated_host  = "http://{$name}.local/api"; // Error.
$interpolated_key   = "http://{$config['name']}.local/api"; // Error.
$two_urls_with_port = 'http://localhost:8080 and http://docker.local:3000'; // Errors.

$localdomain        = 'https://example.localdomain.com/'; // Good.
$localhost_as_label = 'https://localhost.example.com/'; // Good.
$local_as_label     = 'https://docker.local.example.com/'; // Good.
$local_with_hyphen  = 'https://docker.local-example.com/'; // Good.
$local_in_path      = 'https://example.com/docker.local/example'; // Good.
$local_after_url    = 'See https://example.com for docker.local/example'; // Good.
$longer_ip          = 'https://127.0.0.10/'; // Good.
