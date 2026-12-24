<?php

/**
 * Tests for {@see LLMS_Trait_Audio_Video_Embed}.
 *
 * @group Traits
 * @group LLMS_Post_Model
 *
 * @since 5.3.0
 */
class LLMS_Test_Audio_Video_Embed_Trait extends LLMS_UnitTestCase {

	/**
	 * @var LLMS_Trait_Audio_Video_Embed
	 */
	protected $mock;

	/**
	 * Setup before running each test in this class.
	 *
	 * @since 5.3.0
	 * @since 5.3.3 Renamed from `setUp()` for compat with WP core changes.
	 */
	public function set_up() {

		parent::set_up();

		$args       = array(
			'post_title' => 'Mock Post with the Audio Video Embed Trait',
		);
		$this->mock = new class( 'new', $args ) extends LLMS_Post_Model {

			use LLMS_Trait_Audio_Video_Embed;

			protected $db_post_type = 'course'; # Limited to 20 characters.
			protected $model_post_type = 'course'; # Limited to 20 characters.

			public function __construct( $model, $args = array() ) {

				$this->construct_audio_video_embed();
				parent::__construct( $model, $args );
			}
		};
	}

	/**
	 * Test the {@see LLMS_Trait_Audio_Video_Embed::get_audio()} method.
	 *
	 * @since 5.3.0
	 */
	public function test_get_audio() {

		$url = 'http://example.tld/audio_embed';
		$this->mock->set( 'audio_embed', $url );
		$expected = do_shortcode( sprintf( '[%1$s src="%2$s"]', 'audio', $url ) );
		$actual   = $this->mock->get_audio();
		$this->assertEquals( $expected, $actual );
	}

	/**
	 * Test the {@see LLMS_Trait_Audio_Video_Embed::get_embed()} method.
	 *
	 * @since 5.3.0
	 * @throws ReflectionException
	 */
	public function test_get_embed() {

		# Setup this test.
		$audio_url = 'http://example.tld/audio_embed';
		$this->mock->set( 'audio_embed', $audio_url );
		$video_url = 'http://example.tld/video_embed';
		$this->mock->set( 'video_embed', $video_url );
		$expected_audio = wp_audio_shortcode( array( 'src' => $audio_url ) );
		$expected_video = wp_video_shortcode( array( 'src' => $video_url ) );

		# Test all optional arguments.
		$actual = LLMS_Unit_Test_Util::call_method( $this->mock, 'get_embed' );
		$this->assertEquals( $expected_video, $actual );

		# Test optional $prop argument.
		$actual = LLMS_Unit_Test_Util::call_method( $this->mock, 'get_embed', array( 'type' => 'video' ) );
		$this->assertEquals( $expected_video, $actual );
		$actual = LLMS_Unit_Test_Util::call_method( $this->mock, 'get_embed', array( 'type' => 'audio' ) );
		$this->assertEquals( $expected_audio, $actual );

		# Test with all arguments.
		$actual = LLMS_Unit_Test_Util::call_method( $this->mock, 'get_embed', array(
			'type' => 'audio',
			'prop' => 'audio_embed',
		) );
		$this->assertEquals( $expected_audio, $actual );
		$actual = LLMS_Unit_Test_Util::call_method( $this->mock, 'get_embed', array(
			'type' => 'video',
			'prop' => 'video_embed',
		) );
		$this->assertEquals( $expected_video, $actual );
	}

	/**
	 * Test that `youtube.com/embed/` and `youtube-nocookie.com/embed/` URLs are embedded via the watch URL.
	 *
	 * @since 11.1.0
	 */
	public function test_get_embed_youtube_embed_urls() {

		$requested = array();
		$handler   = function ( $result, $url ) use ( &$requested ) {
			$requested[] = $url;
			return 0 === strpos( $url, 'https://www.youtube.com/watch' )
				? '<iframe src="https://www.youtube.com/embed/8S0FDjFBj8o?feature=oembed"></iframe>'
				: $result;
		};
		add_filter( 'pre_oembed_result', $handler, 10, 2 );

		// Privacy Enhanced Mode URL keeps the nocookie domain; `start` maps to `t`.
		$this->mock->set( 'video_embed', 'https://www.youtube-nocookie.com/embed/8S0FDjFBj8o?start=5' );
		$this->assertEquals( '<iframe src="https://www.youtube-nocookie.com/embed/8S0FDjFBj8o?feature=oembed"></iframe>', $this->mock->get_video() );
		$this->assertEquals( 'https://www.youtube.com/watch?v=8S0FDjFBj8o&t=5', end( $requested ) );

		// A youtube.com embed URL stays on youtube.com.
		$this->mock->set( 'video_embed', 'https://www.youtube.com/embed/8S0FDjFBj8o' );
		$this->assertEquals( '<iframe src="https://www.youtube.com/embed/8S0FDjFBj8o?feature=oembed"></iframe>', $this->mock->get_video() );
		$this->assertEquals( 'https://www.youtube.com/watch?v=8S0FDjFBj8o', end( $requested ) );

		remove_filter( 'pre_oembed_result', $handler, 10 );
	}

	/**
	 * Test that Bunny Stream URLs are embedded as a player iframe without an oEmbed request.
	 *
	 * @since [version]
	 */
	public function test_get_embed_bunny_stream_urls() {

		$requested = array();
		$handler   = function ( $result, $url ) use ( &$requested ) {
			$requested[] = $url;
			return $result;
		};
		add_filter( 'pre_oembed_result', $handler, 10, 2 );

		$guid  = 'acb95221-ad10-4d4e-94f9-271dfd7ea958';
		$attrs = 'loading="lazy" style="border:0;" allow="accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture;" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>';

		$this->mock->set( 'video_embed', "https://player.mediadelivery.net/embed/826615/{$guid}" );
		$this->assertEquals( "<iframe src=\"https://player.mediadelivery.net/embed/826615/{$guid}\" title=\"Mock Post with the Audio Video Embed Trait\" {$attrs}", $this->mock->get_video() );

		// A play page URL becomes an embed URL and keeps its player options; an uppercase GUID is lowercased.
		$this->mock->set( 'video_embed', 'https://player.mediadelivery.net/play/826615/' . strtoupper( $guid ) . '?t=30s&autoplay=false' );
		$this->assertEquals( "<iframe src=\"https://player.mediadelivery.net/embed/826615/{$guid}?t=30s&#038;autoplay=false\" title=\"Mock Post with the Audio Video Embed Trait\" {$attrs}", $this->mock->get_video() );

		// The legacy player host is kept, and a pasted token is dropped when there's no key to re-sign it.
		$this->mock->set( 'video_embed', "https://iframe.mediadelivery.net/embed/826615/{$guid}?token=abc&expires=1" );
		$this->assertEquals( "<iframe src=\"https://iframe.mediadelivery.net/embed/826615/{$guid}\" title=\"Mock Post with the Audio Video Embed Trait\" {$attrs}", $this->mock->get_video() );

		$this->assertEquals( array(), $requested );

		// Other URLs on the host still go through oEmbed.
		$this->mock->set( 'video_embed', 'https://player.mediadelivery.net/embed/826615/not-a-guid' );
		$this->mock->get_video();
		$this->assertEquals( array( 'https://player.mediadelivery.net/embed/826615/not-a-guid' ), $requested );

		remove_filter( 'pre_oembed_result', $handler, 10 );
	}

	/**
	 * Test that Bunny Stream embeds are signed with the saved token authentication key.
	 *
	 * @since [version]
	 */
	public function test_get_embed_bunny_stream_signed() {

		add_filter( 'llms_bunny_stream_disable_page_cache', '__return_false' );

		$guid = 'acb95221-ad10-4d4e-94f9-271dfd7ea958';
		$src  = function () {
			preg_match( '/src="([^"]+)"/', $this->mock->get_video(), $m );
			parse_str( (string) wp_parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $query );
			return array( strtok( html_entity_decode( $m[1] ), '?' ), $query );
		};

		// Without a key, a pasted token is dropped and the embed is unsigned.
		$this->mock->set( 'video_embed', "https://player.mediadelivery.net/embed/826615/{$guid}?autoplay=true&token=old&expires=1" );
		$this->assertEquals( array( 'autoplay' => 'true' ), $src()[1] );

		update_option( 'lifterlms_bunny_stream_token_key', 'secret-key' );
		update_option( 'lifterlms_bunny_stream_token_ttl', 600 );

		$before = time();
		list( $url, $query ) = $src();
		$this->assertEquals( "https://player.mediadelivery.net/embed/826615/{$guid}", $url );
		$this->assertEquals( array( 'autoplay', 'token', 'expires' ), array_keys( $query ) );
		$this->assertGreaterThanOrEqual( $before + 600, (int) $query['expires'] );
		$this->assertLessThanOrEqual( time() + 600, (int) $query['expires'] );
		$this->assertEquals( hash( 'sha256', 'secret-key' . $guid . $query['expires'] ), $query['token'] );

		// Only the configured library is signed.
		update_option( 'lifterlms_bunny_stream_library_id', '111' );
		$this->assertArrayNotHasKey( 'token', $src()[1] );
		update_option( 'lifterlms_bunny_stream_library_id', '826615' );
		$this->assertArrayHasKey( 'token', $src()[1] );

		// The filter can supply a key for another library.
		$filter = function ( $key, $library_id ) {
			return '222' === $library_id ? 'other-key' : $key;
		};
		add_filter( 'llms_bunny_stream_token_key', $filter, 10, 2 );
		$this->mock->set( 'video_embed', "https://player.mediadelivery.net/embed/222/{$guid}" );
		$query = $src()[1];
		$this->assertEquals( hash( 'sha256', 'other-key' . $guid . $query['expires'] ), $query['token'] );
		remove_filter( 'llms_bunny_stream_token_key', $filter, 10 );

		remove_filter( 'llms_bunny_stream_disable_page_cache', '__return_false' );
	}

	/**
	 * Test the {@see LLMS_Trait_Audio_Video_Embed::get_video()} method.
	 *
	 * @since 5.3.0
	 */
	public function test_get_video() {

		$url = 'http://example.tld/video_embed';
		$this->mock->set( 'video_embed', $url );
		$expected = do_shortcode( sprintf( '[%1$s src="%2$s"]', 'video', $url ) );
		$actual   = $this->mock->get_video();
		$this->assertEquals( $expected, $actual );
	}
}
