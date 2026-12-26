/**
 * Settings screen entry point. Renders with core's DataForms; needs WordPress 7.0+.
 */

import { createSocketsWpRoot, useSocketValue } from '@andreilupu/wp-sockets-js';
import '@andreilupu/wp-sockets-js/style.css';

import { registerPostTypesSocket } from './post-types-socket';
import './settings.scss';

registerPostTypesSocket( useSocketValue );

window.WPSockets = { ...window.WPSockets, createSocketsWpRoot };
