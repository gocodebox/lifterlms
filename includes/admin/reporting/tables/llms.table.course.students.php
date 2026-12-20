<?php
/**
 * Display students enrolled in a given course on the course students subtab
 *
 * @package LifterLMS/Admin/Reporting/Tables/Classes
 *
 * @since 3.2.0
 * @version 6.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * LLMS_Table_Course_Students class
 *
 * @since 3.15.0
 * @version 3.17.6
 */
class LLMS_Table_Course_Students extends LLMS_Admin_Table {

	/**
	 * Unique ID for the Table
	 *
	 * @var  string
	 */
	protected $id = 'course-students';

	/**
	 * Value of the field being filtered by
	 * Only applicable if $filterby is set
	 *
	 * @var  string
	 */
	protected $filter = 'any';

	/**
	 * Field results are filtered by
	 *
	 * @var  string
	 */
	protected $filterby = 'status';

	/**
	 * Is the Table Exportable?
	 *
	 * @var  boolean
	 */
	protected $is_exportable = true;


	/**
	 * Determine if the table is filterable
	 *
	 * @var  boolean
	 */
	protected $is_filterable = true;

	/**
	 * If true, tfoot will add ajax pagination links
	 *
	 * @var  boolean
	 */
	protected $is_paginated = true;

	/**
	 * Determine of the table is searchable
	 *
	 * @var  boolean
	 */
	protected $is_searchable = true;

	/**
	 * Results sort order
	 * 'ASC' or 'DESC'
	 * Only applicable of $orderby is not set
	 *
	 * @var  string
	 */
	protected $order = 'ASC';

	/**
	 * Field results are sorted by
	 *
	 * Defaults to `id`: sorting by name requires expensive usermeta joins and a
	 * filesort in the student query, which is punishing on large sites.
	 *
	 * @var  string
	 */
	protected $orderby = 'id';

	/**
	 * Post ID for the current table
	 *
	 * @var  int
	 */
	public $course_id = null;

	/**
	 * Whether the course has partial time tracking (not all lessons have minimum time).
	 *
	 * Computed once per table render and reused for every row.
	 *
	 * @since 10.1.0
	 *
	 * @var bool|null Null until computed, then true/false.
	 */
	protected $is_partial_tracking = null;

	/**
	 * Whether any time tracking sessions exist for this course.
	 *
	 * Computed once per table render and reused for every row so that courses
	 * without any tracked time skip all per-student time queries.
	 *
	 * @since 10.2.0
	 *
	 * @var bool|null Null until computed, then true/false.
	 */
	protected $has_time_data = null;

	/**
	 * Determine if any time tracking sessions exist for this course.
	 *
	 * Result is computed once and cached on the instance.
	 *
	 * @since 10.2.0
	 *
	 * @return bool
	 */
	protected function has_time_data() {

		if ( null === $this->has_time_data ) {
			$this->has_time_data = LLMS_Lesson_Time_Tracking::instance()->course_has_time_data( $this->course_id );
		}

		return $this->has_time_data;
	}

	/**
	 * Check whether this course has partial time tracking.
	 *
	 * Returns true when global tracking is off and at least one lesson lacks a minimum time.
	 * Result is computed once and cached on the instance.
	 *
	 * @since 10.1.0
	 *
	 * @return bool
	 */
	protected function is_partial_tracking() {

		if ( null !== $this->is_partial_tracking ) {
			return $this->is_partial_tracking;
		}

		$this->is_partial_tracking = false;

		if ( 'yes' === get_option( 'lifterlms_track_time_all_lessons', 'no' ) ) {
			return $this->is_partial_tracking;
		}

		$course = llms_get_post( $this->course_id );
		if ( ! $course || ! is_a( $course, 'LLMS_Course' ) ) {
			return $this->is_partial_tracking;
		}

		foreach ( $course->get_lessons( 'ids' ) as $lid ) {
			$l = llms_get_post( $lid );
			if ( $l && is_a( $l, 'LLMS_Lesson' ) && ! $l->has_minimum_time() ) {
				$this->is_partial_tracking = true;
				break;
			}
		}

		return $this->is_partial_tracking;
	}

	/**
	 * Retrieve data for the columns
	 *
	 * @since 3.15.0
	 * @since 3.17.2 Unknown.
	 *
	 * @param string       $key     The column id / key.
	 * @param LLMS_Student $student Student object.
	 * @return mixed
	 */
	public function get_data( $key, $student ) {

		$value = '';

		switch ( $key ) {

			case 'completed':
				$date  = $student->get_completion_date( $this->course_id );
				$value = $date ? $date : '&mdash;';
				break;

			case 'enrolled':
				$value = $student->get_enrollment_date( $this->course_id, 'updated' );
				break;

			case 'grade':
				$value = $student->get_grade( $this->course_id );
				if ( is_numeric( $value ) ) {
					$value .= '%';
				}
				break;

			case 'id':
				$id = $student->get_id();
				if ( current_user_can( 'edit_users', $id ) ) {
					$value = '<a href="' . esc_url( get_edit_user_link( $id ) ) . '">' . $id . '</a>';
				} else {
					$value = $id;
				}
				break;

			case 'last_lesson':
				$lid = $student->get_last_completed_lesson( $this->course_id );
				if ( $lid ) {
					$value = $this->get_post_link( $lid, llms_trim_string( get_the_title( $lid ), 30 ) );
				} else {
					$value = '&ndash;';
				}
				break;

			case 'name':
				$first = $student->get( 'first_name' );
				$last  = $student->get( 'last_name' );

				if ( ! $first || ! $last ) {
					$value = $student->get( 'display_name' );
				} else {
					$value = $last . ', ' . $first;
				}

				$url   = add_query_arg(
					array(
						'page'       => 'llms-reporting',
						'tab'        => 'students',
						'student_id' => $student->get_id(),
						'stab'       => 'courses',
						'course_id'  => $this->course_id,
					),
					admin_url( 'admin.php' )
				);
				$value = '<a href="' . esc_url( $url ) . '">' . esc_html( $value ) . '</a>';

				break;

			case 'progress':
				$value = $this->get_progress_bar_html( $student->get_progress( $this->course_id ) );
				break;

			case 'status':
				$value = llms_get_enrollment_status_name( $student->get_enrollment_status( $this->course_id ) );
				break;

			case 'time_in_course':
				// No tracked time anywhere in the course: skip the per-student lookups entirely.
				$total = $this->has_time_data() ? LLMS_Lesson_Time_Tracking::instance()->get_course_time( $student->get_id(), $this->course_id ) : 0;
				$value = LLMS_Lesson_Time_Tracking::instance()->format_time( $total );

				if ( $this->is_partial_tracking() ) {
					$value .= ' <span class="description">(' . esc_html__( 'Partial', 'lifterlms' ) . ')</span>';
				}
				break;

			default:
				$value = $key;

		}// End switch().

		return $this->filter_get_data( $value, $key, $student );
	}

	/**
	 * Retrieve data for a cell in an export file
	 * Should be overridden in extending classes
	 *
	 * @param    string $key        the column id / key
	 * @param    obj    $student    Instance of the LLMS_Student
	 * @return   mixed
	 * @since    3.15.0
	 * @version  3.15.0
	 */
	public function get_export_data( $key, $student ) {

		switch ( $key ) {

			case 'id':
				$value = $student->get_id();
				break;

			case 'email':
				$value = $student->get( 'user_email' );
				break;

			case 'name_first':
				$value = $student->get( 'first_name' );
				break;

			case 'name_last':
				$value = $student->get( 'last_name' );
				break;

			case 'progress':
				$value = $student->get_progress( $this->course_id ) . '%';
				break;

			case 'time_in_course':
				// No tracked time anywhere in the course: skip the per-student lookups entirely.
				$total = $this->has_time_data() ? LLMS_Lesson_Time_Tracking::instance()->get_course_time( $student->get_id(), $this->course_id ) : 0;
				$value = LLMS_Lesson_Time_Tracking::instance()->format_time( $total );

				if ( $this->is_partial_tracking() ) {
					$value .= ' (' . __( 'Partial', 'lifterlms' ) . ')';
				}
				break;

			default:
				$value = $this->get_data( $key, $student );

		}// End switch().

		return $this->filter_get_data( $value, $key, $student, 'export' );
	}


	/**
	 * Get a lock key unique to the table & user for locking the table during export generation
	 *
	 * @return   string
	 * @since    3.15.0
	 * @version  3.15.0
	 */
	public function get_export_lock_key() {
		$args = $this->get_args();
		return sprintf( '%1$s:%2$d:%3$d', $this->id, get_current_user_id(), $args['course_id'] );
	}

	/**
	 * Allow customization of the title for export files
	 *
	 * @param    array $args   optional arguments passed from table to csv processor
	 * @return   string
	 * @since    3.15.0
	 * @version  3.15.0
	 */
	public function get_export_title( $args = array() ) {
		$title = $this->get_title();
		if ( isset( $args['course_id'] ) ) {
			$title = get_the_title( $args['course_id'] ) . ' ' . $title;
		}
		return apply_filters( 'llms_table_get_' . $this->id . '_export_title', $title );
	}

	/**
	 * Get the Text to be used as the placeholder in a searchable tables search input
	 *
	 * @return   string
	 * @since    3.15.0
	 * @version  3.15.0
	 */
	public function get_table_search_form_placeholder() {
		return apply_filters( 'llms_reporting_get_' . $this->id . '_search_placeholder', __( 'Search students by name or email...', 'lifterlms' ) );
	}

	/**
	 * Execute a query to retrieve results from the table.
	 *
	 * @since 3.15.0
	 * @since 5.10.0 Add ability to sort by completion date.
	 * @since 6.0.0 Don't access `LLMS_Student_Query` properties directly.
	 * @since 9.2.3 Added object-level authorization check on the course.
	 *
	 * @param array $args Array of query args.
	 * @return void
	 */
	public function get_results( $args = array() ) {

		$this->title = __( 'Students', 'lifterlms' );

		if ( ! $args ) {
			$args = $this->get_args();
		}

		// Export requests boost `per_page` and pass a pre-computed page count; capture both before clean_args() strips them.
		$per_page         = isset( $args['per_page'] ) ? absint( $args['per_page'] ) : 25;
		$export_max_pages = isset( $args['export_max_pages'] ) ? absint( $args['export_max_pages'] ) : 0;

		$args = $this->clean_args( $args );

		if ( ! current_user_can( 'view_others_lifterlms_reports' ) && ! current_user_can( 'edit_post', absint( $args['course_id'] ) ) ) {
			return;
		}

		$this->course_id = $args['course_id'];

		if ( isset( $args['page'] ) ) {
			$this->current_page = absint( $args['page'] );
		}

		$this->filter   = isset( $args['filter'] ) ? $args['filter'] : $this->get_filter();
		$this->filterby = isset( $args['filterby'] ) ? $args['filterby'] : $this->get_filterby();

		$this->order   = isset( $args['order'] ) ? $args['order'] : $this->get_order();
		$this->orderby = isset( $args['orderby'] ) ? $args['orderby'] : $this->get_orderby();

		$sort = array();
		switch ( $this->get_orderby() ) {

			case 'completed':
				$sort = array(
					'completed'  => $this->get_order(),
					'last_name'  => 'ASC',
					'first_name' => 'ASC',
					'id'         => 'ASC',
				);
				break;

			case 'enrolled':
				$sort = array(
					'date'       => $this->get_order(),
					'last_name'  => 'ASC',
					'first_name' => 'ASC',
					'id'         => 'ASC',
				);
				break;

			case 'id':
				$sort = array(
					'id' => $this->get_order(),
				);
				break;

			case 'name':
				$sort = array(
					'last_name'  => $this->get_order(),
					'first_name' => 'ASC',
					'id'         => 'ASC',
				);
				break;

			case 'status':
				$sort = array(
					'status'     => $this->get_order(),
					'last_name'  => 'ASC',
					'first_name' => 'ASC',
					'id'         => 'ASC',
				);
				break;

		}

		$query_args = array(
			'page'     => $this->get_current_page(),
			'post_id'  => $args['course_id'],
			'per_page' => apply_filters( 'llms_' . $this->id . '_table_students_per_page', $per_page ),
			'sort'     => $sort,
		);

		// The total was already computed on the export's first page; don't re-run the COUNT query on every subsequent page.
		if ( $export_max_pages ) {
			$query_args['no_found_rows'] = true;
		}

		if ( 'status' === $this->get_filterby() && 'any' !== $this->get_filter() ) {

			$query_args['statuses'] = array( $this->get_filter() );

		}

		if ( isset( $args['search'] ) ) {

			$this->search         = $args['search'];
			$query_args['search'] = $this->get_search();

		}

		$query = new LLMS_Student_Query( $query_args );

		if ( $export_max_pages ) {
			$this->max_pages    = $export_max_pages;
			$this->is_last_page = $this->get_current_page() >= $export_max_pages;
		} else {
			$this->max_pages    = $query->get_max_pages();
			$this->is_last_page = $query->is_last_page();
		}

		$this->tbody_data = $query->get_students();
	}


	/**
	 * Define the structure of arguments used to pass to the get_results method
	 *
	 * @return   array
	 * @since    3.15.0
	 * @version  3.15.0
	 */
	public function set_args() {

		if ( ! $this->course_id ) {
			$this->course_id = ! empty( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : null;
		}

		return array(
			'course_id' => $this->course_id,
		);
	}

	/**
	 * Define the structure of the table
	 *
	 * @return   array
	 * @since    3.15.0
	 * @version  3.16.11
	 */
	public function set_columns() {
		$cols = array(
			'id'             => array(
				'exportable' => true,
				'sortable'   => true,
				'title'      => __( 'ID', 'lifterlms' ),
			),
			'name'           => array(
				'sortable' => true,
				'title'    => __( 'Name', 'lifterlms' ),
			),
			'name_last'      => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Last Name', 'lifterlms' ),
			),
			'name_first'     => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'First Name', 'lifterlms' ),
			),
			'email'          => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Email', 'lifterlms' ),
			),
			'status'         => array(
				'exportable' => true,
				'filterable' => llms_get_enrollment_statuses(),
				'sortable'   => true,
				'title'      => __( 'Status', 'lifterlms' ),
			),
			'enrolled'       => array(
				'exportable' => true,
				'sortable'   => true,
				'title'      => __( 'Enrollment Updated', 'lifterlms' ),
			),
			'completed'      => array(
				'exportable' => true,
				'sortable'   => true,
				'title'      => __( 'Completed', 'lifterlms' ),
			),
			'progress'       => array(
				'exportable' => true,
				'sortable'   => false,
				'title'      => __( 'Progress', 'lifterlms' ),
			),
			'grade'          => array(
				'exportable' => true,
				'sortable'   => false,
				'title'      => __( 'Grade', 'lifterlms' ),
			),
			'last_lesson'    => array(
				'sortable' => false,
				'title'    => __( 'Last Lesson', 'lifterlms' ),
			),
			'time_in_course' => array(
				'exportable' => true,
				'sortable'   => false,
				'title'      => __( 'Time in Course', 'lifterlms' ),
			),
		);

		return $cols;
	}
}
