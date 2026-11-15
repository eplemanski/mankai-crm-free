<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Live client-portal Invoices list (flat Sessions language).
 */
function mankai_portal_inv_list_today_start() {
	if ( function_exists( 'mankai_portal_sess_list_today_start' ) ) {
		return mankai_portal_sess_list_today_start();
	}
	try {
		$dt = new DateTimeImmutable( 'today', wp_timezone() );
		return $dt->getTimestamp();
	} catch ( Exception $e ) {
		return (int) strtotime( 'today' );
	}
}

/**
 * Formats an amount as a money string.
 *
 * @param float  $amount   Amount to format.
 * @param string $currency Currency code.
 * @return string Formatted money.
 */
function mankai_portal_inv_list_money( $amount, $currency ) {
	if ( function_exists( 'mankai_portal_home_money' ) ) {
		return (string) mankai_portal_home_money( $amount, $currency );
	}
	if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
		return (string) mankai_portal_format_money_plain( (float) $amount, (string) $currency );
	}
	return number_format( (float) $amount, 2 );
}

/**
 * Whether Invoices list should flatten rows for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_inv_list_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * Returns the next due date for an entity as Y-m-d.
 *
 * @param int $entity_id Entity post ID.
 * @return string Due date as Y-m-d, or empty when none.
 */
function mankai_portal_inv_list_due_ymd( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! function_exists( 'mankai_portal_calc_next_due_date' ) ) {
		return '';
	}
	$next = mankai_portal_calc_next_due_date( $entity_id );
	$dt   = $next['date'] ?? null;
	if ( $dt instanceof DateTimeImmutable ) {
		return $dt->format( 'Y-m-d' );
	}
	return '';
}

/**
 * Builds the payment URL for an entity.
 *
 * @param int $entity_id Entity post ID.
 * @return string Payment URL, or empty when none can be built.
 */
function mankai_portal_inv_list_pay_url( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return '';
	}
	$kind = ( function_exists( 'mankai_portal_unpaid_retainer_amount' )
		&& mankai_portal_unpaid_retainer_amount( $entity_id ) > ( defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01 ) )
		? 'retainer'
		: '';
	if ( function_exists( 'mankai_portal_entity_pay_url' ) ) {
		$url = mankai_portal_entity_pay_url( $entity_id, $kind );
		if ( '' !== $url ) {
			return $url;
		}
	}
	$base = function_exists( 'mankai_portal_get_portal_route_url' ) ? (string) mankai_portal_get_portal_route_url( 'billing' ) : '';
	if ( '' === $base ) {
		return '';
	}
	$args = array( 'cp_bill_project' => $entity_id );
	if ( 'retainer' === $kind ) {
		$args['cp_pay'] = 'retainer';
	}
	return add_query_arg( $args, $base );
}

/**
 * Date chip for an invoice row: tone plus a short month/day face.
 *
 * Moved here verbatim from the deleted src/portal/projects-list.php, which
 * was its only home. Every row on this page runs through it, sessions and
 * standalone invoices included.
 *
 * @param string $ymd         Due date as Y-m-d, or empty.
 * @param int    $today_start Timestamp for local midnight today.
 * @param string $status      Row status, to mute a chip once it is settled.
 * @return array{tone:string,month:string,day:string,iso:string}
 */
function mankai_portal_proj_list_due_face( $ymd, $today_start, $status ) {
	$ymd         = trim( (string) $ymd );
	$today_start = (int) $today_start;
	$status      = sanitize_key( (string) $status );
	$empty       = array(
		'tone'  => '',
		'month' => '',
		'day'   => '',
		'iso'   => '',
	);
	if ( '' === $ymd || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) {
		return $empty;
	}

	$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	try {
		$dt = new DateTimeImmutable( $ymd . ' 12:00:00', $tz );
	} catch ( Exception $e ) {
		return $empty;
	}
	$date_ts = $dt->getTimestamp();
	$day_len = defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : 86400;
	$diff    = (int) floor( ( $date_ts - $today_start ) / $day_len );
	$day     = function_exists( 'date_i18n' ) ? date_i18n( 'j', $date_ts ) : gmdate( 'j', $date_ts );
	$iso     = $ymd;
	$done    = in_array( $status, array( 'completed', 'paid', 'canceled', 'cancelled' ), true );

	if ( $diff < 0 && $done ) {
		return array(
			'tone'  => 'past',
			'month' => function_exists( 'date_i18n' ) ? date_i18n( 'M', $date_ts ) : gmdate( 'M', $date_ts ),
			'day'   => $day,
			'iso'   => $iso,
		);
	}
	if ( $diff < 0 ) {
		return array(
			'tone'  => 'overdue',
			'month' => __( 'Due', 'mankai-crm' ),
			'day'   => $day,
			'iso'   => $iso,
		);
	}
	if ( 0 === $diff ) {
		return array(
			'tone'  => 'today',
			'month' => __( 'Today', 'mankai-crm' ),
			'day'   => $day,
			'iso'   => $iso,
		);
	}
	if ( $diff >= 1 && $diff <= 6 ) {
		return array(
			'tone'  => 'soon',
			'month' => function_exists( 'date_i18n' ) ? date_i18n( 'D', $date_ts ) : gmdate( 'D', $date_ts ),
			'day'   => $day,
			'iso'   => $iso,
		);
	}

	return array(
		'tone'  => '',
		'month' => function_exists( 'date_i18n' ) ? date_i18n( 'M', $date_ts ) : gmdate( 'M', $date_ts ),
		'day'   => $day,
		'iso'   => $iso,
	);
}

/**
 * Returns whether a row counts as paid or open.
 *
 * @param float  $remaining Amount still owed.
 * @param string $status    Entity status key.
 * @return string Bucket key, paid or open.
 */
function mankai_portal_inv_list_bucket( $remaining, $status ) {
	$status    = sanitize_key( (string) $status );
	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$remaining = (float) $remaining;
	if ( in_array( $status, array( 'cancelled', 'canceled' ), true ) ) {
		return 'paid';
	}
	if ( $remaining <= $tol || 'paid' === $status ) {
		return 'paid';
	}
	return 'open';
}

/**
 * Returns the status label and pill class for a row.
 *
 * @param float  $remaining   Amount still owed.
 * @param string $status      Entity status key.
 * @param string $due_ymd     Due date as Y-m-d, or empty.
 * @param int    $today_start Timestamp for local midnight today.
 * @param int    $entity_id   Optional. Entity post ID. Default 0.
 * @return array{label:string,pill:string} Label and pill class.
 */
function mankai_portal_inv_list_status_bits( $remaining, $status, $due_ymd, $today_start, $entity_id = 0 ) {
	$status    = sanitize_key( (string) $status );
	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$remaining = (float) $remaining;
	$overdue   = false;
	$entity_id = absint( $entity_id );
	if ( $entity_id && function_exists( 'mankai_portal_is_overdue' ) ) {
		$overdue = mankai_portal_is_overdue( $entity_id );
	} elseif ( $due_ymd && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due_ymd ) ) {
		$ts = (int) strtotime( $due_ymd . ' 12:00:00' );
		if ( $ts && $ts < (int) $today_start && $remaining > $tol && ! in_array( $status, array( 'paid', 'cancelled', 'canceled' ), true ) ) {
			$overdue = true;
		}
	}

	if ( in_array( $status, array( 'cancelled', 'canceled' ), true ) ) {
		return array(
			'label' => __( 'Cancelled', 'mankai-crm' ),
			'pill'  => 'cp-home-pill--muted',
		);
	}
	if ( $remaining <= $tol || 'paid' === $status ) {
		return array(
			'label' => __( 'Paid', 'mankai-crm' ),
			'pill'  => 'cp-home-pill--ok',
		);
	}
	if ( $overdue ) {
		return array(
			'label' => __( 'Overdue', 'mankai-crm' ),
			'pill'  => 'cp-home-pill--wait',
		);
	}
	return array(
		'label' => __( 'Open', 'mankai-crm' ),
		'pill'  => 'cp-home-pill--info',
	);
}

/**
 * Builds one invoices list row from an entity.
 *
 * @param int    $entity_id   Entity post ID.
 * @param string $kind        Row kind, such as session or invoice.
 * @param int    $today_start Timestamp for local midnight today.
 * @param array  $extra       Optional. Title, status, due date, labels, image, and URL.
 * @return array Row fields, or an empty array when the entity or URL is missing.
 */
function mankai_portal_inv_list_row_from_entity( $entity_id, $kind, $today_start, $extra = array() ) {
	$entity_id   = absint( $entity_id );
	$today_start = (int) $today_start;
	$extra       = is_array( $extra ) ? $extra : array();
	if ( ! $entity_id ) {
		return array();
	}

	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$currency  = function_exists( 'mankai_portal_get_currency' ) ? mankai_portal_get_currency( $entity_id ) : ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' );
	$remaining = function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $entity_id ) : 0.0;
	$status    = '';
	if ( ! empty( $extra['status'] ) ) {
		$status = sanitize_key( (string) $extra['status'] );
	} elseif ( function_exists( 'mankai_portal_get_project_status' ) ) {
		$status = sanitize_key( (string) mankai_portal_get_project_status( $entity_id ) );
	}

	$title = sanitize_text_field( (string) ( $extra['title'] ?? get_the_title( $entity_id ) ) );
	if ( '' === $title ) {
		$title = sprintf(
			/* translators: %d: invoice id */
			__( 'Invoice #%d', 'mankai-crm' ),
			$entity_id
		);
	}

	$due_ymd     = (string) ( $extra['due_ymd'] ?? mankai_portal_inv_list_due_ymd( $entity_id ) );
	$bits        = mankai_portal_inv_list_status_bits( $remaining, $status, $due_ymd, $today_start, $entity_id );
	$face_status = 'open';
	if ( in_array( $status, array( 'cancelled', 'canceled' ), true ) ) {
		$face_status = 'cancelled';
	} elseif ( $remaining <= $tol || 'paid' === $status ) {
		$face_status = 'paid';
	}
	$face = mankai_portal_proj_list_due_face( $due_ymd, $today_start, $face_status );

	$sub_bits = array();
	$kind_lbl = sanitize_text_field( (string) ( $extra['kind_label'] ?? '' ) );
	if ( $kind_lbl ) {
		$sub_bits[] = $kind_lbl;
	}
	if ( ! empty( $extra['detail'] ) ) {
		$sub_bits[] = sanitize_text_field( (string) $extra['detail'] );
	}

	$due_chip = '';
	if ( $remaining > $tol && ! in_array( $status, array( 'cancelled', 'canceled', 'paid' ), true ) ) {
		$money = mankai_portal_inv_list_money( $remaining, $currency );
		if ( ! empty( $bits['label'] ) && __( 'Overdue', 'mankai-crm' ) === $bits['label'] ) {
			$due_chip = sprintf(
				/* translators: %s: remaining balance */
				__( 'Due %s', 'mankai-crm' ),
				$money
			);
		} elseif ( $entity_id && function_exists( 'mankai_portal_is_payment_due_soon' ) && mankai_portal_is_payment_due_soon( $entity_id ) ) {
			$due_chip = sprintf(
				/* translators: %s: remaining balance */
				__( 'Due soon %s', 'mankai-crm' ),
				$money
			);
		} else {
			$due_chip = sprintf(
				/* translators: %s: remaining balance */
				__( '%s left', 'mankai-crm' ),
				$money
			);
		}
	}

	$url = (string) ( $extra['url'] ?? mankai_portal_inv_list_pay_url( $entity_id ) );
	if ( '' === $url ) {
		return array();
	}

	$image      = (string) ( $extra['image'] ?? '' );
	$due_ts     = $due_ymd ? (int) strtotime( $due_ymd . ' 12:00:00' ) : 0;
	$month_chip = '';
	if ( $due_ts ) {
		$month_chip = function_exists( 'date_i18n' ) ? date_i18n( 'M', $due_ts ) : gmdate( 'M', $due_ts );
	}

	return array(
		'id'         => $entity_id,
		'title'      => $title,
		'kind'       => sanitize_key( (string) $kind ),
		'sub'        => implode( ' · ', $sub_bits ),
		'label'      => $bits['label'],
		'pill'       => $bits['pill'],
		'due'        => $due_chip,
		'month'      => (string) ( $face['month'] ?? '' ),
		'month_chip' => $month_chip,
		'day'        => (string) ( $face['day'] ?? '' ),
		'tone'       => (string) ( $face['tone'] ?? '' ),
		'iso'        => (string) ( $face['iso'] ?? '' ),
		'image'      => $image,
		'url'        => $url,
		'date_ts'    => $due_ts,
		'bucket'     => mankai_portal_inv_list_bucket( $remaining, $status ),
	);
}

/**
 * Collects session, phase, and invoice rows for a client.
 *
 * @param int $user_id User ID.
 * @return array List rows for the invoices page.
 */
function mankai_portal_inv_list_collect_rows( $user_id ) {
	$user_id = absint( $user_id );
	$today   = mankai_portal_inv_list_today_start();
	$rows    = array();
	$seen    = array();

	$session_posts = array();
	if ( $user_id && function_exists( 'mankai_portal_get_sessions_for_user' ) ) {
		$sd            = mankai_portal_get_sessions_for_user( $user_id, 200 );
		$session_posts = (array) ( $sd['posts'] ?? array() );
	}

	$skip_invoice_ids = array();
	if ( function_exists( 'mankai_portal_bill_pay_wallet_milestone_invoice_ids_from_projects' ) ) {
		$skip_invoice_ids = mankai_portal_bill_pay_wallet_milestone_invoice_ids_from_projects( $user_id, $session_posts );
		$skip_invoice_ids = array_values( array_unique( array_filter( array_map( 'absint', $skip_invoice_ids ) ) ) );
	}

	if ( $user_id && ! empty( $session_posts ) ) {
		foreach ( $session_posts as $p ) {
			$sid = absint( is_object( $p ) ? ( $p->ID ?? 0 ) : $p );
			if ( ! $sid || ( function_exists( 'mankai_portal_user_can_access_session' ) && ! mankai_portal_user_can_access_session( $user_id, $sid ) ) ) {
				continue;
			}
			$ms_sess = function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $sid );
			if ( $ms_sess && function_exists( 'mankai_portal_get_project_milestones' ) ) {
				$sess_title = sanitize_text_field( (string) get_the_title( $sid ) );
				$idx        = 0;
				foreach ( (array) mankai_portal_get_project_milestones( $sid ) as $row ) {
					++$idx;
					if ( ! is_array( $row ) ) {
						continue;
					}
					$mtitle = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
					if ( '' === $mtitle ) {
						$mtitle = sprintf(
							/* translators: %d: phase ordinal */
							__( 'Phase #%d', 'mankai-crm' ),
							$idx
						);
					}
					$iid = absint( $row['invoice_id'] ?? 0 );
					if ( $iid > 0 && ( ! function_exists( 'mankai_portal_user_can_access_general_invoice' ) || ! mankai_portal_user_can_access_general_invoice( $user_id, $iid ) ) ) {
						$iid = 0;
					}
					if ( $iid > 0 && ( ! function_exists( 'mankai_portal_invoice_is_client_visible' ) || ! mankai_portal_invoice_is_client_visible( $iid ) ) ) {
						$iid = 0;
					}
					if ( $iid > 0 ) {
						$seen[ $iid ] = true;
						$built        = mankai_portal_inv_list_row_from_entity(
							$iid,
							'invoice',
							$today,
							array(
								'title'      => $sess_title ? ( $sess_title . ' · ' . $mtitle ) : $mtitle,
								'kind_label' => __( 'Phase', 'mankai-crm' ),
							)
						);
						if ( ! empty( $built ) ) {
							$rows[] = $built;
						}
					}
				}
				continue;
			}
			$type   = (string) get_post_meta( $sid, 'mankai_session_type', true );
			$trow   = ( $type && function_exists( 'mankai_portal_home_session_type_row' ) ) ? mankai_portal_home_session_type_row( $type ) : array();
			$tlabel = sanitize_text_field( (string) ( $trow['label'] ?? '' ) );
			if ( '' === $tlabel && $type && function_exists( 'mankai_get_session_type_label' ) ) {
				$tlabel = (string) mankai_get_session_type_label( $type );
			}
			$built = mankai_portal_inv_list_row_from_entity(
				$sid,
				'session',
				$today,
				array(
					'status'     => (string) ( get_post_meta( $sid, 'mankai_session_status', true ) ? get_post_meta( $sid, 'mankai_session_status', true ) : 'booked' ),
					'kind_label' => __( 'Session', 'mankai-crm' ),
					'detail'     => $tlabel,
					'image'      => (string) ( $trow['image'] ?? '' ),
				)
			);
			if ( ! empty( $built ) ) {
				$rows[] = $built;
			}
		}
	}

	if ( $user_id && function_exists( 'mankai_portal_get_general_invoices_for_user' ) ) {
		$general = mankai_portal_get_general_invoices_for_user(
			$user_id,
			array(
				'posts_per_page' => 200,
				'post_status'    => 'publish',
			)
		);
		foreach ( (array) $general as $gp ) {
			$iid = absint( is_object( $gp ) ? ( $gp->ID ?? 0 ) : $gp );
			if ( ! $iid || ! empty( $seen[ $iid ] ) || in_array( $iid, $skip_invoice_ids, true ) ) {
				continue;
			}
			if ( function_exists( 'mankai_portal_user_can_access_general_invoice' ) && ! mankai_portal_user_can_access_general_invoice( $user_id, $iid ) ) {
				continue;
			}
			if ( ! function_exists( 'mankai_portal_invoice_is_client_visible' ) || ! mankai_portal_invoice_is_client_visible( $iid ) ) {
				continue;
			}
			$kind_lbl = function_exists( 'mankai_portal_get_invoice_portal_list_kind_label' )
				? (string) mankai_portal_get_invoice_portal_list_kind_label( $iid )
				: __( 'Invoice', 'mankai-crm' );
			$built    = mankai_portal_inv_list_row_from_entity(
				$iid,
				'invoice',
				$today,
				array(
					'kind_label' => $kind_lbl,
				)
			);
			if ( ! empty( $built ) ) {
				$rows[] = $built;
			}
		}
	}

	return $rows;
}

/**
 * Sorts list rows by due date, then title.
 *
 * @param array  $rows List rows.
 * @param string $dir  Sort direction. Asc puts the earliest date first.
 * @return array Sorted rows.
 */
function mankai_portal_inv_list_sort_rows( $rows, $dir ) {
	$rows = array_values( (array) $rows );
	usort(
		$rows,
		static function ( $a, $b ) use ( $dir ) {
			$av = (int) ( $a['date_ts'] ?? 0 );
			$bv = (int) ( $b['date_ts'] ?? 0 );
			if ( $av === $bv ) {
				return strcasecmp( (string) ( $a['title'] ?? '' ), (string) ( $b['title'] ?? '' ) );
			}
			if ( ! $av ) {
				return 1;
			}
			if ( ! $bv ) {
				return -1;
			}
			return 'asc' === $dir ? ( $av <=> $bv ) : ( $bv <=> $av );
		}
	);
	return $rows;
}

/**
 * Renders one invoice row as HTML.
 *
 * @param array $row List row fields.
 * @return string Row markup, or empty when the row has no URL.
 */
function mankai_portal_inv_list_render_row( $row ) {
	$row = is_array( $row ) ? $row : array();
	$url = (string) ( $row['url'] ?? '' );
	if ( '' === $url ) {
		return '';
	}

	$nodate    = empty( $row['month'] ) || empty( $row['day'] );
	$bucket    = sanitize_key( (string) ( $row['bucket'] ?? 'open' ) );
	$has_image = ! empty( $row['image'] );
	$html      = '<a class="cp-inv-row' . ( $nodate ? ' cp-inv-row--nodate' : '' ) . '" href="' . esc_url( $url ) . '" data-cp-inv-bucket="' . esc_attr( $bucket ) . '">';
	$html     .= '<figure class="cp-inv-thumb' . ( $has_image ? '' : ' cp-inv-thumb--none' ) . '">';
	if ( $has_image ) {
		$html .= '<img src="' . esc_url( (string) $row['image'] ) . '" alt="" loading="lazy" decoding="async" />';
	} else {
		$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>';
	}
	$html .= '</figure>';
	if ( ! $nodate ) {
		$tone = sanitize_key( (string) ( $row['tone'] ?? '' ) );
		$cls  = '';
		if ( 'overdue' === $tone ) {
			$cls = ' is-overdue';
		} elseif ( 'today' === $tone ) {
			$cls = ' is-today';
		} elseif ( 'soon' === $tone ) {
			$cls = ' is-soon';
		} elseif ( 'past' === $tone ) {
			$cls = ' is-past';
		}
		$iso   = (string) ( $row['iso'] ?? '' );
		$month = (string) $row['month'];
		if ( mankai_portal_inv_list_is_pwa_surface() && ! empty( $row['month_chip'] ) ) {
			$month = (string) $row['month_chip'];
		}
		$html .= '<time class="cp-inv-date' . $cls . '"' . ( $iso ? ' datetime="' . esc_attr( $iso ) . '"' : '' ) . '>';
		$html .= '<em>' . esc_html( $month ) . '</em>';
		$html .= '<span class="cp-inv-date-when">';
		$html .= '<strong>' . esc_html( (string) $row['day'] ) . '</strong>';
		$html .= '</span>';
		$html .= '</time>';
	}
	$html .= '<div class="cp-inv-copy">';
	$html .= '<strong>' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</strong>';
	if ( ! empty( $row['sub'] ) ) {
		$html .= '<span class="cp-inv-lede">' . esc_html( (string) $row['sub'] ) . '</span>';
	}
	$html .= '<div class="cp-inv-side">';
	$html .= '<span class="cp-home-pill ' . esc_attr( (string) ( $row['pill'] ?? 'cp-home-pill--info' ) ) . '">' . esc_html( (string) ( $row['label'] ?? '' ) ) . '</span>';
	if ( ! empty( $row['due'] ) ) {
		$html .= '<span class="cp-inv-due">' . esc_html( (string) $row['due'] ) . '</span>';
	}
	$html .= '<span class="cp-inv-open">' . esc_html__( 'Open', 'mankai-crm' ) . '</span>';
	$html .= '</div></div></a>';
	return $html;
}

/**
 * The invoices list's filter script (assets/js/portal-list-filter.js, shared with the sessions list), as
 * HTML for the page string.
 *
 * @return string
 */
function mankai_portal_inv_list_filter_script() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-invoices-list', 'assets/js/portal-list-filter.js' );
	return (string) ob_get_clean();
}

/**
 * Renders the client invoices list page.
 *
 * @param int    $user_id     User ID.
 * @param string $capture_msg Optional. Status note shown above the list.
 * @return string Page markup.
 */
function mankai_portal_render_invoices_list( $user_id, $capture_msg = '' ) {
	$user_id = absint( $user_id );
	$all     = mankai_portal_inv_list_collect_rows( $user_id );
	$open    = array();
	$paid    = array();
	foreach ( $all as $row ) {
		if ( 'paid' === ( $row['bucket'] ?? '' ) ) {
			$paid[] = $row;
		} else {
			$open[] = $row;
		}
	}
	$open = mankai_portal_inv_list_sort_rows( $open, 'asc' );
	$paid = mankai_portal_inv_list_sort_rows( $paid, 'desc' );
	$rows = array_merge( $open, $paid );

	$html  = '<div class="cp-inv">';
	$html .= '<div class="cp-inv-page">';
	if ( $capture_msg ) {
		$html .= '<div class="cp-inv-note" role="status">' . wp_kses_post( $capture_msg ) . '</div>';
	}
	$html .= '<header class="cp-inv-intro">';
	$html .= '<h1 id="cp-inv-title" class="cp-inv-title">' . esc_html__( 'Invoices', 'mankai-crm' ) . '</h1>';
	$html .= '<p class="cp-inv-lead">' . esc_html__( "What you owe, and what's paid.", 'mankai-crm' ) . '</p>';
	$html .= '</header>';

	if ( empty( $rows ) ) {
		$html .= '<section class="cp-inv-block cp-inv-block--empty">';
		$html .= '<div class="cp-inv-empty">';
		if ( function_exists( 'mankai_illust_markup' ) ) {
			$html .= mankai_illust_markup( 'retainer-due', array( 'placement' => 'empty' ) );
		}
		$html .= '<p>' . esc_html__( 'No invoices yet.', 'mankai-crm' ) . '</p>';
		$html .= '<p>' . esc_html__( 'When a session or invoice has a balance, it will show up here.', 'mankai-crm' ) . '</p>';
		$html .= '</div></section></div></div>';
		return $html;
	}

	$filters = array(
		'all'  => __( 'All', 'mankai-crm' ),
		'open' => __( 'Open', 'mankai-crm' ),
		'paid' => __( 'Paid', 'mankai-crm' ),
	);

	$html .= '<section class="cp-inv-block" data-cp-inv-list aria-labelledby="cp-inv-title">';
	$html .= '<div class="cp-inv-legend">';
	$html .= '<div class="cp-inv-filters" role="group" aria-label="' . esc_attr__( 'Filter invoices', 'mankai-crm' ) . '">';
	foreach ( $filters as $key => $label ) {
		if ( 'open' === $key && empty( $open ) ) {
			continue;
		}
		if ( 'paid' === $key && empty( $paid ) ) {
			continue;
		}
		$on    = 'all' === $key;
		$html .= '<button type="button" class="cp-inv-filter' . ( $on ? ' is-on' : '' ) . '" data-cp-inv-filter="' . esc_attr( $key ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
	}
	$html .= '</div></div>';
	$html .= '<div class="cp-inv-rows">';
	foreach ( $rows as $row ) {
		$html .= mankai_portal_inv_list_render_row( $row );
	}
	$html .= '</div>';
	$html .= '<div class="cp-inv-empty" data-cp-inv-empty hidden>';
	if ( function_exists( 'mankai_illust_markup' ) ) {
		$html .= mankai_illust_markup( 'no-search-results', array( 'placement' => 'search' ) );
	}
	$html .= '<p>' . esc_html__( 'Nothing in this view.', 'mankai-crm' ) . '</p>';
	$html .= '</div>';

	$support_url = function_exists( 'mankai_portal_get_support_page_url' ) ? (string) mankai_portal_get_support_page_url() : '';
	$html       .= '<p class="cp-inv-foot">';
	if ( $support_url ) {
		$html .= sprintf(
			/* translators: %s: message the studio link */
			__( 'Questions about a charge? %s.', 'mankai-crm' ),
			'<a href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message the studio', 'mankai-crm' ) . '</a>'
		);
	} else {
		$html .= esc_html__( 'Questions about a charge? Get in touch with the studio.', 'mankai-crm' );
	}
	$html .= '</p>';
	$html .= '</section></div></div>';
	$html .= mankai_portal_inv_list_filter_script();

	return $html;
}
