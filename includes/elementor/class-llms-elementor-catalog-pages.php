<?php
/**
 * LifterLMS Elementor catalog pages
 *
 * @package LifterLMS/Classes
 *
 * @since [version]
 * @version [version]
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the Course and Membership Catalog pages out of the Elementor editor.
 *
 * LifterLMS renders these pages as the course and membership post type archives, so the
 * Elementor editor can't load them and an Elementor layout saved on them would never be shown.
 * This class removes the "Edit with Elementor" entry points for these pages and explains why.
 *
 * @since [version]
 */
class LLMS_Elementor_Catalog_Pages {

	/**
	 * Constructor.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'elementor/init', array( $this, 'add_hooks' ) );
	}

	/**
	 * Add hooks once Elementor is loaded.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function add_hooks() {

		// Elementor adds its row action at priority 11.
		add_filter( 'page_row_actions', array( $this, 'remove_row_action' ), 20, 2 );

		// Elementor opens its editor on this action at priority 10.
		add_action( 'admin_action_elementor', array( $this, 'maybe_redirect_editor' ), 1 );

		// Elementor enqueues its block editor button at priority 10.
		add_action( 'enqueue_block_editor_assets', array( $this, 'block_editor_assets' ), 20 );

		// Elementor prints its classic editor button at priority 10.
		add_action( 'edit_form_after_title', array( $this, 'remove_switch_mode_button' ), 1 );
		add_filter( 'admin_body_class', array( $this, 'filter_admin_body_class' ), 20 );
		add_action( 'admin_notices', array( $this, 'print_classic_editor_notice' ) );
	}

	/**
	 * Retrieve which catalog a page displays.
	 *
	 * @since [version]
	 *
	 * @param int $post_id WP_Post ID.
	 * @return string|false Either "courses" or "memberships", or `false` when the page is not a catalog page.
	 */
	public function get_catalog( $post_id ) {

		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return false;
		}

		foreach ( array( 'courses', 'memberships' ) as $catalog ) {
			if ( llms_get_page_id( $catalog ) === $post_id ) {
				return $catalog;
			}
		}

		return false;
	}

	/**
	 * Retrieve the notice explaining why a catalog page can't be edited with Elementor.
	 *
	 * @since [version]
	 *
	 * @param string $catalog Either "courses" or "memberships".
	 * @return array {
	 *     Notice text and link.
	 *
	 *     @type string $message   Notice text.
	 *     @type string $link_text Link text.
	 *     @type string $link_url  Link URL.
	 * }
	 */
	public function get_notice( $catalog ) {

		if ( 'memberships' === $catalog ) {
			return array(
				'message'   => __( 'The membership list on this page comes from LifterLMS, so this page can\'t be edited with Elementor. Content added in this editor shows above the membership list. To change how the catalog looks, use LifterLMS > Settings > Memberships or an Elementor Pro Theme Builder archive template.', 'lifterlms' ),
				'link_text' => __( 'Learn about the Membership Catalog', 'lifterlms' ),
				'link_url'  => 'https://lifterlms.com/docs/membership-catalog/',
			);
		}

		return array(
			'message'   => __( 'The course list on this page comes from LifterLMS, so this page can\'t be edited with Elementor. Content added in this editor shows above the course list. To change how the catalog looks, use LifterLMS > Settings > Courses or an Elementor Pro Theme Builder archive template.', 'lifterlms' ),
			'link_text' => __( 'Learn about the Course Catalog', 'lifterlms' ),
			'link_url'  => 'https://lifterlms.com/docs/course-catalog/',
		);
	}

	/**
	 * Remove the "Edit with Elementor" row action from catalog pages on the Pages list.
	 *
	 * @since [version]
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post object.
	 * @return array
	 */
	public function remove_row_action( $actions, $post ) {

		if ( $this->get_catalog( $post->ID ) ) {
			unset( $actions['edit_with_elementor'] );
		}

		return $actions;
	}

	/**
	 * Send requests to open a catalog page in Elementor to the page's normal edit screen.
	 *
	 * Old links and bookmarks would otherwise open an editor that never finishes loading.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function maybe_redirect_editor() {

		$post_id = llms_filter_input( INPUT_GET, 'post', FILTER_SANITIZE_NUMBER_INT );
		if ( ! $this->get_catalog( $post_id ) ) {
			return;
		}

		llms_redirect_and_exit( get_edit_post_link( $post_id, 'url' ) );
	}

	/**
	 * Remove Elementor's block editor button from catalog pages and add an explanation in its place.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function block_editor_assets() {

		$catalog = $this->get_catalog( get_the_ID() );
		if ( ! $catalog ) {
			return;
		}

		wp_dequeue_script( 'elementor-gutenberg' );

		$notice = $this->get_notice( $catalog );
		wp_add_inline_script(
			'wp-notices',
			sprintf(
				'wp.data.dispatch( "core/notices" ).createNotice( "info", %1$s, { id: "llms-elementor-catalog-page", isDismissible: true, actions: [ { label: %2$s, url: %3$s } ] } );',
				wp_json_encode( $notice['message'] ),
				wp_json_encode( $notice['link_text'] ),
				wp_json_encode( $notice['link_url'] )
			)
		);
	}

	/**
	 * Remove Elementor's classic editor button from catalog pages.
	 *
	 * @since [version]
	 *
	 * @param WP_Post $post Post object.
	 * @return void
	 */
	public function remove_switch_mode_button( $post ) {

		if ( ! $this->get_catalog( $post->ID ) || empty( \Elementor\Plugin::$instance->admin ) ) {
			return;
		}

		remove_action( 'edit_form_after_title', array( \Elementor\Plugin::$instance->admin, 'print_switch_mode_button' ) );
	}

	/**
	 * Keep the classic editor visible on catalog pages that were already switched to Elementor.
	 *
	 * Elementor hides the classic editor with the `elementor-editor-active` body class, and the
	 * button to switch back is removed on these pages.
	 *
	 * @since [version]
	 *
	 * @param string $classes Space-separated admin body classes.
	 * @return string
	 */
	public function filter_admin_body_class( $classes ) {

		$post = get_post();
		if ( $post && $this->get_catalog( $post->ID ) ) {
			$classes = str_replace( 'elementor-editor-active', 'elementor-editor-inactive', $classes );
		}

		return $classes;
	}

	/**
	 * Print the explanation on a catalog page's classic editor screen.
	 *
	 * The block editor shows it through `block_editor_assets()`.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function print_classic_editor_notice() {

		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || $screen->is_block_editor() ) {
			return;
		}

		$post    = get_post();
		$catalog = $post ? $this->get_catalog( $post->ID ) : false;
		if ( ! $catalog ) {
			return;
		}

		$notice = $this->get_notice( $catalog );
		printf(
			'<div class="notice notice-info"><p>%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a></p></div>',
			esc_html( $notice['message'] ),
			esc_url( $notice['link_url'] ),
			esc_html( $notice['link_text'] )
		);
	}
}

return new LLMS_Elementor_Catalog_Pages();
