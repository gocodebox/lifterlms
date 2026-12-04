<?php
/**
 * REST API Authentication.
 *
 * @package LifterLMS_REST/Classes
 *
 * @since 1.0.0-beta.1
 * @version 1.0.0-beta.12
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST API Authentication.
 *
 * @since 1.0.0-beta.1
 * @since 1.0.0-beta.5 is_rest_request() accesses uses `filter_var` instead of `llms_filter_input()`.
 *                     Load all includes to accommodate plugins and themes that call `determine_current_user` early.
 * @since 1.0.0-beta.12 Call `llms_rest_authorization_required_error()` instructing to not check if the current user is logged in
 *                      to avoid infinite loops.
 */
class LLMS_REST_Authentication {

	/**
	 * Authenticated API key for the current request.
	 *
	 * @var LLMS_REST_API_Key
	 */
	protected $api_key = null;

	/**
	 * Authentication error object.
	 *
	 * @var WP_Error
	 */
	protected $error = null;

	/**
	 * Constructor
	 *
	 * @since 1.0.0-beta.1
	 */
	public function __construct() {

		/**
		 * Disable LifterLMS REST API Key authentication in favor of a custom authentication solution.
		 *
		 * @param bool $use_auth When true, LifterLMS Basic (or header) authorization will be used.
		 */
		$use_auth = apply_filters( 'llms_rest_use_authentication', true );
		if ( $use_auth ) {

			add_filter( 'determine_current_user', array( $this, 'authenticate' ), 15 );
			add_filter( 'rest_authentication_errors', array( $this, 'check_authentication_error' ), 15 );
			add_filter( 'rest_post_dispatch', array( $this, 'send_unauthorized_headers' ), 50 );
			add_filter( 'rest_pre_dispatch', array( $this, 'check_permissions' ), 10, 3 );

			// Runs just before `rest_api_loaded()`, which serves REST requests on `parse_request` at priority 10.
			add_action( 'parse_request', array( $this, 'drop_identity_without_rest_dispatch' ), 9 );

		}
	}

	/**
	 * Authenticate an API Request
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.0-beta.5 Load all includes to accommodate plugins and themes that call `determine_current_user` early.
	 * @since 1.0.0-beta.12 Call `llms_rest_authorization_required_error()` instructing to not check if the current user is logged in
	 *                      to avoid infinite loops.
	 *
	 * @link https://developer.wordpress.org/reference/hooks/determine_current_user/
	 *
	 * @param int|false $user_id WP_User ID of an already authenticated user or false.
	 * @return int|false
	 */
	public function authenticate( $user_id ) {

		// Load includes in case a plugin has triggered authentication early.
		LLMS_REST_API()->includes();

		// 1. If we already have a user, use that user.
		// 2. Only authenticate via ssl.
		// 3. Only authenticate to our end points.
		// 4. Only authenticate requests WordPress can still dispatch through the REST server.
		if ( ! empty( $user_id ) || ! is_ssl() || ! $this->is_rest_request() || ! $this->can_dispatch_rest() ) {
			return $user_id;
		}

		$creds = $this->locate_credentials();
		if ( ! $creds ) {
			return false;
		}

		$key = $this->find_key( $creds['key'] );
		if ( ! $key ) {
			return false;
		}

		if ( ! hash_equals( $key->get( 'consumer_secret' ), $creds['secret'] ) ) {
			$this->set_error( llms_rest_authorization_required_error( '', false ) );
			return false;
		}

		$this->api_key = $key;

		$user_id = $key->get( 'user_id' );
		do_action( 'llms_rest_basic_auth_success', $user_id );

		return $user_id;
	}

	/**
	 * Determine if WordPress can still dispatch the current request through the REST server.
	 *
	 * API key identity is only valid inside a REST dispatch, where `check_permissions()` enforces
	 * the key's route binding and read/write permission. WordPress serves REST requests only from
	 * the front controller, and only when the parsed request has a `rest_route` query var. Other
	 * entry points, such as `wp-admin/admin-ajax.php`, `wp-admin/admin-post.php` or `wp-login.php`,
	 * never dispatch a REST request.
	 *
	 * @since 1.1.6
	 *
	 * @return bool
	 */
	protected function can_dispatch_rest() {

		global $wp, $pagenow;

		if ( is_admin() || 'index.php' !== $pagenow ) {
			return false;
		}

		if ( did_action( 'parse_request' ) ) {
			return $wp instanceof WP && ! empty( $wp->query_vars['rest_route'] ) && is_string( $wp->query_vars['rest_route'] );
		}

		return true;
	}

	/**
	 * Drop API key identity when the parsed request will not be served by the REST server.
	 *
	 * A front-end URL can look like a LifterLMS REST request (for example a path that merely
	 * contains `/wp-json/llms/`) without WordPress dispatching it through the REST server.
	 * `check_permissions()` never runs for such a request, so the key's owner must not remain
	 * the current user while the page is rendered.
	 *
	 * @since 1.1.6
	 *
	 * @return void
	 */
	public function drop_identity_without_rest_dispatch() {

		if ( $this->api_key && ! $this->can_dispatch_rest() ) {
			$this->api_key = null;
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Check for authentication error.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @link https://developer.wordpress.org/reference/hooks/rest_authentication_errors/
	 *
	 * @param WP_Error|null|bool $error Existing error data.
	 * @return WP_Error|null|bool
	 */
	public function check_authentication_error( $error ) {

		// Pass through existing errors.
		if ( ! empty( $error ) ) {
			return $error;
		}

		return $this->get_error();
	}

	/**
	 * Check if the API Key can perform the request.
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.0-beta.12 Call `llms_rest_authorization_required_error()` instructing to not check if the current user is logged in
	 *                      to avoid infinite loops.
	 *
	 * @param mixed           $result  Response to replace the requested version with.
	 * @param WP_REST_Server  $server  Server instance.
	 * @param WP_REST_Request $request Request used to generate the response.
	 * @return mixed
	 */
	public function check_permissions( $result, $server, $request ) {

		if ( $this->api_key ) {

			if ( ! $this->is_dispatched_route_allowed( $request ) ) {
				return llms_rest_authorization_required_error( '', false );
			}

			$allowed = $this->api_key->has_permission( $request->get_method() );
			if ( ! $allowed ) {
				return llms_rest_authorization_required_error( '', false );
			}

			if ( ! $this->is_key_scope_change_allowed( $request ) ) {
				return llms_rest_authorization_required_error( '', false );
			}

			// Update the API key's last access time.
			$this->api_key->set( 'last_access', current_time( 'mysql' ) )->save();

		}

		return $result;
	}

	/**
	 * Determine if a request to the API keys routes stays within the scope of the authenticating key.
	 *
	 * A `read_write` key may set any permissions on a key it creates or updates. Any other key
	 * may only set the permissions it has itself.
	 *
	 * @since [version]
	 *
	 * @param WP_REST_Request $request Request used to generate the response.
	 * @return bool
	 */
	protected function is_key_scope_change_allowed( $request ) {

		if ( ! preg_match( '#^/llms/v1/api-keys(?:/\\d+)?/?$#i', (string) $request->get_route() ) || null === $request['permissions'] ) {
			return true;
		}

		$own = $this->api_key->get( 'permissions' );

		return 'read_write' === $own || $own === $request['permissions'];
	}

	/**
	 * Determine if the route being served may be accessed with LifterLMS API key credentials.
	 *
	 * Compares the route WordPress is serving at the top level -- `rest_api_loaded()` passes
	 * `$wp->query_vars['rest_route']` to `WP_REST_Server::serve_request()` -- against the
	 * LifterLMS route namespaces. The dispatched request's own route is only used as a
	 * fallback when the query var is unavailable: `rest_pre_dispatch` also fires for internal
	 * sub-requests made via `rest_do_request()` while serving a LifterLMS route, and those
	 * must not be rejected because of their non-LifterLMS route.
	 *
	 * @since 10.3.1
	 *
	 * @param WP_REST_Request $request Request used to generate the response.
	 * @return bool
	 */
	protected function is_dispatched_route_allowed( $request ) {

		global $wp;

		if ( $wp instanceof WP && ! empty( $wp->query_vars['rest_route'] ) && is_string( $wp->query_vars['rest_route'] ) ) {
			$route = untrailingslashit( $wp->query_vars['rest_route'] );
		} else {
			$route = $request->get_route();
		}

		$route = ltrim( (string) $route, '/' );

		$core = ( '' !== $route && 0 === strpos( $route, 'llms/' ) );

		// Allow 3rd parties to use core auth.
		$external = ( '' !== $route && 0 === strpos( $route, 'llms-' ) );

		// Reuses the existing filter so a callback that widens the namespace for authentication also widens it here.
		return apply_filters( 'llms_is_rest_request', $core || $external, $route );
	}

	/**
	 * Find a key via unhashed consumer key
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param string $consumer_key An unhashed consumer key.
	 * @return LLMS_REST_API_Key|false
	 */
	protected function find_key( $consumer_key ) {

		global $wpdb;

		$consumer_key = llms_rest_api_hash( $consumer_key );

		$key_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}lifterlms_api_keys WHERE consumer_key = %s", $consumer_key ) ); // no-cache ok.

		if ( $key_id ) {
			return LLMS_REST_API()->keys()->get( $key_id );
		}

		return false;
	}

	/**
	 * Locate credentials in the $_SERVER superglobal.
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.0-beta.27 Replaced use of the deprecated `FILTER_SANITIZE_STRING` constant.
	 *
	 * @param string $key_var Variable name for the consumer key.
	 * @param string $secret_var Variable name for the consumer secret.
	 * @return array|false
	 */
	private function get_credentials( $key_var, $secret_var ) {

		// Use `filter_var()` instead of `llms_filter_input()` due to PHP bug with `filter_input()`: https://bugs.php.net/bug.php?id=49184.
		$key    = isset( $_SERVER[ $key_var ] ) ? sanitize_text_field( filter_var( wp_unslash( $_SERVER[ $key_var ] ) ) ) : null;
		$secret = isset( $_SERVER[ $secret_var ] ) ? sanitize_text_field( filter_var( wp_unslash( $_SERVER[ $secret_var ] ) ) ) : null;

		if ( ! $key || ! $secret ) {
			return false;
		}

		return compact( 'key', 'secret' );
	}

	/**
	 * Retrieve the auth error object.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return WP_Error|null
	 */
	protected function get_error() {
		return $this->error;
	}

	/**
	 * Determine if the request is a request to a LifterLMS REST API endpoint.
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.0-beta.5 Access `$_SERVER['REQUEST_URI']` via `filter_var` instead of `llms_filter_input()`, see https://bugs.php.net/bug.php?id=49184.
	 * @since 1.0.8 Match against the parsed REST route instead of substring-searching the full request URI.
	 *
	 * @return bool
	 */
	protected function is_rest_request() {

		$request = isset( $_SERVER['REQUEST_URI'] ) ? filter_var( wp_unslash( $_SERVER['REQUEST_URI'] ), FILTER_SANITIZE_URL ) : null;
		if ( empty( $request ) ) {
			return false;
		}

		$request = esc_url_raw( wp_unslash( $request ) );
		$route   = $this->get_rest_route( $request );

		$core = ( '' !== $route && 0 === strpos( $route, 'llms/' ) );

		// Allow 3rd parties to use core auth.
		$external = ( '' !== $route && 0 === strpos( $route, 'llms-' ) );

		return apply_filters( 'llms_is_rest_request', $core || $external, $request );
	}

	/**
	 * Extract the REST route from a request URI.
	 *
	 * Resolves the route the same way WordPress does: a `rest_route` request argument takes
	 * precedence over the request path because `WP::parse_request()` gives query vars precedence
	 * over the rewrite (path) match when deciding which route to serve. Supports pretty
	 * permalinks (`/wp-json/{route}`) and plain permalinks (`?rest_route=/{route}`). All other
	 * query arguments are ignored so an `llms` marker placed in an unrelated query argument
	 * cannot make a non-LifterLMS route look like a LifterLMS route.
	 *
	 * @since 1.0.8
	 *
	 * @param string $request The sanitized request URI.
	 * @return string The route relative to the REST prefix (no leading slash), or an empty string.
	 */
	private function get_rest_route( $request ) {

		$rest_route = $this->get_rest_route_request_arg( $request );
		if ( null !== $rest_route ) {
			return ltrim( $rest_route, '/' );
		}

		$prefix = rest_get_url_prefix();
		$path   = (string) wp_parse_url( $request, PHP_URL_PATH );

		$needle = '/' . $prefix . '/';
		$pos    = $path ? strpos( $path, $needle ) : false;
		if ( false !== $pos ) {
			return ltrim( substr( $path, $pos + strlen( $needle ) ), '/' );
		}

		return '';
	}

	/**
	 * Retrieve the `rest_route` request argument as WordPress will read it.
	 *
	 * `WP::parse_request()` reads public query vars from `$_POST` first, then `$_GET`, and the
	 * resulting `rest_route` value overrides any rewrite (path) match when WordPress decides
	 * which REST route to serve. When the argument is present but is not a non-empty string
	 * an empty string is returned: WordPress will not serve the path route in that case either,
	 * so the request must not be treated as a LifterLMS route.
	 *
	 * @since 10.3.1
	 *
	 * @param string $request The sanitized request URI.
	 * @return string|null The `rest_route` value (empty string when present but not a usable
	 *                     string), or `null` when not present in the request.
	 */
	private function get_rest_route_request_arg( $request ) {

		$rest_route = llms_filter_input( INPUT_POST, 'rest_route' );
		if ( null === $rest_route ) {
			$rest_route = llms_filter_input( INPUT_GET, 'rest_route' );
		}
		if ( null !== $rest_route ) {
			return is_string( $rest_route ) ? sanitize_text_field( $rest_route ) : '';
		}

		$query = (string) wp_parse_url( $request, PHP_URL_QUERY );
		if ( $query ) {
			parse_str( $query, $vars );
			if ( isset( $vars['rest_route'] ) ) {
				return is_string( $vars['rest_route'] ) ? $vars['rest_route'] : '';
			}
		}

		return null;
	}

	/**
	 * Get api credentials from headers and then basic auth.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return array|false
	 */
	protected function locate_credentials() {

		// Attempt to get creds from headers.
		$creds = $this->get_credentials( 'HTTP_X_LLMS_CONSUMER_KEY', 'HTTP_X_LLMS_CONSUMER_SECRET' );
		if ( $creds ) {
			return $creds;
		}

		// Attempt to get creds from basic auth.
		$creds = $this->get_credentials( 'PHP_AUTH_USER', 'PHP_AUTH_PW' );
		if ( $creds ) {
			return $creds;
		}

		return false;
	}

	/**
	 * Return a WWW-Authenticate header error message when incorrect creds are supplied
	 *
	 * @link https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/WWW-Authenticate
	 *
	 * @param WP_REST_Response $response Current response being served.
	 * @return WP_REST_Response
	 */
	public function send_unauthorized_headers( $response ) {

		if ( is_wp_error( $this->get_error() ) ) {
			$auth_message = __( 'LifterLMS REST API', 'lifterlms' );
			$response->header( 'WWW-Authenticate', 'Basic realm="' . $auth_message . '"', true );
		}

		return $response;
	}

	/**
	 * Set authentication error object.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param WP_Error|null $err Error object or null to clear an error.
	 * @return void
	 */
	protected function set_error( $err ) {
		$this->error = $err;
	}
}

return new LLMS_REST_Authentication();
