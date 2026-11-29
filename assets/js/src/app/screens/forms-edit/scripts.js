/**
 * The form builder's own scripts, loaded with the page (assets/js/forms-builder.js, its guard, and the scripts paid
 * modules add): started on the markup this screen drew, with the data the resource answered, and stopped when the
 * person leaves. The one place the screen touches their globals (CONTRACT.md section 4).
 */
import { unsavedGuard } from '../../shell/legacy.js';

/**
 * Starts the builder on the page this screen drew.
 *
 * @param {Element} app    `#cp-fb-app`.
 * @param {Object}  config The builder's data (what the PHP page prints as window.MANKAI_FB_CONFIG).
 * @param {Object}  hooks  { save( form, config ) }: the save through the data door.
 * @return {{stop: Function}|null} Null when the builder's script is not on the page.
 */
export function startBuilder( app, config, hooks ) {
	const start = window.mankaiFormBuilderStart;
	if ( 'function' !== typeof start ) {
		return null;
	}
	// In the order the PHP page runs them: the guard binds the attributes at load, the builder starts, then the
	// builder's guard script notes the form as it stands.
	unsavedGuard.start( app );
	const builder = start( config, hooks );
	if ( 'function' === typeof window.mankaiFbGuardStart ) {
		window.mankaiFbGuardStart( app, config );
	}
	return {
		stop() {
			builder.stop();
			unsavedGuard.stop( app );
		},
	};
}
