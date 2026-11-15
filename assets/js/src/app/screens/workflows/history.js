/**
 * The Run history dialog (workflows-page.php, mankai_portal_admin_workflows_echo_run_history_modal(), and its script,
 * assets/js/workflows-list.js): closed at first, opened by a row's Run history, filled with the five latest runs a
 * workflow made and a link to the full CSV. It asks the resource's `history` operation when it opens; every time,
 * outcome, note and heading in the answer is PHP's. ×, a click on the overlay itself and Escape close it.
 */
import { h } from '../../shell/dom.js';
import { overlayDialog } from '../../kit/overlay-dialog.js';

/**
 * One run, as a card.
 *
 * @param {Object} r A run (workflows.history).
 * @return {HTMLElement} `article.cp-wf-hist-card`.
 */
function runCard( r ) {
	return h(
		'article',
		{ class: 'cp-wf-hist-card', role: 'listitem' },
		h(
			'div',
			{ class: 'cp-wf-hist-card__top' },
			h( 'time', { class: 'cp-wf-hist-card__when' }, r.when ),
			h(
				'span',
				{
					class:
						'cp-wf-hist-card__outcome cp-wf-hist-card__outcome--' +
						( r.had_error ? 'err' : 'ok' ),
				},
				r.outcome
			)
		),
		r.record_url
			? h(
					'a',
					{ class: 'cp-wf-hist-card__record', href: r.record_url },
					r.record_title
				)
			: h( 'div', { class: 'cp-wf-hist-card__record' }, r.record_title ),
		r.results_line
			? h( 'p', { class: 'cp-wf-hist-card__details' }, r.results_line )
			: null
	);
}

/**
 * What the body holds when there are no runs.
 *
 * @param {Function} t Words.
 * @return {HTMLElement} `div.cp-wf-hist-empty`.
 */
function noRuns( t ) {
	return h(
		'div',
		{ class: 'cp-wf-hist-empty', role: 'status' },
		h( 'p', { class: 'cp-wf-hist-empty__title' }, t( 'hist_empty' ) ),
		h( 'p', { class: 'cp-wf-hist-empty__text' }, t( 'hist_empty_hint' ) )
	);
}

/**
 * The dialog's three changing parts and the dialog around them.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { dialog, sub, body, csv }.
 */
function parts( ctx ) {
	const t = ctx.t;
	const sub = h( 'p', {
		class: 'cp-wf-hist-modal__subtitle',
		id: 'cp-wf-hist-subtitle',
		hidden: true,
	} );
	const body = h( 'div', {
		class: 'cp-wf-hist-body',
		id: 'cp-wf-hist-body',
		role: 'list',
	} );
	const csv = h(
		'a',
		{
			class: 'crm-btn crm-btn--primary cp-wf-hist-csv',
			id: 'cp-wf-hist-csv',
			href: '#',
			hidden: true,
		},
		t( 'hist_csv' )
	);
	const dialog = overlayDialog( ctx, {
		id: 'cp-wf-hist-overlay',
		family: 'wf-hist',
		titleId: 'cp-wf-hist-title',
		title: t( 'run_history' ),
		lede: false,
		closeLabel: t( 'hist_close' ),
		closeId: 'cp-wf-hist-close',
		body: [ sub, body ],
		footer: [ csv ],
		hidden: true,
	} );
	return { dialog, sub, body, csv };
}

/**
 * The dialog.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { overlay, show( id ), close(), isOpen() }.
 */
export function createHistory( ctx ) {
	const t = ctx.t;
	const { dialog, sub, body, csv } = parts( ctx );
	let asked = 0;

	const say = ( cls, role, text ) =>
		body.replaceChildren( h( 'p', { class: cls, role }, text ) );
	const note = ( text ) => {
		sub.hidden = ! text;
		sub.textContent = text;
	};
	const setCsv = ( url ) => {
		csv.setAttribute( 'href', url || '#' );
		csv.hidden = ! url;
	};
	const fill = ( data ) => {
		dialog.setTitle( data.heading );
		note( data.note );
		setCsv( data.csv_url );
		body.replaceChildren(
			data.rows.length
				? h(
						'div',
						{ class: 'cp-wf-hist-list' },
						data.rows.map( runCard )
					)
				: noRuns( t )
		);
	};
	const ask = async ( id ) => {
		const op = {
			id: 'history',
			resource: 'workflows',
			op: 'history',
			args: { id },
		};
		return ( await ctx.ask( [ op ] ) ).history;
	};

	return {
		overlay: dialog.overlay,
		isOpen: dialog.isOpen,
		close: dialog.close,
		/**
		 * Opens the dialog on a workflow's history and asks for it.
		 *
		 * @param {string} id The workflow's id.
		 */
		async show( id ) {
			const mine = ++asked;
			dialog.setTitle( t( 'run_history' ) );
			say( 'cp-wf-hist-loading', 'status', t( 'hist_loading' ) );
			note( '' );
			setCsv( '' );
			dialog.open();
			let answer = null;
			try {
				answer = await ask( id );
			} catch {
				return; // The screen was left.
			}
			if ( mine !== asked ) {
				return;
			}
			if ( answer && answer.ok ) {
				fill( answer.data );
			} else {
				const text =
					answer && answer.error
						? answer.error.message
						: t( 'hist_failed' );
				say( 'cp-wf-hist-empty', 'alert', text );
			}
		},
	};
}
