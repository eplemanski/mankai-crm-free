/**
 * The one place the app talks to scripts the page already loads (CONTRACT.md section 4): the toast,
 * the confirm dialog, the unsaved-changes guard, and, only while a reused list script is on the page,
 * the event those scripts get today when a list is redrawn. Each falls back quietly when its script is
 * not on the page.
 */

import { hostedScripts } from './hosted.js';

/**
 * Binds the unsaved-changes guard (cp-portal-unsaved-guard.js, on every staff page) to what a screen
 * drew with its attributes (data-cp-unsaved-guard): the guard binds them at load, before a screen has
 * drawn them. An element bound before is left as it is.
 */
export function guardUnsaved() {
	const guard = window.mankaiPortalUnsavedGuard;
	if ( guard && 'function' === typeof guard.autoInit ) {
		guard.autoInit();
	}
}

/**
 * Tells the unsaved-changes guard that what a guarded element holds was saved.
 *
 * @param {Element} el The guarded element.
 */
export function markSaved( el ) {
	const guard = window.mankaiPortalUnsavedGuard;
	if ( guard && 'function' === typeof guard.saved ) {
		guard.saved( el );
	}
}

/**
 * Reused list scripts that listen for cp:live-swap, by the ready flag each sets on window.
 * column-filter.js forgets its open panel on it.
 */
const LISTENERS = [ 'mankaiColumnFilterReady' ];

/**
 * Shows a toast.
 *
 * @param {Object} toast { variant: 'success'|'error'|'info', title, message }.
 */
export function showToast( toast ) {
	const api = window.mankaiPortalToast;
	if ( api && 'function' === typeof api.show ) {
		api.show(
			Object.assign(
				{ durationMs: 'error' === toast.variant ? 0 : undefined },
				toast
			)
		);
	}
}

/**
 * Asks a yes or no question in the CRM's dialog, or the browser's when the dialog is missing.
 *
 * @param {Object} question { title, message, confirmLabel, cancelLabel, danger }.
 * @return {Promise<boolean>} True for yes.
 */
export function confirmChoice( question ) {
	const dialog = window.mankaiPortalDialog;
	if ( dialog && 'function' === typeof dialog.confirm ) {
		return Promise.resolve( dialog.confirm( question ) ).then( Boolean );
	}
	return Promise.resolve(
		// eslint-disable-next-line no-alert -- the fallback when the CRM's dialog script is not on the page.
		window.confirm( question.message || question.title || '' )
	);
}

/**
 * Asks for one typed value in the CRM's dialog (cp-portal-dialog.js), as the PHP pages do.
 *
 * @param {Object} question { title, message, placeholder, value, confirmLabel, cancelLabel }.
 * @return {Promise<string|null>|null} The typed text (null when cancelled), or null when the dialog cannot ask.
 */
export function promptValue( question ) {
	const dialog = window.mankaiPortalDialog;
	return dialog && 'function' === typeof dialog.prompt
		? Promise.resolve( dialog.prompt( question ) )
		: null;
}

/**
 * Tells the person something in the CRM's dialog, with one button.
 *
 * @param {Object} message { title, message }.
 * @return {Promise<void>} Resolves when it is closed (at once when the dialog is not on the page).
 */
export function alertMessage( message ) {
	const dialog = window.mankaiPortalDialog;
	return Promise.resolve(
		dialog && 'function' === typeof dialog.alert
			? dialog.alert( message )
			: null
	).then( () => undefined );
}

/**
 * Fills the small pictures of the Files rows just drawn (files-thumbs.js, which asks for a screenful in one
 * request, is on the page when the Files screens are on).
 *
 * @param {Element} root Where the rows are.
 */
export function scanFilesThumbs( root ) {
	if ( 'function' === typeof window.mankaiFilesThumbsScan ) {
		window.mankaiFilesThumbsScan( root );
	}
}

/**
 * WordPress's own media library chooser (wp.media, loaded on the page by wp_enqueue_media()), or null
 * when it is not on the page.
 *
 * @param {Object} options wp.media's options: { title, button: { text }, multiple, library: { type } }.
 * @return {Object|null} The frame (open(), on( 'select' ), state()).
 */
export function mediaFrame( options ) {
	const wp = window.wp;
	return wp && 'function' === typeof wp.media ? wp.media( options ) : null;
}

/**
 * Sets up a client picker drawn after the page loaded (client-picker.js, reused: it fills a picker's list
 * when it starts, and one printed later only when it is first used), so its list is there before anyone
 * opens it, as on a page that printed it.
 *
 * @param {Element} root The picker (`[data-cp-client-picker]`).
 */
export function setUpClientPicker( root ) {
	const api = window.MankaiClientPicker;
	if ( root && api && 'function' === typeof api.get ) {
		api.get( root );
	}
}

/**
 * Offers Undo for a delete, in the toast cp-undo.js shows (it is on every staff page; its Undo restores
 * through its own endpoint and reloads, as on a PHP page).
 *
 * @param {Object} undo { token, label, seconds } from the delete's answer.
 * @return {boolean} Whether it was offered.
 */
export function offerUndo( undo ) {
	const api = window.mankaiUndo;
	if ( ! undo || ! undo.token || ! api || 'function' !== typeof api.offer ) {
		return false;
	}
	api.offer( undo );
	return true;
}

/**
 * Binds the unsaved-changes guard (cp-portal-unsaved-guard.js, on every staff page) to the guarded panels drawn
 * since the page loaded ([data-cp-unsaved-guard]), as it binds them at load.
 *
 * @return {boolean} Whether the guard was there.
 */
export function guardInit() {
	const guard = window.mankaiPortalUnsavedGuard;
	if ( ! guard || 'function' !== typeof guard.autoInit ) {
		return false;
	}
	guard.autoInit();
	return true;
}

/**
 * Tells a reused list script that the list was redrawn, the signal it gets today when a list
 * loads in place (cp:live-swap). Nothing is fired when no such script is on the page.
 *
 * @param {string} url The address now shown.
 * @return {boolean} Whether the signal was given.
 */
export function announceRedraw( url ) {
	if ( ! LISTENERS.some( ( flag ) => window[ flag ] ) ) {
		return false;
	}
	document.dispatchEvent(
		new CustomEvent( 'cp:live-swap', { detail: { url } } )
	);
	return true;
}

/**
 * The top bar as a page load leaves it (admin-portal-shell.js): every flyout closed, and the fit (at
 * narrow widths the trailing sections move into More and the current section stays). It ran at load for the route the page was loaded for; after the frame
 * marks another route current it runs again, as a page load of that route would have it.
 *
 * @param {Document} doc The document.
 */
export function refitTopNav( doc ) {
	// A page load starts with every flyout closed; the one the link was clicked in would stay open.
	doc.querySelectorAll( '.is-flyout-open' ).forEach( ( item ) => {
		if ( 'function' === typeof item.__cpCloseFlyout ) {
			item.__cpCloseFlyout();
		}
	} );
	const list = doc.querySelector(
		'.cp-admin-portal-shell--top-nav .cp-admin-portal-nav-list'
	);
	if ( list && 'function' === typeof list.__cpNavFit ) {
		list.__cpNavFit();
	}
}

/**
 * Loads the page again (or another address) and offers the Undo there, as cp-undo.js does after the
 * invoice actions it runs at once: cp-undo.js keeps the offer until the page has loaded.
 *
 * @param {Object} undo    The write's undo offer.
 * @param {string} address Where to go ('' for this address).
 * @return {boolean} Whether cp-undo.js took it (it then loads the page).
 */
export function offerUndoAfterReload( undo, address ) {
	const api = window.mankaiUndo;
	if ( ! undo || ! api || 'function' !== typeof api.offerAfterReload ) {
		return false;
	}
	api.offerAfterReload( undo, address || '' );
	return true;
}

/**
 * The unsaved-changes guard every staff page has (cp-portal-unsaved-guard.js), as the PHP workspace asks it.
 * bind() binds the guards declared in markup just put on the page ([data-cp-unsaved-guard]), as its
 * DOMContentLoaded does on a page load; mayLeave( el ) asks before what el is in is replaced; ask() asks the
 * guard's own question; saved( el ) tells it a form was saved in place; reset( el ) forgets what el held (a side panel
 * emptied); init( el, opts ) guards one root as a page's own script does (the editors). Without the script, nothing is
 * guarded, as on a page without it.
 */
export const unsavedGuard = {
	bind() {
		const api = window.mankaiPortalUnsavedGuard;
		if ( api && 'function' === typeof api.autoInit ) {
			api.autoInit();
		}
	},
	mayLeave( el ) {
		const api = window.mankaiPortalUnsavedGuard;
		return api && el && 'function' === typeof api.confirmLeave
			? Promise.resolve( api.confirmLeave( el ) ).then( Boolean )
			: Promise.resolve( true );
	},
	/**
	 * Whether any guard on the page has unsaved changes (what the page's own guards would ask about), read without
	 * asking anything.
	 *
	 * @return {boolean} True when one has.
	 */
	anyDirty() {
		return [ ...document.querySelectorAll( '[data-cp-guard-bound]' ) ].some(
			( el ) => el.cpUnsavedGuardApi && el.cpUnsavedGuardApi.isDirty()
		);
	},
	ask() {
		const api = window.mankaiPortalUnsavedGuard;
		return api && 'function' === typeof api.ask
			? Promise.resolve( api.ask() ).then( Boolean )
			: Promise.resolve( true );
	},
	/**
	 * Tells the guard a form was saved in place, so what it holds now is the unchanged state.
	 *
	 * @param {Element} el The form.
	 */
	saved( el ) {
		const api = window.mankaiPortalUnsavedGuard;
		if ( api && el && 'function' === typeof api.saved ) {
			api.saved( el );
		}
	},
	/**
	 * Starts a guard on an element by hand, as an editor's own script does (mankaiPortalUnsavedGuard.init()), for a root the
	 * server does not mark with [data-cp-unsaved-guard].
	 *
	 * @param {Element} el   The root.
	 * @param {Object}  opts The guard's options (exitSelector, saveSelector, ...).
	 * @return {Object|null} The guard (markDirty(), markClean(), disable()), or null when the script is not on the page.
	 */
	init( el, opts ) {
		const api = window.mankaiPortalUnsavedGuard;
		return api && 'function' === typeof api.init
			? api.init( Object.assign( { root: el }, opts ) )
			: null;
	},
	/**
	 * Starts the guards a screen has just drawn ([data-cp-unsaved-guard] in or on el), as a page load binds the
	 * ones PHP printed. A guard already bound is left as it is.
	 *
	 * @param {Element} el The screen's element (its page, its pane).
	 */
	start( el ) {
		if ( el && el.isConnected ) {
			this.bind();
		}
	},
	/**
	 * Stops the guards in or on an element that leaves the page for good: each stops asking and its listeners on
	 * the document and the window go (the guard's release()), as a page load that leaves drops them. Stopping
	 * twice does nothing more.
	 *
	 * @param {Element} el The element.
	 */
	stop( el ) {
		if ( ! el ) {
			return;
		}
		[ el, ...el.querySelectorAll( '[data-cp-guard-bound]' ) ]
			.filter( ( root ) => root.cpUnsavedGuardApi )
			.forEach( ( root ) => {
				const api = root.cpUnsavedGuardApi;
				delete root.cpUnsavedGuardApi;
				root.removeAttribute( 'data-cp-guard-bound' );
				if ( 'function' === typeof api.release ) {
					api.release();
				} else {
					api.disable();
				}
			} );
	},
	reset( el ) {
		const api = window.mankaiPortalUnsavedGuard;
		if ( api && el && 'function' === typeof api.reset ) {
			api.reset( el );
		}
	},
};

/**
 * Page scripts that bind to a page's own elements when it loads (settings.js's page parts, the watermark studio,
 * the Thank-you reward cards): each registers its start on window.mankaiPageScripts, and a page load starts it once.
 * A page the browser draws starts them after drawing, and stops them before it goes, as a page load and the
 * next one would. Each start finds its own markup or does nothing.
 */
export const pageScripts = {
	/**
	 * Starts every registered page script on the page as it now is.
	 *
	 * @return {Function} Stops what was started (the listeners they put on the document and the window, their
	 *                    observers).
	 */
	start() {
		const all = window.mankaiPageScripts || {};
		const stops = Object.keys( all )
			.map( ( name ) =>
				'function' === typeof all[ name ] ? all[ name ]() : null
			)
			.filter( ( stop ) => 'function' === typeof stop );
		return () => stops.splice( 0 ).forEach( ( stop ) => stop() );
	},
};

/**
 * Asks for a line of text in the CRM's dialog (cp-portal-dialog.js prompt()), as the PHP workspace asks
 * for a problem note.
 *
 * @param {Object} question { title, message, placeholder, confirmLabel, cancelLabel }.
 * @return {Promise<string|null>} The text, or null when the person said no (or the dialog is missing).
 */
export function promptText( question ) {
	const dialog = window.mankaiPortalDialog;
	if ( ! dialog || 'function' !== typeof dialog.prompt ) {
		return Promise.resolve( null );
	}
	return Promise.resolve( dialog.prompt( question ) ).then( ( note ) =>
		null === note || undefined === note || false === note
			? null
			: String( note )
	);
}

/**
 * Sets up the client pickers in markup a page load printed (client-picker.js does this for the page's own
 * pickers when the document is ready; a picker that arrives later sets itself up when first used).
 *
 * @param {Element} el What holds them.
 */
export function setUpPickers( el ) {
	const api = window.MankaiClientPicker;
	if ( ! api || 'function' !== typeof api.get ) {
		return;
	}
	el.querySelectorAll( '[data-cp-client-picker]' ).forEach( ( root ) =>
		api.get( root )
	);
}

/**
 * The CRM's loading flower, as the loader script keeps it once the page has loaded (mankai-loader), for a
 * pane that waits (cp-workspace.js paneLoader()).
 *
 * @return {string} Its markup, or '' without the script.
 */
export function loaderLogo() {
	const api = window.mankaiLoaderApi;
	return api && 'function' === typeof api.logo
		? String( api.logo() || '' )
		: '';
}

/**
 * The Calendar's own scripts, hosted as they are (src/app/screens/calendar.php): the calendar (cp-cal-page.js, started
 * and stopped by cp-cal-page-host.js), the command bar's script (shell-command-bar.js) and the expanding search
 * (cp-hub-expand-search.js), each loaded on every app page load. Without them nothing starts, as on a page without
 * them.
 */
export const calendarScripts = {
	/**
	 * Starts the calendar on its markup, just put in the page.
	 *
	 * @param {Object}   data           What the PHP page gives it as window.mankaiCalPage.
	 * @param {Function} replaceAddress How it changes the address without a visit.
	 * @return {boolean} Whether it started.
	 */
	start( data, replaceAddress ) {
		const host = window.MankaiCalPageHost;
		if ( ! host || 'function' !== typeof host.start ) {
			return false;
		}
		host.start( data, { app: true, replaceAddress } );
		return true;
	},
	/** Stops the calendar: its listeners, timers and globals go. */
	stop() {
		const host = window.MankaiCalPageHost;
		if ( host && 'function' === typeof host.stop ) {
			host.stop();
		}
	},
	/**
	 * Binds a command bar the screen put in the page, as its script binds a PHP bar where it is printed.
	 *
	 * @param {Element} bar The bar.
	 * @return {Function} Unbinds it.
	 */
	bindBar( bar ) {
		const bind = window.mankaiShellCommandBarBind;
		return 'function' === typeof bind ? bind( bar ) : () => {};
	},
	/**
	 * Binds the bar's expanding search, as cp-hub-expand-search.js binds a PHP bar at DOMContentLoaded (it binds
	 * only elements of that bar, which go with it).
	 *
	 * @param {Element} bar The bar.
	 */
	bindSearch( bar ) {
		if ( 'function' === typeof window.mankaiHubExpandSearchBind ) {
			window.mankaiHubExpandSearchBind( bar );
		}
	},
	/**
	 * Whether list-memory.js keeps the Calendar's view on this page (it does on a page loaded on the Calendar).
	 *
	 * @return {boolean} True when it does.
	 */
	viewRemembered() {
		const cfg = window.mankaiListMemoryCfg;
		return Boolean( cfg && cfg.calendar );
	},
	/**
	 * What the running calendar holds, for the proofs: listeners on the document and the window, and timers.
	 *
	 * @return {{listeners: number, timers: number}} The counts.
	 */
	counts() {
		const host = window.MankaiCalPageHost;
		return host && 'function' === typeof host.counts
			? host.counts()
			: { listeners: 0, timers: 0 };
	},
};

/**
 * Fits the quote and invoice sheets in el to the room they now have (invoice-sheet-frame.js measure(), on every
 * page that shows a sheet). Its own observer watches each sheet's stage; this is for what it cannot see, a
 * stage measured before the page around it settled (an in-place visit from a longer page whose scrollbar then
 * went away).
 *
 * @param {Element} el What holds the sheets.
 */
export function refitSheets( el ) {
	const api = window.mankaiInvoiceSheetFrame;
	if ( ! api || 'function' !== typeof api.measure || ! el ) {
		return;
	}
	el.querySelectorAll( 'iframe[data-cp-invoice-sheet-frame]' ).forEach(
		( frame ) => api.measure( frame )
	);
}

/**
 * The shared client picker's script (assets/js/client-picker.js, window.MankaiClientPicker: setRows, wait,
 * setState, clear, focus), for a screen that answers a remote picker's searches itself.
 *
 * @return {Object|null} Its API, or null when it is not on the page.
 */
export function clientPickerApi() {
	const api = window.MankaiClientPicker;
	return api && 'function' === typeof api.setRows ? api : null;
}

/** What takes the running scripts off the update list again (shell/hosted.js). */
let forgetStop = () => {};

/**
 * Messages' own scripts, hosted as they are (src/app/screens/conversations.php): the workspace and the reply drafts
 * (cp-conv-staff-workspace.js, cp-conv-draft.js), started and stopped by cp-conv-page-host.js, each loaded on every app
 * page load. Without it nothing starts, as on a page without the scripts.
 */
export const conversationScripts = {
	/**
	 * Starts the scripts on the markup just put in the page.
	 *
	 * @param {Object}   poll     What the PHP page gives the poller as window.mankaiConversationPoll (the `page` answer's `poll`).
	 * @param {Function} navigate How a script goes to another address (in place when it can).
	 * @return {boolean} Whether they started.
	 */
	start( poll, navigate ) {
		const host = window.MankaiConvPageHost;
		if ( ! host || 'function' !== typeof host.start ) {
			return false;
		}
		host.start( poll, { app: true, navigate } );
		// An update that finds this tab on an old build stops them through the same stop (shell/hosted.js).
		forgetStop();
		forgetStop = hostedScripts.add( () => conversationScripts.stop() );
		return true;
	},
	/** Stops them: their listeners, timers, poller and pop-ups go. */
	stop() {
		forgetStop();
		forgetStop = () => {};
		const host = window.MankaiConvPageHost;
		if ( host && 'function' === typeof host.stop ) {
			host.stop();
		}
	},
	/**
	 * What the running scripts hold, for the proofs: listeners on the document and the window, and timers.
	 *
	 * @return {{listeners: number, timers: number}} The counts.
	 */
	counts() {
		const host = window.MankaiConvPageHost;
		return host && 'function' === typeof host.counts
			? host.counts()
			: { listeners: 0, timers: 0 };
	},
};
