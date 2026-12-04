<?php
/**
 * Tests for the LLMS_Email class.
 *
 * @package LifterLMS/Tests
 *
 * @group emails
 *
 * @since [version]
 */
class LLMS_Test_Email extends LLMS_UnitTestCase {

	/**
	 * Register a shortcode that marks where it ran.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		add_shortcode(
			'llms_test_probe',
			function () {
				return 'PROBE-EXECUTED';
			}
		);
	}

	/**
	 * Remove the probe shortcode.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function tear_down() {

		remove_shortcode( 'llms_test_probe' );

		parent::tear_down();
	}

	/**
	 * Shortcodes in a student's name are not run when the name is merged into a notification email.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_notification_email_does_not_run_shortcodes_in_merged_name() {

		$user_id = $this->factory->student->create(
			array(
				'first_name' => '[llms_test_probe]',
				'last_name'  => '&#91;llms_test_probe&#93;',
			)
		);

		llms()->notifications()->get_controller( 'student_welcome' )->action_callback( $user_id );

		global $wpdb;
		$notification_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}lifterlms_notifications WHERE trigger_id = 'student_welcome' AND type = 'email' AND user_id = %d ORDER BY id DESC LIMIT 1", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$view            = llms()->notifications()->get_view( new LLMS_Notification( $notification_id ) );

		$mailer = llms()->mailer()->get_email( 'notification' );
		$mailer->set_subject( $view->get_subject() )->set_heading( $view->get_title() )->set_body( $view->get_html() );

		$parts = array(
			'subject' => $mailer->get_subject(),
			'heading' => $mailer->get_heading(),
			'body'    => $mailer->get_content(),
		);

		foreach ( $parts as $part => $text ) {
			$this->assertStringNotContainsString( 'PROBE-EXECUTED', $text, $part );
		}

		// The name is still shown as literal text.
		$this->assertStringContainsString( '[llms_test_probe]', html_entity_decode( $parts['heading'] ) );
		$this->assertStringContainsString( '[llms_test_probe]', html_entity_decode( $parts['body'] ) );
	}

	/**
	 * Shortcodes in merge data are not run, while shortcodes written in the template still are.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_format_string_does_not_run_shortcodes_in_merge_data() {

		$email = llms()->mailer()->get_email( 'notification' );
		$email->add_merge_data( array( '{name}' => '[llms_test_probe]' ) );

		$this->assertSame( 'PROBE-EXECUTED [llms_test_probe]', html_entity_decode( $email->format_string( '[llms_test_probe] {name}' ) ) );

		// Encoded brackets in the subject are decoded only after shortcodes are parsed.
		$email->set_subject( '{name} &#91;llms_test_probe&#93;' );
		$this->assertSame( '[llms_test_probe] [llms_test_probe]', $email->get_subject() );
	}
}
