/**
 * Test the confirm group block data functions
 *
 * @since [version]
 */

import manageFieldGroupAttributes, {
	getParentFieldGroup,
	getSibling,
} from '../group-data';

const mockBlocks = new Map(),
	mockParents = new Map(),
	mockUpdateBlockAttributes = jest.fn();

// Blocks are stored in a Map, like the block editor store does since WordPress 6.2.
jest.mock(
	'@wordpress/data',
	() => ( {
		select: ( store ) =>
			'core/blocks' === store
				? {
						getBlockTypes: () => [
							{ name: 'llms/form-field-confirm-group' },
							{ name: 'llms/form-field-user-name' },
							{ name: 'core/paragraph' },
						],
						hasBlockSupport: ( { name } ) =>
							'core/paragraph' !== name,
				  }
				: {
						getBlock: ( clientId ) =>
							mockBlocks.get( clientId ) || null,
						getBlockParentsByBlockName: (
							clientId,
							names,
							ascending = false
						) => {
							const parents = [];
							let current = clientId;
							while ( ( current = mockParents.get( current ) ) ) {
								parents.push( current );
							}
							return (
								ascending ? parents : parents.reverse()
							).filter( ( id ) =>
								names.includes( mockBlocks.get( id ).name )
							);
						},
				  },
		dispatch: () => ( {
			updateBlockAttributes: mockUpdateBlockAttributes,
		} ),
	} ),
	{ virtual: true }
);

/**
 * Add a block, and its children, to the mocked store
 *
 * @since [version]
 *
 * @param {Object}  block    Block object.
 * @param {?string} parentId Client ID of the parent block.
 * @return {void}
 */
function addBlock( block, parentId = null ) {
	mockBlocks.set( block.clientId, block );
	mockParents.set( block.clientId, parentId );
	( block.innerBlocks || [] ).forEach( ( child ) =>
		addBlock( child, block.clientId )
	);
}

describe( 'group-data', () => {
	let control, confirm, group;

	beforeEach( () => {
		jest.useFakeTimers();
		mockBlocks.clear();
		mockParents.clear();
		mockUpdateBlockAttributes.mockClear();

		control = {
			clientId: 'control',
			name: 'llms/form-field-user-password',
			attributes: {
				isConfirmationControlField: true,
				required: true,
				field: 'password',
			},
		};
		confirm = {
			clientId: 'confirm',
			name: 'llms/form-field-text',
			attributes: {
				isConfirmationField: true,
				required: true,
				field: 'password',
			},
		};
		group = {
			clientId: 'group',
			name: 'llms/form-field-confirm-group',
			innerBlocks: [ control, confirm ],
		};
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	describe( 'getParentFieldGroup', () => {
		test( 'Returns the group of a grouped field', () => {
			addBlock( group );
			expect( getParentFieldGroup( 'control' ) ).toBe( group );
		} );

		test( 'Returns the closest group when groups are nested', () => {
			addBlock( {
				clientId: 'outer',
				name: 'llms/form-field-user-name',
				innerBlocks: [ group ],
			} );
			expect( getParentFieldGroup( 'control' ) ).toBe( group );
		} );

		test( 'Returns null when the field is not in a group', () => {
			addBlock( control );
			expect( getParentFieldGroup( 'control' ) ).toBeNull();
		} );
	} );

	describe( 'getSibling', () => {
		test( 'Returns the other field in the group', () => {
			addBlock( group );
			expect( getSibling( 'control' ) ).toBe( confirm );
			expect( getSibling( 'confirm' ) ).toBe( control );
		} );

		test( 'Returns null when the field is not in a group', () => {
			addBlock( control );
			expect( getSibling( 'control' ) ).toBeNull();
		} );
	} );

	describe( 'manageFieldGroupAttributes', () => {
		test( 'Copies changes from the control field to the confirmation field', () => {
			control.attributes.required = false;
			control.attributes.field = 'text';
			addBlock( group );

			manageFieldGroupAttributes( control );
			jest.runAllTimers();

			expect( mockUpdateBlockAttributes ).toHaveBeenCalledTimes( 1 );
			expect( mockUpdateBlockAttributes ).toHaveBeenCalledWith(
				'confirm',
				{ required: false, field: 'text' }
			);
		} );

		test( 'Does not copy changes from the confirmation field to the control field', () => {
			confirm.attributes.required = false;
			addBlock( group );

			manageFieldGroupAttributes( confirm );
			jest.runAllTimers();

			expect( mockUpdateBlockAttributes ).not.toHaveBeenCalled();
		} );

		test( 'Does nothing when both fields match', () => {
			addBlock( group );

			manageFieldGroupAttributes( control );
			jest.runAllTimers();

			expect( mockUpdateBlockAttributes ).not.toHaveBeenCalled();
		} );
	} );
} );
