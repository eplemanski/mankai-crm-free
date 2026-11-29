<?php
/**
 * Client search + invoice account picker for manual payments and expenses.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post title without HTML entity encoding (safe for JSON / option text).
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_portal_finance_post_title_raw( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return '';
	}
	$title = get_post_field( 'post_title', $post_id, 'raw' );
	return is_string( $title ) ? $title : '';
}

/**
 * Short label for an invoice account in the second-step dropdown.
 *
 * @param int    $post_id   Post ID.
 * @param string $post_type Post type.
 * @param string $title     Title.
 * @return string
 */
/**
 * Prime the cache for the accounts in a post list, invoices and sessions alike, and for the record each milestone invoice points at
 * (one batch; use before many get_post_meta / get_post_type calls).
 *
 * @param WP_Post[]|mixed $posts Posts from expense / picker queries.
 */
function mankai_portal_finance_prime_invoice_milestone_meta_cache( $posts ) {
	$ids = array();
	foreach ( (array) $posts as $p ) {
		if ( $p instanceof WP_Post ) {
			$ids[] = (int) $p->ID;
		}
	}
	mankai_portal_prime_records( $ids, array( 'mankai_invoice_source_project_id' ) );
}

/**
 * Suffix for invoice picker labels when the invoice is tied to a milestone.
 *
 * `mankai_invoice_source_project_id` is polymorphic despite its name (D3 froze the
 * spelling): on this install 7 of the 20 rows carrying it point at a Session,
 * not a Project. Labelling every one of them "Project" told the operator that
 * Sessions 3772, 3776, 3990 and 4309 were Projects, which was wrong before this
 * removal and merely more visible after it. The label now follows the linked row.
 *
 * @param int $invoice_id Invoice post ID.
 * @return string Empty, or a parenthesised milestone suffix.
 */
function mankai_portal_finance_invoice_milestone_label_suffix( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( $invoice_id < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return '';
	}
	$src = absint( get_post_meta( $invoice_id, 'mankai_invoice_source_project_id', true ) );
	if ( $src < 1 ) {
		return '';
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $src ) ) {
		/* translators: %d: session post ID */
		$format = __( '(Session #%d milestone)', 'mankai-crm' );
	} else {
		/* translators: %d: linked record post ID */
		$format = __( '(Milestone of #%d)', 'mankai-crm' );
	}

	return ' ' . sprintf( $format, $src );
}

/**
 * Returns a short account label for an invoice, session, overhead account, or other record.
 *
 * @param int    $post_id   Post ID.
 * @param string $post_type Post type slug.
 * @param string $title     Post title.
 * @return string Short account label.
 */
function mankai_portal_finance_invoice_account_short_label( $post_id, $post_type, $title ) {
	$post_id = absint( $post_id );
	$title   = (string) $title;
	if ( '' === $title ) {
		$title = '#' . $post_id;
	}
	if ( function_exists( 'mankai_portal_expense_is_overhead_account_id' ) && mankai_portal_expense_is_overhead_account_id( $post_id ) && function_exists( 'mankai_portal_expense_general_account_label' ) ) {
		return mankai_portal_expense_general_account_label();
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $post_type ) {
		return sprintf(
			/* translators: 1: invoice title, 2: post ID. */
			__( 'Invoice: %1$s (#%2$d)', 'mankai-crm' ),
			$title,
			$post_id
		);
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type ) {
		return sprintf(
			/* translators: 1: session title, 2: post ID. */
			__( 'Session: %1$s (#%2$d)', 'mankai-crm' ),
			$title,
			$post_id
		);
	}
	// Anything that is not an invoice or a session (an old client-project row
	// that still carries payments) is labelled as a plain record.
	return sprintf(
		/* translators: 1: record title, 2: post ID. */
		__( 'Record: %1$s (#%2$d)', 'mankai-crm' ),
		$title,
		$post_id
	);
}

/**
 * Build picker payload from grouped rows.
 *
 * @param array<int,array{id:int,label:string,client_user_id:int}> $rows Raw rows.
 * @return array{users:array<int,array{id:int,label:string,email:string,search:string}>,accounts:array<string,array<int,array{id:int,label:string}>>}
 */
function mankai_portal_finance_user_account_picker_finalize_rows( array $rows ) {
	$by_user = array();
	foreach ( $rows as $r ) {
		if ( empty( $r['id'] ) ) {
			continue;
		}
		$uid = isset( $r['client_user_id'] ) ? (int) $r['client_user_id'] : 0;
		$key = (string) $uid;
		if ( ! isset( $by_user[ $key ] ) ) {
			$by_user[ $key ] = array();
		}
		$by_user[ $key ][] = array(
			'id'    => (int) $r['id'],
			'label' => (string) $r['label'],
		);
	}

	foreach ( $by_user as $k => $list ) {
		usort(
			$list,
			static function ( $a, $b ) {
				return strcasecmp( (string) ( $a['label'] ?? '' ), (string) ( $b['label'] ?? '' ) );
			}
		);
		$by_user[ $k ] = $list;
	}

	$user_ids = array_keys( $by_user );
	usort(
		$user_ids,
		static function ( $a, $b ) {
			$ai = (int) $a;
			$bi = (int) $b;
			if ( 0 === $ai && 0 !== $bi ) {
				return -1;
			}
			if ( 0 === $bi && 0 !== $ai ) {
				return 1;
			}
			return $ai <=> $bi;
		}
	);

	$users = array();
	foreach ( $user_ids as $sk ) {
		$uid = (int) $sk;
		if ( 0 === $uid ) {
			$users[] = array(
				'id'     => 0,
				'label'  => __( 'Unassigned', 'mankai-crm' ),
				'email'  => '',
				'search' => 'unassigned system overhead general',
			);
		} else {
			$u = get_user_by( 'id', $uid );
			/* translators: %d: WordPress user ID. */
			$label   = $u ? (string) $u->display_name : sprintf( __( 'User #%d', 'mankai-crm' ), $uid );
			$email   = $u ? (string) $u->user_email : '';
			$login   = $u ? (string) $u->user_login : '';
			$search  = strtolower( $label . ' ' . $email . ' ' . $login );
			$users[] = array(
				'id'     => $uid,
				'label'  => $label,
				'email'  => $email,
				'search' => $search,
			);
		}
	}

	$zero  = array();
	$rest  = array();
	$users = array_values( $users );
	foreach ( $users as $urow ) {
		if ( 0 === (int) ( $urow['id'] ?? 0 ) ) {
			$zero[] = $urow;
		} else {
			$rest[] = $urow;
		}
	}
	usort(
		$rest,
		static function ( $a, $b ) {
			return strcasecmp( (string) ( $a['label'] ?? '' ), (string) ( $b['label'] ?? '' ) );
		}
	);
	$users = array_merge( $zero, $rest );

	return array(
		'users'    => $users,
		'accounts' => $by_user,
		'strings'  => array(
			'pickAccount' => __( '- Select invoice account -', 'mankai-crm' ),
			'noMatch'     => __( 'No matching clients.', 'mankai-crm' ),
		),
	);
}

/**
 * Build picker data from invoice account posts (same scope as expense queries).
 *
 * @param WP_Post[] $posts Posts.
 * @return array<string,mixed>|null
 */
function mankai_portal_finance_user_account_picker_data_from_posts( $posts ) {
	mankai_portal_finance_prime_invoice_milestone_meta_cache( $posts );
	$rows = array();
	foreach ( (array) $posts as $p ) {
		if ( ! $p instanceof WP_Post || 'publish' !== $p->post_status ) {
			continue;
		}
		$pid       = (int) $p->ID;
		$pt        = get_post_type( $pid );
		$client_id = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
		$title     = mankai_portal_finance_post_title_raw( $pid );
		if ( '' === $title ) {
			$title = (string) $pid;
		}
		$label = mankai_portal_finance_invoice_account_short_label( $pid, (string) $pt, $title );
		if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
			$label .= mankai_portal_finance_invoice_milestone_label_suffix( $pid );
		}
		$rows[] = array(
			'id'             => $pid,
			'label'          => $label,
			'client_user_id' => $client_id,
		);
	}
	if ( empty( $rows ) ) {
		return null;
	}
	return mankai_portal_finance_user_account_picker_finalize_rows( $rows );
}

/**
 * Print shared initializer once (safe for multiple roots on the same page).
 *
 * @return void
 */
function mankai_portal_finance_user_account_picker_print_bootstrap_script() {
	if ( function_exists( 'mankai_admin_portal_client_picker_enqueue' ) ) {
		mankai_admin_portal_client_picker_enqueue();
	}
	mankai_portal_print_script_file( 'mankai-finance-account-picker', 'assets/js/finance-account-picker.js', array(), array( 'mankai-client-picker' ) );
}

/**
 * The people the shared client picker lists, from the picker's payload (id, label, email per client).
 *
 * @param array<string,mixed> $payload The picker's payload.
 * @return array<int,array<string,string>> Rows for mankai_admin_portal_client_picker_html().
 */
function mankai_portal_finance_user_account_picker_people( array $payload ) {
	$rows = array();
	foreach ( (array) ( $payload['users'] ?? array() ) as $user ) {
		$rows[] = array(
			'id'         => (string) ( $user['id'] ?? '' ),
			'name'       => (string) ( $user['label'] ?? '' ),
			'email'      => (string) ( $user['email'] ?? '' ),
			'kind'       => 'client',
			'type_label' => __( 'Client', 'mankai-crm' ),
		);
	}
	return $rows;
}

/**
 * Render client search + invoice account fields.
 *
 * @param array<string,mixed> $args {
 *     Picker field arguments.
 *
 *   @type array|null $payload      From cp_portal_finance_user_account_picker_*.
 *   @type string     $name         Select name attribute for the account field.
 *   @type string     $id           Select id.
 *   @type bool       $required     Required select.
 *   @type int        $prefill      Pre-selected account post ID.
 *   @type string     $class        Extra class on wrapper.
 *   @type string     $select_class    Class on select (e.g. cp-expense-input).
 *   @type bool       $client_optional Show "(optional)" on the client label.
 *   @type string     $client_hint     Hint below the client search (expense forms).
 * }
 * @return string HTML or empty if no payload.
 */
function mankai_portal_finance_render_user_account_picker( $args ) {
	$args    = wp_parse_args(
		$args,
		array(
			'payload'         => null,
			'name'            => 'project_id',
			'id'              => 'cp-finance-uap-account',
			'required'        => true,
			'prefill'         => 0,
			'class'           => '',
			'select_class'    => '',
			'client_optional' => false,
			'client_hint'     => '',
		)
	);
	$payload = $args['payload'];
	if ( empty( $payload['users'] ) || empty( $payload['accounts'] ) ) {
		return '';
	}

	$prefill = absint( $args['prefill'] );
	$req     = ! empty( $args['required'] ) ? ' required' : '';
	$cls     = trim( 'cp-finance-uap ' . (string) $args['class'] );
	$scls    = trim( 'cp-finance-uap__account ' . (string) $args['select_class'] );

	ob_start();
	mankai_portal_finance_user_account_picker_print_bootstrap_script();
	?>
	<div class="<?php echo esc_attr( $cls ); ?>" data-cp-finance-uap data-prefill-account="<?php echo esc_attr( (string) $prefill ); ?>">
		<script type="application/json" class="cp-finance-uap__payload"><?php echo wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
		<div class="crm-field cp-finance-uap__field cp-finance-uap__field--client">
			<label class="crm-field__label" for="<?php echo esc_attr( $args['id'] . '-search' ); ?>"><?php echo esc_html__( 'Client', 'mankai-crm' ); ?><?php echo ! empty( $args['client_optional'] ) ? ' <span class="crm-field__hint-inline">' . esc_html__( '(optional)', 'mankai-crm' ) . '</span>' : ''; ?></label>
			<?php if ( ! empty( $args['client_hint'] ) ) : ?>
			<p class="crm-field__hint cp-finance-uap__client-hint"><?php echo esc_html( (string) $args['client_hint'] ); ?></p>
			<?php endif; ?>
			<?php
			if ( function_exists( 'mankai_admin_portal_client_picker_html' ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_client_picker_html() returns escaped markup.
				echo mankai_admin_portal_client_picker_html(
					array(
						'id'          => $args['id'] . '-search',
						'mode'        => 'choose',
						'people'      => mankai_portal_finance_user_account_picker_people( (array) $payload ),
						'placeholder' => __( 'Search clients by name or email…', 'mankai-crm' ),
						'label'       => __( 'Search clients', 'mankai-crm' ),
						'list_label'  => __( 'Clients', 'mankai-crm' ),
						'class'       => 'cp-finance-uap__picker cp-client-picker--inline',
					)
				);
			}
			?>
		</div>
		<div class="crm-field cp-finance-uap__field cp-finance-uap__field--account">
			<label class="crm-field__label" for="<?php echo esc_attr( $args['id'] ); ?>"><?php echo esc_html__( 'Invoice account', 'mankai-crm' ); ?><?php echo ! empty( $args['required'] ) ? ' <span class="cp-finance-uap__req" aria-hidden="true">*</span>' : ''; ?></label>
			<select name="<?php echo esc_attr( $args['name'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>" class="<?php echo esc_attr( $scls ); ?>"<?php echo $req; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<option value=""><?php echo esc_html( isset( $payload['strings']['pickAccount'] ) ? $payload['strings']['pickAccount'] : __( '- Select invoice account -', 'mankai-crm' ) ); ?></option>
			</select>
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}
