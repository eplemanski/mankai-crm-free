/**
 * The Workflows table's header and rows (workflows-page.php, mankai_portal_admin_workflows_echo_table_headers() in
 * list-filters.php, and mankai_portal_admin_workflows_echo_list_row() in workflows-list-parts.php): Workflow, Type
 * (a column filter), Trigger (one), Steps, Enabled (one), Last run, Runs, Issues (one) and Actions. Every word and value in a
 * row comes from PHP; the controls' clicks are the screen's, known by the map the screen keeps, not by a marker in the
 * markup. A custom workflow's row has the controls an add-on added, before and after Run history, as data.
 */
import { h } from '../../shell/dom.js';
import { cell, headCell } from '../../kit/cell.js';
import { button } from '../../kit/button.js';
import { listColumn } from '../../kit/list-column.js';
import { kitWords } from '../../kit/kit-words.js';

const ACTION = 'cp-wf-action-btn';

/**
 * The header row.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta (columns).
 * @return {HTMLElement} The `<tr>`.
 */
export function headRow( t, meta ) {
	const words = kitWords( t ).menu;
	const th = ( filter, label ) =>
		headCell(
			'cp-wf-th' + ( filter ? ' cp-wf-th--' + filter : '' ),
			filter && meta.columns[ filter ]
				? listColumn( meta.columns[ filter ], words )
				: label
		);
	return h(
		'tr',
		null,
		th( '', t( 'col_workflow' ) ),
		th( 'type', t( 'col_type' ) ),
		th( 'trigger' ),
		th( '', t( 'col_steps' ) ),
		th( 'enabled' ),
		th( '', t( 'col_last' ) ),
		th( '', t( 'col_runs' ) ),
		th( 'issues' ),
		th( '', t( 'col_actions' ) )
	);
}

/**
 * A control on a custom workflow's row (the free list's Open, Turn on / Turn off and Delete, and what an add-on
 * adds): a link, which runs the row action where the control says so (Delete).
 *
 * @param {Object}   row     The workflow's row.
 * @param {Object}   control { key, label, variant, url, class, op }.
 * @param {Function} mark    ( action, control ) => control: notes what a control does.
 * @return {HTMLElement} The control.
 */
function paidControl( row, control, mark ) {
	const el = button( {
		variant: control.variant,
		small: true,
		label: control.label,
		extra: control.class ? ACTION + ' ' + control.class : ACTION,
		href: control.url,
	} );
	return control.op ? mark( 'run', el, { row, control } ) : el;
}

/**
 * The row's controls: Open and Run history on a system workflow; on a custom one, its controls around Run history.
 *
 * @param {Function} t    Words.
 * @param {Object}   row  The workflow's row.
 * @param {Object}   mark ( action, control, record ) => control.
 * @return {HTMLElement} `span.cp-ap-row-actions`.
 */
function controls( t, row, mark ) {
	const history = mark(
		'history',
		button( {
			variant: 'secondary',
			small: true,
			label: t( 'run_history' ),
			extra: ACTION,
		} ),
		row
	);
	const paid = ( place ) =>
		( row.actions[ place ] || [] ).map( ( c ) =>
			paidControl( row, c, mark )
		);
	return h(
		'span',
		{ class: 'cp-ap-row-actions cp-wf-actions-btns' },
		row.open_url
			? [
					button( {
						variant: 'primary',
						small: true,
						label: t( 'open' ),
						extra: ACTION,
						href: row.open_url,
					} ),
					history,
				]
			: [ paid( 'before' ), history, paid( 'after' ) ]
	);
}

/**
 * One workflow's row.
 *
 * @param {Object}   row  A workflow (workflows.list).
 * @param {Function} t    Words.
 * @param {Function} mark ( action, control, record ) => control: notes what a control does and the record it is for.
 * @return {HTMLElement} The `<tr>`.
 */
export function workflowRow( row, t, mark ) {
	const label = ( key ) => ( { label: t( key ) } );
	const cls = ( name, key ) => Object.assign( { cls: name }, label( key ) );
	return h(
		'tr',
		{ 'data-id': row.id },
		cell(
			cls( 'cp-wf-name-cell', 'col_workflow' ),
			h( 'div', { class: 'cp-wf-name' }, row.title ),
			row.description
				? h( 'div', { class: 'cp-wf-desc' }, row.description )
				: null
		),
		cell( cls( 'cp-wf-type', 'col_type' ), row.type ),
		cell( cls( 'cp-wf-trigger', 'col_trigger' ), row.trigger ),
		cell( cls( 'cp-wf-steps', 'col_steps' ), row.steps ),
		cell(
			cls( 'cp-wf-enabled', 'col_enabled' ),
			h(
				'span',
				{
					class:
						'cp-wf-status cp-wf-status--' +
						( row.enabled.on ? 'on' : 'off' ),
				},
				row.enabled.text
			)
		),
		cell(
			cls( 'cp-wf-last-cell', 'col_last' ),
			h(
				'span',
				{
					class:
						'cp-wf-last' +
						( row.last.never ? ' cp-wf-last--never' : '' ),
				},
				row.last.text
			)
		),
		cell( cls( 'cp-wf-runs', 'col_runs' ), row.runs ),
		cell(
			cls( 'cp-wf-issues-cell', 'col_issues' ),
			h(
				'span',
				{
					class:
						'cp-wf-issues cp-wf-issues--' +
						( row.issues.has ? 'err' : 'ok' ),
				},
				row.issues.text
			)
		),
		cell(
			cls( 'cp-wf-actions-cell', 'col_actions' ),
			controls( t, row, mark )
		)
	);
}
