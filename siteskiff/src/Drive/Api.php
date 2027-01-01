<?php
namespace SiteSkiff\Drive;

defined( 'ABSPATH' ) || exit;

/** Fixed Google origins only. OAuth and session URIs never enter dashboard status. */
final class Api {
	public const ROOT = 'https://www.googleapis.com/drive/v3/';
	public const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';
	private const OAUTH = 'https://oauth2.googleapis.com/';
	private const SCOPE = 'https://www.googleapis.com/auth/drive.file';

	public function __construct( private string $client, private string $secret, private string $redirect, private \Closure $http ) {}

	public static function check( bool $ok, string $error = 'drive' ): void {
		if ( ! $ok ) {
			throw new \RuntimeException( $error );
		}
	}

	public static function http( string $method, string $url, array $headers, string $body ): array {
		$options = array(
			'method' => $method, 'headers' => $headers, 'redirection' => 0, 'timeout' => 25,
			'limit_response_size' => 1100000, 'sslverify' => true, 'decompress' => false, 'data_format' => 'body',
		);
		if ( 'GET' !== $method ) {
			$options['body'] = $body;
		}
		$r = wp_safe_remote_request( $url, $options );
		self::check( ! is_wp_error( $r ), 'retry' );
		return array(
			'code' => wp_remote_retrieve_response_code( $r ), 'body' => wp_remote_retrieve_body( $r ),
			'location' => wp_remote_retrieve_header( $r, 'location' ), 'range' => wp_remote_retrieve_header( $r, 'range' ),
			'content_range' => wp_remote_retrieve_header( $r, 'content-range' ), 'retry' => wp_remote_retrieve_header( $r, 'retry-after' ),
		);
	}

	public function authorize( array &$s, string $session ): string {
		self::check( '' !== $session, 'reconnect' );
		$state = bin2hex( random_bytes( 32 ) );
		$proof = bin2hex( random_bytes( 32 ) );
		$s['pending'] = array( 'state' => hash( 'sha256', $state . $session ), 'proof' => $proof, 'expires' => time() + 600 );
		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( array(
			'client_id' => $this->client, 'redirect_uri' => $this->redirect, 'scope' => self::SCOPE, 'response_type' => 'code',
			'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state, 'code_challenge_method' => 'S256',
			'code_challenge' => rtrim( strtr( base64_encode( hash( 'sha256', $proof, true ) ), '+/', '-_' ), '=' ),
		) );
	}

	public function exchange( array &$s, string $session, string $state, string $code, callable $save ): void {
		$p = $s['pending'] ?? array();
		self::check( '' !== $session && preg_match( '/^[0-9a-f]{64}$/D', $state ) && strlen( $code ) <= 4096 &&
			$p && time() < $p['expires'] && hash_equals( $p['state'], hash( 'sha256', $state . $session ) ) && '' !== $code, 'reconnect' );
		unset( $s['pending'] );
		$save( $s );
		$credentials = $this->tokens( array( 'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->redirect, 'code_verifier' => $p['proof'] ) );
		self::check( ! empty( $credentials['refresh_token'] ), 'reconnect' );
		$info = $this->about( $credentials );
		$account = $info['user']['permissionId'] ?? '';
		self::check( $account && ( ! isset( $s['account'] ) || $s['account'] === $account ), 'account' );
		$s['account'] = $account;
		$s['credentials'] = $credentials;
		$s['error'] = '';
		$s['failures'] = $s['after'] = 0;
	}

	public function revoke( array $s ): void {
		if ( isset( $s['credentials']['refresh_token'] ) ) {
			$r = ( $this->http )( 'POST', self::OAUTH . 'revoke', array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				http_build_query( array( 'token' => $s['credentials']['refresh_token'] ) ) );
			self::check( 200 === $r['code'], 'revoke' );
		}
	}

	private function tokens( array $grant ): array {
		$r = ( $this->http )( 'POST', self::OAUTH . 'token', array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
			http_build_query( $grant + array( 'client_id' => $this->client, 'client_secret' => $this->secret ) ) );
		$data = json_decode( $r['body'], true, 8 );
		self::check( $r['code'] < 500 && 429 !== $r['code'], 'retry' );
		self::check( 200 === $r['code'] && is_string( $data['access_token'] ?? null ) &&
			preg_match( '/^[\\x21-\\x7e]{1,8192}$/D', $data['access_token'] ) &&
			( ! isset( $data['token_type'] ) || ( is_string( $data['token_type'] ) && 0 === strcasecmp( $data['token_type'], 'Bearer' ) ) ) &&
			( ! isset( $data['scope'] ) || ( is_string( $data['scope'] ) && self::SCOPE === trim( $data['scope'] ) ) ) &&
			is_string( $data['refresh_token'] ?? $grant['refresh_token'] ?? null ), 'reconnect' );
		return array(
			'access' => $data['access_token'], 'refresh_token' => $data['refresh_token'] ?? $grant['refresh_token'] ?? '',
			'expires' => time() + (int) ( $data['expires_in'] ?? 3600 ) - 90,
		);
	}

	public function about( array &$auth ): array {
		$response = $this->request( $auth, 'GET', self::ROOT . 'about?fields=user(permissionId),storageQuota(limit,usage)' );
		self::check( 200 === $response['code'] );
		return json_decode( $response['body'], true, 8, JSON_THROW_ON_ERROR );
	}

	public static function session( string $url ): void {
		self::check( str_starts_with( $url, self::UPLOAD . '?' ) && strlen( $url ) <= 4096 && ! preg_match( '/[\x00-\x20#\\\\]/', $url ) );
	}

	public function request( array &$auth, string $method, string $url, array $headers = array(), string $body = '' ): array {
		if ( ! str_starts_with( $url, self::ROOT ) ) {
			self::session( $url );
		}
		for ( $i = 0; $i < 2; ++$i ) {
			if ( $i || $auth['expires'] <= time() ) {
				$auth = $this->tokens( array( 'grant_type' => 'refresh_token', 'refresh_token' => $auth['refresh_token'] ) );
			}
			$r = ( $this->http )( $method, $url, array( 'Authorization' => 'Bearer ' . $auth['access'], 'Accept-Encoding' => 'identity' ) + $headers, $body );
			if ( 401 !== $r['code'] ) {
				break;
			}
		}
		self::check( 401 !== $r['code'], 'reconnect' );
		$error = $r['code'] >= 400 ? json_decode( $r['body'], true, 10 ) : null;
		$reason = $error['error']['errors'][0]['reason'] ?? '';
		self::check( 'storageQuotaExceeded' !== $reason, 'quota' );
		if ( $r['code'] >= 500 || 429 === $r['code'] || in_array( $reason, array( 'rateLimitExceeded', 'userRateLimitExceeded' ), true ) ) {
			$auth['retry'] = max( 0, min( 86400, (int) ( $r['retry'] ?? 0 ) ) );
			throw new \RuntimeException( 'retry' );
		}
		self::check( in_array( $r['code'], array( 200, 201, 206, 308, 404, 409, 410 ), true ) );
		return $r;
	}
}
