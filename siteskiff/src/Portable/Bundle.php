<?php
namespace SiteSkiff\Portable;

use SiteSkiff\LocalFiles;
use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

/** ZIP64-capable transport. Only numbered stored entries and a final manifest. */
final class Bundle {
	public const PART = 4194304;
	public const MAX_PARTS = 32768;
	public const STREAMS = array( 'files' => 'snapshot.ssk', 'database' => 'portable.ssdb' );

	private static function demand( bool $ok ): void {
		if ( ! $ok ) {
			throw new \RuntimeException( 'package_error' );
		}
	}

	public static function name( int $ordinal ): string {
		return sprintf( 'parts/%06d.bin', $ordinal );
	}

	public function publish( string $dir, array $manifest ): int {
		$path = $dir . '/package.tmp';
		$zip = new \ZipArchive();
		self::demand( ! is_link( $path ) && true === $zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) );
		$parts = array();
		try {
			foreach ( self::STREAMS as $stream => $filename ) {
				$source = $dir . '/' . $filename;
				$fp = Vault::open( $source, 'rb' );
				try {
					$size = fstat( $fp )['size'];
					self::demand( $size > 0 && $size === $manifest['streams'][ $stream ]['bytes'] );
					$hash = hash_init( 'sha256' );
					for ( $offset = 0; $offset < $size; $offset += $length ) {
						$ordinal = count( $parts ) + 1;
						self::demand( $ordinal <= self::MAX_PARTS );
						$length = min( self::PART, $size - $offset );
						$bytes = stream_get_contents( $fp, $length );
						self::demand( false !== $bytes && strlen( $bytes ) === $length );
						hash_update( $hash, $bytes );
						$name = self::name( $ordinal );
						self::demand( $zip->addFile( $source, $name, $offset, $length ) && $zip->setCompressionName( $name, \ZipArchive::CM_STORE ) );
						$parts[] = array( 'ordinal' => $ordinal, 'stream' => $stream, 'offset' => $offset, 'bytes' => $length, 'sha256' => hash( 'sha256', $bytes ) );
						unset( $bytes );
					}
					self::demand( hash_final( $hash ) === $manifest['streams'][ $stream ]['sha256'] );
				} finally {
					LocalFiles::close( $fp );
				}
			}
			$manifest['parts'] = $parts;
			$json = json_encode( $manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
			self::demand( strlen( $json ) <= 8388608 && $zip->addFromString( 'manifest.json', $json ) && $zip->setCompressionName( 'manifest.json', \ZipArchive::CM_STORE ) );
			self::demand( $zip->close() );
			self::demand( true === $zip->open( $path, \ZipArchive::RDONLY ) );
			self::demand( count( $parts ) + 1 === $zip->numFiles && $zip->getFromName( 'manifest.json' ) === $json );
			foreach ( $parts as $part ) {
				$bytes = $zip->getFromName( self::name( $part['ordinal'] ) );
				self::demand( false !== $bytes && strlen( $bytes ) === $part['bytes'] && hash( 'sha256', $bytes ) === $part['sha256'] );
				unset( $bytes );
			}
			self::demand( $zip->close() );
			$fp = Vault::open( $path, 'r+b' );
			try {
				Vault::sync( $fp );
				$length = fstat( $fp )['size'];
			} finally {
				LocalFiles::close( $fp );
			}
			self::demand( LocalFiles::publish( $path, $dir . '/site.ssk.zip' ) );
			return $length;
		} finally {
			unset( $zip );
			if ( is_file( $path ) ) {
				LocalFiles::remove( $path );
			}
		}
	}
}
