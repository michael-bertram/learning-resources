<?php
/**
 * Renders the Tutorial Steps block.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$lr_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
$lr_steps   = $lr_post_id ? learning_resources_get_tutorial_steps( $lr_post_id ) : array();
if ( empty( $lr_steps ) ) {
	return;
}

$lr_level     = isset( $attributes['headingLevel'] ) ? max( 2, min( 4, (int) $attributes['headingLevel'] ) ) : 2;
$lr_show_code = ! isset( $attributes['showCode'] ) || $attributes['showCode'];
$lr_wrapper   = get_block_wrapper_attributes( array( 'class' => 'learning-resources-tutorial-steps' ) );
?>
<div <?php echo $lr_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php foreach ( $lr_steps as $lr_index => $lr_step ) : ?>
		<?php
		$lr_anchor = learning_resources_step_anchor( $lr_step, $lr_index );
		$lr_title  = learning_resources_step_title( $lr_step, $lr_index );
		$lr_code   = isset( $lr_step['code'] ) ? (string) $lr_step['code'] : '';
		$lr_lang   = isset( $lr_step['language'] ) ? sanitize_html_class( $lr_step['language'] ) : '';
		?>
		<section id="<?php echo esc_attr( $lr_anchor ); ?>" class="learning-resources-tutorial-steps__step" aria-labelledby="<?php echo esc_attr( $lr_anchor ); ?>-title">
			<h<?php echo (int) $lr_level; ?> id="<?php echo esc_attr( $lr_anchor ); ?>-title" class="learning-resources-tutorial-steps__title">
				<span class="learning-resources-tutorial-steps__number"><?php echo (int) ( $lr_index + 1 ); ?>.</span>
				<?php echo esc_html( $lr_title ); ?>
			</h<?php echo (int) $lr_level; ?>>
			<?php if ( ! empty( $lr_step['content'] ) ) : ?>
				<div class="learning-resources-tutorial-steps__content"><?php echo wp_kses_post( wpautop( $lr_step['content'] ) ); ?></div>
			<?php endif; ?>
			<?php if ( $lr_show_code && '' !== trim( $lr_code ) ) : ?>
				<pre class="learning-resources-tutorial-steps__code"><code<?php echo '' !== $lr_lang ? ' class="language-' . esc_attr( $lr_lang ) . '"' : ''; ?>><?php echo esc_html( $lr_code ); ?></code></pre>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>
