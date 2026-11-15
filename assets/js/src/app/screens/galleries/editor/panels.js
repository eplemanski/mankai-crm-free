/**
 * The side panels the module panes open in (edit-screen-sections.php: mankai_portal_gallery_editor_echo_side_panels()):
 * the panel, and the panel nested in it. Both are empty frames; the page script fills their bodies.
 */
import { h } from '../../../shell/dom.js';
import { lineIcon } from './icons.js';

/**
 * The panels.
 *
 * @param {Object} ctx   The screen's context.
 * @param {Object} guard The unsaved guard's attributes for the panel (the answer's `panel`).
 * @return {HTMLElement} `div.cp-sv-entity-panel-root`.
 */
export function sidePanels( ctx, guard ) {
	const t = ctx.t;
	const header = ( id, lead ) =>
		h(
			'div',
			{ class: 'cp-sv-side-panel__header' },
			lead,
			h( 'h2', {
				class: 'cp-sv-side-panel__title',
				id: id + '-title',
			} ),
			h(
				'button',
				{
					type: 'button',
					class: 'cp-sv-side-panel__close',
					id: id + '-close',
					'aria-label': t( 'close' ),
				},
				'×'
			)
		);
	return h(
		'div',
		{ class: 'cp-sv-entity-panel-root cp-g-module-panel-root' },
		h( 'div', {
			class: 'cp-sv-side-panel-backdrop',
			id: 'cp-g-module-backdrop',
			'aria-hidden': 'true',
		} ),
		h(
			'aside',
			Object.assign(
				{
					class: 'cp-sv-side-panel',
					id: 'cp-g-module-panel',
					'aria-hidden': 'true',
					'aria-labelledby': 'cp-g-module-panel-title',
				},
				guard
			),
			header( 'cp-g-module-panel', null ),
			h( 'div', {
				class: 'cp-sv-side-panel__body',
				id: 'cp-g-module-panel-body',
			} )
		),
		h(
			'aside',
			{
				class: 'cp-sv-side-panel cp-g-nested-panel',
				id: 'cp-g-nested-panel',
				'aria-hidden': 'true',
				'aria-labelledby': 'cp-g-nested-panel-title',
				'data-cp-esc-layer': true,
			},
			header(
				'cp-g-nested-panel',
				h(
					'button',
					{
						type: 'button',
						class: 'cp-g-nested-panel__back',
						id: 'cp-g-nested-panel-back',
						'aria-label': t( 'back' ),
					},
					lineIcon( 'back', 18, '2', { 'aria-hidden': 'true' } )
				)
			),
			h( 'div', {
				class: 'cp-sv-side-panel__body',
				id: 'cp-g-nested-panel-body',
			} )
		)
	);
}
