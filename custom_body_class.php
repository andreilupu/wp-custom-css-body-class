<?php
/*
Plugin Name: Custom Body Class
Plugin URI:  https://a.lup.dev
Description: A plugin which allows you to add a custom CSS class the HTML body tag
Version: 0.8.0
Requires at least: 7.0
Requires PHP: 7.4
Author: Andrei Lupu
Author URI: https://a.lup.dev
Author Email: euthelup@gmail.com
Text Domain: wp-custom-body-class
License:     GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt
Domain Path: /lang
*/

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! function_exists( 'init_custom_body_class_plugin' ) ) {
	/**
	 * Boot the plugin.
	 *
	 * The settings screen is built with WP Sockets. The form framework that used
	 * to live under `core/`, along with its `plugin-config.php`, `settings/` and
	 * `views/form-partials/` companions, has been removed — so nothing is loaded
	 * here beyond the settings registration and the plugin class itself.
	 *
	 * The `EXT` constant, the `custom_body_class::` static helpers and the
	 * `callbacks/` autoloading all belonged to that framework and are gone with
	 * it. Translations load through `CustomBodyClassPlugin::load_plugin_textdomain()`,
	 * already hooked on `init`.
	 */
	function init_custom_body_class_plugin() {
		global $custom_body_class_plugin;

		$path = plugin_dir_path( __FILE__ );

		// Registers the option for the REST API, normalises submitted values back
		// to the shape the rest of the plugin reads, and seeds defaults.
		require_once $path . 'wp-sockets-settings.php';
		\CustomBodyClass\Settings\maybe_seed_defaults();

		require_once $path . 'class-custom_body_class.php';

		$custom_body_class_plugin = CustomBodyClassPlugin::get_instance();
	}
}

add_action( 'init', 'init_custom_body_class_plugin' );

/*
 * Abilities are registered on their own hooks, which can fire during `init`
 * before this plugin's own callback runs, so they are wired at load time.
 *
 * The check keeps a second copy of the plugin, active from another folder,
 * from declaring the same functions twice.
 */
if ( ! function_exists( 'CustomBodyClass\\Abilities\\register_abilities' ) ) {
	require_once plugin_dir_path( __FILE__ ) . 'abilities.php';
}
