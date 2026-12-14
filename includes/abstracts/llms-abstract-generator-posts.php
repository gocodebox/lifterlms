<?php
/**
 * Generate LMS Content from export files or raw arrays of data.
 *
 * @package LifterLMS/Abstracts/Classes
 *
 * @since 4.7.0
 * @version 7.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * LLMS_Abstract_Generator_Posts class.
 *
 * Many methods in this class were moved from `LLMS_Generator`. The move has been
 * noted on these methods and their preexisting changelogs have been preserved.
 *
 * @since 4.7.0
 * @since 6.0.0 Removed the deprecated `LLMS_Abstract_Generator_Posts::increment()` method.
 */
abstract class LLMS_Abstract_Generator_Posts {

	/**
	 * Exception code: WP_Post creation error
	 *
	 * @var int
	 */
	const ERROR_CREATE_POST = 1000;

	/**
	 * Exception code: WP_Term creation error
	 *
	 * @var int
	 */
	const ERROR_CREATE_TERM = 1001;

	/**
	 * Exception code: WP_User creation error
	 *
	 * @var int
	 */
	const ERROR_CREATE_USER = 1002;

	/**
	 * Exception code: Requested LLMS_Post_Model subclass does not exist.
	 *
	 * @var int
	 */
	const ERROR_INVALID_POST = 1100;

	/**
	 * Default post status when status isn't set in $raw for a given post
	 *
	 * @var string
	 */
	private $default_post_status = 'draft';

	/**
	 * Array of images that have been sideloaded during generation
	 *
	 * Each array key will be the original source URL and the array value will be the new
	 * attachment post ID of the image that has been sideloaded into the current site.
	 *
	 * This array is checked prior to sideloading an image to ensure that if the same image is
	 * used multiple times throughout an import, the image is only sideloaded a single time.
	 *
	 * @var array
	 */
	protected $images = array();

	/**
	 * Array of reusable blocks that have been imported during generation
	 *
	 * Each array key will be the original block ID and the array value will be the new
	 * block ID.
	 *
	 * This array is checked prior to importing a reusable block to ensure that if the same
	 * block is used multiple times throughout an import, it will only be imported once.
	 *
	 * @var array
	 */
	protected $reusable_blocks = array();

	/**
	 * Associate raw tempids with actual created ids
	 *
	 * @var array
	 */
	protected $tempids = array();

	/**
	 * Construct a new generator instance with data
	 *
	 * @since 4.7.0
	 *
	 * @return void
	 */
	public function __construct() {

		// Load deps.
		$this->load_dependencies();
	}

	/**
	 * Add custom data to a post based on the 'custom' array
	 *
	 * @since 3.16.11
	 * @since 3.28.3 Add extra slashes around JSON strings.
	 * @since 3.30.2 Skip JSON evaluation for non-string values; make publicly accessible.
	 * @since 4.7.0 Moved from `LLMS_Generator`.
	 *
	 * @param int   $post_id WP Post ID.
	 * @param array $raw     Raw data.
	 * @return void
	 */
	public function add_custom_values( $post_id, $raw ) {

		// No custom data, return early.
		if ( empty( $raw['custom'] ) ) {
			return;
		}

		foreach ( $raw['custom'] as $custom_key => $custom_vals ) {

			// The featured image set from `featured_image` would otherwise get the original's as a second value.
			if ( '_thumbnail_id' === $custom_key && get_post_meta( $post_id, '_thumbnail_id', true ) ) {
				continue;
			}

			foreach ( $custom_vals as $val ) {
				$this->add_custom_value( $post_id, $custom_key, $val );
			}
		}
	}

	/**
	 * Add a "custom" post meta data for a given post
	 *
	 * Automatically slashes JSON data when supplied.
	 *
	 * Automatically unserializes serialized data so `add_post_meta()` can re-serialize.
	 *
	 * @since 4.7.0
	 *
	 * @param int    $post_id WP_Post ID.
	 * @param string $key     Meta key.
	 * @param mixed  $val     Meta value.
	 * @return void
	 */
	protected function add_custom_value( $post_id, $key, $val ) {

		// If $val is a JSON string, add slashes before saving.
		if ( is_string( $val ) && null !== json_decode( $val, true ) ) {
			$val = wp_slash( $val );
		}

		if ( is_serialized( $val ) ) {
			$val = $this->unserialize_custom_value( $val );
			if ( null === $val ) {
				return;
			}
		}

		add_post_meta( $post_id, $key, $val );
	}

	/**
	 * Unserialize a serialized custom value without instantiating objects.
	 *
	 * Exports created prior to 3.30.0 contain serialized meta strings. Values containing
	 * objects are rejected because `__PHP_Incomplete_Class` re-serializes to the original
	 * class and would be instantiated the next time the meta is read.
	 *
	 * @since 10.3.0
	 *
	 * @param string $val Serialized value.
	 * @return mixed|null Unserialized value or `null` when the value can't be safely unserialized.
	 */
	private function unserialize_custom_value( $val ) {

		$val          = trim( $val );
		$unserialized = unserialize( $val, array( 'allowed_classes' => false ) );
		if ( false === $unserialized && 'b:0;' !== $val ) {
			return null;
		}

		return $this->value_contains_object( $unserialized ) ? null : $unserialized;
	}

	/**
	 * Determine if a value is, or recursively contains, an object.
	 *
	 * @since 10.3.0
	 *
	 * @param mixed $val Value to check.
	 * @return bool
	 */
	private function value_contains_object( $val ) {

		if ( is_object( $val ) ) {
			return true;
		}

		if ( is_array( $val ) ) {
			foreach ( $val as $item ) {
				if ( $this->value_contains_object( $item ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Gives generated content its own copy of an attachment from this site.
	 *
	 * Content that shared the original's attachment would stay tied to the original: an attachment protected to the
	 * original course can't be seen by the clone's students, and changing, protecting or deleting the attachment in
	 * one course would change it in the other. The copy is protected like the original, with the original course and
	 * quizzes replaced by their clones.
	 *
	 * An attachment used by several generated posts is copied once. Attachments the current user isn't allowed to
	 * view aren't copied.
	 *
	 * @since 11.1.0
	 *
	 * @param int $source_id WP_Post ID of the attachment to copy.
	 * @param int $parent_id WP_Post ID of the generated post that uses the copy.
	 * @return int WP_Post ID of the copy, or `0` if the attachment can't be copied.
	 */
	protected function copy_attachment( $source_id, $parent_id ) {

		$source_id = absint( $source_id );
		if ( ! $source_id || false === ( new LLMS_Media_Protector() )->is_authorized_to_view( get_current_user_id(), $source_id ) ) {
			return 0;
		}

		$copy_id = isset( $this->tempids['attachment'][ $source_id ] ) ? absint( $this->tempids['attachment'][ $source_id ] ) : 0;
		if ( ! $copy_id || 'attachment' !== get_post_type( $copy_id ) ) {
			$copy_id = $this->insert_attachment_copy( $source_id, $parent_id );
			if ( ! $copy_id ) {
				return 0;
			}
			$this->tempids['attachment'][ $source_id ] = $copy_id;
		}

		// Generated courses are swapped for their clones, including courses generated since the copy was made. Others keep their access.
		$protector = new LLMS_Media_Protector();
		$protector->set_protection_product_ids(
			$copy_id,
			array_map(
				function ( $product_id ) {
					return isset( $this->tempids['course'][ $product_id ] ) ? $this->tempids['course'][ $product_id ] : $product_id;
				},
				$protector->get_protection_product_ids( $source_id )
			)
		);

		// The clones of the quizzes that can show the original, including quizzes generated since the copy was made.
		$quiz_ids = array_intersect_key(
			isset( $this->tempids['llms_quiz'] ) ? $this->tempids['llms_quiz'] : array(),
			array_flip( array_map( 'absint', (array) get_post_meta( $source_id, '_llms_quiz_id', true ) ) )
		);
		if ( $quiz_ids ) {
			update_post_meta( $copy_id, '_llms_quiz_id', array_map( 'absint', array_values( $quiz_ids ) ) );
		}

		return $copy_id;
	}

	/**
	 * Gives a generated post its own copies of the protected media in its content.
	 *
	 * Media protected to a course or quiz generated by this generator, such as the course being cloned, is copied
	 * with {@see LLMS_Abstract_Generator_Posts::copy_attachment()}. The content's links and image sources, the
	 * `wp-image-{ID}` classes and the media blocks' attachment IDs are pointed at the copies. Other media stays shared.
	 *
	 * @since 11.1.0
	 *
	 * @param LLMS_Post_Model $post Generated post.
	 * @return null|bool `null` if sideloading is disabled, `true` if the content was updated, `false` otherwise.
	 */
	protected function copy_protected_media( $post ) {

		if ( ! $this->is_image_sideloading_enabled() ) {
			return null;
		}

		$copies  = array();
		$param   = LLMS_Media_Protector::URL_PARAMETER_ID;
		$content = preg_replace_callback(
			'#https?://[^\s"\'<>\\\\]*?' . $param . '=\d+#i',
			function ( $url ) use ( $post, $param, &$copies ) {
				$source_id = $this->get_local_attachment_id( $url[0] );
				if ( ! isset( $copies[ $source_id ] ) ) {
					$copies[ $source_id ] = $this->is_protected_to_generated_content( $source_id ) ? $this->copy_attachment( $source_id, $post->get( 'id' ) ) : 0;
				}
				return $copies[ $source_id ] ? preg_replace( '/(' . $param . '=)\d+$/', '${1}' . $copies[ $source_id ], $url[0] ) : $url[0];
			},
			$post->get( 'content', true )
		);

		$copies = array_filter( $copies );
		if ( ! $copies ) {
			return false;
		}

		foreach ( $copies as $source_id => $copy_id ) {
			$content = preg_replace( '/\bwp-image-' . $source_id . '\b/', 'wp-image-' . $copy_id, $content );
			$content = preg_replace_callback(
				'#<!--\s+wp:(?:image|file|video|audio|cover|media-text)\s+\{.*?\}\s+/?-->#s',
				function ( $block ) use ( $source_id, $copy_id ) {
					return preg_replace( '/("(?:id|mediaId)":)' . $source_id . '(?=[,}])/', '${1}' . $copy_id, $block[0] );
				},
				$content
			);
		}

		// Not `$post->set()`, which filters the content with `wp_kses_post()` even when the user may post unfiltered HTML.
		return wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->get( 'id' ),
					'post_content' => $content,
				)
			)
		) ? true : false;
	}

	/**
	 * Returns the ID of the attachment on this site that a URL points to.
	 *
	 * @since 11.1.0
	 *
	 * @param string $url Attachment URL, or a protected media URL from {@see LLMS_Media_Protector}.
	 * @return int WP_Post ID of the attachment, or `0` if the URL isn't an attachment on this site.
	 */
	protected function get_local_attachment_id( $url ) {

		if ( ! is_string( $url ) || '' === $url ) {
			return 0;
		}

		$url  = html_entity_decode( $url );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $host || ! in_array( $host, array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( get_site_url(), PHP_URL_HOST ) ), true ) ) {
			return 0;
		}

		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		$id = empty( $args[ LLMS_Media_Protector::URL_PARAMETER_ID ] ) ? attachment_url_to_postid( $url ) : absint( $args[ LLMS_Media_Protector::URL_PARAMETER_ID ] );

		return ( $id && 'attachment' === get_post_type( $id ) ) ? $id : 0;
	}

	/**
	 * Copies an attachment's files and creates an attachment post for them.
	 *
	 * The files are copied next to the originals, so a protected file stays in the protected folder, and image sizes
	 * are copied instead of generated again. No existing file is overwritten.
	 *
	 * @since 11.1.0
	 *
	 * @param int $source_id WP_Post ID of the attachment to copy.
	 * @param int $parent_id WP_Post ID of the post the copy is attached to.
	 * @return int WP_Post ID of the copy, or `0` if the attachment's file isn't on this server or can't be copied.
	 */
	private function insert_attachment_copy( $source_id, $parent_id ) {

		$source = get_post( $source_id );
		$file   = get_attached_file( $source_id, true );
		if ( ! $source || ! $file || ! is_file( $file ) ) {
			return 0;
		}

		$meta  = wp_get_attachment_metadata( $source_id, true );
		$meta  = is_array( $meta ) ? $meta : array();
		$sizes = isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array();
		$dir   = trailingslashit( dirname( $file ) );
		$files = array_merge( array( wp_basename( $file ) ), wp_list_pluck( $sizes, 'file' ) );
		if ( ! empty( $meta['original_image'] ) ) {
			$files[] = $meta['original_image'];
		}

		// Add the same suffix to every file name, choosing one that no file uses yet.
		$i = 1;
		do {
			$suffix = 1 === $i ? '-copy' : "-copy-{$i}";
			$names  = array();
			foreach ( array_unique( $files ) as $name ) {
				$info           = pathinfo( $name );
				$names[ $name ] = $info['filename'] . $suffix . ( isset( $info['extension'] ) ? '.' . $info['extension'] : '' );
			}
			++$i;
		} while ( array_filter( $names, fn( $name ) => file_exists( $dir . $name ) ) );

		$copy = function ( $name ) use ( $dir, $names ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- WP_Filesystem may need credentials when the generator runs in the background.
			return isset( $names[ $name ] ) && is_file( $dir . $name ) && copy( $dir . $name, $dir . $names[ $name ] );
		};

		if ( ! $copy( wp_basename( $file ) ) ) {
			return 0;
		}

		$copy_id = wp_insert_attachment(
			array(
				'post_author'    => $source->post_author,
				'post_content'   => $source->post_content,
				'post_excerpt'   => $source->post_excerpt,
				'post_mime_type' => $source->post_mime_type,
				'post_title'     => $source->post_title,
				'meta_input'     => array_filter(
					array(
						'_wp_attachment_image_alt' => get_post_meta( $source_id, '_wp_attachment_image_alt', true ),
						LLMS_Media_Protector::AUTHORIZATION_FILTER_KEY => get_post_meta( $source_id, LLMS_Media_Protector::AUTHORIZATION_FILTER_KEY, true ),
					)
				),
			),
			$dir . $names[ wp_basename( $file ) ],
			$parent_id,
			true
		);
		if ( is_wp_error( $copy_id ) ) {
			wp_delete_file( $dir . $names[ wp_basename( $file ) ] );
			return 0;
		}

		// Deleting the copy deletes every file its metadata names, so it only names the copied files.
		$new_meta = array_diff_key( $meta, array_flip( array( 'file', 'sizes', 'original_image', 'thumb', 'source_image', 'animated_video', 'animated_video_poster' ) ) );
		if ( isset( $meta['file'] ) ) {
			$new_meta['file'] = get_post_meta( $copy_id, '_wp_attached_file', true );
		}
		if ( $sizes ) {
			$new_meta['sizes'] = array();
			foreach ( $sizes as $size => $data ) {
				if ( ! empty( $data['file'] ) && $copy( $data['file'] ) ) {
					$new_meta['sizes'][ $size ] = array_merge( $data, array( 'file' => $names[ $data['file'] ] ) );
				}
			}
		}
		if ( ! empty( $meta['original_image'] ) && $copy( $meta['original_image'] ) ) {
			$new_meta['original_image'] = $names[ $meta['original_image'] ];
		}

		wp_update_attachment_metadata( $copy_id, $new_meta );

		return $copy_id;
	}

	/**
	 * Determines whether an attachment is protected to a course or quiz generated by this generator.
	 *
	 * @since 11.1.0
	 *
	 * @param int $media_id WP_Post ID of the attachment.
	 * @return bool
	 */
	private function is_protected_to_generated_content( $media_id ) {

		if ( ! $media_id || ! ( new LLMS_Media_Protector() )->is_media_protected( $media_id ) ) {
			return false;
		}

		$product_ids = ( new LLMS_Media_Protector() )->get_protection_product_ids( $media_id );
		$quiz_ids    = array_map( 'absint', (array) get_post_meta( $media_id, '_llms_quiz_id', true ) );

		return (bool) array_intersect_key( isset( $this->tempids['course'] ) ? $this->tempids['course'] : array(), array_flip( $product_ids ) ) ||
			(bool) array_intersect_key( isset( $this->tempids['llms_quiz'] ) ? $this->tempids['llms_quiz'] : array(), array_flip( $quiz_ids ) );
	}

	/**
	 * Generate a new LLMS_Post_Model.
	 *
	 * @since 4.7.0
	 * @since 4.7.1 Set the post's excerpt during the initial insert instead of during metadata updates after creation.
	 * @since 7.3.0 Skip adding the `generated_from_id` meta from the original post: this is the case when cloning a cloned post.
	 *              Also skip creating revisions.
	 *
	 * @param string $type      The LLMS_Post_Model post type type. For example "course" for an `LLMS_Course` or `membership` for `LLMS_Membership`.
	 * @param array  $raw       Array of raw, used to create the post.
	 * @param int    $author_id Fallback author ID, used when now author data can be found in `$raw`.
	 * @return LLMS_Post_Model
	 *
	 * @throws Exception When the class identified by `$type` is not found or when an error is encountered during post creation.
	 */
	protected function create_post( $type, $raw = array(), $author_id = null ) {

		$class_name = sprintf( 'LLMS_%s', implode( '_', array_map( 'ucfirst', explode( '_', $type ) ) ) );
		if ( ! class_exists( $class_name ) ) {
			/* translators: %s: Name of class. */
			throw new Exception( esc_html( sprintf( __( 'The class "%s" does not exist.', 'lifterlms' ), $class_name ) ), intval( self::ERROR_INVALID_POST ) );
		}

		// Don't create useless revision on "cloning".
		add_filter( 'wp_revisions_to_keep', '__return_zero', 999 );

		// Insert the object.
		$post = new $class_name(
			'new',
			/**
			 * Filter the data used to generate a new post.
			 *
			 * @since 7.4.0
			 *
			 * @param array $new_post_data New post data array.
			 * @param array $raw           Original raw post data array.
			 */
			apply_filters(
				'llms_generator_new_post_data',
				array(
					'post_author'   => $this->get_author_id_from_raw( $raw, $author_id ),
					'post_content'  => isset( $raw['content'] ) ? $raw['content'] : '',
					'post_date'     => isset( $raw['date'] ) ? $this->format_date( $raw['date'] ) : null,
					'post_excerpt'  => isset( $raw['excerpt'] ) ? $raw['excerpt'] : '',
					'post_modified' => isset( $raw['modified'] ) ? $this->format_date( $raw['modified'] ) : null,
					'post_status'   => isset( $raw['status'] ) ? $raw['status'] : $this->get_default_post_status(),
					'post_title'    => $raw['title'],
				),
				$raw
			)
		);

		if ( ! $post->get( 'id' ) ) {
			// Translators: %s = post type name.
			throw new Exception( esc_html( sprintf( __( 'Error creating the %s post object.', 'lifterlms' ), $type ) ), intval( self::ERROR_CREATE_POST ) );
		}

		// Store the temp id if it exists.
		$this->store_temp_id( $raw, $post );

		// Don't set these values again.
		unset( $raw['id'], $raw['author'], $raw['content'], $raw['date'], $raw['excerpt'], $raw['modified'], $raw['name'], $raw['status'], $raw['title'] );
		/**
		 * Skip adding the `generated_from_id` meta from the original post:
		 * this is the case when cloning a cloned post.
		 */
		unset( $raw['custom'][ $post->get( 'meta_prefix' ) . 'generated_from_id' ] );

		$this->set_metadata( $post, $raw );
		$this->set_featured_image( $raw, $post->get( 'id' ) );
		$this->add_custom_values( $post->get( 'id' ), $raw );
		$this->sideload_images( $post, $raw );
		$this->handle_reusable_blocks( $post, $raw );
		$this->copy_protected_media( $post );

		// Remove revision prevention.
		remove_filter( 'wp_revisions_to_keep', '__return_zero', 999 );

		return $post;
	}

	/**
	 * Creates a reusable block
	 *
	 * @since 4.7.0
	 *
	 * @param int   $block_id WP_Post ID of the block being imported. This will be the ID as found on the original site.
	 * @param array $block    {
	 *     Array of block data.
	 *
	 *     @type string $title   Title of the reusable block.
	 *     @type string $content Content of the reusable block.
	 * }
	 * @return bool|int The WP_Post ID of the new block on success or `false` on error.
	 */
	protected function create_reusable_block( $block_id, $block ) {

		$block_id = absint( $block_id );

		// Check if the block was previously imported.
		$id = empty( $this->reusable_blocks[ $block_id ] ) ? false : $this->reusable_blocks[ $block_id ];
		if ( ! $id ) {

			// If the block already exists, don't create it again.
			$existing = get_post( $block_id );
			if ( $existing && 'wp_block' === $existing->post_type && $block['title'] === $existing->post_title && $block['content'] === $existing->post_content ) {
				return false;
			}

			$id = $this->insert_resuable_block( $block_id, $block );
		}

		// Don't return 0 if `wp_insert_post()` fails.
		return $id ? $id : false;
	}

	/**
	 * Create a new WP_User from raw data
	 *
	 * @since 4.7.0
	 *
	 * @param array $raw Raw data.
	 * @return int|WP_Error WP_User ID on success or error on failure.
	 */
	protected function create_user( $raw ) {

		/**
		 * Filter the default role used to create a new user during generator imports
		 *
		 * This role is used a role isn't supplied in the raw data.
		 *
		 * @since 4.7.0
		 *
		 * @param string $role WP_User role. Default role is the value of the `default_role` option (typically 'subscriber').
		 * @param array  $raw  Original raw author data.
		 */
		$raw['role'] = empty( $raw['role'] ) ? apply_filters( 'llms_generator_new_user_default_role', get_option( 'default_role', 'subscriber' ), $raw ) : $raw['role'];

		// Ensure the importing user is allowed to assign the requested role.
		$authorized = $this->authorize_new_user_role( $raw['role'] );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}

		$data = array(
			'role'       => $raw['role'],
			'user_email' => $raw['email'],
			'user_login' => LLMS_Person_Handler::generate_username( $raw['email'] ),
			'user_pass'  => wp_generate_password(),
		);

		if ( isset( $raw['first_name'] ) && isset( $raw['last_name'] ) ) {
			$data['display_name'] = $raw['first_name'] . ' ' . $raw['last_name'];
			$data['first_name']   = $raw['first_name'];
			$data['last_name']    = $raw['last_name'];
		}

		if ( isset( $raw['description'] ) ) {
			$data['description'] = $raw['description'];
		}

		/**
		 * Filter user data used to create a new user during generator imports
		 *
		 * @since Unknown
		 *
		 * @param array $data Prepared user data to be passed to `wp_insert_user()`.
		 * @param array $raw  Original raw author data.
		 */
		$data      = apply_filters( 'llms_generator_new_author_data', $data, $raw );
		$author_id = wp_insert_user( $data );

		if ( ! is_wp_error( $author_id ) ) {
			/**
			 * Action fired after creation of a new user during generation
			 *
			 *  @since 4.7.0
			 *
			 * @param int   $author_id WP_User ID.
			 * @param array $data      User creation data passed to `wp_insert_user()`.
			 * @param array $raw       Original raw author data.
			 */
			do_action( 'llms_generator_new_user', $author_id, $data, $raw );
		}

		return $author_id;
	}

	/**
	 * Ensure the current user is allowed to assign a role to a user created during import
	 *
	 * @since 10.0.8
	 *
	 * @param string $role WP_User role to be assigned to the new user.
	 * @return WP_Error|true Returns `true` when the role may be assigned or a `WP_Error` when it may not.
	 */
	protected function authorize_new_user_role( $role ) {

		// Load admin functions to get access to `get_editable_roles()`.
		require_once ABSPATH . 'wp-admin/includes/admin.php';

		/*
		 * Creating a user and assigning it a role are governed by WordPress core user-management
		 * capabilities. `manage_lifterlms` grants access to the importer but must not, on its own,
		 * be enough to mint a user of an arbitrary role: a custom role with `manage_lifterlms` and
		 * neither `create_users` nor `promote_users` has no business creating users during import.
		 */
		if ( ! current_user_can( 'create_users' ) || ! current_user_can( 'promote_users' ) ) {
			return new WP_Error(
				'llms-generator-unauthorized-role',
				__( 'You are not allowed to create a user with the requested role.', 'lifterlms' )
			);
		}

		$editable_roles = get_editable_roles();

		if ( empty( $editable_roles[ $role ] ) ) {
			return new WP_Error(
				'llms-generator-unauthorized-role',
				__( 'You are not allowed to create a user with the requested role.', 'lifterlms' )
			);
		}

		return true;
	}

	/**
	 * Ensure raw dates are correctly formatted to create a post date
	 *
	 * Falls back to current date if no date is supplied.
	 *
	 * @since 3.3.0
	 * @since 3.30.2 Made publicly accessible.
	 * @since 4.7.0 Use `llms_current_time()` in favor of `current_time()`.
	 *
	 * @param string $raw_date Raw date from raw object.
	 * @return string
	 */
	public function format_date( $raw_date = null ) {

		if ( ! $raw_date ) {
			return llms_current_time( 'mysql' );
		}

		return date( 'Y-m-d H:i:s', strtotime( $raw_date ) );
	}

	/**
	 * Accepts raw author data and locates an existing author by email or id or creates one
	 *
	 * @since 3.3.0
	 * @since 4.3.3 Use strict string comparator.
	 * @since 4.7.0 Moved from `LLMS_Generator` and made `protected` instead of `private`.
	 *
	 * @param array $raw Author data.
	 *                   If id and email are provided will use id only if it matches the email for user matching that id in the database.
	 *                   If no id found, attempts to locate by email.
	 *                   If no author found and email provided, creates new user using email.
	 *                   Falls back to current user id.
	 *                   First_name, last_name, and description can be optionally provided.
	 *                   When provided will be used only when creating a new user.
	 * @return int WP_User ID
	 *
	 * @throws Exception When an error is encountered creating a new user.
	 */
	protected function get_author_id( $raw ) {

		$author_id = 0;

		// If raw is missing an ID and Email, use current user id.
		if ( ! isset( $raw['id'] ) && ! isset( $raw['email'] ) ) {
			$author_id = get_current_user_id();
		} else {

			// If id is set, check if the id matches a user in the DB.
			if ( isset( $raw['id'] ) && is_numeric( $raw['id'] ) ) {

				$user = get_user_by( 'ID', $raw['id'] );

				// User exists.
				if ( $user ) {

					// We have a raw email.
					if ( isset( $raw['email'] ) ) {

						// Raw email matches found user's email.
						if ( $user->user_email === $raw['email'] ) {
							$author_id = $user->ID;
						}
					} else {
						$author_id = $user->ID;
					}
				}
			}

			if ( ! $author_id ) {

				if ( isset( $raw['email'] ) ) {

					// See if we have a user that matches by email.
					$user = get_user_by( 'email', $raw['email'] );

					// User exists, use this user.
					if ( $user ) {
						$author_id = $user->ID;
					}
				}
			}

			// No author id, create a new one using the email.
			if ( ! $author_id && isset( $raw['email'] ) ) {

				$author_id = $this->create_user( $raw );

				if ( is_wp_error( $author_id ) ) {
					throw new Exception( esc_html( $author_id->get_error_message() ), intval( self::ERROR_CREATE_USER ) );
				}
			}
		}

		/**
		 * Filter the author ID prior to it being used for the generation of new posts
		 *
		 * @since 4.7.0
		 *
		 * @param int   $author_id WP_User ID of the author.
		 * @param array $raw       Original raw author data.
		 */
		return apply_filters( 'llms_generator_get_author_id', $author_id, $raw );
	}

	/**
	 * Receives a raw array of course, plan, section, lesson, etc data and gets an author id
	 *
	 * Falls back to optionally supplied fallback id.
	 * Falls back to current user id.
	 *
	 * @since 3.3.0
	 * @since 3.30.2 Made publicly accessible.
	 * @since 4.7.0 Moved from `LLMS_Generators`.
	 *
	 * @param array $raw                Raw data.
	 * @param int   $fallback_author_id Optional. WP User ID. Default is `null`.
	 *                                  If not supplied, if no author is set, the current user ID will be used.
	 * @return int|WP_Error
	 */
	public function get_author_id_from_raw( $raw, $fallback_author_id = null ) {

		// If author is set, get the author id.
		if ( isset( $raw['author'] ) ) {
			$author_id = $this->get_author_id( $raw['author'] );
		}

		// Fallback to current user.
		if ( empty( $author_id ) ) {
			$author_id = ! empty( $fallback_author_id ) ? $fallback_author_id : get_current_user_id();
		}

		return $author_id;
	}

	/**
	 * Retrieve the default post status for the generated set of posts
	 *
	 * @since 3.7.3
	 * @since 3.30.2 Made publicly accessible.
	 * @since 4.7.0 Moved from `LLMS_Generators`.
	 *
	 * @return string
	 */
	public function get_default_post_status() {

		/**
		 * Filter the default status used for generating posts
		 *
		 * @since 3.7.3
		 *
		 * @param string         $post_status The default post status.
		 * @param LLMS_Generator $generator   Generator instance.
		 */
		return apply_filters( 'llms_generator_default_post_status', $this->default_post_status, $this );
	}

	/**
	 * Get a WP Term ID for a term by taxonomy and term name
	 *
	 * Attempts to find a given term by name first to prevent duplicates during imports.
	 *
	 * @since 3.3.0
	 * @since 4.7.0 Moved from `LLMS_Generator` and updated method access from `private` to `protected`.
	 *               Throws an exception in favor of returning `null` when an error is encountered.
	 *
	 * @param string $term_name Term name.
	 * @param string $tax       Taxonomy slug.
	 * @return int The created WP_Term `term_id`.
	 *
	 * @throws Exception When an error is encountered during taxonomy term creation.
	 */
	protected function get_term_id( $term_name, $tax ) {

		$term = get_term_by( 'name', $term_name, $tax, ARRAY_A );

		// Not found, create it.
		if ( ! $term ) {

			$term = wp_insert_term( $term_name, $tax );

			if ( is_wp_error( $term ) ) {
				/* translators: %s: name of term. */
				throw new Exception( esc_html( sprintf( __( 'Error creating new term "%s".', 'lifterlms' ), $term_name ) ), intval( self::ERROR_CREATE_TERM ) );
			}

			/**
			 * Triggered when a new term is generated during an import
			 *
			 * @since 4.7.0
			 *
			 * @param array  $term Term information array from `wp_insert_term()`.
			 * @param string $tax  Taxonomy name.
			 */
			do_action( 'llms_generator_new_term', $term, $tax );

		}

		return $term['term_id'];
	}

	/**
	 * Handle importing of reusable blocks stored in post content
	 *
	 * @since 4.7.0
	 *
	 * @param LLMS_Post_Model $post Instance of a post model.
	 * @param array           $raw  Array of raw data.
	 * @return null|bool Returns `null` when importing is disabled, `false` when there are no blocks to import, and `true` on success.
	 */
	protected function handle_reusable_blocks( $post, $raw ) {

		// Importing blocks is disabled.
		if ( ! $this->is_reusable_block_importing_enabled() ) {
			return null;
		}

		// No blocks to import.
		if ( empty( $raw['_extras']['blocks'] ) ) {
			return false;
		}

		$find    = array();
		$replace = array();
		foreach ( $raw['_extras']['blocks'] as $block_id => $block ) {

			$new_id = $this->create_reusable_block( $block_id, $block );
			if ( ! is_wp_error( $new_id ) && is_numeric( $new_id ) ) {
				$find[]    = sprintf( '<!-- wp:block {"ref":%d}', absint( $block_id ) );
				$replace[] = sprintf( '<!-- wp:block {"ref":%d}', $new_id );
			}
		}

		if ( $find && $replace ) {
			$args = array(
				'ID'           => $post->get( 'id' ),
				'post_content' => str_replace( $find, $replace, $post->get( 'content', true ) ),
			);
			return wp_update_post( $args ) ? true : false;
		}

		return false;
	}

	/**
	 * Insert a reusable block into the database
	 *
	 * @since 4.7.0
	 *
	 * @param int   $block_id WP_Post ID of the block being imported. This will be the ID as found on the original site.
	 * @param array $block    {
	 *     Array of block data.
	 *
	 *     @type string $title   Title of the reusable block.
	 *     @type string $content Content of the reusable block.
	 * }
	 * @return int WP_Post ID on success or `0 on error.
	 */
	protected function insert_resuable_block( $block_id, $block ) {

		$id = wp_insert_post(
			array(
				'post_content' => $block['content'],
				'post_title'   => $block['title'],
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
			)
		);

		if ( $id ) {

			$this->reusable_blocks[ $block_id ] = $id;

			/**
			 * Triggered when a new reusable block is created during an import
			 *
			 * @since 4.7.0
			 *
			 * @param int   $id    WP_Post ID of the block.
			 * @param array $block Array of block information from the import.
			 */
			do_action( 'llms_generator_new_reusable_block', $id, $block );

		}

		return $id;
	}

	/**
	 * Determines if image sideloading is enabled for the generator
	 *
	 * @since 4.7.0
	 *
	 * @return boolean If `true`, sideloading is enabled, otherwise sideloading is disabled.
	 */
	public function is_image_sideloading_enabled() {

		/**
		 * Filter the status of image sideloading for the generator.
		 *
		 * @since 4.7.0
		 *
		 * @param boolean        $enabled   Whether or not sideloading is enabled.
		 * @param LLMS_Generator $generator Generator instance.
		 */
		return apply_filters( 'llms_generator_is_image_sideloading_enabled', true, $this );
	}

	/**
	 * Determines if reusable block importing is enabled generator
	 *
	 * @since 4.7.0
	 *
	 * @return boolean If `true`, importing is enabled, otherwise importing is disabled.
	 */
	public function is_reusable_block_importing_enabled() {

		/**
		 * Filter the status of reusable block importing for the generator.
		 *
		 * @since 4.7.0
		 *
		 * @param boolean        $enabled   Whether or not block importing is enabled.
		 * @param LLMS_Generator $generator Generator instance.
		 */
		return apply_filters( 'llms_generator_is_reusable_block_importing_enabled', true, $this );
	}

	/**
	 * Load additional generator classes and other dependencies
	 *
	 * @since 4.7.0
	 *
	 * @return void
	 */
	protected function load_dependencies() {

		// For featured image creation via `media_sideload_image()`.
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	/**
	 * Saves an image (from URL) to the media library and sets it as the featured image for a given post
	 *
	 * @since 3.3.0
	 * @since 4.7.0 Moved from `LLMS_Generator` and made `protected` instead of `private`.
	 *               Add a return instead of `void`; Don't import if sideloading is disabled; Use `$this->sideload_image()` sideloading.
	 *
	 * @param string $url_or_raw Array of raw data or URL to an image.
	 * @param int    $post_id    WP Post ID.
	 * @return null|false|int Returns `null` if sideloading is disabled, WP Post ID of the attachment on success, `false` on error.
	 */
	protected function set_featured_image( $url_or_raw, $post_id ) {

		// Sideloading is disabled.
		if ( ! $this->is_image_sideloading_enabled() ) {
			return null;
		}

		$image_url = ( is_array( $url_or_raw ) && ! empty( $url_or_raw['featured_image'] ) ) ? $url_or_raw['featured_image'] : $url_or_raw;

		if ( $image_url && is_string( $image_url ) ) {

			$id = $this->copy_attachment( $this->get_local_attachment_id( $image_url ), $post_id );
			if ( $id ) {
				// Not `set_post_thumbnail()`, which does nothing when the current user can't view a protected image.
				update_post_meta( $post_id, '_thumbnail_id', $id );
				return $id;
			}

			$id = $this->sideload_image( $post_id, $image_url, 'id' );
			if ( ! is_wp_error( $id ) ) {
				set_post_thumbnail( $post_id, $id );
				return $id;
			}
		}

		return false;
	}

	/**
	 * Configure the default post status for generated posts at runtime
	 *
	 * @since 3.7.3
	 *
	 * @param string $status Any valid WP Post Status.
	 * @return void
	 */
	public function set_default_post_status( $status ) {
		$this->default_post_status = $status;
	}

	/**
	 * Set all metadata for a given post object
	 *
	 * This method will only set metadata for registered LLMS_Post_Model properties.
	 *
	 * @since 4.7.0
	 *
	 * @param LLMS_Post_Model $post An LLMS post object.
	 * @param array           $raw  Array of raw data.
	 * @return void
	 */
	protected function set_metadata( $post, $raw ) {

		// Set all metadata.
		foreach ( array_keys( $post->get_properties() ) as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$post->set( $key, $raw[ $key ] );
			}
		}
	}

	/**
	 * Sideload an image from a url
	 *
	 * @since 4.7.0
	 *
	 * @link https://developer.wordpress.org/reference/hooks/http_request_host_is_external/ If exporting from a local site and importing into another local site, images *will not* be side loaded as a result of this condition in the WP Core
	 *
	 * @param int    $post_id WP_Post ID of the post where the image will be attached.
	 * @param string $url     The image's URL.
	 * @return string|int|WP_Error Returns a WP_Error on failure, the image's new URL when `$return` is "src", otherwise returns the image's attachment ID.
	 */
	protected function sideload_image( $post_id, $url, $return = 'src' ) {

		// Check if the image was previously sideloaded.
		$id = empty( $this->images[ $url ] ) ? false : $this->images[ $url ];

		// Image was not previously sideloaded.
		if ( ! $id ) {

			$id = media_sideload_image( $url, $post_id, null, 'id' );
			if ( is_wp_error( $id ) ) {
				return $id;
			}

			// Store the ID for future usage.
			$this->images[ $url ] = $id;

		}

		return 'src' === $return ? wp_get_attachment_url( $id ) : $id;
	}

	/**
	 * Sideload images found in a given post
	 *
	 * This attempts to sideload the `src` attribute of every <img> element
	 * found in the `post_content` of the supplied post.
	 *
	 * @since 4.7.0
	 *
	 * @param LLMS_Post_Model $post Post object.
	 * @param array           $raw  Array of raw data.
	 * @return null|boolean Returns `true` on success, `false` if there were no images to update, or `null` if sideloading is disabled.
	 */
	protected function sideload_images( $post, $raw ) {

		// Sideloading is disabled.
		if ( ! $this->is_image_sideloading_enabled() ) {
			return null;
		}

		// No images to sideload.
		if ( empty( $raw['_extras']['images'] ) ) {
			return false;
		}

		/**
		 * List of hostnames from which sideloading is explicitly disabled
		 *
		 * If the source url of an image is from a host in this list, the image will not be sideloaded
		 * during generation.
		 *
		 * By default the current site is included in the blocklist ensuring that images aren't
		 * sideloaded into the same site.
		 *
		 * @since 4.7.0
		 *
		 * @param string[] $blocked_hosts Array of hostnames.
		 */
		$blocked_hosts = apply_filters(
			'llms_generator_sideload_hosts_blocklist',
			array(
				wp_parse_url( get_site_url(), PHP_URL_HOST ),
			)
		);

		$post_id = $post->get( 'id' );
		$find    = array();
		$replace = array();
		foreach ( $raw['_extras']['images'] as $src ) {

			// Don't sideload images from blocked hosts.
			if ( in_array( wp_parse_url( $src, PHP_URL_HOST ), $blocked_hosts, true ) ) {
				continue;
			}

			$new_src = $this->sideload_image( $post_id, $src );
			if ( ! is_wp_error( $new_src ) ) {
				$find[]    = $src;
				$replace[] = $new_src;
			}
		}

		if ( $find && $replace ) {
			$content = str_replace( $find, $replace, $post->get( 'content', true ) );
			return $post->set( 'content', $content );
		}

		return false;
	}

	/**
	 * Accepts a raw object, finds the raw id and stores it
	 *
	 * @since 3.3.0
	 *
	 * @param array           $raw Array of raw data.
	 * @param LLMS_Post_Model $obj The LLMS Post Object generated from the raw data.
	 * @return int|false Raw id when present or `false` if no raw id was found.
	 */
	protected function store_temp_id( $raw, $obj ) {

		if ( empty( $raw['id'] ) ) {
			return false;
		}

		// Ensure the object post type array exists.
		if ( ! isset( $this->tempids[ $obj->get( 'type' ) ] ) ) {
			$this->tempids[ $obj->get( 'type' ) ] = array();
		}

		// Store the id on the meta table.
		$obj->set( 'generated_from_id', $raw['id'] );

		// Store it in the object for prereq handling later.
		$this->tempids[ $obj->get( 'type' ) ][ $raw['id'] ] = $obj->get( 'id' );

		return $raw['id'];
	}
}
