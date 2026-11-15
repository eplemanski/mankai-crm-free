<?php
/**
 * Reads a saved blog post back as article HTML for the CRM blog editor.
 *
 * A post written before the CRM had its own editor can be saved as Gutenberg
 * block markup. The editor wants the written paragraphs, headings, lists and
 * images, not the markup of a page template that once wrapped them. Classic
 * HTML and plain text pass through; plain text becomes paragraphs.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a string is serialized block markup rather than rich text.
 *
 * @param string $html Candidate.
 * @return bool
 */
function mankai_website_journal_is_block_markup( $html ) {
	return false !== strpos( (string) $html, '<!-- wp:' );
}

/**
 * Blocks that receive special innerHTML handling (prose, media, embeds).
 *
 * Unknown blocks fall through to render_block() instead of vanishing (D2).
 *
 * @return array<int,string>
 */
function mankai_website_journal_keep_block_names() {
	return array(
		'core/paragraph',
		'core/heading',
		'core/list',
		'core/list-item',
		'core/quote',
		'core/image',
		'core/gallery',
		'core/html',
		'core/freeform',
		'core/pullquote',
		'core/verse',
		'core/preformatted',
		'core/code',
		'core/table',
		'core/separator',
		'core/embed',
		'core/video',
		'core/audio',
	);
}

/**
 * Explicit deny-list: chrome that must never render inside the article body.
 *
 * Every `mankai/` block is also denied (see mankai_website_journal_is_denied_block).
 * Extend this list when a chrome block leaks; do not restore the allow-list.
 *
 * @return array<int,string>
 */
function mankai_website_journal_skip_block_names() {
	return array(
		'mankai/post-meta',
		'mankai/post-nav',
		'mankai/cta',
		'mankai/post-content',
		'mankai/journal',
		'core/template-part',
		'core/navigation',
		'core/site-title',
		'core/site-logo',
		'core/site-tagline',
		'core/query',
		'core/query-pagination',
		'core/post-template',
		'core/post-title',
		'core/post-featured-image',
		'core/post-excerpt',
		'core/post-content',
		'core/post-date',
		'core/post-author',
		'core/comments',
		'core/comment-template',
	);
}

/**
 * Whether a parsed block is chrome and must be omitted from the article body.
 *
 * @param string $name Block name.
 * @return bool
 */
function mankai_website_journal_is_denied_block( $name ) {
	$name = (string) $name;
	if ( '' === $name ) {
		return false;
	}
	if ( 0 === strpos( $name, 'mankai/' ) ) {
		return true;
	}
	return in_array( $name, mankai_website_journal_skip_block_names(), true );
}

/**
 * Turn parsed Gutenberg blocks into article HTML.
 *
 * @param array<int,mixed> $blocks Blocks.
 * @return string
 */
function mankai_website_journal_blocks_to_html( $blocks ) {
	if ( ! is_array( $blocks ) ) {
		return '';
	}
	$keep = mankai_website_journal_keep_block_names();
	$walk = array( 'core/group', 'core/columns', 'core/column', 'core/cover', 'core/row' );
	$out  = '';
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) ) {
			continue;
		}
		$name         = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$inner_blocks = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();
		if ( '' !== $name && mankai_website_journal_is_denied_block( $name ) ) {
			continue;
		}
		if ( in_array( $name, $walk, true ) ) {
			$out .= mankai_website_journal_blocks_to_html( $inner_blocks );
			continue;
		}
		if ( '' === $name || in_array( $name, $keep, true ) ) {
			$inner = isset( $block['innerHTML'] ) ? trim( (string) $block['innerHTML'] ) : '';
			if ( '' !== $inner ) {
				$out .= $inner . "\n";
			} elseif ( $inner_blocks ) {
				$out .= mankai_website_journal_blocks_to_html( $inner_blocks );
			}
			continue;
		}
		if ( function_exists( 'render_block' ) ) {
			$rendered = trim( (string) render_block( $block ) );
			if ( '' !== $rendered ) {
				$out .= $rendered . "\n";
				continue;
			}
		}
		$inner = isset( $block['innerHTML'] ) ? trim( (string) $block['innerHTML'] ) : '';
		if ( '' !== $inner ) {
			$out .= $inner . "\n";
		} elseif ( $inner_blocks ) {
			$out .= mankai_website_journal_blocks_to_html( $inner_blocks );
		}
	}
	return $out;
}

/**
 * Extract keepable core blocks when parse_blocks() is unavailable.
 *
 * @param string $html Block markup.
 * @return string
 */
function mankai_website_journal_extract_from_blocks_regex( $html ) {
	$html = (string) $html;
	$out  = '';
	if ( preg_match_all( '/<!-- wp:(paragraph|heading|list|quote|image|html|freeform|pullquote|gallery|verse|preformatted|code|table|separator)(?:\s+\{.*?\})?\s+-->(.*?)<!-- \/wp:\1 -->/s', $html, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $row ) {
			$inner = isset( $row[2] ) ? trim( (string) $row[2] ) : '';
			if ( '' !== $inner ) {
				$out .= $inner . "\n";
			}
		}
	}
	return trim( $out );
}

/**
 * Wrap plain text (a post written without the editor) as HTML paragraphs.
 *
 * @param string $text Plain or HTML.
 * @return string
 */
function mankai_website_journal_plain_to_html( $text ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return '';
	}
	if ( false !== strpos( $text, '<' ) ) {
		return $text;
	}
	$parts = preg_split( '/\n\s*\n/', $text );
	if ( ! is_array( $parts ) ) {
		$parts = array( $text );
	}
	$out = '';
	foreach ( $parts as $para ) {
		$para = trim( (string) $para );
		if ( '' === $para ) {
			continue;
		}
		$esc  = function_exists( 'esc_html' ) ? esc_html( $para ) : htmlspecialchars( $para, ENT_QUOTES, 'UTF-8' );
		$esc  = (string) preg_replace( '/\n/', '<br />', $esc );
		$out .= '<p>' . $esc . '</p>' . "\n";
	}
	return trim( $out );
}

/**
 * Article HTML for the public letter and the CRM editor.
 *
 * Baked Gutenberg view templates are reduced to the written paragraphs.
 * Classic HTML and plain sample text pass through (plain text becomes paragraphs).
 *
 * @param string $html Stored post_content.
 * @return string
 */
function mankai_website_journal_article_html( $html ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return '';
	}
	if ( function_exists( 'mankai_website_journal_is_block_markup' ) && mankai_website_journal_is_block_markup( $html ) ) {
		$extracted = '';
		if ( function_exists( 'parse_blocks' ) ) {
			$extracted = trim( mankai_website_journal_blocks_to_html( parse_blocks( $html ) ) );
		}
		if ( '' === $extracted ) {
			$extracted = mankai_website_journal_extract_from_blocks_regex( $html );
		}
		return $extracted;
	}
	return mankai_website_journal_plain_to_html( $html );
}
