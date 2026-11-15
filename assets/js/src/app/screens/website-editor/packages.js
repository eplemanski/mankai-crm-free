/**
 * The Packages panel of the Session group editor: a row per package (a session type and a Highlight switch), Add up
 * to the limit, remove a row, and the empty state. The markup is the PHP editor's (session-packages.php's rail
 * rows); the row names are `_mankai_st_packages[<n>][session_type_key]` and `[highlight]`, numbered from the next
 * free number, as the PHP page's script numbers them.
 */
import { h } from '../../shell/dom.js';
import { closeIcon, railHead, railSwitch } from '../../kit/rail-fields.js';

/**
 * One package row.
 *
 * @param {number}   index   The row's number.
 * @param {Object}   row     { session_type_key, highlight }.
 * @param {Object[]} options { key, label }.
 * @param {Function} t       The screen's words.
 * @return {HTMLElement} `div.mk-session-rail-pkg`.
 */
function packageRow( index, row, options, t ) {
	const pre = `_mankai_st_packages[${ index }]`;
	return h(
		'div',
		{
			class: 'mk-package-row mk-package-row--crm mk-st-package-row mk-session-rail-pkg',
		},
		h(
			'div',
			{ class: 'mk-session-rail-pkg__field' },
			h(
				'select',
				{
					name: `${ pre }[session_type_key]`,
					id: `mk-st-pkg-${ index }`,
					class: 'cp-doc-editor-rail__control mk-st-package__select',
					title: t( 'session_type' ),
				},
				h( 'option', { value: '' }, t( 'select_type' ) ),
				options.map( ( o ) =>
					h(
						'option',
						{
							value: o.key,
							selected: o.key === row.session_type_key,
						},
						o.label
					)
				)
			),
			h(
				'button',
				{
					type: 'button',
					class: 'mk-remove-package mk-st-package__remove mk-session-rail-pkg__remove mk-session-rail-icon-btn',
					'aria-label': t( 'remove_package' ),
					title: t( 'remove' ),
				},
				closeIcon()
			)
		),
		h(
			'div',
			{ class: 'mk-session-rail-pkg__highlight' },
			h( 'input', {
				type: 'hidden',
				name: `${ pre }[highlight]`,
				value: '0',
			} ),
			railSwitch( {
				id: `mk-st-pkg-hl-${ index }`,
				name: `${ pre }[highlight]`,
				checked: Boolean( row.highlight ),
				title: t( 'highlight' ),
				compact: true,
			} )
		)
	);
}

/**
 * The panel's field.
 *
 * @param {Object}   model   The editor's model (packages, package_options, package_max).
 * @param {Function} t       The screen's words.
 * @param {Function} on      The screen's listener adder.
 * @param {Function} changed Called after a row was added or removed (the form changed).
 * @return {HTMLElement} `div.mk-session-rail-packages`.
 */
export function packagesField( model, t, on, changed ) {
	const options = model.package_options;
	const max = model.package_max;
	let next = model.packages.length;
	const list = h(
		'div',
		{ id: 'mk-packages-wrap', class: 'mk-session-rail-packages__list' },
		model.packages.map( ( row, i ) => packageRow( i, row, options, t ) )
	);
	const add = h(
		'button',
		{
			type: 'button',
			id: 'mk-add-package',
			class: 'mk-session-rail-gallery__btn',
			'data-max-packages': String( max ),
		},
		t( 'add' )
	);
	const atMaxNote = h(
		'span',
		{ id: 'mk-add-package-max', class: 'mk-session-rail-gallery__max' },
		t( 'max_packages', [ max ] )
	);
	const empty = h(
		'button',
		{
			type: 'button',
			class: 'mk-session-rail-packages__empty',
			id: 'mk-packages-empty-add',
		},
		t( 'add_package' )
	);
	const field = h(
		'div',
		{
			class: 'cp-doc-editor-rail__field mk-session-rail-packages',
			'data-mk-session-packages': '',
		},
		railHead( t( 'packages' ), add, atMaxNote ),
		options.length
			? null
			: h(
					'p',
					{ class: 'cp-doc-editor-rail__hint' },
					t( 'no_session_types' )
				),
		list,
		empty
	);
	/** Add and its note, the empty tile and the empty state follow the number of rows. */
	function sync() {
		const count = list.querySelectorAll( '.mk-package-row' ).length;
		const can = options.length > 0 && count < max;
		const atMax = options.length > 0 && count >= max;
		add.disabled = ! can;
		add.hidden = atMax;
		atMaxNote.hidden = ! atMax;
		empty.disabled = ! can;
		field.classList.toggle( 'is-empty', 0 === count );
	}
	const addRow = () => {
		if (
			! options.length ||
			list.querySelectorAll( '.mk-package-row' ).length >= max
		) {
			return;
		}
		list.append(
			packageRow(
				next,
				{ session_type_key: '', highlight: 0 },
				options,
				t
			)
		);
		next++;
		sync();
		changed();
	};
	on( add, 'click', addRow );
	on( empty, 'click', addRow );
	on( list, 'click', ( e ) => {
		const remove = e.target.closest( '.mk-remove-package' );
		if ( remove ) {
			remove.closest( '.mk-package-row' ).remove();
			sync();
			changed();
		}
	} );
	sync();
	return field;
}
