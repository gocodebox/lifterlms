<?php
/**
 * Subscriptions Reporting Table
 *
 * @package LifterLMS/Admin/Reporting/Tables/Classes
 *
 * @since 11.0.0
 * @version 11.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * LLMS_Table_Subscriptions class.
 *
 * Displays recurring orders (subscriptions) in an LLMS Admin Table
 * with lifetime revenue totals.
 *
 * @since 11.0.0
 */
class LLMS_Table_Subscriptions extends LLMS_Admin_Table {

	use LLMS_Trait_Order_Bulk_Trash_Table;
	use LLMS_Trait_Order_Admin_Table;

	/**
	 * Object cache group for this table's cached aggregate queries.
	 *
	 * @var string
	 */
	const CACHE_GROUP = 'llms_subscriptions';

	/**
	 * ID of the admin screen the table is displayed on.
	 *
	 * @var string
	 */
	protected $screen_id = 'llms_order_page_llms-subscriptions';

	/**
	 * Currently selected order status filter.
	 *
	 * @var string
	 */
	protected $status_filter = '';

	/**
	 * Currently selected month filter, formatted `YYYYMM`.
	 *
	 * @var string
	 */
	protected $date_filter = '';

	/**
	 * Number of payments made on each order of the current page, keyed by order ID.
	 *
	 * @var int[]
	 */
	private $payments_made = array();

	/**
	 * Unique ID for the Table.
	 *
	 * @var string
	 */
	protected $id = 'subscriptions';

	/**
	 * Is the Table Exportable?
	 *
	 * @var bool
	 */
	protected $is_exportable = true;

	/**
	 * If true, tfoot will add ajax pagination links.
	 *
	 * @var bool
	 */
	protected $is_paginated = true;

	/**
	 * Determine if the table is filterable.
	 *
	 * @var bool
	 */
	protected $is_filterable = true;

	/**
	 * Determine if the table is searchable.
	 *
	 * @var bool
	 */
	protected $is_searchable = true;

	/**
	 * Results sort order.
	 *
	 * @var string
	 */
	protected $order = 'DESC';

	/**
	 * Field results are sorted by.
	 *
	 * @var string
	 */
	protected $orderby = 'date';

	/**
	 * Number of records to display per page.
	 *
	 * @var int
	 */
	protected $per_page = 25;

	/**
	 * Order meta key the current query is sorted by, if any.
	 *
	 * @var string
	 */
	private $sort_meta_key = '';

	/**
	 * Value of the field being filtered by.
	 *
	 * @var string
	 */
	protected $filter = '';

	/**
	 * Field results are filtered by.
	 *
	 * @var string
	 */
	protected $filterby = 'status';

	/**
	 * Retrieve data for a cell.
	 *
	 * @since 11.0.0
	 *
	 * @param string     $key     The column id / key.
	 * @param LLMS_Order $data    Order object.
	 * @param string     $context Optional. Display context [display|export]. Default 'display'.
	 * @return mixed
	 */
	protected function get_data( $key, $data, $context = 'display' ) {

		$value = '';

		switch ( $key ) {

			case 'cb':
				$value = $this->get_checkbox_html( $data, $data->get( 'id' ) );
				break;

			case 'order':
				$order_id = $data->get( 'id' );
				$url      = esc_url( admin_url( 'post.php?post=' . $order_id . '&action=edit' ) );
				$value    = '<a href="' . $url . '">#' . $order_id . '</a>';
				break;

			case 'customer':
				$value = $this->get_customer_html( $data );
				break;

			case 'product':
				$product_id = $data->get( 'product_id' );
				if ( llms_get_post( $product_id ) ) {
					$value = '<a href="' . esc_url( get_edit_post_link( $product_id ) ) . '">' . esc_html( $data->get( 'product_title' ) ) . '</a>';
				} else {
					$value = esc_html__( '[DELETED]', 'lifterlms' ) . ' ' . esc_html( $data->get( 'product_title' ) );
				}
				break;

			case 'status':
				$status = $data->get( 'status' );
				$value  = '<span class="llms-status llms-size--large ' . esc_attr( $status ) . '">' . esc_html( llms_get_order_status_name( $status ) ) . '</span>';
				break;

			case 'plan':
				$frequency = (int) $data->get( 'billing_frequency' );
				$period    = llms_get_time_period_l10n( $data->get( 'billing_period' ), max( 1, $frequency ) );
				$length    = $data->get( 'billing_length' );
				$price     = $data->get_price( 'total' );

				$value = $price . ' / ';
				if ( $frequency > 1 ) {
					$value .= esc_html( $frequency ) . ' ';
				}
				$value .= esc_html( $period );
				if ( $length > 0 ) {
					/* translators: %d: billing length (number of payments) */
					$value .= ' ' . sprintf( __( '(%d payments)', 'lifterlms' ), $length );
				}
				if ( 'display' === $context && $data->get( 'plan_id' ) ) {
					/* translators: %d: access plan ID */
					$value .= '<br><small class="llms-plan-id">' . esc_html( sprintf( __( 'Plan ID: %d', 'lifterlms' ), $data->get( 'plan_id' ) ) ) . '</small>';
				}
				break;

			case 'remaining_payments':
				$remaining = $this->get_remaining_payments( $data );
				if ( false !== $remaining ) {
					$value = sprintf(
						/* translators: %1$s: number of payments remaining, %2$d: total number of payments */
						__( '%1$s of %2$d', 'lifterlms' ),
						'<strong>' . max( 0, (int) $remaining ) . '</strong>',
						$data->get( 'billing_length' )
					);
				} elseif ( in_array( $data->get( 'status' ), array( 'llms-active', 'llms-on-hold', 'llms-failed', 'llms-pending' ), true ) ) {
					$value = esc_html__( 'Until cancelled', 'lifterlms' );
				} else {
					$value = '&ndash;';
				}
				break;

			case 'revenue':
				$grosse = $data->get_revenue( 'grosse' );
				$net    = $data->get_revenue( 'net' );

				if ( $grosse !== $net ) {
					$value = '<del>' . wp_kses( llms_price( $grosse ), LLMS_ALLOWED_HTML_PRICES ) . '</del> ';
				}
				$value .= wp_kses( llms_price( $net ), LLMS_ALLOWED_HTML_PRICES );
				break;

			case 'next_payment':
				$next = $data->get_next_payment_due_date( get_option( 'date_format' ) );
				if ( is_wp_error( $next ) ) {
					$value = '&ndash;';
				} else {
					$value = $next;
				}
				break;

			case 'access':
				$value = esc_html( $data->get_access_expiration_label() );
				break;

			case 'date':
				$value = $data->get_date( 'date', get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
				break;

			default:
				$value = '';
		}

		return $this->filter_get_data( $value, $key, $data );
	}

	/**
	 * Build the customer cell HTML: name linked to the user profile, email as a mailto link.
	 *
	 * @since 11.0.0
	 *
	 * @param LLMS_Order $order Order object.
	 * @return string
	 */
	protected function get_customer_html( $order ) {

		$name = $order->get_customer_name();

		// Link to the customer's user profile (and email) unless the order is
		// anonymized or has no associated WordPress user, mirroring the legacy orders table.
		if ( llms_parse_bool( $order->get( 'anonymized' ) ) || empty( llms_get_student( $order->get( 'user_id' ) ) ) ) {
			return esc_html( $name );
		}

		$edit_user_link = $order->get( 'user_id' ) ? get_edit_user_link( $order->get( 'user_id' ) ) : '';
		$value          = $edit_user_link ? '<a href="' . esc_url( $edit_user_link ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name );
		$email          = $order->get( 'billing_email' );
		if ( $email ) {
			$value .= '<br><a href="' . esc_url( 'mailto:' . $email ) . '"><small>' . esc_html( $email ) . '</small></a>';
		}

		return $value;
	}

	/**
	 * Retrieve data for a cell in an export file.
	 *
	 * @since 11.0.0
	 *
	 * @param string     $key  The column id / key.
	 * @param LLMS_Order $data Order object.
	 * @return mixed
	 */
	public function get_export_data( $key, $data ) {

		switch ( $key ) {

			case 'order':
				return $data->get( 'id' );

			case 'customer':
				return $data->get_customer_name();

			case 'customer_first_name':
				return $data->get( 'billing_first_name' );

			case 'customer_last_name':
				return $data->get( 'billing_last_name' );

			case 'customer_email':
				return $data->get( 'billing_email' );

			case 'billing_address_1':
				return $data->get( 'billing_address_1' );

			case 'billing_address_2':
				return $data->get( 'billing_address_2' );

			case 'billing_city':
				return $data->get( 'billing_city' );

			case 'billing_state':
				return $data->get( 'billing_state' );

			case 'billing_zip':
				return $data->get( 'billing_zip' );

			case 'billing_country':
				return $data->get( 'billing_country' );

			case 'product':
				return $data->get( 'product_title' );

			case 'plan':
				return html_entity_decode( wp_strip_all_tags( $this->get_data( 'plan', $data, 'export' ) ), ENT_QUOTES, get_bloginfo( 'charset' ) );

			case 'plan_id':
				return $data->get( 'plan_id' );

			case 'remaining_payments':
				$remaining = $this->get_remaining_payments( $data );
				return false === $remaining ? '' : $remaining;

			case 'status':
				return llms_get_order_status_name( $data->get( 'status' ) );

			case 'revenue':
				return $data->get_revenue( 'net' );

			case 'next_payment':
				$next = $data->get_next_payment_due_date( 'Y-m-d H:i:s' );
				return is_wp_error( $next ) ? '' : $next;

			case 'access':
				return $data->get_access_expiration_label( 'Y-m-d' );

			case 'date':
				return $data->get_date( 'date', 'Y-m-d H:i:s' );

			case 'billing_frequency':
				return $data->get( 'billing_frequency' );

			case 'billing_period':
				return $data->get( 'billing_period' );

			case 'billing_length':
				return $data->get( 'billing_length' );

			case 'trial_offer':
				return $data->has_trial() ? __( 'Yes', 'lifterlms' ) : __( 'No', 'lifterlms' );

			default:
				return $this->get_data( $key, $data );
		}
	}

	/**
	 * Get the search placeholder text.
	 *
	 * @since 11.0.0
	 *
	 * @return string
	 */
	public function get_table_search_form_placeholder() {
		return apply_filters( 'llms_table_get_' . $this->id . '_search_placeholder', __( 'Search by order number, customer name, or email...', 'lifterlms' ) );
	}

	/**
	 * Get HTML for the filters displayed in the head of the table.
	 *
	 * @since 11.0.0
	 *
	 * @return void
	 */
	public function output_table_filters_html() {
		$statuses = llms_get_order_statuses( 'recurring' );
		$this->output_status_links_html( $statuses );
		$this->output_bulk_actions_html();
		?>
		<div class="llms-table-filters">
			<div class="llms-table-filter-wrap">
				<label class="screen-reader-text" for="<?php echo esc_attr( $this->id ); ?>-status-filter">
					<?php esc_html_e( 'Filter by Status', 'lifterlms' ); ?>
				</label>
				<select autocomplete="off" class="llms-table-filter" id="<?php echo esc_attr( $this->id ); ?>-status-filter" name="status">
					<option value=""><?php esc_html_e( 'All Statuses', 'lifterlms' ); ?></option>
					<?php foreach ( $statuses as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $this->status_filter, $slug ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php $this->output_product_filter_html(); ?>
			<div class="llms-table-filter-wrap">
				<label class="screen-reader-text" for="<?php echo esc_attr( $this->id ); ?>-date-filter">
					<?php esc_html_e( 'Filter by Date', 'lifterlms' ); ?>
				</label>
				<select autocomplete="off" class="llms-table-filter" id="<?php echo esc_attr( $this->id ); ?>-date-filter" name="date">
					<option value=""><?php esc_html_e( 'All Dates', 'lifterlms' ); ?></option>
					<?php
					foreach ( $this->get_available_months() as $month ) :
						$value = sprintf( '%04d%02d', $month->year, $month->month );
						?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $this->date_filter, $value ); ?>>
							<?php echo esc_html( date_i18n( 'F Y', mktime( 0, 0, 0, $month->month, 1, $month->year ) ) ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<?php
	}

	/**
	 * Output links to each status with the number of subscriptions in it.
	 *
	 * Each link selects its status in the status filter, so it combines with the other filters.
	 * Counts cover all subscriptions, like the status links of a WordPress list table.
	 *
	 * @since [version]
	 *
	 * @param string[] $statuses Status labels, keyed by status.
	 * @return void
	 */
	protected function output_status_links_html( $statuses ) {

		$counts = $this->get_status_counts();
		$links  = array(
			'' => array( __( 'All', 'lifterlms' ), array_sum( $counts ) ),
		);
		foreach ( $statuses as $slug => $label ) {
			if ( ! empty( $counts[ $slug ] ) ) {
				$links[ $slug ] = array( $label, $counts[ $slug ] );
			}
		}

		$base_url = admin_url( 'edit.php?post_type=llms_order&page=llms-subscriptions' );
		?>
		<ul class="subsubsub llms-table-status-links">
			<?php foreach ( $links as $slug => $link ) : ?>
				<li>
					<a class="<?php echo $slug === $this->status_filter ? 'current' : ''; ?>" data-status="<?php echo esc_attr( $slug ); ?>" href="<?php echo esc_url( $slug ? add_query_arg( 'status', $slug, $base_url ) : $base_url ); ?>"<?php echo $slug === $this->status_filter ? ' aria-current="page"' : ''; ?>>
						<?php echo esc_html( $link[0] ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( $link[1] ) ); ?>)</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Count subscriptions by status.
	 *
	 * One grouped query over recurring orders, cached until an order or transaction changes.
	 *
	 * @since [version]
	 *
	 * @return int[] Number of subscriptions, keyed by status.
	 */
	protected function get_status_counts() {

		global $wpdb;

		$counts = wp_cache_get( 'status_counts', self::CACHE_GROUP );

		if ( false === $counts ) {
			$rows   = $wpdb->get_results(
				"SELECT p.post_status, COUNT(*) AS total
				 FROM {$wpdb->posts} AS p
				 INNER JOIN {$wpdb->postmeta} AS type ON ( type.post_id = p.ID AND type.meta_key = '_llms_order_type' )
				 WHERE p.post_type = 'llms_order'
				   AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				   AND type.meta_value = 'recurring'
				 GROUP BY p.post_status"
			); // db call ok.
			$counts = array_map( 'absint', wp_list_pluck( $rows, 'total', 'post_status' ) );
			wp_cache_set( 'status_counts', $counts, self::CACHE_GROUP, HOUR_IN_SECONDS );
		}

		return $counts;
	}

	/**
	 * Retrieve the distinct year/month combinations that have subscriptions.
	 *
	 * @since [version]
	 *
	 * @return object[] Array of objects with `year` and `month` properties.
	 */
	private function get_available_months() {

		global $wpdb;

		$months = wp_cache_get( 'months', self::CACHE_GROUP );

		if ( false === $months ) {
			$months = $wpdb->get_results(
				"SELECT DISTINCT YEAR( p.post_date ) AS year, MONTH( p.post_date ) AS month
				 FROM {$wpdb->posts} AS p
				 INNER JOIN {$wpdb->postmeta} AS type ON ( type.post_id = p.ID AND type.meta_key = '_llms_order_type' )
				 WHERE p.post_type = 'llms_order'
				   AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				   AND type.meta_value = 'recurring'
				 ORDER BY year DESC, month DESC"
			); // db call ok.
			wp_cache_set( 'months', $months, self::CACHE_GROUP, HOUR_IN_SECONDS );
		}

		return $months;
	}

	/**
	 * Flush the table's cached aggregate queries.
	 *
	 * Called when an order or transaction is created, updated, or deleted.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public static function clear_cache() {
		wp_cache_delete( 'status_counts', self::CACHE_GROUP );
		wp_cache_delete( 'months', self::CACHE_GROUP );
		wp_cache_delete( 'payments_made', self::CACHE_GROUP );
	}

	/**
	 * Get the number of payments remaining on a subscription with a limited number of payments.
	 *
	 * Matches {@see LLMS_Order::get_remaining_payments()}, but counts the payments of every order
	 * on the page with one query instead of one query per order.
	 *
	 * @since [version]
	 *
	 * @param LLMS_Order $order Order object.
	 * @return int|false Number of remaining payments, or `false` when the plan has no limited number of payments.
	 */
	protected function get_remaining_payments( $order ) {

		$remaining = false;

		if ( $order->has_plan_expiration() ) {

			$order_id = $order->get( 'id' );
			if ( ! isset( $this->payments_made[ $order_id ] ) ) {
				$ids = array_map(
					function ( $row ) {
						return $row->get( 'id' );
					},
					(array) $this->tbody_data
				);
				$ids = array_unique( array_merge( $ids, array( $order_id ) ) );

				// Use the count of all orders when sorting cached it, else count the page's orders at once.
				$made = wp_cache_get( 'payments_made', self::CACHE_GROUP );
				if ( false === $made ) {
					$made = $this->get_payments_made( $ids );
				}

				// Orders without payments are missing from the count, so record them as 0 to count only once.
				$this->payments_made = array_intersect_key( $made, array_flip( $ids ) ) + array_fill_keys( $ids, 0 );
			}

			$remaining = $order->get( 'billing_length' ) - $this->payments_made[ $order_id ];
		}

		/** This filter is documented in includes/models/model.llms.order.php */
		return apply_filters( 'llms_order_remaining_payments', $remaining, $order );
	}

	/**
	 * Count the payments made on orders: succeeded and refunded transactions that aren't trial payments.
	 *
	 * Transactions reference their order with the unindexed `_llms_order_id` meta value, so counting
	 * a few orders scans the same rows as counting all of them. The count of all orders, used for
	 * sorting, is cached until an order or transaction changes.
	 *
	 * @since [version]
	 *
	 * @param int[] $order_ids Optional. Order IDs to count. Default empty, all orders.
	 * @return int[] Number of payments made, keyed by order ID. Orders without payments are omitted.
	 */
	protected function get_payments_made( $order_ids = array() ) {

		global $wpdb;

		if ( ! $order_ids ) {
			$made = wp_cache_get( 'payments_made', self::CACHE_GROUP );
			if ( false !== $made ) {
				return $made;
			}
		}

		$where = '';
		if ( $order_ids ) {
			$where = $wpdb->prepare(
				' AND oid.meta_value IN ( ' . implode( ',', array_fill( 0, count( $order_ids ), '%s' ) ) . ' )',
				array_map( 'strval', array_map( 'absint', $order_ids ) )
			);
		}

		// Excluding trial payments with a subquery is several times faster than joining each transaction's type.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- `$where` is prepared above.
		$rows = $wpdb->get_results(
			"SELECT oid.meta_value AS order_id, COUNT(*) AS total
			 FROM {$wpdb->postmeta} AS oid
			 INNER JOIN {$wpdb->posts} AS txn ON txn.ID = oid.post_id
			 WHERE oid.meta_key = '_llms_order_id'
			   AND txn.post_status IN ( 'llms-txn-succeeded', 'llms-txn-refunded' )
			   AND oid.post_id NOT IN (
				SELECT trial.post_id FROM {$wpdb->postmeta} AS trial
				WHERE trial.meta_key = '_llms_payment_type' AND trial.meta_value = 'trial'
			   ){$where}
			 GROUP BY oid.meta_value"
		); // db call ok; no-cache ok.
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$made = array();
		foreach ( $rows as $row ) {
			$made[ absint( $row->order_id ) ] = absint( $row->total );
		}

		if ( ! $order_ids ) {
			wp_cache_set( 'payments_made', $made, self::CACHE_GROUP, HOUR_IN_SECONDS );
		}

		return $made;
	}

	/**
	 * Subscription data follows the Orders screen capability, not the reporting capability.
	 *
	 * @since 11.0.0
	 *
	 * @return bool
	 */
	public function user_can_access() {
		return llms_current_user_can_manage_orders();
	}

	/**
	 * Execute a query to retrieve results from the table.
	 *
	 * @since 11.0.0
	 *
	 * @param array $args Array of query args.
	 * @return void
	 */
	public function get_results( $args = array() ) {

		if ( ! $this->user_can_access() ) {
			return;
		}

		$this->parse_args( $args );

		$query_args = array(
			'post_type'      => 'llms_order',
			'posts_per_page' => $this->get_per_page(),
			'paged'          => $this->get_current_page(),
			'order'          => $this->get_order(),
			'post_status'    => 'any',
			'meta_query'     => array(
				array(
					'key'   => '_llms_order_type',
					'value' => 'recurring',
				),
			),
		);

		// Map the sortable column to valid WP_Query ordering arguments.
		$this->sort_meta_key = '';
		switch ( $this->get_orderby() ) {
			case 'order':
				$query_args['orderby'] = 'ID';
				break;
			case 'product':
				$this->sort_meta_key = '_llms_product_title';
				break;
			case 'next_payment':
				$this->sort_meta_key = '_llms_date_next_payment';
				break;
			case 'date':
			default:
				$query_args['orderby'] = 'date';
				break;
		}

		// The status, course, month, and search filters all apply together.
		if ( '' !== $this->status_filter ) {
			$query_args['post_status'] = $this->status_filter;
		}

		if ( $this->product_filter ) {
			$query_args['meta_query'][] = array(
				'key'   => '_llms_product_id',
				'value' => $this->product_filter,
			);
		}

		if ( $this->date_filter && preg_match( '/^(\d{4})(\d{2})$/', $this->date_filter, $matches ) ) {
			$query_args['date_query'] = array(
				array(
					'year'  => absint( $matches[1] ),
					'month' => absint( $matches[2] ),
				),
			);
		}

		// Search handling.
		$search = $this->get_search();
		if ( $search ) {
			if ( is_numeric( $search ) ) {
				$query_args['p'] = absint( $search );
			} else {
				$user_ids = $this->search_users( $search );
				if ( ! empty( $user_ids ) ) {
					$query_args['meta_query'][] = array(
						'key'     => '_llms_user_id',
						'value'   => $user_ids,
						'compare' => 'IN',
					);
				} else {
					$this->tbody_data = array();
					return;
				}
			}
		}

		if ( 'remaining_payments' === $this->get_orderby() ) {
			$query_args = $this->sort_by_remaining_payments( $query_args );
		}

		if ( $this->sort_meta_key ) {
			add_filter( 'posts_clauses', array( $this, 'meta_orderby_clauses' ), 10, 2 );
		}

		$query = new WP_Query( $query_args );

		if ( $this->sort_meta_key ) {
			remove_filter( 'posts_clauses', array( $this, 'meta_orderby_clauses' ), 10 );
		}

		if ( isset( $query_args['llms_max_pages'] ) ) {
			$query->max_num_pages = $query_args['llms_max_pages'];
		}

		$this->max_pages    = $query->max_num_pages;
		$this->is_last_page = ( $query->max_num_pages <= $this->get_current_page() );

		$orders = array();
		foreach ( $query->posts as $post ) {
			$order = llms_get_post( $post );
			if ( $order instanceof LLMS_Order ) {
				$orders[] = $order;
			}
		}

		$this->tbody_data    = $orders;
		$this->payments_made = array();
	}

	/**
	 * Order the matching subscriptions by the number of payments they have remaining.
	 *
	 * The remaining payments aren't stored, so they can't be sorted in SQL without joining a
	 * per-order count of every transaction, which takes minutes on large stores. Instead, the IDs
	 * of the matching subscriptions and the payments made on every order are each read with one
	 * query, sorted here, and the query is narrowed to the current page's IDs in that order.
	 *
	 * Subscriptions with a limited number of payments come first. Those that bill until cancelled
	 * or have ended follow, newest first, in either direction.
	 *
	 * @since [version]
	 *
	 * @param array $query_args WP_Query arguments for the current filters.
	 * @return array WP_Query arguments for the current page.
	 */
	private function sort_by_remaining_payments( $query_args ) {

		global $wpdb;

		$ids = get_posts(
			array_merge(
				$query_args,
				array(
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'paged'          => 1,
					'orderby'        => 'ID',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			)
		);

		$lengths = array_map(
			'absint',
			wp_list_pluck(
				$wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_llms_billing_length' AND meta_value > 0" ), // db call ok; no-cache ok.
				'meta_value',
				'post_id'
			)
		);
		$made    = $this->get_payments_made();

		$limited   = array();
		$unlimited = array();
		foreach ( $ids as $id ) {
			if ( empty( $lengths[ $id ] ) ) {
				$unlimited[] = $id;
			} else {
				$limited[ $id ] = $lengths[ $id ] - ( isset( $made[ $id ] ) ? $made[ $id ] : 0 );
			}
		}

		// Stable sort keeps the newest first among equal counts.
		$desc = ( 'ASC' !== strtoupper( $this->get_order() ) );
		uksort(
			$limited,
			function ( $a, $b ) use ( $limited, $desc ) {
				$cmp = $desc ? $limited[ $b ] <=> $limited[ $a ] : $limited[ $a ] <=> $limited[ $b ];
				return $cmp ? $cmp : $b <=> $a;
			}
		);

		$sorted   = array_merge( array_keys( $limited ), $unlimited );
		$per_page = max( 1, (int) $this->get_per_page() );
		$page_ids = array_slice( $sorted, ( $this->get_current_page() - 1 ) * $per_page, $per_page );

		return array(
			'post_type'      => 'llms_order',
			'post_status'    => 'any',
			'post__in'       => $page_ids ? $page_ids : array( 0 ),
			'orderby'        => 'post__in',
			'posts_per_page' => $per_page,
			'no_found_rows'  => true,
			'llms_max_pages' => (int) ceil( count( $sorted ) / $per_page ),
		);
	}

	/**
	 * Sort by an order meta value without excluding orders that lack it.
	 *
	 * A top-level `meta_key` would INNER JOIN postmeta and drop cancelled, expired,
	 * or ended subscriptions that have no next payment date. A LEFT JOIN keeps them
	 * and sorts them after the rows that have a value, in either direction.
	 *
	 * @since 11.0.0
	 *
	 * @param array    $clauses Array of SQL clauses.
	 * @param WP_Query $query   The WP_Query instance.
	 * @return array
	 */
	public function meta_orderby_clauses( $clauses, $query ) {

		global $wpdb;

		$order = ( 'ASC' === strtoupper( $this->get_order() ) ) ? 'ASC' : 'DESC';

		$clauses['join']   .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->postmeta} AS llms_sort ON ( {$wpdb->posts}.ID = llms_sort.post_id AND llms_sort.meta_key = %s )",
			$this->sort_meta_key
		);
		$clauses['orderby'] = "( llms_sort.meta_value IS NULL OR llms_sort.meta_value = '' ) ASC, llms_sort.meta_value {$order}, {$wpdb->posts}.ID {$order}";

		return $clauses;
	}

	/**
	 * Search users by name or email.
	 *
	 * @since 11.0.0
	 *
	 * @param string $term Search term.
	 * @return int[] Array of matching user IDs.
	 */
	private function search_users( $term ) {

		$user_query = new WP_User_Query(
			array(
				'search'         => '*' . esc_attr( $term ) . '*',
				'search_columns' => array( 'user_login', 'user_email', 'user_nicename', 'display_name' ),
				'fields'         => 'ID',
			)
		);

		$user_query2 = new WP_User_Query(
			array(
				'fields'     => 'ID',
				'meta_query' => array(
					'relation' => 'OR',
					array(
						'key'     => 'first_name',
						'value'   => $term,
						'compare' => 'LIKE',
					),
					array(
						'key'     => 'last_name',
						'value'   => $term,
						'compare' => 'LIKE',
					),
				),
			)
		);

		return wp_parse_id_list(
			array_merge(
				(array) $user_query->get_results(),
				(array) $user_query2->get_results()
			)
		);
	}

	/**
	 * Parse arguments passed to get_results().
	 *
	 * @since 11.0.0
	 *
	 * @param array $args Array of arguments.
	 * @return void
	 */
	protected function parse_args( $args = array() ) {

		if ( ! $args ) {
			$args = $this->get_args();
		}

		$args = $this->clean_args( $args );

		if ( isset( $args['page'] ) ) {
			$this->current_page = absint( $args['page'] );
		}

		$this->order    = isset( $args['order'] ) ? $args['order'] : $this->get_order();
		$this->orderby  = isset( $args['orderby'] ) ? $args['orderby'] : $this->get_orderby();
		$this->per_page = isset( $args['per_page'] ) ? $args['per_page'] : $this->get_per_page();

		if ( $this->is_filterable ) {
			$this->filterby = isset( $args['filterby'] ) ? $args['filterby'] : $this->get_filterby();
			$this->filter   = isset( $args['filter'] ) ? $args['filter'] : $this->get_filter();
		}

		if ( isset( $args['status'] ) ) {
			$this->status_filter = sanitize_text_field( $args['status'] );
		} elseif ( 'status' === $this->filterby ) {
			// Arguments saved before the filters had their own names.
			$this->status_filter = sanitize_text_field( $this->filter );
		}

		if ( isset( $args['product'] ) ) {
			$this->product_filter = absint( $args['product'] );
		}

		if ( isset( $args['date'] ) ) {
			$this->date_filter = preg_replace( '/[^0-9]/', '', $args['date'] );
		}

		if ( isset( $args['search'] ) ) {
			$this->search = $args['search'];
		}
	}

	/**
	 * Define the structure of arguments used to pass to the get_results method.
	 *
	 * @since 11.0.0
	 *
	 * @return array
	 */
	public function set_args() {
		return array(
			'per_page' => apply_filters( 'llms_table_' . $this->id . '_per_page', $this->per_page ),
			'status'   => $this->status_filter,
			'product'  => $this->product_filter,
			'date'     => $this->date_filter,
		);
	}

	/**
	 * Define the structure of the table.
	 *
	 * @since 11.0.0
	 *
	 * @return array
	 */
	protected function set_columns() {
		return $this->get_bulk_trash_columns() + array(
			'order'               => array(
				'exportable' => true,
				'sortable'   => true,
				'title'      => __( 'Order', 'lifterlms' ),
			),
			'customer'            => array(
				'exportable' => true,
				'sortable'   => false,
				'title'      => __( 'Customer', 'lifterlms' ),
			),
			'customer_first_name' => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'First Name', 'lifterlms' ),
			),
			'customer_last_name'  => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Last Name', 'lifterlms' ),
			),
			'customer_email'      => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Email', 'lifterlms' ),
			),
			'product'             => array(
				'exportable' => true,
				'sortable'   => true,
				'title'      => __( 'Product', 'lifterlms' ),
			),
			'status'              => array(
				'exportable' => true,
				'sortable'   => false,
				'title'      => __( 'Status', 'lifterlms' ),
			),
			'plan'                => array(
				'exportable' => true,
				'sortable'   => false,
				'title'      => __( 'Plan', 'lifterlms' ),
			),
			'plan_id'             => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Plan ID', 'lifterlms' ),
			),
			'remaining_payments'  => array(
				'exportable' => true,
				'sortable'   => true,
				'title'      => __( 'Remaining Payments', 'lifterlms' ),
			),
			'revenue'             => array(
				'exportable' => true,
				'sortable'   => false,
				'title'      => __( 'Revenue', 'lifterlms' ),
			),
			'next_payment'        => array(
				'exportable' => true,
				'sortable'   => true,
				'title'      => __( 'Next Payment', 'lifterlms' ),
			),
			'access'              => array(
				'exportable' => true,
				'sortable'   => false,
				'title'      => __( 'Access', 'lifterlms' ),
			),
			'date'                => array(
				'exportable' => true,
				'sortable'   => true,
				'title'      => __( 'Date', 'lifterlms' ),
			),
			'billing_frequency'   => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Billing Frequency', 'lifterlms' ),
			),
			'billing_period'      => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Billing Period', 'lifterlms' ),
			),
			'billing_length'      => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Billing Length', 'lifterlms' ),
			),
			'trial_offer'         => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Has Trial', 'lifterlms' ),
			),
			'billing_address_1'   => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Billing Address 1', 'lifterlms' ),
			),
			'billing_address_2'   => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Billing Address 2', 'lifterlms' ),
			),
			'billing_city'        => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Billing City', 'lifterlms' ),
			),
			'billing_state'       => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Billing State', 'lifterlms' ),
			),
			'billing_zip'         => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Billing Zip', 'lifterlms' ),
			),
			'billing_country'     => array(
				'exportable'  => true,
				'export_only' => true,
				'title'       => __( 'Billing Country', 'lifterlms' ),
			),
		);
	}

	/**
	 * Set the table's title.
	 *
	 * @since 11.0.0
	 *
	 * @return string
	 */
	protected function set_title() {
		return __( 'Subscriptions', 'lifterlms' );
	}
}
