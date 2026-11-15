/**
 * The shared client picker's markup (KIT-CATALOG section 11; mankai_admin_portal_client_picker_html(),
 * src/shell/client-picker.php): the search box, the chosen client (in `choose` mode) and the list its
 * script fills. The picker's words and people come from PHP as the attributes hold them (JSON text).
 *
 * Markup only, behaviour elsewhere: searching, the list, keys and picking are assets/js/client-picker.js,
 * reused (it starts any picker it finds on first focus); a remote picker's rows come from whoever answers
 * its cp-client-picker:query event.
 */
import { h, svg } from '../shell/dom.js';

/**
 * The magnifier.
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
 * The picker.
 *
 * @param {Object} spec { id, mode (go|choose), variant (flat|compact|''), remote, firstActive, icon
 *                      (default true), placeholder, label, listLabel, strings (JSON text), people (JSON
 *                      text or ''), value, name, cls }.
 * @return {HTMLElement} `div.cp-client-picker`.
 */
export function clientPicker( spec ) {
	const choose = 'go' !== spec.mode;
	return h(
		'div',
		{
			class: [
				'cp-client-picker',
				spec.variant ? 'cp-client-picker--' + spec.variant : '',
				spec.cls || '',
			],
			'data-cp-client-picker': true,
			'data-cp-client-picker-mode': choose ? 'choose' : 'go',
			'data-cp-client-picker-remote': spec.remote ? true : null,
			'data-cp-client-picker-first-active': spec.firstActive
				? true
				: null,
			'data-cp-client-picker-strings': spec.strings,
			'data-cp-client-picker-people': spec.people || null,
			'data-cp-client-picker-value': spec.value || null,
		},
		spec.name
			? h( 'input', {
					type: 'hidden',
					class: 'cp-client-picker__value',
					name: spec.name,
					value: '',
				} )
			: null,
		h(
			'div',
			{ class: 'cp-client-picker__search' },
			false === spec.icon ? null : icon(),
			h( 'input', {
				type: 'search',
				id: spec.id,
				class: 'crm-field__input cp-client-picker__input',
				role: 'combobox',
				'aria-autocomplete': 'list',
				'aria-expanded': 'true',
				'aria-controls': spec.id + '-list',
				autocomplete: 'off',
				spellcheck: 'false',
				placeholder: spec.placeholder,
				'aria-label': spec.label,
			} )
		),
		choose
			? h( 'div', { class: 'cp-client-picker__picked', hidden: true } )
			: null,
		h(
			'div',
			{ class: 'cp-client-picker__results' },
			h( 'p', { class: 'cp-client-picker__label', hidden: true } ),
			h( 'ul', {
				class: 'cp-client-picker__list',
				id: spec.id + '-list',
				role: 'listbox',
				'aria-label': spec.listLabel,
			} ),
			h( 'p', {
				class: 'cp-client-picker__note',
				role: 'status',
				hidden: true,
			} )
		)
	);
}
