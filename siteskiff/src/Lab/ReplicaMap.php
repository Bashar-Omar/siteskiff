<?php
namespace SiteSkiff\Lab;

use SiteSkiff\Import\Rewrite;

defined( 'ABSPATH' ) || exit;

/** Keep network routes distinct from each site's home. URLs are rewritten in one pass. */
final class ReplicaMap {
	private Rewrite $rewrite;
	private array $options = array();
	private array $routes = array();
	public array $topology;

	public static function destination( string $url ): array {
		$url = Rewrite::url( $url );
		PrivateFile::check( (bool) preg_match( '~^https?://([a-z0-9-]+(?:\.[a-z0-9-]+)*\.test)((?:/[A-Za-z0-9_-]+)*)$~D', $url, $m )
			&& filter_var( $m[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ), 'test_domain' );
		return array( 'domain' => $m[1], 'path' => $m[2] . '/' );
	}

	public function __construct( private string $prefix, array $source, array $targets, int $main, private bool $network = true ) {
		PrivateFile::check( count( $source ) === count( $targets ) && isset( $source[ $main ] ) && count( $targets ) <= 100, 'site_count' );
		$aliases = $seen = array();
		foreach ( $source as $id => $pair ) {
			PrivateFile::check( isset( $targets[ $id ] ) && is_string( $targets[ $id ] ), 'missing_site' );
			$target = rtrim( $targets[ $id ], '/' );
			$route = self::destination( $target );
			PrivateFile::check( $id !== $main || '/' === $route['path'], 'main_root' );
			$key = strtolower( $route['domain'] . $route['path'] );
			PrivateFile::check( ! isset( $seen[ $key ] ), 'duplicate_route' );
			$seen[ $key ] = true;
			$this->routes[ $id ] = $route;
			$this->options[ $pair['table'] ] = $target;
			foreach ( array( 'home', 'siteurl', 'route' ) as $field ) {
				$from = Rewrite::url( $pair[ $field ] );
				PrivateFile::check( ! isset( $aliases[ $from ] ) || $target === $aliases[ $from ], 'ambiguous_url' );
				$aliases[ $from ] = $target;
			}
		}
		foreach ( $aliases as $from => $to ) {
			PrivateFile::check( ! in_array( parse_url( $from, PHP_URL_HOST ), array_column( $this->routes, 'domain' ), true ), 'source_domain' );
		}
		$this->topology = array( 'main' => $main, 'routes' => $this->routes, 'sites' => $targets );
		$this->rewrite = new Rewrite( $source[ $main ] + array( 'aliases' => $aliases ), array_fill_keys( array( 'home', 'siteurl' ), rtrim( $targets[ $main ], '/' ) ) );
	}

	public function row( string $table, array $row, array $text ): ?array {
		$name = substr( $table, strlen( $this->prefix ) );
		if ( $this->network && 'blogs' === $name ) {
			return array_replace( $row, $this->routes[ $row['blog_id'] ] );
		}
		if ( $this->network && 'site' === $name ) {
			return array_replace( $row, $this->routes[ $this->topology['main'] ] );
		}
		if ( 'users' === $name ) {
			$row['user_activation_key'] = '';
		}
		if ( $this->network && 'signups' === $name ) {
			return null;
		}
		$option = isset( $this->options[ $table ] );
		if ( $option || in_array( $name, array( 'sitemeta', 'usermeta', 'blogmeta' ), true ) ) {
			$key = $row[ $option ? 'option_name' : 'meta_key' ] ?? '';
			if ( preg_match( '/^(?:_(?:site_)?transient_|_?siteskiff_|session_tokens$|_application_passwords$|cron$|rewrite_rules$)/i', $key ) ) {
				return null;
			}
			if ( $option && in_array( $key, array( 'home', 'siteurl' ), true ) ) {
				$row['option_value'] = $this->options[ $table ];
				return $row;
			}
		}
		foreach ( $text as $column ) {
			$value = $row[ $column ];
			if ( null === $value || in_array( $column, array( 'guid', 'user_pass', 'user_login', 'user_email', 'meta_key', 'option_name' ), true ) ) {
				continue;
			}
			if ( str_contains( $value, '://' ) || str_contains( $value, ':\/\/' ) ) {
				$row[ $column ] = $this->rewrite->value( $value );
			}
		}
		return $row;
	}
}
