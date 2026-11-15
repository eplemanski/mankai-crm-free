/**
 * What the table's controls and the New buttons do, the jobs assets/js/quick-emails.js and cp-portal-dialog.js
 * do on the PHP page: New template and Edit open the dialog, Delete asks first (in the CRM's own dialog) and
 * then deletes. One click listener on the screen; each control is known by the map the view filled, not by a
 * marker in the markup.
 */
import { confirm } from '../../kit/feedback.js';
import { isBusy } from '../../kit/busy.js';

/**
 * Binds the controls.
 *
 * @param {Object}  ctx      The screen's context.
 * @param {WeakMap} controls Control => { action, row }.
 * @param {Object}  run      { add(), edit( row ), write( op, args, control ) }.
 */
export function bindActions( ctx, controls, run ) {
	const t = ctx.t;
	const actions = {
		add: () => run.add(),
		edit: ( row ) => run.edit( row ),
		delete: async ( row, button ) => {
			if ( isBusy( button ) ) {
				return;
			}
			const yes = await confirm( {
				title: t( 'delete_title' ),
				message: t( 'delete_message' ),
				confirmLabel: t( 'delete' ),
				cancelLabel: t( 'cancel' ),
				danger: true,
			} );
			if ( yes ) {
				run.write(
					'delete',
					{ id: row.id, version: row.version },
					button
				);
			}
		},
	};
	ctx.on( ctx.root, 'click', ( event ) => {
		let el = event.target instanceof Element ? event.target : null;
		while ( el && el !== ctx.root && ! controls.has( el ) ) {
			el = el.parentElement;
		}
		const found = el && controls.get( el );
		if ( found && actions[ found.action ] ) {
			event.preventDefault();
			actions[ found.action ]( found.row, el );
		}
	} );
}
