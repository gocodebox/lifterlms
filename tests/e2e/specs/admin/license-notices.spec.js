/**
 * Notices for paid add-ons that are not covered by a license key.
 *
 * @since [version]
 */

import { execFileSync } from 'child_process';
import path from 'path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const STRIPE_FILE = 'lifterlms-stripe/lifterlms-stripe.php';
const STRIPE_ID = 'lifterlms-com-stripe-extension';
const LICENSE_KEY = 'E2E-LICENSE-KEY';

/**
 * Run PHP on the e2e site with WP-CLI.
 *
 * @param {string} php PHP code passed to `wp eval`.
 * @return {void}
 */
function wpEval( php ) {
	execFileSync(
		'npx',
		[ 'wp-env', 'run', 'tests-cli', 'wp', 'eval', php ],
		{ cwd: path.resolve( __dirname, '../../../..' ), stdio: 'pipe' }
	);
}

test.describe( 'Unlicensed add-on notices', () => {
	test.beforeAll( () => {
		// A stand-in for the Stripe add-on, which the products fixture lists as requiring a license.
		wpEval( `
			$dir = WP_PLUGIN_DIR . '/lifterlms-stripe';
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/lifterlms-stripe.php', "<?php\\n/**\\n * Plugin Name: LifterLMS Stripe\\n */\\n" );
			activate_plugin( '${ STRIPE_FILE }' );
			llms_helper_options()->set_license_keys( array() );
			llms_helper_options()->set_lapsed_license_keys( array() );
			LLMS_Admin_Notices::delete_notice( 'license-missing' );
		` );
	} );

	test.afterAll( () => {
		wpEval( `
			deactivate_plugins( '${ STRIPE_FILE }' );
			delete_plugins( array( '${ STRIPE_FILE }' ) );
			llms_helper_options()->set_license_keys( array() );
			LLMS_Admin_Notices::delete_notice( 'license-missing' );
		` );
	} );

	test( 'shows the notice and the Plugins row message until a license key covers the add-on', async ( {
		admin,
		page,
	} ) => {
		// The notices read the cached list of add-ons, which the Add-ons screen requests and caches.
		await admin.visitAdminPage( 'admin.php', 'page=llms-add-ons' );

		await admin.visitAdminPage( 'index.php' );
		const notice = page.locator( '#llms-noticelicense-missing' );
		await expect( notice ).toContainText( 'Activate Your LifterLMS License Key' );
		await expect( notice ).toContainText( 'Add-ons without a license: LifterLMS Stripe.' );
		await expect(
			notice.getByRole( 'link', { name: 'Enter a License Key' } )
		).toHaveAttribute( 'href', /admin\.php\?page=llms-add-ons$/ );

		// Only on screens where licenses are managed and on LifterLMS screens.
		await admin.visitAdminPage( 'edit.php' );
		await expect( page.locator( '#llms-noticelicense-missing' ) ).toHaveCount( 0 );
		await admin.visitAdminPage( 'edit.php', 'post_type=course' );
		await expect( page.locator( '#llms-noticelicense-missing' ) ).toBeVisible();

		await admin.visitAdminPage( 'plugins.php' );
		const rowNotice = page.locator(
			`tr[data-plugin="${ STRIPE_FILE }"] + tr.llms-license-row-notice`
		);
		await expect( rowNotice ).toContainText(
			'LifterLMS Stripe is not covered by an active license key'
		);

		// A key for the add-on removes both.
		wpEval( `
			LLMS_Helper_Keys::add_license_key( array(
				'id'          => '${ STRIPE_ID }',
				'license_key' => '${ LICENSE_KEY }',
				'update_key'  => 'E2E-UPDATE-KEY',
				'addons'      => array(),
			) );
		` );

		await admin.visitAdminPage( 'plugins.php' );
		await expect( page.locator( 'tr.llms-license-row-notice' ) ).toHaveCount( 0 );
		await admin.visitAdminPage( 'index.php' );
		await expect( page.locator( '#llms-noticelicense-missing' ) ).toHaveCount( 0 );
	} );
} );
