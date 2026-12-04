<?php
/**
 * Test Quizzes-related methods in the LLMS_AJAX_Handler class.
 *
 * @package LifterLMS/Tests/AJAX
 *
 * @group ajax_quizzes
 * @group ajax
 * @group quizzes
 *
 * @since 6.4.0
 */
class LLMS_Test_AJAX_Handler_Quizzes extends LLMS_UnitTestCase {

	/**
	 * Student instance.
	 *
	 * @var LLMS_Student
	 */
	protected $student;

	/**
	 * Course instance.
	 *
	 * @var LLMS_Course
	 */
	protected $course;

	/**
	 * Quiz's lesson instance.
	 *
	 * @var LLMS_Lesson
	 */
	protected $lesson;

	/**
	 * Quiz instance.
	 *
	 * @var LLMS_Quiz
	 */
	protected $quiz;

	/**
	 * Setup test.
	 *
	 * @since 6.4.0
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		$this->student = $this->get_mock_student();
		// Create new course with quiz.
		$courses        = $this->generate_mock_courses( 1, 1, 1, 1, 1 );
		$this->course   = llms_get_post( $courses[0] );
		$this->lesson   = $this->course->get_lessons()[0];
		$this->quiz     = $this->lesson->get_quiz();

		// Enroll the student so enrollment checks in the AJAX handler pass.
		llms_enroll_student( $this->student->get( 'id' ), $this->course->get( 'id' ) );

	}

	/**
	 * Test quiz_start() when no student logged in.
	 *
	 * @since 6.4.0
	 *
	 * @return void
	 */
	public function test_quiz_start_no_student() {

		wp_set_current_user( 0 );

		$res = LLMS_AJAX_Handler::quiz_start(
			array()
		);

		$this->assertIsWPError( $res );
		$this->assertWPErrorCodeEquals( 400, $res );
		$this->assertWPErrorMessageEquals( 'You must be logged in to take quizzes.', $res );

	}

	/**
	 * Test attempts limit check in quiz_start().
	 *
	 * @since 6.4.0
	 *
	 * @return void
	 */
	public function test_quiz_start_test_attempts_limit() {

		wp_set_current_user( $this->student->get( 'id' ) );

		// Limit quiz's attempts.
		$this->quiz->set( 'limit_attempts', 'yes' );
		$this->quiz->set( 'allowed_attempts', 1 );

		// Record an attempt so to reach the limit.
		$attempt = LLMS_Quiz_Attempt::init(
			$this->quiz->get( 'id' ),
			$this->lesson->get( 'id' ),
			$this->student->get( 'id' )
		);
		$attempt->save();

		$res = LLMS_AJAX_Handler::quiz_start(
			array(
				'quiz_id'   => $this->quiz->get( 'id' ),
				'lesson_id' => $this->lesson->get( 'id' ),
			)
		);

		$this->assertIsWPError( $res );
		$this->assertWPErrorCodeEquals( 400, $res );
		$this->assertWPErrorMessageEquals( "You've reached the maximum number of attempts for this quiz.", $res );

		// Increase the limit.
		$this->quiz->set( 'allowed_attempts', 2 );
		$res = LLMS_AJAX_Handler::quiz_start(
			array(
				'quiz_id'   => $this->quiz->get( 'id' ),
				'lesson_id' => $this->lesson->get( 'id' ),
			)
		);
		// Attempt recorded.
		$this->assertArrayHasKey(
			'attempt_key',
			$res
		);

		// Reset.
		$this->quiz->set( 'limit_attempts', 'no' );
		wp_set_current_user( 0 );

	}

	/**
	 * Test attempts limit check in quiz_answer_question().
	 *
	 * @since 6.4.0
	 *
	 * @return void
	 */
	public function test_quiz_answer_question_test_attempts_limit() {

		wp_set_current_user( $this->student->get( 'id' ) );

		// Start a quiz first.
		$res = LLMS_AJAX_Handler::quiz_start(
			array(
				'quiz_id'   => $this->quiz->get( 'id' ),
				'lesson_id' => $this->lesson->get( 'id' ),
			)
		);

		$attempt_key = $res['attempt_key'];
		$student_quizzes = $this->student->quizzes();

		// Limit quiz's attempts so that this attempt is the last possible.
		$this->quiz->set( 'limit_attempts', 'yes' );
		$this->quiz->set( 'allowed_attempts', $student_quizzes->count_attempts_by_quiz( $this->quiz->get( 'id' ) ) );

		$question = $this->quiz->get_questions()[0];

		$res = LLMS_AJAX_Handler::quiz_answer_question(
			array(
				'question_id'   => $this->quiz->get( 'id' ),
				'attempt_key'   => $attempt_key,
				'question_id'   => $question->get( 'id' ),
				'question_type' => $question->get( 'type' ),
			)
		);
		// Quiz completed, expect an array with 'redirect' key.
		$this->assertArrayHasKey(
			'redirect',
			$res
		);

		// Now increase the limit.
		$this->quiz->set( 'allowed_attempts', $this->quiz->get( 'allowed_attempts' ) + 1 );
		// Start the quiz again.
		$res = LLMS_AJAX_Handler::quiz_start(
			array(
				'quiz_id'   => $this->quiz->get( 'id' ),
				'lesson_id' => $this->lesson->get( 'id' ),
			)
		);
		// Decrease the limit.
		$this->quiz->set( 'allowed_attempts', $this->quiz->get( 'allowed_attempts' ) - 1 );

		$res = LLMS_AJAX_Handler::quiz_answer_question(
			array(
				'question_id'   => $this->quiz->get( 'id' ),
				'attempt_key'   => $attempt_key,
				'question_id'   => $question->get( 'id' ),
				'question_type' => $question->get( 'type' ),
			)
		);

		// The status is "pass" so it won't be possible to answer the question again anyway (500 vs 400).
		$this->assertIsWPError( $res );
		$this->assertWPErrorCodeEquals( 500, $res );
		$this->assertWPErrorMessageEquals( "There was an error recording your answer. Please return to the lesson and begin again.", $res );

		// Reset.
		$this->quiz->set( 'limit_attempts', 'no' );
		wp_set_current_user( 0 );

	}

	/**
	 * Test quiz_answer_question() does not record a correct answer sent after the quiz time limit.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_quiz_answer_question_time_limit() {

		wp_set_current_user( $this->student->get( 'id' ) );

		$this->quiz->set( 'limit_time', 'yes' );
		$this->quiz->set( 'time_limit', 1 );
		$this->quiz->set( 'passing_percent', 65 );

		$question = $this->quiz->get_questions()[0];
		$answer   = array(
			'attempt_key'   => '',
			'question_id'   => $question->get( 'id' ),
			'question_type' => $question->get( 'type' ),
			'answer'        => $question->get_correct_choice(),
		);
		$start    = array(
			'quiz_id'   => $this->quiz->get( 'id' ),
			'lesson_id' => $this->lesson->get( 'id' ),
		);

		// Answered within the limit (including the grace period): graded.
		$answer['attempt_key'] = LLMS_AJAX_Handler::quiz_start( $start )['attempt_key'];
		$attempt               = $this->student->quizzes()->get_attempt_by_key( $answer['attempt_key'] );
		$attempt->set( 'start_date', wp_date( 'Y-m-d H:i:s', time() - 62 ), true );

		$this->assertArrayHasKey( 'redirect', LLMS_AJAX_Handler::quiz_answer_question( $answer ) );
		$attempt = $this->student->quizzes()->get_attempt_by_key( $answer['attempt_key'] );
		$this->assertEquals( 'pass', $attempt->get( 'status' ) );
		$this->assertEquals( 100, $attempt->get( 'grade' ) );

		// Answered 11 seconds after the limit: the attempt ends without the answer.
		$answer['attempt_key'] = LLMS_AJAX_Handler::quiz_start( $start )['attempt_key'];
		$attempt               = $this->student->quizzes()->get_attempt_by_key( $answer['attempt_key'] );
		$attempt->set( 'start_date', wp_date( 'Y-m-d H:i:s', time() - 71 ), true );

		$this->assertArrayHasKey( 'redirect', LLMS_AJAX_Handler::quiz_answer_question( $answer ) );
		$attempt = $this->student->quizzes()->get_attempt_by_key( $answer['attempt_key'] );
		$this->assertEquals( 'fail', $attempt->get( 'status' ) );
		$this->assertEquals( 0, $attempt->get( 'grade' ) );
		$this->assertNotEmpty( $attempt->get( 'end_date' ) );

		// Students allowed unlimited quiz time are graded.
		update_user_option( $this->student->get( 'id' ), 'llms_allow_unlimited_quiz_time', 'yes' );
		$answer['attempt_key'] = LLMS_AJAX_Handler::quiz_start( $start )['attempt_key'];
		$attempt               = $this->student->quizzes()->get_attempt_by_key( $answer['attempt_key'] );
		$attempt->set( 'start_date', wp_date( 'Y-m-d H:i:s', time() - 600 ), true );

		LLMS_AJAX_Handler::quiz_answer_question( $answer );
		$this->assertEquals( 'pass', $this->student->quizzes()->get_attempt_by_key( $answer['attempt_key'] )->get( 'status' ) );

		// Reset.
		delete_user_option( $this->student->get( 'id' ), 'llms_allow_unlimited_quiz_time' );
		$this->quiz->set( 'limit_time', 'no' );
		wp_set_current_user( 0 );

	}

	/**
	 * Test that a student not enrolled in the course cannot start a quiz.
	 *
	 * @since 10.0.2
	 *
	 * @return void
	 */
	public function test_quiz_start_unenrolled_student() {

		$unenrolled = $this->get_mock_student();
		wp_set_current_user( $unenrolled->get( 'id' ) );

		$res = LLMS_AJAX_Handler::quiz_start(
			array(
				'quiz_id'   => $this->quiz->get( 'id' ),
				'lesson_id' => $this->lesson->get( 'id' ),
			)
		);

		$this->assertIsWPError( $res );
		$this->assertWPErrorCodeEquals( 403, $res );

		wp_set_current_user( 0 );

	}

	/**
	 * Test that a student cannot start a quiz when its lesson is restricted by the course time period, drip, or a prerequisite.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_quiz_start_restricted_lesson() {

		wp_set_current_user( $this->student->get( 'id' ) );

		$start = function () {
			return LLMS_AJAX_Handler::quiz_start(
				array(
					'quiz_id'   => $this->quiz->get( 'id' ),
					'lesson_id' => $this->lesson->get( 'id' ),
				)
			);
		};

		// Course closed.
		$this->course->set( 'time_period', 'yes' );
		$this->course->set( 'start_date', date( 'm/d/Y', strtotime( '-7 days' ) ) );
		$this->course->set( 'end_date', date( 'm/d/Y', strtotime( '-1 day' ) ) );
		$this->assertWPErrorCodeEquals( 403, $start() );
		$this->course->set( 'time_period', 'no' );

		// Lesson dripped to a future date.
		$this->lesson->set( 'drip_method', 'date' );
		$this->lesson->set( 'date_available', date( 'm/d/Y', strtotime( '+1 day' ) ) );
		$this->assertWPErrorCodeEquals( 403, $start() );
		$this->lesson->set( 'drip_method', '' );

		// Lesson prerequisite not complete.
		$prereq_course = $this->factory->course->create_and_get( array( 'sections' => 1, 'lessons' => 1, 'quizzes' => 0 ) );
		$prereq_id     = $prereq_course->get_lessons()[0]->get( 'id' );
		llms_enroll_student( $this->student->get( 'id' ), $prereq_course->get( 'id' ) );
		$this->lesson->set( 'has_prerequisite', 'yes' );
		$this->lesson->set( 'prerequisite', $prereq_id );
		$this->assertWPErrorCodeEquals( 403, $start() );

		// Allowed once the prerequisite is complete.
		llms_mark_complete( $this->student->get( 'id' ), $prereq_id, 'lesson' );
		$this->assertArrayHasKey( 'attempt_key', $start() );

		wp_set_current_user( 0 );

	}

	/**
	 * Test that a student cannot start or continue a quiz that isn't published.
	 *
	 * @since 11.1.1
	 *
	 * @return void
	 */
	public function test_quiz_unpublished() {

		wp_set_current_user( $this->student->get( 'id' ) );

		$start = function () {
			return LLMS_AJAX_Handler::quiz_start(
				array(
					'quiz_id'   => $this->quiz->get( 'id' ),
					'lesson_id' => $this->lesson->get( 'id' ),
				)
			);
		};

		$res = $start();
		$this->assertArrayHasKey( 'attempt_key', $res );

		wp_update_post( array( 'ID' => $this->quiz->get( 'id' ), 'post_status' => 'draft' ) );

		$this->assertWPErrorCodeEquals( 403, $start() );
		$this->assertWPErrorCodeEquals(
			403,
			LLMS_AJAX_Handler::quiz_get_question(
				array(
					'attempt_key' => $res['attempt_key'],
					'question_id' => $res['question_id'],
				)
			)
		);

		wp_set_current_user( 0 );

	}

	/**
	 * Test that a student cannot start a quiz while its course is unpublished or the site requires a membership they lack.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_quiz_start_course_unavailable_or_sitewide_membership() {

		wp_set_current_user( $this->student->get( 'id' ) );

		$start = function () {
			return LLMS_AJAX_Handler::quiz_start(
				array(
					'quiz_id'   => $this->quiz->get( 'id' ),
					'lesson_id' => $this->lesson->get( 'id' ),
				)
			);
		};

		// Course unpublished.
		wp_update_post( array( 'ID' => $this->course->get( 'id' ), 'post_status' => 'draft' ) );
		$this->assertWPErrorCodeEquals( 403, $start() );
		wp_update_post( array( 'ID' => $this->course->get( 'id' ), 'post_status' => 'publish' ) );

		// Site restricted to a membership the student is not enrolled in.
		$membership_id = $this->factory->membership->create();
		update_option( 'lifterlms_membership_required', $membership_id );
		$this->assertWPErrorCodeEquals( 403, $start() );

		// Allowed once the student is a member.
		llms_enroll_student( $this->student->get( 'id' ), $membership_id );
		$this->assertArrayHasKey( 'attempt_key', $start() );

		delete_option( 'lifterlms_membership_required' );
		wp_set_current_user( 0 );

	}

	/**
	 * Test that a student cannot finish a quiz attempt after its lesson becomes restricted.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_quiz_end_restricted_lesson() {

		wp_set_current_user( $this->student->get( 'id' ) );

		$start = LLMS_AJAX_Handler::quiz_start(
			array(
				'quiz_id'   => $this->quiz->get( 'id' ),
				'lesson_id' => $this->lesson->get( 'id' ),
			)
		);
		$this->assertArrayHasKey( 'attempt_key', $start );

		$this->lesson->set( 'drip_method', 'date' );
		$this->lesson->set( 'date_available', date( 'm/d/Y', strtotime( '+1 day' ) ) );

		$res = LLMS_AJAX_Handler::quiz_end( array( 'attempt_key' => $start['attempt_key'] ) );
		$this->assertWPErrorCodeEquals( 403, $res );
		$this->assertFalse( llms_is_complete( $this->student->get( 'id' ), $this->lesson->get( 'id' ), 'lesson' ) );

		wp_set_current_user( 0 );

	}

	/**
	 * Test that a student unenrolled mid-session cannot retrieve quiz questions.
	 *
	 * @since 10.0.2
	 *
	 * @return void
	 */
	public function test_quiz_get_question_unenrolled_student() {

		// Start the quiz while still enrolled.
		wp_set_current_user( $this->student->get( 'id' ) );

		$start = LLMS_AJAX_Handler::quiz_start(
			array(
				'quiz_id'   => $this->quiz->get( 'id' ),
				'lesson_id' => $this->lesson->get( 'id' ),
			)
		);

		$this->assertArrayHasKey( 'attempt_key', $start );
		$attempt_key = $start['attempt_key'];
		$question_id = $start['question_id'];

		// Unenroll the student to simulate losing access mid-session.
		llms_unenroll_student( $this->student->get( 'id' ), $this->course->get( 'id' ) );

		$res = LLMS_AJAX_Handler::quiz_get_question(
			array(
				'attempt_key' => $attempt_key,
				'question_id' => $question_id,
			)
		);

		$this->assertIsWPError( $res );
		$this->assertWPErrorCodeEquals( 403, $res );

		wp_set_current_user( 0 );

	}

}
