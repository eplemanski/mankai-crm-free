/**
 * The drawer footer's controls (cp-clients-hub.js: the footer's click listener, showResetConfirm() and
 * sendPasswordReset()): Edit, WP profile (a new tab), Reset password (asks on the status line first,
 * then sends; the button rests for 8 seconds after it went), Give portal access. One listener on the
 * footer: the personal-data tools draw their own controls there too, with their own listener.
 */
import { setStatus, askReset } from './drawer.js';

/** How long Reset password rests after an email went (the PHP script's 8 seconds). */
const RESET_REST = 8000;

/**
 * Binds the footer.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} view The drawer's parts (panes.js).
 * @param {Object} pane { person(), parts(), edit(), grant( control ), write( op, args, control ) }.
 */
export function bindFoot( ctx, view, pane ) {
	const t = ctx.t;

	const hideAsk = ( parts ) => {
		if ( parts.reset ) {
			parts.reset.classList.remove( 'is-on' );
		}
		setStatus( parts.status, '' );
	};

	const ask = ( parts, person ) => {
		const email = String( person.email || '' ).trim();
		const words = email
			? t( 'reset_confirm' ).replace( '%s', email )
			: t( 'reset_confirm_none' );
		askReset( parts.status, words, t );
		parts.reset.classList.add( 'is-on' );
	};

	const send = async ( parts, person ) => {
		const btn = parts.reset;
		if ( ! btn || btn.disabled ) {
			return;
		}
		btn.disabled = true;
		btn.classList.add( 'is-busy' );
		btn.classList.remove( 'is-on' );
		setStatus( parts.status, t( 'sending_reset' ) );
		const answer = await pane.write(
			'reset',
			{ kind: 'user', id: person.id, version: person.version },
			null
		);
		btn.classList.remove( 'is-busy' );
		if ( answer && answer.ok ) {
			setStatus( parts.status, answer.data.message || t( 'reset_sent' ) );
			btn.classList.add( 'is-sent' );
			ctx.timer( () => {
				btn.disabled = false;
				btn.classList.remove( 'is-sent' );
			}, RESET_REST );
			return;
		}
		setStatus(
			parts.status,
			answer ? answer.error.message : t( 'failed' ),
			true
		);
		btn.disabled = false;
	};

	ctx.on( view.foot, 'click', ( event ) => {
		const target = event.target instanceof Element ? event.target : null;
		const person = pane.person();
		const parts = pane.parts();
		if ( ! target || ! person || ! parts ) {
			return;
		}
		if ( target.closest( '#cp-cl-open-edit' ) ) {
			pane.edit();
		} else if ( target.closest( '[data-cp-cl-wp]' ) ) {
			if ( person.profile_url ) {
				target.ownerDocument.defaultView.open(
					person.profile_url,
					'_blank',
					'noopener'
				);
			}
		} else if ( target.closest( '[data-cp-cl-reset-cancel]' ) ) {
			hideAsk( parts );
		} else if ( target.closest( '[data-cp-cl-reset-go]' ) ) {
			send( parts, person );
		} else if ( target.closest( '[data-cp-cl-reset]' ) && parts.reset ) {
			if ( parts.reset.disabled ) {
				return;
			}
			if ( parts.reset.classList.contains( 'is-on' ) ) {
				hideAsk( parts );
			} else {
				ask( parts, person );
			}
		} else if ( target.closest( '[data-cp-cl-login]' ) && parts.login ) {
			pane.grant( parts.login );
		}
	} );
}
