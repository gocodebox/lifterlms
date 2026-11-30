<?php
/**
 * Admin Settings Page, Security Tab
 *
 * @package LifterLMS/Admin/Settings/Classes
 *
 * @since 9.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin Settings Page, Security Tab class
 *
 * @since 9.0.0
 */
class LLMS_Settings_Security extends LLMS_Settings_Page {

	/**
	 * Settings identifier
	 *
	 * @var string
	 */
	public $id = 'security';

	/**
	 * Get settings array
	 *
	 * @since 9.0.0
	 * @since [version] Added Bunny Stream settings.
	 *
	 * @return array
	 */
	public function get_settings() {
		$account_settings = array(
			array(
				'class' => 'top',
				'id'    => 'course_account_options',
				'type'  => 'sectionstart',
			),
			array(
				'title' => __( 'Website Security & Spam Prevention', 'lifterlms' ),
				'type'  => 'title',
				'id'    => 'security_and_spam_options_title',
			),
			array(
				'autoload'          => false,
				'default'           => '',
				'id'                => 'lifterlms_captcha',
				'desc'              => __( 'Choose a captcha service to require at checkout.', 'lifterlms' ),
				'title'             => __( 'Captcha', 'lifterlms' ),
				'type'              => 'select',
				'options'           => array(
					''          => __( 'None', 'lifterlms' ),
					'recaptcha' => __( 'reCAPTCHA', 'lifterlms' ),
					'turnstile' => __( 'Turnstile', 'lifterlms' ),
				),
				'class'             => 'llms-conditional-controller',
				'custom_attributes' => array(
					'data-controls-recaptcha' => '#lifterlms_recaptcha_site_key,#lifterlms_recaptcha_secret_key,#lifterlms_recaptcha_min_score',
					'data-controls-turnstile' => '#lifterlms_turnstile_site_key,#lifterlms_turnstile_secret_key',
				),
			),
			array(
				'autoload' => false,
				'default'  => '',
				'id'       => 'lifterlms_recaptcha_site_key',
				'desc'     => 'Requires reCAPTCHA v3 keys. <a href="https://lifterlms.com/docs/recaptcha" target="_blank">Learn More</a>.',
				'title'    => __( 'reCAPTCHA v3 Site Key', 'lifterlms' ),
				'type'     => 'text',
			),
			array(
				'autoload'          => false,
				'default'           => '',
				'id'                => 'lifterlms_recaptcha_secret_key',
				'desc'              => __( 'Saved keys are partially hidden. Enter a new key to replace the current one, or clear the field to remove it.', 'lifterlms' ),
				'title'             => __( 'reCAPTCHA v3 Secret Key', 'lifterlms' ),
				'type'              => 'text',
				'obfuscate'         => true,
				'custom_attributes' => array(
					'autocomplete' => 'off',
					'spellcheck'   => 'false',
				),
			),
			array(
				'autoload'          => false,
				'default'           => '5',
				'id'                => 'lifterlms_recaptcha_min_score',
				'desc'              => 'The minimum score required for reCAPTCHA validation, from 1-10. Google recommends 5 as a default. <a href="https://lifterlms.com/docs/recaptcha" target="_blank">Learn More</a>.',
				'title'             => __( 'reCAPTCHA Minimum Score', 'lifterlms' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'min' => '1',
					'max' => '10',
				),
			),
			array(
				'autoload' => false,
				'default'  => '',
				'id'       => 'lifterlms_turnstile_site_key',
				'desc'     => 'Requires Cloudflare Turnstile keys. <a href="https://lifterlms.com/docs/turnstile" target="_blank">Learn More</a>.',
				'title'    => __( 'Turnstile Site Key', 'lifterlms' ),
				'type'     => 'text',
			),
			array(
				'autoload'          => false,
				'default'           => '',
				'id'                => 'lifterlms_turnstile_secret_key',
				'desc'              => __( 'Saved keys are partially hidden. Enter a new key to replace the current one, or clear the field to remove it.', 'lifterlms' ),
				'title'             => __( 'Turnstile Secret Key', 'lifterlms' ),
				'type'              => 'text',
				'obfuscate'         => true,
				'custom_attributes' => array(
					'autocomplete' => 'off',
					'spellcheck'   => 'false',
				),
			),
			array(
				'autoload' => false,
				'default'  => 'yes',
				'id'       => 'lifterlms_spam_protection',
				'desc'     => __( 'Block IPs from checkout if there are more than 10 failures within 15 minutes.', 'lifterlms' ),
				'title'    => __( 'Spam Protection', 'lifterlms' ),
				'type'     => 'checkbox',
			),
		);

		if ( LLMS_Akismet::instance()->is_available() ) {
			$account_settings[] = array(
				'autoload' => false,
				'default'  => 'no',
				'id'       => 'lifterlms_akismet_enabled',
				'desc'     => __( 'Enable Akismet spam protection.', 'lifterlms' ),
				'title'    => __( 'Akismet Spam Protection', 'lifterlms' ),
				'type'     => 'checkbox',
			);
		}

		$account_settings[] =
			array(
				'id'   => 'security_and_spam_options_end',
				'type' => 'sectionend',
			);

		$account_settings = array_merge(
			$account_settings,
			array(
				array(
					'id'   => 'bunny_stream_options_start',
					'type' => 'sectionstart',
				),
				array(
					'desc'  => __( 'Bunny Stream video URLs can be pasted into any Video Embed URL field. For libraries with embed token authentication turned on, add the library\'s token authentication key so embeds are signed.', 'lifterlms' ),
					'id'    => 'bunny_stream_options_title',
					'title' => __( 'Bunny Stream Videos', 'lifterlms' ),
					'type'  => 'title',
				),
				array(
					'autoload' => false,
					'default'  => '',
					'desc'     => '<br>' . __( 'Only sign videos from this library. Leave blank to sign videos from every library.', 'lifterlms' ),
					'id'       => 'lifterlms_bunny_stream_library_id',
					'title'    => __( 'Library ID', 'lifterlms' ),
					'type'     => 'text',
				),
				array(
					'autoload'          => false,
					'default'           => '',
					'desc'              => '<br>' . __( 'Found under Stream > Library > Security > Token authentication. This is not the library API key. Saved keys are partially hidden. Can also be defined in wp-config.php as LLMS_BUNNY_STREAM_TOKEN_KEY.', 'lifterlms' ),
					'id'                => 'lifterlms_bunny_stream_token_key',
					'secure_option'     => 'LLMS_BUNNY_STREAM_TOKEN_KEY',
					'obfuscate'         => true,
					'title'             => __( 'Token Authentication Key', 'lifterlms' ),
					'type'              => 'text',
					'custom_attributes' => array(
						'autocomplete' => 'off',
						'spellcheck'   => 'false',
					),
				),
				array(
					'autoload'          => false,
					'default'           => HOUR_IN_SECONDS,
					'desc'              => '<br>' . __( 'How long a signed embed stays playable after the page loads.', 'lifterlms' ),
					'id'                => 'lifterlms_bunny_stream_token_ttl',
					'title'             => __( 'Token Lifetime (seconds)', 'lifterlms' ),
					'type'              => 'number',
					'custom_attributes' => array(
						'min' => 300,
					),
				),
				array(
					'id'   => 'bunny_stream_options_end',
					'type' => 'sectionend',
				),
			)
		);

		/**
		 * Filters the account settings.
		 *
		 * The dynamic portion of this filter `{$this->id}` refers to the unique ID for the settings page.
		 *
		 * @since 9.0.0
		 *
		 * @param array $account_settings The account page settings.
		 */
		return apply_filters( "lifterlms_{$this->id}_settings", $account_settings );
	}

	/**
	 * Retrieve the page label.
	 *
	 * @since 9.0.0
	 *
	 * @return string
	 */
	protected function set_label() {
		return __( 'Security', 'lifterlms' );
	}
}

return new LLMS_Settings_Security();
