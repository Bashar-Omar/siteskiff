<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

/** Internal control flow only. Do not propagate provider bodies, SQL or paths. */
final class Failure extends \RuntimeException {
	public static function raise( string $reason, ?\Throwable $previous = null ): never {
		$code = preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $reason ) ? $reason : 'invalid';
		$failure = new self( $code, 0, $previous );
		throw $failure;
	}
}
