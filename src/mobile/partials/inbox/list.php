<?php
/**
 * Communications hub - conversation list (mobile messages).
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_title
 * @var array  $mankai_entities
 * @var array  $mankai_actions
 * @var string $mankai_search_action
 * @var string $mankai_bucket
 * @var array  $mankai_pill_buckets
 * @var array  $mankai_bucket_counts
 * @var array  $mankai_pagination
 * @var string $mankai_ajax_url
 * @var string $mankai_compose_nonce
 * @var int    $mankai_unread_total
 * @var array  $mankai_compose_prefill
 * @var string $mankai_empty_message
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_route = 'communications';
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- included by mankai_mobile_partial(), so $mankai_title is a local variable here.
$mankai_title           = $mankai_title ?? __( 'Messages', 'mankai-crm' );
$mankai_entities        = $mankai_entities ?? array();
$mankai_actions         = $mankai_actions ?? array();
$mankai_empty_message   = $mankai_empty_message ?? __( 'No conversations yet.', 'mankai-crm' );
$mankai_search_action   = $mankai_search_action ?? '';
$mankai_bucket          = isset( $mankai_bucket ) ? sanitize_key( (string) $mankai_bucket ) : 'needs_reply';
$mankai_pill_buckets    = isset( $mankai_pill_buckets ) && is_array( $mankai_pill_buckets ) ? $mankai_pill_buckets : array();
$mankai_bucket_counts   = isset( $mankai_bucket_counts ) && is_array( $mankai_bucket_counts ) ? $mankai_bucket_counts : array();
$mankai_pagination      = isset( $mankai_pagination ) && is_array( $mankai_pagination ) ? $mankai_pagination : array();
$mankai_ajax_url        = $mankai_ajax_url ?? admin_url( 'admin-ajax.php' );
$mankai_compose_nonce   = $mankai_compose_nonce ?? '';
$mankai_unread_total    = isset( $mankai_unread_total ) ? (int) $mankai_unread_total : 0;
$mankai_compose_prefill = isset( $mankai_compose_prefill ) && is_array( $mankai_compose_prefill ) ? $mankai_compose_prefill : array();
$mankai_pf_to           = (string) ( $mankai_compose_prefill['to'] ?? '' );
$mankai_pf_subj         = (string) ( $mankai_compose_prefill['subject'] ?? '' );

$mankai_title_extra_html = '';
if ( $mankai_unread_total > 0 ) {
	$mankai_title_extra_html = ' <span class="cpm-inbox-page__badge">' . esc_html( (string) $mankai_unread_total ) . '</span>';
}

/*
 * Audit B4-01. The Compose affordance and its sheet both post the AJAX action
 * mankai_comm_compose_new, which is registered nowhere - it went with the removed
 * inbox feature - so tapping Compose failed silently. Both are gated on the
 * handler existing, so neither is offered until there is something to receive
 * it, and both return automatically once it registers.
 */
$mankai_compose_available = function_exists( 'mankai_mobile_communications_compose_available' )
	&& mankai_mobile_communications_compose_available();

$mankai_compose_primary = $mankai_compose_available
	? array(
		'id'              => 'compose',
		'label'           => __( 'Compose', 'mankai-crm' ),
		'url'             => '#',
		'primary'         => true,
		'mobile_behavior' => 'sheet',
		'surface'         => array( 'bar' => true ),
	)
	: null;
?>
<div class="cpm-inbox-page" data-route="<?php echo esc_attr( $mankai_route ); ?>">

	<?php
	mankai_mobile_header(
		array(
			'title'            => $mankai_title,
			'title_extra_html' => $mankai_title_extra_html,
			'primary_action'   => $mankai_compose_primary,
		)
	);
	?>

	<?php if ( ! empty( $mankai_pill_buckets ) && $mankai_search_action ) : ?>
	<div class="cpm-inbox-page__filters-wrap is-at-start" data-cpm-filter-fade>
		<div class="cpm-inbox-page__filters" role="tablist" aria-label="<?php esc_attr_e( 'Filter messages', 'mankai-crm' ); ?>">
			<?php
			foreach ( $mankai_pill_buckets as $mankai_slug => $mankai_label ) :
				$mankai_is_active = ( $mankai_bucket === $mankai_slug );
				$mankai_chip_url  = add_query_arg(
					array(
						'cp_surface' => 'mobile',
						'bucket'     => $mankai_slug,
					),
					$mankai_search_action
				);
				$mankai_count     = isset( $mankai_bucket_counts[ $mankai_slug ] ) ? (int) $mankai_bucket_counts[ $mankai_slug ] : 0;
				?>
			<a href="<?php echo esc_url( $mankai_chip_url ); ?>"
				class="cpm-inbox-page__chip<?php echo $mankai_is_active ? ' is-active' : ''; ?>"
				data-cpm-ajax
				role="tab"
				aria-selected="<?php echo $mankai_is_active ? 'true' : 'false'; ?>">
				<span class="cpm-inbox-page__chip-label"><?php echo esc_html( $mankai_label ); ?></span>
				<span class="cpm-inbox-page__chip-count"><?php echo esc_html( $mankai_count > 200 ? '200+' : (string) $mankai_count ); ?></span>
			</a>
			<?php endforeach; ?>
		</div>
	</div>
	<?php endif; ?>

	<div class="cpm-inbox-page__list" role="list">
		<?php if ( empty( $mankai_entities ) ) : ?>
			<?php
			mankai_mobile_partial(
				'shared/empty-state',
				array(
					'icon'    => 'message',
					'message' => $mankai_empty_message,
				)
			);
			?>
		<?php else : ?>
			<?php
			foreach ( $mankai_entities as $mankai_row ) :
				$mankai_url    = (string) ( $mankai_row['url'] ?? '#' );
				$mankai_name   = (string) ( $mankai_row['title'] ?? '' );
				$mankai_email  = (string) ( $mankai_row['contact_email'] ?? '' );
				$mankai_prev   = (string) ( $mankai_row['preview'] ?? '' );
				$mankai_when   = (string) ( $mankai_row['time_ago'] ?? '' );
				$mankai_unread = ! empty( $mankai_row['unread'] );
				$mankai_av_url = (string) ( $mankai_row['avatar_url'] ?? '' );
				$mankai_av_in  = (string) ( $mankai_row['avatar_initials'] ?? '' );
				$mankai_albl   = $mankai_unread
					? sprintf(
						/* translators: %s: sender name. */
						__( 'Unread: %s', 'mankai-crm' ),
						$mankai_name
					)
					: $mankai_name;
				?>
				<a href="<?php echo esc_url( $mankai_url ); ?>"
					class="cpm-thread-card<?php echo $mankai_unread ? ' is-unread' : ''; ?>"
					role="listitem"
					aria-label="<?php echo esc_attr( $mankai_albl ); ?>">
					<div class="cpm-thread-card__row">
						<div class="cpm-thread-card__avatar-wrap">
							<?php if ( $mankai_unread ) : ?>
								<span class="cpm-thread-card__unread-dot" aria-hidden="true"></span>
							<?php endif; ?>
							<?php
							if ( function_exists( 'mankai_ui_person_avatar_html' ) ) {
								echo wp_kses( mankai_ui_person_avatar_html( $mankai_name, $mankai_name . ( $mankai_email ? '#' . $mankai_email : '' ), 'lg', '', $mankai_av_url ), mankai_mobile_allowed_html() );
							} elseif ( $mankai_av_url ) {
								echo '<img src="' . esc_url( $mankai_av_url ) . '" alt="" class="cpm-thread-card__avatar-img" width="48" height="48" loading="lazy" decoding="async" />';
							} else {
								echo '<span class="cpm-thread-card__avatar-fallback" aria-hidden="true">' . esc_html( '' !== (string) $mankai_av_in ? $mankai_av_in : '?' ) . '</span>';
							}
							?>
						</div>
						<div class="cpm-thread-card__info">
							<div class="cpm-thread-card__top">
								<span class="cpm-thread-card__sender"><?php echo esc_html( $mankai_name ); ?></span>
								<?php if ( $mankai_when ) : ?>
									<span class="cpm-thread-card__time"><?php echo esc_html( $mankai_when ); ?></span>
								<?php endif; ?>
							</div>
							<?php if ( $mankai_email && $mankai_email !== $mankai_name ) : ?>
								<span class="cpm-thread-card__email"><?php echo esc_html( $mankai_email ); ?></span>
							<?php endif; ?>
							<?php if ( $mankai_prev ) : ?>
								<span class="cpm-thread-card__preview"><?php echo esc_html( wp_strip_all_tags( $mankai_prev ) ); ?></span>
							<?php endif; ?>
						</div>
					</div>
				</a>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $mankai_pagination['prev_url'] ) || ! empty( $mankai_pagination['next_url'] ) ) : ?>
		<nav class="cpm-inbox-page__pager" aria-label="<?php esc_attr_e( 'Conversation pages', 'mankai-crm' ); ?>">
			<?php if ( ! empty( $mankai_pagination['prev_url'] ) ) : ?>
				<a class="cpm-inbox-page__pager-btn" href="<?php echo esc_url( $mankai_pagination['prev_url'] ); ?>" data-cpm-ajax>
					<?php mankai_mobile_print_icon( 'chevron-left', 16 ); ?>
					<span class="cpm-action__label"><?php esc_html_e( 'Previous', 'mankai-crm' ); ?></span>
				</a>
			<?php endif; ?>
			<span class="cpm-inbox-page__pager-info">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %1$s: current page number, %2$s: total pages. */
						__( 'Page %1$s of %2$s', 'mankai-crm' ),
						(string) ( $mankai_pagination['paged'] ?? 1 ),
						(string) ( $mankai_pagination['max_pages'] ?? 1 )
					)
				);
				?>
			</span>
			<?php if ( ! empty( $mankai_pagination['next_url'] ) ) : ?>
				<a class="cpm-inbox-page__pager-btn" href="<?php echo esc_url( $mankai_pagination['next_url'] ); ?>" data-cpm-ajax>
					<span class="cpm-action__label"><?php esc_html_e( 'Next', 'mankai-crm' ); ?></span>
					<?php mankai_mobile_print_icon( 'chevron-right', 16 ); ?>
				</a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>

	<?php
	if ( $mankai_compose_available ) {
		mankai_mobile_sheet(
			'cpm-sheet-compose',
			__( 'Compose', 'mankai-crm' ),
			static function () use ( $mankai_ajax_url, $mankai_compose_nonce, $mankai_pf_to, $mankai_pf_subj ) {
				$mankai_form_id = 'cpm-inbox-compose-sheet';
				?>
			<form id="<?php echo esc_attr( $mankai_form_id ); ?>" class="cpm-sheet-form" novalidate>
				<p id="cpm-inbox-compose-error" class="cpm-form-msg" role="alert" hidden></p>
				<div class="cpm-field">
					<label class="cpm-label" for="cpm-ic-to"><?php echo esc_html_x( 'To', 'email recipient', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
					<input class="cpm-input" type="email" id="cpm-ic-to" name="to" required inputmode="email"
						value="<?php echo esc_attr( $mankai_pf_to ); ?>" autocomplete="email"
						placeholder="<?php echo esc_attr__( 'jane@example.com', 'mankai-crm' ); ?>" />
				</div>
				<div class="cpm-field">
					<label class="cpm-label" for="cpm-ic-subj"><?php esc_html_e( 'Subject', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
					<input class="cpm-input" type="text" id="cpm-ic-subj" name="subject" required
						value="<?php echo esc_attr( $mankai_pf_subj ); ?>"
						placeholder="<?php echo esc_attr__( 'e.g. Your session on Saturday', 'mankai-crm' ); ?>" />
				</div>
				<div class="cpm-field">
					<label class="cpm-label" for="cpm-ic-body"><?php esc_html_e( 'Message', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
					<textarea class="cpm-input" id="cpm-ic-body" name="body" required rows="5"
						placeholder="<?php echo esc_attr__( 'Write your message…', 'mankai-crm' ); ?>"></textarea>
				</div>
				<?php
				mankai_mobile_sheet_footer(
					array(
						'sheet_id' => 'cpm-sheet-compose',
						'label'    => __( 'Send', 'mankai-crm' ),
						'icon'     => 'send',
						'save'     => false,
					)
				);
				?>
			</form>
				<?php
				mankai_portal_print_script_file(
					'mankai-mobile-inbox-compose',
					'assets/js/mobile/inbox-compose.js',
					array(
						'mankaiMobileInboxCompose' => array(
							'formId'  => $mankai_form_id,
							'errorId' => 'cpm-inbox-compose-error',
							'ajaxUrl' => esc_url_raw( $mankai_ajax_url ),
							'nonce'   => $mankai_compose_nonce,
							'doneUrl' => '',
							'i18n'    => array(
								'failed'      => __( 'Could not send.', 'mankai-crm' ),
								'network'     => __( 'Network error. Try again.', 'mankai-crm' ),
								'needTo'      => __( 'Enter the email address to send to.', 'mankai-crm' ),
								'needSubject' => __( 'Enter a subject.', 'mankai-crm' ),
								'needBody'    => __( 'Write a message first.', 'mankai-crm' ),
							),
						),
					)
				);
			}
		);
	}
	?>
</div>
