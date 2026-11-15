<?php
/**
 * The gallery editor's answer (resource `gallery_editor`, gallery-editor.php): one shape function per part of the
 * page. A shape names every field it sends (tests/AppGalleryEditorTest.php fixes the key lists), takes data from the
 * editor's own functions (src/features/galleries/editor-data.php and the markup helpers' data steps) and never parses
 * markup. A piece the old scripts replace with markup the server answers is sent as `{ html }` from
 * mankai_app_pane_html().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

/**
 * Server-made markup for one piece of the editor: what a markup helper prints, captured and checked
 * (mankai_app_pane_html()).
 *
 * @param callable $render Prints the markup.
 * @return array{html:string}|null Null when the markup is refused (it holds a script or a handler).
 */
function mankai_app_gallery_editor_fragment( $render ) {
	$made = mankai_app_pane_html( $render );
	if ( null === $made ) {
		return null;
	}
	mankai_app_gallery_editor_carried( $made['scripts'] ); // The scripts it queued come up with the editor's own.
	return array( 'html' => $made['html'] );
}

/**
 * The scripts the editor's server-made pieces queued (the one pane model takes them off the queue as each piece is
 * captured): held until the editor's answer names them with its own.
 *
 * @param array<int,array<string,mixed>>|null $add  Entries to hold; null takes all that are held and clears them.
 * @return array<int,array<string,mixed>> The held entries (when taking, the ones that were).
 */
function mankai_app_gallery_editor_carried( $add = array() ) {
	static $held = array();
	if ( null === $add ) {
		$taken = $held;
		$held  = array();
		return $taken;
	}
	$held = array_merge( $held, $add );
	return $held;
}

/**
 * The whole editor, or null when a server-made piece was refused.
 *
 * @param int                 $id      Gallery post ID.
 * @param array<string,mixed> $gallery Gallery record.
 * @param array<string,mixed> $args    The operation's arguments (the redirect flags).
 * @return array<string,mixed>|null
 */
function mankai_app_gallery_editor_shape_open( $id, array $gallery, array $args ) {
	mankai_app_gallery_editor_carried( null );
	$styles_before = function_exists( 'wp_styles' ) ? (array) wp_styles()->queue : array();
	$images = mankai_gallery_visible_rows( mankai_portal_get_gallery_images( $id ) ); // Photos and videos (media-kind.php).
	$title  = $gallery['post_title'] ? $gallery['post_title'] : sprintf( /* translators: %d: gallery ID */ __( 'Gallery #%d', 'mankai-crm' ), $id );
	$view   = mankai_portal_gallery_editor_view_state( $id, $gallery, $images );
	$bar    = mankai_app_gallery_editor_shape_bar( $id, $gallery, $title );
	$rail   = mankai_app_gallery_editor_shape_rail( $id, $view['gallery'], $images, $view );
	$main   = mankai_app_gallery_editor_shape_main( $id, $view['gallery'], $images, $view );
	if ( null === $bar || null === $rail || null === $main ) {
		return null;
	}
	$scripts = mankai_app_gallery_editor_scripts( $id, $view );
	if ( null === $scripts ) {
		return null;
	}
	return mankai_app_gallery_editor_printed(
		array(
			'id'      => (int) $id,
			'title'   => (string) $title,
			'version' => mankai_app_gallery_editor_version( $gallery, $images ),
			'notices' => mankai_app_gallery_editor_shape_notices( $id, $args ),
			'form'    => mankai_app_gallery_editor_shape_form( $id ),
			'bar'     => $bar,
			'rail'    => $rail,
			'main'    => $main,
			'panel'   => mankai_app_gallery_editor_shape_panel(),
			'scripts' => $scripts,
			'styles'  => mankai_app_gallery_editor_styles( $styles_before ),
		)
	);
}

/**
 * The stylesheets the editor's pieces queued while the answer was made (a paid module's switch or video tile queues its
 * own, as the PHP page prints them in its footer): the plugin's own files only, each with its address and version, taken
 * off the queue. The browser adds the ones the page does not have, as the PHP page's footer would, and takes them away
 * when the editor is left.
 *
 * @param string[] $before The style queue before the answer was made.
 * @return array<int,array{handle:string,src:string}>
 */
function mankai_app_gallery_editor_styles( array $before ) {
	if ( ! function_exists( 'wp_styles' ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return array();
	}
	$styles = wp_styles();
	$own    = trailingslashit( (string) MANKAI_PORTAL_URL );
	$new    = array_values( array_diff( (array) $styles->queue, $before ) );
	$out    = array();
	foreach ( $new as $handle ) {
		$reg = $styles->registered[ $handle ] ?? null;
		if ( is_object( $reg ) && is_string( $reg->src ) && 0 === strpos( $reg->src, $own ) && '.css' === substr( strtok( $reg->src, '?' ), -4 ) ) {
			$out[] = array(
				'handle' => (string) $handle,
				'src'    => $reg->ver ? add_query_arg( 'ver', rawurlencode( (string) $reg->ver ), $reg->src ) : $reg->src,
			);
		}
	}
	$styles->queue = array_values( array_diff( (array) $styles->queue, $new ) );
	return $out;
}

/**
 * Text as the page shows it: a title WordPress stored with entities in it (a dash is `&#8211;`) is printed through
 * esc_html(), which keeps a valid entity, so the person reads the character. The browser sets text as text, so the
 * entities are read here, once, in every field that is text. Markup (`html`), addresses, picture sources, and the
 * guard attributes are left as they are.
 *
 * @param mixed  $value A part of the answer.
 * @param string $key   The key it sits under.
 * @return mixed
 */
function mankai_app_gallery_editor_printed( $value, $key = '' ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $name => $part ) {
			$value[ $name ] = in_array( $name, array( 'panel', 'scripts' ), true ) ? $part : mankai_app_gallery_editor_printed( $part, (string) $name );
		}
		return $value;
	}
	$skip = in_array( $key, array( 'html', 'src', 'srcset', 'sizes', 'accept', 'version' ), true ) || 'url' === substr( $key, -3 );
	return is_string( $value ) && ! $skip && false !== strpos( $value, '&' ) ? html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : $value;
}

/**
 * The editor's scripts as data, in the one pane model's shape (pane-scripts.php): the helpers the PHP page calls queue
 * them (with the data they give the script), the capture takes them off the queue and names each as
 * `{ handle, src, globals, every }` with its plugin dependencies before it, and the browser's pane host loads them
 * once a page. The scripts the server-made pieces queued come first (they were captured as each piece was made).
 *
 * @param int                 $id   Gallery post ID.
 * @param array<string,mixed> $view mankai_portal_gallery_editor_view_state().
 * @return array<int,array<string,mixed>>|null Null when a script is refused (the editor stays on the PHP page).
 */
function mankai_app_gallery_editor_scripts( $id, array $view ) {
	$made = mankai_app_pane_html(
		static function () use ( $id, $view ) {
			mankai_app_gallery_editor_enqueue_scripts( $id, $view );
		}
	);
	$list = array();
	foreach ( array_merge( mankai_app_gallery_editor_carried( null ), null === $made ? array() : $made['scripts'] ) as $entry ) {
		$list[ (string) $entry['handle'] ] = $list[ (string) $entry['handle'] ] ?? $entry; // Once each, the first one.
	}
	return null === $made ? null : array_values( $list );
}

/**
 * Queues the scripts the PHP page queues while it prints the editor (each helper is the one the page calls, with the
 * data it gives the script).
 *
 * @param int                 $id   Gallery post ID.
 * @param array<string,mixed> $view mankai_portal_gallery_editor_view_state().
 * @return void
 */
function mankai_app_gallery_editor_enqueue_scripts( $id, array $view ) {
	mankai_portal_gallery_editor_enqueue_lightbox(); // Tiles open in it (edit-screen-lightbox.php).
	mankai_gallery_tile_retry_enqueue(); // A tile whose picture fails to load asks again (preview-sizes.php).
	mankai_gallery_editor_cover_picker_enqueue( $id ); // The dialog the featured box opens.
	mankai_gallery_publish_confirm_enqueue( $id ); // Switching Published on asks first (publish-confirm.php).
	mankai_portal_gallery_editor_enqueue_upload( $id ); // Add photos (or videos) and the uploader.
	mankai_portal_gallery_editor_enqueue_script( $id, $view['ajax_nonce'], $view['cur_status'] );
	mankai_gallery_editor_proofs_enqueue( $id, $view['ajax_nonce'] ); // Remove, proofs, held photos, Deliver and Delete: each asks first.
}

/**
 * The bar: Close, the heading, Preview, Deliver (shown while the gallery can be delivered) and the Actions menu.
 *
 * @param int                 $id      Gallery post ID.
 * @param array<string,mixed> $gallery Gallery record.
 * @param string              $title   Gallery title, or "Gallery #ID".
 * @return array<string,mixed>|null
 */
function mankai_app_gallery_editor_shape_bar( $id, array $gallery, $title ) {
	$parts   = mankai_portal_gallery_editor_bar_parts( $id, $gallery, $title );
	$actions = mankai_app_gallery_editor_fragment(
		static function () use ( $id ) {
			echo mankai_portal_gallery_editor_header_actions( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built (mankai_workspace_header_actions_menu()).
		}
	);
	if ( null === $actions ) {
		return null;
	}
	return array(
		'heading'     => $parts['heading'],
		'close_url'   => mankai_app_url( mankai_portal_gallery_editor_close_url( $id, mankai_admin_portal_url( 'galleries' ) ) ),
		'preview_url' => mankai_app_url( $parts['preview_url'] ),
		'preview_tip' => $parts['preview_tip'],
		'can_deliver' => $parts['can_deliver'],
		'actions'     => $actions,
	);
}

/**
 * The notice after a redirect back from creating or delivering the gallery. Either replaces the other (the delivered
 * one wins), as the page's notice does.
 *
 * @param int                 $id   Gallery post ID.
 * @param array<string,mixed> $args The operation's arguments.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_gallery_editor_shape_notices( $id, array $args ) {
	$out = array();
	if ( ! empty( $args['cp_gallery_created'] ) ) {
		$out = array(
			array(
				'kind' => 'created',
				'text' => __( 'Gallery created. Upload your images below.', 'mankai-crm' ),
			),
		);
	}
	if ( ! empty( $args['saved'] ) ) {
		$out[] = array(
			'kind' => 'saved',
			'text' => __( 'Saved.', 'mankai-crm' ),
		);
	}
	if ( ! empty( $args['cp_gallery_delivered'] ) ) {
		$url = function_exists( 'mankai_portal_gallery_get_public_url' ) ? (string) mankai_portal_gallery_get_public_url( $id ) : '';
		$out = array(
			array(
				'kind'       => 'delivered',
				'lead'       => __( 'Gallery delivered.', 'mankai-crm' ),
				'text'       => mankai_gallery_delivered_notice_text( $id ), // Whether the client was emailed (deliver-confirm.php).
				'link_label' => __( 'Public link:', 'mankai-crm' ),
				'link_url'   => mankai_app_url( $url ),
			),
		);
	}
	return $out;
}

/**
 * What the editor's form posts with: the page's own save check (the Access and Gallery panes post the whole form to the
 * page's address, as on the PHP page) and the address it came from.
 *
 * @param int $id Gallery post ID.
 * @return array{nonce:string,referer:string}
 */
function mankai_app_gallery_editor_shape_form( $id ) {
	return array(
		'nonce'   => wp_create_nonce( 'mankai_portal_gallery_save_' . (int) $id ),
		'referer' => mankai_request_server_uri(),
	);
}

/**
 * The side panels' guard attributes (the sheet asks before X, the backdrop or Esc), as the page prints them.
 *
 * @return array<string,string>
 */
function mankai_app_gallery_editor_shape_panel() {
	$attrs = (string) mankai_portal_unsaved_guard_panel_attrs(
		'#cp-g-module-panel-close',
		'#cp-g-module-backdrop',
		array(
			'restore' => true,
			'save'    => '[data-cp-g-save]',
		)
	);
	$out   = array();
	if ( preg_match_all( '/([a-z0-9-]+)="([^"]*)"/', $attrs, $found, PREG_SET_ORDER ) ) {
		foreach ( $found as $one ) {
			$out[ $one[1] ] = html_entity_decode( $one[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
	}
	return $out;
}

/**
 * The rail: the switches, the featured image, the Images and Selections counts, the module cards and the panes.
 *
 * @param int                            $id      Gallery post ID.
 * @param array<string,mixed>            $gallery Gallery record (the view's, with the cover blob filled in).
 * @param array<int,array<string,mixed>> $images  Its photos.
 * @param array<string,mixed>            $view    mankai_portal_gallery_editor_view_state().
 * @return array<string,mixed>|null
 */
function mankai_app_gallery_editor_shape_rail( $id, array $gallery, array $images, array $view ) {
	$hint  = mankai_app_gallery_editor_fragment(
		static function () use ( $gallery ) {
			mankai_gallery_proofs_ready_editor_hint( $gallery ); // "Publishing emails Priya ..." (proofs-ready.php).
		}
	);
	$panes = mankai_app_gallery_editor_shape_panes( $id, $gallery, $images, $view );
	if ( null === $hint || null === $panes ) {
		return null;
	}
	$frozen = function_exists( 'mankai_gallery_client_view_is_frozen' ) && mankai_gallery_client_view_is_frozen( $gallery );
	return array(
		'publish'    => mankai_portal_gallery_editor_publish_parts( $gallery ),
		'proofs'     => $hint,
		'public'     => array(
			'on'  => (bool) $view['has_token'],
			'url' => (string) $view['public_url'],
		),
		'cover_url'  => mankai_app_url( $view['cover_url'] ),
		'cover'      => array(
			'id'      => (int) $view['cover_id'],
			'blob_id' => (int) $view['cover_blob_id'],
		),
		'cover_lede' => $frozen
			? __( 'Your client sees the new cover when you deliver.', 'mankai-crm' )
			: __( 'It shows at the top of the client’s gallery and on the gallery’s card.', 'mankai-crm' ),
		'counts'     => array(
			'images'     => (string) $view['img_count'],
			'selections' => (string) $view['sel_count'],
		),
		'cards'      => mankai_portal_gallery_editor_module_cards( $gallery, $view['details_preview'], $view['cur_mode'], $view['linked_session_title'], $view['expiry_label'], $view['has_gallery_pw'], $view['booking'] ),
		'panes'      => $panes,
	);
}

/**
 * The module panes: Access, Gallery settings, Booking details, Questionnaire, and the pick names pane.
 *
 * @param int                            $id      Gallery post ID.
 * @param array<string,mixed>            $gallery Gallery record.
 * @param array<int,array<string,mixed>> $images  Its photos.
 * @param array<string,mixed>            $view    mankai_portal_gallery_editor_view_state().
 * @return array<string,mixed>|null
 */
function mankai_app_gallery_editor_shape_panes( $id, array $gallery, array $images, array $view ) {
	$expiry  = mankai_app_gallery_editor_fragment(
		static function () use ( $id, $gallery ) {
			mankai_portal_gallery_expiry_editor_field( $id, $gallery ); // Date and its pills, one hint, Email the client (expiry-editor.php).
		}
	);
	$after   = mankai_app_gallery_editor_fragment(
		static function () use ( $gallery ) {
			/** This action is documented in src/features/galleries/edit-screen-panes.php. */
			do_action( 'mankai_portal_gallery_editor_client_options_after', $gallery );
		}
	);
	$names   = mankai_app_gallery_editor_fragment(
		static function () use ( $id, $images ) {
			mankai_gallery_pick_names_pane( $id, $images );
		}
	);
	$booking = $view['booking'];
	$answers = mankai_app_gallery_editor_fragment(
		static function () use ( $booking ) {
			echo (string) ( $booking['q_html'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the builder returns escaped HTML.
		}
	);
	if ( null === $expiry || null === $after || null === $names || null === $answers ) {
		return null;
	}
	$linked = (int) $view['linked_session_id'];
	return array(
		'access'        => array(
			'linked_id'    => $linked,
			'linked_title' => (string) $view['linked_session_title'],
			'linked_date'  => $linked ? mankai_app_gallery_editor_session_day( $linked ) : '',
			'options'      => mankai_portal_gallery_editor_session_options( (int) $id, $linked ),
			'expiry'       => $expiry,
			'has_password' => (bool) $view['has_gallery_pw'],
		),
		'settings'      => mankai_app_gallery_editor_shape_settings( $gallery, $view, $after ),
		'booking'       => mankai_app_gallery_editor_shape_booking( $view['booking'] ),
		'questionnaire' => array(
			'state' => ! empty( $booking['q_html'] ) ? 'answers' : ( ! empty( $booking['has_questionnaire'] ) ? 'waiting' : 'none' ),
			'html'  => $answers['html'],
		),
		'pick_names'    => $names,
	);
}

/**
 * A session's day in the studio's date format ('' when it has none).
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_app_gallery_editor_session_day( $session_id ) {
	$day = get_post_meta( $session_id, 'mankai_session_date', true );
	return $day ? (string) date_i18n( get_option( 'date_format' ), strtotime( (string) $day ) ) : '';
}

/**
 * The Gallery pane: title, mode, the four switches, the included photos, the selection limit and the extra photo rate.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @param array<string,mixed> $view    mankai_portal_gallery_editor_view_state().
 * @param array{html:string}  $after   What an add-on prints at the end of Client options.
 * @return array<string,mixed>
 */
function mankai_app_gallery_editor_shape_settings( array $gallery, array $view, array $after ) {
	$booking = $view['booking'];
	$toggles = array();
	foreach ( array( 'watermark_enabled', 'protection_enabled', 'selection_enabled', 'print_ordering_enabled' ) as $field ) {
		$toggles[] = array(
			'field' => $field,
			'on'    => ! empty( $gallery[ $field ] ),
		);
	}
	$mode = mankai_portal_gallery_editor_mode_words();
	return array(
		'title'           => (string) $gallery['post_title'],
		'mode'            => (string) $view['cur_mode'],
		'mode_hints'      => $mode['hints'],
		'mode_popup'      => $mode['popup'],
		'toggles'         => $toggles,
		'has_session'     => ! empty( $booking['has_session'] ),
		'included'        => ! empty( $booking['has_session'] ) ? (string) ( $booking['included_label'] ?? '' ) : '',
		'selection_limit' => (string) ( $gallery['selection_limit'] ?? 0 ),
		'rate'            => mankai_portal_gallery_editor_rate_parts( $gallery ),
		'after'           => $after,
	);
}

/**
 * The Booking details pane: the client, the session, and the paperwork rows, or that no session is linked.
 *
 * @param array<string,mixed> $booking Booking facts (mankai_portal_gallery_editor_booking_facts()).
 * @return array<string,mixed>
 */
function mankai_app_gallery_editor_shape_booking( array $booking ) {
	if ( empty( $booking['has_session'] ) ) {
		return array( 'has_session' => false );
	}
	$parts = mankai_portal_gallery_editor_booking_parts( $booking );
	$rows  = array();
	if ( ! empty( $booking['has_questionnaire'] ) ) {
		$rows[] = array(
			'key'    => 'questionnaire',
			'title'  => __( 'Questionnaire', 'mankai-crm' ),
			'sub'    => $parts['q_sub'],
			'status' => array(
				'label' => (string) ( $booking['q_status'] ?? '' ),
				'class' => (string) ( $booking['q_status_class'] ?? 'cp-admin-status--warning' ),
			),
			'amount' => '',
			'nested' => 'questionnaire',
		);
	}
	if ( ! empty( $booking['has_contract'] ) ) {
		$rows[] = array(
			'key'    => 'contract',
			'title'  => __( 'Contract', 'mankai-crm' ),
			'sub'    => (string) ( $booking['contract_sub'] ?? '' ),
			'status' => array(
				'label' => (string) ( $booking['contract_status'] ?? '' ),
				'class' => (string) ( $booking['contract_class'] ?? 'cp-admin-status--neutral' ),
			),
			'amount' => '',
			'nested' => '',
		);
	}
	$rows[] = array(
		'key'    => 'payment',
		'title'  => __( 'Payment', 'mankai-crm' ),
		'sub'    => '',
		'status' => array(
			'label' => (string) ( $booking['paid_label'] ?? '' ),
			'class' => (string) ( $booking['paid_class'] ?? 'cp-admin-status--neutral' ),
		),
		'amount' => $parts['pay_amount'],
		'nested' => '',
	);
	return array(
		'has_session' => true,
		'client'      => array(
			'name'  => (string) ( $booking['client'] ?? '' ),
			'email' => (string) ( $booking['client_email'] ?? '' ),
			'phone' => (string) ( $booking['client_phone'] ?? '' ),
			'url'   => mankai_app_url( $booking['client_url'] ?? '' ),
		),
		'session'     => array(
			'title'         => $parts['title'],
			'day'           => (string) ( $booking['day'] ?? '' ),
			'when'          => $parts['when'],
			'status'        => array(
				'label' => (string) ( $booking['status_label'] ?? '' ),
				'class' => (string) ( $booking['status_class'] ?? 'cp-admin-status--neutral' ),
			),
			'location'      => (string) ( $booking['location'] ?? '' ),
			'included_fact' => $parts['included_fact'],
			'notes'         => (string) ( $booking['notes'] ?? '' ),
		),
		'rows'        => $rows,
		'session_url' => mankai_app_url( $booking['session_url'] ?? '' ),
	);
}

/**
 * The canvas: the watermark warning, the proofs bar and held photos, the status row, the Add photos button, the
 * tiles and the Selections panel.
 *
 * @param int                            $id      Gallery post ID.
 * @param array<string,mixed>            $gallery Gallery record.
 * @param array<int,array<string,mixed>> $images  Its photos.
 * @param array<string,mixed>            $view    mankai_portal_gallery_editor_view_state().
 * @return array<string,mixed>|null
 */
function mankai_app_gallery_editor_shape_main( $id, array $gallery, array $images, array $view ) {
	$pieces = array(
		'warning'    => static function () use ( $gallery ) {
			mankai_gallery_wm_echo_editor_warning( $gallery ); // Watermark on, but nothing is stamped or clients see no previews (watermark-serve.php).
		},
		'bar'        => static function () use ( $id, $gallery ) {
			mankai_gallery_editor_echo_proofs_block( 'bar', $id, $gallery ); // Picks in: what the client still sees, and Remove proofs.
		},
		'held'       => static function () use ( $id, $gallery ) {
			mankai_gallery_editor_echo_proofs_block( 'held', $id, $gallery ); // The proofs taken out and kept, with Put back.
		},
		'selections' => static function () use ( $id, $gallery, $images ) {
			mankai_gallery_staff_selections_panel( $id, $gallery, $images );
		},
	);
	$made   = array();
	foreach ( $pieces as $name => $render ) {
		$made[ $name ] = mankai_app_gallery_editor_fragment( $render );
		if ( null === $made[ $name ] ) {
			return null;
		}
	}
	$tiles = mankai_app_gallery_editor_shape_tiles( $id, $images, $view );
	if ( null === $tiles ) {
		return null;
	}
	$lead   = mankai_portal_gallery_editor_lead_parts( $gallery, $images );
	$stages = array();
	foreach ( $lead['stages'] as $line ) {
		$stage = mankai_app_gallery_editor_fragment(
			static function () use ( $line ) {
				echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_portal_gallery_staff_stage_line() returns escaped markup.
			}
		);
		if ( null === $stage ) {
			return null;
		}
		$stages[] = $stage;
	}
	return array(
		'warning'     => $made['warning'],
		'proofs_bar'  => $made['bar'],
		'proofs_held' => $made['held'],
		'count'       => $lead['count'],
		'stages'      => $stages,
		'upload'      => mankai_portal_gallery_editor_upload_parts(),
		'illust'      => function_exists( 'mankai_illust_parts' ) ? mankai_illust_parts( 'empty-gallery', array( 'placement' => 'status' ) ) : null,
		'tiles'       => $tiles,
		'selections'  => $made['selections'],
	);
}

/**
 * The tiles: each photo with the picture addresses PHP signs, and a video's tile as the video module's server-made
 * markup (the video module's, or the free one, video-editor-tile.php).
 *
 * @param int                            $id     Gallery post ID.
 * @param array<int,array<string,mixed>> $images Its photos (and videos).
 * @param array<string,mixed>            $view   mankai_portal_gallery_editor_view_state().
 * @return array<int,array<string,mixed>>|null
 */
function mankai_app_gallery_editor_shape_tiles( $id, array $images, array $view ) {
	$out = array();
	foreach ( mankai_portal_gallery_editor_tile_rows( $images, $view['cover_blob_id'], $view['cover_id_grid'], $view['cur_status'] ) as $row ) {
		if ( $row['video'] ) {
			$piece = mankai_app_gallery_editor_fragment(
				static function () use ( $id, $row ) {
					mankai_gallery_video_echo_editor_tile( (int) $id, $row['img'], $row['tile'] ); // The module's tile, or the free one (video-editor-tile.php).
				}
			);
			if ( null === $piece ) {
				return null;
			}
			$out[] = array(
				'kind' => 'html',
				'html' => $piece['html'],
			);
			continue;
		}
		$part  = mankai_portal_gallery_editor_tile_parts( $id, $row['img'], $row['tile'] );
		$out[] = array(
			'kind'     => 'photo',
			'att_id'   => $part['att_id'],
			'blob_id'  => $part['blob_id'],
			'filename' => $part['filename'],
			'bytes'    => $part['bytes'],
			'cover'    => $part['is_cover'],
			'selected' => $part['selected'],
			'view_url' => mankai_app_url( $part['show_url'] ),
			'ar'       => (string) $part['ar'],
			'src'      => mankai_app_url( $part['preview']['src'] ),
			'srcset'   => (string) ( $part['preview']['srcset'] ?? '' ),
			'sizes'    => (string) ( $part['preview']['sizes'] ?? '' ),
		);
	}
	return $out;
}

/**
 * The editor's words (the `strings` operation).
 *
 * @return array<string,string>
 */
function mankai_app_gallery_editor_words() {
	return array(
		'close'              => __( 'Close', 'mankai-crm' ),
		'preview'            => __( 'Preview', 'mankai-crm' ),
		'deliver'            => __( 'Deliver', 'mankai-crm' ),
		'rail_label'         => __( 'Gallery controls', 'mankai-crm' ),
		'public_link'        => __( 'Public link', 'mankai-crm' ),
		'copy_link'          => __( 'Copy link', 'mankai-crm' ),
		'featured'           => __( 'Featured image', 'mankai-crm' ),
		'featured_hint'      => __( 'Hover over an image and click the star icon to select your featured image.', 'mankai-crm' ),
		'featured_title'     => __( 'Choose a cover from this gallery', 'mankai-crm' ),
		'cancel'             => __( 'Cancel', 'mankai-crm' ),
		'sections_label'     => __( 'Gallery sections', 'mankai-crm' ),
		'images'             => __( 'Images', 'mankai-crm' ),
		'selections'         => __( 'Selections', 'mankai-crm' ),
		'settings_label'     => __( 'Gallery settings', 'mankai-crm' ),
		'session'            => __( 'Session', 'mankai-crm' ),
		'change'             => __( 'Change', 'mankai-crm' ),
		'linked_session'     => __( 'Linked session', 'mankai-crm' ),
		'no_linked_session'  => __( 'No linked session', 'mankai-crm' ),
		'session_hint'       => __( 'Each session can have one gallery. Sessions that already have one are hidden.', 'mankai-crm' ),
		'expiry_password'    => __( 'Expiry & password', 'mankai-crm' ),
		'password'           => __( 'Password', 'mankai-crm' ),
		'password_set'       => __( 'Set. Type to replace', 'mankai-crm' ),
		'password_optional'  => __( 'Optional', 'mankai-crm' ),
		'password_remove'    => __( 'Remove password', 'mankai-crm' ),
		'password_hint'      => __( 'Clients need it to open the gallery.', 'mankai-crm' ),
		'save_access'        => __( 'Save access', 'mankai-crm' ),
		'name'               => __( 'Name', 'mankai-crm' ),
		'title_label'        => __( 'Title', 'mankai-crm' ),
		'delivery'           => __( 'Delivery', 'mankai-crm' ),
		'gallery_mode'       => __( 'Gallery mode', 'mankai-crm' ),
		'about_modes'        => __( 'About gallery modes', 'mankai-crm' ),
		'mode_proofing'      => __( 'Proofing first', 'mankai-crm' ),
		'mode_finished'      => __( 'Finished photos only', 'mankai-crm' ),
		'client_options'     => __( 'Client options', 'mankai-crm' ),
		'watermark_enabled'  => __( 'Watermark images', 'mankai-crm' ),
		'protection_enabled' => __( 'Download protection', 'mankai-crm' ),
		'selection_enabled'  => __( 'Client selections', 'mankai-crm' ),
		'print_enabled'      => __( 'Print ordering', 'mankai-crm' ),
		'included_with'      => __( 'Included with session', 'mankai-crm' ),
		'no_session_linked'  => __( 'No session linked', 'mankai-crm' ),
		'selection_limit'    => __( 'Selection limit', 'mankai-crm' ),
		'limit_with_session' => __( 'A higher number gives this client more. 0 uses the session’s count.', 'mankai-crm' ),
		'limit_unlimited'    => __( '0 = unlimited', 'mankai-crm' ),
		'photo_rate'         => __( 'Additional photo rate', 'mankai-crm' ),
		'save'               => __( 'Save', 'mankai-crm' ),
		'link_session'       => __( 'Link a session', 'mankai-crm' ),
		'view_session'       => __( 'View session', 'mankai-crm' ),
		'view_client'        => __( 'View client', 'mankai-crm' ),
		'booking_none'       => __( 'No session is linked to this gallery. Link one in Access to see booking details here.', 'mankai-crm' ),
		'q_waiting'          => __( 'Waiting for the client to submit this questionnaire.', 'mankai-crm' ),
		'q_none'             => __( 'No questionnaire is attached to this session.', 'mankai-crm' ),
		'cover'              => __( 'Cover', 'mankai-crm' ),
		'image_actions'      => __( 'Image actions', 'mankai-crm' ),
		'set_cover'          => __( 'Set as featured image', 'mankai-crm' ),
		'view_image'         => __( 'View image', 'mankai-crm' ),
		'remove_image'       => __( 'Remove image', 'mankai-crm' ),
		'images_empty'       => __( 'No images yet. Click Add photos to get started.', 'mankai-crm' ),
		'back'               => __( 'Back', 'mankai-crm' ),
		'not_found'          => __( 'Gallery not found.', 'mankai-crm' ),
		'load_failed'        => __( 'The gallery could not be loaded.', 'mankai-crm' ),
		'retry'              => __( 'Try again', 'mankai-crm' ),
	);
}
