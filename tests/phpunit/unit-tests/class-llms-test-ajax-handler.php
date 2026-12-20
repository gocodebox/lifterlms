<?php
/**
 * Test AJAX Handler
 *
 * @package LifterLMS/Tests
 *
 * @group AJAX
 *
 * @since 3.32.0
 * @since 3.37.2 Added tests on querying courses/memberships filtererd by instructors.
 * @since 3.37.14 Added tests on persisting tracking events.
 * @since 3.37.15 Added tests for admin table methods.
 * @since 5.5.0 Added tests on select2_query_posts when searching terms with quotes.
 */
class LLMS_Test_AJAX_Handler extends LLMS_UnitTestCase {

	/**
	 * Setup before class
	 *
	 * @since 4.7.0
	 * @since 5.3.3 Renamed from `setUpBeforeClass()` for compat with WP core changes.
	 *
	 * @return void
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once LLMS_PLUGIN_DIR . 'includes/admin/reporting/class.llms.admin.reporting.php';
	}

	/**
	 * Setup the test
	 *
	 * @since 3.32.0
	 * @since 5.3.3 Renamed from `setUp()` for compat with WP core changes.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		add_filter( 'wp_die_handler', array( $this, '_wp_die_handler' ), 1 );
	}

	/**
	 * Teardown the test
	 *
	 * @since 3.32.0
	 * @since 5.3.3 Renamed from `tearDown()` for compat with WP core changes.
	 *
	 * @return void
	 */
	public function tear_down() {
		parent::tear_down();
		remove_filter( 'wp_die_handler', array( $this, '_wp_die_handler' ), 1 );
	}

	/**
	 * Call a method for the LLMS_AJAX_Handler class that calls wp_die()
	 *
	 * @since 3.32.0
	 *
	 * @param string $function Method name.
	 * @param array  $args     $_REQUEST args.
	 * @return array
	 */
	protected function do_ajax( $function, $args = array() ) {

		ob_start();
		$this->mockPostRequest( $args );
		try {
			call_user_func( array( 'LLMS_AJAX_Handler', $function ), $args );
		} catch ( WPAjaxDieContinueException $e ) {}
		return json_decode( $this->last_response, true );

	}

	/**
	 * Test export_admin_table()
	 *
	 * @since 3.37.15
	 *
	 * @return void
	 */
	public function test_export_admin_table() {

		$expected_keys = array( 'filename', 'progress', 'url' );
		foreach( array( 'administrator', 'lms_manager', 'instructor', 'instructors_assistant' ) as $role ) {
			wp_set_current_user( $this->factory->user->create( array( 'role' => $role ) ) );
			$res = LLMS_AJAX_Handler::export_admin_table( array( 'handler' => 'Students' ) );
			$this->assertEquals( $expected_keys, array_keys( $res ) );
		}

	}

	/**
	 * Test export_admin_table() with invalid handlers
	 *
	 * @since 3.37.15
	 *
	 * @return void
	 */
	public function test_export_admin_table_invalid_handler() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		// No handler.
		$this->assertNull( $this->do_ajax( 'export_admin_table', array() ) );

		// Invalid handler.
		$this->assertNull( $this->do_ajax( 'export_admin_table', array( 'handler' => 'fake' ) ) );

	}

	/**
	 * Test export_admin_table() ensuring only users with proper permissions can access.
	 *
	 * @since  3.37.15
	 *
	 * @return void
	 */
	public function test_export_admin_table_invalid_permissions() {

		// No user.
		$this->assertNull( $this->do_ajax( 'export_admin_table', array( 'handler' => 'Students' ) ) );

		// Student.
		wp_set_current_user( $this->factory->student->create() );
		$this->assertNull( $this->do_ajax( 'export_admin_table', array( 'handler' => 'Students' ) ) );

	}

	/**
	 * Test get_admin_table_data()
	 *
	 * @since 3.37.15
	 *
	 * @return void
	 */
	public function test_get_admin_table_data() {

		$expected_keys = array( 'args', 'thead', 'tbody', 'tfoot' );

		foreach( array( 'administrator', 'lms_manager', 'instructor', 'instructors_assistant' ) as $role ) {

			wp_set_current_user( $this->factory->user->create( array( 'role' => $role ) ) );
			$res = LLMS_AJAX_Handler::get_admin_table_data( array( 'handler' => 'Students' ) );
			$this->assertEquals( $expected_keys, array_keys( $res ) );

		}

	}

	/**
	 * Test get_admin_table_data() when invalid handlers are submitted.
	 *
	 * @since  3.37.15
	 *
	 * @return void
	 */
	public function test_get_admin_table_data_invalid_handler() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		// No handler.
		$this->assertFalse( LLMS_AJAX_Handler::get_admin_table_data( array() ) );

		// Invalid handler.
		$this->assertFalse( LLMS_AJAX_Handler::get_admin_table_data( array( 'handler' => 'fake' ) ) );

	}

	/**
	 * Test get_admin_table_data() ensuring only users with proper permissions can access.
	 *
	 * @since  3.37.15
	 *
	 * @return void
	 */
	public function test_get_admin_table_data_invalid_permissions() {

		// No user.
		$this->assertFalse( LLMS_AJAX_Handler::get_admin_table_data( array( 'handler' => 'Students' ) ) );

		// Student.
		wp_set_current_user( $this->factory->student->create() );
		$this->assertFalse( LLMS_AJAX_Handler::get_admin_table_data( array( 'handler' => 'Students' ) ) );

	}

	/**
	 * Test get_admin_table_data() for the StudentManagement table only lists students of courses the user can edit.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_get_admin_table_data_student_management_permissions() {

		$course_id  = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$student_id = $this->factory->student->create( array( 'user_login' => 'zebracorn_student' ) );
		llms_enroll_student( $student_id, $course_id );

		$request = array(
			'handler' => 'StudentManagement',
			'post_id' => $course_id,
		);

		// Instructor of another course.
		$instructor = $this->factory->user->create( array( 'role' => 'instructor' ) );
		wp_set_current_user( $instructor );
		$res = LLMS_AJAX_Handler::get_admin_table_data( $request );
		$this->assertStringNotContainsString( 'zebracorn_student', $res['tbody'] );

		// Instructor of the course.
		llms_get_post( $course_id )->set_instructors( array( array( 'id' => $instructor ) ) );
		wp_update_post( array( 'ID' => $course_id, 'post_author' => $instructor ) );
		$res = LLMS_AJAX_Handler::get_admin_table_data( $request );
		$this->assertStringContainsString( 'zebracorn_student', $res['tbody'] );

		// LMS managers can view all reports.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );
		$res = LLMS_AJAX_Handler::get_admin_table_data( $request );
		$this->assertStringContainsString( 'zebracorn_student', $res['tbody'] );

	}

	/**
	 * Test delete_access_plan() only trashes access plans.
	 *
	 * @since 11.1.1
	 *
	 * @return void
	 */
	public function test_delete_access_plan_only_trashes_access_plans() {

		$product = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$plan    = new LLMS_Access_Plan( 'new' );
		$plan->set( 'product_id', $product );
		$order = new LLMS_Order( 'new' );
		$order->set( 'product_id', $product );
		$order->set( 'plan_id', $plan->get( 'id' ) );

		$instructor = $this->factory->user->create( array( 'role' => 'instructor' ) );
		llms_get_post( $product )->set_instructors( array( array( 'id' => $instructor ) ) );
		wp_update_post( array( 'ID' => $product, 'post_author' => $instructor ) );
		wp_set_current_user( $instructor );
		update_option( 'lifterlms_instructors_manage_access_plans', 'yes' );

		// An order of the instructor's course is not trashed.
		try {
			ob_start(); // Closed by _wp_die_handler().
			LLMS_AJAX_Handler::delete_access_plan( array( 'plan_id' => $order->get( 'id' ) ) );
			ob_end_clean();
		} catch ( WPAjaxDieContinueException $e ) {}
		$this->assertNotEquals( 'trash', get_post_status( $order->get( 'id' ) ) );

		// The course's access plan is trashed.
		$this->assertTrue( LLMS_AJAX_Handler::delete_access_plan( array( 'plan_id' => $plan->get( 'id' ) ) ) );
		$this->assertEquals( 'trash', get_post_status( $plan->get( 'id' ) ) );

	}

	/**
	 * Test the select2_query_posts() ajax method.
	 *
	 * @since 3.32.0
	 * @since 3.37.2 Added tests on querying courses/memberships filtererd by instructors.
	 *
	 * @return void
	 */
	public function test_select2_query_posts() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );
		$args = array(
			'post_type' => 'course',
		);

		// No results.
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertSame( 0, count( $res['items'] ) );
		$this->assertTrue( $res['success'] );
		$this->assertFalse( $res['more'] );

		$this->factory->post->create_many( 50, array(
			'post_type' => 'course',
		) );

		// Full result list.
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertSame( 30, count( $res['items'] ) );
		$this->assertTrue( $res['success'] );
		$this->assertTrue( $res['more'] );

		// Second page.
		$args['page'] = 1;
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertSame( 20, count( $res['items'] ) );
		$this->assertTrue( $res['success'] );
		$this->assertFalse( $res['more'] );

		// Term not found.
		unset( $args['page'] );
		$args['term'] = 'arstarstarst';
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertSame( 0, count( $res['items'] ) );

		// Term found.
		$args['term'] = 'title';
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertTrue( count( $res['items'] ) >= 1 );

		$this->factory->post->create_many( 5, array(
			'post_title' => 'search title',
		) );
		$this->factory->post->create_many( 5, array(
			'post_type'  => 'course',
			'post_title' => 'search title',
		) );

		// multiple post types.
		$args['post_type'] .= ',post';
		$args['term'] = 'search title';
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertTrue( array_key_exists( 'post', $res['items'] ) );
		$this->assertSame( 'Posts', $res['items']['post']['label'] );
		$this->assertTrue( array_key_exists( 'items', $res['items']['post'] ) );
		$this->assertTrue( array_key_exists( 'course', $res['items'] ) );
		$this->assertSame( 'Courses', $res['items']['course']['label'] );
		$this->assertTrue( array_key_exists( 'items', $res['items']['course'] ) );

		// No results, when querying for 'future' posts.
		$args = array(
			'post_type'     => 'course',
			'post_statuses' => 'future',
		);
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertSame( 0, count( $res['items'] ) );
		$this->assertTrue( $res['success'] );
		$this->assertFalse( $res['more'] );

		// create 4 courses in draft.
		$this->factory->post->create_many( 4, array(
			'post_type'   => 'course',
			'post_status' => 'draft',
		));

		// 4 results when querying for Courses in 'draft'.
		$args['post_statuses'] = 'draft';
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertSame( 4, count( $res['items'] ) );
		$this->assertTrue( $res['success'] );
		$this->assertFalse( $res['more'] );

		// Full result list querying for 'draft' and 'publish' Course statuses.
		$args['post_statuses'] .= ',publish';
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertSame( 30, count( $res['items'] ) );
		$this->assertTrue( $res['success'] );
		$this->assertTrue( $res['more'] );

		// Second page querying for 'draft' and 'publish' Course statuses.
		$args['page'] = 1;
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertSame( 29, count( $res['items'] ) );
		$this->assertTrue( $res['success'] );
		$this->assertFalse( $res['more'] );

		$this->factory->post->create_many( 1, array(
			'post_title'  => 'search title again',
			'post_status' => 'draft',
		));
		$this->factory->post->create_many( 5, array(
			'post_type'  => 'course',
			'post_title' => 'search title again',
		));

		// Search for multiple post types and multiple status.
		// Only 1 post in 'draft' and 5 courses 'publish' must be found matching the 'term'.
		unset( $args['page'] );

		$args['post_type'] .= ',post';
		$args['term']       = 'search title again';

		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertTrue( array_key_exists( 'post', $res['items'] ) );
		$this->assertSame( 'Posts', $res['items']['post']['label'] );
		$this->assertTrue( array_key_exists( 'items', $res['items']['post'] ) );
		$this->assertSame( 1, count( $res['items']['post']['items'] ) );
		$this->assertTrue( array_key_exists( 'course', $res['items'] ) );
		$this->assertSame( 'Courses', $res['items']['course']['label'] );
		$this->assertTrue( array_key_exists( 'items', $res['items']['course'] ) );
		$this->assertSame( 5, count( $res['items']['course']['items'] ) );

		// Search for multiple post types only for the 'draft' status.
		// Only 1 post in 'draft' and no courses must be found matching the 'term'.
		$args['post_statuses'] = 'draft';
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertTrue( array_key_exists( 'post', $res['items'] ) );
		$this->assertSame( 'Posts', $res['items']['post']['label'] );
		$this->assertTrue( array_key_exists( 'items', $res['items']['post'] ) );
		$this->assertSame( 1, count( $res['items']['post']['items'] ) );

		// 2 Courses and 2 Memberships when querying for multiple post types limited to a specific instructor id.
		// create and setup an instructor for the just created 2 Courses and 2 Memberships.
		$instructor_id = $this->factory->instructor->create();
		foreach ( array( 'course', 'llms_membership' ) as $post_type ) {
			$ids = $this->factory->post->create_many( 2, array(
				'post_type' => $post_type,
			));
			foreach ( $ids as $id ) {
				llms_get_post( $id )->instructors()->set_instructors( array(
					array(
						'id' => $instructor_id,
					),
				));
			}
		}

		$args = array(
			'post_type'     => 'course,llms_membership',
			'post_statuses' => 'publish',
			'instructor_id' => $instructor_id,
		);
		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertTrue( array_key_exists( 'course', $res['items'] ) );
		$this->assertSame( 'Courses', $res['items']['course']['label'] );
		$this->assertTrue( array_key_exists( 'items', $res['items']['course'] ) );
		$this->assertSame( 2, count( $res['items']['course']['items'] ) );
		$this->assertTrue( array_key_exists( 'llms_membership', $res['items'] ) );
		$this->assertSame( 'Memberships', $res['items']['llms_membership']['label'] );
		$this->assertTrue( array_key_exists( 'items', $res['items']['llms_membership'] ) );
		$this->assertSame( 2, count( $res['items']['llms_membership']['items'] ) );

	}

	/**
	 * Test the select2_query_posts() ajax method with search term and quotes.
	 *
	 * @since 5.5.0
	 *
	 * @return void
	 */
	public function test_select2_query_posts_search_term_quote() {

		$course = $this->factory->post->create( array(
			'post_title'  => 'search title with this quotes:\'" - :)',
			'post_type'   => 'course',
			'post_stauts' => 'publish',
		));

		$args = array(
			'post_type'   => 'course',
			'term'        => 'search title with this quotes:\'',
		);

		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertNull( $res, 'Should not return if no logged in user' );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );

		$res = $this->do_ajax( 'select2_query_posts', $args );
		$this->assertSame( 1, count( $res['items'] ) );
		$this->assertTrue( $res['success'] );
		$this->assertSame( $course, (int) $res['items'][0]['id'] );
		$this->assertSame( 'search title with this quotes:\'" - :)' .  " (ID# $course)", $res['items'][0]['name'] );

	}

	/**
	 * Non-public post types that inherit the generic post capability stay hidden
	 * from roles that do not manage LifterLMS. Public types, and non-public types
	 * with their own capability map, stay available to roles that can edit them.
	 *
	 * @since 10.3.1
	 *
	 * @return void
	 */
	public function test_select2_query_posts_non_public_post_types() {

		$restricted = array(
			'llms_coupon',
			'llms_order',
			'llms_voucher',
			'llms_transaction',
			'llms_access_plan',
			'llms_achievement',
			'llms_certificate',
			'llms_my_certificate',
			'section',
		);

		$ids = array();
		foreach ( $restricted as $post_type ) {
			$ids[ $post_type ] = $this->factory->post->create(
				array(
					'post_title'  => 'Lookup ' . $post_type,
					'post_type'   => $post_type,
					'post_status' => 'publish',
				)
			);
		}

		$course_id = $this->factory->post->create(
			array(
				'post_title'  => 'Lookup course',
				'post_type'   => 'course',
				'post_status' => 'publish',
			)
		);

		$draft_course_id = $this->factory->post->create(
			array(
				'post_title'  => 'Lookup draft course',
				'post_type'   => 'course',
				'post_status' => 'draft',
			)
		);

		$question_id = $this->factory->post->create(
			array(
				'post_title'  => 'Lookup question',
				'post_type'   => 'llms_question',
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( $this->factory->student->create() );
		$res = $this->do_ajax(
			'select2_query_posts',
			array(
				'post_type' => 'course',
			)
		);
		$this->assertNull( $res );

		foreach ( array( 'contributor', 'editor', 'instructor', 'instructors_assistant' ) as $role ) {
			wp_set_current_user( $this->factory->user->create( array( 'role' => $role ) ) );

			foreach ( $restricted as $post_type ) {
				$res = $this->do_ajax(
					'select2_query_posts',
					array(
						'post_type'     => $post_type,
						'post_statuses' => 'publish',
						'term'          => 'Lookup ' . $post_type,
					)
				);
				$this->assertSame( array(), $res['items'], $role . ' should not receive ' . $post_type );
				$this->assertTrue( $res['success'] );
			}

			$res = $this->do_ajax(
				'select2_query_posts',
				array(
					'post_type' => 'course',
					'term'      => 'Lookup course',
				)
			);
			$this->assertSame( $course_id, (int) $res['items'][0]['id'], $role . ' should still query courses' );

			$res = $this->do_ajax(
				'select2_query_posts',
				array(
					'post_type'     => 'course',
					'post_statuses' => 'draft',
					'term'          => 'Lookup draft course',
				)
			);
			$this->assertSame( array(), $res['items'], $role . ' should not receive draft courses' );
		}

		// Instructors only find questions they can edit, see test_select2_query_posts_quizzes_and_questions_of_other_instructors().
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );
		$res = $this->do_ajax(
			'select2_query_posts',
			array(
				'post_type' => 'llms_question',
				'term'      => 'Lookup question',
			)
		);
		$this->assertSame( $question_id, (int) $res['items'][0]['id'], 'lms_manager should query questions' );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'contributor' ) ) );
		$res = $this->do_ajax(
			'select2_query_posts',
			array(
				'post_type' => 'llms_question',
				'term'      => 'Lookup question',
			)
		);
		$this->assertSame( array(), $res['items'] );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );
		foreach ( $restricted as $post_type ) {
			$res = $this->do_ajax(
				'select2_query_posts',
				array(
					'post_type'     => $post_type,
					'post_statuses' => 'publish',
					'term'          => 'Lookup ' . $post_type,
				)
			);
			$this->assertSame( $ids[ $post_type ], (int) $res['items'][0]['id'], 'lms_manager should query ' . $post_type );
		}

		$res = $this->do_ajax(
			'select2_query_posts',
			array(
				'post_type'     => 'course',
				'post_statuses' => 'draft',
				'term'          => 'Lookup draft course',
			)
		);
		$this->assertSame( $draft_course_id, (int) $res['items'][0]['id'] );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'instructor' ) ) );
		$res = $this->do_ajax(
			'select2_query_posts',
			array(
				'post_type' => 'course,llms_coupon',
				'term'      => 'Lookup',
			)
		);
		$found = array_map( 'intval', wp_list_pluck( $res['items'], 'id' ) );
		$this->assertContains( $course_id, $found );
		$this->assertNotContains( $ids['llms_coupon'], $found );

	}

	/**
	 * Test that LLMS_AJAX_Handler::select2_query_posts() only returns quizzes and questions the user can edit.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_select2_query_posts_quizzes_and_questions_of_other_instructors() {

		$ids = array();
		foreach ( array( 'a', 'b' ) as $key ) {

			$instructor_id = $this->factory->user->create( array( 'role' => 'instructor' ) );
			wp_set_current_user( $instructor_id );

			$course = $this->factory->course->create_and_get(
				array(
					'sections'  => 1,
					'lessons'   => 1,
					'quizzes'   => 1,
					'questions' => 1,
				)
			);
			$course->set_instructors( array( array( 'id' => $instructor_id ) ) );

			$quiz     = $course->get_lessons()[0]->get_quiz();
			$question = $quiz->get_questions()[0];

			foreach ( array( 'quiz' => $quiz, 'question' => $question ) as $type => $post ) {
				wp_update_post(
					array(
						'ID'          => $post->get( 'id' ),
						'post_author' => $instructor_id,
						'post_title'  => sprintf( 'Lookup %1$s %2$s', $key, $type ),
					)
				);
				$ids[ $key ][ $type ] = $post->get( 'id' );
			}

			$ids[ $key ]['user'] = $instructor_id;

		}

		$search = function ( $post_type ) {
			$res = $this->do_ajax(
				'select2_query_posts',
				array(
					'post_type' => $post_type,
					'term'      => 'Lookup',
				)
			);
			return array_map( 'intval', wp_list_pluck( $res['items'], 'id' ) );
		};

		// Instructor A finds their own quiz and question but not instructor B's.
		wp_set_current_user( $ids['a']['user'] );
		$this->assertSame( array( $ids['a']['quiz'] ), $search( 'llms_quiz' ) );
		$this->assertSame( array( $ids['a']['question'] ), $search( 'llms_question' ) );

		// Instructor B finds only their own.
		wp_set_current_user( $ids['b']['user'] );
		$this->assertSame( array( $ids['b']['quiz'] ), $search( 'llms_quiz' ) );
		$this->assertSame( array( $ids['b']['question'] ), $search( 'llms_question' ) );

		// Managers and administrators find all of them.
		foreach ( array( 'lms_manager', 'administrator' ) as $role ) {
			wp_set_current_user( $this->factory->user->create( array( 'role' => $role ) ) );
			$this->assertEqualSets( array( $ids['a']['quiz'], $ids['b']['quiz'] ), $search( 'llms_quiz' ), $role );
			$this->assertEqualSets( array( $ids['a']['question'], $ids['b']['question'] ), $search( 'llms_question' ), $role );
		}

	}

	/**
	 * Test the errors returned by the LLMS_AJAX_Handler::update_student_enrollment() method.
	 *
	 * @since 3.33.0
	 *
	 * @return void
	 */
	public function test_update_student_enrollment_errors() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );

		$request = array(
			'post_id' => 1,
			'status'  => 'add',
		);
		// Missing student_id.
		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( '400', $res );
		$this->assertSame( 'Missing required parameters', $res->get_error_message() );

		$request = array(
			'student_id' => 1,
			'status'     => 'add',
		);
		// Missing post_id.
		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( '400', $res );
		$this->assertSame( 'Missing required parameters', $res->get_error_message() );

		$request = array(
			'student_id' => 1,
			'post_id'    => 1,
		);
		// Missing status.
		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( '400', $res );
		$this->assertSame( 'Missing required parameters', $res->get_error_message() );

		$request = array(
			'status'     => 'add',
			'student_id' => 1,
			'post_id'    => '',
		);
		// Empty post_id ( or student_id, or status) value.
		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( '400', $res );
		$this->assertSame( 'Missing required parameters', $res->get_error_message() );

		$request = array(
			'status'     => 'enjoy',
			'student_id' => 1,
			'post_id'    => 2,
		);
		// status not in ('add', 'remove', 'delete').
		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( '400', $res );
		$this->assertSame( 'Invalid status', $res->get_error_message() );

		// create a student.
		$student    = $this->get_mock_student();
		$student_id = $student->get( 'id' );

		// create a course.
		$course_id  = $this->generate_mock_courses( 1, 1, 3 )[0];

		$request = array(
			'status'     => 'add',
			'student_id' => $student_id,
			'post_id'    => $course_id + 1,
		);
		// 'add' failure: no course.
		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( '400', $res );
		$this->assertSame( 'Action "add" failed. Please try again', $res->get_error_message() );

		// 'remove' failure: student not enrolled in a Course with ID as $course_id.
		$request['status']  = 'remove';
		$request['post_id'] = $course_id;
		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( '400', $res );
		$this->assertSame( 'Action "remove" failed. Please try again', $res->get_error_message() );

		// 'delete' failure: student not enrolled in a Course with ID as $course_id.
		$request['status']  = 'delete';
		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( '400', $res );
		$this->assertSame( 'Action "delete" failed. Please try again', $res->get_error_message() );

	}

	/**
	 * Test the per-object capability check in LLMS_AJAX_Handler::update_student_enrollment().
	 *
	 * A user with manage_lifterlms who cannot edit the target post must die without a response.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_update_student_enrollment_requires_edit_cap() {

		$student = $this->get_mock_student();

		// LMS Manager has manage_lifterlms but cannot edit a post that does not exist.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );

		$request = array(
			'status'     => 'add',
			'student_id' => $student->get( 'id' ),
			'post_id'    => 99999,
		);

		$caught = false;
		ob_start(); // Closed by _wp_die_handler().
		try {
			LLMS_AJAX_Handler::update_student_enrollment( $request );
		} catch ( WPAjaxDieContinueException $e ) {
			$caught = true;
		}

		$this->assertTrue( $caught, 'Expected wp_die() when the user cannot edit the target post.' );
	}

	/**
	 * Test the per-object capability checks in LLMS_AJAX_Handler::bulk_enroll_membership_into_course().
	 *
	 * A user with manage_lifterlms who cannot edit the membership or the course must die without a response.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_bulk_enroll_membership_into_course_requires_edit_cap() {

		// LMS Manager has manage_lifterlms but cannot edit a membership that does not exist.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );

		$caught = false;
		ob_start(); // Closed by _wp_die_handler().
		try {
			LLMS_AJAX_Handler::bulk_enroll_membership_into_course(
				array(
					'post_id'   => 99999,
					'course_id' => 99999,
				)
			);
		} catch ( WPAjaxDieContinueException $e ) {
			$caught = true;
		}
		$this->assertTrue( $caught, 'Expected wp_die() when the user cannot edit the membership.' );

		// Can edit the membership but not the course.
		$membership = $this->factory->post->create( array( 'post_type' => 'llms_membership' ) );

		$caught = false;
		ob_start(); // Closed by _wp_die_handler().
		try {
			LLMS_AJAX_Handler::bulk_enroll_membership_into_course(
				array(
					'post_id'   => $membership,
					'course_id' => 99999,
				)
			);
		} catch ( WPAjaxDieContinueException $e ) {
			$caught = true;
		}
		$this->assertTrue( $caught, 'Expected wp_die() when the user cannot edit the course.' );
	}

	/**
	 * Test the per-object capability check in LLMS_AJAX_Handler::bulk_enroll_students().
	 *
	 * A user with manage_lifterlms who cannot edit the target post must die without a response.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_bulk_enroll_students_requires_edit_cap() {

		$student = $this->get_mock_student();

		// LMS Manager has manage_lifterlms but cannot edit a post that does not exist.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );

		$caught = false;
		ob_start(); // Closed by _wp_die_handler().
		try {
			LLMS_AJAX_Handler::bulk_enroll_students(
				array(
					'post_id'     => 99999,
					'student_ids' => array( $student->get( 'id' ) ),
				)
			);
		} catch ( WPAjaxDieContinueException $e ) {
			$caught = true;
		}
		$this->assertTrue( $caught, 'Expected wp_die() when the user cannot edit the target post.' );

		// An administrator who can edit the course can still enroll students.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$course = $this->factory->course->create();

		LLMS_AJAX_Handler::bulk_enroll_students(
			array(
				'post_id'     => $course,
				'student_ids' => array( $student->get( 'id' ) ),
			)
		);

		$this->assertTrue( $student->is_enrolled( $course ) );
	}

	/**
	 * Test the per-object capability check in LLMS_AJAX_Handler::membership_remove_auto_enroll_course().
	 *
	 * A user with manage_lifterlms who cannot edit the membership must die without a response.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_membership_remove_auto_enroll_course_requires_edit_cap() {

		// LMS Manager has manage_lifterlms but cannot edit a membership that does not exist.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );

		$caught = false;
		ob_start(); // Closed by _wp_die_handler().
		try {
			LLMS_AJAX_Handler::membership_remove_auto_enroll_course(
				array(
					'post_id'   => 99999,
					'course_id' => 99999,
				)
			);
		} catch ( WPAjaxDieContinueException $e ) {
			$caught = true;
		}
		$this->assertTrue( $caught, 'Expected wp_die() when the user cannot edit the membership.' );

		// An administrator who can edit the membership can still remove an auto enroll course.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$membership = $this->factory->post->create( array( 'post_type' => 'llms_membership' ) );
		$course     = $this->factory->course->create();
		$membership = new LLMS_Membership( $membership );
		$membership->add_auto_enroll_courses( array( $course ) );

		LLMS_AJAX_Handler::membership_remove_auto_enroll_course(
			array(
				'post_id'   => $membership->get( 'id' ),
				'course_id' => $course,
			)
		);

		$this->assertEquals( array(), $membership->get_auto_enroll_courses() );
	}

	/**
	 * Test the update_student_enrollment() method can perform user's enrollment
	 *
	 * @since 3.33.0
	 *
	 * @return void
	 */
	public function test_update_student_enrollment_enroll() {

		// create a student.
		$student    = $this->get_mock_student();
		$student_id = $student->get( 'id' );

		// create a course.
		$course_id  = $this->generate_mock_courses( 1, 1, 3 )[0];

		$request = array(
			'status'     => 'add',
			'student_id' => $student_id,
			'post_id'    => $course_id,
		);

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );

		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertTrue( $res['success'] );
		$this->assertTrue( $student->is_enrolled( $course_id ) );

	}

	/**
	 * Test the update_student_enrollment() method can perform user's unenrollment
	 *
	 * @since 3.33.0
	 *
	 * @return void
	 */
	public function test_update_student_enrollment_unenroll() {

		// create a student.
		$student    = $this->get_mock_student();
		$student_id = $student->get( 'id' );

		// create a course.
		$course_id  = $this->generate_mock_courses( 1, 1, 3 )[0];

		// enroll the student in the course.
		$student->enroll( $course_id );

		$request = array(
			'status'     => 'remove',
			'student_id' => $student_id,
			'post_id'    => $course_id,
		);

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );

		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertTrue( $res['success'] );
		$this->assertFalse( $student->is_enrolled( $course_id ) );

	}

	/**
	 * Test the update_student_enrollment() method can perform user's enrollment deletion
	 *
	 * @since 3.33.0
	 *
	 * @return void
	 */
	public function test_update_student_enrollment_delete() {

		// create a student.
		$student    = $this->get_mock_student();
		$student_id = $student->get( 'id' );

		// create a course.
		$course_id  = $this->generate_mock_courses( 1, 1, 3 )[0];

		// enroll the student in the course.
		$student->enroll( $course_id );

		$request = array(
			'status'     => 'delete',
			'student_id' => $student_id,
			'post_id'    => $course_id,
		);

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );

		$res = LLMS_AJAX_Handler::update_student_enrollment( $request );
		$this->assertTrue( $res['success'] );
		$this->assertEquals( array(), llms_get_user_postmeta( $student_id, $course_id ) );

	}

	/**
	 * Test `persist_tracking_events()` ajax callback.
	 *
	 * @since 3.37.14
	 *
	 * @return void
	 */
	public function test_persist_tracking_events() {

		$request = array(
			'something' => 'what'
		);

		// missing tracking data.
		$res = LLMS_AJAX_Handler::persist_tracking_events( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( 'error', $res );
		$this->assertSame( 'Missing tracking data.', $res->get_error_message() );


		// unauthorized, missing tracking nonce or user not logged in.

		// create nonce.
		// check user not logged in.
		$request = array(
			'llms-tracking' => json_encode(
				array(
					'events' => array(),
					'nonce'  => wp_create_nonce( 'llms-tracking' ),
				)
			),
		);

		$res = LLMS_AJAX_Handler::persist_tracking_events( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( 'llms_events_tracking_unauthorized', $res );
		$this->assertSame( 'You\'re not allowed to store tracking events', $res->get_error_message() );

		// log-in. check missing nonce.
		wp_set_current_user(1);
		$request = array(
			'llms-tracking' => json_encode(
				array(
					'events' => array(),
				)
			),
		);

		$res = LLMS_AJAX_Handler::persist_tracking_events( $request );
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( 'llms_events_tracking_unauthorized', $res );
		$this->assertSame( 'You\'re not allowed to store tracking events', $res->get_error_message() );

		// persist events.
		$request = array(
			'llms-tracking' => json_encode(
				array(
					'events' => array(
						array(
							'object_type' => 'user',
							'object_id' => 1,
							'event' => 'account.signon',
						),
						array(
							'object_type' => 'user',
							'object_id' => 1,
							'event' => 'account.signoff',
						),
					),
					'nonce'  => wp_create_nonce( 'llms-tracking' ),
				)
			),
		);

		$res = LLMS_AJAX_Handler::persist_tracking_events( $request );
		$this->assertTrue( $res['success'] );
		$events = ( new LLMS_Events_Query( array(
			'actor' => array(1)
		) ) )->get_events();

		$this->assertEquals( 2, count( $events ) );

		// Events past the per-request limit are not stored.
		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );
		$request = array(
			'llms-tracking' => json_encode(
				array(
					'events' => array_fill(
						0,
						150,
						array(
							'object_type' => 'user',
							'object_id'   => $user_id,
							'event'       => 'session.start',
						)
					),
					'nonce'  => wp_create_nonce( 'llms-tracking' ),
				)
			),
		);

		$res = LLMS_AJAX_Handler::persist_tracking_events( $request );
		$this->assertTrue( $res['success'] );
		$events = ( new LLMS_Events_Query( array(
			'actor'    => array( $user_id ),
			'per_page' => 500,
		) ) )->get_events();

		$this->assertEquals( 100, count( $events ) );

	}

	/**
	 * Test llms_save_membership_autoenroll_courses permissions.
	 *
	 * Only users with `manage_lifterlms` and `edit_membership` capabilities can save auto-enroll courses.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_llms_save_membership_autoenroll_courses_permissions() {

		$course     = $this->factory->course->create();
		$membership = $this->factory->post->create( array( 'post_type' => 'llms_membership' ) );

		$request = array(
			'post_id' => $membership,
			'courses' => array( $course ),
		);

		// Admin (has manage_lifterlms and edit_membership).
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( LLMS_AJAX_Handler::llms_save_membership_autoenroll_courses( $request ) );
		$llms_membership = new LLMS_Membership( $membership );
		$this->assertEquals( array( $course ), $llms_membership->get_auto_enroll_courses() );

		// LMS Manager (has manage_lifterlms and edit_membership).
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );
		$new_course = $this->factory->course->create();
		$this->assertTrue( LLMS_AJAX_Handler::llms_save_membership_autoenroll_courses( array(
			'post_id' => $membership,
			'courses' => array( $new_course ),
		) ) );
		$this->assertEquals( array( $new_course ), $llms_membership->get_auto_enroll_courses() );

		// Non-admin/manager roles (instructor, instructors_assistant, subscriber) lack manage_lifterlms and must die.
		foreach ( array( 'instructor', 'instructors_assistant', 'subscriber' ) as $role ) {
			wp_set_current_user( $this->factory->user->create( array( 'role' => $role ) ) );
			$caught = false;
			ob_start();
			try {
				LLMS_AJAX_Handler::llms_save_membership_autoenroll_courses( $request );
			} catch ( WPAjaxDieContinueException $e ) {
				$caught = true;
			}
			$this->assertTrue( $caught, sprintf( 'Expected wp_die() for %s without manage_lifterlms.', $role ) );
		}
	}

	/**
	 * Saving the access plans metabox keeps plans that share a `menu_order` separate.
	 *
	 * Plans created outside the course editor, such as through the REST API, can share a `menu_order`.
	 * Their fields must not collide in the submitted form data.
	 *
	 * @since 11.1.1
	 *
	 * @return void
	 */
	public function test_llms_update_access_plans_with_duplicate_menu_order() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		$course = $this->factory->course->create( array( 'sections' => 0 ) );
		$free   = llms_insert_access_plan(
			array(
				'product_id' => $course,
				'title'      => 'Free',
				'is_free'    => 'yes',
				'price'      => 0,
				'menu_order' => 0,
			)
		);
		$paid   = llms_insert_access_plan(
			array(
				'product_id' => $course,
				'title'      => 'Paid',
				'price'      => 49,
				'on_sale'    => 'yes',
				'sale_price' => 29,
				'menu_order' => 0,
			)
		);

		$metabox       = new LLMS_Meta_Box_Product();
		$metabox->post = get_post( $course );

		// Submit the plan fields the way the browser and PHP do: same-named fields overwrite each other.
		$dom    = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( $metabox->get_html() );
		libxml_clear_errors();
		$xpath  = new DOMXPath( $dom );
		$fields = array();
		foreach ( $xpath->query( '//*[@id="llms-access-plans"]//*[(self::input or self::select or self::textarea) and starts-with(@name, "_llms_plans[") and not(@disabled)]' ) as $el ) {
			if ( 'select' === $el->nodeName ) {
				$option = $xpath->query( './/option[@selected]', $el )->item( 0 ) ?? $xpath->query( './/option', $el )->item( 0 );
				$value  = $option ? $option->getAttribute( 'value' ) : '';
			} elseif ( 'textarea' === $el->nodeName ) {
				$value = $el->textContent;
			} elseif ( in_array( $el->getAttribute( 'type' ), array( 'checkbox', 'radio' ), true ) && ! $el->hasAttribute( 'checked' ) ) {
				continue;
			} else {
				$value = $el->getAttribute( 'value' );
			}
			$fields[] = rawurlencode( $el->getAttribute( 'name' ) ) . '=' . rawurlencode( $value );
		}
		parse_str( implode( '&', $fields ), $posted );

		$this->assertCount( 2, $posted['_llms_plans'] );

		LLMS_AJAX_Handler::llms_update_access_plans(
			array(
				'post_id' => $course,
				'plans'   => $posted['_llms_plans'],
			)
		);

		$free = llms_get_post( $free->get( 'id' ) );
		$this->assertTrue( $free->is_free() );
		$this->assertEquals( 'Free', $free->get( 'title' ) );
		$this->assertEquals( 'no', $free->get( 'on_sale' ) );

		$paid = llms_get_post( $paid->get( 'id' ) );
		$this->assertFalse( $paid->is_free() );
		$this->assertEquals( 49, $paid->get( 'price' ) );
		$this->assertEquals( 29, $paid->get( 'sale_price' ) );

		// The save gives each plan its own order, in the displayed order.
		$this->assertNotEquals( $free->get( 'menu_order' ), $paid->get( 'menu_order' ) );
	}

	/**
	 * Saving access plans requires a course or membership and only saves access plan settings.
	 *
	 * @since 11.1.3
	 *
	 * @return void
	 */
	public function test_llms_update_access_plans_post_fields() {

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );

		// A contributor's own draft post is not a product.
		$contributor = $this->factory->user->create( array( 'role' => 'contributor' ) );
		$draft       = $this->factory->post->create( array( 'post_author' => $contributor, 'post_status' => 'draft' ) );
		wp_set_current_user( $contributor );
		$this->assertTrue( llms_current_user_can_edit_product( $draft ) );

		$died = false;
		ob_start();
		try {
			LLMS_AJAX_Handler::llms_update_access_plans(
				array(
					'post_id' => $draft,
					'plans'   => array( array( 'title' => 'Forged page', 'type' => 'page', 'author' => $admin ) ),
				)
			);
		} catch ( WPAjaxDieContinueException $e ) {
			$died = true;
		}
		$this->assertTrue( $died );
		$this->assertEmpty( get_posts( array( 'post_type' => array( 'post', 'page', 'course', 'llms_access_plan' ), 'post_status' => 'any', 'title' => 'Forged page' ) ) );

		// An instructor on a course can save plans, but not choose the saved post's type, author, or status.
		$instructor = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$course     = $this->factory->course->create( array( 'sections' => 0, 'post_author' => $admin ) );
		llms_get_post( $course )->set_instructors( array( array( 'id' => $admin ), array( 'id' => $instructor ) ) );
		$existing = llms_insert_access_plan( array( 'product_id' => $course, 'title' => 'Existing', 'price' => 10 ) );

		wp_set_current_user( $instructor );
		update_option( 'lifterlms_instructors_manage_access_plans', 'yes' );
		$res = LLMS_AJAX_Handler::llms_update_access_plans(
			array(
				'post_id' => $course,
				'plans'   => array(
					array( 'title' => 'New plan', 'price' => 25, 'type' => 'course', 'author' => $admin, 'status' => 'draft', 'menu_order' => 1 ),
					array( 'id' => $existing->get( 'id' ), 'title' => 'Renamed', 'type' => 'post', 'menu_order' => 2 ),
				),
			)
		);
		$this->assertSame( array(), $res['errors'] );

		$new = get_posts( array( 'post_type' => array( 'post', 'page', 'course', 'llms_access_plan' ), 'post_status' => 'any', 'title' => 'New plan' ) );
		$this->assertCount( 1, $new );
		$this->assertSame( 'llms_access_plan', $new[0]->post_type );
		$this->assertSame( 'publish', $new[0]->post_status );
		$this->assertNotEquals( $admin, $new[0]->post_author );
		$this->assertEquals( 25, llms_get_post( $new[0] )->get( 'price' ) );
		$this->assertEquals( $course, llms_get_post( $new[0] )->get( 'product_id' ) );

		$existing = get_post( $existing->get( 'id' ) );
		$this->assertSame( 'llms_access_plan', $existing->post_type );
		$this->assertSame( 'Renamed', $existing->post_title );
	}

	/**
	 * Instructors can save and delete the access plans of their course only when the setting allows it.
	 *
	 * @return void
	 */
	public function test_access_plans_instructor_setting() {

		$instructor = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$course     = $this->factory->course->create( array( 'sections' => 0, 'post_author' => $instructor ) );
		llms_get_post( $course )->set_instructors( array( array( 'id' => $instructor ) ) );
		$plan = llms_insert_access_plan( array( 'product_id' => $course, 'title' => 'Plan', 'price' => 10 ) );

		wp_set_current_user( $instructor );
		update_option( 'lifterlms_instructors_manage_access_plans', 'no' );

		$save = function() use ( $course, $plan ) {
			return LLMS_AJAX_Handler::llms_update_access_plans(
				array(
					'post_id' => $course,
					'plans'   => array( array( 'id' => $plan->get( 'id' ), 'title' => 'Plan', 'price' => 0, 'menu_order' => 1 ) ),
				)
			);
		};

		foreach ( array( $save, function() use ( $plan ) { return LLMS_AJAX_Handler::delete_access_plan( array( 'plan_id' => $plan->get( 'id' ) ) ); } ) as $request ) {
			$died = false;
			ob_start(); // Closed by _wp_die_handler().
			try {
				$request();
				ob_end_clean();
			} catch ( WPAjaxDieContinueException $e ) {
				$died = true;
			}
			$this->assertTrue( $died );
		}
		$this->assertEquals( 10, llms_get_post( $plan->get( 'id' ) )->get( 'price' ) );
		$this->assertEquals( 'publish', get_post_status( $plan->get( 'id' ) ) );

		update_option( 'lifterlms_instructors_manage_access_plans', 'yes' );
		$res = $save();
		$this->assertSame( array(), $res['errors'] );
		$this->assertEquals( 0, llms_get_post( $plan->get( 'id' ) )->get( 'price' ) );
		$this->assertTrue( LLMS_AJAX_Handler::delete_access_plan( array( 'plan_id' => $plan->get( 'id' ) ) ) );
	}

	/**
	 * Instructor's assistants can edit the access plans of their course, but cannot create or delete them.
	 *
	 * @return void
	 */
	public function test_access_plans_assistant_can_only_edit() {

		$assistant = $this->factory->user->create( array( 'role' => 'instructors_assistant' ) );
		$course    = $this->factory->course->create( array( 'sections' => 0 ) );
		llms_get_post( $course )->set_instructors( array( array( 'id' => $assistant ) ) );
		$plan = llms_insert_access_plan( array( 'product_id' => $course, 'title' => 'Plan', 'price' => 10 ) );

		wp_set_current_user( $assistant );
		update_option( 'lifterlms_instructors_manage_access_plans', 'yes' );

		// The existing plan is saved, the new one is not.
		$res = LLMS_AJAX_Handler::llms_update_access_plans(
			array(
				'post_id' => $course,
				'plans'   => array(
					array( 'title' => 'New plan', 'price' => 25, 'menu_order' => 1 ),
					array( 'id' => $plan->get( 'id' ), 'title' => 'Renamed', 'price' => 20, 'menu_order' => 2 ),
				),
			)
		);
		$this->assertCount( 1, $res['errors'] );
		$this->assertWPErrorCodeEquals( 'unauthorized-plan', $res['errors'][0] );

		$product = new LLMS_Product( $course );
		$plans   = $product->get_access_plans( false, false );
		$this->assertCount( 1, $plans );
		$this->assertEquals( 'Renamed', $plans[0]->get( 'title' ) );
		$this->assertEquals( 20, $plans[0]->get( 'price' ) );

		// No buttons to add plans or to delete the saved one (the trash icon left is the one of the hidden new plan model).
		$this->assertStringNotContainsString( 'id="llms-new-access-plan"', $res['html'] );
		$this->assertStringNotContainsString( 'id="llms-access-plan-dialog"', $res['html'] );
		$this->assertStringContainsString( 'id="llms-save-access-plans"', $res['html'] );
		$this->assertSame( 1, substr_count( $res['html'], 'llms-plan-delete' ) );

		$died = false;
		ob_start(); // Closed by _wp_die_handler().
		try {
			LLMS_AJAX_Handler::delete_access_plan( array( 'plan_id' => $plan->get( 'id' ) ) );
			ob_end_clean();
		} catch ( WPAjaxDieContinueException $e ) {
			$died = true;
		}
		$this->assertTrue( $died );
		$this->assertEquals( 'publish', get_post_status( $plan->get( 'id' ) ) );

		// An instructor gets the buttons.
		$instructor = $this->factory->user->create( array( 'role' => 'instructor' ) );
		llms_get_post( $course )->set_instructors( array( array( 'id' => $instructor ) ) );
		wp_set_current_user( $instructor );
		$metabox       = new LLMS_Meta_Box_Product();
		$metabox->post = get_post( $course );
		$html          = $metabox->get_html();
		$this->assertStringContainsString( 'id="llms-new-access-plan"', $html );
		$this->assertSame( 2, substr_count( $html, 'llms-plan-delete' ) );
	}

	/**
	 * The instructors metabox store only discloses and accepts users the current user can view.
	 *
	 * @since 11.1.3
	 *
	 * @return void
	 */
	public function test_instructors_mb_store_user_scope() {

		// wp_send_json() only calls wp_die() during AJAX requests.
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, '_wp_die_handler' ), 1 );

		$admin       = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => 'admin-165@example.com' ) );
		$instructor  = $this->factory->user->create( array( 'role' => 'instructor', 'user_email' => 'instructor-165@example.com' ) );
		$other       = $this->factory->user->create( array( 'role' => 'instructor', 'user_email' => 'other-165@example.com' ) );
		$foreign     = $this->factory->student->create( array( 'user_email' => 'foreign-165@example.com' ) );
		$own_student = $this->factory->student->create( array( 'user_email' => 'own-165@example.com' ) );

		$course = $this->factory->course->create( array( 'sections' => 0, 'post_author' => $instructor ) );
		llms_get_post( $course )->set_instructors( array( array( 'id' => $instructor ) ) );

		$other_course = $this->factory->course->create( array( 'sections' => 0, 'post_author' => $other ) );
		llms_get_post( $other_course )->set_instructors( array( array( 'id' => $other ) ) );

		llms_enroll_student( $foreign, $other_course );
		llms_enroll_student( $own_student, $course );

		$save = function ( $ids ) use ( $course ) {
			return $this->do_ajax(
				'instructors_mb_store',
				array(
					'store_action' => 'save',
					'post_id'      => $course,
					'rows'         => array_map(
						function ( $id ) {
							return array( '_llms_id' => $id );
						},
						$ids
					),
				)
			);
		};
		$stored = function () use ( $course ) {
			return array_map( 'absint', wp_list_pluck( llms_get_post( $course )->get_instructors(), 'id' ) );
		};

		wp_set_current_user( $instructor );

		// Users the instructor can't view are neither returned nor saved, and look the same as a user that doesn't exist.
		$res = $save( array( $instructor, $admin, $foreign, $other, 999999 ) );
		$this->assertTrue( $res['success'] );
		$this->assertCount( 1, $res['data'] );
		$this->assertEquals( $instructor, $res['data'][0]['_llms_id'][0]['key'] );
		$this->assertStringContainsString( 'instructor-165@example.com', $res['data'][0]['_llms_id'][0]['title'] );
		foreach ( array( 'admin-165@', 'foreign-165@', 'other-165@' ) as $email ) {
			$this->assertStringNotContainsString( $email, wp_json_encode( $res ) );
		}
		$this->assertEquals( array( $instructor ), $stored() );

		// The instructor can still add their own student.
		$res = $save( array( $instructor, $own_student ) );
		$this->assertEquals( array( $instructor, $own_student ), $stored() );
		$this->assertStringContainsString( 'own-165@example.com', $res['data'][1]['_llms_id'][0]['title'] );

		// Instructors stored by someone else are kept and listed by name, without the email address of users the instructor can't view.
		wp_set_current_user( $admin );
		$save( array( $instructor, $other ) );
		$this->assertEquals( array( $instructor, $other ), $stored() );

		wp_set_current_user( $instructor );
		foreach ( array( 'load', 'save' ) as $action ) {
			$res = $this->do_ajax(
				'instructors_mb_store',
				array(
					'store_action' => $action,
					'post_id'      => $course,
					'rows'         => array( array( '_llms_id' => $instructor ), array( '_llms_id' => $other ) ),
				)
			);
			$this->assertEquals( get_userdata( $other )->display_name, $res['data'][1]['_llms_id'][0]['title'], $action );
			$this->assertStringNotContainsString( 'other-165@', wp_json_encode( $res ), $action );
		}
		$this->assertEquals( array( $instructor, $other ), $stored() );

		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, '_wp_die_handler' ), 1 );
	}

	/**
	 * Catch wp_die() called by ajax methods & store the output buffer contents for use later.
	 *
	 * @since 3.32.0
	 *
	 * @param string $msg Die msg.
	 * @return void
	 */
	public function _wp_die_handler( $msg ) {
		$this->last_response = ob_get_clean();
		throw new WPAjaxDieContinueException( $msg );
	}

}
