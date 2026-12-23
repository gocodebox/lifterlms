<?php
/**
 * Test API Keys methods.
 *
 * @package  LifterLMS_REST/Tests
 *
 * @group webhooks
 *
 * @since 1.0.0-beta.1
 */
class LLMS_REST_Test_Webhooks extends LLMS_REST_Unit_Test_Case_Base {

	/**
	 * Setup the tests.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return  void
	 */
	public function set_up() {

		parent::set_up();
		$this->webhooks = LLMS_REST_API()->webhooks();

		// Add the mock "action.{hook}" topics used in these tests.
		add_filter( 'llms_rest_webhook_topics', function( $topics ) {
			return array_merge( $topics, array_fill_keys( array( 'action.mock', 'action.mock_hook', 'action.fake', 'action.new_action' ), 'Mock' ) );
		} );

	}

	/**
	 * Can't create a webhook with an ID.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_create_with_id() {

		$ret = $this->webhooks->create( array( 'id' => 1 ) );
		$this->assertIsWPError( $ret );
		$this->assertWPErrorCodeEquals( 'llms_rest_webhook_exists', $ret );

	}

	/**
	 * Can't create a webhook with a bad url.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_create_bad_url() {

		remove_filter( 'llms_rest_webhook_pre_ping', '__return_true' );

		// Mock an unreachable host so the test doesn't depend on DNS resolution behavior.
		$this->mock_http_request(
			'https://sdlkfj.lifterlms.com',
			new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host: sdlkfj.lifterlms.com' ),
			true
		);

		$ret = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://sdlkfj.lifterlms.com',
		) );

		$this->assertIsWPError( $ret );
		$this->assertWPErrorCodeEquals( 'llms_rest_webhook_ping_unreachable', $ret );

		add_filter( 'llms_rest_webhook_pre_ping', '__return_true' );

	}

	/**
	 * Creation attempts missing required columns should fail.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_create_required_cols() {

		$to_test = array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		);
		$data = array();

		foreach ( $to_test as $key => $val ) {

			$ret = $this->webhooks->create( $data );
			$this->assertIsWPError( $ret );
			$this->assertWPErrorCodeEquals( 'llms_rest_webhook_missing_' . $key, $ret );
			$data[ $key ] = $val;

		}

	}

	/**
	 * Fill required data with default data during creation.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_create_with_defaults() {

		$data = array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		);

		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );

		$ret = $this->webhooks->create( $data );

		$this->assertEquals( 'disabled', $ret->get( 'status' ) );
		$this->assertEquals( 0, $ret->get( 'failure_count' ) );
		$this->assertEquals( $user_id, $ret->get( 'user_id' ) );

		$this->assertEquals( 50, strlen( $ret->get( 'secret' ) ) );

		$this->assertEquals( 0, strpos( $ret->get( 'name' ), 'Webhook created on ' ) );

	}

	/**
	 * Create with entirely custom values.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_create_all_vals() {

		$data = array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
			'name' => 'Mock Webhook Name',
			'status' => 'active',
			'secret' => 'DontTellAnyonePlease',
 		);

		$ret = $this->webhooks->create( $data );

		foreach ( $data as $key => $val ) {
			$this->assertEquals( $val, $ret->get( $key ) );
		}

	}

	/**
	 * Ensure created/updated dates are automatically added during creation.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_create_dates() {

		$time = current_time( 'timestamp' );
		llms_tests_mock_current_time( $time );

		$hook = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );

		$this->assertEquals( $time, strtotime( $hook->get( 'created' ) ) );
		$this->assertEquals( $time, strtotime( $hook->get( 'updated' ) ) );

		llms_tests_reset_current_time( $time );

	}

	/**
	 * Test deleting a webhook.
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.0-beta.10 Store hook id for use after the hook is deleted.
	 *
	 * @return void
	 */
	public function test_delete() {

		$hook = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );

		$id = $hook->get( 'id' );

		// Can't delete a non-existant webhook.
		$this->assertFalse( $this->webhooks->delete( $id + 1 ) );

		// Deleted.
		$this->assertTrue( $this->webhooks->delete( $id ) );

		// Can't be found.
		$this->assertFalse( $this->webhooks->get( $id ) );

		// Can't be deleted again.
		$this->assertFalse( $this->webhooks->delete( $id ) );

	}

	/**
	 * Test hook getter.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_get() {

		$hook = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );

		// Get the hook.
		$get = $this->webhooks->get( $hook->get( 'id' ) );
		$this->assertEquals( $hook->get( 'id' ), $get->get( 'id' ) );

		// Non-existant hook.
		$this->assertFalse( $this->webhooks->get( $hook->get( 'id' ) + 1 ) );

	}

	/**
	 * Can't create with invalid status
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_is_data_valid_status() {

		$data = array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		);

		$tests = array( 'mock', '', false, true );
		foreach ( $tests as $val ) {

			$data['status'] = $val;
			$ret = LLMS_Unit_Test_Util::call_method( $this->webhooks, 'is_data_valid', array( $data ) );
			$this->assertIsWPError( $ret );
			$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_status', $ret );

		}

	}

	/**
	 * Can't create with invalid topic
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_is_data_valid_topic() {

		$data = array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
			'status' => 'disabled',
		);

		$tests = array( 'mock', '', false, true, 'course.fake' );
		foreach ( $tests as $val ) {

			$data['topic'] = $val;
			$ret = LLMS_Unit_Test_Util::call_method( $this->webhooks, 'is_data_valid', array( $data ) );
			$this->assertIsWPError( $ret );
			$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_topic', $ret );

		}

	}

	/**
	 * Can't create/update with an empty description.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_is_data_valid_description() {

		$data = array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
			'status' => 'disabled',
		);

		$tests = array( false, 0, '' );
		foreach ( $tests as $val ) {

			$data['name'] = $val;
			$ret = LLMS_Unit_Test_Util::call_method( $this->webhooks, 'is_data_valid', array( $data ) );
			$this->assertIsWPError( $ret );
			$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_name', $ret );

		}

	}

	/**
	 * Validate delivery url (can't be empty)
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_is_data_valid_delivery_url() {

		$data = array(
			'topic' => 'course.created',
			'status' => 'disabled',
		);

		$tests = array( false, 0, '' );
		foreach ( $tests as $val ) {

			$data['delivery_url'] = $val;
			$ret = LLMS_Unit_Test_Util::call_method( $this->webhooks, 'is_data_valid', array( $data ) );
			$this->assertIsWPError( $ret );
			$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_delivery_url', $ret );

		}

	}

	/**
	 * Delivery URLs must be well-formed http or https URLs.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_is_data_valid_delivery_url_format() {

		$data = array(
			'topic'  => 'course.created',
			'status' => 'disabled',
		);

		foreach ( array( 'https://e.test/#<svg/onload=window.x=1>', 'https://e.test/?a="b"', 'javascript:alert(1)', 'ftp://e.test' ) as $val ) {
			$data['delivery_url'] = $val;
			$ret = LLMS_Unit_Test_Util::call_method( $this->webhooks, 'is_data_valid', array( $data ) );
			$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_delivery_url', $ret, $val );
		}

		foreach ( array( 'https://e.test', 'http://e.test:8080/hook?a=1&b=2#frag' ) as $val ) {
			$data['delivery_url'] = $val;
			$this->assertTrue( LLMS_Unit_Test_Util::call_method( $this->webhooks, 'is_data_valid', array( $data ) ), $val );
		}

	}

	/**
	 * The webhooks table escapes stored values.
	 *
	 * @since 11.1.2
	 *
	 * @return void
	 */
	public function test_table_escapes_stored_values() {

		global $wpdb;

		$hook = $this->webhooks->create( array(
			'topic'        => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );

		// Rows saved before delivery URLs were validated may hold markup.
		$wpdb->update(
			"{$wpdb->prefix}lifterlms_webhooks",
			array(
				'delivery_url' => 'https://e.test/#<svg/onload=window.x=1>',
				'topic'        => 'action.<b>x</b>',
			),
			array( 'id' => $hook->get( 'id' ) )
		);
		$hook = $this->webhooks->get( $hook->get( 'id' ) );

		require_once LLMS_REST_API_PLUGIN_DIR . 'includes/admin/tables/class-llms-rest-table-webhooks.php';
		$table = new LLMS_REST_Table_Webhooks();

		$this->assertEquals( 'https://e.test/#&lt;svg/onload=window.x=1&gt;', $table->get_data( 'delivery_url', $hook ) );
		$this->assertEquals( 'action.&lt;b&gt;x&lt;/b&gt;', $table->get_data( 'topic', $hook ) );

	}

	/**
	 * Test default column values getter
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_get_default_column_values() {

		$vals = $this->webhooks->get_default_column_values();

		$this->assertEquals( 50, strlen( $vals['secret'] ) );
		$this->assertEquals( 'disabled', $vals['status'] );
		$this->assertEquals( 0, $vals['failure_count'] );

	}

	/**
	 * Test the is_topic_valid() method.
	 *
	 * @since 1.0.0-beta.1
	 * @since 11.0.0 Custom action topics are only valid for administrators.
	 *
	 * @return void
	 */
	public function test_is_topic_valid() {

		$tests = array_fill_keys( array_keys( $this->webhooks->get_topics() ), true );

		$tests['action.mock'] = true;
		$tests['action.set_logged_in_cookie'] = false;
		$tests['course.fake'] = false;
		$tests['courses.created'] = false;
		$tests['action'] = false;
		$tests['action.'] = false;

 		foreach ( $tests as $topic => $expected ) {

 			$this->assertEquals( $expected, LLMS_Unit_Test_Util::call_method( $this->webhooks, 'is_topic_valid', array( $topic ) ), $topic );

 		}

	}

	/**
	 * Custom action topics are only available to users who can `manage_options`.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_action_topics_admin_only() {

		remove_all_filters( 'llms_rest_webhook_topics' );

		$admin   = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$manager = $this->factory->user->create( array( 'role' => 'lms_manager' ) );

		foreach ( array( 0, $manager ) as $user ) {
			wp_set_current_user( $user );
			$this->assertArrayNotHasKey( 'action', $this->webhooks->get_topics() );
			$this->assertFalse( $this->webhooks->is_topic_valid( 'action.set_logged_in_cookie' ) );
			$this->assertTrue( $this->webhooks->is_topic_valid( 'course.created' ) );
			$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_topic', $this->webhooks->create( array(
				'topic'        => 'action.set_logged_in_cookie',
				'delivery_url' => 'https://mock.tld',
			) ) );
		}

		wp_set_current_user( $admin );
		$this->assertArrayHasKey( 'action', $this->webhooks->get_topics() );
		$this->assertTrue( $this->webhooks->is_topic_valid( 'action.my_hook' ) );
		$this->assertFalse( $this->webhooks->is_topic_valid( 'action' ) );
		$this->assertFalse( $this->webhooks->is_topic_valid( 'action.' ) );

		// Allowed for an administrator-owned webhook regardless of the current user.
		wp_set_current_user( 0 );
		$this->assertTrue( $this->webhooks->is_topic_allowed( 'action.my_hook', $admin ) );
		$this->assertFalse( $this->webhooks->is_topic_allowed( 'action.my_hook', $manager ) );

	}

	/**
	 * A non-administrator can't update an administrator's custom action webhook, e.g. to change its delivery URL.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function test_update_action_webhook_requires_admin() {

		remove_all_filters( 'llms_rest_webhook_topics' );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$hook = $this->webhooks->create( array(
			'topic'        => 'action.my_hook',
			'delivery_url' => 'https://mock.tld',
		) );
		$this->assertFalse( is_wp_error( $hook ) );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'lms_manager' ) ) );
		$ret = $this->webhooks->update( array(
			'id'           => $hook->get( 'id' ),
			'delivery_url' => 'https://attacker.tld',
		) );
		$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_topic', $ret );
		$this->assertEquals( 'https://mock.tld', $this->webhooks->get( $hook->get( 'id' ) )->get( 'delivery_url' ) );

	}

	/**
	 * Can't update without supplying an ID
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_update_no_id() {

		$hook = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );

		$ret = $this->webhooks->update( array() );
		$this->assertIsWPError( $ret );
		$this->assertWPErrorCodeEquals( 'llms_rest_webhook_missing_id', $ret );

	}

	/**
	 * Can't update something that doesn't exist
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_update_non_existant() {

		$hook = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );

		$ret = $this->webhooks->update( array( 'id' => $hook->get( 'id' ) + 1 ) );
		$this->assertIsWPError( $ret );
		$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_webhook', $ret );

	}

	/**
	 * Can't supply an empty url during an update
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_update_blank_url() {

		$hook = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );

		$ret = $this->webhooks->update( array(
			'id' => $hook->get( 'id' ),
			'delivery_url' => '',
		) );

		$this->assertIsWPError( $ret );
		$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_delivery_url', $ret );

	}

	/**
	 * test updating
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_update() {

		$hook = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );

		$args = array(
			'id' => $hook->get( 'id' ),
			'topic' => 'action.mock',
			'delivery_url' => 'http://mock.com',
			'failure_count' => 5,
			'name' => 'Changed it',
			'secret' => 'new secret',
		);

		$ret = $this->webhooks->update( $args );

		foreach ( $args as $key => $expected ) {

			$this->assertEquals( $expected, $ret->get( $key ) );

		}

	}

	/**
	 * Test updating delivery_url to a bad url.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @see {Reference}
	 * @link {URL}
	 *
	 * @return [type]
	 */
	public function test_update_bad_url() {

		$hook = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );

		remove_filter( 'llms_rest_webhook_pre_ping', '__return_true' );

		$ret = $this->webhooks->update( array(
			'id' => $hook->get( 'id' ),
			'delivery_url' => 'https://mock.tld'
		) );
		$this->assertIsWPError( $ret );
		$this->assertWPErrorCodeEquals( 'llms_rest_webhook_ping_unreachable', $ret );

		add_filter( 'llms_rest_webhook_pre_ping', '__return_true' );

	}

	/**
	 * Test that the updated date is automatically updated during an update.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function test_updated_date() {

		llms_tests_mock_current_time( strtotime( '-10 minutes' ) );
		$hook = $this->webhooks->create( array(
			'topic' => 'course.created',
			'delivery_url' => 'https://mock.com',
		) );
		llms_tests_reset_current_time();

		$ret = $this->webhooks->update( array(
			'id' => $hook->get( 'id' ),
			'topic' => 'action.mock',
		) );

		$this->assertTrue( $ret->get( 'updated' ) > $ret->get( 'created' ) );

	}

	/**
	 * The owner must be an existing user.
	 *
	 * @return void
	 */
	public function test_owner_must_exist() {

		$user_id = $this->factory->user->create();
		wp_delete_user( $user_id );

		$ret = $this->webhooks->create( array(
			'topic'        => 'course.created',
			'delivery_url' => 'https://mock.com',
			'user_id'      => $user_id,
		) );
		$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_user_id', $ret );

	}

	/**
	 * A custom action webhook can only be owned by a user who can use the topic.
	 *
	 * @return void
	 */
	public function test_action_topic_must_be_allowed_for_owner() {

		remove_all_filters( 'llms_rest_webhook_topics' );
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		$data = array(
			'topic'        => 'action.my_hook',
			'delivery_url' => 'https://mock.com',
			'user_id'      => $this->factory->user->create( array( 'role' => 'lms_manager' ) ),
		);
		$this->assertWPErrorCodeEquals( 'llms_rest_webhook_invalid_user_id', $this->webhooks->create( $data ) );

		$data['user_id'] = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->assertEquals( $data['user_id'], $this->webhooks->create( $data )->get( 'user_id' ) );

	}

	/**
	 * The webhooks table shows the owner, and when the owner was deleted.
	 *
	 * @return void
	 */
	public function test_table_user_column() {

		require_once LLMS_REST_API_PLUGIN_DIR . 'includes/admin/tables/class-llms-rest-table-webhooks.php';
		$table = new LLMS_REST_Table_Webhooks();
		$owner = $this->factory->user->create( array( 'role' => 'administrator', 'display_name' => 'Owner <b>Name</b>' ) );
		$hook  = $this->webhooks->create( array(
			'topic'        => 'course.created',
			'delivery_url' => 'https://mock.com',
			'user_id'      => $owner,
		) );

		$this->assertArrayHasKey( 'user_id', $table->set_columns() );

		// No link for users who can't edit the owner.
		$name = esc_html( get_userdata( $owner )->display_name );
		$this->assertEquals( $name, $table->get_data( 'user_id', $hook ) );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( 'user-edit.php?user_id=' . $owner, $table->get_data( 'user_id', $hook ) );

		wp_delete_user( $owner );
		$this->assertStringContainsString( 'Deleted user', $table->get_data( 'user_id', $hook ) );

	}

}
