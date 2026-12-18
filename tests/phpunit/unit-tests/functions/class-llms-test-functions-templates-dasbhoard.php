<?php
/**
 * Test dashboard template functions
 *
 * @package LifterLMS/Tests/Functions
 *
 * @group functions
 * @group functions_template
 * @group functions_template_dashboard
 *
 * @since 6.0.0
 */
class LLMS_Test_Functions_Templates_Dashboard extends LLMS_UnitTestCase {

	/**
	 * Test lifterlms_template_student_dashboard_my_achievements() with no student.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_lifterlms_template_student_dashboard_my_achievements_no_student() {

		wp_set_current_user( null );

		$this->assertOutputEmpty( 'lifterlms_template_student_dashboard_my_achievements' );

	}

	/**
	 * Test lifterlms_template_student_dashboard_my_achievements() when the endpoint is disabled.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_lifterlms_template_student_dashboard_my_achievements_disabled() {

		wp_set_current_user( $this->factory->user->create() );

		update_option( 'lifterlms_myaccount_achievements_endpoint', '' );

		$this->assertOutputEmpty( 'lifterlms_template_student_dashboard_my_achievements' );

	}

	/**
	 * Test lifterlms_template_student_dashboard_my_achievements() when showing a preview.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_lifterlms_template_student_dashboard_my_achievements_preview() {

		wp_set_current_user( $this->factory->user->create() );

		$output = $this->get_output( 'lifterlms_template_student_dashboard_my_achievements', array( true ) );

		$this->assertStringContainsString( '<section class="llms-sd-section llms-my-achievements">', $output );
		$this->assertStringContainsString( '<h3 class="llms-sd-section-title">', $output );
		$this->assertStringContainsString( '<a class="llms-button-secondary wp-element-button" href="?my-achievements">View All My Achievements</a>', $output );

	}

	/**
	 * Test lifterlms_template_student_dashboard_my_achievements() when showing all.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_lifterlms_template_student_dashboard_my_achievements_all() {

		wp_set_current_user( $this->factory->user->create() );

		$output = $this->get_output( 'lifterlms_template_student_dashboard_my_achievements' );

		$this->assertStringContainsString( '<section class="llms-sd-section llms-my-achievements">', $output );

		$this->assertStringNotContainsString( '<h3 class="llms-sd-section-title">', $output );
		$this->assertStringNotContainsString( '<a class="llms-button-secondary wp-element-button" href="?my-achievements">View All My Achievements</a>', $output );

	}

	/**
	 * Test lifterlms_template_student_dashboard_my_certificates() with no student.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_lifterlms_template_student_dashboard_my_certificates_no_student() {

		wp_set_current_user( null );

		$this->assertOutputEmpty( 'lifterlms_template_student_dashboard_my_certificates' );

	}

	/**
	 * Test lifterlms_template_student_dashboard_my_certificates() when the endpoint is disabled.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_lifterlms_template_student_dashboard_my_certificates_disabled() {

		wp_set_current_user( $this->factory->user->create() );

		update_option( 'lifterlms_myaccount_certificates_endpoint', '' );

		$this->assertOutputEmpty( 'lifterlms_template_student_dashboard_my_certificates' );

	}

	/**
	 * Test lifterlms_template_student_dashboard_my_certificates() when showing a preview.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_lifterlms_template_student_dashboard_my_certificates_preview() {

		wp_set_current_user( $this->factory->user->create() );

		$output = $this->get_output( 'lifterlms_template_student_dashboard_my_certificates', array( true ) );

		$this->assertStringContainsString( '<section class="llms-sd-section llms-my-certificates">', $output );
		$this->assertStringContainsString( '<h3 class="llms-sd-section-title">', $output );
		$this->assertStringContainsString( '<a class="llms-button-secondary wp-element-button" href="?my-certificates">View All My Certificates</a>', $output );

	}

	/**
	 * Test lifterlms_template_student_dashboard_my_certificates() when showing all.
	 *
	 * @since 6.0.0
	 *
	 * @return void
	 */
	public function test_lifterlms_template_student_dashboard_my_certificates_all() {

		wp_set_current_user( $this->factory->user->create() );

		$output = $this->get_output( 'lifterlms_template_student_dashboard_my_certificates' );

		$this->assertStringContainsString( '<section class="llms-sd-section llms-my-certificates">', $output );

		$this->assertStringNotContainsString( '<h3 class="llms-sd-section-title">', $output );
		$this->assertStringNotContainsString( '<a class="llms-button-secondary wp-element-button" href="?my-certificates">View All My Certificates</a>', $output );

	}

	/**
	 * Test lifterlms_student_dashboard() layout for a logged in user.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lifterlms_student_dashboard_layout_logged_in() {

		wp_set_current_user( $this->factory->user->create() );

		$output = $this->get_output( 'lifterlms_student_dashboard' );

		$this->assertStringContainsString( 'llms-sd-layout-columns', $output );

	}

	/**
	 * Test lifterlms_student_dashboard() layout when showing the login and registration forms.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lifterlms_student_dashboard_layout_logged_out() {

		wp_set_current_user( null );

		$output = $this->get_output( 'lifterlms_student_dashboard' );

		$this->assertStringContainsString( 'llms-sd-layout-stacked', $output );
		$this->assertStringNotContainsString( 'llms-sd-layout-columns', $output );

	}

	/**
	 * Test lifterlms_student_dashboard() layout for a logged in user viewing the page as a visitor.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_lifterlms_student_dashboard_layout_view_as_visitor() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		// This is how `LLMS_View_Manager` hides the dashboard for the visitor view.
		add_filter( 'llms_display_student_dashboard', '__return_false' );

		$output = $this->get_output( 'lifterlms_student_dashboard' );

		$this->assertStringContainsString( 'llms-sd-layout-stacked', $output );
		$this->assertStringNotContainsString( 'llms-sd-layout-columns', $output );

	}

}
