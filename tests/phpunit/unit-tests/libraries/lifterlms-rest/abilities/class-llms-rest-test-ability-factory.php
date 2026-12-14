<?php
/**
 * Tests for LLMS_REST_Ability_Factory.
 *
 * @package LifterLMS_Rest/Tests
 *
 * @group REST
 * @group rest_abilities
 *
 * @since 10.2.0
 */
class LLMS_REST_Test_Ability_Factory extends LLMS_REST_Unit_Test_Case_Server {

	/**
	 * Nested ability config with a single non-id path param.
	 *
	 * @return array
	 */
	private function nested_config() {
		return array(
			'method'    => 'GET',
			'route'     => '/llms/v1/quizzes/{quiz_id}/questions',
			'operation' => 'list',
			'controller' => 'LLMS_REST_Questions_Controller',
		);
	}

	/**
	 * Test that `id` is copied onto a unique non-id path parameter.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_build_request_aliases_id_to_parent_path_param() {

		$request = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'build_request',
			array(
				$this->nested_config(),
				array( 'id' => 897 ),
			)
		);

		$this->assertEquals( 897, $request['quiz_id'] );
		$this->assertSame( '/llms/v1/quizzes/897/questions', $request->get_route() );
		$this->assertArrayNotHasKey( 'id', $request->get_query_params() );
	}

	/**
	 * Test that an explicit parent path param is not overwritten by `id`.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_build_request_prefers_named_parent_path_param() {

		$request = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'build_request',
			array(
				$this->nested_config(),
				array(
					'quiz_id' => 897,
					'id'      => 1,
				),
			)
		);

		$this->assertEquals( 897, $request['quiz_id'] );
	}

	/**
	 * Test input schema accepts either the named parent param or `id`.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_input_schema_accepts_id_alias() {

		$schema = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'get_input_schema',
			array( $this->nested_config() )
		);

		$this->assertArrayHasKey( 'id', $schema['properties'] );
		$this->assertArrayHasKey( 'quiz_id', $schema['properties'] );
		$this->assertArrayHasKey( 'anyOf', $schema );
	}

	/**
	 * Test that delete operation input schemas expose the `force` param.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_delete_operation_input_schema_includes_force() {

		$schema = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'get_input_schema',
			array(
				array(
					'method'     => 'DELETE',
					'route'      => '/llms/v1/courses/{id}',
					'operation'  => 'delete',
					'controller' => 'LLMS_REST_Courses_Controller',
				),
			)
		);

		$this->assertArrayHasKey( 'force', $schema['properties'] );
		$this->assertEquals( 'boolean', $schema['properties']['force']['type'] );
		$this->assertFalse( $schema['properties']['force']['default'] );
	}

	/**
	 * Test that list operations strip rendered fields when a raw counterpart exists.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_list_operations_strip_rendered_fields() {

		wp_set_current_user( $this->user_allowed );

		$this->factory->course->create( array( 'sections' => 0, 'lessons' => 0 ) );

		$config = array(
			'method'     => 'GET',
			'route'      => '/llms/v1/courses',
			'operation'  => 'list',
			'controller' => 'LLMS_REST_Courses_Controller',
		);

		$result = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'execute',
			array( $config, array( 'context' => 'edit' ) )
		);

		$this->assertArrayHasKey( 'raw', $result[0]['content'] );
		$this->assertArrayNotHasKey( 'rendered', $result[0]['content'] );
		$this->assertArrayHasKey( 'raw', $result[0]['title'] );
		$this->assertArrayNotHasKey( 'rendered', $result[0]['title'] );

		// A get operation keeps the full payload.
		$get_result = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'execute',
			array(
				array_merge(
					$config,
					array(
						'operation' => 'get',
						'route'     => '/llms/v1/courses/{id}',
					)
				),
				array(
					'id'      => $result[0]['id'],
					'context' => 'edit',
				),
			)
		);

		$this->assertArrayHasKey( 'rendered', $get_result['content'] );

		// Without a raw counterpart (view context), rendered is preserved.
		$view_result = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'execute',
			array( $config, array( 'context' => 'view' ) )
		);

		$this->assertArrayHasKey( 'rendered', $view_result[0]['content'] );
	}

	/**
	 * Test that input schemas reject unknown properties.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_input_schema_rejects_unknown_properties() {

		$schema = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'get_input_schema',
			array(
				array(
					'method'     => 'GET',
					'route'      => '/llms/v1/sections',
					'operation'  => 'list',
					'controller' => 'LLMS_REST_Sections_Controller',
				),
			)
		);

		$this->assertFalse( $schema['additionalProperties'] );

		$result = rest_validate_value_from_schema( array( 'not_a_real_param' => 123 ), $schema, 'input' );
		$this->assertIsWPError( $result );

		$result = rest_validate_value_from_schema( array( 'parent' => 123 ), $schema, 'input' );
		$this->assertTrue( $result );
	}

	/**
	 * Test that a list operation returning a deliberate REST 404 yields an empty array.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_execute_returns_empty_array_for_empty_list() {

		wp_set_current_user( $this->user_allowed );

		$student_id = $this->factory->student->create();

		$result = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'execute',
			array(
				array(
					'method'     => 'GET',
					'route'      => '/llms/v1/students/{id}/enrollments',
					'operation'  => 'list',
					'controller' => 'LLMS_REST_Enrollments_Controller',
				),
				array( 'id' => $student_id ),
			)
		);

		$this->assertSame( array(), $result );
	}

	/**
	 * Test that read operations default the context to edit.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_read_operations_default_to_edit_context() {

		$list_config = array(
			'method'     => 'GET',
			'route'      => '/llms/v1/courses',
			'operation'  => 'list',
			'controller' => 'LLMS_REST_Courses_Controller',
		);

		$schema = LLMS_Unit_Test_Util::call_method( 'LLMS_REST_Ability_Factory', 'get_input_schema', array( $list_config ) );
		$this->assertEquals( 'edit', $schema['properties']['context']['default'] );

		$defaults = LLMS_Unit_Test_Util::call_method( 'LLMS_REST_Ability_Factory', 'get_default_params', array( $list_config ) );
		$this->assertEquals( 'edit', $defaults['context'] );

		$get_config = array_merge( $this->get_item_config() );

		$schema = LLMS_Unit_Test_Util::call_method( 'LLMS_REST_Ability_Factory', 'get_input_schema', array( $get_config ) );
		$this->assertEquals( 'edit', $schema['properties']['context']['default'] );

		$defaults = LLMS_Unit_Test_Util::call_method( 'LLMS_REST_Ability_Factory', 'get_default_params', array( $get_config ) );
		$this->assertEquals( 'edit', $defaults['context'] );

		// Omitted context is a real query param so rest_do_request() cannot
		// overwrite it with the matched route's context=view default.
		$request = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'build_request',
			array(
				$get_config,
				array( 'id' => 123 ),
			)
		);
		$this->assertEquals( 'edit', $request['context'] );
		$this->assertEquals( 'edit', $request->get_query_params()['context'] );

		// Explicit input still wins over the default.
		$request = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'build_request',
			array(
				array_merge( $get_config, array( 'default_params' => $defaults ) ),
				array(
					'id'      => 123,
					'context' => 'view',
				),
			)
		);
		$this->assertEquals( 'view', $request['context'] );
		$this->assertEquals( 'view', $request->get_query_params()['context'] );
	}

	/**
	 * Test that get-student returns edit fields when context is omitted.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_execute_get_student_defaults_to_edit_context() {

		wp_set_current_user( $this->user_allowed );

		$student_id = $this->factory->student->create(
			array(
				'user_email' => 'ability-edit-context@mock.tld',
			)
		);

		$config = array(
			'method'     => 'GET',
			'route'      => '/llms/v1/students/{id}',
			'operation'  => 'get',
			'controller' => 'LLMS_REST_Students_Controller',
		);

		$result = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'execute',
			array(
				$config,
				array( 'id' => $student_id ),
			)
		);

		$this->assertArrayHasKey( 'email', $result );
		$this->assertEquals( 'ability-edit-context@mock.tld', $result['email'] );

		$view_result = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'execute',
			array(
				$config,
				array(
					'id'      => $student_id,
					'context' => 'view',
				),
			)
		);

		$this->assertArrayNotHasKey( 'email', $view_result );
	}

	/**
	 * Item ability config used by permission tests.
	 *
	 * @return array
	 */
	private function get_item_config() {
		return array(
			'method'     => 'GET',
			'route'      => '/llms/v1/courses/{id}',
			'operation'  => 'get',
			'controller' => 'LLMS_REST_Courses_Controller',
		);
	}

	/**
	 * Test that a REST 404 from the permission check is treated as allowed.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_check_permission_allows_not_found() {

		wp_set_current_user( $this->user_allowed );

		$allowed = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'check_permission',
			array(
				$this->get_item_config(),
				array( 'id' => 99999999 ),
			)
		);

		$this->assertTrue( $allowed );
	}

	/**
	 * Test that authorization failures from the permission check remain denied.
	 *
	 * @since 10.2.0
	 *
	 * @return void
	 */
	public function test_check_permission_denies_unauthorized() {

		wp_set_current_user( 0 );

		$allowed = LLMS_Unit_Test_Util::call_method(
			'LLMS_REST_Ability_Factory',
			'check_permission',
			array(
				array(
					'method'     => 'POST',
					'route'      => '/llms/v1/courses',
					'operation'  => 'create',
					'controller' => 'LLMS_REST_Courses_Controller',
				),
				array(
					'title'   => 'Nope',
					'content' => 'Nope',
				),
			)
		);

		$this->assertFalse( $allowed );
	}

	/**
	 * Test that an object with no properties (e.g. `meta`) doesn't encode `properties` as a JSON list.
	 *
	 * @since 11.1.0
	 *
	 * @link https://github.com/gocodebox/lifterlms/issues/3484
	 *
	 * @return void
	 */
	public function test_input_schema_omits_empty_properties() {

		foreach ( array( 'LLMS_REST_Courses_Controller' => 'courses', 'LLMS_REST_Lessons_Controller' => 'lessons' ) as $controller => $route ) {

			$schema = LLMS_Unit_Test_Util::call_method(
				'LLMS_REST_Ability_Factory',
				'get_input_schema',
				array(
					array(
						'method'     => 'POST',
						'route'      => '/llms/v1/' . $route,
						'operation'  => 'create',
						'controller' => $controller,
					),
				)
			);

			$this->assertArrayHasKey( 'meta', $schema['properties'] );
			$this->assertSame( 'object', $schema['properties']['meta']['type'] );
			$this->assertArrayNotHasKey( 'properties', $schema['properties']['meta'] );
			$this->assertStringNotContainsString( '"properties":[]', wp_json_encode( $schema ) );
		}
	}

	/**
	 * Test that read outputs validate when registered meta is returned as `null`.
	 *
	 * WordPress returns `null` for a registered meta value that fails its own schema, such as
	 * Elementor's `_elementor_page_settings` object meta, whose default is the string `'{}'`.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_output_schema_accepts_null_meta_values() {

		$meta_args = array(
			'single'       => true,
			'type'         => 'object',
			'show_in_rest' => array(
				'schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'hide_title' => array(
							'type' => 'string',
							'enum' => array( 'yes', 'no' ),
						),
					),
					'default'              => '{}',
					'additionalProperties' => true,
				),
			),
		);
		register_post_meta( 'lesson', '_elementor_page_settings', $meta_args );
		register_post_meta( 'course', '_elementor_page_settings', $meta_args );

		wp_set_current_user( $this->user_allowed );

		$course  = $this->factory->course->create_and_get( array( 'sections' => 1, 'lessons' => 2 ) );
		$section = $course->get_sections()[0];
		$lessons = $section->get_lessons( 'ids' );

		// One lesson without the meta (invalid default) and one with a value outside the meta's enum.
		update_post_meta( $lessons[1], '_elementor_page_settings', array( 'hide_title' => '' ) );

		$configs = array(
			array(
				array(
					'method'     => 'GET',
					'route'      => '/llms/v1/lessons',
					'operation'  => 'list',
					'controller' => 'LLMS_REST_Lessons_Controller',
				),
				array(
					'parent'  => $section->get( 'id' ),
					'orderby' => 'order',
				),
			),
			array(
				array(
					'method'     => 'GET',
					'route'      => '/llms/v1/courses/{id}',
					'operation'  => 'get',
					'controller' => 'LLMS_REST_Courses_Controller',
				),
				array( 'id' => $course->get( 'id' ) ),
			),
		);

		foreach ( $configs as list( $config, $input ) ) {

			$output = LLMS_Unit_Test_Util::call_method( 'LLMS_REST_Ability_Factory', 'execute', array( $config, $input ) );
			$schema = LLMS_Unit_Test_Util::call_method( 'LLMS_REST_Ability_Factory', 'get_output_schema', array( $config ) );
			$items  = 'list' === $config['operation'] ? $output : array( $output );

			$this->assertNotEmpty( $items );
			foreach ( $items as $item ) {
				$this->assertNull( $item['meta']['_elementor_page_settings'] );
			}
			$this->assertTrue( rest_validate_value_from_schema( $output, $schema, 'output' ) );
		}

		unregister_post_meta( 'lesson', '_elementor_page_settings' );
		unregister_post_meta( 'course', '_elementor_page_settings' );
	}
}
