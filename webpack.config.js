/**
 * Builds the settings screen twice, once per supported WordPress generation.
 *
 * - `index`        uses the framework's default build, which renders `dataform`
 *                  sockets with core's DataForms. Needs WordPress 7.0+.
 * - `index-legacy` uses the framework's legacy build, which renders them with
 *                  the standard socket controls and does not carry DataViews, so
 *                  it runs on WordPress 6.x.
 *
 * `asset_name()` in `wp-sockets-settings.php` enqueues whichever the current
 * WordPress can run. Shipping only the default build would render a blank page on
 * 6.x: its asset file declares `wp-theme`, and WordPress silently skips a script
 * whose dependency is not registered.
 *
 * Each variant is its own compilation rather than a second entry in one config,
 * because two entries share a single extracted stylesheet — the legacy build
 * would inherit the DataViews CSS it has no use for.
 */

const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

/**
 * Build one variant.
 *
 * @param {string} name Entry name, matching a file in `src/`.
 * @return {Object} A webpack configuration.
 */
const variant = ( name ) => ( {
	...defaultConfig,
	name,
	entry: { [ name ]: path.resolve( __dirname, `src/${ name }.js` ) },
	output: {
		...defaultConfig.output,
		// Both variants share an output directory, so leaving wp-scripts'
		// `clean` on would have whichever finishes last delete the other's
		// files. The npm script empties the directory once instead.
		clean: false,
	},
} );

module.exports = [ variant( 'index' ), variant( 'index-legacy' ) ];
