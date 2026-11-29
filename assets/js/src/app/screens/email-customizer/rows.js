/**
 * The Emails table's header and rows (src/features/email-customizer/list-filters.php, mankai_portal_admin_email_echo_table_headers(),
 * and list-rows.php, mankai_admin_portal_email_list_echo_row()): Template, Subject (its merge tags as small chips),
 * Enabled (a column filter, with each email's switch under it) and, where emails can be edited, Actions. Every word
 * in a row comes from PHP.
 *
 * The switch is the shared one (components/switch.css). Its change is the screen's (switches.js), known by the map the
 * screen keeps, not by a marker in the markup.
 */
import { h } from '../../shell/dom.js';
import { cell, headCell } from '../../kit/cell.js';
import { listColumn } from '../../kit/list-column.js';

/**
 * The filter menu's words, from the shell's.
 *
 * @param {Function} t Words.
 * @return {Object} { clear, find, none, empty, more( n ) }.
 */
function menuWords( t ) {
	return {
		clear: t( 'kit_filter_clear' ),
		find: t( 'kit_column_find' ),
		none: t( 'kit_filter_none' ),
		empty: t( 'kit_filter_empty' ),
		more: ( n ) => t( 'kit_filter_more', [ n ] ),
	};
}

/**
 * The header row.
 *
 * @param {Function} t    Words.
 * @param {Object}   meta The list's meta (column, may).
 * @return {HTMLElement} The `<tr>`.
 */
export function headRow( t, meta ) {
	return h(
		'tr',
		null,
		headCell( 'cp-ec-col-template', t( 'col_template' ) ),
		headCell( 'cp-ec-col-subject', t( 'col_subject' ) ),
		headCell(
			'cp-ec-col-enabled',
			listColumn( meta.column, menuWords( t ) )
		),
		meta.may.customize
			? headCell( 'cp-ec-col-actions', t( 'col_actions' ) )
			: null
	);
}

/**
 * A template's subject: its words, each merge tag as a small chip.
 *
 * @param {Object[]} parts [ { tag, text } ].
 * @return {HTMLElement} `span.cp-ec-subject`.
 */
function subject( parts ) {
	return h(
		'span',
		{ class: 'cp-ec-subject' },
		parts.map( ( part ) =>
			part.tag
				? h( 'span', { class: 'cp-ec-subject__tag' }, part.text )
				: part.text
		)
	);
}

/**
 * What the row says when an add-on sends this email in Mankai's place ("Sent by <add-on> now", the words from PHP).
 * The switch still says whether Mankai sends it once the add-on lets go.
 *
 * @param {Object} row An email (email-customizer.list).
 * @return {HTMLElement|null} `span.cp-ec-switch__note`, or null.
 */
function takenNote( row ) {
	return row.taken
		? h(
				'span',
				{ class: 'cp-ec-switch__note', id: 'cp-ec-taken-' + row.key },
				row.taken
			)
		: null;
}

/**
 * A template's on/off switch. One that always sends is drawn on and cannot be changed, and says why.
 *
 * @param {Object}   row   An email (email-customizer.list).
 * @param {Function} t     Words.
 * @param {Function} watch ( input ) => input: notes that a change of the switch is this email's.
 * @return {HTMLElement} `span.cp-ec-switch`.
 */
function toggle( row, t, watch ) {
	const locked = '' !== row.locked;
	let described = row.taken ? 'cp-ec-taken-' + row.key : null;
	if ( locked ) {
		described = 'cp-ec-always-' + row.key;
	}
	const input = h( 'input', {
		class: 'crm-switch__input',
		type: 'checkbox',
		role: 'switch',
		checked: locked || row.enabled,
		disabled: locked,
		'aria-describedby': described,
		'aria-label': row.switch_label,
	} );
	return h(
		'span',
		{ class: 'cp-ec-switch' },
		h(
			'label',
			{ class: 'crm-switch' },
			locked ? input : watch( input ),
			h( 'span', { class: 'crm-switch__track', 'aria-hidden': 'true' } )
		),
		locked
			? [
					h(
						'span',
						{
							class: 'cp-ec-switch__note',
							title: row.locked,
							'aria-hidden': 'true',
						},
						t( 'always_sent' )
					),
					h(
						'span',
						{
							class: 'screen-reader-text',
							id: 'cp-ec-always-' + row.key,
						},
						row.locked
					),
				]
			: takenNote( row )
	);
}

/**
 * A row button the add-on that edits emails put on the row: a link to its editor, or (Delete) the same link after
 * the CRM's own question.
 *
 * @param {Object}   link { label, url, variant, confirm }.
 * @param {Function} mark ( action, control ) => control.
 * @return {HTMLAnchorElement} The link.
 */
function actionLink( link, mark ) {
	const a = h(
		'a',
		{
			href: link.url,
			class:
				'crm-btn crm-btn--' +
				link.variant +
				' crm-btn--sm cp-ec-action-btn',
		},
		link.label
	);
	return link.confirm ? mark( 'confirm', a ) : a;
}

/**
 * One email's row.
 *
 * @param {Object}   row   An email (email-customizer.list).
 * @param {Function} t     Words.
 * @param {boolean}  may   Emails can be edited here (the Actions cell shows).
 * @param {Function} mark  ( action, control ) => control: notes what a control does.
 * @param {Function} watch ( input ) => input: notes that a change of the switch is this email's.
 * @return {HTMLElement} The `<tr>`.
 */
export function emailRow( row, t, may, mark, watch ) {
	return h(
		'tr',
		{ class: 'cp-ec-row', 'data-ec-key': row.key },
		cell(
			{ cls: 'cp-ec-col-template', label: t( 'col_template' ) },
			h(
				'span',
				{ class: 'cp-ec-name-cell' },
				h(
					'span',
					{
						class:
							'cp-ec-name-icon cp-ec-name-icon--' + row.icon.tone,
						'aria-hidden': 'true',
					},
					h( 'span', {
						class: 'dashicons dashicons-' + row.icon.dashicon,
					} )
				),
				h( 'span', { class: 'cp-ec-name' }, row.label )
			)
		),
		cell(
			{ cls: 'cp-ec-col-subject', label: t( 'col_subject' ) },
			subject( row.subject )
		),
		cell(
			{ cls: 'cp-ec-col-enabled', label: t( 'col_enabled' ) },
			toggle( row, t, watch )
		),
		may
			? cell(
					{ cls: 'cp-ec-col-actions', label: t( 'col_actions' ) },
					h(
						'span',
						{ class: 'cp-ap-row-actions cp-ec-actions-btns' },
						row.actions.map( ( link ) => actionLink( link, mark ) )
					)
				)
			: null
	);
}
