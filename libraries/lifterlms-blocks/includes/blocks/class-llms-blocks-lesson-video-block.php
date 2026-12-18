<?php
/**
 * Lesson Video block.
 *
 * @package LifterLMS_Blocks/Blocks
 *
 * @since [version]
 * @version [version]
 *
 * @render_hook llms_lesson-video-block_render
 */

defined( 'ABSPATH' ) || exit;

/**
 * Outputs the lesson's featured video where the block is placed instead of at the top of the lesson.
 *
 * @since [version]
 */
class LLMS_Blocks_Lesson_Video_Block extends LLMS_Blocks_Abstract_Block {

	/**
	 * Block ID.
	 *
	 * @var string
	 */
	protected $id = 'lesson-video';

	/**
	 * Is block dynamic (rendered in PHP).
	 *
	 * @var bool
	 */
	protected $is_dynamic = true;

	/**
	 * Featured media type output by the block.
	 *
	 * @since [version]
	 * @var string
	 */
	protected $type = 'video';

	/**
	 * Add actions attached to the render function action.
	 *
	 * @since [version]
	 *
	 * @param array  $attributes Optional. Block attributes. Default empty array.
	 * @param string $content    Optional. Block content. Default empty string.
	 * @return void
	 */
	public function add_hooks( $attributes = array(), $content = '' ) {
		add_action( $this->get_render_hook(), array( $this, 'output' ), 10 );
	}

	/**
	 * Output the featured media where the block is placed.
	 *
	 * The block and the shortcode share the renderer, which only renders the
	 * first matching occurrence in the lesson content.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function output() {

		$switched = false;

		// In the editor, core permission-checks the ServerSideRender request's query post_id.
		$post_id = filter_input( INPUT_GET, 'post_id', FILTER_SANITIZE_NUMBER_INT );
		$post_id = absint( $post_id );
		if ( $post_id && $post_id !== get_the_ID() && get_post( $post_id ) ) {
			$GLOBALS['post'] = get_post( $post_id );
			setup_postdata( $GLOBALS['post'] );
			$switched = true;
		}

		llms_template_single_lesson_media( $this->type, 'inline', 'block' );

		if ( $switched ) {
			wp_reset_postdata();
		}
	}

	/**
	 * Remove actions attached to the render function action.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function remove_hooks() {
		remove_action( $this->get_render_hook(), array( $this, 'output' ), 10 );
	}

	/**
	 * Retrieve custom block attributes.
	 *
	 * @since [version]
	 *
	 * @return array
	 */
	/**
	 * Message shown in the editor when the lesson has no featured video.
	 *
	 * @since [version]
	 *
	 * @return string
	 */
	public function get_empty_render_message() {
		if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '';
		}
		return __( 'Add a Video Embed URL in the Lesson Settings to show the lesson video here.', 'lifterlms' );
	}
}

return new LLMS_Blocks_Lesson_Video_Block();
