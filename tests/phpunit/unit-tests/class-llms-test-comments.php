<?php
/**
 * Test LLMS_Comments
 *
 * @package LifterLMS/Tests
 *
 * @group comments
 *
 * @since 3.37.12
 */
class LLMS_Test_Comments extends LLMS_Unit_Test_Case {

	/**
	 * Conditionally skips a test related to the `wp_count_comments()` method.
	 *
	 * @since 6.6.0
	 *
	 * @param boolean $should_count Whether the current version of WP should count comments.
	 * @return void
	 */
	public function maybe_skip_count_test( $should_count = false ) {

		if ( $should_count === LLMS_Unit_Test_Util::call_method( 'LLMS_Comments', 'should_modify_comment_counts' ) ) {
			global $wp_version;
			$this->markTestSkipped( "Test skipped on WP Version: {$wp_version}." );
		}

	}

	/**
	 * Test wp_count_comments() throws `_doing_it_wrong()` and returns early when called on WP 6.0 or later.
	 *
	 * @since 6.6.0
	 *
	 * @return void
	 */
	public function test_wp_count_comments_wp_6_dot_0_or_later() {

		$this->maybe_skip_count_test( true );

		$this->setExpectedIncorrectUsage( 'LLMS_Comments::wp_count_comments' );

		$expect = array( 123 );
		$this->assertEquals( $expect, LLMS_Comments::wp_count_comments( $expect, 123 ) );

	}

	/**
	 * Test wp_count_comments() when passing in a specific post id.
	 *
	 * @since 3.37.12
	 * @since 6.6.0 Added mock input data to guard against false-positives.
	 *               Skip test on WP 6.0 or later.
	 *
	 * @return void
	 */
	public function test_wp_count_comments_specific_post() {

		$this->maybe_skip_count_test();

		$expect = array( 123 );
		$this->assertEquals( $expect, LLMS_Comments::wp_count_comments( $expect, 123 ) );

	}

	/**
	 * Test wp_count_comments() when the transient already exists.
	 *
	 * @since 3.37.12
	 * @since 6.6.0 Skip test on WP 6.0 or later.
	 *
	 * @return void
	 */
	public function test_wp_count_comments_transient_exists() {

		$this->maybe_skip_count_test();

		$expect = array( 1 );
		set_transient( 'llms_count_comments', $expect, 10 );

		$this->assertEquals( $expect, LLMS_Comments::wp_count_comments( $expect, 0 ) );

	}

	/**
	 * Test wp_count_comments() when a new stats object should be generated
	 *
	 * @since 3.37.12
	 * @since 6.6.0 Skip test on WP 6.0 or later.
	 *
	 * @return void
	 */
	public function test_wp_count_comments_new() {

		$this->maybe_skip_count_test();

		// Insert 5 regular comments.
		$this->factory->comment->create_many( 5 );

		// Insert 5 other custom comment types (we don't want to mess with other plugins).
		$this->factory->comment->create_many( 5, array( 'comment_type' => 'custom_type' ) );

		// Insert 5 order notes, these will be excluded.
		$this->factory->comment->create_many( 5, array( 'comment_type' => 'llms_order_note' ) );

		$res = LLMS_Comments::wp_count_comments( array(), 0 );

		// Ensure the function creates the stats object in the correct format.
		$keys = array( 'approved', 'moderated', 'spam', 'trash', 'post-trashed', 'total_comments', 'all' );
		$this->assertEqualSets( $keys, array_keys( get_object_vars( $res ) ) );

		// Order notes should be excluded.
		$this->assertEquals( 10, $res->total_comments );
		$this->assertEquals( 10, $res->all );
		$this->assertEquals( 10, $res->approved );

		// All of these are default 0.
		$this->assertEquals( 0, $res->moderated );
		$this->assertEquals( 0, $res->spam );
		$this->assertEquals( 0, $res->trash );
		$this->assertEquals( 0, $res->{'post-trashed'} );

	}

	/**
	 * Test wp_count_comments() when another plugin has already created a stats object we want to modify
	 *
	 * @since 3.37.12
	 * @since 6.6.0 Skip test on WP 6.0 or later.
	 *
	 * @return void
	 */
	public function test_wp_count_comments_modify_existing() {

		$this->maybe_skip_count_test();

		// Insert 5 regular comments.
		$this->factory->comment->create_many( 5 );

		// Insert 5 other custom comment types (we don't want to mess with other plugins).
		$this->factory->comment->create_many( 5, array( 'comment_type' => 'custom_type' ) );

		// Insert 5 order notes, these will be excluded.
		$this->factory->comment->create_many( 5, array( 'comment_type' => 'llms_order_note' ) );

		remove_filter( 'wp_count_comments', array( 'LLMS_Comments', 'wp_count_comments' ), 999 );
		$stats = wp_count_comments();
		add_filter( 'wp_count_comments', array( 'LLMS_Comments', 'wp_count_comments' ), 999, 2 );

		$res = LLMS_Comments::wp_count_comments( $stats, 0 );

		// Ensure the function creates the stats object in the correct format.
		$keys = array( 'approved', 'moderated', 'spam', 'trash', 'post-trashed', 'total_comments', 'all' );
		$this->assertEqualSets( $keys, array_keys( get_object_vars( $res ) ) );

		// Order notes should be excluded.
		$this->assertEquals( 10, $res->total_comments );
		$this->assertEquals( 10, $res->all );
		$this->assertEquals( 10, $res->approved );

		// All of these are default 0.
		$this->assertEquals( 0, $res->moderated );
		$this->assertEquals( 0, $res->spam );
		$this->assertEquals( 0, $res->trash );
		$this->assertEquals( 0, $res->{'post-trashed'} );

	}

	/**
	 * Test should_modify_comment_counts().
	 *
	 * @since 6.6.0
	 *
	 * @return void
	 */
	public function test_should_modify_comment_counts() {

		global $wp_version;

		$orig_version = $wp_version;

		$tests = array(
			'6.0'     => false,
			'6.0-RC3' => false,
			'6.0-src' => false,
			'6.0.1'   => false,
			'5.9.3'   => true,
			'5.9.1'   => true,
			'5.9'     => true,
			'5.8.1'   => true,
			'5.8'     => true,
			'5.7'     => true,
		);

		foreach ( $tests as $wp_version => $expected ) {
			$this->assertEquals( $expected, LLMS_Unit_Test_Util::call_method( 'LLMS_Comments', 'should_modify_comment_counts' ) );
		}

		$wp_version = $orig_version;
	}

	/**
	 * Comments on lessons and membership restricted posts are hidden from comment feeds and REST responses.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_restricted_comments_hidden() {

		$course  = $this->factory->course->create_and_get( array( 'sections' => 1, 'lessons' => 1 ) );
		$lesson  = $course->get_lessons()[0];
		$student = $this->factory->student->create();
		llms_enroll_student( $student, $course->get( 'id' ) );

		$membership = $this->factory->membership->create();
		$member     = $this->factory->student->create();
		llms_enroll_student( $member, $membership );

		$restricted = $this->factory->post->create( array( 'meta_input' => array( '_llms_is_restricted' => 'yes', '_llms_restricted_levels' => array( $membership ) ) ) );
		$public     = $this->factory->post->create();

		$comments = array(
			'LESSON-COMMENT' => $lesson->get( 'id' ),
			'MEMBER-COMMENT' => $restricted,
			'PUBLIC-COMMENT' => $public,
		);
		foreach ( $comments as $text => $post_id ) {
			$this->factory->comment->create( array( 'comment_post_ID' => $post_id, 'comment_content' => $text, 'comment_approved' => 1 ) );
		}

		$feed_comments = function ( $url ) {
			$this->go_to( $url );
			return wp_list_pluck( $GLOBALS['wp_query']->comments, 'comment_content' );
		};

		// Logged out comment feeds.
		wp_set_current_user( 0 );
		$this->assertSame( array( 'PUBLIC-COMMENT' ), $feed_comments( home_url( '/?feed=comments-rss2' ) ) );
		$this->assertSame( array(), $feed_comments( home_url( '/?lesson=' . get_post_field( 'post_name', $lesson->get( 'id' ) ) . '&feed=rss2' ) ) );
		$this->assertSame( array(), $feed_comments( home_url( '/?p=' . $restricted . '&feed=rss2' ) ) );
		$this->assertSame( array( 'PUBLIC-COMMENT' ), $feed_comments( home_url( '/?p=' . $public . '&feed=rss2' ) ) );

		// Feeds are evaluated as for a logged out visitor, even for a member.
		wp_set_current_user( $member );
		$this->assertSame( array(), $feed_comments( home_url( '/?p=' . $restricted . '&feed=rss2' ) ) );

		// REST: the content of the restricted post's comment is hidden from visitors, shown to members.
		$rest_content = function () use ( $restricted ) {
			$request = new WP_REST_Request( 'GET', '/wp/v2/comments' );
			$request->set_param( 'post', $restricted );
			$data = rest_do_request( $request )->get_data();
			return array( $data[0]['content']['rendered'], $data[0]['author_name'] );
		};

		wp_set_current_user( 0 );
		$this->assertSame( array( '', '' ), $rest_content() );

		wp_set_current_user( $member );
		$this->assertStringContainsString( 'MEMBER-COMMENT', $rest_content()[0] );

		wp_set_current_user( 0 );
	}

}
