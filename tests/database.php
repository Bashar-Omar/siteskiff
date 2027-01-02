<?php
/** Run only against a disposable, local ssk_test schema. */
use SiteSkiff\Database\Capture;

define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
foreach ( array( 'Vault', 'Database/Stream', 'Database/Capture' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}

function expect( bool $ok, string $reason ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $reason );
	}
}

final class FixtureConnection extends mysqli {
	public ?Closure $on_read = null;

	public function query( string $query, int $result_mode = MYSQLI_STORE_RESULT ): mysqli_result|bool {
		if ( MYSQLI_USE_RESULT === $result_mode && $this->on_read ) {
			$action = $this->on_read;
			$this->on_read = null;
			$action();
		}
		return parent::query( $query, $result_mode );
	}
}

mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$args = array( '127.0.0.1', 'root', getenv( 'SSK_TEST_PASSWORD' ) ?: '', 'ssk_test', (int) ( getenv( 'SSK_TEST_PORT' ) ?: 3306 ) );
$reader = new FixtureConnection( ...$args );
$other = new mysqli( ...$args );
$other->set_charset( 'utf8mb4' );
$prefix = 'test_' . bin2hex( random_bytes( 8 ) ) . '_';
$a = $prefix . 'posts';
$b = $prefix . 'extra';
$c = $prefix . 'legacy';
$created = array();
try {
	$other->query( "CREATE TABLE $a (x INT, y BIGINT UNSIGNED, amount DECIMAL(12,4), value_bin BLOB, sample TEXT, empty_value TEXT, absent TEXT, PRIMARY KEY(x,y)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4" );
	$created[] = $a;
	$other->query( "CREATE TABLE $b (x INT) ENGINE=InnoDB" );
	$created[] = $b;
	$other->query( "CREATE TABLE $c (x INT) ENGINE=MyISAM" );
	$created[] = $c;
	$values = array();
	for ( $i = 0; $i < 603; ++$i ) {
		$x = intdiv( $i, 300 );
		$y = 9007199254741000 + $i % 300;
		$values[] = "($x,$y,1.2000,0x00FF,'أهلا 🌍','',NULL)";
	}
	$other->query( "INSERT INTO $a VALUES " . implode( ',', $values ) );
	$other->query( "INSERT INTO $b VALUES (5),(6)" );
	$export = new Capture( $reader, $prefix );
	foreach ( array( array( $c ), array( $a, $a ), array( 'outside' ), array() ) as $invalid ) {
		try {
			$export->export( $invalid, tmpfile() );
			throw new RuntimeException( 'Invalid selection accepted' );
		} catch ( InvalidArgumentException ) {
			// Expected.
		}
	}
	$reader->on_read = static function () use ( $other, $b ) {
		$other->query( "INSERT INTO $b VALUES (7)" );
		$other->query( 'SET SESSION lock_wait_timeout = 1' );
		try {
			$other->query( "ALTER TABLE $b ADD COLUMN extra INT" );
			throw new RuntimeException( 'Metadata lock missing' );
		} catch ( mysqli_sql_exception $error ) {
			expect( 1205 === $error->getCode(), 'DDL should wait for snapshot' );
		}
	};
	$out = isset( $argv[1] ) ? fopen( $argv[1], 'x+b' ) : tmpfile();
	$result = $export->export( array( $a, $b ), $out );
	expect( array( $a => 603, $b => 2 ) === $result['rows'], 'Snapshot consistency' );
	rewind( $out );
	$read = static fn() => json_decode( fgets( $out ), true, 8, JSON_THROW_ON_ERROR );
	expect( 'ssdb/1' === $read()['format'] && 'keyset' === $read()['method'], 'Format or paging' );
	for ( $i = 0; $i < 603; ++$i ) {
		$expected = array( (string) intdiv( $i, 300 ), (string) ( 9007199254741000 + $i % 300 ), '1.2000', "\0\xff", 'أهلا 🌍', '', null );
		$cells = array_map( static fn( $v ) => null === $v ? null : base64_decode( $v, true ), $read()['values'] );
		expect( $expected === $cells, 'Row order or encoding' );
	}
	expect( 'stream' === $read()['method'], 'Keyless fallback' );
	fclose( $out );
	$reader->on_read = static fn() => $reader->close();
	$partial = tmpfile();
	$lost = false;
	try {
		$export->export( array( $b ), $partial );
	} catch ( Throwable ) {
		$lost = true;
	}
	rewind( $partial );
	$content = stream_get_contents( $partial );
	expect( $lost && str_contains( $content, '"type":"table"' ) && ! str_contains( $content, '"type":"end"' ), 'Lost connection' );
	echo "PASS 605 rows, concurrent write, metadata lock, lost connection, invalid tables and binary round trip\n";
} finally {
	foreach ( $created as $table ) {
		$other->query( "DROP TABLE $table" );
	}
}
