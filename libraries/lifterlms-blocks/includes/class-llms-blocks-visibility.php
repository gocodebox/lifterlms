<?php
/**
 * Manage block visibility options.
 *
 * @package LifterLMS_Blocks/Classes
 *
 * @since 1.0.0
 * @version 2.4.2
 */

defined( 'ABSPATH' ) || exit;

/**
 * LLMS_Blocks_Visibility class.
 *
 * @since 1.0.0
 * @since 1.6.0 Add logic for `logged_in` and `logged_out` block visibility options.
 *               Adjusted priority of `render_block` filter to 20.
 */
class LLMS_Blocks_Visibility {

	/**
	 * Posts whose excerpts are being retrieved, innermost last.
	 *
	 * A `null` entry marks an excerpt that must not be rebuilt.
	 *
	 * @since [version]
	 *
	 * @var array<WP_Post|null>
	 */
	private $excerpt_posts = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @since 1.6.0 Adjusted priority of `render_block` filter to 20.
	 * @since [version] Apply block visibility to automatically generated excerpts.
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'render_block', array( $this, 'maybe_filter_block' ), 20, 2 );
		add_filter( 'get_the_excerpt', array( $this, 'start_excerpt' ), 9, 2 );
		add_filter( 'wp_trim_excerpt', array( $this, 'maybe_filter_excerpt' ), 10, 2 );
		add_filter( 'get_the_excerpt', array( $this, 'end_excerpt' ), 11 );
	}

	/**
	 * Remember the post whose excerpt is being retrieved.
	 *
	 * @since [version]
	 *
	 * @param string           $excerpt The post excerpt.
	 * @param WP_Post|int|null $post    The post object.
	 * @return string The unmodified excerpt.
	 */
	public function start_excerpt( $excerpt, $post = null ) {
		$post                  = get_post( $post );
		$this->excerpt_posts[] = ( $post && false !== strpos( $post->post_content, 'llms_visibility' ) ) ? $post : null;
		return $excerpt;
	}

	/**
	 * Forget the post whose excerpt was retrieved.
	 *
	 * @since [version]
	 *
	 * @param string $excerpt The post excerpt.
	 * @return string The unmodified excerpt.
	 */
	public function end_excerpt( $excerpt ) {
		array_pop( $this->excerpt_posts );
		return $excerpt;
	}

	/**
	 * Rebuild an automatically generated excerpt without the blocks hidden from the current user.
	 *
	 * When WordPress generates an excerpt it renders the inner blocks of group and columns blocks
	 * on their own, so the `render_block` filter never sees visibility settings on those wrappers.
	 *
	 * @since [version]
	 *
	 * @param string $text        The trimmed excerpt.
	 * @param string $raw_excerpt The excerpt before it was trimmed, empty when it was generated from the content.
	 * @return string
	 */
	public function maybe_filter_excerpt( $text, $raw_excerpt ) {

		$post = end( $this->excerpt_posts );
		if ( ! $post || '' !== trim( (string) $raw_excerpt ) ) {
			return $text;
		}

		$filtered               = clone $post;
		$filtered->post_content = serialize_blocks( $this->remove_hidden_blocks( parse_blocks( $post->post_content ) ) );

		// Let the excerpt generated below through unchanged.
		$this->excerpt_posts[] = null;
		$text                  = wp_trim_excerpt( '', $filtered );
		array_pop( $this->excerpt_posts );

		return $text;

	}

	/**
	 * Remove blocks hidden from the current user, at any depth.
	 *
	 * @since [version]
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return array[]
	 */
	private function remove_hidden_blocks( $blocks ) {

		foreach ( $blocks as $i => $block ) {
			if ( ! empty( $block['attrs']['llms_visibility'] ) && '' === $this->maybe_filter_block( $block['innerHTML'], $block ) ) {
				// Keep an empty freeform block so the indexes of `innerContent` still match `innerBlocks`.
				$blocks[ $i ] = array(
					'blockName'    => null,
					'attrs'        => array(),
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				);
			} elseif ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = $this->remove_hidden_blocks( $block['innerBlocks'] );
			}
		}

		return $blocks;

	}

	/**
	 * Retrieve visibility attributes.
	 *
	 * Used when registering dynamic blocks via PHP.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function get_attributes() {
		return array(
			'llms_visibility'       => array(
				'default' => 'all',
				'type'    => 'string',
			),
			'llms_visibility_in'    => array(
				'default' => '',
				'type'    => 'string',
			),
			'llms_visibility_posts' => array(
				'default' => '[]',
				'type'    => 'string',
			),
		);
	}

	/**
	 * Determine whether a user is currently enrolled in any product of a post type.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $uid  WP_User ID.
	 * @param string $type Post type.
	 * @return int `1` when the user's latest status in a published product of the type is `enrolled`, otherwise `0`.
	 */
	private function get_enrollment_count_by_type( $uid, $type ) {

		$found   = 0;
		$student = llms_get_student( $uid );

		$type = str_replace( 'any_', '', $type );

		if ( 'course' === $type || 'membership' === $type ) {
			$args        = array(
				'limit'  => 1,
				'status' => 'enrolled',
			);
			$enrollments = $student->get_enrollments( $type, $args );
			if ( $enrollments['found'] ) {
				// The query can't order status rows recorded in the same second, so confirm with the status check used by the other settings.
				$args['limit'] = $enrollments['found'];
				$enrollments   = $student->get_enrollments( $type, $args );
				$found         = (int) llms_is_user_enrolled( $uid, $enrollments['results'], 'any' );
			}
		} elseif ( 'any' === $type ) {
			$found = $this->get_enrollment_count_by_type( $uid, 'course' );
			if ( ! $found ) {
				$found = $this->get_enrollment_count_by_type( $uid, 'membership' );
			}
		}

		return $found;

	}

	/**
	 * Parse post ids from block visibility in attributes.
	 *
	 * @since 1.0.0
	 *
	 * @param array $attrs Block attributes.
	 * @return array
	 */
	private function get_post_ids_from_block_attributes( $attrs ) {

		$ids = array();
		if ( 'this' === $attrs['llms_visibility_in'] ) {
			$ids[] = get_the_ID();
		} elseif ( ! empty( $attrs['llms_visibility_posts'] ) ) {
			$ids = wp_list_pluck( json_decode( $attrs['llms_visibility_posts'] ), 'id' );
		}

		return $ids;

	}

	/**
	 * Filter block output.
	 *
	 * @since 1.0.0
	 * @since 1.6.0 Add logic for `logged_in` and `logged_out` block visibility options.
	 * @since 2.0.0 Added a conditional prior to checking the block's visibility attributes.
	 * @since 2.4.2 Set the `user_login` field block's visibility to its default 'logged_out' if not set.
	 *
	 * @param string $content Block inner content.
	 * @param array  $block   Block data array.
	 * @return string
	 */
	public function maybe_filter_block( $content, $block ) {

		// Allow conditionally filtering the block based on external context.
		if ( ! $this->should_filter_block( $block ) ) {
			return $content;
		}

		// Set the `user_login` field block's visibility to its default 'logged_out' if not set.
		// The WordPress serializer `getCommentAttributes()` function removes the attribute before being
		// serialized into `post_content` if the attribute can have only one value and it's the default.
		if ( 'llms/form-field-user-login' === $block['blockName'] && empty( $block['attrs']['llms_visibility'] ) ) {
			$block['attrs']['llms_visibility'] = 'logged_out';
		}

		// No attributes or no llms visibility settings (visible to "all").
		if ( empty( $block['attrs'] ) || empty( $block['attrs']['llms_visibility'] ) ) {
			return $content;
		}

		$uid = get_current_user_id();

		// Show only to logged in users.
		if ( 'logged_in' === $block['attrs']['llms_visibility'] && ! $uid ) {

			$content = '';

			// Show only to logged out users.
		} elseif ( 'logged_out' === $block['attrs']['llms_visibility'] && $uid ) {
			$content = '';

			// Enrolled checks.
		} elseif ( 'enrolled' === $block['attrs']['llms_visibility'] && ! empty( $block['attrs']['llms_visibility_in'] ) ) {

			// Don't have to run any further checks if we don't have a user.
			if ( ! $uid ) {

				$content = '';

				// Checks for the "any" conditions.
			} elseif ( in_array( $block['attrs']['llms_visibility_in'], array( 'any', 'any_course', 'any_membership' ), true ) ) {

				$found = $this->get_enrollment_count_by_type( $uid, $block['attrs']['llms_visibility_in'] );
				if ( ! $found ) {
					$content = '';
				}

				// Checks for specifics.
			} elseif ( in_array( $block['attrs']['llms_visibility_in'], array( 'this', 'list_all', 'list_any' ), true ) ) {

				$relation = 'list_any' === $block['attrs']['llms_visibility_in'] ? 'any' : 'all'; // "this" becomes an "all" relationship
				if ( ! llms_is_user_enrolled( $uid, $this->get_post_ids_from_block_attributes( $block['attrs'] ), $relation ) ) {
					$content = '';
				}
			}

			// Not-Enrolled checks.
		} elseif ( 'not_enrolled' === $block['attrs']['llms_visibility'] && ! empty( $block['attrs']['llms_visibility_in'] ) ) {

			// Only need to check logged in users.
			if ( $uid ) {

				// Checks for the "any" conditions.
				if ( in_array( $block['attrs']['llms_visibility_in'], array( 'any', 'any_course', 'any_membership' ), true ) ) {

					$found = $this->get_enrollment_count_by_type( $uid, $block['attrs']['llms_visibility_in'] );
					if ( $found ) {
						$content = '';
					}

					// Checks for specifics.
				} elseif ( in_array( $block['attrs']['llms_visibility_in'], array( 'this', 'list_all', 'list_any' ), true ) ) {

					$relation = 'list_any' === $block['attrs']['llms_visibility_in'] ? 'any' : 'all'; // "this" becomes an "all" relationship
					if ( llms_is_user_enrolled( $uid, $this->get_post_ids_from_block_attributes( $block['attrs'] ), $relation ) ) {
						$content = '';
					}
				}
			}
		}

		/**
		 * Filters a blocks content after it has been run through visibility attribute filters
		 *
		 * @since 1.0.0
		 *
		 * @param string $content The HTML content for a block. May be an empty string if the block should be invisible to the current user.
		 * @param array  $block   Block data array.
		 */
		return apply_filters( 'llms_blocks_visibility_render_block', $content, $block );

	}

	/**
	 * Determine whether or not a block's rendering should be modified by block-level visibility settings
	 *
	 * This method does not determine whether or not the block will be rendered, it only determines whether
	 * or not we should check if it should be rendered.
	 *
	 * This method is primarily used to ensure that LifterLMS core dynamic blocks (pricing table, course syllabus, etc...)
	 * are *always* displayed to creators when editing content within the block editor. This parses data from a block-renderer
	 * WP Core API request.
	 *
	 * @since 2.0.0
	 * @since 2.3.1 Don't use deprecated `FILTER_SANITIZE_STRING`.
	 *
	 * @link https://developer.wordpress.org/rest-api/reference/rendered-blocks/
	 *
	 * @param array $block Block data array.
	 * @return boolean If `true`, block filters should be checked, other wise they will be skipped.
	 */
	private function should_filter_block( $block ) {

		// Always filter unless explicitly told not to.
		$should_filter = true;

		// Only skip filtering for the block that core's block renderer route was asked to render, not for other content rendered during the request.
		global $wp;
		if ( llms_is_rest() && llms_is_editor_block_rendering() && ! empty( $block['blockName'] ) && str_ends_with( untrailingslashit( $wp->query_vars['rest_route'] ), '/block-renderer/' . $block['blockName'] ) ) {

			$context = llms_filter_input( INPUT_GET, 'context' );
			$post_id = llms_filter_input( INPUT_GET, 'post_id', FILTER_SANITIZE_NUMBER_INT );

			// Always render blocks when a valid user is requesting the block in the edit context.
			if ( 'edit' === $context && $post_id && current_user_can( 'edit_post', $post_id ) ) {
				$should_filter = false;
			}
		}

		/**
		 * Filters whether or not a block's rendering should be modified by block-level visibility settings
		 *
		 * This filter does not determine whether or not the block will be rendered, it only determines whether
		 * or not we should check if it should be rendered.
		 *
		 * @since 2.0.0
		 *
		 * @param boolean $should_filter Whether or not to apply visibility filters.
		 * @param array   $block         Block data array.
		 */
		return apply_filters( 'llms_blocks_visibility_should_filter_block', $should_filter, $block );

	}

}

return new LLMS_Blocks_Visibility();
