<?php
/**
 * LifterLMS Order Admin Table trait.
 *
 * @package LifterLMS/Traits
 *
 * @since [version]
 * @version [version]
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared behavior of the Orders & Transactions and Subscriptions tables.
 *
 * Adds a course and membership filter, and connects the table to the WordPress
 * Screen Options of its admin page: the columns a user hides there and the number
 * of items per page they choose.
 *
 * The using class sets `$screen_id` to the ID of its admin screen and applies
 * `$product_filter` to its own query.
 *
 * This trait should only be used by classes that extend from the {@see LLMS_Admin_Table} class.
 *
 * @since [version]
 */
trait LLMS_Trait_Order_Admin_Table {

	/**
	 * Currently selected course or membership ID filter.
	 *
	 * @var int
	 */
	protected $product_filter = 0;

	/**
	 * Column IDs the current user hid through Screen Options, loaded on first use.
	 *
	 * @var string[]|null
	 */
	private $hidden_columns = null;

	/**
	 * Use the current user's Screen Options "Number of items per page".
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	protected function register_hooks() {
		$per_page = absint( get_user_option( $this->get_per_page_option() ) );
		if ( $per_page ) {
			$this->per_page = min( $per_page, 999 );
		}
	}

	/**
	 * Get the user option that stores the number of items per page.
	 *
	 * @since [version]
	 *
	 * @return string
	 */
	public function get_per_page_option() {
		return 'llms_' . $this->id . '_per_page';
	}

	/**
	 * Get the columns listed in Screen Options, keyed by column ID.
	 *
	 * The select and ID columns are always shown, so they're left out.
	 *
	 * @since [version]
	 *
	 * @return string[]
	 */
	public function get_screen_columns() {

		$columns = array();
		foreach ( $this->get_columns() as $id => $data ) {
			if ( in_array( $id, array( 'cb', $this->get_primary_column() ), true ) ) {
				continue;
			}
			$columns[ $id ] = is_array( $data ) ? $data['title'] : $data;
		}

		return $columns;
	}

	/**
	 * Get the ID of the column that identifies each row and can't be hidden.
	 *
	 * @since [version]
	 *
	 * @return string
	 */
	protected function get_primary_column() {
		return 'order';
	}

	/**
	 * Whether the current user hid a column through Screen Options.
	 *
	 * Reads the same user option WordPress saves the Screen Options column checkboxes to,
	 * so it also works for the table's AJAX requests, which have no current screen.
	 *
	 * @since [version]
	 *
	 * @param string $id Column ID.
	 * @return bool
	 */
	protected function is_column_hidden( $id ) {

		if ( null === $this->hidden_columns ) {
			$hidden               = get_user_option( 'manage' . $this->screen_id . 'columnshidden' );
			$this->hidden_columns = is_array( $hidden ) ? $hidden : array();
		}

		return in_array( $id, $this->hidden_columns, true );
	}

	/**
	 * Add the classes WordPress Screen Options uses to show and hide a column.
	 *
	 * @since [version]
	 *
	 * @param string $id Column ID.
	 * @return string
	 */
	protected function get_column_classes( $id ) {
		return $id . ' column-' . $id . ( $this->is_column_hidden( $id ) ? ' hidden' : '' );
	}

	/**
	 * Mark header cells the way WordPress Screen Options finds the hidden columns to save.
	 *
	 * @since [version]
	 *
	 * @param string $id Column ID.
	 * @return string[]
	 */
	protected function get_column_header_attributes( $id ) {
		return array(
			'class' => 'manage-column ' . $this->get_column_classes( $id ),
			'id'    => $id,
		);
	}

	/**
	 * Output the course and membership filter dropdown.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	protected function output_product_filter_html() {

		$groups = array(
			'course'          => __( 'Courses', 'lifterlms' ),
			'llms_membership' => __( 'Memberships', 'lifterlms' ),
		);

		$products = get_posts(
			array(
				'post_type'              => array_keys( $groups ),
				'post_status'            => array( 'publish', 'future', 'pending', 'draft', 'private' ),
				'posts_per_page'         => -1,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		?>
		<div class="llms-table-filter-wrap">
			<label class="screen-reader-text" for="<?php echo esc_attr( $this->id ); ?>-product-filter">
				<?php esc_html_e( 'Filter by Course or Membership', 'lifterlms' ); ?>
			</label>
			<select autocomplete="off" class="llms-table-filter" id="<?php echo esc_attr( $this->id ); ?>-product-filter" name="product">
				<option value=""><?php esc_html_e( 'All Courses & Memberships', 'lifterlms' ); ?></option>
				<?php foreach ( $groups as $post_type => $label ) : ?>
					<?php $group = wp_list_filter( $products, array( 'post_type' => $post_type ) ); ?>
					<?php if ( $group ) : ?>
						<optgroup label="<?php echo esc_attr( $label ); ?>">
							<?php foreach ( $group as $product ) : ?>
								<option value="<?php echo esc_attr( $product->ID ); ?>" <?php selected( $this->product_filter, $product->ID ); ?>>
									<?php echo esc_html( $product->post_title ); ?>
								</option>
							<?php endforeach; ?>
						</optgroup>
					<?php endif; ?>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}
}
