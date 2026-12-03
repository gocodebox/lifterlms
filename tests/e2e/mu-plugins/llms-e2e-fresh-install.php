<?php
/**
 * Plugin Name: LifterLMS E2E Fresh Install
 * Description: Exposes a fixture route that makes the next LifterLMS activation behave like a first install.
 *
 * @package LifterLMS/Tests/E2E
 *
 * @since [version]
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the fresh install fixture route used by the activation redirect spec.
 *
 * @since [version]
 *
 * @return void
 */
function llms_e2e_register_fresh_install_route() {

	register_rest_route(
		'llms-e2e/v1',
		'/fresh-install',
		array(
			'methods'             => 'POST',
			'permission_callback' => static function () {
				return current_user_can( 'manage_options' );
			},
			'callback'            => static function () {
				// Forget that the setup wizard ran, as on a site where LifterLMS was never set up.
				delete_option( 'lifterlms_first_time_setup' );
				return true;
			},
		)
	);
}
add_action( 'rest_api_init', 'llms_e2e_register_fresh_install_route' );
