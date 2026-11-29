<?php
/**
 * SEC-007 — Dompdf hardening shared helpers.
 *
 * Dompdf's `isRemoteEnabled` lets the PDF engine fetch arbitrary URLs referenced by the
 * template (logos, images, CSS). With attacker-influenced branding/template URLs that is
 * an SSRF primitive (internal services, cloud metadata). This module:
 *
 *   - returns Dompdf options with remote fetching DISABLED and a chroot confined to the
 *     uploads dir + plugin dir, so no network or arbitrary-filesystem access occurs; and
 *   - pre-inlines same-site (allowlisted-host) images as base64 data URIs using
 *     wp_safe_remote_get(), which itself blocks private/loopback IPs, so legitimate
 *     branding logos keep rendering without granting Dompdf any network capability.
 *
 * This file is required on demand by the invoice, quote (email + portal letter),
 * and signed-document PDF generators (it is not part of the bootstrap manifest),
 * and all definitions are guarded so it is safe to load once.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Every PDF that is made under these options may be set in a CJK font (src/shared/pdf-fonts.php).
require_once dirname( __DIR__, 2 ) . '/shared/pdf-fonts.php';

if ( ! function_exists( 'mankai_pdf_safe_dompdf_options' ) ) {
	/**
	 * Build safe Dompdf constructor options (remote fetch disabled, chroot confined).
	 *
	 * @param array<string,mixed> $extra Extra/override options merged on top.
	 * @return array<string,mixed>
	 */
	function mankai_pdf_safe_dompdf_options( array $extra = array() ) {
		$chroot = array();
		if ( function_exists( 'wp_get_upload_dir' ) ) {
			$upload = wp_get_upload_dir();
			if ( ! empty( $upload['basedir'] ) ) {
				$chroot[] = rtrim( (string) $upload['basedir'], '/\\' );
			}
		}
		if ( defined( 'MANKAI_PORTAL_DIR' ) ) {
			$chroot[] = rtrim( (string) MANKAI_PORTAL_DIR, '/\\' );
		}

		$base = array(
			// SEC-007: never let the PDF engine make network requests.
			'isRemoteEnabled'         => false,
			'isHtml5ParserEnabled'    => true,
			'defaultFont'             => 'DejaVu Sans',
			'defaultPaperSize'        => 'letter',
			'defaultPaperOrientation' => 'portrait',
		);
		if ( ! empty( $chroot ) ) {
			$base['chroot'] = array_values( array_unique( $chroot ) );
			// The private folder sits inside uploads: a PDF may read logos there, never client files.
			$base['allowedProtocols'] = array(
				'data://' => array( 'rules' => array() ),
				'file://' => array( 'rules' => array( mankai_pdf_local_file_rule( $base['chroot'] ) ) ),
			);
		}

		return array_merge( $base, mankai_pdf_work_dirs(), $extra );
	}
}

if ( ! function_exists( 'mankai_pdf_local_file_rule' ) ) {
	/**
	 * Dompdf's rule for local files: inside one of the allowed folders (as its own chroot check), and
	 * never inside the plugin's folder in uploads, where client files are kept.
	 *
	 * @param string[] $dirs Allowed folders.
	 * @return Closure Takes a file:// URI, returns array( bool, string|null ).
	 */
	function mankai_pdf_local_file_rule( array $dirs ) {
		$private = function_exists( 'mankai_private_media_uploads_home' ) ? mankai_private_media_uploads_home() : '';
		$private = '' !== $private && false !== realpath( $private ) ? wp_normalize_path( (string) realpath( $private ) ) : $private;
		return static function ( $uri ) use ( $dirs, $private ) {
			$real = realpath( str_replace( 'file://', '', (string) $uri ) );
			if ( false === $real ) {
				return array( false, 'File not found.' );
			}
			$real = wp_normalize_path( $real );
			if ( '' !== $private && 0 === strpos( $real . '/', rtrim( $private, '/' ) . '/' ) ) {
				return array( false, 'Private files are never read into a PDF.' );
			}
			foreach ( $dirs as $dir ) {
				$dir = realpath( (string) $dir );
				$dir = false === $dir ? '' : rtrim( wp_normalize_path( $dir ), '/' );
				if ( '' !== $dir && ( wp_normalize_path( $dir ) === $real || 0 === strpos( $real, $dir . '/' ) ) ) {
					return array( true, null );
				}
			}
			return array( false, 'Permission denied.' );
		};
	}
}

if ( ! function_exists( 'mankai_pdf_work_dirs' ) ) {
	/**
	 * Dompdf's font cache and temp folder, in the plugin's uploads folder (never inside the plugin).
	 *
	 * @return array<string,string> Options, or none when the folders can't be made (Dompdf defaults).
	 */
	function mankai_pdf_work_dirs() {
		$home = function_exists( 'mankai_private_media_uploads_home' ) ? mankai_private_media_uploads_home() : '';
		if ( '' === $home || ! function_exists( 'wp_mkdir_p' ) ) {
			return array();
		}
		$fonts = $home . '/pdf-fonts';
		$tmp   = $home . '/pdf-tmp';
		if ( ! wp_mkdir_p( $fonts ) || ! wp_mkdir_p( $tmp ) ) {
			return array();
		}
		mankai_private_media_write_guards( $home );
		mankai_private_media_write_guards( $fonts );
		mankai_private_media_write_guards( $tmp );
		return array(
			'fontDir'   => $fonts,
			'fontCache' => $fonts,
			'tempDir'   => $tmp,
		);
	}
}

if ( ! function_exists( 'mankai_pdf_inline_image_hosts' ) ) {
	/**
	 * Hosts whose images may be inlined into PDFs. Defaults to the site's own host.
	 *
	 * @return string[] Lowercase hostnames.
	 */
	function mankai_pdf_inline_image_hosts() {
		$hosts = array();
		if ( function_exists( 'home_url' ) ) {
			$host = wp_parse_url( home_url(), PHP_URL_HOST );
			if ( is_string( $host ) && '' !== $host ) {
				$hosts[] = strtolower( $host );
			}
		}
		if ( function_exists( 'site_url' ) ) {
			$host = wp_parse_url( site_url(), PHP_URL_HOST );
			if ( is_string( $host ) && '' !== $host ) {
				$hosts[] = strtolower( $host );
			}
		}
		/**
		 * Filter the allowlist of image hosts that may be inlined into generated PDFs.
		 *
		 * @param string[] $hosts Lowercase hostnames.
		 */
		$hosts = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_pdf_inline_image_hosts', $hosts ) : $hosts;
		return is_array( $hosts ) ? array_values( array_unique( array_map( 'strtolower', array_map( 'strval', $hosts ) ) ) ) : array();
	}
}

if ( ! function_exists( 'mankai_pdf_host_is_inlineable' ) ) {
	/**
	 * Whether a URL's host is in the inline allowlist.
	 *
	 * @param string   $url     Absolute URL.
	 * @param string[] $allowed Allowlisted lowercase hosts.
	 * @return bool
	 */
	function mankai_pdf_host_is_inlineable( $url, array $allowed ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}
		return in_array( strtolower( $host ), $allowed, true );
	}
}

if ( ! function_exists( 'mankai_pdf_guess_image_mime' ) ) {
	/**
	 * Resolve an allowed image mime type from a response header or URL extension.
	 *
	 * @param string $content_type Response Content-Type header (may be empty).
	 * @param string $url          Source URL (extension fallback).
	 * @return string Image mime type, or '' if not an allowed image.
	 */
	function mankai_pdf_guess_image_mime( $content_type, $url ) {
		$content_type = strtolower( trim( (string) $content_type ) );
		if ( '' !== $content_type ) {
			$content_type = trim( explode( ';', $content_type )[0] );
			if ( 0 === strpos( $content_type, 'image/' ) ) {
				return $content_type;
			}
		}
		$ext = strtolower( (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		$map = array(
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
		);
		return $map[ $ext ] ?? '';
	}
}

if ( ! function_exists( 'mankai_pdf_fetch_inline_data_uri' ) ) {
	/**
	 * Fetch an allowlisted image and return a base64 data URI, or '' on any failure.
	 *
	 * @param string $url Absolute, same-site URL.
	 * @return string
	 */
	function mankai_pdf_fetch_inline_data_uri( $url ) {
		if ( ! function_exists( 'wp_safe_remote_get' ) ) {
			return '';
		}
		$resp = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 2,
			)
		);
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $resp ) ) {
			return '';
		}
		$code = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $resp ) : 0;
		if ( 200 !== $code ) {
			return '';
		}
		$body = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $resp ) : '';
		if ( '' === $body || strlen( $body ) > 5 * 1024 * 1024 ) {
			return '';
		}
		$ctype = function_exists( 'wp_remote_retrieve_header' ) ? (string) wp_remote_retrieve_header( $resp, 'content-type' ) : '';
		$mime  = mankai_pdf_guess_image_mime( $ctype, $url );
		if ( '' === $mime ) {
			return '';
		}
		// base64 is required to build an RFC 2397 data: URI, not for obfuscation.
		return 'data:' . $mime . ';base64,' . base64_encode( $body ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}

if ( ! function_exists( 'mankai_pdf_inline_local_images' ) ) {
	/**
	 * Replace <img src="http(s)://same-site/..."> with inline data URIs so PDFs render
	 * branding without Dompdf performing any network fetch. Non-allowlisted/remote URLs
	 * are left untouched (and, with remote fetch disabled, simply do not load).
	 *
	 * @param string $html Source HTML.
	 * @return string
	 */
	function mankai_pdf_inline_local_images( $html ) {
		$html = (string) $html;
		if ( '' === $html || false === stripos( $html, '<img' ) ) {
			return $html;
		}
		$allowed = mankai_pdf_inline_image_hosts();
		if ( empty( $allowed ) ) {
			return $html;
		}

		$cache = array();
		return (string) preg_replace_callback(
			'#(<img\b[^>]*?\bsrc\s*=\s*)(["\'])\s*(https?://[^"\'>\s]+)\s*\2#i',
			static function ( $m ) use ( $allowed, &$cache ) {
				$prefix = $m[1];
				$quote  = $m[2];
				$url    = html_entity_decode( $m[3], ENT_QUOTES );

				if ( ! mankai_pdf_host_is_inlineable( $url, $allowed ) ) {
					return $m[0];
				}
				if ( ! array_key_exists( $url, $cache ) ) {
					$cache[ $url ] = mankai_pdf_fetch_inline_data_uri( $url );
				}
				if ( '' === $cache[ $url ] ) {
					return $m[0];
				}
				return $prefix . $quote . $cache[ $url ] . $quote;
			},
			$html
		);
	}
}
