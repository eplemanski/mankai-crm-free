/**
 * The page's Heartbeat (CONTRACT.md section 3): fresh nonces, and the build this page was printed with.
 */
import { hostedScripts } from './hosted.js';

/**
 * WordPress's Heartbeat keeps the page's nonces fresh: PHP adds the app's (`mankai_app`: { nonce,
 * restNonce, user }) to the answer through wp_refresh_nonces, and core's own REST nonce comes as
 * rest_nonce. A tick naming another person reloads (api.refresh()).
 *
 * @param {Object}   deps
 * @param {Function} deps.jq     jQuery (Heartbeat's events are jQuery events); nothing happens without it.
 * @param {Document} deps.doc    The document the events fire on.
 * @param {Object}   deps.api    The data door.
 * @param {Object}   deps.config window.mankaiApp (the version and build the beats name).
 * @param {Object}   deps.hosted The hosted scripts' stops (shell/hosted.js).
 */
export function keepNoncesFresh( {
	jq,
	doc,
	api,
	config,
	hosted = hostedScripts,
} ) {
	if ( ! jq ) {
		return;
	}
	// Every beat names the build this page was printed with; the server answers `mankai_stale` for an old one
	// (src/app/heartbeat.php) instead of any nonce.
	jq( doc ).on( 'heartbeat-send.mankaiApp', ( event, data ) => {
		if ( data && 'object' === typeof data ) {
			data.mankai_build = {
				app: config.version || '',
				build: config.build || '',
			};
		}
	} );
	jq( doc ).on( 'heartbeat-tick.mankaiApp', ( event, data ) => {
		if ( ! data || 'object' !== typeof data ) {
			return;
		}
		if ( data.mankai_stale ) {
			// The scripts a screen hosts stop (nothing more leaves from them), then the notice the door's
			// stale_build shows, with the same unsaved-changes rule.
			hosted.stopAll();
			api.markStale();
			return;
		}
		const fresh = Object.assign( {}, data.mankai_app || {} );
		if ( ! fresh.restNonce && 'string' === typeof data.rest_nonce ) {
			fresh.restNonce = data.rest_nonce;
		}
		api.refresh( fresh );
	} );
}
