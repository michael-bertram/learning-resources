<?php
/**
 * Workshop Registration block.
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$lr_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $lr_post_id && isset( $_GET['post_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- editor preview only.
	$lr_post_id = (int) $_GET['post_id']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}
if ( ! $lr_post_id || 'workshop' !== get_post_type( $lr_post_id ) ) {
	return;
}

$lr_button   = '' !== trim( (string) $attributes['buttonText'] ) ? $attributes['buttonText'] : __( 'Register', 'learning-resources' );
$lr_waitlist = '' !== trim( (string) $attributes['waitlistText'] ) ? $attributes['waitlistText'] : __( 'Join the waitlist', 'learning-resources' );
$lr_wrapper  = get_block_wrapper_attributes( array( 'class' => 'lr-register', 'id' => 'register' ) );

// An external registration URL takes over: just link to it.
$lr_external = (string) get_post_meta( $lr_post_id, 'workshop_registration_url', true );
if ( $lr_external ) {
	printf( '<div %1$s><a class="lr-register__link wp-element-button" href="%2$s" rel="noopener">%3$s</a></div>', $lr_wrapper, esc_url( $lr_external ), esc_html( $lr_button ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wrapper attributes are escaped by core.
	return;
}

list( $lr_open, $lr_reason ) = learning_resources_workshop_registration_state( $lr_post_id );
if ( ! $lr_open ) {
	$lr_text = 'past' === $lr_reason ? __( 'This workshop has already taken place.', 'learning-resources' ) : ( 'cancelled' === $lr_reason ? __( 'This workshop has been cancelled.', 'learning-resources' ) : __( 'Registration is closed.', 'learning-resources' ) );
	printf( '<div %1$s><p class="lr-register__closed">%2$s</p></div>', $lr_wrapper, esc_html( $lr_text ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}

$lr_full = 'waitlist' === learning_resources_workshop_next_registration_status( $lr_post_id );

// Result of a no-JavaScript submission.
$lr_notice = '';
$lr_code   = isset( $_GET['lr_reg'] ) ? sanitize_key( wp_unslash( $_GET['lr_reg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $lr_code ) {
	$lr_messages = array(
		'registered'          => array( 'ok', learning_resources_registration_message( array( 'status' => 'registered' ) ) ),
		'waitlist'            => array( 'ok', learning_resources_registration_message( array( 'status' => 'waitlist' ) ) ),
		'existing_registered' => array( 'ok', learning_resources_registration_message( array( 'status' => 'registered', 'existing' => true ) ) ),
		'existing_waitlist'   => array( 'ok', learning_resources_registration_message( array( 'status' => 'waitlist', 'existing' => true ) ) ),
		'lr_email'            => array( 'error', __( 'Please enter a valid email address.', 'learning-resources' ) ),
		'lr_name'             => array( 'error', __( 'Please enter your name.', 'learning-resources' ) ),
		'lr_consent'          => array( 'error', __( 'Please agree to us storing your details for this workshop.', 'learning-resources' ) ),
		'lr_rate'             => array( 'error', __( 'Too many attempts. Please wait a few minutes and try again.', 'learning-resources' ) ),
	);
	$lr_message = isset( $lr_messages[ $lr_code ] ) ? $lr_messages[ $lr_code ] : array( 'error', __( 'Sorry, something went wrong. Please try again.', 'learning-resources' ) );
	$lr_notice  = sprintf( '<p class="lr-register__message is-%1$s" role="status">%2$s</p>', esc_attr( $lr_message[0] ), esc_html( $lr_message[1] ) );
}

$lr_privacy = get_privacy_policy_url();
$lr_uid     = 'lr-register-' . $lr_post_id;
?>
<div <?php echo $lr_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<form class="lr-register__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-endpoint="<?php echo esc_url( rest_url( 'learning-resources/v1/workshops/' . $lr_post_id . '/registrations' ) ); ?>" novalidate>
		<input type="hidden" name="action" value="learning_resources_register">
		<input type="hidden" name="workshop" value="<?php echo (int) $lr_post_id; ?>">
		<input type="hidden" name="ref" value="">
		<input type="hidden" name="utm" value="">
		<?php if ( $lr_full ) : ?>
			<p class="lr-register__full"><?php esc_html_e( 'This workshop is full. Join the waitlist and we will email you if a place opens up.', 'learning-resources' ); ?></p>
		<?php endif; ?>
		<p class="lr-register__field">
			<label for="<?php echo esc_attr( $lr_uid ); ?>-name"><?php esc_html_e( 'Name', 'learning-resources' ); ?></label>
			<input id="<?php echo esc_attr( $lr_uid ); ?>-name" type="text" name="name" autocomplete="name" required maxlength="190">
		</p>
		<p class="lr-register__field">
			<label for="<?php echo esc_attr( $lr_uid ); ?>-email"><?php esc_html_e( 'Email', 'learning-resources' ); ?></label>
			<input id="<?php echo esc_attr( $lr_uid ); ?>-email" type="email" name="email" autocomplete="email" required maxlength="190">
		</p>
		<p class="lr-register__hp" aria-hidden="true">
			<label for="<?php echo esc_attr( $lr_uid ); ?>-website"><?php esc_html_e( 'Leave this empty', 'learning-resources' ); ?></label>
			<input id="<?php echo esc_attr( $lr_uid ); ?>-website" type="text" name="website" tabindex="-1" autocomplete="off">
		</p>
		<p class="lr-register__consent">
			<label><input type="checkbox" name="consent" value="1" required>
			<?php
			if ( $lr_privacy ) {
				/* translators: %s: privacy policy URL */
				echo wp_kses( sprintf( __( 'Store my name and email to manage my place and email me about this workshop. <a href="%s">Privacy policy</a>', 'learning-resources' ), esc_url( $lr_privacy ) ), array( 'a' => array( 'href' => array() ) ) );
			} else {
				esc_html_e( 'Store my name and email to manage my place and email me about this workshop.', 'learning-resources' );
			}
			?>
			</label>
		</p>
		<p class="lr-register__actions">
			<button type="submit" class="lr-register__button wp-element-button"><?php echo esc_html( $lr_full ? $lr_waitlist : $lr_button ); ?></button>
		</p>
		<div class="lr-register__live" aria-live="polite"><?php echo $lr_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></div>
	</form>
</div>
