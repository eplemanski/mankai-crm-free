/**
 * The editor's left rail (renderer.php, mankai_portal_admin_render_template_editor()): three tabs, Details (the title
 * and the category), Tags (the chips that insert a tag) and Info (when it was made and its id).
 */
import { h } from '../../shell/dom.js';

/**
 * One tab.
 *
 * @param {string}  name   details, tags or info.
 * @param {string}  label  Its words.
 * @param {boolean} active Whether it is the one on show.
 * @return {HTMLElement} `button.cp-doc-editor-rail__tab`.
 */
function tab( name, label, active ) {
	return h(
		'button',
		{
			type: 'button',
			class: [ 'cp-doc-editor-rail__tab', active && 'is-active' ],
			role: 'tab',
			id: 'cp-doc-rail-tab-' + name,
			'aria-selected': active ? 'true' : 'false',
			'aria-controls': 'cp-doc-rail-panel-' + name,
			'data-rail': name,
		},
		label
	);
}

/**
 * One panel.
 *
 * @param {string}     name   details, tags or info.
 * @param {boolean}    active Whether it is the one on show.
 * @param {...Element} kids   What it holds.
 * @return {HTMLElement} `div.cp-doc-editor-rail__panel`.
 */
function panel( name, active, ...kids ) {
	return h(
		'div',
		{
			class: [ 'cp-doc-editor-rail__panel', active && 'is-active' ],
			id: 'cp-doc-rail-panel-' + name,
			role: 'tabpanel',
			'aria-labelledby': 'cp-doc-rail-tab-' + name,
			'data-panel': name,
			hidden: ! active,
		},
		kids
	);
}

/**
 * The Details panel: the title and the category.
 *
 * @param {Object}   data The editor's data.
 * @param {Function} t    Words.
 * @return {HTMLElement} The panel.
 */
function details( data, t ) {
	return panel(
		'details',
		true,
		h(
			'div',
			{ class: 'cp-doc-editor-rail__field' },
			h(
				'label',
				{ class: 'cp-doc-editor-rail__label', for: 'cp-doc-title' },
				t( 'field_title' )
			),
			h( 'input', {
				type: 'text',
				id: 'cp-doc-title',
				name: 'title',
				class: 'cp-doc-editor-rail__control',
				value: data.title,
				required: true,
				placeholder: t( 'title_hint' ),
				autocomplete: 'off',
			} )
		),
		h(
			'div',
			{ class: 'cp-doc-editor-rail__field' },
			h(
				'label',
				{ class: 'cp-doc-editor-rail__label', for: 'cp-doc-category' },
				t( 'field_category' )
			),
			h(
				'select',
				{
					id: 'cp-doc-category',
					name: 'category',
					class: 'cp-doc-editor-rail__control',
				},
				data.categories.map( ( cat ) =>
					h(
						'option',
						{
							value: cat.key,
							selected: data.category === cat.key,
						},
						cat.label
					)
				)
			)
		)
	);
}

/**
 * The Tags panel: one chip a tag, filed under its group.
 *
 * @param {Object}   data The editor's data.
 * @param {Function} t    Words.
 * @return {HTMLElement} The panel.
 */
function tags( data, t ) {
	return panel(
		'tags',
		false,
		h( 'p', { class: 'cp-doc-editor-rail__hint' }, t( 'tags_hint' ) ),
		h(
			'div',
			{ class: 'cp-doc-macro-list', id: 'cp-doc-macro-list' },
			data.macros.map( ( macro ) =>
				h(
					'button',
					{
						type: 'button',
						class: 'cp-doc-macro-chip',
						'data-macro': '{{' + macro.key + '}}',
						title: t( 'tag_insert' ),
					},
					h( 'span', null, '{{' + macro.key + '}}' ),
					h( 'small', null, macro.group )
				)
			)
		)
	);
}

/**
 * A row of the Info panel.
 *
 * @param {string} label Its name.
 * @param {string} value Its value.
 * @return {HTMLElement} `div.cp-doc-meta-row`.
 */
const metaRow = ( label, value ) =>
	h(
		'div',
		{ class: 'cp-doc-meta-row' },
		h( 'span', null, label ),
		h( 'strong', null, value )
	);

/**
 * The Info panel.
 *
 * @param {Object}   data The editor's data.
 * @param {Function} t    Words.
 * @return {HTMLElement} The panel.
 */
function info( data, t ) {
	if ( ! data.id ) {
		return panel(
			'info',
			false,
			h( 'p', { class: 'cp-doc-editor-rail__hint' }, t( 'info_new' ) )
		);
	}
	return panel(
		'info',
		false,
		h(
			'div',
			{ class: 'cp-doc-meta-rows' },
			data.created ? metaRow( t( 'info_created' ), data.created ) : null,
			data.updated ? metaRow( t( 'info_updated' ), data.updated ) : null,
			metaRow( t( 'info_id' ), data.id )
		),
		h(
			'button',
			{
				type: 'button',
				class: 'cp-doc-editor-copy-id',
				id: 'cp-doc-copy-id',
				'data-template-id': data.id,
			},
			t( 'copy_id' )
		)
	);
}

/**
 * The rail.
 *
 * @param {Object}   data The editor's data.
 * @param {Function} t    Words.
 * @return {HTMLElement} `aside.cp-doc-editor-rail`.
 */
export function rail( data, t ) {
	return h(
		'aside',
		{ class: 'cp-doc-editor-rail', 'aria-label': t( 'tools' ) },
		h(
			'div',
			{
				class: 'cp-doc-editor-rail__tabs',
				role: 'tablist',
				'aria-label': t( 'tool_panels' ),
			},
			tab( 'details', t( 'tab_details' ), true ),
			tab( 'tags', t( 'tab_tags' ), false ),
			tab( 'info', t( 'tab_info' ), false )
		),
		details( data, t ),
		tags( data, t ),
		info( data, t )
	);
}
