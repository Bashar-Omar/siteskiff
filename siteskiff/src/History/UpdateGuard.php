<?php
namespace SiteSkiff\History;

use SiteSkiff\LocalFiles;

use SiteSkiff\{Archive,Catalog,JobController,Vault};
use SiteSkiff\Restore\Health;

defined( 'ABSPATH' ) || exit;

/** Protect interactive updates initiated by an opted-in administrator on a test site. */
final class UpdateGuard {
	private array $pending = array();

	public function __construct( private JobController $jobs, private Catalog $catalog ) {}

	private function vault(): Vault {
		return $this->jobs->vault( null, 'updates' );
	}

	public static function isolated(): bool {
		return in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true );
	}

	private static function component( array $extra ): string {
		if ( 'update' !== ( $extra['action'] ?? '' ) && ! isset( $extra['temp_backup'] ) ) {
			return '';
		}
		if ( isset( $extra['plugin'] ) ) {
			$file = $extra['plugin'];
			return 'plugins/' . ( str_contains( $file, '/' ) ? dirname( $file ) : $file );
		}
		return isset( $extra['theme'] ) ? 'themes/' . $extra['theme'] : '';
	}

	private static function verify( string $file ): void {
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $file, \ZipArchive::CHECKCONS | \ZipArchive::RDONLY ) ) {
			throw new \RuntimeException( 'zip' );
		}
		try {
			$m = json_decode( $zip->getFromName( 'manifest.json' ), true, 8, JSON_THROW_ON_ERROR );
			if ( $m['skipped'] || empty( $m['sha256'] ) || count( $m['sha256'] ) + 1 !== $zip->numFiles ) {
				throw new \RuntimeException( 'incomplete' );
			}
			foreach ( $m['sha256'] as $name => $hash ) {
				$bytes = $zip->getFromName( $name );
				if ( false === $bytes || ! hash_equals( $hash, hash( 'sha256', $bytes ) ) ) {
					throw new \RuntimeException( 'integrity' );
				}
			}
		} finally {
			$zip->close();
		}
	}

	public function before( $response, array $extra ) {
		if ( true !== $response || ! self::isolated() || ! get_current_user_id() || ! get_user_meta( get_current_user_id(), 'siteskiff_update_guard', true ) ) {
			return $response;
		}
		$key = self::component( $extra );
		if ( ! $key ) {
			return $response;
		}
		try {
			Controller::authorize();
			$items = $this->catalog->select( array( $key ) );
			$this->pending[ $key ] = $this->vault()->locked( static function ( $dir, $s ) use ( $key, $items ) {
				$s ??= array( 'version' => 1, 'copies' => array() );
				$id = bin2hex( random_bytes( 16 ) );
				$file = "$dir/$id.zip";
				try {
					( new Archive() )->build( $items, $file );
					self::verify( $file );
					$hash = hash_file( 'sha256', $file );
					if ( ! $hash ) {
						throw new \RuntimeException();
					}
					$s['copies'][ $id ] = array( 'key' => $key, 'hash' => $hash, 'at' => time(), 'phase' => 'protected' );
					Vault::checkpoint( $dir, $s );
				} catch ( \Throwable $e ) {
					if ( is_file( $file ) ) {
						LocalFiles::remove( $file );
					}
					throw $e;
				}
				return $id;
			} );
			return $response;
		} catch ( \Throwable ) {
			return new \WP_Error( 'siteskiff_guard', 'SiteSkiff could not verify a complete component backup. Update stopped.' );
		}
	}

	public function after( $response, array $extra ) {
		$id = $this->pending[ self::component( $extra ) ] ?? '';
		if ( true === $response && $id ) {
			try {
				$this->vault()->locked( static function ( $dir, $s ) use ( $id ) {
					if ( isset( $s['copies'][ $id ] ) ) {
						$s['copies'][ $id ]['phase'] = 'installed';
						Vault::checkpoint( $dir, $s );
					}
				} );
			} catch ( \Throwable ) {
				// A failed checkpoint leaves the original protected.
			}
		}
		return $response;
	}

	public function copies(): array {
		return $this->vault()->locked( static fn( $dir, $s ) => array_reverse( $s['copies'] ?? array(), true ) );
	}

	public function run( string $command, string $id ): void {
		$this->vault()->locked( static function ( $dir, $s ) use ( $command, $id ) {
			if ( ! isset( $s['copies'][ $id ] ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
				throw new \RuntimeException( 'missing' );
			}
			$file = "$dir/$id.zip";
			$copy = $s['copies'][ $id ];
			if ( is_link( $file ) || ! hash_equals( $copy['hash'], hash_file( 'sha256', $file ) ) ) {
				throw new \RuntimeException( 'integrity' );
			}
			if ( 'component' === $command ) {
				\SiteSkiff\AdminRequest::private_response();
				header( 'Content-Type: application/zip' );
				header( 'Content-Disposition: attachment; filename="before-' . $id . '.zip"' );
				LocalFiles::send( $file );
				return;
			}
			if ( 'probe' === $command && self::isolated() && 'installed' === $copy['phase'] ) {
				$s['copies'][ $id ]['checks'] = Health::probe( array( 'plan' => array( 'images' => array() ) ) );
				$s['copies'][ $id ]['phase'] = 'passed';
				Vault::checkpoint( $dir, $s );
				return;
			}
			if ( 'release' === $command && 'passed' === $copy['phase'] ) {
				unset( $s['copies'][ $id ] );
				Vault::checkpoint( $dir, $s );
				LocalFiles::remove( $file );
				return;
			}
			throw new \RuntimeException( 'protected' );
		} );
	}
}
