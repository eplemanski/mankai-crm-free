/**
 * A write on the open session (the resource's notes, deliver and workflow), with the version its view was drawn
 * with, through the workspace, which draws the rail and the view again from the same answer.
 */
import { toast } from '../../kit/feedback.js';

/**
 * Runs a write on the open session and says how it went.
 *
 * @param {Object}  ctx     The screen's context.
 * @param {Object}  ws      The workspace.
 * @param {string}  op      The write.
 * @param {Object}  args    Its own arguments.
 * @param {Element} control The button pressed.
 * @param {string}  title   The error toast's title (default: the screen's `error`).
 * @return {Promise<Object|null>} The write's answer.
 */
export async function runOnSession( ctx, ws, op, args, control, title ) {
	const record = ws.record();
	const answer = await ws.write(
		op,
		Object.assign( { id: record.id, version: record.version }, args ),
		{ control }
	);
	if ( answer && ! answer.ok ) {
		toast( {
			variant: 'error',
			title: title || ctx.t( 'error' ),
			message: answer.error.message || ctx.t( 'network_error' ),
		} );
	}
	return answer;
}
