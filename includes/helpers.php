<?php
/** Small shared helpers. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Returns the saved steps for a tutorial as an array of normalised step arrays. */
function learning_resources_get_tutorial_steps( $post_id ) {
	$steps = get_post_meta( (int) $post_id, 'tutorial_steps', true );
	return is_array( $steps ) ? array_values( $steps ) : array();
}

/** Display title for a step, falling back to "Step N". */
function learning_resources_step_title( $step, $index ) {
	$title = isset( $step['title'] ) ? trim( (string) $step['title'] ) : '';
	/* translators: %d: step number. */
	return '' !== $title ? $title : sprintf( __( 'Step %d', 'learning-resources' ), $index + 1 );
}

/** Stable anchor id for a step, for example "step-2-sign-a-token". Shared by the block, JSON-LD and llms.txt. */
function learning_resources_step_anchor( $step, $index ) {
	$slug = sanitize_title( learning_resources_step_title( $step, $index ) );
	return 'step-' . ( $index + 1 ) . ( '' !== $slug ? '-' . $slug : '' );
}

/** Names of the terms a post has in a taxonomy, or an empty array. */
function learning_resources_term_names( $post_id, $taxonomy ) {
	$names = wp_get_post_terms( (int) $post_id, $taxonomy, array( 'fields' => 'names' ) );
	return is_wp_error( $names ) ? array() : $names;
}

/** Collapses text to a single plain line and trims it to a number of words. */
function learning_resources_one_line( $text, $words = 30 ) {
	$text = wp_strip_all_tags( (string) $text );
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	return wp_trim_words( $text, $words, '…' );
}
