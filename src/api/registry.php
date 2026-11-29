<?php
/**
 * The ability catalog: everything Mankai can show and do, each defined once.
 *
 * Abilities are registered on the `mankai_api_init` action, which runs the first time something asks for the
 * catalog (a call, the REST door, the Abilities bridge, the docs), never on a page that does not use the API:
 *
 *     add_action( 'mankai_api_init', function () {
 *         mankai_register_ability( 'clients.find', array( ... ) );
 *     } );
 *
 * A definition (mankai_api_normalize_ability() reads it):
 * - `label`, `description`: for people and for AI models. What it does, when to use it, what it never does.
 * - `scope`: the one scope a connection needs (scopes.php), `clients.read`.
 * - `risk`: `read`, `write`, `sends-to-clients`, `money` or `destructive` (scopes.php). Default `read`.
 * - `capability`: what the person it runs as must be able to do. Default `manage_options` (staff).
 * - `permission_callback`: optional, callback( array $input ): bool, for a check on the record asked for.
 * - `input_schema`, `output_schema`: JSON Schema (schema.php). The input is always an object.
 * - `execute_callback`: callback( array $input, array $context ): mixed|WP_Error.
 * - `dry_run_callback`: for anything that is not `read`: callback( array $input, array $context ): array, a plain
 *   description of what would change (`summary`, and `changes` when there are several), changing nothing.
 * - `file`: the file that defines the callbacks, read only when the ability runs.
 * - `since`, `stability` (`preview` until it is promised, then `stable`), `assistants` (whether AI assistants are
 *   offered it; default true), `examples` (input and output pairs, for the docs).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The catalog's store. Only this file reads or writes it.
 *
 * @return array{abilities:array<string,array<string,mixed>>,prompts:array<string,array<string,mixed>>,open:bool,ready:bool,provider:string}
 */
function &mankai_api_store() {
	static $store = array(
		'abilities' => array(),
		'prompts'   => array(),
		'open'      => false,
		'ready'     => false,
		'provider'  => 'mankai-crm',
	);
	return $store;
}

/**
 * The files of the abilities free Mankai registers.
 *
 * @return string[]
 */
function mankai_api_core_ability_files() {
	return array(
		mankai_api_dir() . 'abilities/studio.php',
		mankai_api_dir() . 'abilities/clients.php',
		mankai_api_dir() . 'abilities/sessions.php',
		mankai_api_dir() . 'abilities/services.php',
		mankai_api_dir() . 'abilities/galleries.php',
		mankai_api_dir() . 'abilities/attention.php',
		mankai_api_dir() . 'abilities/search.php',
		mankai_api_dir() . 'abilities/reports.php',
		mankai_api_dir() . 'abilities/prompts.php',
		mankai_api_dir() . 'abilities/clients-write.php',
		mankai_api_dir() . 'abilities/sessions-write.php',
		mankai_api_dir() . 'abilities/client-sends.php',
		mankai_api_dir() . 'abilities/people.php',
		mankai_api_dir() . 'abilities/leads.php',
		mankai_api_dir() . 'abilities/quotes.php',
		mankai_api_dir() . 'abilities/payments.php',
		mankai_api_dir() . 'abilities/contacts.php',
		mankai_api_dir() . 'abilities/contacts-list.php',
		mankai_api_dir() . 'abilities/contacts-write.php',
		mankai_api_dir() . 'abilities/forms-consent.php',
		mankai_api_dir() . 'abilities/email.php',
		mankai_api_dir() . 'abilities/bookings.php',
	);
}

/**
 * Fill the catalog, once: free Mankai's abilities, then `mankai_api_init` for Pro and add-ons.
 *
 * @return void
 */
function mankai_api_init_catalog() {
	$store = &mankai_api_store();
	if ( $store['ready'] || $store['open'] ) {
		return;
	}
	$store['open'] = true;
	foreach ( mankai_api_core_ability_files() as $file ) {
		require_once $file;
	}
	/**
	 * Register abilities here, with mankai_register_ability(). Runs once, the first time the catalog is asked for.
	 *
	 * @param string $version The API's version.
	 */
	do_action( 'mankai_api_init', mankai_api_version() );
	$store['open']  = false;
	$store['ready'] = true;
}

/**
 * Register an ability. Only while the catalog is being filled (`mankai_api_init`).
 *
 * @param string              $name       `area.verb`, lowercase, with dashes inside a part: `invoices.draft-reminder`.
 *                                        A `mankai/` in front is allowed and left out.
 * @param array<string,mixed> $definition See the head of this file.
 * @return bool Whether it was registered.
 */
function mankai_register_ability( $name, array $definition ) {
	$store = &mankai_api_store();
	$name  = mankai_api_ability_short_name( $name );
	if ( ! $store['open'] ) {
		return mankai_api_registry_wrong( $name, __( 'Abilities are registered on the mankai_api_init action.', 'mankai-crm' ) );
	}
	if ( isset( $store['abilities'][ $name ] ) ) {
		return mankai_api_registry_wrong( $name, __( 'An ability with this name is already registered.', 'mankai-crm' ) );
	}
	if ( ! isset( $definition['since'] ) && 'mankai-crm' === $store['provider'] ) {
		// Mankai's own abilities that name no version came with the API's first one; each one added later names its own.
		$definition['since'] = '1.0';
	}
	$ability = mankai_api_normalize_ability( $name, $definition );
	if ( is_string( $ability ) ) {
		return mankai_api_registry_wrong( $name, $ability );
	}
	foreach ( $store['abilities'] as $other ) {
		if ( $other['wp_name'] === $ability['wp_name'] ) {
			return mankai_api_registry_wrong( $name, __( 'Its WordPress name is taken by another ability.', 'mankai-crm' ) );
		}
	}
	$ability['provider']         = $store['provider'];
	$store['abilities'][ $name ] = $ability;
	return true;
}

/**
 * Register a ready-made prompt: a task an AI assistant can be handed in one go ("chase unpaid invoices"), worded once
 * here and offered to every assistant through `prompts.list` and `prompts.get`. Only on `mankai_api_init`, like an
 * ability; abilities/prompts.php says what a definition holds.
 *
 * @param string              $name       Lowercase words with dashes: `chase-unpaid-invoices`.
 * @param array<string,mixed> $definition `label`, `description`, `text`, `uses`, `arguments`.
 * @return bool Whether it was registered.
 */
function mankai_register_prompt( $name, array $definition ) {
	$store = &mankai_api_store();
	$name  = (string) $name;
	if ( ! $store['open'] ) {
		return mankai_api_registry_wrong( $name, __( 'Prompts are registered on the mankai_api_init action.', 'mankai-crm' ) );
	}
	if ( isset( $store['prompts'][ $name ] ) ) {
		return mankai_api_registry_wrong( $name, __( 'A prompt with this name is already registered.', 'mankai-crm' ) );
	}
	$prompt = mankai_api_normalize_prompt( $name, $definition );
	if ( is_string( $prompt ) ) {
		return mankai_api_registry_wrong( $name, $prompt );
	}
	$prompt['provider']        = $store['provider'];
	$store['prompts'][ $name ] = $prompt;
	return true;
}

/**
 * Every ready-made prompt, by name, in the order registered.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_prompts() {
	mankai_api_init_catalog();
	return mankai_api_store()['prompts'];
}

/**
 * Register abilities as an add-on: those registered inside the callback are marked as the add-on's.
 *
 * @param string   $provider The add-on's slug.
 * @param callable $register Registers its abilities.
 * @return void
 */
function mankai_api_register_as( $provider, callable $register ) {
	$store             = &mankai_api_store();
	$before            = $store['provider'];
	$store['provider'] = sanitize_key( (string) $provider );
	try {
		$register();
	} finally {
		$store['provider'] = $before;
	}
}

/**
 * A registration refused: said where developers look, and false.
 *
 * @param string $name    Ability name.
 * @param string $message Why.
 * @return false
 */
function mankai_api_registry_wrong( $name, $message ) {
	if ( function_exists( '_doing_it_wrong' ) ) {
		_doing_it_wrong( 'mankai_register_ability', esc_html( $name . ': ' . $message ), '1.1.10' );
	}
	$GLOBALS['mankai_api_registry_refusals'][ $name ] = $message;
	return false;
}

/**
 * An ability's name without the `mankai/` in front.
 *
 * @param mixed $name Name as given.
 * @return string
 */
function mankai_api_ability_short_name( $name ) {
	$name = strtolower( trim( (string) $name ) );
	return 0 === strpos( $name, 'mankai/' ) ? substr( $name, 7 ) : $name;
}

/**
 * Whether a name has the ability name's form: `area.verb`, each part a letter then letters, digits or dashes.
 *
 * @param string $name Short name.
 * @return bool
 */
function mankai_api_is_ability_name( $name ) {
	return 1 === preg_match( '/^[a-z][a-z0-9-]{0,40}\.[a-z][a-z0-9-]{0,60}$/', (string) $name );
}

/**
 * A definition read into the catalog's form, or why it cannot be.
 *
 * @param string              $name       Short name.
 * @param array<string,mixed> $definition As given.
 * @return array<string,mixed>|string The ability, or the reason it is refused.
 */
function mankai_api_normalize_ability( $name, array $definition ) {
	$problem = mankai_api_ability_problem( $name, $definition );
	if ( '' !== $problem ) {
		return $problem;
	}
	$risk = (string) ( $definition['risk'] ?? 'read' );
	return array(
		'name'                => $name,
		'wp_name'             => 'mankai/' . str_replace( '.', '-', $name ),
		'label'               => (string) $definition['label'],
		'description'         => (string) $definition['description'],
		'category'            => (string) strtok( (string) $definition['scope'], '.' ),
		'scope'               => (string) $definition['scope'],
		'risk'                => $risk,
		'capability'          => (string) ( $definition['capability'] ?? 'manage_options' ),
		'permission_callback' => $definition['permission_callback'] ?? null,
		'input_schema'        => mankai_api_input_schema( $definition['input_schema'] ?? array() ),
		'output_schema'       => (array) $definition['output_schema'],
		'execute_callback'    => $definition['execute_callback'],
		'dry_run_callback'    => $definition['dry_run_callback'] ?? null,
		'file'                => (string) ( $definition['file'] ?? '' ),
		'since'               => (string) ( $definition['since'] ?? mankai_api_version() ),
		'stability'           => 'stable' === ( $definition['stability'] ?? '' ) ? 'stable' : 'preview',
		'assistants'          => array_key_exists( 'assistants', $definition ) ? (bool) $definition['assistants'] : true,
		'examples'            => is_array( $definition['examples'] ?? null ) ? array_values( $definition['examples'] ) : array(),
		'editable'            => array_values( array_map( 'strval', (array) ( $definition['editable'] ?? array() ) ) ),
	);
}

/**
 * What is wrong with a definition, or ''.
 *
 * @param string              $name       Short name.
 * @param array<string,mixed> $definition As given.
 * @return string
 */
function mankai_api_ability_problem( $name, array $definition ) {
	$risk   = (string) ( $definition['risk'] ?? 'read' );
	$checks = array(
		__( 'The name must be area.verb: lowercase letters, digits and dashes.', 'mankai-crm' ) => mankai_api_is_ability_name( $name ),
		__( 'It needs a label and a description.', 'mankai-crm' ) => '' !== trim( (string) ( $definition['label'] ?? '' ) ) && '' !== trim( (string) ( $definition['description'] ?? '' ) ),
		__( 'Its scope is not a scope there is.', 'mankai-crm' ) => mankai_api_is_scope( $definition['scope'] ?? '' ),
		__( 'Its risk level is not one there is.', 'mankai-crm' ) => in_array( $risk, mankai_api_risk_levels(), true ),
		__( 'A read needs a read scope, a change a write scope.', 'mankai-crm' ) => ( 'read' === $risk ) === ( '.read' === substr( (string) ( $definition['scope'] ?? '' ), -5 ) ),
		__( 'It needs an output schema.', 'mankai-crm' ) => is_array( $definition['output_schema'] ?? null ) && isset( $definition['output_schema']['type'] ),
		__( 'It needs an execute callback.', 'mankai-crm' ) => is_string( $definition['execute_callback'] ?? null ) || is_callable( $definition['execute_callback'] ?? null ),
		__( 'Anything that changes something needs a dry run callback.', 'mankai-crm' ) => 'read' === $risk || isset( $definition['dry_run_callback'] ),
	);
	foreach ( $checks as $message => $ok ) {
		if ( ! $ok ) {
			return (string) $message;
		}
	}
	return '';
}

/**
 * An input schema as the catalog keeps it: always an object, with no properties beyond those declared.
 *
 * @param mixed $schema As given.
 * @return array<string,mixed>
 */
function mankai_api_input_schema( $schema ) {
	$schema = is_array( $schema ) ? $schema : array();
	return array_merge(
		array(
			'type'                 => 'object',
			'properties'           => array(),
			'additionalProperties' => false,
		),
		$schema,
		array( 'type' => 'object' )
	);
}

/**
 * Every ability, by short name, in the order registered.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_abilities() {
	mankai_api_init_catalog();
	return mankai_api_store()['abilities'];
}

/**
 * One ability, or null.
 *
 * @param string $name Its name (`clients.find`, `mankai/clients.find`, or its WordPress name `mankai/clients-find`).
 * @return array<string,mixed>|null
 */
function mankai_api_ability( $name ) {
	$all   = mankai_api_abilities();
	$short = mankai_api_ability_short_name( $name );
	if ( isset( $all[ $short ] ) ) {
		return $all[ $short ];
	}
	foreach ( $all as $ability ) {
		if ( 'mankai/' . $short === $ability['wp_name'] ) {
			return $ability;
		}
	}
	return null;
}

/**
 * An ability as the outside sees it: everything but its callbacks and its file.
 *
 * @param array<string,mixed> $ability The ability.
 * @return array<string,mixed>
 */
function mankai_api_ability_public( array $ability ) {
	return array_diff_key( $ability, array_flip( array( 'permission_callback', 'execute_callback', 'dry_run_callback', 'file' ) ) );
}

/**
 * Empty the catalog, so it is filled again. Tests only.
 *
 * @return void
 */
function mankai_api_reset_catalog() {
	$store              = &mankai_api_store();
	$store['abilities'] = array();
	$store['prompts']   = array();
	$store['open']      = false;
	$store['ready']     = false;
}
