<?php
/**
 * The words the plugin starts a studio with that a client reads: the booking page's heading, the names of the shipped
 * session type categories and the names of the payment plans.
 *
 * A new site gets them in the language for clients (defaults.php). A site that saved its settings has the English words
 * stored; as long as they are still exactly the shipped English words they are read in the client's language, and words the
 * studio changed are left alone (mankai_i18n_stock_text()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The shipped name of a session type category.
 *
 * @param string $key Category key: portraits, weddings or headshots.
 * @return string '' for a key the plugin does not ship.
 */
function mankai_portal_default_category_name( $key ) {
	switch ( $key ) {
		case 'portraits':
			return __( 'Portraits', 'mankai-crm' );
		case 'weddings':
			return __( 'Weddings', 'mankai-crm' );
		case 'headshots':
			return __( 'Headshots', 'mankai-crm' );
	}
	return '';
}

/**
 * The shipped label of a payment plan.
 *
 * @param string $key Preset key.
 * @return string '' for a key the plugin does not ship.
 */
function mankai_portal_default_plan_label( $key ) {
	switch ( $key ) {
		case 'pay_in_full':
			return __( 'Pay in full', 'mankai-crm' );
		case 'deposit_25_12':
			return __( '25% deposit + 12 monthly installments', 'mankai-crm' );
		case 'deposit_50_6':
			return __( '50% deposit + 6 monthly installments', 'mankai-crm' );
		case 'deposit_30_10_finance_5':
			return __( '30% deposit + 10 months + 5% payment plan fee', 'mankai-crm' );
	}
	return '';
}

/**
 * A shipped word the studio saved, in the language now in force when the studio never changed it.
 *
 * @param string   $saved The saved text.
 * @param callable $stock Returns the shipped text in the language now in force.
 * @return string
 */
function mankai_portal_follow_shipped_word( $saved, callable $stock ) {
	return (string) mankai_i18n_stock_text( (string) $saved, $stock );
}

/**
 * The name of a category as the client reads it.
 *
 * @param string $key  Category key.
 * @param string $name Saved name.
 * @return string
 */
function mankai_portal_category_name_for_client( $key, $name ) {
	return '' === mankai_portal_default_category_name( (string) $key ) ? (string) $name : mankai_portal_follow_shipped_word(
		$name,
		static function () use ( $key ) {
			return mankai_portal_default_category_name( (string) $key );
		}
	);
}

/**
 * The label of a payment plan as the client reads it.
 *
 * @param string $key   Preset key.
 * @param string $label Saved label.
 * @return string
 */
function mankai_portal_plan_label_for_client( $key, $label ) {
	return '' === mankai_portal_default_plan_label( (string) $key ) ? (string) $label : mankai_portal_follow_shipped_word(
		$label,
		static function () use ( $key ) {
			return mankai_portal_default_plan_label( (string) $key );
		}
	);
}

/**
 * A shipped word of the client portal's starting settings: a menu label, a document label or a call-to-action text.
 *
 * @param string $key Word key: menu_<menu key>, doc_<document key> or the shell setting's own key.
 * @return string '' for a key the plugin does not ship.
 */
function mankai_portal_default_shell_word( $key ) {
	switch ( $key ) {
		case 'menu_dashboard':
			return __( 'Dashboard', 'mankai-crm' );
		case 'menu_sessions':
			return __( 'Sessions', 'mankai-crm' );
		case 'menu_print_shop':
			return __( 'Print Orders', 'mankai-crm' );
		case 'menu_billing':
			return __( 'Invoices', 'mankai-crm' );
		case 'doc_intake_summary_url':
			return __( 'Initial Intake Summary', 'mankai-crm' );
		case 'doc_project_pricing_guide':
			return __( 'Pricing Contract', 'mankai-crm' );
		case 'doc_contract_url':
			return __( 'Work Contract', 'mankai-crm' );
		case 'doc_project_url':
			return __( 'Website URL', 'mankai-crm' );
		case 'doc_handover_credentials_url':
			return __( 'Handover & Credentials', 'mankai-crm' );
		case 'sidebar_cta_text':
			return __( 'Book a New Session', 'mankai-crm' );
		case 'sidebar_cta_subtext':
			return __( 'Ready for your next session?', 'mankai-crm' );
		case 'support_cta_kicker':
			return __( 'Client Support', 'mankai-crm' );
		case 'support_cta_heading':
			return __( 'Need help or have a question?', 'mankai-crm' );
		case 'support_cta_subtext':
			return __( 'Submit a support request so it can be tracked and handled quickly.', 'mankai-crm' );
		case 'support_cta_btn':
			return __( 'Open Support', 'mankai-crm' );
	}
	return '';
}

/**
 * The label of a shell menu item as the client reads it.
 *
 * @param string $key   Menu key.
 * @param string $label Saved label.
 * @return string
 */
function mankai_portal_menu_label_for_client( $key, $label ) {
	return '' === mankai_portal_default_shell_word( 'menu_' . $key ) ? (string) $label : mankai_portal_follow_shipped_word(
		$label,
		static function () use ( $key ) {
			return mankai_portal_default_shell_word( 'menu_' . $key );
		}
	);
}
