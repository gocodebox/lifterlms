<?php
/**
 * LifterLMS Lesson Media Shortcode
 *
 * Shared implementation for the [lifterlms_lesson_video] and [lifterlms_lesson_audio] shortcodes.
 *
 * @package LifterLMS/Shortcodes/Classes
 *
 * @since [version]
 * @version [version]
 */

defined( 'ABSPATH' ) || exit;

/**
 * Outputs a lesson's featured media where the shortcode is placed.
 *
 * Only the first matching shortcode or block in the lesson content is rendered.
 * The featured medium is rendered at most once per lesson page.
 *
 * @since [version]
 */
abstract class LLMS_Shortcode_Lesson_Media extends LLMS_Shortcode {

	/**
	 * Featured media type output by the shortcode.
	 *
	 * @since [version]
	 * @var string
	 */
	protected $type = 'video';

	/**
	 * Retrieve the actual content of the shortcode.
	 *
	 * @since [version]
	 *
	 * @return string
	 */
	protected function get_output() {

		ob_start();
		llms_template_single_lesson_media( $this->type, 'inline', 'shortcode' );
		return ob_get_clean();
	}
}
