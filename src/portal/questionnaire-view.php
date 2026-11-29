<?php
/**
 * Mankai CRM - Questionnaire Viewer
 *
 * Provides read-only answer display for sessions and leads.
 * Used by both admin and client-facing contexts.
 *
 * Client portal: [mankai_questionnaire] shortcode + routed page
 * Admin: Linked from session edit and lead detail pages
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/questionnaire-submit-input.php';
require_once __DIR__ . '/questionnaire-view-assets.php';

// ─────────────────────────────────────────────────────────────
// CLIENT-FACING: Shortcode + Portal Page
// ─────────────────────────────────────────────────────────────

add_shortcode( 'mankai_questionnaire', 'mankai_fb_questionnaire_shortcode' );
/**
 * Renders questionnaire answers for the client shortcode after the login and ownership checks.
 *
 * @param array $atts Shortcode attributes. The id attribute is the post ID.
 * @return string Answers markup, or a message when the post is missing or access is denied.
 */
function mankai_fb_questionnaire_shortcode( $atts ) {
	$atts    = shortcode_atts( array( 'id' => '' ), $atts, 'mankai_questionnaire' );
	$post_id = empty( $atts['id'] ) ? mankai_request_get_int( 'id' ) : absint( $atts['id'] );

	if ( ! is_user_logged_in() ) {
		return '<p>' . esc_html__( 'Please sign in to view this page.', 'mankai-crm' ) . '</p>';
	}

	if ( ! $post_id ) {
		return '<p>' . esc_html__( 'No questionnaire was specified.', 'mankai-crm' ) . '</p>';
	}

	$user_id = get_current_user_id();
	$post    = get_post( $post_id );
	if ( ! $post ) {
		return '<p>' . esc_html__( 'We could not find that item.', 'mankai-crm' ) . '</p>';
	}

	$owner_id = absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) );
	if ( $owner_id !== $user_id && ! current_user_can( 'manage_options' ) ) {
		return '<p>' . esc_html__( 'You do not have access to this questionnaire.', 'mankai-crm' ) . '</p>';
	}

	return mankai_fb_render_questionnaire_view( $post_id, false );
}

// ─────────────────────────────────────────────────────────────
// ADMIN: AJAX handler to render questionnaire in a modal/page
// ─────────────────────────────────────────────────────────────

/**
 * Whether the current user may load questionnaire answers for this post (session or lead). Staff pass the CRM staff check, never edit_post: CRM post types use capability_type post, so every Editor has edit_post on them.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_fb_current_user_can_view_questionnaire_answers( int $post_id ): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return false;
	}
	$post = get_post( $post_id );
	if ( ! $post ) {
		return false;
	}
	$user_id = get_current_user_id();
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	if ( function_exists( 'mankai_portal_user_can_staff_access_entity' ) && mankai_portal_user_can_staff_access_entity( $user_id, $post_id ) ) {
		return true;
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post->post_type && function_exists( 'mankai_portal_user_can_access_session' ) ) {
		return mankai_portal_user_can_access_session( $user_id, $post_id );
	}
	return false;
}

add_action( 'wp_ajax_mankai_fb_view_questionnaire', 'mankai_fb_ajax_view_questionnaire' );
/**
 * Sends questionnaire answer HTML for the view AJAX request.
 *
 * @return void Sends a JSON response and exits.
 */
function mankai_fb_ajax_view_questionnaire() {
	check_ajax_referer( 'mankai_fb_nonce', 'nonce' );
	$post_id = absint( $_GET['post_id'] ?? $_POST['post_id'] ?? 0 );
	if ( ! $post_id ) {
		wp_send_json_error( array( 'message' => __( 'Something is missing from this request. Please reload and try again.', 'mankai-crm' ) ) );
	}
	if ( ! mankai_fb_current_user_can_view_questionnaire_answers( $post_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have access to these answers.', 'mankai-crm' ) ) );
	}

	$html = mankai_fb_render_questionnaire_view( $post_id, true );
	wp_send_json_success( array( 'html' => $html ) );
}

/**
 * Whether to inject the questionnaire modal (wp-admin ledger OR mkportal front-end shell).
 *
 * @return bool
 */
function mankai_fb_should_print_questionnaire_modal_shell(): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	// Classic wp-admin: Mankai ledger submenu screens.
	if ( is_admin() ) {
		$screen     = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_ok  = $screen && ( strpos( (string) $screen->id, 'mankai-crm-menu' ) !== false );
		$page_param = mankai_request_get_text( 'page' );
		$page_ok    = ( '' !== $page_param && strpos( $page_param, 'mankai-crm-menu' ) === 0 );
		if ( $screen_ok || $page_ok ) {
			return true;
		}
	}
	// mkportal (/mkportal/...) uses template_redirect + wp_footer - admin_footer never runs.
	if ( ! empty( get_query_var( 'mankai_admin_portal' ) ) ) {
		return true;
	}
	// A page the browser draws prints it on every route: a screen reached in place needs its script (CONTRACT.md 5c).
	return ! empty( $GLOBALS['mankai_admin_portal_current_route'] ) || ! empty( $GLOBALS['mankai_admin_portal_isolate_assets'] ) || ( function_exists( 'mankai_app_mounted_route' ) && '' !== mankai_app_mounted_route() );
}

/**
 * Modal shell + script for viewing questionnaire responses without leaving the portal page.
 */
function mankai_fb_questionnaire_modal_print(): void {
	static $printed = false;
	if ( $printed ) {
		return;
	}
	if ( ! mankai_fb_should_print_questionnaire_modal_shell() ) {
		return;
	}
	$printed  = true;
	$ajax_url = admin_url( 'admin-ajax.php' );
	$nonce    = wp_create_nonce( 'mankai_fb_nonce' );
	require_once __DIR__ . '/questionnaire-modal.php';
	mankai_fb_questionnaire_modal_echo();
	// Answers load into the modal over AJAX (their inline scripts never run), so
	// the file preview popup must already be on the page.
	mankai_fb_print_file_viewer_assets();
	mankai_portal_print_script_file(
		'mankai-questionnaire-answers-modal',
		'assets/js/questionnaire-answers-modal.js',
		array(
			'mankaiQview' => array(
				'ajaxUrl' => $ajax_url,
				'nonce'   => $nonce,
				'i18n'    => array(
					'loading'      => esc_html__( 'Loading…', 'mankai-crm' ),
					'unableToLoad' => esc_html__( 'Unable to load responses.', 'mankai-crm' ),
					'networkError' => esc_html__( 'Network error.', 'mankai-crm' ),
				),
			),
		)
	);
}

add_action( 'admin_footer', 'mankai_fb_questionnaire_modal_print', 99 );
add_action( 'wp_footer', 'mankai_fb_questionnaire_modal_print', 99 );

// ─────────────────────────────────────────────────────────────
// ADMIN: Standalone page endpoint (linked from sessions/leads)
// ─────────────────────────────────────────────────────────────

/**
 * WordPress admin URL to the questionnaire answers screen for a session or lead.
 *
 * @param int $post_id Post ID (session or lead).
 * @return string Empty if invalid ID.
 */
function mankai_fb_admin_questionnaire_answers_url( int $post_id ): string {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return '';
	}

	return add_query_arg(
		array(
			'page'    => 'mankai-crm-menu-questionnaire',
			'post_id' => $post_id,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Renders the admin questionnaire answers screen for a session or lead.
 *
 * @return void
 */
function mankai_portal_admin_view_questionnaire_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$post_id = mankai_request_get_int( 'post_id' );
	if ( ! $post_id ) {
		echo '<div class="wrap admin-page-layout cp-admin-wrap cp-qv-admin-page">';
		echo '<div class="notice notice-error is-dismissible cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--error" role="alert"><p>' . esc_html__( 'Missing post ID.', 'mankai-crm' ) . '</p></div>';
		echo '</div>';
		return;
	}

	$post              = get_post( $post_id );
	$back_url          = '';
	$use_portal_parent = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

	if ( $post ) {
		if ( MANKAI_PORTAL_SESSION_CPT === $post->post_type ) {
			$back_url = $use_portal_parent ? mankai_admin_portal_url( 'sessions', array( 'cp_edit_session' => $post_id ) ) : admin_url( 'admin.php?page=mankai-crm-menu-sessions&cp_edit_session=' . $post_id );
		} elseif ( MANKAI_PORTAL_LEAD_CPT === $post->post_type ) {
			if ( $use_portal_parent && function_exists( 'mankai_cal_lead_view_client_url' ) ) {
				$back_url = mankai_cal_lead_view_client_url( $post_id );
			} elseif ( $use_portal_parent ) {
				$back_url = mankai_admin_portal_url(
					'users',
					array(
						'filter'       => 'leads',
						'cp_view_lead' => $post_id,
					)
				);
			} else {
				$back_url = admin_url( 'admin.php?page=mankai-crm-menu-leads&cp_view_lead=' . $post_id );
			}
		}
	}

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-qv-admin-page">';
	if ( $back_url ) {
		mankai_portal_render_back_link( esc_html__( '← Back', 'mankai-crm' ), $back_url );
	}
	echo '<div class="crm-page-head crm-page-head--stack cp-ap-list-page-head">';
	echo '<h1 class="crm-page-head__title">' . esc_html__( 'Questionnaire Answers', 'mankai-crm' ) . '</h1>';
	if ( $post ) {
		echo '<p class="crm-page-head__subtitle">' . esc_html( get_the_title( $post ) ) . '</p>';
	}
	echo '</div>';

	echo mankai_fb_render_questionnaire_view( $post_id, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- answers are escaped where the markup is built.
	echo '</div>';
}


// ─────────────────────────────────────────────────────────────
// RENDER: The actual questionnaire view
// ─────────────────────────────────────────────────────────────

/**
 * The answers view's stylesheet (assets/css/questionnaire-answers.css) as a <link> with the view, once per
 * request. The view prints on portal pages and staff pages, and inside AJAX HTML (the staff popup, panels,
 * calendar), where a link still loads.
 *
 * @return string
 */
function mankai_fb_questionnaire_view_style_tag(): string {
	$rel  = 'assets/css/questionnaire-answers.css';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return '';
	}
	wp_register_style( 'mankai-questionnaire-answers', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), (string) filemtime( $path ) );
	ob_start();
	wp_print_styles( 'mankai-questionnaire-answers' );
	return (string) ob_get_clean();
}

/**
 * Builds the questionnaire answers markup for a session or lead.
 *
 * @param int  $post_id  Session or lead post ID.
 * @param bool $is_admin Whether the markup uses the admin layout.
 * @return string Answers HTML, including an empty state when nothing is on file.
 */
function mankai_fb_render_questionnaire_view( int $post_id, bool $is_admin = false ) {
	$answers = mankai_fb_get_questionnaire_answers( $post_id );
	$form    = function_exists( 'mankai_fb_resolve_questionnaire_form_for_post' )
		? mankai_fb_resolve_questionnaire_form_for_post( $post_id )
		: mankai_fb_get_form_for_post( $post_id );
	$post    = get_post( $post_id );

	if ( empty( $answers ) ) {
		if ( $is_admin ) {
			return '<div class="crm-empty crm-empty--ap-list cp-qv-empty" role="status"><p class="crm-empty__text">' . esc_html__( 'No questionnaire answers on file.', 'mankai-crm' ) . '</p></div>';
		}
		return '<div class="cp-card cp-qf-view-empty"><p class="cp-muted">' . esc_html__( 'No questionnaire answers on file.', 'mankai-crm' ) . '</p></div>';
	}

	$field_map = array();
	if ( $form ) {
		foreach ( mankai_fb_flatten_form_fields( $form ) as $f ) {
			$field_map[ $f['id'] ] = $f;
		}
	}

	$submitted   = $post ? mankai_portal_client_date( 'long', (int) get_post_timestamp( $post ) ) : '';
	$can_chat    = ! $is_admin && function_exists( 'mankai_conv_portal_drawer_should_render' ) && mankai_conv_portal_drawer_should_render();
	$support_url = '';
	if ( ! $is_admin && ! $can_chat && function_exists( 'mankai_portal_get_support_page_url' ) ) {
		$support_url = (string) mankai_portal_get_support_page_url();
	}

	$pdf_url       = '';
	$session_title = $post ? sanitize_text_field( wp_strip_all_tags( (string) get_the_title( $post ) ) ) : '';
	if ( '' === $session_title ) {
		$session_title = __( 'Questionnaire', 'mankai-crm' );
	}
	if ( function_exists( 'mankai_fb_questionnaire_pdf_available' ) && mankai_fb_questionnaire_pdf_available() ) {
		$pdf_url = mankai_fb_questionnaire_pdf_url( $post_id );
	}

	if ( $is_admin ) {
		$html  = mankai_fb_questionnaire_view_style_tag();
		$html .= '<div class="cp-qv cp-qv--admin">';
	} else {
		$html  = mankai_fb_questionnaire_view_style_tag();
		$html .= '<div class="cp-qv">';
		$html .= '<header class="cp-qv-intro">';
		$html .= '<h1 class="cp-qv-title">' . esc_html( $session_title ) . '</h1>';
		$html .= '<p class="cp-qv-lead">';
		$html .= '<span class="cp-qv-kicker">' . esc_html__( 'Questionnaire', 'mankai-crm' ) . '</span>';
		if ( $submitted ) {
			$html .= '<span class="cp-qv-lead__dot" aria-hidden="true">&middot;</span>';
			$html .= '<span>' . esc_html( sprintf( /* translators: %s: submitted date */ __( 'Submitted %s', 'mankai-crm' ), $submitted ) ) . '</span>';
		}
		$html .= '</p>';
		$html .= '</header>';
	}

	$emit_item = static function ( $label, $val, $field ) {
		$display = mankai_fb_format_answer_value( $val, $field, 'html' );
		$out     = '<div class="cp-qv-item">';
		$out    .= '<div class="cp-qv-item__label">' . esc_html( mankai_fb_questionnaire_display_label( (string) $label ) ) . '</div>';
		$out    .= '<div class="cp-qv-item__value' . ( $display ? '' : ' cp-qv-item__value--empty' ) . '">' . ( $display ? $display : esc_html__( 'Not answered', 'mankai-crm' ) ) . '</div>';
		$out    .= '</div>';
		return $out;
	};

	$visible_steps = array();
	if ( $form && ! empty( $form['steps'] ) && is_array( $form['steps'] ) ) {
		foreach ( $form['steps'] as $step ) {
			$step_fields = $step['fields'] ?? array();
			$has_answers = false;
			foreach ( $step_fields as $f ) {
				if ( isset( $answers[ $f['id'] ] ) && ! in_array( $f['type'], array( 'heading', 'paragraph', 'divider', 'hidden' ), true ) ) {
					$has_answers = true;
					break;
				}
			}
			if ( $has_answers ) {
				$visible_steps[] = $step;
			}
		}
	}

	$show_step_titles = count( $visible_steps ) > 1;
	$html            .= '<div class="cp-qv-list">';

	if ( $visible_steps ) {
		foreach ( $visible_steps as $step ) {
			$step_label = trim( (string) ( $step['label'] ?? '' ) );
			if ( $show_step_titles && $step_label && ! mankai_fb_questionnaire_is_generic_step_label( $step_label ) ) {
				$html .= '<div class="cp-qv-step">' . esc_html( mankai_fb_questionnaire_display_label( $step_label ) ) . '</div>';
			}
			foreach ( ( $step['fields'] ?? array() ) as $f ) {
				if ( in_array( $f['type'], array( 'heading', 'paragraph', 'divider', 'hidden' ), true ) ) {
					continue;
				}
				if ( ! isset( $answers[ $f['id'] ] ) ) {
					continue;
				}
				$html .= $emit_item( $f['label'] ?: $f['type'], $answers[ $f['id'] ], $f );
			}
		}
	} else {
		foreach ( $answers as $fid => $val ) {
			$field_def = $field_map[ $fid ] ?? null;
			$label     = $field_def ? ( $field_def['label'] ?: $field_def['type'] ) : $fid;
			$html     .= $emit_item( $label, $val, $field_def );
		}
	}

	$html .= '</div>';

	if ( $is_admin ) {
		$html .= '<div class="cp-qv-footer">';
		if ( $submitted ) {
			$html .= '<span class="cp-qv-meta">' . esc_html( sprintf( /* translators: %s: submitted date */ __( 'Submitted %s', 'mankai-crm' ), $submitted ) ) . '</span>';
		}
		if ( $pdf_url ) {
			$html .= '<a class="cp-qv-print-link" href="' . esc_url( $pdf_url ) . '" download>' . esc_html__( 'Save as PDF', 'mankai-crm' ) . '</a>';
		}
		$html .= '</div>';
	} elseif ( $pdf_url || $can_chat || $support_url ) {
		$html .= '<p class="cp-qv-foot">';
		if ( $pdf_url ) {
			$pdf_name = 'questionnaire-' . sanitize_title( $session_title ? $session_title : (string) $post_id ) . '.pdf';
			$html    .= '<a class="cp-qv-msg" href="' . esc_url( $pdf_url ) . '" download="' . esc_attr( $pdf_name ) . '">' . esc_html__( 'Download as PDF', 'mankai-crm' ) . '</a>';
		} else {
			$html .= '<button type="button" class="cp-qv-msg" onclick="window.print()">' . esc_html_x( 'Print', 'button: print this page', 'mankai-crm' ) . '</button>';
		}
		if ( $can_chat || $support_url ) {
			$html .= '<span class="cp-qv-foot__dot" aria-hidden="true">&middot;</span>';
			if ( $can_chat ) {
				$html .= '<button type="button" class="cp-qv-msg" data-cp-conv-drawer-launch="1">' . esc_html__( 'Message the studio', 'mankai-crm' ) . '</button>';
			} else {
				$html .= '<a class="cp-qv-msg" href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message the studio', 'mankai-crm' ) . '</a>';
			}
		}
		$html .= '</p>';
	}

	$html .= '</div>';

	return $html;
}

/**
 * Sentence-case a questionnaire label when the stored copy is all caps.
 *
 * @param string $label Stored questionnaire label.
 * @return string Trimmed label, sentence-cased when every letter was uppercase.
 */
function mankai_fb_questionnaire_display_label( string $label ): string {
	$label = trim( $label );
	if ( function_exists( 'mankai_portal_replace_em_dashes' ) ) {
		$label = mankai_portal_replace_em_dashes( $label );
	}
	if ( '' === $label ) {
		return $label;
	}
	$letters = preg_replace( '/[^\p{L}]+/u', '', $label );
	if ( ! is_string( $letters ) || '' === $letters ) {
		return $label;
	}
	$upper = preg_replace( '/[^\p{Lu}]+/u', '', $label );
	if ( ! is_string( $upper ) ) {
		return $label;
	}
	$all_upper = function_exists( 'mb_strlen' )
		? mb_strlen( $upper ) === mb_strlen( $letters )
		: strlen( $upper ) === strlen( $letters );
	if ( ! $all_upper ) {
		return $label;
	}
	$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $label ) : strtolower( $label );
	if ( function_exists( 'mb_substr' ) && function_exists( 'mb_strtoupper' ) ) {
		return mb_strtoupper( mb_substr( $lower, 0, 1 ) ) . mb_substr( $lower, 1 );
	}
	return ucfirst( $lower );
}

/**
 * Checks whether a step label is a generic title.
 *
 * @param string $label Step label.
 * @return bool True for details, questionnaire, questionnaire answers, or answers.
 */
function mankai_fb_questionnaire_is_generic_step_label( string $label ): bool {
	$norm = strtolower( trim( $label ) );
	return in_array( $norm, array( 'details', 'questionnaire', 'questionnaire answers', 'answers' ), true );
}

/**
 * Formats a stored questionnaire answer for display.
 *
 * @param mixed      $val     Stored answer.
 * @param array|null $field   Form field definition.
 * @param string     $context html (default), pdf (no scripts or previews), text (plain).
 */
function mankai_fb_format_answer_value( $val, $field = null, $context = 'html' ) {
	$pro = apply_filters( 'mankai_fb_format_answer_value', null, $val, $field, $context );
	if ( is_string( $pro ) ) {
		return $pro;
	}
	$type = is_array( $field ) ? ( $field['type'] ?? '' ) : '';
	// Uploaded files: square previews that open in a popup with a download button.
	if ( 'file_upload' === $type && function_exists( 'mankai_fu_render_file_tiles' ) ) {
		return mankai_fu_render_file_tiles( $val, (string) $context );
	}
	if ( is_array( $val ) ) {
		if ( empty( $val ) ) return '';
		if ( 'file_upload' === $type ) {
			$links = array();
			foreach ( $val as $att_id ) {
				$att_id = absint( $att_id );
				if ( ! $att_id ) {
					continue;
				}
				$url     = function_exists( 'mankai_private_media_delivery_url' )
					? mankai_private_media_delivery_url( $att_id )
					: wp_get_attachment_url( $att_id );
				$name    = basename( get_attached_file( $att_id ) ? get_attached_file( $att_id ) : __( 'File', 'mankai-crm' ) );
				$links[] = $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $name ) . '</a>' : esc_html( $name );
			}
			return implode( '<br>', $links );
		}
		return esc_html( function_exists( 'mankai_portal_replace_em_dashes' ) ? mankai_portal_replace_em_dashes( implode( ', ', $val ) ) : implode( ', ', $val ) );
	}

	$str = (string) $val;
	if ( function_exists( 'mankai_portal_replace_em_dashes' ) ) {
		$str = mankai_portal_replace_em_dashes( $str );
	}
	if ( '' === trim( $str ) ) return '';

	return nl2br( esc_html( $str ) );
}


// ─────────────────────────────────────────────────────────────
// PRINT: Branded questionnaire PDF (dompdf), includes CRM logo
// ─────────────────────────────────────────────────────────────

/**
 * Whether server-side PDF generation is available (dompdf autoloadable).
 *
 * @return bool
 */
function mankai_fb_questionnaire_pdf_available(): bool {
	if ( class_exists( 'Dompdf\\Dompdf' ) ) {
		return true;
	}
	if ( defined( 'MANKAI_PORTAL_DIR' ) ) {
		$autoload = trailingslashit( MANKAI_PORTAL_DIR ) . 'vendor/autoload.php';
		if ( is_readable( $autoload ) ) {
			require_once $autoload;
		}
	}
	return class_exists( 'Dompdf\\Dompdf' );
}

/**
 * Signed URL that streams the questionnaire responses as a branded PDF.
 *
 * @param int $post_id Session or lead post ID.
 * @return string Empty when the ID is invalid.
 */
function mankai_fb_questionnaire_pdf_url( int $post_id ): string {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return '';
	}
	$base = function_exists( 'mankai_portal_get_portal_route_url' )
		? (string) mankai_portal_get_portal_route_url( 'questionnaire_fill' )
		: '';
	if ( '' === $base ) {
		$base = home_url( '/' );
	}
	return wp_nonce_url(
		add_query_arg(
			array(
				'cp_fb_qpdf' => '1',
				'id'         => $post_id,
				'post'       => $post_id,
			),
			$base
		),
		'mankai_fb_qpdf_' . $post_id
	);
}

/**
 * Build the print-ready HTML document for the questionnaire PDF.
 *
 * Table/block layout with inline CSS (dompdf has no flexbox/grid). Includes the
 * CRM logo configured under portal settings.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_fb_questionnaire_build_pdf_html( int $post_id ): string {
	$post_id = absint( $post_id );
	$answers = function_exists( 'mankai_fb_get_questionnaire_answers' ) ? mankai_fb_get_questionnaire_answers( $post_id ) : array();
	$form    = function_exists( 'mankai_fb_resolve_questionnaire_form_for_post' )
		? mankai_fb_resolve_questionnaire_form_for_post( $post_id )
		: ( function_exists( 'mankai_fb_get_form_for_post' ) ? mankai_fb_get_form_for_post( $post_id ) : null );
	$post    = get_post( $post_id );
	$title   = $post ? get_the_title( $post ) : '';

	$logo      = function_exists( 'mankai_portal_get_client_logo_url' ) ? mankai_portal_get_client_logo_url( 'light' ) : '';
	$submitted = $post ? mankai_portal_client_date( 'long', (int) get_post_timestamp( $post ) ) . ' ' . mankai_portal_client_date( 'time', (int) get_post_timestamp( $post ) ) : '';

	$field_map = array();
	if ( $form && function_exists( 'mankai_fb_flatten_form_fields' ) ) {
		foreach ( mankai_fb_flatten_form_fields( $form ) as $f ) {
			$field_map[ $f['id'] ] = $f;
		}
	}

	$emit_item = static function ( $label, $val, $field ) {
		$display = mankai_fb_format_answer_value( $val, $field, 'pdf' );
		$out     = '<div class="qp-qa"><div class="qp-q">' . esc_html( mankai_fb_questionnaire_display_label( (string) $label ) ) . '</div>';
		if ( '' !== (string) $display ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- formatter returns escaped HTML.
			$out .= '<div class="qp-a">' . $display . '</div>';
		} else {
			$out .= '<div class="qp-a qp-a--empty">' . esc_html__( 'Not answered', 'mankai-crm' ) . '</div>';
		}
		return $out . '</div>';
	};

	$sub_parts = array();
	if ( $title ) {
		$sub_parts[] = esc_html( $title );
	}
	if ( $submitted ) {
		/* translators: %s: submitted date/time. */
		$sub_parts[] = esc_html( sprintf( __( 'Submitted %s', 'mankai-crm' ), $submitted ) );
	}

	$body = '';
	if ( $form && ! empty( $form['steps'] ) ) {
		foreach ( $form['steps'] as $step ) {
			$step_fields = $step['fields'] ?? array();
			$has         = false;
			foreach ( $step_fields as $f ) {
				if ( isset( $answers[ $f['id'] ] ) && ! in_array( $f['type'], array( 'heading', 'paragraph', 'divider', 'hidden' ), true ) ) {
					$has = true;
					break;
				}
			}
			if ( ! $has ) {
				continue;
			}
			$step_label = trim( (string) ( $step['label'] ?? '' ) );
			$body      .= '<div class="qp-sec">';
			if ( $step_label && ! mankai_fb_questionnaire_is_generic_step_label( $step_label ) ) {
				$body .= '<div class="qp-sec-h">' . esc_html( mankai_fb_questionnaire_display_label( $step_label ) ) . '</div>';
			}
			foreach ( $step_fields as $f ) {
				if ( in_array( $f['type'], array( 'heading', 'paragraph', 'divider', 'hidden' ), true ) ) {
					continue;
				}
				if ( ! isset( $answers[ $f['id'] ] ) ) {
					continue;
				}
				$body .= $emit_item( $f['label'] ?: $f['type'], $answers[ $f['id'] ], $f );
			}
			$body .= '</div>';
		}
	} else {
		$body .= '<div class="qp-sec">';
		foreach ( (array) $answers as $fid => $val ) {
			$fd    = $field_map[ $fid ] ?? null;
			$label = $fd ? ( $fd['label'] ?: $fd['type'] ) : $fid;
			$body .= $emit_item( $label, $val, $fd );
		}
		$body .= '</div>';
	}

	$css = '@page{margin:48px 44px 56px 44px;}'
		. 'body{font-family:' . ( function_exists( 'mankai_pdf_font_stack' ) ? mankai_pdf_font_stack( 'sans', "'DejaVu Sans',sans-serif" ) : "'DejaVu Sans',sans-serif" ) . ';color:#0f172a;font-size:11px;margin:0;}'
		. '.qp-head{border-bottom:1px solid #e5e7eb;padding-bottom:12px;margin-bottom:4px;}'
		. '.qp-logo{max-height:40px;margin-bottom:10px;}'
		. '.qp-title{font-size:18px;font-weight:600;margin:0 0 4px;color:#0f172a;}'
		. '.qp-sub{font-size:10px;color:#64748b;margin:0;}'
		. '.qp-sec{margin:0;}'
		. '.qp-sec-h{margin:16px 0 2px;padding:0;background:none;border:none;font-size:11px;font-weight:600;color:#0f172a;}'
		. '.qp-qa{padding:12px 0;border:none;border-bottom:1px solid #eef1f4;}'
		. '.qp-qa:last-child{border-bottom:none;padding-bottom:0;}'
		. '.qp-q{font-size:10px;color:#64748b;text-transform:none;letter-spacing:0;margin:0 0 3px;}'
		. '.qp-a{font-size:12px;line-height:1.5;color:#0f172a;}'
		. '.qp-a--empty{color:#94a3b8;font-style:italic;}';

	$html  = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' . $css . '</style></head><body>';
	$html .= '<div class="qp-head">';
	$html .= $logo ? '<img class="qp-logo" src="' . esc_url( $logo ) . '" alt="" />' : '<p class="qp-sub">' . esc_html( mankai_portal_get_studio_name() ) . '</p>';
	$html .= '<div class="qp-title">' . esc_html__( 'Questionnaire responses', 'mankai-crm' ) . '</div>';
	if ( ! empty( $sub_parts ) ) {
		$html .= '<p class="qp-sub">' . implode( '&nbsp;&nbsp;&middot;&nbsp;&nbsp;', $sub_parts ) . '</p>';
	}
	$html .= '</div>';
	$html .= $body;
	$html .= '</body></html>';

	return $html;
}

/**
 * Render the questionnaire PDF to bytes.
 *
 * @param int $post_id Post ID.
 * @return array{bytes:string,filename:string}|null
 */
function mankai_fb_questionnaire_generate_pdf( int $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! mankai_fb_questionnaire_pdf_available() ) {
		return null;
	}
	// The PDF engine never fetches URLs (client answers can hold any URL); the studio logo is inlined first.
	require_once trailingslashit( MANKAI_PORTAL_DIR ) . 'src/features/private-media/pdf-security.php';
	$html = mankai_fb_questionnaire_build_pdf_html( $post_id );
	if ( function_exists( 'mankai_pdf_inline_local_images' ) ) {
		$html = mankai_pdf_inline_local_images( $html );
	}
	try {
		$dompdf = mankai_pdf_new_dompdf();
		mankai_pdf_load_html( $dompdf, $html );
		$dompdf->render();
		$post  = get_post( $post_id );
		$slug  = $post ? sanitize_title( get_the_title( $post ) ) : '';
		$fname = 'questionnaire-' . ( $slug ?: (string) $post_id ) . '.pdf';
		return array(
			'bytes'    => (string) $dompdf->output(),
			'filename' => $fname,
		);
	} catch ( \Throwable $e ) {
		mankai_log( 'Mankai questionnaire PDF error: ' . $e->getMessage() );
		return null;
	}
}

/**
 * Admin-post handler: stream the questionnaire PDF as a download.
 *
 * @return void
 */
function mankai_fb_maybe_stream_questionnaire_pdf() {
	if ( ! mankai_request_get_filled( 'cp_fb_qpdf' ) ) {
		return;
	}
	mankai_fb_questionnaire_pdf_download();
}
add_action( 'init', 'mankai_fb_maybe_stream_questionnaire_pdf', 4 );

/**
 * Streams the questionnaire PDF after the nonce and access checks.
 *
 * @return void Sends the PDF or an error page, then exits.
 */
function mankai_fb_questionnaire_pdf_download() {
	$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
	if ( ! $post_id ) {
		$post_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
	}
	if ( ! $post_id ) {
		wp_die( esc_html__( 'Invalid request.', 'mankai-crm' ), '', array( 'response' => 400 ) );
	}
	$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'mankai_fb_qpdf_' . $post_id ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	if ( ! mankai_fb_current_user_can_view_questionnaire_answers( $post_id ) ) {
		wp_die( esc_html__( 'You do not have access to these answers.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	$pdf = mankai_fb_questionnaire_generate_pdf( $post_id );
	if ( ! $pdf || '' === $pdf['bytes'] ) {
		wp_die( esc_html__( 'PDF export is not available on this server.', 'mankai-crm' ), '', array( 'response' => 500 ) );
	}
	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="' . $pdf['filename'] . '"' );
	header( 'Content-Length: ' . strlen( $pdf['bytes'] ) );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF payload.
	echo $pdf['bytes'];
	exit;
}
add_action( 'admin_post_mankai_fb_questionnaire_pdf', 'mankai_fb_questionnaire_pdf_download' );


/**
 * Whether the logged-in questionnaire fill page should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_qf_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

// ─────────────────────────────────────────────────────────────
// CLIENT-FACING: Standalone questionnaire fill page
// ─────────────────────────────────────────────────────────────

add_shortcode( 'mankai_questionnaire_fill', 'mankai_fb_questionnaire_fill_shortcode' );
/**
 * Renders the client questionnaire fill page, or the saved answers when it is already submitted.
 *
 * @param array $atts Shortcode attributes supplied by WordPress.
 * @return string Fill form or answers markup, or a message when the page cannot be shown.
 */
function mankai_fb_questionnaire_fill_shortcode( $atts ) {
	if ( function_exists( 'mankai_portal_set_active_route_hint' ) ) {
		mankai_portal_set_active_route_hint( 'questionnaire_fill' );
	}

	$post_id     = mankai_request_get_int( 'id' );
	$url_token   = mankai_request_get_text( 'cp_questionnaire_token' );
	$token_valid = false;

	if ( $url_token && $post_id && function_exists( 'mankai_portal_questionnaire_validate_token' ) ) {
		$token_valid = mankai_portal_questionnaire_validate_token( $post_id, $url_token );
	}

	if ( ! is_user_logged_in() && ! $token_valid ) {
		return '<div class="cp-qf-fill-page"><p class="cp-qf-empty">' . esc_html__( 'Please sign in or use your questionnaire link to open this page.', 'mankai-crm' ) . '</p></div>';
	}

	if ( ! $post_id ) {
		return '<div class="cp-qf-fill-page"><p class="cp-qf-empty">' . esc_html__( 'No questionnaire was specified.', 'mankai-crm' ) . '</p></div>';
	}

	$post = get_post( $post_id );
	if ( ! $post ) {
		return '<div class="cp-qf-fill-page"><p class="cp-qf-empty">' . esc_html__( 'We could not find that item.', 'mankai-crm' ) . '</p></div>';
	}

	if ( ! $token_valid ) {
		$user_id  = get_current_user_id();
		$owner_id = absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) );
		if ( $owner_id !== $user_id && ! current_user_can( 'manage_options' ) ) {
			return '<div class="cp-qf-fill-page"><p class="cp-qf-empty">' . esc_html__( 'You do not have access to this questionnaire.', 'mankai-crm' ) . '</p></div>';
		}
	}

	$completed = ( function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' ) && mankai_portal_is_session_questionnaire_done_for_ui( $post_id ) )
		|| ( function_exists( 'mankai_portal_questionnaire_is_portal_submitted' ) && mankai_portal_questionnaire_is_portal_submitted( $post_id ) );
	if ( $completed ) {
		if ( function_exists( 'mankai_portal_set_shell_wrap_project_id' ) ) {
			mankai_portal_set_shell_wrap_project_id( $post_id );
		}
		return mankai_fb_render_questionnaire_view( $post_id, false );
	}

	$form = function_exists( 'mankai_fb_resolve_questionnaire_form_for_post' )
		? mankai_fb_resolve_questionnaire_form_for_post( $post_id )
		: null;
	if ( is_array( $form ) ) {
		$form = apply_filters( 'mankai_fb_public_form_schema', $form );
	}
	if ( ! is_array( $form ) || ( function_exists( 'mankai_fb_form_fillable_field_count' ) && mankai_fb_form_fillable_field_count( $form ) < 1 ) ) {
		return '<div class="cp-qf-fill-page"><p class="cp-qf-empty">' . esc_html__( 'No questionnaire form is assigned to this item yet.', 'mankai-crm' ) . '</p></div>';
	}

	do_action( 'mankai_fb_public_form_assets', $form );

	$steps = array();
	foreach ( ( $form['steps'] ?? array() ) as $step ) {
		$step_fields = $step['fields'] ?? array();
		if ( empty( $step_fields ) || ! is_array( $step_fields ) ) {
			continue;
		}
		$steps[] = $step;
	}
	if ( empty( $steps ) ) {
		return '<div class="cp-qf-fill-page"><p class="cp-qf-empty">' . esc_html__( 'No questionnaire form is assigned to this item yet.', 'mankai-crm' ) . '</p></div>';
	}

	$nonce      = wp_create_nonce( 'mankai_qf_submit' );
	$ajax_url   = admin_url( 'admin-ajax.php' );
	$is_pwa     = ! $token_valid && mankai_portal_qf_is_pwa_surface();
	$step_count = count( $steps );
	$is_wizard  = $step_count > 1;
	$page_title = __( 'Complete questionnaire', 'mankai-crm' );

	// Owner segment of the browser draft key (mk_form_draft:v1:questionnaire:<post>:<owner>).
	// Token visitors get a short hash so the raw token never lands in localStorage.
	$draft_owner = 'guest';
	if ( is_user_logged_in() ) {
		$draft_owner = (string) get_current_user_id();
	} elseif ( $token_valid ) {
		$draft_owner = substr( md5( $url_token ), 0, 12 );
	}

	if ( function_exists( 'mankai_portal_set_shell_wrap_project_id' ) ) {
		mankai_portal_set_shell_wrap_project_id( $post_id );
	}

	$classes = 'cp-qf-fill-page';
	if ( $is_pwa ) {
		$classes .= ' cp-qf-fill-page--pwa';
	}
	if ( $is_wizard ) {
		$classes .= ' cp-qf-fill-page--wizard';
	}

	$html  = '<div class="' . esc_attr( $classes ) . '">';
	$html .= '<div class="cp-qf-head">';
	if ( $is_wizard ) {
		$html .= '<nav class="cp-qf-steps" id="cp-qf-progress" aria-label="' . esc_attr__( 'Questionnaire steps', 'mankai-crm' ) . '">';
		$html .= '<ol class="cp-qf-steps__list">';
		foreach ( $steps as $si => $step ) {
			$nav_label = sanitize_text_field( (string) ( $step['label'] ?? '' ) );
			if ( $nav_label && function_exists( 'mankai_fb_questionnaire_display_label' ) ) {
				$nav_label = mankai_fb_questionnaire_display_label( $nav_label );
			}
			$is_first  = 0 === (int) $si;
			$step_n    = (int) $si + 1;
			$step_aria = $nav_label
				? sprintf(
					/* translators: 1: step number, 2: step title. */
					__( 'Step %1$d: %2$s', 'mankai-crm' ),
					$step_n,
					$nav_label
				)
				: sprintf(
					/* translators: %d: step number. */
					__( 'Step %d', 'mankai-crm' ),
					$step_n
				);
			$html .= '<li class="cp-qf-steps__item' . ( $is_first ? ' is-current' : '' ) . '">';
			$html .= '<button type="button" class="cp-qf-steps__btn" data-qf-goto="' . esc_attr( (string) $si ) . '" aria-label="' . esc_attr( $step_aria ) . '"' . ( $is_first ? ' aria-current="step"' : ' disabled' ) . '>';
			$html .= '<span class="cp-qf-steps__num">' . esc_html( (string) $step_n ) . '</span>';
			if ( $nav_label ) {
				$html .= '<span class="cp-qf-steps__label">' . esc_html( $nav_label ) . '</span>';
			}
			$html .= '</button></li>';
		}
		$html .= '</ol></nav>';
	}
	$html .= '<h2 class="cp-qf-title cp-page-title cp-qf-fill-page__title" id="cp-qf-step-title">' . esc_html( $page_title ) . '</h2>';
	if ( ! $is_wizard ) {
		$html .= '<p class="cp-qf-lead cp-muted cp-page-note">' . esc_html__( 'Please answer the questions below and submit when you are finished.', 'mankai-crm' ) . '</p>';
	}
	$html .= '</div>';

	$html .= '<form id="cp-qf-form" class="cp-qf-form" novalidate autocomplete="off" data-ajax-url="' . esc_url( $ajax_url ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-post-id="' . esc_attr( (string) $post_id ) . '"' . ( $token_valid ? ' data-token="' . esc_attr( $url_token ) . '"' : '' );
	$html .= ' data-msg-ok="' . esc_attr__( 'Questionnaire submitted.', 'mankai-crm' ) . '" data-msg-fail="' . esc_attr__( 'Submission failed. Please try again.', 'mankai-crm' ) . '" data-msg-net="' . esc_attr__( 'Network error. Please try again.', 'mankai-crm' ) . '"';
	$html .= ' data-msg-kept="' . esc_attr__( 'Your answers could not be sent. They are saved on this device, so refresh the page and try again.', 'mankai-crm' ) . '"';
	$html .= ' data-draft-owner="' . esc_attr( $draft_owner ) . '"';
	$html .= ' data-upload-nonce="' . esc_attr( wp_create_nonce( 'mankai_form_upload' ) ) . '"';
	/* translators: %s: date and time the answers were last saved on this device. */
	$html .= ' data-draft-restored="' . esc_attr__( 'We restored your answers from %s.', 'mankai-crm' ) . '" data-draft-reset="' . esc_attr__( 'Start over', 'mankai-crm' ) . '">';

	foreach ( $steps as $si => $step ) {
		$step_label = sanitize_text_field( (string) ( $step['label'] ?? '' ) );
		if ( $step_label && function_exists( 'mankai_fb_questionnaire_display_label' ) ) {
			$step_label = mankai_fb_questionnaire_display_label( $step_label );
		}
		$html .= '<section class="cp-qf-step" data-qf-step="' . esc_attr( (string) $si ) . '" data-qf-label="' . esc_attr( $step_label ) . '"' . ( 0 === (int) $si ? ' aria-current="step"' : ' hidden' ) . '>';
		foreach ( ( $step['fields'] ?? array() ) as $field ) {
			$html .= mankai_fb_qf_field_markup( $field ); // With its show / hide rules, or a Hidden Field's value (questionnaire-conditions.php).
		}
		$html .= '</section>';
	}

	$submit_label = __( 'Submit questionnaire', 'mankai-crm' );
	$html        .= '<div class="cp-qf-nav cp-qf-submit-area">';
	if ( $is_wizard ) {
		$html .= '<button type="button" class="cp-qf-back" id="cp-qf-back" hidden>' . esc_html__( 'Go back', 'mankai-crm' ) . '</button>';
	}
	$html .= '<div class="cp-qf-nav__end">';
	if ( $is_wizard ) {
		$html .= '<button type="button" class="cp-qf-next" id="cp-qf-next">' . esc_html__( 'Continue', 'mankai-crm' ) . '</button>';
	}
	$html .= '<button type="submit" class="cp-btn cp-btn--primary cp-qf-submit-btn" id="cp-qf-submit"' . ( $is_wizard ? ' hidden' : '' );
	$html .= ' data-label-idle="' . esc_attr( $submit_label ) . '" data-label-busy="' . esc_attr__( 'Submitting…', 'mankai-crm' ) . '" data-label-done="' . esc_attr__( 'Submitted', 'mankai-crm' ) . '">' . esc_html( $submit_label ) . '</button>';
	$html .= '</div>';
	$html .= '<div class="cp-qf-error" id="cp-qf-error" role="alert" aria-live="assertive"></div>';
	$html .= '<div class="cp-qf-success" id="cp-qf-success" aria-live="polite"></div>';
	$html .= '</div>';

	$html .= '</form>';

	if ( function_exists( 'mankai_fu_form_has_uploads' ) && mankai_fu_form_has_uploads( $form ) ) {
		$html .= mankai_fu_uploader_assets();
	}

	// The page script drafts answers to this browser (mk_form_draft:v1:questionnaire:<post>:<owner>) for
	// 7 days; file questions mount their upload areas and ride along in drafts.
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-questionnaire-fill', 'assets/js/portal-questionnaire-fill.js' );
	$html .= (string) ob_get_clean();

	$html .= '</div>';

	return $html;
}

/**
 * Renders one questionnaire fill field as form markup.
 *
 * @param array $field Form field definition.
 * @return string Field markup, or an empty string when the field type is not shown.
 */
function mankai_fb_render_fill_field( $field ) {
	$pro = apply_filters( 'mankai_fb_render_fill_field', '', $field );
	if ( is_string( $pro ) && '' !== $pro ) {
		return $pro;
	}

	$type = $field['type'] ?? 'text';
	if ( function_exists( 'mankai_fb_get_field_types' ) ) {
		$known_types = mankai_fb_get_field_types();
		if ( ! isset( $known_types[ $type ] ) ) {
			return '';
		}
	}
	$id    = sanitize_key( (string) ( $field['id'] ?? '' ) );
	$label = sanitize_text_field( (string) ( $field['label'] ?? '' ) );
	$req   = ! empty( $field['required'] );
	$ph    = sanitize_text_field( (string) ( $field['placeholder'] ?? '' ) );

	if ( in_array( $type, array( 'heading', 'divider', 'hidden' ), true ) ) {
		return '';
	}
	if ( 'paragraph' === $type ) {
		$text = sanitize_text_field( (string) ( $field['content'] ?? $field['label'] ?? '' ) );
		return $text ? '<p class="cp-qf-paragraph">' . esc_html( $text ) . '</p>' : '';
	}

	$wide = in_array( $type, array( 'textarea', 'radio', 'checkbox', 'file_upload' ), true );
	$html = '<div class="cp-qf-field' . ( $wide ? ' cp-qf-field--wide' : '' ) . '">';
	if ( $label ) {
		$html .= '<label class="cp-qf-field__label" for="cp-qf-' . esc_attr( $id ) . '">';
		$html .= esc_html( $label );
		if ( $req ) {
			$html .= ' <span class="cp-qf-required" aria-hidden="true">*</span>';
		}
		$html .= '</label>';
	}

	switch ( $type ) {
		case 'textarea':
			$html .= '<textarea class="cp-qf-input cp-qf-input--textarea" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '" rows="4" placeholder="' . esc_attr( $ph ) . '"' . ( $req ? ' required' : '' ) . '></textarea>';
			break;

		case 'select':
		case 'dropdown':
			$html .= '<select class="cp-qf-input" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '"' . ( $req ? ' required' : '' ) . '>';
			$html .= '<option value="">' . esc_html( $ph ? $ph : __( 'Select…', 'mankai-crm' ) ) . '</option>';
			foreach ( ( $field['options'] ?? array() ) as $opt ) {
				$ov    = is_array( $opt ) ? ( $opt['value'] ?? $opt['label'] ?? '' ) : $opt;
				$ol    = is_array( $opt ) ? ( $opt['label'] ?? $ov ) : $opt;
				$html .= '<option value="' . esc_attr( $ov ) . '">' . esc_html( $ol ) . '</option>';
			}
			$html .= '</select>';
			break;

		case 'radio':
			foreach ( ( $field['options'] ?? array() ) as $opt ) {
				$ov    = is_array( $opt ) ? ( $opt['value'] ?? $opt['label'] ?? '' ) : $opt;
				$ol    = is_array( $opt ) ? ( $opt['label'] ?? $ov ) : $opt;
				$html .= '<label class="cp-qf-choice"><input type="radio" name="' . esc_attr( $id ) . '" value="' . esc_attr( $ov ) . '"' . ( $req ? ' required' : '' ) . '> <span>' . esc_html( $ol ) . '</span></label>';
			}
			break;

		case 'checkbox':
			foreach ( ( $field['options'] ?? array() ) as $opt ) {
				$ov    = is_array( $opt ) ? ( $opt['value'] ?? $opt['label'] ?? '' ) : $opt;
				$ol    = is_array( $opt ) ? ( $opt['label'] ?? $ov ) : $opt;
				$html .= '<label class="cp-qf-choice"><input type="checkbox" name="' . esc_attr( $id ) . '[]" value="' . esc_attr( $ov ) . '"> <span>' . esc_html( $ol ) . '</span></label>';
			}
			break;

		case 'email':
			$html .= '<input class="cp-qf-input" type="email" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '" placeholder="' . esc_attr( $ph ) . '"' . ( $req ? ' required' : '' ) . ' />';
			break;

		case 'number':
			$min_attr = isset( $field['min'] ) && '' !== $field['min'] ? ' min="' . esc_attr( $field['min'] ) . '"' : '';
			$max_attr = isset( $field['max'] ) && '' !== $field['max'] ? ' max="' . esc_attr( $field['max'] ) . '"' : '';
			$html    .= '<input class="cp-qf-input" type="number" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '" placeholder="' . esc_attr( $ph ) . '"' . $min_attr . $max_attr . ( $req ? ' required' : '' ) . ' />';
			break;

		case 'date':
			$html .= '<input class="cp-qf-input" type="date" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '"' . ( $req ? ' required' : '' ) . ' />';
			break;

		case 'url':
			$html .= '<input class="cp-qf-input" type="url" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '" placeholder="' . esc_attr( $ph ? $ph : __( 'https://', 'mankai-crm' ) ) . '"' . ( $req ? ' required' : '' ) . ' />';
			break;

		case 'phone':
			$html .= '<input class="cp-qf-input" type="tel" autocomplete="tel" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '" placeholder="' . esc_attr( $ph ) . '"' . ( $req ? ' required' : '' ) . ' />';
			break;

		case 'time':
			$html .= '<input class="cp-qf-input" type="time" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '"' . ( $req ? ' required' : '' ) . ' />';
			break;

		case 'datetime':
			$html .= '<input class="cp-qf-input" type="datetime-local" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '"' . ( $req ? ' required' : '' ) . ' />';
			break;

		case 'file_upload':
			// Uploads as soon as a file is picked; the submitted answer carries
			// references the server verifies (see features/forms/file-uploads.php).
			$html .= function_exists( 'mankai_fu_field_html' ) ? mankai_fu_field_html( $field, $id . '[]', 'cp-qf-' . $id ) : '';
			break;

		default:
			if ( in_array( $type, array( 'text', 'email', 'phone', 'number', 'url', 'date', 'time', 'datetime' ), true ) ) {
				$html .= '<input class="cp-qf-input" type="text" name="' . esc_attr( $id ) . '" id="cp-qf-' . esc_attr( $id ) . '" placeholder="' . esc_attr( $ph ) . '"' . ( $req ? ' required' : '' ) . ' />';
			}
			break;
	}

	$html .= '</div>';
	return $html;
}

add_action( 'wp_ajax_mankai_portal_submit_questionnaire', 'mankai_portal_handle_questionnaire_submit' );
add_action( 'wp_ajax_nopriv_mankai_portal_submit_questionnaire', 'mankai_portal_handle_questionnaire_submit' );
/**
 * Saves a client questionnaire submission from the fill form AJAX request.
 *
 * @return void Sends a JSON response and exits.
 */
function mankai_portal_handle_questionnaire_submit() {
	if ( ! check_ajax_referer( 'mankai_qf_submit', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session expired or the security check failed. Please refresh the page and try again.', 'mankai-crm' ) ) );
	}

	$post_id      = absint( $_POST['post_id'] ?? 0 );
	$submit_token = sanitize_text_field( wp_unslash( $_POST['cp_questionnaire_token'] ?? '' ) );
	$token_auth   = false;

	if ( $submit_token && $post_id && function_exists( 'mankai_portal_questionnaire_validate_token' ) ) {
		$token_auth = mankai_portal_questionnaire_validate_token( $post_id, $submit_token );
	}

	if ( ! is_user_logged_in() && ! $token_auth ) {
		wp_send_json_error( array( 'message' => __( 'Please sign in to submit this questionnaire.', 'mankai-crm' ) ) );
	}

	if ( ! $post_id ) {
		wp_send_json_error( array( 'message' => __( 'We could not identify which questionnaire to save. Please open the link again from your portal.', 'mankai-crm' ) ) );
	}

	$post = get_post( $post_id );
	if ( ! $post ) {
		wp_send_json_error( array( 'message' => __( 'We could not find that item. It may have been removed.', 'mankai-crm' ) ) );
	}

	if ( ! $token_auth ) {
		$user_id  = get_current_user_id();
		$owner_id = absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) );
		if ( $owner_id !== $user_id && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to submit this questionnaire.', 'mankai-crm' ) ) );
		}
	}

	$already_done = function_exists( 'mankai_portal_questionnaire_is_portal_submitted' )
		? mankai_portal_questionnaire_is_portal_submitted( $post_id )
		: ( 1 === (int) get_post_meta( $post_id, 'mankai_questionnaire_completed', true ) );
	if ( $already_done ) {
		$redirect = '';
		if ( function_exists( 'mankai_portal_hub_return_url' ) ) {
			$redirect = mankai_portal_hub_return_url( 'questionnaire_fill', $post_id );
		} elseif ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
			$redirect = mankai_portal_get_portal_route_url( 'dashboard' );
		}
		wp_send_json_success(
			array(
				'redirect'  => $redirect,
				'duplicate' => true,
			)
		);
	}

	$form = function_exists( 'mankai_fb_resolve_questionnaire_form_for_post' )
		? mankai_fb_resolve_questionnaire_form_for_post( $post_id )
		: null;
	if ( ! is_array( $form ) || ( function_exists( 'mankai_fb_form_fillable_field_count' ) && mankai_fb_form_fillable_field_count( $form ) < 1 ) ) {
		wp_send_json_error( array( 'message' => __( 'The questionnaire form is no longer available. Please contact us for help.', 'mankai-crm' ) ) );
	}

	$all_fields = function_exists( 'mankai_fb_flatten_form_fields' ) ? mankai_fb_flatten_form_fields( $form ) : array();
	$raw_values = mankai_fb_qf_posted_answers( $all_fields );

	// Uploaded files arrive as references; keep only ones this form issued.
	if ( function_exists( 'mankai_fu_verify_answers' ) ) {
		$file_errors = array();
		$raw_values  = mankai_fu_verify_answers( $form, $raw_values, $file_errors );
		if ( ! empty( $file_errors ) ) {
			wp_send_json_error( array( 'message' => reset( $file_errors ) ) );
		}
	}
	$raw_values = mankai_fb_qf_answers_by_rules( $form, $raw_values ); // Hidden Field values; no answers to questions hidden by their rules.
	if ( function_exists( 'mankai_fb_validate_submission' ) ) {
		$errors = mankai_fb_validate_submission( $form, $raw_values );
		if ( ! empty( $errors ) ) {
			$first = reset( $errors );
			wp_send_json_error( array( 'message' => $first ) );
		}
	}

	$clean = function_exists( 'mankai_fb_sanitize_submission' ) ? mankai_fb_sanitize_submission( $form, $raw_values ) : $raw_values;

	$cache_key = 'mankai_qf_submit_' . $post_id;
	$lock_opt  = 'mankai_qf_submit_lock_' . $post_id;
	$use_oc    = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
	if ( $use_oc ) {
		if ( ! wp_cache_add( $cache_key, 1, 'mankai_portal_questionnaire', 20 ) ) {
			$done = function_exists( 'mankai_portal_questionnaire_is_portal_submitted' )
				? mankai_portal_questionnaire_is_portal_submitted( $post_id )
				: ( 1 === (int) get_post_meta( $post_id, 'mankai_questionnaire_completed', true ) );
			if ( $done ) {
				$rd = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'dashboard' ) : '';
				wp_send_json_success(
					array(
						'redirect'  => $rd,
						'duplicate' => true,
					)
				);
			}
			wp_send_json_error( array( 'message' => __( 'Submission in progress. Please wait a moment.', 'mankai-crm' ) ) );
		}
	} elseif ( ! add_option( $lock_opt, microtime( true ), '', 'no' ) ) {
		$done = function_exists( 'mankai_portal_questionnaire_is_portal_submitted' )
			? mankai_portal_questionnaire_is_portal_submitted( $post_id )
			: ( 1 === (int) get_post_meta( $post_id, 'mankai_questionnaire_completed', true ) );
		if ( $done ) {
			$rd = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'dashboard' ) : '';
			wp_send_json_success(
				array(
					'redirect'  => $rd,
					'duplicate' => true,
				)
			);
		}
		wp_send_json_error( array( 'message' => __( 'Submission in progress. Please wait a moment.', 'mankai-crm' ) ) );
	}

	try {
		update_post_meta( $post_id, '_mankai_questionnaire_answers', wp_slash( $clean ) );
		update_post_meta( $post_id, 'mankai_questionnaire_portal_completed', 1 );
		update_post_meta( $post_id, 'mankai_questionnaire_completed', 1 );

		if ( function_exists( 'mankai_fu_claim_answers' ) && is_array( $form ) ) {
			mankai_fu_claim_answers( $form, $clean, $post_id );
		}
		if ( function_exists( 'mankai_private_media_mark_questionnaire_uploads' ) ) {
			mankai_private_media_mark_questionnaire_uploads( $post_id, $clean, is_array( $form ) ? $form : array() );
		}

		if ( function_exists( 'mankai_portal_questionnaire_clear_token' ) ) {
			mankai_portal_questionnaire_clear_token( $post_id );
		}

		$user_id = $token_auth ? absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) ) : get_current_user_id();
		do_action( 'mankai_portal_questionnaire_completed', $post_id, $user_id );
	} finally {
		if ( $use_oc ) {
			wp_cache_delete( $cache_key, 'mankai_portal_questionnaire' );
		} else {
			delete_option( $lock_opt );
		}
	}

	$redirect = '';
	if ( function_exists( 'mankai_portal_hub_return_url' ) ) {
		$redirect = mankai_portal_hub_return_url( 'questionnaire_fill', $post_id );
	} elseif ( function_exists( 'mankai_portal_get_view_session_url' ) ) {
		$redirect = mankai_portal_get_view_session_url( $post_id );
	} elseif ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$redirect = mankai_portal_get_portal_route_url( 'dashboard' );
	}

	wp_send_json_success( array( 'redirect' => $redirect ) );
}


// Removed (audit A6-48): cp_fb_questionnaire_button() - no references.
