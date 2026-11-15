<?php
/**
 * Contact form shortcode shell.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Group_Control_Typography;

if ( ! class_exists( 'Mankai_Elementor_Widget_Base' ) ) {
	return;
}

/**
 * CRM [mankai_crm_contact_form] wrapper. Not Elementor Pro Form.
 */
class Mankai_Elementor_Widget_Contact_Form extends Mankai_Elementor_Widget_Base {

	/**
	 * Returns the mankai-contact-form widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-contact-form';
	}

	/**
	 * Returns the translated Contact Form panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Contact Form', 'mankai-crm' );
	}

	/**
	 * Returns the horizontal form icon for the Elementor panel.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	/**
	 * Returns the search words Elementor matches for this widget.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords() {
		return array( 'contact', 'form', 'inquiry', 'write', 'mankai' );
	}

	/**
	 * Layout only — no field builder.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->register_form_layout_controls();

		/*
		 * Field hooks. The CRM prints `.cp-cf-label`, `.cp-cf-input`,
		 * `.cp-cf-select`, `.cp-cf-textarea`, `.cp-cf-field`, `.cp-cf-submit`,
		 * `.cp-cf-error` and `.cp-cf-success` — the `.cp-cf__*` BEM spellings
		 * these selectors used to carry match nothing in the markup, so three
		 * of the four controls below did nothing at all until now. The bare
		 * element forms stay alongside so a saved page keeps its value.
		 */
		$fields = '{{WRAPPER}} .cp-cf-input, {{WRAPPER}} .cp-cf-select, {{WRAPPER}} .cp-cf-textarea,'
			. ' {{WRAPPER}} .cp-cf input, {{WRAPPER}} .cp-cf select, {{WRAPPER}} .cp-cf textarea';
		$focus  = '{{WRAPPER}} .cp-cf-input:focus, {{WRAPPER}} .cp-cf-select:focus, {{WRAPPER}} .cp-cf-textarea:focus,'
			. ' {{WRAPPER}} .cp-cf input:focus, {{WRAPPER}} .cp-cf select:focus, {{WRAPPER}} .cp-cf textarea:focus';
		$place  = '{{WRAPPER}} .cp-cf-input::placeholder, {{WRAPPER}} .cp-cf-textarea::placeholder,'
			. ' {{WRAPPER}} .cp-cf input::placeholder, {{WRAPPER}} .cp-cf textarea::placeholder';
		$labels = '{{WRAPPER}} .cp-cf-label, {{WRAPPER}} .cp-cf label';
		$submit = '{{WRAPPER}} .cp-cf-submit, {{WRAPPER}} .cp-cf button[type="submit"]';

		$this->register_form_field_controls( $fields, $focus, $place );
		$this->register_form_label_controls( $labels );
		$this->register_form_button_controls( $submit );
		$this->register_form_message_controls();

		parent::register_controls();
	}

	/**
	 * Registers the Layout section: maximum width and alignment of the form.
	 *
	 * @return void
	 */
	private function register_form_layout_controls() {
		$this->start_controls_section(
			'form_shell',
			array(
				'label' => esc_html__( 'Layout', 'mankai-crm' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'form_max_width',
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
				'selectors'  => array(
					'{{WRAPPER}} .mk-el-form' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'form_align',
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

		$this->end_controls_section();
	}

	/**
	 * Registers the Fields section: look of the inputs, spacing between them and the focus state.
	 *
	 * @param string $fields Selector for the inputs, selects and textareas.
	 * @param string $focus  Selector for the same elements while focused.
	 * @param string $place  Selector for the placeholder text.
	 * @return void
	 */
	private function register_form_field_controls( $fields, $focus, $place ) {
		$this->mk_style_section( 'style_fields', esc_html__( 'Fields', 'mankai-crm' ) );

		$this->mk_typography( 'field', $fields );

		$this->mk_color( 'field_text_color', esc_html__( 'Text color', 'mankai-crm' ), $fields );

		$this->add_control(
			'field_background',
			array(
				'label'     => esc_html__( 'Field Background', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( $fields => 'background-color: {{VALUE}};' ),
			)
		);

		$this->mk_color( 'field_placeholder_color', esc_html__( 'Placeholder color', 'mankai-crm' ), $place );

		$this->add_control(
			'field_border_color',
			array(
				'label'     => esc_html__( 'Field Border Color', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( $fields => 'border-color: {{VALUE}};' ),
			)
		);

		$this->mk_slider(
			'field_border_width',
			esc_html__( 'Border width', 'mankai-crm' ),
			$fields,
			'border-width: {{SIZE}}{{UNIT}}; border-style: solid;',
			array( 'px' ),
			array(
				'px' => array(
					'min' => 0,
					'max' => 8,
				),
			)
		);

		$this->add_control(
			'field_border_radius',
			array(
				'label'      => esc_html__( 'Field Border Radius', 'mankai-crm' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 24,
					),
				),
				'selectors'  => array( $fields => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->mk_dimensions( 'field_padding', $fields, 'padding', esc_html__( 'Field padding', 'mankai-crm' ) );

		$this->add_responsive_control(
			'field_spacing',
			array(
				'label'      => esc_html__( 'Spacing Between Fields', 'mankai-crm' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .cp-cf-field, ' . $fields => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->mk_slider(
			'field_row_gap',
			esc_html__( 'Row gap', 'mankai-crm' ),
			'{{WRAPPER}} .cp-cf-grid, {{WRAPPER}} .cp-cf form',
			'gap: {{SIZE}}{{UNIT}};'
		);

		$this->register_form_field_focus_controls( $focus );

		$this->end_controls_section();
	}

	/**
	 * Registers the focus heading and the three focus colour controls of the Fields section.
	 *
	 * @param string $focus Selector for the inputs, selects and textareas while focused.
	 * @return void
	 */
	private function register_form_field_focus_controls( $focus ) {
		$this->add_control(
			'field_focus_heading',
			array(
				'label'     => esc_html__( 'Focus', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->mk_color( 'field_focus_border', esc_html__( 'Focus border color', 'mankai-crm' ), $focus, 'border-color' );
		$this->mk_color( 'field_focus_background', esc_html__( 'Focus background', 'mankai-crm' ), $focus, 'background-color' );
		$this->mk_color( 'field_focus_text', esc_html__( 'Focus text color', 'mankai-crm' ), $focus );
	}

	/**
	 * Registers the Labels section: label typography, colour and spacing.
	 *
	 * @param string $labels Selector for the field labels.
	 * @return void
	 */
	private function register_form_label_controls( $labels ) {
		$this->mk_style_section( 'style_labels', esc_html__( 'Labels', 'mankai-crm' ) );

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'label'    => esc_html__( 'Label', 'mankai-crm' ),
				'selector' => $labels,
			)
		);

		$this->add_control(
			'label_color',
			array(
				'label'     => esc_html__( 'Label Color', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( $labels => 'color: {{VALUE}};' ),
			)
		);

		$this->mk_color( 'label_required_color', esc_html__( 'Required mark color', 'mankai-crm' ), '{{WRAPPER}} .cp-cf-req' );

		$this->mk_slider( 'label_spacing', esc_html__( 'Space below label', 'mankai-crm' ), $labels, 'margin-bottom: {{SIZE}}{{UNIT}};' );

		$this->end_controls_section();
	}

	/**
	 * Registers the Button section: typography, normal and hover colours, border, radius, padding and width.
	 *
	 * @param string $submit Selector for the submit button.
	 * @return void
	 */
	private function register_form_button_controls( $submit ) {
		$this->mk_style_section( 'style_button', esc_html__( 'Button', 'mankai-crm' ) );

		$this->mk_typography( 'button', $submit );

		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab( 'button_tab_normal', array( 'label' => esc_html__( 'Normal', 'mankai-crm' ) ) );

		$this->add_control(
			'button_color',
			array(
				'label'     => esc_html__( 'Button Color', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( $submit => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'button_background',
			array(
				'label'     => esc_html__( 'Button Background', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( $submit => 'background-color: {{VALUE}}; border-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab( 'button_tab_hover', array( 'label' => esc_html__( 'Hover', 'mankai-crm' ) ) );

		$this->mk_color( 'button_color_hover', esc_html__( 'Button Color', 'mankai-crm' ), $submit . ':hover' );
		$this->mk_color( 'button_background_hover', esc_html__( 'Button Background', 'mankai-crm' ), $submit . ':hover', 'background-color' );
		$this->mk_color( 'button_border_hover', esc_html__( 'Border Color', 'mankai-crm' ), $submit . ':hover', 'border-color' );

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->mk_border( 'button', $submit );

		$this->add_control(
			'button_radius',
			array(
				'label'      => esc_html__( 'Button Radius', 'mankai-crm' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors'  => array( $submit => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->mk_dimensions( 'button_padding', $submit, 'padding' );

		$this->add_responsive_control(
			'button_width',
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

		$this->end_controls_section();
	}

	/**
	 * Registers the Messages section: error and success message styling.
	 *
	 * @return void
	 */
	private function register_form_message_controls() {
		$this->mk_style_section( 'style_messages', esc_html__( 'Messages', 'mankai-crm' ) );

		$this->mk_typography( 'error', '{{WRAPPER}} .cp-cf-error' );
		$this->mk_color( 'error_color', esc_html__( 'Error color', 'mankai-crm' ), '{{WRAPPER}} .cp-cf-error' );
		$this->mk_background( 'error', '{{WRAPPER}} .cp-cf-error', esc_html__( 'Error background', 'mankai-crm' ) );
		$this->mk_radius( 'error_radius', '{{WRAPPER}} .cp-cf-error', esc_html__( 'Error radius', 'mankai-crm' ) );
		$this->mk_dimensions( 'error_padding', '{{WRAPPER}} .cp-cf-error', 'padding', esc_html__( 'Error padding', 'mankai-crm' ) );

		$this->add_control(
			'success_heading',
			array(
				'label'     => esc_html__( 'Success', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->mk_typography( 'success', '{{WRAPPER}} .cp-cf-success' );
		$this->mk_color( 'success_color', esc_html__( 'Success color', 'mankai-crm' ), '{{WRAPPER}} .cp-cf-success' );
		$this->mk_background( 'success', '{{WRAPPER}} .cp-cf-success', esc_html__( 'Success background', 'mankai-crm' ) );
		$this->mk_radius( 'success_radius', '{{WRAPPER}} .cp-cf-success', esc_html__( 'Success radius', 'mankai-crm' ) );

		$this->end_controls_section();
	}

	/**
	 * Prints the CRM contact form inside the widget wrapper.
	 *
	 * @return void
	 */
	protected function render() {
		if ( ! function_exists( 'mankai_website_render_contact_form' ) ) {
			return;
		}

		if ( function_exists( 'mankai_fb_enqueue_portal_css_for_public_forms' ) ) {
			mankai_fb_enqueue_portal_css_for_public_forms( true );
		}

		$this->render_open();
		echo '<div class="mk-el-form">';
		mankai_elementor_print_html( mankai_website_render_contact_form( array() ) );
		echo '</div>';
		$this->render_close();
	}
}
