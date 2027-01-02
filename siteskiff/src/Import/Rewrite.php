<?php
namespace SiteSkiff\Import;

defined( 'ABSPATH' ) || exit;

/** Rewrite data without invoking PHP object hydration or normalizing JSON numbers. */
final class Rewrite {
	private array $map = array();
	private int $nodes = 0;
	public int $old = 0;
	public int $new = 0;
	public int $keys = 0;
	public int $unsupported = 0;

	public function __construct( array $source, private array $target ) {
		foreach ( array( 'siteurl', 'home' ) as $key ) {
			$from = self::url( $source[ $key ] );
			$to = self::url( $target[ $key ] );
			$this->map[ $from ] = $to;
		}
		foreach ( $source['aliases'] ?? array() as $from => $to ) {
			$from = self::url( $from );
			$to = self::url( $to );
			if ( isset( $this->map[ $from ] ) && $this->map[ $from ] !== $to ) {
				throw new \RuntimeException( 'ambiguous_url' );
			}
			$this->map[ $from ] = $to;
		}
		uksort( $this->map, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
	}

	/** The cold recovery reader also runs without a WordPress bootstrap. */
	public static function parts( string $url ): array {
		$parts = defined( 'WPINC' ) ? wp_parse_url( $url ) : \SiteSkiff\Offline::parts( $url );
		return is_array( $parts ) ? $parts : array();
	}

	public static function url( string $value ): string {
		$url = self::parts( $value );
		if ( ! $url || ! in_array( $url['scheme'] ?? '', array( 'https', 'http' ), true ) || empty( $url['host'] ) ||
			array_intersect( array_keys( $url ), array( 'fragment', 'query', 'user', 'pass' ) ) || strlen( $value ) > 2048 || preg_match( '~[\x00-\x20\\\\]~', $value ) ) {
			throw new \RuntimeException( 'invalid_url' );
		}
		return rtrim( $value, '/' );
	}

	private function pattern( array $urls ): string {
		$quoted = array_map( static fn( $url ) => preg_quote( $url, '~' ), $urls );
		return '~(?<![a-zA-Z0-9+.-])(?:' . implode( '|', $quoted ) . ')(?=$|[/#?\s"\'<>\),;])~';
	}

	private function plain( string $value ): string {
		$this->new += (int) preg_match_all( $this->pattern( array_values( $this->map ) ), $value );
		$out = preg_replace_callback( $this->pattern( array_keys( $this->map ) ), function ( $match ) {
			++$this->old;
			return $this->map[ $match[0] ];
		}, $value );
		if ( null === $out ) {
			throw new \RuntimeException( 'rewrite' );
		}
		return $out;
	}

	public function value( string $value ): string {
		$this->nodes = 0;
		return $this->decode( $value, 0 );
	}

	private function decode( string $value, int $depth ): string {
		if ( $depth > 32 || ++$this->nodes > 100000 ) {
			throw new \RuntimeException( 'rewrite_depth' );
		}
		if ( preg_match( '/^(?:[aOsCREr]:|N;)/D', $value ) ) {
			$i = 0;
			$result = $this->serialized( $value, $i, $depth, false );
			if ( strlen( $value ) !== $i ) {
				throw new \RuntimeException( 'unsupported_serialized' );
			}
			return $result;
		}
		$trim = ltrim( $value );
		if ( '' !== $trim && str_contains( '[{"', $trim[0] ) && preg_match( '//u', $value ) ) {
			json_decode( $value, true, 64 );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				$output = preg_replace_callback( '~"(?:[^"\\\\]++|\\\\.)*+"~s', function ( $token ) use ( $depth ) {
					$before = json_decode( $token[0], true, 64, JSON_THROW_ON_ERROR );
					$after = $this->decode( $before, $depth + 1 );
					return $before === $after ? $token[0] : json_encode( $after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE );
				}, $value );
				if ( null === $output ) {
					throw new \RuntimeException( 'rewrite' );
				}
				return $output;
			}
		}
		if ( str_contains( $value, ':\/\/' ) ) {
			$value = preg_replace_callback( '~https?:\\\\/\\\\/[^\s"\'<>]+~', function ( $match ) {
				return str_replace( '/', '\/', $this->plain( str_replace( '\/', '/', $match[0] ) ) );
			}, $value ) ?? throw new \RuntimeException( 'rewrite' );
		}
		return $this->plain( $value );
	}

	private function serialized( string $s, int &$i, int $depth, bool $key ): string {
		if ( $depth > 32 || ++$this->nodes > 100000 ) {
			throw new \RuntimeException( 'rewrite_depth' );
		}
		if ( preg_match( '/\G(?:N;|b:[01];|i:-?\d+;|d:[0-9.eE+-]+;)/', $s, $match, 0, $i ) ) {
			$i += strlen( $match[0] );
			return $match[0];
		}
		if ( preg_match( '/\Gs:(\d{1,9}):"/', $s, $match, 0, $i ) ) {
			$i += strlen( $match[0] );
			$raw = substr( $s, $i, (int) $match[1] );
			$i += (int) $match[1];
			if ( '";' !== substr( $s, $i, 2 ) ) {
				throw new \RuntimeException( 'unsupported_serialized' );
			}
			$i += 2;
			$out = $key ? $raw : $this->decode( $raw, $depth + 1 );
			return 's:' . strlen( $out ) . ':"' . $out . '";';
		}
		if ( ! $key && preg_match( '/\Ga:(\d{1,6}):\{/', $s, $match, 0, $i ) ) {
			$i += strlen( $match[0] );
			$out = $match[0];
			for ( $j = 0; $j < (int) $match[1]; ++$j ) {
				$out .= $this->serialized( $s, $i, $depth + 1, true );
				$out .= $this->serialized( $s, $i, $depth + 1, false );
			}
			if ( '}' === ( $s[ $i++ ] ?? '' ) ) {
				return $out . '}';
			}
		}
		throw new \RuntimeException( 'unsupported_serialized' );
	}

	public function row( string $logical, array $row, string $prefix, bool $strict = false ): array {
		$fields = match ( $logical ) {
			'posts' => array( 'post_content', 'post_excerpt', 'post_content_filtered' ),
			'links' => array( 'link_url', 'link_image', 'link_rss', 'link_description', 'link_notes' ),
			'comments' => array( 'comment_content', 'comment_author_url' ),
			'term_taxonomy' => array( 'description' ),
			'options' => array( 'option_value' ),
			'postmeta', 'commentmeta', 'termmeta', 'usermeta' => array( 'meta_value' ),
			default => array(),
		};
		foreach ( $fields as $field ) {
			if ( ! isset( $row[ $field ] ) ) {
				continue;
			}
			try {
				$out = $this->value( $row[ $field ] );
				if ( 'options' === $logical && in_array( $row['option_name'], array( 'siteurl', 'home' ), true ) ) {
					$out = $this->target[ $row['option_name'] ];
				}
				$row[ $field ] = $out;
			} catch ( \Throwable $e ) {
				++$this->unsupported;
				if ( $strict ) {
					throw new \RuntimeException( 'unsupported_value' );
				}
			}
		}
		$field = 'options' === $logical ? 'option_name' : 'meta_key';
		$names = match ( $logical ) {
			'options' => array( 'user_roles' ),
			'usermeta' => array( 'capabilities', 'user_level' ),
			default => array(),
		};
		foreach ( $names as $name ) {
			if ( $prefix . $name === ( $row[ $field ] ?? null ) && $prefix !== $this->target['prefix'] ) {
				$row[ $field ] = $this->target['prefix'] . $name;
				++$this->keys;
			}
		}
		return $row;
	}
}
