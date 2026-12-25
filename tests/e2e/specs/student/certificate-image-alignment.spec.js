/**
 * Image alignment on awarded certificates.
 *
 * With a block theme, WordPress puts the alignment class on the image block itself and only
 * positions it inside a layout container, which the certificate template does not have.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const IMAGE = '/wp-content/plugins/lifterlms/assets/images/optional_certificate.png';

/**
 * Image block markup.
 *
 * @param {string} align Block alignment.
 * @return {string} Block markup.
 */
const imageBlock = ( align ) => `<!-- wp:image {"align":"${ align }","width":"200px","sizeSlug":"full"} -->
<figure class="wp-block-image align${ align } size-full is-resized"><img src="${ IMAGE }" alt="${ align }" style="width:200px"/></figure>
<!-- /wp:image -->`;

test.describe( 'Student/CertificateImageAlignment', () => {

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test( 'Aligned images keep their alignment on an awarded certificate', async ( { page, requestUtils } ) => {
		const template = await requestUtils.rest( {
			method: 'POST',
			path: '/llms/v1/certificates',
			data: {
				title: `Certificate Image Alignment ${ Date.now() }`,
				content: [ 'center', 'left', 'right' ].map( imageBlock ).join( '\n\n' ),
				status: 'publish',
			},
		} );

		const me = await requestUtils.rest( { method: 'GET', path: '/wp/v2/users/me' } );

		const award = await requestUtils.rest( {
			method: 'POST',
			path: '/llms/v1/awarded-certificates',
			data: {
				student_id: me.id,
				certificate_id: template.id,
			},
		} );

		await page.goto( award.permalink );

		const container = page.locator( '.llms-certificate-container' );
		await expect( container.locator( 'img[alt="center"]' ) ).toBeVisible();

		const gaps = await container.evaluate( ( el ) => {
			const box = el.getBoundingClientRect();
			const style = getComputedStyle( el );
			const left = box.left + parseFloat( style.paddingLeft );
			const right = box.right - parseFloat( style.paddingRight );
			const result = {};
			for ( const align of [ 'center', 'left', 'right' ] ) {
				const img = el.querySelector( `img[alt="${ align }"]` ).getBoundingClientRect();
				result[ align ] = { left: img.left - left, right: right - img.right };
			}
			return result;
		} );

		expect( Math.abs( gaps.center.left - gaps.center.right ), 'centered image is centered' ).toBeLessThanOrEqual( 2 );
		expect( gaps.left.left, 'left image is at the left edge' ).toBeLessThanOrEqual( 2 );
		expect( gaps.right.right, 'right image is at the right edge' ).toBeLessThanOrEqual( 2 );
	} );

} );
