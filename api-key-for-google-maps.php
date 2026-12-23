<?php
/**
 * Main plugin file for API KEY for Google Maps.
 *
 * @package     GMAPIKEY
 * @copyright   2016 AyeCode Ltd
 * @license     GPL-2.0+
 * @since       1.0.0
 *
 * @wordpress-plugin
 * Plugin Name: API KEY for Google Maps
 * Plugin URI: https://wpgeodirectory.com/
 * Description: Automatically adds the Google API key and the required callback to Google Maps JavaScript API scripts enqueued by any theme or plugin.
 * Version: 1.2.17
 * Author: AyeCode Ltd
 * Author URI: https://wpgeodirectory.com
 * Text Domain: gmaps-api-key
 * Domain Path: /languages
 * Requires at least: 6.0
 * Tested up to: 7.2
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * The current version number.
 *
 * @since 1.0.0
 */
define( "GMAPIKEY_VERSION", "1.2.17" );


add_action( 'plugins_loaded', 'rgmk_load_textdomain' );
/**
 * Load plugin textdomain.
 *
 * @since 1.0.0
 */
function rgmk_load_textdomain() {
	load_plugin_textdomain( 'gmaps-api-key', false, plugin_basename( dirname( __FILE__ ) ) . '/languages' );
}

/**
 * Sanitize a Google Maps API key.
 *
 * @since 1.2.16
 *
 * @param string $key API key.
 *
 * @return string Sanitized API key.
 */
function rgmk_sanitize_api_key( $key ) {
	if ( ! is_scalar( $key ) ) {
		return '';
	}

	return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $key );
}

/**
 * Get the saved Google Maps API key.
 *
 * @since 1.2.16
 *
 * @return string API key.
 */
function rgmk_get_api_key() {
	return rgmk_sanitize_api_key( get_option( 'rgmk_google_map_api_key' ) );
}

/**
 * Check whether a url is a Google Maps JavaScript API url.
 *
 * @since 1.2.16
 *
 * @param string $url Url.
 *
 * @return bool True if the url host and path belong to the Google Maps JavaScript API.
 */
function rgmk_is_google_maps_js_url( $url ) {
	if ( ! is_string( $url ) || '' === $url ) {
		return false;
	}

	$parts = wp_parse_url( html_entity_decode( $url, ENT_QUOTES ) );

	if ( empty( $parts['host'] ) || empty( $parts['path'] ) ) {
		return false;
	}

	$host = strtolower( $parts['host'] );
	$path = untrailingslashit( $parts['path'] );

	return in_array( $host, array( 'maps.google.com', 'maps.googleapis.com' ), true ) && '/maps/api/js' === $path;
}

/**
 * Clean url.
 *
 * @since   1.0.0
 *
 * @param string $url Url.
 * @param string $original_url Original url.
 * @param string $_context Context.
 *
 * @return string Modified url.
 */
function rgmk_find_add_key( $url, $original_url = '', $_context = 'display' ) {
	if ( ! is_string( $url ) || '' === $url ) {
		return $url;
	}

	$key = rgmk_get_api_key();

	// If no key added no point in checking
	if ( ! $key || ! rgmk_is_google_maps_js_url( $url ) ) {
		return $url;
	}

	/*
	 * The url has already been sanitized by esc_url() at this point. It is changed with plain
	 * string operations only: url-decoding and rebuilding the query (as add_query_arg() and
	 * remove_query_arg() do) would bring back characters that esc_url() has removed.
	 */
	$display = 'display' === $_context;

	// Split off the fragment. In display context skip the "#" of HTML entities like &#038;.
	$fragment = '';

	if ( $display ) {
		$hash_pos = preg_match( '/(?<!&)#/', $url, $matches, PREG_OFFSET_CAPTURE ) ? $matches[0][1] : false;
	} else {
		$hash_pos = strpos( $url, '#' );
	}

	if ( false !== $hash_pos ) {
		$fragment = substr( $url, $hash_pos );
		$base     = substr( $url, 0, $hash_pos );
	} else {
		$base = $url;
	}

	// Use plain separators while working on the query.
	$base = str_replace( array( '&#038;', '&amp;' ), '&', $base );

	if ( $display ) {
		$base = str_replace( '&#039;', "'", $base );
	}

	$query     = '';
	$query_pos = strpos( $base, '?' );
	if ( false !== $query_pos ) {
		$query = substr( $base, $query_pos + 1 );
		$base  = substr( $base, 0, $query_pos );
	}

	$args         = array();
	$has_key      = false;
	$has_callback = false;
	$changed      = false;

	foreach ( preg_split( '/&(?!#?[a-zA-Z0-9]+;)/', $query ) as $arg ) {
		if ( '' === $arg ) {
			continue;
		}

		$name = explode( '=', $arg, 2 );
		$name = $name[0];

		if ( 'key' === $name ) {
			if ( ! $has_key && 'key=' . $key === $arg ) {
				// The saved key is already there.
				$has_key = true;
				$args[]  = $arg;
			} else {
				// Remove a different or duplicate key.
				$changed = true;
			}

			continue;
		}

		if ( 'callback' === $name ) {
			$has_callback = true;
		}

		$args[] = $arg;
	}

	// Nothing to change, return the url as it was.
	if ( $has_key && $has_callback && ! $changed ) {
		return $url;
	}

	if ( ! $has_key ) {
		$args[] = 'key=' . rawurlencode( $key );
	}

	// Since January 2023 Google made callback as a required parameter.
	if ( ! $has_callback ) {
		$args[] = 'callback=rgmkInitGoogleMaps';
	}

	$base .= '?' . implode( '&', $args );

	// Encode the ampersands and single quotes again, as esc_url() does for display.
	if ( $display ) {
		$base = preg_replace( '/&(?!#?[a-zA-Z0-9]+;)/', '&#038;', $base );
		$base = str_replace( "'", '&#039;', $base );
	}

	return $base . $fragment;
}
add_filter( 'clean_url', 'rgmk_find_add_key', 99, 3 );

/**
 * Add the admin menu link.
 *
 * @since   1.0.0
 * @package GMAPIKEY
 */
function rgmk_add_admin_menu() {
	add_submenu_page( 'options-general.php', 'Google API KEY', 'Google API KEY', 'manage_options', 'gmaps-api-key', 'rgmk_add_admin_menu_html' );
}
add_action( 'admin_menu', 'rgmk_add_admin_menu' );

/**
 * The html output for the settings page.
 *
 * @since   1.0.0
 * @since   1.1.0 Added button to generate API KEY from wp-admin.
 * @package GMAPIKEY
 */
function rgmk_add_admin_menu_html() {
	$updated = false;

	if ( isset( $_POST['rgmk_google_map_api_key'] ) && ! empty( $_POST['rgmk_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rgmk_nonce'] ) ), 'rgmk_save' ) && current_user_can( 'manage_options' ) ) {
		$key     = rgmk_sanitize_api_key( sanitize_text_field( wp_unslash( $_POST['rgmk_google_map_api_key'] ) ) );
		update_option( 'rgmk_google_map_api_key', $key );

		// update_option() returns false when the value is unchanged, the save still succeeded.
		$updated = true;
	} elseif ( isset( $_POST['rgmk_google_map_api_key'] ) ) {
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'The key could not be saved. Please reload the page and try again.', 'gmaps-api-key' ) . '</strong></p></div>';
	}

	if ( $updated ) {
		echo '<div class="updated fade"><p><strong>' . esc_html__( 'Key Updated!', 'gmaps-api-key' ) . '</strong></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/*
	 * APIs enabled by the "Generate API Key" button:
	 * Maps JavaScript, Maps Static, Street View Static, Maps Embed, Places (New), Places (Legacy),
	 * Geocoding, Geolocation, Routes, Directions (Legacy), Distance Matrix (Legacy), Elevation and Time Zone.
	 * Legacy APIs are kept for themes and plugins that still use them; Google does not allow new projects
	 * to enable them since March 2025, Places (New) and Routes replace them.
	 */
	$gm_api_ids = array(
		'maps-backend.googleapis.com',
		'static-maps-backend.googleapis.com',
		'street-view-image-backend.googleapis.com',
		'maps-embed-backend.googleapis.com',
		'places.googleapis.com',
		'places-backend.googleapis.com',
		'geocoding-backend.googleapis.com',
		'geolocation.googleapis.com',
		'routes.googleapis.com',
		'directions-backend.googleapis.com',
		'distance-matrix-backend.googleapis.com',
		'elevation-backend.googleapis.com',
		'timezone-backend.googleapis.com',
	);

	$gm_api_url = 'https://console.cloud.google.com/apis/enableflow?apiid=' . implode( ',', $gm_api_ids ) . '&keyType=CLIENT_SIDE&reusekey=true&pli=1';
	?>
	<div class="wrap">
		<h2><?php esc_html_e( 'Retro Add Google Maps API KEY', 'gmaps-api-key' ); ?></h2>
		<p><?php esc_html_e( 'This plugin will attempt to add your Google API KEY to any Google Maps JS file that has properly been enqueued.', 'gmaps-api-key' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=gmaps-api-key' ) ); ?>">
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><label for="gd-api-key"><?php esc_html_e( 'Generate API Key', 'gmaps-api-key' ); ?></label></th>
					<td><a id="gd-api-key" onclick='window.open(this.href, "newwindow", "noopener,noreferrer,width=600,height=400"); return false;' href="<?php echo esc_url( $gm_api_url ); ?>" target="_blank" rel="noopener noreferrer" class="button-primary" title="<?php esc_attr_e( 'Generate API Key - ( MUST be logged in to your Google account )', 'gmaps-api-key' ); ?>"><?php esc_html_e( 'Generate API Key', 'gmaps-api-key' ); ?></a><p class="description"><?php esc_html_e( 'MUST be logged in to your Google account', 'gmaps-api-key' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="rgmk_google_map_api_key"><?php esc_html_e( 'Google Maps API KEY', 'gmaps-api-key' ); ?></label></th>
					<td><input type="text" name="rgmk_google_map_api_key" id="rgmk_google_map_api_key" class="regular-text" title="<?php esc_attr_e( 'Add Google Maps API KEY', 'gmaps-api-key' ); ?>" placeholder="<?php echo esc_attr__( 'Enter your API KEY here', 'gmaps-api-key' ); ?>" value="<?php echo esc_attr( rgmk_get_api_key() ); ?>"><?php wp_nonce_field( 'rgmk_save', 'rgmk_nonce' ); ?><p class="description"><?php esc_html_e( 'Enter the Google Maps API Key.', 'gmaps-api-key' ); ?></p></td>
				</tr>
			</tbody>
		</table>
		<?php submit_button(); ?>
		</form>
	</div><!-- /.wrap -->
	<div class="">
		<hr/>
		<br>
		<a target="_blank" rel="noopener noreferrer" href="https://mapfix.dev/" class="button button-primary button-hero"><?php esc_html_e( 'Check for API key errors', 'gmaps-api-key' ); ?> <span class="dashicons dashicons-external" style="line-height: 2;"></span></a>
	</div>
	<?php
}

/**
 * Add special offer banner on settings page.
 *
 * @since   1.1.0
 * @package GMAPIKEY
 */
function rgmk_show_geodirectory_offer() {
	if ( isset( $_REQUEST['page'] ) && 'gmaps-api-key' === sanitize_key( wp_unslash( $_REQUEST['page'] ) ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( defined( 'GEODIRECTORY_VERSION' ) ) {
			// do nothing
		} else {
			?>
			<div class="notice notice-info is-dismissible rgmk-offer-notice">
				<img src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'gd_banner.jpg' ); ?>" alt="<?php esc_attr_e( 'GeoDirectory', 'gmaps-api-key' ); ?>"/>
				<p><?php
				/* translators: 1: link open tag, 2: link close tag. */
				echo wp_kses_post( wp_sprintf( __( 'API KEY for Google Maps was created for free by %1$sGeoDirectory%2$s - The WordPress directory plugin. Discount Code: APIKEY25OFF', 'gmaps-api-key' ), '<a target="_blank" rel="noopener noreferrer" href="https://wpgeodirectory.com/">', '</a>' ) ); ?></p>
			</div>
			<?php
		}
	}
}
add_action( 'admin_notices', 'rgmk_show_geodirectory_offer' );

/**
 * Add Google Maps API callback script to head.
 *
 * @since 1.2.4
 */
function rgmk_add_callback_script() {
	$script = '<script type="text/javascript">function rgmkInitGoogleMaps(){window.rgmkGoogleMapsCallback=true;try{jQuery(document).trigger("rgmkGoogleMapsLoad")}catch(err){}}</script>';

	/**
	 * Filters the Google Maps JavaScript callback.
	 *
	 * @since 2.2.23
	 *
	 * @param string $script The callback script.
	 */
	$script = apply_filters( 'rgmk_google_map_callback_script', $script );

	echo $script; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action( 'wp_head', 'rgmk_add_callback_script', 1 );
add_action( 'admin_head', 'rgmk_add_callback_script', 1 );
add_action( 'login_head', 'rgmk_add_callback_script', 1 );