/**
 * Client Galleries: Select and its delete (bulk-delete.php and the Select bar of src/shell/list-select.php). Delete
 * asks first, in the CRM's dialog, with what PHP counts for the galleries picked (the `delete_ask` operation, what the
 * bar's summary action answers), then deletes through `delete` with each card's version, and the list as it now is
 * comes back in the same request. Galleries have no trash, so nothing offers the delete back. The PHP page reloads
 * and says how it went; this redraws in place and says the same.
 */
import { listSelect } from '../../kit/list-select.js';
import { toast } from '../../kit/feedback.js';
import { fill } from '../../shell/strings.js';
import { ActionIds } from '../../shell/api.js';

/**
 * What the toast says after a delete, as the Select bar's script words it after its reload.
 *
 * @param {Function} t      Words.
 * @param {Object}   select The bar's data (done-one, done-many).
 * @param {Object}   result { deleted, failed, note }.
 * @return {Object} The toast.
 */
export function deleteToast( t, select, result ) {
	const done = result.deleted.length;
	const failed = result.failed.length;
	const lines = [];
	if ( done ) {
		lines.push(
			fill( 1 === done ? select[ 'done-one' ] : select[ 'done-many' ], [
				done,
			] )
		);
	}
	if ( failed ) {
		lines.push( fill( t( 'partial' ), [ failed ] ) );
	}
	if ( result.note ) {
		lines.push( result.note );
	}
	return {
		variant: failed ? 'error' : 'success',
		title: failed ? t( 'not_done' ) : t( 'done' ),
		message: lines.join( ' ' ),
	};
}

/**
 * The question before a delete: the bar's own words, replaced by what PHP counts for the galleries picked when that
 * can be had (as list-select.js asks its summary action).
 *
 * @param {Object}   screen The screen (ctx, resource, current()).
 * @param {number}   count  How many are picked.
 * @param {string[]} picked Their ids.
 * @return {Promise<Object>} The question for the CRM's confirm dialog.
 */
async function question( screen, count, picked ) {
	const select = screen.current().meta.select;
	const own = {
		title: fill( 1 === count ? select.one : select.many, [ count ] ),
		message: select.note,
		confirmLabel: select.verb,
		danger: true,
	};
	const answer = await screen.ctx
		.ask( [
			{
				id: 'ask',
				resource: screen.resource,
				op: 'delete_ask',
				args: { ids: picked.map( Number ) },
			},
		] )
		.catch( () => null );
	const said = answer && answer.ask && answer.ask.ok ? answer.ask.data : null;
	if ( ! said ) {
		return own;
	}
	return Object.assign( own, {
		title: said.title,
		message: said.message,
		confirmLabel: said.verb,
	} );
}

/**
 * Deletes the galleries picked, then shows the list as it now is and how it went.
 *
 * @param {Object}   screen The screen (ctx, resource, ids, current(), listOp(), show( list, fresh, dialog ), reload()).
 * @param {string[]} picked Their ids.
 * @return {Promise<boolean>} True when it went through (picking stops).
 */
async function remove( screen, picked ) {
	const t = screen.ctx.t;
	const versions = new Map(
		screen
			.current()
			.data.map( ( card ) => [ String( card.id ), card.version ] )
	);
	const args = {
		ids: picked.map( Number ),
		versions: picked.map( ( id ) => versions.get( String( id ) ) || '' ),
	};
	const action = JSON.stringify( [ 'delete', args ] );
	const answer = await screen.ctx
		.ask( [
			{
				id: 'write',
				resource: screen.resource,
				op: 'delete',
				args: Object.assign( {}, args, {
					request_id: screen.ids.of( action ),
				} ),
			},
			screen.listOp(),
			// The PHP page reloads after a delete: its New gallery dialog is drawn again too.
			{ id: 'dialog', resource: screen.resource, op: 'dialog' },
		] )
		.catch( () => null );
	if ( ! answer ) {
		return false;
	}
	const write = answer.write;
	screen.ids.settle( action, write );
	if ( ! write || ! write.ok ) {
		const error = write && write.error ? write.error : {};
		toast( {
			variant: 'error',
			title: t( 'not_done' ),
			message: error.message || t( 'failed' ),
		} );
		if ( 'conflict' === error.code || 'not_found' === error.code ) {
			screen.reload();
		}
		return false;
	}
	// The PHP page reloads after a delete: the bar is drawn anew and nothing keeps focus.
	screen.show( answer.list, true, answer.dialog );
	const doc = screen.ctx.root.ownerDocument;
	if ( doc.activeElement && doc.activeElement !== doc.body ) {
		doc.activeElement.blur();
	}
	toast( deleteToast( t, screen.current().meta.select, write.data ) );
	return true;
}

/**
 * Select for a screen: binds it again to the cards each draw makes.
 *
 * @param {Object} screen { ctx, resource, current(), listOp(), show( list ), reload() }.
 * @return {Object} { bind( parts ), stop() }.
 */
export function createPicking( screen ) {
	const t = screen.ctx.t;
	const own = Object.assign( { ids: new ActionIds() }, screen );
	let bound = null;
	const stop = () => {
		if ( bound ) {
			bound.stop();
			bound = null;
		}
	};
	return {
		bind( parts ) {
			stop();
			if ( ! parts.grid ) {
				return;
			}
			bound = listSelect( screen.ctx, {
				toggle: parts.toggle,
				bar: parts.bar,
				list: parts.grid,
				words: {
					all: t( 'select_all' ),
					clear: t( 'deselect_all' ),
					none: t( 'select_items' ),
					verb: screen.current().meta.select.verb,
					working: t( 'working' ),
					selected: ( n ) => fill( t( 'selected' ), [ n ] ),
					ask: ( count, picked ) => question( own, count, picked ),
				},
				onDelete: ( picked ) => remove( own, picked ),
			} );
		},
		stop,
	};
}
