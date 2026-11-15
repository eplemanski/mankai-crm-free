<?php
/**
 * Studio identity widget.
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
 * Reads mankai_canvas_identity. Empty data prints nothing.
 */
class Mankai_Elementor_Widget_Identity extends Mankai_Elementor_Widget_Base {

	/**
	 * Returns the identity widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-identity';
	}

	/**
	 * Returns the translated identity panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Identity', 'mankai-crm' );
	}

	/**
	 * Returns the Elementor icon class for the identity widget.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-info-circle';
	}

	/**
	 * Registers the Elementor controls for the identity widget.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'content',
			array(
				'label' => esc_html__( 'Identity', 'mankai-crm' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$toggles = array(
			'show_name'    => esc_html__( 'Show name', 'mankai-crm' ),
			'show_address' => esc_html__( 'Show address', 'mankai-crm' ),
			'show_hours'   => esc_html__( 'Show hours', 'mankai-crm' ),
			'show_phone'   => esc_html__( 'Show phone', 'mankai-crm' ),
			'show_email'   => esc_html__( 'Show email', 'mankai-crm' ),
		);
		foreach ( $toggles as $key => $label ) {
			$this->add_control(
				$key,
				array(
					'label'        => $label,
					'type'         => \Elementor\Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'default'      => 'yes',
				)
			);
		}

		/*
		 * Audit A2-14. The renderer gates the social row on
		 * 'yes' === $settings['show_social'] but nothing registered the key, so
		 * the row could never be turned on. Default stays off, matching the
		 * current behaviour of an unset value.
		 */
		$this->add_control(
			'show_social',
			array(
				'label'        => esc_html__( 'Show social links', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
		$this->end_controls_section();

		$this->register_style_controls();

		// Audit A2-15: the base class registers the Motion section, and its
		// settings are read back by motion_wrapper_attrs() at render time. Without
		// this call the panel never appeared and the read always came back empty.
		parent::register_controls();
	}

	/**
	 * Every text part, the block surface and the social row.
	 *
	 * @return void
	 */
	protected function register_style_controls() {
		$block  = '{{WRAPPER}} .mk-identity';
		$labels = '{{WRAPPER}} .mk-identity__place-label, {{WRAPPER}} .mk-identity__channel-label';
		$values = '{{WRAPPER}} .mk-identity__channel-value, {{WRAPPER}} .mk-identity__address,'
			. ' {{WRAPPER}} .mk-identity__hours, {{WRAPPER}} .mk-identity__phone, {{WRAPPER}} .mk-identity__email';
		$links  = '{{WRAPPER}} .mk-identity a';

		$this->mk_style_section( 'id_style_block', esc_html__( 'Block', 'mankai-crm' ) );
		$this->mk_surface( 'id_block', $block . ', {{WRAPPER}} .mk-identity__card' );
		$this->mk_align( 'id_block_align', esc_html__( 'Alignment', 'mankai-crm' ), $block );
		$this->mk_slider( 'id_block_gap', esc_html__( 'Gap', 'mankai-crm' ), $block, 'gap: {{SIZE}}{{UNIT}};' );
		$this->mk_end_section();

		$this->mk_style_section( 'id_style_name', esc_html__( 'Studio name', 'mankai-crm' ) );
		$this->mk_text( 'id_name', '{{WRAPPER}} .mk-identity__name' );
		$this->mk_end_section();

		$this->mk_style_section( 'id_style_lede', esc_html__( 'Lede', 'mankai-crm' ) );
		$this->mk_text( 'id_lede', '{{WRAPPER}} .mk-identity__lede' );
		$this->mk_end_section();

		$this->mk_style_section( 'id_style_labels', esc_html__( 'Field labels', 'mankai-crm' ) );
		$this->mk_text( 'id_label', $labels );
		$this->mk_end_section();

		$this->mk_style_section( 'id_style_values', esc_html__( 'Field values', 'mankai-crm' ) );
		$this->mk_typography( 'id_value', $values );
		$this->mk_color( 'id_value_color', esc_html__( 'Color', 'mankai-crm' ), $values );
		$this->mk_slider(
			'id_row_gap',
			esc_html__( 'Row spacing', 'mankai-crm' ),
			'{{WRAPPER}} .mk-identity__channel',
			'margin-bottom: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();

		$this->mk_style_section( 'id_style_links', esc_html__( 'Links', 'mankai-crm' ) );
		$this->mk_link( 'id_link', $links );
		$this->mk_end_section();

		$this->mk_style_section(
			'id_style_social',
			esc_html__( 'Social', 'mankai-crm' ),
			array( 'condition' => array( 'show_social' => 'yes' ) )
		);
		$this->mk_typography( 'id_social', '{{WRAPPER}} .mk-identity__social-text' );
		$this->mk_color( 'id_social_color', esc_html__( 'Color', 'mankai-crm' ), '{{WRAPPER}} .mk-identity__social-link' );
		$this->mk_color(
			'id_social_color_hover',
			esc_html__( 'Hover color', 'mankai-crm' ),
			'{{WRAPPER}} .mk-identity__social-link:hover'
		);
		$this->mk_slider(
			'id_social_icon_size',
			esc_html__( 'Icon size', 'mankai-crm' ),
			'{{WRAPPER}} .mk-identity__social-icon',
			'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
			array( 'px', 'em' ),
			array(
				'px' => array(
					'min' => 10,
					'max' => 64,
				),
				'em' => array(
					'min'  => 0.5,
					'max'  => 4,
					'step' => 0.1,
				),
			)
		);
		$this->mk_slider(
			'id_social_gap',
			esc_html__( 'Gap', 'mankai-crm' ),
			'{{WRAPPER}} .mk-identity__social',
			'gap: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();
	}

	/**
	 * Prints the studio identity fields the settings leave on.
	 *
	 * @return void
	 */
	protected function render() {
		if ( ! function_exists( 'mankai_website_render_identity' ) ) {
			return;
		}

		$settings = $this->get_settings_for_display();
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$map    = array(
			'show_name'    => 'studio_name',
			'show_address' => 'address',
			'show_hours'   => 'hours',
			'show_phone'   => 'phone',
			'show_email'   => 'email',
		);
		$fields = array();
		foreach ( $map as $toggle => $key ) {
			if ( ! empty( $settings[ $toggle ] ) && 'yes' === $settings[ $toggle ] ) {
				$fields[] = $key;
			}
		}

		$show_social = ! empty( $settings['show_social'] ) && 'yes' === $settings['show_social'];
		if ( $show_social ) {
			$fields = array_merge(
				$fields,
				array( 'social_instagram', 'social_facebook', 'social_pinterest', 'social_tiktok' )
			);
		}

		$this->render_open();
		mankai_elementor_print_html(
			mankai_website_render_identity(
				array(
					'fields'      => $fields,
					'layout'      => 'stack',
					'show_social' => $show_social,
				)
			)
		);
		$this->render_close();
	}
}
