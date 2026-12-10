<?php
/**
 * Test LLMS_Shortcodes_Blocks
 *
 * @package LifterLMS/Tests
 *
 * @group shortcodes
 * @group shortcodes_blocks
 *
 * @since [version]
 */
class LLMS_Test_Shortcodes_Blocks extends LLMS_UnitTestCase {

	/**
	 * Test render_course_continue() outside of the editor: no sample for a student who is not enrolled.
	 *
	 * @return void
	 */
	public function test_render_course_continue_front_end() {

		$course_id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$GLOBALS['post'] = get_post( $this->factory->post->create() );

		$html = LLMS_Shortcodes_Blocks::instance()->render_course_continue( array( 'course_id' => $course_id ) );

		$this->assertSame( '', $html );

	}

	/**
	 * Test render_course_continue() in the editor preview.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_render_course_continue_editor_preview() {

		define( 'REST_REQUEST', true );

		global $wp;
		$wp->query_vars['rest_route'] = '/wp/v2/block-renderer/llms/course-continue';

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		$course_id       = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$page_id         = $this->factory->post->create( array( 'post_type' => 'page' ) );
		$GLOBALS['post'] = get_post( $page_id );
		$main            = LLMS_Shortcodes_Blocks::instance();

		// Sample is displayed for a user who is not enrolled.
		$html = $main->render_course_continue( array( 'course_id' => $course_id ) );
		$this->assertStringContainsString( 'llms-course-progress', $html );
		$this->assertStringContainsString( 'llms-progress-bar', $html );
		$this->assertStringContainsString( 'llms-course-continue-button', $html );

		// Course is inherited from the current post when no course is selected.
		$GLOBALS['post'] = get_post( $course_id );
		$this->assertStringContainsString( 'llms-course-continue-button', $main->render_course_continue( array() ) );

		// Not a course, and no parent course.
		$this->assertSame( '', $main->render_course_continue( array( 'course_id' => $page_id ) ) );

		// Nothing selected and the current post is not a course.
		$GLOBALS['post'] = get_post( $page_id );
		$this->assertSame( '', $main->render_course_continue( array() ) );

	}

}
