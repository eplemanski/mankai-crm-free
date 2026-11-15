<?php
/**
 * Client and lead pages: the person at the top (the page's title), then groups for how to reach them (call,
 * text, email, their conversation), money, sessions and notes (a lead: what they asked for and the next
 * step). What the page says is worked out in src/mobile/people-detail.php (mankai_mobile_people_page()); this
 * lays it out.
 *
 * @package Mankai_CRM
 *
 * @var array $mankai_detail The page's data: {@see mankai_clients_get_detail_data()}, or a lead's {@see mankai_mobile_people_lead_detail_data()}.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_detail = $mankai_detail ?? array();
$mankai_person = mankai_mobile_people_page( $mankai_detail );

$mankai_back = $mankai_person['back_url'];
if ( $mankai_back && false === strpos( $mankai_back, 'cp_surface=' ) ) {
	$mankai_back = add_query_arg( 'cp_surface', 'mobile', $mankai_back );
}

$mankai_uid           = $mankai_person['uid'];
$mankai_is_lead       = 'lead' === $mankai_person['kind'];
$mankai_has_lead      = $mankai_person['has_lead']; // An inquiry is on file: its status, answers and next step show.
$mankai_show_sessions = $mankai_person['show_sessions'];
$mankai_use_portal    = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

$mankai_actions_btn = array(
	'id'              => 'client-actions',
	'label'           => __( 'Actions', 'mankai-crm' ),
	'url'             => '#',
	'primary'         => true,
	'mobile_behavior' => 'sheet',
	'sheet_target'    => 'cpm-sheet-client-actions',
	'surface'         => array( 'bar' => true ),
);
?>
<div class="cpm-client-detail" data-route="users" data-entity-id="<?php echo esc_attr( (string) $mankai_uid ); ?>">

	<?php mankai_mobile_record_header( $mankai_back, $mankai_actions_btn ); // No title here: the name below is the page's title. ?>

	<div class="cpm-client-detail__body">

		<?php
		/*
		 * The top is the page's title: who they are and what they are to the studio (a client, or a lead and
		 * where it stands). A lead's status pill is the button that opens the status sheet; a client's is plain.
		 * Reaching them is the Contact group's.
		 */
		?>
		<section class="ccd-profile">
			<div class="ccd-profile__avatar"><?php echo wp_kses( $mankai_person['avatar'], mankai_mobile_allowed_html() ); ?></div>
			<h1 class="ccd-profile__name"><?php echo esc_html( $mankai_person['name'] ); ?></h1>
			<?php if ( $mankai_has_lead ) : ?>
				<button type="button" class="cpm-status cpm-status--<?php echo esc_attr( $mankai_person['pill']['slug'] ); ?> ccd-profile__pill" data-sheet-target="cpm-sheet-lead-status" aria-label="<?php esc_attr_e( 'Change status', 'mankai-crm' ); ?>">
					<span><?php echo esc_html( $mankai_person['pill']['label'] ); ?></span>
					<?php mankai_mobile_print_icon( 'chevron-down', 12 ); ?>
				</button>
			<?php else : ?>
				<span class="cpm-status cpm-status--<?php echo esc_attr( $mankai_person['pill']['slug'] ); ?>"><?php echo esc_html( $mankai_person['pill']['label'] ); ?></span>
			<?php endif; ?>
			<?php if ( $mankai_person['no_account'] ) : ?>
				<p class="ccd-profile__note"><?php esc_html_e( 'No client account yet', 'mankai-crm' ); ?></p>
			<?php endif; ?>
		</section>

		<?php
		/*
		 * Contact: the one place to see how to reach them and to do it, a line each, only the ones there is
		 * something behind: the phone (Call and Text under the number, as the session page has it), the email
		 * (tap to write) and the conversation (tap to open it). Every line is at least 44px to tap.
		 */
		?>
		<section class="ccd-section">
			<h3 class="ccd-section__heading"><?php esc_html_e( 'Contact', 'mankai-crm' ); ?></h3>
			<div class="ccd-list">
				<?php foreach ( $mankai_person['contact_lines'] as $mankai_line ) : ?>
					<?php if ( $mankai_line['actions'] ) : ?>
				<div class="ccd-row">
					<span class="ccd-row__icon ccd-row__icon--<?php echo esc_attr( $mankai_line['tone'] ); ?>"><?php mankai_mobile_print_icon( $mankai_line['icon'], 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title"><?php echo esc_html( $mankai_line['title'] ); ?></span>
						<span class="ccd-row__actions">
							<?php foreach ( $mankai_line['actions'] as $mankai_act_i => $mankai_act ) : ?>
								<?php if ( $mankai_act_i > 0 ) : ?>
							<span class="ccd-row__dot" aria-hidden="true">&middot;</span>
								<?php endif; ?>
							<a class="ccd-row__action" href="<?php echo esc_url( $mankai_act['href'] ); ?>"><?php echo esc_html( $mankai_act['label'] ); ?></a>
							<?php endforeach; ?>
						</span>
					</span>
				</div>
					<?php else : ?>
				<a class="ccd-row ccd-row--link" href="<?php echo esc_url( $mankai_line['href'] ); ?>">
					<span class="ccd-row__icon ccd-row__icon--<?php echo esc_attr( $mankai_line['tone'] ); ?>"><?php mankai_mobile_print_icon( $mankai_line['icon'], 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title ccd-row__title--wrap"><?php echo esc_html( $mankai_line['title'] ); ?></span>
						<?php if ( '' !== $mankai_line['meta'] ) : ?>
						<span class="ccd-row__meta"><?php echo esc_html( $mankai_line['meta'] ); ?></span>
						<?php endif; ?>
					</span>
						<?php if ( 'message' === $mankai_line['key'] ) : ?>
					<span class="ccd-row__go"><?php mankai_mobile_print_icon( 'chevron-right', 14 ); ?></span>
						<?php endif; ?>
				</a>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( ! $mankai_person['contact_lines'] ) : ?>
				<button type="button" class="ccd-row ccd-row--link" data-sheet-target="cpm-sheet-edit-person">
					<span class="ccd-row__icon ccd-row__icon--gray"><?php mankai_mobile_print_icon( 'plus', 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title"><?php esc_html_e( 'Add contact details', 'mankai-crm' ); ?></span>
						<span class="ccd-row__meta"><?php esc_html_e( 'No phone or email yet', 'mankai-crm' ); ?></span>
					</span>
					<span class="ccd-row__go"><?php mankai_mobile_print_icon( 'chevron-right', 14 ); ?></span>
				</button>
				<?php endif; ?>
			</div>
		</section>

		<?php if ( $mankai_has_lead ) : ?>
			<?php $mankai_lead = $mankai_person['lead']; ?>
		<section class="ccd-section">
			<h3 class="ccd-section__heading"><?php esc_html_e( 'Inquiry', 'mankai-crm' ); ?></h3>
			<div class="ccd-list">
				<?php if ( '' !== $mankai_lead['source'] ) : ?>
				<div class="ccd-row">
					<span class="ccd-row__icon ccd-row__icon--teal"><?php mankai_mobile_print_icon( 'globe', 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title ccd-row__title--wrap"><?php echo esc_html( $mankai_lead['source'] ); ?></span>
						<span class="ccd-row__meta"><?php esc_html_e( 'Source', 'mankai-crm' ); ?></span>
					</span>
				</div>
				<?php endif; ?>
				<?php if ( '' !== $mankai_lead['received'] ) : ?>
				<div class="ccd-row">
					<span class="ccd-row__icon"><?php mankai_mobile_print_icon( 'calendar', 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title"><?php echo esc_html( $mankai_lead['received'] ); ?></span>
						<span class="ccd-row__meta"><?php esc_html_e( 'Inquiry received', 'mankai-crm' ); ?></span>
					</span>
				</div>
				<?php endif; ?>
				<?php if ( '' !== $mankai_lead['requested'] ) : ?>
				<div class="ccd-row">
					<span class="ccd-row__icon ccd-row__icon--amber"><?php mankai_mobile_print_icon( 'clock', 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title"><?php echo esc_html( $mankai_lead['requested'] ); ?></span>
						<span class="ccd-row__meta"><?php esc_html_e( 'Appointment', 'mankai-crm' ); ?></span>
					</span>
				</div>
				<?php endif; ?>
			</div>
			<?php if ( $mankai_lead['answers'] ) : ?>
			<dl class="ccd-answers">
				<?php foreach ( $mankai_lead['answers'] as $mankai_answer ) : ?>
				<div class="ccd-answer">
					<dt class="ccd-answer__label"><?php echo esc_html( $mankai_answer['label'] ); ?></dt>
					<dd class="ccd-answer__value"><?php echo esc_html( $mankai_answer['value'] ); ?></dd>
				</div>
				<?php endforeach; ?>
			</dl>
			<?php endif; ?>
		</section>

			<?php if ( ! empty( $mankai_lead['can_convert'] ) ) : ?>
		<section class="ccd-section">
			<h3 class="ccd-section__heading"><?php esc_html_e( 'Next step', 'mankai-crm' ); ?></h3>
			<div class="ccd-list">
				<a class="ccd-row ccd-row--link" href="<?php echo esc_url( $mankai_person['convert_url'] ); ?>"
					data-cp-confirm="<?php echo esc_attr( $mankai_person['convert_confirm'] ); ?>"
					data-cp-confirm-title="<?php esc_attr_e( 'Convert to client?', 'mankai-crm' ); ?>"
					data-cp-confirm-ok="<?php esc_attr_e( 'Convert', 'mankai-crm' ); ?>">
					<span class="ccd-row__icon ccd-row__icon--violet"><?php mankai_mobile_print_icon( 'user-plus', 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title"><?php esc_html_e( 'Convert to client', 'mankai-crm' ); ?></span>
						<span class="ccd-row__meta"><?php echo esc_html( $mankai_uid ? __( 'Start a session from this inquiry', 'mankai-crm' ) : __( 'Creates their account and a session', 'mankai-crm' ) ); ?></span>
					</span>
					<span class="ccd-row__go"><?php mankai_mobile_print_icon( 'chevron-right', 14 ); ?></span>
				</a>
			</div>
		</section>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $mankai_person['money'] ) : ?>
		<section class="ccd-section">
			<h3 class="ccd-section__heading"><?php esc_html_e( 'Money', 'mankai-crm' ); ?></h3>
			<div class="ccd-list">
				<div class="ccd-row">
					<span class="ccd-row__icon ccd-row__icon--<?php echo 'due' === $mankai_person['money']['state'] ? 'amber' : 'green'; ?>"><?php mankai_mobile_print_icon( 'dollar', 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title"><?php echo esc_html( $mankai_person['money']['label'] ); ?></span>
						<?php if ( '' !== $mankai_person['money']['sub'] ) : ?>
						<span class="ccd-row__meta"><?php echo esc_html( $mankai_person['money']['sub'] ); ?></span>
						<?php endif; ?>
					</span>
				</div>
			</div>
		</section>
		<?php endif; ?>

		<?php if ( $mankai_show_sessions && $mankai_uid ) : ?>
		<section class="ccd-section ccd-section--flush">
			<h3 class="ccd-section__heading">
				<?php esc_html_e( 'Sessions', 'mankai-crm' ); ?>
				<?php if ( $mankai_person['sessions'] ) : ?>
				<span class="ccd-section__count"><?php echo esc_html( (string) count( $mankai_person['sessions'] ) ); ?></span>
				<?php endif; ?>
			</h3>
			<?php if ( $mankai_person['sessions'] ) : ?>
			<div class="cpm-dash-row-list" role="list">
				<?php foreach ( array_slice( $mankai_person['sessions'], 0, 20 ) as $mankai_session_row ) : ?>
				<div class="cpm-ev-card" role="listitem">
					<a href="<?php echo esc_url( $mankai_session_row['url'] ); ?>" class="cpm-ev-card__link">
						<?php if ( '' !== $mankai_session_row['month'] && '' !== $mankai_session_row['day'] ) : ?>
						<div class="cpm-ev-card__date-badge">
							<span class="cpm-ev-card__month"><?php echo esc_html( $mankai_session_row['month'] ); ?></span>
							<span class="cpm-ev-card__day"><?php echo esc_html( $mankai_session_row['day'] ); ?></span>
						</div>
						<?php endif; ?>
						<div class="cpm-ev-card__body">
							<span class="cpm-ev-card__title"><?php echo esc_html( $mankai_session_row['title'] ); ?></span>
							<span class="cpm-ev-card__meta"><?php echo esc_html( $mankai_session_row['status'] ); ?></span>
						</div>
						<?php if ( '' !== $mankai_session_row['time'] ) : ?>
						<div class="cpm-ev-card__right">
							<span class="cpm-ev-card__time"><?php echo esc_html( $mankai_session_row['time'] ); ?></span>
						</div>
						<?php endif; ?>
					</a>
				</div>
				<?php endforeach; ?>
			</div>
				<?php if ( count( $mankai_person['sessions'] ) > 20 ) : ?>
					<?php
					/* translators: %d: how many of the client's sessions are listed */
					$mankai_more_hint = sprintf( __( 'Showing the first %d sessions.', 'mankai-crm' ), 20 );
					?>
			<p class="ccd-hint"><?php echo esc_html( $mankai_more_hint ); ?></p>
				<?php endif; ?>
			<?php else : ?>
			<div class="ccd-list">
				<button type="button" class="ccd-row ccd-row--link" data-sheet-target="cpm-sheet-new-session">
					<span class="ccd-row__icon ccd-row__icon--gray"><?php mankai_mobile_print_icon( 'calendar', 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title"><?php esc_html_e( 'No sessions yet', 'mankai-crm' ); ?></span>
						<span class="ccd-row__meta"><?php esc_html_e( 'Tap to start the first one', 'mankai-crm' ); ?></span>
					</span>
					<span class="ccd-row__go"><?php mankai_mobile_print_icon( 'chevron-right', 14 ); ?></span>
				</button>
			</div>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<section class="ccd-section">
			<h3 class="ccd-section__heading">
				<?php esc_html_e( 'Notes', 'mankai-crm' ); ?>
				<?php if ( '' !== $mankai_person['notes'] ) : ?>
				<button type="button" class="ccd-section__action" data-sheet-target="cpm-sheet-add-note"><?php esc_html_e( 'Edit', 'mankai-crm' ); ?></button>
				<?php endif; ?>
			</h3>
			<?php if ( '' !== $mankai_person['notes'] ) : ?>
			<div class="ccd-note"><?php echo esc_html( $mankai_person['notes'] ); ?></div>
			<?php else : ?>
			<div class="ccd-list">
				<button type="button" class="ccd-row ccd-row--link" data-sheet-target="cpm-sheet-add-note">
					<span class="ccd-row__icon"><?php mankai_mobile_print_icon( 'edit-3', 16 ); ?></span>
					<span class="ccd-row__info">
						<span class="ccd-row__title"><?php esc_html_e( 'Add a note', 'mankai-crm' ); ?></span>
						<span class="ccd-row__meta"><?php esc_html_e( 'Only your studio sees notes', 'mankai-crm' ); ?></span>
					</span>
					<span class="ccd-row__go"><?php mankai_mobile_print_icon( 'chevron-right', 14 ); ?></span>
				</button>
			</div>
			<?php endif; ?>
		</section>

	</div>

	<?php
	mankai_mobile_sheet(
		'cpm-sheet-client-actions',
		$mankai_is_lead ? __( 'Lead actions', 'mankai-crm' ) : __( 'Client actions', 'mankai-crm' ),
		static function () use ( $mankai_person ) {
			mankai_mobile_partial( 'shared/action-grid', array( 'grid_actions' => $mankai_person['grid_actions'] ) );
		}
	);

	if ( $mankai_show_sessions && $mankai_uid ) {
		$mankai_cd_return = $mankai_use_portal ? mankai_admin_portal_url(
			'users',
			array(
				'cp_user_id' => $mankai_uid,
				'cp_surface' => 'mobile',
			)
		) : '';
		mankai_mobile_sheet(
			'cpm-sheet-new-session',
			__( 'New session', 'mankai-crm' ),
			static function () use ( $mankai_cd_return, $mankai_uid ) {
				mankai_mobile_partial(
					'shared/sheet-new-session',
					array(
						'return_url'          => $mankai_cd_return,
						'sheet_id'            => 'cpm-sheet-new-session',
						'preselect_client_id' => $mankai_uid,
					)
				);
			}
		);
	}

	mankai_mobile_sheet(
		'cpm-sheet-add-note',
		__( 'Internal notes', 'mankai-crm' ),
		static function () use ( $mankai_person ) {
			mankai_mobile_partial(
				'shared/sheet-add-note',
				array(
					'entity_id'     => $mankai_person['notes_id'],
					'entity_type'   => $mankai_person['notes_entity'],
					'current_notes' => $mankai_person['notes'],
					'sheet_id'      => 'cpm-sheet-add-note',
				)
			);
		}
	);

	mankai_mobile_sheet(
		'cpm-sheet-edit-person',
		__( 'Edit details', 'mankai-crm' ),
		static function () use ( $mankai_person ) {
			mankai_mobile_partial( 'clients/sheet-edit', array( 'person' => $mankai_person ) );
		}
	);

	if ( $mankai_has_lead ) {
		mankai_mobile_sheet(
			'cpm-sheet-lead-status',
			__( 'Lead status', 'mankai-crm' ),
			static function () use ( $mankai_person ) {
				mankai_mobile_partial( 'clients/sheet-lead-status', array( 'person' => $mankai_person ) );
			}
		);
	}
	?>
</div>
