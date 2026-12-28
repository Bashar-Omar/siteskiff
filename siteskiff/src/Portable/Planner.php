<?php
namespace SiteSkiff\Portable;
use SiteSkiff\{Catalog,Database,JobController};

defined( 'ABSPATH' ) || exit;

/** Resolve recipes exclusively through the current installation. No caller-supplied paths. */
final class Planner {
	public const GROUPS = array( 'plugins', 'themes', 'uploads', 'mu-plugins', 'languages' );
	public const OMIT = array(
		'WordPress core, custom root files, drop-ins and server configuration',
		'Unregistered plugins and themes, remote media, links and hidden paths',
		'Caches, common backups, archives, key files and logs',
		'Views, triggers, routines, unprefixed, reserved and numeric site tables',
	);

	public function __construct( private Catalog $catalog, private Database\Controller $database ) {}

	public static function groups( array $groups ): array {
		if ( ! $groups || ! array_is_list( $groups ) || array_filter( $groups, static fn( $g ) => ! is_string( $g ) || ! in_array( $g, self::GROUPS, true ) ) ||
			count( array_unique( $groups ) ) !== count( $groups ) ) {
			throw new \InvalidArgumentException();
		}
		return array_values( array_intersect( self::GROUPS, $groups ) );
	}

	private function roots( array $groups, array &$omitted, array &$blockers ): array {
		$items = array();
		foreach ( $this->catalog->items() as $key => $item ) {
			if ( in_array( $item['type'], $groups, true ) ) {
				$items[ $key ] = array( 'path' => $item['path'] );
			}
		}
		$upload = wp_get_upload_dir();
		foreach ( array( 'uploads' => $upload['basedir'], 'mu-plugins' => WPMU_PLUGIN_DIR, 'languages' => WP_LANG_DIR ) as $key => $path ) {
			if ( ! in_array( $key, $groups, true ) ) {
				continue;
			}
			if ( ! $path || ! is_dir( $path ) ) {
				$omitted[] = $key . ' (missing locally)';
				continue;
			}
			if ( is_link( $path ) || ! realpath( $path ) ) {
				$blockers[] = 'invalid_root';
				continue;
			}
			$items[ $key ] = array( 'path' => realpath( $path ) );
		}
		ksort( $items );
		$paths = array();
		foreach ( $items as $item ) {
			$path = $item['path'] . DIRECTORY_SEPARATOR;
			if ( ! is_readable( $item['path'] ) || dirname( $item['path'] ) === $item['path'] ) {
				$blockers[] = 'invalid_root';
			}
			foreach ( array( ABSPATH, WP_CONTENT_DIR, WP_PLUGIN_DIR, ABSPATH . 'wp-admin', ABSPATH . 'wp-includes' ) as $protected ) {
				$real = realpath( $protected );
				if ( $real && str_starts_with( $real . DIRECTORY_SEPARATOR, $path ) ) {
					$blockers[] = 'unsafe_root';
				}
			}
			$paths[] = $path;
		}
		sort( $paths, SORT_STRING );
		foreach ( $paths as $i => $path ) {
			if ( $i && str_starts_with( $path, $paths[ $i - 1 ] ) ) {
				$blockers[] = 'overlapping_roots';
			}
		}
		return $items;
	}

	public function build( array $groups ): array {
		global $wp_version;
		if ( ! JobController::allowed() || ! current_user_can( 'export' ) ) {
			throw new \RuntimeException( 'denied' );
		}
		$groups = self::groups( $groups );
		$omitted = array_merge( self::OMIT, array_values( array_diff( self::GROUPS, $groups ) ) );
		$blockers = array();
		if ( ! class_exists( 'ZipArchive' ) ) {
			$blockers[] = 'zip_required';
		}
		$items = $this->roots( $groups, $omitted, $blockers );
		$tables = array();
		$estimate = 0;
		try {
			foreach ( $this->database->catalog() as $name => $table ) {
				if ( $table['enabled'] ) {
					$tables[] = $name;
					$estimate += (int) $table['bytes'];
				} else {
					$omitted[] = $name . ' (unsupported engine)';
				}
			}
		} catch ( \Throwable ) {
			$blockers[] = 'database_unavailable';
		}
		if ( ! $items || ! $tables ) {
			$blockers[] = 'empty_scope';
		}
		$scope = array(
			'groups' => $groups, 'include' => array_keys( $items ), 'omit' => $omitted, 'tables' => $tables,
			'wordpress' => $wp_version, 'php' => PHP_VERSION, 'locale' => get_locale(),
			'home' => home_url(), 'siteurl' => site_url(),
		);
		$binding = hash_hmac( 'sha256', json_encode( array( get_current_user_id(), $items, $scope ), JSON_THROW_ON_ERROR ), wp_salt( 'nonce' ) );
		return compact( 'items', 'scope', 'blockers', 'estimate', 'binding' );
	}

	public static function preview( array $plan ): array {
		$scope = $plan['scope'];
		unset( $scope['home'], $scope['siteurl'] );
		return $scope + array_intersect_key( $plan, array_flip( array( 'blockers', 'estimate', 'binding' ) ) );
	}

	public function dry_run( array $doctor ): array {
		$plan = $this->build( self::GROUPS );
		if ( ! $doctor['storage'] ) {
			$plan['blockers'][] = 'storage_unavailable';
		}
		return array(
			'recipe' => 'portable', 'consistency' => 'best-effort', 'groups' => self::GROUPS,
			'roots' => count( $plan['items'] ), 'tables' => count( $plan['scope']['tables'] ),
			'db_estimated_bytes' => $plan['estimate'], 'free_bytes' => $doctor['free'],
			'blockers' => array_values( array_unique( $plan['blockers'] ) ),
			'warnings' => array( 'file_size_unmeasured', 'plaintext', 'review_scope_in_admin' ),
		);
	}
}
