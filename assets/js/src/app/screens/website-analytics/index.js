/**
 * Website analytics (route `website-analytics`): how many visited, where they came from, what they looked at, and
 * how many went from the booking page to a booking, as a walk-through with a range switch (or the slide that
 * offers Koko Analytics when it is not running). Drawn from the resource `website-analytics`
 * (src/app/resources/website-analytics.php) by the kit's walk-through screen; the PHP page it replaces is
 * src/features/website-analytics/analytics-page.php. Every figure is PHP's.
 */
import { deckScreen } from '../../kit/deck/screen.js';

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	return deckScreen( ctx, 'website-analytics' );
}
