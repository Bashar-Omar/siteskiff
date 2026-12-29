<?php
namespace SiteSkiff\Restore;
use SiteSkiff\{Vault,JobController};
use SiteSkiff\Import\Controller;

defined( 'ABSPATH' ) || exit;

/** One site-wide switch at a time. State is persisted before touching any live name. */
final class Coordinator {
	private ?Tables $tables = null;
	private ?Images $images = null;

	public function __construct( private JobController $jobs, private \mysqli $db ) {}

	private static function save( string $dir, array &$s, string $phase ): void {
		$s['phase'] = $phase;
		++$s['revision'];
		$s['journal'][] = array( 'step' => $phase, 'at' => gmdate( 'c' ) );
		Vault::checkpoint( $dir, $s );
	}

	private static function digest( array $s ): string {
		return hash( 'sha256', json_encode( array(
			$s['id'], $s['target'], $s['manifest']['streams'], $s['plan'],
		), JSON_THROW_ON_ERROR ) );
	}

	private function prepare( string $dir, array &$s, array $options ): void {
		$scope = $options['scope'] ?? '';
		Tables::guard( in_array( $scope, array( 'content', 'images', 'both' ), true ), 'scope' );
		Tables::guard( true === ( $options['trusted'] ?? false ) && 'inspected' === $s['phase'] && $s['target'] === Controller::target(), 'inspect_first' );
		Tables::guard( $s['report']['core_match'] && 'estimated_fit' === $s['report']['storage'] &&
			function_exists( 'disk_free_space' ) && disk_free_space( $dir ) >= $s['report']['estimated_bytes'], 'preflight' );
		foreach ( $s['manifest']['streams'] as $key => $stream ) {
			$path = $dir . '/' . $key . '.bin';
			Tables::guard( ! is_link( $path ) && hash_file( 'sha256', $path ) === $stream['sha256'], 'invalid_package' );
		}
		$links = $options['include-links'] ?? false;
		$avif = $options['include-avif'] ?? false;
		Tables::guard( is_bool( $links ) && is_bool( $avif ) &&
			( ! $links || ( 'images' !== $scope && current_user_can( 'manage_links' ) ) ) &&
			( ! $avif || 'content' !== $scope ), 'scope' );
		$s['plan'] = array(
			'links' => $links, 'avif' => $avif,
			'scope' => $scope, 'token' => bin2hex( random_bytes( 8 ) ), 'owner' => get_current_user_id(),
			'expires' => time() + 1800, 'database' => null, 'images' => array(),
			'uploads' => wp_get_upload_dir()['basedir'], 'database_id' => hash( 'sha256', DB_HOST . '|' . DB_NAME ),
		);
		$s['journal'] = array();
		self::save( $dir, $s, 'preparing' );
		$this->adapters( $dir, $s );
		if ( $this->tables ) {
			$s['plan']['database'] = $this->tables->prepare( $dir, $s );
		}
		if ( $this->images ) {
			$s['plan']['images'] = $this->images->prepare( $s['manifest'] );
		}
		$this->verify( $s, 'before' );
		$s['digest'] = self::digest( $s );
		self::save( $dir, $s, 'staged' );
	}

	private function adapters( string $dir, array $s, bool $cleanup = false ): void {
		$p = $s['plan'];
		Tables::guard( $s['target'] === Controller::target() && $p['owner'] === get_current_user_id() &&
			$p['uploads'] === wp_get_upload_dir()['basedir'] && $p['database_id'] === hash( 'sha256', DB_HOST . '|' . DB_NAME ), 'destination_changed' );
		Tables::guard( empty( $p['links'] ) || current_user_can( 'manage_links' ), 'links_capability' );
		$this->tables = 'images' === $p['scope'] ? null : new Tables( $this->db, $s['target']['prefix'], $p['token'], ! empty( $p['links'] ) );
		$this->images = $cleanup || 'content' === $p['scope'] ? null : new Images( $p['uploads'], $dir, ! empty( $p['avif'] ) );
	}

	private function verify( array $s, string $mode ): void {
		$p = $s['plan'];
		if ( $this->tables ) {
			$db = $p['database'];
			$switched = $this->tables->switched();
			Tables::guard( 'mixed' === $mode || $switched === ( 'after' === $mode ), 'ambiguous' );
			Tables::guard( $this->tables->fingerprint( 'copy' ) === $db['before'], 'recovery' );
			Tables::guard( $this->tables->fingerprint( $switched ? 'prior' : 'live' ) === $db['before'], 'drift' );
			Tables::guard( $this->tables->fingerprint( $switched ? 'live' : 'shadow' ) === $db['after'], 'drift' );
		}
		$this->images?->verify( $p['images'], $mode );
	}

	private function rollback( string $dir, array &$s ): void {
		Tables::guard( in_array( $s['phase'], array( 'switching', 'database_switched', 'probing', 'applied', 'reverting' ), true ), 'phase' );
		$this->verify( $s, 'applied' === $s['phase'] ? 'after' : 'mixed' );
		self::save( $dir, $s, 'reverting' );
		foreach ( array_reverse( $s['plan']['images'], true ) as $index => $image ) {
			$this->images->switch_one( $index, $image, false );
		}
		if ( $this->tables && $this->tables->switched() ) {
			$this->tables->swap( false );
		}
		wp_cache_flush();
		$this->verify( $s, 'before' );
		self::save( $dir, $s, 'reverted' );
	}

	private function apply( string $dir, array &$s ): void {
		Tables::guard( 'staged' === $s['phase'] && time() < $s['plan']['expires'], 'expired' );
		$this->tables?->commerce_guard( $s );
		$this->verify( $s, 'before' );
		self::save( $dir, $s, 'switching' );
		try {
			$this->tables?->swap( true );
			self::save( $dir, $s, 'database_switched' );
			foreach ( $s['plan']['images'] as $index => $image ) {
				$this->images->switch_one( $index, $image, true );
			}
			wp_cache_flush();
			self::save( $dir, $s, 'probing' );
			$this->verify( $s, 'after' );
			$s['checks'] = Health::probe( $s );
			$this->verify( $s, 'after' );
			self::save( $dir, $s, 'applied' );
		} catch ( \Throwable $error ) {
			$this->rollback( $dir, $s );
			throw new \RuntimeException( 'auto_reverted', 0, $error );
		}
	}

	private function cleanup( string $dir, array &$s, bool $release ): void {
		if ( $release ) {
			Tables::guard( in_array( $s['phase'], array( 'applied', 'releasing' ), true ), 'phase' );
			if ( 'applied' === $s['phase'] ) {
				$this->verify( $s, 'after' );
			}
		} else {
			Tables::guard( in_array( $s['phase'], array( 'preparing', 'staged', 'reverted', 'cancelling' ), true ), 'phase' );
		}
		self::save( $dir, $s, $release ? 'releasing' : 'cancelling' );
		$this->tables?->cleanup( $release );
		Images::cleanup( $dir );
		$s['phase'] = $release ? 'released' : 'cancelled';
		$s['report']['last_restore'] = self::report( $s );
		unset( $s['plan'], $s['digest'], $s['checks'] );
		self::save( $dir, $s, 'inspected' );
	}

	public static function report( array $s ): array {
		$p = $s['plan'] ?? array();
		$db = $p['database'] ?? array();
		return array(
			'phase' => $s['phase'], 'scope' => $p['scope'] ?? null, 'plan' => $s['digest'] ?? null,
			'expires' => $p['expires'] ?? null, 'tables' => count( $db['after'] ?? array() ),
			'rows' => array_sum( array_column( $db['after'] ?? array(), 0 ) ),
			'url_matches' => $db['rewritten'] ?? 0, 'images' => count( $p['images'] ?? array() ),
			'checks' => $s['checks'] ?? array(), 'journal' => $s['journal'] ?? array(),
			'links' => ! empty( $p['links'] ), 'avif' => ! empty( $p['avif'] ),
			'identity' => 'destination_users_preserved',
		);
	}

	public function run( string $action, array $opts ): array {
		$global = $this->jobs->vault( 0, 'restore-lock' );
		$inbox = $this->jobs->vault( null, 'inbox' );
		return $global->locked( function ( $root, $lease ) use ( $action, $opts, $inbox ) {
			return $inbox->locked( function ( $dir, $s ) use ( $root, $lease, $action, $opts ) {
				Tables::guard( $s, 'empty' );
				if ( 'status' === $action ) {
					return self::report( $s );
				}
				Tables::guard( true === ( $opts['offline'] ?? false ), 'offline_required' );
				if ( 'prepare' === $action ) {
					Tables::guard( ! $lease && ! isset( $s['plan'] ), 'occupied' );
					Vault::checkpoint( $root, array( 'version' => 1, 'id' => $s['id'] ) );
					try {
						$this->prepare( $dir, $s, $opts );
					} catch ( \Throwable $e ) {
						if ( ! isset( $s['plan'] ) ) {
							Vault::clean( $root );
						}
						throw $e;
					}
				} else {
					Tables::guard( $lease && $s['id'] === $lease['id'], 'occupied' );
					if ( 'cancel' === $action && ! isset( $s['plan'] ) ) {
						Vault::clean( $root );
						return self::report( $s );
					}
					$this->adapters( $dir, $s, 'cancel' === $action );
					if ( 'cancel' !== $action ) {
						Tables::guard( isset( $s['digest'] ) && hash_equals( self::digest( $s ), (string) ( $opts['plan'] ?? '' ) ) &&
							hash_equals( $s['digest'], (string) $opts['plan'] ) && ( $opts['confirm'] ?? '' ) === parse_url( $s['target']['home'], PHP_URL_HOST ), 'consent' );
					}
					switch ( $action ) {
						case 'apply':
							$this->apply( $dir, $s );
							break;
						case 'rollback':
							$this->rollback( $dir, $s );
							break;
						case 'cancel':
						case 'release':
							$this->cleanup( $dir, $s, 'release' === $action );
							Vault::clean( $root );
							$this->jobs->schedule( get_current_user_id() );
							return $s['report']['last_restore'];
						default:
							throw new \RuntimeException( 'action' );
					}
				}
				return self::report( $s );
			} );
		} );
	}
}
