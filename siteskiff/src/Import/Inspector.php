<?php
namespace SiteSkiff\Import;

use SiteSkiff\LocalFiles;
use SiteSkiff\Vault;
use SiteSkiff\Portable\Bundle;

defined( 'ABSPATH' ) || exit;

final class Inspector {
	private function member( \ZipArchive $zip, int $index, string $name, int $limit ): string {
		$info = $zip->statIndex( $index );
		Streams::check( $info && $info['name'] === $name && $info['size'] > 0 && $info['size'] <= $limit &&
			$info['size'] === $info['comp_size'] && 0 === $info['comp_method'] && empty( $info['encryption_method'] ) );
		$data = @$zip->getFromIndex( $index, $limit );
		Streams::check( is_string( $data ) && strlen( $data ) === $info['size'] );
		return $data;
	}

	public function unpack( string $dir, bool $unlocked = false ): array {
		$zip = new \ZipArchive();
		Streams::check( true === $zip->open( $dir . ( $unlocked ? '/unlocked.bin' : '/incoming.bin' ), \ZipArchive::RDONLY | \ZipArchive::CHECKCONS ) );
		try {
			$n = $zip->numFiles - 1;
			Streams::check( $n >= 2 && $n <= Bundle::MAX_PARTS );
			$json = $this->member( $zip, $n, 'manifest.json', 8388608 );
			$m = json_decode( $json, true, 16, JSON_THROW_ON_ERROR );
			Streams::check( 'siteskiff/1-alpha' === ( $m['format'] ?? '' ) && 'best-effort' === $m['consistency'] &&
				preg_match( '/^[a-f0-9]{32}$/D', $m['snapshot'] ) && array_is_list( $m['parts'] ) && $n === count( $m['parts'] ) &&
				array_keys( $m['streams'] ) === array_keys( Bundle::STREAMS ) && $m['core']['required'] === $m['scope']['wordpress'] );
			$i = 0;
			foreach ( Bundle::STREAMS as $stream => $ignore ) {
				$entry = $m['streams'][ $stream ];
				Streams::check( is_int( $entry['bytes'] ) && $entry['bytes'] > 0 );
				$hash = hash_init( 'sha256' );
				$out = Vault::open( $dir . '/' . $stream . '.bin', 'wb' );
				try {
					for ( $offset = 0; $offset < $entry['bytes']; $offset += $size ) {
						$size = min( Bundle::PART, $entry['bytes'] - $offset );
						$part = $m['parts'][ $i ] ?? array();
						Streams::check( ( $part['ordinal'] ?? null ) === $i + 1 && $part['stream'] === $stream && $part['offset'] === $offset && $part['bytes'] === $size );
						$data = $this->member( $zip, $i, Bundle::name( $i + 1 ), $size );
						Streams::check( strlen( $data ) === $size && hash( 'sha256', $data ) === $part['sha256'] );
						hash_update( $hash, $data );
						Vault::write( $out, $data );
						unset( $data );
						++$i;
					}
					Streams::check( hash_final( $hash ) === $entry['sha256'] );
					Vault::sync( $out );
				} finally {
					LocalFiles::close( $out );
				}
			}
			Streams::check( $i === $n );
			unset( $m['parts'] );
			return $m;
		} finally {
			$zip->close();
		}
	}

	public function inspect( string $dir, array $target, bool $unlocked = false ): array {
		$m = $this->unpack( $dir, $unlocked );
		$rewrite = new Rewrite( $m['scope'], $target );
		$files = Streams::files( $dir . '/files.bin', $m );
		$database = Streams::rows( $dir . '/database.bin', $m, array( $rewrite, 'row' ) );
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false;
		$db = $m['streams']['database']['bytes'];
		$estimate = (int) ceil( 1.2 * ( 2 * $files['bytes'] + 2 * $db + max( $files['bytes'], $db ) ) );
		$report = $files + array(
			'tables' => count( $database['counts'] ), 'rows' => array_sum( $database['counts'] ),
			'old_urls' => $rewrite->old, 'new_urls' => $rewrite->new, 'prefix_keys' => $rewrite->keys, 'unsupported' => $rewrite->unsupported,
			'prefix_changed' => $database['prefix'] !== $target['prefix'], 'estimated_bytes' => $estimate,
			'db_reserve_estimate' => (int) ceil( 2.4 * $db ), 'storage' => false === $free ? 'unknown' : ( $free >= $estimate ? 'estimated_fit' : 'low' ),
			'core_match' => $m['scope']['wordpress'] === $target['wordpress'], 'identity' => 'keep_destination_accounts',
		);
		return array( 'manifest' => $m, 'report' => $report, 'target' => $target, 'prefix' => $database['prefix'] );
	}
}
