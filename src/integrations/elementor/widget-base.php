<?php
/**
 * Shared Elementor widget base, motion controls and style-control kit.
 *
 * Load only from mankai_elementor_register_widgets() after Widget_Base exists.
 * Attachment image helpers live in website/render/media.php.
 *
 * The CRM owns the data and the form logic; the page editor owns every visual
 * decision. Concrete widgets therefore declare a Style tab per visual part out
 * of the mk_* helpers below. Every one of them registers its control WITHOUT a
 * default, so an untouched widget emits no inline CSS at all and renders
 * exactly the plugin's stock look — a control only writes CSS once the studio
 * moves it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
	return;
}

/**
 * Shared Mankai widget: Mankai category, widget CSS, motion wrap.
 */
class Mankai_Elementor_Widget_Base extends \Elementor\Widget_Base {

	/**
	 * Unique hyphen slug. Concrete widgets must override.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-widget';
	}

	/**
	 * Panel title. Concrete widgets must override.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Mankai', 'mankai-crm' );
	}

	/**
	 * Panel icon (eicon-*). Category icon stays fa fa-plug.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-plug';
	}

	/**
	 * Returns the Mankai widget category slug.
	 *
	 * @return array<int,string>
	 */
	public function get_categories() {
		return array( 'mankai' );
	}

	/**
	 * Returns the website widget and motion stylesheet handles.
	 *
	 * @return array<int,string>
	 */
	public function get_style_depends() {
		return array( 'mankai-website-widgets', 'mankai-website-motion' );
	}

	/**
	 * Shared Intersection Observer handle.
	 *
	 * @return array<int,string>
	 */
	public function get_script_depends() {
		return array( 'mankai-website-motion' );
	}

	/**
	 * Registers the shared motion controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->register_motion_controls();
	}

	/**
	 * Entrance select + delay. Settings are read via get_settings_for_display().
	 *
	 * @return void
	 */
	protected function register_motion_controls() {
		$this->start_controls_section(
			'mk_motion',
			array(
				'label' => esc_html__( 'Motion', 'mankai-crm' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'mk_entrance',
			array(
				'label'   => esc_html__( 'Entrance', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'none'        => esc_html__( 'None', 'mankai-crm' ),
					'fade-up'     => esc_html__( 'Fade up', 'mankai-crm' ),
					'fade-in'     => esc_html__( 'Fade in', 'mankai-crm' ),
					'slide-left'  => esc_html__( 'Slide left', 'mankai-crm' ),
					'slide-right' => esc_html__( 'Slide right', 'mankai-crm' ),
				),
				'default' => 'none',
			)
		);

		$this->add_control(
			'mk_entrance_delay',
			array(
				'label'   => esc_html__( 'Entrance delay (ms)', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 800,
				'step'    => 50,
				'default' => 0,
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Data attributes for the shared Intersection Observer.
	 *
	 * @return array<string,string>
	 */
	protected function motion_wrapper_attrs() {
		$settings = $this->get_settings_for_display();
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$entrance = isset( $settings['mk_entrance'] ) ? (string) $settings['mk_entrance'] : 'none';
		$delay    = isset( $settings['mk_entrance_delay'] ) ? absint( $settings['mk_entrance_delay'] ) : 0;
		if ( $delay > 800 ) {
			$delay = 800;
		}

		$allowed = array( 'fade-up', 'fade-in', 'slide-left', 'slide-right' );
		if ( ! in_array( $entrance, $allowed, true ) ) {
			return array();
		}

		$attrs = array(
			'data-mk-inview'   => '1',
			'data-mk-entrance' => $entrance,
		);
		if ( $delay > 0 ) {
			$attrs['data-mk-delay'] = (string) $delay;
		}
		return $attrs;
	}

	/**
	 * Open the .mk-el-widget wrap.
	 *
	 * @return void
	 */
	protected function render_open() {
		$scope = 'mk-el-widget mk-scope';
		if ( function_exists( 'mankai_website_scope_kit_classes' ) ) {
			$kit = mankai_website_scope_kit_classes();
			if ( $kit ) {
				$scope .= ' ' . implode( ' ', $kit );
			}
		}
		$this->add_render_attribute( 'mk_el_widget', 'class', $scope );
		foreach ( $this->motion_wrapper_attrs() as $name => $value ) {
			$this->add_render_attribute( 'mk_el_widget', $name, $value );
		}
		echo '<div ';
		$this->print_render_attribute_string( 'mk_el_widget' );
		echo '>';
	}

	/**
	 * Close the .mk-el-widget wrap.
	 *
	 * @return void
	 */
	protected function render_close() {
		echo '</div>';
	}

	/**
	 * Concrete widgets print markup between render_open() and render_close().
	 *
	 * @return void
	 */
	protected function render() {
	}

	/*
	---------------------------------------------------------------------
	 * Style-control kit.
	 *
	 * One helper per visual property, each taking the control name and the
	 * selector(s) it paints. Not one of them hands Elementor a starting value,
	 * so no rule is written until the studio changes the control: an untouched
	 * Mankai widget is byte-identical to the plugin's own stock rendering.
	 * -------------------------------------------------------------------
	 */

	/**
	 * Open a Style-tab section.
	 *
	 * @param string              $id    Section id.
	 * @param string              $label Panel label.
	 * @param array<string,mixed> $args  Extra section args (condition, etc).
	 * @return void
	 */
	protected function mk_style_section( $id, $label, $args = array() ) {
		$this->start_controls_section(
			(string) $id,
			array_merge(
				array(
					'label' => (string) $label,
					'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				),
				is_array( $args ) ? $args : array()
			)
		);
	}

	/**
	 * Close the current section.
	 *
	 * @return void
	 */
	protected function mk_end_section() {
		$this->end_controls_section();
	}

	/**
	 * Typography group control.
	 *
	 * @param string $name     Control name (without the _typography suffix).
	 * @param string $selector CSS selector.
	 * @param string $label    Optional label.
	 * @return void
	 */
	protected function mk_typography( $name, $selector, $label = '' ) {
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => (string) $name . '_typography',
				'label'    => ( '' !== (string) $label ) ? (string) $label : esc_html__( 'Typography', 'mankai-crm' ),
				'selector' => (string) $selector,
			)
		);
	}

	/**
	 * Colour control writing one property.
	 *
	 * @param string              $name     Control name.
	 * @param string              $label    Panel label.
	 * @param string              $selector CSS selector.
	 * @param string              $property CSS property.
	 * @param array<string,mixed> $args Extra control args.
	 * @return void
	 */
	protected function mk_color( $name, $label, $selector, $property = 'color', $args = array() ) {
		$this->add_control(
			(string) $name,
			array_merge(
				array(
					'label'     => (string) $label,
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( (string) $selector => (string) $property . ': {{VALUE}};' ),
				),
				is_array( $args ) ? $args : array()
			)
		);
	}

	/**
	 * Background group control (classic + gradient).
	 *
	 * @param string $name     Control name (without the _background suffix).
	 * @param string $selector CSS selector.
	 * @param string $label    Optional label.
	 * @return void
	 */
	protected function mk_background( $name, $selector, $label = '' ) {
		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => (string) $name . '_background',
				'label'    => ( '' !== (string) $label ) ? (string) $label : esc_html__( 'Background', 'mankai-crm' ),
				'types'    => array( 'classic', 'gradient' ),
				'selector' => (string) $selector,
			)
		);
	}

	/**
	 * Border group control.
	 *
	 * @param string $name     Control name (without the _border suffix).
	 * @param string $selector CSS selector.
	 * @return void
	 */
	protected function mk_border( $name, $selector ) {
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => (string) $name . '_border',
				'selector' => (string) $selector,
			)
		);
	}

	/**
	 * Box-shadow group control.
	 *
	 * @param string $name     Control name (without the _shadow suffix).
	 * @param string $selector CSS selector.
	 * @return void
	 */
	protected function mk_shadow( $name, $selector ) {
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => (string) $name . '_shadow',
				'selector' => (string) $selector,
			)
		);
	}

	/**
	 * Responsive border-radius, as four corners.
	 *
	 * @param string $name     Control name.
	 * @param string $selector CSS selector.
	 * @param string $label    Optional label.
	 * @return void
	 */
	protected function mk_radius( $name, $selector, $label = '' ) {
		$this->add_responsive_control(
			(string) $name,
			array(
				'label'      => ( '' !== (string) $label ) ? (string) $label : esc_html__( 'Border radius', 'mankai-crm' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array(
					(string) $selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);
	}

	/**
	 * Responsive padding or margin.
	 *
	 * @param string $name     Control name.
	 * @param string $selector CSS selector.
	 * @param string $property padding|margin.
	 * @param string $label    Optional label.
	 * @return void
	 */
	protected function mk_dimensions( $name, $selector, $property = 'padding', $label = '' ) {
		$property = ( 'margin' === $property ) ? 'margin' : 'padding';
		if ( '' === (string) $label ) {
			$label = ( 'margin' === $property )
				? esc_html__( 'Margin', 'mankai-crm' )
				: esc_html__( 'Padding', 'mankai-crm' );
		}
		$this->add_responsive_control(
			(string) $name,
			array(
				'label'      => (string) $label,
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'selectors'  => array(
					(string) $selector => $property . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);
	}

	/**
	 * Responsive slider writing one property.
	 *
	 * @param string              $name     Control name.
	 * @param string              $label    Panel label.
	 * @param string              $selector CSS selector.
	 * @param string              $template Declaration template, e.g. 'gap: {{SIZE}}{{UNIT}};'.
	 * @param array<int,string>   $units    Size units.
	 * @param array<string,mixed> $range   Range map keyed by unit.
	 * @return void
	 */
	protected function mk_slider( $name, $label, $selector, $template, $units = array( 'px', 'rem' ), $range = array() ) {
		if ( ! $range ) {
			$range = array(
				'px'  => array(
					'min'  => 0,
					'max'  => 120,
					'step' => 1,
				),
				'rem' => array(
					'min'  => 0,
					'max'  => 10,
					'step' => 0.1,
				),
			);
		}
		$this->add_responsive_control(
			(string) $name,
			array(
				'label'      => (string) $label,
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => $units,
				'range'      => $range,
				'selectors'  => array( (string) $selector => (string) $template ),
			)
		);
	}

	/**
	 * Responsive text alignment.
	 *
	 * @param string $name     Control name.
	 * @param string $label    Panel label.
	 * @param string $selector CSS selector.
	 * @return void
	 */
	protected function mk_align( $name, $label, $selector ) {
		$this->add_responsive_control(
			(string) $name,
			array(
				'label'     => (string) $label,
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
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
				'selectors' => array( (string) $selector => 'text-align: {{VALUE}};' ),
			)
		);
	}

	/**
	 * Surface: background, border, radius, shadow and padding in one call.
	 *
	 * @param string $prefix   Control-name prefix.
	 * @param string $selector CSS selector.
	 * @return void
	 */
	protected function mk_surface( $prefix, $selector ) {
		$prefix = (string) $prefix;
		$this->mk_background( $prefix, $selector );
		$this->mk_border( $prefix, $selector );
		$this->mk_radius( $prefix . '_radius', $selector );
		$this->mk_shadow( $prefix, $selector );
		$this->mk_dimensions( $prefix . '_padding', $selector, 'padding' );
	}

	/**
	 * Text part: typography, colour and an optional bottom margin.
	 *
	 * @param string $prefix    Control-name prefix.
	 * @param string $selector  CSS selector.
	 * @param bool   $spacing   Register a bottom-margin slider too.
	 * @return void
	 */
	protected function mk_text( $prefix, $selector, $spacing = true ) {
		$prefix = (string) $prefix;
		$this->mk_typography( $prefix, $selector );
		$this->mk_color( $prefix . '_color', esc_html__( 'Color', 'mankai-crm' ), $selector );
		if ( $spacing ) {
			$this->mk_slider(
				$prefix . '_spacing',
				esc_html__( 'Space below', 'mankai-crm' ),
				$selector,
				'margin-bottom: {{SIZE}}{{UNIT}};'
			);
		}
	}

	/**
	 * Link part: typography plus a normal / hover colour tab pair.
	 *
	 * @param string $prefix   Control-name prefix.
	 * @param string $selector CSS selector for the link.
	 * @return void
	 */
	protected function mk_link( $prefix, $selector ) {
		$prefix   = (string) $prefix;
		$selector = (string) $selector;
		$this->mk_typography( $prefix, $selector );

		$this->start_controls_tabs( $prefix . '_tabs' );

		$this->start_controls_tab(
			$prefix . '_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'mankai-crm' ) )
		);
		$this->mk_color( $prefix . '_color', esc_html__( 'Color', 'mankai-crm' ), $selector );
		$this->end_controls_tab();

		$this->start_controls_tab(
			$prefix . '_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'mankai-crm' ) )
		);
		$this->mk_color(
			$prefix . '_color_hover',
			esc_html__( 'Color', 'mankai-crm' ),
			$selector . ':hover, ' . $selector . ':focus-visible'
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();
	}
}
