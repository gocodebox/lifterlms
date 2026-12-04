<?php
/**
 * Template loader
 *
 * @package LifterLMS/Classes
 *
 * @since 1.0.0
 * @version 7.7.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Template loader class.
 *
 * @since 1.0.0
 * @since 3.20.0 Unknown.
 * @since 3.37.2 Notices are printed on sales pages too.
 * @since 3.37.10 Notices are printed on pages configured as a membership restriction redirect page.
 * @since 3.41.1 Fixed content membership restricted post's content not restricted in REST requests.
 * @since 4.0.0 Don't pass objects by reference because it's unnecessary.
 * @since 11.0.0 Restrict the content of posts listed on search results, archives, and in query loops.
 */
class LLMS_Template_Loader {

	/**
	 * Whether each Latest Posts block being rendered leaves restricted posts out, innermost last.
	 *
	 * @since [version]
	 *
	 * @var bool[]
	 */
	private $latest_posts_stack = array();

	/**
	 * WP_Post ID and restriction message of the restricted queried post of a singular request.
	 *
	 * @since 11.1.2
	 *
	 * @var array|null
	 */
	private $restricted_queried_post = null;

	/**
	 * Restriction messages of the restricted posts set up during a REST request, keyed by WP_Post ID.
	 *
	 * @since 11.1.2
	 *
	 * @var string[]
	 */
	private $restricted_rest_items = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @since 3.20.0 Unknown.
	 * @since 3.41.1 Predispose posts content restriction in REST requests.
	 * @since 5.8.0 Handle block templates loading.
	 * @since 6.2.0 Added 'llms_template_loader_priority' filter.
	 * @since 6.4.0 Reverted back the priority of the `$this->template_loader()` callback
	 *              (`template_include` hook's callback) from 100 to 10.
	 * @since 11.0.0 Predispose content restriction of listed posts.
	 */
	public function __construct() {

		// Template loading for FSE themes.
		add_action( 'template_redirect', array( $this, 'hook_block_template_loader' ) );

		/**
		* Filters the template loading priority.
		*
		* Callback for the WP core filter `template_include`.
		*
		* @since 6.2.0
		*
		* @param int $priority The filter callback priority.
		*/
		$template_loader_cb_priority = apply_filters( 'llms_template_loader_priority', 10 );
		/**
		 * Do template loading.
		 *
		 * The default priority is 10, so to allow theme builders, like Divi and Elementor (Pro),
		 * to override our templates (except single content restricted).
		 * see https://github.com/gocodebox/lifterlms/issues/2111
		 */
		add_filter( 'template_include', array( $this, 'template_loader' ), $template_loader_cb_priority );

		add_action( 'rest_api_init', array( $this, 'maybe_prepare_post_content_restriction' ) );

		// Feeds (RSS/Atom) bypass `template_include` and never fire `rest_api_init`, so gate them separately.
		add_action( 'template_redirect', array( $this, 'maybe_prepare_feed_content_restriction' ) );

		// Posts listed on search results, archives, and in query loops are not covered by the single template.
		add_action( 'template_redirect', array( $this, 'maybe_prepare_listed_content_restriction' ) );

		// The Latest Posts block reads the stored content of each post without applying `the_content`.
		add_filter( 'render_block_data', array( $this, 'maybe_start_latest_posts_restriction' ) );
		add_filter( 'render_block_core/latest-posts', array( $this, 'end_latest_posts_restriction' ) );

		// Restriction actions for each kind of restriction.
		$reasons = apply_filters(
			'llms_restriction_reasons',
			array(
				'course_prerequisite',
				'course_track_prerequisite',
				'course_time_period',
				'course_unavailable',
				'enrollment_lesson',
				'lesson_drip',
				'lesson_prerequisite',
				'membership',
				'sitewide_membership',
				'quiz',
			)
		);

		foreach ( $reasons as $reason ) {
			add_action( 'llms_content_restricted_by_' . $reason, array( $this, 'restricted_by_' . $reason ), 10, 1 );
		}

		add_action( 'wp', array( $this, 'maybe_redirect_to_sales_page' ) );
	}

	/**
	 * Add a notice and/or redirect during restriction actions.
	 *
	 * @since 3.0.0
	 * @since 7.4.0 Added `nocache_headers()` to prevent caching of redirects.
	 *
	 * @param string $msg      Notice message to display.
	 * @param string $redirect Optional. Url to redirect to after setting a notice. Default empty string.
	 * @param string $msg_type Optional. Type of message to display [notice|success|error|debug]. Default 'notice'.
	 * @return void
	 */
	private function handle_restriction( $msg = '', $redirect = '', $msg_type = 'notice' ) {

		if ( $msg ) {
			llms_add_notice( do_shortcode( $msg ), $msg_type );
		}

		if ( $redirect ) {
			nocache_headers();
			wp_safe_redirect( $redirect );
			exit;
		}
	}

	/**
	 * Handle sales page redirects for courses & memberships
	 *
	 * @since 3.20.0
	 * @since 3.37.2 Flag to print notices, if there are, when landing on the redirected sales page.
	 *
	 * @return void
	 */
	public function maybe_redirect_to_sales_page() {

		// Only proceed for courses and memberships.
		if ( ! in_array( get_post_type(), array( 'course', 'llms_membership' ), true ) ) {
			return;
		}

		$page_restricted = llms_page_restricted( get_the_id() );

		// Only proceed if the page isn't restricted.
		if ( ! $page_restricted['is_restricted'] ) {
			return;
		}

		/** @var LLMS_Trait_Sales_Page $post */
		$post = llms_get_post( get_the_ID() );

		if ( ! $post->has_sales_page_redirect() ) {
			return;
		}

		llms_redirect_and_exit(
			llms_notice_count() ?
				add_query_arg(
					array(
						'llms_print_notices' => 1,
					),
					$post->get_sales_page_url()
				) : $post->get_sales_page_url(),
			array(
				'safe' => false,
			)
		);
	}

	/**
	 * Handle redirects and messages when a user attempts to access an item
	 * restricted by a course track prerequisite.
	 *
	 * Redirect to parent course and display message.
	 * If course do nothing.
	 *
	 * @since 3.7.3
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_course_track_prerequisite( $info ) {

		if ( 'course' === get_post_type( $info['content_id'] ) ) {
			return;
		}

		$msg      = llms_get_restriction_message( $info );
		$course   = llms_get_post_parent_course( $info['content_id'] );
		$redirect = get_permalink( $course->get( 'id' ) );
		$this->handle_restriction(
			apply_filters( 'llms_restricted_by_course_track_prerequisite_message', $msg, $info ),
			apply_filters( 'llms_restricted_by_course_track_prerequisite_redirect', $redirect, $info ),
			'error'
		);
	}

	/**
	 * Handle redirects and messages when a user attempts to access an item
	 * restricted by a course prerequisite.
	 *
	 * Redirect to parent course and display message.
	 * If course do nothing.
	 *
	 * @since 3.7.3
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_course_prerequisite( $info ) {

		if ( 'course' === get_post_type( $info['content_id'] ) ) {
			return;
		}

		$msg      = llms_get_restriction_message( $info );
		$course   = llms_get_post_parent_course( $info['content_id'] );
		$redirect = get_permalink( $course->get( 'id' ) );
		$this->handle_restriction(
			apply_filters( 'llms_restricted_by_course_prerequisite_message', $msg, $info ),
			apply_filters( 'llms_restricted_by_course_prerequisite_redirect', $redirect, $info ),
			'error'
		);
	}

	/**
	 * Handle redirects and messages when a course or associated quiz or lesson has time period
	 * date restrictions placed upon it.
	 *
	 * Quizzes & Lessons redirect to the parent course.
	 * Courses display a notice until the course opens and an error once the course closes.
	 *
	 * @since 3.0.0
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_course_time_period( $info ) {

		$post_type = get_post_type( $info['content_id'] );

		// If this restriction occurs when attempting to view a lesson,
		// redirect the user to the course, course restriction will handle display of the
		// message once we get there.
		// This prevents duplicate messages from being displayed.
		if ( 'lesson' === $post_type || 'llms_quiz' === $post_type ) {
			$msg      = '';
			$redirect = get_permalink( $info['restriction_id'] );
		}

		if ( ! $msg && ! $redirect ) {
			return;
		}

		// Handle the restriction action & allow developers to filter the results.
		$this->handle_restriction(
			apply_filters( 'llms_restricted_by_course_time_period_message', $msg, $info ),
			apply_filters( 'llms_restricted_by_course_time_period_redirect', $redirect, $info ),
			'notice'
		);
	}

	/**
	 * Handle messages when a user attempts to access a lesson or quiz of a course they can't view,
	 * such as a draft, private, or trashed course.
	 *
	 * Displays a message without redirecting, since the course itself can't be viewed.
	 *
	 * @since 11.1.0
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_course_unavailable( $info ) {

		$this->handle_restriction( llms_get_restriction_message( $info ), '', 'error' );
	}

	/**
	 * Handle redirects and messages when a user attempts to access a lesson
	 * for a course they're not enrolled in.
	 *
	 * Redirect to parent course and display message.
	 *
	 * @since 3.0.0
	 * @since 3.2.4 Moved message generation to `llms_get_restriction_message()`
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_enrollment_lesson( $info ) {

		$msg      = llms_get_restriction_message( $info );
		$redirect = get_permalink( $info['restriction_id'] );

		$this->handle_restriction(
			apply_filters( 'llms_restricted_by_enrollment_lesson_message', $msg, $info ),
			apply_filters( 'llms_restricted_by_enrollment_lesson_redirect', $redirect, $info ),
			'error'
		);
	}

	/**
	 * Handle redirects and messages when a user attempts to access a lesson
	 * for that is restricted by lesson drip settings.
	 *
	 * Redirect to parent course and display message.
	 *
	 * @since 3.0.0
	 * @since 3.2.4 Moved message generation to `llms_get_restriction_message()`
	 * @since 5.7.0 Replaced the call to the deprecated `LLMS_Lesson::get_parent_course()` method with `LLMS_Lesson::get( 'parent_course' )`.
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_lesson_drip( $info ) {

		$lesson = new LLMS_Lesson( $info['restriction_id'] );

		$msg      = llms_get_restriction_message( $info );
		$redirect = get_permalink( $lesson->get( 'parent_course' ) );

		$this->handle_restriction(
			apply_filters( 'llms_restricted_by_lesson_drip_message', $msg, $info ),
			apply_filters( 'llms_restricted_by_lesson_drip_redirect', $redirect, $info ),
			'error'
		);
	}

	/**
	 * Handle redirects and messages when a user attempts to access a lesson
	 * for that is restricted by prerequisite lesson.
	 *
	 * Redirect to parent course and display message.
	 *
	 * @since 3.0.0
	 * @since 3.2.4 Moved message generation to `llms_get_restriction_message()`
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_lesson_prerequisite( $info ) {

		$msg      = llms_get_restriction_message( $info );
		$redirect = get_permalink( $info['restriction_id'] );
		$this->handle_restriction(
			apply_filters( 'llms_restricted_by_lesson_prerequisite_message', $msg, $info ),
			apply_filters( 'llms_restricted_by_lesson_prerequisite_redirect', $redirect, $info ),
			'error'
		);
	}

	/**
	 * Handle content restricted to a membership.
	 *
	 * Parses and obeys Membership "Restriction Behavior" settings.
	 *
	 * @since 3.0.0
	 * @since 3.37.10 Added Flag to print notices when landing on the redirected page.
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_membership( $info ) {

		$membership_id = $info['restriction_id'];

		// Do nothing if we don't have a membership id.
		if ( ! empty( $membership_id ) && is_numeric( $membership_id ) ) {

			// Instantiate the membership.
			$membership = new LLMS_Membership( $membership_id );

			$msg      = '';
			$redirect = '';

			if ( 'yes' === $membership->get( 'restriction_add_notice' ) ) {

				$msg = $membership->get( 'restriction_notice' );

			}

			// Get the redirect based on the redirect type (if set).
			switch ( $membership->get( 'restriction_redirect_type' ) ) {

				case 'custom':
					$redirect = $membership->get( 'redirect_custom_url' );
					break;

				case 'membership':
					$redirect = get_permalink( $membership->get( 'id' ) );
					break;

				case 'page':
					$redirect = get_permalink( $membership->get( 'redirect_page_id' ) );
					// Make sure to print notices in wp pages.
					$redirect = empty( $msg ) ? $redirect : add_query_arg(
						array(
							'llms_print_notices' => 1,
						),
						$redirect
					);
					break;

			}

			// Handle the restriction action & allow developers to filter the results.
			$this->handle_restriction(
				apply_filters( 'llms_restricted_by_membership_message', $msg, $info ),
				apply_filters( 'llms_restricted_by_membership_redirect', $redirect, $info )
			);

		}
	}

	/**
	 * Handle attempts to access quizzes.
	 *
	 * @since 3.1.6
	 * @since 3.16.1 Unknown.
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_quiz( $info ) {

		$msg      = '';
		$redirect = '';

		if ( get_current_user_id() ) {

			$msg  = __( 'You must be enrolled in the course to access this quiz.', 'lifterlms' );
			$quiz = llms_get_post( $info['restriction_id'] );
			if ( $quiz ) {
				$course = $quiz->get_course();
				if ( $course ) {
					$redirect = get_permalink( $course->get( 'id' ) );
				}
			}
		} else {

			$msg      = __( 'You must be logged in to take quizzes.', 'lifterlms' );
			$redirect = llms_person_my_courses_url();

		}

		$this->handle_restriction(
			apply_filters( 'llms_restricted_by_membership_message', $msg, $info ),
			apply_filters( 'llms_restricted_by_membership_redirect', $redirect, $info ),
			'error'
		);
	}

	/**
	 * Handle content restricted to a membership
	 *
	 * Parses and obeys Membership "Restriction Behavior" settings.
	 *
	 * @since 3.0.0
	 *
	 * @param array $info Array of restriction info from `llms_page_restricted()`.
	 * @return void
	 */
	public function restricted_by_sitewide_membership( $info ) {
		$this->restricted_by_membership( $info );
	}

	/**
	 * Hooks the callback to load FSE block templates.
	 *
	 * @since 5.8.0
	 *
	 * @return void
	 */
	public function hook_block_template_loader() {
		add_filter( 'pre_get_block_templates', array( $this, 'block_template_loader' ), 99, 3 );
	}

	/**
	 * Filter blocks templates.
	 *
	 * @since 5.8.0
	 * @since 6.0.0 Remove LifterLMS 6.0 version check about the certificate template.
	 *              Use `llms_is_block_theme()` in favor of `wp_is_block_theme()`.
	 *
	 * @param WP_Block_Template[] $result        Array of found block templates.
	 * @param array               $query {
	 *     Optional. Arguments to retrieve templates.
	 *
	 *     @type array  $slug__in List of slugs to include.
	 *     @type int    $wp_id Post ID of customized template.
	 * }
	 * @param array               $template_type wp_template or wp_template_part.
	 * @return array Templates.
	 */
	public function block_template_loader( $result, $query, $template_type ) {

		// Bail if it's not a block theme, or is being retrieved a non wp_template file.
		if ( ! llms_is_block_theme() || 'wp_template' !== $template_type ) {
			return $result;
		}

		$template_name = $this->get_maybe_forced_template();

		/**
		 * Since LifterLMS 6.0.0 certificates have their own PHP template that do no depend on the theme.
		 * This means that we can use the PHP template loaded in the method `LLMS_Template_Loader::template_loader()` below.
		 */
		$template_name = is_singular( array( 'llms_certificate', 'llms_my_certificate' ) ) ? '' : $template_name;

		// Focus mode always uses the PHP template (not the block template) for a stable, non-editable layout.
		if ( 'single-lesson-focus' === $template_name ) {
			return $result;
		}

		/**
		 * Filters the block template to be loded forced.
		 *
		 * @since 5.8.0
		 *
		 * @param string $template_slug The template slug to be force loaded.
		 * @param string $template      The name of template to be force loaded.
		 */
		$template_slug = apply_filters( 'llms_forced_block_template_slug', $template_name ? LLMS_Block_Templates::LLMS_BLOCK_TEMPLATES_PREFIX . $template_name : '', $template_name );

		if ( empty( $template_slug ) ) {
			return $result;
		}

		// Prevent template_loader to load a php template.
		add_filter( 'llms_force_php_template_loading', '__return_false' );

		return llms()->block_templates()->add_llms_block_templates(
			array(),
			array( 'slug__in' => array( $template_slug ) )
		);
	}

	/**
	 * Check if content should be restricted and include overrides where appropriate.
	 *
	 * Triggers actions based on content restrictions.
	 *
	 * @since 1.0.0
	 * @since 3.16.11 Unknown.
	 * @since 3.37.2 Make sure to print notices on sales page redirect.
	 * @since 4.10.1 Refactor to reduce code duplication and replace usage of `llms_shop` with `courses` for catalog check.
	 * @since 5.8.0 Refactor: moved the template guessing in a specific method.
	 * @since 6.4.0 Defer single content restricted template loading.
	 *
	 * @param string $template The template to load.
	 * @return string
	 */
	public function template_loader( $template ) {

		$page_restricted = llms_page_restricted( get_the_ID() );

		$this->maybe_print_notices_on_sales_page_redirect();

		if ( $page_restricted['is_restricted'] ) {
			/**
			 * Generic action triggered when content is restricted.
			 *
			 * @since Unknown
			 *
			 * @see llms_content_restricted_by_{$page_restricted['reason']} A specific hook triggered by a specific restriction reason.
			 *
			 * @param array $page_restricted Restriction information from `llms_page_restricted()`.
			 */
			do_action( 'lifterlms_content_restricted', $page_restricted );

			/**
			 * Action triggered when content is restricted for the specified reason.
			 *
			 * The dynamic portion of this hook, `{$page_restricted['reason']}` refers to the restriction reason
			 * code generated by `llms_page_restricted()`.
			 *
			 * @since Unknown
			 *
			 * @see llms_content_restricted A generic hook triggered at the same time.
			 *
			 * @param array $page_restricted Restriction information from `llms_page_restricted()`.
			 */
			do_action( "llms_content_restricted_by_{$page_restricted['reason']}", $page_restricted );

			if ( is_home() && 'sitewide_membership' === $page_restricted['reason'] ) {
				// Prints notices on the blog page when there's not redirects setup.
				add_action( 'loop_start', 'llms_print_notices', 5 );
			}
		}

		if ( $page_restricted['is_restricted'] ) {
			$this->maybe_restrict_queried_post_summary();
		}

		$forced_template = $this->maybe_force_php_template( $template );

		/**
		 * When restricting single content use a lower priority so to always override
		 * theme builders like Divi and Elementor (Pro).
		 * see https://github.com/gocodebox/lifterlms/issues/2063.
		 */
		if ( llms_template_file_path( 'single-no-access.php' ) === $forced_template ) {

			/**
			 * Filters the template loading priority for single restricted content.
			 *
			 * @since 6.4.0
			 *
			 * @param int $priority The filter callback priority.
			 */
			$template_loader_restricted_cb_priority = apply_filters( 'llms_template_loader_restricted_priority', 100 );
			add_filter( 'template_include', array( $this, 'maybe_force_php_template' ), $template_loader_restricted_cb_priority );

		} else {
			$template = $forced_template;
		}

		return $template;
	}

	/**
	 * Replace the content and excerpt of a restricted queried post with its restriction message.
	 *
	 * The template shows the restriction notice instead of the post, but themes and SEO plugins print a
	 * description of the queried post in the page head, built from its excerpt or content (such as the
	 * `og:description` meta tag of Yoast SEO and Avada), and page builders may render its content in the
	 * template's layout (such as an Avada Builder layout's Content element). Those read the queried post
	 * object or `get_the_excerpt()`, so both are replaced. Posts are checked as when they're listed (see
	 * `get_listed_post_restriction()`), so the public content of courses and memberships is kept.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	private function maybe_restrict_queried_post_summary() {

		$post = get_queried_object();
		if ( ! is_singular() || ! $post instanceof WP_Post ) {
			return;
		}

		$restriction = $this->get_listed_post_restriction( $post->ID );
		if ( ! $restriction ) {
			return;
		}

		$message                       = $this->get_content_restriction_message( $restriction );
		$this->restricted_queried_post = array( $post->ID, $message );

		$post->post_content = $message;
		$post->post_excerpt = $message;

		add_filter( 'get_the_excerpt', array( $this, 'maybe_restrict_queried_post_excerpt' ), 9999, 2 );
	}

	/**
	 * Replace the excerpt of a restricted queried post with its restriction message.
	 *
	 * See `maybe_restrict_queried_post_summary()`.
	 *
	 * @since 11.1.2
	 *
	 * @param string  $excerpt Post excerpt.
	 * @param WP_Post $post    Post object.
	 * @return string
	 */
	public function maybe_restrict_queried_post_excerpt( $excerpt, $post ) {

		if ( $this->restricted_queried_post && $post instanceof WP_Post && $post->ID === $this->restricted_queried_post[0] ) {
			return $this->restricted_queried_post[1];
		}

		return $excerpt;
	}

	/**
	 * Force the PHP template to be loaded.
	 *
	 * @since 6.4.0
	 *
	 * @param string $template The original template to load.
	 * @return string
	 */
	public function maybe_force_php_template( $template ) {

		/**
		 * Filters whether or not forcing a LifterLMS php template to be loaded.
		 *
		 * @since 5.8.0
		 *
		 * @param bool $force Whether or not forcing a LifterLMS PHP template to be loaded.
		 */
		$forced_template = apply_filters( 'llms_force_php_template_loading', true ) ? $this->get_maybe_forced_template() : false;
		return $forced_template ? llms_template_file_path( "{$forced_template}.php" ) : $template;
	}

	/**
	 * Retrieve the hierarchical template to be loaded.
	 *
	 * @since 5.8.0
	 *
	 * @return null|string
	 */
	private function get_maybe_forced_template() {

		$page_restricted = llms_page_restricted( get_the_ID() );
		$template        = null;

		if ( $page_restricted['is_restricted'] ) {

			// Blog should bypass checks, except when sitewide restrictions are enabled.
			if ( ( is_home() && 'sitewide_membership' === $page_restricted['reason'] ) ||
					// Course and membership content restrictions are handled by conditional elements in the editor.
					( in_array( get_post_type(), array( 'course', 'llms_membership' ), true ) ) ) {
				return;
			}

			// Content is restricted.
			$template = 'single-no-access';

		} elseif ( is_post_type_archive( 'course' ) || is_page( llms_get_page_id( 'courses' ) ) ) {

			$template = 'archive-course';

		} elseif ( is_post_type_archive( 'llms_membership' ) || is_page( llms_get_page_id( 'memberships' ) ) ) {

			$template = 'archive-llms_membership';

		} elseif ( is_tax( array( 'course_cat', 'course_tag', 'course_difficulty', 'course_track', 'membership_tag', 'membership_cat' ) ) ) {

			global $wp_query;
			$obj      = $wp_query->get_queried_object();
			$template = 'taxonomy-' . $obj->taxonomy;

		} elseif ( is_singular( array( 'llms_certificate', 'llms_my_certificate' ) ) ) {

			$template = 'single-certificate';

		} elseif ( is_singular( apply_filters( 'llms_focus_mode_post_types', array( 'lesson', 'llms_quiz' ) ) ) && llms_is_focus_mode_enabled( get_the_ID() ) ) {

			$template = 'single-lesson-focus';

		}

		/**
		 * Filters the template to be loded forced.
		 *
		 * @since 5.8.0
		 *
		 * @param string $template The template slug to be loaded forced.
		 */
		return apply_filters( 'llms_forced_template', $template );
	}

	/**
	 * Maybe print notices after redirection.
	 *
	 * @since 3.37.2
	 *
	 * @return void
	 */
	private function maybe_print_notices_on_sales_page_redirect() {

		if ( llms_filter_input( INPUT_GET, 'llms_print_notices' ) ) {
			// Prints notices on the page at loop start.
			add_action( 'loop_start', 'llms_print_notices', 5 );
		}
	}

	/**
	 * Maybe restrict the post content in REST requets
	 *
	 * @since 3.41.1
	 *
	 * @return void
	 */
	public function maybe_prepare_post_content_restriction() {
		// Fired on `setup_postdata()` see `WP_REST_Posts_Controller::prepare_item_for_response()`.
		add_action( 'the_post', array( $this, 'maybe_restrict_post_content' ), 9999, 2 );

		/*
		 * REST requests never fire `template_redirect`, so restrict the content of posts listed inside the content
		 * of a REST response item, such as lessons listed by a Query Loop block. `rest_api_init` also fires when
		 * the block editor preloads REST responses in the admin.
		 */
		if ( llms_is_rest() ) {
			$this->maybe_prepare_listed_content_restriction();
		}
	}

	/**
	 * Maybe restrict the post content in the REST loop
	 *
	 * @since 3.41.1
	 * @since 4.0.0 Don't pass by reference because it's unnecessary.
	 * @since 4.10.1 Fixed incorrect position of `true` in `in_array()`.
	 * @since 11.1.0 Apply content restriction to LifterLMS post types on non-LifterLMS REST routes and skip it for users who can edit the post.
	 *
	 * @param WP_Post  $post  Post Object.
	 * @param WP_Query $query Query object.
	 * @return void
	 */
	public function maybe_restrict_post_content( $post, $query ) {

		unset( $this->restricted_rest_items[ $post->ID ] );

		// LifterLMS post types are restricted by the LifterLMS REST API on its own routes.
		if ( in_array( get_post_type( $post ), $this->get_content_restriction_skip_post_types(), true ) && $this->is_llms_rest_request() ) {
			return;
		}

		// Users who can edit the post must get its real content, otherwise saving it from the editor would overwrite it with the restriction message.
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		// Needed by `llms_page_restricted()` to work as expected.
		$is_singular        = $query->is_singular;
		$query->is_singular = true;

		$page_restricted = llms_page_restricted( get_the_ID() );

		if ( $page_restricted['is_restricted'] ) {
			$msg                = $this->get_content_restriction_message( $page_restricted );
			$post->post_content = $msg;
			$post->post_excerpt = $msg;

			$this->restricted_rest_items[ $post->ID ] = $msg;
			add_filter( "rest_prepare_{$post->post_type}", array( $this, 'maybe_restrict_rest_item_response' ), 9999, 2 );
		}

		$query->is_singular = $is_singular;
	}

	/**
	 * Replace the rendered content of a restricted post's REST response with its restriction message.
	 *
	 * `maybe_restrict_post_content()` replaces the post's content with the message, but `the_content` filters
	 * that render a post from elsewhere than its content, such as a page builder rendering its saved layout
	 * (Elementor), would output the post's real content in `content.rendered`. The message is formatted as
	 * `the_content` formats text (texturized, with paragraphs and shortcodes rendered) without running its
	 * filters. Only posts restricted for the current user by `maybe_restrict_post_content()` are changed.
	 *
	 * @since 11.1.2
	 *
	 * @param WP_REST_Response $response Response object.
	 * @param WP_Post          $post     Post object.
	 * @return WP_REST_Response
	 */
	public function maybe_restrict_rest_item_response( $response, $post ) {

		$data = $response->get_data();

		if ( ! isset( $this->restricted_rest_items[ $post->ID ], $data['content']['rendered'] ) ) {
			return $response;
		}

		$data['content']['rendered'] = do_shortcode( shortcode_unautop( wpautop( wptexturize( $this->restricted_rest_items[ $post->ID ] ) ) ) );
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Retrieve the post types whose content restriction is handled elsewhere (LifterLMS templates / REST API).
	 *
	 * @since 10.1.0
	 *
	 * @return string[]
	 */
	private function get_content_restriction_skip_post_types() {
		/**
		 * Filters the post types that must be skipped.
		 *
		 * The LifterLMS post types content restriction should be handled by the LifterLMS rest-api.
		 *
		 * @since 3.41.1
		 *
		 * @param string[] $post_types The array of post types to skip.
		 */
		return apply_filters(
			'llms_in_rest_restrict_content_skip_post_types',
			array(
				'course',
				'lesson',
				'llms_quiz',
				'llms_membership',
				'llms_question',
				'llms_certificate',
				'llms_my_certificate',
			)
		);
	}

	/**
	 * Determine if the current request is served by the LifterLMS REST API.
	 *
	 * @since 11.1.0
	 *
	 * @return boolean
	 */
	private function is_llms_rest_request() {

		global $wp;

		// The REST route is parsed into the main `WP` object, as read by `rest_api_loaded()`.
		$route = ! empty( $wp->query_vars['rest_route'] ) ? $wp->query_vars['rest_route'] : '';

		return ! empty( $route ) && 0 === strpos( $route, '/llms/' );
	}

	/**
	 * Retrieve the message to display in place of restricted content.
	 *
	 * @since 10.1.0
	 *
	 * @param array $page_restricted Array of restriction info from `llms_page_restricted()`.
	 * @return string
	 */
	private function get_content_restriction_message( $page_restricted ) {

		$msg    = __( 'This content is restricted', 'lifterlms' );
		$reason = $page_restricted['reason'];

		if ( in_array( $reason, array( 'membership', 'sitewide_membership' ), true ) ) {

			$membership_id = $page_restricted['restriction_id'];

			if ( ! empty( $membership_id ) && is_numeric( $membership_id ) ) {

				$membership = new LLMS_Membership( $membership_id );

				if ( 'yes' === $membership->get( 'restriction_add_notice' ) ) {
					$msg = $membership->get( 'restriction_notice' );
				}
			}
		}

		/**
		 * Filters the restriction message.
		 *
		 * The dynamic portion of the hook name, `$reason`, refers to the restriction reason.
		 *
		 * @since 3.41.1
		 *
		 * @param string $message     Restriction message.
		 * @param array  $restriction Array of restriction info from `llms_page_restricted()`.
		 */
		return apply_filters( "llms_in_rest_restricted_by_{$reason}_message", $msg, $page_restricted );
	}

	/**
	 * Maybe restrict the content of posts listed on a front end page.
	 *
	 * The template loader only restricts the queried post of a singular request, so without this
	 * a membership-restricted post or page is output in full (or as its excerpt) on search results,
	 * archives, and in query loops.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function maybe_prepare_listed_content_restriction() {

		add_filter( 'content_pagination', array( $this, 'maybe_restrict_listed_post_pages' ), 9999, 2 );
		add_filter( 'the_content', array( $this, 'maybe_restrict_listed_content' ), 9999 );
		add_filter( 'get_the_excerpt', array( $this, 'maybe_restrict_listed_content' ), 9999, 2 );
		add_filter( 'the_excerpt', array( $this, 'maybe_render_listed_excerpt_shortcodes' ), 9999 );
	}

	/**
	 * Render shortcodes in the restriction message shown as a restricted listed post's excerpt.
	 *
	 * `get_the_excerpt()` returns the message with its shortcodes as-is, since callers such as the Post Excerpt
	 * block trim it and strip tags before their output's shortcodes are rendered. Themes that display it with
	 * `the_excerpt()` don't render shortcodes, so they are rendered here.
	 *
	 * @since 11.1.2
	 *
	 * @param string $excerpt Excerpt, passed by `the_excerpt`.
	 * @return string
	 */
	public function maybe_render_listed_excerpt_shortcodes( $excerpt ) {

		$post_id = get_the_ID();
		if ( ! $post_id || ! $this->is_front_end_listing() || ( is_singular() && get_queried_object_id() === $post_id ) || ! $this->get_listed_post_restriction( $post_id ) ) {
			return $excerpt;
		}

		return do_shortcode( $excerpt );
	}

	/**
	 * Replace the pages of a membership-restricted listed post with the restriction message.
	 *
	 * Runs on `content_pagination`, which `generate_postdata()` applies both when a post is set up and when
	 * `get_the_content()` is called for a given post. `get_the_content()` reads these pages, so this restricts a
	 * listed post's content wherever it is read that way on the front end, including by page builders that
	 * excerpt it without the `the_content` filter (such as Avada post cards), and whatever its more and
	 * page break tags. The message then runs through the `the_content` filters like the post's own content,
	 * so shortcodes in a membership's restriction notice are rendered.
	 *
	 * Feeds and REST requests are left to `maybe_restrict_listed_content()`.
	 *
	 * @since 11.1.2
	 *
	 * @param string[] $pages Pages of the post content.
	 * @param WP_Post  $post  Post object.
	 * @return string[]
	 */
	public function maybe_restrict_listed_post_pages( $pages, $post ) {

		if ( ! $post instanceof WP_Post || ! $this->is_front_end_listing() || ( is_singular() && get_queried_object_id() === $post->ID ) ) {
			return $pages;
		}

		$restriction = $this->get_listed_post_restriction( $post->ID );

		return $restriction ? array( $this->get_content_restriction_message( $restriction ) ) : $pages;
	}

	/**
	 * Determine whether front end listings are restricted by `maybe_restrict_listed_post_pages()`.
	 *
	 * @since 11.1.2
	 *
	 * @return bool
	 */
	private function is_front_end_listing() {

		return ! is_feed() && ! llms_is_rest();
	}

	/**
	 * Determine whether the content or excerpt being filtered belongs to the item of a REST response.
	 *
	 * The item itself is restricted by `maybe_restrict_post_content()` or, for LifterLMS post types, by
	 * the LifterLMS REST API. Posts listed inside the item's content (such as by a Query Loop block) are
	 * filtered while the item's own `the_content` filter is running.
	 *
	 * @since 11.1.0
	 *
	 * @return bool
	 */
	private function is_rest_item_content() {

		global $wp_current_filter;

		if ( ! llms_is_rest() ) {
			return false;
		}

		$depth = count( array_keys( $wp_current_filter, 'the_content', true ) );
		if ( 'the_content' === current_filter() ) {
			--$depth;
		}

		return $depth < 1;
	}

	/**
	 * Replace the content or excerpt of a membership-restricted listed post with the restriction message.
	 *
	 * Runs on the `the_content` and `get_the_excerpt` filters: `get_the_content()` reads the global
	 * `$pages` array and a stored excerpt never passes through `the_content`, so the strings must be
	 * replaced here. The queried post of a singular request is skipped since the template loader
	 * already handles it, as is the item of a REST response (see `is_rest_item_content()`), and so
	 * are the other LifterLMS post types, whose listings show their public content.
	 *
	 * Lessons and quizzes are checked as their own (singular) page would be. For other posts the
	 * membership helpers are called directly because `llms_page_restricted()` only applies
	 * membership restrictions on singular requests.
	 *
	 * In a feed, posts listed inside a feed item (such as by a Query Loop block) are checked as an
	 * anonymous visitor would see them, like the feed item itself, since feeds are commonly cached
	 * with no per-user key. Post types that feeds never output (such as lessons and quizzes) are
	 * removed from feed listings for every viewer.
	 *
	 * @since 11.0.0
	 *
	 * @param string       $content Post content or excerpt.
	 * @param WP_Post|null $post    Optional. Post object, passed by `get_the_excerpt`. Default `null`.
	 * @return string
	 */
	public function maybe_restrict_listed_content( $content, $post = null ) {

		$post_id = $post instanceof WP_Post ? $post->ID : get_the_ID();

		if ( ! $post_id || ( is_singular() && get_queried_object_id() === $post_id ) || $this->is_rest_item_content() ) {
			return $content;
		}

		// Feeds never output these post types, so don't list them inside a feed item either, whoever is viewing.
		if ( is_feed() && in_array( get_post_type( $post_id ), LLMS_Query::get_feed_excluded_post_types(), true ) ) {
			return '';
		}

		$restriction = $this->get_listed_post_restriction( $post_id );
		if ( ! $restriction ) {
			return $content;
		}

		$message = $this->get_content_restriction_message( $restriction );

		return $this->get_listed_content_restriction_message( $message );
	}

	/**
	 * Retrieve the restriction of a listed post for the current user.
	 *
	 * @since 11.1.2
	 *
	 * @param int $post_id WP_Post ID.
	 * @return array|false Array of restriction info, as from `llms_page_restricted()`, or `false` when the post is not restricted.
	 */
	private function get_listed_post_restriction( $post_id ) {

		$post_type = get_post_type( $post_id );

		if ( in_array( $post_type, array( 'lesson', 'llms_quiz' ), true ) ) {
			$restore         = $this->force_feed_restriction_query();
			$page_restricted = llms_page_restricted( $post_id );
			$this->restore_feed_restriction_query( $restore );

			return $page_restricted['is_restricted'] ? $page_restricted : false;
		}

		if ( in_array( $post_type, $this->get_content_restriction_skip_post_types(), true ) ) {
			return false;
		}

		if ( is_feed() ) {
			$restriction = $this->get_feed_restriction( $post_id );
			return empty( $restriction['is_restricted'] ) ? false : $restriction;
		}

		$user_id        = get_current_user_id();
		$reason         = 'sitewide_membership';
		$restriction_id = llms_is_post_restricted_by_sitewide_membership( $post_id, $user_id );

		if ( ! $restriction_id ) {
			$reason         = 'membership';
			$restriction_id = llms_is_post_restricted_by_membership( $post_id, $user_id );
		}

		// The helpers return the membership ID for members too.
		if ( ! $restriction_id || ( $user_id && llms_is_user_enrolled( $user_id, $restriction_id ) ) ) {
			return false;
		}

		return array(
			'content_id'     => $post_id,
			'is_restricted'  => true,
			'reason'         => $reason,
			'restriction_id' => $restriction_id,
		);
	}

	/**
	 * Leave restricted posts out of a Latest Posts block that outputs post content.
	 *
	 * In its full post mode the block reads the stored content of each post without applying
	 * `the_content`, so the listing filters cannot replace it. In a REST request (such as the block
	 * renderer used by the editor) its excerpts are not filtered either, see `is_rest_item_content()`.
	 * In both cases the posts the current user cannot access are removed from the block's query.
	 *
	 * @since [version]
	 *
	 * @param array $parsed_block The block being rendered, as from `parse_blocks()`.
	 * @return array
	 */
	public function maybe_start_latest_posts_restriction( $parsed_block ) {

		if ( ! is_array( $parsed_block ) || 'core/latest-posts' !== ( $parsed_block['blockName'] ?? '' ) ) {
			return $parsed_block;
		}

		$attrs  = isset( $parsed_block['attrs'] ) && is_array( $parsed_block['attrs'] ) ? $parsed_block['attrs'] : array();
		$active = ! empty( $attrs['displayPostContent'] )
			&& ( llms_is_rest() || 'full_post' === ( $attrs['displayPostContentRadio'] ?? '' ) );

		$this->latest_posts_stack[] = $active;

		if ( $active ) {
			add_filter( 'the_posts', array( $this, 'exclude_restricted_listed_posts' ), 9999 );
		}

		return $parsed_block;
	}

	/**
	 * Stop leaving restricted posts out once a Latest Posts block has rendered.
	 *
	 * @since [version]
	 *
	 * @param string $block_content The rendered block.
	 * @return string
	 */
	public function end_latest_posts_restriction( $block_content ) {

		array_pop( $this->latest_posts_stack );

		if ( ! in_array( true, $this->latest_posts_stack, true ) ) {
			remove_filter( 'the_posts', array( $this, 'exclude_restricted_listed_posts' ), 9999 );
		}

		return $block_content;
	}

	/**
	 * Remove the posts that are restricted for the current user from a list of queried posts.
	 *
	 * @since [version]
	 *
	 * @param WP_Post[] $posts Array of post objects.
	 * @return WP_Post[]
	 */
	public function exclude_restricted_listed_posts( $posts ) {

		if ( ! is_array( $posts ) ) {
			return $posts;
		}

		return array_values(
			array_filter(
				$posts,
				function ( $post ) {
					return ! ( $post instanceof WP_Post ) || ! $this->get_listed_post_restriction( $post->ID );
				}
			)
		);
	}

	/**
	 * Format the message to display in place of a restricted listed post's content or excerpt.
	 *
	 * The listing filter runs after `the_content` has run `wpautop()` and `do_shortcode()`, so they
	 * are applied to the message here, as they are to the post's own content: without the paragraph,
	 * block themes (such as Twenty Twenty-Five) output the message as a bare text node outside the post
	 * content's layout. Excerpts are not wrapped because the theme or excerpt block adds its own paragraph.
	 *
	 * @since 11.0.0
	 *
	 * @param string $message Restriction message, from `get_content_restriction_message()`.
	 * @return string
	 */
	private function get_listed_content_restriction_message( $message ) {

		return 'the_content' === current_filter() ? do_shortcode( shortcode_unautop( wpautop( $message ) ) ) : $message;
	}

	/**
	 * Maybe restrict membership-restricted post content in feed (RSS/Atom) requests.
	 *
	 * Feeds are served by `do_feed()` after `template_redirect` and do not pass through the
	 * `template_include` filter used to gate the front end, nor do they fire `rest_api_init`.
	 * Without this, a membership-restricted standard post or page is exposed in full (or as its
	 * excerpt) to anonymous callers of `/feed/`.
	 *
	 * @since 10.1.0
	 *
	 * @return void
	 */
	public function maybe_prepare_feed_content_restriction() {

		if ( ! is_feed() ) {
			return;
		}

		add_filter( 'the_content_feed', array( $this, 'maybe_restrict_feed_content' ), 9999 );
		add_filter( 'the_excerpt_rss', array( $this, 'maybe_restrict_feed_content' ), 9999 );

		// Enclosures are taken from the media links in the post content.
		add_filter( 'rss_enclosure', array( $this, 'maybe_restrict_feed_enclosure' ), 9999 );
		add_filter( 'atom_enclosure', array( $this, 'maybe_restrict_feed_enclosure' ), 9999 );
	}

	/**
	 * Remove the enclosure of a feed item whose content is restricted.
	 *
	 * WordPress stores the audio and video links found in a post's content as `enclosure` post meta
	 * and outputs them with each feed item, so they are restricted like the content itself: as an
	 * anonymous visitor would see it, whoever is logged in.
	 *
	 * @since [version]
	 *
	 * @param string $html_link_tag The enclosure tag of the current feed item.
	 * @return string
	 */
	public function maybe_restrict_feed_enclosure( $html_link_tag ) {

		$post_id = get_the_ID();

		if ( ! $post_id ) {
			return $html_link_tag;
		}

		if ( in_array( get_post_type( $post_id ), LLMS_Query::get_feed_excluded_post_types(), true ) ) {
			return '';
		}

		$page_restricted = $this->get_feed_restriction( $post_id );

		return empty( $page_restricted['is_restricted'] ) ? $html_link_tag : '';
	}

	/**
	 * Replace restricted post content/excerpt in a feed with the visitor-facing content.
	 *
	 * Runs on the `the_content_feed` and `the_excerpt_rss` filters. Unlike the front end and the
	 * REST API, `get_the_content()` in a feed reads from the global `$pages` array set up by
	 * `setup_postdata()`, so rewriting `$post->post_content` on `the_post` is not enough; the
	 * value must be replaced at the feed-content filter itself.
	 *
	 * Feeds are commonly page or object cached with no per-user key, so the output never
	 * depends on who is logged in: it is what an anonymous visitor may see.
	 *
	 * @since 10.1.0
	 *
	 * @param string $content Feed content or excerpt.
	 * @return string
	 */
	public function maybe_restrict_feed_content( $content ) {

		$post_id = get_the_ID();

		if ( ! $post_id ) {
			return $content;
		}

		$post_type = get_post_type( $post_id );

		// Normally removed from the query by LLMS_Query, this covers posts injected by other code.
		if ( in_array( $post_type, LLMS_Query::get_feed_excluded_post_types(), true ) ) {
			return '';
		}

		if ( in_array( $post_type, array( 'course', 'llms_membership' ), true ) ) {
			return $this->get_product_feed_content( $content, $post_id );
		}

		$page_restricted = $this->get_feed_restriction( $post_id );

		return empty( $page_restricted['is_restricted'] )
			? $content
			: $this->get_content_restriction_message( $page_restricted );
	}

	/**
	 * Determine restrictions for a feed item as an anonymous visitor would see them.
	 *
	 * `llms_page_restricted()` is still consulted so third-party restrictions apply, but a
	 * logged-in user with access cannot clear a membership restriction here.
	 *
	 * @since 10.3.0
	 *
	 * @param int $post_id Post ID.
	 * @return array Restriction data in the `llms_page_restricted()` format.
	 */
	private function get_feed_restriction( $post_id ) {

		$restore         = $this->force_feed_restriction_query();
		$page_restricted = llms_page_restricted( $post_id );
		$this->restore_feed_restriction_query( $restore );

		if ( ! empty( $page_restricted['is_restricted'] ) ) {
			return $page_restricted;
		}

		$sitewide_membership_id = llms_is_post_restricted_by_sitewide_membership( $post_id );
		$membership_id          = llms_is_post_restricted_by_membership( $post_id );

		if ( $sitewide_membership_id ) {
			$page_restricted['is_restricted']  = true;
			$page_restricted['reason']         = 'sitewide_membership';
			$page_restricted['restriction_id'] = $sitewide_membership_id;
		} elseif ( $membership_id ) {
			$page_restricted['is_restricted']  = true;
			$page_restricted['reason']         = 'membership';
			$page_restricted['restriction_id'] = $membership_id;
		}

		return $page_restricted;
	}

	/**
	 * Feed content for a course or membership.
	 *
	 * The sales page description is public when the product renders on its own URL, so it is
	 * output for every viewer without the enrollment-dependent templates. A product with a
	 * sales page redirect has no public body and gets the restriction notice.
	 *
	 * @since 10.3.0
	 *
	 * @param string $content Feed content or excerpt passed into the filter.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	private function get_product_feed_content( $content, $post_id ) {

		$post    = get_post( $post_id );
		$product = llms_get_post( $post );

		if ( ! $post instanceof WP_Post || ! $product || ! is_callable( array( $product, 'has_sales_page_redirect' ) ) || $product->has_sales_page_redirect() ) {
			return $this->get_content_restriction_message(
				array(
					'content_id'     => $post_id,
					'is_restricted'  => true,
					'reason'         => 'course' === get_post_type( $post ) ? 'enrollment_course' : 'enrollment_membership',
					'restriction_id' => $post_id,
				)
			);
		}

		if ( 'the_content_feed' !== current_filter() ) {
			// A stored excerpt is static; a generated one would be built from enrollment-dependent templates.
			if ( '' !== trim( $post->post_excerpt ) ) {
				return $content;
			}

			/** This filter is documented in wp-includes/formatting.php */
			$length = (int) apply_filters( 'excerpt_length', 55 );
			/** This filter is documented in wp-includes/formatting.php */
			$more = apply_filters( 'excerpt_more', ' [&hellip;]' );

			return wp_trim_words( wp_strip_all_tags( $this->render_feed_post_content( $post ) ), $length, $more );
		}

		return llms_get_post_sales_page_content( $post, $this->render_feed_post_content( $post ) );
	}

	/**
	 * Render a post's stored content for a feed so that it is identical for every viewer.
	 *
	 * Dynamic blocks and shortcodes are removed the same way WordPress does when building an
	 * excerpt: on a product they typically render enrollment-dependent output (pricing table,
	 * progress, instructors). The `the_content` filter is not applied either, since page
	 * builders and other plugins hook it to inject output for the current user.
	 *
	 * @since 10.3.0
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private function render_feed_post_content( $post ) {

		$content = excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );

		return wpautop( wptexturize( do_blocks( $content ) ) );
	}

	/**
	 * Make restriction checks see a singular, non-search request.
	 *
	 * List feeds are not singular, so lesson, course, quiz, and membership checks never run.
	 * A search feed also returns early from `llms_page_restricted()` before those checks.
	 * Flags are restored by `restore_feed_restriction_query()`.
	 *
	 * @since 10.3.0
	 *
	 * @return array Previous query flags, keyed by flag name.
	 */
	private function force_feed_restriction_query() {

		global $wp_query;

		$restore = array();

		if ( ! isset( $wp_query ) ) {
			return $restore;
		}

		foreach ( array( 'is_singular', 'is_search' ) as $flag ) {
			$restore[ $flag ] = (bool) $wp_query->$flag;
		}

		$wp_query->is_singular = true;
		$wp_query->is_search   = false;

		return $restore;
	}

	/**
	 * Restore query flags changed for a feed restriction check.
	 *
	 * @since 10.3.0
	 *
	 * @param array $restore Flags from `force_feed_restriction_query()`.
	 * @return void
	 */
	private function restore_feed_restriction_query( $restore ) {

		global $wp_query;

		if ( ! isset( $wp_query ) ) {
			return;
		}

		foreach ( $restore as $flag => $value ) {
			$wp_query->$flag = $value;
		}
	}
}

new LLMS_Template_Loader();
