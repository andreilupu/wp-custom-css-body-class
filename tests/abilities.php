<?php
/**
 * Checks for the abilities in abilities.php.
 *
 * Run inside a WordPress install with the plugin active and a public `book`
 * post type registered:
 *
 *     wp eval-file wp-content/plugins/wp-custom-body-class/tests/abilities.php
 *
 * It creates two users and two posts, restores the plugin settings when done,
 * and leaves one post behind (its ID is printed) carrying
 * `front-check mobile-phone-only`, so the front end can be checked by hand.
 * Not shipped in the release zip.
 */

// Only ever run through WP-CLI: it creates users and changes settings.
if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$pass = 0; $fail = 0;
$t = function ( $name, $ok, $got = null ) use ( &$pass, &$fail ) {
	if ( $ok ) { $pass++; echo "ok   $name\n"; }
	else { $fail++; echo "FAIL $name => " . wp_json_encode( $got ) . "\n"; }
};
$code = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : null; };

$orig = get_option( 'custom_body_class_settings' );
$set  = function ( $over ) use ( $orig ) {
	update_option( 'custom_body_class_settings', array_merge( array(
		'display_on_post_types' => array( 'post' => 'on', 'page' => 'on' ),
		'allow_edit_on_post_page' => '1', 'admins_only' => '0', 'enable_autocomplete' => '1', 'global_class' => '', 'enable_abilities' => '1',
	), $over ) );
};
$set( array() );

$admin  = 1;
$editor = wp_insert_user( array( 'user_login' => 'cbc_ed_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$sub    = wp_insert_user( array( 'user_login' => 'cbc_sub_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$post   = wp_insert_post( array( 'post_title' => 'cbc ability', 'post_status' => 'publish', 'post_type' => 'post' ) );
$book   = wp_insert_post( array( 'post_title' => 'cbc book', 'post_status' => 'publish', 'post_type' => 'book' ) );

$get = wp_get_ability( 'custom-body-class/get-post-classes' );
$put = wp_get_ability( 'custom-body-class/set-post-classes' );
$t( 'both abilities registered', $get && $put );
$t( 'category registered', wp_has_ability_category( 'custom-body-class' ) );
if ( ! $get || ! $put ) { echo "RESULT $pass passed, $fail failed\n"; return; }

wp_set_current_user( $admin );
$r = $get->execute( array( 'post_id' => $post ) );
$t( 'get: empty list on a fresh post', ! is_wp_error( $r ) && array() === $r['classes'], $r );

$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'alpha', 'mobile-beta' ), 'mode' => 'replace' ) );
$t( 'set: replace swaps the list', ! is_wp_error( $r ) && array( 'alpha', 'mobile-beta' ) === $r['classes'], $r );
$t( 'set: stored as the space-separated string the front end reads', 'alpha mobile-beta' === get_post_meta( $post, '_custom_body_class', true ), get_post_meta( $post, '_custom_body_class', true ) );

$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'gamma', 'alpha' ), 'mode' => 'add' ) );
$t( 'set: add appends only new classes', ! is_wp_error( $r ) && array( 'alpha', 'mobile-beta', 'gamma' ) === $r['classes'], $r );

$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'mobile-beta', 'nope' ), 'mode' => 'remove' ) );
$t( 'set: remove takes classes out', ! is_wp_error( $r ) && array( 'alpha', 'gamma' ) === $r['classes'], $r );

$r = $put->execute( array( 'post_id' => $post, 'classes' => array( '.dotted', 'two words', '<script>x', 'dup', 'dup', '' ), 'mode' => 'replace' ) );
$t( 'set: sanitizes, splits and dedupes', ! is_wp_error( $r ) && array( 'dotted', 'two', 'words', 'scriptx', 'dup' ) === $r['classes'], $r );

$r = $get->execute( array( 'post_id' => $post ) );
$t( 'get: returns what was saved', ! is_wp_error( $r ) && array( 'dotted', 'two', 'words', 'scriptx', 'dup' ) === $r['classes'], $r );

$r = $put->execute( array( 'post_id' => $post, 'classes' => array( str_repeat( 'x', 101 ) ), 'mode' => 'replace' ) );
$t( 'set: a class over 100 characters is refused', is_wp_error( $r ), $r );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array_map( function ( $i ) { return 'c' . $i; }, range( 1, 51 ) ), 'mode' => 'replace' ) );
$t( 'set: more than 50 classes are refused', is_wp_error( $r ), $r );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array_map( function ( $i ) { return 'c' . $i; }, range( 1, 50 ) ), 'mode' => 'replace' ) );
$t( 'set: exactly 50 classes are accepted', ! is_wp_error( $r ) && 50 === count( $r['classes'] ), $r );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'one-more' ), 'mode' => 'add' ) );
$t( 'set: add cannot push the list past 50', 'custom_body_class_too_many_classes' === $code( $r ) && 50 === count( $get->execute( array( 'post_id' => $post ) )['classes'] ), $r );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'c1' ), 'mode' => 'remove' ) );
$t( 'set: remove still works on a full list', ! is_wp_error( $r ) && 49 === count( $r['classes'] ), $r );
$r = $get->execute( array( 'post_id' => '1e1' ) );
// WordPress 7.2 casts "1e1" to the integer 10 before the callback runs; older versions reject it.
$t( 'get: a non-integer post_id is refused or read as a plain integer', is_wp_error( $r ) || 10 === $r['post_id'], $r );

$r = $put->execute( array( 'post_id' => $post, 'classes' => array(), 'mode' => 'replace' ) );
$t( 'set: empty list clears', ! is_wp_error( $r ) && array() === $r['classes'] && '' === get_post_meta( $post, '_custom_body_class', true ), $r );

$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'a' ), 'mode' => 'bogus' ) );
$t( 'set: invalid mode is rejected', is_wp_error( $r ), $r );
$r = $put->execute( array( 'post_id' => $post, 'classes' => 'a b', 'mode' => 'replace' ) );
// WordPress 7.2 coerces a string to a one-item list before the callback runs; older versions reject it.
$t( 'set: a plain string is rejected or split, never stored raw', is_wp_error( $r ) || array( 'a', 'b' ) === $r['classes'], $r );
$r = $put->execute( array( 'post_id' => $post ) );
$t( 'set: classes are required', is_wp_error( $r ), $r );
update_post_meta( $post, '_custom_body_class', 'keep-me also-me' );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'promo' ) ) );
$t( 'set: a call without a mode is refused and changes nothing', is_wp_error( $r ) && 'keep-me also-me' === get_post_meta( $post, '_custom_body_class', true ), $r );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'promo' ), 'mode' => 'add' ) );
$t( 'set: reports the previous classes', ! is_wp_error( $r ) && array( 'keep-me', 'also-me' ) === $r['previous_classes'] && array( 'keep-me', 'also-me', 'promo' ) === $r['classes'], $r );
$r = $put->execute( array( 'post_id' => $post, 'classes' => $r['previous_classes'], 'mode' => 'replace' ) );
$t( 'set: the previous classes can be put back', ! is_wp_error( $r ) && 'keep-me also-me' === get_post_meta( $post, '_custom_body_class', true ), $r );

$fired = 0; $cleaned = 0;
$on_update = function () use ( &$fired ) { $fired++; };
$on_clean  = function ( $id ) use ( &$cleaned, $post ) { if ( (int) $id === (int) $post ) { $cleaned++; } };
add_action( 'custom_body_class_classes_updated', $on_update );
add_action( 'clean_post_cache', $on_clean );
$put->execute( array( 'post_id' => $post, 'classes' => array( 'also-me' ), 'mode' => 'add' ) );
$t( 'set: a call that changes nothing fires no hook and clears no cache', 0 === $fired && 0 === $cleaned, array( $fired, $cleaned ) );
$put->execute( array( 'post_id' => $post, 'classes' => array( 'fresh' ), 'mode' => 'add' ) );
$t( 'set: a real change fires the hook and clears the post cache', 1 === $fired && $cleaned >= 1, array( $fired, $cleaned ) );
remove_action( 'custom_body_class_classes_updated', $on_update );
remove_action( 'clean_post_cache', $on_clean );

$blank = wp_insert_post( array( 'post_title' => 'cbc blank', 'post_status' => 'publish', 'post_type' => 'post' ) );
$put->execute( array( 'post_id' => $blank, 'classes' => array( 'nothing' ), 'mode' => 'remove' ) );
$put->execute( array( 'post_id' => $blank, 'classes' => array(), 'mode' => 'replace' ) );
$t( 'set: clearing a post that has no classes creates no empty row', ! metadata_exists( 'post', $blank, '_custom_body_class' ) );
$put->execute( array( 'post_id' => $blank, 'classes' => array( 'x' ), 'mode' => 'add' ) );
$put->execute( array( 'post_id' => $blank, 'classes' => array( 'x' ), 'mode' => 'remove' ) );
$t( 'set: removing the last class deletes the row', ! metadata_exists( 'post', $blank, '_custom_body_class' ) );
wp_delete_post( $blank, true );
$put->execute( array( 'post_id' => $post, 'classes' => array(), 'mode' => 'replace' ) );
$r = $get->execute( array( 'post_id' => 99999999 ) );
$t( 'get: missing post is refused', is_wp_error( $r ), $r );
$r = $get->execute( array() );
$t( 'get: post_id is required', is_wp_error( $r ), $r );

$r = $put->execute( array( 'post_id' => $book, 'classes' => array( 'a' ), 'mode' => 'replace' ) );
$t( 'set: post type not enabled in settings', 'custom_body_class_post_type_disabled' === $code( $r ), $r );
$r = $get->execute( array( 'post_id' => $book ) );
$t( 'get: still readable for a post type that is not enabled', ! is_wp_error( $r ), $r );

$set( array( 'allow_edit_on_post_page' => '0' ) );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'a' ), 'mode' => 'replace' ) );
$t( 'set: editor turned off in settings', 'custom_body_class_editor_disabled' === $code( $r ), $r );
$set( array() );

wp_set_current_user( $editor );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'by-editor' ), 'mode' => 'replace' ) );
$t( 'editor can set when not restricted', ! is_wp_error( $r ) && array( 'by-editor' ) === $r['classes'], $r );
$set( array( 'admins_only' => '1' ) );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'blocked' ), 'mode' => 'replace' ) );
$t( 'editor cannot set when restricted to administrators', is_wp_error( $r ) && 'by-editor' === get_post_meta( $post, '_custom_body_class', true ), $r );
$r = $get->execute( array( 'post_id' => $post ) );
$t( 'editor cannot read when restricted', is_wp_error( $r ), $r );
wp_set_current_user( $admin );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'by-admin' ), 'mode' => 'replace' ) );
$t( 'administrator can set when restricted', ! is_wp_error( $r ) && array( 'by-admin' ) === $r['classes'], $r );
$set( array() );

wp_set_current_user( $sub );
$t( 'subscriber cannot read', is_wp_error( $get->execute( array( 'post_id' => $post ) ) ) );
$t( 'subscriber cannot set', is_wp_error( $put->execute( array( 'post_id' => $post, 'classes' => array( 'x' ), 'mode' => 'replace' ) ) ) && 'by-admin' === get_post_meta( $post, '_custom_body_class', true ) );
wp_set_current_user( 0 );
$t( 'logged-out visitor cannot read', is_wp_error( $get->execute( array( 'post_id' => $post ) ) ) );
$t( 'logged-out visitor cannot set', is_wp_error( $put->execute( array( 'post_id' => $post, 'classes' => array( 'x' ), 'mode' => 'replace' ) ) ) );

// REST.
$base = '/wp-abilities/v1/abilities/custom-body-class/';
wp_set_current_user( $admin );
$req = new WP_REST_Request( 'GET', $base . 'get-post-classes/run' );
$req->set_query_params( array( 'input' => array( 'post_id' => $post ) ) );
$res = rest_do_request( $req );
$t( 'REST: get runs over GET', 200 === $res->get_status() && array( 'by-admin' ) === $res->get_data()['classes'], array( $res->get_status(), $res->get_data() ) );
$req = new WP_REST_Request( 'DELETE', $base . 'set-post-classes/run' );
$req->set_query_params( array( 'input' => array( 'post_id' => $post, 'classes' => array(), 'mode' => 'replace' ) ) );
$res = rest_do_request( $req );
$t( 'REST: set refuses DELETE', $res->get_status() >= 400 && 'by-admin' === get_post_meta( $post, '_custom_body_class', true ), $res->get_status() );
$req = new WP_REST_Request( 'POST', $base . 'set-post-classes/run' );
$req->set_header( 'Content-Type', 'application/json' );
$req->set_body( wp_json_encode( array( 'input' => array( 'post_id' => $post, 'classes' => array( 'via-rest' ), 'mode' => 'add' ) ) ) );
$res = rest_do_request( $req );
$t( 'REST: set runs over POST', 200 === $res->get_status() && array( 'by-admin', 'via-rest' ) === $res->get_data()['classes'], array( $res->get_status(), $res->get_data() ) );
$req = new WP_REST_Request( 'GET', $base . 'set-post-classes/run' );
$req->set_query_params( array( 'input' => array( 'post_id' => $post, 'classes' => array( 'x' ) ) ) );
$res = rest_do_request( $req );
$t( 'REST: set refuses GET', $res->get_status() >= 400, $res->get_status() );
wp_set_current_user( 0 );
$req = new WP_REST_Request( 'GET', $base . 'get-post-classes/run' );
$req->set_query_params( array( 'input' => array( 'post_id' => $post ) ) );
$res = rest_do_request( $req );
$t( 'REST: logged-out request is refused', in_array( $res->get_status(), array( 401, 403 ), true ), $res->get_status() );
wp_set_current_user( $admin );
$res = rest_do_request( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' ) );
$names = wp_list_pluck( (array) $res->get_data(), 'name' );
wp_set_current_user( $admin );
$set( array( 'enable_abilities' => '0' ) );
$r = $get->execute( array( 'post_id' => $post ) );
$t( 'switched off mid-request: get is refused', is_wp_error( $r ), $r );
$r = $put->execute( array( 'post_id' => $post, 'classes' => array( 'while-off' ), 'mode' => 'add' ) );
$t( 'switched off mid-request: set is refused and nothing is saved', is_wp_error( $r ) && 'by-admin via-rest' === get_post_meta( $post, '_custom_body_class', true ), array( $r, get_post_meta( $post, '_custom_body_class', true ) ) );
$set( array() );
$t( 'REST: both abilities are listed', in_array( 'custom-body-class/get-post-classes', $names, true ) && in_array( 'custom-body-class/set-post-classes', $names, true ), $names );

echo "POST_ID=$post\n";
update_post_meta( $post, '_custom_body_class', 'front-check mobile-phone-only' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $editor ); wp_delete_user( $sub ); wp_delete_post( $book, true );
update_option( 'custom_body_class_settings', $orig );
echo "RESULT $pass passed, $fail failed\n";
