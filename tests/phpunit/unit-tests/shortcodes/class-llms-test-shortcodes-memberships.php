<?php
/**
 * Test the [lifterlms_memberships] shortcode.
 *
 * @package LifterLMS/Tests
 *
 * @group shortcodes
 * @group shortcode_memberships
 *
 * @since [version]
 */
class LLMS_Test_Shortcodes_Memberships extends LLMS_UnitTestCase {

	/**
	 * Setup the test case.
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		$this->factory->post->create(
			array(
				'post_type'  => 'llms_membership',
				'post_title' => 'Test Membership',
			)
		);

	}

	/**
	 * Test that the columns attribute controls the loop column count.
	 *
	 * @return void
	 */
	public function test_memberships_columns() {

		$default = llms_get_loop_columns();

		foreach ( range( 1, 6 ) as $columns ) {
			$html = do_shortcode( sprintf( '[lifterlms_memberships columns="%d"]', $columns ) );
			$this->assertStringContainsString( 'cols-' . $columns, $html );
		}

		$this->assertSame( $default, llms_get_loop_columns() );

	}

	/**
	 * Test that invalid column values fall back to the existing filter and default.
	 *
	 * @return void
	 */
	public function test_memberships_invalid_columns_fallback() {

		$default = llms_get_loop_columns();

		foreach ( array( '', '0', '7', '-1', '3.5', 'foo' ) as $columns ) {
			$html = do_shortcode( sprintf( '[lifterlms_memberships columns="%s"]', $columns ) );
			$this->assertStringContainsString( 'cols-' . $default, $html, $columns );
		}

		$this->assertSame( $default, llms_get_loop_columns() );

	}

	/**
	 * Test that the columns attribute overrides the global filter and restores it after rendering.
	 *
	 * @return void
	 */
	public function test_memberships_columns_overrides_and_restores_filter() {

		$filter = static function () {
			return 2;
		};

		add_filter( 'lifterlms_loop_columns', $filter );

		try {

			$html = do_shortcode( '[lifterlms_memberships columns="5"]' );
			$this->assertStringContainsString( 'cols-5', $html );
			$this->assertSame( 2, llms_get_loop_columns() );

			$html = do_shortcode( '[lifterlms_memberships]' );
			$this->assertStringContainsString( 'cols-2', $html );

		} finally {

			remove_filter( 'lifterlms_loop_columns', $filter );

		}

	}

}
