<?php
/**
 * Test the instructors column of the courses and memberships reporting tables.
 *
 * @package LifterLMS/Tests/Tables
 *
 * @group admin_tables
 *
 * @since 11.1.0
 */
class LLMS_Test_Table_Courses_Memberships extends LLMS_UnitTestCase {

	/**
	 * Load the table classes.
	 *
	 * @since 11.1.0
	 *
	 * @return void
	 */
	public static function set_up_before_class() {

		parent::set_up_before_class();
		require_once LLMS_PLUGIN_DIR . 'includes/abstracts/llms.abstract.exportable.admin.table.php';
		require_once LLMS_PLUGIN_DIR . 'includes/admin/reporting/tables/llms.table.courses.php';
		require_once LLMS_PLUGIN_DIR . 'includes/admin/reporting/tables/llms.table.memberships.php';

	}

	/**
	 * Data provider: table class and product post type.
	 *
	 * @since 11.1.0
	 *
	 * @return array[]
	 */
	public function provider_tables() {
		return array(
			'courses'     => array( 'LLMS_Table_Courses', 'course' ),
			'memberships' => array( 'LLMS_Table_Memberships', 'llms_membership' ),
		);
	}

	/**
	 * Test instructor labels are sanitized when saved and escaped in the instructors column.
	 *
	 * @since 11.1.0
	 *
	 * @dataProvider provider_tables
	 *
	 * @param string $table_class Table class name.
	 * @param string $post_type   Product post type.
	 * @return void
	 */
	public function test_instructor_label_markup( $table_class, $post_type ) {

		$instructor_id = $this->factory->user->create(
			array(
				'role'         => 'instructor',
				'display_name' => 'Jane',
			)
		);
		$post_id       = $this->factory->post->create( array( 'post_type' => $post_type ) );
		$product       = llms_get_post( $post_id );
		$table         = new $table_class();

		$product->set_instructors(
			array(
				array(
					'id'    => $instructor_id,
					'label' => '<img src=x onerror=alert(1)>Coach',
				),
			)
		);
		$this->assertSame( 'Coach', $product->get_instructors()[0]['label'] );

		// Labels saved before they were sanitized are escaped on output.
		update_post_meta(
			$post_id,
			'_llms_instructors',
			array(
				array(
					'id'         => $instructor_id,
					'label'      => '<img src=x onerror=alert(1)>',
					'visibility' => 'visible',
				),
			)
		);
		$this->assertSame( 'Jane (&lt;img src=x onerror=alert(1)&gt;)', LLMS_Unit_Test_Util::call_method( $table, 'get_data', array( 'instructors', get_post( $post_id ) ) ) );

	}

	/**
	 * Test the instructor filter doesn't let an instructor list another instructor's products.
	 *
	 * @since 11.1.0
	 *
	 * @dataProvider provider_tables
	 *
	 * @param string $table_class Table class name.
	 * @param string $post_type   Product post type.
	 * @return void
	 */
	public function test_instructor_filter_scoped_to_own_products( $table_class, $post_type ) {

		$instructor_a = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$instructor_b = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$products     = array();
		foreach ( array( $instructor_a, $instructor_b ) as $instructor_id ) {
			$post_id = $this->factory->post->create(
				array(
					'post_type'   => $post_type,
					'post_status' => 'private',
				)
			);
			llms_get_post( $post_id )->set_instructors( array( array( 'id' => $instructor_id ) ) );
			$products[ $instructor_id ] = $post_id;
		}

		$get_ids = function ( $filter ) use ( $table_class ) {
			$table = new $table_class();
			$table->get_results(
				array(
					'filter'   => $filter,
					'filterby' => 'instructor',
				)
			);
			return array_values( wp_list_pluck( (array) $table->get_tbody_data(), 'ID' ) );
		};

		wp_set_current_user( $instructor_b );
		$this->assertSame( array(), $get_ids( $instructor_a ) );
		$this->assertSame( array( $products[ $instructor_b ] ), $get_ids( $instructor_b ) );
		$this->assertSame( array( $products[ $instructor_b ] ), $get_ids( 'any' ) );

		// Users who can view others' reports can still filter by any instructor.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( $products[ $instructor_a ] ), $get_ids( $instructor_a ) );

	}

	/**
	 * Data provider: sortable column and the course property displayed in it.
	 *
	 * @since [version]
	 *
	 * @return array[]
	 */
	public function provider_calculated_columns() {
		return array(
			'progress' => array( 'progress', 'average_progress' ),
			'grade'    => array( 'grade', 'average_grade' ),
		);
	}

	/**
	 * Test sorting the courses table by a calculated column uses that column's data and keeps every course.
	 *
	 * @since [version]
	 *
	 * @dataProvider provider_calculated_columns
	 *
	 * @param string $orderby  Table column ID.
	 * @param string $property Course property displayed in the column.
	 * @return void
	 */
	public function test_courses_sorted_by_calculated_column( $orderby, $property ) {

		$instructor_id = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$other_id      = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$other         = 'average_grade' === $property ? 'average_progress' : 'average_grade';

		// The other property sorts in the opposite direction. Null means the value hasn't been calculated.
		$courses = array();
		foreach ( array(
			'high'    => array( 100, 1 ),
			'low'     => array( 9.25, 3 ),
			'mid'     => array( 9.75, 2 ),
			'not_set' => array( null, null ),
		) as $key => $values ) {
			$courses[ $key ] = $this->factory->post->create( array( 'post_type' => 'course' ) );
			$course          = llms_get_post( $courses[ $key ] );
			$course->set_instructors( array( array( 'id' => $instructor_id ) ) );
			if ( ! is_null( $values[0] ) ) {
				$course->set( $property, $values[0] );
				$course->set( $other, $values[1] );
			}
		}

		$other_course = $this->factory->post->create( array( 'post_type' => 'course' ) );
		llms_get_post( $other_course )->set_instructors( array( array( 'id' => $other_id ) ) );
		llms_get_post( $other_course )->set( $property, 50 );

		$get_ids = function ( $order, $filter ) use ( $orderby ) {
			$table = new LLMS_Table_Courses();
			$table->get_results(
				array(
					'filter'   => $filter,
					'filterby' => 'instructors',
					'order'    => $order,
					'orderby'  => $orderby,
				)
			);
			return array_values( wp_list_pluck( (array) $table->get_tbody_data(), 'ID' ) );
		};

		$asc = array( $courses['not_set'], $courses['low'], $courses['mid'], $courses['high'] );

		// Admins: all courses, and courses filtered by an instructor.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$all_asc = array( $courses['not_set'], $courses['low'], $courses['mid'], $other_course, $courses['high'] );
		$this->assertSame( $all_asc, $get_ids( 'ASC', 'any' ) );
		$this->assertSame( array_reverse( $all_asc ), $get_ids( 'DESC', 'any' ) );
		$this->assertSame( $asc, $get_ids( 'ASC', $instructor_id ) );

		// Instructors: only their own courses.
		wp_set_current_user( $instructor_id );
		$this->assertSame( $asc, $get_ids( 'ASC', 'any' ) );
		$this->assertSame( array_reverse( $asc ), $get_ids( 'DESC', 'any' ) );

	}

	/**
	 * Test courses with the same calculated value are split across pages without repeating or skipping any.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_courses_sorted_by_calculated_column_pagination() {

		$courses = $this->factory->post->create_many( 5, array( 'post_type' => 'course' ) );
		llms_get_post( $courses[1] )->set( 'average_progress', 0 );
		llms_get_post( $courses[3] )->set( 'average_progress', 0 );

		$per_page = function () {
			return 2;
		};
		add_filter( 'llms_reporting_courses_per_page', $per_page );
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		$ids = array();
		foreach ( array( 1, 2, 3 ) as $page ) {
			$table = new LLMS_Table_Courses();
			$table->get_results(
				array(
					'order'   => 'DESC',
					'orderby' => 'progress',
					'page'    => $page,
				)
			);
			$ids = array_merge( $ids, wp_list_pluck( $table->get_tbody_data(), 'ID' ) );
		}

		remove_filter( 'llms_reporting_courses_per_page', $per_page );

		// A value that isn't calculated yet sorts the same as 0.
		$this->assertSame( array_reverse( $courses ), $ids );

	}
}
