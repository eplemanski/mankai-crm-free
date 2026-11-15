<?php
/**
 * Route registration for the conversation REST routes under `mankai-crm/v1`.
 *
 * `mankai_conv_rest_register()` (rest.php) calls these in a fixed order, so the
 * routes register in the same sequence they always have. Every route names its
 * own permission callback: `mankai_conv_rest_permission` (a participant, a valid
 * conversation cookie session, or staff) or the staff-only callbacks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the conversation list, unread summary and single conversation routes.
 *
 * @return void
 */
function mankai_conv_rest_register_list_routes() {
	register_rest_route(
		'mankai-crm/v1',
		'/conversations',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_rest_list',
			'permission_callback' => 'mankai_conv_rest_permission',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/conversations/unread-summary',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_rest_unread_summary',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
			'args'                => array(
				'visible' => array(
					'type'              => 'integer',
					'required'          => false,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_rest_one',
			'permission_callback' => 'mankai_conv_rest_permission',
			'args'                => array(
				'id' => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);
}

/**
 * Registers the conversation message routes (read and send).
 *
 * @return void
 */
function mankai_conv_rest_register_message_routes() {
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/messages',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'mankai_conv_rest_get_messages',
				'permission_callback' => 'mankai_conv_rest_permission',
				'args'                => array(
					'id'        => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'since_seq' => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
					'limit'     => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
					'touch'     => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
					'presence'  => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
					'surface'   => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'mankai_conv_rest_post_message',
				'permission_callback' => 'mankai_conv_rest_permission',
				'args'                => array(
					'id'              => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'body_text'       => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'client_msg_uuid' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'kind'            => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
					'csrf'            => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'attachments'     => array(
						'required' => false,
					),
					'ctx'             => array(
						'required' => false,
					),
					'surface'         => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			),
		)
	);
}

/**
 * Registers the action card route.
 *
 * @return void
 */
function mankai_conv_rest_register_card_route() {
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/cards/(?P<card_id>\d+)/act',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_rest_card_act',
			'permission_callback' => 'mankai_conv_rest_permission',
			'args'                => array(
				'id'      => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'card_id' => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'csrf'    => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}

/**
 * Registers the attachment upload and staff delete routes.
 *
 * @return void
 */
function mankai_conv_rest_register_attachment_routes() {
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/attachments',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_rest_upload_attachment',
			'permission_callback' => 'mankai_conv_rest_permission',
			'args'                => array(
				'id'   => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'csrf' => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/attachments/(?P<att_id>\d+)',
		array(
			'methods'             => 'DELETE',
			'callback'            => 'mankai_conv_rest_delete_attachment',
			'permission_callback' => function ( $request ) {
				$staff = function_exists( 'mankai_conv_rest_staff_permission' )
					? mankai_conv_rest_staff_permission()
					: new WP_Error( 'cp_conv_rest_forbidden', __( 'You are not allowed to view conversations.', 'mankai-crm' ), array( 'status' => 403 ) );
				if ( is_wp_error( $staff ) ) {
					return $staff;
				}
				return mankai_conv_rest_permission( $request );
			},
			'args'                => array(
				'id'     => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'att_id' => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'csrf'   => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}

/**
 * Registers the read cursor and email claim routes.
 *
 * @return void
 */
function mankai_conv_rest_register_read_claim_routes() {
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/read',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_rest_mark_read',
			'permission_callback' => 'mankai_conv_rest_permission',
			'args'                => array(
				'id'   => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'seq'  => array(
					'type'              => 'integer',
					'required'          => false,
					'sanitize_callback' => 'absint',
				),
				'csrf' => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/claim',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_rest_submit_claim',
			'permission_callback' => 'mankai_conv_rest_permission',
			'args'                => array(
				'id'    => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'email' => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_email',
				),
				'csrf'  => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}

/**
 * Registers the typing and presence route.
 *
 * @return void
 */
function mankai_conv_rest_register_typing_route() {
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/(?P<id>\d+)/typing',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_rest_typing',
			'permission_callback' => 'mankai_conv_rest_permission',
			'args'                => array(
				'id'       => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'csrf'     => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				),
				'leave'    => array(
					'type'              => 'integer',
					'required'          => false,
					'sanitize_callback' => 'absint',
				),
				'presence' => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_key',
				),
			),
		)
	);
}
