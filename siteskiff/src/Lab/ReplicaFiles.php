<?php
namespace SiteSkiff\Lab;

use SiteSkiff\LocalFiles;

defined( 'ABSPATH' ) || exit;

final class ReplicaFiles {
	private const CORE = array( 'index.php', 'wp-admin', 'wp-includes', 'wp-activate.php', 'wp-blog-header.php', 'wp-comments-post.php', 'wp-cron.php', 'wp-links-opml.php', 'wp-load.php', 'wp-login.php', 'wp-mail.php', 'wp-settings.php', 'wp-signup.php', 'wp-trackback.php', 'xmlrpc.php', 'wp-content' );
	private const CONTENT = array( 'index.php', 'languages', 'plugins', 'themes', 'mu-plugins', 'uploads' );

	private static function entries( string $root, string $dir, bool $filter ): \Generator {
		$items = scandir( $root . $dir );
		PrivateFile::check( is_array( $items ), 'read_directory' );
		foreach ( $items as $name ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			if ( $filter && ( ( '' === $dir && ! in_array( $name, self::CORE, true ) ) ||
				( 'wp-content/' === $dir && ! in_array( $name, self::CONTENT, true ) ) ||
				in_array( strtolower( $name ), array( 'wp-config.php', '.git', '.env', '.user.ini', '.htaccess', 'web.config' ), true ) ) ) {
				continue;
			}
			$path = $dir . $name;
			$file = $root . $path;
			PrivateFile::check( ! is_link( $file ) && ( is_file( $file ) || is_dir( $file ) ) && ! preg_match( '~[\x00-\x1f\\\\]~', $name ), 'unsafe_path' );
			yield $path => is_dir( $file );
			if ( is_dir( $file ) ) {
				yield from self::entries( $root, $path . '/', $filter );
			}
		}
	}

	private static function copyFile( string $source, string $dest, string $workspace, string $digest ): void {
		$size = filesize( $source );
		PrivateFile::check( false !== $size, 'file_size' );
		ReplicaSpace::requireBytes( $workspace, $size );
		$temp = $workspace . '/part-' . bin2hex( random_bytes( 12 ) );
		$input = LocalFiles::open( $source, 'rb' );
		PrivateFile::check( false !== $input, 'read_file' );
		$output = LocalFiles::open( $temp, 'xb' );
		try {
			PrivateFile::check( $output && LocalFiles::permissions( $temp, 0600 ) && $size === @stream_copy_to_stream( $input, $output )
				&& @fflush( $output ) && @fsync( $output ), 'write_failed' );
			PrivateFile::check( hash_file( 'sha256', $temp ) === $digest && ! file_exists( $dest )
				&& ! is_link( $dest ) && LocalFiles::publish( $temp, $dest ), 'file_commit' );
		} finally {
			LocalFiles::close( $input );
			if ( $output ) {
				LocalFiles::close( $output );
				if ( is_file( $temp ) && ! is_link( $temp ) ) {
					LocalFiles::remove( $temp );
				}
			}
		}
	}

	public static function inventory( string $root, bool $filter, ?string $copy = null, bool $resume = false ): array {
		$hash = hash_init( 'sha256' );
		$bytes = $files = 0;
		foreach ( self::entries( $root, '', $filter ) as $path => $directory ) {
			$source = $root . $path;
			$digest = $directory ? 'dir' : hash_file( 'sha256', $source );
			PrivateFile::check( false !== $digest, 'read_file' );
			if ( null !== $copy ) {
				$dest = $copy . $path;
				PrivateFile::check( ! is_link( $dest ), 'unsafe_path' );
				if ( file_exists( $dest ) ) {
					PrivateFile::check( $resume && ( $directory ? is_dir( $dest ) :
						is_file( $dest ) && hash_file( 'sha256', $dest ) === $digest ), 'file_drift' );
				} elseif ( $directory ) {
					PrivateFile::check( LocalFiles::directory( $dest, 0700 ), 'mkdir' );
				} else {
					self::copyFile( $source, $dest, dirname( $copy, 2 ), $digest );
				}
			}
			hash_update( $hash, $path . "\0" . $digest . "\0" );
			if ( ! $directory ) {
				++$files;
				$bytes += filesize( $source );
			}
		}
		return array( 'files' => $files, 'bytes' => $bytes, 'sha256' => hash_final( $hash ) );
	}
}
