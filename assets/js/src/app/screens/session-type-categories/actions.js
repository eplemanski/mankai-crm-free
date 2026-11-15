/**
 * What the categories controls do, the jobs session-types-list.js and cp-portal-dialog.js do on the PHP
 * page: + New category and Edit open the popup, Copy link copies the booking link, a move control
 * moves the row, Delete asks first (in the CRM's own dialog) and then deletes. One click listener on
 * the screen; each control is known by the map rows.js filled, not by a marker in the markup.
 */
import { confirm } from '../../kit/feedback.js';
import { isBusy } from '../../kit/busy.js';
import { bindControls } from '../../kit/list-screen.js';
import { copyLink } from '../../kit/copy-link.js';

/**
 * Binds the controls.
 *
 * @param {Object}  ctx      The screen's context.
 * @param {WeakMap} controls Control => { action, row }.
 * @param {Object}  jobs     { edit( row|null ), write( op, args, control ) }.
 */
export function bindActions( ctx, controls, jobs ) {
	const t = ctx.t;
	const run = {
		add: () => jobs.edit( null ),
		edit: ( row ) => jobs.edit( row ),
		copy: ( row, button ) => copyLink( ctx, row.link, button ),
		'move-up': ( row, button ) =>
			jobs.write(
				'move',
				{ key: row.key, dir: 'up', version: row.version },
				button
			),
		'move-down': ( row, button ) =>
			jobs.write(
				'move',
				{ key: row.key, dir: 'down', version: row.version },
				button
			),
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
				jobs.write(
					'delete',
					{ key: row.key, version: row.version },
					button
				);
			}
		},
	};
	bindControls( ctx, controls, run );
}
