/**
 * The parts of the session's view the browser draws from data (docs/implementation/browser-app/screens/
 * sessions-view-data.md): each kind PHP names in the pane answer's `parts` is drawn by one small module here,
 * into the placeholder PHP left in the markup (kit/pane-host.js fill()); the frame (kit/view-frame.js) draws the
 * view's wrappers and takes the other parts' placeholders into its slots. The kinds are the ones
 * src/app/resources/sessions-parts.php shapes.
 */
import { notesCard } from './notes.js';
import { activityCard } from './activity.js';
import { galleryCard } from './gallery.js';
import { bookingRow } from './row.js';
import { bookingLede } from './lede.js';
import { documentsGroup } from './documents.js';
import { balanceGroup } from './balance.js';
import { balanceChoice } from './balance-choice.js';
import { statusPicker } from './status-picker.js';
import { menuRows, actionSheet } from './menu.js';
import { reassignPart } from './reassign.js';
import { printOrdersSection } from './print-orders.js';
import { overlapCard, wantedSlotCard } from './overlap.js';
import { noticeBanner, signBanner } from './banners.js';
import { framePart } from '../../../kit/view-frame.js';
import { valueCard } from './value.js';

/** Kind -> ( data, word ) => element. */
export const SESSION_PARTS = {
	'session-frame': framePart,
	'session-notice': noticeBanner,
	'session-banner': signBanner,
	'session-notes': notesCard,
	'session-activity': activityCard,
	gallery: galleryCard,
	'booking-lede': bookingLede,
	documents: documentsGroup,
	balance: balanceGroup,
	'balance-choice': balanceChoice,
	'status-picker': statusPicker,
	'session-menu-before': menuRows,
	'session-menu-after': menuRows,
	'session-sheet': actionSheet,
	'session-reassign': reassignPart,
	'print-orders': printOrdersSection,
	questionnaire: bookingRow,
	'golden-hour': bookingRow,
	'session-details': bookingRow,
	overlap: overlapCard,
	'wanted-slot': wantedSlotCard,
	'session-value': valueCard,
};
