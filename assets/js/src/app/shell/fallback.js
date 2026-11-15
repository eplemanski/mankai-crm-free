/**
 * What a page shows when its first screen cannot start (its chunk did not load, or its first answer failed and it
 * drew nothing). A route that still has its PHP page reloads to it (`mankai_app=0`, CONTRACT.md section 1). A
 * retired route has none (src/app/retired.php, mankaiApp.retired): its mount shows a card in the "Page not found"
 * card's markup and classes, with the plain reason and a Reload button.
 */

/**
 * The card: a title, the reason and a Reload button, as the server's mankai_app_fallback_card() prints it.
 *
 * @param {Document} doc      The document.
 * @param {Object}   words    { title, text, reload }.
 * @param {Function} onReload Reloads the page.
 * @return {Element} The card.
 */
export function fallbackCard( doc, words, onReload ) {
	const el = ( tag, className, text ) => {
		const node = doc.createElement( tag );
		node.className = className;
		if ( undefined !== text ) {
			node.textContent = text;
		}
		return node;
	};
	const card = el( 'div', 'cp-ap-portal-404 cp-app-fallback' );
	const head = el( 'div', 'crm-page-head crm-page-head--stack' );
	head.appendChild( el( 'h1', 'crm-page-head__title', words.title ) );
	const body = el( 'div', 'crm-empty cp-ap-portal-404__empty' );
	body.setAttribute( 'role', 'alert' );
	body.appendChild( el( 'p', 'crm-empty__text', words.text ) );
	const button = el(
		'button',
		'crm-btn crm-btn--primary cp-ap-portal-404__cta',
		words.reload
	);
	button.setAttribute( 'type', 'button' );
	button.addEventListener( 'click', () => onReload() );
	body.appendChild( button );
	card.appendChild( head );
	card.appendChild( body );
	return card;
}

/**
 * Gives up on the first screen: back to the PHP page, or, for a retired route, the card in the mount.
 *
 * @param {Object}   deps
 * @param {Object}   deps.config window.mankaiApp.
 * @param {Element}  deps.mount  The mount.
 * @param {Window}   deps.win    The window.
 * @param {Function} deps.t      The shell's words.
 * @return {string} 'php' when the page goes to the PHP page, 'card' when the card is shown, '' when nothing is done.
 */
export function giveUp( { config, mount, win, t } ) {
	const retired = Array.isArray( config.retired ) ? config.retired : [];
	if ( retired.includes( config.route ) ) {
		// Where a screen draws its content: inside the shell's wrap, after its banners (CONTRACT.md section 1).
		const wrap = mount.querySelector( ':scope > .cp-admin-wrap' ) || mount;
		wrap.appendChild(
			fallbackCard(
				win.document,
				{
					title: t( 'load_failed' ),
					text: t( 'load_failed_text' ),
					reload: t( 'reload' ),
				},
				() => win.location.reload()
			)
		);
		win.document.body.classList.add( 'cp-ap-portal-is-404' );
		mount.setAttribute( 'data-mankai-app-state', 'error' );
		return 'card';
	}
	const url = new URL( win.location.href );
	if ( '0' === url.searchParams.get( 'mankai_app' ) ) {
		return '';
	}
	url.searchParams.set( 'mankai_app', '0' );
	win.location.replace( url.href );
	return 'php';
}
