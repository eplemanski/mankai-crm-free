/**
 * The kit: shared pieces that emit today's markup and class names (KIT-CATALOG.md). This object is
 * `ctx.kit` (with `ctx.kitVersion`), for code that cannot import them; screens, free and add-on alike (they are
 * built together, CONTRACT.md section 5f), import the files directly. Who owns each behaviour on app markup is
 * written in KIT-CATALOG.md,
 * "Behaviour owners": never two owners.
 */
import { h, svg, replaceKids, swap } from '../shell/dom.js';
import { restoreNotices } from '../shell/notices.js';
import { loadScripts } from '../shell/page.js';
import { barIcon } from './icons.js';
import { pageFrame, contentWrap, releaseFrame } from './frame.js';
import { setCommandBar } from './bar-slot.js';
import { hubBar, barSpacer } from './hub-bar.js';
import { closeBar } from './close-bar.js';
import { settingsBar } from './settings-bar.js';
import { searchForm } from './search.js';
import { table, tableWrap } from './table.js';
import { cell, headCell } from './cell.js';
import { avatar } from './avatar.js';
import { pager } from './pager.js';
import { button, rowActions } from './button.js';
import { emptyState } from './empty.js';
import { errorState } from './error-state.js';
import { loadingState } from './loading.js';
import { notice } from './notice.js';
import {
	toast,
	confirm,
	prompt,
	reloadToContinue,
	undoToast,
} from './feedback.js';
import { busy, isBusy } from './busy.js';
import { popup } from './popup.js';
import { textField, fieldError } from './field.js';
import { checkbox } from './checkbox.js';
import { filterMenu } from './filter-menu.js';
import { columnFilter } from './column-filter.js';
import { dateRange } from './date-range.js';
import { personSearch } from './person-search.js';
import { serverHtml } from './server-html.js';
import {
	listOps,
	writeOp,
	keyOf,
	controlMarker,
	bindControls,
	taxTableLayout,
} from './list-screen.js';
import { listTabs, listTabsItemAttrs } from './list-tabs.js';
import { moreMenu } from './more-menu.js';
import { listFrame } from './list-frame.js';
import { listColumn } from './list-column.js';
import { barNewItem } from './bar-new.js';
import { listController } from './list-controller.js';

/*
 * Kit parts that only some screens use (CONTRACT.md section 4, "Kit parts some screens use") are not in
 * boot: a free screen imports them directly, so they land in a chunk shared by the screens that import
 * them, and an add-on screen asks for them with ctx.kit.load( name ).
 */
const LAZY = {
	workspace: () => import( './workspace.js' ),
	paneHost: () => import( './pane-host.js' ),
	sidePanel: () => import( './side-panel.js' ),
	recordRow: () => import( './record-row.js' ),
	statusPill: () => import( './status-pill.js' ),
	illustration: () => import( './illustration.js' ),
	mediaPicker: () => import( './media-picker.js' ),
	filtersDialog: () => import( './filters-dialog.js' ),
	listSelect: () => import( './list-select.js' ),
	listSelectToggle: () => import( './list-select.js' ),
	listSelectItemAttrs: () => import( './list-select.js' ),
	listSelectCheck: () => import( './list-select.js' ),
	listSelectBar: () => import( './list-select.js' ),
	choiceDialog: () => import( './choice-dialog.js' ),
	settingsNodes: () => import( './settings-nodes.js' ),
	overlayDialog: () => import( './overlay-dialog.js' ),
	deckScreen: () => import( './deck/screen.js' ),
};

/**
 * Loads a kit part that is not in boot.
 *
 * @param {string} name The part's name, a key of LAZY.
 * @return {Promise<Function>} The part.
 */
function load( name ) {
	return Object.prototype.hasOwnProperty.call( LAZY, name )
		? LAZY[ name ]().then( ( module ) => module[ name ] )
		: Promise.reject( new Error( 'No such kit part: ' + name ) );
}

/**
 * Changes when a kit function's arguments or markup change in a way an add-on screen must follow. A part only added
 * (restoreNotices and loadScripts, API 1.1) leaves it as it is.
 */
export const kitVersion = '1';

/*
 * An add-on screen built outside Mankai (src/api/kit/phone.php, mankai_api_app_module()) imports nothing from Mankai,
 * so the two shell helpers a hosted screen needs are here too: restoreNotices( doc ) puts back the admin notices an
 * earlier screen held, for a page with no heading of its own; loadScripts( doc, urls ) loads classic scripts the page
 * does not have yet, in order (absolute addresses: a script on the page is known by its full address).
 */
export const kit = Object.freeze( {
	h,
	svg,
	replaceKids,
	swap,
	barIcon,
	pageFrame,
	contentWrap,
	releaseFrame,
	setCommandBar,
	hubBar,
	barSpacer,
	closeBar,
	settingsBar,
	searchForm,
	table,
	tableWrap,
	cell,
	headCell,
	avatar,
	pager,
	button,
	rowActions,
	emptyState,
	errorState,
	loadingState,
	notice,
	toast,
	confirm,
	prompt,
	reloadToContinue,
	busy,
	isBusy,
	popup,
	textField,
	fieldError,
	checkbox,
	filterMenu,
	columnFilter,
	dateRange,
	personSearch,
	serverHtml,
	listOps,
	writeOp,
	keyOf,
	controlMarker,
	bindControls,
	taxTableLayout,
	load,
	listTabs,
	listTabsItemAttrs,
	moreMenu,
	listFrame,
	listColumn,
	barNewItem,
	undoToast,
	listController,
	restoreNotices,
	loadScripts,
} );
