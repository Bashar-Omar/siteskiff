<?php
namespace SiteSkiff;

/** Binary writer shared with the standalone SSX utility. Never buffer an entire archive. */
final class StreamWriter {
	public static function write( $stream, string $data ): bool {
		if ( ! is_resource( $stream ) || 'stream' !== get_resource_type( $stream ) ) {
			return false;
		}
		$size = strlen( $data );
		for ( $offset = 0; $offset < $size; $offset += $count ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The caller owns a locked or offline stream. Preserve its offset and detect short writes.
			$count = fwrite( $stream, substr( $data, $offset, 1048576 ) );
			if ( ! $count ) {
				return false;
			}
		}
		return true;
	}
}
