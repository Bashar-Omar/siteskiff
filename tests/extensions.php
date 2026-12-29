<?php
/** Only for the isolated disposable install created by tests/wordpress.sh. */
use Automattic\WooCommerce\Utilities\OrderUtil;

if ( 'true' !== getenv( 'GITHUB_ACTIONS' ) || 'local' !== wp_get_environment_type()
	|| ! in_array( DB_NAME, array( 'ssk_source', 'ssk_clone_ci' ), true ) || ! current_user_can( 'manage_woocommerce' ) ) {
	throw new RuntimeException( 'fixture_context' );
}
$mode = getenv( 'STORE_MODE' );
if ( OrderUtil::custom_orders_table_usage_is_enabled() !== ( 'hpos' === $mode ) ) {
	throw new RuntimeException( 'wrong_storage_mode' );
}
echo 'Store ' . WC_VERSION . ' / ' . $mode . ' / Elementor ' . ELEMENTOR_VERSION . "\n";
if ( 'ssk_source' === DB_NAME ) {
	update_option( 'ssk_fixture_url', array( 'url' => home_url( '/sample/' ) ) );
	$product = new WC_Product_Simple();
	$product->set_name( 'Sample' );
	$product->set_regular_price( '125' );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( 15 );
	$product->set_sku( 'sample-01' );
	$product->save();
	$order = wc_create_order();
	$order->set_payment_method( 'cod' );
	$order->add_product( $product, 2 );
	$order->calculate_totals();
	$order->save();
	$refund = wc_create_refund( array(
		'order_id' => $order->get_id(), 'amount' => '25', 'refund_payment' => false, 'restock_items' => false,
	) );
	if ( is_wp_error( $refund ) ) {
		throw new RuntimeException( 'refund' );
	}
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Synthetic layout', 'post_status' => 'publish' ) );
	$layout = array( array(
		'id' => 'ab12345', 'elType' => 'container', 'settings' => array(), 'elements' => array( array(
			'id' => 'abc8976', 'elType' => 'widget', 'widgetType' => 'heading', 'elements' => array(),
			'settings' => array( 'title' => 'SiteSkiff fixture', 'title_color' => '#5931bd', 'link' => array( 'url' => home_url( '/story/' ) ) ),
		) ),
	) );
	update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $layout ) ) );
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_elementor_template_type', 'wp-page' );
	update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
	update_option( 'ssk_fixture_page', $id );
}
$id = (int) get_option( 'ssk_fixture_page' );
$raw = get_post_meta( $id, '_elementor_data', true );
$layout = json_decode( $raw, true, 32, JSON_THROW_ON_ERROR );
if ( home_url( '/story/' ) !== $layout[0]['elements'][0]['settings']['link']['url'] ) {
	throw new RuntimeException( 'url_drift' );
}
$css = \Elementor\Core\Files\CSS\Post::create( $id );
$css->update();
$path = wp_get_upload_dir()['basedir'] . '/elementor/css/post-' . $id . '.css';
if ( ! is_file( $path ) || ! str_contains( strtolower( file_get_contents( $path ) ), '#5931bd' ) ) {
	throw new RuntimeException( 'missing_generated_styles' );
}
$hash = hash_file( 'sha256', $path );
if ( 'ssk_source' === DB_NAME ) {
	update_option( 'ssk_fixture_hash', $hash );
} elseif ( $hash !== get_option( 'ssk_fixture_hash' ) ) {
	throw new RuntimeException( 'style_drift' );
}
echo "Layout URL and generated CSS checked\n";
