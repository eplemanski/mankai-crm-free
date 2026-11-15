<?php
/**
 * Undo for records that are WordPress posts moved to the trash (src/shared/undo-delete.php).
 *
 * A feature that deletes by trashing (or, for a hard delete, trashes first and lets the finalise step do the
 * permanent delete) describes its kind once with mankai_undo_post_kind() and registers a delete with
 * mankai_undo_register_trashed_posts(). Restoring is WordPress's own untrash with one correction: since
 * WordPress 5.6 an untrashed post comes back as a draft unless told otherwise, so the status each post had
 * before the trash is kept in the snapshot and put back, and so is the time the post was last modified (the trash and
 * the untrash both touch it, and a lead's idle days and "Contacted" date read it).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_trash_post', 'mankai_undo_note_modified_before_trash', 5 );

/**
 * The modified time a post had before it went to the trash (what WordPress is about to overwrite), as noted by the last
 * trash this request and not yet registered.
 *
 * @param int                                                     $post_id Post ID.
 * @param array{at:string,gmt:string,date:string,date_gmt:string} $set     When given, what to remember: the modified time and the post date (a draft's "0000-00-00 00:00:00" GMT date means "not scheduled yet" and must come back as it was).
 * @return array{at:string,gmt:string,date:string,date_gmt:string}|null
 */
function mankai_undo_modified_noted( $post_id, ?array $set = null ) {
	static $noted = array();
	if ( null !== $set ) {
		$noted[ (int) $post_id ] = $set;
	}
	return $noted[ (int) $post_id ] ?? null;
}

/**
 * Hooked just ahead of wp_trash_post(): remember when the post was last modified, so Undo can put it back.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function mankai_undo_note_modified_before_trash( $post_id ) {
	$post = get_post( (int) $post_id );
	if ( $post && 'trash' !== $post->post_status ) {
		mankai_undo_modified_noted(
			(int) $post_id,
			array(
				'at'       => (string) $post->post_modified,
				'gmt'      => (string) $post->post_modified_gmt,
				'date'     => (string) $post->post_date,
				'date_gmt' => (string) $post->post_date_gmt,
			)
		);
	}
}

/**
 * Register a delete of posts that now sit in the trash.
 *
 * @param string $kind  Registered kind (mankai_undo_post_kind()).
 * @param int[]  $ids   Posts just trashed; one that is not in the trash is left out.
 * @param string $label The toast's words ("Session deleted").
 * @param array  $extra Anything else the kind's restore needs, kept in the snapshot beside the statuses.
 * @return array{token:string,label:string,seconds:int}|null Null when nothing can be undone.
 */
function mankai_undo_register_trashed_posts( $kind, array $ids, $label, array $extra = array() ) {
	$snapshot = array(
		'status'   => array(),
		'slug'     => array(),
		'bare'     => array(),
		'modified' => array(),
	);
	foreach ( array_map( 'absint', $ids ) as $id ) {
		if ( $id < 1 || 'trash' !== get_post_status( $id ) ) {
			continue;
		}
		$before = (string) get_post_meta( $id, '_wp_trash_meta_status', true );
		// Without a recorded status the post was live: the trash's own record is missing, not the status.
		$snapshot['status'][ $id ] = '' !== $before ? $before : 'publish';
		// The name the post had before the trash gave it its suffix: a draft that never had one (a "New post") has none.
		$snapshot['slug'][ $id ] = (string) preg_replace( '/__trashed(-[0-9]+)?$/', '', (string) get_post_field( 'post_name', $id, 'raw' ) );
		// The flags WordPress adds when it saves a post again on the way back (enclosures, pingbacks): a post that had none gets none.
		$snapshot['bare'][ $id ] = array_values( array_filter( array( '_encloseme', '_pingme' ), static fn( $key ) => ! metadata_exists( 'post', $id, $key ) ) );
		// When it was last modified before the trash touched it (none when it was trashed before the hook saw it).
		$noted = mankai_undo_modified_noted( $id );
		if ( null !== $noted ) {
			$snapshot['modified'][ $id ] = $noted;
		}
	}
	return mankai_undo_register( $kind, array_keys( $snapshot['status'] ), array_merge( $extra, $snapshot ), $label );
}

/**
 * Describe a kind of record that lives in the trash while its delete can be undone.
 *
 * @param array<string,mixed> $args {
 *     What the kind covers and how it behaves.
 *
 *     @type string[]      $post_types   Post types the kind covers; a post of any other type is never touched.
 *     @type callable|null $can          fn( int $post_id ): bool, what the delete itself required of the user per post.
 *                                       Default: manage_options.
 *     @type callable|null $guard        fn( int[] $ids, callable $write, array $record ): mixed|WP_Error, runs the restore: it may refuse
 *                                       (WP_Error, nothing restored) or call $write under its own locks (a session whose
 *                                       time was taken meanwhile is refused here). Default: just restore.
 *     @type callable|null $after        fn( int $post_id ): void, run after a post is back (caches, counts, rollups).
 *     @type callable|null $keep_if      fn( int $post_id ): bool, asked when the window closes for a hard delete: true brings the
 *                                       post back (untrash, with its status) instead of deleting it, because something
 *                                       happened to it meanwhile that must not be lost (a payment came in).
 *     @type callable|null $before_purge fn( int $post_id ): void, run just before a post still in the trash is deleted
 *                                       for good when the window closes (a stored file goes with it).
 *     @type bool          $purge        True for a hard delete: when the window closes, posts still in the trash are
 *                                       deleted for good. False: they stay in the trash, as the delete always left them.
 *     @type callable|null $url          fn( int[] $ids ): string, where the user lands after Undo ('' to reload the page).
 *     @type string        $message      What staff read after Undo ("Session restored.").
 * }
 * @return array<string,callable> restore, can and finalize, as src/shared/undo-delete.php wants them.
 */
function mankai_undo_post_kind( array $args ) {
	$args = array_merge(
		array(
			'post_types'   => array(),
			'can'          => null,
			'guard'        => null,
			'after'        => null,
			'before_purge' => null,
			'keep_if'      => null,
			'purge'        => false,
			'url'          => null,
			'message'      => '',
		),
		$args
	);
	return array(
		'can'      => static function ( array $record ) use ( $args ) {
			if ( ! is_callable( $args['can'] ) ) {
				return current_user_can( 'manage_options' );
			}
			foreach ( (array) $record['ids'] as $id ) {
				if ( ! call_user_func( $args['can'], (int) $id ) ) {
					return false;
				}
			}
			return true;
		},
		'restore'  => static function ( array $record ) use ( $args ) {
			return mankai_undo_restore_posts( $record, $args );
		},
		'finalize' => static function ( array $record ) use ( $args ) {
			if ( empty( $args['purge'] ) ) {
				return;
			}
			foreach ( (array) $record['ids'] as $id ) {
				$id = (int) $id;
				if ( 'trash' !== get_post_status( $id ) || ! in_array( get_post_type( $id ), $args['post_types'], true ) ) {
					continue;
				}
				if ( is_callable( $args['keep_if'] ) && call_user_func( $args['keep_if'], $id ) ) {
					mankai_undo_untrash_posts( array( $id ), (array) $record['snapshot'], $args );
					continue;
				}
				if ( is_callable( $args['before_purge'] ) ) {
					call_user_func( $args['before_purge'], $id );
				}
				wp_delete_post( $id, true );
			}
		},
	);
}

/**
 * Bring the trashed posts of an undo record back, each with the status it had.
 *
 * A post already out of the trash (restored by hand meanwhile) counts as done. If WordPress fails midway, the
 * posts already restored go back to the trash and the whole undo is refused. A kind's guard can refuse
 * before anything is touched, and runs the restore under whatever lock it needs.
 *
 * @param array<string,mixed> $record The undo record.
 * @param array<string,mixed> $args   mankai_undo_post_kind() arguments.
 * @return array<string,mixed>|WP_Error The page's data (url, message) or the refusal.
 */
function mankai_undo_restore_posts( array $record, array $args ) {
	$ids = array_map( 'intval', (array) $record['ids'] );
	foreach ( $ids as $id ) {
		if ( ! in_array( get_post_type( $id ), $args['post_types'], true ) ) {
			return new WP_Error( 'undo_missing', __( 'This can’t be undone anymore.', 'mankai-crm' ) );
		}
	}
	$snapshot = (array) $record['snapshot'];
	$write    = static function () use ( $ids, $snapshot, $args ) {
		return mankai_undo_untrash_posts( $ids, $snapshot, $args );
	};
	return is_callable( $args['guard'] ) ? call_user_func( $args['guard'], $ids, $write, $record ) : $write();
}

/**
 * Untrash posts with the status each had, then let the kind tidy up.
 *
 * @param int[]               $ids      Posts.
 * @param array<string,mixed> $snapshot status, slug and bare (mankai_undo_register_trashed_posts()), each keyed by post ID.
 * @param array<string,mixed> $args     mankai_undo_post_kind() arguments.
 * @return array<string,mixed>|WP_Error
 */
function mankai_undo_untrash_posts( array $ids, array $snapshot, array $args ) {
	$statuses = (array) ( $snapshot['status'] ?? array() );
	$put_back = static function ( $new_status, $post_id ) use ( $statuses ) {
		return isset( $statuses[ $post_id ] ) ? (string) $statuses[ $post_id ] : $new_status;
	};
	add_filter( 'wp_untrash_post_status', $put_back, 10, 2 );
	$restored = array();
	$failed   = false;
	foreach ( $ids as $id ) {
		if ( 'trash' !== get_post_status( $id ) ) {
			continue;
		}
		$trashed_slug = (string) get_post_field( 'post_name', $id, 'raw' );
		if ( ! wp_untrash_post( $id ) || 'trash' === get_post_status( $id ) ) {
			$failed = true;
			break;
		}
		mankai_undo_put_post_back( $id, $trashed_slug, $snapshot );
		$restored[] = $id;
	}
	remove_filter( 'wp_untrash_post_status', $put_back, 10 );
	if ( $failed ) {
		foreach ( $restored as $id ) {
			wp_trash_post( $id );
		}
		return new WP_Error( 'undo_failed', __( 'Couldn’t restore it. Nothing was changed.', 'mankai-crm' ) );
	}
	foreach ( $ids as $id ) {
		if ( is_callable( $args['after'] ) ) {
			call_user_func( $args['after'], $id );
		}
	}
	$out = array();
	if ( is_callable( $args['url'] ) ) {
		$out['url'] = (string) call_user_func( $args['url'], $ids );
	}
	if ( '' !== (string) $args['message'] ) {
		$out['message'] = (string) $args['message'];
	}
	return $out;
}

/**
 * Make an untrashed post what it was before it was trashed: its own name (a draft with none gets none, a real
 * name comes back unless another post took it meanwhile, then WordPress's unique-name rule decides) and none of
 * the redirects and flags WordPress adds on the way (the old name the trash gave it, enclosure and pingback
 * flags a post did not carry, so Undo queues no pingbacks).
 *
 * @param int                 $post_id      Post ID.
 * @param string              $trashed_slug The name the trash gave it.
 * @param array<string,mixed> $snapshot     mankai_undo_register_trashed_posts() snapshot.
 * @return void
 */
function mankai_undo_put_post_back( $post_id, $trashed_slug, array $snapshot ) {
	$after_untrash = (string) get_post_field( 'post_name', $post_id, 'raw' );
	if ( isset( $snapshot['slug'][ $post_id ] ) && (string) $snapshot['slug'][ $post_id ] !== $after_untrash ) {
		wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => (string) $snapshot['slug'][ $post_id ],
			)
		);
	}
	// WordPress keeps the name a post wanted while trashed; for a post that had none it stays behind with nothing in it.
	delete_post_meta( $post_id, '_wp_desired_post_slug', '' );
	foreach ( array_unique( array( $trashed_slug, $after_untrash ) ) as $old ) {
		if ( false !== strpos( $old, '__trashed' ) ) {
			delete_post_meta( $post_id, '_wp_old_slug', $old );
		}
	}
	foreach ( (array) ( $snapshot['bare'][ $post_id ] ?? array() ) as $flag ) {
		delete_post_meta( $post_id, $flag );
	}
	mankai_undo_put_modified_back( $post_id, $snapshot );
}

/**
 * Give an untrashed post the modified time and the post date it had before it was trashed (WordPress stamps "now" on
 * the way out and on the way back, and a record that was never edited must not look edited; a draft comes back with
 * its own date, the zero GMT date included, so it does not publish later with the Undo moment as its date).
 *
 * @param int                 $post_id  Post ID.
 * @param array<string,mixed> $snapshot mankai_undo_register_trashed_posts() snapshot.
 * @return void
 */
function mankai_undo_put_modified_back( $post_id, array $snapshot ) {
	global $wpdb;
	$was = $snapshot['modified'][ $post_id ] ?? null;
	if ( ! is_array( $was ) || '' === (string) ( $was['at'] ?? '' ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'update' ) ) {
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- wp_update_post() always stamps "now"; the cache is cleared right after.
	$put = array(
		'post_modified'     => (string) $was['at'],
		'post_modified_gmt' => (string) ( $was['gmt'] ?? $was['at'] ),
	);
	if ( isset( $was['date'], $was['date_gmt'] ) ) {
		$put['post_date']     = (string) $was['date'];
		$put['post_date_gmt'] = (string) $was['date_gmt'];
	}
	$wpdb->update( $wpdb->posts, $put, array( 'ID' => (int) $post_id ) );
	clean_post_cache( (int) $post_id );
}
