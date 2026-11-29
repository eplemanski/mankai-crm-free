<?php
/**
 * Website Offerings list/edit + offering categories (mankai_session).
 * Copied from Photography Theme, W9. The editor canvas iframes the real
 * public page (companion theme or a page builder) via builder-preview.php.
 * Every data field the companion theme reads is unchanged.
 *
 * Forms post to `mankai_website_save_offering`. `_mankai_st_packages` stays serialize().
 * `_mankai_packages` is not rewritten.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/offering-edit-sections.php';
require_once __DIR__ . '/offering-save.php';

/**
 * Normalize a starting-price string to include a leading currency symbol (the site currency's).
 *
 * @param mixed $value Raw price value.
 * @return string
 */
function mankai_website_session_format_price_from( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( '' === $value ) {
		return '';
	}
	$symbol = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol() : '$';
	$core   = trim( str_replace( array( '$', $symbol, ' ' ), '', $value ) );
	if ( '' === $core ) {
		return '';
	}
	if ( preg_match( '/^[\d.,]+$/', $core ) ) {
		$gap = function_exists( 'mankai_portal_currency_symbol_needs_space' ) && mankai_portal_currency_symbol_needs_space( $symbol ) ? ' ' : '';
		return $symbol . $gap . $core;
	}
	return $value;
}

/**
 * Close / remove icon used on gallery thumbs and package rows.
 *
 * Inline SVG so dashicons do not have to load for the control to be visible.
 *
 * @return string
 */
function mankai_website_session_rail_close_icon_html() {
	return '<svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3.53 2.47 8 6.94l4.47-4.47 1.06 1.06L9.06 8l4.47 4.47-1.06 1.06L8 9.06l-4.47 4.47-1.06-1.06L6.94 8 2.47 3.53z"/></svg>';
}

/**
 * Renders an iOS-style switch used for Featured, Published, and package Highlight.
 *
 * @param array<string,mixed> $args Field options.
 * @return void
 */
function mankai_website_session_rail_switch( $args ) {
	$args = wp_parse_args(
		$args,
		array(
			'id'      => '',
			'name'    => '',
			'checked' => false,
			'title'   => '',
			'hint'    => '',
			'value'   => '1',
		)
	);
	$id   = (string) $args['id'];
	echo '<div class="mk-session-switch-row">';
	echo '<div class="mk-session-switch-row__copy">';
	if ( '' !== $id && '' !== (string) $args['title'] ) {
		echo '<label class="mk-session-switch-row__title" for="' . esc_attr( $id ) . '">' . esc_html( (string) $args['title'] ) . '</label>';
	} elseif ( '' !== (string) $args['title'] ) {
		echo '<span class="mk-session-switch-row__title">' . esc_html( (string) $args['title'] ) . '</span>';
	}
	if ( '' !== (string) $args['hint'] ) {
		echo '<p class="mk-session-switch-row__hint">' . esc_html( (string) $args['hint'] ) . '</p>';
	}
	echo '</div>';
	echo '<label class="mk-session-switch">';
	if ( '' !== (string) $args['name'] ) {
		echo '<input type="checkbox" class="mk-session-switch__input" id="' . esc_attr( $id ) . '" name="' . esc_attr( (string) $args['name'] ) . '" value="' . esc_attr( (string) $args['value'] ) . '" role="switch" ' . checked( ! empty( $args['checked'] ), true, false ) . ' />';
	} else {
		echo '<input type="checkbox" class="mk-session-switch__input" id="' . esc_attr( $id ) . '" role="switch" ' . checked( ! empty( $args['checked'] ), true, false ) . ' />';
	}
	echo '<span class="mk-session-switch__track" aria-hidden="true"></span>';
	echo '</label>';
	echo '</div>';
}

/**
 * Published switcher for website editors, matching the client-gallery rail.
 *
 * Posts `publish` when on. When off, keeps the current unpublished status
 * (draft / pending / private / future) until the switch is turned on.
 *
 * @param string              $status    Current post_status.
 * @param string              $hidden_id Hidden input id (`mk_post_status` / `mk_pf_status`).
 * @param array<string,mixed> $args      Optional. `wrap` (bool) adds the standalone field card.
 * @return void
 */
function mankai_website_session_rail_status_switch( $status, $hidden_id, $args = array() ) {
	$args   = wp_parse_args(
		$args,
		array(
			'wrap' => true,
		)
	);
	$status = sanitize_key( (string) $status );
	if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ) {
		$status = 'draft';
	}
	$is_published = ( 'publish' === $status );
	$off_status   = $is_published ? 'draft' : $status;
	$hidden_id    = sanitize_html_class( (string) $hidden_id );
	if ( '' === $hidden_id ) {
		$hidden_id = 'mk_post_status';
	}
	$switch_id = $hidden_id . '_toggle';
	$pill_id   = $hidden_id . '_pill';
	$on_label  = __( 'Published', 'mankai-crm' );
	$off_label = __( 'Unpublished', 'mankai-crm' );

	if ( ! empty( $args['wrap'] ) ) {
		echo '<div class="cp-doc-editor-rail__field mk-session-rail-status-flag">';
	}
	echo '<input type="hidden" name="post_status" id="' . esc_attr( $hidden_id ) . '" value="' . esc_attr( $status ) . '" data-mk-status-off="' . esc_attr( $off_status ) . '" />';
	echo '<div class="mk-session-switch-row mk-session-switch-row--status">';
	echo '<span class="mk-session-pub-pill' . ( $is_published ? ' is-on' : '' ) . '" id="' . esc_attr( $pill_id ) . '">' . esc_html( $is_published ? $on_label : $off_label ) . '</span>';
	echo '<label class="mk-session-switch" title="' . esc_attr__( 'Publishing status', 'mankai-crm' ) . '">';
	echo '<input type="checkbox" class="mk-session-switch__input" id="' . esc_attr( $switch_id ) . '" role="switch" aria-labelledby="' . esc_attr( $pill_id ) . '" ' . checked( $is_published, true, false ) . ' data-mk-status-switch="' . esc_attr( $hidden_id ) . '" data-mk-status-pill="' . esc_attr( $pill_id ) . '" data-mk-status-on-label="' . esc_attr( $on_label ) . '" data-mk-status-off-label="' . esc_attr( $off_label ) . '" />';
	echo '<span class="mk-session-switch__track" aria-hidden="true"></span>';
	echo '</label>';
	echo '</div>';
	if ( ! empty( $args['wrap'] ) ) {
		echo '</div>';
	}

	mankai_portal_print_script_file( 'mankai-website-status-switch', 'assets/js/website-status-switch.js' );
}

/**
 * Portfolio gallery choices for the offering portfolio link field.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_website_session_get_portfolio_gallery_choices() {
	$posts = get_posts(
		array(
			'post_type'              => 'mankai_portfolio',
			'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'         => -1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => true,
		)
	);

	$choices = array();
	foreach ( $posts as $post ) {
		$terms     = get_the_terms( $post->ID, 'mankai_session_type' );
		$term_name = '';
		$term_slug = '';
		if ( $terms && ! is_wp_error( $terms ) ) {
			$term_name = (string) $terms[0]->name;
			$term_slug = (string) $terms[0]->slug;
		}

		$choices[] = array(
			'id'        => (int) $post->ID,
			'title'     => (string) $post->post_title,
			'status'    => (string) $post->post_status,
			'term_name' => $term_name,
			'term_slug' => $term_slug,
		);
	}

	return $choices;
}

/**
 * Resolve the selected portfolio gallery ID for an offering.
 *
 * @param int $post_id Session post ID.
 * @return int
 */
function mankai_website_session_get_portfolio_gallery_id( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return 0;
	}

	$gallery_id = absint( get_post_meta( $post_id, '_mankai_portfolio_gallery_id', true ) );
	if ( $gallery_id && 'mankai_portfolio' === get_post_type( $gallery_id ) ) {
		return $gallery_id;
	}

	$legacy_slug = sanitize_title( (string) get_post_meta( $post_id, '_mankai_portfolio_tab', true ) );
	if ( ! $legacy_slug ) {
		return 0;
	}

	$matches = get_posts(
		array(
			'post_type'              => 'mankai_portfolio',
			'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'tax_query'              => array(
				array(
					'taxonomy' => 'mankai_session_type',
					'field'    => 'slug',
					'terms'    => array( $legacy_slug ),
				),
			),
		)
	);

	return ! empty( $matches[0] ) ? absint( $matches[0] ) : 0;
}

/**
 * The text of one option of the portfolio gallery select: the title, the session type in brackets, and a draft,
 * pending or private gallery's status.
 *
 * @param array{title:string,term_name:string,status:string} $choice One of mankai_website_session_get_portfolio_gallery_choices().
 * @return string
 */
function mankai_website_session_portfolio_gallery_label( array $choice ) {
	$status_labels = array(
		'draft'   => __( 'Draft', 'mankai-crm' ),
		'pending' => __( 'Pending', 'mankai-crm' ),
		'private' => __( 'Private', 'mankai-crm' ),
	);
	$label         = $choice['title'];
	if ( $choice['term_name'] ) {
		$label .= ' (' . $choice['term_name'] . ')';
	}
	if ( 'publish' !== $choice['status'] && isset( $status_labels[ $choice['status'] ] ) ) {
		$label .= ' - ' . $status_labels[ $choice['status'] ];
	}
	return $label;
}

/**
 * Portfolio gallery select for a session offering.
 *
 * @param int                  $post_id     Session post ID.
 * @param string               $input_class Extra select class.
 * @param array<string, mixed> $args        Optional. `hint` string|false.
 */
function mankai_website_session_render_portfolio_gallery_field( $post_id, $input_class = 'regular-text', $args = array() ) {
	$post_id      = absint( $post_id );
	$selected_id  = mankai_website_session_get_portfolio_gallery_id( $post_id );
	$choices      = mankai_website_session_get_portfolio_gallery_choices();
	$args         = wp_parse_args(
		$args,
		array(
			'hint' => __( 'Choose a portfolio gallery. The See Portfolio button opens that gallery page directly.', 'mankai-crm' ),
		)
	);
	$select_class = trim( $input_class . ' mk-portfolio-gallery-picker__select widefat' );
	$hint         = is_string( $args['hint'] ) ? trim( $args['hint'] ) : '';
	?>
	<div class="mk-portfolio-gallery-picker">
		<select
			name="_mankai_portfolio_gallery_id"
			id="mk_portfolio_gallery_id"
			class="<?php echo esc_attr( $select_class ); ?>"
			title="<?php esc_attr_e( 'Choose a portfolio gallery', 'mankai-crm' ); ?>"
		>
			<option value=""><?php esc_html_e( '- None -', 'mankai-crm' ); ?></option>
			<?php foreach ( $choices as $choice ) : ?>
				<?php
				$label = mankai_website_session_portfolio_gallery_label( $choice );
				?>
				<option
					value="<?php echo esc_attr( (string) $choice['id'] ); ?>"
					<?php selected( $selected_id, $choice['id'] ); ?>
				><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php if ( '' !== $hint ) : ?>
			<p class="description mk-portfolio-gallery-picker__hint">
				<?php echo esc_html( $hint ); ?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Persist offering fields from the current request.
 * Caller must verify nonce and capabilities.
 *
 * @param int $post_id Session post ID.
 * @return true|\WP_Error
 */
function mankai_website_persist_offering_from_request( $post_id ) {
	$kinds = array(
		'html' => array( 'post_content', '_mankai_session_story', '_mankai_gallery_description' ),
		'url'  => array( '_mankai_nudge_cta_url', '_mankai_gallery_cta_url' ),
	);
	return mankai_website_save_offering( $post_id, mankai_request_post_all( $kinds ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in mankai_website_handle_save_offering().
}

/**
 * Save session offering from MkPortal form (admin-post.php).
 */
function mankai_website_handle_save_offering() {
	if ( ! isset( $_POST['cp_website_offering_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_website_offering_nonce'] ) ), 'mankai_website_offering_save' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ) );
	}
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$result  = mankai_website_persist_offering_from_request( $post_id );
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ) );
	}

	$redirect = mankai_website_session_offerings_url(
		array(
			'mk_post'  => $post_id,
			'mk_saved' => '1',
		)
	);
	wp_safe_redirect( $redirect );
	exit;
}

/**
 * AJAX save for the full-page Offering editor (no full reload).
 */
function mankai_website_ajax_save_offering() {
	if ( ! isset( $_POST['cp_website_offering_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_website_offering_nonce'] ) ), 'mankai_website_offering_save' ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'Security check failed.', 'mankai-crm' ),
			),
			403
		);
	}

	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$result  = mankai_website_persist_offering_from_request( $post_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
			),
			403
		);
	}

	$title = get_the_title( $post_id );
	if ( '' === trim( (string) $title ) ) {
		$title = __( '(Untitled Session group page)', 'mankai-crm' );
	}

	wp_send_json_success(
		array(
			'post_id'    => $post_id,
			'title'      => $title,
			'status'     => get_post_status( $post_id ),
			'previewUrl' => function_exists( 'mankai_website_builder_preview_url' ) ? mankai_website_builder_preview_url( $post_id ) : '',
			'message'    => __( 'Session group page saved.', 'mankai-crm' ),
		)
	);
}

/**
 * Enqueue Filebase / media on the MkPortal offering editor.
 */
function mankai_website_enqueue_offering_edit_footer_assets() {
	if ( empty( $GLOBALS['mankai_website_offering_edit_active'] ) ) {
		return;
	}

	if ( function_exists( 'mankai_enqueue_filebase_media_stack' ) ) {
		mankai_enqueue_filebase_media_stack();
	} elseif ( function_exists( 'wp_enqueue_media' ) ) {
		wp_enqueue_media();
	}
}

/**
 * MkPortal: shell command bar for Offering edit (portfolio-edit parity).
 *
 * @param \WP_Post $post     Post being edited.
 * @param string   $list_url Offering list URL.
 */
function mankai_website_register_session_offering_edit_shell_command_bar( $post, $list_url ) {
	if ( ! ( $post instanceof WP_Post ) ) {
		return;
	}
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE || ! function_exists( 'mankai_admin_portal_set_context_command_bar' ) ) {
		return;
	}

	$list_url = (string) $list_url;
	$pid      = (int) $post->ID;
	$t        = trim( (string) get_the_title( $post ) );
	if ( '' === $t ) {
		$t = __( '(Untitled Session group page)', 'mankai-crm' );
	}
	$heading = sprintf(
		/* translators: %s: post title */
		__( 'Editing: %s', 'mankai-crm' ),
		$t
	);

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-ap-context-command-bar--website-session-offerings-edit" id="cp-ap-context-command-bar" data-cp-shell-context="website-session-offerings-edit" data-cp-entity-type="post" data-cp-entity-id="' . esc_attr( (string) $pid ) . '">';
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_back_link' ) ) {
		mankai_admin_portal_echo_context_command_bar_back_link(
			array(
				'url' => $list_url,
			)
		);
	}
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading cp-ap-context-command-bar__entity-view-title" role="status">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( $heading ) . '</span>';
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">';
	if ( function_exists( 'mankai_website_render_offering_design_button' ) ) {
		mankai_website_render_offering_design_button();
	}
	echo '<button type="submit" form="cp-website-offering-form" class="crm-btn crm-btn--success cp-ap-context-command-bar__save-cta">';
	echo '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span class="cp-ap-context-command-bar__label">' . esc_html__( 'Save changes', 'mankai-crm' ) . '</span></button>';
	echo '</div>';

	echo '</div></div>';

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}

	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}

/**
 * MkPortal: "Design in <consumer>" link, shown only when offerings/portfolio
 * are exposed as builder-facing data. Elementor Pro gets a direct link to its
 * Theme Builder screen; any other consumer (or the manual override) falls
 * back to the docs guide, since no other integration ships yet (D15 §4).
 *
 * Shared by the Offering and Portfolio edit command bars.
 */
function mankai_website_render_offering_design_button() {
	$link = mankai_website_offering_design_link();
	if ( null === $link ) {
		return;
	}

	echo '<a href="' . esc_url( $link['url'] ) . '" class="cp-ap-context-command-bar__item mk-website-design-btn" target="_blank" rel="noopener noreferrer">';
	echo '<span class="dashicons dashicons-admin-customizer" aria-hidden="true"></span><span class="cp-ap-context-command-bar__label">' . esc_html( $link['label'] ) . '</span></a>';
}

/**
 * The "Design in ..." link of the Offering and Portfolio edit bars: where it goes and what it says.
 *
 * @return array{url:string,label:string}|null Null when the studio's builder is not exposed or there is nowhere to go.
 */
function mankai_website_offering_design_link() {
	if ( ! function_exists( 'mankai_website_builder_exposure_enabled' ) || ! mankai_website_builder_exposure_enabled() ) {
		return null;
	}

	$design_url   = '';
	$design_label = __( 'Design in your page builder', 'mankai-crm' );

	if ( function_exists( 'mankai_website_builder_consumers' ) && in_array( 'elementor-pro', mankai_website_builder_consumers(), true ) ) {
		$design_url   = admin_url( 'edit.php?post_type=elementor_library' ) . '&tabs_group=theme';
		$design_label = __( 'Design in Elementor Pro', 'mankai-crm' );
	} elseif ( function_exists( 'mankai_portal_get_docs_url' ) ) {
		$design_url = mankai_portal_get_docs_url();
	}

	return '' === $design_url ? null : array(
		'url'   => $design_url,
		'label' => $design_label,
	);
}

/**
 * MkPortal: CRM-style edit screen for a session offering.
 *
 * @param \WP_Post $post Post object.
 */
function mankai_website_render_session_edit( $post ) {
	if ( ! ( $post instanceof WP_Post ) ) {
		return;
	}

	/* Lets session admin scripts (media + package/gallery JS) resolve post context in MkPortal. */
	$GLOBALS['mankai_website_offering_edit_post_id'] = (int) $post->ID;
	$GLOBALS['mankai_website_offering_edit_active']  = true;

	$view     = mankai_website_offering_edit_values( $post );
	$back_url = $view['back_url'];
	$save_url = $view['save_url'];
	$pid      = $view['pid'];

	$use_shell_cmd_bar = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_set_context_command_bar' );
	if ( $use_shell_cmd_bar ) {
		mankai_website_register_session_offering_edit_shell_command_bar( $post, $back_url );
	}

	echo '<div class="wrap admin-page-layout cp-admin-wrap mk-theme-cpt-edit mk-theme-cpt-wrap mk-theme-cpt-wrap--website-session-offerings mk-theme-cpt-wrap--session-offering mk-session-editor-page cp-doc-editor-page cp-sv-form-shell">';
	echo '<form method="post" action="' . esc_url( $save_url ) . '" class="cp-doc-editor-form mk-session-editor-form" id="cp-website-offering-form"' . mankai_portal_unsaved_guard_ajax_form_attrs() . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs().
	wp_nonce_field( 'mankai_website_offering_save', 'cp_website_offering_nonce' );
	echo '<input type="hidden" name="action" value="mankai_website_save_offering" />';
	echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $pid ) . '" />';

	mankai_website_offering_edit_echo_page_head( $use_shell_cmd_bar, $back_url );

	echo '<div class="cp-doc-editor-shell mk-session-editor-shell">';

	mankai_website_offering_edit_open_rail();
	mankai_website_offering_edit_echo_details_panel( $view );
	mankai_website_offering_edit_echo_gallery_panel( $view );
	mankai_website_offering_edit_echo_story_panel( $post, $view );
	mankai_website_offering_edit_echo_packages_panel( $post );

	echo '</aside>';

	mankai_website_offering_edit_echo_canvas( $pid );

	echo '</div>'; // shell
	echo '</form>';

	mankai_website_offering_edit_print_script();
	mankai_website_print_package_gallery_scripts( $pid );

	echo '</div>';
}

/**
 * Session offerings (mankai_session).
 */
function mankai_website_render_offerings_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		echo '<div class="wrap cp-admin-wrap admin-page-layout mk-theme-cpt-wrap mk-theme-cpt-wrap--website-session-offerings"><div class="crm-card"><div class="crm-card__body"><p>' . esc_html__( 'You do not have permission to manage Session groups.', 'mankai-crm' ) . '</p></div></div></div>';
		return;
	}

	$mk_post = isset( $_GET['mk_post'] ) ? absint( wp_unslash( $_GET['mk_post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $mk_post > 0 ) {
		$post = get_post( $mk_post );
		if ( $post && 'mankai_session' === $post->post_type && current_user_can( 'edit_post', $mk_post ) ) {
			mankai_website_render_session_edit( $post );
			return;
		}
		echo '<div class="wrap cp-admin-wrap admin-page-layout mk-theme-cpt-wrap mk-theme-cpt-wrap--website-session-offerings"><div class="crm-card"><div class="crm-card__body"><p>' . esc_html__( 'Session group page not found or you cannot edit it.', 'mankai-crm' ) . '</p>';
		echo '<p><a href="' . esc_url( mankai_website_session_offerings_url() ) . '" class="crm-link-action">' . esc_html__( 'Back to list', 'mankai-crm' ) . '</a></p></div></div></div>';
		return;
	}

	mankai_app_retired_page(); // The list is the browser's: the door gets here only for an editor address.
}

add_action( 'wp_footer', 'mankai_website_enqueue_offering_edit_footer_assets', 5 );
add_action( 'admin_footer', 'mankai_website_enqueue_offering_edit_footer_assets', 5 );
add_action( 'admin_post_mankai_website_save_offering', 'mankai_website_handle_save_offering' );
add_action( 'wp_ajax_mankai_website_save_offering', 'mankai_website_ajax_save_offering' );
