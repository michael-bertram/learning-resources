<?php
/**
 * Read-only report abilities for the Abilities API (WordPress 6.9+).
 *
 * Unlike the content abilities, these return private site statistics, so they require the
 * reports capability (editors by default) and are not marked public for MCP. They never return
 * registrants' names or emails, only counts.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function learning_resources_reports_ability_meta() {
	return array(
		'show_in_rest' => true,
		'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
	);
}

function learning_resources_reports_ability_permission() {
	return current_user_can( learning_resources_reports_capability() );
}

function learning_resources_reports_register_abilities() {
	if ( ! function_exists( 'wp_register_ability' ) || ! learning_resources_ai_enabled( 'abilities' ) ) {
		return;
	}

	wp_register_ability( 'learning-resources/workshop-registration-summary', array(
		'label'               => __( 'Workshop registration summary', 'learning-resources' ),
		'description'         => __( 'Counts for upcoming and recent workshops: seats, registered, waitlist, attended, no-shows and how full each one is. No personal data.', 'learning-resources' ),
		'category'            => 'learning-resources',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array(
				'days' => array( 'type' => 'integer', 'enum' => array( 7, 30, 90, 365 ), 'default' => 30, 'description' => 'Include past workshops that started within this many days.' ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
		'execute_callback'    => function ( $input = null ) {
			$days = learning_resources_reports_range_days( is_array( $input ) && isset( $input['days'] ) ? $input['days'] : 30 );
			return array_map( function ( $post ) {
				$row          = learning_resources_reports_workshop_row( $post );
				$row['url']   = get_permalink( $post );
				$row['when']  = learning_resources_workshop_when_text( $post->ID );
				return $row;
			}, learning_resources_reports_workshops( $days ) );
		},
		'permission_callback' => 'learning_resources_reports_ability_permission',
		'meta'                => learning_resources_reports_ability_meta(),
	) );

	wp_register_ability( 'learning-resources/learning-path-progress', array(
		'label'               => __( 'Learning path progress', 'learning-resources' ),
		'description'         => __( 'For each Module, the views of every lesson and how many people went straight on to the next one, with the lesson that loses the most people flagged. Needs page statistics turned on.', 'learning-resources' ),
		'category'            => 'learning-resources',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array(
				'days'   => array( 'type' => 'integer', 'enum' => array( 7, 30, 90, 365 ), 'default' => 30 ),
				'module' => array( 'type' => 'string', 'description' => 'Module slug. Omit for all Modules.' ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
		'execute_callback'    => function ( $input = null ) {
			$input   = is_array( $input ) ? $input : array();
			$funnels = learning_resources_reports_path_funnels( learning_resources_reports_range_days( isset( $input['days'] ) ? $input['days'] : 30 ) );
			if ( ! empty( $input['module'] ) ) {
				$slug    = sanitize_title( $input['module'] );
				$funnels = array_values( array_filter( $funnels, function ( $f ) use ( $slug ) { return $f['slug'] === $slug; } ) );
			}
			return $funnels;
		},
		'permission_callback' => 'learning_resources_reports_ability_permission',
		'meta'                => learning_resources_reports_ability_meta(),
	) );

	wp_register_ability( 'learning-resources/content-views', array(
		'label'               => __( 'Most viewed learning content', 'learning-resources' ),
		'description'         => __( 'The most viewed tutorials, workshops and posts in a period. Needs page statistics turned on.', 'learning-resources' ),
		'category'            => 'learning-resources',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array(
				'days'      => array( 'type' => 'integer', 'enum' => array( 7, 30, 90, 365 ), 'default' => 30 ),
				'post_type' => array( 'type' => 'string', 'enum' => array( 'tutorial', 'workshop', 'post' ) ),
				'limit'     => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10 ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
		'execute_callback'    => function ( $input = null ) {
			$input = is_array( $input ) ? $input : array();
			$views = learning_resources_reports_totals( 'view', learning_resources_reports_range_days( isset( $input['days'] ) ? $input['days'] : 30 ) );
			arsort( $views );
			$out = array();
			foreach ( $views as $id => $total ) {
				$type = get_post_type( $id );
				if ( ! empty( $input['post_type'] ) && $input['post_type'] !== $type ) {
					continue;
				}
				$out[] = array( 'id' => $id, 'title' => get_the_title( $id ), 'type' => $type, 'url' => get_permalink( $id ), 'views' => $total );
				if ( count( $out ) >= learning_resources_ability_limit( $input, 10 ) ) {
					break;
				}
			}
			return $out;
		},
		'permission_callback' => 'learning_resources_reports_ability_permission',
		'meta'                => learning_resources_reports_ability_meta(),
	) );
}
add_action( 'wp_abilities_api_init', 'learning_resources_reports_register_abilities' );
