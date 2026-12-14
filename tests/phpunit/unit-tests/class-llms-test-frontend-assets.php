<?php
/**
 * LLMS Frontend Assets Tests
 *
 * @package LifterLMS/Tests
 *
 * @group assets
 * @group frontend_assets
 *
 * @since 4.4.0
 * @since 6.0.0 Removed testing of removed items.
 *              - `LLMS_Frontend_Assets::enqueue_inline_script()` method
 *              - `LLMS_Frontend_Assets::is_inline_enqueued()` method
 */
class LLMS_Test_Frontend_Assets extends LLMS_UnitTestCase {

	/**
	 * Setup the test case.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();
		$this->clear_inline_scripts();

	}

	/**
	 * Retrieves a list of enqueued inline scripts from the LLMS_Assets instance.
	 *
	 * @since 5.6.0
	 *
	 * @return array
	 */
	private function get_inline_scripts() {
		return LLMS_Unit_Test_Util::get_private_property_value( llms()->assets, 'inline' );
	}

	/**
	 * Clears enqueued inline scripts.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	private function clear_inline_scripts() {
		LLMS_Unit_Test_Util::set_private_property( llms()->assets, 'inline', array() );		
	}

	/**
	 * Test enqueue_content_protection().
	 *
	 * @since 5.6.0
	 *
	 * @return void
	 */
	public function test_enqueue_content_protection() {

		// Content protection off & user is logged out: no scripts loaded.
		update_option( 'lifterlms_content_protection', 'no' );
		LLMS_Frontend_Assets::enqueue_content_protection();
		$this->assertEquals( array(), $this->get_inline_scripts() );

		// Content protection is on and user is logged out: scripts are loaded.
		update_option( 'lifterlms_content_protection', 'yes' );
		LLMS_Frontend_Assets::enqueue_content_protection();
		$this->assertArrayHasKey( 'llms-integrity', $this->get_inline_scripts() );

		$this->clear_inline_scripts();

		// Admin can bypass restrictions, script is not loaded.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		LLMS_Frontend_Assets::enqueue_content_protection();
		$this->assertEquals( array(), $this->get_inline_scripts() );

		$this->clear_inline_scripts();

		// Student can't copy content.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'student' ) ) );
		LLMS_Frontend_Assets::enqueue_content_protection();
		$this->assertArrayHasKey( 'llms-integrity', $this->get_inline_scripts() );

		$this->clear_inline_scripts();

	}

	/**
	 * Test enqueue_inline_scripts().
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_enqueue_inline_scripts() {

		// Any page.
		LLMS_Unit_Test_Util::call_method( 'LLMS_Frontend_Assets', 'enqueue_inline_scripts' );

		$expected = array(
			'llms-obj'               => 5.0,
			'llms-ajaxurl'           => 10.0,
			'llms-ajax-nonce'        => 10.01,
			'llms-tracking-settings' => 10.02,
			'llms-LLMS-obj'          => 10.03,
			'llms-l10n'              => 10.04,
		);
		$this->assertEquals( $expected, wp_list_pluck( $this->get_inline_scripts(), 'priority' ) );

		// On checkout page.
		LLMS_Install::create_pages();
		$this->go_to( llms_get_page_url( 'checkout' ) );

		LLMS_Unit_Test_Util::call_method( 'LLMS_Frontend_Assets', 'enqueue_inline_scripts' );

		$expected['llms-checkout-urls'] = 10.05;
		$this->assertEquals( $expected, wp_list_pluck( $this->get_inline_scripts(), 'priority' ) );

	}

	/**
	 * Test loop title sizes come from a block theme's h4 styles.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_enqueue_styles_loop_title_from_theme_json() {

		$theme = get_stylesheet();

		switch_theme( 'twentytwentyfive' );
		wp_clean_theme_json_cache();
		LLMS_Frontend_Assets::enqueue_styles();
		$inline = implode( '', (array) wp_styles()->get_data( 'lifterlms-styles', 'after' ) );
		wp_styles()->add_data( 'lifterlms-styles', 'after', array() );

		switch_theme( $theme );
		wp_clean_theme_json_cache();
		LLMS_Frontend_Assets::enqueue_styles();
		$classic = wp_styles()->get_data( 'lifterlms-styles', 'after' );

		$this->assertStringContainsString( '--llms-loop-title-size:var(--wp--preset--font-size--medium);--llms-loop-title-weight:400;--llms-loop-title-line-height:1.125;', $inline );
		$this->assertEmpty( $classic );

	}

	/**
	 * Test that scripts used only by checkout, pricing tables, and the admin load only where needed.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_enqueue_scripts_on_demand() {

		$dequeue = function() {
			foreach ( array( 'llms-form-checkout', 'llms-ajax', 'webui-popover', 'jquery-ui-tooltip', 'jquery-ui-datepicker', 'jquery-ui-slider' ) as $handle ) {
				wp_dequeue_script( $handle );
			}
			wp_dequeue_style( 'webui-popover' );
		};

		LLMS_Install::create_pages();

		// A plain page registers the handles, so dependencies resolve, but enqueues none of them.
		$dequeue();
		$this->go_to( get_permalink( $this->factory->post->create( array( 'post_type' => 'page' ) ) ) );
		LLMS_Frontend_Assets::enqueue_styles();
		LLMS_Frontend_Assets::enqueue_scripts();
		foreach ( array( 'llms-form-checkout', 'llms-ajax', 'webui-popover' ) as $handle ) {
			$this->assertTrue( wp_script_is( $handle, 'registered' ), $handle );
			$this->assertFalse( wp_script_is( $handle, 'enqueued' ), $handle );
		}
		foreach ( array( 'jquery-ui-tooltip', 'jquery-ui-datepicker', 'jquery-ui-slider' ) as $handle ) {
			$this->assertFalse( wp_script_is( $handle, 'enqueued' ), $handle );
		}
		$this->assertFalse( wp_style_is( 'webui-popover', 'enqueued' ) );

		// The checkout page enqueues the checkout script.
		$this->go_to( llms_get_page_url( 'checkout' ) );
		LLMS_Frontend_Assets::enqueue_scripts();
		$this->assertTrue( wp_script_is( 'llms-form-checkout', 'enqueued' ) );

		// The checkout shortcode enqueues it on any page.
		$dequeue();
		do_shortcode( '[lifterlms_checkout]' );
		$this->assertTrue( wp_script_is( 'llms-form-checkout', 'enqueued' ) );

		// A pricing table enqueues the popover.
		$dequeue();
		$course = $this->factory->course->create( array( 'sections' => 0 ) );
		llms_insert_access_plan( array( 'product_id' => $course, 'is_free' => 'yes' ) );
		ob_start();
		lifterlms_template_pricing_table( $course );
		ob_end_clean();
		$this->assertTrue( wp_script_is( 'webui-popover', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'webui-popover', 'enqueued' ) );

	}

	/**
	 * Test get_checkout_urls().
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_get_checkout_urls() {

		// Regular page.
		$this->assertEquals( array(), LLMS_Unit_Test_Util::call_method( 'LLMS_Frontend_Assets', 'get_checkout_urls' ) );

		// Checkout.
		LLMS_Install::create_pages();
		$this->go_to( llms_get_page_url( 'checkout' ) );
		$this->assertEquals( 
			array( 'createPendingOrder', 'confirmPendingOrder' ), 
			array_keys( LLMS_Unit_Test_Util::call_method( 'LLMS_Frontend_Assets', 'get_checkout_urls' ) )
		);

		// Dashboard.
		$this->go_to( llms_get_endpoint_url( 'orders', 123, llms_get_page_url( 'myaccount' ) ) );
		$this->assertEquals( 
			array( 'switchPaymentSource' ), 
			array_keys( LLMS_Unit_Test_Util::call_method( 'LLMS_Frontend_Assets', 'get_checkout_urls' ) )
		);
	}

}
