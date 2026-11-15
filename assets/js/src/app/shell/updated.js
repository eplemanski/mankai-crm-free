/**
 * What a tab left open across an update does (CONTRACT.md section 3, "A tab left open across an update").
 *
 * The door of the new build has refused a request, or an answer named another build: this page's scripts belong to the
 * old release, so nothing more is drawn from the server. The person is told in plain words that Mankai was updated.
 * With nothing unsaved the page reloads by itself after a moment; with unsaved changes it stays exactly as it is, and
 * the notice has a Reload button that asks the usual unsaved-changes question first.
 */

/** A page this young that is told it is stale reloads only by the person's click: a reload loop would be worse. */
const YOUNG_MS = 20000;
/** How long the notice is read before the page reloads. */
const READ_MS = 1800;

/**
 * Makes the notice.
 *
 * @param {Object}   deps
 * @param {Function} deps.t         Words (updated_title, updated_reloading, updated_keep, updated_manual, reload).
 * @param {Function} deps.showToast Shows a toast ( { variant, title, message, actionLabel, onAction, durationMs } ).
 * @param {Function} deps.dirty     () => boolean: whether the screen on show has unsaved changes.
 * @param {Function} deps.mayLeave  () => Promise<boolean>: asks the unsaved-changes question.
 * @param {Function} deps.reload    Reloads the page.
 * @param {Function} deps.age       () => ms since this page loaded.
 * @param {Function} deps.later     ( fn, ms ) => void: runs fn after ms (setTimeout).
 * @return {{show: Function}} show() says it once.
 */
export function createUpdatedNotice( deps ) {
	let shown = false;
	let wrote = false;
	let kept = false;
	const { t, showToast } = deps;
	const keep = () => {
		kept = true;
		showToast( {
			variant: 'error',
			title: t( 'updated_title' ),
			message: t( wrote ? 'updated_unsaved' : 'updated_keep' ),
			actionLabel: t( 'reload' ),
			onAction: async () => {
				if ( await deps.mayLeave() ) {
					deps.reload();
				}
			},
			durationMs: 0,
		} );
	};
	return {
		/**
		 * Says it, once; a refused write that comes after turns a reload that was about to happen into a question.
		 *
		 * @param {Object} what { write }: the request that found the new build was a write (nothing was saved).
		 */
		show( what = {} ) {
			wrote = wrote || Boolean( what.write );
			if ( kept ) {
				return;
			}
			if ( shown ) {
				if ( wrote ) {
					keep();
				}
				return;
			}
			shown = true;
			if ( wrote || deps.dirty() ) {
				keep();
				return;
			}
			if ( deps.age() < YOUNG_MS ) {
				showToast( {
					variant: 'error',
					title: t( 'updated_title' ),
					message: t( 'updated_manual' ),
					actionLabel: t( 'reload' ),
					onAction: () => deps.reload(),
					durationMs: 0,
				} );
				return;
			}
			showToast( {
				variant: 'error',
				title: t( 'updated_title' ),
				message: t( 'updated_reloading' ),
				durationMs: 0,
			} );
			deps.later( () => {
				// Something may have been typed, or a change refused, while the notice was read.
				if ( kept ) {
					return;
				}
				if ( wrote || deps.dirty() ) {
					keep();
					return;
				}
				deps.reload();
			}, READ_MS );
		},
	};
}
