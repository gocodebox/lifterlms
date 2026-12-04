<?php
/**
 * Test authentication methods.
 *
 * @package LifterLMS_REST/Tests
 *
 * @group auth
 *
 * @since 1.0.0-beta.1
 */
class LLMS_REST_Test_Authentication extends LLMS_REST_Unit_Test_Case_Base {

	/**
	 * Value of the global `$pagenow` before the test, restored on tear down.
	 *
	 * @var string|null
	 */
	private $original_pagenow;

	public function set_up() {

		parent::set_up();

		$this->auth = new LLMS_REST_Authentication();

		$this->original_pagenow = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : null;

	}

	/**
	 * Tear down the test case.
	 *
	 * Resets superglobal state modified by these tests so it doesn't leak into other tests in the suite.
	 *
	 * @since 10.1.0
	 *
	 * @return void
	 */
	public function tear_down() {

		unset( $_SERVER['HTTPS'], $_SERVER['REQUEST_URI'], $_SERVER['HTTP_X_LLMS_CONSUMER_KEY'], $_SERVER['HTTP_X_LLMS_CONSUMER_SECRET'] );
		unset( $_POST['rest_route'], $_GET['rest_route'] );

		if ( isset( $GLOBALS['wp'] ) ) {
			unset( $GLOBALS['wp']->query_vars['rest_route'] );
		}

		$GLOBALS['pagenow'] = $this->original_pagenow;

		parent::tear_down();

	}

	/**
	 * Test the authenticate method.
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.0-beta.12 Unset the global `current_user` where needed to catch possibile infinite loops on authentication error.
	 * @since 11.1.2 Set up the request as a REST request served by the front controller.
	 *
	 * @return void
	 */
	public function test_authenticate() {

		// A REST request served by the front controller, as `rest_api_loaded()` sees it.
		$GLOBALS['pagenow']                      = 'index.php';
		$GLOBALS['wp']->query_vars['rest_route'] = '/llms/v1/mock';

		$expected_actions = did_action( 'llms_rest_basic_auth_success' );

		// An already authenticated user.
		$this->assertEquals( 123, $this->auth->authenticate( 123 ) );
		$this->assertEquals( $expected_actions, did_action( 'llms_rest_basic_auth_success' ) );

		// No SSL.
		$this->assertEquals( false, $this->auth->authenticate( false ) );
		$this->assertEquals( $expected_actions, did_action( 'llms_rest_basic_auth_success' ) );

		$_SERVER['HTTPS'] = 'ON';

		$this->assertEquals( false, $this->auth->authenticate( false ) );
		$this->assertEquals( $expected_actions, did_action( 'llms_rest_basic_auth_success' ) );

		// Not an LLMS Request.
		$_SERVER['REQUEST_URI'] = 'https://example.org/wp-json/wp/v1/mock';

		$this->assertEquals( false, $this->auth->authenticate( false ) );
		$this->assertEquals( $expected_actions, did_action( 'llms_rest_basic_auth_success' ) );

		$_SERVER['REQUEST_URI'] = 'https://example.org/wp-json/llms/v1/mock';

		// No credentials.
		$this->assertEquals( false, $this->auth->authenticate( false ) );
		$this->assertEquals( $expected_actions, did_action( 'llms_rest_basic_auth_success' ) );

		// Success.
		$key = $this->get_mock_api_key();
		$expected_actions++;
		$this->assertEquals( $key->get( 'user_id' ), $this->auth->authenticate( false ) );
		$this->assertEquals( $expected_actions, did_action( 'llms_rest_basic_auth_success' ) );

		// Correct key, incorrect secret.
		unset($GLOBALS['current_user']); // Make sure the current user is not set: e.g. to catch possibile infinite loops on authentication error.
		$_SERVER['HTTP_X_LLMS_CONSUMER_SECRET'] = 'fakesecret';
		$this->assertEquals( false, $this->auth->authenticate( false ) );
		$this->assertEquals( $expected_actions, did_action( 'llms_rest_basic_auth_success' ) );
		$this->assertTrue( is_wp_error( LLMS_Unit_Test_Util::call_method( $this->auth, 'get_error' ) ) );

		// Incorrect key.
		$_SERVER['HTTP_X_LLMS_CONSUMER_KEY'] = 'fakekey';
		$this->assertEquals( false, $this->auth->authenticate( false ) );
		$this->assertEquals( $expected_actions, did_action( 'llms_rest_basic_auth_success' ) );

	}

	/**
	 * Test API keys only authenticate requests that WordPress can dispatch through the REST server.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_authenticate_only_for_rest_dispatch() {

		global $pagenow, $wp_actions;

		$_SERVER['HTTPS'] = 'ON';
		$owner            = $this->get_mock_api_key( 'read' )->get( 'user_id' );

		// Front controller before the request is parsed: authenticates.
		unset( $wp_actions['parse_request'] );
		$pagenow                = 'index.php';
		$_SERVER['REQUEST_URI'] = '/wp-json/llms/v1/courses';
		$this->assertEquals( $owner, $this->auth->authenticate( false ) );

		// Other entry points that only look like a LifterLMS REST request: never authenticate.
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin-ajax.php?rest_route=/llms/v1/courses';
		$pagenow                = 'admin-ajax.php';
		$this->assertFalse( $this->auth->authenticate( false ) );

		$pagenow = 'index.php';
		set_current_screen( 'dashboard' );
		$this->assertFalse( $this->auth->authenticate( false ) );
		set_current_screen( 'front' );

		$_SERVER['REQUEST_URI'] = '/wp-comments-post.php?rest_route=/llms/v1/courses';
		$pagenow                = 'wp-comments-post.php';
		$this->assertFalse( $this->auth->authenticate( false ) );

		// Once parsed, only a request with a REST route authenticates.
		$pagenow                     = 'index.php';
		$wp_actions['parse_request'] = 1;
		$_SERVER['REQUEST_URI']      = '/x/wp-json/llms/';
		$this->assertFalse( $this->auth->authenticate( false ) );

		$_SERVER['REQUEST_URI']                  = '/wp-json/llms/v1/courses';
		$GLOBALS['wp']->query_vars['rest_route'] = '/llms/v1/courses';
		$this->assertEquals( $owner, $this->auth->authenticate( false ) );

		// Identity granted before parsing is kept for a REST request...
		wp_set_current_user( $owner );
		$this->auth->drop_identity_without_rest_dispatch();
		$this->assertEquals( $owner, get_current_user_id() );
		$this->assertNotNull( LLMS_Unit_Test_Util::get_private_property_value( $this->auth, 'api_key' ) );

		// ...and dropped for a front-end path that merely contains `/wp-json/llms/`.
		unset( $GLOBALS['wp']->query_vars['rest_route'] );
		$this->auth->drop_identity_without_rest_dispatch();
		$this->assertEquals( 0, get_current_user_id() );
		$this->assertNull( LLMS_Unit_Test_Util::get_private_property_value( $this->auth, 'api_key' ) );

	}

	/**
	 * Test key lookup.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return [type]
	 */
	public function test_find_key() {

		// No keys to find.
		$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'find_key', array( 'ck_fake' ) ) );

		$keys = array();
		$i = 0;
		while ( $i < 3 ) {

			$keys[] = LLMS_REST_API()->keys()->create( array(
				'description' => 'Test Key ' . $i,
				'user_id' => $this->factory->user->create(),
			) );

			// Fake key.
			$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'find_key', array( 'ck_fake' ) ) );

			// Find the key
			$found = LLMS_Unit_Test_Util::call_method( $this->auth, 'find_key', array( $keys[ $i ]->get( 'consumer_key_one_time' ) ) );
			$this->assertEquals( $keys[ $i ]->get( 'id' ), $found->get( 'id' ) );

			$i++;

		}

	}

	/**
	 * Test the get_credentials() method using headers.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_get_credentials_from_headers() {

		$expect = array(
			'key'    => 'mock_key',
			'secret' => 'mock_secret',
		);

		// No key or secret.
		$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'locate_credentials', array( 'HTTP_X_LLMS_CONSUMER_KEY', 'HTTP_X_LLMS_CONSUMER_SECRET' ) ) );

		// Key, no secret.
		$_SERVER['HTTP_X_LLMS_CONSUMER_KEY'] = $expect['key'];
		$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'locate_credentials', array( 'HTTP_X_LLMS_CONSUMER_KEY', 'HTTP_X_LLMS_CONSUMER_SECRET' ) ) );

		// Secret, no key.
		unset( $_SERVER['HTTP_X_LLMS_CONSUMER_KEY'] );
		$_SERVER['HTTP_X_LLMS_CONSUMER_SECRET'] = $expect['secret'];
		$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'locate_credentials', array( 'HTTP_X_LLMS_CONSUMER_KEY', 'HTTP_X_LLMS_CONSUMER_SECRET' ) ) );

		// Key & Secret
		$_SERVER['HTTP_X_LLMS_CONSUMER_KEY'] = $expect['key'];
		$this->assertEquals( $expect, LLMS_Unit_Test_Util::call_method( $this->auth, 'locate_credentials', array( 'HTTP_X_LLMS_CONSUMER_KEY', 'HTTP_X_LLMS_CONSUMER_SECRET' ) ) );

		unset( $_SERVER['HTTP_X_LLMS_CONSUMER_KEY'], $_SERVER['HTTP_X_LLMS_CONSUMER_SECRET'] );

	}

	/**
	 * Test the get_credentials() method using basic auth.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_get_credentials_from_auth() {

		$expect = array(
			'key'    => 'mock_key',
			'secret' => 'mock_secret',
		);

		// No key or secret.
		$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'locate_credentials', array( 'PHP_AUTH_USER', 'PHP_AUTH_PW' ) ) );

		// Key, no secret.
		$_SERVER['PHP_AUTH_USER'] = $expect['key'];
		$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'locate_credentials', array( 'PHP_AUTH_USER', 'PHP_AUTH_PW' ) ) );

		// Secret, no key.
		unset( $_SERVER['PHP_AUTH_USER'] );
		$_SERVER['PHP_AUTH_PW'] = $expect['secret'];
		$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'locate_credentials', array( 'PHP_AUTH_USER', 'PHP_AUTH_PW' ) ) );

		// Key & Secret
		$_SERVER['PHP_AUTH_USER'] = $expect['key'];
		$this->assertEquals( $expect, LLMS_Unit_Test_Util::call_method( $this->auth, 'locate_credentials', array( 'PHP_AUTH_USER', 'PHP_AUTH_PW' ) ) );

		unset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] );

	}

	/**
	 * Test the is_rest_request() method.
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.8 Added query-string and namespace boundary bypass cases.
	 *
	 * @return void
	 */
	public function test_is_rest_request() {

		$tests = array(
			'' => false,
			'http://example.com/wp-json/wp/v1/mock' => false,
			'https://example.com/wp-json/mock/v1/mock' => false,

			// An `llms` marker in the query string or a later path segment must not authenticate a non-LifterLMS route.
			'https://example.com/wp-json/wp/v2/users?x=/wp-json/llms/courses' => false,
			'https://example.com/wp-json/wp/v2/users?redirect=/wp-json/llms-foo' => false,
			'https://example.com/wp-json/wp/v2/wp-json/llms/v1/mock' => false,
			'https://example.com/?rest_route=/wp/v2/users&x=/wp-json/llms/' => false,

			'https://example.org/wp-json/llms/v1/mock' => true,
			'https://example.com/wp-json/llms/v1/mock' => true,
			'https://example.com/wp-json/llms/v2/mock' => true,
			'http://example.com/wp-json/llms/v1/mock' => true,
			'http://example.com/wp-json/llms-external/v1/mock' => true,

			// Subdirectory install and plain-permalink routes still match.
			'https://example.com/blog/wp-json/llms/v1/mock' => true,
			'https://example.com/?rest_route=/llms/v1/courses' => true,

			// A `rest_route` argument determines what WordPress serves, so it must determine authentication too.
			'https://example.com/wp-json/llms/x?rest_route=/wp/v2/users' => false,
			'https://example.com/wp-json/llms/v1/courses?rest_route=/wp/v2/users&context=edit' => false,
			'https://example.com/index.php/wp-json/llms/x?rest_route=/wp/v2/users' => false,
			'https://example.com/wp-json/wp/v2/users?rest_route=/llms/v1/courses' => true,
		);

		foreach ( $tests as $uri => $expect ) {

			$_SERVER['REQUEST_URI'] = $uri;
			$this->assertEquals( $expect, LLMS_Unit_Test_Util::call_method( $this->auth, 'is_rest_request' ) );

		}


	}

	/**
	 * Test is_rest_request() with a `rest_route` POST argument.
	 *
	 * `WP::parse_request()` reads public query vars from `$_POST` before `$_GET`, so a POSTed
	 * `rest_route` determines the served route even when the path looks like a LifterLMS route.
	 *
	 * @since 10.3.1
	 *
	 * @return void
	 */
	public function test_is_rest_request_post_rest_route() {

		$_SERVER['REQUEST_URI'] = 'https://example.com/wp-json/llms/v1/courses';
		$_POST['rest_route']    = '/wp/v2/users';
		$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'is_rest_request' ) );

		$_SERVER['REQUEST_URI'] = 'https://example.com/wp-json/wp/v2/users';
		$_POST['rest_route']    = '/llms/v1/courses';
		$this->assertTrue( LLMS_Unit_Test_Util::call_method( $this->auth, 'is_rest_request' ) );

		// Present but unusable: fail closed rather than falling through to the path.
		$_SERVER['REQUEST_URI'] = 'https://example.com/wp-json/llms/v1/courses';
		$_POST['rest_route']    = array( '/llms/v1/courses' );
		$this->assertFalse( LLMS_Unit_Test_Util::call_method( $this->auth, 'is_rest_request' ) );

		unset( $_POST['rest_route'] );

	}

	/**
	 * Test check_permissions() rejects key-authenticated requests served outside the LifterLMS namespaces.
	 *
	 * @since 10.3.1
	 *
	 * @return void
	 */
	public function test_check_permissions_route_scope() {

		// Re-fetch so the object matches a key loaded during authentication (no one-time key field).
		$key = LLMS_REST_API()->keys()->get( $this->get_mock_api_key( 'read', null, false )->get( 'id' ) );
		LLMS_Unit_Test_Util::set_private_property( $this->auth, 'api_key', $key );

		$server      = rest_get_server();
		$last_access = $key->get( 'last_access' );

		// Top-level request to a core route with key credentials: rejected, last access untouched.
		$GLOBALS['wp']->query_vars['rest_route'] = '/wp/v2/users';

		$result = $this->auth->check_permissions( null, $server, new WP_REST_Request( 'GET', '/wp/v2/users' ) );
		$this->assertIsWPError( $result );
		$this->assertEquals( $last_access, $key->get( 'last_access' ) );

		// Top-level LifterLMS route: passes the route check, method scope unchanged.
		$GLOBALS['wp']->query_vars['rest_route'] = '/llms/v1/courses';

		$this->assertNull( $this->auth->check_permissions( null, $server, new WP_REST_Request( 'GET', '/llms/v1/courses' ) ) );
		$this->assertIsWPError( $this->auth->check_permissions( null, $server, new WP_REST_Request( 'POST', '/llms/v1/courses' ) ) );

		// Internal sub-request to a core route while serving a LifterLMS route: not rejected.
		$GLOBALS['wp']->query_vars['rest_route'] = '/llms/v1/api-keys';

		$this->assertNull( $this->auth->check_permissions( null, $server, new WP_REST_Request( 'GET', '/wp/v2/users/1' ) ) );

		// No top-level route available: fall back to the dispatched request's route.
		unset( $GLOBALS['wp']->query_vars['rest_route'] );

		$this->assertIsWPError( $this->auth->check_permissions( null, $server, new WP_REST_Request( 'GET', '/wp/v2/users' ) ) );
		$this->assertNull( $this->auth->check_permissions( null, $server, new WP_REST_Request( 'GET', '/llms/v1/courses' ) ) );

		// Third parties may widen the namespace via the existing filter.
		$this->assertIsWPError( $this->auth->check_permissions( null, $server, new WP_REST_Request( 'GET', '/my-plugin/v1/thing' ) ) );
		add_filter( 'llms_is_rest_request', '__return_true' );
		$this->assertNull( $this->auth->check_permissions( null, $server, new WP_REST_Request( 'GET', '/my-plugin/v1/thing' ) ) );
		remove_filter( 'llms_is_rest_request', '__return_true' );

		LLMS_Unit_Test_Util::set_private_property( $this->auth, 'api_key', null );

	}

	/**
	 * Test check_permissions() keeps keys created or updated with a key within that key's permissions.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_check_permissions_key_scope() {

		$server = rest_get_server();
		$GLOBALS['wp']->query_vars['rest_route'] = '/llms/v1/api-keys';

		$request = function( $route, $permissions ) {
			$req = new WP_REST_Request( 'POST', $route );
			$req->set_body_params( array( 'description' => 'test', 'permissions' => $permissions ) );
			return $req;
		};

		// A write key can't mint or widen to read_write, or to read.
		$write = LLMS_REST_API()->keys()->get( $this->get_mock_api_key( 'write', null, false )->get( 'id' ) );
		LLMS_Unit_Test_Util::set_private_property( $this->auth, 'api_key', $write );
		$this->assertIsWPError( $this->auth->check_permissions( null, $server, $request( '/llms/v1/api-keys', 'read_write' ) ) );
		$this->assertIsWPError( $this->auth->check_permissions( null, $server, $request( '/llms/v1/api-keys', 'read' ) ) );
		$this->assertIsWPError( $this->auth->check_permissions( null, $server, $request( '/llms/v1/api-keys/' . $write->get( 'id' ), 'read_write' ) ) );
		$this->assertIsWPError( $this->auth->check_permissions( null, $server, $request( '/LLMS/v1/API-Keys/' . $write->get( 'id' ), 'read_write' ) ) );

		// Same scope, other fields, and other routes are unchanged.
		$this->assertNull( $this->auth->check_permissions( null, $server, $request( '/llms/v1/api-keys', 'write' ) ) );
		$no_perm = new WP_REST_Request( 'POST', '/llms/v1/api-keys/' . $write->get( 'id' ) );
		$no_perm->set_body_params( array( 'description' => 'renamed' ) );
		$this->assertNull( $this->auth->check_permissions( null, $server, $no_perm ) );
		$GLOBALS['wp']->query_vars['rest_route'] = '/llms/v1/courses';
		$this->assertNull( $this->auth->check_permissions( null, $server, $request( '/llms/v1/courses', 'read_write' ) ) );

		// A read_write key may set any permissions.
		$GLOBALS['wp']->query_vars['rest_route'] = '/llms/v1/api-keys';
		$read_write = LLMS_REST_API()->keys()->get( $this->get_mock_api_key( 'read_write', null, false )->get( 'id' ) );
		LLMS_Unit_Test_Util::set_private_property( $this->auth, 'api_key', $read_write );
		$this->assertNull( $this->auth->check_permissions( null, $server, $request( '/llms/v1/api-keys', 'read_write' ) ) );

		LLMS_Unit_Test_Util::set_private_property( $this->auth, 'api_key', null );

	}

}
