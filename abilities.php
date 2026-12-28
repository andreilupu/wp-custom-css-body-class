<?php
/**
 * Abilities: read and change the body classes of a single post.
 *
 * The Abilities API lets other code — the REST API, MCP servers, AI agents —
 * discover and run a plugin's features through one described interface. These
 * two abilities expose what the "classes" meta box does, with the same rules:
 *
 *  - `custom-body-class/get-post-classes` reads the classes saved on a post.
 *  - `custom-body-class/set-post-classes` adds to, removes from, or replaces them.
 *
 * Both work on the `_custom_body_class` post meta, a space-separated string,
 * which is what the front end reads. Nothing new is stored.
 *
 * The abilities are opt-in. Nothing is registered until the site owner switches
 * on "Let AI assistants and other tools manage body classes" on the settings
 * screen (`enable_abilities` in the plugin's option), so a site that never
 * asked for this exposes nothing to Abilities API clients.
 *
 * Only `permission_callback` is used for access control. `required_capabilities`
 * exists from WordPress 7.2 and the `public` meta flag from 7.1; the plugin
 * supports 7.0, where `show_in_rest` is what exposes an ability over REST.
 *
 * @package CustomBodyClass
 */

namespace CustomBodyClass\Abilities;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

const CATEGORY = 'custom-body-class';
const META_KEY = '_custom_body_class';

/*
 * Upper bounds on what one call may save. The classes are printed on the body
 * tag of the post and loaded into the editor's autocomplete list for every
 * user, so an unbounded list would let anyone who can edit a post bloat both.
 */
const MAX_CLASSES      = 50;
const MAX_CLASS_LENGTH = 100;

add_action( 'wp_abilities_api_categories_init', __NAMESPACE__ . '\\register_category' );
add_action( 'wp_abilities_api_init', __NAMESPACE__ . '\\register_abilities' );

/**
 * Register the category the abilities are listed under.
 *
 * Core's `content` category only exists from WordPress 7.2, so the plugin
 * brings its own.
 */
function register_category() {
	if ( ! is_enabled() ) {
		return;
	}

	wp_register_ability_category(
		CATEGORY,
		array(
			'label'       => __( 'Custom Body Class', 'wp-custom-body-class' ),
			'description' => __( 'Abilities that read or change the CSS classes added to the body tag of a post or page.', 'wp-custom-body-class' ),
		)
	);
}

/**
 * Register the abilities.
 */
function register_abilities() {
	if ( ! is_enabled() ) {
		return;
	}

	$post_id_schema = array(
		'type'        => 'integer',
		'minimum'     => 1,
		'description' => __( 'ID of the post, page or other entry.', 'wp-custom-body-class' ),
	);

	$output_schema = array(
		'type'                 => 'object',
		'properties'           => array(
			'post_id' => array(
				'type'        => 'integer',
				'description' => __( 'ID of the post.', 'wp-custom-body-class' ),
			),
			'classes' => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => __( 'The classes saved on the post, in order. A class containing "mobile-" is only applied for mobile visitors, with "mobile-" removed from it.', 'wp-custom-body-class' ),
			),
		),
		'required'             => array( 'post_id', 'classes' ),
		'additionalProperties' => false,
	);

	// What a change returns: the new list, and the one it replaced so it can be put back.
	$set_output_schema = $output_schema;

	$set_output_schema['properties']['previous_classes'] = array(
		'type'        => 'array',
		'items'       => array( 'type' => 'string' ),
		'description' => __( 'The classes the post had before this call. Pass them back with mode "replace" to undo the change.', 'wp-custom-body-class' ),
	);
	$set_output_schema['required'][]                     = 'previous_classes';

	wp_register_ability(
		'custom-body-class/get-post-classes',
		array(
			'label'               => __( 'Get Post Body Classes', 'wp-custom-body-class' ),
			'description'         => __( 'Returns the custom CSS classes saved on one post, page or other entry. These are added to the body tag when that entry is viewed. Does not include the site-wide Global Class or the classes WordPress and the theme add.', 'wp-custom-body-class' ),
			'category'            => CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id' => $post_id_schema,
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => $output_schema,
			'execute_callback'    => __NAMESPACE__ . '\\execute_get',
			'permission_callback' => __NAMESPACE__ . '\\can_read',
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
			),
		)
	);

	wp_register_ability(
		'custom-body-class/set-post-classes',
		array(
			'label'               => __( 'Set Post Body Classes', 'wp-custom-body-class' ),
			'description'         => __( 'Changes the custom CSS classes saved on one post, page or other entry. These classes are printed on the body tag of that entry, so a wrong one can change how the whole page looks. Use mode "add" to append classes that are not there yet and "remove" to take the given classes out; both leave the other classes alone. Mode "replace" discards the whole existing list and saves only the given classes, and with an empty list it clears them. A class containing "mobile-" is only applied for mobile visitors, with "mobile-" removed from it. Returns the list as saved and the previous list.', 'wp-custom-body-class' ),
			'category'            => CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id' => $post_id_schema,
					'classes' => array(
						'type'        => 'array',
						'maxItems'    => MAX_CLASSES,
						'items'       => array(
							'type'      => 'string',
							'maxLength' => MAX_CLASS_LENGTH,
						),
						'description' => sprintf(
							/* translators: 1: maximum number of classes, 2: maximum number of characters per class. */
							__( 'CSS class names, one per item, without the leading dot. Characters that are not valid in a class name are removed. At most %1$d classes of up to %2$d characters each.', 'wp-custom-body-class' ),
							MAX_CLASSES,
							MAX_CLASS_LENGTH
						),
					),
					'mode'    => array(
						'type'        => 'string',
						'enum'        => array( 'add', 'remove', 'replace' ),
						'description' => __( 'How the given classes are combined with the ones already saved. Required, with no default, so that a call meant to add one class cannot wipe the others by leaving it out.', 'wp-custom-body-class' ),
					),
				),
				'required'             => array( 'post_id', 'classes', 'mode' ),
				'additionalProperties' => false,
			),
			'output_schema'       => $set_output_schema,
			'execute_callback'    => __NAMESPACE__ . '\\execute_set',
			'permission_callback' => __NAMESPACE__ . '\\can_write',
			'meta'                => array(
				// Marked destructive because "replace" and "remove" discard
				// classes, and clients use this hint to decide whether to ask
				// the person before running it.
				//
				// `idempotent` is left false on purpose. Repeating a call does
				// give the same result, but the REST run endpoint maps
				// destructive + idempotent to DELETE, which is the wrong verb
				// for an update and takes its input from the query string.
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => false,
				),
				'public'       => true,
				'show_in_rest' => true,
			),
		)
	);
}

/**
 * The post ID from an ability's input, or 0.
 *
 * @param mixed $input Ability input.
 * @return int
 */
function input_post_id( $input ) {
	if ( ! is_array( $input ) || ! isset( $input['post_id'] ) ) {
		return 0;
	}

	$post_id = $input['post_id'];

	// Whole numbers only: `is_numeric()` would also let "1e1" or "5.9" through.
	if ( is_int( $post_id ) ) {
		return max( 0, $post_id );
	}

	if ( is_string( $post_id ) && ctype_digit( $post_id ) ) {
		return (int) $post_id;
	}

	return 0;
}

/**
 * Whether the current user may read a post's classes.
 *
 * Mirrors who sees the meta box: the person must be able to edit the post,
 * and when "Restrict to administrators only" is on they must be an
 * administrator.
 *
 * @param mixed $input Ability input.
 * @return bool
 */
function can_read( $input = array() ) {
	// Registration already depends on the setting. This covers the setting
	// being switched off after the abilities were registered in a request.
	if ( ! is_enabled() ) {
		return false;
	}

	$post_id = input_post_id( $input );

	if ( ! $post_id || null === get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return false;
	}

	$settings = plugin_settings();

	if ( isset( $settings['admins_only'] ) && '1' === (string) $settings['admins_only'] ) {
		return current_user_can( 'manage_options' );
	}

	return true;
}

/**
 * Whether the current user may change a post's classes.
 *
 * The same people who may read them. Whether the editor is enabled at all,
 * and for this post type, is checked in the execute callback so it can say
 * why it refused.
 *
 * @param mixed $input Ability input.
 * @return bool
 */
function can_write( $input = array() ) {
	return can_read( $input );
}

/**
 * Read a post's classes.
 *
 * @param mixed $input Ability input.
 * @return array|\WP_Error
 */
function execute_get( $input = array() ) {
	$post_id = input_post_id( $input );

	if ( ! $post_id || null === get_post( $post_id ) ) {
		return new \WP_Error( 'custom_body_class_post_not_found', __( 'That post does not exist.', 'wp-custom-body-class' ), array( 'status' => 404 ) );
	}

	return array(
		'post_id' => $post_id,
		'classes' => get_classes( $post_id ),
	);
}

/**
 * Change a post's classes.
 *
 * @param mixed $input Ability input.
 * @return array|\WP_Error
 */
function execute_set( $input = array() ) {
	$post_id = input_post_id( $input );
	$post    = $post_id ? get_post( $post_id ) : null;

	if ( null === $post ) {
		return new \WP_Error( 'custom_body_class_post_not_found', __( 'That post does not exist.', 'wp-custom-body-class' ), array( 'status' => 404 ) );
	}

	$settings = plugin_settings();

	if ( ! isset( $settings['allow_edit_on_post_page'] ) || '1' !== (string) $settings['allow_edit_on_post_page'] ) {
		return new \WP_Error( 'custom_body_class_editor_disabled', __( 'The Custom Body Class editor is turned off in the plugin settings.', 'wp-custom-body-class' ), array( 'status' => 403 ) );
	}

	$post_types = isset( $settings['display_on_post_types'] ) && is_array( $settings['display_on_post_types'] ) ? $settings['display_on_post_types'] : array();

	if ( empty( $post_types[ $post->post_type ] ) ) {
		return new \WP_Error(
			'custom_body_class_post_type_disabled',
			sprintf(
				/* translators: %s: post type slug. */
				__( 'Custom body classes are not enabled for the "%s" post type in the plugin settings.', 'wp-custom-body-class' ),
				$post->post_type
			),
			array( 'status' => 403 )
		);
	}

	if ( ! isset( $input['classes'] ) || ! is_array( $input['classes'] ) ) {
		return new \WP_Error( 'custom_body_class_invalid_classes', __( 'Classes must be a list of class names.', 'wp-custom-body-class' ), array( 'status' => 400 ) );
	}

	$given = sanitize_classes( $input['classes'] );

	foreach ( $given as $class ) {
		if ( strlen( $class ) > MAX_CLASS_LENGTH ) {
			return new \WP_Error(
				'custom_body_class_class_too_long',
				sprintf(
					/* translators: %d: maximum number of characters. */
					__( 'A class name can be at most %d characters long.', 'wp-custom-body-class' ),
					MAX_CLASS_LENGTH
				),
				array( 'status' => 400 )
			);
		}
	}

	$current = get_classes( $post_id );
	$mode    = isset( $input['mode'] ) ? (string) $input['mode'] : '';

	switch ( $mode ) {
		case 'add':
			$classes = array_values( array_unique( array_merge( $current, $given ) ) );
			break;
		case 'remove':
			$classes = array_values( array_diff( $current, $given ) );
			break;
		case 'replace':
			$classes = $given;
			break;
		default:
			return new \WP_Error( 'custom_body_class_invalid_mode', __( 'Mode is required and must be "add", "remove" or "replace".', 'wp-custom-body-class' ), array( 'status' => 400 ) );
	}

	// Removing is always allowed, so an over-long list saved earlier can be trimmed.
	if ( 'remove' !== $mode && count( $classes ) > MAX_CLASSES ) {
		return new \WP_Error(
			'custom_body_class_too_many_classes',
			sprintf(
				/* translators: %d: maximum number of classes. */
				__( 'A post can have at most %d custom body classes.', 'wp-custom-body-class' ),
				MAX_CLASSES
			),
			array( 'status' => 400 )
		);
	}

	// Nothing to do: leave the database, caches and hooks alone.
	if ( $classes !== $current ) {
		if ( empty( $classes ) ) {
			// Deleting, not saving '', keeps empty rows out of the autocomplete list.
			delete_post_meta( $post_id, META_KEY );
		} else {
			update_post_meta( $post_id, META_KEY, implode( ' ', $classes ) );
		}

		/*
		 * The meta box saves as part of a full post save, which is what page
		 * caches listen to. This write is meta only, so say the post changed.
		 */
		clean_post_cache( $post_id );

		/**
		 * Fires after an ability changed a post's custom body classes.
		 *
		 * @param int      $post_id  Post ID.
		 * @param string[] $classes  The classes now saved.
		 * @param string[] $previous The classes saved before.
		 */
		do_action( 'custom_body_class_classes_updated', $post_id, $classes, $current );
	}

	return array(
		'post_id'          => $post_id,
		'classes'          => get_classes( $post_id ),
		'previous_classes' => $current,
	);
}

/**
 * The classes saved on a post, as a list.
 *
 * @param int $post_id Post ID.
 * @return string[]
 */
function get_classes( $post_id ) {
	$value = get_post_meta( $post_id, META_KEY, true );

	if ( ! is_string( $value ) || '' === trim( $value ) ) {
		return array();
	}

	return array_values( array_filter( preg_split( '/\s+/', trim( $value ) ), 'strlen' ) );
}

/**
 * Clean a list of class names the way the meta box does, and drop duplicates.
 *
 * An item holding several names separated by spaces is split, since that is
 * how the meta box field is typed.
 *
 * @param array $classes Raw class names.
 * @return string[]
 */
function sanitize_classes( array $classes ) {
	$clean = array();

	foreach ( $classes as $item ) {
		if ( ! is_scalar( $item ) ) {
			continue;
		}

		foreach ( preg_split( '/\s+/', (string) $item ) as $class ) {
			$class = sanitize_html_class( ltrim( $class, '.' ) );

			if ( '' !== $class ) {
				$clean[] = $class;
			}
		}
	}

	return array_values( array_unique( $clean ) );
}

/**
 * Whether the site owner has switched the abilities on.
 *
 * Off unless the stored setting is exactly "1", so a site upgrading from a
 * version without the setting stays off.
 *
 * @return bool
 */
function is_enabled() {
	$settings = plugin_settings();

	return isset( $settings['enable_abilities'] ) && '1' === (string) $settings['enable_abilities'];
}

/**
 * The plugin's settings option.
 *
 * @return array
 */
function plugin_settings() {
	$settings = get_option( 'custom_body_class_settings' );

	return is_array( $settings ) ? $settings : array();
}
