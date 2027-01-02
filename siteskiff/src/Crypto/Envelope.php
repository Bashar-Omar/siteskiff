<?php
namespace SiteSkiff\Crypto;

/** Standalone SSX1 codec. Only the offline recipient holds a long-term decryption key. */
final class Envelope {
	public const MAGIC = "SSX1\r\n";
	private const BLOCK = 1048576;

	private static function check( bool $valid ): void {
		if ( ! $valid ) {
			throw new \RuntimeException( 'envelope' );
		}
	}

	public static function generate(): string {
		$keys = sodium_crypto_box_keypair();
		try {
			return 'SSK-PRIVATE-1.' . base64_encode( sodium_crypto_box_secretkey( $keys ) );
		} finally {
			sodium_memzero( $keys );
		}
	}

	private static function decode( string $key, string $prefix ): string {
		$key = explode( "\n", trim( $key ) )[0];
		$key = trim( $key );
		self::check( str_starts_with( $key, $prefix ) );
		$raw = base64_decode( substr( $key, strlen( $prefix ) ), true );
		self::check( is_string( $raw ) && 32 === strlen( $raw ) );
		return $raw;
	}

	public static function recipient( string $private ): string {
		$secret = self::decode( $private, 'SSK-PRIVATE-1.' );
		try {
			return 'SSK-PUBLIC-1.' . base64_encode( sodium_crypto_box_publickey_from_secretkey( $secret ) );
		} finally {
			sodium_memzero( $secret );
		}
	}

	private static function write( $out, string $bytes ): void {
		$offset = 0;
		while ( $offset < strlen( $bytes ) ) {
			$n = fwrite( $out, substr( $bytes, $offset ) );
			self::check( (bool) $n );
			$offset += $n;
		}
	}

	private static function read( $in, int $size ): string {
		$data = stream_get_contents( $in, $size );
		self::check( is_string( $data ) && strlen( $data ) === $size );
		return $data;
	}

	public static function seal( $in, $out, string $public ): void {
		$recipient = self::decode( $public, 'SSK-PUBLIC-1.' );
		$key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
		try {
			$wrapped = sodium_crypto_box_seal( $key, $recipient );
			[ $state, $header ] = sodium_crypto_secretstream_xchacha20poly1305_init_push( $key );
		} finally {
			sodium_memzero( $key );
		}
		$prefix = self::MAGIC . $wrapped . $header;
		self::write( $out, $prefix );
		$left = fstat( $in )['size'];
		self::check( $left > 0 && 0 === ftell( $in ) );
		try {
			while ( $left ) {
				$data = self::read( $in, min( self::BLOCK, $left ) );
				$left -= strlen( $data );
				$tag = $left ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
				$record = sodium_crypto_secretstream_xchacha20poly1305_push( $state, $data, $prefix, $tag );
				self::write( $out, pack( 'N', strlen( $record ) ) . $record );
			}
			self::check( '' === stream_get_contents( $in, 1 ) && feof( $in ) );
		} finally {
			sodium_memzero( $state );
		}
	}

	/** The caller must publish output only on success and discard partial output on failure. */
	public static function unseal( $in, $out, string $private ): void {
		$magic = self::read( $in, strlen( self::MAGIC ) );
		self::check( self::MAGIC === $magic );
		$wrapped = self::read( $in, SODIUM_CRYPTO_BOX_SEALBYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES );
		$header = self::read( $in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES );
		$secret = self::decode( $private, 'SSK-PRIVATE-1.' );
		$pair = sodium_crypto_box_keypair_from_secretkey_and_publickey( $secret, sodium_crypto_box_publickey_from_secretkey( $secret ) );
		sodium_memzero( $secret );
		try {
			$key = sodium_crypto_box_seal_open( $wrapped, $pair );
			self::check( false !== $key );
			$state = sodium_crypto_secretstream_xchacha20poly1305_init_pull( $header, $key );
			sodium_memzero( $key );
		} finally {
			sodium_memzero( $pair );
		}
		$overhead = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
		try {
			do {
				$length = unpack( 'N', self::read( $in, 4 ) )[1];
				self::check( $length > $overhead && $length <= self::BLOCK + $overhead );
				$record = sodium_crypto_secretstream_xchacha20poly1305_pull( $state, self::read( $in, $length ), $magic . $wrapped . $header );
				self::check( false !== $record );
				[ $bytes, $tag ] = $record;
				$final = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL === $tag;
				self::check( $final || ( SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE === $tag && self::BLOCK === strlen( $bytes ) ) );
				self::write( $out, $bytes );
			} while ( ! $final );
			self::check( '' === stream_get_contents( $in, 1 ) && feof( $in ) );
		} finally {
			sodium_memzero( $state );
		}
	}
}
