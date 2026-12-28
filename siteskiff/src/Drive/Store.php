<?php
namespace SiteSkiff\Drive;

use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

/** Scope the encrypted state to this installation and operator, including cached session URIs. */
final class Store {
	public function __construct( private Vault $vault, private string $key ) {}

	public function locked( callable $task ): mixed {
		return $this->vault->locked( function ( $dir, $state ) use ( $task ) {
			if ( $state ) {
				$buffer = base64_decode( $state['ciphertext'], true );
				$size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
				$data = sodium_crypto_secretbox_open( substr( $buffer, $size ), substr( $buffer, 0, $size ), $this->key );
				Api::check( false !== $data, 'settings' );
				$s = json_decode( $data, true, 20, JSON_THROW_ON_ERROR );
			} else {
				$s = array( 'site' => bin2hex( random_bytes( 12 ) ), 'queue' => array(), 'history' => array(), 'error' => '', 'auto' => false );
			}
			$save = function ( array $s ) use ( $dir ) {
				$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$bytes = sodium_crypto_secretbox( json_encode( $s, JSON_THROW_ON_ERROR ), $nonce, $this->key );
				Vault::checkpoint( $dir, array( 'version' => 1, 'ciphertext' => base64_encode( $nonce . $bytes ) ) );
			};
			$before = json_encode( $s, JSON_THROW_ON_ERROR );
			try {
				return $task( $s, $dir, $save );
			} finally {
				if ( $before !== json_encode( $s, JSON_THROW_ON_ERROR ) ) {
					$save( $s );
				}
			}
		} );
	}
}
