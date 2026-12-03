/**
 * Test the redirect to the setup wizard when LifterLMS is activated.
 *
 * @since [version]
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'ActivationRedirect', () => {
	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'lifterlms' );
	} );

	test( 'redirects to the setup wizard after activating from the Plugins screen', async ( {
		admin,
		page,
		playwright,
		requestUtils,
	} ) => {
		// Other specs complete the setup wizard, after which activation doesn't redirect.
		await requestUtils.rest( {
			method: 'POST',
			path: '/llms-e2e/v1/fresh-install',
		} );
		await requestUtils.deactivatePlugin( 'lifterlms' );

		await admin.visitAdminPage( 'plugins.php' );

		// Activating schedules Action Scheduler actions, and Action Scheduler then sends a logged out
		// admin-ajax request to run them. It can arrive before the admin's next page load, but wp-env
		// can't send it, so send it from here.
		await page.route(
			/plugins\.php\?action=activate&plugin=lifterlms/,
			async ( route ) => {
				const response = await route.fetch( { maxRedirects: 0 } );
				const loopback = await playwright.request.newContext();
				await loopback.post(
					new URL( '/wp-admin/admin-ajax.php', route.request().url() )
						.href,
					{
						form: { action: 'as_async_request_queue_runner' },
					}
				);
				await loopback.dispose();
				await route.fulfill( { response } );
			}
		);

		await page.locator( '#activate-lifterlms' ).click();

		await expect( page ).toHaveURL( /page=llms-setup/ );
		await expect(
			page.getByRole( 'heading', { name: 'Welcome to LifterLMS!' } )
		).toBeVisible();
	} );
} );
