/**
 * The person search inside a column filter (KIT-CATALOG section 11): "About a client", the chosen
 * person when there is one, and a compact remote client picker. Its behaviour is the existing
 * column-filter-search.js and client-picker.js, reused with their own endpoint (the one exception in
 * CONTRACT section 5c), so every data-cp-colf-* and data-cp-client-picker* hook stays.
 *
 * Markup only, behaviour elsewhere: when the app takes this behaviour over, this part is where it goes.
 */
import { h, svg } from '../shell/dom.js';
import { avatar } from './avatar.js';

/**
 * The chosen person, as a filter choice that clears it.
 *
 * @param {Object} chosen { id, name, sub, avatar, url } (avatar: the parts PHP works out).
 * @return {HTMLElement|null} The link.
 */
function chosenRow( chosen ) {
	if ( ! chosen || ! chosen.name ) {
		return null;
	}
	return h(
		'a',
		{
			class: 'cp-filter-menu__option cp-filter-menu__option--row is-active cp-colf-chosen',
			href: chosen.url,
			'aria-current': 'true',
		},
		chosen.avatar
			? avatar( chosen.avatar, 'cp-colf-chosen__avatar' )
			: null,
		h(
			'span',
			{ class: 'cp-colf-chosen__text' },
			h( 'span', { class: 'cp-colf-chosen__name' }, chosen.name ),
			chosen.sub
				? h( 'span', { class: 'cp-colf-chosen__sub' }, chosen.sub )
				: null
		)
	);
}

/**
 * The magnifier in the picker's field.
 *
 * @return {SVGElement} The icon.
 */
function icon() {
	return svg(
		'svg',
		{
			class: 'cp-client-picker__icon',
			viewBox: '0 0 24 24',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '2.2',
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			'aria-hidden': 'true',
			focusable: 'false',
		},
		svg( 'circle', { cx: '11', cy: '11', r: '6.5' } ),
		svg( 'path', { d: 'M20 20l-4.2-4.2' } )
	);
}

/**
 * The search.
 *
 * @param {string} key    The column's key (the field is cp-colf-{key}-q).
 * @param {Object} search mankai_app_shape_column_filter()'s search: source, url, label, placeholder,
 *                        list_label, chosen.
 * @param {string} words  The picker's words as the JSON PHP prints (data-cp-client-picker-strings).
 * @return {HTMLElement} `div.cp-colf-search`.
 */
export function personSearch( key, search, words ) {
	const id = 'cp-colf-' + key + '-q';
	return h(
		'div',
		{
			class: 'cp-colf-search',
			'data-cp-colf-search': true,
			'data-cp-colf-source': search.source,
			'data-cp-colf-url': search.url,
		},
		search.label
			? h( 'p', { class: 'cp-filter-menu__label' }, search.label )
			: null,
		chosenRow( search.chosen ),
		h(
			'div',
			{
				class: 'cp-client-picker cp-client-picker--compact',
				'data-cp-client-picker': true,
				'data-cp-client-picker-mode': 'go',
				'data-cp-client-picker-remote': true,
				'data-cp-client-picker-first-active': true,
				'data-cp-client-picker-strings': words,
			},
			h(
				'div',
				{ class: 'cp-client-picker__search' },
				icon(),
				h( 'input', {
					type: 'search',
					id,
					class: 'crm-field__input cp-client-picker__input',
					role: 'combobox',
					'aria-autocomplete': 'list',
					'aria-expanded': 'true',
					'aria-controls': id + '-list',
					autocomplete: 'off',
					spellcheck: 'false',
					placeholder: search.placeholder,
					'aria-label': search.placeholder,
				} )
			),
			h(
				'div',
				{ class: 'cp-client-picker__results' },
				h( 'p', { class: 'cp-client-picker__label', hidden: true } ),
				h( 'ul', {
					class: 'cp-client-picker__list',
					id: id + '-list',
					role: 'listbox',
					'aria-label': search.list_label,
				} ),
				h( 'p', {
					class: 'cp-client-picker__note',
					role: 'status',
					hidden: true,
				} )
			)
		)
	);
}
