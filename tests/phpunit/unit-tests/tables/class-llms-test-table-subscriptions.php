<?php
/**
 * Test the subscriptions reporting table.
 *
 * @package LifterLMS/Tests/Tables
 *
 * @group reporting_tables
 *
 * @since 11.0.0
 */
class LLMS_Test_Table_Subscriptions extends LLMS_UnitTestCase {

	/**
	 * Setup test.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		require_once LLMS_PLUGIN_DIR . 'includes/admin/reporting/tables/llms.table.subscriptions.php';
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		LLMS_Table_Subscriptions::clear_cache();
	}

	/**
	 * Record successful payments on an order.
	 *
	 * @since [version]
	 *
	 * @param LLMS_Order $order Order object.
	 * @param int        $count Number of payments.
	 * @param string     $type  Optional. Payment type. Default 'recurring'.
	 * @return void
	 */
	private function pay( $order, $count, $type = 'recurring' ) {
		for ( $i = 0; $i < $count; $i++ ) {
			$order->record_transaction(
				array(
					'amount'       => 10,
					'payment_type' => $type,
				)
			);
		}
	}

	/**
	 * Get the IDs of the orders returned by the table for the given args.
	 *
	 * @since 11.0.0
	 *
	 * @param array $args Arguments passed to get_results().
	 * @return int[]
	 */
	private function get_result_ids( $args ) {
		$table = new LLMS_Table_Subscriptions();
		$table->get_results( array_merge( array( 'per_page' => 100 ), $args ) );
		return array_map(
			function ( $order ) {
				return $order->get( 'id' );
			},
			$table->get_tbody_data()
		);
	}

	/**
	 * Sorting by a meta column keeps subscriptions missing that meta and lists them last.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_meta_sort_keeps_orders_missing_meta() {

		$plan = $this->get_mock_plan( 25.99, 1 );

		$early = $this->get_mock_order( $plan );
		$late  = $this->get_mock_order( $plan );
		$ended = $this->get_mock_order( $plan );

		update_post_meta( $early->get( 'id' ), '_llms_date_next_payment', '2030-01-01 00:00:00' );
		update_post_meta( $late->get( 'id' ), '_llms_date_next_payment', '2031-01-01 00:00:00' );
		delete_post_meta( $ended->get( 'id' ), '_llms_date_next_payment' );

		$expected_ids = array( $early->get( 'id' ), $late->get( 'id' ), $ended->get( 'id' ) );

		$asc = array_values( array_intersect( $this->get_result_ids( array( 'orderby' => 'next_payment', 'order' => 'ASC' ) ), $expected_ids ) );
		$this->assertSame( $expected_ids, $asc );

		$desc = array_values( array_intersect( $this->get_result_ids( array( 'orderby' => 'next_payment', 'order' => 'DESC' ) ), $expected_ids ) );
		$this->assertSame( array( $late->get( 'id' ), $early->get( 'id' ), $ended->get( 'id' ) ), $desc );
	}

	/**
	 * Sorting by product does not drop subscriptions missing a product title.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_product_sort_keeps_orders_missing_title() {

		$plan    = $this->get_mock_plan( 25.99, 1 );
		$titled  = $this->get_mock_order( $plan );
		$missing = $this->get_mock_order( $plan );

		delete_post_meta( $missing->get( 'id' ), '_llms_product_title' );

		$ids = $this->get_result_ids( array( 'orderby' => 'product', 'order' => 'ASC' ) );

		$this->assertContains( $titled->get( 'id' ), $ids );
		$this->assertContains( $missing->get( 'id' ), $ids );
	}

	/**
	 * The plan cell uses a translated period, and the export cell has no HTML entities.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_plan_period_is_localized_and_export_decodes_entities() {

		$order = $this->get_mock_order( $this->get_mock_plan( 25.99, 1 ) );
		$order->set( 'billing_period', 'month' );
		$order->set( 'billing_frequency', 2 );

		$table = new LLMS_Table_Subscriptions();
		$html  = LLMS_Unit_Test_Util::call_method( $table, 'get_data', array( 'plan', $order ) );

		$this->assertStringContainsString( '2 months', strtolower( wp_strip_all_tags( $html ) ) );

		$export = $table->get_export_data( 'plan', $order );
		$this->assertStringNotContainsString( '&#', $export );
		$this->assertStringNotContainsString( '<', $export );
	}

	/**
	 * The status, course, and month filters narrow the results together.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_filters_combine() {

		$plan_a = $this->get_mock_plan( 25.99, 1 );
		$plan_b = $this->get_mock_plan( 25.99, 1 );

		$match        = $this->get_mock_order( $plan_a );
		$other_status = $this->get_mock_order( $plan_a );
		$other_course = $this->get_mock_order( $plan_b );
		$other_month  = $this->get_mock_order( $plan_a );

		foreach ( array( $match, $other_course, $other_month ) as $order ) {
			$order->set_status( 'llms-failed' );
		}
		$other_status->set_status( 'llms-on-hold' );

		foreach ( array( $match, $other_status, $other_course ) as $order ) {
			wp_update_post( array( 'ID' => $order->get( 'id' ), 'post_date' => '2026-03-10 10:00:00' ) );
		}
		wp_update_post( array( 'ID' => $other_month->get( 'id' ), 'post_date' => '2026-04-10 10:00:00' ) );

		$ids = $this->get_result_ids(
			array(
				'status'  => 'llms-failed',
				'product' => $plan_a->get( 'product_id' ),
				'date'    => '202603',
			)
		);

		$this->assertSame( array( $match->get( 'id' ) ), $ids );
	}

	/**
	 * Status counts cover recurring orders only, and change when an order's status changes.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_status_counts() {

		$recurring = $this->get_mock_order( $this->get_mock_plan( 25.99, 1 ) );
		$this->get_mock_order( $this->get_mock_plan( 25.99, 0 ) );
		$recurring->set_status( 'llms-on-hold' );

		$table  = new LLMS_Table_Subscriptions();
		$counts = LLMS_Unit_Test_Util::call_method( $table, 'get_status_counts' );
		$this->assertSame( array( 'llms-on-hold' => 1 ), $counts );

		$recurring->set_status( 'llms-failed' );
		$counts = LLMS_Unit_Test_Util::call_method( $table, 'get_status_counts' );
		$this->assertSame( array( 'llms-failed' => 1 ), $counts );
	}

	/**
	 * Remaining payments match the order model and sort plans with a set number of payments first.
	 *
	 * Trial payments don't count toward the plan's payments.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_remaining_payments_value_and_sort() {

		$plan = $this->get_mock_plan( 25.99, 1 );
		$plan->set( 'length', 6 );

		$few  = $this->get_mock_order( $plan ); // 6 - 5 = 1 remaining.
		$many = $this->get_mock_order( $plan ); // 6 - 1 = 5 remaining; the trial payment doesn't count.
		$mid  = $this->get_mock_order( $plan ); // 6 - 3 = 3 remaining.
		$this->pay( $few, 5 );
		$this->pay( $many, 1 );
		$this->pay( $many, 1, 'trial' );
		$this->pay( $mid, 2 );
		$this->pay( $mid, 1, 'single' );

		$unlimited = $this->get_mock_order( $this->get_mock_plan( 25.99, 1 ) );

		$table = new LLMS_Table_Subscriptions();
		$table->get_results( array( 'per_page' => 100, 'orderby' => 'remaining_payments', 'order' => 'DESC' ) );
		$rows = $table->get_tbody_data();

		$expected = array( $many->get( 'id' ), $mid->get( 'id' ), $few->get( 'id' ), $unlimited->get( 'id' ) );
		$this->assertSame( $expected, array_values( array_intersect( wp_list_pluck( $rows, 'id' ), $expected ) ) );

		foreach ( $rows as $order ) {
			if ( in_array( $order->get( 'id' ), $expected, true ) ) {
				$this->assertSame( $order->get_remaining_payments(), $table->get_export_data( 'remaining_payments', $order ) ?: false );
			}
		}

		$asc = $this->get_result_ids( array( 'orderby' => 'remaining_payments', 'order' => 'ASC' ) );
		$this->assertSame(
			array( $few->get( 'id' ), $mid->get( 'id' ), $many->get( 'id' ), $unlimited->get( 'id' ) ),
			array_values( array_intersect( $asc, $expected ) )
		);
	}

	/**
	 * Columns hidden through Screen Options keep their cells, marked hidden and without data.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_hidden_columns() {

		$this->get_mock_order( $this->get_mock_plan( 25.99, 1 ) );
		update_user_option( get_current_user_id(), 'managellms_order_page_llms-subscriptionscolumnshidden', array( 'revenue' ) );

		$table = new LLMS_Table_Subscriptions();
		$table->get_results();
		$html = $table->get_tbody_html() . $table->get_thead_html();

		$this->assertMatchesRegularExpression( '/<th class="manage-column revenue column-revenue hidden" id="revenue">/', $html );
		$this->assertMatchesRegularExpression( '/<td class="revenue column-revenue hidden">\s*<\/td>/', $html );
		$this->assertStringNotContainsString( 'column-plan hidden', $html );

		$this->assertArrayNotHasKey( 'order', $table->get_screen_columns() );
		$this->assertArrayHasKey( 'remaining_payments', $table->get_screen_columns() );
	}

}
