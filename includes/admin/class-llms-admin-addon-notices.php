<?php
/**
 * In-admin promotional notices for uninstalled LifterLMS add-ons.
 *
 * @package LifterLMS/Admin/Classes
 *
 * @since 10.2.1
 * @version [version]
 */

defined( 'ABSPATH' ) || exit;

/**
 * LLMS_Admin_Addon_Notices class.
 *
 * @since 10.2.1
 */
class LLMS_Admin_Addon_Notices {

	/**
	 * Constructor.
	 *
	 * @since 10.2.1
	 */
	public function __construct() {

		add_filter( 'llms_metabox_fields_lifterlms_coupon', array( $this, 'add_coupons_promo_tab' ) );
		add_filter( 'llms_metabox_fields_lifterlms_course_options', array( $this, 'add_videos_promo_tab' ) );
		add_action( 'lifterlms_after_order_meta_box', array( $this, 'output_order_pdf_lock_button' ) );
		add_action( 'llms_reporting_single_student_course_actions', array( $this, 'output_reporting_pdf_lock_button' ), 50 );
		add_action( 'llms_reporting_certificate_after_download_button', array( $this, 'output_certificate_pdf_lock_button' ) );
		add_action( 'admin_footer', array( $this, 'output_pdf_dialog' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_pdf_promo_assets' ) );
		add_action( 'admin_menu', array( $this, 'add_transcripts_promo_page' ), 30 );
		add_action( 'admin_menu', array( $this, 'reposition_transcripts_promo_page' ), 999 );
	}

	/**
	 * Add a Video Transcripts promo page under Courses when Advanced Videos is not active.
	 *
	 * Uses the same page slug as the Advanced Videos add-on so the menu item and URL
	 * stay the same after the add-on is installed.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function add_transcripts_promo_page() {

		if ( class_exists( 'LifterLMS_Advanced_Videos' ) ) {
			return;
		}

		add_submenu_page(
			'edit.php?post_type=course',
			__( 'Video Transcripts', 'lifterlms' ),
			__( 'Video Transcripts', 'lifterlms' ),
			'manage_lifterlms',
			'llms-transcripts',
			array( $this, 'output_transcripts_promo_page' )
		);
	}

	/**
	 * Move the Video Transcripts promo page right after Lessons in the Courses submenu.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function reposition_transcripts_promo_page() {

		global $submenu;

		$parent = 'edit.php?post_type=course';
		if ( class_exists( 'LifterLMS_Advanced_Videos' ) || empty( $submenu[ $parent ] ) ) {
			return;
		}

		$items = $submenu[ $parent ];
		$promo = null;
		foreach ( $items as $key => $item ) {
			if ( 'llms-transcripts' === $item[2] ) {
				$promo = $item;
				unset( $items[ $key ] );
			}
		}

		if ( ! $promo || ! in_array( 'edit.php?post_type=lesson', wp_list_pluck( $items, 2 ), true ) ) {
			return;
		}

		$reordered = array();
		foreach ( $items as $item ) {
			$reordered[] = $item;
			if ( 'edit.php?post_type=lesson' === $item[2] ) {
				$reordered[] = $promo;
			}
		}

		$submenu[ $parent ] = $reordered; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Output the Video Transcripts promo page.
	 *
	 * Shows the site's lessons with videos behind the Advanced Videos promo.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function output_transcripts_promo_page() {

		$query = new WP_Query(
			array(
				'post_type'      => 'lesson',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 6,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_key'       => '_llms_video_embed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_compare'   => '!=',
			)
		);

		$promo = LLMS_Admin_Addon_Promo::get_html(
			array(
				'icon'        => $query->have_posts() ? 'lock' : 'media-text',
				'headline'    => __( 'Automatically Transcribe Your Lesson Videos', 'lifterlms' ),
				'message'     => __( 'LifterLMS Advanced Videos turns every lesson video into a text transcript that appears in a toggle below the video. Transcripts make your lessons accessible to people who are deaf, hard of hearing, or prefer to read, and give AI assistants, screen readers, and translation tools the text they need.', 'lifterlms' ),
				'button_text' => __( 'Learn About LifterLMS Advanced Videos →', 'lifterlms' ),
				'button_url'  => LLMS_Admin_Addon_Promo::get_utm_url(
					'https://lifterlms.com/product/advanced-videos/',
					'Transcripts Page'
				),
				'below_text'  => __( 'Included in the Infinity Bundle Plan.', 'lifterlms' ),
				'below_url'   => LLMS_Admin_Addon_Promo::get_utm_url(
					'https://lifterlms.com/pricing',
					'Transcripts Page'
				),
			)
		);
		?>
		<style>
			.llms-transcripts-promo .llms-addon-promo .dashicons { font-size: 40px; width: 40px; height: 40px; }
			.llms-transcripts-promo .llms-addon-promo h3 { font-size: 20px; }
			.llms-transcripts-promo .llms-addon-promo p { font-size: 14px; max-width: 560px; margin-left: auto; margin-right: auto; }
			.llms-transcripts-promo-card { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; max-width: 640px; margin: 40px auto; }
			.llms-transcripts-promo-count { background: #fff; border-left: 4px solid #466dd8; padding: 10px 14px; margin: 14px 0; font-size: 14px; }
			.llms-transcripts-promo-preview { position: relative; min-height: 520px; }
			.llms-transcripts-promo-preview table { opacity: .45; filter: blur(1px); pointer-events: none; user-select: none; }
			.llms-transcripts-promo-overlay { position: absolute; inset: 0; display: flex; align-items: flex-start; justify-content: center; padding-top: 40px; }
			.llms-transcripts-promo-overlay .llms-transcripts-promo-card { margin: 0; box-shadow: 0 8px 30px rgba(0, 0, 0, .15); }
			.llms-transcripts-promo-status { display: inline-block; padding: 2px 8px; border-radius: 3px; background: #f0f0f1; color: #50575e; font-size: 12px; }
		</style>
		<div class="wrap llms-transcripts-promo">
			<h1><?php esc_html_e( 'Video Transcripts', 'lifterlms' ); ?></h1>
			<?php if ( ! $query->have_posts() ) : ?>
				<div class="llms-transcripts-promo-card"><?php echo wp_kses_post( $promo ); ?></div>
			<?php else : ?>
				<div class="llms-transcripts-promo-count">
					<?php
					echo wp_kses_post(
						sprintf(
							// Translators: %s = number of lessons with a video.
							_n( '<strong>%s lesson</strong> on your site has a video ready to transcribe.', '<strong>%s lessons</strong> on your site have videos ready to transcribe.', $query->found_posts, 'lifterlms' ),
							number_format_i18n( $query->found_posts )
						)
					);
					?>
				</div>
				<div class="llms-transcripts-promo-preview">
					<table class="wp-list-table widefat fixed striped" aria-hidden="true">
						<thead>
							<tr>
								<td class="check-column"><input type="checkbox" disabled></td>
								<th><?php esc_html_e( 'Lesson', 'lifterlms' ); ?></th>
								<th><?php esc_html_e( 'Course', 'lifterlms' ); ?></th>
								<th><?php esc_html_e( 'Provider', 'lifterlms' ); ?></th>
								<th><?php esc_html_e( 'Transcript', 'lifterlms' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $query->posts as $lesson ) : ?>
								<?php
								$course_id = (int) get_post_meta( $lesson->ID, '_llms_parent_course', true );
								$host      = (string) wp_parse_url( get_post_meta( $lesson->ID, '_llms_video_embed', true ), PHP_URL_HOST );
								if ( preg_match( '/(^|\.)(youtube\.com|youtube-nocookie\.com|youtu\.be)$/', $host ) ) {
									$provider = 'YouTube';
								} elseif ( preg_match( '/(^|\.)vimeo\.com$/', $host ) ) {
									$provider = 'Vimeo';
								} else {
									$provider = preg_replace( '/^www\./', '', $host );
								}
								?>
								<tr>
									<th class="check-column"><input type="checkbox" disabled></th>
									<td><?php echo esc_html( get_the_title( $lesson ) ); ?></td>
									<td><?php echo $course_id ? esc_html( get_the_title( $course_id ) ) : ''; ?></td>
									<td><?php echo esc_html( $provider ); ?></td>
									<td><span class="llms-transcripts-promo-status"><?php esc_html_e( 'Not transcribed', 'lifterlms' ); ?></span></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<div class="llms-transcripts-promo-overlay">
						<div class="llms-transcripts-promo-card"><?php echo wp_kses_post( $promo ); ?></div>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Add an Advanced Coupons promo tab on the coupon metabox.
	 *
	 * @since 10.2.1
	 *
	 * @param array $tabs Existing tabs.
	 * @return array
	 */
	public function add_coupons_promo_tab( $tabs ) {

		if ( class_exists( 'LLMS_Advanced_Coupons' ) ) {
			return $tabs;
		}

		$tabs[] = array(
			'title'  => __( 'Advanced Coupons', 'lifterlms' ),
			'fields' => array(
				array(
					'id'    => '_llms_advanced_coupons_promo',
					'type'  => 'custom-html',
					'label' => '',
					'value' => LLMS_Admin_Addon_Promo::get_html(
						array(
							'icon'        => 'tickets-alt',
							'headline'    => __( 'Create More Powerful Coupons', 'lifterlms' ),
							'message'     => __( 'Increase course and membership sales with URL coupons, checkout volume discounts, coupons by country, and more.', 'lifterlms' ),
							'button_text' => __( 'Get LifterLMS Advanced Coupons', 'lifterlms' ),
							'button_url'  => LLMS_Admin_Addon_Promo::get_utm_url(
								'https://lifterlms.com/product/lifterlms-advanced-coupons/',
								'Coupons'
							),
							'below_text'  => __( 'Included in the Infinity Bundle Plan.', 'lifterlms' ),
							'below_url'   => LLMS_Admin_Addon_Promo::get_utm_url(
								'https://lifterlms.com/pricing',
								'Coupons'
							),
						)
					),
				),
			),
		);

		return $tabs;
	}

	/**
	 * Add an Advanced Videos promo tab on the course options metabox.
	 *
	 * @since 10.2.1
	 *
	 * @param array $tabs Existing tabs.
	 * @return array
	 */
	public function add_videos_promo_tab( $tabs ) {

		if ( class_exists( 'LifterLMS_Advanced_Videos' ) ) {
			return $tabs;
		}

		$tabs[] = array(
			'title'  => __( 'Advanced Videos', 'lifterlms' ),
			'fields' => array(
				array(
					'id'    => '_llms_advanced_videos_promo',
					'type'  => 'custom-html',
					'label' => '',
					'value' => LLMS_Admin_Addon_Promo::get_html(
						array(
							'icon'        => 'controls-play',
							'headline'    => __( 'Require 100% Video Watch Time', 'lifterlms' ),
							'message'     => __( 'Require students to watch entire lesson videos before completion, auto advance to the next video lesson like Netflix, configure video player controls, and more.', 'lifterlms' ),
							'button_text' => __( 'Learn About LifterLMS Advanced Videos →', 'lifterlms' ),
							'button_url'  => LLMS_Admin_Addon_Promo::get_utm_url(
								'https://lifterlms.com/product/advanced-videos/',
								'Course Metabox'
							),
							'below_text'  => __( 'Included in the Infinity Bundle Plan.', 'lifterlms' ),
							'below_url'   => LLMS_Admin_Addon_Promo::get_utm_url(
								'https://lifterlms.com/pricing',
								'Course Metabox'
							),
						)
					),
				),
			),
		);

		return $tabs;
	}

	/**
	 * Output a locked PDF download button matching the PDFs add-on order layout.
	 *
	 * @since 10.2.1
	 *
	 * @return void
	 */
	public function output_order_pdf_lock_button() {

		if ( $this->is_pdfs_loaded() ) {
			return;
		}

		llms_form_field(
			array(
				'attributes'      => array(
					'data-llms-addon-promo' => 'pdfs',
					'style'                 => 'margin-top: 30px',
				),
				'classes'         => 'llms-button-secondary auto llms-addon-promo-trigger',
				'columns'         => 12,
				'id'              => 'llms-dl-orders-promo',
				'last_column'     => true,
				'name'            => false,
				'type'            => 'button',
				'value'           => $this->get_pdf_download_button_label(),
				'wrapper_classes' => 'align-right',
			)
		);
	}

	/**
	 * Output a locked PDF download button matching the PDFs add-on reporting layout.
	 *
	 * @since 10.2.1
	 *
	 * @return void
	 */
	public function output_reporting_pdf_lock_button() {

		if ( $this->is_pdfs_loaded() ) {
			return;
		}

		echo '<style>.llms-addon-promo-dl{display:inline-block;float:right;margin-right:20px;margin-top:-4px;width:200px}</style>';
		echo '<div class="llms-addon-promo-dl">';
		llms_form_field(
			array(
				'attributes'      => array(
					'data-llms-addon-promo' => 'pdfs',
				),
				'classes'         => 'llms-button-secondary small auto llms-addon-promo-trigger',
				'columns'         => 12,
				'id'              => 'llms-dl-grades-promo',
				'last_column'     => true,
				'name'            => false,
				'type'            => 'button',
				'value'           => $this->get_pdf_download_button_label(),
				'wrapper_classes' => 'align-right',
			)
		);
		echo '</div>';
	}

	/**
	 * Output a locked PDF download button next to the admin certificate HTML download.
	 *
	 * @since 10.2.1
	 *
	 * @return void
	 */
	public function output_certificate_pdf_lock_button() {

		if ( $this->is_pdfs_loaded() ) {
			return;
		}
		?>
		<button type="button" class="llms-button-secondary small llms-addon-promo-trigger" data-llms-addon-promo="pdfs">
			<?php esc_html_e( 'Download PDF', 'lifterlms' ); ?>
			<i class="fa fa-cloud-download" aria-hidden="true"></i>
		</button>
		<?php
	}

	/**
	 * Enqueue assets for the PDF promo dialog.
	 *
	 * @since 10.2.1
	 *
	 * @return void
	 */
	public function enqueue_pdf_promo_assets() {

		if ( $this->is_pdfs_loaded() || ! $this->is_pdf_promo_screen() ) {
			return;
		}

		llms()->assets->enqueue_script( 'llms-admin-addon-promo' );
	}

	/**
	 * Output the PDF promo dialog once in the admin footer.
	 *
	 * @since 10.2.1
	 *
	 * @return void
	 */
	public function output_pdf_dialog() {

		if ( $this->is_pdfs_loaded() || ! $this->is_pdf_promo_screen() ) {
			return;
		}

		$url       = LLMS_Admin_Addon_Promo::get_utm_url(
			'https://lifterlms.com/product/lifterlms-pdfs/',
			'PDF Download Button'
		);
		$below_url = LLMS_Admin_Addon_Promo::get_utm_url(
			'https://lifterlms.com/pricing',
			'PDF Download Button'
		);
		?>
		<style>
			.llms-addon-promo-dialog { border: none; border-radius: 4px; padding: 0; max-width: 420px; }
			.llms-addon-promo-dialog::backdrop { background: rgba(0, 0, 0, 0.45); }
			.llms-addon-promo-dialog-close { position: absolute; top: 8px; right: 8px; background: transparent; border: 0; font-size: 22px; cursor: pointer; line-height: 1; }
			.llms-addon-promo-preheader { margin: 20px 20px 0; text-align: center; text-transform: uppercase; letter-spacing: 0.04em; font-size: 12px; color: #646970; }
			.llms-addon-promo-dialog .llms-addon-promo { position: relative; }
		</style>
		<dialog id="llms-addon-promo-dialog-pdfs" class="llms-addon-promo-dialog">
			<button type="button" class="llms-addon-promo-dialog-close" aria-label="<?php esc_attr_e( 'Close', 'lifterlms' ); ?>">&times;</button>
			<p class="llms-addon-promo-preheader"><?php esc_html_e( 'Unlock LifterLMS PDFs', 'lifterlms' ); ?></p>
			<?php
			echo wp_kses_post(
				LLMS_Admin_Addon_Promo::get_html(
					array(
						'headline'    => __( 'Enable Powerful PDF Generation', 'lifterlms' ),
						'message'     => __( 'Make important elements of your LMS platform, like earned certificates, orders, grades & more… portable and beautiful with powerful PDF generation technology.', 'lifterlms' ),
						'button_text' => __( 'Learn About LifterLMS PDFs →', 'lifterlms' ),
						'button_url'  => $url,
						'below_text'  => __( 'Included in the Infinity Bundle Plan.', 'lifterlms' ),
						'below_url'   => $below_url,
					)
				)
			);
			?>
		</dialog>
		<?php
	}

	/**
	 * Whether the current admin screen should load the PDF promo dialog.
	 *
	 * @since 10.2.1
	 *
	 * @return bool
	 */
	private function is_pdf_promo_screen() {

		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}

		return in_array(
			$screen->id,
			array(
				'llms_order',
				'lifterlms_page_llms-reporting',
			),
			true
		);
	}

	/**
	 * Whether the LifterLMS PDFs plugin is loaded.
	 *
	 * Checked at callback time so plugin load order cannot leak the promo UI
	 * next to the real download buttons.
	 *
	 * @since 10.2.1
	 *
	 * @return bool
	 */
	private function is_pdfs_loaded() {
		return function_exists( 'llms_pdfs' );
	}

	/**
	 * Label HTML for promo PDF download buttons.
	 *
	 * @since 10.2.1
	 *
	 * @return string
	 */
	private function get_pdf_download_button_label() {
		return esc_html__( 'Download', 'lifterlms' ) . ' <i class="fa fa-cloud-download" aria-hidden="true"></i>';
	}
}

new LLMS_Admin_Addon_Notices();
