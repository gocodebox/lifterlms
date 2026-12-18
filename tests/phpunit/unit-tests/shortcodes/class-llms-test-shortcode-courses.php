<?php
/**
 * Test the [lifterlms_courses] shortcode.
 *
 * @package LifterLMS/Tests
 *
 * @group shortcodes
 * @group shortcode_courses
 *
 * @since [version]
 */
class LLMS_Test_Shortcode_Courses extends LLMS_ShortcodeTestCase {

	/**
	 * Class name of the Shortcode Class.
	 *
	 * @var string
	 */
	public $class_name = 'LLMS_Shortcode_Courses';

	/**
	 * Setup the test case.
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		$this->factory->course->create( array( 'sections' => 0 ) );

	}

	/**
	 * Test that the columns attribute controls the loop column count.
	 *
	 * @return void
	 */
	public function test_output_columns() {

		$default = llms_get_loop_columns();

		foreach ( range( 1, 6 ) as $columns ) {
			$html = do_shortcode( sprintf( '[lifterlms_courses columns="%d"]', $columns ) );
			$this->assertStringContainsString( 'cols-' . $columns, $html );
		}

		$this->assertSame( $default, llms_get_loop_columns() );

	}

	/**
	 * Test that invalid column values fall back to the existing filter and default.
	 *
	 * @return void
	 */
	public function test_output_invalid_columns_fallback() {

		$default = llms_get_loop_columns();

		foreach ( array( '', '0', '7', '-1', '3.5', 'foo' ) as $columns ) {
			$html = do_shortcode( sprintf( '[lifterlms_courses columns="%s"]', $columns ) );
			$this->assertStringContainsString( 'cols-' . $default, $html, $columns );
		}

		$this->assertSame( $default, llms_get_loop_columns() );

	}

	/**
	 * Test that the columns attribute overrides the global filter and restores it after rendering.
	 *
	 * @return void
	 */
	public function test_output_columns_overrides_and_restores_filter() {

		$filter = static function () {
			return 2;
		};

		add_filter( 'lifterlms_loop_columns', $filter );

		try {

			$html = do_shortcode( '[lifterlms_courses columns="5"]' );
			$this->assertStringContainsString( 'cols-5', $html );
			$this->assertSame( 2, llms_get_loop_columns() );

			$html = do_shortcode( '[lifterlms_courses]' );
			$this->assertStringContainsString( 'cols-2', $html );

		} finally {

			remove_filter( 'lifterlms_loop_columns', $filter );

		}

	}

	/**
	 * Test that the temporary columns filter is removed when rendering throws.
	 *
	 * @return void
	 */
	public function test_render_with_loop_columns_restores_filter_on_exception() {

		$default = llms_get_loop_columns();

		$this->expectException( Exception::class );

		try {
			LLMS_Shortcodes::render_with_loop_columns(
				4,
				static function () {
					throw new Exception( 'Render failed.' );
				}
			);
		} finally {
			$this->assertSame( $default, llms_get_loop_columns() );
		}

	}

}
