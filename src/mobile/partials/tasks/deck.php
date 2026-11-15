<?php
/**
 * The Today's tasks phone page: its own full-screen page with no bottom dock. A bar (the Close pill and, at the right,
 * the deck's count and progress bar, which assets/js/todays-tasks-deck.js puts in its slot), the page's title under
 * it, then the deck's host, which the script starts in. Its overlays are bottom sheets: the one printed here holds them (the deck fills
 * its body).
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_close_url Where the Close pill goes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_mobile_tasks_close = isset( $mankai_close_url ) ? (string) $mankai_close_url : '';
?>
<div class="cpm-tasks" data-route="tasks">
	<header class="cpm-tasks__bar" role="banner">
		<div class="cpm-tasks__leading">
			<?php mankai_mobile_print_close_pill( $mankai_mobile_tasks_close ); ?>
		</div>
		<div class="cpm-tasks__progress" data-deck-progress-slot></div>
	</header>
	<h1 class="cpm-tasks__title"><?php esc_html_e( 'Today’s Tasks', 'mankai-crm' ); ?></h1>
	<div class="cp-tasks-deck-host" data-cp-tasks-deck-host data-mode="phone"></div>
</div>
<?php
mankai_mobile_sheet(
	'cpm-sheet-tasks-deck',
	__( 'Today’s Tasks', 'mankai-crm' ),
	static function () {}
);
