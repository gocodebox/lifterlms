<?php
/**
 * Order update/submit box
 *
 * @package LifterLMS/Admin/PostTypes/MetaBoxes/Classes
 *
 * @since 1.0.0
 * @version 7.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * LLMS_Meta_Box_Order_Submit class
 *
 * @since 1.0.0
 * @since 3.35.0 Verify nonces and sanitize `$_POST` data.
 * @since 3.36.0 Date fields require array when sanitized.
 */
class LLMS_Meta_Box_Order_Submit extends LLMS_Admin_Metabox {

	/**
	 * Configure the metabox settings
	 *
	 * @return   void
	 * @since    3.0.0
	 * @version  3.0.0
	 */
	public function configure() {

		$this->id       = 'lifterlms-order-submit';
		$this->title    = __( 'Order Information', 'lifterlms' );
		$this->screens  = array(
			'llms_order',
		);
		$this->context  = 'side';
		$this->priority = 'high';
	}

	/**
	 * Retrieve json to be used by the llms-editable date fields
	 *
	 * @param    int $time  timestamp
	 * @return   string
	 * @since    3.10.0
	 * @version  3.19.0
	 */
	public function get_editable_date_json( $time ) {

		return json_encode(
			array(
				'date'   => date_i18n( 'Y-m-d', $time ),
				'hour'   => date_i18n( 'H', $time ),
				'minute' => date_i18n( 'i', $time ),
			)
		);
	}

	/**
	 * Not used because our metabox doesn't use the standard fields api
	 *
	 * @since  3.0.0
	 *
	 * @return array
	 */
	public function get_fields() {
		return array();
	}

	/**
	 * Function to field WP::output() method call
	 * Passes output instruction to parent
	 *
	 * @since 3.0.0
	 * @since 3.19.0 Unknown.
	 *
	 * @return string|null
	 */
	public function output() {

		$order = new LLMS_Order( $this->post );

		if ( $order->is_legacy() ) {
			return esc_html_e( 'The status of a Legacy order cannot be changed.', 'lifterlms' );
		}

		include LLMS_PLUGIN_DIR . 'includes/admin/views/metaboxes/view-order-submit.php';

		wp_nonce_field( 'lifterlms_save_data', 'lifterlms_meta_nonce' );
	}

	/**
	 * Retrieve the timestamp of a saved editable date as it's displayed in the metabox.
	 *
	 * Uses the order's date getters so dates stored as local strings are read relative to
	 * the site's current timezone.
	 *
	 * @since [version]
	 *
	 * @param LLMS_Order $order    Order object.
	 * @param string     $date_key Date field key. Accepts `next_payment`, `trial_end`, or `access_expires`.
	 * @return string|false|WP_Error Timestamp of the saved date or a non numeric value when the date isn't set.
	 */
	protected function get_saved_date_timestamp( $order, $date_key ) {

		switch ( $date_key ) {
			case 'next_payment':
				return $order->get_next_payment_due_date( 'U' );
			case 'trial_end':
				return $order->get_trial_end_date( 'U' );
			default:
				return $order->get_access_expiration_date( 'U' );
		}
	}

	/**
	 * Save action, update order status
	 *
	 * @since 3.0.0
	 * @since 3.19.0 Unknown.
	 * @since 3.35.0 Verify nonces and sanitize `$_POST` data.
	 * @since 3.36.0 Date fields require array when sanitized.
	 * @since 5.9.0 Stop using deprecated `FILTER_SANITIZE_STRING`.
	 * @since 7.0.0 Do not save recurring payments related dates if order's gateway do not support recurring payments modification.
	 * @since 10.0.0 Add order note when access expiration date is changed.
	 *
	 * @param int $post_id  WP Post ID of the Order
	 * @return null
	 */
	public function save( $post_id ) {

		if ( ! isset( $_REQUEST['lifterlms_meta_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['lifterlms_meta_nonce'] ) ), 'lifterlms_save_data' ) ) {
			return;
		}

		$order = llms_get_post( $post_id );

		if ( isset( $_POST['_llms_order_status'] ) ) {

			$new_status = llms_filter_input_sanitize_string( INPUT_POST, '_llms_order_status' );
			$old_status = $order->get( 'status' );

			if ( $old_status !== $new_status ) {

				// Update the status.
				$order->set( 'status', $new_status );

			}
		}

		$editable_dates = array(
			'_llms_date_access_expires',
		);

		// Save recurring payments related dates if order's gateway supports recurring payments modification.
		if ( $order->supports_modify_recurring_payments() ) {
			/**
			 * Order is important -- if both trial and next payment are updated
			 * they should be saved in that order since next payment date
			 * is automatically recalculated by trial end date update.
			 */
			array_push( $editable_dates, '_llms_date_trial_end', '_llms_date_next_payment' );
		}

		foreach ( $editable_dates as $id => $key ) {

			if ( isset( $_POST[ $key ] ) ) {

				// The array of date, hour, minute that was submitted.
				$dates = llms_filter_input_sanitize_string( INPUT_POST, $key, array( FILTER_REQUIRE_ARRAY ) );

				// Format the array of data as a datetime string.
				$new_date = $dates['date'] . ' ' . sprintf( '%02d', $dates['hour'] ) . ':' . sprintf( '%02d', $dates['minute'] );

				$date_key = str_replace( '_llms_date_', '', $key );

				// Get the existing saved date without seconds (in the same format as $new_date).
				$saved_time = $this->get_saved_date_timestamp( $order, $date_key );
				$saved_date = is_numeric( $saved_time ) ? date_i18n( 'Y-m-d H:i', $saved_time ) : '';

				// If the dates are not equal, update the date.
				if ( $new_date !== $saved_date ) {
					$order->set_date( $date_key, $new_date . ':00' );

					if ( 'access_expires' === $date_key ) {
						$old_date_display = $saved_date
							? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $saved_date ) )
							: __( 'none', 'lifterlms' );
						$new_date_display = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $new_date ) );

						// Translators: %1$s = old access expiration date; %2$s = new access expiration date.
						$note = sprintf( __( 'Access expiration date changed from %1$s to %2$s', 'lifterlms' ), $old_date_display, $new_date_display );
						$order->add_note( $note, true );
					}
				}
			}
		}
	}
}
