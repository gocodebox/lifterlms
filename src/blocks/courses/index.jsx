// WordPress dependencies.
import { registerBlockType } from '@wordpress/blocks';
import {
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalNumberControl as NumberControl,
	BaseControl,
	Disabled,
	FormTokenField,
	PanelBody,
	PanelRow,
	SelectControl,
	Spinner,
	ToggleControl,
	ComboboxControl,
} from '@wordpress/components';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';
import { useState, useMemo, useEffect, useRef } from '@wordpress/element';
import ServerSideRender from '@wordpress/server-side-render';
import apiFetch from '@wordpress/api-fetch';

// Internal dependencies.
import { usePostOptions } from '../../../packages/components/src/post-select';
import blockJson from './block.json';
import Icon from './icon.jsx';

const Edit = ( props ) => {
	const { attributes, setAttributes } = props;
	const blockProps = useBlockProps();
	const [ courseTitles, setCourseTitles ] = useState( [] );
	const [ categoryOptions, setCategoryOptions ] = useState( [] );
	const [ isLoading, setIsLoading ] = useState( false );
	const [ searchTerm, setSearchTerm ] = useState( '' );

	// Fetch categories from API based on search term.
	const fetchCategories = ( term, value = '' ) => {
		setIsLoading( true );

		const searchParam = term ? `&search=${ encodeURIComponent( term ) }` : '';
		apiFetch( {
			path: `/wp/v2/course_cat?per_page=10${ searchParam }`,
		} )
			.then( ( categories ) => {
				const options = categories.map( ( category ) => {
					return {
						value: category.slug,
						label: decodeEntities( category.name ),
					};
				} );

				options.unshift( {
					value: '',
					label: __( '- All -', 'lifterlms' ),
				} );

				// If there's a selected value and it's not in the results, fetch it separately.
				if ( value && !options.some( o => o.value === value ) ) {
					apiFetch( { path: `/wp/v2/course_cat?slug=${ encodeURIComponent( value ) }` } )
						.then( ( categories ) => {
							if ( categories && categories.length > 0 ) {
								setCategoryOptions( [
									...options,
									...categories.map( ( category ) => {
										return {
											value: category.slug,
											label: decodeEntities( category.name ),
										};
									} ),
								] );
							} else {
								setCategoryOptions( options );
							}
						} )
						.catch( () => {
							setCategoryOptions( options );
						} );
				} else {
					setCategoryOptions( options );
				}
			} )
			.catch( () => {
				setCategoryOptions( [
					{
						value: '',
						label: __( '- All -', 'lifterlms' ),
					},
				] );
			} )
			.finally( () => {
				setIsLoading( false );
			} );
	};

	useEffect( () => {
		const timeout = setTimeout( () => fetchCategories( searchTerm, attributes?.category ), 300 );
		return () => clearTimeout( timeout );
	}, [ searchTerm, attributes?.category ] );

	const fetchedOptions = usePostOptions();
	const courseOptions = {};

	fetchedOptions?.forEach( ( { value, label } ) => {
		courseOptions[ value ] = label;
	} );

	const memoizedServerSideRender = useMemo( () => {
		return <ServerSideRender
			block={ blockJson.name }
			attributes={ attributes }
			LoadingResponsePlaceholder={ () =>
				<Spinner />
			}
			ErrorResponsePlaceholder={ () =>
				<p className={ 'llms-block-error' }>
					{ __( 'Error loading content. Please check block settings are valid. This block will not be displayed.', 'lifterlms' ) }
				</p>
			}
			EmptyResponsePlaceholder={ () =>
				<p className={ 'llms-block-empty' }>
					{ __( 'No courses found matching your selection. This block will not be displayed.', 'lifterlms' ) }
				</p>
			}
		/>;
	}, [ attributes ] );

	return <>

		<InspectorControls>
			<PanelBody title={ __( 'Courses Settings', 'lifterlms' ) }>
				<PanelRow>
					<ComboboxControl
						label={ __( 'Category', 'lifterlms' ) }
						help={ __( 'Display courses from a specific Course Category only.', 'lifterlms' ) }
						value={ attributes?.category || '' }
						options={ categoryOptions }
						onChange={ ( value ) => setAttributes( {
							category: value,
						} ) }
						onFilterValueChange={ setSearchTerm }
						isLoading={ isLoading }
						allowReset={ true }
					/>
				</PanelRow>
				<PanelRow>
					<ToggleControl
						label={ __( 'Show hidden courses?', 'lifterlms' ) }
						checked={ attributes.hidden }
						onChange={ ( value ) => setAttributes( { hidden: value } ) }
						help={ __( 'Whether or not courses with a "hidden" visibility should be included. Defaults to "yes" (hidden courses displayed). Switch to "no" to exclude hidden courses.', 'lifterlms' ) }
					/>
				</PanelRow>
				<PanelRow>
					<BaseControl
						help={ __( 'Display only specific course(s). You can select multiple courses.', 'lifterlms' ) }
					>
						<FormTokenField
							label={ __( 'Courses', 'lifterlms' ) }
							placeholder={ __( 'Search available courses', 'lifterlms' ) }
							suggestions={ Object.values( courseOptions ) }
							value={ courseTitles }
							onChange={ ( value ) => {
								setCourseTitles( value );
								setAttributes( {
									id: value.map( ( title ) => {
										return Object.keys( courseOptions ).find( ( key ) => courseOptions[ key ] === title );
									} ).join( ',' ),
								} );
							} }
							__experimentalShowHowTo={ false }
						/>
					</BaseControl>
				</PanelRow>
				<PanelRow>
					<SelectControl
						label={ __( 'Show only my courses', 'lifterlms' ) }
						options={ [
							{ value: 'no', label: __( 'No', 'lifterlms' ) },
							{ value: 'any', label: __( 'Any', 'lifterlms' ) },
							{
								value: 'enrolled',
								label: __( 'Enrolled', 'lifterlms' ),
							},
							{
								value: 'expired',
								label: __( 'Expired', 'lifterlms' ),
							},
							{
								value: 'cancelled',
								label: __( 'Cancelled', 'lifterlms' ),
							},
						] }
						checked={ attributes.mine }
						onChange={ ( value ) => setAttributes( { mine: value } ) }
						help={ __( 'Show only courses the current student is enrolled in. By default ("no") shows courses regardless of enrollment.', 'lifterlms' ) }
					/>
				</PanelRow>
				<PanelRow>
					<SelectControl
						label={ __( 'Order', 'lifterlms' ) }
						value={ attributes.order }
						options={ [
							{
								value: 'ASC',
								label: __( 'Ascending', 'lifterlms' ),
							},
							{
								value: 'DESC',
								label: __( 'Descending', 'lifterlms' ),
							},
						] }
						onChange={ ( value ) => setAttributes( { order: value } ) }
						help={ __( 'Display courses in ascending or descending order.', 'lifterlms' ) }
					/>
				</PanelRow>
				<PanelRow>
					<SelectControl
						label={ __( 'Order by', 'lifterlms' ) }
						value={ attributes.orderby }
						options={ [
							{ value: 'id', label: __( 'ID', 'lifterlms' ) },
							{
								value: 'author',
								label: __( 'Author', 'lifterlms' ),
							},
							{
								value: 'title',
								label: __( 'Title', 'lifterlms' ),
							},
							{ value: 'name', label: __( 'Name', 'lifterlms' ) },
							{ value: 'date', label: __( 'Date', 'lifterlms' ) },
							{
								value: 'modified',
								label: __( 'Date modified', 'lifterlms' ),
							},
							{
								value: 'rand',
								label: __( 'Random', 'lifterlms' ),
							},
							{
								value: 'menu_order',
								label: __( 'Menu Order', 'lifterlms' ),
							},
						] }
						onChange={ ( value ) => setAttributes( { orderby: value } ) }
						help={ __( 'Determines which field is used to order courses in the courses list.', 'lifterlms' ) }
					/>
				</PanelRow>
				<PanelRow>
					<NumberControl
						label={ __( 'Columns', 'lifterlms' ) }
						value={ attributes.columns ?? '' }
						min={ 1 }
						max={ 6 }
						onChange={ ( value ) => setAttributes( { columns: value ? parseInt( value, 10 ) : undefined } ) }
						help={ __( 'Number of columns to display, from 1 to 6. Leave empty to use the default.', 'lifterlms' ) }
					/>
				</PanelRow>
				<PanelRow>
					<NumberControl
						label={ __( 'Per Page', 'lifterlms' ) }
						value={ attributes.posts_per_page }
						min={ -1 }
						max={ 100 }
						onChange={ ( value ) => setAttributes( { posts_per_page: value ?? -1 } ) }
						help={ __( ' Determines the number of results to display. Default returns all available courses.', 'lifterlms' ) }
					/>
				</PanelRow>
			</PanelBody>
		</InspectorControls>

		<div { ...blockProps }>
			<Disabled>
				{ memoizedServerSideRender }
			</Disabled>
		</div>

	</>;
};

registerBlockType( blockJson, {
	icon: Icon,
	edit: Edit,
} );
