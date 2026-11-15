<?php
/**
 * Gift card purchase shortcode shell.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Mankai_Elementor_Widget_Base' ) ) {
	return;
}

/**
 * CRM [mankai_gift_card] wrapper. Not Elementor Pro Form.
 */
class Mankai_Elementor_Widget_Gift_Card extends Mankai_Elementor_Widget_Base {

	/**
	 * Returns the gift card widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-gift-card';
	}

	/**
	 * Returns the translated gift card panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Gift Card', 'mankai-crm' );
	}

	/**
	 * Returns the Elementor icon class for the gift card widget.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-price-tag';
	}

	/**
	 * Returns the search keywords for the gift card widget.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords() {
		return array( 'gift', 'card', 'voucher', 'present', 'mankai' );
	}

	/**
	 * Layout and look only — the fields, the amounts, the validation and the
	 * payment stay entirely the CRM's.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$fields = '{{WRAPPER}} .cp-gc-field input, {{WRAPPER}} .cp-gc-field select, {{WRAPPER}} .cp-gc-field textarea';
		$focus  = '{{WRAPPER}} .cp-gc-field input:focus, {{WRAPPER}} .cp-gc-field select:focus, {{WRAPPER}} .cp-gc-field textarea:focus';
		$place  = '{{WRAPPER}} .cp-gc-field input::placeholder, {{WRAPPER}} .cp-gc-field textarea::placeholder';
		$labels = '{{WRAPPER}} .cp-gc-field label';
		$preset = '{{WRAPPER}} .cp-gc-preset';
		$submit = '{{WRAPPER}} .cp-gc-stripe-btn';

		$this->register_gift_layout_controls();
		$this->register_gift_head_controls();
		$this->register_gift_label_controls( $labels );
		$this->register_gift_field_controls( $fields, $focus, $place );
		$this->register_gift_preset_controls( $preset );
		$this->register_gift_button_controls( $submit );
		$this->register_gift_message_controls();

		// Audit A2-15: the base class registers the Motion section, and its
		// settings are read back by motion_wrapper_attrs() at render time. Without
		// this call the panel never appeared and the read always came back empty.
		parent::register_controls();
	}

	/**
	 * Registers the Layout style section: maximum width, alignment, shell surface and spacing.
	 *
	 * @return void
	 */
	private function register_gift_layout_controls() {
		$this->mk_style_section( 'gc_style_layout', esc_html__( 'Layout', 'mankai-crm' ) );

		$this->add_responsive_control(
			'gc_max_width',
			array(
				'label'      => esc_html__( 'Max width', 'mankai-crm' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 280,
						'max' => 1200,
					),
					'%'  => array(
						'min' => 50,
						'max' => 100,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .mk-el-form' => 'max-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'gc_align',
			array(
				'label'        => esc_html__( 'Alignment', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::CHOOSE,
				'options'      => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'mankai-crm' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'mankai-crm' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'mankai-crm' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'      => 'left',
				'prefix_class' => 'mk-el-form-align-',
			)
		);

		$this->mk_surface( 'gc_shell', '{{WRAPPER}} .cp-gc-purchase' );
		$this->mk_slider(
			'gc_row_gap',
			esc_html__( 'Row gap', 'mankai-crm' ),
			'{{WRAPPER}} .cp-gc-row, {{WRAPPER}} .cp-gc-body',
			'gap: {{SIZE}}{{UNIT}};'
		);
		$this->mk_slider(
			'gc_field_spacing',
			esc_html__( 'Spacing between fields', 'mankai-crm' ),
			'{{WRAPPER}} .cp-gc-field',
			'margin-bottom: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the Header style section.
	 *
	 * @return void
	 */
	private function register_gift_head_controls() {
		$this->mk_style_section( 'gc_style_head', esc_html__( 'Header', 'mankai-crm' ) );
		$this->mk_text( 'gc_head', '{{WRAPPER}} .cp-gc-header' );
		$this->mk_end_section();
	}

	/**
	 * Registers the Labels style section: label and hint typography and colour.
	 *
	 * @param string $labels Selector for the field labels.
	 * @return void
	 */
	private function register_gift_label_controls( $labels ) {
		$this->mk_style_section( 'gc_style_labels', esc_html__( 'Labels', 'mankai-crm' ) );
		$this->mk_typography( 'gc_label', $labels );
		$this->mk_color( 'gc_label_color', esc_html__( 'Color', 'mankai-crm' ), $labels );
		$this->mk_typography( 'gc_hint', '{{WRAPPER}} .cp-gc-field__hint', esc_html__( 'Hint typography', 'mankai-crm' ) );
		$this->mk_color( 'gc_hint_color', esc_html__( 'Hint color', 'mankai-crm' ), '{{WRAPPER}} .cp-gc-field__hint' );
		$this->mk_end_section();
	}

	/**
	 * Registers the Fields style section: typography, colours, radius, padding and focus border.
	 *
	 * @param string $fields Selector for the inputs, selects and textareas.
	 * @param string $focus  Selector for the same elements while focused.
	 * @param string $place  Selector for the placeholder text.
	 * @return void
	 */
	private function register_gift_field_controls( $fields, $focus, $place ) {
		$this->mk_style_section( 'gc_style_fields', esc_html__( 'Fields', 'mankai-crm' ) );
		$this->mk_typography( 'gc_field', $fields );
		$this->mk_color( 'gc_field_color', esc_html__( 'Text color', 'mankai-crm' ), $fields );
		$this->mk_color( 'gc_field_background', esc_html__( 'Background', 'mankai-crm' ), $fields, 'background-color' );
		$this->mk_color( 'gc_field_placeholder', esc_html__( 'Placeholder color', 'mankai-crm' ), $place );
		$this->mk_color( 'gc_field_border_color', esc_html__( 'Border color', 'mankai-crm' ), $fields, 'border-color' );
		$this->mk_radius( 'gc_field_radius', $fields );
		$this->mk_dimensions( 'gc_field_padding', $fields, 'padding' );
		$this->mk_color( 'gc_field_focus_border', esc_html__( 'Focus border color', 'mankai-crm' ), $focus, 'border-color' );
		$this->mk_end_section();
	}

	/**
	 * Registers the Amount buttons style section, including the selected state.
	 *
	 * @param string $preset Selector for an amount preset button.
	 * @return void
	 */
	private function register_gift_preset_controls( $preset ) {
		$this->mk_style_section( 'gc_style_presets', esc_html__( 'Amount buttons', 'mankai-crm' ) );
		$this->mk_typography( 'gc_preset', $preset );
		$this->mk_color( 'gc_preset_color', esc_html__( 'Color', 'mankai-crm' ), $preset );
		$this->mk_color( 'gc_preset_background', esc_html__( 'Background', 'mankai-crm' ), $preset, 'background-color' );
		$this->mk_border( 'gc_preset', $preset );
		$this->mk_radius( 'gc_preset_radius', $preset );
		$this->mk_dimensions( 'gc_preset_padding', $preset, 'padding' );
		$this->mk_slider(
			'gc_preset_gap',
			esc_html__( 'Gap', 'mankai-crm' ),
			'{{WRAPPER}} .cp-gc-presets',
			'gap: {{SIZE}}{{UNIT}};'
		);
		$this->mk_color(
			'gc_preset_active_color',
			esc_html__( 'Selected color', 'mankai-crm' ),
			$preset . '.is-active, ' . $preset . '[aria-pressed="true"]'
		);
		$this->mk_color(
			'gc_preset_active_background',
			esc_html__( 'Selected background', 'mankai-crm' ),
			$preset . '.is-active, ' . $preset . '[aria-pressed="true"]',
			'background-color'
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the Button style section: typography, normal and hover colours, border, radius, padding and width.
	 *
	 * @param string $submit Selector for the purchase button.
	 * @return void
	 */
	private function register_gift_button_controls( $submit ) {
		$this->mk_style_section( 'gc_style_button', esc_html__( 'Button', 'mankai-crm' ) );
		$this->mk_typography( 'gc_button', $submit );
		$this->start_controls_tabs( 'gc_button_tabs' );
		$this->start_controls_tab( 'gc_button_tab_normal', array( 'label' => esc_html__( 'Normal', 'mankai-crm' ) ) );
		$this->mk_color( 'gc_button_color', esc_html__( 'Color', 'mankai-crm' ), $submit );
		$this->mk_color( 'gc_button_background', esc_html__( 'Background', 'mankai-crm' ), $submit, 'background-color' );
		$this->end_controls_tab();
		$this->start_controls_tab( 'gc_button_tab_hover', array( 'label' => esc_html__( 'Hover', 'mankai-crm' ) ) );
		$this->mk_color( 'gc_button_color_hover', esc_html__( 'Color', 'mankai-crm' ), $submit . ':hover' );
		$this->mk_color( 'gc_button_background_hover', esc_html__( 'Background', 'mankai-crm' ), $submit . ':hover', 'background-color' );
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->mk_border( 'gc_button', $submit );
		$this->mk_radius( 'gc_button_radius', $submit );
		$this->mk_dimensions( 'gc_button_padding', $submit, 'padding' );
		$this->add_responsive_control(
			'gc_button_width',
			array(
				'label'     => esc_html__( 'Button width', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => array(
					''     => esc_html__( 'Default', 'mankai-crm' ),
					'auto' => esc_html__( 'Fit content', 'mankai-crm' ),
					'100%' => esc_html__( 'Full width', 'mankai-crm' ),
				),
				'selectors' => array( $submit => 'width: {{VALUE}};' ),
			)
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the Messages style section: message box and error colours.
	 *
	 * @return void
	 */
	private function register_gift_message_controls() {
		$this->mk_style_section( 'gc_style_messages', esc_html__( 'Messages', 'mankai-crm' ) );
		$this->mk_typography( 'gc_msg', '{{WRAPPER}} .cp-gc-msg' );
		$this->mk_color( 'gc_msg_color', esc_html__( 'Color', 'mankai-crm' ), '{{WRAPPER}} .cp-gc-msg' );
		$this->mk_background( 'gc_msg', '{{WRAPPER}} .cp-gc-msg' );
		$this->mk_radius( 'gc_msg_radius', '{{WRAPPER}} .cp-gc-msg' );
		$this->mk_dimensions( 'gc_msg_padding', '{{WRAPPER}} .cp-gc-msg', 'padding' );
		$this->mk_color( 'gc_error_color', esc_html__( 'Error color', 'mankai-crm' ), '{{WRAPPER}} .cp-gc-msg--err' );
		$this->mk_color(
			'gc_error_background',
			esc_html__( 'Error background', 'mankai-crm' ),
			'{{WRAPPER}} .cp-gc-msg--err',
			'background-color'
		);
		$this->mk_end_section();
	}

	/**
	 * Prints the gift card purchase form.
	 *
	 * @return void
	 */
	protected function render() {
		if ( ! function_exists( 'mankai_website_render_gift_card' ) ) {
			return;
		}

		if ( function_exists( 'mankai_gc_purchase_enqueue_portal_css' ) ) {
			mankai_gc_purchase_enqueue_portal_css();
		}

		$this->render_open();
		echo '<div class="mk-el-form">';
		echo mankai_website_render_gift_card( array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer returns escaped HTML.
		echo '</div>';
		$this->render_close();
	}
}
