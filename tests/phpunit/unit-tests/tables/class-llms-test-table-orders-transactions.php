<?php
/**
 * Test the orders & transactions reporting table.
 *
 * @package LifterLMS/Tests/Tables
 *
 * @group reporting_tables
 *
 * @since 11.0.0
 */
class LLMS_Test_Table_Orders_Transactions extends LLMS_UnitTestCase {

	/**
	 * Setup test.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		require_once LLMS_PLUGIN_DIR . 'includes/admin/reporting/tables/llms.table.orders.transactions.php';
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		LLMS_Table_Orders_Transactions::clear_cache();
	}

	/**
	 * Instructors can view reports but cannot open the Orders screen, so this table is closed to them.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_instructor_cannot_load_results() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'instructor' ) ) );

		$table = new LLMS_Table_Orders_Transactions();
		$this->assertFalse( $table->user_can_access() );

		$table->get_results();
		$this->assertSame( array(), $table->get_tbody_data() );
	}

	/**
	 * Amount sorting for transaction-less orders uses the initial (trial) price that is displayed.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_amount_sort_uses_initial_price() {

		$trial = $this->get_mock_order( $this->get_mock_plan( 100, 1 ) );
		update_post_meta( $trial->get( 'id' ), '_llms_trial_offer', 'yes' );
		update_post_meta( $trial->get( 'id' ), '_llms_trial_total', 1 );
		update_post_meta( $trial->get( 'id' ), '_llms_total', 100 );

		$single = $this->get_mock_order( $this->get_mock_plan( 50, 0 ) );
		update_post_meta( $single->get( 'id' ), '_llms_total', 50 );

		$table = new LLMS_Table_Orders_Transactions();
		$table->get_results(
			array(
				'orderby'  => 'amount',
				'order'    => 'ASC',
				'per_page' => 100,
			)
		);

		$ids = array_map(
			function ( $row ) {
				return $row->get( 'id' );
			},
			$table->get_tbody_data()
		);
		$ids = array_values( array_intersect( $ids, array( $trial->get( 'id' ), $single->get( 'id' ) ) ) );

		$this->assertSame( array( $trial->get( 'id' ), $single->get( 'id' ) ), $ids );
	}

	/**
	 * The month filter ignores dates of orders that are hidden because they have transactions.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_available_months_excludes_orders_with_transactions() {

		$order = $this->get_mock_order();
		wp_update_post(
			array(
				'ID'        => $order->get( 'id' ),
				'post_date' => '2001-01-15 00:00:00',
			)
		);

		$txn = $order->record_transaction(
			array(
				'amount'       => 10,
				'status'       => 'llms-txn-succeeded',
				'payment_type' => 'single',
			)
		);
		wp_update_post(
			array(
				'ID'        => $txn->get( 'id' ),
				'post_date' => '2002-02-15 00:00:00',
			)
		);

		$txnless = $this->get_mock_order();
		wp_update_post(
			array(
				'ID'        => $txnless->get( 'id' ),
				'post_date' => '2003-03-15 00:00:00',
			)
		);

		LLMS_Table_Orders_Transactions::clear_cache();

		$months = array_map(
			function ( $row ) {
				return sprintf( '%04d-%02d', $row->year, $row->month );
			},
			LLMS_Unit_Test_Util::call_method( new LLMS_Table_Orders_Transactions(), 'get_available_months' )
		);

		$this->assertNotContains( '2001-01', $months );
		$this->assertContains( '2002-02', $months );
		$this->assertContains( '2003-03', $months );
	}

	/**
	 * Trashing an order removes its transaction rows, while other orders' transactions stay listed.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_trashed_order_transactions_are_excluded() {

		$txn_args = array(
			'amount'       => 10,
			'status'       => 'llms-txn-succeeded',
			'payment_type' => 'single',
		);

		$trashed     = $this->get_mock_order();
		$trashed_txn = $trashed->record_transaction( $txn_args );
		$kept        = $this->get_mock_order();
		$kept_txn    = $kept->record_transaction( $txn_args );

		wp_trash_post( $trashed->get( 'id' ) );

		$table = new LLMS_Table_Orders_Transactions();
		$table->get_results( array( 'per_page' => 100 ) );

		$ids = array_map(
			function ( $row ) {
				return $row->get( 'id' );
			},
			$table->get_tbody_data()
		);

		$this->assertContains( $kept_txn->get( 'id' ), $ids );
		$this->assertNotContains( $trashed_txn->get( 'id' ), $ids );
		$this->assertNotContains( $trashed->get( 'id' ), $ids );
	}

	/**
	 * The access filter lists expired orders as their transaction rows or, for
	 * transaction-less orders, as their own row.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_access_filter_expired() {

		$past   = date( 'Y-m-d H:i:s', llms_current_time( 'timestamp' ) - ( DAY_IN_SECONDS * 30 ) );
		$future = date( 'Y-m-d H:i:s', llms_current_time( 'timestamp' ) + ( DAY_IN_SECONDS * 30 ) );

		$expired = $this->get_mock_order();
		$txn     = $expired->record_transaction(
			array(
				'amount'       => 10,
				'status'       => 'llms-txn-succeeded',
				'payment_type' => 'single',
			)
		);
		$expired->set( 'access_expiration', 'limited-date' );
		$expired->set( 'date_access_expires', $past );

		$expired_without_transaction = $this->get_mock_order();
		$expired_without_transaction->set( 'access_expiration', 'limited-date' );
		$expired_without_transaction->set( 'date_access_expires', $past );

		$active = $this->get_mock_order();
		$active->set( 'access_expiration', 'limited-date' );
		$active->set( 'date_access_expires', $future );

		$lifetime = $this->get_mock_order();

		$table = new LLMS_Table_Orders_Transactions();
		$table->get_results(
			array(
				'access'   => 'expired',
				'per_page' => 100,
			)
		);

		$ids = array_map(
			function ( $row ) {
				return $row->get( 'id' );
			},
			$table->get_tbody_data()
		);

		$this->assertContains( $txn->get( 'id' ), $ids );
		$this->assertNotContains( $expired->get( 'id' ), $ids );
		$this->assertContains( $expired_without_transaction->get( 'id' ), $ids );
		$this->assertNotContains( $active->get( 'id' ), $ids );
		$this->assertNotContains( $lifetime->get( 'id' ), $ids );
	}

	/**
	 * Orders without a normalized expiration date are resolved from their stored
	 * access plan settings, matching the label shown in the Access column.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_access_filter_expired_legacy_orders() {

		$expired_plan = $this->get_mock_plan( 25.99, 1, 'limited-date' );
		$expired_plan->set( 'access_expires', date( 'm/d/Y', llms_current_time( 'timestamp' ) - ( DAY_IN_SECONDS * 30 ) ) );

		$expired = $this->get_mock_order( $expired_plan );
		$expired->set( 'start_date', date( 'Y-m-d H:i:s', llms_current_time( 'timestamp' ) - ( DAY_IN_SECONDS * 60 ) ) );
		$expired->start_access();

		$active_plan = $this->get_mock_plan( 25.99, 1, 'limited-date' );
		$active_plan->set( 'access_expires', date( 'm/d/Y', llms_current_time( 'timestamp' ) + ( DAY_IN_SECONDS * 30 ) ) );

		$active = $this->get_mock_order( $active_plan );
		$active->set( 'start_date', date( 'Y-m-d H:i:s', llms_current_time( 'timestamp' ) - ( DAY_IN_SECONDS * 60 ) ) );
		$active->start_access();

		// Simulate orders saved before the normalized expiration date was stored.
		delete_post_meta( $expired->get( 'id' ), '_llms_date_access_expires' );
		delete_post_meta( $active->get( 'id' ), '_llms_date_access_expires' );

		$table = new LLMS_Table_Orders_Transactions();
		$table->get_results(
			array(
				'access'   => 'expired',
				'per_page' => 100,
			)
		);

		$ids = array_map(
			function ( $row ) {
				return $row->get( 'id' );
			},
			$table->get_tbody_data()
		);

		$this->assertContains( $expired->get( 'id' ), $ids );
		$this->assertNotContains( $active->get( 'id' ), $ids );
	}

	/**
	 * The access filter narrows the coupon filter instead of replacing it.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_access_filter_combines_with_coupon() {

		$past   = date( 'Y-m-d H:i:s', llms_current_time( 'timestamp' ) - ( DAY_IN_SECONDS * 30 ) );
		$future = date( 'Y-m-d H:i:s', llms_current_time( 'timestamp' ) + ( DAY_IN_SECONDS * 30 ) );

		$expired_with_coupon = $this->get_mock_order( $this->get_mock_plan(), true );
		$expired_with_coupon->set( 'access_expiration', 'limited-date' );
		$expired_with_coupon->set( 'date_access_expires', $past );

		$expired_without_coupon = $this->get_mock_order();
		$expired_without_coupon->set( 'access_expiration', 'limited-date' );
		$expired_without_coupon->set( 'date_access_expires', $past );

		$active_with_coupon = $this->get_mock_order( $this->get_mock_plan(), true );
		$active_with_coupon->set( 'access_expiration', 'limited-date' );
		$active_with_coupon->set( 'date_access_expires', $future );

		$table = new LLMS_Table_Orders_Transactions();
		$table->get_results(
			array(
				'access'   => 'expired',
				'coupon'   => $expired_with_coupon->get( 'coupon_id' ),
				'per_page' => 100,
			)
		);

		$ids = array_map(
			function ( $row ) {
				return $row->get( 'id' );
			},
			$table->get_tbody_data()
		);

		$this->assertContains( $expired_with_coupon->get( 'id' ), $ids );
		$this->assertNotContains( $expired_without_coupon->get( 'id' ), $ids );
		$this->assertNotContains( $active_with_coupon->get( 'id' ), $ids );
	}

	/**
	 * The access filter narrows the status filter instead of replacing it.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_access_filter_combines_with_status() {

		$past = date( 'Y-m-d H:i:s', llms_current_time( 'timestamp' ) - ( DAY_IN_SECONDS * 30 ) );

		$succeeded = $this->get_mock_order();
		$txn       = $succeeded->record_transaction(
			array(
				'amount'       => 10,
				'status'       => 'llms-txn-succeeded',
				'payment_type' => 'single',
			)
		);
		$succeeded->set( 'access_expiration', 'limited-date' );
		$succeeded->set( 'date_access_expires', $past );

		$failed     = $this->get_mock_order();
		$failed_txn = $failed->record_transaction(
			array(
				'amount'       => 10,
				'status'       => 'llms-txn-failed',
				'payment_type' => 'single',
			)
		);
		$failed->set( 'access_expiration', 'limited-date' );
		$failed->set( 'date_access_expires', $past );

		$table = new LLMS_Table_Orders_Transactions();
		$table->get_results(
			array(
				'access'   => 'expired',
				'status'   => 'llms-txn-succeeded',
				'per_page' => 100,
			)
		);

		$ids = array_map(
			function ( $row ) {
				return $row->get( 'id' );
			},
			$table->get_tbody_data()
		);

		$this->assertContains( $txn->get( 'id' ), $ids );
		$this->assertNotContains( $failed_txn->get( 'id' ), $ids );
	}

	/**
	 * The access filter is rendered in the table filters and persisted in the table args.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_access_filter_html_and_args() {

		$table = new LLMS_Table_Orders_Transactions();

		$html = $this->get_output( array( $table, 'output_table_filters_html' ) );

		$this->assertStringContainsString( 'name="access"', $html );
		$this->assertStringContainsString( 'All Access', $html );
		$this->assertStringContainsString( 'Access Expired', $html );
		$this->assertArrayHasKey( 'access', $table->set_args() );
	}

}
