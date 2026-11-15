<?php
/**
 * Shared partial: Empty State - icon + message + optional action.
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_icon         Icon key: inbox|calendar|check|users|file|file-text|dollar|message|folder|search
 * @var string $mankai_message      Display message.
 * @var string $mankai_action_label Optional button text.
 * @var string $mankai_action_url   Optional URL (navigate).
 * @var string $mankai_action_sheet Optional sheet ID (open sheet instead).
 * @var string $mankai_action_icon  Optional mankai_mobile_icon() name printed before the button label.
 * @var bool   $mankai_action_ajax  Optional: the URL link swaps its page in place (data-cpm-ajax) instead of loading it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_icon         = isset( $mankai_icon ) ? (string) $mankai_icon : 'inbox';
$mankai_message      = isset( $mankai_message ) ? (string) $mankai_message : __( 'Nothing here yet.', 'mankai-crm' );
$mankai_action_label = isset( $mankai_action_label ) ? (string) $mankai_action_label : '';
$mankai_action_url   = isset( $mankai_action_url ) ? (string) $mankai_action_url : '';
$mankai_action_sheet = isset( $mankai_action_sheet ) ? (string) $mankai_action_sheet : '';
$mankai_action_icon  = isset( $mankai_action_icon ) ? (string) $mankai_action_icon : '';
$mankai_action_ajax  = ! empty( $mankai_action_ajax );

$mankai_icons    = array(
	'inbox'     => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11L2 12v6a2 2 0 002 2h16a2 2 0 002-2v-6l-3.45-6.89A2 2 0 0016.76 4H7.24a2 2 0 00-1.79 1.11z"/></svg>',
	'calendar'  => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
	'check'     => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
	'users'     => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>',
	'file'      => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
	'file-text' => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
	'dollar'    => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
	'message'   => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>',
	'folder'    => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z"/></svg>',
	'search'    => '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
);
$mankai_icon_svg = isset( $mankai_icons[ $mankai_icon ] ) ? $mankai_icons[ $mankai_icon ] : $mankai_icons['inbox'];
?>
<div class="cpm-empty-state">
	<div class="cpm-empty-state__icon"><?php echo wp_kses( $mankai_icon_svg, mankai_mobile_allowed_html() ); ?></div>
	<p class="cpm-empty-state__message"><?php echo esc_html( $mankai_message ); ?></p>
	<?php if ( $mankai_action_label && $mankai_action_sheet ) : ?>
		<button type="button" class="cpm-action-primary cpm-action-compact"
				data-sheet-target="<?php echo esc_attr( $mankai_action_sheet ); ?>"
				aria-expanded="false">
			<?php mankai_mobile_print_button_inner( $mankai_action_label, $mankai_action_icon ); ?>
		</button>
	<?php elseif ( $mankai_action_label && $mankai_action_url ) : ?>
		<a href="<?php echo esc_url( $mankai_action_url ); ?>" class="cpm-action-primary cpm-action-compact"<?php echo $mankai_action_ajax ? ' data-cpm-ajax' : ''; ?>>
			<?php mankai_mobile_print_button_inner( $mankai_action_label, $mankai_action_icon ); ?>
		</a>
	<?php endif; ?>
</div>
