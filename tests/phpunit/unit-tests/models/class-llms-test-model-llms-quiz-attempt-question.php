<?php
/**
 * Tests for LLMS_Quiz_Attempt_Question.
 *
 * @group quizzes
 * @group quiz_attempt
 *
 * @since 10.2.0
 */
class LLMS_Test_Model_Quiz_Attempt_Question extends LLMS_UnitTestCase {

	/**
	 * Test answer retrieval when the question post has been deleted.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_get_answer_array_deleted_question() {

		$question = new LLMS_Quiz_Attempt_Question(
			array(
				'id'     => 999999,
				'answer' => array( 'foo' ),
				'points' => 1,
			)
		);

		$this->assertEquals( array( 'foo' ), $question->get_answer_array() );
		$this->assertEquals( array(), $question->get_correct_answer_array() );
	}

	/**
	 * A single answer is not announced as a one-item list.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_get_answer_single_is_not_a_list() {

		$question = new LLMS_Quiz_Attempt_Question(
			array(
				'id'     => 999999,
				'answer' => array( 'True' ),
			)
		);

		$this->assertSame( '<div class="llms-quiz-attempt-answer">True</div>', $question->get_answer() );
	}

	/**
	 * Multiple answers stay in a list.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_get_answer_multiple_is_a_list() {

		$question = new LLMS_Quiz_Attempt_Question(
			array(
				'id'     => 999999,
				'answer' => array( 'A', 'B' ),
			)
		);

		$html = $question->get_answer();

		$this->assertStringContainsString( '<ul class="llms-quiz-attempt-answers">', $html );
		$this->assertStringContainsString( '<li class="llms-quiz-attempt-answer">A</li>', $html );
		$this->assertStringContainsString( '<li class="llms-quiz-attempt-answer">B</li>', $html );
	}

	/**
	 * Answer HTML keeps formatting but loses form controls and data attributes, including HTML returned by filters.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_get_answer_strips_form_controls_and_data_attributes() {

		$payload = '<p class="ql-align-center"><strong>Bold</strong></p>'
			. '<div class="llms-quiz-attempt-question" data-question-id="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;">x</div>'
			. '<textarea name="points[1]">99</textarea><button name="llms_quiz_attempt_action" value="llms_attempt_delete">y</button>';

		$question = new LLMS_Quiz_Attempt_Question(
			array(
				'id'     => 999999,
				'answer' => array( $payload ),
			)
		);

		$filtered = function () use ( $payload ) {
			return $payload;
		};

		$results = array( $question->get_answer() );
		add_filter( 'llms_quiz_attempt_question_get_answer_pre', $filtered );
		$results[] = $question->get_answer();
		remove_filter( 'llms_quiz_attempt_question_get_answer_pre', $filtered );

		foreach ( $results as $html ) {
			$this->assertStringContainsString( '<p class="ql-align-center"><strong>Bold</strong></p>', $html );
			$this->assertStringContainsString( '<div class="llms-quiz-attempt-question">x</div>', $html );
			$this->assertStringNotContainsString( 'data-', $html );
			$this->assertStringNotContainsString( '<textarea', $html );
			$this->assertStringNotContainsString( '<button', $html );
		}
	}

	/**
	 * Typed answers don't run as shortcodes when the results are parsed for shortcodes twice, while choice text is unchanged.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_get_answer_typed_answers_are_not_run_as_shortcodes() {

		$runs = 0;
		add_shortcode(
			'llms_test_marker',
			function () use ( &$runs ) {
				++$runs;
				return 'MARKER-RAN';
			}
		);

		// Without a question (or for a question type without choices) the answer is the text the student typed.
		$typed = new LLMS_Quiz_Attempt_Question(
			array(
				'id'     => 999999,
				'answer' => array( '[llms_test_marker]' ),
			)
		);
		$html  = do_shortcode( do_shortcode( $typed->get_answer() ) );

		// Choice text is written by the instructor and is left as is.
		$quiz     = $this->factory->post->create( array( 'post_type' => 'llms_quiz' ) );
		$question = llms_get_post( $quiz )->questions()->create_question( array( 'question_type' => 'choice' ) );
		$question = llms_get_post( $question );
		$choice   = $question->create_choice(
			array(
				'choice'  => '[llms_test_marker]',
				'correct' => true,
			)
		);
		$chosen   = new LLMS_Quiz_Attempt_Question(
			array(
				'id'     => $question->get( 'id' ),
				'answer' => array( $choice ),
			)
		);

		remove_shortcode( 'llms_test_marker' );

		$this->assertSame( 0, $runs );
		$this->assertSame( '<div class="llms-quiz-attempt-answer">[llms_test_marker]</div>', html_entity_decode( $html ) );
		$this->assertSame( '<div class="llms-quiz-attempt-answer">[llms_test_marker]</div>', $chosen->get_answer() );
	}
}
