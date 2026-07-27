<?php
/**
 * Settings screen, rendered with WP Sockets.
 *
 * Replaces the bespoke form stack under `core/` (Form / FormField / Processor /
 * Validator plus a template partial per field type) with a declarative socket
 * configuration rendered by React.
 *
 * ## The storage contract is deliberately unchanged
 *
 * The rest of the plugin reads these settings with strict string comparisons —
 * `allow_edit_on_post_page !== "1"`, `admins_only === "1"`,
 * `enable_autocomplete === "1"` — and iterates `display_on_post_types` expecting
 * `array( 'post' => 'on' )`. A checkbox that stored a real boolean would
 * therefore pass through the UI looking correct while silently switching the
 * feature off, because `true !== "1"`.
 *
 * So `sanitize_setting()` normalises whatever the editor sends back into the
 * legacy shape. Every existing reader — the `body_class` filter, the editor meta
 * box, the autocomplete data — keeps working with no changes.
 *
 * @package CustomBodyClass
 */

namespace CustomBodyClass\Settings;

defined( 'ABSPATH' ) || die;

const OPTION = 'custom_body_class_settings';

/**
 * Settings stored as "1" or "0" strings rather than booleans.
 *
 * @var string[]
 */
const BOOLEAN_KEYS = array(
	'allow_edit_on_post_page',
	'admins_only',
	'enable_autocomplete',
);

/**
 * Post types offered by the settings screen.
 *
 * Mirrors what the old `post_types_checkbox` partial listed via `get_post_types()`.
 *
 * @return string[]
 */
function post_type_choices() {
	$post_types = get_post_types( array(), 'names' );

	return array_values( $post_types );
}

/**
 * Register the option so it can be read and written over the REST API.
 *
 * The option previously existed only via `add_option()`, so it was not exposed
 * to `/wp/v2/settings` at all and a JavaScript settings screen could not save
 * it.
 *
 * @return void
 */
function register() {
	register_setting(
		'general',
		OPTION,
		array(
			'type'              => 'object',
			'default'           => array(),
			'sanitize_callback' => __NAMESPACE__ . '\\sanitize_setting',
			'show_in_rest'      => array(
				'schema' => array(
					'type' => 'object',
					/*
					 * Values are stored in the plugin's historical shape ("1" /
					 * "0" strings, and a post-type map) rather than as typed
					 * booleans, so the schema stays permissive and
					 * `sanitize_setting()` does the enforcing. Declaring
					 * booleans here would make the REST layer reject the very
					 * values the rest of the plugin expects.
					 */
					'additionalProperties' => true,
				),
			),
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\\register', 20 );

/**
 * Coerce a submitted value to the plugin's historical "1" / "0" strings.
 *
 * Accepts booleans (what the checkbox socket sends), the strings the old form
 * submitted, and the `'on'` a raw HTML checkbox posts.
 *
 * @param mixed $value Submitted value.
 * @return string `"1"` or `"0"`.
 */
function to_legacy_boolean( $value ) {
	if ( is_bool( $value ) ) {
		return $value ? '1' : '0';
	}

	if ( is_string( $value ) ) {
		return in_array( strtolower( $value ), array( '1', 'on', 'true', 'yes' ), true ) ? '1' : '0';
	}

	return $value ? '1' : '0';
}

/**
 * Normalise the submitted settings into the shape the plugin reads.
 *
 * Unrecognised keys are preserved: the option has accumulated values over the
 * years (`display_settings`, `settings_saved_once`) that this screen does not
 * edit but must not drop.
 *
 * @param mixed $input Submitted settings.
 * @return array Sanitised settings.
 */
function sanitize_setting( $input ) {
	$existing = get_option( OPTION );
	$existing = is_array( $existing ) ? $existing : array();

	if ( ! is_array( $input ) ) {
		return $existing;
	}

	$output = array_merge( $existing, $input );

	foreach ( BOOLEAN_KEYS as $key ) {
		if ( isset( $output[ $key ] ) ) {
			$output[ $key ] = to_legacy_boolean( $output[ $key ] );
		}
	}

	if ( isset( $output['global_class'] ) ) {
		// Kept as free text: the front end passes it through
		// `sanitize_html_class()` when adding it, and may hold several words.
		$output['global_class'] = sanitize_text_field( $output['global_class'] );
	}

	if ( isset( $output['display_on_post_types'] ) ) {
		$output['display_on_post_types'] = sanitize_post_types( $output['display_on_post_types'] );
	}

	return $output;
}

/**
 * Normalise the post-type selection to `array( 'post' => 'on' )`.
 *
 * `add_post_type_custom_body_class_in_front()` iterates this map, so only
 * selected types may appear, each with the literal value `on`. Accepts either
 * that map (with any truthy value) or a plain list of slugs.
 *
 * @param mixed $value Submitted selection.
 * @return array Map of post type slug to `'on'`.
 */
function sanitize_post_types( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$valid  = post_type_choices();
	$output = array();

	foreach ( $value as $key => $item ) {
		// A list of slugs, or a map of slug => truthy.
		$slug     = is_int( $key ) ? $item : $key;
		$selected = is_int( $key ) ? true : $item;

		if ( ! is_string( $slug ) || ! in_array( $slug, $valid, true ) ) {
			continue;
		}

		if ( '0' === $selected || false === $selected || '' === $selected || null === $selected ) {
			continue;
		}

		$output[ $slug ] = 'on';
	}

	return $output;
}

/**
 * Socket configuration for the settings screen.
 *
 * A direct translation of `settings/general.php`. The `switch` fields become
 * `checkbox` sockets, `text` stays `text`, and `post_types_checkbox` becomes a
 * custom socket type registered in JavaScript — the framework resolves unknown
 * types through its `{appId}Sockets.socketType{Type}` filter, so a plugin can
 * add one without touching the framework.
 *
 * `settings_saved_once` is not carried over: it was a hidden field and nothing
 * in the plugin reads it.
 *
 * @return array
 */
function socket_config() {
	return array(
		'selector'       => '#wp-sockets-root-custom_body_class',
		'mode'           => 'panel',
		'title'          => esc_html__( 'Custom Body Class', 'wp-custom-body-class' ),
		'withSaveButton' => true,
		'autosave'       => false,
		'sockets'        => array(
			array(
				'id'       => 'general',
				'type'     => 'dataform',
				'label'    => esc_html__( 'General Settings', 'wp-custom-body-class' ),
				'layout'   => 'regular',
				'children' => array(
					array(
						'id'          => 'allow_edit_on_post_page',
						'type'        => 'checkbox',
						'label'       => esc_html__( 'Enable Custom Body Class Editor', 'wp-custom-body-class' ),
						'description' => esc_html__( 'Disabling this will not remove the classes from the front end.', 'wp-custom-body-class' ),
					),
					array(
						'id'    => 'admins_only',
						'type'  => 'checkbox',
						'label' => esc_html__( 'Restrict to administrators only', 'wp-custom-body-class' ),
					),
					array(
						'id'    => 'enable_autocomplete',
						'type'  => 'checkbox',
						'label' => esc_html__( 'Enable autocomplete', 'wp-custom-body-class' ),
					),
					array(
						'id'          => 'global_class',
						'type'        => 'text',
						'label'       => esc_html__( 'Global Class', 'wp-custom-body-class' ),
						'description' => esc_html__( 'A CSS class added on every page of the site.', 'wp-custom-body-class' ),
					),
					array(
						'id'          => 'display_on_post_types',
						'type'        => 'post_types_checkbox',
						'label'       => esc_html__( 'Post Types', 'wp-custom-body-class' ),
						'description' => esc_html__( 'Which post types get the editor field.', 'wp-custom-body-class' ),
						// Passed from PHP so the control needs no REST request.
						'choices'     => post_type_choices(),
					),
				),
			),
		),
	);
}

/**
 * Which build to load.
 *
 * The framework ships a DataForms build and a DataViews-free one. DataViews'
 * dependency chain needs the `wp-theme` script handle, which WordPress 7.0
 * registers and 6.8 does not — and WordPress responds to a missing dependency by
 * silently declining to print the script and skipping its whole chain, which
 * would leave this screen blank. This plugin supports far older WordPress than
 * that, so it ships both and picks per request.
 *
 * @return string Asset base name.
 */
function asset_name() {
	return wp_script_is( 'wp-theme', 'registered' ) ? 'index' : 'index-legacy';
}

/**
 * Enqueue the settings screen assets.
 *
 * @param string $hook_suffix Current admin page.
 * @return void
 */
function enqueue( $hook_suffix ) {
	if ( 'settings_page_custom_body_class' !== $hook_suffix ) {
		return;
	}

	$asset      = asset_name();
	$asset_path = plugin_dir_path( __FILE__ ) . "build/{$asset}.asset.php";

	if ( ! file_exists( $asset_path ) ) {
		return;
	}

	$asset_file = include $asset_path;

	wp_enqueue_script(
		'custom-body-class-settings',
		plugins_url( "build/{$asset}.js", __FILE__ ),
		$asset_file['dependencies'],
		$asset_file['version'],
		true
	);

	wp_enqueue_style( 'wp-components' );
	wp_enqueue_style(
		'custom-body-class-settings',
		plugins_url( "build/{$asset}.css", __FILE__ ),
		array( 'wp-components' ),
		$asset_file['version']
	);
	wp_style_add_data( 'custom-body-class-settings', 'rtl', 'replace' );

	wp_add_inline_script(
		'custom-body-class-settings',
		sprintf(
			'wp.domReady( function () { if ( window.WPSockets ) { window.WPSockets.createSocketsWpRoot( %s, %s ); } } );',
			wp_json_encode( OPTION ),
			wp_json_encode( socket_config() )
		)
	);
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue' );

/**
 * Render the settings screen container.
 *
 * @return void
 */
function render_page() {
	echo '<div class="wrap"><div id="wp-sockets-root-custom_body_class"></div></div>';
}

/**
 * Default settings.
 *
 * Values use the plugin's historical string shape, matching what
 * `sanitize_setting()` writes and what the rest of the plugin compares against.
 * Previously lived in `plugin-defaults.php`, loaded by the old form framework.
 *
 * @return array
 */
function defaults() {
	return array(
		'display_on_post_types'   => array(
			'post' => 'on',
			'page' => 'on',
		),
		'allow_edit_on_post_page' => '1',
		'admins_only'             => '0',
		'enable_autocomplete'     => '1',
		'global_class'            => '',
	);
}

/**
 * Seed the option, and add any keys introduced since it was first stored.
 *
 * Preserves the previous behaviour: the option is created on first run, and an
 * existing option gains defaults for keys it does not yet have without losing
 * stored values.
 *
 * @return void
 */
function maybe_seed_defaults() {
	$defaults = defaults();
	$current  = get_option( OPTION );

	if ( false === $current ) {
		add_option( OPTION, $defaults );
		return;
	}

	if ( ! is_array( $current ) ) {
		return;
	}

	$missing = array_diff_key( $defaults, $current );

	if ( ! empty( $missing ) ) {
		update_option( OPTION, array_merge( $defaults, $current ) );
	}
}
