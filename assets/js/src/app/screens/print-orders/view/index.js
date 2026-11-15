/**
 * The parts of the print order's view the browser draws from data (docs/implementation/browser-app/screens/
 * print-orders-view-data.md): each kind PHP names in the pane answer's `parts` is drawn by one small module here, into
 * the placeholder PHP left in the markup (kit/pane-host.js fill()). The kinds are the ones
 * src/app/resources/print-orders-parts.php shapes.
 */
import { notesCard } from './notes.js';
import { activityCard } from './activity.js';
import { deliveryBox } from './delivery.js';
import { cancelledNote } from './cancelled.js';
import { itemsCard } from './items.js';
import { heroClient } from './client.js';
import { stagePicker } from './stage.js';
import { nextCard } from './next.js';
import { problemCard } from './problem.js';
import { paymentCard } from './payment.js';
import { framePart } from '../../../kit/view-frame.js';
import { panelForm } from './panel-form.js';
import { panelNotes } from './panel-notes.js';
import { actionsMenu } from '../../../kit/actions-menu.js';

/** Kind -> ( data, word ) => element. */
export const ORDER_VIEW_PARTS = {
	'porder-frame': framePart,
	'porder-notes': notesCard,
	'porder-activity': activityCard,
	delivery: deliveryBox,
	cancelled: cancelledNote,
	items: itemsCard,
	client: heroClient,
	stage: stagePicker,
	next: nextCard,
	problem: problemCard,
	payment: paymentCard,
	'porder-menu': actionsMenu,
	'porder-panel-form': panelForm,
	'porder-panel-notes': panelNotes,
};
