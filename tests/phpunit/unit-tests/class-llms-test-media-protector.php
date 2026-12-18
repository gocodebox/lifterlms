<?php
/**
 * Tests for LLMS_Media_Protector
 *
 * @package LifterLMS/Tests
 *
 * @group media_protection
 *
 * @since 10.1.0
 */
class LLMS_Test_Media_Protector extends LLMS_UnitTestCase {

	/**
	 * Cache group used by the media protector.
	 *
	 * @var string
	 */
	private const CACHE_GROUP = 'llms_media_authorization';

	/**
	 * Set up before class.
	 *
	 * Loads the media protector class file.
	 *
	 * @return void
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once LLMS_PLUGIN_DIR . 'includes/class-llms-media-protector.php';
	}

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		wp_cache_flush_group( self::CACHE_GROUP );
	}

	/**
	 * Build a cache key for a given media/user pair to match the key format used internally.
	 *
	 * @param int $media_id Media post ID.
	 * @param int $user_id  User ID.
	 * @return string
	 */
	private function build_cache_key( $media_id, $user_id ) {
		return 'llms-media-authorization-' . $media_id . '-' . $user_id;
	}

	/**
	 * Test that invalidate_authorization_cache() deletes a pre-existing entry for the supplied user.
	 *
	 * @return void
	 */
	public function test_invalidate_authorization_cache_deletes_for_supplied_user() {

		$user_id   = $this->factory->user->create();
		$media_id  = 1234;
		$cache_key = $this->build_cache_key( $media_id, $user_id );

		// Seed the cache with a previously cached unprotected sentinel.
		wp_cache_set( $cache_key, 'null', self::CACHE_GROUP, MINUTE_IN_SECONDS );
		$this->assertSame( 'null', wp_cache_get( $cache_key, self::CACHE_GROUP ) );

		( new LLMS_Media_Protector() )->invalidate_authorization_cache( $media_id, $user_id );

		$found = false;
		$value = wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );
		$this->assertFalse( $found );
		$this->assertFalse( $value );
	}

	/**
	 * Test that invalidate_authorization_cache() without a user argument targets the current user only.
	 *
	 * @return void
	 */
	public function test_invalidate_authorization_cache_defaults_to_current_user() {

		$current_user_id = $this->factory->user->create();
		$other_user_id   = $this->factory->user->create();

		wp_set_current_user( $current_user_id );
		$this->assertSame( $current_user_id, get_current_user_id() );

		$protector = new LLMS_Media_Protector();
		$media_id  = 9999;

		wp_cache_set( $this->build_cache_key( $media_id, $current_user_id ), 'null', self::CACHE_GROUP, MINUTE_IN_SECONDS );
		wp_cache_set( $this->build_cache_key( $media_id, $other_user_id ), 'null', self::CACHE_GROUP, MINUTE_IN_SECONDS );

		$protector->invalidate_authorization_cache( $media_id );

		$current_found = false;
		wp_cache_get( $this->build_cache_key( $media_id, $current_user_id ), self::CACHE_GROUP, false, $current_found );
		$this->assertFalse( $current_found );

		// Other user's entry must remain intact.
		$this->assertSame( 'null', wp_cache_get( $this->build_cache_key( $media_id, $other_user_id ), self::CACHE_GROUP ) );
	}

	/**
	 * Test that add_authorization_meta_to_media_post() invalidates the cached authorization for the current user.
	 *
	 * Reproduces the bug in issue #3167: with a persistent object cache the cached
	 * authorization result survives the protection state change and the URL is not rewritten.
	 *
	 * @return void
	 */
	public function test_add_authorization_meta_invalidates_cached_authorization() {

		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );

		$attachment_id = $this->factory->post->create(
			array(
				'post_type'  => 'attachment',
				'post_author' => $user_id,
			)
		);

		$cache_key = $this->build_cache_key( $attachment_id, $user_id );

		// Simulate a previously cached "unprotected" sentinel for this user.
		wp_cache_set( $cache_key, 'null', self::CACHE_GROUP, MINUTE_IN_SECONDS );

		( new LLMS_Media_Protector() )->add_authorization_meta_to_media_post( $attachment_id );

		$found = false;
		wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );

		$this->assertFalse( $found, 'add_authorization_meta_to_media_post() must invalidate the cached authorization result.' );
	}

	/**
	 * Test that is_authorized_to_view() overwrites a previously cached 'null' value once the media is protected.
	 *
	 * This verifies the fix to use wp_cache_set() in place of wp_cache_add() so a stale sentinel
	 * cannot be retained by a persistent object cache.
	 *
	 * @return void
	 */
	public function test_is_authorized_to_view_overwrites_stale_null_cache() {

		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );

		$attachment_id = $this->factory->post->create(
			array(
				'post_type'   => 'attachment',
				'post_author' => $user_id,
			)
		);

		$cache_key = $this->build_cache_key( $attachment_id, $user_id );

		// Simulate stale cache: media was viewed while unprotected, so 'null' was cached.
		wp_cache_set( $cache_key, 'null', self::CACHE_GROUP, MINUTE_IN_SECONDS );

		// Add the protection meta and trigger invalidation.
		( new LLMS_Media_Protector() )->add_authorization_meta_to_media_post( $attachment_id );

		$protector = new LLMS_Media_Protector();

		// The current user is the author, so authorization must be true.
		$is_authorized = $protector->is_authorized_to_view( $user_id, $attachment_id );

		$this->assertTrue( $is_authorized );

		$cached = wp_cache_get( $cache_key, self::CACHE_GROUP );
		$this->assertNotSame( 'null', $cached, 'Cached value should be overwritten once protection is set.' );
		$this->assertTrue( (bool) $cached );
	}

	/**
	 * Test that a logged-out visitor isn't authorized for protected media with no author.
	 *
	 * Media imported without an author (e.g. `wp media import` without `--user`) has a post_author of 0,
	 * which matches the user ID of a logged-out visitor.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_is_authorized_to_view_logged_out_authorless_media() {

		wp_set_current_user( 0 );

		$attachment_id = $this->factory->post->create(
			array(
				'post_type'   => 'attachment',
				'post_author' => 0,
			)
		);
		update_post_meta( $attachment_id, LLMS_Media_Protector::AUTHORIZATION_FILTER_KEY, 'llms_test_media_authorization' );

		$this->assertSame( 0, intval( get_post_field( 'post_author', $attachment_id ) ) );
		$this->assertFalse( ( new LLMS_Media_Protector() )->is_authorized_to_view( 0, $attachment_id ) );
	}

	/**
	 * Test that an incomplete quiz attempt only authorizes media linked to that quiz.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_is_authorized_to_view_incomplete_quiz_attempt() {

		$course  = llms_get_post( $this->factory->course->create( array( 'sections' => 1, 'lessons' => 1, 'quizzes' => 1 ) ) );
		$quiz_id = $course->get_quizzes()[0];

		$student_id = $this->factory->student->create();
		llms_enroll_student( $student_id, $course->get( 'id' ) );
		wp_set_current_user( $student_id );
		LLMS_Quiz_Attempt::init( $quiz_id, llms_get_post( $quiz_id )->get( 'lesson_id' ), $student_id )->start();

		$protector = new LLMS_Media_Protector();

		// Media not linked to any quiz, uploaded by another user.
		$media_id = $this->factory->post->create(
			array(
				'post_type'   => 'attachment',
				'post_author' => $this->factory->user->create(),
			)
		);
		update_post_meta( $media_id, LLMS_Media_Protector::AUTHORIZATION_FILTER_KEY, 'llms_test_media_authorization' );
		$this->assertFalse( $protector->is_authorized_to_view( $student_id, $media_id ) );

		// The same media once linked to the quiz the student is taking.
		update_post_meta( $media_id, '_llms_quiz_id', $quiz_id );
		$protector->invalidate_authorization_cache( $media_id, $student_id );
		$this->assertTrue( $protector->is_authorized_to_view( $student_id, $media_id ) );
	}

	/**
	 * Test that quiz media stays viewable during the last allowed attempt and on the results after submitting,
	 * and is not viewable to an enrolled student who has not attempted the quiz.
	 *
	 * @since 11.1.1
	 *
	 * @return void
	 */
	public function test_is_authorized_to_view_quiz_media_last_attempt_and_results() {

		$course  = llms_get_post( $this->factory->course->create( array( 'sections' => 1, 'lessons' => 1, 'quizzes' => 1 ) ) );
		$quiz    = llms_get_post( $course->get_quizzes()[0] );
		$quiz_id = $quiz->get( 'id' );
		$quiz->set( 'limit_attempts', 'yes' );
		$quiz->set( 'allowed_attempts', 1 );

		$media_id = $this->factory->post->create(
			array(
				'post_type'   => 'attachment',
				'post_author' => $this->factory->user->create(),
			)
		);
		update_post_meta( $media_id, LLMS_Media_Protector::AUTHORIZATION_FILTER_KEY, 'llms_test_media_authorization' );
		update_post_meta( $media_id, '_llms_quiz_id', array( $quiz_id ) );

		$protector  = new LLMS_Media_Protector();
		$student_id = $this->factory->student->create();
		llms_enroll_student( $student_id, $course->get( 'id' ) );
		wp_set_current_user( $student_id );

		// Enrolled, but the quiz has not been started.
		$this->assertFalse( $protector->is_authorized_to_view( $student_id, $media_id ) );

		// Taking the only allowed attempt leaves 0 attempts remaining.
		$attempt = LLMS_Quiz_Attempt::init( $quiz_id, $quiz->get( 'lesson_id' ), $student_id )->start();
		$protector->invalidate_authorization_cache( $media_id, $student_id );
		$this->assertTrue( $protector->is_authorized_to_view( $student_id, $media_id ) );

		// Viewing the submitted attempt's results.
		$attempt->end();
		$protector->invalidate_authorization_cache( $media_id, $student_id );
		$this->assertTrue( $protector->is_authorized_to_view( $student_id, $media_id ) );

		// The attempt no longer counts once the student's enrollment ends.
		llms_unenroll_student( $student_id, $course->get( 'id' ), 'cancelled', 'any' );
		$protector->invalidate_authorization_cache( $media_id, $student_id );
		$this->assertFalse( $protector->is_authorized_to_view( $student_id, $media_id ) );

		// Another enrolled student who has not attempted the quiz.
		$other_id = $this->factory->student->create();
		llms_enroll_student( $other_id, $course->get( 'id' ) );
		wp_set_current_user( $other_id );
		$this->assertFalse( $protector->is_authorized_to_view( $other_id, $media_id ) );
	}

	/**
	 * Create a protected attachment post with a real file in the uploads directory.
	 *
	 * @since 10.2.0
	 *
	 * @return int Attachment post ID.
	 */
	private function create_protected_attachment() {

		$author_id     = $this->factory->user->create();
		$attachment_id = $this->factory->post->create(
			array(
				'post_type'   => 'attachment',
				'post_author' => $author_id,
			)
		);

		$upload_dir = wp_upload_dir();
		$filename   = 'llms-signed-url-test-' . $attachment_id . '.pdf';
		file_put_contents( trailingslashit( $upload_dir['basedir'] ) . $filename, 'test file contents' );

		update_post_meta( $attachment_id, '_wp_attached_file', $filename );
		update_post_meta( $attachment_id, LLMS_Media_Protector::AUTHORIZATION_FILTER_KEY, 'llms_test_media_authorization' );

		return $attachment_id;
	}

	/**
	 * Mock the current request with the query args parsed from a signed URL.
	 *
	 * @since 10.2.0
	 *
	 * @param string $url Signed URL as returned by LLMS_Media_Protector::get_signed_url().
	 * @return array Parsed query args.
	 */
	private function mock_signed_request( $url ) {

		$args = array();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		$this->mockGetRequest( $args );

		return $args;
	}

	/**
	 * Test that get_signed_url() produces a URL with the expected parameters.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_get_signed_url() {

		$attachment_id = $this->create_protected_attachment();
		$url           = ( new LLMS_Media_Protector() )->get_signed_url( $attachment_id );

		$args = array();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );

		$this->assertEquals( $attachment_id, $args[ LLMS_Media_Protector::URL_PARAMETER_ID ] );
		$this->assertGreaterThan( time(), (int) $args[ LLMS_Media_Protector::URL_PARAMETER_EXPIRES ] );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $args[ LLMS_Media_Protector::URL_PARAMETER_TOKEN ] );

		// The cosmetic file name parameter is last so the URL ends with the file extension.
		$this->assertStringEndsWith( '.pdf', $url );
	}

	/**
	 * Test that get_signed_url() returns an empty string for invalid media IDs.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_get_signed_url_invalid_media() {

		$protector = new LLMS_Media_Protector();

		$this->assertSame( '', $protector->get_signed_url( 0 ) );
		$this->assertSame( '', $protector->get_signed_url( 999999999 ) );

		// Non-attachment posts cannot be signed.
		$this->assertSame( '', $protector->get_signed_url( $this->factory->post->create() ) );
	}

	/**
	 * Test that the llms_media_signed_url_ttl filter controls the expiration timestamp.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_get_signed_url_ttl_filter() {

		$attachment_id = $this->create_protected_attachment();

		$ttl_filter = function () {
			return 5 * MINUTE_IN_SECONDS;
		};
		add_filter( 'llms_media_signed_url_ttl', $ttl_filter );

		$url = ( new LLMS_Media_Protector() )->get_signed_url( $attachment_id, DAY_IN_SECONDS );

		remove_filter( 'llms_media_signed_url_ttl', $ttl_filter );

		$args = array();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );

		$expires = (int) $args[ LLMS_Media_Protector::URL_PARAMETER_EXPIRES ];
		$this->assertLessThanOrEqual( time() + 5 * MINUTE_IN_SECONDS, $expires );
	}

	/**
	 * Test that a signed URL validates via is_valid_signed_request().
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_is_valid_signed_request() {

		$attachment_id = $this->create_protected_attachment();
		$protector     = new LLMS_Media_Protector();

		$this->mock_signed_request( $protector->get_signed_url( $attachment_id ) );

		$this->assertTrue( $protector->is_valid_signed_request( $attachment_id ) );
	}

	/**
	 * Test that an expired token is rejected.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_is_valid_signed_request_expired() {

		$attachment_id = $this->create_protected_attachment();
		$protector     = new LLMS_Media_Protector();

		$expires = time() - 10;
		$token   = LLMS_Unit_Test_Util::call_method( $protector, 'get_signed_url_token', array( $attachment_id, $expires ) );

		$this->mockGetRequest(
			array(
				LLMS_Media_Protector::URL_PARAMETER_ID      => $attachment_id,
				LLMS_Media_Protector::URL_PARAMETER_EXPIRES => $expires,
				LLMS_Media_Protector::URL_PARAMETER_TOKEN   => $token,
			)
		);

		$this->assertFalse( $protector->is_valid_signed_request( $attachment_id ) );
	}

	/**
	 * Test that tampered tokens and parameters are rejected.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_is_valid_signed_request_tampered() {

		$attachment_id = $this->create_protected_attachment();
		$protector     = new LLMS_Media_Protector();

		$args = $this->mock_signed_request( $protector->get_signed_url( $attachment_id ) );

		// Tampered token.
		$this->mockGetRequest(
			array_merge(
				$args,
				array( LLMS_Media_Protector::URL_PARAMETER_TOKEN => str_repeat( '0', 64 ) )
			)
		);
		$this->assertFalse( $protector->is_valid_signed_request( $attachment_id ) );

		// Extended expiration with the original token.
		$this->mockGetRequest(
			array_merge(
				$args,
				array( LLMS_Media_Protector::URL_PARAMETER_EXPIRES => time() + YEAR_IN_SECONDS )
			)
		);
		$this->assertFalse( $protector->is_valid_signed_request( $attachment_id ) );

		// Token minted for another file.
		$other_attachment_id = $this->create_protected_attachment();
		$this->mockGetRequest( $args );
		$this->assertFalse( $protector->is_valid_signed_request( $other_attachment_id ) );

		// Missing token / expires.
		$this->mockGetRequest( array( LLMS_Media_Protector::URL_PARAMETER_ID => $attachment_id ) );
		$this->assertFalse( $protector->is_valid_signed_request( $attachment_id ) );
	}

	/**
	 * Test that serve_file() authorizes a valid signed request for a protected file
	 * even when the current user is not authorized to view it.
	 *
	 * The `llms_media_serve_method` filter runs immediately after the authorization
	 * decision and receives it, making it a safe observation point which avoids
	 * actually serving the file.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_serve_file_authorizes_valid_signed_request() {

		$attachment_id = $this->create_protected_attachment();
		$protector     = new LLMS_Media_Protector();

		// The current (anonymous) user is not authorized on their own.
		wp_set_current_user( 0 );
		add_filter( 'llms_test_media_authorization', '__return_false' );
		$this->assertFalse( $protector->is_authorized_to_view( 0, $attachment_id ) );

		$this->mock_signed_request( $protector->get_signed_url( $attachment_id ) );

		$authorized   = null;
		$interceptor  = function ( $serve_method, $media_id, $is_authorized ) use ( &$authorized ) {
			$authorized = $is_authorized;
			throw new LLMS_Unit_Test_Exception_Exit( 'intercepted' );
		};
		add_filter( 'llms_media_serve_method', $interceptor, 10, 3 );

		// Swallow "headers already sent" warnings raised by header() calls in the CLI test environment.
		set_error_handler(
			function ( $errno, $errstr ) {
				return false !== strpos( $errstr, 'Cannot modify header information' );
			},
			E_WARNING
		);

		try {
			$protector->serve_file();
		} catch ( LLMS_Unit_Test_Exception_Exit $exception ) {
			// Expected: serving was intercepted after the authorization decision.
		} finally {
			restore_error_handler();
			remove_filter( 'llms_media_serve_method', $interceptor );
			remove_filter( 'llms_test_media_authorization', '__return_false' );
		}

		$this->assertTrue( $authorized );
	}

	/**
	 * Create a protected PNG attachment owned by the given user, in the given uploads subdirectory.
	 *
	 * @since 11.1.2
	 *
	 * @param int    $author_id Attachment author.
	 * @param string $subdir    Directory relative to the uploads base directory.
	 * @param string $name      File base name.
	 * @param int    $width     Image width and height in pixels.
	 * @return int Attachment post ID.
	 */
	private function create_protected_image( $author_id, $subdir, $name, $width ) {

		$dir = wp_upload_dir()['basedir'] . '/' . $subdir;
		wp_mkdir_p( $dir );
		$image = imagecreatetruecolor( $width, $width );
		imagepng( $image, "$dir/$name" );

		$attachment_id = $this->factory->post->create(
			array(
				'post_type'      => 'attachment',
				'post_author'    => $author_id,
				'post_mime_type' => 'image/png',
				'guid'           => wp_upload_dir()['baseurl'] . "/$subdir/$name",
			)
		);
		update_post_meta( $attachment_id, '_wp_attached_file', "$subdir/$name" );
		update_post_meta( $attachment_id, '_wp_attachment_metadata', array( 'width' => $width, 'height' => $width, 'file' => "$subdir/$name" ) );
		update_post_meta( $attachment_id, LLMS_Media_Protector::AUTHORIZATION_FILTER_KEY, 'llms_attachment_is_access_allowed' );

		return $attachment_id;
	}

	/**
	 * Run serve_file() for the given query args and return the file it would serve, or null when it ended without serving.
	 *
	 * @since 11.1.2
	 *
	 * @param array $args Query args.
	 * @return string|null
	 */
	private function get_served_file( $args ) {

		$this->mockGetRequest( $args );

		// On a serving request the URL filters of LLMS_Media_Protector::register_callbacks() are not registered.
		remove_all_filters( 'wp_get_attachment_image_src' );
		remove_all_filters( 'wp_get_attachment_url' );

		// Swallow "headers already sent" warnings raised by header() calls in the CLI test environment.
		set_error_handler(
			function ( $errno, $errstr ) {
				return false !== strpos( $errstr, 'Cannot modify header information' );
			},
			E_WARNING
		);

		// Record the file passed to the read-file method instead of sending it.
		$protector = new class() extends LLMS_Media_Protector {
			public $served_file = null;
			protected function send_headers( $file_name, $media_id ) {
				$this->served_file = $file_name;
				throw new LLMS_Unit_Test_Exception_Exit( 'intercepted' );
			}
		};
		$serve_method = function () {
			return LLMS_Media_Protector::SERVE_READ_FILE;
		};
		add_filter( 'llms_media_serve_method', $serve_method );

		try {
			$protector->serve_file();
		} catch ( LLMS_Unit_Test_Exception_Exit $exception ) {
			// Expected: either a 404 exit or the intercepted send.
		} finally {
			restore_error_handler();
			remove_filter( 'llms_media_serve_method', $serve_method );
		}

		return $protector->served_file;
	}

	/**
	 * Test that a size request only serves the requested attachment's own files.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_serve_file_size_only_serves_own_files() {

		$owner_id = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$other_id = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$subdir   = 'lifterlms/test-' . uniqid();
		$dir      = wp_upload_dir()['basedir'] . '/' . $subdir;

		$secret_id = $this->create_protected_image( $other_id, $subdir, 'secret.png', 30 );
		$own_id    = $this->create_protected_image( $owner_id, $subdir, 'own.png', 10 );

		// Generated sizes of the owner's image are served.
		imagepng( imagecreatetruecolor( 5, 5 ), "$dir/own-5x5.png" );
		$metadata          = wp_get_attachment_metadata( $own_id );
		$metadata['sizes'] = array(
			'thumbnail' => array(
				'file'      => 'own-5x5.png',
				'width'     => 5,
				'height'    => 5,
				'mime-type' => 'image/png',
			),
		);
		wp_update_attachment_metadata( $own_id, $metadata );

		wp_set_current_user( $owner_id );
		$this->assertFalse( ( new LLMS_Media_Protector() )->is_authorized_to_view( $owner_id, $secret_id ) );

		$args = array(
			LLMS_Media_Protector::URL_PARAMETER_ID   => $own_id,
			LLMS_Media_Protector::URL_PARAMETER_SIZE => 'thumbnail',
		);
		$this->assertSame( "$dir/own-5x5.png", $this->get_served_file( $args ) );

		// The legacy thumb entry, which the attachment's editor can set to any file name, does not reach another attachment's file.
		unset( $metadata['sizes'] );
		$metadata['thumb'] = 'secret.png';
		wp_update_attachment_metadata( $own_id, $metadata );
		wp_cache_flush_group( self::CACHE_GROUP );

		$this->assertNull( $this->get_served_file( $args ) );

		// The attachment's own file is still served.
		$this->assertSame( "$dir/own.png", $this->get_served_file( array( LLMS_Media_Protector::URL_PARAMETER_ID => $own_id ) ) );

		array_map( 'unlink', glob( "$dir/*" ) );
		rmdir( $dir );
	}

	/**
	 * Test that the REST API and the GUID do not reveal where a protected media file is stored to users who cannot edit it.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_rest_response_hides_protected_media_location() {

		$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$subdir   = 'lifterlms/test-' . uniqid();
		$media_id = $this->create_protected_image( $admin_id, $subdir, 'protected.png', 10 );
		$metadata = wp_get_attachment_metadata( $media_id );

		$metadata['sizes'] = array(
			'thumbnail' => array(
				'file'      => 'protected-5x5.png',
				'width'     => 5,
				'height'    => 5,
				'mime-type' => 'image/png',
			),
		);
		wp_update_attachment_metadata( $media_id, $metadata );

		$get = function ( $route ) {
			return wp_json_encode( rest_get_server()->dispatch( new WP_REST_Request( 'GET', $route ) )->get_data(), JSON_UNESCAPED_SLASHES );
		};

		foreach ( array( 0, $this->factory->user->create( array( 'role' => 'student' ) ) ) as $user_id ) {
			wp_set_current_user( $user_id );
			foreach ( array( "/wp/v2/media/$media_id", '/wp/v2/media' ) as $route ) {
				$json = $get( $route );
				$this->assertStringContainsString( '"id":' . $media_id, $json );
				$this->assertStringNotContainsString( 'protected', $json, "$route as user $user_id" );
			}
			$this->assertSame( '', get_the_guid( $media_id ) );
		}

		// Users who can edit the media file still see it.
		wp_set_current_user( $admin_id );
		$this->assertStringContainsString( "$subdir/protected.png", $get( "/wp/v2/media/$media_id" ) );
		$this->assertStringContainsString( "$subdir/protected.png", get_the_guid( $media_id ) );

		// Unprotected media files are not changed.
		delete_post_meta( $media_id, LLMS_Media_Protector::AUTHORIZATION_FILTER_KEY );
		wp_set_current_user( 0 );
		$this->assertStringContainsString( "$subdir/protected.png", get_the_guid( $media_id ) );
	}

	/**
	 * Test that authorize_media_image_src() returns false unchanged for an authorized, protected non-image attachment.
	 *
	 * Before the fix, writing `$image[0]` on `false` raised a PHP 8.1+ deprecation notice.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_authorize_media_image_src_non_image() {

		$attachment_id = $this->create_protected_attachment();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		$errors = array();
		set_error_handler(
			function ( $errno, $errstr ) use ( &$errors ) {
				$errors[] = $errstr;
				return true;
			}
		);

		try {
			$image = ( new LLMS_Media_Protector() )->authorize_media_image_src( false, $attachment_id, 'thumbnail', false );
		} finally {
			restore_error_handler();
		}

		$this->assertFalse( $image );
		$this->assertSame( array(), $errors );
	}

	/**
	 * Test that handle_upload() stores the supplied authorization hook name.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_handle_upload_persists_custom_hook_name() {

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = wp_tempnam( 'llms-media-protector-test.txt' );
		file_put_contents( $tmp, 'test' );

		$_FILES['file'] = array(
			'name'     => 'llms-media-protector-test.txt',
			'tmp_name' => $tmp,
			'type'     => 'text/plain',
			'error'    => 0,
			'size'     => filesize( $tmp ),
		);

		$protector = new LLMS_Media_Protector();
		$media_id  = $protector->handle_upload(
			'file',
			0,
			'llms_test_authorize_media_view',
			array(),
			array(
				'test_form' => false,
				'action'    => 'testing',
			)
		);

		unset( $_FILES['file'] );

		$this->assertFalse( is_wp_error( $media_id ), is_wp_error( $media_id ) ? $media_id->get_error_message() : '' );
		$this->assertSame( 'llms_test_authorize_media_view', $protector->get_authorization_filter_name( $media_id ) );
	}

	/**
	 * Test that the upload folder protection files are written once the folder is created by the first protected upload.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_protection_files_written_after_first_upload() {

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Fresh site: the protected folder doesn't exist yet.
		$protector   = new LLMS_Media_Protector( '', '/llms-test-' . uniqid() );
		$upload_path = wp_get_upload_dir()['basedir'] . $protector->get_base_upload_path();
		$htaccess    = $upload_path . '/.htaccess';
		$this->assertDirectoryDoesNotExist( $upload_path );
		delete_transient( 'lifterlms_check_media_protection_files' );

		// Admin requests check at most once a day, even before the folder exists.
		$protector->save_mod_rewrite_rules();
		$this->assertNotFalse( get_transient( 'lifterlms_check_media_protection_files' ) );
		$this->assertDirectoryDoesNotExist( $upload_path );

		$tmp = wp_tempnam( 'llms-media-protector-test.txt' );
		file_put_contents( $tmp, 'test' );
		$_FILES['file'] = array(
			'name'     => 'llms-media-protector-test.txt',
			'tmp_name' => $tmp,
			'type'     => 'text/plain',
			'error'    => 0,
			'size'     => filesize( $tmp ),
		);
		$media_id = $protector->handle_upload( 'file', 0, 'llms_test_authorize_media_view', array(), array( 'test_form' => false, 'action' => 'testing' ) );
		unset( $_FILES['file'] );

		$this->assertFalse( is_wp_error( $media_id ), is_wp_error( $media_id ) ? $media_id->get_error_message() : '' );
		// The file is stored in a folder with a random name so its location cannot be guessed.
		$this->assertMatchesRegularExpression( '#^' . preg_quote( $upload_path, '#' ) . '/\d{4}/\d{2}/[A-Za-z0-9]{24}/llms-media-protector-test#', get_attached_file( $media_id ) );
		$this->assertFileExists( $htaccess );
		$this->assertStringContainsString( 'deny from all', file_get_contents( $htaccess ) );
		$this->assertNotFalse( get_transient( 'lifterlms_check_media_protection_files' ) );

		$GLOBALS['wp_filesystem']->rmdir( $upload_path, true );
	}

	/**
	 * Test that a student enrolled in any of the file's products can view it.
	 *
	 * @return void
	 */
	public function test_is_authorized_to_view_multiple_products() {

		$first  = $this->factory->course->create( array( 'sections' => 0 ) );
		$second = $this->factory->course->create( array( 'sections' => 0 ) );
		$media  = $this->factory->post->create( array( 'post_type' => 'attachment' ) );

		$protector = new LLMS_Media_Protector();
		$protector->add_authorization_meta_to_media_post( $media );
		$protector->set_protection_product_ids( $media, array( $first, $second ) );

		$student  = $this->factory->student->create();
		$outsider = $this->factory->student->create();
		llms_enroll_student( $student, $second );

		wp_set_current_user( $student );
		$this->assertTrue( $protector->is_authorized_to_view( $student, $media ) );

		wp_set_current_user( $outsider );
		$this->assertFalse( $protector->is_authorized_to_view( $outsider, $media ) );
	}

}
