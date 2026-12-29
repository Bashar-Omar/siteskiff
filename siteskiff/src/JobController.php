<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

final class JobController {
	public function __construct( private Catalog $catalog ) {}

	public static function allowed(): bool {
		return ! is_multisite() && current_user_can( 'manage_options' ) && current_user_can( 'install_plugins' ) && current_user_can( 'install_themes' );
	}

	public function vault( ?int $owner = null, string $slot = '' ): Vault {
		$base = defined( 'SITESKIFF_STORAGE_DIR' ) ? SITESKIFF_STORAGE_DIR : sys_get_temp_dir();
		$key  = hash_hmac( 'sha256', ABSPATH . '|' . get_current_blog_id() . '|' . ( $owner ?? get_current_user_id() ) . $slot, wp_salt( 'auth' ) );
		$uploads = wp_get_upload_dir();
		return new Vault( $base, $key, array( ABSPATH, WP_CONTENT_DIR, WP_PLUGIN_DIR, $uploads['basedir'], $_SERVER['DOCUMENT_ROOT'] ?? '' ) );
	}

	public function schedule( int $owner, int $delay = DAY_IN_SECONDS ): void {
		if ( $owner > 0 && ! wp_next_scheduled( 'siteskiff_expire', array( $owner ) ) ) {
			wp_schedule_single_event( time() + $delay + 10, 'siteskiff_expire', array( $owner ) );
		}
	}

	public function cleanup( int $owner ): void {
		if ( $owner < 1 ) {
			return;
		}
		try {
			$vault = $this->vault( $owner );
			$engine = new Engine( $vault, new Inventory() );
			$engine->expire( DAY_IN_SECONDS );
			$retry = $vault->locked( static function ( $dir, $state ) {
				$pending = $dir . '/database.pending';
				if ( is_file( $pending ) && filemtime( $pending ) < time() - DAY_IN_SECONDS ) {
					unlink( $pending );
				}
				return is_file( $pending ) || ( $state && 'ready' !== $state['phase'] );
			} );
			$inbox = new Import\Inbox( $this->vault( $owner, 'inbox' ), new Import\Inspector() );
			$pending = false;
			foreach ( array( $this->vault( 0, 'peer-source' ), $this->vault( $owner, 'peer-target' ) ) as $session ) {
				$pending = $session->locked( array( Peer\Session::class, 'current' ) ) || $pending;
			}
			if ( $inbox->expire() || $retry || $pending ) {
				$this->schedule( $owner, HOUR_IN_SECONDS );
			}
		} catch ( \Throwable ) {
			$this->schedule( $owner, HOUR_IN_SECONDS );
		}
	}

	public function engine(): Engine {
		$portable = current_user_can( 'export' ) ? new Portable\Capture( new Database\Controller( $this ), new Portable\Bundle() ) : null;
		return new Engine( $this->vault(), new Inventory(), $portable );
	}

	public function doctor(): array {
		$info = array(
			'php' => PHP_VERSION, 'memory' => ini_get( 'memory_limit' ), 'zip' => class_exists( 'ZipArchive' ),
			'zlib' => function_exists( 'gzdeflate' ), 'storage' => false, 'free' => null,
		);
		try {
			$vault = $this->vault();
			$path = $vault->directory();
			$vault->locked( static function ( $dir ) {
				$tmp = $dir . '/probe-' . bin2hex( random_bytes( 8 ) );
				$f = Vault::open( $tmp, 'x+b' );
				try {
					Vault::write( $f, 'ok' );
					Vault::sync( $f );
					rewind( $f );
					if ( 'ok' !== fread( $f, 2 ) ) {
						throw new \RuntimeException( 'io' );
					}
				} finally {
					fclose( $f );
					unlink( $tmp );
				}
			} );
			$info['storage'] = PHP_INT_SIZE >= 8;
			$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $path ) : false;
			$info['free'] = false === $free ? null : (int) $free;
		} catch ( \Throwable $e ) {
			$info['busy'] = 'busy' === $e->getMessage();
		}
		$info['checks'] = HostChecks::inspect( $info );
		return $info;
	}

	public function ajax(): void {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || ! self::allowed() || ! check_ajax_referer( 'siteskiff_job', 'token', false ) ) {
			wp_send_json_error( 'denied', 403 );
		}
		$command = sanitize_key( wp_unslash( $_POST['command'] ?? '' ) );
		$id = sanitize_key( wp_unslash( $_POST['job'] ?? '' ) );
		try {
			$browser = new FolderBrowser( $this->catalog );
			if ( 'folders' === $command ) {
				wp_send_json_success( $browser->children( (string) wp_unslash( $_POST['root'] ?? '' ), (string) ( $_POST['folder'] ?? '' ), (int) ( $_POST['offset'] ?? 0 ) ) );
			}
			if ( 'media' === $command ) {
				wp_send_json_success( FolderBrowser::media( (int) ( $_POST['offset'] ?? 0 ) ) );
			}
			$engine = $this->engine();
			if ( in_array( $command, array( 'plan', 'bundle' ), true ) ) {
				$groups = json_decode( wp_unslash( (string) ( $_POST['groups'] ?? '[]' ) ), true, 3, JSON_THROW_ON_ERROR );
				if ( ! is_array( $groups ) || ! current_user_can( 'export' ) ) {
					throw new \InvalidArgumentException();
				}
				$planner = new Portable\Planner( $this->catalog, new Database\Controller( $this ) );
				$plan = $planner->build( $groups );
				if ( 'plan' === $command ) {
					wp_send_json_success( Portable\Planner::preview( $plan ) );
				}
				if ( $plan['blockers'] || '1' !== ( $_POST['private_backup'] ?? '' ) || ! hash_equals( $plan['binding'], (string) ( $_POST['binding'] ?? '' ) ) ) {
					throw new \RuntimeException( 'stale' );
				}
				$this->schedule( get_current_user_id() );
				$job = $engine->start( $plan['items'], array(), $plan['scope'] );
			} elseif ( 'start' === $command ) {
				$keys = json_decode( wp_unslash( (string) ( $_POST['keys'] ?? '[]' ) ), true, 4, JSON_THROW_ON_ERROR );
				if ( ! is_array( $keys ) || ! array_is_list( $keys ) ) {
					throw new \InvalidArgumentException();
				}
				$filter = json_decode( wp_unslash( (string) ( $_POST['filter'] ?? '{}' ) ), true, 3, JSON_THROW_ON_ERROR );
				if ( ! is_array( $filter ) ) {
					throw new \InvalidArgumentException();
				}
				$folder = (string) ( $_POST['folder'] ?? '' );
				$items = '' === $folder ? $this->catalog->select( $keys, true ) : $browser->select( $folder );
				$this->schedule( get_current_user_id() );
				$job = $engine->start( $items, $filter );
			} else {
				$revision = filter_var( $_POST['revision'] ?? null, FILTER_VALIDATE_INT );
				if ( 'status' !== $command && false === $revision ) {
					throw new \RuntimeException( 'stale' );
				}
				$job = $engine->command( $command, $id, (int) $revision );
			}
			if ( 'review' === $job['phase'] ) {
				$job['review'] = add_query_arg(
					array( 'action' => 'siteskiff_review', 'job' => $job['id'], '_wpnonce' => wp_create_nonce( 'siteskiff_review_' . $job['id'] ) ),
					admin_url( 'admin-post.php' )
				);
			}
			if ( 'ready' === $job['phase'] ) {
				$job['url'] = add_query_arg(
					array( 'action' => 'siteskiff_stream', 'job' => $job['id'], '_wpnonce' => wp_create_nonce( 'siteskiff_download_' . $job['id'] ) ),
					admin_url( 'admin-post.php' )
				);
			}
			wp_send_json_success( $job );
		} catch ( \InvalidArgumentException | \JsonException $e ) {
			wp_send_json_error( 'selection', 400 );
		} catch ( \Throwable $e ) {
			$code = in_array( $e->getMessage(), array( 'storage', 'existing', 'busy', 'stale', 'io', 'invalid_state' ), true ) ? $e->getMessage() : 'io';
			wp_send_json_error( $code, in_array( $code, array( 'busy', 'existing', 'stale' ), true ) ? 409 : 500 );
		}
	}

	public static function range( string $input, int $size ): ?array {
		if ( '' === $input ) {
			return array( 0, $size - 1 );
		}
		if ( ! preg_match( '/^bytes=(\d*)-(\d*)$/D', $input, $m ) || ( '' === $m[1] && '' === $m[2] ) ) {
			return null;
		}
		$start = '' === $m[1] ? max( 0, $size - (int) $m[2] ) : (int) $m[1];
		$end = '' === $m[2] || '' === $m[1] ? $size - 1 : min( $size - 1, (int) $m[2] );
		return $start > $end ? null : array( $start, $end );
	}

	public function review(): void {
		if ( 'GET' !== $_SERVER['REQUEST_METHOD'] || ! self::allowed() || ! current_user_can( 'export' ) ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		$id = sanitize_key( wp_unslash( $_GET['job'] ?? '' ) );
		check_admin_referer( 'siteskiff_review_' . $id );
		try {
			$this->vault()->locked( static function ( $dir, $state ) use ( $id ) {
				if ( empty( $state['portable'] ) || 'review' !== $state['phase'] || ! hash_equals( $state['id'], $id ) ) {
					throw new \RuntimeException( 'stale' );
				}
				nocache_headers();
				header( 'Content-Type: application/octet-stream' );
				header( 'Content-Disposition: attachment; filename="siteskiff-review.jsonl"' );
				header( 'X-Content-Type-Options: nosniff' );
				foreach ( Portable\Review::records( $dir, $state ) as $row ) {
					echo wp_json_encode( $row ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSONL download.
				}
			} );
		} catch ( \Throwable ) {
			if ( ! headers_sent() ) {
				status_header( 404 );
			}
		}
		exit;
	}

	public function stream(): void {
		$id = sanitize_key( wp_unslash( $_GET['job'] ?? '' ) );
		if ( ! self::allowed() || ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_download_' . $id );
		try {
			$this->engine()->download( $id, static function ( $fp, $length, $bundle ) use ( $id ) {
				$etag = '"' . $id . '"';
				$range = trim( $_SERVER['HTTP_RANGE'] ?? '' );
				if ( ( $_SERVER['HTTP_IF_RANGE'] ?? $etag ) !== $etag ) {
					$range = '';
				}
				$bounds = self::range( $range, $length );
				nocache_headers();
				header( 'Accept-Ranges: bytes' );
				header( 'ETag: ' . $etag );
				header( 'X-Content-Type-Options: nosniff' );
				if ( null === $bounds ) {
					status_header( 416 );
					header( 'Content-Range: bytes */' . $length );
					return;
				}
				[ $start, $end ] = $bounds;
				if ( 0 !== fseek( $fp, $start ) ) {
					throw new \RuntimeException( 'io' );
				}
				if ( '' !== $range ) {
					status_header( 206 );
					header( "Content-Range: bytes $start-$end/$length" );
				}
				$left = $end - $start + 1;
				header( 'Content-Length: ' . $left );
				header( 'Content-Type: application/octet-stream' );
				header( 'Content-Disposition: attachment; filename="siteskiff-' . $id . ( $bundle ? '.ssk.zip' : '.ssk' ) . '"' );
				if ( 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
					return;
				}
				while ( $left && ! connection_aborted() ) {
					$data = fread( $fp, min( $left, 262144 ) );
					if ( false === $data || '' === $data ) {
						break;
					}
					echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary download.
					$left -= strlen( $data );
					flush();
				}
			} );
		} catch ( \Throwable $e ) {
			if ( ! headers_sent() ) {
				status_header( 'busy' === $e->getMessage() ? 409 : 404 );
			}
		}
		exit;
	}
}
