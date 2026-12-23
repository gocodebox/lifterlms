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
	 * Post types which use the instructors post table.
	 *
	 * @var string[]
	 */
	private $post_types = array( 'course', 'llms_membership' );

	/**
	 * Set up before class.
	 *
	 * @return void
	 */
	public static function set_up_before_class() {

		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once LLMS_PLUGIN_DIR . 'includes/admin/post-types/post-tables/class.llms.admin.post.table.instructors.php';

	}

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	public function set_up() {

		parent::set_up();
		new LLMS_Admin_Post_Table_Instructors();

	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tear_down() {

		$_GET     = array();
		$_REQUEST = array();
		set_current_screen( 'front' );
		parent::tear_down();

	}

	/**
	 * Create a post, optionally with a list of instructors.
	 *
	 * @param string     $post_type   Post type.
	 * @param int        $author      Author user ID.
	 * @param int[]|null $instructors Instructor user IDs. Use `null` to save no instructors.
	 * @param array      $args        Additional post arguments.
	 * @return int
	 */
	private function create_post( $post_type, $author, $instructors = null, $args = array() ) {

		$id = $this->factory->post->create(
			array_merge(
				array(
					'post_type'   => $post_type,
					'post_author' => $author,
				),
				$args
			)
		);

		delete_post_meta( $id, '_llms_instructors' );
		if ( $instructors ) {
			llms_get_post( $id )->set_instructors(
				array_map(
					function ( $user_id ) {
						return array( 'id' => $user_id );
					},
					$instructors
				)
			);
		}

		return $id;

	}

	/**
	 * Load the list screen of a post type.
	 *
	 * @param string $post_type Post type.
	 * @param array  $args      Additional URL parameters.
	 * @return array {
	 *     @type int[]    $ids   IDs of the listed posts.
	 *     @type int      $total Total number of items used for the pagination.
	 *     @type string[] $views View links, without HTML.
	 * }
	 */
	private function load_list( $post_type, $args = array() ) {

		$args = array_merge( array( 'post_type' => $post_type ), $args );

		$this->mockGetRequest( $args );
		$_GET     = $args;
		$_REQUEST = $args;

		set_current_screen( 'edit-' . $post_type );

		$table = _get_list_table( 'WP_Posts_List_Table', array( 'screen' => 'edit-' . $post_type ) );
		$table->prepare_items();

		ob_start();
		$table->views();
		preg_match_all( "#<li class='([^']+)'>(.*?)(?: \||</li>)#s", ob_get_clean(), $views );

		$ids = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
		sort( $ids );

		return array(
			'ids'   => $ids,
			'total' => $table->get_pagination_arg( 'total_items' ),
			'views' => array_map( 'wp_strip_all_tags', array_combine( $views[1], $views[2] ) ),
		);

	}

	/**
	 * Test instructors and assistants only find the posts they author or instruct.
	 *
	 * @return void
	 */
	public function test_list_is_limited_for_instructors() {

		$other = $this->factory->user->create( array( 'role' => 'instructor' ) );

		foreach ( array( 'instructor', 'instructors_assistant' ) as $role ) {

			$user = $this->factory->user->create( array( 'role' => $role ) );
			wp_set_current_user( $user );

			foreach ( $this->post_types as $post_type ) {

				$listed = array(
					$this->create_post( $post_type, $user, array( $user ) ),
					$this->create_post( $post_type, $other, array( $other, $user ) ),
					// Posts without saved instructors fall back to the author.
					$this->create_post( $post_type, $user ),
				);
				$this->create_post( $post_type, $other, array( $other ) );
				$this->create_post( $post_type, $other );

				$list = $this->load_list( $post_type );

				$this->assertSame( $listed, $list['ids'], "{$role}: {$post_type}" );
				$this->assertSame( 3, $list['total'], "{$role}: {$post_type}" );

				// The "All" link WordPress adds when the user authored some of the posts.
				$this->assertSame( $listed, $this->load_list( $post_type, array( 'all_posts' => 1 ) )['ids'], "{$role}: {$post_type}" );

			}
		}

	}

	/**
	 * Test an instructor without any posts gets an empty list.
	 *
	 * @return void
	 */
	public function test_list_is_empty_without_own_posts() {

		$other = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$this->create_post( 'course', $other, array( $other ) );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'instructor' ) ) );

		$list = $this->load_list( 'course' );

		$this->assertSame( array(), $list['ids'] );
		$this->assertSame( array( 'all' => 'All (0)' ), $list['views'] );

	}

	/**
	 * Test the search, status, and author filters can't be used to find posts of other instructors.
	 *
	 * @return void
	 */
	public function test_list_filters_stay_limited() {

		$user  = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$other = $this->factory->user->create( array( 'role' => 'instructor' ) );

		$draft    = array(
			'post_status' => 'draft',
			'post_title'  => 'Needle draft',
		);
		$own      = $this->create_post( 'course', $user, array( $user ), array( 'post_title' => 'Needle own' ) );
		$shared   = $this->create_post( 'course', $other, array( $other, $user ), array( 'post_title' => 'Shared' ) );
		$my_draft = $this->create_post( 'course', $user, array( $user ), $draft );
		$this->create_post( 'course', $other, array( $other ), array( 'post_title' => 'Needle other' ) );
		$this->create_post( 'course', $other, array( $other ), $draft );

		wp_set_current_user( $user );

		$this->assertSame( array( $own, $my_draft ), $this->load_list( 'course', array( 's' => 'Needle' ) )['ids'] );
		$this->assertSame( array( $my_draft ), $this->load_list( 'course', array( 'post_status' => 'draft' ) )['ids'] );
		$this->assertSame( array( $shared ), $this->load_list( 'course', array( 'author' => $other ) )['ids'] );

	}

	/**
	 * Test the view links only count the posts an instructor can find in the list.
	 *
	 * @return void
	 */
	public function test_views_are_limited_for_instructors() {

		$user  = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$other = $this->factory->user->create( array( 'role' => 'instructor' ) );

		foreach ( $this->post_types as $post_type ) {

			$this->create_post( $post_type, $user, array( $user ) );
			$this->create_post( $post_type, $other, array( $other, $user ) );
			$this->create_post( $post_type, $user, array( $user ), array( 'post_status' => 'draft' ) );
			$this->create_post( $post_type, $user, array( $user ), array( 'post_status' => 'private' ) );
			// WordPress doesn't list private posts of other authors.
			$this->create_post( $post_type, $other, array( $other, $user ), array( 'post_status' => 'private' ) );

			$this->create_post( $post_type, $other, array( $other ) );
			$this->create_post( $post_type, $other, array( $other ), array( 'post_status' => 'draft' ) );
			$this->create_post( $post_type, $other, array( $other ), array( 'post_status' => 'pending' ) );

			wp_set_current_user( $user );
			$list = $this->load_list( $post_type );

			$this->assertCount( 4, $list['ids'], $post_type );
			$this->assertSame(
				array(
					'all'     => 'All (4)',
					'publish' => 'Published (2)',
					'draft'   => 'Draft (1)',
					'private' => 'Private (1)',
				),
				$list['views'],
				$post_type
			);

		}

	}

	/**
	 * Test users who can edit the posts of others still find everything.
	 *
	 * @return void
	 */
	public function test_list_is_not_limited_for_managers() {

		$instructor = $this->factory->user->create( array( 'role' => 'instructor' ) );

		foreach ( array( 'administrator', 'lms_manager' ) as $role ) {

			$user = $this->factory->user->create( array( 'role' => $role ) );
			wp_set_current_user( $user );

			foreach ( $this->post_types as $post_type ) {

				$before = $this->load_list( $post_type )['total'];

				$own = $this->create_post( $post_type, $user, array( $user ) );
				$this->create_post( $post_type, $instructor, array( $instructor ) );

				$list = $this->load_list( $post_type );
				$all  = $before + 2;

				$this->assertSame( $all, $list['total'], "{$role}: {$post_type}" );
				$this->assertSame( "All ({$all})", $list['views']['all'], "{$role}: {$post_type}" );
				$this->assertSame( 'Mine (1)', $list['views']['mine'], "{$role}: {$post_type}" );
				$this->assertSame( array( $own ), $this->load_list( $post_type, array( 'author' => $user ) )['ids'], "{$role}: {$post_type}" );

			}
		}

	}

	/**
	 * Test queries and counts outside of the list screens are not changed.
	 *
	 * @return void
	 */
	public function test_other_queries_are_not_limited() {

		$other = $this->factory->user->create( array( 'role' => 'instructor' ) );
		$id    = $this->create_post( 'course', $other, array( $other ) );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'instructor' ) ) );

		set_current_screen( 'dashboard' );
		$this->assertSame( 1, (int) wp_count_posts( 'course' )->publish );

		set_current_screen( 'edit-course' );
		$this->assertSame( array( $id ), get_posts( array( 'post_type' => 'course', 'fields' => 'ids' ) ) );

	}
}
