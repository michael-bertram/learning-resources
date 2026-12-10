<?php
/**
 * Learning taxonomies.
 *
 * - learning_module: Modules, used as Learning Paths. Order lessons inside a Module with menu_order.
 * - learning_level:  Beginner, Intermediate, Advanced (seeded on activation and upgrade).
 * - learning_topic:  Free-form topics such as Web, APIs or Databases.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function learning_resources_content_types() {
	return array( 'learning_resource', 'tutorial', 'workshop' );
}

function learning_resources_register_taxonomy() {
	$labels = array(
		'name' => __( 'Modules', 'learning-resources' ), 'singular_name' => __( 'Module', 'learning-resources' ),
		'search_items' => __( 'Search Modules', 'learning-resources' ), 'all_items' => __( 'All Modules', 'learning-resources' ),
		'parent_item' => __( 'Parent Module', 'learning-resources' ), 'parent_item_colon' => __( 'Parent Module:', 'learning-resources' ),
		'edit_item' => __( 'Edit Module', 'learning-resources' ), 'view_item' => __( 'View Module', 'learning-resources' ),
		'update_item' => __( 'Update Module', 'learning-resources' ), 'add_new_item' => __( 'Add New Module', 'learning-resources' ),
		'new_item_name' => __( 'New Module Name', 'learning-resources' ), 'menu_name' => __( 'Modules', 'learning-resources' ),
	);
	register_taxonomy( 'learning_module', learning_resources_content_types(), array(
		'labels' => $labels, 'public' => true, 'hierarchical' => true, 'show_ui' => true,
		'show_admin_column' => true, 'show_in_rest' => true, 'rest_base' => 'learning-modules',
		'rewrite' => array( 'slug' => 'learning-module', 'with_front' => false ),
	) );

	register_taxonomy( 'learning_level', learning_resources_content_types(), array(
		'labels' => array(
			'name' => __( 'Levels', 'learning-resources' ), 'singular_name' => __( 'Level', 'learning-resources' ),
			'search_items' => __( 'Search Levels', 'learning-resources' ), 'all_items' => __( 'All Levels', 'learning-resources' ),
			'edit_item' => __( 'Edit Level', 'learning-resources' ), 'view_item' => __( 'View Level', 'learning-resources' ),
			'update_item' => __( 'Update Level', 'learning-resources' ), 'add_new_item' => __( 'Add New Level', 'learning-resources' ),
			'new_item_name' => __( 'New Level Name', 'learning-resources' ), 'menu_name' => __( 'Levels', 'learning-resources' ),
		),
		'public' => true, 'hierarchical' => true, 'show_ui' => true, 'show_admin_column' => true,
		'show_in_rest' => true, 'rest_base' => 'learning-levels',
		'rewrite' => array( 'slug' => 'learning-level', 'with_front' => false ),
	) );

	register_taxonomy( 'learning_topic', learning_resources_content_types(), array(
		'labels' => array(
			'name' => __( 'Topics', 'learning-resources' ), 'singular_name' => __( 'Topic', 'learning-resources' ),
			'search_items' => __( 'Search Topics', 'learning-resources' ), 'all_items' => __( 'All Topics', 'learning-resources' ),
			'popular_items' => __( 'Popular Topics', 'learning-resources' ),
			'edit_item' => __( 'Edit Topic', 'learning-resources' ), 'view_item' => __( 'View Topic', 'learning-resources' ),
			'update_item' => __( 'Update Topic', 'learning-resources' ), 'add_new_item' => __( 'Add New Topic', 'learning-resources' ),
			'new_item_name' => __( 'New Topic Name', 'learning-resources' ), 'menu_name' => __( 'Topics', 'learning-resources' ),
			'separate_items_with_commas' => __( 'Separate topics with commas', 'learning-resources' ),
			'add_or_remove_items' => __( 'Add or remove topics', 'learning-resources' ),
			'choose_from_most_used' => __( 'Choose from the most used topics', 'learning-resources' ),
		),
		'public' => true, 'hierarchical' => false, 'show_ui' => true, 'show_admin_column' => true,
		'show_in_rest' => true, 'rest_base' => 'learning-topics',
		'rewrite' => array( 'slug' => 'learning-topic', 'with_front' => false ),
	) );
}
add_action( 'init', 'learning_resources_register_taxonomy', 5 );

/** Creates the default Level terms if they do not exist. Call after the taxonomy is registered. */
function learning_resources_seed_levels() {
	$levels = array(
		'beginner'     => __( 'Beginner', 'learning-resources' ),
		'intermediate' => __( 'Intermediate', 'learning-resources' ),
		'advanced'     => __( 'Advanced', 'learning-resources' ),
	);
	foreach ( $levels as $slug => $name ) {
		if ( ! term_exists( $slug, 'learning_level' ) ) {
			wp_insert_term( $name, 'learning_level', array( 'slug' => $slug ) );
		}
	}
}
