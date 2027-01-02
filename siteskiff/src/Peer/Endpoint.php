<?php
namespace SiteSkiff\Peer;

use WpOrg\Requests\{Hooks,Requests,Response};
use WpOrg\Requests\Transport\Curl;

defined( 'ABSPATH' ) || exit;

/** The only permitted peer request is a form POST to a fixed WordPress endpoint. */
final class Endpoint {
	private const MAX_RESPONSE = 1450000;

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
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ) {
			throw new \RuntimeException( 'transport' );
		}
		$ip = self::address( @dns_get_record( $host, DNS_A | DNS_AAAA ) ?: array() );
		return $this->send( $url, $host, $ip, $batch );
	}

	/** Requests owns the multi loop. Only the connection policy needs a cURL hook. */
	private function send( string $url, string $host, string $ip, array $batch ): array {
		if ( ! $batch || ! array_is_list( $batch ) || ! class_exists( Requests::class ) || ! class_exists( Curl::class ) ) {
			throw new \RuntimeException( 'transport' );
		}
		$hooks = new Hooks();
		$pinned = 0;
		$hooks->register( 'curl.before_multi_add', static function ( $handle ) use ( $host, $ip, &$pinned ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array -- Only the Requests handle hook can pin the validated IP while retaining hostname verification.
			if ( ! curl_setopt_array( $handle, array(
				CURLOPT_HTTP_CONTENT_DECODING => false, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
				CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_CAINFO => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
				CURLOPT_RESOLVE => array( "$host:443:$ip" ), CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
			) ) ) {
				throw new \RuntimeException( 'transport' );
			}
			++$pinned;
		} );
		$hooks->register( 'curl.before_multi_exec', static function () use ( &$pinned, $batch ) {
			if ( count( $batch ) !== $pinned ) {
				throw new \RuntimeException( 'transport' );
			}
		} );
		$hooks->register( 'request.progress', static function ( $chunk, $received ) {
			if ( $received + strlen( $chunk ) > self::MAX_RESPONSE ) {
				throw new \RuntimeException( 'blocked' );
			}
		} );
		// Accept identity only. Reject unexpected content coding before Requests can inflate it.
		$hooks->register( 'curl.after_request', static function ( $raw ) {
			$headers = explode( "\r\n\r\n", $raw, 2 )[0];
			if ( preg_match( '/^content-encoding\s*:/mi', $headers ) ) {
				throw new \RuntimeException( 'blocked' );
			}
		} );
		$requests = array();
		foreach ( $batch as $post ) {
			$requests[] = array(
				'url' => $url, 'type' => Requests::POST,
				'headers' => array( 'Accept' => 'application/json', 'Accept-Encoding' => 'identity', 'Expect' => '' ),
				'data' => array( 'action' => 'siteskiff_peer' ) + $post,
			);
		}
		try {
			$responses = Requests::request_multiple( $requests, array(
				'transport' => Curl::class, 'hooks' => $hooks, 'follow_redirects' => false,
				'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt', 'verifyname' => true,
				'timeout' => 18, 'connect_timeout' => 5, 'max_bytes' => self::MAX_RESPONSE,
			) );
		} catch ( \WpOrg\Requests\Exception ) {
			throw new \RuntimeException( 'retry' );
		}
		$result = array();
		// A batch is keyed by request number, not completion order.
		foreach ( array_keys( $requests ) as $index ) {
			$response = $responses[ $index ] ?? null;
			if ( ! $response instanceof Response ) {
				throw new \RuntimeException( 'retry' );
			}
			if ( 200 !== $response->status_code ) {
				throw new \RuntimeException( in_array( $response->status_code, array( 409, 429, 500, 502, 503, 504 ), true ) ? 'retry' : 'blocked' );
			}
			$body = json_decode( $response->body, true, 6 );
			if ( true !== ( $body['success'] ?? false ) || ! is_array( $body['data'] ?? null ) ) {
				throw new \RuntimeException( 'blocked' );
			}
			$result[] = $body['data'];
		}
		return $result;
	}
}
