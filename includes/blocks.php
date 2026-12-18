<?php
/** Block registration. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function learning_resources_register_blocks() {
	register_block_type( LEARNING_RESOURCES_DIR . 'blocks/tutorial-steps' );
	register_block_type( LEARNING_RESOURCES_DIR . 'blocks/workshop-register' );
}
add_action( 'init', 'learning_resources_register_blocks' );
