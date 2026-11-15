<?php
/**
 * The studio's legal details as its documents print them.
 *
 * The legal business name and the tax ID are stored in `invoicing.business`
 * (Settings > General > Legal details). The address and phone are the website
 * identity's (`mankai_canvas_identity`), the one place the studio's contact
 * details live; the same card edits them there.
 *
 * The invoice issuer (mankai_portal_invoice_document_get_issuer(), document.php)
 * carries them to the invoice and quote sheets, the client's quote page and
 * the PDF reports. A detail that is empty is left out of the issuer
 * altogether, so a studio that set none gets exactly the issuer, and the
 * documents, it always did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The legal details that are set: legal_name, address_lines, phone and
 * tax_line ("EIN 12-3456789"). Keys whose value is empty are left out.
 *
 * @return array{legal_name?:string,address_lines?:array<int,string>,phone?:string,tax_line?:string}
 */
function mankai_portal_business_legal_details() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$business = is_array( $settings['invoicing']['business'] ?? null ) ? $settings['invoicing']['business'] : array();
	$identity = function_exists( 'mankai_website_get_identity' ) ? (array) mankai_website_get_identity() : array();

	$details = array(
		'legal_name'    => sanitize_text_field( (string) ( $business['legal_name'] ?? '' ) ),
		'address_lines' => mankai_portal_business_address_lines( (string) ( $identity['address'] ?? '' ) ),
		'phone'         => sanitize_text_field( (string) ( $identity['phone'] ?? '' ) ),
		'tax_line'      => mankai_portal_business_tax_line( (string) ( $business['tax_id_label'] ?? '' ), (string) ( $business['tax_id'] ?? '' ) ),
	);

	return array_filter(
		$details,
		static function ( $value ) {
			return '' !== $value && array() !== $value;
		}
	);
}

/**
 * The address as the lines it was typed in, blank lines dropped.
 *
 * @param string $address The website identity's address (a textarea).
 * @return array<int,string>
 */
function mankai_portal_business_address_lines( $address ) {
	$lines = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $address ) as $line ) {
		$line = sanitize_text_field( $line );
		if ( '' !== $line ) {
			$lines[] = $line;
		}
	}
	return $lines;
}

/**
 * The tax ID line: its name and the number ("EIN 12-3456789"); "Tax ID" when
 * the studio gave no name, '' when there is no number.
 *
 * @param string $label Tax ID name, like EIN, VAT or ABN.
 * @param string $id    The number.
 * @return string
 */
function mankai_portal_business_tax_line( $label, $id ) {
	$id = sanitize_text_field( (string) $id );
	if ( '' === $id ) {
		return '';
	}
	$label = sanitize_text_field( (string) $label );

	/* translators: 1: tax ID name, like EIN or VAT, 2: the tax ID number */
	return sprintf( __( '%1$s %2$s', 'mankai-crm' ), '' !== $label ? $label : __( 'Tax ID', 'mankai-crm' ), $id );
}
