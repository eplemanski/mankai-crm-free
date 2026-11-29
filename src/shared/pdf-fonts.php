<?php
/**
 * Fonts for PDFs in Chinese, Japanese and Korean.
 *
 * Dompdf's DejaVu faces have no Chinese, Japanese or Korean glyphs, and Dompdf does not fall back glyph by glyph,
 * so a PDF in one of those languages needs one CJK font as the document's font family (a CJK font carries Latin too).
 * This file answers, for the language the PDF is printed in: which script it needs, which font files exist for it,
 * the CSS font stack to use, and registers the files with a Dompdf instance as the family "Mankai CJK JP", "Mankai CJK KR", "Mankai CJK SC" or "Mankai CJK TC".
 *
 * The files come from the `mankai_pdf_script_fonts` filter first, then from uploads/mankai-crm-fonts/ (files
 * pdf-kr.ttf and pdf-kr-bold.ttf, and likewise for jp, sc and tc), a folder a studio can fill itself, then from the
 * fonts the plugin ships in assets/pdf-fonts/ (Noto Sans JP, KR, SC and TC, cut down by build/make-pdf-cjk-fonts.php).
 * Only readable .ttf files count. With no file the PDF keeps the DejaVu stack, exactly as before.
 *
 * Which script a PDF is set in: the one its language needs (mankai_pdf_current_script()); a PDF in any other language
 * whose text still has kana, Hangul or Han characters (a Japanese client's name on an English invoice) gets the script
 * of those characters (mankai_pdf_prepare_html()). A PDF with neither stays in DejaVu and Helvetica, as before.
 *
 * Required on demand by the PDF generators (it is not part of the bootstrap manifest); definitions are guarded.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_pdf_script_for_locale' ) ) {
	/**
	 * The script a language needs a font for.
	 *
	 * @param string $locale Locale or language tag (ja, ko_KR, zh_CN, zh-TW ...).
	 * @return string 'jp', 'kr', 'sc' (simplified), 'tc' (traditional), or '' when DejaVu covers the language.
	 */
	function mankai_pdf_script_for_locale( $locale ) {
		$locale = strtolower( str_replace( '-', '_', trim( (string) $locale ) ) );
		$lang   = (string) strtok( $locale, '_' );
		if ( 'ja' === $lang ) {
			return 'jp';
		}
		if ( 'ko' === $lang ) {
			return 'kr';
		}
		if ( 'zh' === $lang ) {
			return preg_match( '/^zh_(tw|hk|mo|hant)/', $locale ) ? 'tc' : 'sc';
		}
		return '';
	}
}

if ( ! function_exists( 'mankai_pdf_current_script' ) ) {
	/**
	 * The script the PDF being made needs: the language the plugin's words are in now.
	 *
	 * @return string See mankai_pdf_script_for_locale().
	 */
	function mankai_pdf_current_script() {
		if ( function_exists( 'mankai_i18n_wanted_locale' ) ) {
			return mankai_pdf_script_for_locale( (string) mankai_i18n_wanted_locale() );
		}
		return function_exists( 'get_locale' ) ? mankai_pdf_script_for_locale( (string) get_locale() ) : '';
	}
}

if ( ! function_exists( 'mankai_pdf_font_file_usable' ) ) {
	/**
	 * Whether a path is a readable .ttf file.
	 *
	 * @param mixed $path Candidate path.
	 * @return bool
	 */
	function mankai_pdf_font_file_usable( $path ) {
		return is_string( $path ) && '' !== $path && 'ttf' === strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) ) && is_file( $path ) && is_readable( $path );
	}
}

if ( ! function_exists( 'mankai_pdf_bundled_font_dir' ) ) {
	/**
	 * The folder of the fonts the plugin ships for Chinese, Japanese and Korean PDFs.
	 *
	 * @return string Path without a trailing slash.
	 */
	function mankai_pdf_bundled_font_dir() {
		$dir = dirname( __DIR__, 2 ) . '/assets/pdf-fonts';

		/**
		 * The folder holding pdf-jp.ttf, pdf-jp-bold.ttf and the like for the other scripts.
		 *
		 * @param string $dir Path without a trailing slash.
		 */
		return rtrim( (string) ( function_exists( 'apply_filters' ) ? apply_filters( 'mankai_pdf_bundled_font_dir', $dir ) : $dir ), '/\\' );
	}
}

if ( ! function_exists( 'mankai_pdf_family_name' ) ) {
	/**
	 * The CSS family a script's font is registered under. One family per script, because Dompdf remembers the file it
	 * found for a family name for the rest of the request: a request that makes a Japanese and then a Korean PDF
	 * (clients in different languages) must not set the second in the first one's font.
	 *
	 * @param string $script 'jp', 'kr', 'sc' or 'tc'.
	 * @return string
	 */
	function mankai_pdf_family_name( $script ) {
		return 'Mankai CJK ' . strtoupper( (string) $script );
	}
}

if ( ! function_exists( 'mankai_pdf_script_font_files' ) ) {
	/**
	 * The font files for a script: the filter's first, then the studio's uploads folder, then the plugin's own.
	 *
	 * @param string $script 'jp', 'kr', 'sc' or 'tc'.
	 * @return array{normal:string,bold:string} Paths; both empty when there is no usable regular file. Bold falls back to the regular file.
	 */
	function mankai_pdf_script_font_files( $script ) {
		$none = array(
			'normal' => '',
			'bold'   => '',
		);
		if ( ! in_array( $script, array( 'jp', 'kr', 'sc', 'tc' ), true ) ) {
			return $none;
		}

		/**
		 * Font files for the PDF script fonts, as array( script => array( 'normal' => path, 'bold' => path ) ).
		 * Mankai Pro adds its bundled fonts here. Only readable .ttf files are used.
		 *
		 * @param array $fonts Fonts by script, empty by default.
		 */
		$fonts    = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_pdf_script_fonts', array() ) : array();
		$provided = is_array( $fonts ) && isset( $fonts[ $script ] ) && is_array( $fonts[ $script ] ) ? $fonts[ $script ] : array();

		// The studio's own font files: uploads/mankai-crm/fonts/, or uploads/mankai-crm-fonts/ where 1.2.0 and earlier
		// looked (only read, never written).
		$own = array(
			'normal' => array(),
			'bold'   => array(),
		);
		if ( function_exists( 'wp_upload_dir' ) ) {
			$upload = wp_upload_dir( null, false );
			$base   = ! empty( $upload['basedir'] ) ? rtrim( (string) $upload['basedir'], '/\\' ) : '';
			foreach ( '' !== $base ? array( $base . '/mankai-crm/fonts', $base . '/mankai-crm-fonts' ) : array() as $dir ) {
				$own['normal'][] = $dir . '/pdf-' . $script . '.ttf';
				$own['bold'][]   = $dir . '/pdf-' . $script . '-bold.ttf';
			}
		}

		$bundled = mankai_pdf_bundled_font_dir() . '/pdf-' . $script;
		$shipped = array(
			'normal' => $bundled . '.ttf',
			'bold'   => $bundled . '-bold.ttf',
		);

		$found = $none;
		foreach ( array( 'normal', 'bold' ) as $weight ) {
			foreach ( array_merge( array( $provided[ $weight ] ?? '' ), $own[ $weight ], array( $shipped[ $weight ] ) ) as $candidate ) {
				if ( mankai_pdf_font_file_usable( $candidate ) ) {
					$found[ $weight ] = (string) $candidate;
					break;
				}
			}
		}
		if ( '' === $found['normal'] ) {
			return $none;
		}
		if ( '' === $found['bold'] ) {
			$found['bold'] = $found['normal'];
		}
		return $found;
	}
}

if ( ! function_exists( 'mankai_pdf_cjk_in_use' ) ) {
	/**
	 * Whether the PDF being made is set in a CJK font (its language needs one and a font file is there).
	 *
	 * @return bool
	 */
	function mankai_pdf_cjk_in_use() {
		$script = mankai_pdf_current_script();
		return '' !== $script && '' !== mankai_pdf_script_font_files( $script )['normal'];
	}
}

if ( ! function_exists( 'mankai_pdf_font_stack' ) ) {
	/**
	 * The CSS font-family value for a PDF.
	 *
	 * @param string $kind     'sans', 'serif' or 'mono': the DejaVu stack used when there is no CJK font.
	 * @param string $fallback The stack the caller printed before this existed; returned as it is when there is no CJK font, and put behind the CJK family when there is.
	 * @return string
	 */
	function mankai_pdf_font_stack( $kind = 'sans', $fallback = '' ) {
		$stacks = array(
			'sans'  => 'DejaVu Sans, sans-serif',
			'serif' => 'DejaVu Serif, serif',
			'mono'  => 'DejaVu Sans Mono, monospace',
		);
		$stack  = '' !== $fallback ? $fallback : ( $stacks[ $kind ] ?? $stacks['sans'] );
		return mankai_pdf_cjk_in_use() ? mankai_pdf_family_name( mankai_pdf_current_script() ) . ', ' . $stack : $stack;
	}
}

if ( ! function_exists( 'mankai_pdf_css_with_font' ) ) {
	/**
	 * A PDF stylesheet with the CJK family first in every font-family it sets; unchanged when there is no CJK font.
	 *
	 * @param string $css Stylesheet text.
	 * @return string
	 */
	function mankai_pdf_css_with_font( $css ) {
		if ( ! mankai_pdf_cjk_in_use() ) {
			return (string) $css;
		}
		return (string) preg_replace( '/(font-family\s*:\s*)/i', '${1}' . mankai_pdf_family_name( mankai_pdf_current_script() ) . ', ', (string) $css );
	}
}

if ( ! function_exists( 'mankai_pdf_canvas_font_name' ) ) {
	/**
	 * The family for text drawn straight on the canvas (page numbers), when the language needs more than Helvetica.
	 *
	 * @param string $latin   Family used when the text is plain Latin.
	 * @param bool   $needs   Whether the text has characters Helvetica lacks.
	 * @return string
	 */
	function mankai_pdf_canvas_font_name( $latin, $needs ) {
		if ( mankai_pdf_cjk_in_use() ) {
			return mankai_pdf_family_name( mankai_pdf_current_script() );
		}
		return $needs ? 'DejaVu Sans' : (string) $latin;
	}
}

if ( ! function_exists( 'mankai_pdf_text_script' ) ) {
	/**
	 * The script mankai_pdf_prepare_html() found in the last document, kept until mankai_pdf_register_fonts() reads it.
	 *
	 * @param string|null $set A script to remember ('' to forget it), or null to read it.
	 * @return string
	 */
	function mankai_pdf_text_script( $set = null ) {
		static $script = '';
		if ( null !== $set ) {
			$script = (string) $set;
		}
		return $script;
	}
}

if ( ! function_exists( 'mankai_pdf_script_for_text' ) ) {
	/**
	 * The script the characters of a text need: kana means Japanese, Hangul means Korean, Han alone means Chinese
	 * (simplified unless the `mankai_pdf_han_script` filter says 'jp' or 'tc').
	 *
	 * @param string $text Document text or HTML.
	 * @return string 'jp', 'kr', 'sc', 'tc' or '' when the text has none of those characters.
	 */
	function mankai_pdf_script_for_text( $text ) {
		$text = html_entity_decode( (string) preg_replace( '/<(style|script)\b.*?<\/\1>|<[^>]*>/is', ' ', (string) $text ), ENT_QUOTES, 'UTF-8' );
		if ( 1 === preg_match( '/[\p{Hiragana}\p{Katakana}]/u', $text ) ) {
			return 'jp';
		}
		if ( 1 === preg_match( '/\p{Hangul}/u', $text ) ) {
			return 'kr';
		}
		if ( 1 !== preg_match( '/\p{Han}/u', $text ) ) {
			return '';
		}

		/**
		 * The script for text that has Han characters and no kana or Hangul, in a document whose language is not Chinese.
		 *
		 * @param string $script 'sc' by default; 'tc' or 'jp' are also valid.
		 */
		$script = function_exists( 'apply_filters' ) ? (string) apply_filters( 'mankai_pdf_han_script', 'sc' ) : 'sc';
		return in_array( $script, array( 'jp', 'tc' ), true ) ? $script : 'sc';
	}
}

if ( ! function_exists( 'mankai_pdf_prepare_html' ) ) {
	/**
	 * A PDF's HTML, ready for Dompdf: when the document's language does not need a CJK font but its text has CJK
	 * characters (and a font for them exists), the CJK family is put first in every font-family and the script is
	 * remembered for mankai_pdf_register_fonts(). Anything else comes back unchanged. Call it before loadHtml().
	 *
	 * @param string $html The document.
	 * @return string
	 */
	function mankai_pdf_prepare_html( $html ) {
		$html = (string) $html;
		mankai_pdf_text_script( '' );
		if ( '' !== mankai_pdf_current_script() ) {
			return $html;
		}
		$script = mankai_pdf_script_for_text( $html );
		if ( '' === $script || '' === mankai_pdf_script_font_files( $script )['normal'] ) {
			return $html;
		}
		mankai_pdf_text_script( $script );
		return (string) preg_replace( '/(font-family\s*:\s*)/i', '${1}' . mankai_pdf_family_name( $script ) . ', ', $html );
	}
}

if ( ! function_exists( 'mankai_pdf_load_html' ) ) {
	/**
	 * Load a document into a Dompdf made by mankai_pdf_new_dompdf(): the same as loadHtml(), after
	 * mankai_pdf_prepare_html() and, when the text needed a CJK font the language did not, its registration.
	 *
	 * @param \Dompdf\Dompdf $dompdf Instance from mankai_pdf_new_dompdf().
	 * @param string         $html   The document.
	 * @return void
	 */
	function mankai_pdf_load_html( $dompdf, $html ) {
		$html = mankai_pdf_prepare_html( $html );
		if ( '' !== mankai_pdf_text_script() ) {
			mankai_pdf_register_fonts( $dompdf );
		}
		$dompdf->loadHtml( $html );
	}
}

if ( ! function_exists( 'mankai_pdf_new_dompdf' ) ) {
	/**
	 * A Dompdf with the plugin's safe options and the language's CJK font registered, ready for loadHtml().
	 *
	 * @param array<string,mixed> $extra Options merged on top of mankai_pdf_safe_dompdf_options().
	 * @return \Dompdf\Dompdf
	 */
	function mankai_pdf_new_dompdf( array $extra = array() ) {
		$dompdf = new \Dompdf\Dompdf( function_exists( 'mankai_pdf_safe_dompdf_options' ) ? mankai_pdf_safe_dompdf_options( $extra ) : $extra );
		mankai_pdf_register_fonts( $dompdf );
		return $dompdf;
	}
}

if ( ! function_exists( 'mankai_pdf_register_fonts' ) ) {
	/**
	 * Register the language's CJK font with a Dompdf instance as its own family, mankai_pdf_family_name() (regular and bold).
	 * Call it before loadHtml()/render(). Does nothing when the language needs none or no file is found.
	 *
	 * @param \Dompdf\Dompdf $dompdf The instance the PDF is made with.
	 * @return bool Whether the family was registered.
	 */
	function mankai_pdf_register_fonts( $dompdf ) {
		$script = mankai_pdf_current_script();
		$text   = mankai_pdf_text_script( null );
		mankai_pdf_text_script( '' );
		$script = '' !== $script ? $script : $text;
		if ( '' === $script || ! is_object( $dompdf ) || ! method_exists( $dompdf, 'getFontMetrics' ) ) {
			return false;
		}
		$files = mankai_pdf_script_font_files( $script );
		if ( '' === $files['normal'] ) {
			return false;
		}
		$metrics = $dompdf->getFontMetrics();
		$done    = true;
		try {
			foreach ( array( 'normal', 'bold' ) as $weight ) {
				$done = $metrics->registerFont(
					array(
						'family' => mankai_pdf_family_name( $script ),
						'weight' => $weight,
						'style'  => 'normal',
					),
					$files[ $weight ]
				) && $done;
			}
		} catch ( \Throwable $e ) {
			// A font that will not load must never stop the PDF: it prints in the DejaVu fallback.
			return false;
		}
		return $done;
	}
}
