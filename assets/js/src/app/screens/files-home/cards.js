/**
 * The Files home's three cards (home-cards.php): Time to clean out?, Recent files and Folders.
 */
import { h } from '../../shell/dom.js';
import { filesIcon, filesFolder } from '../../kit/files/icons.js';
import { sentence } from '../../kit/files/parts.js';
import { thumb } from '../../kit/files/thumb.js';

/**
 * A pill link for a card's head or action.
 *
 * @param {string}  label The words.
 * @param {string}  url   Where it goes.
 * @param {boolean} blue  The card's main action.
 * @return {HTMLElement|null} The link; null without an address.
 */
function pill( label, url, blue = false ) {
	return url
		? h(
				'a',
				{
					class: [
						'cp-files-pill',
						blue ? 'cp-files-pill--blue' : '',
					],
					href: url,
				},
				label,
				filesIcon( 'chevron' )
			)
		: null;
}

/**
 * The head of a card: a solid icon circle, the title, one line about it, and a pill link on the right.
 *
 * @param {Object} head { icon, tone, title, desc, link }.
 * @return {HTMLElement} `header.cp-files-card__head`.
 */
function cardHead( head ) {
	return h(
		'header',
		{ class: 'cp-files-card__head' },
		h(
			'span',
			{ class: 'cp-files-circle cp-files-tone--' + head.tone },
			filesIcon( head.icon )
		),
		h(
			'div',
			{ class: 'cp-files-card__heading' },
			h( 'h2', { class: 'cp-files-card__title' }, head.title ),
			h( 'p', { class: 'cp-files-card__desc' }, head.desc )
		),
		head.link || null
	);
}

/**
 * The clean-out card: a question when something is left over, else a quiet "nothing to clean out".
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} home The home answer.
 * @return {HTMLElement} The card.
 */
export function cleanCard( ctx, home ) {
	const t = ctx.t;
	const clean = home.clean;
	const label = { 'aria-labelledby': 'cp-files-clean-title' };
	if ( clean.empty ) {
		return h(
			'section',
			{ class: 'cp-files-card cp-files-clean', ...label },
			h(
				'span',
				{ class: 'cp-files-circle cp-files-tone--green' },
				filesIcon( 'check' )
			),
			h(
				'h2',
				{ class: 'cp-files-clean__title', id: 'cp-files-clean-title' },
				t( 'clean_none' )
			),
			h( 'p', { class: 'cp-files-clean__text' }, t( 'clean_none_say' ) )
		);
	}
	return h(
		'section',
		{ class: 'cp-files-card cp-files-clean', ...label },
		h(
			'span',
			{ class: 'cp-files-circle cp-files-tone--amber' },
			filesIcon( 'sparkle' )
		),
		h(
			'h2',
			{ class: 'cp-files-clean__title', id: 'cp-files-clean-title' },
			t( 'clean_title' )
		),
		h( 'p', { class: 'cp-files-clean__text' }, sentence( clean.parts ) ),
		h(
			'div',
			{ class: 'cp-files-clean__go' },
			pill( t( 'review' ), home.clean_url, true )
		)
	);
}

/**
 * One upload's row: its small pictures, what it holds, the folder and its area, the size, and when.
 *
 * @param {Object} row One entry of the home's `recent`.
 * @return {HTMLElement} `tr`.
 */
function recentRow( row ) {
	const many = row.thumbs.length > 1;
	const folder = row.where.url ? 'a' : 'span';
	return h(
		'tr',
		null,
		h(
			'td',
			null,
			h(
				'span',
				{ class: 'cp-files-file' },
				h(
					'span',
					{
						class: [
							'cp-files-stack',
							many ? 'cp-files-stack--many' : '',
						],
					},
					row.thumbs.map( ( item ) => thumb( item ) )
				),
				h(
					'span',
					{ class: 'cp-files-file__text' },
					h( 'span', { class: 'cp-files-file__name' }, row.title ),
					h( 'span', { class: 'cp-files-file__sub' }, row.sub )
				)
			)
		),
		h(
			'td',
			null,
			h(
				'span',
				{ class: 'cp-files-where' },
				h(
					folder,
					{
						class: 'cp-files-where__folder',
						href: row.where.url || null,
					},
					row.where.name
				),
				h(
					'span',
					{ class: 'cp-files-where__area' },
					h( 'i', {
						class: 'cp-files-dot cp-files-tone--' + row.area.key,
					} ),
					row.area.label
				)
			)
		),
		h( 'td', { class: 'is-num cp-files-strong' }, row.size ),
		h(
			'td',
			null,
			h(
				'time',
				{
					class: 'cp-files-where',
					datetime: row.when.raw,
					title: row.when.text,
				},
				h( 'span', null, row.when.day ),
				h( 'span', { class: 'cp-files-where__area' }, row.when.time )
			)
		)
	);
}

/**
 * Recent files: what was added lately, one line per upload.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} home The home answer.
 * @return {HTMLElement} The card.
 */
export function recentCard( ctx, home ) {
	const t = ctx.t;
	const head = cardHead( {
		icon: 'clock',
		tone: 'blue',
		title: t( 'recent_title' ),
		desc: t( 'recent_desc' ),
		link: pill( t( 'all_files' ), home.all_url ),
	} );
	if ( ! home.recent.length ) {
		return h(
			'section',
			{ class: 'cp-files-card cp-files-recent' },
			head,
			h( 'p', { class: 'cp-files-empty' }, t( 'recent_empty' ) )
		);
	}
	return h(
		'section',
		{ class: 'cp-files-card cp-files-recent' },
		head,
		h(
			'table',
			{ class: 'cp-files-flat' },
			h(
				'thead',
				null,
				h(
					'tr',
					null,
					h( 'th', { scope: 'col' }, t( 'col_files' ) ),
					h( 'th', { scope: 'col' }, t( 'col_in' ) ),
					h(
						'th',
						{ scope: 'col', class: 'is-num' },
						t( 'col_size' )
					),
					h( 'th', { scope: 'col' }, t( 'col_added' ) )
				)
			),
			h(
				'tbody',
				{ 'data-cp-files-fit': 'rows' },
				home.recent.map( recentRow )
			)
		)
	);
}

/**
 * One folder line: a solid folder, the name, what it holds, the size.
 *
 * @param {Object} line One entry of `areas` or `biggest`.
 * @return {HTMLElement} `li`.
 */
function folderLine( line ) {
	const link = Boolean( line.url );
	return h(
		'li',
		null,
		h(
			link ? 'a' : 'span',
			{ class: 'cp-files-row', href: line.url || null },
			filesFolder( line.area ),
			h(
				'span',
				{ class: 'cp-files-row__main' },
				h( 'span', { class: 'cp-files-row__title' }, line.name ),
				h(
					'span',
					{ class: 'cp-files-row__sub' },
					line.count,
					line.detail
						? h(
								'span',
								{ class: 'cp-files-narrow-hide' },
								' · ' + line.detail
							)
						: null
				)
			),
			h( 'span', { class: 'cp-files-row__size' }, line.size ),
			link ? filesIcon( 'chevron' ) : null
		)
	);
}

/**
 * Folders: the four areas with what they hold and their size, then the biggest folders right now.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} home The home answer.
 * @return {HTMLElement} The card.
 */
export function foldersCard( ctx, home ) {
	const t = ctx.t;
	const folders = home.folders;
	const kids = [
		cardHead( {
			icon: 'folder',
			tone: 'teal',
			title: t( 'folders_title' ),
			desc: t( 'folders_desc' ),
		} ),
		h(
			'ul',
			{ class: 'cp-files-rows', 'data-cp-files-fit': 'areas' },
			folders.areas.map( folderLine )
		),
	];
	if ( folders.biggest.length ) {
		kids.push(
			h(
				'p',
				{ class: 'cp-files-label', 'data-cp-files-fit': 'label' },
				t( 'biggest' )
			),
			h(
				'ul',
				{
					class: 'cp-files-rows cp-files-rows--biggest',
					'data-cp-files-fit': 'biggest',
				},
				folders.biggest.map( folderLine )
			)
		);
	}
	if ( folders.note ) {
		kids.push(
			h(
				'p',
				{ class: 'cp-files-note', 'data-cp-files-fit': 'note' },
				folders.note + ' ',
				h(
					'a',
					{ class: 'cp-files-note__link', href: home.clean_url },
					t( 'see_clean' )
				)
			)
		);
	}
	return h( 'section', { class: 'cp-files-card cp-files-folders' }, kids );
}
