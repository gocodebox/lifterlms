<?php
/**
 * Tests for the LLMS_Admin_Post_Table_Orders class.
 *
 * @package LifterLMS/Tests
 *
 * @group admin
 * @group post_tables
 * @group post_table_orders
 *
 * @since 11.1.0
 */
class LLMS_Test_Admin_Post_Table_Orders extends LLMS_UnitTestCase {

	/**
	 * Set up before class.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public static function set_up_before_class() {

		parent::set_up_before_class();
		require_once LLMS_PLUGIN_DIR . 'includes/admin/post-types/post-tables/class.llms.admin.post.table.orders.php';

	}

	/**
	 * Test manage_columns() shows a trashed order's status from before it was trashed.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public function test_manage_columns_payment_status_trashed_order() {

		$order = $this->get_mock_order();
		$order->set_status( 'llms-on-hold' );
		wp_trash_post( $order->get( 'id' ) );

		$this->expectOutputRegex( '/<span class="llms-status llms-size--large llms-on-hold ">On Hold<\/span>/' );
		( new LLMS_Admin_Post_Table_Orders() )->manage_columns( 'payment_status', $order->get( 'id' ) );

	}

	/**
	 * Test manage_columns() shows the access expiration date in the site's date format.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_manage_columns_access_status_uses_site_date_format() {

		update_option( 'date_format', 'd/m/Y' );
		llms_tests_mock_current_time( '2026-12-14 12:00:00' );

		$table = new LLMS_Admin_Post_Table_Orders();
		$order = $this->get_mock_order();
		$order->set( 'access_expiration', 'limited-date' );

		$order->set( 'access_expires', '2027-03-26' );
		ob_start();
		$table->manage_columns( 'access_status', $order->get( 'id' ) );
		$this->assertSame( 'Expires: 26/03/2027', ob_get_clean() );

		$order->set( 'access_expires', '2026-11-05' );
		ob_start();
		$table->manage_columns( 'access_status', $order->get( 'id' ) );
		$this->assertSame( 'Expired: 05/11/2026', ob_get_clean() );

		update_option( 'date_format', 'F j, Y' );
		llms_tests_reset_current_time();

	}

}
