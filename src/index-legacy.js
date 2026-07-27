/**
 * Settings screen entry point for WordPress 6.x (no DataViews).
 *
 * The `dataform` socket renders its children with the standard socket controls
 * here. See the framework's Readme on choosing a build.
 */

import { createSocketsWpRoot, useSocketValue } from '@andreilupu/wp-sockets-js/legacy';
import '@andreilupu/wp-sockets-js/legacy/style.css';

import { registerPostTypesSocket } from './post-types-socket';
import './settings.scss';

registerPostTypesSocket( useSocketValue );

window.WPSockets = { ...window.WPSockets, createSocketsWpRoot };
