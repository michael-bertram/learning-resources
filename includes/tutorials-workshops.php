<?php
/** Tutorial and Workshop content types and REST metadata. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function learning_resources_register_tutorial_post_type() {
	$labels = array(
		'name'               => __( 'Tutorials', 'learning-resources' ),
		'singular_name'      => __( 'Tutorial', 'learning-resources' ),
		'menu_name'          => __( 'Tutorials', 'learning-resources' ),
		'add_new_item'       => __( 'Add New Tutorial', 'learning-resources' ),
		'edit_item'          => __( 'Edit Tutorial', 'learning-resources' ),
		'view_item'          => __( 'View Tutorial', 'learning-resources' ),
		'all_items'          => __( 'All Tutorials', 'learning-resources' ),
		'search_items'       => __( 'Search Tutorials', 'learning-resources' ),
		'not_found'          => __( 'No tutorials found.', 'learning-resources' ),
		'not_found_in_trash' => __( 'No tutorials found in the bin.', 'learning-resources' ),
	);
	register_post_type( 'tutorial', array(
		'labels'       => $labels,
		'description'  => __( 'Step-by-step learning guides with structured instructions and code examples.', 'learning-resources' ),
		'public'       => true,
		'publicly_queryable' => true,
		'show_ui'      => true,
		'show_in_rest' => true,
		'rest_base'    => 'tutorials',
		'has_archive'  => true,
		'rewrite'      => array( 'slug' => 'tutorials', 'with_front' => false ),
		'hierarchical' => false,
		'menu_icon'    => 'dashicons-welcome-learn-more',
		// page-attributes exposes menu_order, which orders lessons inside a Module (learning path).
		'supports'     => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'revisions', 'custom-fields', 'page-attributes' ),
		'taxonomies'   => array( 'learning_module', 'learning_level', 'learning_topic' ),
	) );
}
add_action( 'init', 'learning_resources_register_tutorial_post_type' );

function learning_resources_register_workshop_post_type() {
	$labels = array(
		'name'               => __( 'Workshops', 'learning-resources' ),
		'singular_name'      => __( 'Workshop', 'learning-resources' ),
		'menu_name'          => __( 'Workshops', 'learning-resources' ),
		'add_new_item'       => __( 'Add New Workshop', 'learning-resources' ),
		'edit_item'          => __( 'Edit Workshop', 'learning-resources' ),
		'view_item'          => __( 'View Workshop', 'learning-resources' ),
		'all_items'          => __( 'All Workshops', 'learning-resources' ),
		'search_items'       => __( 'Search Workshops', 'learning-resources' ),
		'not_found'          => __( 'No workshops found.', 'learning-resources' ),
		'not_found_in_trash' => __( 'No workshops found in the bin.', 'learning-resources' ),
	);
	register_post_type( 'workshop', array(
		'labels'       => $labels,
		'description'  => __( 'Facilitated learning experiences organised into sessions, with recordings and supporting materials.', 'learning-resources' ),
		'public'       => true,
		'publicly_queryable' => true,
		'show_ui'      => true,
		'show_in_rest' => true,
		'rest_base'    => 'workshops',
		'has_archive'  => true,
		'rewrite'      => array( 'slug' => 'workshops', 'with_front' => false ),
		'hierarchical' => false,
		'menu_icon'    => 'dashicons-groups',
		'supports'     => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'revisions', 'custom-fields', 'page-attributes' ),
		'taxonomies'   => array( 'learning_module', 'learning_level', 'learning_topic' ),
	) );
}
add_action( 'init', 'learning_resources_register_workshop_post_type' );

/** Schema for a list of plain strings. */
function learning_resources_string_list_schema() {
	return array( 'schema' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ) );
}

function learning_resources_register_tutorial_workshop_meta() {
	$auth = 'learning_resources_meta_auth';

	// Tutorials.
	register_post_meta( 'tutorial', 'tutorial_intro', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_textarea_field', 'auth_callback' => $auth ) );
	register_post_meta( 'tutorial', 'tutorial_duration', array( 'type' => 'integer', 'single' => true, 'default' => 0, 'show_in_rest' => true, 'sanitize_callback' => 'absint', 'auth_callback' => $auth ) );
	register_post_meta( 'tutorial', 'tutorial_reviewed_by', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_text_field', 'auth_callback' => $auth ) );
	foreach ( array( 'tutorial_key_takeaways', 'tutorial_prerequisites', 'tutorial_outcomes' ) as $key ) {
		register_post_meta( 'tutorial', $key, array(
			'type' => 'array', 'single' => true, 'default' => array(),
			'show_in_rest' => learning_resources_string_list_schema(),
			'sanitize_callback' => 'learning_resources_sanitize_string_list',
			'auth_callback' => $auth,
		) );
	}
	register_post_meta( 'tutorial', 'tutorial_steps', array(
		'type' => 'array', 'single' => true, 'default' => array(),
		'show_in_rest' => array( 'schema' => array( 'type' => 'array', 'items' => array(
			'type' => 'object',
			'properties' => array(
				'title' => array( 'type' => 'string' ),
				'content' => array( 'type' => 'string' ),
				'code' => array( 'type' => 'string' ),
				'language' => array( 'type' => 'string' ),
			),
			'additionalProperties' => false,
		) ) ),
		'sanitize_callback' => 'learning_resources_sanitize_tutorial_steps',
		'auth_callback' => $auth,
	) );

	// Workshops.
	register_post_meta( 'workshop', 'workshop_facilitator_name', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_text_field', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_facilitator_bio', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_textarea_field', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_format', array( 'type' => 'string', 'single' => true, 'default' => 'online', 'show_in_rest' => true, 'sanitize_callback' => 'learning_resources_sanitize_workshop_format', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_venue', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_text_field', 'auth_callback' => $auth ) );

	// Start and end are local date-times (YYYY-MM-DDTHH:MM) interpreted in workshop_timezone, so they sort as strings.
	register_post_meta( 'workshop', 'workshop_start', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'learning_resources_sanitize_datetime', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_end', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'learning_resources_sanitize_datetime', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_timezone', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'learning_resources_sanitize_timezone', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_seats_total', array( 'type' => 'integer', 'single' => true, 'default' => 0, 'show_in_rest' => true, 'sanitize_callback' => 'absint', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_seats_remaining', array( 'type' => 'integer', 'single' => true, 'default' => 0, 'show_in_rest' => true, 'sanitize_callback' => 'absint', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_price', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_text_field', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_registration_url', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'sanitize_callback' => 'esc_url_raw', 'auth_callback' => $auth ) );
	register_post_meta( 'workshop', 'workshop_status', array( 'type' => 'string', 'single' => true, 'default' => 'open', 'show_in_rest' => true, 'sanitize_callback' => 'learning_resources_sanitize_workshop_status', 'auth_callback' => $auth ) );

	register_post_meta( 'workshop', 'workshop_sessions', array(
		'type' => 'array', 'single' => true, 'default' => array(),
		'show_in_rest' => array( 'schema' => array( 'type' => 'array', 'items' => array(
			'type' => 'object',
			'properties' => array(
				'title' => array( 'type' => 'string' ),
				'description' => array( 'type' => 'string' ),
				'video_url' => array( 'type' => 'string' ),
				'duration_minutes' => array( 'type' => 'integer' ),
			),
			'additionalProperties' => false,
		) ) ),
		'sanitize_callback' => 'learning_resources_sanitize_workshop_sessions',
		'auth_callback' => $auth,
	) );
	register_post_meta( 'workshop', 'workshop_materials', array(
		'type' => 'array', 'single' => true, 'default' => array(),
		'show_in_rest' => array( 'schema' => array( 'type' => 'array', 'items' => array(
			'type' => 'object',
			'properties' => array(
				'title' => array( 'type' => 'string' ),
				'url' => array( 'type' => 'string' ),
			),
			'additionalProperties' => false,
		) ) ),
		'sanitize_callback' => 'learning_resources_sanitize_workshop_materials',
		'auth_callback' => $auth,
	) );
}
add_action( 'init', 'learning_resources_register_tutorial_workshop_meta' );

function learning_resources_sanitize_string_list( $value ) {
	if ( ! is_array( $value ) ) { return array(); }
	return array_values( array_filter( array_map( 'sanitize_text_field', $value ), 'strlen' ) );
}

function learning_resources_sanitize_tutorial_steps( $value ) {
	if ( ! is_array( $value ) ) { return array(); }
	$steps = array();
	foreach ( $value as $step ) {
		if ( ! is_array( $step ) ) { continue; }
		$steps[] = array(
			'title'    => isset( $step['title'] ) ? sanitize_text_field( $step['title'] ) : '',
			'content'  => isset( $step['content'] ) ? wp_kses_post( $step['content'] ) : '',
			'code'     => isset( $step['code'] ) ? sanitize_textarea_field( $step['code'] ) : '',
			'language' => isset( $step['language'] ) ? sanitize_key( $step['language'] ) : '',
		);
	}
	return $steps;
}

function learning_resources_sanitize_workshop_format( $value ) {
	return in_array( $value, array( 'online', 'in_person', 'hybrid' ), true ) ? $value : 'online';
}

function learning_resources_sanitize_workshop_status( $value ) {
	return in_array( $value, array( 'open', 'waitlist', 'closed', 'cancelled' ), true ) ? $value : 'open';
}

/** Accepts YYYY-MM-DDTHH:MM (the browser datetime-local format) and returns it, or an empty string. */
function learning_resources_sanitize_datetime( $value ) {
	if ( ! is_string( $value ) ) { return ''; }
	$value = trim( $value );
	$date  = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $value );
	if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $value ) { return ''; }
	return $value;
}

/** Accepts an IANA timezone identifier such as Europe/London, or an empty string. */
function learning_resources_sanitize_timezone( $value ) {
	return ( is_string( $value ) && in_array( $value, timezone_identifiers_list(), true ) ) ? $value : '';
}

function learning_resources_sanitize_workshop_sessions( $value ) {
	if ( ! is_array( $value ) ) { return array(); }
	$items = array();
	foreach ( $value as $item ) {
		if ( ! is_array( $item ) ) { continue; }
		$items[] = array(
			'title'            => isset( $item['title'] ) ? sanitize_text_field( $item['title'] ) : '',
			'description'      => isset( $item['description'] ) ? sanitize_textarea_field( $item['description'] ) : '',
			'video_url'        => isset( $item['video_url'] ) ? esc_url_raw( $item['video_url'] ) : '',
			'duration_minutes' => isset( $item['duration_minutes'] ) ? absint( $item['duration_minutes'] ) : 0,
		);
	}
	return $items;
}

function learning_resources_sanitize_workshop_materials( $value ) {
	if ( ! is_array( $value ) ) { return array(); }
	$items = array();
	foreach ( $value as $item ) {
		if ( ! is_array( $item ) ) { continue; }
		$items[] = array(
			'title' => isset( $item['title'] ) ? sanitize_text_field( $item['title'] ) : '',
			'url'   => isset( $item['url'] ) ? esc_url_raw( $item['url'] ) : '',
		);
	}
	return $items;
}
