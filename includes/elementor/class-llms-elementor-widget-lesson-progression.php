<?php
/**
 * Lesson Progression Elementor widget.
 *
 * @package LifterLMS/Classes/Elementor
 *
 * @since [version]
 * @version [version]
 */

defined( 'ABSPATH' ) || exit;

/**
 * LLMS_Elementor_Widget_Lesson_Progression class.
 *
 * @since [version]
 */
class LLMS_Elementor_Widget_Lesson_Progression extends LLMS_Elementor_Widget_Base {

	/**
	 * Get widget name.
	 *
	 * @since [version]
	 *
	 * @return string
	 */
	public function get_name() {
		return 'llms_lesson_progression_widget';
	}

	/**
	 * Get widget title.
	 *
	 * @since [version]
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Lesson Progression', 'lifterlms' );
	}

	/**
	 * Register widget controls.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	protected function register_controls() {

		$this->start_controls_section(
			'content_section',
			array(
				'label' => esc_html__( 'Lesson Progression', 'lifterlms' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'description',
			array(
				'label'     => esc_html__( 'Show lesson progression actions for the current lesson.', 'lifterlms' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_footer_promo_control();

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	protected function render() {
		echo do_shortcode( '[lifterlms_lesson_mark_complete]' );
	}
}
