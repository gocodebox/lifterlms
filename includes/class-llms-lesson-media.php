<?php
/**
 * Lesson featured media placement and rendering helpers
 *
 * @package LifterLMS/Classes
 *
 * @since [version]
 * @version [version]
 */

defined( 'ABSPATH' ) || exit;

/**
 * LLMS_Lesson_Media.
 *
 * Resolves where a lesson's featured video or audio should be displayed and
 * makes sure each medium is only rendered once per lesson page, regardless of
 * whether the media comes from the top, bottom or inline placement path.
 *
 * @since [version]
 */
class LLMS_Lesson_Media {

	/**
	 * Supported media types.
	 *
	 * @since [version]
	 * @var array
	 */
	private static $types = array( 'video', 'audio' );

	/**
	 * Media already rendered for the current content pass, keyed by lesson ID and type.
	 *
	 * @since [version]
	 * @var array
	 */
	private static $rendered = array();

	/**
	 * Reset the rendered media registry at the start of each `the_content` pass.
	 *
	 * The content can be filtered more than once per request (excerpts, SEO plugins).
	 * Each pass must be able to render its first inline occurrence.
	 *
	 * @since [version]
	 *
	 * @param string $content Post content.
	 * @return string Unmodified post content.
	 */
	public static function reset( $content = '' ) {
		self::$rendered = array();
		return $content;
	}

	/**
	 * Determine where a lesson's featured video or audio is displayed.
	 *
	 * A matching lesson block or shortcode in the content always wins ("inline").
	 * Otherwise the lesson setting is used, falling back to the parent course's
	 * setting, then to "top".
	 *
	 * @since [version]
	 *
	 * @param LLMS_Lesson $lesson Lesson object.
	 * @param string      $type   Media type, either "video" or "audio".
	 * @return string Either "top", "bottom", or "inline".
	 */
	public static function get_placement( $lesson, $type = 'video' ) {

		if ( ! self::is_valid_type( $type ) ) {
			return 'top';
		}

		$content = $lesson->get( 'content', true );
		if ( self::get_first_occurrence( $content, $type ) ) {
			$placement = 'inline';
		} else {
			$placement = $lesson->get( "{$type}_placement" );
			if ( ! in_array( $placement, array( 'top', 'bottom' ), true ) ) {
				$course    = $lesson->get_course();
				$placement = $course ? $course->get( "lesson_{$type}_placement" ) : '';
			}
			$placement = 'bottom' === $placement ? 'bottom' : 'top';
		}

		/**
		 * Filters where a lesson's featured video or audio is displayed.
		 *
		 * @since [version]
		 *
		 * @param string      $placement Placement: "top", "bottom", or "inline".
		 * @param string      $type      Media type, either "video" or "audio".
		 * @param LLMS_Lesson $lesson    Lesson object.
		 */
		return apply_filters( 'llms_lesson_media_placement', $placement, $type, $lesson );
	}

	/**
	 * Render a lesson's featured video or audio for a given placement if it hasn't been rendered yet.
	 *
	 * For inline placements only the first matching occurrence in source order
	 * renders. Blocks run through `do_blocks` before shortcodes run through
	 * `do_shortcode`, so the occurrence at execution time is not necessarily the
	 * first one in the source. The `$source` argument is used to enforce the
	 * source-order winner.
	 *
	 * @since [version]
	 *
	 * @param string $type      Media type, either "video" or "audio".
	 * @param string $placement Placement being rendered: "top", "bottom", or "inline".
	 * @param string $source    Source of an inline occurrence: "block" or "shortcode". Empty for other placements.
	 * @return void
	 */
	public static function render( $type, $placement, $source = '' ) {

		if ( ! self::is_valid_type( $type ) ) {
			return;
		}

		$lesson = llms_get_post( get_the_ID() );
		if ( ! $lesson instanceof LLMS_Lesson || ! self::can_view( $lesson ) || self::get_placement( $lesson, $type ) !== $placement ) {
			return;
		}

		if ( 'inline' === $placement ) {
			$first = self::get_first_occurrence( $lesson->get( 'content', true ), $type );
			if ( ! $first || ! in_array( $source, array( 'block', 'shortcode' ), true ) || $first['kind'] !== $source ) {
				return;
			}
		}

		$key = $type . '-' . $lesson->get( 'id' );
		if ( ! empty( self::$rendered[ $key ] ) ) {
			return;
		}
		self::$rendered[ $key ] = true;

		llms_get_template( "lesson/{$type}.php" );
	}

	/**
	 * Check whether the current user can view a lesson's featured media.
	 *
	 * Lesson media is part of the protected lesson content. In the editor it is
	 * needed to preview the lesson the user is editing, so editing access counts
	 * as access here. On the front end the general lesson access rules apply.
	 *
	 * @since [version]
	 *
	 * @param LLMS_Lesson $lesson Lesson object.
	 * @return bool
	 */
	public static function can_view( $lesson ) {

		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			// ServerSideRender requests are permission-checked by core against the query post_id.
			return true;
		}

		return ! llms_page_restricted( $lesson->get( 'id' ) )['is_restricted'];
	}

	/**
	 * Check whether the media type is supported.
	 *
	 * @since [version]
	 *
	 * @param string $type Media type.
	 * @return bool
	 */
	private static function is_valid_type( $type ) {
		return in_array( $type, self::$types, true );
	}

	/**
	 * Find the first lesson media block or shortcode occurrence in a piece of content.
	 *
	 * Reusable/synced patterns (`core/block`) are resolved recursively so that
	 * media placed inside a synced pattern is detected too.
	 *
	 * @since [version]
	 *
	 * @param string  $content Content to scan.
	 * @param string  $type    Media type, either "video" or "audio".
	 * @param integer $depth   Recursion depth used when resolving reusable blocks.
	 * @return array|false Occurrence with keys `kind` ("block" or "shortcode") and `offset`, or false if none found.
	 */
	private static function get_first_occurrence( $content, $type, $depth = 0 ) {

		if ( ! is_string( $content ) || '' === $content ) {
			return false;
		}

		$occurrences = array_merge(
			self::get_block_occurrences( $content, $type, $depth ),
			self::get_shortcode_occurrences( $content, $type )
		);

		if ( empty( $occurrences ) ) {
			return false;
		}

		usort(
			$occurrences,
			function ( $a, $b ) {
				return $a['offset'] <=> $b['offset'];
			}
		);

		return $occurrences[0];
	}

	/**
	 * Collect lesson media block occurrences in a piece of content.
	 *
	 * @since [version]
	 *
	 * @param string  $content Content to scan.
	 * @param string  $type    Media type, either "video" or "audio".
	 * @param integer $depth   Recursion depth used when resolving reusable blocks.
	 * @return array List of occurrences.
	 */
	private static function get_block_occurrences( $content, $type, $depth ) {

		$occurrences = array();

		$pattern = '/<!--\s+wp:llms\/lesson-' . preg_quote( $type, '/' ) . '(?=\s)/';
		if ( preg_match_all( $pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $match ) {
				$occurrences[] = array(
					'kind'   => 'block',
					'offset' => $match[1],
				);
			}
		}

		if ( $depth < 5 ) {
			$occurrences = array_merge( $occurrences, self::get_reusable_occurrences( $content, $type, $depth ) );
		}

		return $occurrences;
	}

	/**
	 * Resolve reusable/synced patterns and collect any lesson media they contain.
	 *
	 * Media inside a synced pattern is attributed to the position of the pattern
	 * itself, which reflects its document order relative to other content.
	 *
	 * @since [version]
	 *
	 * @param string  $content Content to scan.
	 * @param string  $type    Media type, either "video" or "audio".
	 * @param integer $depth   Recursion depth used when resolving reusable blocks.
	 * @return array List of occurrences.
	 */
	private static function get_reusable_occurrences( $content, $type, $depth ) {

		$occurrences = array();

		if ( false === strpos( $content, 'wp:block' ) ) {
			return $occurrences;
		}

		if ( ! preg_match_all( '/<!--\s+wp:block\s+(\{.*?\})\s*\/-->/s', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			return $occurrences;
		}

		foreach ( $matches[0] as $index => $match ) {
			$attrs = json_decode( $matches[1][ $index ][0], true );
			if ( empty( $attrs['ref'] ) ) {
				continue;
			}
			$pattern_post = get_post( absint( $attrs['ref'] ) );
			if ( ! $pattern_post || 'wp_block' !== $pattern_post->post_type || 'publish' !== $pattern_post->post_status || post_password_required( $pattern_post ) ) {
				continue;
			}
			$inner = self::get_first_occurrence( $pattern_post->post_content, $type, $depth + 1 );
			if ( $inner ) {
				$occurrences[] = array(
					'kind'   => $inner['kind'],
					'offset' => $match[1],
				);
			}
		}

		return $occurrences;
	}

	/**
	 * Collect lesson media shortcode occurrences in a piece of content.
	 *
	 * @since [version]
	 *
	 * @param string $content Content to scan.
	 * @param string $type    Media type, either "video" or "audio".
	 * @return array List of occurrences.
	 */
	private static function get_shortcode_occurrences( $content, $type ) {

		$occurrences = array();

		// Escaped shortcodes (e.g. [[lifterlms_lesson_video]]) render as plain
		// text. Blank them out so they don't select inline placement.
		$scan = preg_replace_callback(
			'/\[\[(?:' . preg_quote( "lifterlms_lesson_{$type}", '/' ) . ')(?:[^\]]|\](?!\]))*\]\]/',
			function ( $found ) {
				return str_repeat( ' ', strlen( $found[0] ) );
			},
			$content
		);
		if ( ! is_string( $scan ) ) {
			$scan = $content;
		}

		$pattern = '/\[lifterlms_lesson_' . preg_quote( $type, '/' ) . '(?=[\s\]\/])/';
		if ( preg_match_all( $pattern, $scan, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $match ) {
				$occurrences[] = array(
					'kind'   => 'shortcode',
					'offset' => $match[1],
				);
			}
		}

		return $occurrences;
	}
}
