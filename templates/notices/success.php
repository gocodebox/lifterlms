<?php
/**
 * Show success notices
 *
 * @package     Lifterlms/Templates
 *
 * @since       1.0.0
 * @since       [version] Escape the message with `wp_kses_post()`.
 * @version     [version]
 */

defined( 'ABSPATH' ) || exit;

if ( ! $messages ) {
	return;
}
?>
<?php do_action( 'lifterlms_before_success_notices' ); ?>
<?php foreach ( $messages as $message ) : ?>
	<div class="llms-notice llms-success"><?php echo wp_kses_post( $message ); ?></div>
<?php endforeach; ?>
<?php do_action( 'lifterlms_after_success_notices' ); ?>
