<?php
/**
 * Cookie-free view counts and learning-path progress.
 *
 * Pages are usually served from a page cache, so PHP does not run for most visitors. A tiny script
 * (assets/js/track.js) sends one ping per page view to a REST endpoint instead. Only daily totals
 * are stored. Off by default (Settings > Learning Resources).
 *
 * Metrics in lr_daily_stats:
 * - view:      a view of a tutorial, workshop or post.
 * - continued: on a tutorial, someone went straight on to the next tutorial in the same Module
 *              (detected from the same-site referrer, so no cookies or IDs are needed).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function learning_resources_reports_post_types() {
	return (array) apply_filters( 'learning_resources_reports_post_types', array( 'tutorial', 'workshop', 'post' ) );
}

function learning_resources_reports_enqueue_tracker() {
	if ( ! learning_resources_reports_tracking_enabled() || ! is_singular( learning_resources_reports_post_types() ) || is_preview() ) {
		return;
	}
	// Editors are not counted (their pages are not cached, so this check is reliable).
	if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
		return;
	}
	wp_enqueue_script( 'learning-resources-track', plugins_url( 'assets/js/track.js', LEARNING_RESOURCES_FILE ), array(), LEARNING_RESOURCES_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_add_inline_script( 'learning-resources-track', 'window.learningResourcesTrack = ' . wp_json_encode( array(
		'endpoint' => esc_url_raw( rest_url( 'learning-resources/v1/hit' ) ),
		'post'     => get_queried_object_id(),
	) ) . ';', 'before' );
}
add_action( 'wp_enqueue_scripts', 'learning_resources_reports_enqueue_tracker' );

/** Tutorials in a Module, in lesson order. Cached for a few minutes. */
function learning_resources_reports_module_lessons( $term_id ) {
	$key = 'lr_module_lessons_' . (int) $term_id;
	$ids = wp_cache_get( $key, 'learning-resources' );
	if ( false === $ids ) {
		$ids = get_posts( array(
			'post_type'        => 'tutorial',
			'post_status'      => 'publish',
			'posts_per_page'   => 200,
			'fields'           => 'ids',
			'orderby'          => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			'tax_query'        => array( array( 'taxonomy' => 'learning_module', 'terms' => (int) $term_id ) ),
			'suppress_filters' => false,
		) );
		$ids = array_map( 'intval', (array) $ids );
		wp_cache_set( $key, $ids, 'learning-resources', 5 * MINUTE_IN_SECONDS );
	}
	return $ids;
}

/** The next tutorial after $post_id in any Module it belongs to, or 0. */
function learning_resources_reports_next_lesson( $post_id ) {
	$terms = wp_get_post_terms( (int) $post_id, 'learning_module', array( 'fields' => 'ids' ) );
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term_id ) {
		$ids   = learning_resources_reports_module_lessons( $term_id );
		$index = array_search( (int) $post_id, $ids, true );
		if ( false !== $index && isset( $ids[ $index + 1 ] ) ) {
			return $ids[ $index + 1 ];
		}
	}
	return 0;
}

function learning_resources_reports_record_hit( WP_REST_Request $request ) {
	$done = new WP_REST_Response( null, 204 );
	if ( ! learning_resources_reports_tracking_enabled() ) {
		return $done;
	}
	$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( learning_resources_reports_is_bot( $user_agent ) ) {
		return $done;
	}
	$post_id = (int) $request->get_param( 'post' );
	$post    = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, learning_resources_reports_post_types(), true ) || post_password_required( $post ) ) {
		return $done;
	}

	// Count each visitor once per page per half hour. The key is a salted, daily-rotating hash; nothing identifying is stored.
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$seen = 'lr_hit_' . substr( hash_hmac( 'sha256', $ip . '|' . $user_agent . '|' . $post_id . '|' . current_time( 'Y-m-d' ), wp_salt( 'nonce' ) ), 0, 24 );
	if ( get_transient( $seen ) ) {
		return $done;
	}
	set_transient( $seen, 1, 30 * MINUTE_IN_SECONDS );

	learning_resources_reports_bump( $post_id, 'view' );

	// Learning-path progress: arrived from the previous lesson in the same Module.
	$ref = (string) $request->get_param( 'ref' );
	if ( 'tutorial' === $post->post_type && '' !== $ref && '/' === $ref[0] ) {
		$previous = url_to_postid( home_url( $ref ) );
		if ( $previous && $previous !== $post_id && 'tutorial' === get_post_type( $previous ) && learning_resources_reports_next_lesson( $previous ) === $post_id ) {
			learning_resources_reports_bump( $previous, 'continued' );
		}
	}
	return $done;
}

function learning_resources_reports_tracking_routes() {
	register_rest_route( 'learning-resources/v1', '/hit', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true', // Anonymous page-view ping; stores daily totals only.
		'args'                => array(
			'post' => array( 'type' => 'integer', 'required' => true ),
			'ref'  => array( 'type' => 'string', 'default' => '' ),
		),
		'callback'            => 'learning_resources_reports_record_hit',
	) );
}
add_action( 'rest_api_init', 'learning_resources_reports_tracking_routes' );

/** Every Module with its lessons as a funnel for the last $days days. */
function learning_resources_reports_path_funnels( $days ) {
	$views     = learning_resources_reports_totals( 'view', $days );
	$continued = learning_resources_reports_totals( 'continued', $days );
	$terms     = get_terms( array( 'taxonomy' => 'learning_module', 'hide_empty' => true ) );
	$out       = array();
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$steps = array();
		foreach ( learning_resources_reports_module_lessons( $term->term_id ) as $id ) {
			$steps[] = array( 'id' => $id, 'title' => get_the_title( $id ), 'views' => isset( $views[ $id ] ) ? $views[ $id ] : 0, 'continued' => isset( $continued[ $id ] ) ? $continued[ $id ] : 0 );
		}
		if ( count( $steps ) > 1 ) {
			$out[] = array( 'id' => $term->term_id, 'slug' => $term->slug, 'name' => $term->name, 'steps' => learning_resources_reports_funnel( $steps ) );
		}
	}
	return $out;
}
