<?php
/**
 * Default settings: the `theme` group of the portal foundation defaults.
 *
 * Sweep 5 moved this table out of mankai_portal_get_portal_foundation_defaults() (core/defaults.php).
 * The values are unchanged.
 *
 * Loaded from defaults.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the default `theme` group of the foundation settings: colors, status pill colors,
 * typography, shell sizing, layout, radius and spacing.
 *
 * @return array<string, array<string, mixed>> Default theme settings.
 */
function mankai_portal_get_default_foundation_theme() {
	return array(
		'colors'       => array(
			'background'             => '#f5f5f5',
			'surface'                => '#ffffff',
			'sidebar'                => '#0a0a0a',
			'topbar'                 => '#ffffff',
			'footer'                 => '#ffffff',
			'heading_text'           => '#0a0a0a',
			'body_text'              => '#262626',
			'muted_text'             => '#525252',
			'border'                 => '#e5e5e5',
			'link'                   => '#0a0a0a',
			'button_primary_bg'      => '#0a0a0a',
			'button_primary_text'    => '#ffffff',
			'button_secondary_bg'    => '#f5f5f5',
			'button_secondary_text'  => '#0a0a0a',
			'button_primary_hover'   => '#262626',
			'button_secondary_hover' => '#e5e5e5',
		),
		'status_pills' => array(
			'active'           => '#16a34a',
			'in_development'   => '#2563eb',
			'in_review'        => '#d97706',
			'paused'           => '#a3a3a3',
			'paid'             => '#16a34a',
			'completed'        => '#0a0a0a',
			'canceled'         => '#737373',
			'pending'          => '#d97706',
			'overdue'          => '#dc2626',
			'upcoming'         => '#2563eb',
			'draft'            => '#737373',
			'signed'           => '#16a34a',
			'awaiting'         => '#d97706',
			'neutral'          => '#525252',
			'booked'           => '#1d4ed8',
			'payment_pending'  => '#b45309',
			'shoot_completed'  => '#0f766e',
			'confirmed'        => '#0f766e',
			'editing'          => '#7c3aed',
			'culling'          => '#9333ea',
			'awaiting_gallery' => '#d97706',
			'delivered'        => '#166534',
			'cancelled'        => '#737373',
			'no_show'          => '#b45309',
		),
		'typography'   => array(
			'heading_font_family' => '"Barlow Condensed", "Arial Narrow", "Segoe UI", sans-serif',
			'body_font_family'    => '"Montserrat", "Segoe UI", "Helvetica Neue", sans-serif',
			'button_font_family'  => '"Montserrat", "Segoe UI", sans-serif',
			'base_font_size'      => 16,
			'heading_weight'      => 700,
			'body_weight'         => 400,
			'button_weight'       => 600,
		),
		'shell_sizing' => array(
			'sidebar_width' => 280,
			'topbar_height' => 64,
			'footer_height' => 52,
		),
		'layout'       => array(
			'full_height_app_shell' => 1,
		),
		'radius'       => array(
			'global_radius' => 12,
			'card_radius'   => 16,
			'input_radius'  => 10,
			'pill_radius'   => 999,
		),
		'spacing'      => array(
			'scale' => 'comfortable',
		),
	);
}
