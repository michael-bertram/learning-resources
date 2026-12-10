<?php
/**
 * Read-only abilities for the WordPress Abilities API (WordPress 6.9+).
 *
 * With the MCP Adapter plugin active, AI clients can discover and call these as tools:
 *   learning-resources/list-workshops
 *   learning-resources/search-tutorials
 *   learning-resources/get-learning-path
 *
 * Every ability only returns published, non-password-protected content.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function learning_resources_register_ability_category() {
	if ( ! function_exists( 'wp_register_ability_category' ) || ! learning_resources_ai_enabled( 'abilities' ) ) {
		return;
	}
	wp_register_ability_category( 'learning-resources', array(
		'label'       => __( 'Learning Resources', 'learning-resources' ),
		'description' => __( 'Read-only access to tutorials, workshops and learning paths.', 'learning-resources' ),
	) );
}
add_action( 'wp_abilities_api_categories_init', 'learning_resources_register_ability_category' );

function learning_resources_ability_meta() {
	return array(
		'show_in_rest' => true,
		'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		// Opt in to the MCP Adapter's default server. `public` is the newer, channel-neutral flag.
		'public'       => true,
		'mcp'          => array( 'public' => true ),
	);
}

function learning_resources_register_abilities() {
	if ( ! function_exists( 'wp_register_ability' ) || ! learning_resources_ai_enabled( 'abilities' ) ) {
		return;
	}

	wp_register_ability( 'learning-resources/list-workshops', array(
		'label'               => __( 'List workshops', 'learning-resources' ),
		'description'         => __( 'Lists published workshops with date, format, venue, seats and registration details. Defaults to upcoming workshops, soonest first.', 'learning-resources' ),
		'category'            => 'learning-resources',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array(
				'scope'  => array( 'type' => 'string', 'enum' => array( 'upcoming', 'past' ), 'default' => 'upcoming', 'description' => 'Whether to list upcoming or past workshops.' ),
				'format' => array( 'type' => 'string', 'enum' => array( 'online', 'in_person', 'hybrid' ), 'description' => 'Only workshops with this delivery format.' ),
				'topic'  => array( 'type' => 'string', 'description' => 'Topic slug to filter by.' ),
				'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10 ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
		'execute_callback'    => 'learning_resources_ability_list_workshops',
		'permission_callback' => '__return_true',
		'meta'                => learning_resources_ability_meta(),
	) );

	wp_register_ability( 'learning-resources/search-tutorials', array(
		'label'               => __( 'Search tutorials', 'learning-resources' ),
		'description'         => __( 'Finds published tutorials by keyword, level, topic or learning path (module). Without a query, results follow lesson order.', 'learning-resources' ),
		'category'            => 'learning-resources',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array(
				'query'  => array( 'type' => 'string', 'description' => 'Keywords to search for.' ),
				'level'  => array( 'type' => 'string', 'description' => 'Level slug: beginner, intermediate or advanced.' ),
				'topic'  => array( 'type' => 'string', 'description' => 'Topic slug.' ),
				'module' => array( 'type' => 'string', 'description' => 'Learning path (module) slug.' ),
				'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10 ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
		'execute_callback'    => 'learning_resources_ability_search_tutorials',
		'permission_callback' => '__return_true',
		'meta'                => learning_resources_ability_meta(),
	) );

	wp_register_ability( 'learning-resources/get-learning-path', array(
		'label'               => __( 'Get a learning path', 'learning-resources' ),
		'description'         => __( 'Returns a learning path (module) with its tutorials and workshops in lesson order.', 'learning-resources' ),
		'category'            => 'learning-resources',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array(
				'module' => array( 'type' => 'string', 'description' => 'Learning path (module) slug.' ),
			),
			'required'             => array( 'module' ),
			'additionalProperties' => false,
		),
		'output_schema'       => array( 'type' => 'object' ),
		'execute_callback'    => 'learning_resources_ability_get_learning_path',
		'permission_callback' => '__return_true',
		'meta'                => learning_resources_ability_meta(),
	) );
}
add_action( 'wp_abilities_api_init', 'learning_resources_register_abilities' );

function learning_resources_ability_limit( $input, $default = 10 ) {
	return max( 1, min( 50, isset( $input['limit'] ) ? (int) $input['limit'] : $default ) );
}

function learning_resources_ability_workshop_item( $post ) {
	$meta = function ( $key ) use ( $post ) { return get_post_meta( $post->ID, $key, true ); };
	$total = (int) $meta( 'workshop_seats_total' );
	return array(
		'id'                => $post->ID,
		'title'             => get_the_title( $post ),
		'url'               => get_permalink( $post ),
		'summary'           => learning_resources_one_line( get_the_excerpt( $post ), 40 ),
		'start'             => $meta( 'workshop_start' ),
		'end'               => $meta( 'workshop_end' ),
		'timezone'          => $meta( 'workshop_timezone' ),
		'format'            => $meta( 'workshop_format' ),
		'venue'             => $meta( 'workshop_venue' ),
		'status'            => $meta( 'workshop_status' ),
		'seats_remaining'   => $total > 0 ? (int) $meta( 'workshop_seats_remaining' ) : null,
		'price'             => $meta( 'workshop_price' ),
		'registration_url'  => $meta( 'workshop_registration_url' ),
		'facilitator'       => $meta( 'workshop_facilitator_name' ),
		'topics'            => learning_resources_term_names( $post->ID, 'learning_topic' ),
		'modules'           => learning_resources_term_names( $post->ID, 'learning_module' ),
	);
}

function learning_resources_ability_tutorial_item( $post ) {
	$levels = learning_resources_term_names( $post->ID, 'learning_level' );
	$intro  = (string) get_post_meta( $post->ID, 'tutorial_intro', true );
	return array(
		'id'               => $post->ID,
		'title'            => get_the_title( $post ),
		'url'              => get_permalink( $post ),
		'summary'          => learning_resources_one_line( '' !== $intro ? $intro : get_the_excerpt( $post ), 40 ),
		'level'            => $levels ? $levels[0] : '',
		'duration_minutes' => (int) get_post_meta( $post->ID, 'tutorial_duration', true ),
		'lesson_order'     => (int) $post->menu_order,
		'topics'           => learning_resources_term_names( $post->ID, 'learning_topic' ),
		'modules'          => learning_resources_term_names( $post->ID, 'learning_module' ),
	);
}

function learning_resources_ability_list_workshops( $input = null ) {
	$input = is_array( $input ) ? $input : array();
	$scope = isset( $input['scope'] ) && 'past' === $input['scope'] ? 'past' : 'upcoming';

	$args = array(
		'post_type'      => 'workshop',
		'post_status'    => 'publish',
		'has_password'   => false,
		'posts_per_page' => learning_resources_ability_limit( $input ),
		'no_found_rows'  => true,
		'meta_key'       => 'workshop_start',
		'orderby'        => 'meta_value',
		'order'          => 'upcoming' === $scope ? 'ASC' : 'DESC',
		'meta_query'     => array(
			array( 'key' => 'workshop_start', 'value' => wp_date( 'Y-m-d\TH:i' ), 'compare' => 'upcoming' === $scope ? '>=' : '<', 'type' => 'CHAR' ),
		),
	);
	if ( ! empty( $input['format'] ) ) {
		$args['meta_query'][] = array( 'key' => 'workshop_format', 'value' => learning_resources_sanitize_workshop_format( $input['format'] ) );
	}
	if ( ! empty( $input['topic'] ) ) {
		$args['tax_query'] = array( array( 'taxonomy' => 'learning_topic', 'field' => 'slug', 'terms' => sanitize_title( $input['topic'] ) ) );
	}

	$query = new WP_Query( $args );
	return array_map( 'learning_resources_ability_workshop_item', $query->posts );
}

function learning_resources_ability_search_tutorials( $input = null ) {
	$input = is_array( $input ) ? $input : array();

	$args = array(
		'post_type'      => 'tutorial',
		'post_status'    => 'publish',
		'has_password'   => false,
		'posts_per_page' => learning_resources_ability_limit( $input ),
		'no_found_rows'  => true,
	);
	if ( ! empty( $input['query'] ) ) {
		$args['s'] = sanitize_text_field( $input['query'] );
	} else {
		$args['orderby'] = 'menu_order title';
		$args['order']   = 'ASC';
	}

	$tax_query = array();
	foreach ( array( 'level' => 'learning_level', 'topic' => 'learning_topic', 'module' => 'learning_module' ) as $field => $taxonomy ) {
		if ( ! empty( $input[ $field ] ) ) {
			$tax_query[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => sanitize_title( $input[ $field ] ) );
		}
	}
	if ( $tax_query ) {
		$args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax_query );
	}

	$query = new WP_Query( $args );
	return array_map( 'learning_resources_ability_tutorial_item', $query->posts );
}

function learning_resources_ability_get_learning_path( $input = null ) {
	$input = is_array( $input ) ? $input : array();
	$slug  = isset( $input['module'] ) ? sanitize_title( $input['module'] ) : '';
	$term  = $slug ? get_term_by( 'slug', $slug, 'learning_module' ) : false;
	if ( ! $term ) {
		return new WP_Error( 'learning_resources_module_not_found', __( 'No learning path with that slug.', 'learning-resources' ), array( 'status' => 404 ) );
	}

	$query = new WP_Query( array(
		'post_type'      => array( 'tutorial', 'workshop' ),
		'post_status'    => 'publish',
		'has_password'   => false,
		'posts_per_page' => 200,
		'no_found_rows'  => true,
		'orderby'        => 'menu_order title',
		'order'          => 'ASC',
		'tax_query'      => array( array( 'taxonomy' => 'learning_module', 'field' => 'term_id', 'terms' => $term->term_id, 'include_children' => false ) ),
	) );

	$items = array();
	foreach ( $query->posts as $index => $post ) {
		$item = 'workshop' === $post->post_type ? learning_resources_ability_workshop_item( $post ) : learning_resources_ability_tutorial_item( $post );
		$items[] = array_merge( array( 'position' => $index + 1, 'type' => $post->post_type ), $item );
	}

	$link = get_term_link( $term );
	return array(
		'name'        => $term->name,
		'slug'        => $term->slug,
		'description' => wp_strip_all_tags( $term->description ),
		'url'         => is_wp_error( $link ) ? '' : $link,
		'items'       => $items,
	);
}
