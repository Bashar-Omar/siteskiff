<?php
namespace SiteSkiff\Lab;

defined( 'ABSPATH' ) || exit;

final class Selection {
	private array $authors = array();
	private int $remaining = 12582912;

	public static function sites(): array {
		if ( ! is_multisite() ) {
			return array( get_current_blog_id() => untrailingslashit( home_url() ) );
		}
		$blogs = get_sites( array( 'network_id' => get_current_network_id(), 'spam' => 0, 'deleted' => 0, 'archived' => 0, 'number' => 51 ) );
		PrivateFile::check( count( $blogs ) <= 50, 'network_limit' );
		$sites = array();
		foreach ( $blogs as $blog ) {
			$sites[ (int) $blog->blog_id ] = untrailingslashit( get_home_url( (int) $blog->blog_id ) );
		}
		PrivateFile::check( count( $sites ) === count( array_unique( $sites ) ) );
		return $sites;
	}

	public static function at( int $site, callable $task ): mixed {
		$switched = is_multisite() && $site !== get_current_blog_id();
		if ( $switched ) {
			switch_to_blog( $site );
		}
		try {
			PrivateFile::check( current_user_can( 'manage_options' ) && current_user_can( 'export' ) && current_user_can( 'import' ), 'denied' );
			return $task();
		} finally {
			if ( $switched ) {
				restore_current_blog();
			}
		}
	}

	public function export( array $options ): array {
		$masked = isset( $options['masked'] );
		$network = isset( $options['whole-network'] );
		$sites = self::sites();
		if ( $network ) {
			PrivateFile::check( is_multisite() && ! isset( $options['source-site'] ) && ! isset( $options['ids'] ), 'network_admin' );
		} else {
			$site = (int) ( $options['source-site'] ?? get_current_blog_id() );
			PrivateFile::check( isset( $sites[ $site ] ), 'site' );
			$sites = array( $site => $sites[ $site ] );
		}
		$bundle = array( 'format' => 'siteskiff-content/1', 'network' => $network, 'masked' => $masked, 'sites' => array() );
		foreach ( $sites as $blog => $home ) {
			$bundle['sites'][] = self::at( $blog, fn() => $this->collect( $blog, $home, $options['ids'] ?? '', $masked ) );
		}
		return $bundle;
	}

	private function collect( int $blog, string $home, string $ids, bool $masked ): array {
		$args = array(
			'post_type' => array( 'post', 'page' ), 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
			'posts_per_page' => 501, 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => false,
		);
		if ( '' !== $ids ) {
			PrivateFile::check( (bool) preg_match( '/^[1-9]\d*(,[1-9]\d*)*$/D', $ids ) );
			$requested = explode( ',', $ids );
			PrivateFile::check( count( $requested ) <= 500, 'selection' );
			$args['post__in'] = array_values( array_unique( array_map( 'intval', $requested ) ) );
			PrivateFile::check( array_map( 'strval', $args['post__in'] ) === $requested, 'selection' );
		}
		$posts = get_posts( $args );
		// Respect site visibility filters and reject any substitution of requested IDs.
		PrivateFile::check( is_array( $posts ) && count( $posts ) <= 500, 'selection' );
		$seen = array();
		foreach ( $posts as $post ) {
			$id = (int) ( $post->ID ?? 0 );
			PrivateFile::check( $id > 0 && ! isset( $seen[ $id ] )
				&& in_array( $post->post_type ?? null, $args['post_type'], true )
				&& in_array( $post->post_status ?? null, $args['post_status'], true ), 'selection' );
			$seen[ $id ] = true;
		}
		if ( isset( $args['post__in'] ) ) {
			PrivateFile::check( count( $seen ) === count( $args['post__in'] )
				&& ! array_diff( $args['post__in'], array_keys( $seen ) ), 'selection' );
		}
		$site = array( 'blog' => $blog, 'home' => $masked ? '' : $home, 'posts' => array(), 'terms' => array(), 'media' => array() );
		foreach ( $posts as $post ) {
			$id = (int) $post->ID;
			PrivateFile::check( current_user_can( 'edit_post', $id ), 'denied' );
			$author = (int) $post->post_author;
			$this->authors[ $author ] ??= count( $this->authors ) + 1;
			$row = array(
				'id' => $id, 'author' => $masked ? $this->authors[ $author ] : $author, 'type' => $post->post_type, 'parent' => (int) $post->post_parent,
				'title' => $masked ? "Sample $id" : $post->post_title, 'content' => $masked ? "Synthetic content $id" : $post->post_content,
				'excerpt' => $masked ? '' : $post->post_excerpt, 'link' => $masked ? '' : get_permalink( $post ),
				'thumbnail' => $masked ? 0 : (int) get_post_thumbnail_id( $id ), 'terms' => array(),
			);
			foreach ( array( 'category', 'post_tag' ) as $tax ) {
				if ( ! is_object_in_taxonomy( $post->post_type, $tax ) ) {
					continue;
				}
				$terms = wp_get_object_terms( $id, $tax );
				PrivateFile::check( ! is_wp_error( $terms ) );
				foreach ( $terms as $term ) {
					$row['terms'][] = $this->term( $site, $term, $masked );
				}
			}
			if ( ! $masked ) {
				$media = array_keys( get_attached_media( 'image', $id ) );
				if ( $row['thumbnail'] ) {
					$media[] = $row['thumbnail'];
				}
				foreach ( array_unique( $media ) as $attachment ) {
					$site['media'][ $attachment ] ??= $this->image( $attachment );
				}
			}
			$site['posts'][] = $row;
		}
		return $site;
	}

	private function term( array &$site, \WP_Term $term, bool $masked, int $depth = 0 ): string {
		PrivateFile::check( $depth < 32 );
		$key = $term->taxonomy . '-' . $term->term_id;
		if ( ! isset( $site['terms'][ $key ] ) ) {
			$parent = $term->parent ? $this->term( $site, get_term( $term->parent, $term->taxonomy ), $masked, $depth + 1 ) : '';
			$site['terms'][ $key ] = array(
				'tax' => $term->taxonomy, 'parent' => $parent, 'name' => $masked ? "Sample $key" : $term->name,
				'slug' => $masked ? "sample-$key" : $term->slug,
			);
		}
		return $key;
	}

	private function image( int $id ): array {
		$file = get_attached_file( $id, true );
		$root = realpath( wp_get_upload_dir()['basedir'] );
		PrivateFile::check( $root && $file && is_file( $file ) && realpath( $file ) === $file && str_starts_with( $file, $root . '/' ), 'media_path' );
		$length = filesize( $file );
		PrivateFile::check( $length && $length <= min( 4194304, $this->remaining ), 'media_size' );
		$mime = wp_get_image_mime( $file );
		PrivateFile::check( in_array( $mime, array( 'image/jpeg', 'image/gif', 'image/webp', 'image/png' ), true ), 'media_type' );
		$this->remaining -= $length;
		$data = file_get_contents( $file, false, null, 0, $length + 1 );
		PrivateFile::check( strlen( $data ) === $length );
		return array(
			'parent' => (int) wp_get_post_parent_id( $id ), 'url' => wp_get_attachment_url( $id ), 'mime' => $mime,
			'sha256' => hash( 'sha256', $data ), 'data' => base64_encode( $data ),
		);
	}
}
