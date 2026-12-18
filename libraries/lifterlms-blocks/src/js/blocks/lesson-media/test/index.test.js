jest.mock( '@wordpress/block-editor', () => ( { useBlockProps: jest.fn() } ), { virtual: true } );
jest.mock( '@wordpress/data', () => ( { useSelect: jest.fn() } ), { virtual: true } );
jest.mock( '@wordpress/server-side-render', () => () => null, { virtual: true } );

import * as lessonMedia from '../index';

/**
 * Test the lesson video/audio block definitions.
 *
 * @since [version]
 */
describe( 'lesson-media blocks', () => {
	it( 'registers one block per media type', () => {
		expect( lessonMedia.video.name ).toBe( 'llms/lesson-video' );
		expect( lessonMedia.audio.name ).toBe( 'llms/lesson-audio' );
	} );

	it( 'only allows a single instance of each block in a lesson', () => {
		expect( lessonMedia.video.settings.supports.multiple ).toBe( false );
		expect( lessonMedia.audio.settings.supports.multiple ).toBe( false );
	} );

	it( 'is only available on lessons and stores no markup', () => {
		expect( lessonMedia.video.postTypes ).toEqual( [ 'lesson' ] );
		expect( lessonMedia.audio.postTypes ).toEqual( [ 'lesson' ] );
		expect( lessonMedia.video.settings.save() ).toBeNull();
		expect( lessonMedia.audio.settings.save() ).toBeNull();
	} );
} );
