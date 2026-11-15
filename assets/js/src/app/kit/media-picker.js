/**
 * A media picker: WordPress's own media library chooser, so a popup drawn after the page loaded can have
 * an image field. It replaces what website-taxonomy-hero.js does on a PHP page, which cannot be reused: it
 * is printed inline with the page and finds its field by id once, at load. The chooser itself is
 * WordPress's (wp.media, through shell/legacy.js); a screen that uses the picker names `media` in its
 * scripts, so PHP loads wp_enqueue_media() with the page.
 */
import { mediaFrame } from '../shell/legacy.js';

/**
 * The picker. One chooser per picker, made the first time it opens and opened again after that.
 *
 * @param {Object} spec { title, button (its word), type ('image'), multiple (several pictures), size ('thumbnail':
 *                      the url is the thumbnail, else the medium size), sizes (the sizes to try, in order) }.
 * @return {Object} { open(): Promise<{ id, url, thumb }|null> }: the chosen attachment (url: its medium
 *                  size, else its thumbnail, else the full file, as the PHP page's script picks it), or
 *                  null when nothing was chosen or no chooser is on the page. With multiple, an array of
 *                  them (empty when nothing was chosen).
 */
export function mediaPicker( spec ) {
	let frame = null;
	let waiting = null;
	const pick = ( att ) => {
		const sizes = att.sizes || {};
		// A thumbnail list takes the thumbnail or else the full file; a card takes the medium size, else the thumbnail;
		// `sizes` names the sizes to try by hand (a masonry list: medium, then large).
		let order = [ 'medium', 'thumbnail' ];
		if ( spec.sizes ) {
			order = spec.sizes;
		} else if ( 'thumbnail' === spec.size ) {
			order = [ 'thumbnail' ];
		}
		const found = order.find(
			( name ) => sizes[ name ] && sizes[ name ].url
		);
		const url = found ? sizes[ found ].url : att.url;
		// The picture's shape as the PHP page prints it (width over height, four places), for a masonry list.
		const shape =
			att.width > 0 && att.height > 0
				? String(
						Math.round( ( att.width / att.height ) * 10000 ) / 10000
					)
				: '1';
		return {
			id: Number( att.id ) || 0,
			url: url || '',
			thumb: url || '',
			ar: shape,
			// The words an inserted picture takes as its alt text (the body editor's pictures).
			title: att.title || att.alt || '',
			filename: att.filename || '',
		};
	};
	const chosen = () => {
		const selection = frame.state().get( 'selection' );
		if ( spec.multiple ) {
			return selection.map( ( one ) => pick( one.toJSON() ) );
		}
		const one = selection.first();
		return one ? pick( one.toJSON() ) : null;
	};
	return {
		open() {
			if ( ! frame ) {
				frame = mediaFrame( {
					title: spec.title,
					button: { text: spec.button },
					multiple: Boolean( spec.multiple ),
					library: { type: spec.type || 'image' },
				} );
				if ( ! frame ) {
					return Promise.resolve( spec.multiple ? [] : null );
				}
				frame.on( 'select', () => waiting && waiting( chosen() ) );
				// WordPress closes the chooser before it says what was chosen: a close answers null only
				// when no choice follows in the same click.
				frame.on( 'close', () =>
					Promise.resolve().then(
						() => waiting && waiting( spec.multiple ? [] : null )
					)
				);
			}
			return new Promise( ( done ) => {
				waiting = ( value ) => {
					waiting = null;
					done( value );
				};
				frame.open();
			} );
		},
	};
}
