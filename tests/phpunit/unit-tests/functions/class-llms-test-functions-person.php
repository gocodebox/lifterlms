<?php
/**
 * Tests for LifterLMS Core Functions
 *
 * @group functions_person
 * @group functions
 * @group LLMS_Student
 *
 * @since 3.8.0
 * @since 3.9.0 Add tests for `llms_get_student()`.
 * @since 3.9.0 Add tests for `llms_get_usernames_blacklist()`.
 * @since 5.0.0 Add tests for `llms_set_password_reset_cookie()` and `llms_parse_password_reset_cookie()`.
 * @since 6.0.0 Removed testing of the removed `llms_set_person_auth_cookie()` function.
 */
class LLMS_Test_Functions_Person extends LLMS_UnitTestCase {

	/**
	 * Test llms_can_user_bypass_restrictions()
	 *
	 * @since 3.8.0
	 *
	 * @return void
	 */
	public function test_llms_can_user_bypass_restrictions() {

		// Allow admins to bypass.
		update_option( 'llms_grant_site_access', array( 'administrator' ) );

		$admin      = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$instructor = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$student    = $this->factory->user->create( array( 'role' => 'student' ) );

		$this->assertTrue( llms_can_user_bypass_restrictions( $admin ) );
		$this->assertFalse( llms_can_user_bypass_restrictions( $student ) );

		$this->assertFalse( llms_can_user_bypass_restrictions( 'fake' ) );

		// Pass in a student.
		$this->assertTrue( llms_can_user_bypass_restrictions( $admin ) );

		// Should still work with two roles.
		update_option( 'llms_grant_site_access', array( 'administrator', 'editor' ) );
		$this->assertTrue( llms_can_user_bypass_restrictions( $admin ) );

		// Test restrictions against a post.
		update_option( 'llms_grant_site_access', array( 'administrator', 'editor', 'instructor' ) );
		$course_id = $this->factory->course->create( array( 'sections' => 1, 'lessons' => 1, 'quizzes' => 1 ) );
		$course    = llms_get_post( $course_id );
		$lesson    = $course->get_lessons()[0];
		$quiz      = $lesson->get_quiz();
		$tests     = array( $course_id, $lesson->get( 'id' ), $quiz->get( 'id' ) );

		foreach ( $tests as $post_id ) {

			$this->assertTrue( llms_can_user_bypass_restrictions( $admin, $post_id ) );
			$this->assertFalse( llms_can_user_bypass_restrictions( $instructor, $post_id ) );
			$this->assertFalse( llms_can_user_bypass_restrictions( $student, $post_id ) );

		}

		$course->set_instructors( array(
			array(
				'id' => $instructor,
			)
		) );

		foreach ( $tests as $post_id ) {

			$this->assertTrue( llms_can_user_bypass_restrictions( $admin, $post_id ) );
			$this->assertTrue( llms_can_user_bypass_restrictions( $instructor, $post_id ) );
			$this->assertFalse( llms_can_user_bypass_restrictions( $student, $post_id ) );

		}

	}

	/**
	 * Test the llms_can_user_bypass_restrictions filter.
	 *
	 * @return void
	 */
	public function test_llms_can_user_bypass_restrictions_filter() {

		$student_id = $this->factory->user->create( array( 'role' => 'student' ) );
		$admin_id   = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$course_id  = $this->factory->course->create( array( 'sections' => 1, 'lessons' => 1 ) );

		// Student in allowed list but lacks edit_post on the course.
		update_option( 'llms_grant_site_access', array( 'student' ) );

		// Default: edit_post gate blocks student.
		$this->assertFalse( llms_can_user_bypass_restrictions( $student_id, $course_id ) );

		// Filter forces bypass.
		$callback = function () {
			return true;
		};
		add_filter( 'llms_can_user_bypass_restrictions', $callback );
		$this->assertTrue( llms_can_user_bypass_restrictions( $student_id, $course_id ) );
		remove_filter( 'llms_can_user_bypass_restrictions', $callback );

		// Default restored.
		$this->assertFalse( llms_can_user_bypass_restrictions( $student_id, $course_id ) );

		// Filter can deny access that default would allow.
		update_option( 'llms_grant_site_access', array( 'administrator' ) );
		$this->assertTrue( llms_can_user_bypass_restrictions( $admin_id, $course_id ) );

		$deny = function () {
			return false;
		};
		add_filter( 'llms_can_user_bypass_restrictions', $deny );
		$this->assertFalse( llms_can_user_bypass_restrictions( $admin_id, $course_id ) );
		remove_filter( 'llms_can_user_bypass_restrictions', $deny );

	}

	/**
	 * Test the llms_can_user_bypass_restrictions filter receives the post_id.
	 *
	 * @return void
	 */
	public function test_llms_can_user_bypass_restrictions_filter_args() {

		$student_id = $this->factory->user->create( array( 'role' => 'student' ) );
		$course_id  = $this->factory->course->create( array( 'sections' => 1, 'lessons' => 1, 'quizzes' => 1 ) );

		$received_post_id = null;
		$callback = function ( $can_bypass, $user, $post_id ) use ( &$received_post_id ) {
			$received_post_id = $post_id;
			return $can_bypass;
		};
		add_filter( 'llms_can_user_bypass_restrictions', $callback, 10, 3 );

		llms_can_user_bypass_restrictions( $student_id, $course_id );

		remove_filter( 'llms_can_user_bypass_restrictions', $callback, 10 );

		$this->assertSame( $course_id, $received_post_id );

	}

	/**
	 * Test llms_get_minimum_password_strength_name().
	 *
	 * @since Unknown.
	 *
	 * @return void
	 */
	public function test_llms_get_minimum_password_strength_name() {

		// Default value.
		$this->assertEquals( 'strong', llms_get_minimum_password_strength_name() );

		// Existing options.
		$this->assertEquals( 'strong', llms_get_minimum_password_strength_name( 'strong' ) );
		$this->assertEquals( 'medium', llms_get_minimum_password_strength_name( 'medium' ) );
		$this->assertEquals( 'weak', llms_get_minimum_password_strength_name( 'weak' ) );
		$this->assertEquals( 'very weak', llms_get_minimum_password_strength_name( 'very-weak' ) );

		// Custom option.
		$this->assertEquals( 'fake', llms_get_minimum_password_strength_name( 'fake' ) );

	}

	/**
	 * Test llms_get_password_meter_description().
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_llms_get_password_meter_description() {

		$weak = llms_get_password_meter_description( 'weak' );

		$this->assertSame( 'A password with at least 8 characters is required. To make it stronger, use both upper and lower case letters, numbers, and symbols.', $weak );
		$this->assertStringNotContainsString( 'weak', $weak );

		$this->assertSame(
			'A strong password is required with at least 8 characters. To make it stronger, use both upper and lower case letters, numbers, and symbols.',
			llms_get_password_meter_description( 'strong' )
		);
		$this->assertSame(
			'A medium password is required with at least 8 characters. To make it stronger, use both upper and lower case letters, numbers, and symbols.',
			llms_get_password_meter_description( 'medium' )
		);

		update_option( 'lifterlms_registration_password_min_strength', 'weak' );
		$this->assertSame( $weak, llms_get_user_information_field( 'password' )['meter_description'] );

		update_option( 'lifterlms_registration_password_min_strength', 'strong' );
		$this->assertSame( llms_get_password_meter_description( 'strong' ), llms_get_user_information_field( 'password' )['meter_description'] );

	}

	/**
	 * Test llms_get_password_meter_description() uses the minimum length.
	 *
	 * @return void
	 */
	public function test_llms_get_password_meter_description_min_length() {

		$this->assertSame(
			'A password with at least 12 characters is required. To make it stronger, use both upper and lower case letters, numbers, and symbols.',
			llms_get_password_meter_description( 'weak', 12 )
		);
		$this->assertSame(
			'A strong password is required with at least 10 characters. To make it stronger, use both upper and lower case letters, numbers, and symbols.',
			llms_get_password_meter_description( 'strong', 10 )
		);
		$this->assertSame(
			'A medium password is required with at least 6 characters. To make it stronger, use both upper and lower case letters, numbers, and symbols.',
			llms_get_password_meter_description( 'medium', '6' )
		);

	}

	/**
	 * Test llms_enroll_student() refuses to enroll without a user.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_llms_enroll_student_no_user() {

		global $wpdb;

		$course_id = $this->factory->course->create( array( 'sections' => 0 ) );
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );

		// Logged out.
		$this->assertFalse( llms_enroll_student( 0, $course_id ) );

		// Logged in: the current user isn't enrolled in place of the missing user.
		wp_set_current_user( $admin_id );
		$this->assertFalse( llms_enroll_student( '0', $course_id ) );
		$this->assertFalse( llms_is_user_enrolled( $admin_id, $course_id ) );
		wp_set_current_user( 0 );

		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}lifterlms_user_postmeta WHERE user_id = 0" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// A real user is still enrolled.
		$student_id = $this->factory->student->create();
		$this->assertTrue( llms_enroll_student( $student_id, $course_id ) );
		$this->assertTrue( llms_is_user_enrolled( $student_id, $course_id ) );
	}

	/**
	 * Test llms_unenroll_student() and llms_delete_student_enrollment() don't fall back to the current user without a user.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_llms_unenroll_student_no_user() {

		$course_id = $this->factory->course->create( array( 'sections' => 0 ) );
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		llms_enroll_student( $admin_id, $course_id, 'admin_1' );

		wp_set_current_user( $admin_id );
		$this->assertFalse( llms_unenroll_student( 0, $course_id, 'cancelled', 'any' ) );
		$this->assertFalse( llms_delete_student_enrollment( '0', $course_id, 'any' ) );
		$this->assertTrue( llms_is_user_enrolled( $admin_id, $course_id ) );
		wp_set_current_user( 0 );

		// A real user is still unenrolled.
		$this->assertTrue( llms_unenroll_student( $admin_id, $course_id, 'cancelled', 'any' ) );
		$this->assertFalse( llms_is_user_enrolled( $admin_id, $course_id ) );
	}

	/**
	 * Test llms_get_student
	 *
	 * @since 3.9.0
	 *
	 * @return void
	 */
	public function test_llms_get_student() {

		$uid = $this->factory->user->create();

		$this->assertTrue( is_a( llms_get_student( $uid ), 'LLMS_Student' ) );
		$this->assertTrue( is_a( llms_get_student( new WP_User( $uid ) ), 'LLMS_Student' ) );
		$this->assertTrue( is_a( llms_get_student( new LLMS_Student( $uid ) ), 'LLMS_Student' ) );

		$this->assertFalse( is_a( llms_get_student( $uid + 1 ), 'LLMS_Student' ) );
		$this->assertFalse( is_a( llms_get_student( 'string' ), 'LLMS_Student' ) );

	}

	/**
	 * Test llms_get_student autoload.
	 *
	 * @since 7.1.0
	 *
	 * @return void
	 */
	public function test_llms_get_student_autoload() {

		$uid = $this->factory->user->create();

		$this->assertFalse( llms_get_student( 0 ) );

		// Log in with uid.
		wp_set_current_user( $uid );
		$this->assertTrue( is_a( llms_get_student( new WP_User( $uid ) ), 'LLMS_Student' ) );
		$this->assertFalse( llms_get_student( 0, false ) );

		// Log out.
		wp_set_current_user( 0 );

	}

	/**
	 * Test llms_get_usernames_blocklist() function.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_get_usernames_blocklist() {

		$this->assertTrue( is_array( llms_get_usernames_blocklist() ) );
		$this->assertTrue( in_array( 'admin', llms_get_usernames_blocklist(), true ) );

	}

	/**
	 * Test llms_parse_password_reset_cookie() when no cookie is set.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_parse_password_reset_cookie_no_cookie() {

		$this->cookies->unset( sprintf( 'wp-resetpass-%s', COOKIEHASH ) );

		$res = llms_parse_password_reset_cookie();
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( 'llms_password_reset_no_cookie', $res );

	}

	/**
	 * Test llms_parse_password_reset_cookie() when the cookie is malformed.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_parse_password_reset_cookie_bad_cookie() {

		llms_set_password_reset_cookie( 'fake' );

		$res = llms_parse_password_reset_cookie();
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( 'llms_password_reset_invalid_cookie', $res );

	}

	/**
	 * Test llms_parse_password_reset_cookie() when the user doesn't exist.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_parse_password_reset_cookie_bad_user() {

		$uid = $this->factory->user->create() + 1; // Fake user.

		llms_set_password_reset_cookie( sprintf( '%d:fake', $uid ) );

		$res = llms_parse_password_reset_cookie();
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( 'llms_password_reset_invalid_key', $res );

	}

	/**
	 * Test llms_parse_password_reset_cookie() when the key is invalid.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_parse_password_reset_cookie_bad_key() {

		$uid = $this->factory->user->create();

		llms_set_password_reset_cookie( sprintf( '%d:fake', $uid ) );

		$res = llms_parse_password_reset_cookie();
		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( 'llms_password_reset_invalid_key', $res );

	}

	/**
	 * Test llms_parse_password_reset_cookie() when the key is expired.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_parse_password_reset_cookie_expired_key() {

		add_filter( 'password_reset_expiration', '__return_zero' );

		$user = $this->factory->user->create_and_get();
		$key  = get_password_reset_key( $user );

		llms_set_password_reset_cookie( sprintf( '%1$d:%2$s', $user->ID, $key ) );

		$res = llms_parse_password_reset_cookie();

		$this->assertWPError( $res );
		$this->assertWPErrorCodeEquals( 'llms_password_reset_expired_key', $res );

		remove_filter( 'password_reset_expiration', '__return_zero' );

	}

	/**
	 * Test llms_parse_password_reset_cookie() success.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_parse_password_reset_cookie_success() {

		$user = $this->factory->user->create_and_get();
		$key  = get_password_reset_key( $user );

		llms_set_password_reset_cookie( sprintf( '%1$d:%2$s', $user->ID, $key ) );

		$res = llms_parse_password_reset_cookie();

		$this->assertEquals( $user->user_login, $res['login'] );
		$this->assertEquals( $key, $res['key'] );

	}

	/**
	 * Test llms_set_password_reset_cookie() under default circumstances
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_set_password_reset_cookie() {

		$name = sprintf( 'wp-resetpass-%s', COOKIEHASH );
		$this->assertTrue( llms_set_password_reset_cookie( 'reset_pass' ) );

		$this->assertArrayHasKey( $name, $this->cookies->get_all() );
		$this->assertEquals( array(
			'value'    => 'reset_pass',
			'expires'  => 0,
			'path'     => '',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => false,
			'httponly' => true,
		), $this->cookies->get( $name ) );

	}

	/**
	 * Test that the llms_set_password_reset_cookie fails.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_set_password_reset_cookie_fail() {

		// Mock failure.
		$this->cookies->expect_error();

		$this->assertFalse( llms_set_password_reset_cookie( 'cookieval' ) );

	}

	/**
	 * Test llms_set_password_reset_cookie() when no value is set (expires the cookie).
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_set_password_reset_cookie_no_val() {

		$this->assertTrue( llms_set_password_reset_cookie() );
		$data = $this->cookies->get( sprintf( 'wp-resetpass-%s', COOKIEHASH ) );
		$this->assertEmpty( $data['value'] );
		$this->assertTrue( time() > $data['expires'] );

	}

	/**
	 * Test llms_set_password_reset_cookie() sets the cookie path properly.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_set_password_reset_cookie_path() {

		// Regular URL path.
		$_SERVER['REQUEST_URI'] = '/dashboard/lost-password';

		$this->assertTrue( llms_set_password_reset_cookie( 'reset_pass' ) );
		$data = $this->cookies->get( sprintf( 'wp-resetpass-%s', COOKIEHASH ) );
		$this->assertEquals( '/dashboard/lost-password', $data['path'] );

		// With query string.
		$_SERVER['REQUEST_URI'] = '/dashboard/lost-password?var1=1&var2=2';

		$this->assertTrue( llms_set_password_reset_cookie( 'reset_pass' ) );
		$data = $this->cookies->get( sprintf( 'wp-resetpass-%s', COOKIEHASH ) );
		$this->assertEquals( '/dashboard/lost-password', $data['path'] );

		// Reset.
		$_SERVER['REQUEST_URI'] = '';

	}

	/**
	 * Test llms_set_password_reset_cookie() sets a secure cookie when SSL is enabled on the site.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function test_llms_set_password_reset_cookie_ssl() {

		// Mock is_ssl() to return `true`.
		$_SERVER['HTTPS'] = 'ON';

		$this->assertTrue( llms_set_password_reset_cookie( 'reset_pass' ) );
		$data = $this->cookies->get( sprintf( 'wp-resetpass-%s', COOKIEHASH ) );
		$this->assertTrue( $data['secure'] );

		// Reset.
		unset( $_SERVER['HTTPS'] );

	}

	/**
	 * Test llms_set_user_login_time()
	 *
	 * @since 4.5.0
	 *
	 * @return void
	 */
	public function test_llms_set_user_login_time() {

		$user = $this->factory->user->create_and_get();

		$date = '2020-03-21 10:32:48';
		llms_tests_mock_current_time( $date );

		llms_set_user_login_time( $user->user_login, $user );

		$this->assertEquals( $date, get_user_meta( $user->ID, 'llms_last_login', true ) );

	}

	/**
	 * Test llms_validate_user() with validation errors.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_llms_validate_user_errors() {

		LLMS_Forms::instance()->install( true );

		$ret = llms_validate_user( array() );
		$this->assertIsWPError( $ret );
		$this->assertWPErrorCodeEquals( 'llms-form-missing-required', $ret );

	}

	/**
	 * Test llms_validate_user() success.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_llms_validate_user_success() {

		LLMS_Forms::instance()->install( true );

		$data = $this->get_mock_user_data_array();
		$user = $this->factory->user->create_and_get( array(
			'first_name' => 'Kyle',
			'user_email' => $data['email_address'],
		) );

		wp_set_current_user( $user->ID );

		$data['first_name'] = 'NotKyle';

		$this->assertTrue( llms_validate_user( $data , 'checkout' ) );

		$user = get_user_by( 'id', $user->ID );
		$this->assertEquals( 'Kyle', $user->first_name );

	}

}
