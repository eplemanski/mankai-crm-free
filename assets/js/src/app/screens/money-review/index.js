/**
 * Money review (route `money-review`): what came in, what went out, what sells, who pays and how, what is still
 * owed, discounts and gift cards, inquiry to booking, and the reports to keep, as a walk-through with a range
 * switch. Drawn from the resource `money-review` (src/app/resources/money-review.php) by the kit's walk-through
 * screen; the PHP page it replaces is src/features/money-review/review-page.php. Every figure is PHP's.
 */
import { deckScreen } from '../../kit/deck/screen.js';

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	return deckScreen( ctx, 'money-review', 'die' );
}
