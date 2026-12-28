<?php
namespace SiteSkiff\Lab;

defined( 'ABSPATH' ) || exit;

/** Use WooCommerce's order abstraction. Never edit stock, orders or gateway state. */
final class Commerce {
	public static function run( string $op, array $options ): array {
		PrivateFile::check( ! is_multisite(), 'single_site' );
		if ( 'compare' === $op ) {
			return self::compare( PrivateFile::read( $options['before'] ), PrivateFile::read( $options['after'] ) );
		}
		PrivateFile::check( 'capture' === $op && current_user_can( 'manage_woocommerce' ) && function_exists( 'wc_get_orders' ) && isset( $options['offline'] ), 'woocommerce' );
		$secret = getenv( 'SITESKIFF_AUDIT_SECRET' );
		PrivateFile::check( $secret && strlen( $secret ) >= 32, 'audit_key' );
		$result = array( 'format' => 'siteskiff-commerce/1', 'binding' => hash_hmac( 'sha256', 'store-comparison', $secret ), 'orders' => array(), 'stock' => array() );
		foreach ( array( 'orders', 'products', 'variations' ) as $group ) {
			$kind = 'orders' === $group ? 'orders' : 'stock';
			for ( $page = 1; $page <= 501; ++$page ) {
				$params = array( 'limit' => 100, 'page' => $page, 'orderby' => 'ID', 'order' => 'ASC', 'return' => 'objects' );
				$list = 'orders' === $kind ? wc_get_orders( $params + array( 'type' => 'shop_order' ) ) :
					wc_get_products( $params + array( 'type' => 'variations' === $group ? 'variation' : array_values( array_diff( array_keys( wc_get_product_types() ), array( 'variation' ) ) ) ) );
				PrivateFile::check( is_array( $list ) && ( $page < 501 || ! $list ), 'store_limit' );
				foreach ( $list as $item ) {
					$id = $item->get_id();
					PrivateFile::check( ! isset( $result[ $kind ][ $id ] ), 'store_changed' );
					$result[ $kind ][ $id ] = 'orders' === $kind ? self::order( $item, $secret ) : array(
						'quantity' => $item->get_stock_quantity(), 'status' => $item->get_stock_status(), 'managed' => $item->get_manage_stock(),
						'sku' => hash_hmac( 'sha256', (string) $item->get_sku(), $secret ), 'parent' => $item->get_parent_id(),
					);
				}
				if ( count( $list ) < 100 ) {
					break;
				}
			}
		}
		PrivateFile::write( $options['file'], $result );
		return array( 'orders' => count( $result['orders'] ), 'products' => count( $result['stock'] ) );
	}

	public static function order( $order, string $secret ): array {
		$refunds = $items = array();
		foreach ( $order->get_refunds() as $refund ) {
			$refunds[ $refund->get_id() ] = array( $refund->get_amount(), $refund->get_date_created()?->getTimestamp() );
		}
		foreach ( $order->get_items() as $id => $item ) {
			$items[ $id ] = array( $item->get_product_id(), $item->get_variation_id(), $item->get_quantity(), $item->get_total(), $item->get_total_tax() );
		}
		ksort( $items );
		ksort( $refunds );
		return array(
			'status' => $order->get_status(), 'created' => $order->get_date_created()?->getTimestamp(), 'changed' => $order->get_date_modified()?->getTimestamp(),
			'paid' => $order->get_date_paid()?->getTimestamp(), 'currency' => $order->get_currency(), 'total' => $order->get_total(),
			'gateway' => $order->get_payment_method(), 'transaction' => hash_hmac( 'sha256', (string) $order->get_transaction_id(), $secret ),
			'shipping' => $order->get_shipping_total(), 'refunded' => $order->get_total_refunded(), 'refunds' => $refunds, 'items' => $items,
		);
	}

	public static function compare( array $a, array $b ): array {
		PrivateFile::check( 'siteskiff-commerce/1' === $a['format'] && $a['format'] === $b['format'] && hash_equals( $a['binding'], $b['binding'] ), 'binding' );
		$report = array( 'matches' => true );
		foreach ( array( 'orders', 'stock' ) as $kind ) {
			$left = $a[ $kind ];
			$right = $b[ $kind ];
			$diff = array( 'missing' => array_keys( array_diff_key( $left, $right ) ), 'added' => array_keys( array_diff_key( $right, $left ) ), 'changed' => array() );
			foreach ( array_intersect_key( $left, $right ) as $id => $row ) {
				foreach ( array_keys( $row + $right[ $id ] ) as $column ) {
					if ( ! array_key_exists( $column, $row ) || ! array_key_exists( $column, $right[ $id ] ) || $row[ $column ] !== $right[ $id ][ $column ] ) {
						$diff['changed'][ $id ][] = $column;
					}
				}
			}
			$report[ $kind ] = $diff;
			$report['matches'] = $report['matches'] && ! array_filter( $diff );
		}
		return $report;
	}
}
