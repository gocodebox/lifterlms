/**
 * Forms editor field groups.
 *
 * Field groups (confirm, user name, user address) fill new groups from an InnerBlocks
 * template. WordPress 7.2 reads that template from the block type and deprecates the
 * InnerBlocks `template` prop, so the editor must not log that deprecation while new
 * groups still get their fields and saved groups keep theirs.
 *
 * @since [version]
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const DEPRECATION = /template prop of InnerBlocks/i;

test.describe( 'Admin/FormsEditorFieldGroups', () => {
	test( 'new field groups get their template fields without the InnerBlocks deprecation', async ( {
		admin,
		page,
	} ) => {
		const messages = [];
		page.on( 'console', ( message ) => messages.push( message.text() ) );

		await admin.visitAdminPage( 'edit.php', 'post_type=llms_form' );
		await page
			.getByRole( 'link', { name: 'Register', exact: true } )
			.first()
			.click();

		// The Register form's email and password confirm groups sit inside reusable blocks,
		// which load after the form, so wait until both are in the editor.
		const saved = await (
			await page.waitForFunction( () => {
				const store = window.wp?.data?.select( 'core/block-editor' );
				const groups = ( store?.getClientIdsWithDescendants() ?? [] )
					.filter(
						( id ) =>
							'llms/form-field-confirm-group' ===
							store.getBlockName( id )
					)
					.map( ( id ) =>
						store.getBlocks( id ).map( ( block ) => block.name )
					);
				return groups.length >= 2 && groups;
			} )
		).jsonValue();

		const inserted = await page.evaluate( async () => {
			const { createBlock } = window.wp.blocks;
			const { dispatch, select } = window.wp.data;
			const names = [
				'llms/form-field-confirm-group',
				'llms/form-field-user-name',
				'llms/form-field-user-address',
			];

			const ids = names.map( ( name ) => {
				const block = createBlock( name );
				dispatch( 'core/block-editor' ).insertBlock(
					block,
					0,
					undefined,
					false
				);
				return block.clientId;
			} );

			// InnerBlocks applies its template after the group renders.
			await new Promise( ( resolve ) => setTimeout( resolve, 2000 ) );

			return Object.fromEntries(
				names.map( ( name, i ) => [
					name,
					select( 'core/block-editor' )
						.getBlocks( ids[ i ] )
						.map( ( block ) => block.name ),
				] )
			);
		} );

		expect( inserted ).toEqual( {
			'llms/form-field-confirm-group': [
				'llms/form-field-text',
				'llms/form-field-text',
			],
			'llms/form-field-user-name': [
				'llms/form-field-user-first-name',
				'llms/form-field-user-last-name',
			],
			'llms/form-field-user-address': [
				'llms/form-field-user-address-street',
				'llms/form-field-user-address-city',
				'llms/form-field-user-address-country',
				'llms/form-field-user-address-region',
			],
		} );

		// Saved groups keep their stored fields instead of the empty-group template.
		expect( saved ).toEqual( [
			[ 'llms/form-field-user-email', 'llms/form-field-text' ],
			[ 'llms/form-field-user-password', 'llms/form-field-text' ],
		] );

		expect(
			messages.filter( ( text ) => DEPRECATION.test( text ) )
		).toEqual( [] );
	} );
} );
