<?php
namespace SiteSkiff\Lab;

defined( 'ABSPATH' ) || exit;

final class ReplicaSpace {
	public const RESERVE = 16777216;

	public static function report( string $dir, array $files, int $storage ): array {
		$free = self::available( $dir );
		$required = $files['bytes'] + 4096 * $files['files'] + self::RESERVE;
		return array(
			'workspace_free' => $free, 'workspace_estimate' => $required, 'database_allocated' => $storage,
			'fits' => $free >= $required,
		);
	}

	public static function available( string $dir ): int {
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false;
		PrivateFile::check( false !== $free, 'space_unknown' );
		return (int) $free;
	}

	public static function requireBytes( string $dir, int $size ): void {
		PrivateFile::check( self::available( $dir ) >= $size + self::RESERVE, 'low_space' );
	}
}
