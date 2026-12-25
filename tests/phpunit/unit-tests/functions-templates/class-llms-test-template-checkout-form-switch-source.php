<?php
/**
 * Tests for the checkout/form-switch-source.php template.
 *
 * @package LifterLMS/Tests/Templates
 *
 * @group templates
 * @group checkout
 *
 * @since 11.1.3
 */
class LLMS_Test_Template_Checkout_Form_Switch_Source extends LLMS_UnitTestCase {

	/**
	 * Renders the template for a recurring order with a paid trial and returns the "Due Now" amount it shows.
	 *
	 * @since 11.1.3
	 *
	 * @param string $status Order status.
	 * @return string
	 */
	private function get_due_now( $status ) {

		// The order is created with the manual gateway, which needs to be enabled for an order with a payment due.
		$this->setManualGatewayStatus( 'yes' );

		$plan = llms_insert_access_plan(
			array(
				'product_id'   => $this->factory->course->create( array( 'sections' => 0 ) ),
				'price'        => 10,
				'frequency'    => 1,
				'period'       => 'month',
				'trial_offer'  => 'yes',
				'trial_price'  => 100,
				'trial_length' => 7,
				'trial_period' => 'day',
			)
		);

		$order = $this->factory->order->create_and_get( array( 'plan_id' => $plan->get( 'id' ) ) );
		$order->set( 'status', $status );

		$html = llms_get_template_ajax(
			'checkout/form-switch-source.php',
			array(
				'confirm' => null,
				'order'   => $order,
			)
		);

		preg_match( '/Due Now: (.*?)<\/li>/s', $html, $matches );
		return html_entity_decode( trim( wp_strip_all_tags( $matches[1] ) ) );
	}

	/**
	 * A pending order shows its initial (trial) price as due now; an on-hold order shows its recurring total.
	 *
	 * @since 11.1.3
	 *
	 * @return void
	 */
	public function test_due_now_amount() {

		$this->assertEquals( '$100.00', $this->get_due_now( 'llms-pending' ) );
		$this->assertEquals( '$10.00', $this->get_due_now( 'llms-on-hold' ) );
	}

}
