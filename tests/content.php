<?php
/** Pure fixture for masked exports and user mapping, without a persistent WordPress installation. */
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
use SiteSkiff\Lab\{Selection,Drafts};
foreach ( array( 'PrivateFile', 'Selection', 'Drafts' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/Lab/$unit.php";
}
function is_multisite() { return false; }
function current_user_can( ...$args ) { return true; }
function get_current_blog_id() { return 1; }
function get_current_user_id() { return 9; }
function home_url() { return 'https://private.example'; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function wp_json_encode( ...$args ) { return json_encode( ...$args ); }
function get_userdata( $id ) { return 4 === $id; }
function is_object_in_taxonomy( ...$args ) { return false; }
function get_posts( $args ) {
	if ( false !== $args['suppress_filters'] ) {
		throw new LogicException( 'Visibility filters disabled' );
	}
	$posts = array();
	foreach ( array( 2, 3 ) as $id ) {
		$posts[] = (object) array(
			'ID' => $id, 'post_author' => 154, 'post_title' => 'Client Name', 'post_type' => 'page', 'post_status' => 'publish', 'post_parent' => 2 === $id ? 0 : 2,
			'post_excerpt' => '01234567890', 'post_content' => 'client@example.test, 123 Example Street',
		);
	}
	return $posts;
}
foreach ( array( '3,4', '2,2', '2', '2,9999999999999999999999' ) as $ids ) {
	try {
		( new Selection() )->export( array( 'masked' => true, 'ids' => $ids ) );
		throw new LogicException( 'Accepted a changed post selection' );
	} catch ( RuntimeException $error ) {
		if ( 'selection' !== $error->getMessage() ) {
			throw $error;
		}
	}
}
$bundle = ( new Selection() )->export( array( 'masked' => true, 'ids' => '3,2' ) );
if ( preg_match( '/Client|example|01234567890|Street|154/i', json_encode( $bundle ) ) ) {
	throw new LogicException( 'Unexpected personal data' );
}
$map = array( 'sites' => array( 1 => home_url() ), 'authors' => array( 1 => 4 ) );
$plan = Drafts::plan( $bundle, $map );
if ( 2 !== $plan['sites'][1]['posts'] || 64 !== strlen( $plan['confirm'] ) ) {
	throw new LogicException( 'Plan incomplete' );
}
$map['authors'][1] = 99;
try {
	Drafts::plan( $bundle, $map );
	throw new LogicException( 'Unknown author accepted' );
} catch ( RuntimeException $e ) {
	if ( 'author' !== $e->getMessage() ) {
		throw $e;
	}
}
echo "PASS masked staging data, explicit author mapping and plan binding\n";
