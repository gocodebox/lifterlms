<?php
/**
 * LifterLMS Lesson Video Shortcode
 *
 * [lifterlms_lesson_video]
 *
 * @package LifterLMS/Shortcodes/Classes
 *
 * @since [version]
 * @version [version]
 */

defined( 'ABSPATH' ) || exit;

/**
 * Outputs the lesson's featured video where the shortcode (or the Lesson Video block) is placed.
 *
 * Only the first shortcode or block in the lesson content is rendered.
 *
 * @since [version]
 */
class LLMS_Shortcode_Lesson_Video extends LLMS_Shortcode_Lesson_Media {

	/**
	 * Shortcode tag.
	 *
	 * @var string
	 */
	public $tag = 'lifterlms_lesson_video';

	/**
	 * Featured media type output by the shortcode.
	 *
	 * @var string
	 */
	protected $type = 'video';
}

return LLMS_Shortcode_Lesson_Video::instance();
