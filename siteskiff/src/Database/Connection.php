<?php
namespace SiteSkiff\Database;

defined( 'ABSPATH' ) || exit;

/** Independent session for unbuffered snapshots or a separate disposable schema. */
final class Connection {
	public static function open( string $host, string $user, string $password, string $schema,
		?int $port, ?string $socket = null, int $flags = 0 ): \mysqli {
		try {
			// phpcs:ignore WordPress.DB.RestrictedClasses.mysql__mysqli -- A separate, timeout-bound connection owns the consistent snapshot. Never transact on the global WordPress connection.
			$db = new \mysqli();
			if ( $db->options( MYSQLI_OPT_CONNECT_TIMEOUT, 5 )
				&& @$db->real_connect( $host, $user, $password, $schema, $port, $socket, $flags ) ) {
				return $db;
			}
		} catch ( \mysqli_sql_exception ) {
			// Never forward a driver message containing connection details.
		}
		throw new \RuntimeException( 'database_io' );
	}
}
