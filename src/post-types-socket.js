/**
 * `post_types_checkbox` socket.
 *
 * The one field in this plugin's settings with no counterpart in the framework or
 * in DataForms: a switch per post type, stored as a map of the selected slugs,
 * `{ post: 'on', page: 'on' }`.
 *
 * Registered through the framework's own extension point, the
 * `{appId}Sockets.socketType{Type}` filter, so no framework change is needed. The
 * `dataform` socket wraps an unrecognised type as a DataForms custom control, so
 * the same component works inside a DataForm or on its own.
 *
 * The value shape is the plugin's existing one deliberately: the editor meta box
 * iterates this map in `add_custom_body_class_meta_box()`, and any key present
 * counts as enabled.
 */

import { ToggleControl } from '@wordpress/components';
import { createElement } from '@wordpress/element';
import { addAction, addFilter } from '@wordpress/hooks';

/**
 * Normalise a choice to `{ value, label }`.
 *
 * PHP sends objects; a bare slug is accepted too.
 *
 * @param {string|Object} choice A slug, or `{ value, label }`.
 * @return {{value: string, label: string}} The choice.
 */
const toChoice = ( choice ) =>
	typeof choice === 'object' && choice !== null
		? { value: choice.value, label: choice.label || choice.value }
		: { value: choice, label: choice };

/**
 * Build the component against a given `useSocketValue`.
 *
 * The hook is injected rather than imported so this module does not depend on
 * which framework entry point the build uses.
 *
 * @param {Function} useSocketValue The framework hook from the loaded build.
 * @return {Function} The socket component.
 */
const createPostTypesSocket = ( useSocketValue ) => ( { options } ) => {
	const { id, label, description, choices } = options;
	const [ value, setValue ] = useSocketValue( id );

	const selected = value && typeof value === 'object' ? value : {};
	const list = Array.isArray( choices ) ? choices.map( toChoice ) : [];

	const toggle = ( postType, isSelected ) => {
		const next = { ...selected };

		if ( isSelected ) {
			next[ postType ] = 'on';
		} else {
			// Absent rather than falsy: any present key counts as enabled.
			delete next[ postType ];
		}

		setValue( next );
	};

	return (
		<div className="wp-sockets-socket-wrapper custom-body-class-post-types">
			{ label && (
				<h3 className="custom-body-class-post-types__title">
					{ label }
				</h3>
			) }
			{ description && (
				<p className="custom-body-class-post-types__description">
					{ description }
				</p>
			) }
			<ul className="custom-body-class-post-types__list">
				{ list.map( ( choice ) => (
					<li
						key={ choice.value }
						className="custom-body-class-post-types__item"
					>
						<ToggleControl
							__nextHasNoMarginBottom
							label={
								<>
									<span className="custom-body-class-post-types__name">
										{ choice.label }
									</span>
									<code className="custom-body-class-post-types__slug">
										{ choice.value }
									</code>
								</>
							}
							checked={ !! selected[ choice.value ] }
							onChange={ ( next ) =>
								toggle( choice.value, next )
							}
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
