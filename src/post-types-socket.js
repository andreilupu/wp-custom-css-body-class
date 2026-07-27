/**
 * `post_types_checkbox` socket.
 *
 * The one field in this plugin's settings with no counterpart in the framework or
 * in DataForms: a checkbox per registered post type, stored as a map of the
 * selected slugs — `{ post: 'on', page: 'on' }`.
 *
 * Registered through the framework's own extension point, the
 * `{appId}Sockets.socketType{Type}` filter, so no framework change is needed. The
 * `dataform` socket wraps an unrecognised type as a DataForms custom control, so
 * the same component works inside a DataForm or on its own.
 *
 * The value shape is the plugin's existing one deliberately: the front end
 * iterates this map in `add_post_type_custom_body_class_in_front()`, and the
 * literal `'on'` is what it checks for.
 */

import { CheckboxControl } from '@wordpress/components';
import { createElement } from '@wordpress/element';
import { addAction, addFilter } from '@wordpress/hooks';

/**
 * Build the component against a given `useSocketValue`.
 *
 * The hook is injected rather than imported so this module stays neutral about
 * which framework build is in use. Importing it from the package root here would
 * pull DataViews into the legacy bundle as well, since both entry points share
 * this file.
 *
 * @param {Function} useSocketValue The framework hook from the loaded build.
 * @return {Function} The socket component.
 */
const createPostTypesSocket = ( useSocketValue ) => ( { options } ) => {
	const { id, label, description, choices } = options;
	const [ value, setValue ] = useSocketValue( id );

	const selected = value && typeof value === 'object' ? value : {};
	const list = Array.isArray( choices ) ? choices : [];

	const toggle = ( postType, isSelected ) => {
		const next = { ...selected };

		if ( isSelected ) {
			next[ postType ] = 'on';
		} else {
			// Absent rather than falsy: the front end treats any present key as
			// enabled.
			delete next[ postType ];
		}

		setValue( next );
	};

	return (
		<div className="wp-sockets-socket-wrapper custom-body-class-post-types">
			{ label && <h3 className="field_title">{ label }</h3> }
			{ description && <p className="field_description">{ description }</p> }
			<ul>
				{ list.map( ( postType ) => (
					<li key={ postType }>
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ postType }
							checked={ !! selected[ postType ] }
							onChange={ ( next ) => toggle( postType, next ) }
						/>
					</li>
				) ) }
			</ul>
		</div>
	);
};

/**
 * Register the socket type for this app.
 *
 * The framework fires `sockets.loadTypes` with the app id. The filter name
 * capitalises only the first character of the type, so `post_types_checkbox`
 * becomes `Post_types_checkbox`.
 */
export const registerPostTypesSocket = ( useSocketValue ) => {
	const PostTypesSocket = createPostTypesSocket( useSocketValue );

	addAction( 'sockets.loadTypes', 'customBodyClass', ( appId ) => {
		addFilter(
			`${ appId }Sockets.socketTypePost_types_checkbox`,
			'customBodyClass',
			( _current, socket ) =>
				createElement( PostTypesSocket, { options: socket } )
		);
	} );
};

export { createPostTypesSocket };
