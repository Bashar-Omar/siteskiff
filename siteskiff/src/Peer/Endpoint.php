<?php
namespace SiteSkiff\Peer;

defined( 'ABSPATH' ) || exit;

/** The only permitted peer request is a form POST to a fixed WordPress endpoint. */
final class Endpoint {
	public static function site( string $url ): string {
		$url = rtrim( $url, '/' );
		if ( strlen( $url ) > 400 || ! preg_match( '~^https://([a-z0-9.-]+\.[a-z]{2,63})(?:/[a-zA-Z0-9_-]+)*$~D', $url, $parts )
			|| ! filter_var( $parts[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME )
			|| preg_match( '/\.(localhost|local|internal|home|lan|onion|invalid)$/D', $parts[1] ) ) {
			throw new \RuntimeException( 'address' );
		}
		return $url;
	}

	public static function address( array $records ): string {
		$ip = '';
		foreach ( $records as $row ) {
			$value = $row['ip'] ?? $row['ipv6'] ?? null;
			if ( null === $value ) {
				continue;
			}
			if ( ! filter_var( $value, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE )
				|| preg_match( '/^(?:22[4-9]|23\d|24\d|25\d)\.|^(?:ff|2002:|64:ff9b:|::)/i', $value ) ) {
				throw new \RuntimeException( 'address' );
			}
			if ( ! $ip && filter_var( $value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				$ip = $value;
			}
		}
		if ( ! $ip ) {
			throw new \RuntimeException( 'address' );
		}
		return $ip;
	}

	/** Pin a fresh public IPv4 answer on every batch and retain TLS hostname checks. */
	public function __invoke( string $site, array $batch ): array {
		if ( ! function_exists( 'curl_multi_init' ) || ! function_exists( 'dns_get_record' ) || count( $batch ) > 3 ) {
			throw new \RuntimeException( 'transport' );
		}
		$url = self::site( $site ) . '/wp-admin/admin-ajax.php';
		$host = parse_url( $url, PHP_URL_HOST );
		if ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ) {
			throw new \RuntimeException( 'transport' );
		}
		$ip = self::address( @dns_get_record( $host, DNS_A | DNS_AAAA ) ?: array() );
		$multi = curl_multi_init();
		$handles = $bodies = $result = array();
		try {
			foreach ( $batch as $i => $post ) {
				$ch = curl_init( $url );
				$handles[] = $ch;
				$bodies[ $i ] = '';
				if ( ! curl_setopt_array( $ch, array(
					CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query( array( 'action' => 'siteskiff_peer' ) + $post ),
					CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
					CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 18,
					CURLOPT_RESOLVE => array( "$host:443:$ip" ), CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
					CURLOPT_HTTPHEADER => array( 'Accept: application/json', 'Accept-Encoding: identity', 'Expect:' ),
					CURLOPT_WRITEFUNCTION => static function ( $handle, $data ) use ( &$bodies, $i ) {
						if ( strlen( $data ) + strlen( $bodies[ $i ] ) > 1450000 ) {
							return 0;
						}
						$bodies[ $i ] .= $data;
						return strlen( $data );
					},
				) ) || CURLM_OK !== curl_multi_add_handle( $multi, $ch ) ) {
					throw new \RuntimeException( 'transport' );
				}
			}
			do {
				if ( CURLM_OK !== curl_multi_exec( $multi, $running ) ) {
					throw new \RuntimeException( 'retry' );
				}
				if ( $running && -1 === curl_multi_select( $multi, 0.5 ) ) {
					usleep( 10000 );
				}
			} while ( $running );
			while ( $info = curl_multi_info_read( $multi ) ) {
				if ( CURLE_OK !== $info['result'] ) {
					throw new \RuntimeException( 'retry' );
				}
			}
			foreach ( $handles as $i => $handle ) {
				$status = curl_getinfo( $handle, CURLINFO_RESPONSE_CODE );
				if ( 200 !== $status ) {
					throw new \RuntimeException( in_array( $status, array( 409, 429, 500, 502, 503, 504 ), true ) ? 'retry' : 'blocked' );
				}
				$body = json_decode( $bodies[ $i ], true, 6 );
				if ( true !== ( $body['success'] ?? false ) || ! is_array( $body['data'] ?? null ) ) {
					throw new \RuntimeException( 'blocked' );
				}
				$result[] = $body['data'];
			}
			return $result;
		} finally {
			foreach ( $handles as $handle ) {
				curl_multi_remove_handle( $multi, $handle );
			}
			curl_multi_close( $multi );
		}
	}
}
