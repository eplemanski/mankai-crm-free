<?php
/**
 * Print-orders staff page body (lazy, SLS-08). Domain/checkout lives in domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_portal_get_print_products' ) ) {
	require_once __DIR__ . '/domain.php';
}

/**
 * AJAX: sets a print order's fulfillment status from the workspace; logs it, sends the status email when that
 * email is on, archives a cancelled order and refreshes the list counts.
 *
 * @return void
 */
function mankai_portal_ajax_update_print_order_status() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'Unauthorized.', 'mankai-crm' ) );
	}
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mankai_print_order_status' ) ) {
		wp_send_json_error( __( 'Security check failed.', 'mankai-crm' ) );
	}

	$outcome = mankai_portal_print_order_set_status( absint( wp_unslash( $_POST['payment_id'] ?? 0 ) ), sanitize_key( wp_unslash( $_POST['status'] ?? '' ) ) );
	if ( is_wp_error( $outcome ) ) {
		wp_send_json_error( $outcome->get_error_message() );
	}
	wp_send_json_success( $outcome );
}

/**
 * Sets a print order's fulfillment status: refuses a status that is not one, a payment that is not a print order and
 * a paid order going back to awaiting payment; logs the change, sends the status email when that email is on,
 * archives a cancelled order and drops the list's cached counts and rows. The same status again changes nothing.
 * The workspace's admin-ajax handler and the browser-drawn screen's write (src/app/resources/print-orders.php) call it.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $new_status Status slug (a MANKAI_PRINT_ORDER_STATUSES key).
 * @return array{status:string,label:string}|WP_Error
 */
function mankai_portal_print_order_set_status( $payment_id, $new_status ) {
	$payment_id = absint( $payment_id );
	$new_status = sanitize_key( (string) $new_status );

	$allowed = array_keys( MANKAI_PRINT_ORDER_STATUSES );
	if ( ! $payment_id || ! in_array( $new_status, $allowed, true ) ) {
		return new WP_Error( 'invalid', __( 'Invalid data.', 'mankai-crm' ) );
	}

	// Confirm this is a print order payment.
	$cat = get_post_meta( $payment_id, 'mankai_payment_category', true );
	if ( 'print_order' !== $cat ) {
		return new WP_Error( 'not_found', __( 'Not a print order.', 'mankai-crm' ) );
	}

	$old_status = sanitize_key( (string) mankai_portal_print_order_meta_or( $payment_id, 'print_order_status', 'paid' ) );
	if ( 'pending' === $new_status && 'pending' !== $old_status && function_exists( 'mankai_workspace_porders_payment_cleared' ) && mankai_workspace_porders_payment_cleared( $payment_id ) ) {
		return new WP_Error( 'invalid', __( 'This order is already paid. It cannot go back to awaiting payment.', 'mankai-crm' ) );
	}
	if ( $old_status === $new_status ) {
		$label = function_exists( 'mankai_get_print_order_status_label' ) ? mankai_get_print_order_status_label( $new_status ) : ( MANKAI_PRINT_ORDER_STATUSES[ $new_status ] ?? ucfirst( $new_status ) );
		return array(
			'status' => $new_status,
			'label'  => $label,
		);
	}

	update_post_meta( $payment_id, 'mankai_print_order_status', $new_status );

	mankai_portal_print_order_log_activity(
		$payment_id,
		'status',
		sprintf(
			/* translators: 1: previous status label, 2: new status label */
			_x( '%1$s to %2$s', 'a status changed from one status to another', 'mankai-crm' ),
			mankai_get_print_order_status_label( $old_status ),
			mankai_get_print_order_status_label( $new_status )
		)
	);

	if ( function_exists( 'mankai_portal_print_order_maybe_send_status_updated_email' ) ) {
		mankai_portal_print_order_maybe_send_status_updated_email( $payment_id, $old_status, $new_status );
	}

	if ( function_exists( 'mankai_workspace_porders_archive_if_cancelled' ) ) {
		mankai_workspace_porders_archive_if_cancelled( $payment_id, $new_status );
	}

	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'print_order' );
	}

	$label = function_exists( 'mankai_get_print_order_status_label' ) ? mankai_get_print_order_status_label( $new_status ) : ( MANKAI_PRINT_ORDER_STATUSES[ $new_status ] ?? ucfirst( $new_status ) );
	return array(
		'status' => $new_status,
		'label'  => $label,
	);
}

// ─── Admin: print orders management page ─────────────────────

/**
 * Map a raw print-order status slug to a Desktop V2 status-pill variant.
 *
 * Variant names align with the V2 design system catalogued in
 * docs/V2-EXEC-DESIGN-SYSTEM.md §2 and the soft/solid token families
 * in assets/css/desktop/_foundation.css §5. Renderers append the
 * returned variant as a second class on the pill so the legacy raw
 * class stays available for backward compatibility per the markup-
 * ownership rule (A3).
 *
 * Statuses are MANKAI_PRINT_ORDER_STATUSES keys (constants.php:616).
 *
 * @param string $status Raw print-order status slug.
 * @return string Variant: success | warning | danger | info | neutral.
 */
function mankai_print_order_status_to_v2_variant( $status ) {
	$map = array(
		'pending'       => 'warning',
		'paid'          => 'info',
		'processing'    => 'info',
		'printing'      => 'info',
		'ready_to_ship' => 'warning',
		'pickup'        => 'warning',
		'shipped'       => 'info',
		'delivered'     => 'success',
		'cancelled'     => 'danger',
	);
	$key = sanitize_key( (string) $status );
	return isset( $map[ $key ] ) ? $map[ $key ] : 'neutral';
}

/**
 * A print order's meta value, or $fallback when the value is empty.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $key        Meta key.
 * @param mixed  $fallback   Value to use when the meta value is empty.
 * @return mixed
 */
function mankai_portal_print_order_meta_or( $payment_id, $key, $fallback ) {
	$value = get_post_meta( $payment_id, mankai_portal_meta_key( $key ), true );
	return $value ? $value : $fallback;
}

/**
 * Lower-case extension of an image file, or 'jpg' when it has none.
 *
 * @param string $path File path.
 * @return string
 */
function mankai_portal_print_file_ext( $path ) {
	$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
	return $ext ? $ext : 'jpg';
}

/**
 * Crops an image to a print size's shape for the order ZIP.
 *
 * @param string $source_path Image file to crop.
 * @param float  $target_w_in Print width.
 * @param float  $target_h_in Print height.
 * @param float  $crop_x      Horizontal crop position, 0 (left) to 1 (right).
 * @param float  $crop_y      Vertical crop position, 0 (top) to 1 (bottom).
 * @param string $tmp_dir     Folder the cropped copy is written to.
 * @param string $name_base   File name stem for the copy.
 * @return string Path of the cropped copy; '' when the image already has that shape or the crop failed.
 */
function mankai_portal_generate_crop( $source_path, $target_w_in, $target_h_in, $crop_x, $crop_y, $tmp_dir, $name_base ) {
	$editor = wp_get_image_editor( $source_path );
	if ( is_wp_error( $editor ) ) {
		return '';
	}

	$orig  = $editor->get_size();
	$src_w = $orig['width'];
	$src_h = $orig['height'];
	if ( $src_w < 1 || $src_h < 1 ) {
		return '';
	}

	$target_ratio = $target_w_in / $target_h_in;
	$src_ratio    = $src_w / $src_h;

	if ( abs( $target_ratio - $src_ratio ) < 0.02 ) {
		return '';
	}

	if ( $src_ratio > $target_ratio ) {
		$crop_h = $src_h;
		$crop_w = (int) round( $src_h * $target_ratio );
		$max_x  = $src_w - $crop_w;
		$x      = (int) round( $crop_x * $max_x );
		$y      = 0;
	} else {
		$crop_w = $src_w;
		$crop_h = (int) round( $src_w / $target_ratio );
		$max_y  = $src_h - $crop_h;
		$x      = 0;
		$y      = (int) round( $crop_y * $max_y );
	}

	$crop_w = min( $crop_w, $src_w );
	$crop_h = min( $crop_h, $src_h );
	$x      = max( 0, min( $x, $src_w - $crop_w ) );
	$y      = max( 0, min( $y, $src_h - $crop_h ) );

	$result = $editor->crop( $x, $y, $crop_w, $crop_h );
	if ( is_wp_error( $result ) ) {
		return '';
	}

	$ext      = mankai_portal_print_file_ext( $source_path );
	$out_path = trailingslashit( $tmp_dir ) . sanitize_file_name( $name_base ) . '-crop.' . $ext;
	$saved    = $editor->save( $out_path );

	if ( is_wp_error( $saved ) ) {
		return '';
	}

	return $saved['path'];
}

/**
 * Returns the stylesheet of the print order receipt document.
 *
 * The receipt is a standalone page (and a file in the order's ZIP), so its CSS travels inside it.
 *
 * @return string The CSS.
 */
function mankai_portal_print_order_receipt_css() {
	return '  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#fafafa;color:#0a0a0a;padding:40px 20px}
  .wrap{max-width:700px;margin:0 auto;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 32px rgba(0,0,0,.1)}
  .hd{background:#0a0a0a;color:#fff;padding:32px 40px}
  .hd h1{font-size:24px;font-weight:800;margin-bottom:4px}
  .hd .sub{font-size:14px;opacity:.7}
  .body{padding:32px 40px}
  .meta{display:grid;grid-template-columns:1fr 1fr;gap:12px 24px;margin-bottom:28px;padding:20px;background:#fafafa;border-radius:10px}
  .meta-item label{font-size:10px;font-weight:800;color:#525252;display:block;margin-bottom:3px}
  .meta-item span{font-size:14px;font-weight:600;color:#0a0a0a}
  table{width:100%;border-collapse:collapse}
  th{font-size:10px;font-weight:800;color:#525252;padding:10px 14px;border-bottom:2px solid #e5e5e5;text-align:left}
  th:last-child{text-align:right}
  .ft{margin-top:28px;padding-top:20px;border-top:1px solid #e5e5e5;font-size:12px;color:#525252;text-align:center}';
}

/**
 * Build HTML receipt for a print order (admin view, ZIP bundle, or print).
 *
 * @param int $payment_id Payment post ID.
 * @return string Full HTML document or empty string if not a print order.
 */
function mankai_portal_get_print_order_receipt_html( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return '';
	}
	$cat = get_post_meta( $payment_id, 'mankai_payment_category', true );
	if ( 'print_order' !== $cat ) {
		return '';
	}

	$currency    = strtoupper( (string) mankai_portal_print_order_meta_or( $payment_id, 'currency', function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' ) );
	$paid_at     = (string) get_post_meta( $payment_id, 'mankai_paid_at', true );
	$date_str    = $paid_at ? mankai_portal_client_date_wall( 'short_year', strtotime( $paid_at ) ) : mankai_portal_client_date( 'short_year', (int) get_post_time( 'U', false, $payment_id ) );
	$order_items = (array) get_post_meta( $payment_id, 'mankai_print_order_items', true );
	$gallery_id  = absint( get_post_meta( $payment_id, 'mankai_print_order_gallery_id', true ) );
	$po_status   = sanitize_key( (string) mankai_portal_print_order_meta_or( $payment_id, 'print_order_status', 'paid' ) );
	$txn_id      = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_gateway_transaction_id', true ) );
	$user_id     = absint( get_post_meta( $payment_id, 'mankai_client_user_id', true ) );
	$ship_addr   = (array) get_post_meta( $payment_id, 'mankai_print_order_shipping_address', true );
	$ship_mode   = (string) get_post_meta( $payment_id, 'mankai_print_order_shipping_mode', true );

	$user         = $user_id ? get_user_by( 'id', $user_id ) : null;
	$client_name  = $user ? $user->display_name : '';
	$client_email = $user ? $user->user_email : '';
	$gal_title    = $gallery_id ? get_the_title( $gallery_id ) : '';

	$status_label = function_exists( 'mankai_get_print_order_status_label' ) ? mankai_get_print_order_status_label( $po_status ) : ucfirst( $po_status );

	$line_total = 0.0;
	foreach ( $order_items as $it ) {
		if ( is_array( $it ) ) {
			$line_total += (float) ( $it['price'] ?? 0 );
		}
	}
	$stored_amount = function_exists( 'mankai_portal_payment_get_net_applied_amount' ) ? mankai_portal_payment_get_net_applied_amount( $payment_id ) : 0;
	$order_total   = $line_total > 0 ? $line_total : $stored_amount;

	$currency_sym = function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol( $currency ) : '$';
	$items_html   = '';
	foreach ( $order_items as $it ) {
		if ( ! is_array( $it ) ) {
			continue;
		}
		$iname       = esc_html( (string) ( $it['product_name'] ?? __( 'Product', 'mankai-crm' ) ) );
		$iprice      = (float) ( $it['price'] ?? 0 );
		$isize_w     = (float) ( $it['size_w'] ?? 0 );
		$isize_h     = (float) ( $it['size_h'] ?? 0 );
		$iqty        = max( 1, (int) ( $it['qty'] ?? 1 ) );
		$size_info   = ( $isize_w > 0 && $isize_h > 0 ) ? '<div style="font-size:11px;color:#737373;margin-top:2px;">' . esc_html( $isize_w . '" × ' . $isize_h . '"' ) . ' · ' . esc_html( sprintf( /* translators: %d: quantity */ __( 'Qty %d', 'mankai-crm' ), $iqty ) ) . '</div>' : '';
		$items_html .= '<tr>';
		$items_html .= '<td style="padding:10px 14px;border-bottom:1px solid #fafafa;font-size:14px;">' . $iname . $size_info . '</td>';
		$items_html .= '<td style="padding:10px 14px;border-bottom:1px solid #fafafa;font-size:14px;text-align:right;font-weight:700;">' . esc_html( mankai_portal_money_text( $iprice, $currency_sym, 2 ) ) . '</td>';
		$items_html .= '</tr>';
	}
	$items_html .= '<tr>';
	$items_html .= '<td style="padding:12px 14px;font-size:14px;font-weight:800;border-top:2px solid #0a0a0a;">' . esc_html__( 'Order total', 'mankai-crm' ) . '</td>';
	$items_html .= '<td style="padding:12px 14px;font-size:16px;font-weight:800;text-align:right;border-top:2px solid #0a0a0a;">' . esc_html( mankai_portal_money_text( $order_total, $currency_sym, 2 ) ) . '</td>';
	$items_html .= '</tr>';

	$ship_block = '';
	if ( ! empty( $ship_addr['line1'] ) ) {
		$lines = array( $ship_addr['line1'] );
		if ( ! empty( $ship_addr['line2'] ) ) {
			$lines[] = $ship_addr['line2'];
		}
		$city_ln = trim( ( $ship_addr['city'] ?? '' ) . ', ' . ( $ship_addr['state'] ?? '' ) . ' ' . ( $ship_addr['zip'] ?? '' ) );
		if ( '' !== $city_ln ) {
			$lines[] = $city_ln;
		}
		if ( ! empty( $ship_addr['country'] ) ) {
			$lines[] = $ship_addr['country'];
		}
		$lines        = array_values( array_filter( array_map( 'trim', $lines ) ) );
		$ship_lines_h = '';
		foreach ( $lines as $ln ) {
			$ship_lines_h .= ( '' !== $ship_lines_h ? '<br />' : '' ) . esc_html( $ln );
		}
		$ship_block = '<div class="meta-item" style="grid-column:1/-1;"><label>' . esc_html__( 'Ship to', 'mankai-crm' ) . '</label><span>' . $ship_lines_h . '</span></div>';
		if ( 'intercept' === $ship_mode ) {
			$ship_block .= '<div class="meta-item" style="grid-column:1/-1;"><span style="font-size:12px;color:#737373;">' . esc_html__( 'Fulfillment: quality-checked by photographer before shipping.', 'mankai-crm' ) . '</span></div>';
		}
	}

	$blog_name = get_bloginfo( 'name' );
	// The language the receipt is written in (the client's), not WordPress's.
	$lang_attr = mankai_portal_document_lang_tag();

	$receipt_html = '<!DOCTYPE html>
<html lang="' . esc_attr( $lang_attr ) . '">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>' . esc_html( sprintf( /* translators: %d: order id */ __( 'Print Order #%d', 'mankai-crm' ), $payment_id ) ) . ': ' . esc_html( $blog_name ) . '</title>
' . mankai_portal_inline_style_markup( 'mankai-print-order-receipt', mankai_portal_print_order_receipt_css() ) . '
</head>
<body>
<div class="wrap">
  <div class="hd">
    <h1>' . esc_html( sprintf( /* translators: %d: order id */ __( 'Print Order #%d', 'mankai-crm' ), $payment_id ) ) . '</h1>
    <div class="sub">' . esc_html( sprintf( /* translators: %s: date */ __( 'Placed %s', 'mankai-crm' ), $date_str ) ) . '</div>
  </div>
  <div class="body">
    <div class="meta">
      <div class="meta-item"><label>' . esc_html__( 'Customer', 'mankai-crm' ) . '</label><span>' . esc_html( $client_name ? $client_name : '-' ) . '</span></div>
      <div class="meta-item"><label>' . esc_html__( 'Email', 'mankai-crm' ) . '</label><span>' . esc_html( $client_email ? $client_email : '-' ) . '</span></div>
      <div class="meta-item"><label>' . esc_html__( 'Gallery', 'mankai-crm' ) . '</label><span>' . esc_html( $gal_title ? $gal_title : '-' ) . '</span></div>
      <div class="meta-item"><label>' . esc_html__( 'Fulfillment status', 'mankai-crm' ) . '</label><span>' . esc_html( $status_label ) . '</span></div>
      ' . ( $txn_id ? '<div class="meta-item"><label>' . esc_html__( 'Transaction ID', 'mankai-crm' ) . '</label><span>' . esc_html( $txn_id ) . '</span></div>' : '' ) . '
      ' . $ship_block . '
    </div>
    <table>
      <thead><tr><th>' . esc_html__( 'Item / print details', 'mankai-crm' ) . '</th><th>' . esc_html__( 'Price', 'mankai-crm' ) . '</th></tr></thead>
      <tbody>' . $items_html . '</tbody>
    </table>
    <div class="ft">' . esc_html( $blog_name ) . ' · ' . esc_html__( 'Print order receipt', 'mankai-crm' ) . ' · ' . esc_html( sprintf( /* translators: %s: datetime */ __( 'Generated %s', 'mankai-crm' ), mankai_portal_client_date( 'short_year' ) . ' ' . mankai_portal_client_date( 'time' ) ) ) . '</div>
  </div>
</div>
</body>
</html>';

	return $receipt_html;
}

/**
 * Shows a print order's receipt in the browser (?cp_po_receipt=<id>&_nonce=...).
 *
 * @return void
 */
function mankai_portal_handle_print_order_receipt_view() {
	if ( empty( $_GET['cp_po_receipt'] ) || empty( $_GET['_nonce'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized.', 'mankai-crm' ) );
	}
	$payment_id = absint( $_GET['cp_po_receipt'] );
	if ( ! $payment_id ) {
		wp_die( esc_html__( 'Invalid order ID.', 'mankai-crm' ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_nonce'] ) ), 'mankai_po_receipt_' . $payment_id ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ) );
	}
	$html = mankai_portal_get_print_order_receipt_html( $payment_id );
	if ( '' === $html ) {
		wp_die( esc_html__( 'Receipt could not be loaded.', 'mankai-crm' ) );
	}
	nocache_headers();
	header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a whole receipt page from mankai_portal_get_print_order_receipt_html(), which escapes every value it puts in.
	exit;
}

/**
 * Fetches a print-order image that is not on this server's disk, for the order ZIP.
 *
 * Certificates are verified. A local site with a self-signed certificate can return false from the
 * `mankai_print_order_thumb_sslverify` filter.
 *
 * @param string $thumb_url Image URL stored on the order line.
 * @return array|WP_Error Response of wp_safe_remote_get().
 */
function mankai_portal_print_order_fetch_thumb( $thumb_url ) {
	return wp_safe_remote_get(
		$thumb_url,
		array(
			'timeout'   => 15,
			'sslverify' => (bool) apply_filters( 'mankai_print_order_thumb_sslverify', true, $thumb_url ),
		)
	);
}

/**
 * A folder for one print-order ZIP, in the private staging folder, so client photos never pass
 * through the system temp folder (the download removes it when sent). Stops the request when the
 * private folder can't be written.
 *
 * @param int $payment_id Print order (payment) id.
 * @return string Absolute folder.
 */
function mankai_portal_print_order_zip_tmp_dir( $payment_id ) {
	$gal_root = function_exists( 'mankai_gallery_storage_root' ) ? (string) mankai_gallery_storage_root() : '';
	$tmp_dir  = $gal_root . '/.tmp/zip-print-order-' . absint( $payment_id ) . '-' . wp_generate_password( 12, false );
	if ( '' === $gal_root || ! mankai_private_media_mkdir( $tmp_dir ) ) {
		wp_die( esc_html__( 'Could not create the ZIP file: the private folder can\'t be written.', 'mankai-crm' ) );
	}
	return $tmp_dir;
}

/**
 * Downloads a print order as a ZIP (?cp_po_download=<id>&_nonce=...).
 *
 * @return void
 */
function mankai_portal_handle_print_order_zip_download() {
	if ( ! isset( $_GET['cp_po_download'] ) || ! isset( $_GET['_nonce'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized.', 'mankai-crm' ) );
	}
	$payment_id = absint( $_GET['cp_po_download'] );
	if ( ! $payment_id ) {
		wp_die( esc_html__( 'Invalid order ID.', 'mankai-crm' ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) ( $_GET['_nonce'] ?? '' ) ) ), 'mankai_po_download_' . $payment_id ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ) );
	}

	$cat = get_post_meta( $payment_id, 'mankai_payment_category', true );
	if ( 'print_order' !== $cat ) {
		wp_die( esc_html__( 'Not a print order.', 'mankai-crm' ) );
	}

	// ── Gather order data ──────────────────────────────────────
	$currency    = strtoupper( (string) mankai_portal_print_order_meta_or( $payment_id, 'currency', mankai_portal_get_default_currency() ) );
	$paid_at     = (string) get_post_meta( $payment_id, 'mankai_paid_at', true );
	$date_str    = $paid_at ? mankai_portal_client_date_wall( 'short_year', strtotime( $paid_at ) ) : mankai_portal_client_date( 'short_year', (int) get_post_time( 'U', false, $payment_id ) );
	$order_items = (array) get_post_meta( $payment_id, 'mankai_print_order_items', true );
	$gallery_id  = absint( get_post_meta( $payment_id, 'mankai_print_order_gallery_id', true ) );
	$po_status   = sanitize_key( (string) mankai_portal_print_order_meta_or( $payment_id, 'print_order_status', 'paid' ) );
	$txn_id      = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_gateway_transaction_id', true ) );
	$user_id     = absint( get_post_meta( $payment_id, 'mankai_client_user_id', true ) );

	$user         = $user_id ? get_user_by( 'id', $user_id ) : null;
	$client_name  = $user ? $user->display_name : '';
	$client_email = $user ? $user->user_email : '';
	$gal_title    = $gallery_id ? get_the_title( $gallery_id ) : '';

	$status_label = function_exists( 'mankai_get_print_order_status_label' ) ? mankai_get_print_order_status_label( $po_status ) : ucfirst( $po_status );

	// Compute accurate total from items.
	$line_total = 0.0;
	foreach ( $order_items as $it ) {
		if ( is_array( $it ) ) {
			$line_total += (float) ( $it['price'] ?? 0 );
		}
	}
	$stored_amount = mankai_portal_payment_get_net_applied_amount( $payment_id );
	$order_total   = $line_total > 0 ? $line_total : $stored_amount;

	$currency_sym = function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol( $currency ) : '$';

	// ── Build temporary directory (private staging folder) ─────
	$tmp_dir = mankai_portal_print_order_zip_tmp_dir( $payment_id );

	$zip_name = 'print-order-' . $payment_id . '.zip';
	$zip_path = $tmp_dir . '/' . $zip_name;

	$zip = new ZipArchive();
	if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
		wp_die( esc_html__( 'Could not create ZIP file. Ensure ZipArchive is available on your server.', 'mankai-crm' ) );
	}

	// ── Download & add each image (cropped + original) ─────────
	$added_images = array();

	foreach ( $order_items as $idx => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$att_id    = absint( $item['attachment_id'] ?? 0 );
		$thumb_url = (string) ( $item['thumb_url'] ?? '' );
		$prod_name = sanitize_file_name( (string) ( $item['product_name'] ?? 'product' ) );
		$num       = $idx + 1;

		$size_w = (float) ( $item['size_w'] ?? 0 );
		$size_h = (float) ( $item['size_h'] ?? 0 );
		$crop_x = (float) ( $item['crop_x'] ?? 0.5 );
		$crop_y = (float) ( $item['crop_y'] ?? 0.5 );

		$fulfill_copy = function_exists( 'mankai_print_line_fulfill_path' ) ? mankai_print_line_fulfill_path( $item ) : '';
		$full_path    = ( $fulfill_copy && is_file( $fulfill_copy ) ) ? $fulfill_copy : ( $att_id ? get_attached_file( $att_id ) : '' );
		$have_local   = $full_path && file_exists( $full_path );
		$ext          = $have_local ? mankai_portal_print_file_ext( $full_path ) : 'jpg';

		$original_name = 'originals/' . $num . '-' . $prod_name . '.' . $ext;
		$cropped_name  = 'cropped/' . $num . '-' . $prod_name . '-crop.' . $ext;

		$img_entry = array(
			'num'      => $num,
			'name'     => $item['product_name'] ?? __( 'Product', 'mankai-crm' ),
			'size'     => $item['size_label'] ?? ( $item['size'] ?? '' ),
			'size_w'   => $size_w,
			'size_h'   => $size_h,
			'price'    => $item['price'] ?? 0,
			'qty'      => $item['qty'] ?? 1,
			'crop_x'   => $crop_x,
			'crop_y'   => $crop_y,
			'original' => '',
			'cropped'  => '',
		);

		if ( $have_local ) {
			$zip->addFile( $full_path, $original_name );
			$img_entry['original'] = $original_name;

			// Generate server-side crop if size + crop data available.
			if ( $size_w > 0 && $size_h > 0 ) {
				$cropped_path = mankai_portal_generate_crop( $full_path, $size_w, $size_h, $crop_x, $crop_y, $tmp_dir, $num . '-' . $prod_name );
				if ( $cropped_path && file_exists( $cropped_path ) ) {
					$crop_ext     = mankai_portal_print_file_ext( $cropped_path );
					$cropped_name = 'cropped/' . $num . '-' . $prod_name . '-crop.' . $crop_ext;
					$zip->addFile( $cropped_path, $cropped_name );
					$img_entry['cropped'] = $cropped_name;
				}
			}
		} elseif ( $thumb_url ) {
			$response = mankai_portal_print_order_fetch_thumb( $thumb_url );
			if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
				$body          = wp_remote_retrieve_body( $response );
				$ctype         = wp_remote_retrieve_header( $response, 'content-type' );
				$ext           = strpos( $ctype, 'png' ) !== false ? 'png' : ( strpos( $ctype, 'gif' ) !== false ? 'gif' : 'jpg' );
				$original_name = 'originals/' . $num . '-' . $prod_name . '.' . $ext;
				$zip->addFromString( $original_name, $body );
				$img_entry['original'] = $original_name;
			}
		}

		$added_images[] = $img_entry;
	}

	$receipt_html = mankai_portal_get_print_order_receipt_html( $payment_id );
	if ( $receipt_html ) {
		$zip->addFromString( 'order-receipt.html', $receipt_html );
	}

	// ── Per-photo manifest (JSON + readable TXT) ──────────────
	$manifest = array(
		'order_id' => $payment_id,
		'date'     => $date_str,
		'customer' => $client_name,
		'email'    => $client_email,
		'gallery'  => $gal_title,
		'currency' => $currency,
		'total'    => $order_total,
		'items'    => array(),
	);
	foreach ( $added_images as $ie ) {
		$manifest['items'][] = array(
			'item_number' => $ie['num'],
			'product'     => $ie['name'],
			'print_size'  => $ie['size'],
			'size_inches' => $ie['size_w'] . 'x' . $ie['size_h'],
			'qty'         => $ie['qty'],
			'price'       => $ie['price'],
			'crop_x'      => $ie['crop_x'],
			'crop_y'      => $ie['crop_y'],
			'original'    => $ie['original'],
			'cropped'     => $ie['cropped'],
		);
	}
	$zip->addFromString( 'order-manifest.json', wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );

	// ── Plain-text order summary ──────────────────────────────
	$sep = str_repeat( '=', 56 );
	$div = str_repeat( '-', 56 );
	$txt = sprintf(
		/* translators: %d: payment/order id */
		__( 'PRINT ORDER #%d', 'mankai-crm' ),
		$payment_id
	) . "\n$sep\n";
	$txt .= sprintf(
		/* translators: %s: order date */
		__( 'Date:       %s', 'mankai-crm' ),
		$date_str
	) . "\n";
	$txt .= sprintf(
		/* translators: %s: customer name */
		__( 'Customer:   %s', 'mankai-crm' ),
		$client_name
	) . "\n";
	$txt .= sprintf(
		/* translators: %s: customer email */
		__( 'Email:      %s', 'mankai-crm' ),
		$client_email
	) . "\n";
	$txt .= sprintf(
		/* translators: %s: gallery title */
		__( 'Gallery:    %s', 'mankai-crm' ),
		$gal_title
	) . "\n";
	$txt .= sprintf(
		/* translators: %s: status label */
		__( 'Status:     %s', 'mankai-crm' ),
		$status_label
	) . "\n";
	if ( $txn_id ) {
		$txt .= sprintf(
			/* translators: %s: transaction id */
			__( 'Txn ID:     %s', 'mankai-crm' ),
			$txn_id
		) . "\n";
	}
	$txt .= "\n$div\n" . __( 'ITEMS', 'mankai-crm' ) . "\n$div\n";
	foreach ( $added_images as $ie ) {
		$txt .= sprintf( "#%-3d %-30s %s\n", $ie['num'], substr( $ie['name'], 0, 30 ), mankai_portal_money_text( (float) $ie['price'], $currency_sym, 2 ) );
		$txt .= sprintf(
			/* translators: 1: print size label, 2: width inches, 3: height inches */
			__( '     Print size: %1$s (%2$s" x %3$s")', 'mankai-crm' ),
			$ie['size'],
			$ie['size_w'],
			$ie['size_h']
		) . "\n";
		$txt .= sprintf(
			/* translators: 1: quantity, 2: crop X %%, 3: crop Y %% */
			__( '     Qty: %1$d | Crop: %2$d%%, %3$d%%', 'mankai-crm' ),
			$ie['qty'],
			(int) round( $ie['crop_x'] * 100 ),
			(int) round( $ie['crop_y'] * 100 )
		) . "\n";
		if ( $ie['original'] ) {
			$txt .= sprintf(
				/* translators: %s: file path */
				__( '     Original: %s', 'mankai-crm' ),
				$ie['original']
			) . "\n";
		}
		if ( $ie['cropped'] ) {
			$txt .= sprintf(
				/* translators: %s: file path */
				__( '     Cropped:  %s', 'mankai-crm' ),
				$ie['cropped']
			) . "\n";
		}
		$txt .= "\n";
	}
	$txt .= "$div\n";
	$txt .= sprintf(
		"%-34s %s\n",
		__( 'ORDER TOTAL', 'mankai-crm' ),
		mankai_portal_money_text( $order_total, $currency_sym, 2 )
	);
	$txt .= "$sep\n\n";
	$txt .= __( 'FOLDER STRUCTURE:', 'mankai-crm' ) . "\n";
	$txt .= __( '  /originals/  Full-resolution uncropped images', 'mankai-crm' ) . "\n";
	$txt .= __( '  /cropped/    Client-positioned crops (ready for print)', 'mankai-crm' ) . "\n";
	$txt .= __( '  order-receipt.html    Formatted HTML receipt', 'mankai-crm' ) . "\n";
	$txt .= __( '  order-manifest.json   Machine-readable order details', 'mankai-crm' ) . "\n";

	$zip->addFromString( 'order-summary.txt', $txt );

	$zip->close();

	// ── Stream the ZIP ─────────────────────────────────────────
	if ( ! file_exists( $zip_path ) ) {
		wp_die( esc_html__( 'ZIP file could not be created.', 'mankai-crm' ) );
	}

	nocache_headers();
	header( 'Content-Type: application/zip' );
	header( 'Content-Disposition: attachment; filename="' . $zip_name . '"' );
	header( 'Content-Length: ' . filesize( $zip_path ) );
	header( 'Pragma: no-cache' );
	readfile( $zip_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams the zip without loading it into memory.

	// Cleanup temp dir (crop files + zip).
	$tmp_files = glob( trailingslashit( $tmp_dir ) . '*' );
	if ( is_array( $tmp_files ) ) {
		foreach ( $tmp_files as $f ) {
			wp_delete_file( $f );
		}
	}
	@rmdir( $tmp_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged -- removes the temp folder made for this download.
	exit;
}
