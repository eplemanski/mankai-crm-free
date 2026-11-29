/**
 * Document template body editor (TipTap).
 * Bundled to assets/js/cp-doc-tiptap-editor.js via assets/build/bundle-doc-tiptap.mjs.
 */
import { Editor, Extension, Node, mergeAttributes } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import BubbleMenu from '@tiptap/extension-bubble-menu';
import { Plugin, PluginKey, NodeSelection } from '@tiptap/pm/state';
import { Decoration, DecorationSet } from '@tiptap/pm/view';

/** Second bubble menu (images) needs a distinct extension name + plugin key. */
const ImageBubbleMenu = BubbleMenu.extend( {
	name: 'cpDocImageBubbleMenu',
} );

const ALIGN_CLASSES = [ 'alignleft', 'alignright', 'aligncenter', 'alignnone' ];

/**
 * @param {string|null|undefined} className
 * @param {string} align
 * @returns {string}
 */
function withAlignClass( className, align ) {
	const parts = String( className || '' )
		.split( /\s+/ )
		.filter( ( c ) => c && ! ALIGN_CLASSES.includes( c ) );
	const next = ALIGN_CLASSES.includes( align ) ? align : 'alignnone';
	parts.push( next );
	return parts.join( ' ' ).trim();
}

/**
 * @param {string|null|undefined} className
 * @returns {string}
 */
function readAlignClass( className ) {
	const parts = String( className || '' ).split( /\s+/ );
	for ( let i = 0; i < ALIGN_CLASSES.length; i++ ) {
		if ( parts.includes( ALIGN_CLASSES[ i ] ) ) {
			return ALIGN_CLASSES[ i ];
		}
	}
	return 'alignnone';
}

/**
 * Image node: WP align classes, width, resize handles, selection chrome.
 */
const DocImage = Image.extend( {
	selectable: true,
	draggable: true,

	addAttributes() {
		return {
			...this.parent?.(),
			class: {
				default: 'alignnone size-large',
				parseHTML: ( element ) => element.getAttribute( 'class' ),
				renderHTML: ( attributes ) => {
					if ( ! attributes.class ) {
						return {};
					}
					return { class: attributes.class };
				},
			},
			width: {
				default: null,
				parseHTML: ( element ) => {
					const attr = element.getAttribute( 'width' );
					if ( attr && /^\d+$/.test( attr ) ) {
						return parseInt( attr, 10 );
					}
					const styleW =
						element.style && element.style.width
							? String( element.style.width )
							: '';
					const px = styleW.match( /^(\d+(?:\.\d+)?)px$/ );
					if ( px ) {
						return Math.round( parseFloat( px[ 1 ] ) );
					}
					const pct = styleW.match( /^(\d+(?:\.\d+)?)%$/ );
					if ( pct ) {
						return (
							String( Math.round( parseFloat( pct[ 1 ] ) ) ) + '%'
						);
					}
					return null;
				},
				renderHTML: ( attributes ) => {
					if ( attributes.width == null || attributes.width === '' ) {
						return {};
					}
					const w = attributes.width;
					const isPct =
						typeof w === 'string' && String( w ).endsWith( '%' );
					const style = isPct
						? 'width:' + w + ';height:auto;'
						: 'width:' + String( w ) + 'px;height:auto;';
					const out = { style };
					if ( ! isPct ) {
						out.width = String( w );
					}
					return out;
				},
			},
		};
	},

	addCommands() {
		return {
			...this.parent?.(),
			setImageAlign:
				( align ) =>
				( { tr, state, dispatch } ) => {
					const { selection } = state;
					const node = selection.node;
					if ( ! node || node.type.name !== this.name ) {
						return false;
					}
					if ( dispatch ) {
						const next = {
							...node.attrs,
							class: withAlignClass( node.attrs.class, align ),
						};
						/* Sensible wrap width when floating without an explicit size. */
						if (
							( align === 'alignleft' ||
								align === 'alignright' ) &&
							( next.width == null || next.width === '' )
						) {
							next.width = '40%';
						}
						if (
							align === 'alignnone' &&
							( next.width === '40%' || next.width === 40 )
						) {
							next.width = null;
						}
						tr.setNodeMarkup( selection.from, undefined, next );
						dispatch( tr );
					}
					return true;
				},
			setImageWidth:
				( width ) =>
				( { tr, state, dispatch } ) => {
					const { selection } = state;
					const node = selection.node;
					if ( ! node || node.type.name !== this.name ) {
						return false;
					}
					if ( dispatch ) {
						tr.setNodeMarkup( selection.from, undefined, {
							...node.attrs,
							width,
						} );
						dispatch( tr );
					}
					return true;
				},
		};
	},

	addNodeView() {
		return ( { node: initialNode, editor, getPos } ) => {
			let node = initialNode;
			const dom = document.createElement( 'div' );
			dom.className = 'cp-doc-tiptap-img';
			dom.setAttribute( 'data-cp-tiptap-img', '1' );

			const img = document.createElement( 'img' );
			img.src = node.attrs.src || '';
			img.alt = node.attrs.alt || '';
			if ( node.attrs.title ) {
				img.title = node.attrs.title;
			}
			img.loading = 'lazy';
			img.draggable = false;

			const grip = document.createElement( 'span' );
			grip.className = 'cp-doc-tiptap-img__drag';
			grip.setAttribute( 'contenteditable', 'false' );
			grip.setAttribute( 'draggable', 'true' );
			grip.setAttribute( 'aria-hidden', 'true' );
			grip.title = 'Drag to move';
			grip.innerHTML =
				'<svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor" aria-hidden="true"><circle cx="9" cy="7" r="1.5"/><circle cx="15" cy="7" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="17" r="1.5"/><circle cx="15" cy="17" r="1.5"/></svg>';

			const handle = document.createElement( 'span' );
			handle.className = 'cp-doc-tiptap-img__handle';
			handle.setAttribute( 'aria-hidden', 'true' );
			handle.title = 'Drag to resize';

			const applyAttrs = ( current ) => {
				const align = readAlignClass( current.attrs.class );
				const selected =
					editor.isActive( 'image' ) &&
					typeof getPos === 'function' &&
					editor.state.selection.from === getPos();
				const wraps = align === 'alignleft' || align === 'alignright';
				dom.className =
					'cp-doc-tiptap-img cp-doc-tiptap-img--' +
					align +
					( selected ? ' is-selected' : '' ) +
					( wraps ? ' is-wrap' : ' is-block' );
				img.className = current.attrs.class || '';
				img.src = current.attrs.src || '';
				img.alt = current.attrs.alt || '';
				/* Width belongs on the wrapper so float + text-wrap use the right box. */
				const w = current.attrs.width;
				if ( w == null || w === '' ) {
					dom.style.width = wraps ? '40%' : '';
					img.removeAttribute( 'width' );
				} else if ( typeof w === 'string' && w.endsWith( '%' ) ) {
					dom.style.width = w;
					img.removeAttribute( 'width' );
				} else {
					dom.style.width = String( w ) + 'px';
					img.setAttribute( 'width', String( w ) );
				}
				img.style.width = '100%';
				img.style.height = 'auto';
				img.style.float = 'none';
			};

			applyAttrs( node );
			dom.appendChild( grip );
			dom.appendChild( img );
			dom.appendChild( handle );

			let resizing = false;

			const selectSelf = () => {
				const pos = typeof getPos === 'function' ? getPos() : null;
				if ( typeof pos === 'number' ) {
					editor.commands.setNodeSelection( pos );
				}
			};

			const onGripDragStart = ( event ) => {
				if ( ! editor.isEditable ) {
					event.preventDefault();
					return;
				}
				const pos = typeof getPos === 'function' ? getPos() : null;
				if ( typeof pos !== 'number' ) {
					event.preventDefault();
					return;
				}
				const { view } = editor;
				const selection = NodeSelection.create( view.state.doc, pos );
				view.dispatch( view.state.tr.setSelection( selection ) );
				view.dragging = { slice: selection.content(), move: true };
				if ( event.dataTransfer ) {
					event.dataTransfer.effectAllowed = 'move';
					try {
						event.dataTransfer.setData( 'text/plain', ' ' );
						event.dataTransfer.setDragImage(
							img,
							Math.min( 40, img.clientWidth / 2 ),
							20
						);
					} catch ( err ) {
						/* ignore setDragImage failures in some browsers */
					}
				}
				dom.classList.add( 'is-dragging' );
			};

			const onGripDragEnd = () => {
				editor.view.dragging = null;
				dom.classList.remove( 'is-dragging' );
			};

			const onPointerDown = ( event ) => {
				if ( ! editor.isEditable ) {
					return;
				}
				event.preventDefault();
				event.stopPropagation();
				selectSelf();
				resizing = true;
				const startX = event.clientX;
				const startWidth = dom.getBoundingClientRect().width;
				const parentWidth = dom.parentElement
					? dom.parentElement.getBoundingClientRect().width
					: startWidth;
				const align = readAlignClass( node.attrs.class );
				const growLeft = align === 'alignright';

				const onMove = ( ev ) => {
					if ( ! resizing ) {
						return;
					}
					const delta = growLeft
						? startX - ev.clientX
						: ev.clientX - startX;
					let next = Math.round( startWidth + delta );
					const min = 80;
					const max = Math.max( min, Math.round( parentWidth ) );
					next = Math.max( min, Math.min( max, next ) );
					dom.style.width = next + 'px';
				};

				const onUp = ( ev ) => {
					resizing = false;
					window.removeEventListener( 'pointermove', onMove );
					window.removeEventListener( 'pointerup', onUp );
					const finalW = Math.round(
						dom.getBoundingClientRect().width
					);
					const p = typeof getPos === 'function' ? getPos() : null;
					if ( typeof p === 'number' ) {
						editor
							.chain()
							.focus()
							.command( ( { tr, dispatch } ) => {
								const n = tr.doc.nodeAt( p );
								if ( ! n || n.type.name !== 'image' ) {
									return false;
								}
								if ( dispatch ) {
									tr.setNodeMarkup( p, undefined, {
										...n.attrs,
										width: finalW,
									} );
								}
								return true;
							} )
							.run();
					}
					ev.preventDefault();
				};

				window.addEventListener( 'pointermove', onMove );
				window.addEventListener( 'pointerup', onUp );
			};

			grip.addEventListener( 'dragstart', onGripDragStart );
			grip.addEventListener( 'dragend', onGripDragEnd );
			handle.addEventListener( 'pointerdown', onPointerDown );

			return {
				dom,
				selectNode() {
					dom.classList.add( 'is-selected' );
				},
				deselectNode() {
					dom.classList.remove( 'is-selected' );
				},
				stopEvent( event ) {
					const t = event.target;
					if ( ! t || ! ( t instanceof Node ) ) {
						return false;
					}
					if ( handle === t || handle.contains( t ) ) {
						return true;
					}
					if ( grip === t || grip.contains( t ) ) {
						/* Let HTML5 dragstart run; block ProseMirror from stealing mousedown. */
						return (
							event.type !== 'dragstart' &&
							event.type !== 'dragend' &&
							event.type !== 'drop'
						);
					}
					return false;
				},
				update( updated ) {
					if ( updated.type.name !== 'image' ) {
						return false;
					}
					node = updated;
					applyAttrs( updated );
					return true;
				},
				destroy() {
					grip.removeEventListener( 'dragstart', onGripDragStart );
					grip.removeEventListener( 'dragend', onGripDragEnd );
					handle.removeEventListener( 'pointerdown', onPointerDown );
				},
			};
		};
	},
} ).configure( {
	inline: false,
	allowBase64: false,
	HTMLAttributes: {
		loading: 'lazy',
	},
} );

/**
 * Blog gallery block — round-trips `.mk-blog-gallery` HTML used on the public site.
 */
const BlogGallery = Node.create( {
	name: 'mkBlogGallery',
	group: 'block',
	atom: true,
	selectable: true,
	draggable: true,

	addAttributes() {
		return {
			cols: {
				default: 3,
				parseHTML: ( element ) => {
					const m = String( element.className || '' ).match(
						/mk-blog-gallery--cols-(\d+)/
					);
					const n = m ? parseInt( m[ 1 ], 10 ) : 3;
					return n > 0 ? n : 3;
				},
			},
			images: {
				default: [],
				parseHTML: ( element ) => {
					const out = [];
					element
						.querySelectorAll( 'figure.mk-blog-gallery__item' )
						.forEach( ( fig ) => {
							const img = fig.querySelector( 'img' );
							const a = fig.querySelector( 'a' );
							if ( ! img && ! a ) {
								return;
							}
							const src =
								( img && img.getAttribute( 'src' ) ) ||
								( a && a.getAttribute( 'href' ) ) ||
								'';
							if ( ! src ) {
								return;
							}
							const cls =
								( img && img.getAttribute( 'class' ) ) || '';
							const idMatch = cls.match( /wp-image-(\d+)/ );
							out.push( {
								id: idMatch ? parseInt( idMatch[ 1 ], 10 ) : 0,
								url: src,
								alt: ( img && img.getAttribute( 'alt' ) ) || '',
							} );
						} );
					return out;
				},
				renderHTML: () => ( {} ),
			},
		};
	},

	parseHTML() {
		return [
			{ tag: 'div.mk-blog-gallery' },
			{ tag: 'div[data-mk-gallery]' },
		];
	},

	renderHTML( { node } ) {
		const cols = node.attrs.cols || 3;
		const images = Array.isArray( node.attrs.images )
			? node.attrs.images
			: [];
		const children = images.map( ( item ) => {
			const url = String( item.url || '' );
			const alt = String( item.alt || '' );
			const id = parseInt( item.id, 10 ) || 0;
			const imgAttrs = { src: url, alt };
			if ( id > 0 ) {
				imgAttrs.class = 'wp-image-' + id;
			}
			return [
				'figure',
				{ class: 'mk-blog-gallery__item' },
				[
					'a',
					{ href: url, 'data-mk-lightbox-src': url },
					[ 'img', imgAttrs ],
				],
			];
		} );
		return [
			'div',
			mergeAttributes( {
				class: 'mk-blog-gallery mk-blog-gallery--cols-' + cols,
				'data-mk-gallery': '1',
			} ),
			...children,
		];
	},
} );

const ICON = {
	bold: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 5h6a3.5 3.5 0 0 1 0 7H7z"/><path d="M7 12h7a3.5 3.5 0 0 1 0 7H7z"/></svg>',
	italic: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4h8"/><path d="M6 20h8"/><path d="m14 4-4 16"/></svg>',
	link: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
	unlink: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.84 12.25 20.5 10.6a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M5.17 11.75 3.5 13.4a5 5 0 0 0 7.07 7.07l1.71-1.71"/><path d="M8 12h8"/><path d="m2 2 20 20"/></svg>',
	alignLeft:
		'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="8" height="10" rx="1"/><path d="M14 7h7"/><path d="M14 12h7"/><path d="M14 17h5"/></svg>',
	alignCenter:
		'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="5" width="10" height="10" rx="1"/><path d="M4 7h2"/><path d="M18 7h2"/><path d="M4 12h2"/><path d="M18 12h2"/><path d="M5 17h14"/></svg>',
	alignRight:
		'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="13" y="5" width="8" height="10" rx="1"/><path d="M3 7h7"/><path d="M3 12h7"/><path d="M5 17h5"/></svg>',
	alignFull:
		'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="18" height="8" rx="1"/><path d="M3 18h18"/></svg>',
	trash: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M10 7V4h4v3"/><path d="m6 7 1.2 12h9.6L18 7"/></svg>',
};

const TAG_RE = /\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g;
const macroHighlightKey = new PluginKey( 'cpDocMacroHighlight' );
const placeholderKey = new PluginKey( 'cpDocPlaceholder' );

/**
 * Lightweight empty-state placeholder (no extra TipTap package).
 * Enabled when the root has data-cp-placeholder="…".
 */
const DocPlaceholder = Extension.create( {
	name: 'cpDocPlaceholder',
	addOptions() {
		return { placeholder: '' };
	},
	addProseMirrorPlugins() {
		const placeholder = String( this.options.placeholder || '' ).trim();
		if ( ! placeholder ) {
			return [];
		}
		return [
			new Plugin( {
				key: placeholderKey,
				props: {
					decorations( state ) {
						const { doc } = state;
						if ( doc.childCount !== 1 ) {
							return null;
						}
						const first = doc.firstChild;
						if (
							! first ||
							first.type.name !== 'paragraph' ||
							first.content.size > 0
						) {
							return null;
						}
						return DecorationSet.create( doc, [
							Decoration.node( 0, first.nodeSize, {
								class: 'is-editor-empty',
								'data-placeholder': placeholder,
							} ),
						] );
					},
				},
			} ),
		];
	},
} );

/**
 * Highlight {{tags}} green when known, red when unknown.
 */
const MacroHighlight = Extension.create( {
	name: 'cpDocMacroHighlight',
	addOptions() {
		return { macros: [] };
	},
	addProseMirrorPlugins() {
		const macros = new Set(
			( this.options.macros || [] )
				.map( ( m ) =>
					String( m || '' )
						.trim()
						.toLowerCase()
				)
				.filter( Boolean )
		);

		return [
			new Plugin( {
				key: macroHighlightKey,
				props: {
					decorations( state ) {
						const decos = [];
						state.doc.descendants( ( node, pos ) => {
							if ( ! node.isText || ! node.text ) {
								return;
							}
							const text = node.text;
							TAG_RE.lastIndex = 0;
							let match;
							while ( ( match = TAG_RE.exec( text ) ) !== null ) {
								const from = pos + match.index;
								const to = from + match[ 0 ].length;
								const name = String( match[ 1 ] || '' )
									.trim()
									.toLowerCase();
								const valid = name !== '' && macros.has( name );
								decos.push(
									Decoration.inline( from, to, {
										class: valid
											? 'cp-doc-macro-tag is-valid'
											: 'cp-doc-macro-tag is-invalid',
										'data-macro': name,
									} )
								);
							}
						} );
						return DecorationSet.create( state.doc, decos );
					},
				},
			} ),
		];
	},
} );

/**
 * @param {HTMLElement} root
 * @returns {string[]}
 */
function readMacros( root ) {
	const raw = root.getAttribute( 'data-cp-macros' ) || '[]';
	try {
		const parsed = JSON.parse( raw );
		if ( Array.isArray( parsed ) ) {
			return parsed
				.map( ( m ) => String( m || '' ).trim() )
				.filter( Boolean );
		}
	} catch ( err ) {
		/* ignore */
	}
	return [];
}

/**
 * @param {HTMLElement} root
 * @returns {HTMLElement}
 */
function createBubbleMenuEl( root ) {
	const existing = root.querySelector( '[data-cp-tiptap-bubble]' );
	if ( existing ) {
		return existing;
	}

	const labels = {
		bold: root.getAttribute( 'data-cp-label-bold' ) || 'Bold',
		italic: root.getAttribute( 'data-cp-label-italic' ) || 'Italic',
		link: root.getAttribute( 'data-cp-label-link' ) || 'Link',
		unlink: root.getAttribute( 'data-cp-label-unlink' ) || 'Remove link',
		menu:
			root.getAttribute( 'data-cp-label-bubble' ) ||
			'Selection formatting',
	};

	const el = document.createElement( 'div' );
	el.className = 'cp-doc-tiptap-bubble';
	el.setAttribute( 'data-cp-tiptap-bubble', '1' );
	el.setAttribute( 'role', 'toolbar' );
	el.setAttribute( 'aria-label', labels.menu );
	el.style.display = 'flex';
	el.style.visibility = 'hidden';
	el.style.opacity = '0';
	el.style.position = 'absolute';
	el.style.zIndex = '120500';
	el.style.pointerEvents = 'auto';
	el.innerHTML =
		'<button type="button" class="cp-doc-tiptap-btn" data-cmd="bold" aria-pressed="false" title="' +
		escapeAttr( labels.bold ) +
		'" aria-label="' +
		escapeAttr( labels.bold ) +
		'">' +
		ICON.bold +
		'</button>' +
		'<button type="button" class="cp-doc-tiptap-btn" data-cmd="italic" aria-pressed="false" title="' +
		escapeAttr( labels.italic ) +
		'" aria-label="' +
		escapeAttr( labels.italic ) +
		'">' +
		ICON.italic +
		'</button>' +
		'<span class="cp-doc-tiptap-sep" aria-hidden="true"></span>' +
		'<button type="button" class="cp-doc-tiptap-btn" data-cmd="link" aria-pressed="false" title="' +
		escapeAttr( labels.link ) +
		'" aria-label="' +
		escapeAttr( labels.link ) +
		'">' +
		ICON.link +
		'</button>' +
		'<button type="button" class="cp-doc-tiptap-btn" data-cmd="unlink" aria-pressed="false" title="' +
		escapeAttr( labels.unlink ) +
		'" aria-label="' +
		escapeAttr( labels.unlink ) +
		'">' +
		ICON.unlink +
		'</button>';

	document.body.appendChild( el );
	return el;
}

/**
 * Floating toolbar when a single image is selected.
 *
 * @param {HTMLElement} root
 * @returns {HTMLElement}
 */
function createImageBubbleMenuEl( root ) {
	const existing = root.querySelector( '[data-cp-tiptap-image-bubble]' );
	if ( existing ) {
		return existing;
	}

	const el = document.createElement( 'div' );
	el.className = 'cp-doc-tiptap-bubble cp-doc-tiptap-bubble--image';
	el.setAttribute( 'data-cp-tiptap-image-bubble', '1' );
	el.setAttribute( 'role', 'toolbar' );
	el.setAttribute( 'aria-label', 'Image options' );
	el.style.display = 'flex';
	el.style.visibility = 'hidden';
	el.style.opacity = '0';
	el.style.position = 'absolute';
	el.style.zIndex = '120500';
	el.style.pointerEvents = 'auto';
	el.innerHTML =
		'<span class="cp-doc-tiptap-bubble__label" aria-hidden="true">Wrap</span>' +
		'<button type="button" class="cp-doc-tiptap-btn" data-img-cmd="alignleft" aria-pressed="false" title="Wrap text around, image on left" aria-label="Wrap text, image on left">' +
		ICON.alignLeft +
		'</button>' +
		'<button type="button" class="cp-doc-tiptap-btn" data-img-cmd="alignright" aria-pressed="false" title="Wrap text around, image on right" aria-label="Wrap text, image on right">' +
		ICON.alignRight +
		'</button>' +
		'<span class="cp-doc-tiptap-sep" aria-hidden="true"></span>' +
		'<span class="cp-doc-tiptap-bubble__label" aria-hidden="true">No wrap</span>' +
		'<button type="button" class="cp-doc-tiptap-btn" data-img-cmd="aligncenter" aria-pressed="false" title="No wrap, centered in its own row" aria-label="No wrap, centered">' +
		ICON.alignCenter +
		'</button>' +
		'<button type="button" class="cp-doc-tiptap-btn" data-img-cmd="alignnone" aria-pressed="false" title="No wrap, full width row" aria-label="No wrap, full width">' +
		ICON.alignFull +
		'</button>' +
		'<span class="cp-doc-tiptap-sep" aria-hidden="true"></span>' +
		'<button type="button" class="cp-doc-tiptap-btn cp-doc-tiptap-btn--text" data-img-cmd="size-25" aria-pressed="false" title="25% width" aria-label="25% width">S</button>' +
		'<button type="button" class="cp-doc-tiptap-btn cp-doc-tiptap-btn--text" data-img-cmd="size-40" aria-pressed="false" title="40% width" aria-label="40% width">M</button>' +
		'<button type="button" class="cp-doc-tiptap-btn cp-doc-tiptap-btn--text" data-img-cmd="size-60" aria-pressed="false" title="60% width" aria-label="60% width">L</button>' +
		'<button type="button" class="cp-doc-tiptap-btn cp-doc-tiptap-btn--text" data-img-cmd="size-100" aria-pressed="false" title="100% width" aria-label="100% width">Full</button>' +
		'<span class="cp-doc-tiptap-sep" aria-hidden="true"></span>' +
		'<button type="button" class="cp-doc-tiptap-btn" data-img-cmd="delete" title="Remove image" aria-label="Remove image">' +
		ICON.trash +
		'</button>';

	document.body.appendChild( el );
	return el;
}

/**
 * @param {Editor}           editor
 * @param {HTMLElement|null} bar
 */
function syncImageToolbar( editor, bar ) {
	if ( ! bar || ! editor.isActive( 'image' ) ) {
		return;
	}
	const attrs = editor.getAttributes( 'image' ) || {};
	const align = readAlignClass( attrs.class );
	const width = attrs.width;
	bar.querySelectorAll( '[data-img-cmd]' ).forEach( ( btn ) => {
		const cmd = btn.getAttribute( 'data-img-cmd' ) || '';
		let active = false;
		if ( cmd.startsWith( 'align' ) ) {
			active = align === cmd;
		} else if ( cmd === 'size-25' ) {
			active = width === '25%' || width === 25;
		} else if ( cmd === 'size-40' ) {
			active = width === '40%' || width === 40;
		} else if ( cmd === 'size-60' ) {
			active = width === '60%' || width === 60;
		} else if ( cmd === 'size-100' ) {
			active =
				width === '100%' ||
				width === 100 ||
				width == null ||
				width === '';
		}
		btn.classList.toggle( 'is-active', active );
		btn.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
	} );
}

/**
 * @param {Editor}           editor
 * @param {HTMLElement|null} bar
 * @param {() => void}       after
 */
function wireImageBubble( editor, bar, after ) {
	if ( ! bar ) {
		return;
	}
	bar.addEventListener( 'mousedown', ( e ) => {
		if ( e.target.closest( '[data-img-cmd]' ) ) {
			e.preventDefault();
		}
	} );
	bar.addEventListener( 'click', ( e ) => {
		const btn = e.target.closest( '[data-img-cmd]' );
		if ( ! btn || ! bar.contains( btn ) ) {
			return;
		}
		e.preventDefault();
		const cmd = btn.getAttribute( 'data-img-cmd' ) || '';
		if (
			cmd === 'alignleft' ||
			cmd === 'alignright' ||
			cmd === 'aligncenter' ||
			cmd === 'alignnone'
		) {
			editor.chain().focus().setImageAlign( cmd ).run();
		} else if ( cmd === 'size-25' ) {
			editor.chain().focus().setImageWidth( '25%' ).run();
		} else if ( cmd === 'size-40' ) {
			editor.chain().focus().setImageWidth( '40%' ).run();
		} else if ( cmd === 'size-60' ) {
			editor.chain().focus().setImageWidth( '60%' ).run();
		} else if ( cmd === 'size-100' ) {
			editor.chain().focus().setImageWidth( null ).run();
		} else if ( cmd === 'delete' ) {
			editor.chain().focus().deleteSelection().run();
		}
		after();
	} );
}

/**
 * @param {string} value
 * @returns {string}
 */
function escapeAttr( value ) {
	return String( value )
		.replace( /&/g, '&amp;' )
		.replace( /"/g, '&quot;' )
		.replace( /</g, '&lt;' );
}

/**
 * @param {HTMLElement} root
 * @returns {Editor|null}
 */
function initDocTiptap( root ) {
	if ( ! root || root.getAttribute( 'data-cp-tiptap-ready' ) === '1' ) {
		return null;
	}

	const mount = root.querySelector( '[data-cp-tiptap-mount]' );
	// Prefer the TipTap input class so non-doc surfaces (e.g. portfolio) can use their own field name.
	const textarea =
		root.querySelector( 'textarea.cp-doc-tiptap-input' ) ||
		root.querySelector( 'textarea[name="body"]' );
	if ( ! mount || ! textarea ) {
		return null;
	}

	const toolbar = root.querySelector( '[data-cp-tiptap-toolbar]' );
	const bubble = createBubbleMenuEl( root );
	const imageBubble = createImageBubbleMenuEl( root );
	const initial = typeof textarea.value === 'string' ? textarea.value : '';
	const promptLink =
		root.getAttribute( 'data-cp-link-prompt' ) || 'Enter URL';
	const macros = readMacros( root );
	const placeholderText = (
		root.getAttribute( 'data-cp-placeholder' ) || ''
	).trim();

	const extensions = [
		StarterKit.configure( {
			heading: { levels: [ 2, 3 ] },
			code: false,
			codeBlock: false,
			blockquote: false,
			horizontalRule: false,
			strike: false,
			// The starter kit carries the Link extension (TipTap 3); configure it here instead of adding a second one.
			link: {
				openOnClick: false,
				autolink: true,
				HTMLAttributes: {
					rel: 'noopener noreferrer',
					target: '_blank',
				},
			},
		} ),
		DocImage,
		BlogGallery,
		MacroHighlight.configure( { macros } ),
		BubbleMenu.configure( {
			element: bubble,
			appendTo: () => document.body,
			options: {
				placement: 'top',
				offset: 8,
				flip: true,
				shift: true,
			},
			shouldShow( { editor: ed, state } ) {
				const { empty, from, to } = state.selection;
				if ( empty || from === to ) {
					return false;
				}
				if (
					ed.isActive( 'image' ) ||
					ed.isActive( 'mkBlogGallery' )
				) {
					return false;
				}
				if ( ! ed.isEditable ) {
					return false;
				}
				return (
					ed.view.hasFocus() ||
					bubble.contains( document.activeElement )
				);
			},
		} ),
		ImageBubbleMenu.configure( {
			element: imageBubble,
			appendTo: () => document.body,
			pluginKey: 'cpDocImageBubbleMenu',
			options: {
				placement: 'top',
				offset: 8,
				flip: true,
				shift: true,
			},
			shouldShow( { editor: ed } ) {
				if ( ! ed.isEditable || ! ed.isActive( 'image' ) ) {
					return false;
				}
				return (
					ed.view.hasFocus() ||
					imageBubble.contains( document.activeElement )
				);
			},
		} ),
	];
	if ( placeholderText ) {
		extensions.push(
			DocPlaceholder.configure( { placeholder: placeholderText } )
		);
	}

	const refreshChrome = ( ed ) => {
		syncToolbar( ed, toolbar );
		syncToolbar( ed, bubble );
		syncImageToolbar( ed, imageBubble );
	};

	const editor = new Editor( {
		element: mount,
		extensions,
		content: initial && initial.trim() !== '' ? initial : '<p></p>',
		editorProps: {
			attributes: {
				class: 'cp-doc-tiptap-prose',
				'aria-label':
					root.getAttribute( 'data-cp-body-label' ) ||
					'Document body',
			},
		},
		onUpdate( { editor: ed } ) {
			syncTextarea( ed, textarea );
		},
		onSelectionUpdate( { editor: ed } ) {
			refreshChrome( ed );
		},
		onTransaction( { editor: ed } ) {
			refreshChrome( ed );
		},
		onDestroy() {
			if ( bubble && bubble.parentNode ) {
				bubble.parentNode.removeChild( bubble );
			}
			if ( imageBubble && imageBubble.parentNode ) {
				imageBubble.parentNode.removeChild( imageBubble );
			}
		},
	} );

	syncTextarea( editor, textarea );
	refreshChrome( editor );
	wireCommandBar( editor, toolbar, promptLink, () => {
		refreshChrome( editor );
	} );
	wireCommandBar( editor, bubble, promptLink, () => {
		refreshChrome( editor );
	} );
	wireImageBubble( editor, imageBubble, () => {
		refreshChrome( editor );
	} );
	wireSheetFocus( editor, root );
	wireFormSync( editor, textarea, root );

	editor.on( 'focus', () => {
		window.__mankaiDocInsertTarget = 'body';
	} );

	root.setAttribute( 'data-cp-tiptap-ready', '1' );
	root.classList.add( 'is-paper-ready' );
	root._cpDocTiptap = editor;
	return editor;
}

/**
 * @param {HTMLElement|null} [preferredRoot]
 * @returns {Editor|null}
 */
function resolveEditor( preferredRoot ) {
	const root =
		preferredRoot ||
		document.querySelector( '[data-cp-tiptap-root].is-focused' ) ||
		document.querySelector( '[data-cp-tiptap-root]' );
	if ( ! root || ! root._cpDocTiptap || root._cpDocTiptap.isDestroyed ) {
		return null;
	}
	return root._cpDocTiptap;
}

/**
 * Insert a personalization tag at the current TipTap caret.
 *
 * @param {string} text
 * @returns {boolean}
 */
function insertMacro( text ) {
	const value = String( text || '' );
	if ( ! value ) {
		return false;
	}
	const editor = resolveEditor();
	if ( ! editor ) {
		return false;
	}
	editor.chain().focus().insertContent( value ).run();
	window.__mankaiDocInsertTarget = 'body';
	return true;
}

/**
 * Insert raw HTML (images, paragraphs, etc.) at the caret.
 *
 * @param {string}           html
 * @param {HTMLElement|null} [root]
 * @returns {boolean}
 */
function insertHtml( html, root ) {
	const value = String( html || '' ).trim();
	if ( ! value ) {
		return false;
	}
	const editor = resolveEditor( root || null );
	if ( ! editor ) {
		return false;
	}
	editor.chain().focus().insertContent( value ).run();
	window.__mankaiDocInsertTarget = 'body';
	return true;
}

/**
 * Insert one or more images at the caret.
 *
 * @param {Array<{url?:string,src?:string,alt?:string,id?:number|string,className?:string}>} items
 * @param {HTMLElement|null} [root]
 * @returns {boolean}
 */
function insertImages( items, root ) {
	const list = Array.isArray( items ) ? items : [];
	const nodes = [];
	list.forEach( ( item ) => {
		const url = String( ( item && ( item.url || item.src ) ) || '' ).trim();
		if ( ! url ) {
			return;
		}
		const id = parseInt( item && item.id, 10 ) || 0;
		const alt = String( ( item && item.alt ) || '' );
		const cls =
			( item && item.className ) ||
			'alignnone size-large' + ( id > 0 ? ' wp-image-' + id : '' );
		nodes.push( {
			type: 'image',
			attrs: { src: url, alt, class: cls },
		} );
	} );
	if ( ! nodes.length ) {
		return false;
	}
	const editor = resolveEditor( root || null );
	if ( ! editor ) {
		return false;
	}
	editor.chain().focus().insertContent( nodes ).run();
	window.__mankaiDocInsertTarget = 'body';
	return true;
}

/**
 * Insert a blog gallery block at the caret.
 *
 * @param {Array<{url?:string,src?:string,alt?:string,id?:number|string,title?:string,filename?:string}>} items
 * @param {{cols?:number,root?:HTMLElement|null}} [opts]
 * @returns {boolean}
 */
function insertGallery( items, opts ) {
	const options = opts && typeof opts === 'object' ? opts : {};
	const list = Array.isArray( items ) ? items : [];
	const images = [];
	list.forEach( ( item ) => {
		const url = String( ( item && ( item.url || item.src ) ) || '' ).trim();
		if ( ! url ) {
			return;
		}
		images.push( {
			id: parseInt( item && item.id, 10 ) || 0,
			url,
			alt: String(
				( item && ( item.alt || item.title || item.filename ) ) || ''
			),
		} );
	} );
	if ( ! images.length ) {
		return false;
	}
	const cols = parseInt( options.cols, 10 ) || 3;
	const editor = resolveEditor( options.root || null );
	if ( ! editor ) {
		return false;
	}
	editor
		.chain()
		.focus()
		.insertContent( [
			{ type: 'mkBlogGallery', attrs: { cols, images } },
			{ type: 'paragraph' },
		] )
		.run();
	window.__mankaiDocInsertTarget = 'body';
	return true;
}

/**
 * @param {Editor}              editor
 * @param {HTMLTextAreaElement} textarea
 */
function syncTextarea( editor, textarea ) {
	const html = editor.getHTML();
	textarea.value = html === '<p></p>' ? '' : html;
}

/**
 * @param {Editor}           editor
 * @param {HTMLElement|null} toolbar
 */
function syncToolbar( editor, toolbar ) {
	if ( ! toolbar ) {
		return;
	}
	toolbar.querySelectorAll( '[data-cmd]' ).forEach( ( btn ) => {
		const cmd = btn.getAttribute( 'data-cmd' ) || '';
		let active = false;
		switch ( cmd ) {
			case 'bold':
				active = editor.isActive( 'bold' );
				break;
			case 'italic':
				active = editor.isActive( 'italic' );
				break;
			case 'bulletList':
				active = editor.isActive( 'bulletList' );
				break;
			case 'orderedList':
				active = editor.isActive( 'orderedList' );
				break;
			case 'link':
				active = editor.isActive( 'link' );
				break;
			case 'heading2':
				active = editor.isActive( 'heading', { level: 2 } );
				break;
			case 'heading3':
				active = editor.isActive( 'heading', { level: 3 } );
				break;
			case 'paragraph':
				active = editor.isActive( 'paragraph' );
				break;
			default:
				active = false;
		}
		btn.classList.toggle( 'is-active', active );
		btn.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
	} );

	const format = toolbar.querySelector( '[data-cp-tiptap-format]' );
	if ( format ) {
		if ( editor.isActive( 'heading', { level: 2 } ) ) {
			format.value = 'h2';
		} else if ( editor.isActive( 'heading', { level: 3 } ) ) {
			format.value = 'h3';
		} else {
			format.value = 'p';
		}
	}
}

/**
 * @param {Editor} editor
 * @param {string} cmd
 * @param {string} promptLink
 */
function runCommand( editor, cmd, promptLink ) {
	switch ( cmd ) {
		case 'bold':
			editor.chain().focus().toggleBold().run();
			break;
		case 'italic':
			editor.chain().focus().toggleItalic().run();
			break;
		case 'bulletList':
			editor.chain().focus().toggleBulletList().run();
			break;
		case 'orderedList':
			editor.chain().focus().toggleOrderedList().run();
			break;
		case 'paragraph':
			editor.chain().focus().setParagraph().run();
			break;
		case 'heading2':
			editor.chain().focus().toggleHeading( { level: 2 } ).run();
			break;
		case 'heading3':
			editor.chain().focus().toggleHeading( { level: 3 } ).run();
			break;
		case 'link': {
			const prev = editor.getAttributes( 'link' ).href || '';
			const url = window.prompt( promptLink, prev );
			if ( url === null ) {
				break;
			}
			const trimmed = String( url ).trim();
			if ( trimmed === '' ) {
				editor
					.chain()
					.focus()
					.extendMarkRange( 'link' )
					.unsetLink()
					.run();
			} else {
				editor
					.chain()
					.focus()
					.extendMarkRange( 'link' )
					.setLink( { href: trimmed } )
					.run();
			}
			break;
		}
		case 'unlink':
			editor.chain().focus().extendMarkRange( 'link' ).unsetLink().run();
			break;
		case 'clear':
			editor.chain().focus().unsetAllMarks().clearNodes().run();
			break;
		default:
			break;
	}
}

/**
 * @param {Editor}           editor
 * @param {HTMLElement|null} bar
 * @param {string}           promptLink
 * @param {() => void}       after
 */
function wireCommandBar( editor, bar, promptLink, after ) {
	if ( ! bar ) {
		return;
	}

	bar.addEventListener( 'mousedown', ( e ) => {
		// Keep selection while clicking bubble/toolbar buttons.
		if ( e.target.closest( '[data-cmd]' ) ) {
			e.preventDefault();
		}
	} );

	bar.addEventListener( 'click', ( e ) => {
		const btn = e.target.closest( '[data-cmd]' );
		if ( ! btn || ! bar.contains( btn ) ) {
			return;
		}
		e.preventDefault();
		runCommand( editor, btn.getAttribute( 'data-cmd' ) || '', promptLink );
		after();
	} );

	const format = bar.querySelector( '[data-cp-tiptap-format]' );
	if ( format ) {
		format.addEventListener( 'change', () => {
			const v = format.value;
			if ( v === 'h2' ) {
				editor.chain().focus().setHeading( { level: 2 } ).run();
			} else if ( v === 'h3' ) {
				editor.chain().focus().setHeading( { level: 3 } ).run();
			} else {
				editor.chain().focus().setParagraph().run();
			}
			after();
		} );
	}
}

/**
 * @param {Editor}      editor
 * @param {HTMLElement} root
 */
function wireSheetFocus( editor, root ) {
	const sheet = root.querySelector( '.cp-doc-editor-sheet' );
	if ( ! sheet ) {
		return;
	}
	sheet.addEventListener( 'click', ( ev ) => {
		if (
			ev.target.closest( 'a,button,input,select,textarea,.ProseMirror' )
		) {
			return;
		}
		editor.commands.focus( 'end' );
	} );
}

/**
 * @param {Editor}              editor
 * @param {HTMLTextAreaElement} textarea
 * @param {HTMLElement}         root
 */
function wireFormSync( editor, textarea, root ) {
	const form = root.closest( 'form' );
	if ( ! form ) {
		return;
	}
	form.addEventListener( 'submit', () => {
		syncTextarea( editor, textarea );
	} );
}

function boot() {
	document.querySelectorAll( '[data-cp-tiptap-root]' ).forEach( ( root ) => {
		initDocTiptap( root );
	} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', boot );
} else {
	boot();
}

window.MankaiDocTiptap = {
	init: initDocTiptap,
	boot,
	insertMacro,
	insertHtml,
	insertImages,
	insertGallery,
	resolveEditor,
};
