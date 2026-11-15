<?php
/**
 * The exporters and erasers for the units made of posts: inquiries, sessions, invoices, quotes,
 * payments and testimonials. One export routine and one erase routine serve all six; what differs
 * is in post-specs.php.
 *
 * Export pages through the person's records (mankai_privacy_page_size() at a time). Erase takes the
 * first batch of records that are not yet made anonymous, so it never skips one when a record
 * stops matching, and a second run finds nothing left to do.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'post-query.php' );
mankai_privacy_load( 'post-specs.php' );
mankai_privacy_load( 'export-format.php' );

/**
 * Records handled per request.
 *
 * @return int
 */
function mankai_privacy_page_size() {
	return 25;
}

/**
 * The meta keys that tie a unit's records to the person.
 *
 * Testimonials are also tied to the person through the sessions they belong to.
 *
 * @param string              $unit_id Unit id.
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return array<string,mixed>
 */
function mankai_privacy_post_unit_keys( $unit_id, array $subject ) {
	$spec = mankai_privacy_post_unit_specs()[ $unit_id ];
	$keys = $spec['keys'];
	if ( 'testimonials' === $unit_id ) {
		$sessions                        = mankai_privacy_post_unit_specs()['sessions'];
		$keys['extra']['_mankai_session_id'] = mankai_privacy_post_ids( $sessions['types'], $subject, $sessions['keys'] );
	}
	return $keys;
}

/**
 * One page of a unit's export.
 *
 * @param string $unit_id Unit id.
 * @param string $email   Address on the request.
 * @param int    $page    Page, from 1.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_post_unit_export( $unit_id, $email, $page ) {
	$spec    = mankai_privacy_post_unit_specs()[ $unit_id ];
	$subject = mankai_privacy_subject( $email );
	$size    = mankai_privacy_page_size();
	$ids     = mankai_privacy_post_ids(
		$spec['types'],
		$subject,
		mankai_privacy_post_unit_keys( $unit_id, $subject ),
		array(
			'limit'  => $size,
			'offset' => ( $page - 1 ) * $size,
		)
	);
	$items   = array();
	foreach ( $ids as $id ) {
		$item = mankai_privacy_post_export_item( $id, 'mankai-' . $unit_id, $spec['group_label'] );
		if ( $item ) {
			$items[] = $item;
		}
	}
	return array(
		'data' => $items,
		'done' => count( $ids ) < $size,
	);
}

/**
 * Empties a value but keeps its shape, so an address stays an address with blank lines.
 *
 * @param mixed $value Stored value.
 * @return mixed
 */
function mankai_privacy_blank_like( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'mankai_privacy_blank_like', $value );
	}
	return is_string( $value ) ? '' : $value;
}

/**
 * The meta keys a field of one of the plugin's records is stored under: its current key and, for a key that was
 * renamed, its old generic one, which a site that is still moving its data can hold (core/stored-names.php).
 *
 * @param string $field Field name or meta key.
 * @return string[]
 */
function mankai_privacy_meta_names( $field ) {
	return array_values( array_unique( array( mankai_portal_meta_key( $field ), mankai_portal_meta_field( $field ) ) ) );
}

/**
 * Makes one meta value empty, when there is one.
 *
 * @param int    $post_id Post id.
 * @param string $field   Field name or meta key.
 * @return void
 */
function mankai_privacy_blank_meta( $post_id, $field ) {
	foreach ( mankai_privacy_meta_names( $field ) as $key ) {
		$value = get_post_meta( $post_id, $key, true );
		if ( '' !== $value && array() !== $value && null !== $value ) {
			update_post_meta( $post_id, $key, mankai_privacy_blank_like( $value ) );
		}
	}
}

/**
 * Writes a post's own columns without running save_post, so erasing a title does not trigger
 * the invoice, session or payment code that listens for a save.
 *
 * @param int                 $post_id Post id.
 * @param array<string,mixed> $fields  Column => value.
 * @return void
 */
function mankai_privacy_set_post_fields( $post_id, array $fields ) {
	global $wpdb;
	if ( ! $fields ) {
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a core table, written column by column on purpose (see above).
	$wpdb->update( $wpdb->posts, $fields, array( 'ID' => (int) $post_id ) );
	clean_post_cache( (int) $post_id );
}

/**
 * Takes the person's name out of a record's title and slug.
 *
 * @param int      $post_id Post id.
 * @param string[] $names   The person's names.
 * @return void
 */
function mankai_privacy_scrub_post_title( $post_id, array $names ) {
	$post = get_post( $post_id );
	if ( ! $post || ! $names ) {
		return;
	}
	$title = mankai_privacy_scrub_names( $post->post_title, $names );
	if ( $title === $post->post_title ) {
		return;
	}
	mankai_privacy_set_post_fields(
		$post_id,
		array(
			'post_title' => $title,
			'post_name'  => sanitize_title( $title ) . '-' . (int) $post_id,
		)
	);
}

/**
 * Erases one record: deletes it, or keeps it with the person taken out.
 *
 * A record in a delete unit is kept, made anonymous by the unit's when_kept rules, when its keep_if
 * meta is set: an inquiry that carries a signed agreement, say.
 *
 * @param int                 $post_id Post id.
 * @param array<string,mixed> $spec    From mankai_privacy_post_unit_specs().
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return string deleted or kept.
 */
function mankai_privacy_erase_post( $post_id, array $spec, array $subject ) {
	if ( 'delete' === $spec['mode'] ) {
		if ( empty( $spec['keep_if'] ) || ! get_post_meta( $post_id, mankai_portal_meta_key( $spec['keep_if'] ), true ) ) {
			wp_delete_post( $post_id, true );
			return 'deleted';
		}
		$spec = $spec['when_kept'];
	}
	foreach ( (array) ( $spec['blank'] ?? array() ) as $key ) {
		mankai_privacy_blank_meta( $post_id, $key );
	}
	foreach ( (array) ( $spec['drop'] ?? array() ) as $field ) {
		foreach ( mankai_privacy_meta_names( $field ) as $key ) {
			delete_post_meta( $post_id, $key );
		}
	}
	$replace = array(
		'name_keys'  => mankai_privacy_placeholder_name(),
		'email_keys' => '',
	);
	foreach ( $replace as $list => $with ) {
		foreach ( (array) ( $spec[ $list ] ?? array() ) as $field ) {
			foreach ( mankai_privacy_meta_names( $field ) as $key ) {
				if ( '' !== (string) get_post_meta( $post_id, $key, true ) ) {
					update_post_meta( $post_id, $key, $with );
				}
			}
		}
	}
	if ( ! empty( $spec['title'] ) ) {
		mankai_privacy_scrub_post_title( $post_id, $subject['names'] );
	}
	update_post_meta( $post_id, mankai_privacy_erased_key(), gmdate( 'Y-m-d H:i:s' ) );
	return 'kept';
}

/**
 * One batch of a unit's erase.
 *
 * @param string $unit_id Unit id.
 * @param string $email   Address on the request.
 * @param int    $page    Page, from 1 (only the first page carries the message).
 * @return array<string,mixed>
 */
function mankai_privacy_post_unit_erase( $unit_id, $email, $page ) {
	$spec    = mankai_privacy_post_unit_specs()[ $unit_id ];
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$size = mankai_privacy_page_size();
	// A unit that deletes still skips records it has already made anonymous (the signed-agreement exception).
	$ids  = mankai_privacy_post_ids(
		$spec['types'],
		$subject,
		mankai_privacy_post_unit_keys( $unit_id, $subject ),
		array(
			'limit'    => $size,
			'unerased' => true,
		)
	);
	$done = array(
		'deleted' => 0,
		'kept'    => 0,
	);
	foreach ( $ids as $id ) {
		++$done[ mankai_privacy_erase_post( $id, $spec, $subject ) ];
	}
	$messages = array();
	if ( 1 === $page ) {
		$messages[] = $done['deleted'] ? (string) ( $spec['removed'] ?? '' ) : '';
		$messages[] = $done['kept'] ? (string) ( $spec['kept'] ?? '' ) : '';
	}
	return mankai_privacy_erase_result( (bool) $ids, (bool) $done['kept'], $messages, count( $ids ) < $size || $page > 400 );
}

/**
 * Inquiries export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_export_leads( $email, $page ) {
	return mankai_privacy_post_unit_export( 'leads', $email, $page );
}

/**
 * Inquiries erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_leads( $email, $page ) {
	return mankai_privacy_post_unit_erase( 'leads', $email, $page );
}

/**
 * Sessions export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_export_sessions( $email, $page ) {
	return mankai_privacy_post_unit_export( 'sessions', $email, $page );
}

/**
 * Sessions erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_sessions( $email, $page ) {
	return mankai_privacy_post_unit_erase( 'sessions', $email, $page );
}

/**
 * Invoices export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_export_invoices( $email, $page ) {
	return mankai_privacy_post_unit_export( 'invoices', $email, $page );
}

/**
 * Invoices erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_invoices( $email, $page ) {
	return mankai_privacy_post_unit_erase( 'invoices', $email, $page );
}

/**
 * Quotes export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_export_quotes( $email, $page ) {
	return mankai_privacy_post_unit_export( 'quotes', $email, $page );
}

/**
 * Quotes erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_quotes( $email, $page ) {
	return mankai_privacy_post_unit_erase( 'quotes', $email, $page );
}

/**
 * Payments export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_export_payments( $email, $page ) {
	return mankai_privacy_post_unit_export( 'payments', $email, $page );
}

/**
 * Payments erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_payments( $email, $page ) {
	return mankai_privacy_post_unit_erase( 'payments', $email, $page );
}

/**
 * Testimonials export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_export_testimonials( $email, $page ) {
	return mankai_privacy_post_unit_export( 'testimonials', $email, $page );
}

/**
 * Testimonials erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_testimonials( $email, $page ) {
	return mankai_privacy_post_unit_erase( 'testimonials', $email, $page );
}
