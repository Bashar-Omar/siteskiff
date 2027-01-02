<?php
namespace SiteSkiff\Portable;

use SiteSkiff\LocalFiles;
use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

/** Private review report. Never serialize the absolute path or the raw inventory. */
final class Review {
	public static function records( string $dir, array $state ): \Generator {
		$scope = $state['scope'];
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- This is a JSONL report field in the existing format, never a post query.
		yield array( 'include' => $scope['include'], 'exclude' => $scope['omit'], 'tables' => $scope['tables'] );
		foreach ( array( 'inventory' => 'index_size', 'exclusions' => 'exclude_size' ) as $file => $field ) {
			$fp = Vault::open( $dir . '/' . $file, 'rb' );
			try {
				if ( fstat( $fp )['size'] !== $state[ $field ] ) {
					throw new \RuntimeException( 'truncated' );
				}
				while ( false !== ( $line = fgets( $fp ) ) ) {
					$row = json_decode( $line, true, 8, JSON_THROW_ON_ERROR );
					if ( 'inventory' === $file ) {
						yield array( 'file' => $row[1], 'bytes' => $row[2]['size'] );
					} else {
						yield array( 'excluded' => $row[0], 'reason' => $row[1] );
					}
				}
				if ( ftell( $fp ) !== $state[ $field ] ) {
					throw new \RuntimeException( 'truncated' );
				}
			} finally {
				LocalFiles::close( $fp );
			}
		}
		yield array( 'complete' => true, 'files' => $state['files'], 'bytes' => $state['total'], 'skipped' => $state['skipped'] );
	}
}
