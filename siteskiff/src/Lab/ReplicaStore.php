<?php
namespace SiteSkiff\Lab;

defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__ ) . '/Database/Connection.php';

/** Source and destination must be dedicated sibling schemas on a disposable loopback server. */
final class ReplicaStore {
	private \mysqli $reader;
	private \mysqli $writer;
	private array $tables = array();
	private int $packet;
	private int $allocated = 0;
	public ReplicaMap $map;

	public function __construct( private string $target, private string $prefix, array $sites ) {
		PrivateFile::check( (bool) preg_match( '/^127\.0\.0\.1(?::\d{1,5})?$/D', DB_HOST )
			&& preg_match( '/^ssk_clone_[a-z0-9_]{1,48}$/D', $target ) && 0 !== strcasecmp( DB_NAME, $target ), 'database' );
		self::id( DB_NAME );
		self::id( $prefix );
		$this->reader = self::connect( DB_NAME, DB_USER, DB_PASSWORD );
		$this->writer = self::connect( $target, DB_USER, DB_PASSWORD );
		$this->packet = (int) $this->writer->query( 'SELECT @@max_allowed_packet' )->fetch_row()[0];
		$this->snapshot();
		$this->map = $this->mapping( $sites );
	}

	public function allocatedBytes(): int {
		return $this->allocated;
	}

	/** Re-open the consistent view to catch writes since planning, including new tables. */
	public function assertUnchanged( array $expected ): void {
		$this->reader->commit();
		$this->snapshot();
		PrivateFile::check( $expected === $this->scan( true ), 'source_drift' );
	}

	private function snapshot(): void {
		$this->tables = array();
		$this->allocated = 0;
		$this->reader->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
		$this->reader->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY' );
		$this->discover();
	}

	public function close(): void {
		$this->reader->close();
		$this->writer->close();
	}

	public static function connect( string $name, string $user, string $password ): \mysqli {
		$port = (int) ( explode( ':', DB_HOST )[1] ?? 3306 );
		$db = \SiteSkiff\Database\Connection::open( '127.0.0.1', $user, $password, $name, $port );
		$db->set_charset( 'utf8mb4' );
		$db->query( "SET SESSION time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'" );
		return $db;
	}

	private static function id( string $name ): string {
		PrivateFile::check( (bool) preg_match( '/^[a-zA-Z0-9_]{1,64}$/D', $name ), 'identifier' );
		return chr( 96 ) . $name . chr( 96 );
	}

	private function discover(): void {
		foreach ( array( $this->reader, $this->writer ) as $db ) {
			PrivateFile::check( 0 === $db->query( 'SHOW TRIGGERS' )->num_rows, 'triggers' );
		}
		$list = $this->reader->query( 'SHOW TABLE STATUS' );
		while ( $item = $list->fetch_assoc() ) {
			$this->allocated += (int) $item['Data_length'] + (int) $item['Index_length'];
			$name = $item['Name'];
			$table = self::id( $name );
			PrivateFile::check( str_starts_with( $name, $this->prefix ) && 'InnoDB' === $item['Engine'], 'dedicated_schema' );
			$ddl = $this->reader->query( "SHOW CREATE TABLE $table" )->fetch_row()[1];
			PrivateFile::check( ! preg_match( '/FOREIGN KEY|TABLESPACE|DATA DIRECTORY|INDEX DIRECTORY|PARTITION BY/i', $ddl ), 'schema' );
			$text = $pk = array();
			$columns = $this->reader->query( "SHOW FULL COLUMNS FROM $table" );
			while ( $col = $columns->fetch_assoc() ) {
				self::id( $col['Field'] );
				PrivateFile::check( ! preg_match( '/(?:VIRTUAL|STORED|PERSISTENT|INVISIBLE)/i', $col['Extra'] ), 'column' );
				if ( preg_match( '/^(?:var)?char|text|^json/i', $col['Type'] ) ) {
					$text[] = $col['Field'];
				}
			}
			$keys = $this->reader->query( "SHOW INDEX FROM $table WHERE Key_name='PRIMARY'" );
			while ( $key = $keys->fetch_assoc() ) {
				$pk[ $key['Seq_in_index'] ] = self::id( $key['Column_name'] );
			}
			PrivateFile::check( ! empty( $pk ), 'primary_key' );
			ksort( $pk );
			$this->tables[ $name ] = array(
				'order' => implode( ',', $pk ), 'text' => $text, 'next' => $item['Auto_increment'], 'shape' => self::shape( $ddl ), 'schema' => hash( 'sha256', $ddl ),
			);
		}
		ksort( $this->tables );
	}

	private static function shape( string $ddl ): string {
		// Normalize only the server's trailing table option, never a column default.
		return hash( 'sha256', preg_replace( '/\n\) ENGINE=InnoDB AUTO_INCREMENT=[0-9]+ /', "\n) ENGINE=InnoDB ", $ddl ) );
	}

	private function prepareSequence( string $table, array $meta ): void {
		if ( null === $meta['next'] ) {
			return;
		}
		$ddl = $this->writer->query( "SHOW CREATE TABLE $table" )->fetch_row()[1];
		if ( $meta['schema'] === hash( 'sha256', $ddl ) ) {
			return;
		}
		// DDL commits separately. Repair only an exact, empty, in-flight table.
		PrivateFile::check( self::shape( $ddl ) === $meta['shape'] && ctype_digit( (string) $meta['next'] )
			&& ! $this->writer->query( "SELECT 1 FROM $table LIMIT 1" )->num_rows, 'schema_mismatch' );
		$this->writer->query( "ALTER TABLE $table AUTO_INCREMENT=" . $meta['next'] );
	}

	private function mapping( array $sites ): ReplicaMap {
		global $wpdb;
		if ( ! is_multisite() ) {
			$pair = $this->siteOptions( $this->prefix . 'options' );
			$pair['route'] = $pair['home'];
			return new ReplicaMap( $this->prefix, array( 1 => $pair ), $sites, 1, false );
		}
		$main = (int) get_main_site_id();
		$network = self::id( $this->prefix . 'site' );
		$blogs = self::id( $this->prefix . 'blogs' );
		$nets = $this->reader->query( "SELECT id FROM $network" )->fetch_all();
		PrivateFile::check( 1 === count( $nets ) && (int) $nets[0][0] === get_current_network_id(), 'single_network' );
		$rows = $this->reader->query( "SELECT blog_id,site_id,domain,path FROM $blogs ORDER BY blog_id" );
		$source = array();
		while ( $row = $rows->fetch_assoc() ) {
			$id = (int) $row['blog_id'];
			PrivateFile::check( (int) $row['site_id'] === get_current_network_id(), 'network' );
			$name = $wpdb->get_blog_prefix( $id ) . 'options';
			$pair = $this->siteOptions( $name );
			$pair['route'] = ( \SiteSkiff\Import\Rewrite::parts( $pair['home'] )['scheme'] ?? '' ) . '://' . $row['domain'] . $row['path'];
			$source[ $id ] = $pair;
		}
		return new ReplicaMap( $this->prefix, $source, $sites, $main );
	}

	private function siteOptions( string $name ): array {
		$table = self::id( $name );
		$options = $this->reader->query( "SELECT option_name,option_value FROM $table WHERE option_name IN ('home','siteurl','upload_path','upload_url_path')" );
		$pair = array_column( $options->fetch_all( MYSQLI_ASSOC ), 'option_value', 'option_name' );
		PrivateFile::check( empty( $pair['upload_path'] ) && empty( $pair['upload_url_path'] ) && ! empty( $pair['home'] ) && ! empty( $pair['siteurl'] ), 'custom_layout' );
		$pair['table'] = $name;
		return $pair;
	}

	public function destinations(): array {
		$names = array_column( $this->writer->query( 'SHOW TABLES' )->fetch_all(), 0 );
		sort( $names, SORT_STRING );
		return $names;
	}

	public function lock(): void {
		$key = 'siteskiff_' . substr( hash( 'sha256', $this->target ), 0, 40 );
		PrivateFile::check( '1' === $this->writer->query( "SELECT GET_LOCK('$key',0)" )->fetch_row()[0], 'locked' );
	}

	/** Hash the exact transformed string/null tuples. Never materialize an entire table. */
	private function stream( string $name, bool $source, bool $write ): array {
		$table = self::id( $name );
		$meta = $this->tables[ $name ];
		$db = $source ? $this->reader : $this->writer;
		if ( ! $source ) {
			$definition = $db->query( "SHOW CREATE TABLE $table" )->fetch_row()[1];
			PrivateFile::check( hash_equals( $meta['schema'], hash( 'sha256', $definition ) ), 'schema_mismatch' );
		}
		$rows = $db->query( "SELECT * FROM $table ORDER BY " . $meta['order'], MYSQLI_USE_RESULT );
		$inserts = null;
		$hash = hash_init( 'sha256' );
		$count = 0;
		while ( $row = $rows->fetch_assoc() ) {
			$row = $source ? $this->map->row( $name, $row, $meta['text'] ) : $row;
			if ( null === $row ) {
				continue;
			}
			hash_update( $hash, serialize( $row ) );
			++$count;
			if ( $write ) {
				$inserts ??= new ReplicaBatch( $this->writer, $table, count( $row ), $this->packet );
				$inserts->append( $row );
			}
		}
		$rows->free();
		$inserts?->flush();
		return array( 'rows' => $count, 'sha256' => hash_final( $hash ), 'schema' => $meta['schema'] );
	}

	public function scan( bool $source ): array {
		if ( ! $source ) {
			PrivateFile::check( $this->destinations() === array_keys( $this->tables ), 'table_set' );
		}
		$result = array();
		foreach ( $this->tables as $name => $meta ) {
			$result[ $name ] = $this->stream( $name, $source, false );
		}
		return $result;
	}

	public function copy( array $expected, ?ReplicaJournal $journal = null, int $batch = PHP_INT_MAX ): int {
		$actual = $this->destinations();
		PrivateFile::check( $journal || ! $actual, 'occupied_database' );
		$names = array_keys( $this->tables );
		$done = $journal ? $journal->completed( $names, $actual ) : 0;
		foreach ( $names as $index => $name ) {
			$table = self::id( $name );
			$meta = $this->tables[ $name ];
			if ( $index < $done ) {
				PrivateFile::check( $this->stream( $name, false, false ) === $expected[ $name ], 'table_drift' );
				continue;
			}
			if ( 0 === $batch-- ) {
				break;
			}
			$journal?->save( $done, $name );
			if ( isset( $actual[ $index ] ) ) {
				// A crash can leave a committed table or an empty one after transaction rollback.
				$this->prepareSequence( $table, $meta );
				$current = $this->stream( $name, false, false );
				if ( $current === $expected[ $name ] ) {
					++$done;
					$journal?->save( $done, null );
					continue;
				}
				PrivateFile::check( 0 === $current['rows'], 'table_drift' );
			} else {
				$this->writer->query( "CREATE TABLE $table LIKE " . self::id( DB_NAME ) . '.' . $table );
				$this->prepareSequence( $table, $meta );
			}
			$this->writer->begin_transaction();
			try {
				PrivateFile::check( $this->stream( $name, true, true ) === $expected[ $name ] && $this->stream( $name, false, false ) === $expected[ $name ], 'table_mismatch' );
				$this->writer->commit();
			} catch ( \Throwable $e ) {
				$this->writer->rollback();
				throw $e;
			}
			++$done;
			$journal?->save( $done, null );
		}
		return $done;
	}
}
