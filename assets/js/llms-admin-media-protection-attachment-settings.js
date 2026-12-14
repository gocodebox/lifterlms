( function() {
	if ( 'undefined' === typeof wp || 'undefined' === typeof wp.media || 'undefined' === typeof wp.media.view || 'undefined' === typeof wp.media.view.Attachment || 'undefined' === typeof wp.media.view.Attachment.Details ) {
		return;
	}

	var originalCompat = wp.media.view.AttachmentCompat;
	wp.media.view.AttachmentCompat = originalCompat.extend( {
		initialize: function() {
			// Call the parent initialize.
			originalCompat.prototype.initialize.apply( this, arguments );

			// Bind to the render event.
			this.on( 'compatRendered', this.initializeLifterlmsSelect2 );

			// Saving the fields returns the attachment with its new URL and field markup, which WordPress doesn't display.
			this.listenTo( this.model, 'change:url', this.refreshAttachmentUrl );
			this.listenTo( this.model, 'change:compat', this.refreshProtectionField );
		},

		render: function() {
			// Call the parent render
			originalCompat.prototype.render.apply(this, arguments);

			// Trigger our custom event after render.
			// TODO: Check if we need the defer.
			_.defer(() => {
				this.trigger( 'compatRendered' );
			});

			return this;
		},

		initializeLifterlmsSelect2: function() {
			const $select = jQuery( '.media-modal .llms-posts-select2' );
			if ( $select.length && ! $select.data( 'select2' )) {
				$select.llmsPostsSelect2();
				this.listSelectedProducts( $select );
			}
		},

		/**
		 * Submit the selected products as a comma separated list.
		 *
		 * WordPress keeps only the last value of a `name[]` field when it saves the attachment fields.
		 */
		listSelectedProducts: function( $select ) {
			const $list = jQuery( '<input type="hidden">' )
				.attr( 'name', $select.attr( 'name' ).replace( /\[\]$/, '' ) )
				.val( ( $select.val() || [] ).join( ',' ) );

			// This runs before WordPress saves, because its handler is delegated to a parent of the select.
			$select.removeAttr( 'name' ).after( $list ).on( 'change', () => $list.val( ( $select.val() || [] ).join( ',' ) ) );
		},

		/**
		 * Show the protection status or error returned by saving the protection field.
		 */
		refreshProtectionField: function() {
			if ( this.$( '.llms-posts-select2' ).length ) {
				this.render();
			}
		},

		/**
		 * Show the protected URL once the file is protected.
		 *
		 * The media library's attachment details screen doesn't re-render the File URL field
		 * and download link when the URL changes, so update them here.
		 */
		refreshAttachmentUrl: function() {
			const url = this.model.get( 'url' );

			this.$el.closest( '.media-modal' ).find( '.attachment-details-copy-link' ).val( url );
			this.$el.closest( '.media-modal' ).find( '.attachment-info .actions a[download]' ).attr( 'href', url );
		}
	} );
} )();
