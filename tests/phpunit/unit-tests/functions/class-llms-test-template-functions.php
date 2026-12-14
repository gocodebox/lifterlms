<?php
/**
 * Test template functions
 *
 * @package LifterLMS/Tests/Functions
 *
 * @group functions
 * @group template_functions
 *
 * @since 4.8.0
 * @version 7.5.0
 */
class LLMS_Test_Template_Functions extends LLMS_UnitTestCase {

	/**
	 * Test `lifterlms_template_single_reviews()` outputs the Write a Review content.
	 *
	 * @since 7.5.3
	 *
	 * @return void
	 */
	public function test_lifterlms_template_single_reviews() {
		global $post;

		// create student
		$student = $this->factory->student->create();
		wp_set_current_user( $student );

		$post = $this->factory->course->create();

		// enable reviews
		update_post_meta( $post, '_llms_reviews_enabled', 'yes' );

		// enroll the student, only enrolled students can write reviews
		llms_enroll_student( $student, $post );

		// run the template function
		ob_start();
		lifterlms_template_single_reviews();
		$output = ob_get_clean();

		$this->assertStringContainsString( __( 'Write a Review', 'lifterlms' ), $output );
	}

	/**
	 * Test bottom-placed lesson video renders after the content, and before the Lesson Progression block on block lessons.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lesson_media_bottom_placement() {

		$embed = function() {
			return '<iframe class="mock-video"></iframe>';
		};
		add_filter( 'pre_oembed_result', $embed );

		$classic = $this->factory->post->create( array( 'post_type' => 'lesson', 'post_content' => '<p>Classic body</p>' ) );
		$blocks  = $this->factory->post->create( array( 'post_type' => 'lesson', 'post_content' => "<!-- wp:paragraph --><p>Block body</p><!-- /wp:paragraph -->\n<!-- wp:llms/lesson-progression /-->" ) );
		foreach ( array( $classic, $blocks ) as $id ) {
			update_post_meta( $id, '_llms_video_embed', 'https://example.tld/video' );
			update_post_meta( $id, '_llms_video_placement', 'bottom' );
		}

		$this->go_to( get_permalink( $classic ) );
		the_post();
		$content = apply_filters( 'the_content', get_post( $classic )->post_content );
		$this->assertSame( 1, substr_count( $content, 'mock-video' ) );
		$this->assertGreaterThan( strpos( $content, 'Classic body' ), strpos( $content, 'mock-video' ) );

		// On block lessons the media goes in front of the Lesson Progression block.
		$this->go_to( get_permalink( $blocks ) );
		the_post();
		$content = apply_filters( 'the_content', get_post( $blocks )->post_content );
		$this->assertSame( 1, substr_count( $content, 'mock-video' ) );
		$this->assertGreaterThan( strpos( $content, 'Block body' ), strpos( $content, 'mock-video' ) );

		remove_filter( 'pre_oembed_result', $embed );
	}

	/**
	 * Test a top-placed lesson video renders before the content and only once.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lesson_media_top_placement() {

		$embed = function() {
			return '<iframe class="mock-video"></iframe>';
		};
		add_filter( 'pre_oembed_result', $embed );

		$lesson = $this->factory->post->create( array( 'post_type' => 'lesson', 'post_content' => '<p>Lesson body</p>' ) );
		update_post_meta( $lesson, '_llms_video_embed', 'https://example.tld/video' );

		$this->go_to( get_permalink( $lesson ) );
		the_post();

		$this->assertSame( 'top', llms_get_post( $lesson )->get_media_placement( 'video' ) );

		$output = apply_filters( 'the_content', get_post( $lesson )->post_content );

		$this->assertSame( 1, substr_count( $output, 'mock-video' ) );
		$this->assertLessThan( strpos( $output, 'Lesson body' ), strpos( $output, 'mock-video' ) );

		remove_filter( 'pre_oembed_result', $embed );
	}

	/**
	 * Test only the first inline video occurrence in source order renders.
	 *
	 * Blocks render before shortcodes, so the source order has to be tracked
	 * separately from the execution order.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lesson_media_inline_first_occurrence() {

		$embed = function() {
			return '<iframe class="mock-video"></iframe>';
		};
		add_filter( 'pre_oembed_result', $embed );

		$contents = array(
			'[lifterlms_lesson_video]<p>Between</p><!-- wp:llms/lesson-video /-->',
			'<!-- wp:llms/lesson-video /--><p>Between</p>[lifterlms_lesson_video]',
		);

		foreach ( $contents as $lesson_content ) {

			$lesson = $this->factory->post->create(
				array(
					'post_type'    => 'lesson',
					'post_content' => $lesson_content,
				)
			);
			update_post_meta( $lesson, '_llms_video_embed', 'https://example.tld/video' );

			$this->go_to( get_permalink( $lesson ) );
			the_post();

			$this->assertSame( 'inline', llms_get_post( $lesson )->get_media_placement( 'video' ) );

			$output = apply_filters( 'the_content', get_post( $lesson )->post_content );

			$this->assertSame( 1, substr_count( $output, 'mock-video' ) );
			$this->assertLessThan( strpos( $output, 'Between' ), strpos( $output, 'mock-video' ) );
		}

		remove_filter( 'pre_oembed_result', $embed );
	}

	/**
	 * Test multiple inline occurrences only render the featured video once.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lesson_media_inline_renders_once() {

		$embed = function() {
			return '<iframe class="mock-video"></iframe>';
		};
		add_filter( 'pre_oembed_result', $embed );

		$lesson = $this->factory->post->create(
			array(
				'post_type'    => 'lesson',
				'post_content' => '[lifterlms_lesson_video]<p>A</p>[lifterlms_lesson_video]',
			)
		);
		update_post_meta( $lesson, '_llms_video_embed', 'https://example.tld/video' );

		$this->go_to( get_permalink( $lesson ) );
		the_post();

		$output = apply_filters( 'the_content', get_post( $lesson )->post_content );
		$this->assertSame( 1, substr_count( $output, 'mock-video' ) );

		remove_filter( 'pre_oembed_result', $embed );
	}

	/**
	 * Test lesson media placed in a synced pattern is detected and rendered inline once.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lesson_media_in_synced_pattern() {

		$embed = function() {
			return '<iframe class="mock-video"></iframe>';
		};
		add_filter( 'pre_oembed_result', $embed );

		$pattern = $this->factory->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:llms/lesson-video /-->',
			)
		);
		$lesson  = $this->factory->post->create(
			array(
				'post_type'    => 'lesson',
				'post_content' => sprintf( '<!-- wp:block {"ref":%d} /--><p>After pattern</p>', $pattern ),
			)
		);
		update_post_meta( $lesson, '_llms_video_embed', 'https://example.tld/video' );

		$this->assertSame( 'inline', llms_get_post( $lesson )->get_media_placement( 'video' ) );

		$this->go_to( get_permalink( $lesson ) );
		the_post();

		$output = apply_filters( 'the_content', get_post( $lesson )->post_content );

		$this->assertSame( 1, substr_count( $output, 'mock-video' ) );
		$this->assertLessThan( strpos( $output, 'After pattern' ), strpos( $output, 'mock-video' ) );

		remove_filter( 'pre_oembed_result', $embed );
	}

	/**
	 * Test escaped and self-closing shortcode forms in placement detection.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lesson_media_shortcode_forms() {

		$embed = function() {
			return '<iframe class="mock-video"></iframe>';
		};
		add_filter( 'pre_oembed_result', $embed );

		// Escaped shortcode renders as text, so the top placement still applies.
		$escaped = $this->factory->post->create(
			array(
				'post_type'    => 'lesson',
				'post_content' => '<p>Body</p>[[lifterlms_lesson_video]]',
			)
		);
		update_post_meta( $escaped, '_llms_video_embed', 'https://example.tld/video' );

		$this->assertSame( 'top', llms_get_post( $escaped )->get_media_placement( 'video' ) );

		$this->go_to( get_permalink( $escaped ) );
		the_post();
		$output = apply_filters( 'the_content', get_post( $escaped )->post_content );
		$this->assertSame( 1, substr_count( $output, 'mock-video' ) );
		$this->assertLessThan( strpos( $output, 'Body' ), strpos( $output, 'mock-video' ) );

		// Self-closing form without whitespace is an inline occurrence.
		$self_closing = $this->factory->post->create(
			array(
				'post_type'    => 'lesson',
				'post_content' => '<p>Body</p>[lifterlms_lesson_video/]',
			)
		);
		update_post_meta( $self_closing, '_llms_video_embed', 'https://example.tld/video' );

		$this->assertSame( 'inline', llms_get_post( $self_closing )->get_media_placement( 'video' ) );

		$this->go_to( get_permalink( $self_closing ) );
		the_post();
		$output = apply_filters( 'the_content', get_post( $self_closing )->post_content );
		$this->assertSame( 1, substr_count( $output, 'mock-video' ) );
		$this->assertGreaterThan( strpos( $output, 'Body' ), strpos( $output, 'mock-video' ) );

		remove_filter( 'pre_oembed_result', $embed );
	}

	/**
	 * Test a trashed synced pattern does not trigger inline placement.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lesson_media_in_trashed_pattern() {

		$pattern = $this->factory->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:llms/lesson-video /-->',
			)
		);
		wp_trash_post( $pattern );

		$lesson = $this->factory->post->create(
			array(
				'post_type'    => 'lesson',
				'post_content' => sprintf( '<!-- wp:block {"ref":%d} /--><p>Body</p>', $pattern ),
			)
		);
		update_post_meta( $lesson, '_llms_video_embed', 'https://example.tld/video' );

		$this->assertSame( 'top', llms_get_post( $lesson )->get_media_placement( 'video' ) );
	}

	/**
	 * Test restricted visitors do not receive featured media.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lesson_media_hidden_when_restricted() {

		$embed = function() {
			return '<iframe class="mock-video"></iframe>';
		};
		add_filter( 'pre_oembed_result', $embed );

		$course = $this->factory->course->create_and_get( array( 'sections' => 1, 'lessons' => 1, 'quizzes' => 0 ) );
		$lesson = $course->get_lessons( 'ids' )[0];
		wp_update_post(
			array(
				'ID'           => $lesson,
				'post_content' => '<p>Lesson body</p>',
			)
		);
		update_post_meta( $lesson, '_llms_video_embed', 'https://example.tld/video' );

		wp_set_current_user( 0 );

		$this->go_to( get_permalink( $lesson ) );
		the_post();

		$this->assertFalse( LLMS_Lesson_Media::can_view( llms_get_post( $lesson ) ) );

		$output = apply_filters( 'the_content', get_post( $lesson )->post_content );
		$this->assertStringNotContainsString( 'mock-video', $output );

		remove_filter( 'pre_oembed_result', $embed );
	}
}
