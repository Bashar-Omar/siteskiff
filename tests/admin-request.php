<?php
// Called only by tests/workspace.php on a disposable WP-CLI fixture.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! isset( $check ) ) {
	exit( 1 );
}
$before = array( $_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ?? null );
$handler = static fn() => static function () {
	throw new RuntimeException( 'json_end' );
};
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', $handler, PHP_INT_MAX );
try {
	foreach ( array( 'job' => 'token', 'import' => 'token', 'pair' => 'nonce', 'drive' => 'nonce' ) as $channel => $field ) {
		$action = 'siteskiff_' . $channel;
		$body = array( 'action' => $action, 'command' => 'status', $field => wp_create_nonce( $action ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = $_REQUEST = $body;
		$_POST['sample'] = wp_slash( "editor's draft" );
		$verified = SiteSkiff\AdminRequest::verify( $action, $field, true );
		$check( array( 'command' => 'status', 'sample' => "editor's draft" ) === $verified, 'body normalization' );
		foreach ( array(
			array( 'GET', true, $body, 'denied' ),
			array( 'POST', false, $body, 'denied' ),
			array( 'POST', true, array_diff_key( $body, array( $field => true ) ), 'denied' ),
			array( 'POST', true, array( $field => wp_create_nonce( 'unrelated' ) ) + $body, 'denied' ),
			array( 'POST', true, array( $field => array() ) + $body, 'denied' ),
			array( 'POST', true, array( 'command' => array() ) + $body, 'selection' ),
			array( 'POST', true, array( 'command' => 'bad input' ) + $body, 'selection' ),
		) as list( $method, $permitted, $input, $expected ) ) {
			$_SERVER['REQUEST_METHOD'] = $method;
			$_POST = $input;
			$_REQUEST = $input + $body;
			ob_start();
			try {
				SiteSkiff\AdminRequest::verify( $action, $field, $permitted );
				throw new RuntimeException( 'accepted invalid fixture' );
			} catch ( RuntimeException $end ) {
				$check( 'json_end' === $end->getMessage(), 'reject ' . $channel );
			} finally {
				$json = json_decode( ob_get_clean(), true );
			}
			$check( array( 'success' => false, 'data' => $expected ) === $json, 'redacted response ' . $channel );
		}
	}
} finally {
	remove_filter( 'wp_doing_ajax', '__return_true' );
	remove_filter( 'wp_die_ajax_handler', $handler, PHP_INT_MAX );
	list( $_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ) = $before;
}
