<?php
/**
 * Upgrade routines.
 *
 * 0.3.0: meta keys lost their leading underscore so they can be used with block bindings.
 *        Existing values are copied to the new keys and the old keys are removed.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Old meta key => new meta key. */
function learning_resources_legacy_meta_map() {
	return array(
		'_learning_resource_type'       => 'learning_resource_type',
		'_learning_resource_duration'   => 'learning_resource_duration',
		'_learning_resource_difficulty' => 'learning_resource_difficulty',
		'_learning_resource_objectives' => 'learning_resource_objectives',
		'_tutorial_intro'               => 'tutorial_intro',
		'_tutorial_duration'            => 'tutorial_duration',
		'_tutorial_prerequisites'       => 'tutorial_prerequisites',
		'_tutorial_outcomes'            => 'tutorial_outcomes',
		'_tutorial_steps'               => 'tutorial_steps',
		'_workshop_facilitator_name'    => 'workshop_facilitator_name',
		'_workshop_facilitator_bio'     => 'workshop_facilitator_bio',
		'_workshop_format'              => 'workshop_format',
		'_workshop_venue'               => 'workshop_venue',
		'_workshop_sessions'            => 'workshop_sessions',
		'_workshop_materials'           => 'workshop_materials',
	);
}

/** Moves values from the legacy keys to the new keys using the metadata API, so caches stay correct. */
function learning_resources_migrate_meta_keys() {
	global $wpdb;

	foreach ( learning_resources_legacy_meta_map() as $old_key => $new_key ) {
		$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $old_key ) );
		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			// Never overwrite a value that already exists under the new key.
			if ( ! metadata_exists( 'post', $post_id, $new_key ) ) {
				update_post_meta( $post_id, $new_key, get_post_meta( $post_id, $old_key, true ) );
			}
			delete_post_meta( $post_id, $old_key );
		}
	}
}

function learning_resources_maybe_upgrade() {
	$installed = get_option( 'learning_resources_version', '0' );
	if ( version_compare( $installed, LEARNING_RESOURCES_VERSION, '>=' ) ) {
		return;
	}

	if ( version_compare( $installed, '0.3.0', '<' ) ) {
		learning_resources_migrate_meta_keys();
	}
	learning_resources_seed_levels();

	update_option( 'learning_resources_version', LEARNING_RESOURCES_VERSION );
}
// After post types, taxonomies and meta are registered (init priorities 5 and 10).
add_action( 'init', 'learning_resources_maybe_upgrade', 20 );
