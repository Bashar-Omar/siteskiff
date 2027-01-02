<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/LocalFiles.php';

/** One private job per site/user. A process lock covers data and checkpoint commits. */
final class Vault {
	private const ARTIFACTS = array( 'inventory', 'exclusions', 'snapshot.ssk', 'site.ssk.zip', 'portable.ssdb', 'package.tmp', 'state.tmp', 'state.json' );

	public function __construct( private string $base, private string $key, private array $web_roots ) {}

	public function directory(): string {
		$base = realpath( $this->base );
		if ( ! $base || ! is_dir( $base ) || ! LocalFiles::writable( $base ) || ! preg_match( '/^[a-f0-9]{64}$/D', $this->key ) ) {
			throw new \RuntimeException( 'storage' );
		}
		foreach ( $this->web_roots as $root ) {
			$web = $root ? realpath( $root ) : false;
			if ( $web && str_starts_with( strtolower( $base . DIRECTORY_SEPARATOR ), strtolower( rtrim( $web, '/\\' ) . DIRECTORY_SEPARATOR ) ) ) {
				throw new \RuntimeException( 'storage' );
			}
		}
		$dir = $base . DIRECTORY_SEPARATOR . 'siteskiff-' . $this->key;
		if ( ! is_dir( $dir ) && ! @LocalFiles::directory( $dir, 0700 ) && ! is_dir( $dir ) ) {
			throw new \RuntimeException( 'storage' );
		}
		clearstatcache( true, $dir );
		if ( is_link( $dir ) || realpath( $dir ) !== $dir || ! LocalFiles::writable( $dir ) || ( fileperms( $dir ) & 0077 ) ) {
			throw new \RuntimeException( 'storage' );
		}
		if ( function_exists( 'posix_geteuid' ) && fileowner( $dir ) !== posix_geteuid() ) {
			throw new \RuntimeException( 'storage' );
		}
		return $dir;
	}

	public function locked( callable $action ): mixed {
		return $this->withLock( LOCK_EX, $action );
	}

	/** Only immutable state or artifact reads. Never checkpoint, clean or expire inside this callback. */
	public function reading( callable $action ): mixed {
		return $this->withLock( LOCK_SH, $action );
	}

	private function withLock( int $mode, callable $action ): mixed {
		$dir = $this->directory();
		$lock = self::open( $dir . '/lock', 'c+b' );
		try {
			if ( ! flock( $lock, $mode | LOCK_NB ) ) {
				throw new \RuntimeException( 'busy' );
			}
			$state = null;
			if ( is_file( $dir . '/state.json' ) ) {
				$state = json_decode( file_get_contents( $dir . '/state.json' ), true, 256, JSON_THROW_ON_ERROR );
				if ( ( $state['version'] ?? null ) !== 1 ) {
					throw new \RuntimeException( 'invalid_state' );
				}
			}
			return $action( $dir, $state );
		} finally {
			LocalFiles::close( $lock );
		}
	}

	public static function open( string $path, string $mode ) {
		$handle = LocalFiles::open( $path, $mode );
		if ( ! $handle ) {
			throw new \RuntimeException( 'io' );
		}
		return $handle;
	}

	public static function write( $handle, string $data ): void {
		if ( ! LocalFiles::write( $handle, $data ) ) {
			throw new \RuntimeException( 'io' );
		}
	}

	public static function sync( $handle ): void {
		if ( ! fflush( $handle ) || ( function_exists( 'fsync' ) && ! fsync( $handle ) ) ) {
			throw new \RuntimeException( 'io' );
		}
	}

	public static function checkpoint( string $dir, array $state ): void {
		$state['updated'] = time();
		$temp = self::open( $dir . '/state.tmp', 'wb' );
		try {
			self::write( $temp, json_encode( $state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES ) );
			self::sync( $temp );
		} finally {
			LocalFiles::close( $temp );
		}
		if ( ! LocalFiles::publish( $dir . '/state.tmp', $dir . '/state.json' ) ) {
			throw new \RuntimeException( 'io' );
		}
	}

	/** Called only after the ready checkpoint is durable. Discard retries failed removals. */
	public static function release_staging( string $dir ): void {
		foreach ( array( 'snapshot.ssk', 'inventory', 'exclusions', 'portable.ssdb' ) as $name ) {
			if ( is_file( $dir . '/' . $name ) ) {
				@LocalFiles::remove( $dir . '/' . $name );
			}
		}
	}

	public static function clean( string $dir ): void {
		foreach ( self::ARTIFACTS as $name ) {
			$path = $dir . '/' . $name;
			if ( is_file( $path ) && ! LocalFiles::remove( $path ) ) {
				throw new \RuntimeException( 'io' );
			}
		}
	}

	/** Undo any unacknowledged tail left by a killed worker. Never pad missing bytes. */
	public static function append_at( string $path, int $offset ) {
		$file = self::open( $path, 'c+b' );
		$size = fstat( $file )['size'];
		if ( $size < $offset || ( $size > $offset && ! ftruncate( $file, $offset ) ) || 0 !== fseek( $file, $offset ) ) {
			LocalFiles::close( $file );
			throw new \RuntimeException( 'truncated' );
		}
		return $file;
	}
}
