<?php
/**
 * Admin Settings Page "Courses" Tab
 *
 * @package LifterLMS/Admin/Settings/Classes
 *
 * @since 3.5.0
 * @version 7.5.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin Settings Page "Courses" Tab class
 *
 * @since 3.5.0
 */
class LLMS_Settings_Courses extends LLMS_Settings_Page {

	/**
	 * Constructor
	 *
	 * Executes settings tab actions.
	 *
	 * @since 3.5.0
	 *
	 * @return void
	 */
	public function __construct() {

		$this->id    = 'courses';
		$this->label = __( 'Courses', 'lifterlms' );

		add_filter( 'lifterlms_settings_tabs_array', array( $this, 'add_settings_page' ), 20 );
		add_action( 'lifterlms_settings_' . $this->id, array( $this, 'output' ) );
		add_action( 'lifterlms_settings_save_' . $this->id, array( $this, 'save' ) );
	}

	/**
	 * Get settings array.
	 *
	 * @since 3.5.0
	 * @since 7.5.0 Added settings for enabling/disabling favorites.
	 *
	 * @return array
	 */
	public function get_settings() {

		/**
		 * Filter the course settings.
		 *
		 * @since 3.5.0
		 *
		 * @param array $course_settings THe course Settings.
		 */
		$course = apply_filters(
			'lifterlms_course_settings',
			array(

				array(
					'class' => 'top',
					'id'    => 'course_general_options',
					'type'  => 'sectionstart',
				),

				array(
					'id'    => 'course_general_options_title',
					'title' => __( 'Course Settings', 'lifterlms' ),
					'type'  => 'title',
				),

				array(
					'desc'    => __( 'Enabling this setting allows students to mark a lesson as "incomplete" after they have completed a lesson.', 'lifterlms' ),
					'default' => 'no',
					'id'      => 'lifterlms_retake_lessons',
					'title'   => __( 'Retake Lessons', 'lifterlms' ),
					'type'    => 'checkbox',
				),

			array(
				'desc'    => __( 'Enabling this setting will display lessons in a distraction-free focus mode.', 'lifterlms' ),
				'default' => 'no',
				'id'      => 'lifterlms_enable_focus_mode',
				'title'   => __( 'Focus Mode', 'lifterlms' ),
				'type'    => 'checkbox',
			),

			array(
				'default' => '960',
				'desc'    => __( 'Set the maximum width of the lesson content area in focus mode.', 'lifterlms' ),
				'id'      => 'lifterlms_focus_mode_content_width',
				'options' => array(
					'full' => __( 'Full Width', 'lifterlms' ),
					'1600' => __( 'Extra Wide (1600px)', 'lifterlms' ),
					'1180' => __( 'Wide (1180px)', 'lifterlms' ),
					'960'  => __( 'Default (960px)', 'lifterlms' ),
					'768'  => __( 'Narrow (768px)', 'lifterlms' ),
				),
				'title'   => __( 'Focus Mode Content Width', 'lifterlms' ),
				'type'    => 'select',
			),

			array(
				'default' => 'left',
				'desc'    => __( 'Choose which side the course syllabus sidebar appears on.', 'lifterlms' ),
				'id'      => 'lifterlms_focus_mode_sidebar_position',
				'options' => array(
					'left'  => __( 'Left', 'lifterlms' ),
					'right' => __( 'Right', 'lifterlms' ),
				),
				'title'   => __( 'Focus Mode Sidebar Position', 'lifterlms' ),
				'type'    => 'select',
			),

			array(
				'title'   => __( 'Lesson Favorites', 'lifterlms' ),
					'desc'    => __( 'Enabling this setting allows students to mark a lesson as "favorite".', 'lifterlms' ),
					'id'      => 'lifterlms_favorites',
					'default' => 'yes',
					'type'    => 'checkbox',
				),

				array(
					'title'   => __( 'Allow instructors to manage access plans', 'lifterlms' ),
					'desc'    => __( 'Instructors can create, edit, and delete access plans on the courses and memberships they can edit. Instructor\'s Assistants can edit existing plans but can\'t create or delete them.', 'lifterlms' ),
					'id'      => 'lifterlms_instructors_manage_access_plans',
					'default' => 'no',
					'type'    => 'checkbox',
				),

				array(
					'class'             => 'llms-select2-post',
					'custom_attributes' => array(
						'data-allow-clear' => true,
						'data-post-type'   => 'page',
						'data-placeholder' => __( 'Select a page', 'lifterlms' ),
					),
					'desc'              => sprintf( __( 'This page will be shown to students when they complete the course. %1$sMore Information%2$s', 'lifterlms' ), '<a href="https://lifterlms.com/docs/course-completion-page/" target="_blank">', '</a>' ),
					'id'                => 'lifterlms_course_completion_page_id',
					'options'           => llms_make_select2_post_array( get_option( 'lifterlms_course_completion_page_id', '' ) ),
					'title'             => __( 'Course Completion', 'lifterlms' ),
					'type'              => 'select',
				),

				array(
					'type' => 'sectionend',
					'id'   => 'course_general_options',
				),

				array(
					'class' => 'top',
					'id'    => 'course_archive_options',
					'type'  => 'sectionstart',
				),

				array(
					'id'    => 'course_options',
					'title' => __( 'Course Catalog Settings', 'lifterlms' ),
					'type'  => 'title',
				),

				array(
					'class'             => 'llms-select2-post',
					'custom_attributes' => array(
						'data-allow-clear' => true,
						'data-post-type'   => 'page',
						'data-placeholder' => __( 'Select a page', 'lifterlms' ),
					),
					'desc'              => sprintf( __( 'This page is where your visitors will find a list of all your available courses. %1$sMore Information%2$s', 'lifterlms' ), '<a href="https://lifterlms.com/docs/course-catalog/" target="_blank">', '</a>' ),
					'id'                => 'lifterlms_shop_page_id',
					'options'           => llms_make_select2_post_array( get_option( 'lifterlms_shop_page_id', '' ) ),
					'title'             => __( 'Course Catalog', 'lifterlms' ),
					'type'              => 'select',
				),

				array(
					'default' => 9,
					'desc'    => __( 'To show all courses on one page, enter -1.', 'lifterlms' ),
					'id'      => 'lifterlms_shop_courses_per_page',
					'title'   => __( 'Courses per page', 'lifterlms' ),
					'type'    => 'number',
				),

				array(
					'default' => 'menu_order',
					'desc'    => __( 'Determines the display order for courses on the courses page.', 'lifterlms' ),
					'id'      => 'lifterlms_shop_ordering',
					'options' => array(
						'menu_order,ASC'  => __( 'Order (Low to High)', 'lifterlms' ),
						'menu_order,DESC' => __( 'Order (High to Low)', 'lifterlms' ),
						'title,ASC'       => __( 'Title (A - Z)', 'lifterlms' ),
						'title,DESC'      => __( 'Title (Z - A)', 'lifterlms' ),
						'date,DESC'       => __( 'Most Recent', 'lifterlms' ),
					),
					'title'   => __( 'Catalog Sorting', 'lifterlms' ),
					'type'    => 'select',

				),

				array(
					'type' => 'sectionend',
					'id'   => 'course_archive_options',
				),

				array(
					'class' => 'top',
					'id'    => 'lesson_time_tracking_options',
					'type'  => 'sectionstart',
				),

				array(
					'id'    => 'lesson_time_tracking_options_title',
					'title' => __( 'Lesson Time Tracking', 'lifterlms' ),
					'type'  => 'title',
				),

				array(
					'desc'    => __( 'Track time on all lessons, even those without a minimum time requirement. Useful for reporting purposes.', 'lifterlms' ),
					'default' => 'no',
					'id'      => 'lifterlms_track_time_all_lessons',
					'title'   => __( 'Track Time on All Lessons', 'lifterlms' ),
					'type'    => 'checkbox',
				),

				array(
					'desc'    => __( 'Format for the lesson timer display. Use {CURRENT_TIME} and {MINIMUM_TIME} as placeholders.', 'lifterlms' ),
					'default' => '{CURRENT_TIME} (Minimum required time: {MINIMUM_TIME})',
					'id'      => 'lifterlms_lesson_timer_display_format',
					'title'   => __( 'Timer Display Format', 'lifterlms' ),
					'type'    => 'text',
				),

				array(
					'type' => 'sectionend',
					'id'   => 'lesson_time_tracking_options',
				),

			)
		);

		/**
		 * Ensure deprecated filter sticks around for a while
		 *
		 * @todo  deprecate this filter
		 */
		$deprecated = apply_filters( 'lifterlms_catalog_settings', array() );

		return array_merge( $course, $deprecated );
	}

	/**
	 * Save settings
	 *
	 * @since   3.5.0
	 *
	 * @return void
	 */
	public function save() {
		$settings = $this->get_settings();
		LLMS_Admin_Settings::save_fields( $settings );
	}

	/**
	 * Output settings on screen
	 *
	 * @since   3.5.0
	 *
	 * @return void
	 */
	public function output() {
		$settings = $this->get_settings();
		LLMS_Admin_Settings::output_fields( $settings );
		add_action( 'shutdown', array( $this, 'flush_rewrite_rules' ) );
	}
}

return new LLMS_Settings_Courses();
