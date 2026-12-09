/**
 * Test the certificate sequential ID control.
 *
 * @since [version]
 */

import { render, screen } from '@testing-library/react';

import SequentialIdControl from '../sequential-id-control';

jest.mock( '../../edit-certificate', () => jest.fn() );

// Use the same React copy as the test renderer to avoid an invalid hook call.
jest.mock( '@wordpress/element', () => ( {
	useState: jest.requireActual( 'react' ).useState,
} ) );

// The real component is a WP global and is not installed for unit tests.
jest.mock(
	'@wordpress/components',
	() => ( {
		TextControl: ( { id, label, value, type, step, min } ) => (
			<>
				<label htmlFor={ id }>{ label }</label>
				<input
					id={ id }
					value={ value }
					type={ type }
					step={ step }
					min={ min }
					readOnly
				/>
			</>
		),
	} ),
	{ virtual: true }
);

describe( 'SequentialIdControl', () => {
	test( 'Uses the saved sequential ID as the input minimum', () => {
		render(
			<SequentialIdControl sequentialId={ 5 } minSequentialId={ 5 } />
		);
		expect(
			screen.getByLabelText( 'Next Sequential ID' ).getAttribute( 'min' )
		).toBe( '5' );
	} );

	test( 'Updates the minimum when the saved sequential ID changes', () => {
		const { rerender } = render(
			<SequentialIdControl sequentialId={ 5 } minSequentialId={ 5 } />
		);
		rerender(
			<SequentialIdControl sequentialId={ 8 } minSequentialId={ 8 } />
		);
		expect(
			screen.getByLabelText( 'Next Sequential ID' ).getAttribute( 'min' )
		).toBe( '8' );
	} );
} );
