<?php
/**
 * Test LLMS_Shortcodes_Blocks
 *
 * @package LifterLMS/Tests
 *
 * @group shortcodes
 * @group shortcodes_blocks
 *
 * @since 11.1.5
 */
class LLMS_Test_Shortcodes_Blocks extends LLMS_UnitTestCase {

	/**
	 * Attributes of each run of the test shortcode.
	 *
	 * @var array[]
	 */
	private $runs = array();

	/**
	 * Setup the test case.
	 *
	 * @since 11.1.5
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		$this->runs = array();
		add_shortcode(
			'llms_test_marker',
			function ( $atts ) {
				$this->runs[] = $atts;
				return 'MARKER';
			}
		);

		LLMS_Forms::instance()->install( true );
		update_option( 'lifterlms_enable_myaccount_registration', 'yes' );
		wp_set_current_user( 0 );

	}

	/**
	 * Tear down the test case.
	 *
	 * @since 11.1.5
	 *
	 * @return void
	 */
	public function tear_down() {

		putenv( 'REQUEST_METHOD' );
		$_POST = array();
		remove_shortcode( 'llms_test_marker' );

		parent::tear_down();

	}

	/**
	 * Posted values re-filled into a block's form and notices are not run as shortcodes by `the_content`.
	 *
	 * @since 11.1.5
	 *
	 * @return void
	 */
	public function test_render_block_posted_values_are_not_run_as_shortcodes() {

		putenv( 'REQUEST_METHOD=POST' );
		$_POST = array( 'email_address' => '[llms_test_marker field=1]' );
		llms_add_notice( 'The email address "[llms_test_marker notice=1]" is not valid.', 'error' );

		$html = apply_filters( 'the_content', '<!-- wp:llms/registration /-->' );

		$this->assertSame( array(), $this->runs );
		$this->assertStringContainsString( 'value="&#91;llms_test_marker field=1&#93;"', $html );
		$this->assertStringContainsString( '&#91;llms_test_marker notice=1&#93;', $html );

	}

	/**
	 * Inline scripts in block output keep their brackets.
	 *
	 * @since 11.1.5
	 *
	 * @return void
	 */
	public function test_render_block_keeps_script_brackets() {

		$action = function () {
			echo '<script>var llmsTest = [1,2];</script><p>[x]</p>';
		};
		add_action( 'lifterlms_before_person_register_form', $action );

		$html = apply_filters( 'the_content', '<!-- wp:llms/registration /-->' );

		remove_action( 'lifterlms_before_person_register_form', $action );

		$this->assertStringContainsString( '<script>var llmsTest = [1,2];</script><p>&#91;x&#93;</p>', $html );

	}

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

	/**
	 * Test that the Courses block uses its columns attribute.
	 *
	 * @return void
	 */
	public function test_courses_block_columns() {

		$this->factory->course->create( array( 'sections' => 0 ) );

		$default = llms_get_loop_columns();
		$html    = do_blocks( '<!-- wp:llms/courses {"columns":4} /-->' );

		$this->assertStringContainsString( 'cols-4', $html );
		$this->assertSame( $default, llms_get_loop_columns() );

	}

	/**
	 * Test that the Memberships block uses its columns attribute.
	 *
	 * @return void
	 */
	public function test_memberships_block_columns() {

		$this->factory->post->create(
			array(
				'post_type'  => 'llms_membership',
				'post_title' => 'Test Membership',
			)
		);

		$default = llms_get_loop_columns();
		$html    = do_blocks( '<!-- wp:llms/memberships {"columns":2} /-->' );

		$this->assertStringContainsString( 'cols-2', $html );
		$this->assertSame( $default, llms_get_loop_columns() );

	}

	/**
	 * Test that invalid block column values fall back to the existing filter and default.
	 *
	 * @return void
	 */
	public function test_block_invalid_columns_fallback() {

		$this->factory->course->create( array( 'sections' => 0 ) );

		$default = llms_get_loop_columns();
		$html    = do_blocks( '<!-- wp:llms/courses {"columns":7} /-->' );

		$this->assertStringContainsString( 'cols-' . $default, $html );

	}

	/**
	 * Test that a block columns attribute overrides the global filter and restores it after rendering.
	 *
	 * @return void
	 */
	public function test_block_columns_overrides_and_restores_filter() {

		$this->factory->course->create( array( 'sections' => 0 ) );

		$filter = static function () {
			return 2;
		};

		add_filter( 'lifterlms_loop_columns', $filter );

		try {

			$html = do_blocks( '<!-- wp:llms/courses {"columns":5} /-->' );
			$this->assertStringContainsString( 'cols-5', $html );
			$this->assertSame( 2, llms_get_loop_columns() );

		} finally {

			remove_filter( 'lifterlms_loop_columns', $filter );

		}

	}

}
