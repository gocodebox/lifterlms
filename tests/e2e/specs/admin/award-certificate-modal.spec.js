/**
 * Award Certificate modal
 *
 * The student dropdown preloads the first page of students before typing. The menu must not be
 * cut off by the modal, so every preloaded student can be seen and picked.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'AwardCertificateModal', () => {
	const userIds = [];

	test.beforeAll( async ( { requestUtils } ) => {
		const suffix = Date.now();
		await requestUtils.rest( {
			method: 'POST',
			path: '/llms/v1/certificates',
			data: {
				title: `Award Modal ${ suffix }`,
				content:
					'<!-- wp:paragraph --><p>Body.</p><!-- /wp:paragraph -->',
				status: 'publish',
			},
		} );

		// Enough users that the first page (10) fills the menu.
		for ( let i = 1; i <= 10; i++ ) {
			const user = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/users',
				data: {
					username: `awardmodal${ suffix }${ i }`,
					email: `awardmodal${ suffix }${ i }@example.com`,
					password: 'password',
				},
			} );
			userIds.push( user.id );
		}
	} );

	// Other specs list the first page of users, so remove these afterwards.
	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of userIds ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/users/${ id }`,
				params: { force: true, reassign: 1 },
			} );
		}
	} );

	test( 'Shows every preloaded student without typing', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage(
			'edit.php',
			'post_type=llms_my_certificate'
		);
		await page.locator( '#llms-award-certificate-wrapper button' ).click();

		const modal = page.getByRole( 'dialog' );
		await modal.locator( '.llms-search-control__control' ).first().click();

		const options = page.locator( '.llms-search-control__option' );
		await expect( options ).toHaveCount( 10 );

		// The last option is the topmost element at its own center: nothing clips or covers it.
		const last = options.last();
		const isReachable = await last.evaluate( ( el ) => {
			const rect = el.getBoundingClientRect();
			const hit = document.elementFromPoint(
				rect.x + rect.width / 2,
				rect.y + rect.height / 2
			);
			return el.contains( hit );
		} );
		expect( isReachable ).toBe( true );

		const label = await last.textContent();
		await last.click();
		await expect( modal ).toBeVisible();
		await expect(
			modal.locator( '.llms-search-control__single-value' )
		).toHaveText( label );
	} );
} );
