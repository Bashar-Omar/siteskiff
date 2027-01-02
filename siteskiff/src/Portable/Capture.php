<?php
namespace SiteSkiff\Portable;

use SiteSkiff\LocalFiles;
use SiteSkiff\{Database,Vault};

defined( 'ABSPATH' ) || exit;

/** Runs inside the same job lock as the file pipeline. */
final class Capture {
	public function __construct( private Database\Controller $database, private Bundle $bundle ) {}

	public function database( string $dir, array &$state ): void {
		$scope = $state['scope'];
		$core = CoreInventory::report( ABSPATH, defined( 'SITESKIFF_CORE_REFERENCE_DIR' ) ? SITESKIFF_CORE_REFERENCE_DIR : null, $scope['wordpress'] );
		$files = $dir . '/snapshot.ssk';
		$path = $dir . '/portable.ssdb';
		$start = gmdate( 'c' );
		$fp = Vault::open( $path, 'w+b' );
		try {
			$result = $this->database->capture( $scope['tables'], $fp );
			$length = ftell( $fp );
		} finally {
			LocalFiles::close( $fp );
		}
		$finish = gmdate( 'c' );
		if ( array_keys( $result['rows'] ) !== $scope['tables'] || ! $length || $state['written'] !== filesize( $files ) ) {
			throw new \RuntimeException( 'package_error' );
		}
		$state['manifest'] = array(
			'format' => 'siteskiff/1-alpha', 'snapshot' => $state['id'], 'consistency' => 'best-effort',
			'scope' => $scope, 'core' => $core,
			'streams' => array(
				'files' => array(
					'bytes' => $state['written'], 'sha256' => $state['files_digest'],
					'started' => $state['started'], 'finished' => $state['files_finished'],
					'count' => $state['files'], 'skipped' => $state['skipped'],
				),
				'database' => array(
					'bytes' => $length, 'sha256' => hash_file( 'sha256', $path ),
					'started' => $start, 'finished' => $finish, 'rows' => $result['rows'], 'records_sha256' => $result['sha256'],
				),
			),
		);
		$state['phase'] = 'package';
	}

	public function package( string $dir, array &$state ): void {
		$state['package_size'] = $this->bundle->publish( $dir, $state['manifest'] );
		$state['phase'] = 'ready';
	}
}
