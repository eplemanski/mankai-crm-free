/**
 * A screen's controls, known by a map the screen keeps rather than by a marker in the markup (the PHP pages' buttons
 * carry none the app needs): each control drawn is noted with what it does and the record it belongs to, and one
 * click listener on the screen runs the job. A control inside another noted one runs its own job. The map and the
 * listener are list-screen.js's controlMarker() and bindControls(), the one implementation every screen uses.
 */
import { controlMarker, bindControls } from './list-screen.js';

/**
 * The map and its listener.
 *
 * @return {Object} { mark( row ) => ( action, control ) => control, bind( ctx, jobs ) }.
 */
export function controlMap() {
	const controls = new WeakMap();
	return {
		/**
		 * Notes what the controls of a record do.
		 *
		 * @param {Object|null} row The record, or null for a control of the page.
		 * @return {Function} ( action, control ) => control.
		 */
		mark: controlMarker( controls ),
		/**
		 * Runs a control's job when it is clicked: jobs[ action ]( row, control ).
		 *
		 * @param {Object} ctx  The screen's context.
		 * @param {Object} jobs action => ( row, control ) => void.
		 */
		bind( ctx, jobs ) {
			bindControls( ctx, controls, jobs );
		},
	};
}
