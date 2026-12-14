<?php
/**
 * LifterLMS Admin Media Protection Attachment Settings.
 *
 * @package LifterLMS/Classes/Admin
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LLMS_Admin_Media_Protection_Attachment_Settings {

	/**
	 * Error messages from protecting media during the current request, keyed by attachment ID.
	 *
	 * @since [version]
	 *
	 * @var string[]
	 */
	protected $save_errors = array();

	public function __construct() {

		add_filter( 'attachment_fields_to_edit', array( $this, 'attachment_fields_to_edit' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( $this, 'attachment_fields_to_save' ), 10, 2 );
	}


	/**
	 * Add the media protection settings to the attachment edit screen
	 *
	 * @param   array  $form_fields  Array of form fields
	 * @param   object $post         WP_Post object
	 * @return  array
	 */
	public function attachment_fields_to_edit( $form_fields, $post ) {

		$selected_product_html = $protection_warning_html = '';
		$selected_titles       = array();

		$protector = new LLMS_Media_Protector();
		foreach ( array_filter( array_map( 'get_post', $protector->get_protection_product_ids( $post->ID ) ) ) as $product ) {
			$selected_product_html .= sprintf( '<option value="%d" selected="selected">%s</option>', $product->ID, esc_html( $product->post_title ) );
			$selected_titles[]      = '<strong>' . esc_html( get_the_title( $product ) ) . '</strong>';
		}

		if ( ! $protector->is_media_protected( $post->ID ) ) {
			// translators: %s is a link to the LifterLMS documentation.
			$protection_warning_html = '<div class="llms-media-protection-warning">' . sprintf( __( 'This media is not protected. If you select a product here, the media will be moved to the protected uploads directory and existing links to the media will no longer work. %1$sLearn More%2$s', 'lifterlms' ), '<a target="_blank" href="https://lifterlms.com/docs/how-protected-media-files-work/?utm_source=LifterLMS%20Plugin&utm_medium=Media&utm_campaign=Backend%20Help%20Page">', '</a>' ) . '</div>';
		}

		if ( ! empty( $this->save_errors[ $post->ID ] ) ) {
			$protection_warning_html = '<div class="llms-media-protection-error" role="alert">' . esc_html( $this->save_errors[ $post->ID ] ) . '</div>' . $protection_warning_html;
		}

		$auth_filter        = $protector->get_authorization_filter_name( $post->ID );
		$is_addon_protected = $auth_filter && 'llms_attachment_is_access_allowed' !== $auth_filter;
		$is_core_protected  = $protector->is_media_protected( $post->ID ) && ! $is_addon_protected;

		$form_fields['llms_media_protection_post'] = array(
			'label' => __( 'LifterLMS Media Protection:', 'lifterlms' ),
			'input' => 'html',
			// TODO: Add selected course/membership to the select2 dropdown if known for this attachment post.
			'html'  => "$protection_warning_html<select id='attachments-" . $post->ID . "-llms_media_protection_post' class='llms-posts-select2' multiple='multiple' data-no-view-button='true' data-allow_clear='false' data-post-type='course,llms_membership' name='attachments[" . $post->ID . "][llms_media_protection_post][]'>$selected_product_html</select>",
			'helps' => '',
		);

		if ( $is_core_protected ) {
			$learn_more = array( '<a target="_blank" href="https://lifterlms.com/docs/how-protected-media-files-work/?utm_source=LifterLMS%20Plugin&utm_medium=Media&utm_campaign=Backend%20Help%20Page">', '</a>' );

			$form_fields['llms_media_protection_post']['helps'] = $selected_product_html
				// translators: %1$s is a list of course and membership titles, %2$s and %3$s wrap a link to the LifterLMS documentation.
				? sprintf( __( 'This media is protected. Access is restricted to %1$s. %2$sLearn More%3$s', 'lifterlms' ), implode( ', ', $selected_titles ), ...$learn_more )
				// translators: %1$s and %2$s wrap a link to the LifterLMS documentation.
				: sprintf( __( 'Access is restricted to the selected course/membership. %1$sLearn More%2$s', 'lifterlms' ), ...$learn_more );

			return $form_fields;
		}

		/**
		 * Filter the LifterLMS media protection attachment field.
		 *
		 * Only runs for unprotected files or files protected by add-ons (i.e., a filter hook
		 * other than the default 'llms_attachment_is_access_allowed'). Core-protected files
		 * use the standard label and help text above so add-ons cannot overwrite them.
		 *
		 * @since 10.1.0
		 *
		 * @param array                $field     Attachment field definition.
		 * @param WP_Post              $post      Attachment post object.
		 * @param LLMS_Media_Protector $protector Media protector instance.
		 */
		$form_fields['llms_media_protection_post'] = apply_filters( 'llms_media_protection_attachment_field', $form_fields['llms_media_protection_post'], $post, $protector );

		return $form_fields;
	}

	/**
	 * Save the media protection settings
	 *
	 * @param   array $post     Array of post data
	 * @param   array $attachment  Array of attachment data
	 * @return  array
	 */
	public function attachment_fields_to_save( $post, $attachment ) {

		// An array from the attachment edit screen, a comma separated list from the media modal.
		$product_ids = empty( $attachment['llms_media_protection_post'] ) ? array() : array_filter( wp_parse_id_list( $attachment['llms_media_protection_post'] ) );
		if ( ! $product_ids ) {
			return $post;
		}

		$protector = new LLMS_Media_Protector();

		if ( $protector->is_media_protected( $post['ID'] ) ) {
			// Switch the courses/memberships of a file that core already protects. Files protected by add-ons keep their settings.
			if ( 'llms_attachment_is_access_allowed' === $protector->get_authorization_filter_name( $post['ID'] ) ) {
				$protector->set_protection_product_ids( $post['ID'], $product_ids );
			}
		} elseif ( $this->move_attachment_to_protected_dir( $post['ID'] ) ) {
			$protector->set_protection_product_ids( $post['ID'], $product_ids );
		} else {
			// WordPress drops `$post['errors']` when saving from the media modal (https://core.trac.wordpress.org/ticket/30687),
			// so keep the error for the field markup that the same request returns in the attachment's `compat` data.
			$this->save_errors[ $post['ID'] ] = __( 'This media could not be protected because the file could not be moved to the protected uploads directory. Check the permissions of the uploads directory and try again.', 'lifterlms' );
		}

		return $post;
	}

	/**
	 * Move an existing media attachment over to the protected folder.
	 *
	 * @param $attachment_id
	 * @since 9.0.0
	 *
	 * @return bool
	 */
	function move_attachment_to_protected_dir( $attachment_id ) {
		// Get attachment metadata.
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$file     = get_attached_file( $attachment_id );

		// Get the protected upload directory.
		$protector = new LLMS_Media_Protector();

		// We could check that the file is in the protected folder, but currently there's no "unprotect" method.
		if ( $protector->is_media_protected( $attachment_id ) ) {
			return false;
		}

		$protected_dir = $protector->get_upload_basedir();

		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . '/wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$new_file = str_replace( wp_upload_dir()['basedir'], wp_upload_dir()['basedir'] . untrailingslashit( $protected_dir ), $file );
		$new_file = dirname( $new_file ) . '/' . LLMS_Media_Protector::get_private_dir_name() . '/' . wp_basename( $new_file );
		if ( ! $wp_filesystem->is_dir( dirname( $new_file ) ) ) {
			wp_mkdir_p( dirname( $new_file ) );

			// Write the protection files to the new folder before the file is moved in, regardless of when the daily check last ran.
			delete_transient( 'lifterlms_check_media_protection_files' );
			$protector->save_mod_rewrite_rules();
		}

		if ( $wp_filesystem->move( $file, $new_file ) ) {
			// Move thumbnails and the original image of a scaled image if they exist.
			$related_files = ! empty( $metadata['sizes'] ) ? wp_list_pluck( $metadata['sizes'], 'file' ) : array();
			if ( ! empty( $metadata['original_image'] ) ) {
				$related_files[] = $metadata['original_image'];
			}

			if ( $related_files ) {
				$base_dir     = dirname( $file );
				$new_base_dir = dirname( $new_file );

				// Multiple registered sizes can share the same physical file.
				$moved_files = array();

				foreach ( $related_files as $related_file ) {
					if ( in_array( $related_file, $moved_files, true ) ) {
						continue;
					}

					$old_thumb = $base_dir . '/' . $related_file;
					$new_thumb = $new_base_dir . '/' . $related_file;
					if ( ! $wp_filesystem->exists( $old_thumb ) ) {
						error_log( 'Registered metadata thumbnail file does not exist. Skipping. ' . $old_thumb );
						continue;
					}
					if ( ! $wp_filesystem->move( $old_thumb, $new_thumb ) ) {
						error_log( 'Unable to move protected file. Thumbnail moving failed: ' . $old_thumb . ' to ' . $new_thumb );

						// Move the file back along with any thumbnails we already moved.
						$wp_filesystem->move( $new_file, $file );
						foreach ( $moved_files as $moved_file ) {
							$old_thumb = $base_dir . '/' . $moved_file;
							$new_thumb = $new_base_dir . '/' . $moved_file;
							if ( $wp_filesystem->exists( $new_thumb ) ) {
								$wp_filesystem->move( $new_thumb, $old_thumb );
							}
						}

						return false;
					}

					$moved_files[] = $related_file;
				}
			}

			// Update attachment location in database.
			update_attached_file( $attachment_id, $new_file );

			// This only exists with images it seems.
			if ( array_key_exists( 'file', $metadata ) ) {
				$metadata['file'] = _wp_relative_upload_path( $new_file );
				wp_update_attachment_metadata( $attachment_id, $metadata );
			}

			$protector->add_authorization_meta_to_media_post( $attachment_id );
			// Clear the current user's cached authorization so the URL is rewritten on the
			// next render, even when a persistent object cache (e.g. Object Cache Pro) is in use.
			$protector->invalidate_authorization_cache( $attachment_id );

			return true;
		}

		error_log( 'Unable to move protected file, check permissions on the protected directory or existing file with the same name: ' . $file );
		return false;
	}
}

new LLMS_Admin_Media_Protection_Attachment_Settings();
