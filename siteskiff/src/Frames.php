<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

/** SSF1 file stream. No PHP serialization, executable content or SQL interpretation. */
final class Frames {
	public const BLOCK = 1048576;
	public const MAGIC = "SITESKIFF-FILES/1\n";

	public static function encode( array $metadata, string $data = '' ): string {
		$header = json_encode( $metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES );
		$body = pack( 'N', strlen( $header ) ) . $header . $data;
		return pack( 'N', strlen( $body ) ) . hash( 'sha256', $body, true ) . $body;
	}

	public static function read( $file ): array {
		$prefix = stream_get_contents( $file, 36 );
		if ( 36 !== strlen( $prefix ) ) {
			throw new \RuntimeException( 'truncated' );
		}
		$length = unpack( 'N', $prefix )[1];
		if ( $length < 6 || $length > self::BLOCK + 65536 ) {
			throw new \RuntimeException( 'corrupt' );
		}
		$body = stream_get_contents( $file, $length );
		if ( strlen( $body ) !== $length || ! hash_equals( substr( $prefix, 4 ), hash( 'sha256', $body, true ) ) ) {
			throw new \RuntimeException( 'corrupt' );
		}
		$n = unpack( 'N', $body )[1];
		if ( $n < 2 || $n > $length - 4 ) {
			throw new \RuntimeException( 'corrupt' );
		}
		return array( json_decode( substr( $body, 4, $n ), true, 10, JSON_THROW_ON_ERROR ), $length - 4 - $n, substr( $body, 4 + $n ) );
	}

	public static function file( string $name, int $size, int $offset, string $data ): string {
		$raw = strlen( $data );
		$codec = 'store';
		if ( $raw > 1024 && function_exists( 'gzdeflate' ) && ! preg_match( '/\.(jpe?g|webp|png|gif|avif|mp[34]|mov|woff2?|pdf|webm)$/iD', $name ) ) {
			$compressed = gzdeflate( $data, 1 );
			if ( false !== $compressed && strlen( $compressed ) < $raw ) {
				$data = $compressed;
				$codec = 'deflate';
			}
		}
		return self::encode( compact( 'name', 'size', 'offset', 'raw', 'codec' ), $data );
	}
}
