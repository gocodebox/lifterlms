<?php
/**
 * Tests for LifterLMS Order Metabox
 *
 * @package LifterLMS/Tests
 *
 * @group admin
 * @group metaboxes
 * @group order_submit
 * @group metaboxes_post_type
 *
 * @since 7.0.0
 */
class LLMS_Test_Meta_Box_Order_Submit extends LLMS_PostTypeMetaboxTestCase {

	/**
	 * Setup test.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();
		$this->main = new LLMS_Meta_Box_Order_Submit();

	}

	/**
	 * Test save() method checking all the editable date fields can be saved.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_save_all_editable_dates_success() {

		$order = $this->get_mock_order();

		$originals = array(
			'_llms_date_trial_end'      => $order->get( 'date_trial_end' ),
			'_llms_date_next_payment'   => $order->get( 'date_next_payment' ),
			'_llms_date_access_expires' => $order->get( 'date_access_expires' ),
		);

		$post_values = array(
			'_llms_date_trial_end'      => array(
				'date'   => '2022-06-20',
				'hour'   => '10',
				'minute' => '00',
			),
			'_llms_date_next_payment'   => array(
				'date'   => '2022-06-21',
				'hour'   => '10',
				'minute' => '00',
			),
			'_llms_date_access_expires' => array(
				'date'   => '2022-06-22',
				'hour'   => '10',
				'minute' => '00',
			),
		);

		$this->mockPostRequest(
			$this->add_nonce_to_array(
				$post_values
			)
		);

		$this->main->save( $order->get( 'id' ) );

		foreach ( $originals as $key => $value ) {
			$this->assertEquals(
				$post_values[ $key ]['date'] . ' ' . sprintf( '%02d', $post_values[ $key ]['hour'] ) . ':' . sprintf( '%02d', $post_values[ $key ]['minute'] ) . ':00',
				$order->get( str_replace( '_llms_', '', $key ) ),
				$key
			);
		}

	}

	/**
	 * Test save() method checking all the editable date fields can be saved, except recurring payment related.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_save_all_editable_dates_success_except_recurring_payment_related() {

		// The order's gateway is not set, so the order does not supports modifying recurring payments.
		$order_id = $this->factory->post->create( array( 'post_type' => 'llms_order' ) );
		$order    = llms_get_post( $order_id );

		$originals = array(
			'_llms_date_trial_end'      => $order->get( 'date_trial_end' ),
			'_llms_date_next_payment'   => $order->get( 'date_next_payment' ),
			'_llms_date_access_expires' => $order->get( 'date_access_expires' ),
		);

		$post_values = array(
			'_llms_date_trial_end'      => array(
				'date'   => '2022-06-20',
				'hour'   => '10',
				'minute' => '00',
			),
			'_llms_date_next_payment'   => array(
				'date'   => '2022-06-21',
				'hour'   => '10',
				'minute' => '00',
			),
			'_llms_date_access_expires' => array(
				'date'   => '2022-06-22',
				'hour'   => '10',
				'minute' => '00',
			),
		);

		$this->mockPostRequest(
			$this->add_nonce_to_array(
				$post_values
			)
		);

		$this->main->save( $order->get( 'id' ) );

		foreach ( $originals as $key => $value ) {
			$this->assertEquals(
				( '_llms_date_access_expires' === $key )
					?
					$post_values[ $key ]['date'] . ' ' . sprintf( '%02d', $post_values[ $key ]['hour'] ) . ':' . sprintf( '%02d', $post_values[ $key ]['minute'] ) . ':00'
					:
					$value, // Dates which are not `_llms_date_access_expires` are not being saved.
				$order->get( str_replace( '_llms_', '', $key ) ),
				$key
			);
		}

	}

	/**
	 * Test meta box view contains editable recurring payment date fields.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_recurring_payments_dates_are_editable() {

		$plan  = $this->get_mock_plan( 25.99, 3, 'lifetime', false, true );
		// This order supports `modify_recurring_payments`.
		$order = $this->get_mock_order( $plan );

		// Setup the metabox post.
		$_post = $this->main->post;
		$this->main->post = get_post( $order->get( 'id' ) );

		$this->assertTrue( $order->supports_modify_recurring_payments() );

		$metabox_view = $this->get_output( array( $this->main, 'output' ) );

		$finds = array(
			'data-llms-editable="_llms_date_next_payment"',
			'data-llms-editable="_llms_date_trial_end"',
		);

		// The above editable fields are present.
		foreach ( $finds as $find ) {
			$this->assertStringContainsString( $find, $metabox_view, $find );
		}

		// Reset the metabox post.
		$this->main->post = $_post;

	}

	/**
	 * Test meta box view doesn't contain editable recurring payment date fields, for orders which do not support recurring payments.
	 *
	 * @since 7.0.0
	 *
	 * @return void
	 */
	public function test_recurring_payments_dates_are_not_editable() {

		$plan  = $this->get_mock_plan( 25.99, 3, 'lifetime', false, true );
		$order = $this->get_mock_order( $plan );
		// The order's gateway is set to something which does not supports modifying recurring payments.
		$order->set( 'payment_gateway', 'garbage' );

		// Setup the metabox post.
		$_post = $this->main->post;
		$this->main->post = get_post( $order->get( 'id' ) );

		$this->assertFalse( $order->supports_modify_recurring_payments() );

		$metabox_view = $this->get_output( array( $this->main, 'output' ) );

		$finds = array(
			'data-llms-editable="_llms_date_next_payment"',
			'data-llms-editable="_llms_date_trial_end"',
		);

		// The above editable fields are not present.
		foreach ( $finds as $find ) {
			$this->assertStringNotContainsString( $find, $metabox_view, $find );
		}

		// Reset the metabox post.
		$this->main->post = $_post;

	}

	/**
	 * Test saving unchanged dates after a timezone change doesn't update the saved dates.
	 *
	 * @return void
	 */
	public function test_save_dates_after_timezone_change() {

		update_option( 'timezone_string', 'UTC' );
		update_option( 'gmt_offset', 0 );

		$plan  = $this->get_mock_plan( 25.99, 1, 'lifetime', false, true );
		$order = $this->get_mock_order( $plan );
		$id    = $order->get( 'id' );

		$order->set( 'date_trial_end', '2030-02-01 10:00:00' );
		$order->set( 'date_next_payment', '2030-02-01 10:00:00' );

		update_option( 'timezone_string', 'America/Chicago' );

		// Submit the dates as displayed in the metabox after the timezone change: 10:00 UTC is 04:00 in Central time.
		$this->mockPostRequest(
			$this->add_nonce_to_array(
				array(
					'_llms_date_trial_end'    => array(
						'date'   => '2030-02-01',
						'hour'   => '04',
						'minute' => '00',
					),
					'_llms_date_next_payment' => array(
						'date'   => '2030-02-01',
						'hour'   => '04',
						'minute' => '00',
					),
				)
			)
		);

		$this->main->save( $id );

		// Unchanged dates aren't saved again.
		$this->assertEquals( '2030-02-01 10:00:00', $order->get( 'date_trial_end' ) );
		$this->assertEquals( '2030-02-01 10:00:00', $order->get( 'date_next_payment' ) );
		$this->assertEquals( strtotime( '2030-02-01 10:00:00 UTC' ), get_post_meta( $id, '_llms_date_next_payment_gmt', true )['gmt'] );

		// A changed date is saved as a local date string in the current timezone.
		$this->mockPostRequest(
			$this->add_nonce_to_array(
				array(
					'_llms_date_next_payment' => array(
						'date'   => '2030-03-01',
						'hour'   => '04',
						'minute' => '00',
					),
				)
			)
		);

		$this->main->save( $id );

		$this->assertEquals( '2030-03-01 04:00:00', $order->get( 'date_next_payment' ) );
		$this->assertEquals( strtotime( '2030-03-01 10:00:00 UTC' ), $order->get_recurring_payment_due_date_for_scheduler() );

	}

}
