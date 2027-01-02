<?php
use SiteSkiff\{Vault};
use SiteSkiff\Import\{Inbox, Inspector, Rewrite};
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
foreach ( array( 'Frames', 'Vault', 'Portable/Bundle', 'Import/Rewrite', 'Import/Streams', 'Import/Inspector', 'Import/Inbox' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}
function expect( bool $ok ): void {
	if ( ! $ok ) {
		throw new RuntimeException( 'Import assertion failed' );
	}
}
$root = sys_get_temp_dir() . '/ss-in-' . bin2hex( random_bytes( 8 ) );
mkdir( $root, 0700 );
$source = array( 'home' => 'https://old.example', 'siteurl' => 'https://old.example/cms' );
$target = array( 'home' => 'https://new.example/site', 'siteurl' => 'https://new.example/app', 'prefix' => 'new_', 'wordpress' => 'fixture' );
$rewrite = new Rewrite( $source, $target );
$sample = 'عربي https://old.example/cms/path';
expect( serialize( array( 'قيمة' => 'عربي https://new.example/app/path' ) ) === $rewrite->value( serialize( array( 'قيمة' => $sample ) ) ) );
$nested = json_encode( array( 'nested' => json_encode( array( $sample ) ) ) );
expect( 'عربي https://new.example/app/path' === json_decode( json_decode( $rewrite->value( $nested ), true )['nested'], true )[0] );
expect( 'https://old.example.org user@old.example' === $rewrite->value( 'https://old.example.org user@old.example' ) );
expect( 'new_capabilities' === $rewrite->row( 'usermeta', array( 'meta_key' => 'wp_capabilities' ), 'wp_' )['meta_key'] );
expect( 'new_user_roles' === $rewrite->row( 'options', array( 'option_name' => 'wp_user_roles' ), 'wp_' )['option_name'] );
expect( $sample === $rewrite->row( 'posts', array( 'guid' => $sample ), 'wp_' )['guid'] );
foreach ( array( 's:5:"bad";', 'O:8:"stdClass":0:{}', 'a:1:{i:1;R:1;}' ) as $bad ) {
	try {
		$rewrite->value( $bad );
		throw new LogicException( 'Unsupported data accepted' );
	} catch ( RuntimeException $e ) {
		expect( 'unsupported_serialized' === $e->getMessage() );
	}
}
$vault = new Vault( $root, str_repeat( 'a', 64 ), array() );
$dir = $vault->directory();
$inbox = new Inbox( $vault, new Inspector() );
foreach ( array( 'fixture-1.ssk.zip', 'fixture-2.ssk.zip' ) as $index => $source_file ) {
	$file = fopen( $source_file, 'rb' );
	$s = $inbox->run( 'begin', array( 'size' => filesize( $source_file ) ), $target );
	while ( ! feof( $file ) && 'receiving' === $s['phase'] ) {
		$chunk = fread( $file, $s['chunk'] );
		$params = $s + array( 'offset' => $s['received'], 'digest' => hash( 'sha256', $chunk ) );
		$s = $inbox->run( 'chunk', $params, $target, $chunk );
		if ( 1 === $s['revision'] ) {
			try {
				$inbox->run( 'chunk', $params, $target, $chunk );
				throw new LogicException( 'Stale write accepted' );
			} catch ( RuntimeException $e ) {
				expect( 'stale' === $e->getMessage() );
			}
			file_put_contents( "$dir/incoming.bin", 'uncommitted', FILE_APPEND );
			$inbox = new Inbox( $vault, new Inspector() );
			expect( $s === $inbox->run( 'status', array(), $target ) );
		}
	}
	fclose( $file );
	if ( $index ) {
		$fp = fopen( "$dir/incoming.bin", 'r+b' );
		fseek( $fp, 6000 );
		fwrite( $fp, 'damaged' );
		fclose( $fp );
	}
	$s = $inbox->run( 'inspect', $s, $target );
	expect( ( $index ? 'invalid' : 'inspected' ) === $s['phase'] );
	$inbox->run( 'discard', $s, $target );
}
unlink( "$dir/lock" );
rmdir( $dir );
rmdir( $root );
echo "PASS upload replay, resume, quarantine, Arabic serialization, JSON, prefix and URL handling\n";
