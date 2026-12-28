<?php
namespace SiteSkiff\Database;

defined( 'ABSPATH' ) || exit;

/** Owns a dedicated mysqli connection. No reconnects or WordPress queries in the transaction. */
final class Capture {
	private const PAGE = 256;

	public function __construct( private \mysqli $db, private string $prefix ) {
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $prefix ) ) {
			throw new \RuntimeException( 'unsupported_database' );
		}
		if ( ! $db->set_charset( 'utf8mb4' ) ) {
			throw new \RuntimeException( 'database_io' );
		}
		$this->execute( "SET SESSION time_zone = '+00:00'" );
		$this->execute( 'SET SESSION lock_wait_timeout = 5' );
	}

	private function execute( string $sql ): void {
		if ( true !== $this->db->query( $sql ) ) {
			throw new \RuntimeException( 'database_io' );
		}
	}

	private function rows( string $sql ): array {
		$result = $this->db->query( $sql );
		if ( ! $result instanceof \mysqli_result ) {
			throw new \RuntimeException( 'database_io' );
		}
		try {
			return $result->fetch_all( MYSQLI_ASSOC );
		} finally {
			$result->free();
		}
	}

	private static function quote( string $id ): string {
		return '`' . str_replace( '`', '``', $id ) . '`';
	}

	private static function group( string $logical ): string {
		return match ( true ) {
			in_array( $logical, array( 'posts', 'postmeta', 'comments', 'commentmeta', 'terms', 'termmeta', 'term_taxonomy', 'term_relationships', 'links' ), true ) => 'Content',
			in_array( $logical, array( 'users', 'usermeta' ), true ) => 'Accounts',
			'options' === $logical => 'Settings',
			str_starts_with( $logical, 'wc_' ), str_starts_with( $logical, 'woocommerce_' ) => 'Commerce',
			default => 'Extensions',
		};
	}

	public function catalog(): array {
		$tables = array();
		$sql = 'SELECT TABLE_NAME AS name, ENGINE AS engine, DATA_LENGTH AS bytes, TABLE_ROWS AS estimated FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\' ORDER BY TABLE_NAME';
		foreach ( $this->rows( $sql ) as $row ) {
			$name = $row['name'];
			$logical = substr( $name, strlen( $this->prefix ) );
			if ( ! str_starts_with( $name, $this->prefix ) || ! preg_match( '/^[a-zA-Z0-9_]+$/D', $logical ) ||
				preg_match( '/^(?:siteskiff_|ss_|[0-9]+_)/i', $logical ) ) {
				continue;
			}
			$tables[ $name ] = array(
				'name' => $name, 'engine' => $row['engine'], 'group' => self::group( $logical ),
				'bytes' => null === $row['bytes'] ? null : (int) $row['bytes'],
				'estimated' => null === $row['estimated'] ? null : (int) $row['estimated'],
				'enabled' => 'InnoDB' === $row['engine'],
			);
		}
		return $tables;
	}

	private function schema( string $table ): array {
		$quoted = self::quote( $table );
		$create = $this->rows( "SHOW CREATE TABLE $quoted" )[0]['Create Table'] ?? '';
		if ( ! preg_match( '/\) ENGINE=InnoDB\b/i', $create ) ) {
			throw new \RuntimeException( 'schema_changed' );
		}
		$columns = array();
		foreach ( $this->rows( "SHOW FULL COLUMNS FROM $quoted" ) as $column ) {
			$columns[ $column['Field'] ] = array(
				'name' => $column['Field'], 'sql_type' => $column['Type'], 'nullable' => 'YES' === $column['Null'],
				'collation' => $column['Collation'], 'extra' => $column['Extra'],
			);
		}
		$primary = array();
		$numeric = true;
		foreach ( $this->rows( "SHOW INDEX FROM $quoted" ) as $key ) {
			if ( 'PRIMARY' === $key['Key_name'] ) {
				$name = $key['Column_name'];
				$primary[ (int) $key['Seq_in_index'] ] = $name;
				$numeric = $numeric && preg_match( '/^(tinyint|smallint|mediumint|int|bigint)\b/i', $columns[ $name ]['sql_type'] );
			}
		}
		ksort( $primary );
		return array(
			'columns' => array_values( $columns ), 'primary' => array_values( $primary ),
			'ddl_base64' => base64_encode( $create ), 'method' => $primary && $numeric ? 'keyset' : 'stream',
		);
	}

	private function write_table( Stream $writer, string $table, array $schema ): void {
		$names = array_column( $schema['columns'], 'name' );
		$columns = implode( ',', array_map( self::quote(...), $names ) );
		$base = 'SELECT ' . $columns . ' FROM ' . self::quote( $table );
		$keys = implode( ',', array_map( self::quote(...), $schema['primary'] ) );
		$positions = array_map( static fn( $k ) => array_search( $k, $names, true ), $schema['primary'] );
		$paged = 'keyset' === $schema['method'];
		$after = '';
		do {
			$sql = $base . $after . ( $paged ? " ORDER BY $keys LIMIT " . self::PAGE : '' );
			$rows = $this->db->query( $sql, MYSQLI_USE_RESULT );
			if ( ! $rows instanceof \mysqli_result ) {
				throw new \RuntimeException( 'database_io' );
			}
			$count = 0;
			try {
				while ( null !== ( $row = $rows->fetch_row() ) ) {
					if ( false === $row ) {
						throw new \RuntimeException( 'database_io' );
					}
					$writer->row( $row );
					++$count;
					if ( $paged && self::PAGE === $count ) {
						$literals = array();
						foreach ( $positions as $index ) {
							$literal = (string) $row[ $index ];
							if ( ! preg_match( '/^-?[0-9]{1,20}$/D', $literal ) ) {
								throw new \RuntimeException( 'invalid_cursor' );
							}
							$literals[] = $literal;
						}
						$after = " WHERE ($keys) > (" . implode( ',', $literals ) . ')';
					}
				}
				if ( $this->db->errno ) {
					throw new \RuntimeException( 'database_io' );
				}
			} finally {
				$rows->free();
			}
		} while ( $paged && self::PAGE === $count );
	}

	public function export( array $names, $file ): array {
		$catalog = $this->catalog();
		if ( ! $names || ! array_is_list( $names ) ) {
			throw new \InvalidArgumentException();
		}
		$selected = array();
		foreach ( $names as $name ) {
			if ( ! is_string( $name ) || empty( $catalog[ $name ]['enabled'] ) || isset( $selected[ $name ] ) ) {
				throw new \InvalidArgumentException();
			}
			$selected[ $name ] = $this->schema( $name );
		}
		$session = $this->db->thread_id;
		$this->execute( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
		$this->execute( 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY' );
		try {
			// Obtain table metadata locks before reading column definitions.
			foreach ( $names as $name ) {
				$this->rows( 'SELECT 1 FROM ' . self::quote( $name ) . ' LIMIT 0' );
			}
			$writer = new Stream( $file, array(
				'prefix' => $this->prefix, 'tables' => $names, 'server' => $this->db->server_info,
				'time' => gmdate( 'c' ), 'timezone' => 'UTC', 'consistency' => 'innodb-snapshot',
			) );
			foreach ( $names as $name ) {
				$schema = $this->schema( $name );
				if ( $schema['columns'] !== $selected[ $name ]['columns'] || $schema['primary'] !== $selected[ $name ]['primary'] ) {
					throw new \RuntimeException( 'schema_changed' );
				}
				$writer->table( $name, $schema );
				$this->execute( 'SET SESSION character_set_results = binary' );
				$this->write_table( $writer, $name, $schema );
				$this->execute( 'SET SESSION character_set_results = utf8mb4' );
				if ( $session !== $this->db->thread_id || $this->schema( $name )['columns'] !== $schema['columns'] ) {
					throw new \RuntimeException( 'schema_changed' );
				}
			}
			if ( ! $this->db->commit() ) {
				throw new \RuntimeException( 'database_io' );
			}
		} catch ( \Throwable $error ) {
			try {
				$this->db->rollback();
			} catch ( \Throwable ) {
				// Connection loss also invalidates the transaction. Never reconnect here.
			}
			throw $error;
		}
		return $writer->complete();
	}
}
