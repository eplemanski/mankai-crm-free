/**
 * What the Expenses screen's controls do, each the PHP page's handler's outcome without its reload: Save adds
 * or updates the expense through `expenses.save` (the save handler's own function) and goes where the
 * handler's redirect goes (the list with "Expense saved.", or with its error notice for a refused account);
 * Delete trashes it through `expenses.delete` and offers Undo as the page does after its redirect (or says
 * "Expense moved to trash." when the site keeps no trash); Edit opens the expense in the editor in place.
 * A write's control is busy until its answer and its request id is kept until a definitive one.
 */
import { offerUndo } from '../../shell/legacy.js';
import { busy } from '../../kit/busy.js';
import { toast } from '../../kit/feedback.js';
import { readOp, writeOp } from './state.js';

/**
 * Makes the actions.
 *
 * @param {Object}   ctx The screen's context.
 * @param {Object}   ids The screen's ActionIds.
 * @param {Function} get () => { parts: { editor, detail }, after } (the screen's dialogs and addresses).
 * @return {Object} { save( values, button ), remove( detail, button ), edit( id ) }.
 */
export function createActions( ctx, ids, get ) {
	const refused = ( answer ) =>
		toast( {
			variant: 'error',
			title:
				answer && answer.error
					? answer.error.message
					: ctx.t( 'save_failed' ),
		} );

	const write = async ( op, args, control ) => {
		const action = JSON.stringify( [ op, args ] );
		const answer = await busy( control, () =>
			ctx.ask( writeOp( op, args, ids.of( action ) ) ).catch( () => null )
		);
		if ( answer ) {
			ids.settle( action, answer );
		}
		return answer;
	};

	return {
		async save( values, button ) {
			const { parts, after } = get();
			const answer = await write( 'save', values, button );
			const code = answer && ! answer.ok ? answer.error.code : '';
			if ( undefined === answer ) {
				return;
			}
			if ( answer && answer.ok ) {
				parts.editor.close();
				parts.editor.reset();
				get().view.afterWrite(); // The handler's redirect is a page load.
				ctx.navigate( after.saved );
			} else if ( 'conflict' === code && answer.error.current ) {
				parts.editor.fill( answer.error.current );
				refused( answer );
			} else if ( 'invalid' === code && answer.error.fields.account ) {
				parts.editor.close();
				get().view.afterWrite();
				ctx.navigate( after.account ); // As the handler's redirect: cp_ex_err=account.
			} else {
				refused( answer );
			}
		},
		async remove( detail, button ) {
			const { parts, after } = get();
			const answer = await write(
				'delete',
				{ id: detail.id, version: detail.version },
				button
			);
			if ( undefined === answer ) {
				return;
			}
			if ( ! answer || ! answer.ok ) {
				refused( answer );
				return;
			}
			parts.detail.close();
			get().view.afterWrite(); // The handler's redirect is a page load.
			await ctx.navigate( answer.data.undo ? after.base : after.deleted );
			offerUndo( answer.data.undo );
		},
		async edit( id ) {
			let res;
			try {
				res = ( await ctx.ask( readOp( 'form', { id } ) ) ).form;
			} catch {
				return;
			}
			if ( res.ok ) {
				get().parts.editor.open( res.data );
			} else {
				refused( res );
			}
		},
	};
}
