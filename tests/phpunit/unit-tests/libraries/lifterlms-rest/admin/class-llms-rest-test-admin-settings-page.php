<?php
/**
 * Test admin settings pages for api keys and webhooks
 *
 * @package  LifterLMS_REST/Tests
 *
 * @group admin
 * @group admin_settings_page
 *
 * @since 1.0.0-beta.1
 */
class LLMS_REST_Test_Admin_Settings_Page extends LLMS_REST_Unit_Test_Case_Base {

	/**
	 * Setup the test case.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();

		// Ensure required classes are loaded.
		set_current_screen( 'index.php' );
		LLMS_REST_API()->includes();
		include_once LLMS_PLUGIN_DIR . 'includes/admin/class.llms.admin.notices.php';
		include_once LLMS_REST_API_PLUGIN_DIR . 'includes/admin/class-llms-rest-admin-settings-page.php';
		$this->page = new LLMS_REST_Admin_Settings_Page();

		$this->user = $this->factory->user->create( array( 'role' => 'administrator' ) );

	}

	/**
	 * Tear down the test case.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function tear_down() {
		parent::tear_down();
	}

	/**
	 * test hooks are added from the constructor
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_hooks() {

		$this->assertEquals( 20, has_filter( 'lifterlms_settings_tabs_array', array( $this->page, 'add_settings_page' ) ) );
		$this->assertEquals( 10, has_action( 'lifterlms_sections_rest-api', array( $this->page, 'output_sections_nav' ) ) );
		$this->assertEquals( 10, has_action( 'lifterlms_settings_rest-api', array( $this->page, 'output' ) ) );

		$this->assertEquals( 10, has_action( 'lifterlms_settings_save_rest-api', array( 'LLMS_Rest_Admin_Settings_API_Keys', 'save' ) ) );

		$this->assertEquals( 10, has_filter( 'llms_settings_rest-api_has_save_button', '__return_false' ) );
		$this->assertEquals( 10, has_filter( 'llms_table_get_table_classes', array( $this->page, 'get_table_classes' ) ) );

		$this->assertEquals( 10, has_action( 'lifterlms_admin_field_title-with-html', array( $this->page, 'output_title_field' ) ) );

	}

	/**
	 * Test get_current_section() method.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_get_current_section() {

		// Default with no permissions.
		$this->assertEquals( 'main', LLMS_Unit_Test_Util::call_method( $this->page, 'get_current_section' ) );

		// Default with permissions.
		wp_set_current_user( $this->user );
		$this->assertEquals( 'keys', LLMS_Unit_Test_Util::call_method( $this->page, 'get_current_section' ) );

	}

	/**
	 * Test get_sections() method.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_get_sections() {

		// None without permissions.
		$this->assertEquals( array(), $this->page->get_sections() );

		// With permissions.
		wp_set_current_user( $this->user );
		$this->assertEquals( array( 'keys', 'webhooks' ), array_keys( $this->page->get_sections() ) );

	}

	/**
	 * The webhook owner field selects the current owner, or the current user when the owner can't be kept.
	 *
	 * @return void
	 */
	public function test_webhook_owner_field() {

		$get_field = function() {
			$fields = wp_list_filter( LLMS_Rest_Admin_Settings_Webhooks::get_fields(), array( 'id' => 'llms_rest_webhook_user_id' ) );
			return reset( $fields );
		};

		$manager = $this->factory->user->create( array( 'role' => 'lms_manager' ) );
		$owner   = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$hook    = LLMS_REST_API()->webhooks()->create( array(
			'topic'        => 'course.created',
			'delivery_url' => 'https://mock.com',
			'user_id'      => $owner,
		) );

		wp_set_current_user( $this->user );

		$action_hook = LLMS_REST_API()->webhooks()->create( array(
			'topic'        => 'action.my_hook',
			'delivery_url' => 'https://mock.com',
		) );
		// The owner lost access to the topic after the webhook was saved.
		$action_hook->set( 'user_id', $manager, true );

		// New webhook.
		$this->mockGetRequest( array( 'add-webhook' => '1' ) );
		$this->assertEquals( $this->user, $get_field()['options'][0]['key'] );

		// Existing owner.
		$this->mockGetRequest( array( 'edit-webhook' => $hook->get( 'id' ) ) );
		$field = $get_field();
		$this->assertEquals( $owner, $field['options'][0]['key'] );
		$this->assertStringNotContainsString( 'Saving will make you the owner', $field['desc'] );

		// The owner can't be assigned by the current user.
		wp_set_current_user( $manager );
		$field = $get_field();
		$this->assertEquals( $manager, $field['options'][0]['key'] );
		$this->assertStringContainsString( 'Saving will make you the owner', $field['desc'] );

		// The owner isn't allowed to use the webhook's topic.
		$this->mockGetRequest( array( 'edit-webhook' => $action_hook->get( 'id' ) ) );
		wp_set_current_user( $this->user );
		$field = $get_field();
		$this->assertEquals( $this->user, $field['options'][0]['key'] );
		$this->assertStringContainsString( 'Saving will make you the owner', $field['desc'] );
		$this->mockGetRequest( array( 'edit-webhook' => $hook->get( 'id' ) ) );

		// Deleted owner.
		wp_set_current_user( $this->user );
		wp_delete_user( $owner );
		$field = $get_field();
		$this->assertEquals( $this->user, $field['options'][0]['key'] );
		$this->assertStringContainsString( 'Saving will make you the owner', $field['desc'] );

	}

}
