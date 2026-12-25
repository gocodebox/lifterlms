<?php
/**
 * Test Order Functions
 *
 * @package LifterLMS/Tests/Functions
 *
 * @group orders
 *
 * @group orders
 * @group functions
 * @group functions_orders
 *
 * @since 3.27.0
 * @since 5.0.0 Updated for form handler error codes & install forms on setup.
 * @since 5.4.0 Added tests for `llms_get_possible_order_statuses()`.
 */
class LLMS_Test_Functions_Order extends LLMS_UnitTestCase {

	/**
	 * Test llms_can_gateway_be_used_for_plan (and llms_can_gateway_be_used_for_plan_or_order() for a plan).
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_llms_can_gateway_be_used_for_plan() {

		$plan    = llms_insert_access_plan( array(
			'price'      => 15.99,
			'product_id' => $this->factory->post->create( array( 'post_type' => 'course' ) ),
		) );
		$plan_id = $plan->get( 'id' );

		$gateway           = llms()->payment_gateways()->get_gateway_by_id( 'manual' );
		$orig_supports     = $gateway->supports;
		$gateway->supports = array(
			'single_payments'    => false,
			'recurring_payments' => false,
		);

		// Invalid gateway.
		$this->assertWPErrorCodeEquals( 'gateway-invalid', llms_can_gateway_be_used_for_plan( 'fake', $plan ) );
		$this->assertWPErrorCodeEquals( 'gateway-invalid', llms_can_gateway_be_used_for_plan_or_order( 'fake', $plan, true ) );
		$this->assertFalse( llms_can_gateway_be_used_for_plan_or_order( 'fake', $plan_id ) );

		// Manual not available.
		$this->setManualGatewayStatus( 'no' );
		$this->assertWPErrorCodeEquals( 'gateway-disabled', llms_can_gateway_be_used_for_plan( 'manual', $plan ) );
		$this->assertWPErrorCodeEquals( 'gateway-disabled', llms_can_gateway_be_used_for_plan_or_order( 'manual', $plan, true ) );
		$this->assertFalse( llms_can_gateway_be_used_for_plan_or_order( 'manual', $plan_id ) );

		// The plan requires payment, so the manual gateway must be enabled.
		$this->setManualGatewayStatus( 'yes' );

		// Recurring plan without support.
		$plan->set( 'frequency', 1 );
		$this->assertWPErrorCodeEquals( 'gateway-support-recurring', llms_can_gateway_be_used_for_plan( 'manual', $plan ) );
		$this->assertWPErrorCodeEquals( 'gateway-support-recurring', llms_can_gateway_be_used_for_plan_or_order( 'manual', $plan, true, false ) );
		$this->assertFalse( llms_can_gateway_be_used_for_plan_or_order( 'manual', $plan_id ) );
			
		// One-time plan without support.
		$plan->set( 'frequency', 0 );
		$this->assertWPErrorCodeEquals( 'gateway-support-single', llms_can_gateway_be_used_for_plan( 'manual', $plan ) );
		$this->assertWPErrorCodeEquals( 'gateway-support-single', llms_can_gateway_be_used_for_plan_or_order( 'manual', $plan, true, false ) );
		$this->assertFalse( llms_can_gateway_be_used_for_plan_or_order( 'manual', $plan_id ) );

		// Reset support.
		$gateway->supports = $orig_supports;

		// Recurring okay.
		$plan->set( 'frequency', 1 );
		$this->assertTrue( llms_can_gateway_be_used_for_plan( 'manual', $plan ) );
		$this->asserttrue( llms_can_gateway_be_used_for_plan_or_order( 'manual', $plan_id, false, false ) );

		// Single okay.
		$plan->set( 'frequency', 0 );
		$this->assertTrue( llms_can_gateway_be_used_for_plan( 'manual', $plan ) );
		$this->asserttrue( llms_can_gateway_be_used_for_plan_or_order( 'manual', $plan_id, false, false ) );

	}

	/**
	 * Test llms_can_gateway_be_used_for_plan() for a disabled gateway.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_llms_can_gateway_be_used_for_plan_disabled_gateway() {

		$plan = llms_insert_access_plan( array(
			'price'      => 15.99,
			'product_id' => $this->factory->post->create( array( 'post_type' => 'course' ) ),
		) );

		$gateway = new class() extends LLMS_Payment_Gateway {
			public $id = 'fake-not-enabled';
			public function handle_pending_order( $order, $plan, $person, $coupon = false ) {}
		};
		$this->load_payment_gateway( $gateway, false );

		$this->assertWPErrorCodeEquals( 'gateway-disabled', llms_can_gateway_be_used_for_plan( 'fake-not-enabled', $plan ) );

		$this->unload_payment_gateway( 'fake-not-enabled' );

	}

	/**
	 * Test that the disabled manual gateway can only be used for orders that don't require payment.
	 *
	 * @since 11.1.3
	 *
	 * @return void
	 */
	public function test_llms_can_gateway_be_used_for_plan_disabled_manual_gateway() {

		LLMS_Forms::instance()->install( true );
		$this->setManualGatewayStatus( 'no' );

		// A recurring plan with a free trial: nothing is charged at checkout but later payments are required.
		$plan = $this->get_mock_plan( 25.99, 1, 'lifetime', false, true );
		$plan->set( 'trial_price', 0 );
		$this->assertTrue( $plan->requires_payment() );

		$this->assertWPErrorCodeEquals( 'gateway-disabled', llms_can_gateway_be_used_for_plan( 'manual', $plan ) );

		// Checkout is refused before an account is created.
		$email = 'manual-trial@example.com';
		$setup = llms_setup_pending_order(
			array(
				'plan_id'         => $plan->get( 'id' ),
				'payment_gateway' => 'manual',
				'customer'        => array(
					'email_address'          => $email,
					'email_address_confirm'  => $email,
					'password'               => '12345678',
					'password_confirm'       => '12345678',
					'first_name'             => 'Test',
					'last_name'              => 'Person',
					'llms_billing_address_1' => '123',
					'llms_billing_city'      => 'City',
					'llms_billing_state'     => 'CA',
					'llms_billing_zip'       => '91231',
					'llms_billing_country'   => 'US',
				),
			)
		);
		$this->assertWPErrorCodeEquals( 'gateway-disabled', $setup );
		$this->assertFalse( get_user_by( 'email', $email ) );

		// A coupon that removes every payment lets the disabled manual gateway record the order.
		$coupon = new LLMS_Coupon( 'new', 'free-everything' );
		$coupon->set( 'discount_type', 'percent' );
		$coupon->set( 'coupon_amount', 100 );
		$coupon->set( 'enable_trial_discount', 'yes' );
		$coupon->set( 'trial_amount', 100 );
		$this->assertFalse( $plan->requires_payment( $coupon->get( 'id' ) ) );
		$this->assertTrue( llms_can_gateway_be_used_for_plan( 'manual', $plan, $coupon->get( 'id' ) ) );

		// Free plans can always use the disabled manual gateway.
		$this->assertTrue( llms_can_gateway_be_used_for_plan( 'manual', $this->get_mock_plan( 0 ) ) );

		// Once enabled, the manual gateway can be used for plans that require payment.
		$this->setManualGatewayStatus( 'yes' );
		$this->assertTrue( llms_can_gateway_be_used_for_plan( 'manual', $plan ) );

	}

	/**
	 * Test llms_can_gateway_be_used_for_plan_or_order() for an order. 
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_llms_can_gateway_be_used_for_plan_or_order() {

		// The order's plan requires payment, so it can only be created while the manual gateway is enabled.
		$this->setManualGatewayStatus( 'yes' );
		$order    = $this->factory->order->create_and_get();
		$order_id = $order->get( 'id' );
		$this->setManualGatewayStatus( 'no' );

		$gateway           = llms()->payment_gateways()->get_gateway_by_id( 'manual' );
		$orig_supports     = $gateway->supports;
		$gateway->supports = array(
			'single_payments'    => false,
			'recurring_payments' => false,
		);

		// Invalid gateway.
		$this->assertWPErrorCodeEquals( 'gateway-invalid', llms_can_gateway_be_used_for_plan_or_order( 'fake', $order, true ) );
		$this->assertFalse( llms_can_gateway_be_used_for_plan_or_order( 'fake', $order_id ) );

		// Manual not available.
		$this->assertWPErrorCodeEquals( 'gateway-disabled', llms_can_gateway_be_used_for_plan_or_order( 'manual', $order, true ) );
		$this->assertFalse( llms_can_gateway_be_used_for_plan_or_order( 'manual', $order_id ) );

		// Recurring plan without support.
		$order->set( 'order_type', 'recurring' );
		$this->assertWPErrorCodeEquals( 'gateway-support-recurring', llms_can_gateway_be_used_for_plan_or_order( 'manual', $order, true, false ) );
		$this->assertFalse( llms_can_gateway_be_used_for_plan_or_order( 'manual', $order_id ) );
			
		// One-time plan without support.
		$order->set( 'order_type', 'single' );
		$this->assertWPErrorCodeEquals( 'gateway-support-single', llms_can_gateway_be_used_for_plan_or_order( 'manual', $order, true, false ) );
		$this->assertFalse( llms_can_gateway_be_used_for_plan_or_order( 'manual', $order_id ) );

		// Reset support.
		$gateway->supports = $orig_supports;

		// Recurring okay.
		$order->set( 'frequency', 1 );
		$this->asserttrue( llms_can_gateway_be_used_for_plan_or_order( 'manual', $order_id, false, false ) );

		// Single okay.
		$order->set( 'frequency', 0 );
		$this->asserttrue( llms_can_gateway_be_used_for_plan_or_order( 'manual', $order_id, false, false ) );

	}

	/**
	 * Test llms_can_gateway_be_used_for_plan_or_order() with an invalid post input.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_llms_can_gateway_be_used_for_plan_or_order_invalid_post() {

		$post_id = $this->factory->post->create();
		$this->assertWPErrorCodeEquals( 'post-invalid', llms_can_gateway_be_used_for_plan_or_order( 'manual', $post_id, true ) );
		$this->assertFalse( llms_can_gateway_be_used_for_plan_or_order( 'manual', $post_id ) );

	}

	/**
	 * Test the llms_get_order_by_key() method.
	 *
	 * @since 3.30.1
	 *
	 * @return void
	 */
	public function test_llms_get_order_by_key() {

		// Errors.
		$this->assertTrue( is_null( llms_get_order_by_key( 'arst' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( 'arst', 'order' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( 'arst', 'id' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( 'arst', 'fake' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( '1' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( '1', 'order' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( '1', 'id' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( '1', 'fake' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( 12345 ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( 12345, 'order' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( 12345, 'id' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( 12345, 'fake' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( '' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( '', 'order' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( '', 'id' ) ) );
		$this->assertTrue( is_null( llms_get_order_by_key( '', 'fake' ) ) );

		// Success.
		$order = new LLMS_Order( 'new' );
		$this->assertEquals( $order, llms_get_order_by_key( $order->get( 'order_key' ) ) ); // Default.
		$this->assertEquals( $order, llms_get_order_by_key( $order->get( 'order_key' ), 'order' ) ); // Explicit.
		$this->assertEquals( $order->get( 'id' ), llms_get_order_by_key( $order->get( 'order_key' ), 'id' ) ); // Id.
		$this->assertEquals( $order->get( 'id' ), llms_get_order_by_key( $order->get( 'order_key' ), 'somethingelse' ) ); // Fake.

	}

	/**
	 * Test llms_get_order_status_name().
	 *
	 * @since 3.3.1
	 *
	 * @return void
	 */
	public function test_llms_get_order_status_name() {
		$this->assertNotEmpty( llms_get_order_status_name( 'llms-active' ) );
		$this->assertEquals( 'Active', llms_get_order_status_name( 'llms-active' ) );
		$this->assertEquals( 'wut', llms_get_order_status_name( 'wut' ) );
	}

	/**
	 * Test llms_get_order_statuses().
	 *
	 * @since 3.3.1
	 * @since 3.19.0 Unknown.
	 *
	 * @return void
	 */
	public function test_llms_get_order_statuses() {

		$this->assertTrue( is_array( llms_get_order_statuses() ) );
		$this->assertFalse( empty( llms_get_order_statuses() ) );
		$this->assertEquals( array(
			'llms-completed',
			'llms-active',
			'llms-expired',
			'llms-on-hold',
			'llms-pending-cancel',
			'llms-pending',
			'llms-cancelled',
			'llms-refunded',
			'llms-failed',
		), array_keys( llms_get_order_statuses() ) );

		$this->assertTrue( is_array( llms_get_order_statuses( 'recurring' ) ) );
		$this->assertFalse( empty( llms_get_order_statuses( 'recurring' ) ) );
		$this->assertEquals( array(
			'llms-active',
			'llms-expired',
			'llms-on-hold',
			'llms-pending-cancel',
			'llms-pending',
			'llms-cancelled',
			'llms-refunded',
			'llms-failed',
		), array_keys( llms_get_order_statuses( 'recurring' ) ) );

		$this->assertTrue( is_array( llms_get_order_statuses( 'single' ) ) );
		$this->assertFalse( empty( llms_get_order_statuses( 'single' ) ) );
		$this->assertEquals( array(
			'llms-completed',
			'llms-pending',
			'llms-cancelled',
			'llms-refunded',
			'llms-failed',
		), array_keys( llms_get_order_statuses( 'single' ) ) );

	}

	/**
	 * Test llms_locate_order_for_email_and_plan().
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_llms_locate_order_for_email_and_plan() {

		$order   = new LLMS_Order( 'new' );
		$email   = 'locate_order_for_email_and_plan@fake.tld';
		$plan_id = $this->factory->post->create( array(
			'post_type' => 'llms_access_plan',
		) );

		$order->set( 'plan_id', $plan_id );
		$order->set_status( 'llms-pending' );

		// Invalid email & plan.
		$this->assertNull( llms_locate_order_for_email_and_plan( $email, $plan_id + 1 ) );

		// Invalid email & valid plan.
		$this->assertNull( llms_locate_order_for_email_and_plan( $email, $plan_id ) );

		$order->set( 'billing_email', $email );
		
		// Valid email & invalid plan.
		$this->assertNull( llms_locate_order_for_email_and_plan( $email, $plan_id + 1 ) );

		// Valid email & valid plan.
		$this->assertEquals( $order->get( 'id' ), llms_locate_order_for_email_and_plan( $email, $plan_id ) );

		// Only locates pending orders.
		$order->set_status( 'llms-failed' ); 
		$this->assertNull( llms_locate_order_for_email_and_plan( $email, $plan_id ) );

	}

	/**
	 * Test llms_locate_order_for_user_and_plan() method.
	 *
	 * @since 3.30.1
	 *
	 * @return void
	 */
	public function test_llms_locate_order_for_user_and_plan() {

		$order = new LLMS_Order( 'new' );

		$uid = $this->factory->student->create();
		$pid = $this->factory->post->create( array(
			'post_type' => 'llms_access_plan',
		) );

		// Fake student & fake plan
		$this->assertTrue( is_null( llms_locate_order_for_user_and_plan( $uid + 1, $pid + 1 ) ) );

		// Real student & fake plan
		$this->assertTrue( is_null( llms_locate_order_for_user_and_plan( $uid, $pid + 1 ) ) );

		// Fake student & real plan
		$this->assertTrue( is_null( llms_locate_order_for_user_and_plan( $uid + 1, $pid ) ) );

		// Real student & real plan & no order exists.
		$this->assertTrue( is_null( llms_locate_order_for_user_and_plan( $uid + 1, $pid ) ) );

		// Real student & real plan & order exists.
		$order->set( 'user_id', $uid );
		$order->set( 'plan_id', $pid );
		$this->assertSame( $order->get( 'id' ), llms_locate_order_for_user_and_plan( $uid, $pid ) );

	}

	/**
	 * Unpublished access plans cannot be purchased. The error matches an unavailable plan.
	 *
	 * @since 10.3.1
	 *
	 * @return void
	 */
	public function test_llms_check_access_plan_purchasable_requires_published_status() {

		$free = $this->get_mock_plan( 0, 0 );
		$paid = $this->get_mock_plan( 249, 0 );

		$this->assertTrue( llms_check_access_plan_purchasable( $free ) );
		$this->assertTrue( llms_check_access_plan_purchasable( $paid ) );

		foreach ( array( 'draft', 'pending', 'private' ) as $status ) {
			$free->set( 'status', $status );
			$paid->set( 'status', $status );

			$free_result = llms_check_access_plan_purchasable( $free );
			$paid_result = llms_check_access_plan_purchasable( $paid );

			$this->assertWPErrorCodeEquals( 'plan-not-available', $free_result );
			$this->assertWPErrorCodeEquals( 'plan-not-available', $paid_result );
			$this->assertSame( 'This access plan is not available.', $free_result->get_error_message() );
			$this->assertSame( 'This access plan is not available.', $paid_result->get_error_message() );
		}

		$free->set( 'status', 'publish' );
		$paid->set( 'status', 'publish' );
		$this->assertTrue( llms_check_access_plan_purchasable( $free ) );
		$this->assertTrue( llms_check_access_plan_purchasable( $paid ) );

	}

	/**
	 * Access plans for an unpublished product cannot be purchased.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_llms_check_access_plan_purchasable_requires_published_product() {

		foreach ( array( 0, 249 ) as $price ) {

			$plan       = $this->get_mock_plan( $price, 0 );
			$product_id = $plan->get( 'product_id' );
			$this->assertTrue( llms_check_access_plan_purchasable( $plan ) );

			foreach ( array( 'draft', 'pending', 'private', 'trash' ) as $status ) {
				wp_update_post( array( 'ID' => $product_id, 'post_status' => $status ) );
				clean_post_cache( $product_id );
				$this->assertSame( $status, get_post_status( $product_id ) );
				$this->assertWPErrorCodeEquals( 'product-not-purchasable', llms_check_access_plan_purchasable( $plan ) );
			}

			wp_update_post( array( 'ID' => $product_id, 'post_status' => 'publish' ) );
			$this->assertTrue( llms_check_access_plan_purchasable( $plan ) );

		}

	}

	/**
	 * Databases that can't provide a checkout lock.
	 *
	 * @since 11.1.1
	 *
	 * @return array[]
	 */
	public function provider_locks_unavailable() {
		return array(
			'not supported, the query fails' => array( 'SELECT GET_LOCK_UNSUPPORTED()' ),
			'refused, the query returns NULL' => array( 'SELECT NULL' ),
			'held elsewhere until the timeout' => array( 'SELECT 0' ),
		);
	}

	/**
	 * Test llms_setup_pending_order() still registers and sets up the order when checkout locks are unavailable.
	 *
	 * @since 11.1.1
	 *
	 * @dataProvider provider_locks_unavailable
	 *
	 * @param string $replacement SQL run in place of the lock queries.
	 * @return void
	 */
	public function test_llms_setup_pending_order_without_locks( $replacement ) {

		LLMS_Forms::instance()->install( true );

		$plan = $this->get_mock_plan( 0 );

		$lock_queries = 0;
		$unavailable  = function ( $query ) use ( $replacement, &$lock_queries ) {
			if ( false === strpos( $query, 'GET_LOCK' ) ) {
				return $query;
			}
			++$lock_queries;
			return $replacement;
		};
		add_filter( 'query', $unavailable );

		$email = 'no-locks-' . $lock_queries . wp_generate_password( 6, false ) . '@test.net';

		global $wpdb;
		$show = $wpdb->show_errors();
		ob_start();
		$setup = llms_setup_pending_order(
			array(
				'plan_id'  => $plan->get( 'id' ),
				'customer' => array(
					'email_address'          => $email,
					'email_address_confirm'  => $email,
					'password'               => '12345678',
					'password_confirm'       => '12345678',
					'first_name'             => 'Test',
					'last_name'              => 'Person',
					'llms_billing_address_1' => '123',
					'llms_billing_city'      => 'City',
					'llms_billing_state'     => 'CA',
					'llms_billing_zip'       => '91231',
					'llms_billing_country'   => 'US',
				),
			)
		);
		$output = ob_get_clean();
		$wpdb->show_errors( $show );

		remove_filter( 'query', $unavailable );

		// Both checkout locks were asked for, and neither was available.
		$this->assertSame( 2, $lock_queries );
		$this->assertSame( '', $output );
		$this->assertEquals( array( 'person', 'plan', 'gateway', 'coupon' ), array_keys( $setup ) );
		$this->assertEquals( $email, get_userdata( $setup['person']->get( 'id' ) )->user_email );
	}

	/**
	 * Test llms_setup_pending_order()
	 *
	 * @since 3.27.0
	 * @since 5.0.0 Install forms & Updated expected error code.
	 *              Only logged in users can edit themselves.
	 * @return void
	 */
	public function test_llms_setup_pending_order() {

		LLMS_Forms::instance()->install( true );

		// Enable t&c.
		update_option( 'lifterlms_registration_require_agree_to_terms', 'yes' );
		update_option( 'lifterlms_terms_page_id', 123456789 );

		// Order data to pass to tests.
		// Will be built upon as we go through tests below.
		$order_data = array(
			'plan_id' => '',
			'agree_to_terms' => '',
			'payment_gateway' => '',
			'coupon_code' => '',
			'customer' => array(),
		);

		// Didn't agree to t&c.
		$this->setup_pending_order_fail( $order_data, 'terms-violation' );

		// Agree to t&c for all future tests.
		$order_data['agree_to_terms'] = 'yes';

		// Missing plan id.
		$this->setup_pending_order_fail( $order_data, 'missing-plan-id' );

		// Add a fake plan id.
		$order_data['plan_id'] = 123;
		$this->setup_pending_order_fail( $order_data, 'invalid-plan-id' );

		// Create a real plan and add it to the order data.
		$order_data['plan_id'] = $this->factory->post->create( array(
			'post_type' => 'llms_access_plan',
			'post_title' => 'plan name',
		) );
		update_post_meta( $order_data['plan_id'], '_llms_price', '25.00' );
		$course_id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		update_post_meta( $order_data['plan_id'], '_llms_product_id', $course_id );

		// Fake coupon code.
		$order_data['coupon_code'] = 'coupon';
		$this->setup_pending_order_fail( $order_data, 'coupon-not-found' );

		// Create a real coupon.
		$coupon_id = $this->factory->post->create( array(
			'post_type' => 'llms_coupon',
			'post_title' => 'coupon',
		) );
		// But make it unusable.
		update_post_meta( $coupon_id, '_llms_expiration_date', date( 'm/d/Y', strtotime( '-1 year' ) ) );
		$this->setup_pending_order_fail( $order_data, 'invalid-coupon' );

		// Make the coupon usable.
		update_post_meta( $coupon_id, '_llms_expiration_date', date( 'm/d/Y', strtotime( '+5 years' ) ) );

		// Missing payment gateway.
		$this->setup_pending_order_fail( $order_data, 'missing-gateway-id' );

		// Fake payment gateway.
		$order_data['payment_gateway'] = 'fakeway';
		$this->setup_pending_order_fail( $order_data, 'gateway-invalid' );

		// Real payment gateway, disabled.
		$order_data['payment_gateway'] = 'manual';
		$this->setManualGatewayStatus( 'no' );
		$this->setup_pending_order_fail( $order_data, 'gateway-disabled' );

		// Real payment gateway, enabled.
		$this->setManualGatewayStatus( 'yes' );

		// No customer data.
		$this->setup_pending_order_fail( $order_data, 'missing-customer' );

		// Most customer data but missing required email confirm field.
		$order_data['customer'] = array(
			'user_login' => 'arstehnarst',
			'email_address' => 'arstinhasrteinharst@test.net',
			'password' => '12345678',
			'password_confirm' => '12345678',
			'first_name' => 'Test',
			'last_name' => 'Person',
			'llms_billing_address_1' => '123',
			'llms_billing_address_2' => '123',
			'llms_billing_city' => 'City',
			'llms_billing_state' => 'CA',
			'llms_billing_zip' => '91231',
			'llms_billing_country' => 'US',
			'llms_phone' => '1234567890',
		);

		// Missing required field.
		$this->setup_pending_order_fail( $order_data, 'llms-form-missing-required' );

		// Existing user who's already enrolled.
		$uid = $this->factory->user->create( array( 'role' => 'student' ) );
		wp_set_current_user( $uid );
		$order_data['customer']['email_address_confirm'] = 'arstinhasrteinharst@test.net';
		$order_data['customer']['user_id'] = $uid;
		llms_enroll_student( $uid, $course_id );
		$this->setup_pending_order_fail( $order_data, 'already-enrolled' );

		// Enrolled by an overlapping request, so this request's cached enrollment status is stale.
		$uid_2 = $this->factory->user->create( array( 'role' => 'student' ) );
		wp_set_current_user( $uid_2 );
		$order_data['customer']['user_id']               = $uid_2;
		$order_data['customer']['email_address']         = 'second-student@test.net';
		$order_data['customer']['email_address_confirm'] = 'second-student@test.net';
		$this->assertFalse( llms_is_user_enrolled( $uid_2, $course_id ) );
		llms_update_user_postmeta( $uid_2, $course_id, '_status', 'enrolled' );
		$this->setup_pending_order_fail( $order_data, 'already-enrolled' );

		// This should return an array of details we need to create a new order!
		unset( $order_data['customer']['user_id'] );
		wp_set_current_user( null );
		$order_data['customer']['email_address'] = 'arstarst@ats.net';
		$order_data['customer']['email_address_confirm'] = 'arstarst@ats.net';
		$setup = llms_setup_pending_order( $order_data );
		$this->assertEquals( array( 'person', 'plan', 'gateway', 'coupon' ), array_keys( $setup ) );

	}

	/**
	 * Test llms_get_possible_order_statuses() function for a recurring order.
	 *
	 * @since 5.4.0
	 *
	 * @return void
	 */
	public function test_get_possible_recurring_order_statuses() {
		$order = $this->get_mock_order();
		$this->assertTrue( $order->is_recurring() );
		$this->assertEquals(
			llms_get_order_statuses( 'recurring' ),
			llms_get_possible_order_statuses( $order )
		);
	}

	/**
	 * Test llms_get_possible_order_statuses() function for a single order.
	 *
	 * @since 5.4.0
	 *
	 * @return void
	 */
	public function test_get_possible_single_order_statuses() {
		$order = $this->get_mock_order();
		$order->set( 'order_type', 'single' );
		$this->assertFalse( $order->is_recurring() );
		$this->assertEquals(
			llms_get_order_statuses( 'single' ),
			llms_get_possible_order_statuses( $order )
		);
	}

	/**
	 * Test llms_get_possible_order_statuses() function for a recurring order with deleted product.
	 *
	 * @since 5.4.0
	 *
	 * @return void
	 */
	public function test_get_possible_recurring_order_statuses_deleted_product() {

		$order = $this->get_mock_order();

		// Delete product.
		wp_delete_post( $order->get( 'product_id' ) );

		$this->assertTrue( $order->is_recurring() );
		$this->assertEquals(
			array(
				'llms-expired',
				'llms-cancelled',
				'llms-refunded',
				'llms-failed',
			),
			array_keys( llms_get_possible_order_statuses( $order ) )
		);

	}

	/**
	 * Test llms_get_possible_order_statuses() function for a single with deleted product.
	 *
	 * @since 5.4.0
	 *
	 * @return void
	 */
	public function test_get_possible_single_order_statuses_deleted_product() {

		$order = $this->get_mock_order();
		$order->set( 'order_type', 'single' );

		// Delete product.
		wp_delete_post( $order->get( 'product_id' ) );

		$this->assertFalse( $order->is_recurring() );
		$this->assertEquals(
			llms_get_order_statuses( 'single' ),
			llms_get_possible_order_statuses( $order )
		);

	}


	/**
	 * Test llms_setup_pending_order() failure
	 *
	 * @since 3.27.0
	 * @since 4.9.0 Remove default optional value from `$order_data` arg for php8 compat.
	 *
	 * @param array  $order_data    Array of order data to pass to `llms_setup_pending_order()`.
	 * @param string $expected_code Expected error code.
	 * @return void
	 */
	private function setup_pending_order_fail( $order_data, $expected_code ) {

		$setup = llms_setup_pending_order( $order_data );
		$this->assertTrue( is_wp_error( $setup ) );
		$this->assertEquals( $expected_code, $setup->get_error_code() );

	}

	/**
	 * Test llms_get_already_enrolled_message().
	 *
	 * @return void
	 */
	public function test_llms_get_already_enrolled_message() {

		$course_id = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$plan      = llms_insert_access_plan( array(
			'price'      => 10,
			'product_id' => $course_id,
		) );

		$message = llms_get_already_enrolled_message( $plan );
		$this->assertStringContainsString( 'href="' . get_permalink( $course_id ) . '"', $message );
		$this->assertStringNotContainsString( 'dashboard', $message );

		// Filter can change the message.
		$handler = function( $message, $filtered_plan, $product ) use ( $plan, $course_id ) {
			$this->assertSame( $plan, $filtered_plan );
			$this->assertSame( $course_id, $product->get( 'id' ) );
			return 'Custom';
		};
		add_filter( 'llms_checkout_enrolled_notice', $handler, 10, 3 );
		$this->assertSame( 'Custom', llms_get_already_enrolled_message( $plan ) );
		remove_filter( 'llms_checkout_enrolled_notice', $handler, 10 );

	}

}
