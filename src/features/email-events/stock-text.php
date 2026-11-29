<?php
/**
 * Stock email text follows the language a client reads.
 *
 * Saving the email settings stores every email's fields, so a studio that saved once has the English stock text stored
 * for every email it never edited. Text identical to the stock text of any version (the source text in English, or a
 * wording saved-stock-text-upgrade.php replaced) counts as "not changed" and reads as the current language's stock text.
 * Text the studio really edited is never touched, and nothing is written back: the stored text stays what it was.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saved field => the field of the event definition that holds its stock text.
 *
 * @return array<string, string>
 */
function mankai_portal_email_events_stock_field_map() {
	return array(
		'subject'      => 'subject_default',
		'greeting'     => 'greeting_default',
		'body_text'    => 'body_default',
		'data_rows'    => 'data_rows_default',
		'next_steps'   => 'next_steps_default',
		'closing_text' => 'closing_default',
		'cta_label'    => 'cta_label_default',
		'cta_url'      => 'cta_url_default',
	);
}

/**
 * The event definitions with every stock text in English, as the source has it.
 *
 * @param string $option The settings option the events are saved in.
 * @return array<string, array<string, mixed>> Definitions keyed by event key.
 */
function mankai_portal_email_events_english_definitions( $option ) {
	static $cache = array();
	if ( ! isset( $cache[ $option ] ) ) {
		$build            = static function () use ( $option ) {
			return 'mankai_portal_wp_email_events_config' === $option ? mankai_portal_wp_email_events_get_event_definitions() : mankai_portal_email_events_get_event_definitions();
		};
		$cache[ $option ] = function_exists( 'mankai_i18n_in_english' ) ? mankai_i18n_in_english( $build ) : $build();
	}
	return $cache[ $option ];
}

/**
 * Whether the plugin's words are the source English right now (nothing to follow then). British English has its own
 * spellings of the stock text, so it follows like any other language.
 *
 * @return bool
 */
function mankai_portal_email_events_stock_language_is_english() {
	if ( ! function_exists( 'mankai_i18n_wanted_locale' ) ) {
		return true;
	}
	return in_array( (string) mankai_i18n_wanted_locale(), array( '', 'en', 'en_US' ), true );
}

/**
 * Text with the spelling differences saving brings (entities, line breaks) taken out.
 *
 * @param string $text Text.
 * @return string
 */
function mankai_portal_email_events_stock_normalize( $text ) {
	$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Whether saved text is the same as a stock text.
 *
 * @param string $field Saved field name.
 * @param mixed  $saved Saved value.
 * @param mixed  $stock Stock value (detail rows as JSON or as rows).
 * @return bool
 */
function mankai_portal_email_events_stock_same( $field, $saved, $stock ) {
	if ( 'data_rows' === $field ) {
		$saved = is_string( $saved ) ? json_decode( $saved, true ) : $saved;
		$stock = is_string( $stock ) ? json_decode( $stock, true ) : $stock;
		return is_array( $saved ) && is_array( $stock ) && $saved === $stock;
	}
	return is_string( $saved ) && is_string( $stock ) && mankai_portal_email_events_stock_normalize( $saved ) === mankai_portal_email_events_stock_normalize( $stock );
}

/**
 * Whether saved text is the stock text of some version, in English.
 *
 * @param string $option    The settings option the events are saved in.
 * @param string $event_key Event key.
 * @param string $field     Saved field name.
 * @param mixed  $saved     Saved value.
 * @return bool
 */
function mankai_portal_email_events_is_english_stock( $option, $event_key, $field, $saved ) {
	$map = mankai_portal_email_events_stock_field_map();
	if ( ! isset( $map[ $field ] ) ) {
		return false;
	}
	$english = mankai_portal_email_events_english_definitions( $option );
	if ( isset( $english[ $event_key ][ $map[ $field ] ] ) && mankai_portal_email_events_stock_same( $field, $saved, $english[ $event_key ][ $map[ $field ] ] ) ) {
		return true;
	}
	$replaced = function_exists( 'mankai_portal_email_events_replaced_stock_text' ) ? mankai_portal_email_events_replaced_stock_text() : array();
	return isset( $replaced[ $option ][ $event_key ][ $field ] ) && mankai_portal_email_events_stock_same( $field, $saved, $replaced[ $option ][ $event_key ][ $field ] );
}

/**
 * Detail rows as a list of rows.
 *
 * @param mixed $rows Rows as JSON or as a list.
 * @return array<int, mixed>
 */
function mankai_portal_email_events_stock_rows_list( $rows ) {
	$rows = is_string( $rows ) ? json_decode( $rows, true ) : $rows;
	return is_array( $rows ) ? array_values( $rows ) : array();
}

/**
 * The detail rows (label and value) of the stock version, in English, that a studio's rows still carry whole: a studio that added
 * rows to a stock version still has all of it, one that changed or removed a stock row has none of it.
 *
 * @param string           $option    The settings option the events are saved in.
 * @param string           $event_key Event key.
 * @param array<int,mixed> $rows      The studio's saved rows.
 * @return array<string, bool> "label|value" => true; empty when no version is whole.
 */
function mankai_portal_email_events_english_stock_rows( $option, $event_key, array $rows ) {
	$english  = mankai_portal_email_events_english_definitions( $option );
	$replaced = function_exists( 'mankai_portal_email_events_replaced_stock_text' ) ? mankai_portal_email_events_replaced_stock_text() : array();
	$lists    = array(
		mankai_portal_email_events_stock_rows_list( $english[ $event_key ]['data_rows_default'] ?? '' ),
		mankai_portal_email_events_stock_rows_list( $replaced[ $option ][ $event_key ]['data_rows'] ?? '' ),
	);
	$saved    = array();
	foreach ( $rows as $row ) {
		if ( is_array( $row ) && isset( $row['label'], $row['value'] ) ) {
			$saved[ $row['label'] . '|' . $row['value'] ] = true;
		}
	}
	foreach ( $lists as $list ) {
		$known = array();
		foreach ( $list as $row ) {
			if ( is_array( $row ) && isset( $row['label'], $row['value'] ) ) {
				$known[ $row['label'] . '|' . $row['value'] ] = true;
			}
		}
		if ( array() !== $known && array() === array_diff_key( $known, $saved ) ) {
			return $known;
		}
	}
	return array();
}

/**
 * Saved detail rows of a stock version a studio only added rows to: the stock rows read in the
 * current language: the row's label comes from the current stock row that shows the same value.
 *
 * @param string $option    The settings option the events are saved in.
 * @param string $event_key Event key.
 * @param mixed  $saved     Saved detail rows (JSON).
 * @param mixed  $current   The event's stock detail rows in the current language.
 * @return mixed The saved rows, with the stock rows' labels in the current language.
 */
function mankai_portal_email_events_follow_stock_rows( $option, $event_key, $saved, $current ) {
	$rows   = mankai_portal_email_events_stock_rows_list( $saved );
	$known  = mankai_portal_email_events_english_stock_rows( $option, $event_key, $rows );
	$labels = array(
		/* translators: Label of a detail row in an email: the name of the session. */
		'{{session_name}}' => __( 'Session', 'mankai-crm' ),
	);
	foreach ( mankai_portal_email_events_stock_rows_list( $current ) as $row ) {
		if ( is_array( $row ) && isset( $row['label'], $row['value'] ) ) {
			$labels[ $row['value'] ] = $row['label'];
		}
	}
	$changed = false;
	foreach ( $rows as $i => $row ) {
		if ( ! is_array( $row ) || ! isset( $row['label'], $row['value'], $known[ $row['label'] . '|' . $row['value'] ], $labels[ $row['value'] ] ) || $labels[ $row['value'] ] === $row['label'] ) {
			continue;
		}
		$rows[ $i ]['label'] = $labels[ $row['value'] ];
		$changed             = true;
	}
	return $changed ? wp_json_encode( $rows ) : $saved;
}

/**
 * An event's fields: the defaults, each field the studio saved laid over them, and the saved text that is still the stock text
 * read as the current language's stock text.
 *
 * @param string               $option      The settings option the events are saved in.
 * @param string               $event_key   Event key.
 * @param array<string, mixed> $default_row The event's default fields in the current language.
 * @param array<string, mixed> $saved_row   The event's saved fields.
 * @return array<string, mixed> The fields.
 */
function mankai_portal_email_events_merge_saved_row( $option, $event_key, $default_row, $saved_row ) {
	$row = $default_row;
	foreach ( array_keys( $default_row ) as $field ) {
		if ( array_key_exists( $field, $saved_row ) ) {
			$row[ $field ] = $saved_row[ $field ];
		}
	}
	return mankai_portal_email_events_follow_stock_language( $option, $event_key, $row, $saved_row, $default_row );
}

/**
 * An event's saved fields with the unedited stock text swapped for the current language's stock text.
 *
 * @param string               $option    The settings option the events are saved in.
 * @param string               $event_key Event key.
 * @param array<string, mixed> $row       The event's fields as merged over the defaults (the defaults are the current language's stock).
 * @param array<string, mixed> $saved     The event's saved fields.
 * @param array<string, mixed> $current   The event's default fields in the current language.
 * @return array<string, mixed> The fields.
 */
function mankai_portal_email_events_follow_stock_language( $option, $event_key, $row, $saved, $current ) {
	if ( mankai_portal_email_events_stock_language_is_english() ) {
		return $row;
	}
	foreach ( array_keys( mankai_portal_email_events_stock_field_map() ) as $field ) {
		if ( ! array_key_exists( $field, $saved ) || ! array_key_exists( $field, $current ) || $saved[ $field ] === $current[ $field ] ) {
			continue;
		}
		if ( mankai_portal_email_events_is_english_stock( $option, $event_key, $field, $saved[ $field ] ) ) {
			$row[ $field ] = $current[ $field ];
		} elseif ( 'data_rows' === $field ) {
			$row[ $field ] = mankai_portal_email_events_follow_stock_rows( $option, $event_key, $saved[ $field ], $current[ $field ] );
		}
	}
	return $row;
}

/**
 * The email footer line with the unedited stock text swapped for the current language's.
 *
 * @param mixed  $saved   Saved footer text.
 * @param string $current The current language's stock footer.
 * @return mixed
 */
function mankai_portal_email_events_follow_stock_footer( $saved, $current ) {
	if ( mankai_portal_email_events_stock_language_is_english() || ! is_string( $saved ) ) {
		return $saved;
	}
	$english = mankai_i18n_in_english( static fn() => mankai_portal_email_events_default_footer() );
	return mankai_portal_email_events_stock_normalize( $saved ) === mankai_portal_email_events_stock_normalize( $english ) ? $current : $saved;
}

/**
 * The stock footer line under every email.
 *
 * @return string
 */
function mankai_portal_email_events_default_footer() {
	return __( 'Questions? Reply to this email.', 'mankai-crm' );
}
