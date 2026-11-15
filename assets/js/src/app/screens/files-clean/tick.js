/**
 * Ticking lines on Clean out (assets/js/files-clean.js on the PHP page): a box per line and one per list that ticks
 * them all. While anything is ticked the tray shows; what it says (how many folders or sets of copies, how many
 * files, how much room) is worked out and worded by PHP (the `files-ticked` operation), never here. Delete asks in the
 * CRM's confirm dialog with the figures PHP gave, sends the keys, and says what PHP answered.
 */
import { writeOp } from '../../kit/list-screen.js';
import { ActionIds } from '../../shell/api.js';
import { confirmChoice, alertMessage } from '../../shell/legacy.js';

const RESOURCE = 'files';

/**
 * The key an operation is sent: a key's colon travels as a dash (the argument sanitizer keeps dashes).
 *
 * @param {string} key A key as the index has it (lg:12, s:tmp).
 * @return {string} The key as sent.
 */
const sent = ( key ) => key.replace( ':', '-' );

/**
 * What a delete said, as the CRM's alert shows it: what went, then what was refused and why.
 *
 * @param {Object}      ctx    The screen's context.
 * @param {Object|null} answer The `clean` answer, or null when it did not come.
 * @return {string} The message.
 */
function resultWords( ctx, answer ) {
	if ( ! answer || ! answer.ok ) {
		return (
			( answer && answer.error && answer.error.message ) ||
			ctx.t( 'delete_failed' )
		);
	}
	const lines = [ answer.data.message ];
	if ( answer.data.skipped.length ) {
		lines.push( '', ctx.t( 'not_removed' ) );
		answer.data.skipped.forEach( ( one ) =>
			lines.push( one.name + ': ' + one.why )
		);
	}
	return lines.join( '\n' );
}

/**
 * Binds Delete: asks, deletes, tells, and asks the page to draw what is left.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} parts { go, say, keys(), figures(), refresh() }.
 */
function bindDelete( ctx, parts ) {
	const ids = new ActionIds();
	ctx.on( parts.go, 'click', async () => {
		const sending = parts.keys();
		const said = sending.length ? await parts.figures() : null;
		if ( ! said ) {
			return;
		}
		const yes = await confirmChoice( {
			title: said.title,
			message: said.message,
			detailHtml: said.detail,
			confirmLabel: ctx.t( 'delete_confirm' ),
			cancelLabel: ctx.t( 'cancel' ),
			danger: true,
		} );
		if ( true !== yes ) {
			return;
		}
		parts.go.disabled = true;
		parts.say.textContent = ctx.t( 'deleting' );
		const key = JSON.stringify( [ 'clean', sending ] );
		const answer = await ctx
			.ask(
				writeOp( RESOURCE, 'clean', { keys: sending }, ids.of( key ) )
			)
			.catch( () => null );
		if ( answer ) {
			ids.settle( key, answer );
		}
		await alertMessage( {
			title: ctx.t( 'clean_done' ),
			message: resultWords( ctx, answer ),
		} );
		parts.refresh();
	} );
}

/**
 * Binds the boxes, the tray and Delete on the drawn page.
 *
 * @param {Object}   ctx     The screen's context.
 * @param {Element}  page    The page element.
 * @param {Function} refresh Asks for the page again and draws it (after a delete).
 * @return {Object} { stop() }.
 */
export function bindTicks( ctx, page, refresh ) {
	const doc = page.ownerDocument;
	const tray = page.querySelector( '#cp-files-tray' );
	const say = page.querySelector( '#cp-files-tray-say' );
	let asked = 0;
	const boxes = () => [ ...page.querySelectorAll( '.cp-files-tick' ) ];
	const ticked = () => boxes().filter( ( box ) => box.checked );
	const keys = () => ticked().map( ( box ) => sent( box.value ) );

	/**
	 * Asks what is ticked, said.
	 *
	 * @return {Promise<Object|null>} The answer's data, or null when it did not come.
	 */
	const figures = async () => {
		const answer = await ctx
			.ask( {
				id: 'ticked',
				resource: RESOURCE,
				op: 'files-ticked',
				args: { keys: keys() },
			} )
			.catch( () => null );
		return answer && answer.ok ? answer.data : null;
	};

	/**
	 * Shows or hides the tray, marks the lines and the boxes that tick a list, and has PHP say what is ticked.
	 */
	const paint = async () => {
		const any = ticked().length > 0;
		tray.hidden = ! any;
		doc.body.classList.toggle( 'cp-files-has-tray', any );
		page.querySelectorAll( '.cp-files-tick-all' ).forEach( ( all ) => {
			const own = [
				...all.closest( 'table' ).querySelectorAll( '.cp-files-tick' ),
			];
			const on = own.filter( ( box ) => box.checked ).length;
			all.checked = own.length > 0 && on === own.length;
			all.indeterminate = on > 0 && on < own.length;
		} );
		boxes().forEach( ( box ) =>
			box.closest( 'tr' ).classList.toggle( 'is-ticked', box.checked )
		);
		if ( ! any ) {
			say.textContent = '';
			return;
		}
		const id = ++asked;
		const said = await figures();
		if ( said && id === asked ) {
			say.textContent = said.ticked;
		}
	};

	ctx.on( page, 'change', ( event ) => {
		const box = event.target;
		if ( ! box || ! box.classList ) {
			return;
		}
		if ( box.classList.contains( 'cp-files-tick-all' ) ) {
			box.closest( 'table' )
				.querySelectorAll( '.cp-files-tick' )
				.forEach( ( one ) => {
					one.checked = box.checked;
				} );
		}
		if (
			box.classList.contains( 'cp-files-tick-all' ) ||
			box.classList.contains( 'cp-files-tick' )
		) {
			paint();
		}
	} );
	ctx.on( page.querySelector( '#cp-files-tray-clear' ), 'click', () => {
		boxes().forEach( ( box ) => {
			box.checked = false;
		} );
		paint();
	} );
	bindDelete( ctx, {
		go: page.querySelector( '#cp-files-tray-delete' ),
		say,
		keys,
		figures,
		refresh,
	} );
	paint();
	return { stop: () => ( asked += 1 ) };
}
