<?php
/**
 * The browser globals: the scripts on every staff page that an add-on's own script may call, so its sheets, dialogs,
 * toasts and loading screen are Mankai's own. Kept by the same rules as an ability (the name and each method's shape
 * stay within a major version).
 *
 * Documentation only: nothing here runs on a request. tools/api-docs.php writes the "Browser globals" part of
 * docs/api/kit.md from this list.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every browser global: window name => what it is and its methods (name => call and meaning).
 *
 * @return array<string,array{what:string,methods:array<string,string>}>
 */
function mankai_api_browser_globals() {
	return array(
		'mankaiAdminPortalSheet' => array(
			'what'    => 'The staff app\'s bottom sheets and side panels (any element with the sheet markup).',
			'methods' => array(
				'open'     => 'open( id ): show the sheet with that element id.',
				'close'    => 'close( id ): hide it.',
				'closeAll' => 'closeAll(): hide every open sheet.',
				'swipe'    => 'swipe( parts ): let a swipe down close a panel on a phone (parts.panel, and parts.isOpen if it has its own test).',
			),
		),
		'mankaiPortalDialog'     => array(
			'what'    => 'Mankai\'s own confirm, alert and prompt boxes, in place of the browser\'s.',
			'methods' => array(
				'confirm'           => 'confirm( options ): answers a Promise of true or false.',
				'alert'             => 'alert( options ): answers a Promise once closed.',
				'prompt'            => 'prompt( options ): answers a Promise of the text typed, or null.',
				'showCopyLinkModal' => 'showCopyLinkModal( url, options ): a box showing a link with a Copy button; answers a Promise once closed.',
			),
		),
		'mankaiPortalToast'      => array(
			'what'    => 'The short notes at the edge of the screen.',
			'methods' => array(
				'show'               => 'show( options ): show a note (options.title, options.message, options.variant).',
				'dismiss'            => 'dismiss( el ): take a shown note away.',
				'showError'          => 'showError( status, responseData, customMessage ): a failed request\'s note, in Mankai\'s words.',
				'setDefaultDuration' => 'setDefaultDuration( ms ): how long notes stay.',
				'classifyError'      => 'classifyError( status, responseData ): which kind of failure it was (see ERROR_TAXONOMY).',
			),
		),
		'mankaiLoaderApi'        => array(
			'what'    => 'The full-screen loading screen with the studio\'s logo.',
			'methods' => array(
				'show' => 'show( reason ): show it while the reason stands.',
				'hide' => 'hide( reason ): drop the reason; it hides once none is left.',
				'logo' => 'logo(): answers the markup of a small copy of its logo mark, for a pane that waits.',
			),
		),
	);
}
