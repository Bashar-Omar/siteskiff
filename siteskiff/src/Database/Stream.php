<?php
namespace SiteSkiff\Database;
use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

/** SSDB1 is line-delimited data. No executable SQL is run by the reader. */
final class Stream {
	private \HashContext $hash;
	private array $counts = array();
	private ?string $current = null;

	public function __construct( private $file, array $header ) {
		$this->hash = hash_init( 'sha256' );
		$this->record( array( 'type' => 'header', 'format' => 'ssdb/1' ) + $header );
	}

	private function record( array $data ): void {
		$line = json_encode( $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES ) . "\n";
		if ( strlen( $line ) > 16777216 ) {
			throw new \RuntimeException( 'row_too_large' );
		}
		Vault::write( $this->file, $line );
		hash_update( $this->hash, $line );
	}

	public function table( string $name, array $schema ): void {
		$this->current = $name;
		$this->counts[ $name ] = 0;
		$this->record( array( 'type' => 'table', 'name' => $name ) + $schema );
	}

	public function row( array $values ): void {
		$cells = array();
		$bytes = 0;
		foreach ( $values as $value ) {
			$bytes += strlen( (string) $value );
			if ( $bytes > 11534336 ) {
				throw new \RuntimeException( 'row_too_large' );
			}
			$cells[] = null === $value ? null : base64_encode( (string) $value );
		}
		$this->record( array( 'type' => 'row', 'values' => $cells ) );
		++$this->counts[ $this->current ];
	}

	public function complete(): array {
		$digest = hash_final( $this->hash );
		$end = array( 'type' => 'end', 'rows' => $this->counts, 'sha256' => $digest );
		Vault::write( $this->file, json_encode( $end, JSON_THROW_ON_ERROR ) . "\n" );
		Vault::sync( $this->file );
		return $end;
	}
}
