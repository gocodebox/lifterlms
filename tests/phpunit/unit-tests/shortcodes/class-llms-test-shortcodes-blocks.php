<?php
/**
 * Test LLMS_Shortcodes_Blocks
 *
 * @group shortcodes
 * @group shortcodes_blocks
 *
 * @since [version]
 */
class LLMS_Test_Shortcodes_Blocks extends LLMS_UnitTestCase {

	/**
	 * Attributes of each run of the test shortcode.
	 *
	 * @var array[]
	 */
	private $runs = array();

	/**
	 * Setup the test case.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		$this->runs = array();
		add_shortcode(
			'llms_test_marker',
			function ( $atts ) {
				$this->runs[] = $atts;
				return 'MARKER';
			}
		);

		LLMS_Forms::instance()->install( true );
		update_option( 'lifterlms_enable_myaccount_registration', 'yes' );
		wp_set_current_user( 0 );

	}

	/**
	 * Tear down the test case.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function tear_down() {

		putenv( 'REQUEST_METHOD' );
		$_POST = array();
		remove_shortcode( 'llms_test_marker' );

		parent::tear_down();

	}

	/**
	 * Posted values re-filled into a block's form and notices are not run as shortcodes by `the_content`.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_render_block_posted_values_are_not_run_as_shortcodes() {

		putenv( 'REQUEST_METHOD=POST' );
		$_POST = array( 'email_address' => '[llms_test_marker field=1]' );
		llms_add_notice( 'The email address "[llms_test_marker notice=1]" is not valid.', 'error' );

		$html = apply_filters( 'the_content', '<!-- wp:llms/registration /-->' );

		$this->assertSame( array(), $this->runs );
		$this->assertStringContainsString( 'value="&#91;llms_test_marker field=1&#93;"', $html );
		$this->assertStringContainsString( '&#91;llms_test_marker notice=1&#93;', $html );

	}

	/**
	 * Inline scripts in block output keep their brackets.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_render_block_keeps_script_brackets() {

		$action = function () {
			echo '<script>var llmsTest = [1,2];</script><p>[x]</p>';
		};
		add_action( 'lifterlms_before_person_register_form', $action );

		$html = apply_filters( 'the_content', '<!-- wp:llms/registration /-->' );

		remove_action( 'lifterlms_before_person_register_form', $action );

		$this->assertStringContainsString( '<script>var llmsTest = [1,2];</script><p>&#91;x&#93;</p>', $html );

	}
}
