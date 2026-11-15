/**
 * What the archive controls do, the jobs cp-portal-dialog.js does on the PHP page: Restore restores the
 * type, Delete permanently asks first (in the CRM's own dialog) and then deletes. One click listener on the
 * screen; each control is known by the map rows.js filled, not by a marker in the markup.
 */
import { confirm } from '../../kit/feedback.js';
import { isBusy } from '../../kit/busy.js';
import { bindControls } from '../../kit/list-screen.js';

/**
 * Binds the controls.
 *
 * @param {Object}   ctx      The screen's context.
 * @param {WeakMap}  controls Control => { action, row }.
 * @param {Function} write    ( op, args, control ) => starts a write.
 */
export function bindActions( ctx, controls, write ) {
	const t = ctx.t;
	const run = {
		restore: ( row, button ) =>
			write( 'restore', { key: row.key, version: row.version }, button ),
		delete: async ( row, button ) => {
			if ( isBusy( button ) ) {
				return;
			}
			const yes = await confirm( {
				title: t( 'delete_title' ),
				message: row.confirm,
				confirmLabel: t( 'delete' ),
				danger: true,
			} );
			if ( yes ) {
				write(
					'delete',
					{ key: row.key, version: row.version },
					button
				);
			}
		},
	};
	bindControls( ctx, controls, run );
}
