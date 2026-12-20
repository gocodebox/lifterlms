<?php
/**
 * LifterLMS AJAX Event Handler.
 *
 * @package LifterLMS/Classes
 *
 * @since 1.0.0
 * @version 7.8.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * LLMS_AJAX_Handler class
 *
 * @since 1.0.0
 * @since 3.0.0 Added `bulk_enroll_students()` handler.
 * @since 3.2.0 Added `get_admin_table_data()` handler.
 * @since 3.4.0 Unknown.
 * @since 3.13.0 Added `instructors_mb_store()` handler.
 * @since 3.15.0 Added `export_admin_table()` handler, and other unknown changes.
 * @since 3.28.1 Unknown.
 * @since 3.30.0 Added `llms_save_membership_autoenroll_courses` method.
 * @since 3.30.3 Fixed spelling errors.
 * @since 3.32.0 Update `select2_query_posts` to use llms_filter_input() and allows for querying posts by post status(es).
 * @since 3.33.0 Update `update_student_enrollment` to handle enrollment deletion requests, make sure the input array param 'post_id' field is not empty.
 *               Also always return either a WP_Error on failure or a "success" array on requested action performed.
 * @since 3.33.1 Update `llms_update_access_plans` to use `wp_unslash()` before inserting access plan data.
 * @since 3.37.2 Update `select2_query_posts` to allow filtering posts by instructor.
 * @since 3.37.14 Added `persist_tracking_events()` handler.
 *                Used strict comparison where needed.
 * @since 3.37.15 Update `get_admin_table_data()` and `export_admin_table()` to verify user permissions before processing data.
 * @since 3.39.0 Minor code readability updates to the `validate_coupon_code()` method.
 * @since 5.7.0 Deprecated the `LLMS_AJAX_Handler::add_lesson_to_course()` method with no replacement.
 *              Deprecated the `LLMS_AJAX_Handler::create_lesson()` method with no replacement.
 *              Deprecated the `LLMS_AJAX_Handler::create_section()` method with no replacement.
 */
class LLMS_AJAX_Handler {
	/**
	 * Queue all members of a membership to be enrolled into a specific course
	 *
	 * Triggered from the auto-enrollment tab of a membership.
	 *
	 * @since 3.4.0
	 * @since 3.15.0 Unknown.
	 *
	 * @param array $request Array of request data.
	 * @return array
	 */
	public static function bulk_enroll_membership_into_course( $request ) {

		if ( ! current_user_can( 'manage_lifterlms' ) ) {
			wp_die();
		}

		if ( empty( $request['post_id'] ) || empty( $request['course_id'] ) ) {
			return new WP_Error( 400, __( 'Missing required parameters', 'lifterlms' ) );
		}

		if ( ! current_user_can( 'edit_membership', $request['post_id'] ) || ! current_user_can( 'edit_post', $request['course_id'] ) ) {
			wp_die();
		}

		do_action( 'llms_membership_do_bulk_course_enrollment', $request['post_id'], $request['course_id'] );

		return array(
			'message' => __( 'Members are being enrolled in the background. You may leave this page.', 'lifterlms' ),
		);
	}

	/**
	 * Add or remove a student from a course or membership
	 *
	 * @since 3.0.0
	 * @since 3.4.0 Unknown.
	 *
	 * @param array $request $_REQUEST object.
	 * @return (void|WP_Error)
	 */
	public static function bulk_enroll_students( $request ) {

		if ( ! current_user_can( 'manage_lifterlms' ) ) {
			wp_die();
		}

		if ( empty( $request['post_id'] ) || empty( $request['student_ids'] ) || ! is_array( $request['student_ids'] ) ) {
			return new WP_Error( 400, __( 'Missing required parameters', 'lifterlms' ) );
		}

		if ( ! current_user_can( 'edit_post', $request['post_id'] ) ) {
			wp_die();
		}

		$post_id = intval( $request['post_id'] );

		foreach ( $request['student_ids'] as $id ) {
			llms_enroll_student( intval( $id ), $post_id, 'admin_' . get_current_user_id() );
		}
	}

	/**
	 * Determines if voucher codes already exist.
	 *
	 * @since 5.9.0
	 *
	 * @return void
	 */
	public static function check_voucher_duplicate() {

		if ( ! current_user_can( 'manage_lifterlms' ) ) {
			wp_die();
		}

		$post_id = ! empty( $_REQUEST['postId'] ) ? absint( llms_filter_input( INPUT_POST, 'postId', FILTER_SANITIZE_NUMBER_INT ) ) : 0;
		$codes   = ! empty( $_REQUEST['codes'] ) ? llms_filter_input_sanitize_string( INPUT_POST, 'codes', array( FILTER_REQUIRE_ARRAY ) ) : array();

		if ( ! $post_id || ! $codes ) {
			return new WP_Error( 400, __( 'Missing required parameters', 'lifterlms' ) );
		} elseif ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 401, __( 'Missing required permissions to perform this action.', 'lifterlms' ) );
		}

		$codes = implode(
			',',
			array_map(
				function ( $code ) {
					return sprintf( "'%s'", esc_sql( $code ) );
				},
				array_filter( $codes )
			)
		);

		global $wpdb;
		$table = $wpdb->prefix . 'lifterlms_vouchers_codes';
		$res   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT code FROM $table WHERE code IN( $codes ) AND voucher_id != %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array( $post_id )
			),
			ARRAY_A
		);

		wp_send_json(
			array(
				'success'    => true,
				'duplicates' => $res,
			)
		);
		wp_die();
	}

	/**
	 * Move a Product Access Plan to the trash
	 *
	 * @since 3.0.0
	 * @since 11.1.1 Only trash access plans.
	 *
	 * @param array $request $_REQUEST object.
	 * @return bool|WP_Error WP_Error on error, true if successful.
	 */
	public static function delete_access_plan( $request ) {

		if ( empty( $request['plan_id'] ) ) {
			wp_die();
		}

		$access_plan = llms_get_post( $request['plan_id'] );
		if ( ! $access_plan instanceof LLMS_Access_Plan || ! $access_plan->get( 'product_id' ) ) {
			wp_die();
		}
		if ( ! llms_current_user_can_manage_access_plans( $access_plan->get( 'product_id' ), 'delete' ) ) {
			wp_die();
		}

		if ( ! wp_trash_post( $request['plan_id'] ) ) {

			$err = new WP_Error();
			$err->add( 'error', __( 'There was a problem deleting your access plan, please try again.', 'lifterlms' ) );
			return $err;

		}

		return true;
	}

	/**
	 * Retrieve a new instance of admin table class from a handler string.
	 *
	 * @since 3.37.15
	 * @since 4.7.0 Don't require `LLMS_Admin_Reporting`, it's loaded automatically.
	 *
	 * @param string $handler Unprefixed handler class string. For example "Students" or "Course_Students".
	 * @return object|false Instance of the admin table class or false if the class can't be found.
	 */
	protected static function get_admin_table_instance( $handler ) {

		LLMS_Admin_Reporting::includes();

		$handler = 'LLMS_Table_' . $handler;
		if ( class_exists( $handler ) ) {
			return new $handler();
		}

		return false;
	}

	/**
	 * Load a table handler the current user is allowed to query.
	 *
	 * Most tables require `view_lifterlms_reports`. A table can override
	 * `user_can_access()` when it should follow a different capability, such as
	 * the Orders screen.
	 *
	 * @since 11.0.0
	 *
	 * @param array $request Post data ($_REQUEST).
	 * @return LLMS_Admin_Table|false
	 */
	protected static function get_authorized_admin_table( $request ) {

		if ( empty( $request['handler'] ) ) {
			return false;
		}

		$table = self::get_admin_table_instance( $request['handler'] );
		if ( ! $table || ! $table->user_can_access() ) {
			return false;
		}

		return $table;
	}

	/**
	 * Queue a table export event
	 *
	 * @since 3.15.0
	 * @since 3.28.1 Unknown.
	 * @since 3.37.15 Verify user permissions before processing request data.
	 *
	 * @param array $request Post data ($_REQUEST).
	 * @return array|bool
	 */
	public static function export_admin_table( $request ) {
		$table = self::get_authorized_admin_table( $request );
		if ( ! $table ) {
			wp_die();
		}

		$file = isset( $request['filename'] ) ? $request['filename'] : null;
		return $table->generate_export_file( $request, $file );
	}

	/**
	 * Reload admin tables
	 *
	 * @since 3.2.0
	 * @since 3.37.15 Verify user permissions before processing request data.
	 *                Use `wp_json_encode()` in favor of `json_encode()`.
	 *
	 * @param array $request Post data ($_REQUEST).
	 * @return array
	 */
	public static function get_admin_table_data( $request ) {

		$table = self::get_authorized_admin_table( $request );
		if ( ! $table ) {
			return false;
		}

		$table->get_results( $request );
		return array(
			'args'  => wp_json_encode( $table->get_args() ),
			'thead' => trim( $table->get_thead_html() ),
			'tbody' => trim( $table->get_tbody_html() ),
			'tfoot' => trim( $table->get_tfoot_html() ),
		);
	}

	/**
	 * Store data for the instructors metabox
	 *
	 * @since 3.13.0
	 * @since 3.30.3 Fixed typos.
	 *
	 * @param array $request $_REQUEST object.
	 * @return array
	 */
	public static function instructors_mb_store( $request ) {

		// validate required params.
		if ( ! isset( $request['store_action'] ) ||
			! isset( $request['post_id'] ) ) {
			wp_die();
		}

		if ( ! llms_current_user_can_edit_product( $request['post_id'] ) ) {
			wp_die();
		}

		$post = llms_get_post( $request['post_id'] );

		switch ( $request['store_action'] ) {

			case 'load':
				$instructors = $post->get_instructors();
				break;

			case 'save':
				$instructors = array();
				$existing    = array_map( 'absint', wp_list_pluck( $post->get_instructors(), 'id' ) );

				foreach ( $request['rows'] as $instructor ) {

					foreach ( $instructor as $key => $val ) {

						$new_key                = str_replace( array( 'llms', '_' ), '', $key );
						$new_key                = preg_replace( '/[0-9]+/', '', $new_key );
						$instructor[ $new_key ] = $val;
						unset( $instructor[ $key ] );

					}

					// Only keep existing instructors and users the current user is allowed to view.
					$user_id = isset( $instructor['id'] ) ? absint( $instructor['id'] ) : 0;
					if ( ! in_array( $user_id, $existing, true ) && ! self::can_view_instructor( $user_id ) ) {
						continue;
					}

					$instructors[] = $instructor;

				}

				$instructors = $post->set_instructors( $instructors );

				break;

		}

		$data = array();

		foreach ( $instructors as $instructor ) {

			$new_instructor = array();
			foreach ( $instructor as $key => $val ) {
				if ( 'id' === $key ) {
					// Only include the email address of users the current user is allowed to view.
					$template = self::can_view_instructor( absint( $val ) ) ? '' : '%1$s';
					$val      = llms_make_select2_student_array( array( $val ), $template );
				}
				$new_instructor[ '_llms_' . $key ] = $val;
			}
			$data[] = $new_instructor;
		}

		wp_send_json(
			array(
				'data'    => $data,
				'message' => 'success',
				'success' => true,
			)
		);
	}

	/**
	 * Determines whether the current user is allowed to view a user's identity in the instructors metabox.
	 *
	 * @since 11.1.3
	 *
	 * @param int $user_id WP_User ID of the instructor.
	 * @return bool
	 */
	private static function can_view_instructor( $user_id ) {

		if ( ! $user_id || ! get_userdata( $user_id ) ) {
			return false;
		}

		if ( get_current_user_id() === $user_id ) {
			return true;
		}

		return current_user_can( 'view_others_students' ) || current_user_can( 'view_students', $user_id ) || current_user_can( 'edit_user', $user_id );
	}

	/**
	 * Handle notification display & dismissal.
	 *
	 * @since 3.8.0
	 * @since 3.37.14 Use strict comparison.
	 * @since 7.1.0 Improve notifications query performance by not calculating unneeded found rows.
	 *
	 * @param array $request $_POST data.
	 * @return array
	 */
	public static function notifications_heartbeart( $request ) {

		if ( ! is_user_logged_in() ) {
			wp_die();
		}

		$ret = array(
			'new' => array(),
		);

		if ( ! empty( $request['dismissals'] ) ) {
			foreach ( $request['dismissals'] as $nid ) {
				$noti = new LLMS_Notification( $nid );
				if ( get_current_user_id() === absint( $noti->get( 'subscriber' ) ) ) {
					$noti->set( 'status', 'read' );
				}
			}
		}

		// Get 5 most recent new notifications for the current user.
		$query = new LLMS_Notifications_Query(
			array(
				'per_page'      => 5,
				'statuses'      => 'new',
				'types'         => 'basic',
				'subscriber'    => get_current_user_id(),
				'no_found_rows' => true,
			)
		);

		$ret['new'] = $query->get_notifications();

		return $ret;
	}

	/**
	 * Remove a course from the list of membership auto enrollment courses
	 *
	 * Called from "Auto Enrollment" tab of LLMS Membership Metaboxes.
	 *
	 * @since 3.0.0
	 *
	 * @param array $request $_POST data.
	 * @return (void|WP_Error)
	 */
	public static function membership_remove_auto_enroll_course( $request ) {

		if ( ! current_user_can( 'manage_lifterlms' ) ) {
			wp_die();
		}

		if ( empty( $request['post_id'] ) || empty( $request['course_id'] ) ) {
			return new WP_Error( 'error', __( 'Missing required parameters.', 'lifterlms' ) );
		}

		if ( ! current_user_can( 'edit_membership', $request['post_id'] ) ) {
			wp_die();
		}

		$membership = new LLMS_Membership( $request['post_id'] );

		if ( ! $membership->remove_auto_enroll_course( intval( $request['course_id'] ) ) ) {
			return new WP_Error( 'error', __( 'There was an error removing the course, please try again.', 'lifterlms' ) );
		}
	}

	/**
	 * Verify the current user has enrollment access to a quiz's lesson/course.
	 *
	 * Users with the `manage_lifterlms` capability bypass enrollment checks.
	 * When a quiz_id is provided, also validates that the lesson actually owns
	 * that quiz to prevent authorization bypass via user-controlled keys.
	 * The lesson must also be available to the student: the course must be open and
	 * the lesson must not be restricted by drip settings or prerequisites.
	 *
	 * @since 10.0.2
	 * @since 11.1.0 Check the course time period and the lesson's drip and prerequisite restrictions.
	 *
	 * @param LLMS_Student $student   Student object.
	 * @param int          $lesson_id WP Post ID of the lesson.
	 * @param int          $quiz_id   Optional. WP Post ID of the quiz. When provided the method
	 *                                verifies the lesson's assigned quiz matches this ID.
	 * @return true|WP_Error True if access is granted, WP_Error otherwise.
	 */
	private static function verify_quiz_access( $student, $lesson_id, $quiz_id = 0 ) {

		if ( current_user_can( 'manage_lifterlms' ) ) {
			return true;
		}

		$lesson = llms_get_post( absint( $lesson_id ) );
		if ( ! $lesson || ! is_a( $lesson, 'LLMS_Lesson' ) ) {
			return new WP_Error( 403, __( 'Invalid lesson.', 'lifterlms' ) );
		}

		if ( $quiz_id && absint( $lesson->get( 'quiz' ) ) !== absint( $quiz_id ) ) {
			return new WP_Error( 403, __( 'This quiz does not belong to the specified lesson.', 'lifterlms' ) );
		}

		$lesson_quiz_id = absint( $lesson->get( 'quiz' ) );
		if ( $lesson_quiz_id && ! is_post_publicly_viewable( $lesson_quiz_id ) && ! current_user_can( 'read_post', $lesson_quiz_id ) ) {
			return new WP_Error( 403, __( 'This quiz is not available.', 'lifterlms' ) );
		}

		$course = $lesson->get_course();
		if ( ! $course ) {
			return new WP_Error( 403, __( 'This quiz is not associated with a valid course.', 'lifterlms' ) );
		}

		// As on the quiz page, a quiz can't be taken while its course can't be viewed (draft, private, trashed...).
		$course_id = $course->get( 'id' );
		if ( ! is_post_publicly_viewable( $course_id ) && ! current_user_can( 'read_post', $course_id ) ) {
			return new WP_Error( 403, __( 'This quiz is not available.', 'lifterlms' ) );
		}

		if ( ! $student->is_enrolled( $course_id ) ) {
			return new WP_Error( 403, __( 'You must be enrolled in this course to take this quiz.', 'lifterlms' ) );
		}

		// As on the quiz page, when the site is restricted to a membership the student must be enrolled in it.
		$sitewide_membership_id = llms_is_post_restricted_by_sitewide_membership( $lesson_quiz_id ? $lesson_quiz_id : $lesson->get( 'id' ), $student->get( 'id' ) );
		if ( $sitewide_membership_id && ! $student->is_enrolled( $sitewide_membership_id ) ) {
			return new WP_Error( 403, __( 'You must be a member of this site to take this quiz.', 'lifterlms' ) );
		}

		// Apply the same course time period, drip, and prerequisite restrictions as the quiz page.
		$lesson_id   = $lesson->get( 'id' );
		$user_id     = $student->get( 'id' );
		$restriction = array( 'content_id' => $lesson_id );
		if ( llms_is_post_restricted_by_time_period( $lesson_id, $user_id ) ) {
			$restriction['reason']         = 'course_time_period';
			$restriction['restriction_id'] = $course->get( 'id' );
		} elseif ( llms_is_post_restricted_by_drip_settings( $lesson_id, $user_id ) ) {
			$restriction['reason']         = 'lesson_drip';
			$restriction['restriction_id'] = $lesson_id;
		} else {
			$prereq = llms_is_post_restricted_by_prerequisite( $lesson_id, $user_id );
			if ( $prereq ) {
				$restriction['reason']         = $prereq['type'] . '_prerequisite';
				$restriction['restriction_id'] = $prereq['id'];
			}
		}

		if ( isset( $restriction['reason'] ) ) {
			return new WP_Error( 403, wp_strip_all_tags( llms_get_restriction_message( $restriction ) ) );
		}

		return true;
	}

	/**
	 * Start a Quiz Attempt.
	 *
	 * @since 3.9.0
	 * @since 3.16.4 Unknown.
	 * @since 6.4.0 Make sure attempts limit was not reached.
	 * @since 7.8.0 Use `$attempt->get( 'status' )` instead of the not existing `$attempt->get_status()` method and added `can_be_resumed` param.
	 *
	 * @param array $request $_POST data.
	 *                       required:
	 *                           (string) attempt_key
	 *                           or
	 *                           (int) quiz_id
	 *                           (int) lesson_id.
	 * @return WP_Error|array WP_Error on error or array containing html template of the first question.
	 */
	public static function quiz_start( $request ) {

		$err = new WP_Error();

		$student = llms_get_student();
		if ( ! $student ) {
			$err->add( 400, __( 'You must be logged in to take quizzes.', 'lifterlms' ) );
			return $err;
		}

		$access_lesson_id = isset( $request['lesson_id'] ) ? absint( $request['lesson_id'] ) : null;
		$access_quiz_id   = isset( $request['quiz_id'] ) ? absint( $request['quiz_id'] ) : 0;
		if ( ! $access_lesson_id && ! empty( $request['attempt_key'] ) ) {
			$existing_attempt = $student->quizzes()->get_attempt_by_key( $request['attempt_key'] );
			if ( $existing_attempt ) {
				$access_lesson_id = absint( $existing_attempt->get( 'lesson_id' ) );
			}
		}
		$access_check = self::verify_quiz_access( $student, $access_lesson_id, $access_quiz_id );
		if ( is_wp_error( $access_check ) ) {
			return $access_check;
		}

		// Limit reached?
		if ( isset( $request['quiz_id'] ) && ! ( new LLMS_Quiz( $request['quiz_id'] ) )->is_open() ) {
			$err->add( 400, __( "You've reached the maximum number of attempts for this quiz.", 'lifterlms' ) );
			return $err;
		}

		if ( isset( $request['lesson_id'] ) ) {
			$lesson = llms_get_post( absint( $request['lesson_id'] ) );
			if ( $lesson && is_a( $lesson, 'LLMS_Lesson' ) && $lesson->has_minimum_time() ) {
				$total    = LLMS_Lesson_Time_Tracking::instance()->get_total_seconds( $student->get_id(), $lesson->get( 'id' ) );
				$required = absint( $lesson->get( 'minimum_time' ) );
				if ( $total < $required ) {
					$err->add( 400, __( 'You must spend the required minimum time on the lesson before taking the quiz.', 'lifterlms' ) );
					return $err;
				}
			}
		}

		$attempt = false;
		if ( ! empty( $request['attempt_key'] ) ) {
			$attempt = $student->quizzes()->get_attempt_by_key( $request['attempt_key'] );
		}

		if ( ! $attempt || 'new' !== $attempt->get( 'status' ) ) {

			if ( ! isset( $request['quiz_id'] ) || ! isset( $request['lesson_id'] ) ) {
				$err->add( 400, __( 'There was an error starting the quiz. Please return to the lesson and begin again.', 'lifterlms' ) );
				return $err;
			}

			// Mark the previous attempt as ended if it could be resumed but we're restarting instead.
			$previous_attempt_key = ( new LLMS_Quiz( $request['quiz_id'] ) )->get_student_last_attempt_key();
			if ( $previous_attempt_key ) {
				$previous_attempt = $student->quizzes()->get_attempt_by_key( $previous_attempt_key );
				if ( $previous_attempt && $previous_attempt->can_be_resumed() ) {
					$previous_attempt->end();
				}
			}

			$attempt = LLMS_Quiz_Attempt::init( absint( $request['quiz_id'] ), absint( $request['lesson_id'] ), $student->get( 'id' ) );

		}

		$question_id = $attempt->get_first_question();
		if ( ! $question_id ) {
			$err->add( 404, __( 'Unable to start quiz because the quiz does not contain any questions.', 'lifterlms' ) );
			return $err;
		}

		$attempt->start();
		$html = llms_get_template_ajax(
			'content-single-question.php',
			array(
				'attempt'  => $attempt,
				'question' => llms_get_post( $question_id ),
			)
		);

		$quiz  = $attempt->get_quiz();
		$limit = $quiz->has_time_limit() && ! $student->has_unlimited_quiz_time() ? $quiz->get( 'time_limit' ) : false;

		return array(
			'attempt_key'    => $attempt->get_key(),
			'html'           => $html,
			'time_limit'     => $limit,
			'question_id'    => $question_id,
			'total'          => $attempt->get_count( 'questions' ),
			'can_be_resumed' => $attempt->can_be_resumed(),
		);
	}

	/**
	 * Resume a Quiz Attempt.
	 *
	 * @since 7.8.0
	 *
	 * @param array $request $_POST data.
	 *                       required:
	 *                           (string) attempt_key
	 * @return WP_Error|array WP_Error on error or array containing html template of the first question to be answered.
	 */
	public static function quiz_resume( $request ) {

		$err = new WP_Error();

		$student = llms_get_student();
		if ( ! $student ) {
			$err->add( 400, __( 'You must be logged in to take quizzes.', 'lifterlms' ) );
			return $err;
		}

		if ( ! isset( $request['attempt_key'] ) ) {
			$err->add( 400, __( 'Attempt key is required.', 'lifterlms' ) );
			return $err;
		}

		$attempt = $student->quizzes()->get_attempt_by_key( $request['attempt_key'] );

		if ( empty( $attempt ) ) {
			$err->add( 404, __( 'The requested attempt could not be found.', 'lifterlms' ) );
			return $err;
		}

		$access_check = self::verify_quiz_access( $student, $attempt->get( 'lesson_id' ) );
		if ( is_wp_error( $access_check ) ) {
			return $access_check;
		}

		$quiz = $attempt->get_quiz();
		if ( empty( $quiz ) ) {
			$err->add( 400, __( 'No quiz found.', 'lifterlms' ) );
			return $err;
		}

		if (
			! $attempt->can_be_resumed() ||
			! $attempt->is_last_attempt()
		) {
			$err->add(
				400,
				__(
					'There was an error resuming the quiz. Please return to the lesson and begin again.',
					'lifterlms'
				)
			);
			return $err;
		}

		$question_ids = array_column( $attempt->get_questions(), 'id' );
		if ( ! $question_ids ) {
			$err->add(
				404,
				__( 'Unable to resume quiz because the quiz does not contain any questions.', 'lifterlms' )
			);
			return $err;
		}

		$question_id = $attempt->get( 'current_question_id' ) ? $attempt->get( 'current_question_id' ) : $attempt->get_next_question( null );

		if ( ! $question_id ) {
			return self::quiz_end( $request, $attempt );
		}

		$html = llms_get_template_ajax(
			'content-single-question.php',
			array(
				'attempt'  => $attempt,
				'question' => llms_get_post( $question_id ),
			)
		);

		return array(
			'attempt_key'    => $attempt->get_key(),
			'html'           => $html,
			'question_id'    => $question_id,
			'total'          => $attempt->get_count( 'questions' ),
			'question_ids'   => $question_ids,
			'can_be_resumed' => $attempt->can_be_resumed(),
		);
	}

	/**
	 * AJAX Quiz get question.
	 *
	 * @since 7.8.0
	 *
	 * @param array $request $_POST data.
	 * @return WP_Error|array
	 */
	public static function quiz_get_question( $request ) {
		$err = new WP_Error();

		$student = llms_get_student();
		if ( ! $student ) {
			$err->add( 400, __( 'You must be logged in to take quizzes.', 'lifterlms' ) );
			return $err;
		}

		$required = array( 'attempt_key', 'question_id' );
		foreach ( $required as $key ) {
			if ( empty( $request[ $key ] ) ) {
				$err->add( 400, __( 'Missing required parameters. Could not proceed.', 'lifterlms' ) );
				return $err;
			}
		}

		$attempt_key     = sanitize_text_field( $request['attempt_key'] );
		$question_id     = absint( $request['question_id'] );
		$student_quizzes = $student->quizzes();
		$attempt         = $student_quizzes->get_attempt_by_key( $attempt_key );

		// Don't allow the question to be retrieved if the attempt is not open or can't be resumed.
		if ( ! $attempt || ( ! $attempt->get_quiz()->is_open() && ( ! $attempt->get_quiz()->can_be_resumed() || ! $attempt->can_be_resumed() ) ) ) {
			$err->add( 500, __( 'There was an error retrieving the question. Please return to the lesson and try again.', 'lifterlms' ) );
			return $err;
		}

		$access_check = self::verify_quiz_access( $student, $attempt->get( 'lesson_id' ) );
		if ( is_wp_error( $access_check ) ) {
			return $access_check;
		}

		$question_id = $attempt->get_question( $question_id );

		if ( ! $question_id ) {
			$err->add( 404, __( 'Cannot find the requested question id. Please return to the lesson and try again.', 'lifterlms' ) );
			return $err;
		}

		$html = llms_get_template_ajax(
			'content-single-question.php',
			array(
				'attempt'  => $attempt,
				'question' => llms_get_post( $question_id ),
			)
		);

		return array(
			'html'        => $html,
			'question_id' => $question_id,
		);
	}

	/**
	 * AJAX Quiz answer question.
	 *
	 * @since 3.9.0
	 * @since 3.27.0 Unknown.
	 * @since 6.4.0 Make sure attempts limit was not reached.
	 * @since 11.0.0 End the attempt without recording the answer once the quiz time limit has passed.
	 *
	 * @param array $request $_POST data.
	 * @return WP_Error|string
	 */
	public static function quiz_answer_question( $request ) {

		$err = new WP_Error();

		$student = llms_get_student();
		if ( ! $student ) {
			$err->add( 400, __( 'You must be logged in to take quizzes.', 'lifterlms' ) );
			return $err;
		}

		$required = array( 'attempt_key', 'question_id', 'question_type' );
		foreach ( $required as $key ) {
			if ( ! isset( $request[ $key ] ) ) {
				$err->add( 400, __( 'Missing required parameters. Could not proceed.', 'lifterlms' ) );
				return $err;
			}
		}

		$attempt_key = sanitize_text_field( $request['attempt_key'] );
		$question_id = absint( $request['question_id'] );
		$answer      = array_map( 'stripslashes_deep', isset( $request['answer'] ) ? $request['answer'] : array() );

		$student_quizzes = $student->quizzes();
		$attempt         = $student_quizzes->get_attempt_by_key( $attempt_key );
		if ( ! $attempt || 'incomplete' !== $attempt->get( 'status' ) || ( $attempt->get_quiz()->can_be_resumed() && ! $attempt->can_be_resumed() ) ) {
			$err->add( 500, __( 'There was an error recording your answer. Please return to the lesson and begin again.', 'lifterlms' ) );
			return $err;
		}

		$access_check = self::verify_quiz_access( $student, $attempt->get( 'lesson_id' ) );
		if ( is_wp_error( $access_check ) ) {
			return $access_check;
		}

		/**
		 * Check limit not reached.
		 *
		 * First check whether the quiz is open (so to leverage the `llms_quiz_is_open` filter ),
		 * if not, check also for remaining attempts.
		 *
		 * At this point the current attempt has already been counted (maybe the last allowed),
		 * so we check that the remaining attempt is just greater than -1.
		 */
		$quiz_id = $attempt->get( 'quiz_id' );
		if ( ! ( new LLMS_Quiz( $quiz_id ) )->is_open() &&
				$student_quizzes->get_attempts_remaining_for_quiz( $quiz_id, true ) < 0 ) {
			$err->add( 400, __( "You've reached the maximum number of attempts for this quiz.", 'lifterlms' ) );
			return $err;
		}

		// Out of time: grade the answers recorded within the limit, as the quiz timer does.
		if ( $attempt->has_time_limit_expired() ) {
			return self::quiz_end( $request, $attempt );
		}

		// record the answer.
		$attempt->answer_question( $question_id, $answer );

		if ( isset( $request['via_previous_question'] ) ) {
			$attempt->set( 'current_question_id', $attempt->get_previous_question( $question_id ) );
			$attempt->save();

			return;
		}

		if ( isset( $request['via_exit_quiz'] ) ) {
			$attempt->set( 'current_question_id', $question_id );
			$attempt->save();

			return;
		}

		// get the next question.
		$question_id = $attempt->get_next_question( $question_id );

		// return html for the next question.
		if ( $question_id ) {
			$attempt->set( 'current_question_id', absint( $question_id ) );
			$attempt->save();

			$html = llms_get_template_ajax(
				'content-single-question.php',
				array(
					'attempt'  => $attempt,
					'question' => llms_get_post( $question_id ),
				)
			);

			return array(
				'html'        => $html,
				'question_id' => $question_id,
			);

		} else {

			return self::quiz_end( $request, $attempt );

		}
	}

	/**
	 * End a quiz attempt.
	 *
	 * @since 3.9.0
	 * @since 3.16.0 Unknown.
	 *
	 * @param array                  $request $_POST data.
	 * @param LLMS_Quiz_Attempt|null $attempt The quiz attempt.
	 * @return array
	 */
	public static function quiz_end( $request, $attempt = null ) {

		$err = new WP_Error();

		if ( ! $attempt ) {

			$student = llms_get_student();
			if ( ! $student ) {
				$err->add( 400, __( 'You must be logged in to take quizzes.', 'lifterlms' ) );
				return $err;
			}

			if ( ! isset( $request['attempt_key'] ) ) {
				$err->add( 400, __( 'Missing required parameters. Could not proceed.', 'lifterlms' ) );
				return $err;
			}

			$attempt = $student->quizzes()->get_attempt_by_key( sanitize_text_field( $request['attempt_key'] ) );

			if ( ! $attempt ) {
				$err->add( 404, __( 'The requested attempt could not be found.', 'lifterlms' ) );
				return $err;
			}

			$access_check = self::verify_quiz_access( $student, $attempt->get( 'lesson_id' ) );
			if ( is_wp_error( $access_check ) ) {
				return $access_check;
			}
		}

		// Record the attempt's completion.
		$attempt->end();

		// Setup a redirect.
		$url = add_query_arg(
			array(
				'attempt_key' => $attempt->get_key(),
			),
			get_permalink( $attempt->get( 'quiz_id' ) )
		);

		return array(
			/**
			 * Filter the quiz redirect URL on completion.
			 *
			 * @since Unknown
			 *
			 * @param string            $url     The quiz redirect URL on completion.
			 * @param LLMS_Quiz_Attempt $attempt The quiz attempt.
			 */
			'redirect' => apply_filters( 'llms_quiz_complete_redirect', $url, $attempt ),
		);
	}

	/**
	 * Remove a coupon from an order during checkout
	 *
	 * @since 3.0.0
	 *
	 * @param array $request $_POST data.
	 * @return array|WP_Error
	 */
	public static function remove_coupon_code( $request ) {

		llms()->session->set( 'llms_coupon', false );

		$plan = self::get_checkout_plan( $request['plan_id'] ?? 0 );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		ob_start();
		llms_get_template( 'checkout/form-coupon.php' );
		$coupon_html = ob_get_clean();

		ob_start();
		llms_get_template(
			'checkout/form-gateways.php',
			array(
				'coupon'           => false,
				'gateways'         => llms()->payment_gateways()->get_enabled_payment_gateways(),
				'selected_gateway' => llms()->payment_gateways()->get_default_gateway(),
				'plan'             => $plan,
			)
		);
		$gateways_html = ob_get_clean();

		ob_start();
		llms_get_template(
			'checkout/form-summary.php',
			array(
				'coupon'  => false,
				'plan'    => $plan,
				'product' => $plan->get_product(),
			)
		);
		$summary_html = ob_get_clean();

		return array(
			'coupon_html'   => $coupon_html,
			'gateways_html' => $gateways_html,
			'summary_html'  => $summary_html,
		);
	}

	/**
	 * Retrieves an access plan that the current user can purchase at checkout.
	 *
	 * @since 11.1.2
	 *
	 * @param int $plan_id WP_Post ID of the access plan.
	 * @return LLMS_Access_Plan|WP_Error
	 */
	private static function get_checkout_plan( $plan_id ) {

		$plan = llms_get_post( absint( $plan_id ) );
		if ( ! $plan || 'llms_access_plan' !== $plan->get( 'type' ) ) {
			return new WP_Error( 'error', __( 'Invalid Access Plan ID.', 'lifterlms' ) );
		}

		$purchasable = llms_check_access_plan_purchasable( $plan );

		return is_wp_error( $purchasable ) ? $purchasable : $plan;
	}

	/**
	 * Whether the current user may query a post type.
	 *
	 * Public post types are allowed for anyone who reached this handler.
	 * Certificate templates and awarded certificates are public so they have
	 * permalinks; searching them still requires their edit capability.
	 * Non-public types registered without their own capability map inherit
	 * the generic `edit_posts` capability, which this handler has already
	 * required, so those types also require `manage_lifterlms`. Types with
	 * their own capability map use that `edit_posts` capability.
	 *
	 * @since 10.3.1
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	private static function user_can_query_post_type( $post_type ) {

		$object = get_post_type_object( $post_type );
		if ( ! $object ) {
			return false;
		}

		// Certificates stay public for permalinks. Their edit capability still gates search.
		$requires_cap = ! $object->public || in_array( $post_type, array( 'llms_certificate', 'llms_my_certificate' ), true );
		if ( ! $requires_cap ) {
			return true;
		}

		if ( 'edit_posts' === $object->cap->edit_posts ) {
			return current_user_can( 'manage_lifterlms' );
		}

		return current_user_can( $object->cap->edit_posts );
	}

	/**
	 * Handle Select2 Search boxes for WordPress Posts by Post Type and Post Status.
	 *
	 * @since 3.0.0
	 * @since 3.32.0 Updated to use llms_filter_input().
	 * @since 3.32.0 Posts can be queried by post status(es) via the `$_POST['post_statuses']`.
	 *               By default only the published posts will be queried.
	 * @since 3.37.2 Posts can be 'filtered' by instructor via the `$_POST['instructor_id']`.
	 * @since 5.5.0 Do not encode quotes when sanitizing search term.
	 * @since 5.9.0 Stop using deprecated `FILTER_SANITIZE_STRING`.
	 *
	 * @return void
	 */
	public static function select2_query_posts() {

		global $wpdb;

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die();
		}

		// Grab the search term if it exists.
		$term = llms_filter_input_sanitize_string( INPUT_POST, 'term', array( FILTER_FLAG_NO_ENCODE_QUOTES ) );

		// Get the page.
		$page = llms_filter_input( INPUT_POST, 'page', FILTER_SANITIZE_NUMBER_INT );

		// Get post type(s).
		$post_type        = sanitize_text_field( llms_filter_input_sanitize_string( INPUT_POST, 'post_type' ) );
		$post_types_array = array_filter( array_map( 'trim', explode( ',', $post_type ) ) );
		$post_types_array = array_filter(
			$post_types_array,
			function ( $type ) {
				return self::user_can_query_post_type( $type );
			}
		);

		if ( empty( $post_types_array ) ) {
			echo json_encode(
				array(
					'items'   => array(),
					'more'    => false,
					'success' => true,
				)
			);
			wp_die();
		}

		foreach ( $post_types_array as &$str ) {
			$str = "'" . esc_sql( $str ) . "'";
		}
		unset( $str );
		$post_types = implode( ',', $post_types_array );

		// Get post status(es).
		$post_statuses       = llms_filter_input_sanitize_string( INPUT_POST, 'post_statuses' );
		$post_statuses       = empty( $post_statuses ) ? 'publish' : $post_statuses;
		$post_statuses_array = explode( ',', $post_statuses );
		foreach ( $post_statuses_array as &$str ) {
			$str = "'" . esc_sql( trim( $str ) ) . "'";
		}
		$post_statuses = implode( ',', $post_statuses_array );

		// Filter posts (llms posts) by instructor ID.
		$instructor_id = llms_filter_input( INPUT_POST, 'instructor_id', FILTER_SANITIZE_NUMBER_INT );
		if ( ! empty( $instructor_id ) ) {
			$serialized_iid = serialize(
				array(
					'id' => absint( $instructor_id ),
				)
			);
			$serialized_iid = str_replace( array( 'a:1:{', '}' ), '', $serialized_iid );

			$join = $wpdb->prepare(
				" JOIN $wpdb->postmeta AS m ON p.ID = m.post_id AND m.meta_key = '_llms_instructors' AND m.meta_value LIKE %s",
				'%' . $wpdb->esc_like( $serialized_iid ) . '%'
			);
		} else {
			$join = '';
		}

		$limit = 30;
		$start = $limit * $page;

		if ( $term ) {
			$like = " AND post_title LIKE '%s'";
			$vars = array( '%' . $term . '%', $start, $limit );
		} else {
			$like = '';
			$vars = array( $start, $limit );
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID as ID, p.post_title as post_title, p.post_type as post_type
			 FROM $wpdb->posts as p
			 $join
			 WHERE p.post_type IN ( $post_types )
			   AND p.post_status IN ( $post_statuses )
			       $like
			 ORDER BY post_title
			 LIMIT %d, %d
			",
				$vars
			) // phpcs:ignore -- The number of params is correct, $vars is an array of two elements.
		);// no-cache ok.
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$items = array();

		$grouping = ( count( $post_types_array ) > 1 );

		foreach ( $posts as $post ) {

			// Published quizzes and questions are readable by anyone, but their content is limited to users who can edit them.
			$cap = in_array( $post->post_type, array( 'llms_quiz', 'llms_question' ), true ) ? 'edit_post' : 'read_post';
			if ( ! current_user_can( $cap, $post->ID ) ) {
				continue;
			}

			$item = array(
				'id'   => $post->ID,
				'name' => $post->post_title . ' (' . __( 'ID#', 'lifterlms' ) . ' ' . $post->ID . ')',
			);

			if ( $grouping ) {

				// Setup an object for the optgroup if it's not already set up.
				if ( ! isset( $items[ $post->post_type ] ) ) {
					$obj                       = get_post_type_object( $post->post_type );
					$items[ $post->post_type ] = array(
						'label' => $obj->labels->name,
						'items' => array(),
					);
				}

				$items[ $post->post_type ]['items'][] = $item;

			} else {

				$items[] = $item;

			}
		}

		echo json_encode(
			array(
				'items'   => $items,
				'more'    => count( $items ) === $limit,
				'success' => true,
			)
		);
		wp_die();
	}

	/**
	 * Add or remove a student from a course or membership.
	 *
	 * @since 3.0.0
	 * @since 3.33.0 Handle the delete enrollment request and make sure the $request['post_id'] is not empty.
	 *               Also always return either a WP_Error on failure or a "success" array on action performed.
	 * @since 3.37.14 Use strict comparison.
	 *
	 * @param array $request $_POST data.
	 * @return (WP_Error|array)
	 */
	public static function update_student_enrollment( $request ) {

		if ( ! current_user_can( 'manage_lifterlms' ) ) {
			wp_die();
		}

		if ( empty( $request['student_id'] ) || empty( $request['status'] ) || empty( $request['post_id'] ) ) {
			return new WP_Error( 400, __( 'Missing required parameters', 'lifterlms' ) );
		}

		if ( ! in_array( $request['status'], array( 'add', 'remove', 'delete' ), true ) ) {
			return new WP_Error( 400, __( 'Invalid status', 'lifterlms' ) );
		}

		if ( ! current_user_can( 'edit_post', $request['post_id'] ) ) {
			wp_die();
		}

		$student_id = intval( $request['student_id'] );
		$post_id    = intval( $request['post_id'] );

		switch ( $request['status'] ) {
			case 'add':
				$res = llms_enroll_student( $student_id, $post_id, 'admin_' . get_current_user_id() );
				break;

			case 'remove':
				$res = llms_unenroll_student( $student_id, $post_id, 'cancelled', 'any' );
				break;

			case 'delete':
				$res = llms_delete_student_enrollment( $student_id, $post_id, 'any' );
				break;
		}

		if ( ! $res ) {
			// Translators: %s = action add|remove|delete.
			return new WP_Error( 400, sprintf( __( 'Action "%1$s" failed. Please try again', 'lifterlms' ), $request['status'] ) );
		}

		return array(
			'success' => true,
		);
	}

	/**
	 * Validate a Coupon via the Checkout Form
	 *
	 * @since 3.0.0
	 * @since 3.39.0 Minor changes to code for readability with no changes to function behavior.
	 * @since 4.21.1 Sanitize user-submitted coupon code before outputting in error messages.
	 *
	 * @param array $request $_POST data.
	 * @return array|WP_Error On success, returns an array containing HTML parts used to update the interface of the checkout screen.
	 *                        On error, returns an error object with details of the encountered error.
	 */
	public static function validate_coupon_code( $request ) {

		$error = new WP_Error();

		$request['code'] = ! empty( $request['code'] ) ? sanitize_text_field( $request['code'] ) : '';

		if ( empty( $request['code'] ) ) {

			$error->add( 'error', __( 'Please enter a coupon code.', 'lifterlms' ) );

		} elseif ( empty( $request['plan_id'] ) ) {

			$error->add( 'error', __( 'Please enter a plan ID.', 'lifterlms' ) );

		} else {

			$plan = self::get_checkout_plan( $request['plan_id'] );
			$cid  = llms_find_coupon( $request['code'] );

			if ( ! $cid ) {

				// Translators: %s = coupon code.
				$error->add( 'error', sprintf( __( 'Coupon code "%s" not found.', 'lifterlms' ), $request['code'] ) );

			} elseif ( is_wp_error( $plan ) ) {

				$error->add( 'error', $plan->get_error_message() );

			} else {

				$coupon = new LLMS_Coupon( $cid );
				$valid  = $coupon->is_valid( $request['plan_id'] );

				if ( is_wp_error( $valid ) ) {

					$error = $valid;

				} else {

					llms()->session->set(
						'llms_coupon',
						array(
							'plan_id'   => $request['plan_id'],
							'coupon_id' => $coupon->get( 'id' ),
						)
					);

					ob_start();
					llms_get_template(
						'checkout/form-coupon.php',
						array(
							'coupon' => $coupon,
						)
					);
					$coupon_html = ob_get_clean();

					ob_start();
					llms_get_template(
						'checkout/form-gateways.php',
						array(
							'coupon'           => $coupon,
							'gateways'         => llms()->payment_gateways()->get_enabled_payment_gateways(),
							'selected_gateway' => llms()->payment_gateways()->get_default_gateway(),
							'plan'             => $plan,
						)
					);
					$gateways_html = ob_get_clean();

					ob_start();
					llms_get_template(
						'checkout/form-summary.php',
						array(
							'coupon'  => $coupon,
							'plan'    => $plan,
							'product' => $plan->get_product(),
						)
					);
					$summary_html = ob_get_clean();

					return array(
						'code'          => $coupon->get( 'title' ),
						'coupon_html'   => $coupon_html,
						'gateways_html' => $gateways_html,
						'summary_html'  => $summary_html,
					);

				}
			}
		}

		return $error;
	}

	/**
	 * "API" for the Admin Builder.
	 *
	 * @since 3.13.0
	 * @since 6.0.0 Removed loading of class files that don't instantiate their class in favor of autoloading.
	 *
	 * @param array $request $_POST data.
	 * @return array
	 */
	public static function llms_builder( $request ) {

		return LLMS_Admin_Builder::handle_ajax( $request );
	}

	/**
	 * Save autoenroll courses list for a Membership
	 *
	 * @since 3.30.0
	 * @since 11.1.0 Require `manage_lifterlms` capability.
	 *
	 * @param array $request $_POST data.
	 * @return null|true
	 */
	public static function llms_save_membership_autoenroll_courses( $request ) {

		// Missing required fields.
		if ( empty( $request['post_id'] ) || ! isset( $request['courses'] ) ) {
			wp_die();
		}

		if ( ! current_user_can( 'manage_lifterlms' ) || ! current_user_can( 'edit_membership', $request['post_id'] ) ) {
			wp_die();
		}

		// Not a membership.
		$membership = llms_get_post( $request['post_id'] );
		if ( ! $membership || ! is_a( $membership, 'LLMS_Membership' ) ) {
			wp_die();
		}

		$courses = array_map( 'absint', (array) $request['courses'] );
		$membership->add_auto_enroll_courses( $courses, true );

		return true;
	}

	/**
	 * AJAX handler for creating and updating access plans via the metabox on courses & memberships
	 *
	 * @since 3.29.0
	 * @since 3.33.1 Use `wp_unslash()` before inserting access plan data.
	 *
	 * @param array $request $_POST data.
	 * @return array
	 */
	public static function llms_update_access_plans( $request ) {

		if ( empty( $request['plans'] ) || ! is_array( $request['plans'] ) || empty( $request['post_id'] ) ) {
			wp_die();
		}

		if ( ! llms_current_user_can_manage_access_plans( $request['post_id'] ) ) {
			wp_die();
		}

		$metabox       = new LLMS_Meta_Box_Product();
		$post_id       = absint( $request['post_id'] );
		$metabox->post = get_post( $post_id );

		// Access plans can only be saved for a product (course or membership).
		if ( ! $metabox->post || ! in_array( $metabox->post->post_type, $metabox->screens, true ) ) {
			wp_die();
		}

		// WordPress post fields that are not access plan settings and must never come from the request.
		$disallowed_keys = array_flip( array( 'author', 'comment_status', 'date', 'date_gmt', 'edit_date', 'excerpt', 'modified', 'modified_gmt', 'name', 'parent', 'password', 'ping_status', 'status', 'type' ) );

		$errors = array();

		foreach ( $request['plans'] as $raw_plan_data ) {

			if ( empty( $raw_plan_data ) || ! is_array( $raw_plan_data ) ) {
				continue;
			}

			$raw_plan_data = array_diff_key( wp_unslash( $raw_plan_data ), $disallowed_keys );

			if ( ! empty( $raw_plan_data['id'] ) ) {
				$existing_plan = llms_get_post( absint( $raw_plan_data['id'] ) );
				if ( ! $existing_plan || ! is_a( $existing_plan, 'LLMS_Access_Plan' ) ) {
					$errors[] = new WP_Error( 'invalid-plan', esc_html__( 'Invalid access plan ID.', 'lifterlms' ) );
					continue;
				}
				if ( absint( $existing_plan->get( 'product_id' ) ) !== $post_id ) {
					$errors[] = new WP_Error( 'unauthorized-plan', esc_html__( 'Access plan does not belong to this product.', 'lifterlms' ) );
					continue;
				}
			} elseif ( ! llms_current_user_can_manage_access_plans( $post_id, 'create' ) ) {
				$errors[] = new WP_Error( 'unauthorized-plan', esc_html__( 'You are not allowed to create access plans.', 'lifterlms' ) );
				continue;
			}

			// Ensure we can switch plans that used to be paid to free.
			if ( isset( $raw_plan_data['is_free'] ) && llms_parse_bool( $raw_plan_data['is_free'] ) && ! isset( $raw_plan_data['price'] ) ) {
				$raw_plan_data['price'] = 0;
			}

			// Ensure we can clear the memberships when they are cleared but "Members only" still selected.
			if ( isset( $raw_plan_data['availability'] ) && 'members' === $raw_plan_data['availability'] &&
				( ! isset( $raw_plan_data['availability_restrictions'] ) || ! $raw_plan_data['availability_restrictions'] ) ) {
				$raw_plan_data['availability_restrictions'] = array();
				$raw_plan_data['availability']              = 'open';
			}

			$raw_plan_data['product_id'] = $post_id;

			// retained filter for backwards compat.
			$raw_plan_data = apply_filters( 'llms_access_before_save_plan', $raw_plan_data, $metabox );

			$plan = llms_insert_access_plan( $raw_plan_data );
			if ( is_wp_error( $plan ) ) {
				$errors[ $raw_plan_data['menu_order'] ] = $plan;
			} else {
				// retained hook for backwards compat.
				do_action( 'llms_access_plan_saved', $plan, $raw_plan_data, $metabox );
			}
		}

		return array(
			'errors' => $errors,
			'html'   => $metabox->get_html(),
		);
	}

	/**
	 * AJAX handler for persisting tracking events.
	 *
	 * @since 3.37.14
	 *
	 * @param array $request $_POST data.
	 * @return array|WP_Error
	 */
	public static function persist_tracking_events( $request ) {

		if ( empty( $request['llms-tracking'] ) ) {
			return new WP_Error( 'error', __( 'Missing tracking data.', 'lifterlms' ) );
		}

		$success = llms()->events()->store_tracking_events( wp_unslash( $request['llms-tracking'] ) );

		if ( ! is_wp_error( $success ) ) {
			$success = array(
				'success' => true,
			);
		}

		return $success;
	}

	/**
	 * Handle a lesson time tracking heartbeat.
	 *
	 * @since 10.1.0
	 *
	 * @param array $request POST data from the AJAX request.
	 * @return array|WP_Error
	 */
	public static function lesson_time_heartbeat( $request ) {

		$token = isset( $request['session_token'] ) ? sanitize_text_field( $request['session_token'] ) : '';
		if ( empty( $token ) ) {
			return new WP_Error( 'missing_token', __( 'Session token is required.', 'lifterlms' ) );
		}

		$session = LLMS_Lesson_Time_Tracking::instance()->find_by_token( $token );
		if ( ! $session ) {
			return new WP_Error( 'invalid_session', __( 'Invalid session token.', 'lifterlms' ) );
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return new WP_Error( 'not_logged_in', __( 'You must be logged in.', 'lifterlms' ) );
		}

		if ( absint( $session->get( 'user_id' ) ) !== $user_id ) {
			return new WP_Error( 'invalid_session', __( 'Invalid session.', 'lifterlms' ) );
		}

		if ( $session->get( 'session_end' ) ) {
			return new WP_Error(
				'session_superseded',
				__( 'This session has been replaced. Please reload the page to continue tracking time.', 'lifterlms' ),
				array( 'status' => 409 )
			);
		}

		$now_ts     = current_time( 'timestamp' );
		$start_ts   = strtotime( $session->get( 'session_start' ) );
		$last_hb_ts = strtotime( $session->get( 'last_heartbeat_at' ) );

		$wall_elapsed = $now_ts - $start_ts;
		$delta        = $now_ts - $last_hb_ts;

		$interval   = absint( apply_filters( 'llms_lesson_time_heartbeat_interval', 30 ) );
		$max_credit = absint( apply_filters( 'llms_lesson_time_max_credit_per_heartbeat', 300 ) );
		$tolerance  = $interval;

		$max_heartbeats = (int) ceil( $wall_elapsed / max( 1, $interval / 2 ) );
		$current_count  = absint( $session->get( 'heartbeat_count' ) );
		if ( $current_count + 1 > $max_heartbeats && $max_heartbeats > 0 ) {
			return new WP_Error( 'too_many_heartbeats', __( 'Rate limit exceeded.', 'lifterlms' ) );
		}

		$credit = min( $delta, $max_credit );

		$accumulated = absint( $session->get( 'accumulated_seconds' ) );
		$proposed    = $accumulated + $credit;
		if ( $proposed > $wall_elapsed + $tolerance ) {
			$credit = max( 0, $wall_elapsed + $tolerance - $accumulated );
		}

		$gap_flagged = ( $delta > $interval * 2 );

		$session->set( 'accumulated_seconds', $accumulated + $credit );
		$session->set( 'last_heartbeat_at', current_time( 'mysql' ) );
		$session->set( 'heartbeat_count', $current_count + 1 );
		if ( $gap_flagged ) {
			$session->set( 'flagged_gaps', absint( $session->get( 'flagged_gaps' ) ) + 1 );
		}
		$session->save();

		$lesson_id = absint( $session->get( 'lesson_id' ) );

		LLMS_Lesson_Time_Tracking::instance()->update_cached_time( $user_id, $lesson_id );

		$total    = LLMS_Lesson_Time_Tracking::instance()->get_total_seconds( $user_id, $lesson_id );
		$lesson   = llms_get_post( $lesson_id );
		$required = ( $lesson && $lesson->has_minimum_time() ) ? absint( $lesson->get( 'minimum_time' ) ) : 0;

		return array(
			'total'     => $total,
			'remaining' => max( 0, $required - $total ),
			'met'       => $required > 0 ? $total >= $required : true,
			'credited'  => $credit,
		);
	}

	/**
	 * Handle lesson time session end (fired via sendBeacon on page unload).
	 *
	 * @since 10.1.0
	 *
	 * @param array $request POST data.
	 * @return array|WP_Error
	 */
	public static function lesson_time_end( $request ) {

		$token = isset( $request['session_token'] ) ? sanitize_text_field( $request['session_token'] ) : '';
		if ( empty( $token ) ) {
			return new WP_Error( 'missing_token', __( 'Session token is required.', 'lifterlms' ) );
		}

		$session = LLMS_Lesson_Time_Tracking::instance()->find_by_token( $token );
		if ( ! $session ) {
			return new WP_Error( 'invalid_session', __( 'Invalid session token.', 'lifterlms' ) );
		}

		$user_id = get_current_user_id();
		if ( ! $user_id || absint( $session->get( 'user_id' ) ) !== $user_id ) {
			return new WP_Error( 'invalid_session', __( 'Invalid session.', 'lifterlms' ) );
		}

		if ( $session->get( 'session_end' ) ) {
			return array( 'ended' => true );
		}

		$now_ts     = current_time( 'timestamp' );
		$last_hb_ts = strtotime( $session->get( 'last_heartbeat_at' ) );
		$start_ts   = strtotime( $session->get( 'session_start' ) );
		$delta      = $now_ts - $last_hb_ts;

		$max_credit   = absint( apply_filters( 'llms_lesson_time_max_credit_per_heartbeat', 300 ) );
		$interval     = absint( apply_filters( 'llms_lesson_time_heartbeat_interval', 30 ) );
		$tolerance    = $interval;
		$credit       = min( $delta, $max_credit );
		$accumulated  = absint( $session->get( 'accumulated_seconds' ) );
		$wall_elapsed = $now_ts - $start_ts;

		$proposed = $accumulated + $credit;
		if ( $proposed > $wall_elapsed + $tolerance ) {
			$credit = max( 0, $wall_elapsed + $tolerance - $accumulated );
		}

		$session->set( 'accumulated_seconds', $accumulated + $credit );
		$session->set( 'session_end', current_time( 'mysql' ) );
		$session->set( 'last_heartbeat_at', current_time( 'mysql' ) );
		$session->save();

		$lesson_id = absint( $session->get( 'lesson_id' ) );
		LLMS_Lesson_Time_Tracking::instance()->update_cached_time( $user_id, $lesson_id );

		return array( 'ended' => true );
	}
}

new LLMS_AJAX_Handler();
