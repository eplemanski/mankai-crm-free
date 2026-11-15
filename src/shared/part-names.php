<?php
/**
 * The names a server-made part may use, one rule for the PHP page and the browser-drawn app: the tags a record view's
 * frame is built of (src/features/workspace/view-frame.php prints them, src/app/workspace-parts.php hands them to the
 * browser) and the attribute names a part may carry (the same printer, and mankai_app_part_attrs()). A name that is
 * not on the list is never printed or sent.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tags a view's frame may be built of.
 *
 * @return string[]
 */
function mankai_part_frame_tags() {
	return array( 'div', 'aside', 'section', 'a', 'p', 'span' );
}

/**
 * Whether a part may carry an attribute of this name: class, id, type, role, title, href, target, rel, aria-* or data-*.
 *
 * @param string $name The attribute's name.
 * @return bool
 */
function mankai_part_attr_name_allowed( $name ) {
	return 1 === preg_match( '/^(class|id|type|role|title|href|target|rel|aria-[a-z]+|data-[a-z0-9-]+)$/', (string) $name );
}
