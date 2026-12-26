<?php
/**
 * Sample cart calculations.
 *
 * @package CouponScope
 */

namespace CouponScope;

defined( 'ABSPATH' ) || exit;

/** Isolated merchandise estimate. Never attach a customer, session or live cart. */
final class Audit {
	/**
	 * Read WooCommerce cost when enabled, distinguishing unknown from zero.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return float|null
	 */
	public static function cost( $product ) {
		if ( method_exists( $product, 'get_cogs_total_value' ) &&
			\Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' ) ) {
			$total = $product->get_cogs_total_value();
			if ( $total > 0 || ( 0.0 === $total && 0.0 === $product->get_cogs_value() ) ) {
				return $total;
			}
		}
		return null;
	}

	/**
	 * Remove included tax using WooCommerce pricing rules.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param float       $price Line price.
	 * @return float
	 */
	private static function net( $product, $price ) {
		return (float) wc_get_price_excluding_tax(
			$product,
			array(
				'price' => $price,
				'qty'   => 1,
			)
		);
	}

	/**
	 * Estimate a sample cart without applying coupons to a live session.
	 *
	 * @param array $rows Sample cart lines.
	 * @param array $codes Requested codes in entry order.
	 * @return array|\WP_Error
	 */
	public static function run( $rows, $codes ) {
		try {
			return self::calculate( $rows, $codes );
		} catch ( \Exception $error ) {
			return new \WP_Error( 'couponscope_invalid', $error->getMessage() );
		}
	}

	/**
	 * Validate the sample and calculate per-line discounts and margins.
	 *
	 * @param array $rows Sample cart lines.
	 * @param array $codes Requested codes in entry order.
	 * @return array|\WP_Error
	 */
	private static function calculate( $rows, $codes ) {
		if ( ! $rows || count( $rows ) > 20 || count( $codes ) > 10 ) {
			return new \WP_Error( 'couponscope_invalid', __( 'Choose 1–20 products and up to 10 coupons.', 'couponscope-coupon-margin-audit-for-woocommerce' ) );
		}
		if ( $codes && ! wc_coupons_enabled() ) {
			return new \WP_Error( 'couponscope_invalid', __( 'Coupons are disabled in WooCommerce.', 'couponscope-coupon-margin-audit-for-woocommerce' ) );
		}
		$items = array();
		$costs = array();
		foreach ( $rows as $row ) {
			$id      = (int) $row['id'];
			$product = wc_get_product( $id );
			$qty     = filter_var( $row['qty'], FILTER_VALIDATE_INT );
			$cost    = $row['cost'];
			if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_type( array( 'simple', 'variation' ) ) || '' === $product->get_price() ) {
				return new \WP_Error( 'couponscope_invalid', __( 'Choose a published simple product or a specific variation with a price.', 'couponscope-coupon-margin-audit-for-woocommerce' ) );
			}
			if ( isset( $items[ $id ] ) || $qty < 1 || $qty > 999 || ( $qty > 1 && $product->is_sold_individually() ) ) {
				return new \WP_Error( 'couponscope_invalid', __( 'Use each product once. Check quantities and sold-individually limits.', 'couponscope-coupon-margin-audit-for-woocommerce' ) );
			}
			if ( '' !== $cost && ( ! is_numeric( $cost ) || $cost < 0 || $cost > 1e12 ) ) {
				return new \WP_Error( 'couponscope_invalid', __( 'Enter a non-negative unit cost or leave it blank.', 'couponscope-coupon-margin-audit-for-woocommerce' ) );
			}
			$costs[ $id ] = '' === $cost ? self::cost( $product ) : (float) $cost;
			$items[ $id ] = (object) array(
				'key'      => $id,
				'product'  => $product,
				'quantity' => $qty,
				'price'    => wc_add_number_precision( (float) $product->get_price() * $qty ),
				'object'   => array(
					'data'         => $product,
					'product_id'   => $product->get_parent_id() ? $product->get_parent_id() : $id,
					'variation_id' => $product->get_parent_id() ? $id : 0,
					'quantity'     => $qty,
				),
			);
		}
		$engine = new \WC_Discounts();
		$engine->set_items( $items );
		$order   = array(
			'fixed_product' => 1,
			'percent'       => 2,
			'fixed_cart'    => 3,
		);
		$coupons = array();
		foreach ( $codes as $code ) {
			$id = wc_get_coupon_id_by_code( $code );
			if ( ! $id || 'publish' !== get_post_status( $id ) || isset( $coupons[ $id ] ) ) {
				/* translators: %s: entered coupon code. */
				return new \WP_Error( 'couponscope_invalid', sprintf( __( '%s is missing, unpublished or repeated.', 'couponscope-coupon-margin-audit-for-woocommerce' ), $code ) );
			}
			$c = new \WC_Coupon( $id );
			if ( count( $codes ) > 1 && $c->get_individual_use() ) {
				/* translators: %s: entered coupon code. */
				return new \WP_Error( 'couponscope_invalid', sprintf( __( '%s can only be used on its own.', 'couponscope-coupon-margin-audit-for-woocommerce' ), $code ) );
			}
			if ( ! isset( $order[ $c->get_discount_type() ] ) || $c->get_email_restrictions() || $c->get_usage_limit_per_user() ) {
				/* translators: %s: entered coupon code. */
				return new \WP_Error( 'couponscope_invalid', sprintf( __( '%s needs a customer or a custom discount rule. Test it at checkout.', 'couponscope-coupon-margin-audit-for-woocommerce' ), $code ) );
			}
			// WooCommerce checks spend against the displayed cart subtotal. The isolated
			// discount engine uses catalog prices, which can have a different tax basis.
			if ( ( (float) $c->get_minimum_amount() > 0 || (float) $c->get_maximum_amount() > 0 )
				&& wc_tax_enabled() && wc_prices_include_tax() !== ( 'incl' === get_option( 'woocommerce_tax_display_cart', 'excl' ) ) ) {
				/* translators: %s: entered coupon code. */
				return new \WP_Error( 'couponscope_invalid', sprintf( __( 'Catalog and cart tax settings differ. Check the spend limit for %s at checkout.', 'couponscope-coupon-margin-audit-for-woocommerce' ), $code ) );
			}
			$coupons[ $id ] = $c;
		}
		// Newer WooCommerce versions break sequential ties by entry order before amount.
		$positions = array();
		if ( count( $coupons ) > 1 && 'yes' === get_option( 'woocommerce_calc_discounts_sequentially' ) && property_exists( 'WC_Cart_Totals', 'coupon_application_positions' ) ) {
			$positions = array_flip( array_keys( $coupons ) );
		}
		$priority = static function ( $c ) use ( $order, $positions ) {
			return array( $order[ $c->get_discount_type() ], (int) $c->get_limit_usage_to_x_items(), $positions[ $c->get_id() ] ?? 0, (float) $c->get_amount(), -$c->get_id() );
		};
		uasort(
			$coupons,
			static function ( $a, $b ) use ( $priority ) {
				return $priority( $a ) <=> $priority( $b );
			}
		);
		foreach ( $coupons as $coupon ) {
			$applied = $engine->apply_coupon( $coupon );
			if ( is_wp_error( $applied ) ) {
				return new \WP_Error( 'couponscope_coupon', $coupon->get_code() . ' — ' . wp_strip_all_tags( $applied->get_error_message() ) );
			}
		}
		$savings = $engine->get_discounts_by_item();
		$lines   = array();
		$known   = true;
		foreach ( $items as $id => $item ) {
			$p       = $item->product;
			$qty     = $item->quantity;
			$price   = wc_remove_number_precision( $item->price );
			$regular = max( $price, (float) $p->get_regular_price() * $qty );
			$before  = self::net( $p, $price );
			$net     = self::net( $p, max( 0, $price - ( $savings[ $id ] ?? 0 ) ) );
			$cost    = null === $costs[ $id ] ? null : $costs[ $id ] * $qty;
			$known   = $known && null !== $cost;
			$lines[] = array(
				'name'    => $p->get_name() . ' × ' . $qty,
				'regular' => self::net( $p, $regular ),
				'before'  => $before,
				'saved'   => $before - $net,
				'net'     => $net,
				'cost'    => $cost,
				'profit'  => null === $cost ? null : $net - $cost,
			);
		}
		$result = array( 'lines' => $lines );
		foreach ( array( 'regular', 'before', 'saved', 'net', 'cost', 'profit' ) as $key ) {
			$result[ $key ] = array_sum( wp_list_pluck( $lines, $key ) );
		}
		if ( ! $known ) {
			$result['profit'] = null;
			$result['cost']   = null;
		}
		$result['margin'] = $known && $result['net'] > 0 ? 100 * $result['profit'] / $result['net'] : null;
		$result['off']    = $result['regular'] > 0 ? 100 * ( 1 - $result['net'] / $result['regular'] ) : null;
		return $result;
	}
}
