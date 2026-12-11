/**
 * Test user address field block settings.
 *
 * @since [version]
 */

// The editor packages are WordPress globals at runtime and are not installed for unit tests.
function mockStub() {
	return new Proxy(
		{},
		{ get: ( target, key ) => ( '__esModule' === key ? true : () => null ) }
	);
}
jest.mock( '@wordpress/blocks', () => mockStub(), { virtual: true } );
jest.mock( '@wordpress/block-editor', () => mockStub(), { virtual: true } );
jest.mock( '@wordpress/components', () => mockStub(), { virtual: true } );
jest.mock( '@wordpress/data', () => mockStub(), { virtual: true } );
jest.mock( '@wordpress/editor', () => mockStub(), { virtual: true } );
jest.mock( 'uuid', () => mockStub() );

// Globals the block scripts read when they load.
window.llms = { userInfoFields: [] };
window.llmsBlocks = {};

const address = require( '../user-address' );
const street = require( '../user-address-street' );
const city = require( '../user-address-city' );
const country = require( '../user-address-country' );
const region = require( '../user-address-region' );
const state = require( '../user-address-state' );
const postalCode = require( '../user-address-postal-code' );

describe( 'UserAddressFields', () => {
	it( 'allows state and postal code to be moved out of the region group', () => {
		expect( address.settings.llmsInnerBlocks.lock ).toBe( false );
		expect( region.settings.llmsInnerBlocks.lock ).toBe( false );

		expect( address.settings.llmsInnerBlocks.allowed ).toEqual(
			expect.arrayContaining( [ state.name, postalCode.name ] )
		);

		[ state, postalCode ].forEach( ( field ) => {
			expect( field.settings.parent ).toEqual( [
				region.name,
				address.name,
			] );
		} );
	} );

	it( 'removes the region group once both fields are moved out', () => {
		expect( region.settings.llmsInnerBlocks.removeWhenEmpty ).toBe( true );
	} );

	it( 'stops offering the region group when a region field is a direct child', () => {
		const { canInsertBlock } = address.settings.llmsInnerBlocks;

		expect( canInsertBlock( region.name, { innerBlocks: [] } ) ).toBe(
			true
		);
		expect(
			canInsertBlock( region.name, {
				innerBlocks: [ { name: state.name } ],
			} )
		).toBe( false );
		expect(
			canInsertBlock( region.name, {
				innerBlocks: [ { name: postalCode.name } ],
			} )
		).toBe( false );
		expect(
			canInsertBlock( street.name, {
				innerBlocks: [ { name: state.name } ],
			} )
		).toBe( true );
	} );

	it( 'keeps the default template layout', () => {
		expect( address.settings.llmsInnerBlocks.template ).toEqual( [
			[ street.name ],
			[ city.name ],
			[ country.name ],
			[ region.name ],
		] );
	} );

	it( 'nests street and region groups in the address group', () => {
		expect( street.settings.parent ).toEqual( [ address.name ] );
		expect( region.settings.parent ).toEqual( [ address.name ] );
	} );

	it( 'locks fields that stay in the address group against removal', () => {
		[ street, city, country ].forEach( ( field ) => {
			expect( field.settings.attributes.lock ).toEqual( {
				type: 'object',
				default: { remove: true },
			} );
		} );
	} );

	it( 'does not lock removal on fields that can move between groups', () => {
		// A remove lock also blocks moving a block to another parent.
		[ region, state, postalCode ].forEach( ( field ) => {
			expect( field.settings.attributes.lock ).toBeUndefined();
		} );
	} );
} );
