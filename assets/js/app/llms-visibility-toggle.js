/**
 * Handle Password Visibility Toggle for LifterLMS Forms
 *
 * @package LifterLMS/Scripts
 *
 * @since TBD
 * @version [version]
 */

LLMS.PasswordVisibility = {

	/**
	 * Initialize references and setup event binding
	 *
	 * @since TBD
	 * @return void
	 */
	init: function() {
		this.$toggleButtons = $( '.llms-visibility-toggle button' );

		if ( this.$toggleButtons.length ) {
			this.$toggleButtons.removeClass( 'hide-if-no-js' );
			this.bind();
		}
	},

	/**
	 * Bind DOM events for toggle buttons
	 *
	 * @since TBD
	 * @return void
	 */
	bind: function() {
		var self = this;

		// Remove any previous click events and bind the new click event
		this.$toggleButtons.off( 'click' ).on( 'click', function( event ) {
			event.preventDefault();
			self.toggleVisibility( $( this ) );
		} );
	},

	/**
	 * Toggle visibility of the password fields in the same form section
	 *
	 * All password fields in the section are toggled together and every toggle
	 * button in the section is kept in sync.
	 *
	 * @since TBD
	 * @since [version] Only revert fields revealed by the toggle and sync all toggle buttons in the section.
	 *
	 * @param {Object} $button The jQuery object of the clicked button
	 * @return void
	 */
	toggleVisibility: function( $button ) {
		var $section = $button.closest( '.llms-form-fields' ),
			$visible,
			$masked,
			reveal,
			stateText;

		// Some forms, like the password reset form, don't use a `.llms-form-fields` wrapper.
		if ( ! $section.length ) {
			$section = $button.closest( 'form' );
		}

		$visible = $section.find( 'input.llms-field-input.llms-password-visible' );
		$masked  = $section.find( 'input.llms-field-input[type="password"]' );

		if ( ! $visible.length && ! $masked.length ) {
			return;
		}

		reveal = ! $visible.length;

		if ( reveal ) {
			// Show password.
			$masked.attr( 'type', 'text' ).addClass( 'llms-password-visible' );
		} else {
			// Hide password.
			$visible.attr( 'type', 'password' ).removeClass( 'llms-password-visible' );
		}

		stateText = reveal ? LLMS.l10n.translate( 'Hide Password' ) : LLMS.l10n.translate( 'Show Password' );

		$section.find( '.llms-visibility-toggle button' ).each( function() {
			var $toggle = $( this );
			$toggle.attr( 'data-toggle', reveal ? 0 : 1 );
			$toggle.find( 'i' ).removeClass( 'fa-eye fa-eye-slash' ).addClass( reveal ? 'fa-eye-slash' : 'fa-eye' );
			$toggle.find( '.llms-visibility-toggle-state' ).text( stateText );
		} );
	}

};

// Initialize the Password Visibility module on document ready
jQuery( document ).ready( function( $ ) {
	LLMS.PasswordVisibility.init();
} );
