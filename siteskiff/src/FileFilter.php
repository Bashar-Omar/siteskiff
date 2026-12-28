<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

/** A whitelist of scalar constraints. No file paths or regular expressions from clients. */
final class FileFilter {
	public static function parse( array $input ): array {
		if ( array_diff( array_keys( $input ), array( 'extensions', 'minimum', 'maximum', 'since' ) ) ) {
			throw new \InvalidArgumentException();
		}
		foreach ( $input as $value ) {
			if ( ! is_string( $value ) || strlen( $value ) > 256 ) {
				throw new \InvalidArgumentException();
			}
		}
		$extensions = array();
		foreach ( explode( ',', strtolower( $input['extensions'] ?? '' ) ) as $item ) {
			$ext = trim( $item );
			if ( '' === $ext ) {
				continue;
			}
			if ( ! preg_match( '/^[0-9a-z]{1,20}$/D', $ext ) ) {
				throw new \InvalidArgumentException();
			}
			$extensions[] = $ext;
		}
		$minimum = self::bytes( $input['minimum'] ?? '', 0 );
		$maximum = self::bytes( $input['maximum'] ?? '', PHP_INT_MAX );
		$since = 0;
		if ( ! empty( $input['since'] ) ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $input['since'], new \DateTimeZone( 'UTC' ) );
			if ( ! $date || $date->format( 'Y-m-d' ) !== $input['since'] ) {
				throw new \InvalidArgumentException();
			}
			$since = $date->getTimestamp();
		}
		if ( $minimum > $maximum ) {
			throw new \InvalidArgumentException();
		}
		return compact( 'extensions', 'minimum', 'maximum', 'since' );
	}

	private static function bytes( string $input, int $default ): int {
		if ( '' === $input ) {
			return $default;
		}
		if ( ! preg_match( '/^[0-9]{1,12}$/D', $input ) ) {
			throw new \InvalidArgumentException();
		}
		return (int) $input * 1024;
	}

	public static function matches( array $filter, string $name, array $stat ): bool {
		return $stat['mtime'] >= $filter['since'] && $stat['size'] >= $filter['minimum'] &&
			$stat['size'] <= $filter['maximum'] && ( ! $filter['extensions'] ||
			in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), $filter['extensions'], true ) );
	}
}
