<?php
/**
 * Ready-made prompts, and the abilities that hand them out (`prompts.list`, `prompts.get`).
 *
 * A ready-made prompt is a task worded once for any AI assistant: "chase unpaid invoices", "prepare tomorrow's
 * sessions". It says which abilities to read, what to make, and that nothing goes to a client without the studio:
 * until Approvals exist, the assistant writes its drafts in its answer and the studio sends them. An assistant asks
 * `prompts.list` what there is and `prompts.get` for one, with its few arguments filled in.
 *
 * A definition (mankai_register_prompt(), registry.php):
 * - `label`, `description`: what it is for, in a line each.
 * - `text`: the prompt itself. `{name}` is replaced by the argument of that name.
 * - `uses`: the abilities it reads. An app that may not run one of them is told which permissions are missing.
 * - `arguments`: the arguments, as JSON Schema properties, each with a `default` unless `required`.
 * - `required`: the arguments that must be given.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A prompt's definition made whole, or what is wrong with it.
 *
 * @param string              $name       Its name.
 * @param array<string,mixed> $definition As given.
 * @return array<string,mixed>|string
 */
function mankai_api_normalize_prompt( $name, array $definition ) {
	$uses = array_values( array_map( 'mankai_api_ability_short_name', (array) ( $definition['uses'] ?? array() ) ) );
	$args = is_array( $definition['arguments'] ?? null ) ? $definition['arguments'] : array();
	if ( ! preg_match( '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $name ) ) {
		return __( 'A prompt is named in lowercase words with dashes, such as chase-unpaid-invoices.', 'mankai-crm' );
	}
	if ( '' === trim( (string) ( $definition['label'] ?? '' ) ) || '' === trim( (string) ( $definition['text'] ?? '' ) ) ) {
		return __( 'A prompt needs a label and a text.', 'mankai-crm' );
	}
	if ( array() === $uses || count( array_filter( $uses, 'mankai_api_is_ability_name' ) ) !== count( $uses ) ) {
		return __( 'A prompt names the abilities it uses, as area.verb.', 'mankai-crm' );
	}
	return array(
		'name'        => $name,
		'label'       => (string) $definition['label'],
		'description' => (string) ( $definition['description'] ?? '' ),
		'text'        => (string) $definition['text'],
		'uses'        => $uses,
		'arguments'   => mankai_api_input_schema(
			array(
				'properties' => $args,
				'required'   => array_values( (array) ( $definition['required'] ?? array() ) ),
			)
		),
	);
}

/**
 * What a caller lacks to follow a prompt: the permissions it is missing, and abilities that are not there.
 *
 * @param array<string,mixed> $prompt  The prompt.
 * @param array<string,mixed> $context The call's context.
 * @return string[]
 */
function mankai_api_prompt_missing( array $prompt, array $context ) {
	$missing = array();
	foreach ( $prompt['uses'] as $name ) {
		$ability = mankai_api_ability( $name );
		if ( null === $ability ) {
			$missing[] = $name;
		} elseif ( ! mankai_api_context_covers( $context, $ability['scope'] ) ) {
			$missing[] = $ability['scope'];
		}
	}
	return array_values( array_unique( $missing ) );
}

/**
 * Register `prompts.list` and `prompts.get`.
 *
 * @return void
 */
function mankai_api_register_prompt_abilities() {
	$text  = array( 'type' => 'string' );
	$names = array(
		'type'  => 'array',
		'items' => $text,
	);
	mankai_register_ability(
		'prompts.list',
		array(
			'label'            => __( 'Ready-made prompts', 'mankai-crm' ),
			'description'      => __( 'The tasks the studio can hand an assistant in one go, such as a weekly marketing plan or chasing unpaid invoices: each with what it is for, its arguments, the abilities it reads, and `missing`, the permissions this app would still need. Fetch one with prompts.get and follow it. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'studio.read',
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'prompts' ),
				'properties' => array(
					'prompts' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'required'   => array( 'name', 'label', 'uses', 'missing' ),
							'properties' => array(
								'name'        => $text,
								'label'       => $text,
								'description' => $text,
								'arguments'   => array( 'type' => 'object' ),
								'uses'        => $names,
								'missing'     => $names,
							),
						),
					),
				),
			),
			'execute_callback' => 'mankai_api_prompts_list',
			'stability'        => 'preview',
		)
	);
	mankai_register_ability(
		'prompts.get',
		array(
			'label'            => __( 'Get a ready-made prompt', 'mankai-crm' ),
			'description'      => __( 'One ready-made prompt with its arguments filled in: the task to follow, step by step, and the abilities it reads. Use the names prompts.list gives. It changes nothing; the prompt itself says that drafts wait for the studio.', 'mankai-crm' ),
			'scope'            => 'studio.read',
			'input_schema'     => array(
				'required'   => array( 'name' ),
				'properties' => array(
					'name'      => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 64,
					),
					'arguments' => array(
						'type'                 => 'object',
						'additionalProperties' => array(),
						'default'              => array(),
						'description'          => __( 'The prompt\'s own arguments, as prompts.list names them. Others are left out.', 'mankai-crm' ),
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'name', 'label', 'text', 'uses', 'missing' ),
				'properties' => array(
					'name'    => $text,
					'label'   => $text,
					'text'    => $text,
					'uses'    => $names,
					'missing' => $names,
				),
			),
			'execute_callback' => 'mankai_api_prompts_get',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_prompt_abilities', 5 );

/**
 * `prompts.list`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>
 */
function mankai_api_prompts_list( array $input, array $context = array() ) {
	$out = array();
	foreach ( mankai_api_prompts() as $prompt ) {
		$out[] = array(
			'name'        => $prompt['name'],
			'label'       => $prompt['label'],
			'description' => $prompt['description'],
			'arguments'   => $prompt['arguments'],
			'uses'        => $prompt['uses'],
			'missing'     => mankai_api_prompt_missing( $prompt, $context ),
		);
	}
	return array( 'prompts' => $out );
}

/**
 * `prompts.get`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_prompts_get( array $input, array $context = array() ) {
	$all = mankai_api_prompts();
	if ( ! isset( $all[ $input['name'] ] ) ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no ready-made prompt with this name.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$prompt = $all[ $input['name'] ];
	$clean  = mankai_api_schema_clean( $prompt['arguments'], (array) $input['arguments'], 'arguments' );
	if ( $clean['errors'] ) {
		return new WP_Error(
			'mankai_api_invalid',
			__( 'Some of the input is not right.', 'mankai-crm' ),
			array(
				'status' => 400,
				'fields' => $clean['errors'],
			)
		);
	}
	$swap = array();
	foreach ( (array) $clean['value'] as $key => $value ) {
		$swap[ '{' . $key . '}' ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}
	return array(
		'name'    => $prompt['name'],
		'label'   => $prompt['label'],
		'text'    => strtr( $prompt['text'], $swap ),
		'uses'    => $prompt['uses'],
		'missing' => mankai_api_prompt_missing( $prompt, $context ),
	);
}

require_once __DIR__ . '/prompts-builtin.php';
