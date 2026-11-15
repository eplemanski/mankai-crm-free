<?php
/**
 * The one dispatcher: a request holds 1 to 20 operations, each `{ id, resource, op, args }`, and the answer holds a
 * result for each, by id. Both doors (doors.php) and the page's first results (page.php) go through it.
 *
 * The rules, each with a test (tests/AppDispatchTest.php):
 *  - An operation names a permission callback; one without is refused (fail closed). The callback gets the
 *    operation's arguments, so a per-record check lives there. Licensing is never the permission.
 *  - Arguments are read against the operation's declared list (args.php): one it does not declare is dropped; one
 *    of the wrong shape, too long, or required and missing makes the operation answer `invalid`. A resource that
 *    declares an unknown type is not offered at all.
 *  - Operations run in order; after a write fails, the ones after it answer `skipped`.
 *  - Every success carries `meta.version`, an opaque string that changes when the collection does; a read sent with
 *    `if_version` equal to it answers `{ ok: true, data: null, meta: { unchanged: true } }`, a write sent with an
 *    older one answers `conflict`.
 *  - A resource is one entry in a map (name => file, operations); its file is read only when one of its operations
 *    is asked for.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/memo.php';

require_once __DIR__ . '/args.php';

/**
 * Most operations one request may hold.
 *
 * @return int
 */
function mankai_app_max_ops() {
	return 20;
}

/**
 * The resource map, after the `mankai_app_resources` filter.
 *
 * Each entry, resource name => array:
 *  - `file`     the PHP file that defines its callbacks, read only when one of its operations is asked for.
 *  - `version`  optional callback( array $args ): string, the collection's version without building the answer.
 *  - `ops`      op name => array of `callback` (callback( array $args ): array, mankai_app_ok() or mankai_app_fail()),
 *               `permission` (callback( array $args ): bool), `args` (name => declaration, see args.php)
 *               and `write` (true for an operation that changes something).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resources() {
	return mankai_app_memo( 'resources', 'mankai_app_resources_read' );
}

/**
 * The resource map, worked out from the filter (mankai_app_resources() keeps the answer for a page build).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resources_read() {
	/**
	 * The resources the dispatcher answers for (see mankai_app_resources()). Each screen's file (screens/) adds its
	 * own; a paid module adds its own the same way.
	 *
	 * @param array<string,array<string,mixed>> $resources Resource name => entry.
	 */
	if ( function_exists( 'mankai_app_load_screen_files' ) ) {
		mankai_app_load_screen_files();
	}
	$resources = apply_filters( 'mankai_app_resources', array() );
	return mankai_app_drop_broken_resources( is_array( $resources ) ? $resources : array() );
}

/**
 * Run a request's operations and build the answer.
 *
 * At most one write, and only first: the reads after it then see what it did. After a failed write they answer
 * `skipped`.
 *
 * @param mixed               $ops     The decoded `ops` list.
 * @param array<string,mixed> $context `reads_only`: refuse every write (`forbidden`), for the page's first results,
 *                                     which run on a GET with no nonce.
 * @return array<string,mixed> `{ ok: true, results }`, or a refusal of the whole request (`invalid`, `too_many`).
 */
function mankai_app_dispatch( $ops, array $context = array() ) {
	$check = mankai_app_check_ops( $ops );
	if ( mankai_app_is_fail( $check ) ) {
		return $check;
	}
	$resources = mankai_app_resources();
	$results   = array();
	$stopped   = false;
	foreach ( $ops as $index => $op ) {
		$id = (string) $op['id'];
		if ( $stopped ) {
			$results[ $id ] = mankai_app_fail( 'skipped' );
			continue;
		}
		$entry = mankai_app_op_entry( $op, $resources );
		$write = is_array( $entry ) && ! empty( $entry['write'] );
		if ( $write && ! empty( $context['reads_only'] ) ) {
			$results[ $id ] = mankai_app_fail( 'forbidden' );
		} elseif ( $write && 0 !== $index ) {
			$results[ $id ] = mankai_app_fail( 'invalid', __( 'A request holds one change, before anything it reads.', 'mankai-crm' ) );
		} else {
			$results[ $id ] = $write ? mankai_app_run_write( $op, $resources ) : mankai_app_run_op( $op, $resources );
		}
		$stopped = $write && mankai_app_is_fail( $results[ $id ] );
	}
	return array(
		'ok'      => true,
		'results' => $results,
	);
}

/**
 * Whether a request's list of operations can be run: 1 to 20, each an object with its own id (a letter, then
 * letters, digits, `.`, `-` or `_`, 64 at most, so the answer's `results` is always an object).
 *
 * @param mixed $ops The decoded `ops` list.
 * @return array<string,mixed> mankai_app_ok() or the refusal.
 */
function mankai_app_check_ops( $ops ) {
	if ( ! is_array( $ops ) || array() === $ops || array_values( $ops ) !== $ops ) {
		return mankai_app_fail( 'invalid', __( 'The request holds no operations.', 'mankai-crm' ) );
	}
	if ( count( $ops ) > mankai_app_max_ops() ) {
		return mankai_app_fail( 'too_many' );
	}
	$seen = array();
	foreach ( $ops as $op ) {
		$id = is_array( $op ) && isset( $op['id'] ) && is_string( $op['id'] ) ? $op['id'] : '';
		if ( 1 !== preg_match( '/^[A-Za-z][A-Za-z0-9_.-]{0,63}$/', $id ) || isset( $seen[ $id ] ) ) {
			return mankai_app_fail( 'invalid', __( 'Each operation needs an id of its own.', 'mankai-crm' ) );
		}
		$seen[ $id ] = true;
	}
	return mankai_app_ok( null );
}

/**
 * A resource's write operations, by name (PHP is the one source; the browser reads them from `mankaiApp.writes` and
 * from the `strings` answer's `meta.writes`).
 *
 * @param string $name Resource name.
 * @return string[]
 */
function mankai_app_resource_writes( $name ) {
	$map = mankai_app_resources();
	$out = array();
	foreach ( (array) ( $map[ (string) $name ]['ops'] ?? array() ) as $verb => $entry ) {
		if ( ! empty( $entry['write'] ) ) {
			$out[] = (string) $verb;
		}
	}
	return $out;
}

/**
 * The map's entry for an operation.
 *
 * @param array<string,mixed>               $op        The operation.
 * @param array<string,array<string,mixed>> $resources The resource map.
 * @return array<string,mixed>|null
 */
function mankai_app_op_entry( array $op, array $resources ) {
	$name  = is_string( $op['resource'] ?? null ) ? $op['resource'] : '';
	$verb  = is_string( $op['op'] ?? null ) ? $op['op'] : '';
	$entry = $resources[ $name ]['ops'][ $verb ] ?? null;
	return is_array( $entry ) ? $entry : null;
}

/**
 * Read a resource's file, once, when one of its operations is asked for.
 *
 * @param array<string,mixed> $entry The resource's entry.
 * @return void
 */
function mankai_app_load_resource( array $entry ) {
	// The resource's own file, then the files a paid module adds to it (`also`, through mankai_app_resources): a module's
	// answers to the resource's filters load only when the door is asked for that resource (CONTRACT 5f).
	$files = array_merge( array( (string) ( $entry['file'] ?? '' ) ), array_map( 'strval', (array) ( $entry['also'] ?? array() ) ) );
	foreach ( $files as $file ) {
		if ( '' !== $file && is_readable( $file ) ) {
			require_once $file;
		}
	}
}

/**
 * Run one operation through every rule.
 *
 * @param array<string,mixed>               $op        The operation.
 * @param array<string,array<string,mixed>> $resources The resource map.
 * @return array<string,mixed> Its result.
 */
function mankai_app_run_op( array $op, array $resources ) {
	$entry = mankai_app_op_entry( $op, $resources );
	if ( null === $entry ) {
		return mankai_app_fail( 'unknown_op' );
	}
	$resource = $resources[ (string) $op['resource'] ];
	mankai_app_load_resource( $resource );
	$permission = $entry['permission'] ?? '';
	if ( ! is_string( $permission ) || '' === $permission || ! is_callable( $permission ) ) {
		return mankai_app_fail( 'forbidden' ); // Fail closed: no permission callback, no operation.
	}
	$callback = $entry['callback'] ?? '';
	if ( ! is_string( $callback ) || ! is_callable( $callback ) ) {
		return mankai_app_fail( 'unknown_op' );
	}
	$raw     = is_array( $op['args'] ?? null ) ? $op['args'] : array();
	$checked = mankai_app_check_args( $raw, is_array( $entry['args'] ?? null ) ? $entry['args'] : array() );
	if ( $checked['fields'] ) {
		return mankai_app_fail( 'invalid', '', $checked['fields'] );
	}
	$args       = $checked['args'];
	$if_version = mankai_app_if_version( $raw );
	$write      = ! empty( $entry['write'] );
	$version_cb = isset( $resource['version'] ) && is_string( $resource['version'] ) && is_callable( $resource['version'] ) ? $resource['version'] : '';
	try {
		if ( true !== call_user_func( $permission, $args ) ) {
			// An operation may name the words its PHP page printed for a person refused (`refusal`), so the screen draws them.
			return mankai_app_fail( 'forbidden', is_string( $entry['refusal'] ?? null ) ? $entry['refusal'] : '' );
		}
		if ( ! $write && '' !== $if_version && '' !== $version_cb && (string) call_user_func( $version_cb, $args ) === $if_version ) {
			return mankai_app_unchanged();
		}
		$result = call_user_func( $callback, $args );
		return mankai_app_finish( $result, $write ? '' : $if_version, $version_cb, $args );
	} catch ( \Throwable $e ) {
		if ( function_exists( 'mankai_log' ) ) {
			mankai_log( 'Mankai app: ' . (string) $op['resource'] . '.' . (string) $op['op'] . ' failed: ' . $e->getMessage() );
		}
		return mankai_app_fail( 'server' );
	}
}

/**
 * The answer to a read whose collection has not changed since the version the browser holds.
 *
 * @return array<string,mixed>
 */
function mankai_app_unchanged() {
	return mankai_app_ok( null, array( 'unchanged' => true ) );
}

/**
 * Normalize what an operation returned: a refusal keeps only its code, message and fields; a result gets its
 * version and, when it equals `if_version`, becomes the unchanged answer.
 *
 * @param mixed               $result     What the callback returned.
 * @param string              $if_version The version the browser holds, or ''.
 * @param string              $version_cb The resource's version callback, or ''.
 * @param array<string,mixed> $args       The sanitized arguments.
 * @return array<string,mixed>
 */
function mankai_app_finish( $result, $if_version, $version_cb, array $args ) {
	if ( mankai_app_is_fail( $result ) ) {
		$error = is_array( $result ) && is_array( $result['error'] ?? null ) ? $result['error'] : array();
		return mankai_app_fail(
			(string) ( $error['code'] ?? 'server' ),
			(string) ( $error['message'] ?? '' ),
			is_array( $error['fields'] ?? null ) ? $error['fields'] : array(),
			array_key_exists( 'current', $error ) ? array( 'current' => $error['current'] ) : array()
		);
	}
	$data = $result['data'] ?? null;
	$meta = is_array( $result['meta'] ?? null ) ? $result['meta'] : array();
	if ( ! isset( $meta['version'] ) || ! is_string( $meta['version'] ) || '' === $meta['version'] ) {
		$meta['version'] = '' !== $version_cb
			? (string) call_user_func( $version_cb, $args )
			: mankai_app_version_of( array( $data, $meta ) );
	}
	if ( '' !== $if_version && $meta['version'] === $if_version ) {
		return mankai_app_unchanged();
	}
	return mankai_app_ok( $data, $meta );
}

/**
 * An opaque version for anything that can be encoded: it changes when the value does, and only then. The value is
 * hashed in a canonical form (every keyed array sorted by key, at every depth; a list keeps its order), so the same
 * record read in two ways (settings that fill missing fields in another order on a page request than on an AJAX
 * call) has one version. Every resource's version goes through here.
 *
 * @param mixed $value Data.
 * @return string 16 hex characters.
 */
function mankai_app_version_of( $value ) {
	return substr( md5( (string) wp_json_encode( mankai_app_canonical( $value ) ) ), 0, 16 );
}

/**
 * A value with every keyed array sorted by key, at every depth (objects are read as keyed arrays); lists keep their
 * order.
 *
 * @param mixed $value Data.
 * @return mixed
 */
function mankai_app_canonical( $value ) {
	if ( is_object( $value ) ) {
		$value = get_object_vars( $value );
	}
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$value = array_map( 'mankai_app_canonical', $value );
	if ( array_values( $value ) !== $value ) {
		ksort( $value, SORT_STRING );
	}
	return $value;
}

/**
 * The `if_version` an operation was sent with: every operation may carry it, without declaring it.
 *
 * @param array<string,mixed> $raw The operation's arguments as sent.
 * @return string The version, or '' when there is none.
 */
function mankai_app_if_version( array $raw ) {
	$value = isset( $raw['if_version'] ) && is_string( $raw['if_version'] ) ? $raw['if_version'] : '';
	return 1 === preg_match( '/^[A-Za-z0-9._-]{1,64}$/', $value ) ? $value : '';
}
