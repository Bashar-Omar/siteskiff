<?php
use SiteSkiff\Lab\Commerce;

define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
require dirname( __DIR__ ) . '/siteskiff/src/Lab/PrivateFile.php';
require dirname( __DIR__ ) . '/siteskiff/src/Lab/Commerce.php';

final class SyntheticOrder {
	public function __call( $method, $args ) {
		return match ( $method ) {
			'get_refunds' => array( $this ),
			'get_items' => array( 5 => $this ),
			'get_date_created', 'get_date_modified', 'get_date_paid' => new DateTimeImmutable( '@120' ),
			'get_transaction_id' => 'payment-reference-fixture',
			'get_currency' => 'EGP',
			'get_payment_method' => 'cod',
			'get_status' => 'completed',
			default => 1,
		};
	}
}
$record = Commerce::order( new SyntheticOrder(), 'test' );
$before = array( 'format' => 'siteskiff-commerce/1', 'binding' => 'sample', 'orders' => array( 3 => $record, 5 => $record ), 'stock' => array( 1 => array( 'quantity' => 9 ) ) );
if ( ! Commerce::compare( $before, $before )['matches'] || str_contains( json_encode( $record ), 'payment-reference-fixture' ) ) {
	throw new LogicException();
}
$after = $before;
unset( $after['orders'][5] );
$after['orders'][6] = $record;
$after['orders'][3]['refunds'] = array();
$after['orders'][3]['gateway'] = 'other';
$after['orders'][3]['changed'] = 121;
$after['stock'][1]['quantity'] = 8;
$report = Commerce::compare( $before, $after );
if ( $report['matches'] || array( 5 ) !== $report['orders']['missing'] || array( 6 ) !== $report['orders']['added']
	|| array( 'changed', 'gateway', 'refunds' ) !== $report['orders']['changed'][3] || array( 'quantity' ) !== $report['stock']['changed'][1] ) {
	throw new LogicException();
}
echo "PASS store order differences, refunds, payment, stock, timestamps and redaction\n";

define( 'WP_CONTENT_DIR', __DIR__ );
define( 'WP_PLUGIN_DIR', __DIR__ );
function wp_get_upload_dir() { return array( 'basedir' => __DIR__ ); }
function current_user_can( $cap ) { return true; }
function is_multisite() { return false; }
function wc_get_orders( $args ) { return array( new SyntheticOrder() ); }
function wc_get_product_types() { return array( 'simple' => 'Simple' ); }
function wc_get_products( $args ) {
	return array( new class( 'variation' === $args['type'] ? 4 : 3 ) {
		public function __construct( private int $id ) {}
		public function get_id() { return $this->id; }
		public function __call( $method, $args ) { return 1; }
	} );
}
$folder = sys_get_temp_dir() . '/skiff-orders-' . bin2hex( random_bytes( 8 ) );
mkdir( $folder, 0700 );
putenv( 'SITESKIFF_AUDIT_SECRET=' . bin2hex( random_bytes( 32 ) ) );
try {
	$summary = Commerce::run( 'capture', array( 'offline' => true, 'file' => "$folder/test.json" ) );
	if ( array( 'orders' => 1, 'products' => 2 ) !== $summary ) {
		throw new LogicException( 'Product or variation missing' );
	}
} finally {
	if ( file_exists( "$folder/test.json" ) ) {
		unlink( "$folder/test.json" );
	}
	rmdir( $folder );
}
