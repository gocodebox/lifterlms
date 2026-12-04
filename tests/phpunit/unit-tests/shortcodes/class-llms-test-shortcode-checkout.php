<?php
/**
 * Test the [lifterlms_checkout] Shortcode
 *
 * @group shortcodes
 *
 * @since 5.1.0
 */
class LLMS_Test_Shortcode_Checkout extends LLMS_ShortcodeTestCase {

	/**
	 * Setup the test case.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		// Orders for plans that require payment can only use the manual gateway while it's enabled.
		$this->setManualGatewayStatus( 'yes' );

	}

	/**
	 * Test shortcode registration.
	 *
	 * @since 5.1.0
	 *
	 * @return void
	 */
	public function test_registration() {
		$this->assertTrue( shortcode_exists( 'lifterlms_checkout' ) );
	}

	/**
	 * Retrieves the output of {@see LLMS_Shortcode_Checkout::output}.
	 *
	 * @since 7.0.1
	 *
	 * @return string
	 */
	private function get_shortcode_output() {
		return $this->get_output(
			array(
				'LLMS_Shortcode_Checkout',
				'output'
			),
			array( null )
		);
	}

	/**
	 * Determines if the checkout opening wrapper markup is found in the given
	 * output string.
	 *
	 * @since 7.0.1
	 *
	 * @param string $output The output string.
	 */
	private function assertContainsOpeningWrapper( $output ) {
		$this->assertStringContainsString(
			'<div class="llms-checkout-wrapper">',
			$output
		);
	}

	/**
	 * Determines if the checkout closing wrapper markup is found in the given
	 * output string.
	 *
	 * @since 7.0.1
	 *
	 * @param string $output The output string.
	 */
	private function assertContainsClosingWrapper( $output ) {
		$this->assertStringContainsString(
			'</div><!-- .llms-checkout-wrapper -->',
			$output
		);
	}

	/**
	 * Test clean_form_fields.
	 *
	 * @since 5.1.0
	 *
	 * @return void
	 */
	public function test_clean_form_fields() {

		$checks = array(
			'<p></p>'               => '',
			'<p>a</p>'              => '<p>a</p>',
			"\n"                    => '',
			"\t"                    => '',
			"\n\r\t"                => '',
			"<p></p>\n<p>a</p>\r\t" => "<p></p>\n<p>a</p>\r\t",
		);

		foreach ( $checks as $check => $expect ) {
			$this->assertEquals(
				$expect,
				LLMS_Unit_Test_Util::call_method(
					'LLMS_Shortcode_Checkout',
					'clean_form_fields',
					array( $check )
				),
				$check
			);
		}

	}

	/**
	 * Test setup_plan_and_form_atts() method adds redirection hidden field when needed.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_setup_plan_and_form_atts_check_redirection() {

		$plan      = $this->get_mock_plan();
		$contained = '<input class="llms-field-input" id="llms-redirect"'; // Redirect field.

		$atts = LLMS_Unit_Test_Util::call_method(
			'LLMS_Shortcode_Checkout',
			'setup_plan_and_form_atts',
			array(
				$plan->get('id'),
				array(),
			)
		);

		$this->assertStringNotContainsString( $contained, $atts['form_fields'] );

		// Setup a redirect URL for the access plan.
		$plan->set( 'checkout_redirect_type', 'url' );
		$plan->set( 'checkout_redirect_url', 'https://example.com' );
		$atts = LLMS_Unit_Test_Util::call_method(
			'LLMS_Shortcode_Checkout',
			'setup_plan_and_form_atts',
			array(
				$plan->get('id'),
				array(),
			)
		);
		$contained = '<input class="llms-field-input" id="llms-redirect" name="redirect" type="hidden" value="https://example.com" />';
		$this->assertStringContainsString( $contained, $atts['form_fields'] );

		// Untrusted off-site INPUT_GET is ignored; plan setting remains.
		$this->mockGetRequest(
			array(
				'redirect' => 'https://example-redirect-get.com',
			)
		);
		$atts = LLMS_Unit_Test_Util::call_method(
			'LLMS_Shortcode_Checkout',
			'setup_plan_and_form_atts',
			array(
				$plan->get('id'),
				array(),
			)
		);
		$contained = '<input class="llms-field-input" id="llms-redirect" name="redirect" type="hidden" value="https://example.com" />';
		$this->assertStringContainsString( $contained, $atts['form_fields'] );

		// Same-origin INPUT_GET wins over plan setting.
		$local_redirect = home_url( '/local-thanks/' );
		$this->mockGetRequest(
			array(
				'redirect' => $local_redirect,
			)
		);
		$atts = LLMS_Unit_Test_Util::call_method(
			'LLMS_Shortcode_Checkout',
			'setup_plan_and_form_atts',
			array(
				$plan->get('id'),
				array(),
			)
		);
		$contained = '<input class="llms-field-input" id="llms-redirect" name="redirect" type="hidden" value="' . esc_attr( $local_redirect ) . '" />';
		$this->assertStringContainsString( $contained, $atts['form_fields'] );
	}

	/**
	 * Test setup_plan_and_form_atts() method adds redirection hidden field when needed.
	 * Test checkout wrapper on empty cart.
	 *
	 * @since 7.0.0
	 * @since 7.0.1 Updated to use new test utility methods.
	 *
	 * @return void
	 */

	public function test_checkout_wrapper_on_empty_cart() {

		$output = $this->get_shortcode_output();
		$this->assertStringContainsString(
			'Your cart is currently empty.',
			$output
		);
		$this->assertContainsOpeningWrapper( $output );
		$this->assertContainsClosingWrapper( $output );

	}

	/**
	 * Test checkout wrapper on pre checkout error.
	 *
	 * @since 7.0.0
	 * @since 7.0.1 Updated to use new test utility methods.
	 *
	 * @return void
	 */
	public function test_checkout_wrapper_on_pre_checkout_error() {

		$pre_checkout_error = function() {
			return 'Pre checkout error.';
		};
		add_filter( 'lifterlms_pre_checkout_error', $pre_checkout_error );

		$output = $this->get_shortcode_output();
		$this->assertStringContainsString(
			'Pre checkout error.',
			$output
		);
		$this->assertContainsOpeningWrapper( $output );
		$this->assertContainsClosingWrapper( $output );

		remove_filter( 'lifterlms_pre_checkout_error', $pre_checkout_error );

	}


	/**
	 * Test checkout wrapper when invalid access plan is supplied.
	 *
	 * @since 7.0.0
	 * @since 7.0.1 Updated to use new test utility methods.
	 *
	 * @return void
	 */
	public function test_checkout_wrapper_confirm_payment_invalid_plan() {

		$this->mockGetRequest( array( 'plan' => $this->factory->post->create() ) );

		$output = $this->get_shortcode_output();
		$this->assertStringContainsString(
			'Invalid access plan.',
			$output
		);
		$this->assertContainsOpeningWrapper( $output );
		$this->assertContainsClosingWrapper( $output );

	}

	/**
	 * Test the checkout form is not displayed for an access plan whose product is not published.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_output_unpublished_product() {

		$plan = $this->get_mock_plan( 0, 0 );
		wp_update_post( array( 'ID' => $plan->get( 'product_id' ), 'post_status' => 'draft' ) );

		$this->mockGetRequest( array( 'plan' => $plan->get( 'id' ) ) );

		$output = $this->get_shortcode_output();
		$this->assertStringContainsString( 'Invalid access plan.', $output );
		$this->assertStringNotContainsString( 'llms-product-purchase-form', $output );

		wp_update_post( array( 'ID' => $plan->get( 'product_id' ), 'post_status' => 'publish' ) );

		$output = $this->get_shortcode_output();
		$this->assertStringNotContainsString( 'Invalid access plan.', $output );
		$this->assertStringContainsString( 'llms-product-purchase-form', $output );

	}

	/**
	 * Test checkout wrapper on confirm payment when no order is supplied.
	 *
	 * @since 7.0.0
	 * @since 7.0.1 Updated to use new test utility methods.
	 *
	 * @return void
	 */
	public function test_checkout_wrapper_confirm_payment_no_order() {
		global $wp;
		$wpt = $wp;
		$wp->query_vars['confirm-payment'] = true;

		$output = $this->get_shortcode_output();
		$this->assertStringContainsString(
			'Could not locate an order to confirm.',
			$output
		);
		$this->assertContainsOpeningWrapper( $output );
		$this->assertContainsClosingWrapper( $output );

		$wp = $wpt;

	}

	/**
	 * Tests {@see LLMS_Shortcode_Checkout::output} when confirming a payment
	 * for an invalid order.
	 *
	 * @since 7.0.1
	 */
	public function test_output_confirm_payment_invalid_order() {

		global $wp;
		$wpt = $wp;
		$wp->query_vars['confirm-payment'] = true;

		// Fake order.
		$this->mockGetRequest( array(
			'order' => 'order-' . wp_generate_password( 32, false ),
		) );

		$output = $this->get_shortcode_output();
		$this->assertStringContainsString(
			'Could not locate an order to confirm.',
			$output
		);
		$this->assertContainsOpeningWrapper( $output );
		$this->assertContainsClosingWrapper( $output );

		$wp = $wpt;

	}

	/**
	 * Tests {@see LLMS_Shortcode_Checkout::output} when confirming a payment
	 * for an invalid order.
	 *
	 * @since 7.0.1
	 */
	public function test_output_confirm_payment_real_order() {

		global $wp;
		$wpt = $wp;
		$wp->query_vars['confirm-payment'] = true;

		$order = $this->factory->order->create_and_get();

		// Fake order.
		$this->mockGetRequest( array(
			'order' => $order->get( 'order_key' ),
		) );

		$output = $this->get_shortcode_output();
		$this->assertStringContainsString(
			'id="llms-product-purchase-confirm-form"',
			$output
		);

		$wp = $wpt;

	}

	/**
	 * Checkout shortcode attributes cannot choose the included template.
	 *
	 * @since 10.3.2
	 *
	 * @return void
	 */
	public function test_output_ignores_template_attributes() {
		global $wp;
		unset( $wp->query_vars['confirm-payment'] );

		$plan   = $this->get_mock_plan();
		$secret = get_temp_dir() . 'llms-checkout-secret-' . wp_generate_password( 8, false ) . '.php';
		file_put_contents( $secret, '<?php echo "LLMS_SECRET_MARKER";' );

		$this->mockGetRequest(
			array(
				'plan' => $plan->get( 'id' ),
			)
		);

		$output = $this->get_output(
			array(
				'LLMS_Shortcode_Checkout',
				'output',
			),
			array(
				array(
					'cols'          => 1,
					'template_name' => ltrim( wp_normalize_path( $secret ), '/' ),
					'default_path'  => '/',
					'template_path' => '/',
				),
			)
		);

		unlink( $secret );

		$this->assertStringContainsString( 'llms-checkout-cols-1', $output );
		$this->assertStringNotContainsString( 'LLMS_SECRET_MARKER', $output );
		$this->assertDoesNotMatchRegularExpression( '/root:.*:0:0:/', $output );
	}

}
