( function( wp ) {
	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { Fragment, useState, useEffect, useRef, createInterpolateElement } = wp.element;
	const { ToolbarButton, Modal, Button, Flex, FlexItem, Notice, ExternalLink } = wp.components;
	const { BlockControls } = wp.blockEditor;
	const { apiFetch } = wp;

	const supportedMediaBlocks = [
		'core/image',
		'core/video',
		'core/audio',
		'core/file',
	];

	const getUrlAttr = ( blockName ) => {
		switch ( blockName ) {
			case 'core/image':
				return 'url';
			case 'core/audio':
				return 'src';
			case 'core/video':
				return 'src';
			case 'core/file':
				return 'href';
			default:
				return 'url';
		}
	};

	const getMediaTypeLabel = ( blockName ) => {
		switch ( blockName ) {
			case 'core/image':
				return LLMS.l10n.translate( 'image' );
			case 'core/audio':
				return LLMS.l10n.translate( 'audio' );
			case 'core/video':
				return LLMS.l10n.translate( 'video' );
			case 'core/file':
				return LLMS.l10n.translate( 'file' );
			default:
				return LLMS.l10n.translate( 'image' );
		}
	};

	const withProtectImageToolbar = createHigherOrderComponent( ( BlockEdit ) => {
		return ( props ) => {
			const warningText = createInterpolateElement(
				LLMS.l10n.translate(
					'This media is not protected. If you select a product here, the media will be moved to the protected uploads directory and existing links to the media will no longer work. <link>Learn More</link>'
				),
				{
					link: (
						<ExternalLink
							href="https://lifterlms.com/docs/how-protected-media-files-work/?utm_source=LifterLMS%20Plugin&utm_medium=Media&utm_campaign=Backend%20Help%20Page"
						/>
					),
				}
			);

			// We don't have a media ID if "insert from URL" is used.
			if ( ! props.attributes || ! props.attributes.id ) {
				return <BlockEdit { ...props } />;
			}

			if ( ! supportedMediaBlocks.includes( props.name ) ) {
				return <BlockEdit { ...props } />;
			}

			const [ isModalOpen, setModalOpen ] = useState( false );
			const [ isLoaded, setLoaded ] = useState( false );
			const selectRef = useRef( null );

			useEffect( () => {
				if ( isModalOpen && selectRef.current ) {
					jQuery( selectRef.current ).llmsPostsSelect2();
				}
			}, [ isModalOpen ] );

			const handleProtectMedia = () => {
				const selectedIds = jQuery( selectRef.current ).val();
				if ( ! selectedIds || ! selectedIds.length ) {
					setModalOpen( false );
					return;
				}

				apiFetch( {
					path: `/wp/v2/media/${ props.attributes.id }`,
					method: 'POST',
					data: {
						_llms_media_protection_product_ids: selectedIds
					}
				} ).then( ( updatedMedia ) => {
					const urlAttr = getUrlAttr( props.name );
					props.setAttributes( { [ urlAttr ]: updatedMedia.source_url } );
				} ).catch( ( err ) => {
					console.error( 'Error updating media meta:', err );
				} );
				setModalOpen( false );
			};

			useEffect( () => {
				setLoaded( false );
				if ( ! isModalOpen ) {
					return;
				}

				const getTitle = async ( productId ) => {
					for ( const type of [ 'courses', 'memberships' ] ) {
						try {
							const product = await apiFetch( {
								path: `/llms/v1/${ type }/${ productId }?context=edit`,
							} );
							return product.title.raw;
						} catch ( er ) {
							// keep trying
						}
					}
					return '(unknown)'; // couldn't load it
				};

				// Ignore the requests of a modal that was closed before they finished.
				let isCurrent = true;

				// Preselect the current products, saving replaces the whole list.
				apiFetch( {
					path: `/wp/v2/media/${ props.attributes.id }?context=edit`,
				} )
					.then( async ( media ) => {
						const productIds = media._llms_media_protection_product_ids || [];
						const titles = await Promise.all( productIds.map( getTitle ) );
						if ( ! isCurrent ) {
							return;
						}
						const $select = jQuery( selectRef.current );
						productIds.forEach( ( id, index ) => $select.append( new window.Option( titles[ index ], id, true, true ) ) );
						$select.trigger( 'change' );
						setLoaded( true );
					} )
					.catch( ( er ) => {
						console.error( 'Unable to read media meta', er );
					} );

				return () => {
					isCurrent = false;
				};
			}, [ isModalOpen, props.attributes.id ] );

			const mediaTypeLabel = getMediaTypeLabel( props.name );

			return (
				<Fragment>
					<BlockEdit { ...props } />
					<BlockControls group="inline">
						<ToolbarButton
							icon="lock"
							label={ LLMS.l10n.replace( 'Protect %s', { '%s': mediaTypeLabel } ) }
							onClick={ () => setModalOpen( true ) }
						/>
					</BlockControls>

					{ isModalOpen && (
						<Modal
							title={ LLMS.l10n.translate( 'Select Course or Membership' ) }
							onRequestClose={() => setModalOpen(false)}
						>
							<Flex direction="column" gap={4}>
								<FlexItem>
									<label htmlFor="llms-protect-image-select">{ LLMS.l10n.replace( 'Select a Course or Membership to protect this %s:', { '%s': mediaTypeLabel } ) }</label>
								</FlexItem>

								<FlexItem>
									{ ! props.attributes[ getUrlAttr( props.name ) ].includes( 'llms_media_id' ) &&
										<Notice status="warning" isDismissible={false}>
											{ warningText }
										</Notice>
									}

								<select
									id="llms-protect-image-select"
									ref={ selectRef }
									className='llms-block-protect llms-posts-select2'
									multiple
									data-multiple='true'
									data-no-view-button='true'
									data-allow_clear='false'
									data-post-type='course,llms_membership'
									></select>
								</FlexItem>
								<FlexItem>
									<Button
										isPrimary
										disabled={ ! isLoaded }
										onClick={ () => {
											handleProtectMedia();
										} }
									>
										{ LLMS.l10n.replace( 'Protect %s', { '%s': mediaTypeLabel } ) }
									</Button>
								</FlexItem>
							</Flex>
						</Modal>
					)}
				</Fragment>
			);
		};
	}, 'withProtectImageToolbar');

	addFilter(
		'editor.BlockEdit',
		'my-plugin/with-protect-image-toolbar',
		withProtectImageToolbar
	);
})(window.wp);
