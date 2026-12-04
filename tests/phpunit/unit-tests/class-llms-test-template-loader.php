<?php
/**
 * Test LLMS_Template_Loader
 *
 * @package LifterLMS/Tests
 *
 * @group template_loader
 *
 * @since 3.41.1
 * @since 6.0.0 Added tests for the block loader.
 * @since 6.4.0 Updated tests on single restricted content template loading.
 */
class LLMS_Test_Template_Loader extends LLMS_UnitTestCase {

	/**
	 * Mock restriction id when calling `mock_page_restricted()`.
	 *
	 * @var integer
	 */
	private $mock_page_restricted_id = 987;

	/**
	 * Setup test case.
	 *
	 * @since 3.41.1
	 * @since 5.3.3 Renamed from `setUp()` for compat with WP core changes.
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();
		$this->main = new LLMS_Template_Loader();

	}

	/**
	 * Callback for testing custom restrictions applied through a filter.
	 *
	 * @since 3.41.1
	 * @since 4.10.1 Use `$this->mock_page_restricted_id` for the restriction_id to allow easy customization of the mocked data.
	 *
	 * @param array $restrictions Restriction data array from `llms_page_restricted()`.
	 * @param int   $post_id      WP_Post ID.
	 * @return array
	 */
	public function mock_page_restricted( $restrictions, $post_id  ) {

		$restrictions['is_restricted']  = true;
		$restrictions['reason']         = 'mock';
		$restrictions['restriction_id'] = $this->mock_page_restricted_id;

		return $restrictions;

	}

	/**
	 * Retrieve a WP_Post object for restriction-related tests.
	 *
	 * @since 3.41.1
	 *
	 * @param string $post_type Post type to be created.
	 * @return WP_Post
	 */
	protected function get_post_for_restrictions( $post_type = 'post' ) {
		return $this->factory->post->create_and_get( array(
			'post_type'    => $post_type,
			'post_content' => 'content',
			'post_excerpt' => 'excerpt',
		) );
	}

	/**
	 * Assertion helper for restriction-related tests.
	 *
	 * @since 3.41.1
	 *
	 * @param WP_Post $post    Post object
	 * @param string  $content Expected post_content string.
	 * @param string  $excerpt Expected post_excerpt string.
	 * @return void
	 */
	protected function assertContentEquals( $post, $content = 'content', $excerpt = 'excerpt' ) {

		$this->assertEquals( $content, $post->post_content );
		$this->assertEquals( $excerpt, $post->post_excerpt );

	}

	/**
	 * Test maybe_restrict_post_content(): LifterLMS post types are not skipped outside LifterLMS REST API requests
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_post_content_llms_post_type_restricted_outside_llms_rest() {

		add_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10, 2 );

		global $wp, $wp_query, $post;

		$post = $this->get_post_for_restrictions( 'course' );

		$this->main->maybe_restrict_post_content( $post, $wp_query );

		$this->assertContentEquals( $post, 'This content is restricted', 'This content is restricted' );

		// A namespace that only starts with "llms" is not the LifterLMS REST API.
		$wp->query_vars['rest_route'] = '/llms-other/v1/items/987';

		$post = $this->get_post_for_restrictions( 'course' );

		$this->main->maybe_restrict_post_content( $post, $wp_query );

		$this->assertContentEquals( $post, 'This content is restricted', 'This content is restricted' );

		unset( $wp->query_vars['rest_route'] );
		remove_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10 );

	}

	/**
	 * Test maybe_restrict_post_content(): for a skipped post type on a LifterLMS REST API request.
	 *
	 * @since 3.41.1
	 * @since 11.1.0 Skipped post types are only skipped on LifterLMS REST API requests.
	 *
	 * @return void
	 */
	public function test_maybe_restrict_post_content_skipped_post_type() {

		add_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10, 2 );

		global $wp, $wp_query, $post;

		$wp->query_vars['rest_route'] = '/llms/v1/courses/987';

		$post = $this->get_post_for_restrictions( 'course' );

		$this->main->maybe_restrict_post_content( $post, $wp_query );

		$this->assertContentEquals( $post );

		unset( $wp->query_vars['rest_route'] );
		remove_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10 );

	}

	/**
	 * Test maybe_restrict_post_content(): users who can edit the post get its real content.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_post_content_user_can_edit_post() {

		add_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10, 2 );

		global $wp_query, $post;

		$post = $this->get_post_for_restrictions( 'lesson' );

		// Another user can't edit the lesson: restricted.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'student' ) ) );
		$this->main->maybe_restrict_post_content( $post, $wp_query );
		$this->assertContentEquals( $post, 'This content is restricted', 'This content is restricted' );

		// The lesson's author can edit it: not restricted.
		$post = $this->get_post_for_restrictions( 'lesson' );
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'instructor' ) ) );
		wp_update_post( array( 'ID' => $post->ID, 'post_author' => get_current_user_id() ) );
		$post = get_post( $post->ID );
		$this->main->maybe_restrict_post_content( $post, $wp_query );
		$this->assertContentEquals( $post );

		remove_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10 );

	}

	/**
	 * Test maybe_restrict_post_content(): for a valid post type that's not restricted
	 *
	 * @since 3.41.1
	 *
	 * @return void
	 */
	public function test_maybe_restrict_post_content_not_restricted() {

		global $wp_query, $post;

		$post = $this->get_post_for_restrictions();

		$this->main->maybe_restrict_post_content( $post, $wp_query );

		$this->assertContentEquals( $post );

	}

	/**
	 * Test maybe_restrict_post_content(): for a post restricted by a membership (when not accessible by the user)
	 *
	 * @since 3.41.1
	 *
	 * @return void
	 */
	public function test_maybe_restrict_post_content_restricted_by_membership_not_accessible() {

		global $wp_query, $post;

		$membership = llms_get_post( $this->factory->post->create( array(
			'post_type' => 'llms_membership',
		) ) );

		$membership->set( 'restriction_add_notice', 'yes' );
		$membership->set( 'restriction_notice', 'no access.' );

		$post = $this->get_post_for_restrictions();

		update_post_meta( $post->ID, '_llms_restricted_levels', array( $membership->get( 'id' ) ) );
		update_post_meta( $post->ID, '_llms_is_restricted', 'yes' );

		$this->main->maybe_restrict_post_content( $post, $wp_query );

		$this->assertContentEquals( $post, 'no access.', 'no access.' );

	}

	/**
	 * Test the REST response of a restricted post doesn't output content rendered by `the_content` filters from elsewhere than the post's content.
	 *
	 * Page builders such as Elementor render a post's saved layout in place of its content.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_maybe_restrict_rest_item_response_builder_content() {

		global $wp_rest_server;

		$membership = llms_get_post( $this->factory->post->create( array( 'post_type' => 'llms_membership' ) ) );
		$membership->set( 'restriction_add_notice', 'yes' );
		$membership->set( 'restriction_notice', "You don't have access. [llms_test_rest_button]" );
		add_shortcode( 'llms_test_rest_button', function() {
			return '<a>Join</a>';
		} );

		$restricted = $this->factory->post->create( array( 'post_content' => 'Post content.' ) );
		$public     = $this->factory->post->create( array( 'post_content' => 'Public content.' ) );
		update_post_meta( $restricted, '_llms_restricted_levels', array( $membership->get( 'id' ) ) );
		update_post_meta( $restricted, '_llms_is_restricted', 'yes' );

		$builder = function( $content ) {
			return get_the_ID() ? 'BUILDER_LAYOUT_' . get_the_ID() : $content;
		};
		add_filter( 'the_content', $builder, 9 );

		// A new server fires `rest_api_init`, as on a REST request.
		add_filter( 'llms_is_rest', '__return_true' );
		$wp_rest_server = null;

		$get = function( $post_id ) {
			return rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post_id ) )->get_data()['content']['rendered'];
		};

		wp_set_current_user( 0 );
		// Formatted as `the_content` would format the message.
		$this->assertSame( "<p>You don&#8217;t have access. <a>Join</a></p>\n", $get( $restricted ) );
		$this->assertStringContainsString( 'BUILDER_LAYOUT_' . $public, $get( $public ) );

		// Members get the builder's layout.
		$student = $this->get_mock_student();
		$student->enroll( $membership->get( 'id' ) );
		wp_set_current_user( $student->get( 'id' ) );
		$this->assertStringContainsString( 'BUILDER_LAYOUT_' . $restricted, $get( $restricted ) );

		remove_filter( 'the_content', $builder, 9 );
		remove_shortcode( 'llms_test_rest_button' );
		remove_filter( 'llms_is_rest', '__return_true' );
		$wp_rest_server = null;
		wp_reset_postdata();

	}

	/**
	 * Test maybe_restrict_post_content(): for a post restricted by a membership that is accessible by the user
	 *
	 * @since 3.41.1
	 *
	 * @return void
	 */
	public function test_maybe_restrict_post_content_restricted_by_membership_is_accessible() {

		global $wp_query, $post;

		$membership = llms_get_post( $this->factory->post->create( array(
			'post_type' => 'llms_membership',
		) ) );

		$membership->set( 'restriction_add_notice', 'yes' );
		$membership->set( 'restriction_notice', 'no access.' );

		$post = $this->get_post_for_restrictions();

		update_post_meta( $post->ID, '_llms_restricted_levels', array( $membership->get( 'id' ) ) );
		update_post_meta( $post->ID, '_llms_is_restricted', 'yes' );

		$student = $this->get_mock_student();
		$student->enroll( $membership->get( 'id' ) );
		wp_set_current_user( $student->get( 'id' ) );

		$this->main->maybe_restrict_post_content( $post, $wp_query );

		$this->assertContentEquals( $post );

	}

	/**
	 * Test maybe_restrict_post_content(): for a custom restriction applied via filter by a 3rd party.
	 *
	 * @since 3.41.1
	 *
	 * @return void
	 */
	public function test_maybe_restrict_post_content_restricted_by_other() {

		add_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10, 2 );

		global $wp_query, $post;

		$post = $this->get_post_for_restrictions();

		$this->main->maybe_restrict_post_content( $post, $wp_query );

		$this->assertContentEquals( $post, 'This content is restricted', 'This content is restricted' );

		remove_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10 );

	}

	/**
	 * Test maybe_restrict_listed_content(): membership-restricted posts in search results show the restriction notice.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_listed_content_search() {

		global $post;

		$membership = llms_get_post( $this->factory->post->create( array(
			'post_type' => 'llms_membership',
		) ) );
		$membership->set( 'restriction_add_notice', 'yes' );
		$membership->set( 'restriction_notice', 'no access.' );

		$restricted = array();
		foreach ( array( 'post', 'page' ) as $post_type ) {
			$restricted[ $post_type ] = $this->factory->post->create( array(
				'post_type'    => $post_type,
				'post_title'   => 'Zebracorn ' . $post_type,
				'post_content' => 'SECRET_BODY',
				'post_excerpt' => 'page' === $post_type ? 'SECRET_EXCERPT' : '',
			) );
			update_post_meta( $restricted[ $post_type ], '_llms_restricted_levels', array( $membership->get( 'id' ) ) );
			update_post_meta( $restricted[ $post_type ], '_llms_is_restricted', 'yes' );
		}
		$public = $this->factory->post->create( array(
			'post_title'   => 'Zebracorn public',
			'post_content' => 'PUBLIC_BODY',
		) );

		LLMS_Install::create_visibilities();
		$this->go_to( add_query_arg( 's', 'Zebracorn', home_url( '/' ) ) );
		$this->assertTrue( is_search() );

		$this->main->maybe_prepare_listed_content_restriction();

		$render = function( $post_id ) use ( &$post ) {
			$post = get_post( $post_id );
			setup_postdata( $post );
			return array(
				apply_filters( 'the_content', get_the_content() ),
				get_the_excerpt( $post ),
			);
		};

		// Guests and logged in non-members.
		foreach ( array( 0, $this->get_mock_student()->get( 'id' ) ) as $user_id ) {
			wp_set_current_user( $user_id );
			foreach ( $restricted as $post_id ) {
				$this->assertSame( array( "<p>no access.</p>\n", 'no access.' ), $render( $post_id ) );
			}
			$this->assertStringContainsString( 'PUBLIC_BODY', $render( $public )[0] );
		}

		// Members.
		$student = $this->get_mock_student();
		$student->enroll( $membership->get( 'id' ) );
		wp_set_current_user( $student->get( 'id' ) );
		$this->assertStringContainsString( 'SECRET_BODY', $render( $restricted['post'] )[0] );
		$this->assertSame( 'SECRET_EXCERPT', $render( $restricted['page'] )[1] );

		// Sitewide membership: every listed post is restricted for non-members only.
		update_option( 'lifterlms_membership_required', $membership->get( 'id' ) );
		$this->assertStringContainsString( 'PUBLIC_BODY', $render( $public )[0] );
		wp_set_current_user( 0 );
		$this->assertSame( array( "<p>no access.</p>\n", 'no access.' ), $render( $public ) );
		delete_option( 'lifterlms_membership_required' );

		// Shortcodes in the notice are rendered in content, and in excerpts once displayed.
		add_shortcode( 'llms_test_button', function( $atts, $content ) {
			return '<a>' . $content . '</a>';
		} );
		$membership->set( 'restriction_notice', 'no access. [llms_test_button]Sign in[/llms_test_button]' );
		$post = get_post( $restricted['post'] );
		setup_postdata( $post );
		$this->assertSame( "<p>no access. <a>Sign in</a></p>\n", apply_filters( 'the_content', $post->post_content ) );
		// Callers such as the Post Excerpt block trim and strip tags before rendering shortcodes, so the excerpt keeps them as-is.
		$this->assertSame( 'no access. [llms_test_button]Sign in[/llms_test_button]', get_the_excerpt( $restricted['page'] ) );
		$this->assertSame( "<p>no access. <a>Sign in</a></p>\n", apply_filters( 'the_excerpt', get_the_excerpt( $post ) ) );

		// Content read for a given post is the notice too, whatever its more and page break tags.
		$more  = $this->factory->post->create( array( 'post_content' => 'Teaser words only members may read.<!--more-->Hidden body after the more tag.' ) );
		$paged = $this->factory->post->create( array( 'post_content' => 'First page only members may read.<!--nextpage-->Second page.' ) );
		foreach ( array( $more, $paged ) as $post_id ) {
			update_post_meta( $post_id, '_llms_restricted_levels', array( $membership->get( 'id' ) ) );
			update_post_meta( $post_id, '_llms_is_restricted', 'yes' );
			$this->assertSame( 'no access. [llms_test_button]Sign in[/llms_test_button]', get_the_content( null, false, $post_id ) );
		}
		remove_shortcode( 'llms_test_button' );
		$membership->set( 'restriction_notice', 'no access.' );

		// The queried post of a singular request is left to the template loader.
		$this->go_to( get_permalink( $restricted['post'] ) );
		$this->assertStringContainsString( 'SECRET_BODY', $render( $restricted['post'] )[0] );

		$this->remove_listed_content_restriction();
		wp_reset_postdata();

	}

	/**
	 * Remove the hooks added by maybe_prepare_listed_content_restriction().
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	private function remove_listed_content_restriction() {

		remove_filter( 'content_pagination', array( $this->main, 'maybe_restrict_listed_post_pages' ), 9999 );
		remove_filter( 'the_excerpt', array( $this->main, 'maybe_render_listed_excerpt_shortcodes' ), 9999 );
		remove_filter( 'the_content', array( $this->main, 'maybe_restrict_listed_content' ), 9999 );
		remove_filter( 'get_the_excerpt', array( $this->main, 'maybe_restrict_listed_content' ), 9999 );
	}

	/**
	 * Test maybe_restrict_listed_content(): posts listed inside a feed item are restricted as for an anonymous visitor.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_listed_content_feed() {

		global $post;

		$membership = llms_get_post( $this->factory->post->create( array(
			'post_type' => 'llms_membership',
		) ) );
		$membership->set( 'restriction_add_notice', 'yes' );
		$membership->set( 'restriction_notice', 'no access.' );

		$restricted = $this->factory->post->create( array(
			'post_content' => 'SECRET_BODY',
			'post_excerpt' => 'SECRET_EXCERPT',
		) );
		update_post_meta( $restricted, '_llms_restricted_levels', array( $membership->get( 'id' ) ) );
		update_post_meta( $restricted, '_llms_is_restricted', 'yes' );
		$public = $this->factory->post->create( array(
			'post_content' => 'PUBLIC_BODY',
		) );

		$this->go_to( add_query_arg( array( 'feed' => 'rss2', 's' => 'Zebracorn' ), home_url( '/' ) ) );
		$this->assertTrue( is_feed() );

		$this->main->maybe_prepare_listed_content_restriction();

		$render = function( $post_id ) use ( &$post ) {
			$post = get_post( $post_id );
			setup_postdata( $post );
			return array(
				apply_filters( 'the_content', get_the_content() ),
				get_the_excerpt( $post ),
			);
		};

		// Feeds may be cached without a per-user key, so members get the anonymous output too.
		$student = $this->get_mock_student();
		$student->enroll( $membership->get( 'id' ) );
		foreach ( array( 0, $student->get( 'id' ) ) as $user_id ) {
			wp_set_current_user( $user_id );
			$this->assertSame( array( "<p>no access.</p>\n", 'no access.' ), $render( $restricted ) );
			$this->assertStringContainsString( 'PUBLIC_BODY', $render( $public )[0] );
		}

		$this->remove_listed_content_restriction();
		wp_reset_postdata();

	}

	/**
	 * Test maybe_restrict_listed_content() on lesson and quiz listings.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_listed_content_lessons_quizzes() {

		global $post;

		$course  = $this->factory->course->create_and_get( array( 'sections' => 1, 'lessons' => 2, 'quizzes' => 1 ) );
		$lessons = $course->get_lessons();
		if ( ! $lessons[0]->get( 'quiz' ) ) {
			$lessons = array_reverse( $lessons );
		}
		$quiz_id = $lessons[0]->get( 'quiz' );
		$this->assertNotEmpty( $quiz_id );
		$lessons[0]->set( 'free_lesson', 'no' );
		$lessons[1]->set( 'free_lesson', 'yes' );

		foreach ( array( $lessons[0]->get( 'id' ), $lessons[1]->get( 'id' ), $quiz_id ) as $post_id ) {
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish', 'post_content' => 'SECRET_BODY_' . $post_id, 'post_excerpt' => 'SECRET_EXCERPT_' . $post_id ) );
		}

		$this->go_to( add_query_arg( 'post_type', 'lesson', home_url( '/' ) ) );
		$this->assertFalse( is_singular() );

		$this->main->maybe_prepare_listed_content_restriction();

		$render = function( $post_id ) use ( &$post ) {
			$post = get_post( $post_id );
			setup_postdata( $post );
			return array(
				apply_filters( 'the_content', get_the_content() ),
				get_the_excerpt( $post ),
			);
		};

		$restricted = array( "<p>This content is restricted</p>\n", 'This content is restricted' );

		// Guests and logged in students who aren't enrolled.
		foreach ( array( 0, $this->get_mock_student()->get( 'id' ) ) as $user_id ) {
			wp_set_current_user( $user_id );
			$this->assertSame( $restricted, $render( $lessons[0]->get( 'id' ) ) );
			$this->assertSame( $restricted, $render( $quiz_id ) );
			$this->assertStringContainsString( 'SECRET_BODY_' . $lessons[1]->get( 'id' ), $render( $lessons[1]->get( 'id' ) )[0] );
		}

		// Search results, which `llms_page_restricted()` otherwise treats as accessible.
		$this->go_to( add_query_arg( array( 's' => 'SECRET', 'post_type' => 'lesson' ), home_url( '/' ) ) );
		$this->assertTrue( is_search() );
		$this->assertSame( $restricted, $render( $lessons[0]->get( 'id' ) ) );
		$this->assertTrue( is_search() );
		$this->assertFalse( is_singular() );

		// Enrolled students.
		$student = $this->get_mock_student();
		$student->enroll( $course->get( 'id' ) );
		wp_set_current_user( $student->get( 'id' ) );
		$this->assertStringContainsString( 'SECRET_BODY_' . $lessons[0]->get( 'id' ), $render( $lessons[0]->get( 'id' ) )[0] );
		$this->assertSame( 'SECRET_EXCERPT_' . $quiz_id, $render( $quiz_id )[1] );

		// Feeds never output lessons or quizzes, so nothing is listed inside a feed item, even for enrolled students.
		$this->go_to( add_query_arg( 'feed', 'rss2', home_url( '/' ) ) );
		$this->assertTrue( is_feed() );
		$this->assertSame( array( '', '' ), $render( $lessons[0]->get( 'id' ) ) );
		$this->assertSame( array( '', '' ), $render( $quiz_id ) );

		$this->remove_listed_content_restriction();
		wp_reset_postdata();

	}

	/**
	 * Test lessons listed by a Query Loop block in a page are restricted in the page's REST API response.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_listed_content_rest() {

		global $wp_rest_server, $post;

		$course  = $this->factory->course->create_and_get( array( 'sections' => 1, 'lessons' => 2, 'quizzes' => 0 ) );
		$lessons = $course->get_lessons( 'ids' );
		llms_get_post( $lessons[0] )->set( 'free_lesson', 'no' );
		llms_get_post( $lessons[1] )->set( 'free_lesson', 'yes' );
		foreach ( $lessons as $lesson_id ) {
			wp_update_post( array( 'ID' => $lesson_id, 'post_status' => 'publish', 'post_content' => 'SECRET_BODY_' . $lesson_id ) );
		}

		$page_id = $this->factory->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"perPage":10,"postType":"lesson","order":"desc","orderBy":"title","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-content /--><!-- /wp:post-template --></div><!-- /wp:query --><!-- wp:paragraph --><p>PAGE_TEXT</p><!-- /wp:paragraph -->',
			)
		);

		wp_set_current_user( 0 );

		// A new server fires `rest_api_init`, as on a REST request.
		add_filter( 'llms_is_rest', '__return_true' );
		$wp_rest_server = null;

		$content = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/pages/' . $page_id ) )->get_data()['content']['rendered'];

		$this->assertStringNotContainsString( 'SECRET_BODY_' . $lessons[0], $content );
		$this->assertStringContainsString( 'This content is restricted', $content );
		$this->assertStringContainsString( 'SECRET_BODY_' . $lessons[1], $content );
		$this->assertStringContainsString( 'PAGE_TEXT', $content );

		// The listing filters leave the item of a REST response to `maybe_restrict_post_content()` (on `the_post`) and the LifterLMS REST API.
		$post = get_post( $lessons[0] );
		$this->assertStringContainsString( 'SECRET_BODY_' . $lessons[0], apply_filters( 'the_content', $post->post_content ) );

		$wp_rest_server = null;
		wp_reset_postdata();

	}

	/**
	 * Create a membership-restricted post and an unrestricted post for listing tests.
	 *
	 * @since [version]
	 *
	 * @return int[] Array with the membership ID, the restricted post ID, and the public post ID.
	 */
	private function create_restricted_and_public_posts() {

		$membership = $this->factory->post->create( array( 'post_type' => 'llms_membership' ) );

		$restricted = $this->factory->post->create(
			array(
				'post_content' => 'SECRET_BODY',
				'post_excerpt' => '',
				'post_date'    => '2026-11-02 00:00:00',
			)
		);
		update_post_meta( $restricted, '_llms_restricted_levels', array( $membership ) );
		update_post_meta( $restricted, '_llms_is_restricted', 'yes' );

		$public = $this->factory->post->create(
			array(
				'post_content' => 'PUBLIC_BODY',
				'post_excerpt' => '',
				'post_date'    => '2026-11-01 00:00:00',
			)
		);

		foreach ( array( $restricted, $public ) as $post_id ) {
			add_post_meta( $post_id, 'enclosure', "https://example.org/media-{$post_id}.mp3\n4510\naudio/mpeg\n" );
		}

		return array( $membership, $restricted, $public );
	}

	/**
	 * Test the enclosures of membership-restricted posts are not output in feeds, whoever is viewing.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_maybe_restrict_feed_enclosure() {

		global $post;

		list( $membership, $restricted, $public ) = $this->create_restricted_and_public_posts();

		$this->go_to( add_query_arg( 'feed', 'rss2', home_url( '/' ) ) );
		$this->main->maybe_prepare_feed_content_restriction();

		$render = function( $post_id ) use ( &$post ) {
			$post = get_post( $post_id );
			setup_postdata( $post );
			ob_start();
			rss_enclosure();
			atom_enclosure();
			return ob_get_clean();
		};

		$student = $this->get_mock_student();
		$student->enroll( $membership );
		foreach ( array( 0, $student->get( 'id' ) ) as $user_id ) {
			wp_set_current_user( $user_id );
			$this->assertSame( '', $render( $restricted ) );
			$this->assertSame( 2, substr_count( $render( $public ), "media-{$public}.mp3" ) );
		}

		remove_filter( 'the_content_feed', array( $this->main, 'maybe_restrict_feed_content' ), 9999 );
		remove_filter( 'the_excerpt_rss', array( $this->main, 'maybe_restrict_feed_content' ), 9999 );
		remove_filter( 'rss_enclosure', array( $this->main, 'maybe_restrict_feed_enclosure' ), 9999 );
		remove_filter( 'atom_enclosure', array( $this->main, 'maybe_restrict_feed_enclosure' ), 9999 );
		wp_reset_postdata();

	}

	/**
	 * Test membership-restricted posts are left out of a Latest Posts block showing post content.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_latest_posts_block_restricted_posts() {

		global $wp_rest_server;

		list( $membership, $restricted, $public ) = $this->create_restricted_and_public_posts();

		$block = '<!-- wp:latest-posts {"displayPostContent":true,"displayPostContentRadio":"full_post"} /-->';

		// Front end, full post mode.
		wp_set_current_user( 0 );
		$html = do_blocks( $block );
		$this->assertStringNotContainsString( 'SECRET_BODY', $html );
		$this->assertStringContainsString( 'PUBLIC_BODY', $html );

		// The restriction ends with the block.
		$this->assertCount( 2, get_posts( array( 'post__in' => array( $restricted, $public ), 'suppress_filters' => false ) ) );

		// Members see it.
		$student = $this->get_mock_student();
		$student->enroll( $membership );
		wp_set_current_user( $student->get( 'id' ) );
		$this->assertStringContainsString( 'SECRET_BODY', do_blocks( $block ) );

		// The block renderer used by the editor, in both content modes, for a contributor who is not a member.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'contributor' ) ) );
		add_filter( 'llms_is_rest', '__return_true' );
		$wp_rest_server = null;

		foreach ( array( 'full_post', 'excerpt' ) as $mode ) {
			$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/core/latest-posts' );
			$request->set_param( 'context', 'edit' );
			$request->set_param( 'attributes', array( 'displayPostContent' => true, 'displayPostContentRadio' => $mode ) );
			$response = rest_get_server()->dispatch( $request );

			$this->assertSame( 200, $response->get_status(), $mode );
			$this->assertStringNotContainsString( 'SECRET_BODY', $response->get_data()['rendered'], $mode );
			$this->assertStringContainsString( 'PUBLIC_BODY', $response->get_data()['rendered'], $mode );
		}

		remove_filter( 'llms_is_rest', '__return_true' );
		$wp_rest_server = null;

	}

	/**
	 * Test a Latest Posts block nested in the content shown by another one, and a Latest Posts block in excerpt mode.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_latest_posts_block_nested_and_excerpt_mode() {

		list( $membership, $restricted, $public ) = $this->create_restricted_and_public_posts();

		$category = $this->factory->category->create();
		wp_set_post_categories( $restricted, array( $category ) );
		wp_set_post_categories( $public, array( $category ) );

		// A public post, by its own author, whose content lists the category in full post mode.
		$author = $this->factory->user->create( array( 'role' => 'author' ) );
		$inner  = '<!-- wp:latest-posts {"displayPostContent":true,"displayPostContentRadio":"full_post","categories":[{"id":' . $category . '}]} /-->';
		$this->factory->post->create(
			array(
				'post_author'  => $author,
				'post_content' => 'HOST_BODY' . $inner,
				'post_date'    => '2026-11-03 00:00:00',
			)
		);

		wp_set_current_user( 0 );

		// Inner block inside an outer block in full post mode, then inside one in excerpt mode.
		foreach ( array( 'full_post', 'excerpt' ) as $outer_mode ) {
			$html = do_blocks( '<!-- wp:latest-posts {"displayPostContent":true,"displayPostContentRadio":"' . $outer_mode . '","selectedAuthor":' . $author . '} /-->' );
			if ( 'full_post' === $outer_mode ) {
				$this->assertStringContainsString( 'HOST_BODY', $html );
				$this->assertStringContainsString( 'PUBLIC_BODY', $html, $outer_mode );
			}
			$this->assertStringNotContainsString( 'SECRET_BODY', $html, $outer_mode );
			$this->assertFalse( has_filter( 'the_posts', array( $this->main, 'exclude_restricted_listed_posts' ) ), $outer_mode );
		}

		// Excerpt mode on the front end lists every post and doesn't attach the restriction while it renders.
		$attached = null;
		$check    = function ( $posts ) use ( &$attached ) {
			$attached = (bool) has_filter( 'the_posts', array( $this->main, 'exclude_restricted_listed_posts' ) );
			return $posts;
		};
		add_filter( 'the_posts', $check, 1 );
		$html = do_blocks( '<!-- wp:latest-posts {"displayPostContent":true,"displayPostContentRadio":"excerpt","categories":[{"id":' . $category . '}]} /-->' );
		remove_filter( 'the_posts', $check, 1 );

		$this->assertFalse( $attached );
		$this->assertStringContainsString( get_the_title( $restricted ), $html );
		$this->assertStringContainsString( get_the_title( $public ), $html );

	}

	/**
	 * Test maybe_prepare_feed_content_restriction(): filters are only attached on feed requests.
	 *
	 * @since 10.1.0
	 *
	 * @return void
	 */
	public function test_maybe_prepare_feed_content_restriction() {

		global $wp_query;

		$wp_query->is_feed = false;
		$this->main->maybe_prepare_feed_content_restriction();
		$this->assertFalse( has_filter( 'the_content_feed', array( $this->main, 'maybe_restrict_feed_content' ) ) );
		$this->assertFalse( has_filter( 'the_excerpt_rss', array( $this->main, 'maybe_restrict_feed_content' ) ) );

		$wp_query->is_feed = true;
		$this->main->maybe_prepare_feed_content_restriction();
		$this->assertEquals( 9999, has_filter( 'the_content_feed', array( $this->main, 'maybe_restrict_feed_content' ) ) );
		$this->assertEquals( 9999, has_filter( 'the_excerpt_rss', array( $this->main, 'maybe_restrict_feed_content' ) ) );

		$wp_query->is_feed = false;
		remove_filter( 'the_content_feed', array( $this->main, 'maybe_restrict_feed_content' ), 9999 );
		remove_filter( 'the_excerpt_rss', array( $this->main, 'maybe_restrict_feed_content' ), 9999 );

	}

	/**
	 * Test maybe_restrict_feed_content(): lessons and quizzes are never output in feeds, regardless of the user.
	 *
	 * Feeds may be cached without a per-user key, so a free lesson, an enrolled student, and an
	 * administrator all get the same empty output.
	 *
	 * @since 10.3.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_feed_content_lesson_and_quiz() {

		global $post, $wp_query;

		$course_id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$lesson    = $this->factory->post->create_and_get(
			array(
				'post_type'    => 'lesson',
				'post_content' => 'UNIQUE_LESSON_BODY',
			)
		);
		update_post_meta( $lesson->ID, '_llms_parent_course', $course_id );

		$wp_query->is_singular = false;
		$wp_query->is_search   = true;

		$this->add_feed_restriction_filters();

		// Anonymous, paid lesson.
		$post = $lesson;
		$this->assertSame( '', apply_filters( 'the_content_feed', 'UNIQUE_LESSON_BODY', 'rss2' ) );
		$this->assertSame( '', apply_filters( 'the_excerpt_rss', 'UNIQUE_LESSON_BODY' ) );
		$this->assertTrue( $wp_query->is_search );
		$this->assertFalse( $wp_query->is_singular );

		// Free lesson.
		update_post_meta( $lesson->ID, '_llms_free_lesson', 'yes' );
		$this->assertSame( '', apply_filters( 'the_content_feed', 'UNIQUE_LESSON_BODY', 'rss2' ) );
		update_post_meta( $lesson->ID, '_llms_free_lesson', 'no' );

		// Enrolled student.
		$student = $this->get_mock_student( true );
		$student->enroll( $course_id );
		$this->assertSame( '', apply_filters( 'the_content_feed', 'UNIQUE_LESSON_BODY', 'rss2' ) );

		// Administrator.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', apply_filters( 'the_content_feed', 'UNIQUE_LESSON_BODY', 'rss2' ) );

		// Quiz.
		$post = $this->factory->post->create_and_get(
			array(
				'post_type'    => 'llms_quiz',
				'post_content' => 'UNIQUE_QUIZ_BODY',
			)
		);
		$this->assertSame( '', apply_filters( 'the_content_feed', 'UNIQUE_QUIZ_BODY', 'rss2' ) );

		wp_set_current_user( 0 );
		$this->remove_feed_restriction_filters();

	}

	/**
	 * Test maybe_restrict_feed_content(): course feeds output the public sales description for every viewer.
	 *
	 * @since 10.3.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_feed_content_course_sales_content() {

		global $post, $wp_query;

		$post = $this->factory->post->create_and_get(
			array(
				'post_type'    => 'course',
				'post_content' => 'UNIQUE_COURSE_BODY',
				'post_excerpt' => 'PUBLIC_EXCERPT',
			)
		);

		$wp_query->is_singular = false;
		$wp_query->is_search   = false;
		setup_postdata( $post );

		$this->add_feed_restriction_filters();

		// Anonymous: sales excerpt replaces the body, no enrollment templates.
		$content = apply_filters( 'the_content_feed', 'UNIQUE_COURSE_BODY', 'rss2' );
		$this->assertStringNotContainsString( 'UNIQUE_COURSE_BODY', $content );
		$this->assertStringContainsString( 'PUBLIC_EXCERPT', $content );
		$this->assertStringNotContainsString( 'llms-', $content );
		$this->assertSame( 'PUBLIC_EXCERPT', apply_filters( 'the_excerpt_rss', 'PUBLIC_EXCERPT' ) );

		// Enrolled student gets the same output.
		$student = $this->get_mock_student( true );
		$student->enroll( $post->ID );
		$this->assertSame( $content, apply_filters( 'the_content_feed', 'UNIQUE_COURSE_BODY', 'rss2' ) );
		wp_set_current_user( 0 );

		// No excerpt: the course description itself is public, minus dynamic blocks and shortcodes.
		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_excerpt' => '',
				'post_content' => '<!-- wp:paragraph --><p>UNIQUE_COURSE_BODY</p><!-- /wp:paragraph --><!-- wp:llms/pricing-table /-->[lifterlms_pricing_table]',
			)
		);
		$post = get_post( $post->ID );
		setup_postdata( $post );
		$described = apply_filters( 'the_content_feed', 'UNIQUE_COURSE_BODY', 'rss2' );
		$this->assertStringContainsString( 'UNIQUE_COURSE_BODY', $described );
		$this->assertStringNotContainsString( 'llms-', $described );
		$this->assertStringNotContainsString( 'lifterlms_pricing_table', $described );

		// Generated excerpt comes from the same static rendering.
		$generated = apply_filters( 'the_excerpt_rss', 'Course Information Enroll Now UNIQUE_COURSE_BODY' );
		$this->assertStringContainsString( 'UNIQUE_COURSE_BODY', $generated );
		$this->assertStringNotContainsString( 'Enroll Now', $generated );

		// Sales page redirect: no public body.
		update_post_meta( $post->ID, '_llms_sales_page_content_type', 'url' );
		update_post_meta( $post->ID, '_llms_sales_page_content_url', 'https://example.com/sales' );

		$redirected = apply_filters( 'the_content_feed', 'UNIQUE_COURSE_BODY', 'rss2' );
		$this->assertStringNotContainsString( 'UNIQUE_COURSE_BODY', $redirected );
		$this->assertSame( 'This content is restricted', $redirected );
		$this->assertSame( 'This content is restricted', apply_filters( 'the_excerpt_rss', 'UNIQUE_COURSE_BODY' ) );

		wp_reset_postdata();
		$this->remove_feed_restriction_filters();

	}

	/**
	 * Test maybe_restrict_feed_content(): certificates are never output in feeds, regardless of the user.
	 *
	 * @since 10.3.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_feed_content_certificate() {

		global $post;

		$author = $this->factory->user->create();
		$admin  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$post   = $this->factory->post->create_and_get(
			array(
				'post_type'    => 'llms_my_certificate',
				'post_author'  => $author,
				'post_content' => 'SECRET_CERT_BODY',
			)
		);

		$this->add_feed_restriction_filters();

		wp_set_current_user( 0 );
		$this->assertSame( '', apply_filters( 'the_content_feed', 'SECRET_CERT_BODY', 'rss2' ) );
		$this->assertSame( '', apply_filters( 'the_excerpt_rss', 'SECRET_CERT_BODY' ) );

		$certificate = new LLMS_User_Certificate( $post->ID );
		$certificate->set( 'allow_sharing', 'yes' );
		$this->assertSame( '', apply_filters( 'the_content_feed', 'SECRET_CERT_BODY', 'rss2' ) );

		wp_set_current_user( $author );
		$this->assertSame( '', apply_filters( 'the_content_feed', 'SECRET_CERT_BODY', 'rss2' ) );

		wp_set_current_user( $admin );
		$this->assertSame( '', apply_filters( 'the_content_feed', 'SECRET_CERT_BODY', 'rss2' ) );

		$post = $this->factory->post->create_and_get(
			array(
				'post_type'    => 'llms_certificate',
				'post_content' => 'TEMPLATE_BODY',
			)
		);
		$this->assertSame( '', apply_filters( 'the_content_feed', 'TEMPLATE_BODY', 'rss2' ) );

		wp_set_current_user( 0 );
		$this->remove_feed_restriction_filters();

	}

	/**
	 * Attach feed restriction callbacks.
	 *
	 * @since 10.3.0
	 *
	 * @return void
	 */
	private function add_feed_restriction_filters() {

		add_filter( 'the_content_feed', array( $this->main, 'maybe_restrict_feed_content' ), 9999 );
		add_filter( 'the_excerpt_rss', array( $this->main, 'maybe_restrict_feed_content' ), 9999 );

	}

	/**
	 * Remove feed restriction callbacks.
	 *
	 * @since 10.3.0
	 *
	 * @return void
	 */
	private function remove_feed_restriction_filters() {

		remove_filter( 'the_content_feed', array( $this->main, 'maybe_restrict_feed_content' ), 9999 );
		remove_filter( 'the_excerpt_rss', array( $this->main, 'maybe_restrict_feed_content' ), 9999 );

	}

	/**
	 * Test maybe_restrict_feed_content(): for a valid post type that's not restricted.
	 *
	 * @since 10.1.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_feed_content_not_restricted() {

		global $post;

		$post = $this->get_post_for_restrictions();

		$this->assertEquals( 'content', $this->main->maybe_restrict_feed_content( 'content' ) );

	}

	/**
	 * Test maybe_restrict_feed_content(): for a post restricted by a membership (when not accessible by the user).
	 *
	 * @since 10.1.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_feed_content_restricted_by_membership_not_accessible() {

		global $post;

		$membership = llms_get_post( $this->factory->post->create( array(
			'post_type' => 'llms_membership',
		) ) );

		$membership->set( 'restriction_add_notice', 'yes' );
		$membership->set( 'restriction_notice', 'no access.' );

		$post = $this->get_post_for_restrictions();

		update_post_meta( $post->ID, '_llms_restricted_levels', array( $membership->get( 'id' ) ) );
		update_post_meta( $post->ID, '_llms_is_restricted', 'yes' );

		$this->assertEquals( 'no access.', $this->main->maybe_restrict_feed_content( 'content' ) );

	}

	/**
	 * Test maybe_restrict_feed_content(): a membership-restricted post stays restricted for a member and an admin.
	 *
	 * Feeds may be cached without a per-user key, so a request from a user with access must not
	 * expose the body.
	 *
	 * @since 10.1.0
	 * @since 10.3.0 Members and administrators get the restriction notice too.
	 *
	 * @return void
	 */
	public function test_maybe_restrict_feed_content_restricted_by_membership_is_accessible() {

		global $post;

		$membership = llms_get_post( $this->factory->post->create( array(
			'post_type' => 'llms_membership',
		) ) );

		$membership->set( 'restriction_add_notice', 'yes' );
		$membership->set( 'restriction_notice', 'no access.' );

		$post = $this->get_post_for_restrictions();

		update_post_meta( $post->ID, '_llms_restricted_levels', array( $membership->get( 'id' ) ) );
		update_post_meta( $post->ID, '_llms_is_restricted', 'yes' );

		$student = $this->get_mock_student();
		$student->enroll( $membership->get( 'id' ) );
		wp_set_current_user( $student->get( 'id' ) );

		$this->assertEquals( 'no access.', $this->main->maybe_restrict_feed_content( 'content' ) );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertEquals( 'no access.', $this->main->maybe_restrict_feed_content( 'content' ) );

		wp_set_current_user( 0 );

	}

	/**
	 * Test maybe_restrict_feed_content(): sitewide membership restriction applies to every viewer.
	 *
	 * @since 10.3.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_feed_content_sitewide_membership() {

		global $post;

		$membership = llms_get_post( $this->factory->post->create( array(
			'post_type' => 'llms_membership',
		) ) );
		update_option( 'lifterlms_membership_required', $membership->get( 'id' ) );

		$post = $this->get_post_for_restrictions();

		$this->assertEquals( 'This content is restricted', $this->main->maybe_restrict_feed_content( 'content' ) );

		$student = $this->get_mock_student( true );
		$student->enroll( $membership->get( 'id' ) );
		$this->assertEquals( 'This content is restricted', $this->main->maybe_restrict_feed_content( 'content' ) );

		wp_set_current_user( 0 );
		delete_option( 'lifterlms_membership_required' );

	}

	/**
	 * Test maybe_restrict_feed_content(): for a custom restriction applied via filter by a 3rd party.
	 *
	 * @since 10.1.0
	 *
	 * @return void
	 */
	public function test_maybe_restrict_feed_content_restricted_by_other() {

		add_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10, 2 );

		global $post;

		$post = $this->get_post_for_restrictions();

		$this->assertEquals( 'This content is restricted', $this->main->maybe_restrict_feed_content( 'content' ) );

		remove_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10 );

	}

	/**
	 * Test template_loader() with a screen we don't care about modifying
	 *
	 * @since 4.10.1
	 *
	 * @return void
	 */
	public function test_template_loader_default() {

		$this->assertEquals( '/html/wp-content/theme/atheme/mock.php', $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) );

	}

	/**
	 * Test template_loader() replaces the content and excerpt of a restricted queried post, which themes and SEO plugins read in the page head.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_template_loader_restricted_queried_post_summary() {

		$membership = llms_get_post( $this->factory->post->create( array( 'post_type' => 'llms_membership' ) ) );
		$membership->set( 'restriction_add_notice', 'yes' );
		$membership->set( 'restriction_notice', 'no access.' );

		$post_id = $this->factory->post->create(
			array(
				'post_content' => 'SECRET_BODY',
				'post_excerpt' => 'SECRET_EXCERPT',
			)
		);
		update_post_meta( $post_id, '_llms_restricted_levels', array( $membership->get( 'id' ) ) );
		update_post_meta( $post_id, '_llms_is_restricted', 'yes' );

		// Members.
		$student = $this->get_mock_student();
		$student->enroll( $membership->get( 'id' ) );
		wp_set_current_user( $student->get( 'id' ) );
		$this->go_to( get_permalink( $post_id ) );
		$this->main->template_loader( 'mock.php' );
		$this->assertSame( 'SECRET_BODY', get_queried_object()->post_content );
		$this->assertSame( 'SECRET_EXCERPT', get_the_excerpt( $post_id ) );

		// Visitors without access.
		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $post_id ) );
		$this->main->template_loader( 'mock.php' );
		$this->assertSame( 'no access.', get_queried_object()->post_content );
		$this->assertSame( 'no access.', get_queried_object()->post_excerpt );
		$this->assertSame( 'no access.', get_the_excerpt( $post_id ) );

		// Other posts keep their excerpt.
		$other = $this->factory->post->create( array( 'post_excerpt' => 'OTHER_EXCERPT' ) );
		$this->assertSame( 'OTHER_EXCERPT', get_the_excerpt( $other ) );

		remove_filter( 'get_the_excerpt', array( $this->main, 'maybe_restrict_queried_post_excerpt' ), 9999 );
		llms_clear_notices();

	}

	/**
	 * Test template_loader() on the blog (home) page.
	 *
	 * @since 4.10.1
	 *
	 * @return void
	 */
	public function test_template_loader_is_home() {

		// Mock `llms_page_restricted()` to have a sitewide membership restriction.
		$handler = function( $results ) {
			$results['reason'] = 'sitewide_membership';
			$results['is_restricted'] = true;
			return $results;
		};

		// Mock `is_home()` so it looks like we're on the blog post page.
		global $wp_query;
		$temp = $wp_query->is_home;
		$wp_query->is_home = true;

		// No restrictions.
		$this->assertEquals( '/html/wp-content/theme/atheme/mock.php', $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) );
		$this->assertSame( 0, did_action( 'lifterlms_content_restricted' ) );
		$this->assertSame( 0, did_action( 'llms_content_restricted_by_sitewide_membership' ) );
		$this->assertFalse( has_action( 'loop_start', 'llms_print_notices' ) );

		// Has restrictions.
		add_filter( 'llms_page_restricted', $handler );
		$this->assertEquals( '/html/wp-content/theme/atheme/mock.php', $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) );
		$this->assertSame( 1, did_action( 'lifterlms_content_restricted' ) );
		$this->assertSame( 1, did_action( 'llms_content_restricted_by_sitewide_membership' ) );
		$this->assertEquals( 5, has_action( 'loop_start', 'llms_print_notices' ) );

		// Reset.
		$wp_query->is_home = $temp;
		remove_filter( 'llms_page_restricted', $handler );

	}

	/**
	 * Test template_loader() for restricted pages.
	 *
	 * @since 4.10.1
	 * @since 6.4.0 Updated to reflect changes in the `template_loader()` method for single restricted content template.
	 *
	 * @return void
	 */
	public function test_template_loader_page_is_restricted() {

		add_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10, 2 );

		// Modify the template & fire actions.
		// `template_loader()` returns the original template for single restricted content.
		$this->assertEquals( 'mock.php', basename( $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) ) );
		// And defers the single restricted content template redirect at `template_include|100`.
		$this->assertSame( 100, has_filter( 'template_include', array( $this->main, 'maybe_force_php_template' ) ) );
		// `maybe_force_php_template()` returns the single restricted content template.
		$this->assertEquals( 'single-no-access.php', basename( $this->main->maybe_force_php_template( '/html/wp-content/theme/atheme/mock.php' ) ) );
		$this->assertSame( 1, did_action( 'lifterlms_content_restricted' ) );
		$this->assertSame( 1, did_action( 'llms_content_restricted_by_mock' ) );

		// Courses and memberships return the original template (but still fire actions).
		global $post;
		foreach ( array( 'course', 'llms_membership' ) as $i => $post_type ) {

			$post = $this->factory->post->create_and_get( compact( 'post_type' ) );
			$this->mock_page_restricted_id = $post->ID;

			$this->assertEquals( '/html/wp-content/theme/atheme/mock.php', $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) );
			$this->assertSame( $i + 2, did_action( 'lifterlms_content_restricted' ) );
			$this->assertSame( $i + 2, did_action( 'llms_content_restricted_by_mock' ) );

		}

		remove_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10 );

	}

	/**
	 * Test block_template_loader() for restricted pages.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_block_template_loader_page_is_restricted() {

		! function_exists( 'wp_is_block_theme' ) && $this->markTestSkipped( 'FSE not available.' );

		add_filter( 'llms_is_block_theme', '__return_true', 11 );

		add_filter( 'llms_page_restricted', array( $this, 'mock_page_restricted' ), 10, 2 );

		// Modify the template & fire actions.
		// Check we're going to load the expected block template.
		$this->assertEquals(
			llms()->block_templates()->add_llms_block_templates(
				array(),
				array( 'slug__in' => array( LLMS_Block_Templates::LLMS_BLOCK_TEMPLATES_PREFIX . 'single-no-access' ) )
			),
			$this->main->block_template_loader( array(), array(), 'wp_template' )
		);
		// Check we're going to prevent the loading of the PHP template.
		$this->assertTrue( (bool) has_filter( 'llms_force_php_template_loading', '__return_false' ) );
		$this->assertEquals( 'template-canvas.php', $this->main->template_loader( 'template-canvas.php' ) );
		remove_filter( 'llms_force_php_template_loading', '__return_false' );

		$this->assertSame( 1, did_action( 'lifterlms_content_restricted' ) );
		$this->assertSame( 1, did_action( 'llms_content_restricted_by_mock' ) );

		// Courses and memberships return the original template (but still fire actions).
		global $post;
		foreach ( array( 'course', 'llms_membership' ) as $i => $post_type ) {

			$post = $this->factory->post->create_and_get( compact( 'post_type' ) );
			$this->mock_page_restricted_id = $post->ID;

			// Check we're not to going a specific lifterlms block template.
			$this->assertEquals(
				array(),
				$this->main->block_template_loader( array(), array(), 'wp_template' ),
				$post_type
			);

			// Check we're not going to prevent the loading of the PHP template.
			$this->assertFalse( (bool) has_filter( 'llms_force_php_template_loading', '__return_false' ), $post_type );
			// But still the default template is loaded by the template loader.
			$this->assertEquals( 'template-canvas.php', $this->main->template_loader( 'template-canvas.php' ), $post_type );

			$this->assertSame( $i + 2, did_action( 'lifterlms_content_restricted' ), $post_type );
			$this->assertSame( $i + 2, did_action( 'llms_content_restricted_by_mock' ), $post_type );

		}

		remove_filter( 'llms_is_block_theme', '__return_true', 11 );

	}

	/**
	 * Test template_loader() with the course catalog.
	 *
	 * @since 4.10.1
	 *
	 * @return void
	 */
	public function test_template_loader_courses() {

		// Post type archive.
		$this->go_to( get_post_type_archive_link( 'course' ) );
		$this->assertEquals( 'archive-course.php', basename( $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) ) );

		// Check the course catalog page.
		LLMS_Install::create_pages();
		$this->go_to( get_permalink( llms_get_page_id( 'courses' ) ) );
		$this->assertEquals( 'archive-course.php', basename( $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) ) );

	}

	/**
	 * Test block_template_loader() on courses archives with a block theme.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_block_template_loader_for_courses() {

		! function_exists( 'wp_is_block_theme' ) && $this->markTestSkipped( 'FSE not available.' );

		add_filter( 'llms_is_block_theme', '__return_true', 11 );

		// Post type archive.
		$this->go_to( get_post_type_archive_link( 'course' ) );
		// Check we're going to load the expected block template.
		$this->assertEquals(
			llms()->block_templates()->add_llms_block_templates(
				array(),
				array( 'slug__in' => array( LLMS_Block_Templates::LLMS_BLOCK_TEMPLATES_PREFIX . 'archive-course' ) )
			),
			$this->main->block_template_loader( array(), array(), 'wp_template' )
		);
		// Check we're going to prevent the loading of the PHP template.
		$this->assertTrue( (bool) has_filter( 'llms_force_php_template_loading', '__return_false' ) );
		$this->assertEquals( 'template-canvas.php', $this->main->template_loader( 'template-canvas.php' ) );
		remove_filter( 'llms_force_php_template_loading', '__return_false' );

		// Check the course catalog page.
		LLMS_Install::create_pages();
		$this->go_to( get_permalink( llms_get_page_id( 'courses' ) ) );
		// Check we're going to load the expected block template.
		$this->assertEquals(
			llms()->block_templates()->add_llms_block_templates(
				array(),
				array( 'slug__in' => array( LLMS_Block_Templates::LLMS_BLOCK_TEMPLATES_PREFIX . 'archive-course' ) )
			),
			$this->main->block_template_loader( array(), array(), 'wp_template' )
		);
		// Check we're going to prevent the loading of the PHP template.
		$this->assertTrue( (bool) has_filter( 'llms_force_php_template_loading', '__return_false' ) );
		$this->assertEquals( 'template-canvas.php', $this->main->template_loader( 'template-canvas.php' ) );
		remove_filter( 'llms_force_php_template_loading', '__return_false' );

		remove_filter( 'llms_is_block_theme', '__return_true', 11 );

	}

	/**
	 * Test template_loader() with the membership catalog.
	 *
	 * @since 4.10.1
	 *
	 * @return void
	 */
	public function test_template_loader_memberships() {

		// Post type archive.
		$this->go_to( get_post_type_archive_link( 'llms_membership' ) );
		$this->assertEquals( 'archive-llms_membership.php', basename( $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) ) );

		// Check the membership catalog page.
		LLMS_Install::create_pages();
		$this->go_to( get_permalink( llms_get_page_id( 'memberships' ) ) );
		$this->assertEquals( 'archive-llms_membership.php', basename( $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) ) );

	}

	/**
	 * Test block_template_loader() on membership archives with a block theme.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_block_template_loader_for_memberships() {

		! function_exists( 'wp_is_block_theme' ) && $this->markTestSkipped( 'FSE not available.' );

		add_filter( 'llms_is_block_theme', '__return_true', 11 );

		// Post type archive.
		$this->go_to( get_post_type_archive_link( 'llms_membership' ) );
		// Check we're going to load the expected block template.
		$this->assertEquals(
			llms()->block_templates()->add_llms_block_templates(
				array(),
				array( 'slug__in' => array( LLMS_Block_Templates::LLMS_BLOCK_TEMPLATES_PREFIX . 'archive-llms_membership' ) )
			),
			$this->main->block_template_loader( array(), array(), 'wp_template' )
		);
		// Check we're going to prevent the loading of the PHP template.
		$this->assertTrue( (bool) has_filter( 'llms_force_php_template_loading', '__return_false' ) );
		$this->assertEquals( 'template-canvas.php', $this->main->template_loader( 'template-canvas.php' ) );
		remove_filter( 'llms_force_php_template_loading', '__return_false' );

		// Check the membership catalog page.
		LLMS_Install::create_pages();
		$this->go_to( get_permalink( llms_get_page_id( 'memberships' ) ) );
		// Check we're going to load the expected block template.
		$this->assertEquals(
			llms()->block_templates()->add_llms_block_templates(
				array(),
				array( 'slug__in' => array( LLMS_Block_Templates::LLMS_BLOCK_TEMPLATES_PREFIX . 'archive-llms_membership' ) )
			),
			$this->main->block_template_loader( array(), array(), 'wp_template' )
		);
		// Check we're going to prevent the loading of the PHP template.
		$this->assertTrue( (bool) has_filter( 'llms_force_php_template_loading', '__return_false' ) );
		$this->assertEquals( 'template-canvas.php', $this->main->template_loader( 'template-canvas.php' ) );
		remove_filter( 'llms_force_php_template_loading', '__return_false' );

		remove_filter( 'llms_is_block_theme', '__return_true', 11 );

	}

	/**
	 * Test template_loader() on custom taxonomy archives.
	 *
	 * @since 4.10.1
	 *
	 * @return void
	 */
	public function test_template_loader_for_taxonomies() {

		foreach ( array( 'course_cat', 'course_tag', 'course_difficulty', 'course_track', 'membership_tag', 'membership_cat' ) as $tax ) {

			$term = wp_create_term( 'mock-' . $tax, $tax );
			$this->go_to( get_term_link( $term['term_id'] ) );
			// $this->assertTrue( is_course_taxonomy() );
			$this->assertEquals( sprintf( 'taxonomy-%s.php', $tax ), basename( $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) ) );

		}

	}

	/**
	 * Test block_template_loader() on custom taxonomy archives with a block theme.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_block_template_loader_for_taxonomies() {

		! function_exists( 'wp_is_block_theme' ) && $this->markTestSkipped( 'FSE not available.' );

		add_filter( 'llms_is_block_theme', '__return_true', 11 );

		foreach ( array( 'course_cat', 'course_tag', 'course_difficulty', 'course_track', 'membership_tag', 'membership_cat' ) as $tax ) {

			$this->assertFalse( has_filter( 'llms_force_php_template_loading', '__return_false' ) );
			$term = wp_create_term( 'mock-' . $tax, $tax );
			$this->go_to( get_term_link( $term['term_id'] ) );
			// Check we're going to load the expected block template.
			$this->assertEquals(
				llms()->block_templates()->add_llms_block_templates(
					array(),
					array( 'slug__in' => array( LLMS_Block_Templates::LLMS_BLOCK_TEMPLATES_PREFIX . 'taxonomy-' . $tax ) )
				),
				$this->main->block_template_loader( array(), array( 'archive' ), 'wp_template' ),
				$tax
			);
			// Check we're going to prevent the loading of the PHP template.
			$this->assertTrue( (bool) has_filter( 'llms_force_php_template_loading', '__return_false' ) );
			$this->assertEquals( 'template-canvas.php', $this->main->template_loader( 'template-canvas.php' ) );
			remove_filter( 'llms_force_php_template_loading', '__return_false' );

		}

		remove_filter( 'llms_is_block_theme', '__return_true', 11 );

	}

	/**
	 * Test template_loader() on certificate pages.
	 *
	 * @since 4.10.1
	 *
	 * @return void
	 */
	public function test_template_loader_certificates() {

		global $post, $wp_query;
		foreach ( array( 'llms_certificate', 'llms_my_certificate' ) as $post_type ) {

			$post = $this->factory->post->create_and_get( compact( 'post_type' ) );
			$wp_query->queried_object = $post;
			$wp_query->is_singular    = true;
			$this->assertEquals( 'single-certificate.php', basename( $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) ), $post_type );

		}

	}

	/**
	 * Test block_template_loader() on certificate pages with block theme.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_block_template_loader_for_certificates() {

		! function_exists( 'wp_is_block_theme' ) && $this->markTestSkipped( 'FSE not available.' );

		add_filter( 'llms_is_block_theme', '__return_true', 11 );

		global $wp_query, $post;

		foreach ( array( 'llms_certificate', 'llms_my_certificate' ) as $post_type ) {

			$post = $this->factory->post->create_and_get( compact( 'post_type' ) );
			$wp_query->queried_object = $post;
			$wp_query->is_singular    = true;

			$this->assertFalse( has_filter( 'llms_force_php_template_loading', '__return_false' ) );

			// Check we're not going to load a certificate block template, it doesn't exist.
			$this->assertEquals(
				array(),
				$this->main->block_template_loader( array(), array(), 'wp_template' ),
				$post_type
			);

			// Check we're not going to prevent the loading of the PHP template.
			$this->assertFalse( (bool) has_filter( 'llms_force_php_template_loading', '__return_false' ) );
			// The PHP template is loaded instead.
			$this->assertEquals( 'single-certificate.php', basename( $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) ), $post_type );

		}

		remove_filter( 'llms_is_block_theme', '__return_true', 11 );

	}

	/**
	 * Test template_loader() with a default unrestricted post type
	 *
	 * @since 4.10.1
	 *
	 * @return void
	 */
	public function test_template_loader_default_post_type() {

		global $post;
		$post = $this->factory->post->create_and_get();

		// Not touched.
		$this->assertEquals( '/html/wp-content/theme/atheme/mock.php', $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) );
		$this->assertSame( 0, did_action( 'lifterlms_content_restricted' ) );
		$this->assertSame( 0, did_action( 'llms_content_restricted_by_sitewide_membership' ) );
		$this->assertFalse( has_action( 'loop_start', 'llms_print_notices' ) );

	}

	/**
	 * Test block_template_loader() with a default unrestricted post type.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_block_template_loader_default_post_type() {

		! function_exists( 'wp_is_block_theme' ) && $this->markTestSkipped( 'FSE not available.' );

		add_filter( 'llms_is_block_theme', '__return_true', 11 );

		global $post;
		$post = $this->factory->post->create_and_get();

		// Not touched.

		$this->assertFalse( has_filter( 'llms_force_php_template_loading', '__return_false' ) );

		// Check we're not going to load a certificate block template, it doesn't exist.
		$this->assertEquals(
			array(),
			$this->main->block_template_loader( array(), array(), 'wp_template' )
		);

		// Check we're not going to prevent the loading of the PHP template.
		$this->assertFalse( (bool) has_filter( 'llms_force_php_template_loading', '__return_false' ) );

		$this->assertEquals( '/html/wp-content/theme/atheme/mock.php', $this->main->template_loader( '/html/wp-content/theme/atheme/mock.php' ) );
		$this->assertSame( 0, did_action( 'lifterlms_content_restricted' ) );
		$this->assertSame( 0, did_action( 'llms_content_restricted_by_sitewide_membership' ) );
		$this->assertFalse( has_action( 'loop_start', 'llms_print_notices' ) );

		remove_filter( 'llms_is_block_theme', '__return_true', 11 );

	}

}
