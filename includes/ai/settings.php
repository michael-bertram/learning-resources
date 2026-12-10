<?php
/** Settings for the optional AI and agent features (Settings > Learning Resources). */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function learning_resources_ai_defaults() {
	return array(
		'schema'    => 1, // JSON-LD structured data for tutorials, workshops and posts.
		'abilities' => 1, // Read-only abilities for the WordPress Abilities API (WordPress 6.9+).
		'llms_txt'  => 0, // Serve /llms.txt. Off by default: the standard is still emerging.
	);
}

function learning_resources_ai_options() {
	$saved = get_option( 'learning_resources_ai', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), learning_resources_ai_defaults() );
}

/** Whether a feature ("schema", "abilities" or "llms_txt") is on. Filterable so hosts and themes can force it. */
function learning_resources_ai_enabled( $feature ) {
	$options = learning_resources_ai_options();
	$enabled = ! empty( $options[ $feature ] );
	return (bool) apply_filters( 'learning_resources_ai_feature_enabled', $enabled, $feature );
}

function learning_resources_ai_sanitize_options( $input ) {
	$input     = is_array( $input ) ? $input : array();
	$sanitized = array();
	foreach ( learning_resources_ai_defaults() as $key => $default ) {
		$sanitized[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
	}
	return $sanitized;
}

function learning_resources_ai_register_settings() {
	register_setting( 'learning_resources_ai', 'learning_resources_ai', array(
		'type'              => 'array',
		'sanitize_callback' => 'learning_resources_ai_sanitize_options',
		'default'           => learning_resources_ai_defaults(),
	) );

	add_settings_section(
		'learning_resources_ai_section',
		__( 'AI and agent features', 'learning-resources' ),
		function () {
			echo '<p>' . esc_html__( 'Optional features that make learning content easier for AI tools and agents to read and use. Only published, public content is exposed.', 'learning-resources' ) . '</p>';
		},
		'learning-resources'
	);

	$fields = array(
		'schema'    => array( __( 'Structured data', 'learning-resources' ), __( 'Add schema.org JSON-LD to tutorials (LearningResource and HowTo), workshops (Event) and, when no SEO plugin is active, posts (BlogPosting).', 'learning-resources' ) ),
		'abilities' => array( __( 'Abilities API', 'learning-resources' ), __( 'Register read-only abilities (list workshops, search tutorials, get a learning path) so AI clients can query content through the Abilities API and the MCP Adapter. Needs WordPress 6.9 or later.', 'learning-resources' ) ),
		'llms_txt'  => array( __( 'llms.txt', 'learning-resources' ), __( 'Serve a Markdown index of learning paths, tutorials, workshops and recent posts at /llms.txt.', 'learning-resources' ) ),
	);
	foreach ( $fields as $key => $field ) {
		add_settings_field(
			'learning_resources_ai_' . $key,
			$field[0],
			function () use ( $key, $field ) {
				$options = learning_resources_ai_options();
				printf(
					'<label><input type="checkbox" name="learning_resources_ai[%1$s]" value="1" %2$s> %3$s</label>',
					esc_attr( $key ),
					checked( ! empty( $options[ $key ] ), true, false ),
					esc_html( $field[1] )
				);
			},
			'learning-resources',
			'learning_resources_ai_section'
		);
	}
}
add_action( 'admin_init', 'learning_resources_ai_register_settings' );

function learning_resources_ai_settings_menu() {
	add_options_page(
		__( 'Learning Resources', 'learning-resources' ),
		__( 'Learning Resources', 'learning-resources' ),
		'manage_options',
		'learning-resources',
		'learning_resources_ai_render_settings_page'
	);
}
add_action( 'admin_menu', 'learning_resources_ai_settings_menu' );

function learning_resources_ai_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'Learning Resources', 'learning-resources' ) . '</h1>';
	echo '<form action="options.php" method="post">';
	settings_fields( 'learning_resources_ai' );
	do_settings_sections( 'learning-resources' );
	submit_button();
	echo '</form></div>';
}

/** The llms.txt rewrite rule depends on a setting, so ask for a rewrite flush when it changes. */
function learning_resources_ai_flag_rewrite_flush( $old_value, $value ) {
	$old = is_array( $old_value ) ? $old_value : array();
	$new = is_array( $value ) ? $value : array();
	if ( (int) ( isset( $old['llms_txt'] ) ? $old['llms_txt'] : 0 ) !== (int) ( isset( $new['llms_txt'] ) ? $new['llms_txt'] : 0 ) ) {
		update_option( 'learning_resources_flush_rewrite', 1 );
	}
}
add_action( 'update_option_learning_resources_ai', 'learning_resources_ai_flag_rewrite_flush', 10, 2 );
add_action( 'add_option_learning_resources_ai', function ( $option, $value ) {
	learning_resources_ai_flag_rewrite_flush( array(), $value );
}, 10, 2 );
