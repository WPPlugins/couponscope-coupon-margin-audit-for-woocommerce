<?php
/**
 * WooCommerce administration screen.
 *
 * @package CouponScope
 */

namespace CouponScope;

defined( 'ABSPATH' ) || exit;

/** Store management tools for authorized coupon editors. */
final class Admin {
	/**
	 * Register the WordPress hooks used by this component.
	 */
	public static function register() {
		add_action( 'wp_ajax_couponscope_find_products', array( self::class, 'find_products' ) );

		// Remove only this SDK instance's automatic stylesheet. Other products and explicit notices keep theirs.
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) {
				if ( false !== strpos( $hook, '_page_' . COUPONSCOPE_SLUG ) ) {
					return;
				}
				$sdk = couponscope_fs();
				remove_action( 'admin_enqueue_scripts', array( $sdk, '_enqueue_common_css' ) );

				// The SDK also enqueues this when building the WooCommerce submenu, before this hook.
				// Leave shared CSS alone when another product is loaded. Notices can enqueue it later.
				if ( is_callable( array( $sdk, '_get_all_instances' ) ) && array( $sdk ) === array_values( $sdk::_get_all_instances() ) ) {
					wp_dequeue_style( 'fs_common' );
				}
			},
			1
		);

		add_action(
			'admin_menu',
			static function () {
				$hook = add_submenu_page( 'woocommerce', 'CouponScope', 'CouponScope', 'manage_woocommerce', COUPONSCOPE_SLUG, array( self::class, 'page' ) );
				if ( ! $hook ) {
					return;
				}
				add_action(
					'load-' . $hook,
					static function () {
						add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ), 30 );
					}
				);
			},
			55
		);
	}

	/**
	 * Enqueue the audit form assets on the CouponScope screen.
	 */
	public static function assets() {
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'couponscope-admin', COUPONSCOPE_URL . 'assets/admin.css', array(), COUPONSCOPE_VERSION );
		wp_enqueue_script( 'couponscope-admin', COUPONSCOPE_URL . 'assets/admin.js', array( 'wc-enhanced-select' ), COUPONSCOPE_VERSION, true );
		if ( current_user_can( 'manage_woocommerce' ) && current_user_can( 'edit_shop_coupons' ) ) {
			wp_localize_script(
				'couponscope-admin',
				'couponScopePicker',
				array(
					'nonce'    => wp_create_nonce( 'couponscope_find_products' ),
					'products' => self::choices( '' ),
					'empty'    => __( 'No priced products to show yet. Search by name or SKU, or publish a product with a price.', 'couponscope-coupon-margin-audit-for-woocommerce' ),
					'noMatch'  => __( 'No matching products. Try another name or SKU.', 'couponscope-coupon-margin-audit-for-woocommerce' ),
				)
			);
		}
	}

	/** Search the WooCommerce catalog for authorized coupon editors. */
	public static function find_products() {
		check_ajax_referer( 'couponscope_find_products', 'security' );
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_shop_coupons' ) ) {
			wp_send_json_error( null, 403 );
		}
		$term = isset( $_GET['term'] ) && is_string( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
		wp_send_json( self::choices( $term ) );
	}

	/**
	 * Offer only readable products the audit can price.
	 *
	 * @param string $term Product name or SKU. Blank lists recent items.
	 */
	private static function choices( $term ) {
		$ids = '' === $term ? get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => 'publish',
				'posts_per_page' => 60,
				'fields'         => 'ids',
				'orderby'        => array( 'date' => 'DESC', 'ID' => 'DESC' ),
			)
		) : \WC_Data_Store::load( 'product' )->search_products( $term, '', true, false, 60 );

		$choices = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! wc_products_array_filter_readable( $product ) || 'publish' !== $product->get_status()
				|| ! $product->is_type( array( 'simple', 'variation' ) ) || '' === $product->get_price() ) {
				continue;
			}
			if ( $product->is_type( 'variation' ) ) {
				$parent = $product->get_parent_id();
				if ( ! $parent || 'publish' !== get_post_status( $parent ) || ! current_user_can( 'read_product', $parent ) ) {
					continue;
				}
			}
			$choices[] = array(
				'id'   => (string) $id,
				'text' => wp_specialchars_decode( wp_strip_all_tags( $product->get_formatted_name() ), ENT_QUOTES ),
			);
			if ( 20 === count( $choices ) ) {
				break;
			}
		}
		return $choices;
	}

	/**
	 * Format a price or a missing value.
	 *
	 * @param float|null $amount Amount in store currency.
	 * @return string
	 */
	public static function money( $amount ) {
		return null === $amount ? '—' : wc_price( $amount );
	}

	/**
	 * Format a percentage or a missing value.
	 *
	 * @param float|null $amount Percentage points.
	 * @return string
	 */
	public static function percent( $amount ) {
		return null === $amount ? '—' : number_format_i18n( $amount, 1 ) . '%';
	}

	/**
	 * Render a previously validated sample item or an empty row.
	 *
	 * @param array $row Product ID, quantity and optional unit cost.
	 */
	private static function row( $row ) {
		$product = $row['id'] ? wc_get_product( $row['id'] ) : false;
		?>
		<div class="cs-row">
			<div class="cs-product">
				<span><?php esc_html_e( 'Product or variation', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></span>
				<select class="cs-picker" name="cs_items[]" data-placeholder="<?php esc_attr_e( 'Search by name or SKU, or choose a product…', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?>" required>
					<option value=""></option>
					<?php if ( $product ) : ?>
						<option selected value="<?php echo esc_attr( $product->get_id() ); ?>"><?php echo esc_html( $product->get_formatted_name() ); ?></option>
					<?php endif; ?>
				</select>
			</div>
			<label><?php esc_html_e( 'Quantity', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?>
				<input type="number" name="cs_qty[]" required min="1" max="999" value="<?php echo esc_attr( $row['qty'] ); ?>">
			</label>
			<label><?php esc_html_e( 'Unit cost (optional)', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?>
				<input type="number" name="cs_cost[]" min="0" step="any" placeholder="<?php esc_attr_e( 'Use store cost', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?>" value="<?php echo esc_attr( $row['cost'] ); ?>">
			</label>
			<button type="button" class="button cs-remove" aria-label="<?php esc_attr_e( 'Remove product', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?>">×</button>
		</div>
		<?php
	}

	/**
	 * Validate the form before redisplaying product names or dispatching a store action.
	 *
	 * @return array|\WP_Error|null Action, rows and codes, an error or no submission.
	 */
	private static function submitted_cart() {
		if ( ! isset( $_POST['cs_action'] ) ) {
			return null;
		}
		check_admin_referer( 'couponscope_audit' );
		$action = is_string( $_POST['cs_action'] ) ? sanitize_key( wp_unslash( $_POST['cs_action'] ) ) : '';
		if ( 'stop' === $action ) {
			return array( $action, array(), array() );
		}
		$invalid = new \WP_Error( 'couponscope_cart', __( 'Check your products, quantities, costs and coupon codes.', 'couponscope-coupon-margin-audit-for-woocommerce' ) );
		foreach ( array( 'cs_items', 'cs_qty', 'cs_cost' ) as $field ) {
			if ( ! isset( $_POST[ $field ] ) ) {
				continue;
			}
			if ( ! is_array( $_POST[ $field ] ) || count( $_POST[ $field ] ) > 20 ) {
				return $invalid;
			}
			$count = count( $_POST[ $field ] );
			for ( $key = 0; $key < $count; $key++ ) {
				if ( ! isset( $_POST[ $field ][ $key ] ) || ! is_scalar( $_POST[ $field ][ $key ] ) ) {
					return $invalid;
				}
			}
		}
		if ( isset( $_POST['cs_codes'] ) && ! is_string( $_POST['cs_codes'] ) ) {
			return $invalid;
		}

		$ids   = isset( $_POST['cs_items'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['cs_items'] ) ) : array();
		$qty   = isset( $_POST['cs_qty'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['cs_qty'] ) ) : array();
		$costs = isset( $_POST['cs_cost'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['cs_cost'] ) ) : array();
		if ( $ids && ( count( $ids ) !== count( $qty ) || ( $costs && count( $ids ) !== count( $costs ) ) ) ) {
			return $invalid;
		}
		$rows = array();
		foreach ( $ids as $i => $input ) {
			// The coupon pager works even before the first product is selected.
			if ( '' === $input && preg_match( '/^[1-9][0-9]{0,7}$/D', $action ) ) {
				continue;
			}
			$id = filter_var( $input, FILTER_VALIDATE_INT );
			if ( ! $id || $id < 1 ) {
				return $invalid;
			}
			$product = wc_get_product( $id );
			if ( ! wc_products_array_filter_readable( $product ) || 'publish' !== $product->get_status() ) {
				return $invalid;
			}
			if ( $product->is_type( 'variation' ) ) {
				$parent = $product->get_parent_id();
				if ( ! $parent || 'publish' !== get_post_status( $parent ) || ! current_user_can( 'read_product', $parent ) ) {
					return $invalid;
				}
			}
			$rows[] = array(
				'id'   => $id,
				'qty'  => $qty[ $i ],
				'cost' => $costs[ $i ] ?? '',
			);
		}
		$raw   = isset( $_POST['cs_codes'] ) ? sanitize_text_field( wp_unslash( $_POST['cs_codes'] ) ) : '';
		$codes = array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ), 'strlen' ) );
		return array( $action, $rows, $codes );
	}

	/**
	 * Handle authorized audit submissions and render the store tools.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_shop_coupons' ) ) {
			wp_die( esc_html__( 'You need store management and coupon editing permissions.', 'couponscope-coupon-margin-audit-for-woocommerce' ) );
		}
		$blank  = array(
			'id'   => 0,
			'qty'  => 1,
			'cost' => '',
		);
		$rows   = array();
		$codes  = array();
		$result = null;
		$index  = 1;
		$cart   = self::submitted_cart();
		if ( null !== $cart ) {
			if ( is_wp_error( $cart ) ) {
				$result = $cart;
			} else {
				list( $action, $rows, $codes ) = $cart;
				if ( 'audit' === $action ) {
					$result = Audit::run( $rows, $codes );
				} elseif ( preg_match( '/^[1-9][0-9]{0,7}$/D', $action ) ) {
					$index = (int) $action;
				} elseif ( in_array( $action, array( 'stop', 'pairs', 'watch' ), true ) ) {
					do_action( 'couponscope_form_action', $action, $rows, $codes );
				} else {
					$result = new \WP_Error( 'couponscope_action', __( 'Choose a valid action.', 'couponscope-coupon-margin-audit-for-woocommerce' ) );
				}
			}
		}
		$show_upgrade = current_user_can( 'activate_plugins' ) && ! couponscope_fs()->is_premium() && ! couponscope_fs()->can_use_premium_code();
		?>
		<hr class="wp-header-end">
		<div class="wrap couponscope">
			<header class="cs-header">
				<span class="cs-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 5h18v5a2 2 0 0 0 0 4v5H3v-5a2 2 0 0 0 0-4Z M9 15l6-6 M9 9h.1 M15 15h.1"/></svg></span>
				<div>
					<h1>CouponScope</h1>
					<p><?php esc_html_e( 'Coupon & Margin Audit for WooCommerce', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
				</div>
			</header>
			<form method="post">
				<?php wp_nonce_field( 'couponscope_audit' ); ?>
				<div class="cs-intro">
					<h2><?php esc_html_e( 'Will your discount still leave a profit?', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'CouponScope lets you try coupons on a sample cart. See what the customer saves, how much you keep after product costs and which items sell at a loss.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
				</div>
				<?php
				if ( is_wp_error( $result ) ) {
					echo '<div role="alert" class="cs-alert">' . esc_html( $result->get_error_message() ) . '</div>';
				} elseif ( $result ) {
					self::report( $result );
				}
				?>
				<section>
					<h2><span class="cs-step">1</span><?php esc_html_e( 'Choose products', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Select the items a customer might buy. This won’t place an order, use up a coupon or change your prices.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
					<p class="cs-alert cs-missing" role="alert" hidden><?php esc_html_e( 'Choose a product in each row or remove the empty row before running your audit.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
					<div id="cs-lines">
						<?php
						foreach ( $rows ? $rows : array( $blank ) as $row ) {
							self::row( $row ); }
						?>
					</div>
					<template id="cs-template"><?php self::row( $blank ); ?></template>
					<button type="button" class="button" id="cs-add"><?php esc_html_e( '+ Add another product', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></button>
					<p><?php esc_html_e( 'For profit and margin, enter what you paid per unit before tax. Leave it blank to use the cost saved in WooCommerce.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
				</section>
				<section>
					<h2><span class="cs-step">2</span><?php esc_html_e( 'Try a discount', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Pick a coupon below or type a code. Leave it blank to check your margin at the current price.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
					<label><?php esc_html_e( 'Coupon codes (optional)', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?>
						<input type="text" id="cs-codes" name="cs_codes" placeholder="<?php esc_attr_e( 'Separate multiple codes with commas', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?>" value="<?php echo esc_attr( implode( ', ', $codes ) ); ?>">
					</label>
					<?php self::coupons( $index, isset( $action ) && is_numeric( $action ) ); ?>
					<div class="cs-controls">
						<button class="button button-primary" name="cs_action" value="audit"><?php esc_html_e( 'Run audit', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></button>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . COUPONSCOPE_SLUG ) ); ?>"><?php esc_html_e( 'Reset', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></a>
						<p><?php esc_html_e( 'See savings, net sales, profit and margin before tax. Shipping and checkout rules can change the final price.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
					</div>
				</section>
				<?php
				do_action( 'couponscope_after_cart' );
				?>
				<?php if ( $show_upgrade ) : ?>
					<aside class="cs-pro">
						<div>
							<h2><span>Pro</span><?php esc_html_e( 'Catch costly coupon combinations', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></h2>
							<p><?php esc_html_e( 'Choose 2–10 codes and compare every pair on this cart. Save one cart for daily or weekly checks and review the last 30 results.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
							<p><?php esc_html_e( 'Set a minimum margin and get an email at the store admin address when a pair falls below it or net sales reach zero.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
						</div>
						<a class="button" href="<?php echo esc_url( couponscope_fs()->get_upgrade_url() ); ?>"><?php esc_html_e( 'View Pro plans', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></a>
					</aside>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Display totals and line items for a successful audit.
	 *
	 * @param array $data Audit results.
	 */
	private static function report( $data ) {
		$metrics = array(
			__( 'Coupon savings', 'couponscope-coupon-margin-audit-for-woocommerce' ) => self::money( $data['saved'] ),
			__( 'Net sales', 'couponscope-coupon-margin-audit-for-woocommerce' ) => self::money( $data['net'] ),
			__( 'Gross profit', 'couponscope-coupon-margin-audit-for-woocommerce' ) => self::money( $data['profit'] ),
			__( 'Gross margin', 'couponscope-coupon-margin-audit-for-woocommerce' ) => self::percent( $data['margin'] ),
		);
		?>
		<section aria-live="polite">
			<h2><?php esc_html_e( 'Audit results · excluding tax', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></h2>
			<div class="cs-metrics">
				<?php foreach ( $metrics as $label => $value ) : ?>
					<div><?php echo esc_html( $label ); ?><strong><?php echo wp_kses_post( $value ); ?></strong></div>
				<?php endforeach; ?>
			</div>
			<p><?php esc_html_e( 'Total discount from regular prices, including sale prices', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?> <b><?php echo esc_html( self::percent( $data['off'] ) ); ?></b></p>
			<?php if ( null === $data['cost'] ) : ?>
				<p class="cs-alert"><?php esc_html_e( 'A cost is missing. Enter it below to calculate overall profit and margin.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
			<?php endif; ?>
			<?php
			if ( array_filter(
				wp_list_pluck( $data['lines'], 'profit' ),
				static function ( $profit ) {
					return $profit < 0; }
			) ) :
				?>
				<p class="cs-alert"><?php esc_html_e( 'At least one product sells below cost. Review the highlighted line.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
			<?php endif; ?>
			<div class="cs-scroll"><table class="widefat striped">
				<thead><tr>
				<?php
				foreach ( array( __( 'Item', 'couponscope-coupon-margin-audit-for-woocommerce' ), __( 'Before coupons', 'couponscope-coupon-margin-audit-for-woocommerce' ), __( 'Saved', 'couponscope-coupon-margin-audit-for-woocommerce' ), __( 'Net', 'couponscope-coupon-margin-audit-for-woocommerce' ), __( 'Cost', 'couponscope-coupon-margin-audit-for-woocommerce' ), __( 'Profit', 'couponscope-coupon-margin-audit-for-woocommerce' ) ) as $label ) {
					echo '<th>' . esc_html( $label ) . '</th>'; }
				?>
				</tr></thead>
				<tbody>
				<?php foreach ( $data['lines'] as $line ) : ?>
					<tr class="<?php echo $line['profit'] < 0 ? 'cs-loss' : ''; ?>"><th scope="row"><?php echo esc_html( $line['name'] ); ?></th>
						<?php
						foreach ( array( 'before', 'saved', 'net', 'cost', 'profit' ) as $key ) {
							echo '<td>' . wp_kses_post( self::money( $line[ $key ] ) ) . '</td>'; }
						?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
		</section>
		<?php
	}

	/**
	 * Render a page of published coupon codes.
	 *
	 * @param int  $index One-based page number.
	 * @param bool $open  Keep the picker open when paging.
	 */
	private static function coupons( $index, $open ) {
		$query = new \WP_Query(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 25,
				'paged'          => $index,
				'fields'         => 'ids',
			)
		);
		?>
		<details id="cs-library" <?php echo $open ? 'open' : ''; ?>>
			<summary><?php esc_html_e( 'Browse published coupons', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></summary>
			<?php if ( ! $query->posts ) : ?>
				<p><?php esc_html_e( 'No published coupons yet. You can still check margins at current prices.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
			<?php else : ?>
			<p><?php esc_html_e( 'Select a code to add it to your test cart.', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></p>
			<div class="cs-scroll"><table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Code', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Discount', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Minimum spend', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Watch for', 'couponscope-coupon-margin-audit-for-woocommerce' ); ?></th>
				</tr></thead>
				<tbody>
				<?php
				foreach ( $query->posts as $id ) {
					$c      = new \WC_Coupon( $id );
					$expiry = $c->get_date_expires();
					$flags  = array();
					if ( $expiry && $expiry->getTimestamp() < time() ) {
						$flags[] = __( 'Expired', 'couponscope-coupon-margin-audit-for-woocommerce' );
					} elseif ( $c->get_usage_limit() && $c->get_usage_count() >= $c->get_usage_limit() ) {
						$flags[] = __( 'Used up', 'couponscope-coupon-margin-audit-for-woocommerce' );
					} else {
						$flags[] = $c->get_individual_use() ? __( 'Individual use', 'couponscope-coupon-margin-audit-for-woocommerce' ) : __( 'Stackable', 'couponscope-coupon-margin-audit-for-woocommerce' );
						if ( ! $c->get_exclude_sale_items() ) {
							$flags[] = __( 'Sale items', 'couponscope-coupon-margin-audit-for-woocommerce' );
						}
						if ( $c->get_free_shipping() ) {
							$flags[] = __( 'Free shipping', 'couponscope-coupon-margin-audit-for-woocommerce' );
						}
						if ( $c->get_email_restrictions() || $c->get_usage_limit_per_user() ) {
							$flags[] = __( 'Customer limits', 'couponscope-coupon-margin-audit-for-woocommerce' );
						}
					}
					?>
					<tr>
						<td><button type="button" class="button-link cs-code"><?php echo esc_html( $c->get_code() ); ?></button></td>
						<td><?php echo esc_html( wc_get_coupon_type( $c->get_discount_type() ) ); ?> · <?php echo wp_kses_post( $c->is_type( 'percent' ) ? self::percent( $c->get_amount() ) : self::money( $c->get_amount() ) ); ?></td>
						<td><?php echo wp_kses_post( self::money( (float) $c->get_minimum_amount() ) ); ?></td>
						<td><?php echo esc_html( implode( ' · ', $flags ) ); ?></td>
					</tr>
				<?php } ?>
				</tbody>
			</table></div>
			<?php endif; ?>
			<?php
			foreach ( array(
				$index - 1 => __( 'Previous', 'couponscope-coupon-margin-audit-for-woocommerce' ),
				$index + 1 => __( 'Next', 'couponscope-coupon-margin-audit-for-woocommerce' ),
			) as $num => $label ) :
				?>
				<?php if ( $num > 0 && $num <= $query->max_num_pages ) : ?>
					<button class="button" formnovalidate name="cs_action" value="<?php echo esc_attr( $num ); ?>"><?php echo esc_html( $label ); ?></button>
				<?php endif; ?>
			<?php endforeach; ?>
		</details>
		<?php
	}
}
