<?php
/** Operator-only cold recovery. No WordPress bootstrap, no web handler, no network inputs. */
use SiteSkiff\Lab\PrivateFile;
use SiteSkiff\Rebuild\{Rows, Workspace};

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit( 2 );
}
define( 'ABSPATH', __DIR__ . '/' );
require_once dirname( __DIR__ ) . '/tools/offline.php';
umask( 0077 );
foreach ( array( 'Vault', 'Frames', 'Portable/Bundle', 'Import/Streams', 'Import/Inspector', 'Import/Rewrite',
	'Lab/PrivateFile', 'Lab/ReplicaMap', 'Lab/ReplicaBatch', 'Lab/ReplicaFiles', 'Lab/ReplicaSpace', 'Rebuild/Workspace', 'Rebuild/Rows' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}

function rebuild( array $args ): array {
	$apply = 'apply' === ( $args[1] ?? '' );
	PrivateFile::check( ( $apply && 10 === count( $args ) && '--offline' === $args[9] ) ||
		( ! $apply && 8 === count( $args ) && 'plan' === $args[1] ), 'usage' );
	[, , $root, $archive, $database, $port, $prefix, $url] = $args;
	PrivateFile::check( preg_match( '/^ssk_restore_[a-z0-9_]{1,48}$/D', $database ) && preg_match( '/^[a-zA-Z0-9_]{1,40}$/D', $prefix ) &&
		ctype_digit( $port ) && (int) $port > 0 && (int) $port < 65536 && preg_match( '~^https?://[a-z0-9.-]+\.test$~D', $url ), 'destination' );
	$user = getenv( 'SSK_REBUILD_USER' );
	$pass = getenv( 'SSK_REBUILD_PASSWORD' );
	PrivateFile::check( $user && 'root' !== strtolower( $user ) && strlen( (string) $pass ) >= 16, 'credentials' );
	$space = new Workspace( $root );
	try {
		$m = $space->unpack( $archive );
		$files = $space->inventory( $m );
		mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
		$db = new mysqli( '127.0.0.1', $user, $pass, $database, (int) $port );
		$store = new Rows( $db, $prefix );
		$db->begin_transaction();
		$schema = $store->prepare( $m['scope']['tables'] );
		$rows = $store->replay( $space->database(), $m, $url, false );
		$plan = hash( 'sha256', serialize( array( 'cold/1', $root, $archive, $database, $port, $prefix, $url, $user, $files, $schema, $rows ) ) );
		$receipt = compact( 'plan', 'archive', 'files', 'rows', 'schema', 'url' ) +
			array( 'tables' => count( $m['scope']['tables'] ), 'core_version' => $m['core']['required'], 'accounts' => 'source' );
		if ( ! $apply ) {
			return array( 'phase' => 'planned', 'omissions' => $m['scope']['omit'] ) + $receipt;
		}
		PrivateFile::check( hash_equals( $plan, $args[8] ), 'plan_changed' );
		$space->stage( $m, $files );
		PrivateFile::check( $rows === $store->replay( $space->database(), $m, $url, true ), 'changed' );
		$db->commit();
		// Files stay offline even on a failure between commit and seal. Never retry into the same database.
		$space->seal( $receipt );
		return array( 'phase' => 'rebuilt_private' ) + $receipt;
	} finally {
		if ( isset( $db ) ) {
			$db->close();
		}
		$space->close();
	}
}

set_error_handler( static function ( $severity ) {
	if ( error_reporting() & $severity ) {
		throw new RuntimeException( 'local_io' );
	}
	return true;
} );
try {
	echo json_encode( rebuild( $argv ), JSON_THROW_ON_ERROR ) . "\n";
} catch ( Throwable $e ) {
	$reason = get_class( $e ) === RuntimeException::class && preg_match( '/^[a-z_]+$/D', $e->getMessage() ) ? $e->getMessage() : 'local_error';
	if ( $e instanceof mysqli_sql_exception ) {
		$reason = 'database_' . (int) $e->getCode();
	} elseif ( 'local_error' === $reason ) {
		$reason .= '_' . basename( $e->getFile() ) . '_' . $e->getLine();
	}
	fwrite( STDERR, "Rebuild stopped ($reason). Quarantine pending files and check the private destination.\n" );
	exit( 1 );
}
