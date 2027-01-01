<?php
namespace SiteSkiff\Rebuild;

use SiteSkiff\Import\Streams;
use SiteSkiff\Lab\{PrivateFile, ReplicaBatch, ReplicaMap};

defined( 'ABSPATH' ) || exit;

/** Only operator-provisioned tables. Never evaluate an archive's SQL or PHP. */
final class Rows {
	private array $schema = array();
	private int $packet;

	public function __construct( private \mysqli $db, private string $prefix ) {
		$db->set_charset( 'utf8mb4' );
		$db->query( "SET SESSION time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'" );
		$this->packet = (int) $db->query( 'SELECT @@max_allowed_packet' )->fetch_row()[0];
		PrivateFile::check( '1' === $db->query( "SELECT GET_LOCK(CONCAT('ssk_',SHA1(DATABASE())),0)" )->fetch_row()[0], 'busy' );
	}

	private static function id( string $id ): string {
		PrivateFile::check( (bool) preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $id ), 'identifier' );
		return "`$id`";
	}

	public function prepare( array $names ): string {
		$db = $this->db;
		$tables = $db->query( 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()' );
		$actual = array_column( $tables->fetch_all(), 0 );
		sort( $names );
		sort( $actual );
		PrivateFile::check( $actual === $names, 'table_inventory' );
		foreach ( array( 'posts', 'postmeta', 'comments', 'commentmeta', 'links', 'options', 'terms', 'termmeta',
			'term_taxonomy', 'term_relationships', 'users', 'usermeta' ) as $suffix ) {
			PrivateFile::check( in_array( $this->prefix . $suffix, $names, true ), 'missing_table' );
		}
		PrivateFile::check( ! $db->query( 'SHOW TRIGGERS' )->num_rows, 'triggers' );
		foreach ( $names as $name ) {
			$id = self::id( $name );
			PrivateFile::check( ! $db->query( "SELECT 1 FROM $id LIMIT 1 LOCK IN SHARE MODE" )->num_rows, 'occupied' );
			$ddl = $db->query( "SHOW CREATE TABLE $id" )->fetch_row()[1];
			PrivateFile::check( str_contains( $ddl, ') ENGINE=InnoDB' ) && ! preg_match( '/FOREIGN KEY|PARTITION BY/i', $ddl ), 'schema' );
			$keys = $columns = $text = array();
			foreach ( $db->query( "SHOW FULL COLUMNS FROM $id" ) as $column ) {
				$key = $column['Field'];
				self::id( $key );
				PrivateFile::check( ! preg_match( '/VIRTUAL|STORED|INVISIBLE/i', $column['Extra'] ), 'generated' );
				$columns[ $key ] = array( $column['Type'], 'YES' === $column['Null'] );
				if ( $column['Collation'] ) {
					$text[] = $key;
				}
			}
			foreach ( $db->query( "SHOW INDEX FROM $id" ) as $index ) {
				if ( 'PRIMARY' === $index['Key_name'] ) {
					$keys[ (int) $index['Seq_in_index'] ] = $index['Column_name'];
				}
			}
			ksort( $keys );
			PrivateFile::check( (bool) $keys, 'primary_required' );
			$keys = array_values( $keys );
			$this->schema[ $name ] = compact( 'ddl', 'columns', 'text', 'keys' );
		}
		return hash( 'sha256', serialize( $this->schema ) );
	}

	/** Plan and write use the same transformations, even for a table with zero rows. */
	public function replay( string $path, array $manifest, string $url, bool $write ): array {
		$scope = $manifest['scope'];
		$pair = array( 'home' => $scope['home'], 'siteurl' => $scope['siteurl'], 'route' => $scope['home'], 'table' => $this->prefix . 'options' );
		$map = new ReplicaMap( $this->prefix, array( 1 => $pair ), array( 1 => $url ), 1, false );
		$batch = null;
		$expected = $totals = array();
		$omitted = 0;
		$start = function ( $logical, $columns, $record ) use ( &$batch, &$expected, &$totals, $write ) {
			$batch?->flush();
			$name = $this->prefix . $logical;
			$meta = $this->schema[ $name ];
			PrivateFile::check( $record['name'] === $name && array_keys( $meta['columns'] ) === $columns &&
				$meta['keys'] === $record['primary'] && 'keyset' === $record['method'], 'schema_mismatch' );
			foreach ( $record['columns'] as $column ) {
				PrivateFile::check( $meta['columns'][ $column['name'] ] === array( $column['sql_type'], $column['nullable'] ), 'column_mismatch' );
			}
			$expected[ $name ] = hash_init( 'sha256' );
			$totals[ $name ] = 0;
			if ( $write ) {
				$batch = new ReplicaBatch( $this->db, self::id( $name ), count( $columns ), $this->packet );
			}
		};
		$consume = function ( $logical, $row, $prefix ) use ( $map, &$batch, &$expected, &$totals, &$omitted ) {
			$name = $prefix . $logical;
			$row = $map->row( $name, $row, $this->schema[ $name ]['text'] );
			if ( null === $row ) {
				++$omitted;
				return;
			}
			++$totals[ $name ];
			hash_update( $expected[ $name ], serialize( array_values( $row ) ) );
			$batch?->append( $row );
		};
		$report = Streams::rows( $path, $manifest, $consume, $start );
		$batch?->flush();
		PrivateFile::check( $this->prefix === $report['prefix'] && count( $expected ) === count( $this->schema ), 'scope' );
		foreach ( $expected as $name => $hash ) {
			$expected[ $name ] = hash_final( $hash );
			if ( $write ) {
				$this->verify( $name, $expected[ $name ] );
			}
		}
		return array( 'rows' => array_sum( $totals ), 'excluded' => $omitted, 'data' => hash( 'sha256', serialize( $expected ) ) );
	}

	private function verify( string $name, string $expected ): void {
		$order = implode( ',', array_map( self::id(...), $this->schema[ $name ]['keys'] ) );
		$hash = hash_init( 'sha256' );
		$result = $this->db->query( 'SELECT * FROM ' . self::id( $name ) . " ORDER BY $order", MYSQLI_USE_RESULT );
		while ( $row = $result->fetch_row() ) {
			hash_update( $hash, serialize( $row ) );
		}
		$result->free();
		PrivateFile::check( hash_equals( $expected, hash_final( $hash ) ), 'readback' );
	}
}
