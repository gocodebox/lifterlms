<?php
/**
 * Test LLMS_Elementor_Migrate
 *
 * @package LifterLMS/Tests
 *
 * @group elementor_migrate
 *
 * @since 11.1.0
 */
class LLMS_Test_Elementor_Migrate extends LLMS_UnitTestCase {

	/**
	 * Original value of `$pagenow` global.
	 *
	 * @var string
	 */
	private $orig_pagenow;

	/**
	 * Instance of the tested class.
	 *
	 * @var LLMS_Elementor_Migrate
	 */
	private $migrate;

	/**
	 * Setup the test case.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		global $pagenow;
		$this->orig_pagenow = $pagenow;
		$pagenow            = 'post.php';

		$this->migrate = new LLMS_Elementor_Migrate();

	}

	/**
	 * Teardown the test case.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function tear_down() {

		global $pagenow;
		$pagenow = $this->orig_pagenow;

		unset( $_GET['post'], $_REQUEST['action'] );

		wp_set_current_user( 0 );

		parent::tear_down();

	}

	/**
	 * Simulate a request to `post.php?post={id}&action=elementor`.
	 *
	 * @since 11.1.0
	 *
	 * @param int $post_id WP_Post ID.
	 * @return void
	 */
	private function mock_request( $post_id ) {

		$_GET['post']         = $post_id;
		$_REQUEST['post']     = $post_id;
		$_REQUEST['action']   = 'elementor';

		$this->migrate->migrate_post();

	}

	/**
	 * Create a lesson for use in the tests.
	 *
	 * @return int WP_Post ID.
	 */
	private function create_lesson() {

		$course = $this->factory->course->create_and_get(
			array(
				'sections' => 1,
				'lessons'  => 1,
				'quizzes'  => 0,
			)
		);

		return $course->get_lessons( 'ids' )[0];

	}

	/**
	 * Retrieve widget types from a post's Elementor data.
	 *
	 * @param int $post_id WP_Post ID.
	 * @return string[] Widget type names.
	 */
	private function get_widget_types( $post_id ) {

		$elements = json_decode( get_post_meta( $post_id, '_elementor_data', true ), true );
		$widgets  = array();

		foreach ( $elements as $container ) {
			foreach ( $container['elements'] as $widget ) {
				$widgets[] = $widget['widgetType'];
			}
		}

		return $widgets;

	}

	/**
	 * Meta is written for a user who can edit the course.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_migrate_authorized() {

		$course_id = $this->factory->course->create();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		$this->mock_request( $course_id );

		$this->assertNotFalse( get_post_meta( $course_id, '_elementor_data', true ) );
		$this->assertSame( 'yes', get_post_meta( $course_id, '_llms_elementor_migrated', true ) );

		$widget_types = $this->get_widget_types( $course_id );
		$this->assertContains( 'llms_course_syllabus_widget', $widget_types );
		$this->assertNotContains( 'llms_lesson_progression_widget', $widget_types );

	}

	/**
	 * Meta is written for a user who can edit the lesson.
	 *
	 * @return void
	 */
	public function test_migrate_lesson_authorized() {

		$lesson_id = $this->create_lesson();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		$this->mock_request( $lesson_id );

		$this->assertSame(
			array(
				'text-editor',
				'llms_lesson_progression_widget',
				'llms_lesson_navigation_widget',
			),
			$this->get_widget_types( $lesson_id )
		);
		$this->assertSame( 'yes', get_post_meta( $lesson_id, '_llms_elementor_migrated', true ) );

	}

	/**
	 * Existing Elementor content is preserved when a lesson is migrated.
	 *
	 * @return void
	 */
	public function test_migrate_lesson_preserves_existing_elementor_data() {

		$lesson_id = $this->create_lesson();

		update_post_meta(
			$lesson_id,
			'_elementor_data',
			wp_json_encode(
				array(
					array(
						'id'       => 'existing-container',
						'elType'   => 'container',
						'settings' => array(),
						'elements' => array(
							array(
								'id'         => 'existing-widget',
								'elType'     => 'widget',
								'settings'   => array(),
								'elements'   => array(),
								'widgetType' => 'html',
							),
						),
						'isInner'  => false,
					),
				)
			)
		);

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		$this->mock_request( $lesson_id );

		$this->assertSame(
			array(
				'html',
				'llms_lesson_progression_widget',
				'llms_lesson_navigation_widget',
			),
			$this->get_widget_types( $lesson_id )
		);

	}

	/**
	 * Meta is not written for a user who has the generic `edit_posts` capability
	 * but cannot edit the requested course.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_migrate_unauthorized() {

		$course_id = $this->factory->course->create();

		// An author can edit posts in general, but not this course (authored by someone else).
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );

		$this->mock_request( $course_id );

		$this->assertEmpty( get_post_meta( $course_id, '_elementor_data', true ) );
		$this->assertSame( '', get_post_meta( $course_id, '_llms_elementor_migrated', true ) );

	}

	/**
	 * Lesson meta is not written for a user who cannot edit the lesson.
	 *
	 * @return void
	 */
	public function test_migrate_lesson_unauthorized() {

		$lesson_id = $this->create_lesson();

		// An author can edit posts in general, but not this lesson (authored by someone else).
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );

		$this->mock_request( $lesson_id );

		$this->assertEmpty( get_post_meta( $lesson_id, '_elementor_data', true ) );
		$this->assertSame( '', get_post_meta( $lesson_id, '_llms_elementor_migrated', true ) );

	}

}
