<?php
/**
 * Tests for LLMS_Integration_BBPress class
 *
 * @package LifterLMS/Tests/Integrations
 *
 * @group integrations
 * @group integration_bbpress
 *
 * @since 3.37.11
 * @since 3.38.1 Added test on forum values saved as array of strings.
 * @since 11.1.2 Added tests on forum permissions when saving course forums and on private course forums combined with membership restrictions.
 */
class LLMS_Test_Integration_BBPress extends LLMS_Unit_Test_Case {

	/**
	 * Instance of a mock bbPress class.
	 *
	 * @var bbPress
	 */
	protected $mock_bbPress = null;

	/**
	 * Instance of the bbPress integration class.
	 *
	 * @var LLMS_Integration_BBPress
	 */
	protected $main = null;

	/**
	 * Array of hooks added by the integration.
	 *
	 * @var array
	 */
	protected $hooks = array();

	/**
	 * Add or remove hooks based on hooks defined in the $this->hooks array.
	 *
	 * @since 3.37.11
	 *
	 * @param string $action Either "add" or "remove".
	 * @return void
	 */
	private function update_hooks( $action = 'add' ) {

		foreach ( $this->hooks as $hook ) {

			$function = sprintf( '%1$s_%2$s', $action, $hook['type'] );
			$function( $hook['hook'], $hook['method'], $hook['priority'] );

		}

	}

	/**
	 * Run assertions for all hooks in the $this->hooks array.
	 *
	 * @since  3.37.11
	 *
	 * @param  mixed $equals If `null`, asserts that the priority matches the configured priority. Otherwise all hooks equal this value.
	 * @return void
	 */
	private function assertHooks( $equals = null ) {

		foreach( $this->hooks as $hook ) {

			$function = sprintf( 'has_%s', $hook['type'] );
			$this->assertEquals( is_null( $equals ) ? $hook['priority'] : $equals, $function( $hook['hook'], $hook['method'] ), $hook['hook'] );

		}

	}

	/**
	 * Setup all the hooks defined in the configuration method.
	 *
	 * @since  3.37.11
	 *
	 * @return void
	 */
	private function setup_hooks() {

		$this->hooks = array(
			array(
				'type'     => 'filter',
				'hook'     => 'lifterlms_engagement_triggers',
				'method'   => array( $this->main, 'register_engagement_triggers' ),
				'priority' => 10,
			),
			array(
				'type'     => 'filter',
				'hook'     => 'lifterlms_external_engagement_query_arguments',
				'method'   => array( $this->main, 'engagement_query_args' ),
				'priority' => 10,
			),
			array(
				'type'     => 'filter',
				'hook'     => 'llms_load_shortcodes',
				'method'   => array( $this->main, 'register_shortcodes' ),
				'priority' => 10,
			),
			array(
				'type'     => 'filter',
				'hook'     => 'llms_membership_restricted_post_types',
				'method'   => array( $this->main, 'add_membership_restrictions' ),
				'priority' => 10,
			),
			array(
				'type'     => 'filter',
				'hook'     => 'llms_page_restricted_before_check_access',
				'method'   => array( $this->main, 'restriction_checks_memberships' ),
				'priority' => 40,
			),
			array(
				'type'     => 'filter',
				'hook'     => 'llms_page_restricted_before_check_access',
				'method'   => array( $this->main, 'restriction_checks_courses' ),
				'priority' => 50,
			),
			array(
				'type'     => 'filter',
				'hook'     => 'llms_metabox_fields_lifterlms_course_options',
				'method'   => array( $this->main, 'course_settings_fields' ),
				'priority' => 10,
			),
			array(
				'type'     => 'filter',
				'hook'     => 'llms_get_course_properties',
				'method'   => array( $this->main, 'add_course_props' ),
				'priority' => 10,
			),

			array(
				'type'     => 'action',
				'hook'     => 'bbp_new_topic',
				'method'   => array( llms()->engagements(), 'maybe_trigger_engagement' ),
				'priority' => 10,
			),
			array(
				'type'     => 'action',
				'hook'     => 'bbp_new_reply',
				'method'   => array( llms()->engagements(), 'maybe_trigger_engagement' ),
				'priority' => 10,
			),
			array(
				'type'     => 'action',
				'hook'     => 'llms_metabox_after_save_lifterlms-course-options',
				'method'   => array( $this->main, 'save_course_settings' ),
				'priority' => 10,
			),
			array(
				'type'     => 'action',
				'hook'     => 'llms_content_restricted_by_bbp_course_forum',
				'method'   => array( $this->main, 'handle_course_forum_restriction' ),
				'priority' => 10,
			),
		);

	}

	/**
	 * Setup the mock bbPress class and functions.
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	protected function setup_mock_bbPress() {

		// Mock functions.
		if ( ! function_exists( 'bbp_get_forum_post_type' ) ) {
			function bbp_get_forum_post_type() {
				return 'mock_forum_post_type';
			}
		}
		if ( ! function_exists( 'bbp_is_forum' ) ) {
			function bbp_is_forum( $post_id = 0 ) {
				return bbp_get_forum_post_type() === get_post_type( $post_id );
			}
		}
		if ( ! function_exists( 'bbp_is_topic' ) ) {
			function bbp_is_topic( $post_id = 0 ) {
				return 'mock_topic_post_type' === get_post_type( $post_id );
			}
		}
		if ( ! function_exists( 'bbp_get_topic_forum_id' ) ) {
			function bbp_get_topic_forum_id( $topic_id = 0 ) {
				return wp_get_post_parent_id( $topic_id );
			}
		}
		if ( ! function_exists( 'bbp_is_forum_archive' ) ) {
			function bbp_is_forum_archive() {
				return false;
			}
		}

		foreach ( array( 'mock_forum_post_type', 'mock_topic_post_type' ) as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				register_post_type( $post_type, array( 'public' => true ) );
			}
		}

		// Create the mock bbPress class.
		$this->mock_bbPress = $this->getMockBuilder( 'bbPress' )
			->getMock();

		// Enable the integration.
		update_option( 'llms_integration_bbpress_enabled', 'yes' );

		// Refresh cached available integrations list.
		llms()->integrations()->get_available_integrations();

	}

	/**
	 * Setup the test case.
	 *
	 * @since 3.37.11
	 * @since 5.3.3 Renamed from `setUp()` for compat with WP core changes.
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		// Load mock.
		if ( ! $this->mock_bbPress ) {
			$this->setup_mock_bbPress();
		}

		$this->main = llms()->integrations()->get_integration( 'bbpress' );

		if ( ! $this->hooks ) {
			$this->setup_hooks();
		}

	}

	/**
	 * Test that attributes are setup properly.
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_attributes() {

		$this->assertEquals( 'bbPress', $this->main->title );
		$this->assertTrue( ! empty( $this->main->description ) );

	}

	/**
	 * Test configure()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_configure() {

		// Disable the integration.
		update_option( 'llms_integration_bbpress_enabled', 'no' );

		// Remove all the set hooks.
		$this->update_hooks( 'remove' );

		LLMS_Unit_Test_Util::call_method( $this->main, 'configure' );

		// All hooks should be false when calling has_action()/has_filter().
		$this->assertHooks( false );


		// Re-enable the integration.
		$this->setup_mock_bbPress();
		LLMS_Unit_Test_Util::call_method( $this->main, 'configure' );

		// All hooks should be configured.
		$this->assertHooks();

	}

	/**
	 * Test add_course_props()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_add_course_props() {

		$this->assertEquals( array( 'bbp_forum_ids' => 'array' ), $this->main->add_course_props( array(), 'mock' ) );

	}

	/**
	 * Test add_membership_restrictions()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_add_membership_restrictions() {

		$this->assertEquals( array( 'mock_forum_post_type' ), $this->main->add_membership_restrictions( array() ) );

	}

	/**
	 * Test course_settings_field()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_course_settings_fields() {

		$res = $this->main->course_settings_fields( array() )[0];

		$this->assertEquals( 'bbPress', $res['title'] );
		$this->assertEquals( 1, count( $res['fields'] ) );

		$this->assertequals( '_llms_bbp_forum_ids', $res['fields'][0]['id'] );

	}

	/**
	 * Test engagement_query_args() for non bbPress hooks.
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_engagement_query_args_not_supported() {

		$expect = array(
			'trigger_type'    => 'mock',
			'related_post_id' => 123,
			'user_id'         => 456,
		);
		$this->assertEquals( $expect, $this->main->engagement_query_args( $expect, 'mock_action', array() ) );

	}

	/**
	 * Test engagement_query_args() for a new reply hook.
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_engagement_query_args_new_reply() {

		$args = array(
			'trigger_type'    => 'mock',
			'related_post_id' => 123,
			'user_id'         => 456,
		);

		$expect = array(
			'trigger_type'    => 'bbp_new_reply',
			'related_post_id' => '',
			'user_id'         => 4,
		);

		$this->assertEquals( $expect, $this->main->engagement_query_args( $args, 'bbp_new_reply', array( 0, 1, 2, 3, 4, ) ) );

	}

	/**
	 * Test engagement_query_args() for a new topic
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_engagement_query_args_new_topic() {

		$args = array(
			'trigger_type'    => 'mock',
			'related_post_id' => 123,
			'user_id'         => 456,
		);

		$expect = array(
			'trigger_type'    => 'bbp_new_topic',
			'related_post_id' => '',
			'user_id'         => 3,
		);

		$this->assertEquals( $expect, $this->main->engagement_query_args( $args, 'bbp_new_topic', array( 0, 1, 2, 3 ) ) );

	}

	/**
	 * Test handle_course_forum_restriction()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_handle_course_forum_restriction() {

		$id = $this->factory->post->create( array( 'post_type' => 'course' ) );

		$this->expectException( LLMS_Unit_Test_Exception_Redirect::class );
		$this->expectExceptionMessage( sprintf( '%s [302] YES', get_permalink( $id ) ) );

		try {

			$this->main->handle_course_forum_restriction( array( 'restriction_id' => $id ) );

		} catch( LLMS_Unit_Test_Exception_Redirect $exception ) {

			$notices = llms_get_notices();

			$this->assertStringContains( 'llms-error', $notices );
			$this->assertStringContains( 'You must be enrolled in this course to access the course forum.', $notices );

			throw $exception;
		}

	}

	/**
	 * Test get_course_forum_ids()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_get_course_forum_ids() {

		// Ensure property filter is applied.
		LLMS_Unit_Test_Util::call_method( $this->main, 'configure' );

		$id = $this->factory->post->create( array( 'post_type' => 'course' ) );

		// Nothing set.
		$this->assertEquals( array(), $this->main->get_course_forum_ids( $id ) );

		// Empty string.
		update_post_meta( $id, '_llms_bbp_forum_ids', '' );
		$this->assertEquals( array(), $this->main->get_course_forum_ids( $id ) );

		// Empty array.
		update_post_meta( $id, '_llms_bbp_forum_ids', array() );
		$this->assertEquals( array(), $this->main->get_course_forum_ids( $id ) );

		// Has forums.
		update_post_meta( $id, '_llms_bbp_forum_ids', array( 1, 2, 3 ) );
		$this->assertEquals( array( 1, 2, 3 ), $this->main->get_course_forum_ids( $id ) );

	}

	/**
	 * Test get_forum_course_restrictions()
	 *
	 * @since 3.37.11
	 * @since 3.38.1 Made sure it's able to match forum ids either saved as strings or integers.
	 *
	 * @return void
	 */
	public function test_get_forum_course_restrictions() {

		// No restrictions for a fake forum.
		$this->assertEquals( array(), $this->main->get_forum_course_restrictions( 3452 ) );

		// Restricted to one course.
		$id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		update_post_meta( $id, '_llms_bbp_forum_ids', array( 9239 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 9239 ) );

		// Restricted to two courses.
		$id2 = $this->factory->post->create( array( 'post_type' => 'course' ) );
		update_post_meta( $id2, '_llms_bbp_forum_ids', array( 9239 ) );
		$this->assertEquals( array( $id, $id2 ), $this->main->get_forum_course_restrictions( 9239 ) );

		// Restricted to two courses, second course forum ids saved as strings.
		update_post_meta( $id, '_llms_bbp_forum_ids', array( 9239, 1008 ) );
		update_post_meta( $id2, '_llms_bbp_forum_ids', array( '9239', '1008', '1007' ) );

		// Make sure we don't match a forum id which is part of one of the saved values.
		$this->assertNotEquals( array( $id, $id2 ), $this->main->get_forum_course_restrictions( 923 ) );

		$this->assertEquals( array( $id, $id2 ), $this->main->get_forum_course_restrictions( 9239 ) );
		$this->assertEquals( array( $id, $id2 ), $this->main->get_forum_course_restrictions( 1008 ) );
		$this->assertEquals( array( $id2 ), $this->main->get_forum_course_restrictions( 1007 ) );

		update_post_meta( $id2, '_llms_bbp_forum_ids', array( '1' ) );
		$this->assertEquals( array( $id2 ), $this->main->get_forum_course_restrictions( 1 ) );

		/**
		 * Edge case check:
		 * We save the values as a serialized array, and before 3.37.11 we used to save them as integers.
		 * Our SQL query to retrieve the courses linked to a certain forum uses a REGEXP to match the forum id in it.
		 * This REGEXP is able to match either ids saved as strings or integers.
		 * We want also to be sure that if we have a value of the type
		 * a:3:{i:0;i:2299;i:1;i:3333;i:2:i:7777;}
		 * and a forum id to check against equal to 1, that value above doesn't match.
		 * This would mean that our query is able differentiate between serialized array item values and indexes.
		 */
		// Case saved as integers.
		update_post_meta( $id, '_llms_bbp_forum_ids', array( 2299, 3333, 7777, 9999, 29999, 109999 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 2299 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 3333 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 7777 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 9999 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 29999 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 109999 ) );


		// Make sure we don't match the array indexes.
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 0 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 1 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 2 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 3 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 4 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 5 ) );

		// Case saved as strings.
		update_post_meta( $id, '_llms_bbp_forum_ids', array( '12299', '13333', '17777', '19999', '129999', '1109999' ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 12299 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 13333 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 17777 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 19999 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 129999 ) );
		$this->assertEquals( array( $id ), $this->main->get_forum_course_restrictions( 1109999 ) );

		// Make sure we don't match the array indexes
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 0 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 1 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 2 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 3 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 4 ) );
		$this->assertNotEquals( array( $id ), $this->main->get_forum_course_restrictions( 5 ) );
	}

	/**
	 * Test is_installed()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_is_installed() {

		$this->assertTrue( $this->main->is_installed() );

	}

	/**
	 * Test register_shortcodes()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_register_shortcodes() {

		$this->assertEquals( array( 'LLMS_BBP_Shortcode_Course_Forums_List' ), $this->main->register_shortcodes( array() ) );

	}

	// @todo these tests should be written but I'm tired.
	// public function test_restriction_checks_courses() {}
	// public function test_restriction_checks_memberships() {}

	/**
	 * Test register_engagement_triggers()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_register_engagement_triggers() {

		$this->assertEquals( array( 'bbp_new_topic', 'bbp_new_reply' ), array_keys( $this->main->register_engagement_triggers( array() ) ) );

	}

	/**
	 * Test save_course_settings() when a quick edit is performed on a course.
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_save_course_settings_quick_edit() {

		$id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$expect = array( 1, 2, 3 );
		update_post_meta( $id, '_llms_bbp_forum_ids', $expect );

		$this->mockPostRequest( array( 'action' => 'inline-save' ) );
		$this->assertNull( $this->main->save_course_settings( $id ) );

		$this->assertEquals( $expect, get_post_meta( $id, '_llms_bbp_forum_ids', true ) );

	}

	/**
	 * Test save_course_settings() correctly saving strings
	 *
	 * @since 3.38.1
	 *
	 * @return void
	 */
	public function test_save_course_settings_save_strings() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$expect = array_map( 'strval', $this->create_forums( 3 ) );

		$this->mock_course_options_request( array( 'action' => '', '_llms_bbp_forum_ids' => $expect ) );
		$this->main->save_course_settings( $id );

		$this->assertEquals( $expect, array_filter( get_post_meta( $id, '_llms_bbp_forum_ids', true ), 'is_string' ) );

	}

	/**
	 * Test save_course_settings() when there's no new ids passed to the form.
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_save_course_settings_not_set() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		update_post_meta( $id, '_llms_bbp_forum_ids', array( 1 ) );
		$this->mock_course_options_request();

		$this->assertEquals( array(), $this->main->save_course_settings( $id ) );
		$this->assertEquals( array(), get_post_meta( $id, '_llms_bbp_forum_ids', true ) );

	}

	/**
	 * Test save_course_settiongs()
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_save_course_settings() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$expect = $this->create_forums( 3 );
		$this->mock_course_options_request( array( '_llms_bbp_forum_ids' => $expect ) );

		$this->assertEquals( $expect, $this->main->save_course_settings( $id ) );
		$this->assertEquals( $expect, get_post_meta( $id, '_llms_bbp_forum_ids', true ) );

	}

	/**
	 * Test save_course_settings() to delete existing courses.
	 *
	 * @since 3.37.11
	 *
	 * @return void
	 */
	public function test_save_course_settings_delete() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		update_post_meta( $id, '_llms_bbp_forum_ids', $this->create_forums( 1 ) );
		$this->mock_course_options_request( array( '_llms_bbp_forum_ids' => array() ) );

		$this->assertEquals( array(), $this->main->save_course_settings( $id ) );
		$this->assertEquals( array(), get_post_meta( $id, '_llms_bbp_forum_ids', true ) );

	}


	/**
	 * Mock a submission of the course options metabox by the current user.
	 *
	 * @since [version]
	 *
	 * @param array $vars Submitted fields.
	 * @return void
	 */
	private function mock_course_options_request( $vars = array() ) {
		$this->mockPostRequest( array_merge( array( 'lifterlms_meta_nonce' => wp_create_nonce( 'lifterlms_save_data' ) ), $vars ) );
	}

	/**
	 * Test that saves of a course without an authorized course options form keep its forum list.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_course_save_without_course_options_form_keeps_forums() {

		LLMS_Unit_Test_Util::call_method( $this->main, 'configure' );

		$admin     = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$student   = $this->factory->student->create();
		$course_id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$forum_id  = $this->create_forums( 1 )[0];
		$expect    = array( (string) $forum_id );
		update_post_meta( $course_id, '_llms_bbp_forum_ids', $expect );

		$save = function() use ( $course_id ) {
			$metabox = new LLMS_Meta_Box_Course_Options();
			$metabox->save_actions( $course_id );
			return get_post_meta( $course_id, '_llms_bbp_forum_ids', true );
		};

		// No nonce, such as trash and restore, bulk edit, or a programmatic update.
		wp_set_current_user( $admin );
		$this->mockPostRequest( array() );
		$this->assertSame( $expect, $save() );

		// Logged out.
		wp_set_current_user( 0 );
		$this->assertSame( $expect, $save() );

		// A valid nonce from a user who can't edit the course.
		wp_set_current_user( $student );
		$this->mock_course_options_request();
		$this->assertSame( $expect, $save() );

		// AJAX requests, such as the instructors metabox store.
		wp_set_current_user( $admin );
		$this->mock_course_options_request( array( 'action' => 'llms_instructors_mb_store' ) );
		add_filter( 'wp_doing_ajax', '__return_true' );
		$ajax = $save();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertSame( $expect, $ajax );

		// Trash and restore through WordPress core.
		$this->mockPostRequest( array() );
		new LLMS_Meta_Box_Course_Options();
		wp_trash_post( $course_id );
		new LLMS_Meta_Box_Course_Options();
		wp_untrash_post( $course_id );
		$this->assertSame( $expect, get_post_meta( $course_id, '_llms_bbp_forum_ids', true ) );

		// An authorized submission of the form still changes the list.
		$this->mock_course_options_request();
		$this->assertSame( array(), $this->main->save_course_settings( $course_id ) );

	}

	/**
	 * Create mock forums.
	 *
	 * @since 11.1.2
	 *
	 * @param int   $count Number of forums to create.
	 * @param array $args  Post arguments.
	 * @return int[]
	 */
	private function create_forums( $count, $args = array() ) {
		return $this->factory->post->create_many( $count, array_merge( array( 'post_type' => 'mock_forum_post_type' ), $args ) );
	}

	/**
	 * Test save_course_settings() only lets a course editor add or remove forums they can manage.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_save_course_settings_forum_permissions() {

		$admin        = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$instructor_a = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$instructor_b = $this->factory->user->create( array( 'role' => 'instructor' ) );

		$course_a = $this->factory->post->create( array( 'post_type' => 'course', 'post_author' => $instructor_a ) );
		$course_b = $this->factory->post->create( array( 'post_type' => 'course', 'post_author' => $instructor_b ) );

		list( $private_forum, $public_forum ) = $this->create_forums( 2, array( 'post_author' => $admin ) );
		$own_forum = $this->create_forums( 1, array( 'post_author' => $instructor_a ) )[0];

		// Let instructor A edit their own forum, like a bbPress role would.
		$user = get_user_by( 'id', $instructor_a );
		$user->add_cap( 'edit_posts' );
		$user->add_cap( 'edit_published_posts' );
		$page      = $this->factory->post->create( array( 'post_type' => 'page' ) );

		// The administrator lists a forum on course B.
		wp_set_current_user( $admin );
		$this->mock_course_options_request( array( '_llms_bbp_forum_ids' => array( $private_forum ) ) );
		$this->main->save_course_settings( $course_b );
		$this->assertEquals( array( $course_b ), $this->main->get_forum_course_restrictions( $private_forum ) );

		// Instructor A can't list forums they can't edit, non-forums or non-existent posts.
		wp_set_current_user( $instructor_a );
		$this->mock_course_options_request( array( '_llms_bbp_forum_ids' => array( $private_forum, $public_forum, $page, 999999 ) ) );
		$this->assertSame( array(), $this->main->save_course_settings( $course_a ) );
		$this->assertSame( array(), get_post_meta( $course_a, '_llms_bbp_forum_ids', true ) );
		$this->assertEquals( array( $course_b ), $this->main->get_forum_course_restrictions( $private_forum ) );
		$this->assertEquals( array(), $this->main->get_forum_course_restrictions( $public_forum ) );

		// Instructor A can list a forum they can edit.
		$this->mock_course_options_request( array( '_llms_bbp_forum_ids' => array( $own_forum ) ) );
		$this->assertSame( array( (string) $own_forum ), $this->main->save_course_settings( $course_a ) );

		// The administrator adds a forum to course A.
		wp_set_current_user( $admin );
		$this->mock_course_options_request( array( '_llms_bbp_forum_ids' => array( $own_forum, $public_forum ) ) );
		$this->assertSame( array( (string) $own_forum, (string) $public_forum ), $this->main->save_course_settings( $course_a ) );

		// Instructor A can't remove it, but can remove their own forum.
		wp_set_current_user( $instructor_a );
		$this->mock_course_options_request( array( '_llms_bbp_forum_ids' => array() ) );
		$this->assertSame( array( (string) $public_forum ), $this->main->save_course_settings( $course_a ) );

		// The administrator can remove it.
		wp_set_current_user( $admin );
		$this->mock_course_options_request( array( '_llms_bbp_forum_ids' => array() ) );
		$this->assertSame( array(), $this->main->save_course_settings( $course_a ) );

	}

	/**
	 * Test save_course_settings() is the only writer of the forum list when the course options metabox is saved.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_course_options_metabox_save_forum_permissions() {

		LLMS_Unit_Test_Util::call_method( $this->main, 'configure' );

		$instructor = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$course_id  = $this->factory->post->create( array( 'post_type' => 'course', 'post_author' => $instructor ) );
		$forum_id   = $this->create_forums( 1 )[0];

		wp_set_current_user( $instructor );
		$this->mockPostRequest(
			array(
				'lifterlms_meta_nonce' => wp_create_nonce( 'lifterlms_save_data' ),
				'_llms_bbp_forum_ids'  => array( $forum_id ),
			)
		);

		$metabox = new LLMS_Meta_Box_Course_Options();
		$metabox->save_actions( $course_id );

		$this->assertSame( array(), get_post_meta( $course_id, '_llms_bbp_forum_ids', true ) );

	}

	/**
	 * Test that a private course forum stays restricted to members who aren't enrolled in the course.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_private_course_forum_with_membership_restrictions() {

		LLMS_Unit_Test_Util::call_method( $this->main, 'configure' );

		$membership_id = $this->factory->post->create( array( 'post_type' => 'llms_membership' ) );
		$course_id     = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$forum_id      = $this->create_forums( 1 )[0];
		$topic_id      = $this->factory->post->create( array( 'post_type' => 'mock_topic_post_type', 'post_parent' => $forum_id ) );
		update_post_meta( $course_id, '_llms_bbp_forum_ids', array( $forum_id ) );

		$member = $this->factory->student->create();
		llms_enroll_student( $member, $membership_id );

		$both = $this->factory->student->create();
		llms_enroll_student( $both, $membership_id );
		llms_enroll_student( $both, $course_id );

		$check = function( $post_id, $user_id ) {
			wp_set_current_user( $user_id );
			$this->go_to( get_permalink( $post_id ) );
			$res = llms_page_restricted( $post_id );
			return array( $res['is_restricted'], $res['reason'], $res['restriction_id'] );
		};

		// Control: no membership restriction.
		$this->assertSame( array( true, 'bbp_course_forum', $course_id ), $check( $forum_id, $member ) );

		// Sitewide membership.
		update_option( 'lifterlms_membership_required', $membership_id );
		$this->assertSame( array( true, 'bbp_course_forum', $course_id ), $check( $forum_id, $member ) );
		$this->assertSame( array( true, 'bbp_course_forum', $course_id ), $check( $topic_id, $member ) );
		$this->assertSame( array( false, 'accessible', 0 ), $check( $forum_id, $both ) );
		$this->assertSame( array( true, 'sitewide_membership', $membership_id ), $check( $forum_id, 0 ) );
		update_option( 'lifterlms_membership_required', '' );

		// Forum restricted to the membership.
		update_post_meta( $forum_id, '_llms_is_restricted', 'yes' );
		update_post_meta( $forum_id, '_llms_restricted_levels', array( $membership_id ) );
		$this->assertSame( array( true, 'bbp_course_forum', $course_id ), $check( $forum_id, $member ) );
		$this->assertSame( array( false, 'accessible', 0 ), $check( $forum_id, $both ) );
		$this->assertSame( array( true, 'membership', $membership_id ), $check( $forum_id, 0 ) );

	}

}
