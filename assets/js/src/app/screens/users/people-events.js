/**
 * What opens and closes the Clients panes (cp-clients-hub.js's listeners): a row, the scrims, ×,
 * Cancel, Save and Create client, every add-client trigger on the page, and Escape. All through
 * ctx.on(), so they go when the screen stops.
 */

/**
 * The row a click is in.
 *
 * @param {Event} event The click.
 * @return {Element|null} The row.
 */
function rowOf( event ) {
	return event.target instanceof Element
		? event.target.closest( '#cp-clients-hub-table tr[data-kind][data-id]' )
		: null;
}

/**
 * Binds the panes' controls.
 *
 * @param {Object} ctx    The screen's context.
 * @param {Object} panes  The panes (panes.js).
 * @param {Object} people The controller (people.js).
 */
export function bindPeople( ctx, panes, people ) {
	const { view, add, edit } = panes;
	const doc = ctx.root.ownerDocument;
	// Rows open their person (rows are redrawn in place, so the listener is on the mount).
	ctx.on( ctx.root, 'click', ( event ) => {
		const tr = rowOf( event );
		if ( tr ) {
			people.openPerson(
				tr.getAttribute( 'data-kind' ),
				parseInt( tr.getAttribute( 'data-id' ), 10 ) || 0
			);
		}
	} );
	ctx.on( view.close, 'click', ( event ) => {
		event.stopPropagation();
		people.closeView();
	} );
	ctx.on( view.scrim, 'click', () => people.closeView() );
	ctx.on( add.scrim, 'click', () => people.closeAdd() );
	ctx.on( edit.scrim, 'click', () => people.closeEdit() );
	ctx.on( add.cancel, 'click', () => people.closeAdd() );
	ctx.on( edit.cancel, 'click', () => people.closeEdit() );
	ctx.on( edit.save, 'click', () => people.save() );
	ctx.on( add.save, 'click', () => people.create() );
	// The shell's shared Add client pop-up is on this page too, hidden: an add-client trigger here
	// still ends in New client. Taken before the pop-up's own listener (capture): a link goes to its
	// address (?cp_open_add_client=1 opens New client on load), anything else opens it in place.
	ctx.on(
		doc,
		'click',
		( event ) => {
			const trigger =
				event.target instanceof Element
					? event.target.closest( '[data-cp-open-add-client]' )
					: null;
			if ( ! trigger ) {
				return;
			}
			event.stopPropagation();
			if ( ! trigger.hasAttribute( 'href' ) ) {
				event.preventDefault();
				people.openAdd();
			}
		},
		true
	);
	ctx.on( doc, 'keydown', ( event ) => {
		if ( 'Escape' === event.key ) {
			people.escape();
		}
	} );
}
