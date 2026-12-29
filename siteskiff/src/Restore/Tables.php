<?php
namespace SiteSkiff\Restore;
use SiteSkiff\Import\{Rewrite,Streams};

defined( 'ABSPATH' ) || exit;

/** Restore one closed core content group. Only the destination defines SQL schema. */
final class Tables {
	public const GROUP = array( 'posts', 'postmeta', 'terms', 'termmeta', 'term_taxonomy', 'term_relationships', 'comments', 'commentmeta' );

	private array $group = self::GROUP;

	public function __construct( private \mysqli $db, private string $prefix, private string $token, private bool $links = false ) {
		if ( $links ) {
			$this->group[] = 'links';
		}
		self::guard( preg_match( '/^[a-zA-Z0-9_]{1,32}$/D', $prefix ) && preg_match( '/^[a-f0-9]{16}$/D', $token ), 'identifier' );
		self::guard( $db->set_charset( 'utf8mb4' ), 'charset' );
		$this->query( "SET SESSION time_zone = '+00:00'" );
		$this->query( "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'" );
		$this->query( 'SET SESSION lock_wait_timeout = 5' );
	}

	public static function guard( $ok, string $reason ): void {
		if ( ! $ok ) {
			throw new \RuntimeException( $reason );
		}
	}

	private function query( string $sql, int $mode = MYSQLI_STORE_RESULT ): \mysqli_result|bool {
		$result = $this->db->query( $sql, $mode );
		self::guard( false !== $result, 'database' );
		return $result;
	}

	private function name( string $key, string $slot ): string {
		$i = array_search( $key, $this->group, true );
		self::guard( false !== $i && in_array( $slot, array( 'live', 'shadow', 'copy', 'prior' ), true ), 'identifier' );
		return 'live' === $slot ? $this->prefix . $key : $this->prefix . 'ss_' . $this->token . '_' . $slot . $i;
	}

	public function commerce_guard( array $state ): void {
		foreach ( $state['manifest']['scope']['tables'] as $name ) {
			self::guard( ! preg_match( '/^(woocommerce_|wc_)/i', substr( $name, strlen( $state['prefix'] ) ) ), 'commerce' );
		}
		$wc = $this->prefix . 'wc_orders';
		$legacy = $this->prefix . 'woocommerce_order_items';
		self::guard( ! $this->query( "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('$wc','$legacy') LIMIT 1" )->num_rows, 'commerce' );
		$table = $this->name( 'posts', 'live' );
		self::guard( ! $this->query( "SELECT 1 FROM $table WHERE post_type IN ('shop_order','shop_order_refund','shop_subscription','product','product_variation') LIMIT 1" )->num_rows, 'commerce' );
	}

	private function exists( string $name ): bool {
		return (bool) $this->query( "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$name'" )->num_rows;
	}

	private function schema( string $name ): array {
		$ddl = $this->query( "SHOW CREATE TABLE $name" )->fetch_row()[1];
		self::guard( str_contains( $ddl, 'ENGINE=InnoDB' ) && ! preg_match( '/FOREIGN KEY|GENERATED ALWAYS|PARTITION BY|DATA DIRECTORY/i', $ddl ), 'schema' );
		$columns = array_column( $this->query( "SHOW COLUMNS FROM $name" )->fetch_all( MYSQLI_ASSOC ), 'Field' );
		$keys = array();
		foreach ( $this->query( "SHOW INDEX FROM $name" )->fetch_all( MYSQLI_ASSOC ) as $index ) {
			if ( 'PRIMARY' === $index['Key_name'] ) {
				$keys[ $index['Seq_in_index'] ] = $index['Column_name'];
			}
		}
		ksort( $keys );
		self::guard( $keys && ! array_filter( $columns, static fn( $c ) => ! preg_match( '/^[a-zA-Z0-9_]+$/D', $c ) ), 'schema' );
		return array( $columns, array_values( $keys ), preg_replace( '/ AUTO_INCREMENT=[0-9]+/', '', substr( $ddl, strpos( $ddl, '(' ) ) ) );
	}

	/** Deterministic fingerprints include schema, primary-key order, nulls and binary strings. */
	public function fingerprint( string $slot ): array {
		$result = array();
		foreach ( $this->group as $key ) {
			$name = $this->name( $key, $slot );
			[ , $keys, $ddl ] = $this->schema( $name );
			$hash = hash_init( 'sha256' );
			hash_update( $hash, $ddl );
			$rows = $this->query( "SELECT * FROM $name ORDER BY " . implode( ',', $keys ), MYSQLI_USE_RESULT );
			$count = 0;
			try {
				while ( null !== ( $row = $rows->fetch_row() ) ) {
					self::guard( is_array( $row ), 'read' );
					hash_update( $hash, serialize( $row ) );
					++$count;
				}
				self::guard( ! $this->db->errno, 'read' );
			} finally {
				$rows->free();
			}
			$result[ $key ] = array( $count, hash_final( $hash ) );
		}
		return $result;
	}

	public function prepare( string $dir, array $state ): array {
		$this->commerce_guard( $state );
		$m = $state['manifest'];
		foreach ( $this->group as $key ) {
			self::guard( in_array( $state['prefix'] . $key, $m['scope']['tables'], true ), 'dependencies' );
			$name = $this->name( $key, 'live' );
			self::guard( ! $this->query( "SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='$name' LIMIT 1" )->num_rows, 'triggers' );
			self::guard( ! $this->query( "SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='$name' LIMIT 1" )->num_rows, 'foreign_keys' );
			foreach ( array( 'shadow', 'copy', 'prior' ) as $slot ) {
				self::guard( ! $this->exists( $this->name( $key, $slot ) ), 'collision' );
			}
		}
		$before = $this->fingerprint( 'live' );
		foreach ( $this->group as $key ) {
			$live = $this->name( $key, 'live' );
			$copy = $this->name( $key, 'copy' );
			$next = $this->name( $key, 'shadow' );
			$this->query( "CREATE TABLE $copy LIKE $live" );
			$this->query( "INSERT INTO $copy SELECT * FROM $live" );
			$this->query( "CREATE TABLE $next LIKE $live" );
		}
		self::guard( $this->fingerprint( 'copy' ) === $before, 'recovery' );
		$rewrite = new Rewrite( $m['scope'], $state['target'] );
		$insert = null;
		$on_schema = function ( $key, $columns, $schema ) use ( &$insert ) {
			$insert = null;
			if ( ! in_array( $key, $this->group, true ) ) {
				return;
			}
			$name = $this->name( $key, 'shadow' );
			[ $expected, $keys ] = $this->schema( $name );
			self::guard( $expected === $columns && $keys === $schema['primary'], 'schema' );
			$values = implode( ',', array_fill( 0, count( $expected ), '?' ) );
			$insert = $this->db->prepare( "INSERT INTO $name VALUES ($values)" );
			self::guard( $insert, 'schema' );
		};
		$on_row = function ( $key, $row, $prefix ) use ( &$insert, $rewrite ) {
			if ( ! $insert ) {
				return;
			}
			if ( 'posts' === $key ) {
				self::guard( ! in_array( $row['post_type'], array( 'shop_order', 'shop_order_refund', 'shop_subscription', 'product', 'product_variation' ), true ), 'commerce' );
			}
			$values = $rewrite->row( $key, $row, $prefix, true );
			self::guard( $insert->execute( array_values( $values ) ) && ! $this->db->warning_count, 'row' );
		};
		$this->query( 'START TRANSACTION' );
		try {
			Streams::rows( $dir . '/database.bin', $m, $on_row, $on_schema );
			$this->query( 'COMMIT' );
		} catch ( \Throwable $error ) {
			$this->db->rollback();
			throw $error;
		}
		$after = $this->fingerprint( 'shadow' );
		foreach ( $after as $key => $receipt ) {
			self::guard( $receipt[0] === $m['streams']['database']['rows'][ $state['prefix'] . $key ], 'row_count' );
		}
		$posts = $this->name( 'posts', 'shadow' );
		$users = $this->prefix . 'users';
		self::guard( ! $this->query( "SELECT 1 FROM $posts p LEFT JOIN $users u ON p.post_author=u.ID WHERE p.post_author<>0 AND u.ID IS NULL LIMIT 1" )->num_rows, 'authors' );
		if ( $this->links ) {
			$links = $this->name( 'links', 'shadow' );
			self::guard( ! $this->query( "SELECT 1 FROM $links l LEFT JOIN $users u ON l.link_owner=u.ID WHERE l.link_owner<>0 AND u.ID IS NULL LIMIT 1" )->num_rows, 'link_owner' );
		}
		return compact( 'before', 'after' ) + array( 'rewritten' => $rewrite->old );
	}

	public function switched(): bool {
		$prior = 0;
		foreach ( $this->group as $key ) {
			$old = $this->exists( $this->name( $key, 'prior' ) );
			self::guard( $this->exists( $this->name( $key, 'live' ) ) && $old !== $this->exists( $this->name( $key, 'shadow' ) ), 'ambiguous' );
			$prior += (int) $old;
		}
		self::guard( ! $prior || count( $this->group ) === $prior, 'ambiguous' );
		return (bool) $prior;
	}

	public function swap( bool $forward ): void {
		$changes = array();
		foreach ( $this->group as $key ) {
			$live = $this->name( $key, 'live' );
			$prior = $this->name( $key, 'prior' );
			$next = $this->name( $key, 'shadow' );
			$changes[] = $forward ? "$live TO $prior, $next TO $live" : "$live TO $next, $prior TO $live";
		}
		$this->query( 'RENAME TABLE ' . implode( ', ', $changes ) );
	}

	public function cleanup( bool $released ): void {
		foreach ( $this->group as $key ) {
			foreach ( array( 'copy', $released ? 'prior' : 'shadow' ) as $slot ) {
				$this->query( 'DROP TABLE IF EXISTS ' . $this->name( $key, $slot ) );
			}
		}
	}
}
