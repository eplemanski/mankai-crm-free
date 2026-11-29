<?php
/**
 * Form builder editor (route forms, ?cp_edit_form=): the data its script reads as window.MANKAI_FB_CONFIG,
 * printed by mankai_fb_print_builder_config() where the builder markup ends. Add-ons (field types,
 * hidden fields and show/hide rules, saved field templates) print on mankai_fb_builder_after_config,
 * after this data and before the builder script.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints window.MANKAI_FB_CONFIG through a data-only script handle, in place, so the builder's order stays:
 * this data, then the mankai_fb_builder_after_config seam, then the builder script.
 *
 * @param array $form    The form definition.
 * @param array $context mankai_fb_render_builder_ui()'s context.
 * @return void
 */
function mankai_fb_print_builder_config( array $form, array $context ) {
	$json = wp_json_encode( mankai_fb_builder_script_data( $form, $context ), JSON_HEX_TAG | JSON_HEX_AMP );
	wp_register_script( 'mankai-forms-builder-config', false, array(), MANKAI_PORTAL_VERSION, true );
	wp_add_inline_script( 'mankai-forms-builder-config', 'window.MANKAI_FB_CONFIG = ' . $json . ';' );
	wp_print_scripts( 'mankai-forms-builder-config' );
}

/**
 * The builder script's data: the form, its field types and groups, the session type it belongs to,
 * document templates, custom workflows and the interface strings.
 *
 * @param array $form    The form definition.
 * @param array $context mankai_fb_render_builder_ui()'s context (mode, session_type_key, form_post_id).
 * @return array<string, mixed>
 */
function mankai_fb_builder_script_data( array $form, array $context ) {
	$nonce            = wp_create_nonce( 'mankai_fb_nonce' );
	$ajax_url         = admin_url( 'admin-ajax.php' );
	$field_types      = mankai_fb_get_field_types();
	$field_groups     = mankai_fb_get_field_groups();
	$mode             = $context['mode'] ?? 'photographer';
	$session_type_key = $context['session_type_key'] ?? '';
	$form_post_id     = $context['form_post_id'] ?? 0;

	$session_type_data = null;
	if ( 'photographer' === $mode && $session_type_key ) {
		$pf    = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
		$types = is_array( $pf['session_types'] ?? null ) ? $pf['session_types'] : array();
		foreach ( $types as $st ) {
			if ( ( $st['key'] ?? '' ) === $session_type_key ) {
				$session_type_data = $st;
				// The settings panel's Duration fact, in plain words.
				$session_type_data['duration_label'] = mankai_portal_duration_words( absint( $st['default_duration'] ?? 0 ) );
				break;
			}
		}
	}

	$doc_templates_raw = function_exists( 'mankai_portal_doc_get_templates' ) ? mankai_portal_doc_get_templates() : array();
	$doc_templates     = array();
	foreach ( $doc_templates_raw as $tpl ) {
		if ( ! is_array( $tpl ) || empty( $tpl['id'] ) ) {
			continue;
		}
		$doc_templates[] = array(
			'id'       => $tpl['id'],
			'title'    => $tpl['title'] ?? '',
			'category' => $tpl['category'] ?? 'general',
		);
	}

	$workflows_raw = function_exists( 'mankai_portal_wf_get_all' ) ? mankai_portal_wf_get_all() : array();
	$workflows_fb  = array();
	foreach ( $workflows_raw as $wf ) {
		if ( ! is_array( $wf ) || empty( $wf['id'] ) ) {
			continue;
		}
		if ( ! empty( $wf['_system'] ) ) {
			continue;
		}
		$workflows_fb[] = array(
			'id'    => $wf['id'],
			'title' => $wf['title'] ?? $wf['id'],
		);
	}

	return array(
		'nonce'          => $nonce,
		'ajaxUrl'        => $ajax_url,
		'mode'           => $mode,
		'launchUsdOnly'  => function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only(),
		'sessionTypeKey' => $session_type_key,
		'formPostId'     => $form_post_id,
		'form'           => $form,
		'fieldTypes'     => $field_types,
		'fieldGroups'    => $field_groups,
		'sessionType'    => $session_type_data,
		'docTemplates'   => $doc_templates,
		'workflows'      => $workflows_fb,
		'fbStrings'      => mankai_fb_builder_strings(),
	);
}

/**
 * The builder script's interface strings (fbStrings). Field types an add-on registers add their palette hints
 * through the mankai_fb_field_hints filter; the add-ons print their own strings with their scripts.
 *
 * @return array<string, mixed>
 */
function mankai_fb_builder_strings() {
	return array_merge( mankai_fb_builder_strings_canvas(), mankai_fb_builder_strings_panels() );
}

/**
 * Strings for the palette, the canvas cards, steps and saving.
 *
 * @return array<string, mixed>
 */
function mankai_fb_builder_strings_canvas() {
	return array(
		'appt_duration'            => __( 'Duration', 'mankai-crm' ),
		'fieldHints'               => apply_filters(
			'mankai_fb_field_hints',
			array(
				'text'        => __( 'One line', 'mankai-crm' ),
				'textarea'    => __( 'Multi-line', 'mankai-crm' ),
				'email'       => __( 'Validated', 'mankai-crm' ),
				'phone'       => __( 'Phone', 'mankai-crm' ),
				'number'      => __( 'Number', 'mankai-crm' ),
				'url'         => __( 'Link', 'mankai-crm' ),
				'select'      => __( 'Dropdown', 'mankai-crm' ),
				'radio'       => __( 'One choice', 'mankai-crm' ),
				'checkbox'    => __( 'Multi choice', 'mankai-crm' ),
				'date'        => __( 'Date', 'mankai-crm' ),
				'time'        => __( 'Time', 'mankai-crm' ),
				'datetime'    => __( 'Date & time', 'mankai-crm' ),
				'file_upload' => _x( 'Upload', 'form field type: the visitor uploads a file', 'mankai-crm' ),
				'heading'     => __( 'Title', 'mankai-crm' ),
				'paragraph'   => __( 'Body text', 'mankai-crm' ),
				'divider'     => __( 'Separator', 'mankai-crm' ),
			)
		),
		'saving'                   => __( 'Saving...', 'mankai-crm' ),
		'savedBang'                => __( 'Saved!', 'mankai-crm' ),
		'errorPrefix'              => __( 'Error: ', 'mankai-crm' ),
		'saveFailed'               => __( 'Save failed', 'mankai-crm' ),
		'networkError'             => __( 'Network error', 'mankai-crm' ),
		'toastSavedTitle'          => __( 'Saved', 'mankai-crm' ),
		'toastSavedMessage'        => __( 'Form saved.', 'mankai-crm' ),
		'toastErrorTitle'          => __( 'Error', 'mankai-crm' ),
		'toastSaveErrorMessage'    => __( 'Could not save form.', 'mankai-crm' ),
		'toastSaveErrorSuggestion' => __( 'Try again or hard refresh.', 'mankai-crm' ),
		'toastNetworkSuggestion'   => __( 'Check your connection and try again.', 'mankai-crm' ),
		'stepPrefix'               => __( 'Step ', 'mankai-crm' ),
		'conditional'              => __( 'Conditional', 'mankai-crm' ),
		'noLabelSet'               => __( 'No label set', 'mankai-crm' ),
		'examplePrefix'            => __( 'Example:', 'mankai-crm' ),
		'helpPrefix'               => __( 'Help:', 'mankai-crm' ),
		'choices'                  => __( 'choices', 'mankai-crm' ),
		'duplicate'                => __( 'Duplicate', 'mankai-crm' ),
		'deleteField'              => __( 'Delete', 'mankai-crm' ),
		'removeStep'               => __( 'Remove step', 'mankai-crm' ),
		'removeStepMessage'        => __( 'Remove this step and its fields?', 'mankai-crm' ),
		'removeOption'             => __( 'Remove option', 'mankai-crm' ),
		'cancel'                   => __( 'Cancel', 'mankai-crm' ),
		'copySuffix'               => __( ' (copy)', 'mankai-crm' ),
		'settingsSuffix'           => __( ' Settings', 'mankai-crm' ),
	);
}

/**
 * Strings for the field inspector and the form settings panel.
 *
 * @return array<string, mixed>
 */
function mankai_fb_builder_strings_panels() {
	return array(
		'whatClientsSee'          => __( 'What clients see', 'mankai-crm' ),
		'questionOrLabel'         => __( 'Question or label', 'mankai-crm' ),
		'labelPlaceholder'        => __( 'e.g. What is your event date?', 'mankai-crm' ),
		'textToDisplay'           => __( 'Text to display', 'mankai-crm' ),
		'contentTypePlaceholder'  => __( 'Heading or paragraph text…', 'mankai-crm' ),
		'placeholderExample'      => __( 'Placeholder', 'mankai-crm' ),
		'placeholderExampleValue' => __( 'e.g. John Doe', 'mankai-crm' ),
		'helpNote'                => __( 'Help note', 'mankai-crm' ),
		'helpNotePlaceholder'     => __( 'e.g. We\'ll use this to plan your timeline', 'mankai-crm' ),
		'layout'                  => __( 'Layout', 'mankai-crm' ),
		'fieldWidth'              => __( 'Field width', 'mankai-crm' ),
		'fullWidth'               => __( 'Full width', 'mankai-crm' ),
		'halfWidth'               => __( 'Half width', 'mankai-crm' ),
		'thirdWidth'              => __( 'One third', 'mankai-crm' ),
		'validation'              => __( 'Validation', 'mankai-crm' ),
		'requiredHelp'            => __( 'Required', 'mankai-crm' ),
		'minimum'                 => __( 'Minimum', 'mankai-crm' ),
		'maximum'                 => __( 'Maximum', 'mankai-crm' ),
		'step'                    => __( 'Step', 'mankai-crm' ),
		'noMin'                   => __( 'No min', 'mankai-crm' ),
		'noMax'                   => __( 'No max', 'mankai-crm' ),
		'stepPlaceholder'         => __( '1', 'mankai-crm' ),
		'defaultValue'            => __( 'Default value', 'mankai-crm' ),
		'preFilledValue'          => __( 'Pre-filled value', 'mankai-crm' ),
		'leaveEmptyForDefault'    => __( 'Leave empty for none', 'mankai-crm' ),
		'fileUploads'             => __( 'File uploads', 'mankai-crm' ),
		'allowedFileTypes'        => __( 'Allowed file types', 'mankai-crm' ),
		'allowedTypesPlaceholder' => __( '.jpg, .png, .pdf', 'mankai-crm' ),
		'fileAcceptHelp'          => __( 'Comma-separated. Empty = all types.', 'mankai-crm' ),
		'maxFileSize'             => __( 'Max file size (MB)', 'mankai-crm' ),
		'allowMultiple'           => __( 'Allow multiple files', 'mankai-crm' ),
		'answerChoices'           => __( 'Answer choices', 'mankai-crm' ),
		'addChoice'               => __( '+ Add choice', 'mankai-crm' ),
		'optionPrefix'            => __( 'Option ', 'mankai-crm' ),
		'optionLabel'             => __( 'Option label', 'mankai-crm' ),
		'showHideLogic'           => __( 'Show / hide logic', 'mankai-crm' ),
		'formName'                => __( 'Form name', 'mankai-crm' ),
		'formNamePlaceholder'     => __( 'e.g. Family Portrait Intake', 'mankai-crm' ),
		'noneShort'               => __( 'None', 'mankai-crm' ),
		'retainer'                => __( 'Retainer', 'mankai-crm' ),
		'untitledForm'            => __( 'Untitled form', 'mankai-crm' ),
		/* translators: %s: form title */
		'editingTitle'            => __( 'Editing: %s', 'mankai-crm' ),
		'goldenHourShort'         => __( 'Golden hour', 'mankai-crm' ),
		'goldenHourHint'          => __( 'Show on the booking calendar', 'mankai-crm' ),
		'submitButtonText'        => __( 'Submit button text', 'mankai-crm' ),
		'redirectUrl'             => __( 'Redirect URL (optional)', 'mankai-crm' ),
		'redirectPlaceholder'     => __( 'https://example.com/thank-you', 'mankai-crm' ),
		'confirmationMessage'     => __( 'Confirmation message', 'mankai-crm' ),
		'confirmationPlaceholder' => __( 'e.g. Thank you! We\'ll be in touch shortly.', 'mankai-crm' ),
		'noneWorkflow'            => __( '- None -', 'mankai-crm' ),
		'contract'                => __( 'Contract', 'mankai-crm' ),
		'submit'                  => __( 'Submit', 'mankai-crm' ),
		'basePrice'               => __( 'Base price', 'mankai-crm' ),
		'currencySymbol'          => function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol( function_exists( 'mankai_portal_get_default_currency' ) ? (string) mankai_portal_get_default_currency() : 'USD' ) : '$',
		'currencyDecimals'        => function_exists( 'mankai_portal_get_currency_decimals' ) ? (int) mankai_portal_get_currency_decimals( function_exists( 'mankai_portal_get_default_currency' ) ? (string) mankai_portal_get_default_currency() : 'USD' ) : 2,
		'retainerRequired'        => __( 'Retainer required', 'mankai-crm' ),
		'yes'                     => __( 'Yes', 'mankai-crm' ),
		'no'                      => __( 'No', 'mankai-crm' ),
		'workflowLabel'           => __( 'Workflow', 'mankai-crm' ),
	);
}
