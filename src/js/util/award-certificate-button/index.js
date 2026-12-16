// WP Deps.
import { __ } from '@wordpress/i18n';
import { Button, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';

// LLMS Deps.
import { PostSearchControl, UserSearchControl } from '@lifterlms/components';

// Internal Deps.
import createAward from './create';
import getMessage from './message';
import { getRedirectUrl, getScratchUrl } from './urls';

/**
 * Button and modal interface for creating a draft certificate from a specified template for a specific student.
 *
 * @since 6.0.0
 *
 * @param {Object}  params                Component configuration object.
 * @param {string}  params.modalTitle     Title of the modal.
 * @param {string}  params.buttonLabel    Text of the button.
 * @param {boolean} params.isDisabled     Whether or not the button is disabled.
 * @param {boolean} params.enableScratch  When `true`, displays a "Start from Scratch" button that links to the awarded certificate editor page.
 * @param {boolean} params.selectStudent  When `true`, displays a searchable select element to allow user selection of the user.
 * @param {boolean} params.selectTemplate When `true`, displays a searchable select element to allow user selection of the template.
 * @param {?number} params.studentId      WP_User ID of the student to award the certificate to.
 * @param {?number} params.templateId     WP_Post ID of the certificate template post to create the certificate from.
 * @return {WPElement} The component.
 */
export default function( {
	modalTitle = __( 'Award a New Certificate', 'lifterlms' ),
	buttonLabel = __( 'Award', 'lifterlms' ),
	isDisabled = false,
	enableScratch = true,
	selectStudent = true,
	selectTemplate = true,
	studentId = null,
	templateId = null,
} ) {
	const [ isOpen, setIsOpen ] = useState( false ),
		[ isBusy, setIsBusy ] = useState( false ),
		[ currStudentId, setStudentId ] = useState( studentId ),
		[ currTemplateId, setTemplateId ] = useState( templateId ),
		closeModal = () => setIsOpen( false ),
		openModal = () => setIsOpen( true ),
		isReady = currStudentId && currTemplateId,
		onClick = () => {
			setIsBusy( true );
			createAward( currStudentId, currTemplateId ).then( ( { id } ) => {
				window.location = getRedirectUrl( id );
			} );
		};

	return (
		<>
			{ isOpen && (
				<Modal
					title={ modalTitle }
					style={ { maxWidth: '420px' } }
					onRequestClose={ closeModal }
				>

					<p>{ getMessage( selectStudent, selectTemplate ) }</p>

					{ selectStudent && (
						<UserSearchControl
							isClearable
							menuPortalTarget={ document.body }
							menuPosition="fixed"
							label={ __( 'Award to', 'lifterlms' ) }
							selectedValue={ studentId ? [ studentId ] : [] }
							onUpdate={ ( obj ) => {
								const id = obj?.id || null;
								setStudentId( id );
							} }
						/>
					) }

					{ selectTemplate && (
						<PostSearchControl
							isClearable
							menuPortalTarget={ document.body }
							menuPosition="fixed"
							postType="llms_certificate"
							label={ __( 'Template', 'lifterlms' ) }
							placeholder={ __( 'Search for a certificate template…', 'lifterlms' ) }
							selectedValue={ templateId ? [ templateId ] : [] }
							onUpdate={ ( obj ) => {
								const id = obj?.id || null;
								setTemplateId( id );
							} }
						/>
					) }

					<div style={ { textAlign: 'right', padding: '24px 32px 0', margin: '24px -32px 0', borderTop: '1px solid #ddd' } }>

						<Button style={ { marginRight: '5px' } } disabled={ ! isReady } isBusy={ isBusy } variant="primary" onClick={ onClick }>
							{ __( 'Create Draft' ) }
						</Button>

						{ enableScratch && (
							<Button style={ { marginRight: '5px' } } variant="secondary" href={ getScratchUrl( currStudentId ) }>
								{ __( 'Start from Scratch', 'lifterlms' ) }
							</Button>
						) }

						<Button variant="tertiary" onClick={ closeModal }>
							{ __( 'Cancel', 'lifterlms' ) }
						</Button>
					</div>
				</Modal>
			) }
			<Button
				disabled={ isDisabled }
				variant="secondary"
				onClick={ openModal }
			>
				{ buttonLabel }
			</Button>
		</>
	);
}
