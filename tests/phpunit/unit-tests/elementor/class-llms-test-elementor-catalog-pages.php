<?php
/**
 * Test LLMS_Elementor_Catalog_Pages
 *
 * @package LifterLMS/Tests
 *
 * @group elementor
 *
 * @since [version]
 */
class LLMS_Test_Elementor_Catalog_Pages extends LLMS_UnitTestCase {

	/**
	 * Instance of the tested class.
	 *
	 * @var LLMS_Elementor_Catalog_Pages
	 */
	private $main;

	/**
	 * Course Catalog page ID.
	 *
	 * @var int
	 */
	private $courses_page;

	/**
	 * Membership Catalog page ID.
	 *
	 * @var int
	 */
	private $memberships_page;

	/**
	 * Page that isn't a catalog page.
	 *
	 * @var int
	 */
	private $other_page;

	/**
	 * Setup the test case.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		$this->main             = new LLMS_Elementor_Catalog_Pages();
		$this->courses_page     = $this->factory->post->create( array( 'post_type' => 'page' ) );
		$this->memberships_page = $this->factory->post->create( array( 'post_type' => 'page' ) );
		$this->other_page       = $this->factory->post->create( array( 'post_type' => 'page' ) );

		update_option( 'lifterlms_shop_page_id', $this->courses_page );
		update_option( 'lifterlms_memberships_page_id', $this->memberships_page );

	}

	/**
	 * Teardown the test case.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function tear_down() {

		unset( $_GET['post'] );
		wp_dequeue_script( 'elementor-gutenberg' );
		wp_deregister_script( 'elementor-gutenberg' );
		parent::tear_down();

	}

	/**
	 * Test get_catalog() identifies only the two catalog pages.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_get_catalog() {

		$this->assertSame( 'courses', $this->main->get_catalog( $this->courses_page ) );
		$this->assertSame( 'memberships', $this->main->get_catalog( $this->memberships_page ) );
		$this->assertFalse( $this->main->get_catalog( $this->other_page ) );
		$this->assertFalse( $this->main->get_catalog( 0 ) );

		// Unset catalog pages (`llms_get_page_id()` returns -1) never match.
		delete_option( 'lifterlms_shop_page_id' );
		$this->assertFalse( $this->main->get_catalog( $this->courses_page ) );
		$this->assertFalse( $this->main->get_catalog( -1 ) );

	}

	/**
	 * Test remove_row_action() removes only Elementor's action, and only on catalog pages.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_remove_row_action() {

		$actions = array(
			'edit'                => 'Edit',
			'edit_with_elementor' => 'Edit with Elementor',
		);

		$this->assertSame( array( 'edit' => 'Edit' ), $this->main->remove_row_action( $actions, get_post( $this->courses_page ) ) );
		$this->assertSame( array( 'edit' => 'Edit' ), $this->main->remove_row_action( $actions, get_post( $this->memberships_page ) ) );
		$this->assertSame( $actions, $this->main->remove_row_action( $actions, get_post( $this->other_page ) ) );

	}

	/**
	 * Test maybe_redirect_editor() sends catalog pages to the normal edit screen.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_maybe_redirect_editor_catalog_page() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->mockGetRequest( array( 'post' => $this->memberships_page ) );

		$this->expectException( LLMS_Unit_Test_Exception_Redirect::class );
		$this->expectExceptionMessage( get_edit_post_link( $this->memberships_page, 'url' ) . ' [302] YES' );

		$this->main->maybe_redirect_editor();

	}

	/**
	 * Test maybe_redirect_editor() leaves other pages to Elementor.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_maybe_redirect_editor_other_page() {

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->mockGetRequest( array( 'post' => $this->other_page ) );

		$this->main->maybe_redirect_editor();

		// No redirect was thrown.
		$this->assertTrue( true );

	}

	/**
	 * Test block_editor_assets() removes Elementor's block editor button only on catalog pages.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_block_editor_assets() {

		wp_register_script( 'elementor-gutenberg', 'https://example.com/gutenberg.js', array(), '1', true );

		foreach ( array( $this->other_page => true, $this->courses_page => false ) as $post_id => $expected ) {

			wp_enqueue_script( 'elementor-gutenberg' );
			$this->go_to( get_permalink( $post_id ) );
			$GLOBALS['post'] = get_post( $post_id );

			$this->main->block_editor_assets();
			$this->assertSame( $expected, wp_script_is( 'elementor-gutenberg', 'enqueued' ), $post_id );

		}

		$this->assertStringContainsString( 'llms-elementor-catalog-page', implode( '', wp_scripts()->get_data( 'wp-notices', 'after' ) ) );

	}

	/**
	 * Test filter_admin_body_class() keeps the classic editor visible on catalog pages.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_filter_admin_body_class() {

		$classes = ' foo elementor-editor-active';

		$GLOBALS['post'] = get_post( $this->other_page );
		$this->assertSame( $classes, $this->main->filter_admin_body_class( $classes ) );

		$GLOBALS['post'] = get_post( $this->courses_page );
		$this->assertSame( ' foo elementor-editor-inactive', $this->main->filter_admin_body_class( $classes ) );

	}

}
