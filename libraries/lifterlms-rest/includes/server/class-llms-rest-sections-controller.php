<?php
/**
 * REST Sections Controller
 *
 * @package LifterLMS_REST/Classes/Controllers
 *
 * @since 1.0.0-beta.1
 * @version 1.0.0-beta.27
 */

defined( 'ABSPATH' ) || exit;


/**
 * LLMS_REST_Sections_Controller class.
 *
 * @since 1.0.0-beta.1
 * @since 1.0.0-beta.7 `prepare_objects_query()` renamed to `prepare_collection_query_args()`.
 *                     Fix the way we get the section's parent course object when building the resource links.
 * @since 1.0.0-beta.9 Removed `create_llms_post()` and `get_object()` methods, now abstracted in `LLMS_REST_Posts_Controller` class.
 * @since 1.0.0-beta.12 Updated `$this->prepare_collection_query_args()` to reflect changes in the parent class.
 * @since 1.0.0-beta.14 Update `prepare_links()` to accept a second parameter, `WP_REST_Request`.
 */
class LLMS_REST_Sections_Controller extends LLMS_REST_Posts_Controller {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'sections';

	/**
	 * Post type.
	 *
	 * @var string
	 */
	protected $post_type = 'section';

	/**
	 * Parent id.
	 *
	 * @var int
	 */
	protected $parent_id;

	/**
	 * Schema properties available for ordering the collection.
	 *
	 * @var string[]
	 */
	protected $orderby_properties = array(
		'id',
		'title',
		'date_created',
		'date_updated',
		'order',
		'relevance',
	);

	/**
	 * Lessons controller class.
	 *
	 * @var string
	 */
	protected $content_controller_class;

	/**
	 * Lessons controller.
	 *
	 * @var LLMS_REST_Lessons_Controller
	 */
	protected $content_controller;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.0-beta.27 Call parent constructor.
	 *
	 * @param string $content_controller_class Optional. The class name of the content controller. Default 'LLMS_REST_Lessons_Controller'.
	 * @return void
	 */
	public function __construct( $content_controller_class = 'LLMS_REST_Lessons_Controller' ) {

		parent::__construct();

		$this->collection_params        = $this->build_collection_params();
		$this->content_controller_class = $content_controller_class;

		if ( $this->content_controller_class && class_exists( $this->content_controller_class ) ) {
			$this->content_controller = new $this->content_controller_class();
			$this->content_controller->set_collection_params( $this->get_content_collection_params() );
		}
	}

	/**
	 * Register routes.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return void
	 */
	public function register_routes() {

		parent::register_routes();

		if ( isset( $this->content_controller ) ) {
			register_rest_route(
				$this->namespace,
				'/' . $this->rest_base . '/(?P<id>[\d]+)/content',
				array(
					'args'   => array(
						'id' => array(
							// translators: %1$s the post type name.
							'description' => sprintf( __( 'Unique %1$s Identifier. The WordPress Post ID', 'lifterlms' ), $this->post_type ),
							'type'        => 'integer',
						),
					),
					array(
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => array( $this, 'get_content_items' ),
						'permission_callback' => array( $this->content_controller, 'get_items_permissions_check' ),
						'args'                => $this->content_controller->get_collection_params(),
					),
					'schema' => array( $this->content_controller, 'get_public_item_schema' ),
				)
			);
		}
	}

	/**
	 * Retrieves an array of arguments for the delete endpoint.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return array Delete endpoint arguments.
	 */
	public function get_delete_item_args() {
		return array();
	}

	/**
	 * Whether the delete should be forced.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return bool True if the delete should be forced, false otherwise.
	 */
	protected function is_delete_forced( $request ) {
		return true;
	}

	/**
	 * Whether the trash is supported.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return bool True if the trash is supported, false otherwise.
	 */
	protected function is_trash_supported() {
		return false;
	}

	/**
	 * Set parent id.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param int $parent_id Course parent id.
	 * @return void
	 */
	public function set_parent_id( $parent_id ) {
		$this->parent_id = $parent_id;
	}

	/**
	 * Get parent id.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return int|null Course parent id. Null if not set.
	 */
	public function get_parent_id() {
		return isset( $this->parent_id ) ? $this->parent_id : null;
	}

	/**
	 * Prepares a single post for create or update.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return array|WP_Error Array of llms post args or WP_Error.
	 */
	protected function prepare_item_for_database( $request ) {

		$prepared_item = parent::prepare_item_for_database( $request );

		$schema = $this->get_item_schema();

		// LLMS Section parent id.
		if ( ! empty( $schema['properties']['parent_id'] ) && isset( $request['parent_id'] ) ) {

			$parent_course = llms_get_post( $request['parent_id'] );

			if ( ! $parent_course || ! is_a( $parent_course, 'LLMS_Course' ) ) {
				return llms_rest_bad_request_error( __( 'Invalid parent_id param. It must be a valid Course ID.', 'lifterlms' ) );
			}

			if ( ! current_user_can( 'edit_post', $parent_course->get( 'id' ) ) ) {
				return llms_rest_authorization_required_error( __( 'Sorry, you are not allowed to create or move sections into the requested course.', 'lifterlms' ) );
			}

			$prepared_item['parent_course'] = $request['parent_id'];
		}

		// LLMS Section order.
		if ( ! empty( $schema['properties']['order'] ) && isset( $request['order'] ) ) {

			// order must be > 0. It's sanitized as absint so it cannot come as negative value.
			if ( 0 === $request['order'] ) {
				return llms_rest_bad_request_error( __( 'Invalid order param. It must be greater than 0.', 'lifterlms' ) );
			}

			$prepared_item['order'] = $request['order'];
		} elseif ( empty( $request['id'] ) && ! is_wp_error( $prepared_item ) && ! empty( $prepared_item['parent_course'] ) ) {
			$prepared_item['order'] = $this->get_next_order( $prepared_item['parent_course'] );
		}

		return $prepared_item;
	}

	/**
	 * Retrieve the next order for a new section in a course.
	 *
	 * @since 10.2.0
	 *
	 * @param int $parent_id Course post ID.
	 * @return int
	 */
	protected function get_next_order( $parent_id ) {

		$query = new WP_Query(
			array(
				'post_type'              => 'section',
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => 1,
				'orderby'                => 'meta_value_num',
				'meta_key'               => '_llms_order',
				'order'                  => 'DESC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					array(
						'key'   => '_llms_parent_course',
						'value' => absint( $parent_id ),
					),
				),
			)
		);

		if ( empty( $query->posts ) ) {
			return 1;
		}

		return absint( get_post_meta( $query->posts[0], '_llms_order', true ) ) + 1;
	}

	/**
	 * Resequence section orders after a create/update with an explicit order.
	 *
	 * @since 10.2.0
	 *
	 * @param LLMS_Section    $section       LLMS_Section instance.
	 * @param WP_REST_Request $request       Full details about the request.
	 * @param array           $schema        The item schema.
	 * @param array           $prepared_item Prepared item array.
	 * @param bool            $creating      Optional. Whether we're in creation or update phase. Default true (create).
	 * @return bool|WP_Error True on success or false if nothing to update, WP_Error object if something went wrong during the update.
	 */
	protected function update_additional_object_fields( $section, $request, $schema, $prepared_item, $creating = true ) {

		// An explicit order is a position request: resequence siblings so orders stay unique.
		if ( ! empty( $schema['properties']['order'] ) && ! empty( $request['order'] ) ) {
			$this->resequence_siblings( $section );
			return true;
		}

		return false;
	}

	/**
	 * Insert a section at its explicit order among its course siblings and resequence them.
	 *
	 * The explicit `order` is treated as a 1-based position: the position is clamped to the
	 * number of sections in the course, siblings at that position and after are shifted,
	 * and all sibling orders are rewritten sequentially (1..n) so they remain unique.
	 *
	 * @since 10.2.0
	 *
	 * @param LLMS_Section $section Section instance whose stored order is the requested position.
	 * @return void
	 */
	protected function resequence_siblings( $section ) {

		$parent_id = absint( $section->get( 'parent_course' ) );
		if ( ! $parent_id ) {
			return;
		}

		$siblings = get_posts(
			array(
				'post_type'              => 'section',
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => -1,
				'orderby'                => 'meta_value_num',
				'meta_key'               => '_llms_order',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'post__not_in'           => array( $section->get( 'id' ) ),
				'update_post_term_cache' => false,
				'meta_query'             => array(
					array(
						'key'   => '_llms_parent_course',
						'value' => $parent_id,
					),
				),
			)
		);

		$position = min( max( 1, absint( $section->get( 'order' ) ) ), count( $siblings ) + 1 );
		array_splice( $siblings, $position - 1, 0, array( absint( $section->get( 'id' ) ) ) );

		foreach ( $siblings as $index => $sibling_id ) {
			if ( absint( get_post_meta( $sibling_id, '_llms_order', true ) ) !== $index + 1 ) {
				update_post_meta( $sibling_id, '_llms_order', $index + 1 );
			}
		}
	}

	/**
	 * Get the Section's schema base, conforming to JSON Schema.
	 *
	 * @since 1.0.0-beta.27
	 *
	 * @return array
	 */
	public function get_item_schema_base() {

		$schema = parent::get_item_schema_base();

		// Section's title.
		$schema['properties']['title']['description'] = __( 'Section Title', 'lifterlms' );

		// Section's parent id.
		$schema['properties']['parent_id'] = array(
			'description' => __( 'WordPress post ID of the parent item. Must be a Course ID.', 'lifterlms' ),
			'type'        => 'integer',
			'context'     => array( 'view', 'edit' ),
			'arg_options' => array(
				'sanitize_callback' => 'absint',
			),
			'required'    => true,
		);

		// Section order.
		$schema['properties']['order'] = array(
			'description' => __( 'Order of the section within the course. Treated as a 1-based position on create/update: sibling sections at that position and after are shifted so orders remain unique. Omit to append the section after its siblings.', 'lifterlms' ),
			'type'        => 'integer',
			'context'     => array( 'view', 'edit' ),
			'arg_options' => array(
				'sanitize_callback' => 'absint',
			),
		);

		// remove unnecessary properties.
		$unnecessary_properties = array(
			'permalink',
			'slug',
			'content',
			'menu_order',
			'excerpt',
			'featured_media',
			'status',
			'password',
			'featured_media',
			'comment_status',
			'ping_status',
		);

		foreach ( $unnecessary_properties as $unnecessary_property ) {
			unset( $schema['properties'][ $unnecessary_property ] );
		}

		return $schema;
	}

	/**
	 * Retrieves the query params for the objects collection.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return array The Enrollments collection parameters.
	 */
	public function get_collection_params() {
		return $this->collection_params;
	}

	/**
	 * Retrieves the query params for the objects collection.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param array $collection_params The Enrollments collection parameters to be set.
	 * @return void
	 */
	public function set_collection_params( $collection_params ) {
		$this->collection_params = $collection_params;
	}

	/**
	 * Retrieves the query params for the objects collection.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return array Collection parameters.
	 */
	public function build_collection_params() {

		$query_params = parent::get_collection_params();

		$query_params['parent'] = array(
			'description'       => __( 'Filter sections by the parent post (course) ID.', 'lifterlms' ),
			'type'              => 'integer',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$query_params['parent_id'] = array(
			'description'       => __( 'Alias for `parent`. Ignored when `parent` is provided.', 'lifterlms' ),
			'type'              => 'integer',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $query_params;
	}

	/**
	 * Prepare a single object output for response.
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.0-beta.23 Replaced call to deprecated `LLMS_Section::get_parent_course()` with `LLMS_Section::get( 'parent_course' )`.
	 *
	 * @param LLMS_Section    $section Section object.
	 * @param WP_REST_Request $request Full details about the request.
	 * @return array
	 */
	protected function prepare_object_for_response( $section, $request ) {

		$data = parent::prepare_object_for_response( $section, $request );

		// Parent course.
		$data['parent_id'] = $section->get( 'parent_course' );

		// Order.
		$data['order'] = $section->get( 'order' );

		return $data;
	}

	/**
	 * Format query arguments to retrieve a collection of objects.
	 *
	 * @since 1.0.0-beta.7
	 * @since 1.0.0-beta.12 Updated to reflect changes in the parent class.
	 * @since 1.0.0-beta.18 Correctly return errors.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return array|WP_Error
	 */
	protected function prepare_collection_query_args( $request ) {

		$query_args = parent::prepare_collection_query_args( $request );
		if ( is_wp_error( $query_args ) ) {
			return $query_args;
		}

		// Orderby 'order' requires a meta query.
		if ( isset( $query_args['orderby'] ) && 'order' === $query_args['orderby'] ) {
			$query_args = array_merge(
				$query_args,
				array(
					'meta_key' => '_llms_order',
					'orderby'  => 'meta_value_num',
				)
			);
		}

		// `parent_id` is an alias for `parent`, matching the item schema's field name.
		if ( empty( $request['parent'] ) && ! empty( $request['parent_id'] ) ) {
			$request['parent'] = absint( $request['parent_id'] );
		}

		if ( isset( $this->parent_id ) ) {
			$parent_id = $this->parent_id;
		} elseif ( ! empty( $request['parent'] ) && $request['parent'] > 1 ) {
			$parent_id = $request['parent'];
		}

		$parent_id = empty( $parent_id ) ? 0 : absint( $parent_id );

		// Filter by parent.
		if ( $parent_id ) {
			$query_args = array_merge(
				$query_args,
				array(
					'meta_query' => array(
						array(
							'key'     => '_llms_parent_course',
							'value'   => $parent_id,
							'compare' => '=',
						),
					),
				)
			);
		}

		return $this->limit_query_to_readable_courses( $query_args, $request, $parent_id );
	}

	/**
	 * Prepare links for the request.
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.0.0-beta.7 Fix the way we get the section's parent course object.
	 * @since 1.0.0-beta.14 Added `$request` parameter.
	 * @since 1.0.0-beta.23 Replaced call to deprecated `LLMS_Section::get_parent_course()` with `LLMS_Section::get( 'parent_course' )`.
	 *
	 * @param LLMS_Section    $section LLMS Section.
	 * @param WP_REST_Request $request Request object.
	 * @return array Links for the given object.
	 */
	protected function prepare_links( $section, $request ) {

		$links            = parent::prepare_links( $section, $request );
		$parent_course_id = $section->get( 'parent_course' );

		// If the section has no course parent return earlier.
		if ( ! $parent_course_id ) {
			return $links;
		}

		$parent_course = llms_get_post( $parent_course_id );
		if ( ! is_a( $parent_course, 'LLMS_Course' ) ) {
			return $links;
		}

		$section_id    = $section->get( 'id' );
		$section_links = array();

		// Parent (course).
		$section_links['parent'] = array(
			'type' => 'course',
			'href' => rest_url( sprintf( '/%s/%s/%d', 'llms/v1', 'courses', $parent_course_id ) ),
		);

		// Siblings.
		$section_links['siblings'] = array(
			'href' => add_query_arg(
				'parent',
				$parent_course_id,
				$links['collection']['href']
			),
		);

		// Next.
		$next_section = $section->get_next();
		if ( $next_section ) {
			$section_links['next'] = array(
				'href' => rest_url( sprintf( '/%s/%s/%d', $this->namespace, $this->rest_base, $next_section->get( 'id' ) ) ),
			);
		}

		// Previous.
		$previous_section = $section->get_previous();
		if ( $previous_section ) {
			$section_links['previous'] = array(
				'href' => rest_url( sprintf( '/%s/%s/%d', $this->namespace, $this->rest_base, $previous_section->get( 'id' ) ) ),
			);
		}

		return array_merge( $links, $section_links );
	}

	/**
	 * Check if a given request has access to read items.
	 *
	 * Sections are not public REST content: listing them requires an authenticated user.
	 *
	 * @since 1.1.3
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_Error|boolean
	 */
	public function get_items_permissions_check( $request ) {

		if ( ! is_user_logged_in() ) {
			return llms_rest_authorization_required_error();
		}

		return parent::get_items_permissions_check( $request );
	}

	/**
	 * Checks if a Section can be read
	 *
	 * @since 1.0.0-beta.1
	 * @since 1.1.3 Sections cannot be read by unauthenticated users, or when their course cannot be read.
	 *
	 * @param LLMS_Section $section The Section oject.
	 * @return bool Whether the post can be read.
	 */
	protected function check_read_permission( $section ) {

		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( ! $this->check_update_permission( $section ) && ! $this->can_read_related_post( $section->get( 'parent_course' ) ) ) {
			return false;
		}

		/**
		 * As of now, sections of password protected courses cannot be read
		 */
		if ( post_password_required( $section->get( 'parent_course' ) ) ) {
			return false;
		}

		return parent::check_read_permission( $section );
	}

	/**
	 * Checks if a section can be edited.
	 *
	 * The `section` post type has no capabilities of its own, so the generic post
	 * capabilities alone do not tell who may manage a section: the user must also
	 * be able to edit the section's course.
	 *
	 * @since [version]
	 *
	 * @param LLMS_Section $object Optional. The section. Default null.
	 * @return bool Whether the section can be edited.
	 */
	protected function check_update_permission( $object = null ) {

		$can_update = parent::check_update_permission( $object );

		return ( $can_update && ! is_null( $object ) ) ? $this->can_edit_parent_course( $object ) : $can_update;
	}

	/**
	 * Checks if a section can be deleted.
	 *
	 * @since [version]
	 *
	 * @param LLMS_Section $object The section.
	 * @return bool Whether the section can be deleted.
	 */
	protected function check_delete_permission( $object ) {
		return parent::check_delete_permission( $object ) && $this->can_edit_parent_course( $object );
	}

	/**
	 * Determine if the current user's role grants editing every section.
	 *
	 * @since [version]
	 *
	 * @return bool
	 */
	protected function can_edit_others_posts() {
		return parent::can_edit_others_posts() && ( is_super_admin() || ! empty( wp_get_current_user()->allcaps['edit_others_courses'] ) );
	}

	/**
	 * Determine if the current user can edit the course a section belongs to.
	 *
	 * @since [version]
	 *
	 * @param LLMS_Section $section The section.
	 * @return bool
	 */
	private function can_edit_parent_course( $section ) {

		$course_id = (int) $section->get( 'parent_course' );

		// A section whose course is gone can only be managed by LMS managers.
		if ( ! $course_id || 'course' !== get_post_type( $course_id ) ) {
			return current_user_can( 'manage_lifterlms' );
		}

		return current_user_can( 'edit_course', $course_id );
	}

	/**
	 * Retrieve the IDs of the sections the current user can read.
	 *
	 * Pagination totals come from the collection query, before the per-item
	 * read check runs. Sections of password protected or unreadable courses
	 * are refused by {@see LLMS_REST_Sections_Controller::check_read_permission()},
	 * so {@see LLMS_REST_Sections_Controller::limit_query_to_readable_courses()}
	 * removes them from the collection query to keep the pagination totals
	 * identical to the returned items. Only requests for sections of
	 * non-public statuses need the per-section check run here.
	 *
	 * @since 1.1.3
	 *
	 * @param array           $query_args Collection query arguments.
	 * @param WP_REST_Request $request    Request object.
	 * @return int[]|null Readable section IDs, or `null` when the query needs no restriction.
	 */
	protected function constrain_readable_post_ids( $query_args, $request = null ) {

		// Mirror the per-item check, which skips the parent course password check in edit context.
		$edit = $request && 'edit' === $request['context'];
		if ( $edit ) {
			add_filter( 'post_password_required', '__return_false' );
		}

		$readable = parent::constrain_readable_post_ids( $query_args );

		if ( $edit ) {
			remove_filter( 'post_password_required', '__return_false' );
		}

		return $readable;
	}

	/**
	 * Restrict collection query arguments to the sections of courses the current user can read.
	 *
	 * Mirrors the course checks of {@see LLMS_REST_Sections_Controller::check_read_permission()}:
	 * the course must be published, or readable or editable by the current user,
	 * and not password protected outside of the edit context.
	 *
	 * @since 1.1.3
	 *
	 * @param array           $query_args Collection query arguments.
	 * @param WP_REST_Request $request    Request object.
	 * @param int             $parent_id  Parent course ID the collection is limited to, or `0`.
	 * @return array
	 */
	protected function limit_query_to_readable_courses( $query_args, $request, $parent_id ) {

		// Users who can edit every section can read every section.
		if ( $this->can_edit_others_posts() ) {
			return $query_args;
		}

		$edit = 'edit' === $request['context'];

		// Sections of one course: check that course only.
		if ( $parent_id ) {
			$readable = ( $this->can_read_related_post( $parent_id ) || current_user_can( 'edit_post', $parent_id ) )
				&& ( $edit || ! post_password_required( $parent_id ) );
			if ( ! $readable ) {
				$query_args['post__in'] = array( 0 );
			}
			return $query_args;
		}

		$args = array( 'post_type' => 'course' );
		if ( ! $edit ) {
			$args['has_password'] = false;
		}

		// Published courses, and the current user's own courses whatever their status.
		$course_ids = $this->query_post_ids( array_merge( $args, array( 'post_status' => get_post_stati( array( 'public' => true ) ) ) ) );
		if ( get_current_user_id() ) {
			$course_ids = array_merge( $course_ids, $this->query_post_ids( array_merge( $args, array( 'author' => get_current_user_id() ) ) ) );
		}

		if ( ! $course_ids ) {
			$query_args['post__in'] = array( 0 );
			return $query_args;
		}

		$query_args['meta_query']   = isset( $query_args['meta_query'] ) ? $query_args['meta_query'] : array();
		$query_args['meta_query'][] = array(
			'key'     => '_llms_parent_course',
			'value'   => array_values( array_unique( $course_ids ) ),
			'compare' => 'IN',
		);

		return $query_args;
	}

	/**
	 * Retrieves the content controller.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return  LLMS_REST_Lessons_Controller|null
	 */
	public function get_content_controller() {
		return $this->content_controller;
	}

	/**
	 * Retrieves the query params for the lessons objects collection.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return array Collection parameters.
	 */
	public function get_content_collection_params() {

		$query_params = $this->content_controller->get_collection_params();

		$query_params['orderby']['enum']    = array(
			'order',
			'id',
			'title',
		);
		$query_params['orderby']['default'] = 'order';

		unset( $query_params['parent'] );

		return $query_params;
	}

	/**
	 * Get a collection of content items (lessons).
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_Error|WP_REST_Response
	 */
	public function get_content_items( $request ) {

		$this->content_controller->set_parent_id( $request['id'] );
		$result = $this->content_controller->get_items( $request );

		// Specs require 404 when no section's lessons are found.
		if ( ! is_wp_error( $result ) && empty( $result->data ) ) {
			return llms_rest_not_found_error();
		}

		return $result;
	}
}
