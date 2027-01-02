<?php
namespace SiteSkiff\Rebuild;

use SiteSkiff\LocalFiles;

use SiteSkiff\Vault;
use SiteSkiff\Lab\{PrivateFile, ReplicaFiles, ReplicaSpace};
use SiteSkiff\Import\{Inspector, Streams};

defined( 'ABSPATH' ) || exit;

final class Workspace {
	private $lock;
	private string $temp;
	private string $core;
	private string $pending;

	public function __construct( private string $root ) {
		PrivateFile::check( '/' !== $root && realpath( $root ) === $root && is_dir( $root ) &&
			0 === ( fileperms( $root ) & 0077 ) && ( ! function_exists( 'posix_geteuid' ) || fileowner( $root ) === posix_geteuid() ), 'private_directory' );
		$this->lock = Vault::open( "$root/lock", 'c+b' );
		PrivateFile::check( flock( $this->lock, LOCK_EX | LOCK_NB ), 'busy' );
		foreach ( array( 'pending', 'ready' ) as $slot ) {
			PrivateFile::check( ! file_exists( "$root/$slot" ) && ! is_link( "$root/$slot" ), 'occupied' );
		}
		$this->pending = "$root/pending";
		$this->core = "$root/core/";
		$this->temp = "$root/read-" . bin2hex( random_bytes( 12 ) );
		PrivateFile::check( LocalFiles::directory( $this->temp, 0700 ), 'mkdir' );
	}

	public function database(): string {
		return $this->temp . '/database.bin';
	}

	public function unpack( string $expected ): array {
		$source = dirname( $this->temp ) . '/backup.zip';
		PrivateFile::check( is_file( $source ) && ! is_link( $source ) && preg_match( '/^[a-f0-9]{64}$/D', $expected ), 'archive' );
		ReplicaSpace::requireBytes( $this->root, 2 * filesize( $source ) );
		$copy = $this->temp . '/incoming.bin';
		PrivateFile::check( copy( $source, $copy ) && hash_equals( $expected, hash_file( 'sha256', $copy ) ), 'archive_digest' );
		$m = ( new Inspector() )->unpack( $this->temp );
		PrivateFile::check( array( 'plugins', 'themes', 'uploads', 'mu-plugins', 'languages' ) === $m['scope']['groups'] &&
			! array_filter( $m['scope']['omit'], static fn( $line ) => str_ends_with( $line, '(unsupported engine)' ) ), 'partial_scope' );
		return $m;
	}

	public function inventory( array $manifest ): array {
		PrivateFile::check( realpath( $this->core ) . '/' === $this->core && ! file_exists( $this->core . 'wp-content' ) &&
			! is_link( $this->core . 'wp-content' ) && ! file_exists( $this->core . 'wp-config.php' ) &&
			is_file( $this->core . 'wp-settings.php' ) && is_file( $this->core . 'wp-login.php' ), 'clean_core' );
		$core = ReplicaFiles::inventory( $this->core, true );
		$version = file_get_contents( $this->core . 'wp-includes/version.php' );
		PrivateFile::check( preg_match( "/\\\$wp_version\\s*=\\s*'([^']+)'/", $version, $match ) &&
			$match[1] === $manifest['core']['required'], 'core_version' );
		$files = Streams::files( $this->temp . '/files.bin', $manifest, self::policy(...) );
		ReplicaSpace::requireBytes( $this->root, $core['bytes'] + $files['bytes'] + 4096 * ( $files['files'] + $core['files'] ) );
		return array( 'core' => $core, 'content' => $files, 'skipped' => $manifest['streams']['files']['skipped'] );
	}

	private static function policy( string $name ): void {
		PrivateFile::check( ! preg_match( '~(?:^|/)(?:web\.config|wp-config\.php|php\.ini)$~iD', $name ) &&
			! preg_match( '~^uploads/.*\.(?:php[0-9]*|phtml|phar|cgi|pl|shtml)(?:[./]|$)~i', $name ), 'server_file' );
	}

	public function stage( array $manifest, array $inventory ): void {
		$public = $this->pending . '/public/';
		PrivateFile::check( LocalFiles::directory( $this->pending, 0700 ) && LocalFiles::directory( $public, 0700 ), 'mkdir' );
		PrivateFile::check( ReplicaFiles::inventory( $this->core, true, $public ) === $inventory['core'], 'core_changed' );
		$handle = null;
		$write = static function ( $name, $offset, $size, $data ) use ( $public, &$handle, &$hash ) {
			self::policy( $name );
			$path = $public . 'wp-content/' . $name;
			if ( 0 === $offset ) {
				$dir = dirname( $path );
				PrivateFile::check( is_dir( $dir ) || LocalFiles::directory( $dir, 0700, true ), 'mkdir' );
				$handle = Vault::open( $path, 'xb' );
				$hash = hash_init( 'sha256' );
			}
			hash_update( $hash, $data );
			Vault::write( $handle, $data );
			if ( $offset + strlen( $data ) === $size ) {
				Vault::sync( $handle );
				LocalFiles::close( $handle );
				PrivateFile::check( hash_final( $hash ) === hash_file( 'sha256', $path ), 'file_readback' );
			}
		};
		PrivateFile::check( Streams::files( $this->temp . '/files.bin', $manifest, $write ) === $inventory['content'], 'content_changed' );
	}

	public function seal( array $receipt ): void {
		$fp = Vault::open( $this->pending . '/receipt.json', 'xb' );
		Vault::write( $fp, json_encode( $receipt, JSON_THROW_ON_ERROR ) );
		Vault::sync( $fp );
		LocalFiles::close( $fp );
		PrivateFile::check( ! file_exists( $this->root . '/ready' ) && LocalFiles::publish( $this->pending, $this->root . '/ready' ), 'quarantine' );
	}

	public function close(): void {
		foreach ( array( 'incoming.bin', 'files.bin', 'database.bin' ) as $name ) {
			if ( is_file( $this->temp . '/' . $name ) ) {
				LocalFiles::remove( $this->temp . '/' . $name );
			}
		}
		LocalFiles::removeEmpty( $this->temp );
		LocalFiles::close( $this->lock );
	}
}
