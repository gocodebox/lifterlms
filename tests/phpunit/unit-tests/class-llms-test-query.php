<?php
/**
 * Tests for LLMS_Query class
 *
 * @package LifterLMS/Tests
 *
 * @group query
 *
 * @since 4.5.0
 */
class LLMS_Test_Query extends LLMS_UnitTestCase {

	/**
	 * Set up test case
	 *
	 * @since 4.5.0
	 * @since 5.3.3 Renamed from `setUp()` for compat with WP core changes.
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();
		$this->main = new LLMS_Query();

	}

	/**
	 * Assertion helper to ensure that the `$wp_query->query` variables equal an expected array
	 *
	 * @since 5.0.2
	 *
	 * @param array  $expected Expected query array.
	 * @param string $message  Error message.
	 * @return void
	 */
	private function assertQueryVarsEqual( $expected, $message = null ) {

		global $wp_query;
		$this->assertEquals( $expected, $wp_query->query, urldecode( $message ) );

	}

	/**
	 * Tests the add_endpoints() method
	 *
	 * This is a large "integration" test that ensures that student dashboard
	 * endpoints are properly added to the `$wp_rewrite` list.
	 *
	 * It does "real" tests by simulating a visit to the URL and testing that the expected
	 * `$wp_query->query` variables are set.
	 *
	 * It runs tests with the default values of the endpoints, with custom translated values in various
	 * languages (to ensure non-latin characters work in customized slugs) and finally adds a random string
	 * of alphanumeric latin chars for testing.
	 *
	 * It additionally tests pagination for endpoints that utilize pagination work regardless of the customized
	 * slug.
	 *
	 * @since 5.0.2
	 *
	 * @link https://github.com/gocodebox/lifterlms/issues/1639
	 *
	 * @return void
	 */
	public function test_add_endpoints() {

		LLMS_Install::create_pages();

		// Setup.
		$temp = get_option( 'permalink_structure' );
		update_option( 'permalink_structure', '/%postname%/' );

		global $wp_rewrite;
		$wp_rewrite->init();

		$account_url = llms_get_page_url( 'myaccount' );
		$options     = array(
			'view-courses'      => 'lifterlms_myaccount_courses_endpoint',
			'my-grades'         => 'lifterlms_myaccount_grades_endpoint',
			'view-memberships'  => 'lifterlms_myaccount_memberships_endpoint',
			'view-achievements' => 'lifterlms_myaccount_achievements_endpoint',
			'view-certificates' => 'lifterlms_myaccount_certificates_endpoint',
			'view-favorites'    => 'lifterlms_myaccount_favorites_endpoint',
			'notifications'     => 'lifterlms_myaccount_notifications_endpoint',
			'edit-account'      => 'lifterlms_myaccount_edit_account_endpoint',
			'redeem-voucher'    => 'lifterlms_myaccount_redeem_vouchers_endpoint',
			'orders'            => 'lifterlms_myaccount_orders_endpoint',
			'subscriptions'     => 'lifterlms_myaccount_subscriptions_endpoint',
		);

		$non_latin = array(
			'view-courses'      => 'ビューコース', // Japanese.
			'my-grades'         => 'мои-оценки', // Russian.
			'view-memberships'  => 'ਵੇਖੋ-ਸਦੱਸਤਾ', // Punjabi.
			'view-achievements' => 'nailiyyətlər', // Azerbaijani.
			'view-certificates' => 'ເບິ່ງໃບຢັ້ງຢືນ', // Lao.
			'view-favorites'    => '즐겨찾기', // Korean.
			'notifications'     => '通知', // Chinese (Simplified).
			'edit-account'      => 'חשבון-עריכה', // Hebrew.
			'redeem-voucher'    => 'چھڑانا', // Urdu.
			'orders'            => 'आदेश', // Hindi.
			'subscriptions'     => 'συνδρομές', // Greek.
		);

		foreach ( LLMS_Student_Dashboard::get_tabs() as $id => $tab ) {

			if ( empty( $tab['endpoint'] ) ) {
				continue;
			}

			$tests = array(
				$tab['endpoint'],
				wp_generate_password( 6, false, false ),
				$non_latin[ $id ],
			);

			foreach ( $tests as $option ) {

				update_option( $options[ $id ], urlencode( $option ) );
				new LLMS_Student_Dashboard();
				$this->main->add_endpoints();
				flush_rewrite_rules();

				$url = isset( $tab['url'] ) ? $tab['url'] : llms_get_endpoint_url( $id, null, $account_url );

				$this->go_to( $url );

				$expect = array(
					'pagename' => 'dashboard',
				);

				if ( 'dashboard' === $id ) {
					$expect['page'] = '';
				} else {
					$expect[ $id ] = '';
				}

				$this->assertQueryVarsEqual( $expect, $id . ' - ' . $url );

				if ( ! empty( $tab['paginate'] ) ) {
					$url .= 'page/1';
					$this->go_to( $url );
					$expect['paged'] = 1;
					$this->assertQueryVarsEqual( $expect, $url );

				}

			}

		}

		$this->go_to( '' );

		// Teardown.
		update_option( 'permalink_structure', $temp );
		$wp_rewrite->init();

	}

	/**
	 * Test maybe_404_certificate()
	 *
	 * This test runs in a separate process because something before it is making it hard
	 * to mock the `$wp_query` and `$post` globals.
	 *
	 * @since 4.5.0
	 * @since 6.0.0 Ensure a post author exists for tested posts.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_maybe_404_certificate() {

		global $post, $wp_query;
		$temp = $post;

		$admin       = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$post_author = $this->factory->user->create();

		// Not set.
		$post = null;
		$this->main->maybe_404_certificate();
		$this->assertFalse( $wp_query->is_404() );

		$tests = array(
			'llms_my_certificate' => true,
			'post'                => false,
			'page'                => false,
			'course'              => false,
		);

		foreach ( $tests as $post_type => $expect ) {

			$post = $this->factory->post->create_and_get( compact( 'post_type', 'post_author' ) );
			$wp_query->init();

			// Logged out user, on a feed and on an embed request.
			foreach ( array( 'is_feed', 'is_embed' ) as $request ) {
				$wp_query->init();
				if ( 'llms_my_certificate' === $post_type ) {
					$wp_query->$request    = true;
					$wp_query->posts       = array( $post );
					$wp_query->post_count  = 1;
					$wp_query->found_posts = 4;
				}
				$this->main->maybe_404_certificate();
				$this->assertEquals( $expect, $wp_query->is_404(), $post_type );
				if ( $expect ) {
					$this->assertFalse( $wp_query->is_feed );
					$this->assertEmpty( $wp_query->posts, $request );
					$this->assertSame( 0, $wp_query->post_count );
					$this->assertSame( 0, $wp_query->found_posts );
				}
			}

			// Logged in admin can always see.
			$wp_query->init();
			wp_set_current_user( $admin );
			$this->main->maybe_404_certificate();
			$this->assertFalse( $wp_query->is_404(), $post_type );

			wp_set_current_user( null );

		}

		$post = $temp;

	}

	/**
	 * Logged out visitors are sent to log in when they open a certificate which isn't shared.
	 *
	 * @return void
	 */
	public function test_maybe_404_certificate_login_redirect() {

		LLMS_Install::create_pages();
		wp_set_current_user( 0 );

		foreach ( array( '', '/%postname%/' ) as $structure ) {

			$this->set_permalink_structure( $structure );

			$permalink = get_permalink( $this->create_certificate() );
			$expected  = llms_get_page_url( 'myaccount', array( 'redirect' => rawurlencode( $permalink ) ) );

			$this->assertSame( $expected . ' [302] YES', $this->get_certificate_redirect( $permalink ), $structure );

		}

		$this->set_permalink_structure( '' );

	}

	/**
	 * Logged out visitors are sent to the WordPress login page when there's no dashboard page.
	 *
	 * @return void
	 */
	public function test_maybe_404_certificate_login_redirect_no_dashboard() {

		update_option( 'lifterlms_myaccount_page_id', '' );
		wp_set_current_user( 0 );

		$permalink = get_permalink( $this->create_certificate() );

		$this->assertSame( wp_login_url( $permalink ) . ' [302] YES', $this->get_certificate_redirect( $permalink ) );

	}

	/**
	 * A certificate base with non-latin characters is encoded, otherwise the login form would reject the URL.
	 *
	 * @return void
	 */
	public function test_maybe_404_certificate_login_redirect_non_latin_base() {

		LLMS_Install::create_pages();
		wp_set_current_user( 0 );

		$permalink = get_permalink( $this->create_certificate() );
		$handler   = function () {
			return home_url( '/сертификат/slug/' );
		};

		add_filter( 'post_type_link', $handler );
		$redirect = $this->get_certificate_redirect( $permalink );
		remove_filter( 'post_type_link', $handler );

		$encoded = home_url( '/%d1%81%d0%b5%d1%80%d1%82%d0%b8%d1%84%d0%b8%d0%ba%d0%b0%d1%82/slug/' );
		wp_parse_str( wp_parse_url( str_replace( ' [302] YES', '', $redirect ), PHP_URL_QUERY ), $args );
		$this->assertSame( strtolower( $encoded ), strtolower( $args['redirect'] ) );

	}

	/**
	 * Requests which must keep the 404 or show the certificate, and never redirect.
	 *
	 * @return void
	 */
	public function test_maybe_404_certificate_no_login_redirect() {

		LLMS_Install::create_pages();

		$cert      = $this->create_certificate();
		$permalink = get_permalink( $cert );

		wp_set_current_user( 0 );

		// Requests by ID must not reveal the certificate's URL.
		$by_id = home_url( '/?p=' . $cert . '&post_type=llms_my_certificate' );
		$urls  = array(
			$by_id,
			$by_id . '&name=wrong',
			$by_id . '&llms_my_certificate=wrong',
			add_query_arg( 'embed', 'true', $permalink ),
			add_query_arg( 'feed', 'rss2', $permalink ),
			home_url( '/?post_type=llms_my_certificate' ),
			home_url( '/?llms_my_certificate=does-not-exist' ),
		);
		foreach ( $urls as $url ) {
			$this->assertNull( $this->get_certificate_redirect( $url ), $url );
		}

		// Logged in, but the certificate belongs to someone else.
		wp_set_current_user( $this->factory->user->create() );
		$this->assertNull( $this->get_certificate_redirect( $permalink ) );
		$this->assertTrue( is_404() );

		// The student who earned it.
		wp_set_current_user( get_post_field( 'post_author', $cert ) );
		$this->assertNull( $this->get_certificate_redirect( $permalink ) );
		$this->assertFalse( is_404() );

		// Sharing is enabled.
		wp_set_current_user( 0 );
		( new LLMS_User_Certificate( $cert ) )->set( 'allow_sharing', 'yes' );
		$this->assertNull( $this->get_certificate_redirect( $permalink ) );
		$this->assertFalse( is_404() );

	}

	/**
	 * Create an awarded certificate which isn't shared.
	 *
	 * @return int
	 */
	private function create_certificate() {

		return $this->factory->post->create(
			array(
				'post_type'   => 'llms_my_certificate',
				'post_author' => $this->factory->user->create(),
			)
		);

	}

	/**
	 * Visit a URL and retrieve the redirect it triggers.
	 *
	 * @param string $url URL to visit.
	 * @return string|null Message of the redirect exception or `null` when there's no redirect.
	 */
	private function get_certificate_redirect( $url ) {

		try {
			$this->go_to( $url );
		} catch ( LLMS_Unit_Test_Exception_Redirect $redirect ) {
			return $redirect->getMessage();
		}

		return null;

	}

	/**
	 * Listings of several posts never output an awarded certificate the current user cannot view.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_exclude_unviewable_certificates_from_listings() {

		$student_a = $this->factory->student->create();
		$student_b = $this->factory->student->create();

		$cert_a = $this->factory->post->create(
			array(
				'post_type'    => 'llms_my_certificate',
				'post_author'  => $student_a,
				'post_content' => 'CERT_A_BODY',
				'post_date'    => '2026-01-01 00:00:00',
			)
		);
		$cert_b = $this->factory->post->create(
			array(
				'post_type'   => 'llms_my_certificate',
				'post_author' => $student_b,
				'post_date'   => '2026-02-01 00:00:00',
			)
		);
		$public = $this->factory->post->create( array( 'post_date' => '2026-03-01 00:00:00' ) );

		// Logged out, a public post sorts first.
		wp_set_current_user( 0 );
		$this->go_to( add_query_arg( 'post_type', array( 'post', 'llms_my_certificate' ), home_url( '/' ) ) );
		$ids = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
		$this->assertContains( $public, $ids );
		$this->assertNotContains( $cert_a, $ids );
		$this->assertNotContains( $cert_b, $ids );

		// Logged in, the student's own certificate sorts first.
		wp_set_current_user( $student_b );
		$this->go_to( add_query_arg( 'post_type', 'llms_my_certificate', home_url( '/' ) ) );
		$this->assertSame( array( $cert_b ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );

		// Logged out, a shared certificate sorts first.
		wp_set_current_user( 0 );
		( new LLMS_User_Certificate( $cert_b ) )->set( 'allow_sharing', 'yes' );
		$this->go_to( add_query_arg( 'post_type', 'llms_my_certificate', home_url( '/' ) ) );
		$this->assertSame( array( $cert_b ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );

		// The owner still sees their own certificate in a listing.
		wp_set_current_user( $student_a );
		$this->go_to( add_query_arg( 'post_type', 'llms_my_certificate', home_url( '/' ) ) );
		$this->assertSame( array( $cert_b, $cert_a ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );

		wp_set_current_user( 0 );

	}

	/**
	 * Test exclude_protected_posts_from_feeds().
	 *
	 * @since 10.3.0
	 *
	 * @return void
	 */
	public function test_exclude_protected_posts_from_feeds() {

		wp_set_current_user( 0 );

		$author   = $this->factory->user->create();
		$admin    = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$cert     = $this->factory->post->create_and_get(
			array(
				'post_type'    => 'llms_my_certificate',
				'post_author'  => $author,
				'post_content' => 'SECRET_CERT_BODY',
			)
		);
		$template = $this->factory->post->create_and_get(
			array(
				'post_type'    => 'llms_certificate',
				'post_content' => 'TEMPLATE_BODY',
			)
		);
		$lesson   = $this->factory->post->create_and_get( array( 'post_type' => 'lesson' ) );
		$quiz     = $this->factory->post->create_and_get( array( 'post_type' => 'llms_quiz' ) );
		$course   = $this->factory->post->create_and_get( array( 'post_type' => 'course' ) );
		$public   = $this->factory->post->create_and_get(
			array(
				'post_type'    => 'post',
				'post_content' => 'public',
			)
		);

		$query          = new WP_Query();
		$query->is_feed = true;

		$filtered = $this->main->exclude_protected_posts_from_feeds( array( $cert, $template, $lesson, $quiz, $course, $public ), $query );
		$this->assertSame( array( $course->ID, $public->ID ), wp_list_pluck( $filtered, 'ID' ) );

		// Not a feed: untouched.
		$query->is_feed = false;
		$unfiltered     = $this->main->exclude_protected_posts_from_feeds( array( $cert, $template, $lesson, $quiz ), $query );
		$this->assertCount( 4, $unfiltered );

		// Sharing, ownership, and admin capabilities do not matter: feeds may be cached without a user key.
		$query->is_feed = true;
		$certificate    = new LLMS_User_Certificate( $cert->ID );
		$certificate->set( 'allow_sharing', 'yes' );
		$this->assertSame( array(), $this->main->exclude_protected_posts_from_feeds( array( $cert ), $query ) );

		wp_set_current_user( $author );
		$this->assertSame( array(), $this->main->exclude_protected_posts_from_feeds( array( $cert ), $query ) );

		wp_set_current_user( $admin );
		$this->assertSame( array(), $this->main->exclude_protected_posts_from_feeds( array( $cert, $template ), $query ) );

		// Filterable.
		$allow = function ( $types ) {
			return array_diff( $types, array( 'llms_certificate' ) );
		};
		add_filter( 'llms_feed_excluded_post_types', $allow );
		$this->assertSame( array( $template->ID ), wp_list_pluck( $this->main->exclude_protected_posts_from_feeds( array( $cert, $template ), $query ), 'ID' ) );
		remove_filter( 'llms_feed_excluded_post_types', $allow );

		wp_set_current_user( 0 );

	}

	/**
	 * Awarded certificates the current user cannot view are omitted from oEmbed.
	 *
	 * @since 10.3.1
	 *
	 * @return void
	 */
	public function test_unviewable_certificate_oembed_response() {

		wp_set_current_user( 0 );

		$author = $this->factory->user->create_and_get(
			array(
				'display_name' => 'Cert Owner',
			)
		);
		$admin  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$cert   = $this->factory->post->create_and_get(
			array(
				'post_type'   => 'llms_my_certificate',
				'post_author' => $author->ID,
				'post_title'  => 'Cert Template Alpha',
				'post_name'   => 'cert-template-alpha-0mt',
			)
		);
		$public = $this->factory->post->create_and_get(
			array(
				'post_type'  => 'post',
				'post_title' => 'Public Post',
			)
		);

		$hidden = get_oembed_response_data( $cert->ID, 600 );
		$this->assertFalse( $hidden );

		$payload = array(
			'author_name' => $author->display_name,
			'title'       => $cert->post_title,
			'html'        => get_permalink( $cert->ID ),
		);
		$this->assertFalse( $this->main->maybe_hide_certificate_oembed( $payload, $cert ) );
		$this->assertFalse( $this->main->maybe_disable_certificate_embed( true, $cert ) );

		$public_data = get_oembed_response_data( $public->ID, 600 );
		$this->assertIsArray( $public_data );
		$this->assertSame( 'Public Post', $public_data['title'] );
		$this->assertSame( $public_data, $this->main->maybe_hide_certificate_oembed( $public_data, $public ) );

		wp_set_current_user( $author->ID );
		$owner_data = get_oembed_response_data( $cert->ID, 600 );
		$this->assertIsArray( $owner_data );
		$this->assertSame( 'Cert Owner', $owner_data['author_name'] );
		$this->assertStringContainsString( $cert->post_name, $owner_data['html'] );

		wp_set_current_user( $admin );
		$this->assertIsArray( get_oembed_response_data( $cert->ID, 600 ) );

		wp_set_current_user( 0 );
		$certificate = new LLMS_User_Certificate( $cert->ID );
		$certificate->set( 'allow_sharing', 'yes' );
		$shared = get_oembed_response_data( $cert->ID, 600 );
		$this->assertIsArray( $shared );
		$this->assertSame( 'Cert Owner', $shared['author_name'] );
		$this->assertSame( 'Cert Template Alpha', $shared['title'] );
		$this->assertStringContainsString( $cert->post_name, $shared['html'] );

		$certificate->set( 'allow_sharing', 'no' );
		$this->assertFalse( get_oembed_response_data( $cert->ID, 600 ) );

	}

	/**
	 * Canonical redirects do not send an awarded certificate the current user cannot view to its permalink.
	 *
	 * @since 10.3.1
	 *
	 * @medium
	 *
	 * @return void
	 */
	public function test_unviewable_certificate_canonical_redirect() {

		wp_set_current_user( 0 );
		$this->set_permalink_structure( '/%postname%/' );

		$author = $this->factory->user->create_and_get();
		$cert   = $this->factory->post->create_and_get(
			array(
				'post_type'   => 'llms_my_certificate',
				'post_author' => $author->ID,
				'post_name'   => 'cert-template-alpha-0mt',
			)
		);
		$public = $this->factory->post->create_and_get(
			array(
				'post_type' => 'post',
				'post_name' => 'public-story',
			)
		);

		$requested = home_url( '/?p=' . $cert->ID . '&post_type=llms_my_certificate' );
		$this->go_to( $requested );
		$this->assertTrue( is_404() );
		$this->assertNull( redirect_canonical( $requested, false ) );

		$by_id = home_url( '/?p=' . $cert->ID );
		$this->go_to( $by_id );
		$this->assertNull( redirect_canonical( $by_id, false ) );

		$this->assertFalse( $this->main->maybe_prevent_certificate_canonical_redirect( get_permalink( $cert->ID ), home_url( '/' ) ) );

		set_query_var( 'p', 0 );
		set_query_var( 'page_id', $cert->ID );
		$this->assertFalse( $this->main->maybe_prevent_certificate_canonical_redirect( home_url( '/elsewhere/' ), home_url( '/' ) ) );
		set_query_var( 'page_id', 0 );

		$public_request = home_url( '/?p=' . $public->ID );
		$this->go_to( $public_request );
		$public_redirect = redirect_canonical( $public_request, false );
		$this->assertIsString( $public_redirect );
		$this->assertStringContainsString( 'public-story', $public_redirect );

		$certificate = new LLMS_User_Certificate( $cert->ID );
		$certificate->set( 'allow_sharing', 'yes' );
		$this->go_to( $requested );
		$shared_redirect = redirect_canonical( $requested, false );
		$this->assertIsString( $shared_redirect );
		$this->assertStringContainsString( $cert->post_name, $shared_redirect );

		wp_set_current_user( $author->ID );
		$certificate->set( 'allow_sharing', 'no' );
		$this->go_to( $requested );
		$owner_redirect = redirect_canonical( $requested, false );
		$this->assertIsString( $owner_redirect );
		$this->assertStringContainsString( $cert->post_name, $owner_redirect );

		wp_set_current_user( 0 );
		$this->set_permalink_structure( '' );

	}

	/**
	 * Test maybe_redirect_certificates() when a redirect is not expected.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_maybe_redirect_certificates_caught() {

		global $wp, $wp_query;

		$cert = $this->factory->post->create_and_get( array( 'post_type' => 'llms_my_certificate' ) );

		$wp->request = '/my_certificate/' . $cert->post_name;
		$wp_query->is_404 = true;

		$this->expectException( LLMS_Unit_Test_Exception_Redirect::class );
		$this->expectExceptionMessage( sprintf( '%1$s [302] YES', get_permalink( $cert->ID ) ) );

		$this->main->maybe_redirect_certificate();

	}

	/**
	 * Test maybe_redirect_certificates() in scenarios where a redirect is not expected.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_maybe_redirect_certificates_not_caught() {

		$this->set_permalink_structure( '/%postname%/' );

		// Assert that the LLMS_Unit_Test_Exception_Redirect is not thrown.
		$this->expectNotToPerformAssertions();

		global $wp, $wp_query;

		// Not a 404.
		$wp->request = '/fake/url';
		$wp_query->is_404 = false;
		$this->main->maybe_redirect_certificate();

		// Is a 404 but url doesn't contain "/my_certificate/".
		$wp_query->is_404 = true;
		$this->main->maybe_redirect_certificate();

		// Does contain "/my_certificate/" but isn't a 404.
		$wp->request = '/my_certificate/slug';
		$wp_query->is_404 = false;
		$this->main->maybe_redirect_certificate();

		// Doesn't redirect because the certificate doesn't exist.
		$wp->request = '/my_certificate/fake-slug-doesnt-exist';
		$wp_query->is_404 = true;
		$this->main->maybe_redirect_certificate();

		// A real post that contains "/my_certificate/" but isn't an `llms_my_certificate` post type.
		// This is something of a dumb test because in this scenario the page would be loaded and not 404 but just in case...
		$parent = $this->factory->post->create( array( 'post_type' => 'page', 'post_name' => 'my_certificate' ) );
		$wp->request = wp_parse_url( get_permalink( $parent ), PHP_URL_PATH );
		$wp_query->is_404 = true;
		$this->main->maybe_redirect_certificate();

		// The child post.
		$child = $this->factory->post->create( array( 'post_type' => 'page', 'post_parent' => $parent ) );
		$wp->request = wp_parse_url( get_permalink( $child ), PHP_URL_PATH );
		$this->main->maybe_redirect_certificate();

		// Create this scenario: https://github.com/gocodebox/lifterlms/pull/1855#pullrequestreview-804521213
		$parent_parent = $this->factory->post->create( array( 'post_type' => 'page' ) );
		wp_update_post( array( 'ID' => $parent, 'post_parent' => $parent_parent ) );

		$child_post  = get_post( $child );
		$parent_post = get_post( $parent_parent );

		$cert = $this->factory->post->create( array( 'post_type' => 'llms_my_certificate', 'post_name' => "{$parent_post->post_name}{$child_post->post_name}" ) );

		$wp->request = wp_parse_url( get_permalink( $child ), PHP_URL_PATH );
		$this->main->maybe_redirect_certificate();

		$this->set_permalink_structure( false );

	}

	/**
	 * Test that searches do not match restricted content for users who cannot read it.
	 *
	 * @since 11.1.3
	 *
	 * @return void
	 */
	public function test_exclude_restricted_posts_from_search() {

		$phrase = 'zebraphrase91';
		$course = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$lesson = $this->factory->post->create( array( 'post_type' => 'lesson', 'post_content' => $phrase ) );
		$free   = $this->factory->post->create( array( 'post_type' => 'lesson', 'post_content' => $phrase ) );
		$quiz   = $this->factory->post->create( array( 'post_type' => 'llms_quiz', 'post_content' => $phrase ) );
		update_post_meta( $lesson, '_llms_parent_course', $course );
		update_post_meta( $free, '_llms_parent_course', $course );
		update_post_meta( $free, '_llms_free_lesson', 'yes' );

		$membership = $this->factory->post->create( array( 'post_type' => 'llms_membership' ) );
		$members    = $this->factory->post->create( array( 'post_title' => 'Okapi Members Post', 'post_content' => $phrase ) );
		$public     = $this->factory->post->create( array( 'post_content' => $phrase ) );
		update_post_meta( $members, '_llms_is_restricted', 'yes' );
		update_post_meta( $members, '_llms_restricted_levels', array( $membership ) );

		$search = function( $post_type, $s = null ) use ( $phrase ) {
			$ids = ( new WP_Query(
				array(
					's'         => $s ? $s : $phrase,
					'post_type' => $post_type,
					'fields'    => 'ids',
				)
			) )->posts;
			sort( $ids );
			return $ids;
		};

		// Visitor.
		wp_set_current_user( 0 );
		$this->assertSame( array( $free ), $search( 'lesson' ) );
		$this->assertSame( array(), $search( 'llms_quiz' ) );
		$this->assertSame( array( $public ), $search( 'post' ) );

		// The public title of a members-only post still matches, but not with a term only in its content.
		$this->assertSame( array( $members ), $search( 'post', 'okapi members' ) );
		$this->assertSame( array(), $search( 'post', 'okapi ' . $phrase ) );
		$this->assertSame( array(), $search( 'post', 'okapi -nothere' ) );

		// Student who is not enrolled.
		$student = $this->factory->student->create_and_get();
		wp_set_current_user( $student->get_id() );
		$this->assertSame( array( $free ), $search( 'lesson' ) );
		$this->assertSame( array( $public ), $search( 'post' ) );

		// Enrolled in the course and the membership.
		$student->enroll( $course );
		$student->enroll( $membership );
		$this->assertSame( array( $lesson, $free ), $search( 'lesson' ) );
		$this->assertSame( array(), $search( 'llms_quiz' ) );
		$this->assertSame( array( $members, $public ), $search( 'post' ) );

		// Administrator.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( $lesson, $free ), $search( 'lesson' ) );
		$this->assertSame( array( $quiz ), $search( 'llms_quiz' ) );
		$this->assertSame( array( $members, $public ), $search( 'post' ) );

		// Queries without a search are untouched.
		wp_set_current_user( 0 );
		$this->assertCount( 2, ( new WP_Query( array( 'post_type' => 'lesson', 'fields' => 'ids' ) ) )->posts );

	}

}
