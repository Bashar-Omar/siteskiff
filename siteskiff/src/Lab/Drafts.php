<?php
namespace SiteSkiff\Lab;

defined( 'ABSPATH' ) || exit;

/** Append-only drafts, explicit destination users, no roles, account creation or imported code. */
final class Drafts {
	private const TYPES = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp' );
	private array $created = array();

	public static function plan( array $bundle, array $map ): array {
		PrivateFile::check( 'siteskiff-content/1' === ( $bundle['format'] ?? null ) && ! empty( $bundle['sites'] ) && count( $bundle['sites'] ) <= 50 );
		PrivateFile::check( is_multisite() || ( ! $bundle['network'] && 1 === count( $bundle['sites'] ) ), 'network_admin' );
		$targets = Selection::sites();
		$plan = array();
		foreach ( $bundle['sites'] as $site ) {
			$source = $site['blog'];
			$target = array_search( $map['sites'][ $source ] ?? '', $targets, true );
			PrivateFile::check( $target && ! isset( $plan[ $source ] ) && ! in_array( $target, array_column( $plan, 'blog' ), true ), 'mapping' );
			Selection::at( $target, static function () use ( $site, $map ) {
				PrivateFile::check( count( $site['posts'] ) <= 500 );
				$ids = array();
				foreach ( $site['posts'] as $row ) {
					$author = $map['authors'][ $row['author'] ] ?? null;
					PrivateFile::check( is_int( $author ) && $author > 0 && get_userdata( $author ) && ( ! is_multisite() || is_user_member_of_blog( $author ) ), 'author' );
					PrivateFile::check( in_array( $row['type'], array( 'post', 'page' ), true ) && is_int( $row['id'] ) && $row['id'] > 0 && ! isset( $ids[ $row['id'] ] ) );
					$ids[ $row['id'] ] = true;
					PrivateFile::check( ! $row['thumbnail'] || isset( $site['media'][ $row['thumbnail'] ] ), 'thumbnail' );
					PrivateFile::check( ! array_diff( $row['terms'], array_keys( $site['terms'] ) ) );
				}
				foreach ( $site['media'] as $img ) {
					self::decode( $img );
				}
				foreach ( $site['terms'] as $term ) {
					PrivateFile::check( in_array( $term['tax'], array( 'category', 'post_tag' ), true ) && ! empty( $term['name'] ) );
				}
			} );
			$plan[ $source ] = array(
				'blog' => $target, 'home' => $targets[ $target ], 'posts' => count( $site['posts'] ),
				'media' => count( $site['media'] ), 'terms' => count( $site['terms'] ),
			);
		}
		return array( 'sites' => $plan, 'confirm' => hash( 'sha256', wp_json_encode( array( $plan, $map, $bundle, get_current_user_id() ), JSON_THROW_ON_ERROR ) ) );
	}

	private static function decode( array $img ): string {
		$data = base64_decode( $img['data'], true );
		PrivateFile::check( isset( self::TYPES[ $img['mime'] ] ) && $data && strlen( $data ) <= 4194304 && hash_equals( $img['sha256'], hash( 'sha256', $data ) ), 'image' );
		$info = @getimagesizefromstring( $data );
		PrivateFile::check( $info && $img['mime'] === $info['mime'] && $info[0] * $info[1] <= 20000000, 'image' );
		return $data;
	}

	public function apply( array $bundle, array $map, string $confirm ): array {
		$plan = self::plan( $bundle, $map );
		PrivateFile::check( hash_equals( $plan['confirm'], $confirm ), 'confirmation' );
		// A repeated command must not silently add a second set of posts after an interrupted run.
		$marker = 'siteskiff_drafts_' . $plan['confirm'];
		PrivateFile::check( add_option( $marker, 'started', '', false ), 'already_started' );
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$urls = array();
		$result = array();
		foreach ( $bundle['sites'] as $site ) {
			if ( $site['home'] ) {
				$urls[ trailingslashit( $site['home'] ) ] = trailingslashit( $plan['sites'][ $site['blog'] ]['home'] );
			}
		}
		try {
			foreach ( $bundle['sites'] as $site ) {
				$key = $site['blog'];
				$target = $plan['sites'][ $key ]['blog'];
				$result[ $key ] = Selection::at( $target, function () use ( $site, $map, &$urls ) {
					return $this->allocate( $site, $map['authors'], $urls );
				} );
			}
			foreach ( $bundle['sites'] as $site ) {
				$key = $site['blog'];
				Selection::at( $plan['sites'][ $key ]['blog'], function () use ( $site, $result, $key, $urls ) {
					$this->link( $site, $result[ $key ], $urls );
				} );
			}
		} catch ( \Throwable $e ) {
			foreach ( array_reverse( $this->created ) as [ $blog, $type, $id ] ) {
				Selection::at( $blog, static fn() => match ( $type ) {
					'attachment' => wp_delete_attachment( $id, true ),
					'post' => wp_delete_post( $id, true ),
					default => wp_delete_term( $id, $type ),
				} );
			}
			throw $e;
		}
		update_option( $marker, 'complete', false );
		return $result;
	}

	private function allocate( array $site, array $authors, array &$urls ): array {
		$blog = get_current_blog_id();
		$terms = $posts = $media = array();
		foreach ( $site['terms'] as $key => $term ) {
			$tax = $term['tax'];
			$parent = $term['parent'] ? ( $terms[ $term['parent'] ] ?? -1 ) : 0;
			PrivateFile::check( $parent >= 0 );
			$prior = get_term_by( 'slug', $term['slug'], $tax );
			if ( $prior ) {
				PrivateFile::check( $parent === (int) $prior->parent && $prior->name === $term['name'], 'term_collision' );
				$terms[ $key ] = (int) $prior->term_id;
			} else {
				$r = wp_insert_term( sanitize_text_field( $term['name'] ), $tax, array( 'slug' => sanitize_title( $term['slug'] ), 'parent' => $parent ) );
				PrivateFile::check( ! is_wp_error( $r ), 'term' );
				$terms[ $key ] = (int) $r['term_id'];
				$this->created[] = array( $blog, $tax, $terms[ $key ] );
			}
		}
		foreach ( $site['posts'] as $row ) {
			$id = wp_insert_post( wp_slash( array(
				'post_type' => $row['type'], 'post_status' => 'draft', 'post_title' => sanitize_text_field( $row['title'] ) ?: 'Imported draft',
				'post_author' => $authors[ $row['author'] ], 'comment_status' => 'closed', 'ping_status' => 'closed',
			) ), true );
			PrivateFile::check( ! is_wp_error( $id ) && $id > 0, 'post' );
			$this->created[] = array( $blog, 'post', $id );
			$posts[ $row['id'] ] = $id;
			if ( $row['link'] ) {
				$urls[ $row['link'] ] = get_permalink( $id );
			}
		}
		foreach ( $site['media'] as $source => $img ) {
			$file = wp_upload_bits( 'skiff-' . bin2hex( random_bytes( 10 ) ) . '.' . self::TYPES[ $img['mime'] ], null, self::decode( $img ) );
			PrivateFile::check( empty( $file['error'] ), 'upload' );
			$id = wp_insert_attachment( array( 'post_title' => 'Imported image', 'post_mime_type' => $img['mime'] ), $file['file'], $posts[ $img['parent'] ] ?? 0, true );
			if ( ! $id || is_wp_error( $id ) ) {
				wp_delete_file( $file['file'] );
				throw new \RuntimeException( 'attachment' );
			}
			$this->created[] = array( $blog, 'attachment', $id );
			$media[ $source ] = $id;
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file['file'] ) );
			if ( $img['url'] ) {
				$urls[ $img['url'] ] = wp_get_attachment_url( $id );
			}
		}
		return compact( 'posts', 'terms', 'media' );
	}

	private function link( array $site, array $ids, array $urls ): void {
		foreach ( $site['posts'] as $row ) {
			$id = $ids['posts'][ $row['id'] ];
			$content = strtr( $row['content'], $urls );
			$content = preg_replace_callback( '/\bwp-image-(\d+)\b/', static fn( $m ) => 'wp-image-' . ( $ids['media'][ $m[1] ] ?? $m[1] ), $content );
			$result = wp_update_post( wp_slash( array(
				'ID' => $id, 'post_parent' => $ids['posts'][ $row['parent'] ] ?? 0,
				'post_content' => wp_kses_post( $content ), 'post_excerpt' => wp_kses_post( strtr( $row['excerpt'], $urls ) ),
			) ), true );
			PrivateFile::check( ! is_wp_error( $result ) && $id === $result, 'links' );
			if ( $row['thumbnail'] ) {
				PrivateFile::check( (bool) set_post_thumbnail( $id, $ids['media'][ $row['thumbnail'] ] ), 'thumbnail' );
			}
			foreach ( array( 'category', 'post_tag' ) as $tax ) {
				$terms = array();
				foreach ( $row['terms'] as $key ) {
					if ( $site['terms'][ $key ]['tax'] === $tax ) {
						$terms[] = $ids['terms'][ $key ];
					}
				}
				if ( $terms ) {
					PrivateFile::check( ! is_wp_error( wp_set_object_terms( $id, $terms, $tax ) ), 'terms' );
				}
			}
		}
	}
}
