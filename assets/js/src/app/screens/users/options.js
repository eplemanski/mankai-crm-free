/**
 * An account's own options in the details drawer: its tags (each with its remove button, and a box to
 * add one) and the Keep away from AI switch with its hint. They change through the resource `clients`
 * (`tag`, `keep_from_ai`), which answers the drawer as it now is. A lead with no account has neither; a
 * person who may not edit the account sees them without the controls. One listener each for clicks,
 * the add form and the switch, on the drawer's body.
 */
import { h } from '../../shell/dom.js';
import { toast } from '../../kit/feedback.js';

/** The most tags one client keeps (mankai_client_tags_max()). */
const MAX_TAGS = 20;

/**
 * The Tags section.
 *
 * @param {Object}   p The person (mankai_app_shape_clients_pane()).
 * @param {Function} t Words.
 * @return {HTMLElement} The section.
 */
function tagsSection( p, t ) {
	const tags = p.tags || [];
	const list = tags.length
		? h(
				'ul',
				{ class: 'cp-cl-tags', role: 'list' },
				tags.map( ( tag ) =>
					h(
						'li',
						{ class: 'cp-cl-tag' },
						h( 'span', { class: 'cp-cl-tag__name' }, tag ),
						p.may_change
							? h(
									'button',
									{
										type: 'button',
										class: 'cp-cl-tag__remove',
										'data-cp-cl-tag-remove': tag,
										'aria-label': t( 'remove_tag', [
											tag,
										] ),
										title: t( 'remove_tag', [ tag ] ),
									},
									'×'
								)
							: null
					)
				)
			)
		: h( 'p', { class: 'cp-cl-empty' }, t( 'no_tags' ) );
	const add =
		p.may_change && tags.length < MAX_TAGS
			? h(
					'form',
					{ class: 'cp-cl-tag-add', 'data-cp-cl-tag-add': '' },
					h(
						'label',
						{ class: 'screen-reader-text', for: 'cp-cl-tag-new' },
						t( 'tag_label' )
					),
					h( 'input', {
						type: 'text',
						id: 'cp-cl-tag-new',
						class: 'cp-cl-tag-add__input',
						maxlength: '40',
						autocomplete: 'off',
						placeholder: t( 'ph_tag' ),
					} ),
					h(
						'button',
						{
							type: 'submit',
							class: 'crm-btn crm-btn--secondary cp-cl-tag-add__btn',
						},
						t( 'add_tag' )
					)
				)
			: null;
	return h(
		'section',
		{ class: 'cp-cl-sec cp-cl-sec--tags' },
		h( 'h3', null, t( 'tags' ) ),
		list,
		add
	);
}

/**
 * The AI assistants section: the switch and its hint.
 *
 * @param {Object}   p The person.
 * @param {Function} t Words.
 * @return {HTMLElement} The section.
 */
function aiSection( p, t ) {
	return h(
		'section',
		{ class: 'cp-cl-sec cp-cl-sec--ai' },
		h( 'h3', null, t( 'ai' ) ),
		h(
			'label',
			{ class: 'cp-cl-switch', for: 'cp-cl-keep-ai' },
			h( 'input', {
				type: 'checkbox',
				role: 'switch',
				id: 'cp-cl-keep-ai',
				class: 'cp-cl-switch__input',
				checked: Boolean( p.kept_from_ai ),
				disabled: ! p.may_change,
				'aria-describedby': 'cp-cl-keep-ai-hint',
				'data-cp-cl-keep-ai': '',
			} ),
			h( 'span', {
				class: 'cp-cl-switch__track',
				'aria-hidden': 'true',
			} ),
			h( 'span', { class: 'cp-cl-switch__text' }, t( 'keep_from_ai' ) )
		),
		h(
			'p',
			{ class: 'cp-cl-hint', id: 'cp-cl-keep-ai-hint' },
			t( 'keep_hint' )
		)
	);
}

/**
 * The sections for a person: Tags and AI assistants for an account, none for a lead with no account.
 *
 * @param {Object}   p The person.
 * @param {Function} t Words.
 * @return {Object} { tags, ai }: each an element or null.
 */
export function optionSections( p, t ) {
	if ( 'user' !== p.kind ) {
		return { tags: null, ai: null };
	}
	return { tags: tagsSection( p, t ), ai: aiSection( p, t ) };
}

/**
 * Binds the options' controls.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} view The drawer's parts (panes.js).
 * @param {Object} pane { person(), write( op, args, control ), show( person ), fail( message ) }.
 */
export function bindOptions( ctx, view, pane ) {
	const t = ctx.t;

	/**
	 * One change: the drawer drawn again from the answer, focus back on the control's place.
	 *
	 * @param {string}       op      tag or keep_from_ai.
	 * @param {Object}       args    Its arguments beside id and version.
	 * @param {Element|null} control The control that started it.
	 * @param {string}       focus   The id to focus once drawn.
	 * @return {Promise<boolean>} Whether it went through.
	 */
	const change = async ( op, args, control, focus ) => {
		const p = pane.person();
		if ( ! p ) {
			return false;
		}
		const answer = await pane.write(
			op,
			Object.assign( { id: p.id, version: p.version }, args ),
			control
		);
		if ( ! answer ) {
			return false;
		}
		if ( ! answer.ok ) {
			const err = answer.error || {};
			const field = err.fields ? Object.values( err.fields )[ 0 ] : '';
			if ( err.current ) {
				pane.show( err.current );
			}
			pane.fail( field || err.message || '' );
			return false;
		}
		pane.show( answer.data );
		const el = view.body.ownerDocument.getElementById( focus );
		if ( el ) {
			el.focus();
		}
		return true;
	};

	ctx.on( view.body, 'click', ( event ) => {
		const btn =
			event.target instanceof Element
				? event.target.closest( '[data-cp-cl-tag-remove]' )
				: null;
		if ( btn ) {
			change(
				'tag',
				{ remove: btn.getAttribute( 'data-cp-cl-tag-remove' ) },
				btn,
				'cp-cl-tag-new'
			);
		}
	} );

	ctx.on( view.body, 'submit', ( event ) => {
		const form =
			event.target instanceof Element
				? event.target.closest( '[data-cp-cl-tag-add]' )
				: null;
		if ( ! form ) {
			return;
		}
		event.preventDefault();
		const input = form.querySelector( '#cp-cl-tag-new' );
		const tag = input ? input.value.trim() : '';
		if ( tag ) {
			change(
				'tag',
				{ add: tag },
				form.querySelector( 'button' ),
				'cp-cl-tag-new'
			);
		}
	} );

	ctx.on( view.body, 'change', async ( event ) => {
		const box =
			event.target instanceof Element
				? event.target.closest( '[data-cp-cl-keep-ai]' )
				: null;
		if ( ! box ) {
			return;
		}
		const keep = box.checked;
		const done = await change(
			'keep_from_ai',
			{ keep },
			box,
			'cp-cl-keep-ai'
		);
		if ( done ) {
			toast( {
				variant: 'success',
				title: '',
				message: t( keep ? 'kept_from_ai' : 'shown_to_ai' ),
			} );
		} else if ( box.isConnected ) {
			box.checked = ! keep;
		}
	} );
}
