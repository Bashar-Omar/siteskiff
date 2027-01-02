<?php
namespace SiteSkiff\Restore;

use SiteSkiff\LocalFiles;
use SiteSkiff\Import\Streams;
use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

/** A narrow image scope. Every output is confined to an existing uploads root. */
final class Images {
	public function __construct( private string $root, private string $dir, private bool $avif = false ) {
		Tables::guard( $root && ! is_link( $root ) && realpath( $root ) === $root && LocalFiles::writable( $root ) &&
			stat( $root )['dev'] === stat( $dir )['dev'], 'uploads_volume' );
	}

	private function resolve( string $name, bool $create = false ): string {
		Tables::guard( preg_match( '~^[0-9]{4}/(?:0[1-9]|1[0-2])/[a-zA-Z0-9_-]{1,180}\.(?:png|jpe?g|gif|webp|avif)$~iD', $name ), 'image_path' );
		Tables::guard( $this->avif || ! str_ends_with( strtolower( $name ), '.avif' ), 'image_scope' );
		$path = $this->root;
		foreach ( explode( '/', dirname( $name ) ) as $part ) {
			$path .= '/' . $part;
			Tables::guard( ! is_link( $path ), 'image_path' );
			if ( $create && ! is_dir( $path ) ) {
				Tables::guard( LocalFiles::directory( $path, 0755 ), 'image_directory' );
			}
			Tables::guard( ! file_exists( $path ) || ( realpath( $path ) === $path && is_dir( $path ) ), 'image_path' );
		}
		$path .= '/' . basename( $name );
		Tables::guard( ! is_link( $path ) && ( ! file_exists( $path ) || ( realpath( $path ) === $path && is_file( $path ) ) ), 'image_path' );
		return $path;
	}

	public function prepare( array $m ): array {
		$images = array();
		$stream = function ( $name, $offset, $size, $data ) use ( &$images ) {
			if ( ! preg_match( '~^uploads/([0-9]{4}/(?:0[1-9]|1[0-2])/[a-zA-Z0-9_-]{1,180}\.(png|jpe?g|gif|webp|avif))$~iD', $name, $match ) ) {
				return;
			}
			[ , $relative, $ext ] = $match;
			if ( 'avif' === strtolower( $ext ) && ! $this->avif ) {
				return;
			}
			$index = count( $images );
			Tables::guard( $index < 20000 && $size <= 67108864, 'image_limit' );
			$next = $this->dir . "/new-$index";
			$fp = Vault::append_at( $next, $offset );
			try {
				Vault::write( $fp, $data );
				Vault::sync( $fp );
			} finally {
				LocalFiles::close( $fp );
			}
			if ( $offset + strlen( $data ) !== $size ) {
				return;
			}
			$info = @getimagesize( $next );
			$ext = strtolower( $ext );
			Tables::guard( $info && ( 'image/' . ( 'jpg' === $ext ? 'jpeg' : $ext ) ) === $info['mime'], 'image_type' );
			$path = $this->resolve( $relative );
			$before = null;
			if ( file_exists( $path ) ) {
				$backup = $this->dir . "/old-$index";
				$before = hash_file( 'sha256', $path );
				Tables::guard( $before && copy( $path, $backup ) && hash_file( 'sha256', $backup ) === $before, 'image_recovery' );
			}
			$after = hash_file( 'sha256', $next );
			Tables::guard( $after, 'image_read' );
			$images[] = compact( 'relative', 'before', 'after' );
		};
		Streams::files( $this->dir . '/files.bin', $m, $stream );
		Tables::guard( $images, 'no_images' );
		return $images;
	}

	public function verify( array $images, string $mode ): void {
		foreach ( $images as $index => $item ) {
			$path = $this->resolve( $item['relative'] );
			$actual = is_file( $path ) ? hash_file( 'sha256', $path ) : null;
			$allowed = 'mixed' === $mode ? array( $item['before'], $item['after'] ) : array( $item[ $mode ] );
			Tables::guard( in_array( $actual, $allowed, true ), 'drift' );
			foreach ( array( 'before' => 'old', 'after' => 'new' ) as $key => $slot ) {
				if ( null !== $item[ $key ] ) {
					$file = $this->dir . "/$slot-$index";
					Tables::guard( is_file( $file ) && ! is_link( $file ) && hash_file( 'sha256', $file ) === $item[ $key ], 'image_recovery' );
				}
			}
		}
	}

	public function switch_one( int $index, array $item, bool $forward ): void {
		$path = $this->resolve( $item['relative'], $forward );
		$expected = $item[ $forward ? 'before' : 'after' ];
		$wanted = $item[ $forward ? 'after' : 'before' ];
		$actual = is_file( $path ) ? hash_file( 'sha256', $path ) : null;
		if ( $actual === $wanted ) {
			return;
		}
		Tables::guard( $actual === $expected, 'drift' );
		if ( null === $wanted ) {
			Tables::guard( LocalFiles::remove( $path ), 'image_remove' );
			return;
		}
		$staged = $this->dir . ( $forward ? '/new-' : '/old-' ) . $index;
		$tmp = $this->dir . '/moving';
		Tables::guard( ! is_link( $tmp ) && copy( $staged, $tmp ) && hash_file( 'sha256', $tmp ) === $wanted &&
			LocalFiles::permissions( $tmp, 0644 ) && LocalFiles::publish( $tmp, $path ), 'image_move' );
	}

	public static function cleanup( string $dir ): void {
		foreach ( new \DirectoryIterator( $dir ) as $file ) {
			if ( preg_match( '/^(?:(?:old|new)-[0-9]+|moving)$/D', $file->getFilename() ) ) {
				Tables::guard( LocalFiles::remove( $file->getPathname() ), 'cleanup' );
			}
		}
	}
}
