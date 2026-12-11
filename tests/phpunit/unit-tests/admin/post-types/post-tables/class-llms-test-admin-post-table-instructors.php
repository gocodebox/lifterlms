<?php
/**
 * Tests for the LLMS_Admin_Post_Table_Instructors class.
 *
 * @package LifterLMS/Tests
 *
 * @group admin
 * @group post_tables
 * @group post_table_instructors
 *
 * @since [version]
 */
class LLMS_Test_Admin_Post_Table_Instructors extends LLMS_UnitTestCase {

	/**
	 * Instance of the class being tested.
	 *
	 * @var LLMS_Admin_Post_Table_Instructors
	 */
	private $main;

	/**
	 * Set up before class.
	 *
	 * @return void
	 */
	public static function set_up_before_class() {

		parent::set_up_before_class();
		require_once LLMS_PLUGIN_DIR . 'includes/admin/post-types/post-tables/class.llms.admin.post.table.instructors.php';

	}

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();
		$this->main = new LLMS_Admin_Post_Table_Instructors();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tear_down() {

		unset( $_REQUEST['bulk_edit'], $_REQUEST['_wpnonce'], $_REQUEST['llms_bulk_instructor_action'], $_REQUEST['llms_bulk_instructor_id'] );
		parent::tear_down();

	}

	/**
	 * Get the instructor IDs of a post.
	 *
	 * @param int $post_id WP_Post ID.
	 * @return int[]
	 */
	private function get_ids( $post_id ) {
		return array_map( 'absint', wp_list_pluck( llms_get_post( $post_id )->get_instructors(), 'id' ) );
	}

	/**
	 * Test the bulk edit fields only output for the instructors column on supported post types.
	 *
	 * @return void
	 */
	public function test_bulk_edit_custom_box() {

		$this->assertOutputEmpty( array( $this->main, 'bulk_edit_custom_box' ), array( 'title', 'course' ) );
		$this->assertOutputEmpty( array( $this->main, 'bulk_edit_custom_box' ), array( 'llms-instructors', 'post' ) );

		foreach ( array( 'course', 'llms_membership' ) as $post_type ) {
			$this->assertOutputContains( 'name="llms_bulk_instructor_action"', array( $this->main, 'bulk_edit_custom_box' ), array( 'llms-instructors', $post_type ) );
			$this->assertOutputContains( "name='llms_bulk_instructor_id'", array( $this->main, 'bulk_edit_custom_box' ), array( 'llms-instructors', $post_type ) );
		}

	}

	/**
	 * Test adding, removing, and setting instructors on courses and memberships.
	 *
	 * @return void
	 */
	public function test_bulk_update_instructors() {

		$author    = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$assistant = $this->factory->user->create( array( 'role' => 'instructors_assistant' ) );

		foreach ( array( 'course', 'llms_membership' ) as $post_type ) {

			$post_id = $this->factory->post->create(
				array(
					'post_type'   => $post_type,
					'post_author' => $author,
				)
			);

			// Add.
			$this->assertTrue( $this->main->bulk_update_instructors( $post_id, 'add', $assistant ) );
			$this->assertSame( array( $author, $assistant ), $this->get_ids( $post_id ) );

			// Adding again does nothing.
			$this->assertFalse( $this->main->bulk_update_instructors( $post_id, 'add', $assistant ) );

			// Remove.
			$this->assertTrue( $this->main->bulk_update_instructors( $post_id, 'remove', $author ) );
			$this->assertSame( array( $assistant ), $this->get_ids( $post_id ) );
			$this->assertEquals( $assistant, get_post_field( 'post_author', $post_id ) );

			// The last instructor is kept.
			$this->assertFalse( $this->main->bulk_update_instructors( $post_id, 'remove', $assistant ) );
			$this->assertSame( array( $assistant ), $this->get_ids( $post_id ) );

			// Set.
			$this->main->bulk_update_instructors( $post_id, 'add', $author );
			$this->assertTrue( $this->main->bulk_update_instructors( $post_id, 'set', $author ) );
			$this->assertSame( array( $author ), $this->get_ids( $post_id ) );
			$this->assertEquals( $author, get_post_field( 'post_author', $post_id ) );

		}

	}

	/**
	 * Test invalid requests make no changes.
	 *
	 * @return void
	 */
	public function test_bulk_update_instructors_invalid() {

		$author  = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$other   = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$course  = $this->factory->post->create( array( 'post_type' => 'course', 'post_author' => $author ) );
		$post_id = $this->factory->post->create();

		$this->assertFalse( $this->main->bulk_update_instructors( $course, '', $other ) );
		$this->assertFalse( $this->main->bulk_update_instructors( $course, 'fake', $other ) );
		$this->assertFalse( $this->main->bulk_update_instructors( $course, 'add', 0 ) );
		$this->assertFalse( $this->main->bulk_update_instructors( $course, 'add', 999999 ) );
		$this->assertFalse( $this->main->bulk_update_instructors( $post_id, 'add', $other ) );

		// User who cannot edit the course.
		wp_set_current_user( $other );
		$this->assertFalse( $this->main->bulk_update_instructors( $course, 'add', $other ) );

		$this->assertSame( array( $author ), $this->get_ids( $course ) );

	}

	/**
	 * Test save_bulk_edit() reads the request and checks the nonce.
	 *
	 * @return void
	 */
	public function test_save_bulk_edit() {

		$author    = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$assistant = $this->factory->user->create( array( 'role' => 'instructors_assistant' ) );
		$course    = $this->factory->post->create( array( 'post_type' => 'course', 'post_author' => $author ) );

		$_REQUEST['llms_bulk_instructor_action'] = 'add';
		$_REQUEST['llms_bulk_instructor_id']     = $assistant;

		// Not a bulk edit.
		$this->main->save_bulk_edit( $course );
		$this->assertSame( array( $author ), $this->get_ids( $course ) );

		// Bad nonce.
		$_REQUEST['bulk_edit'] = 'Update';
		$_REQUEST['_wpnonce']  = 'fake';
		$this->main->save_bulk_edit( $course );
		$this->assertSame( array( $author ), $this->get_ids( $course ) );

		// Valid.
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'bulk-posts' );
		$this->main->save_bulk_edit( $course );
		$this->assertSame( array( $author, $assistant ), $this->get_ids( $course ) );

	}

}
