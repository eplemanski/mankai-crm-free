/**
 * The session view's one-time notices (CONTRACT.md section 3): the `pane` read answers the banner after a client signs
 * (the `session-banner` part) and leaves it stored, so a warm-up or a prefetch never uses it up; once the view that
 * carries it is drawn, the screen forgets it with its own write, `notices_seen` (src/app/resources/sessions-writes.php).
 * A reload before that write is sent shows the banner again, the safe side.
 */
import { requestId } from '../../shell/wire.js';

/**
 * Forgets the one-time notices a drawn pane showed.
 *
 * @param {Object}      ctx    The screen's context (ctx.ask).
 * @param {Object|null} answer The `pane` answer just drawn.
 * @return {boolean} Whether a write was sent.
 */
export function forgetShownNotices( ctx, answer ) {
	if ( ! answer || ! answer.ok || ! answer.data ) {
		return false;
	}
	const parts = Array.isArray( answer.data.parts ) ? answer.data.parts : [];
	const id = Number( answer.data.id ) || 0;
	if ( id < 1 || ! parts.some( ( p ) => p && 'session-banner' === p.kind ) ) {
		return false;
	}
	Promise.resolve(
		ctx.ask( [
			{
				id: 'seen',
				resource: 'sessions',
				op: 'notices_seen',
				args: { id, names: [ 'signed' ], request_id: requestId() },
			},
		] )
	).catch( () => null );
	return true;
}
