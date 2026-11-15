/**
 * The shell's filters dialog (KIT-CATALOG section 21; src/shell/shell.php,
 * mankai_admin_portal_echo_shell_filters_dialog_start() and _end()): a sheet behind the command bar's
 * Filters button, holding the list's filter menu. The kit owns it (shell-filters-dialog.js binds its pairs
 * once at load, by id): the button opens and closes it; the scrim, × and Escape close it; on a wide
 * window a click outside closes it; on a narrow one (900px and under) the page behind does not scroll
 * while it is open; closing puts focus back on the button.
 */
import { h } from '../shell/dom.js';

/**
 * The dialog, closed, bound to its button.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} spec { id, titleId, title, closeLabel, body: Element, toggle: the Filters button }.
 * @return {HTMLElement} `div.cp-ap-shell-filters-dialog`.
 */
export function filtersDialog( ctx, spec ) {
	const close = h(
		'button',
		{
			type: 'button',
			class: 'cp-ap-shell-filters-dialog__close',
			'aria-label': spec.closeLabel,
		},
		h( 'span', {
			class: 'dashicons dashicons-no-alt',
			'aria-hidden': 'true',
		} )
	);
	const scrim = h( 'div', {
		class: 'cp-ap-shell-filters-dialog__scrim',
		tabindex: '-1',
		'aria-hidden': 'true',
	} );
	const panel = h(
		'div',
		{ id: spec.id, class: 'cp-ap-shell-filters-dialog', hidden: true },
		scrim,
		h(
			'div',
			{
				class: 'cp-ap-shell-filters-dialog__sheet',
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': spec.titleId,
			},
			h(
				'div',
				{ class: 'cp-ap-shell-filters-dialog__head' },
				h(
					'h2',
					{
						id: spec.titleId,
						class: 'cp-ap-shell-filters-dialog__title',
					},
					spec.title
				),
				close
			),
			h( 'div', { class: 'cp-ap-shell-filters-dialog__body' }, spec.body )
		)
	);
	const doc = spec.toggle.ownerDocument;
	const win = doc.defaultView;
	const narrow = () =>
		Boolean(
			win.matchMedia && win.matchMedia( '(max-width:900px)' ).matches
		);
	const shut = () => {
		panel.hidden = true;
		spec.toggle.setAttribute( 'aria-expanded', 'false' );
		doc.body.style.overflow = '';
		ctx.timer( () => spec.toggle.focus(), 0 );
	};
	ctx.on( spec.toggle, 'click', ( event ) => {
		event.stopPropagation();
		if ( panel.hidden ) {
			panel.hidden = false;
			spec.toggle.setAttribute( 'aria-expanded', 'true' );
			if ( narrow() ) {
				doc.body.style.overflow = 'hidden';
			}
		} else {
			shut();
		}
	} );
	ctx.on( scrim, 'click', shut );
	ctx.on( close, 'click', shut );
	ctx.on( doc, 'click', ( event ) => {
		if (
			! panel.hidden &&
			! narrow() &&
			! panel.contains( event.target ) &&
			! spec.toggle.contains( event.target )
		) {
			shut();
		}
	} );
	ctx.on( doc, 'keydown', ( event ) => {
		if ( 'Escape' === event.key && ! panel.hidden ) {
			shut();
		}
	} );
	return panel;
}
