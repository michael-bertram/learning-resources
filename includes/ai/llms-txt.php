<?php
/** Optional /llms.txt: a Markdown index of the site's learning content. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function learning_resources_llms_register_rewrite() {
	if ( learning_resources_ai_enabled( 'llms_txt' ) ) {
		add_rewrite_rule( '^llms\.txt$', 'index.php?learning_resources_llms=1', 'top' );
	}
	if ( get_option( 'learning_resources_flush_rewrite' ) ) {
		flush_rewrite_rules( false );
		delete_option( 'learning_resources_flush_rewrite' );
	}
}
add_action( 'init', 'learning_resources_llms_register_rewrite', 99 );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'learning_resources_llms';
	return $vars;
} );

// Stop WordPress adding a trailing slash to /llms.txt.
add_filter( 'redirect_canonical', function ( $redirect ) {
	return get_query_var( 'learning_resources_llms' ) ? false : $redirect;
} );

function learning_resources_llms_entry( $title, $url, $description = '' ) {
	$title = str_replace( array( '[', ']' ), array( '\\[', '\\]' ), wp_strip_all_tags( $title ) );
	$line  = '- [' . $title . '](' . $url . ')';
	return '' !== $description ? $line . ': ' . $description : $line;
}

function learning_resources_build_llms_txt() {
	$lines   = array();
	$lines[] = '# ' . wp_strip_all_tags( get_bloginfo( 'name' ) );
	$tagline = wp_strip_all_tags( get_bloginfo( 'description' ) );
	if ( '' !== $tagline ) {
		$lines[] = '';
		$lines[] = '> ' . $tagline;
	}

	$modules = get_terms( array( 'taxonomy' => 'learning_module', 'hide_empty' => true, 'number' => 100 ) );
	if ( ! is_wp_error( $modules ) && $modules ) {
		$lines[] = '';
		$lines[] = '## Learning paths';
		foreach ( $modules as $module ) {
			$link = get_term_link( $module );
			if ( ! is_wp_error( $link ) ) {
				$lines[] = learning_resources_llms_entry( $module->name, $link, learning_resources_one_line( $module->description ) );
			}
		}
	}

	$sections = array(
		'Tutorials' => array( 'post_type' => 'tutorial', 'orderby' => 'menu_order title', 'order' => 'ASC', 'posts_per_page' => 200 ),
		'Upcoming workshops' => array(
			'post_type' => 'workshop', 'posts_per_page' => 50, 'meta_key' => 'workshop_start', 'orderby' => 'meta_value', 'order' => 'ASC',
			'meta_query' => array( array( 'key' => 'workshop_start', 'value' => wp_date( 'Y-m-d\TH:i' ), 'compare' => '>=', 'type' => 'CHAR' ) ),
		),
		'Insights' => array( 'post_type' => 'post', 'orderby' => 'date', 'order' => 'DESC', 'posts_per_page' => 30 ),
	);
	foreach ( $sections as $heading => $args ) {
		$query = new WP_Query( array_merge( array( 'post_status' => 'publish', 'has_password' => false, 'no_found_rows' => true ), $args ) );
		if ( ! $query->have_posts() ) {
			continue;
		}
		$lines[] = '';
		$lines[] = '## ' . $heading;
		foreach ( $query->posts as $post ) {
			$intro = '';
			if ( 'tutorial' === $post->post_type ) {
				$intro = (string) get_post_meta( $post->ID, 'tutorial_intro', true );
			}
			if ( '' === $intro ) {
				$intro = get_the_excerpt( $post );
			}
			$lines[] = learning_resources_llms_entry( get_the_title( $post ), get_permalink( $post ), learning_resources_one_line( $intro ) );
		}
	}

	return implode( "\n", $lines ) . "\n";
}

function learning_resources_serve_llms_txt() {
	if ( ! get_query_var( 'learning_resources_llms' ) ) {
		return;
	}
	if ( ! learning_resources_ai_enabled( 'llms_txt' ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		return;
	}

	$body = get_transient( 'learning_resources_llms_txt' );
	if ( false === $body ) {
		$body = learning_resources_build_llms_txt();
		set_transient( 'learning_resources_llms_txt', $body, HOUR_IN_SECONDS );
	}

	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'X-Content-Type-Options: nosniff' );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text built from escaped Markdown, not HTML.
	exit;
}
add_action( 'template_redirect', 'learning_resources_serve_llms_txt', 1 );

function learning_resources_llms_clear_cache() {
	delete_transient( 'learning_resources_llms_txt' );
}
foreach ( array( 'save_post', 'deleted_post', 'created_term', 'edited_term', 'delete_term' ) as $learning_resources_hook ) {
	add_action( $learning_resources_hook, 'learning_resources_llms_clear_cache' );
}
unset( $learning_resources_hook );
