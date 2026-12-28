<?php
/**
 * Checks that the abilities stay off until the site owner switches them on.
 *
 * Run inside a WordPress install with the plugin active:
 *
 *     wp eval-file wp-content/plugins/wp-custom-body-class/tests/abilities-disabled.php
 *
 * Separate from tests/abilities.php because abilities are registered once per
 * request: a single run cannot see both the "off" and the "on" registration.
 * Restores the plugin settings when done. Not shipped in the release zip.
 */

// Only ever run through WP-CLI: it changes settings.
if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$pass = 0; $fail = 0;
$t = function ( $name, $ok, $got = null ) use ( &$pass, &$fail ) {
	if ( $ok ) { $pass++; echo "ok   $name\n"; }
	else { $fail++; echo "FAIL $name => " . wp_json_encode( $got ) . "\n"; }
};

$orig = get_option( 'custom_body_class_settings' );

// Write the option exactly as given, the way it sits in the database. A normal
// save runs through sanitize_setting(), which merges into what is stored and
// drops keys it does not know, so it cannot stage "the key is absent" or put
// the original value back unchanged.
$raw = function ( $value ) {
	$filter = 'sanitize_option_custom_body_class_settings';
	$had    = remove_filter( $filter, 'CustomBodyClass\\Settings\\sanitize_setting' );
	update_option( 'custom_body_class_settings', $value );
	if ( $had ) {
		add_filter( $filter, 'CustomBodyClass\\Settings\\sanitize_setting' );
	}
};

$t( 'defaults: the setting is off', '0' === \CustomBodyClass\Settings\defaults()['enable_abilities'], \CustomBodyClass\Settings\defaults() );

// A site upgrading from a version without the setting.
$legacy = is_array( $orig ) ? $orig : array();
unset( $legacy['enable_abilities'] );
$raw( $legacy );
$t( 'upgrade: a missing setting counts as off', false === \CustomBodyClass\Abilities\is_enabled() );
\CustomBodyClass\Settings\maybe_seed_defaults();
$seeded = get_option( 'custom_body_class_settings' );
$t( 'upgrade: seeding adds the setting as off', isset( $seeded['enable_abilities'] ) && '0' === $seeded['enable_abilities'], $seeded );
$kept = $seeded; unset( $kept['enable_abilities'] );
$t( 'upgrade: seeding keeps every other stored value', $kept == $legacy, array( $kept, $legacy ) );

foreach ( array( '0', '', 'yes', 'on', null, false ) as $value ) {
	$raw( array_merge( $legacy, array( 'enable_abilities' => $value ) ) );
	$t( 'stays off for a stored ' . wp_json_encode( $value ), false === \CustomBodyClass\Abilities\is_enabled(), $value );
}
$raw( array_merge( $legacy, array( 'enable_abilities' => '1' ) ) );
$t( 'is on for a stored "1"', true === \CustomBodyClass\Abilities\is_enabled() );

$saved = \CustomBodyClass\Settings\sanitize_setting( array( 'enable_abilities' => true ) );
$t( 'settings: a toggle switched on is stored as "1"', '1' === $saved['enable_abilities'], $saved );
$saved = \CustomBodyClass\Settings\sanitize_setting( array( 'enable_abilities' => false ) );
$t( 'settings: a toggle switched off is stored as "0"', '0' === $saved['enable_abilities'], $saved );

// Registration, with the setting off. This is the first time the registry is
// touched in this request, so it is what a real request would see.
$raw( array_merge( $legacy, array( 'enable_abilities' => '0' ) ) );
wp_set_current_user( 1 );
$t( 'off: get ability is not registered', ! wp_has_ability( 'custom-body-class/get-post-classes' ) );
$t( 'off: set ability is not registered', ! wp_has_ability( 'custom-body-class/set-post-classes' ) );
$t( 'off: category is not registered', ! wp_has_ability_category( 'custom-body-class' ) );

$res   = rest_do_request( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' ) );
$names = wp_list_pluck( (array) $res->get_data(), 'name' );
$t( 'off: REST list does not include them', ! array_filter( $names, function ( $n ) { return 0 === strpos( (string) $n, 'custom-body-class/' ); } ), $names );

$post = wp_insert_post( array( 'post_title' => 'cbc off', 'post_status' => 'publish' ) );
update_post_meta( $post, '_custom_body_class', 'keep-me' );
$req = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/custom-body-class/get-post-classes/run' );
$req->set_query_params( array( 'input' => array( 'post_id' => $post ) ) );
$res = rest_do_request( $req );
$t( 'off: REST get returns 404', 404 === $res->get_status(), $res->get_status() );
$req = new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/custom-body-class/set-post-classes/run' );
$req->set_header( 'Content-Type', 'application/json' );
$req->set_body( wp_json_encode( array( 'input' => array( 'post_id' => $post, 'classes' => array(), 'mode' => 'replace' ) ) ) );
$res = rest_do_request( $req );
$t( 'off: REST set returns 404 and changes nothing', 404 === $res->get_status() && 'keep-me' === get_post_meta( $post, '_custom_body_class', true ), array( $res->get_status(), get_post_meta( $post, '_custom_body_class', true ) ) );

wp_delete_post( $post, true );
$raw( $orig );
echo "RESULT $pass passed, $fail failed\n";
