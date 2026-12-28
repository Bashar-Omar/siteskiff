<?php
namespace SiteSkiff\Drive;

use SiteSkiff\Vault;
use SiteSkiff\Import\Inbox;

defined( 'ABSPATH' ) || exit;

/** One resumable upload transaction per tick, including recovery of ambiguous acknowledgements. */
final class Delivery {
	private const FIELDS = 'id,size,sha256Checksum,parents,trashed';
	public function __construct( private Api $api ) {}

	private function id( array &$auth ): string {
		$r = $this->api->request( $auth, 'GET', Api::ROOT . 'files/generateIds?count=1&space=drive' );
		$id = json_decode( $r['body'], true, 6 )['ids'][0] ?? '';
		Api::check( 200 === $r['code'] && preg_match( '/^[a-zA-Z0-9_-]{4,160}$/D', $id ) );
		return $id;
	}

	private function folder( array &$s, string $month, callable $save ): string {
		$parent = '';
		foreach ( array( 'SiteSkiff', $s['site'], substr( $month, 0, 4 ), substr( $month, 5, 2 ) ) as $name ) {
			$key = $parent . '/' . $name;
			if ( ! isset( $s['folders'][ $key ] ) ) {
				$s['folders'][ $key ] = array( 'id' => $this->id( $s['credentials'] ) );
				$save( $s );
			}
			$folder = &$s['folders'][ $key ];
			if ( empty( $folder['ready'] ) ) {
				$metadata = array( 'id' => $folder['id'], 'name' => $name, 'mimeType' => 'application/vnd.google-apps.folder' );
				if ( $parent ) {
					$metadata['parents'] = array( $parent );
				}
				$r = $this->api->request( $s['credentials'], 'POST', Api::ROOT . 'files?fields=id', array( 'Content-Type' => 'application/json' ), json_encode( $metadata, JSON_THROW_ON_ERROR ) );
				if ( 409 === $r['code'] ) {
					$r = $this->api->request( $s['credentials'], 'GET', Api::ROOT . 'files/' . $folder['id'] . '?fields=id,mimeType,parents,trashed' );
					$existing = json_decode( $r['body'], true, 6 );
					Api::check( empty( $existing['trashed'] ) && $metadata['mimeType'] === ( $existing['mimeType'] ?? null )
						&& ( ! $parent || array( $parent ) === ( $existing['parents'] ?? null ) ) );
				}
				Api::check( in_array( $r['code'], array( 200, 201 ), true ) && $folder['id'] === ( json_decode( $r['body'], true, 6 )['id'] ?? null ) );
				$folder['ready'] = true;
				$save( $s );
			}
			$parent = $folder['id'];
			unset( $folder );
		}
		return $parent;
	}

	private function verify( array &$s, array $job ): bool {
		$r = $this->api->request( $s['credentials'], 'GET', Api::ROOT . 'files/' . $job['remote'] . '?fields=' . self::FIELDS );
		if ( 404 === $r['code'] ) {
			return false;
		}
		$m = json_decode( $r['body'], true, 6 );
		Api::check( 200 === $r['code'] && $job['remote'] === ( $m['id'] ?? null ) && empty( $m['trashed'] ) &&
			array( $job['folder'] ) === ( $m['parents'] ?? null ) && (int) ( $m['size'] ?? 0 ) === $job['size'] &&
			hash_equals( $job['digest'], $m['sha256Checksum'] ?? '' ), 'integrity' );
		return true;
	}

	public function tick( array &$s, string $path, callable $save ): bool {
		$j = &$s['queue'][0];
		$auth = &$s['credentials'];
		$size = $j['size'];
		Api::check( is_file( $path ) && ! is_link( $path ) && filesize( $path ) === $size, 'integrity' );
		if ( empty( $j['uri'] ) ) {
			if ( ! empty( $j['remote'] ) && $this->verify( $s, $j ) ) {
				return true;
			}
			$info = $this->api->about( $auth );
			$q = $info['storageQuota'] ?? array();
			Api::check( ! isset( $q['limit'] ) || (int) $q['limit'] - (int) ( $q['usage'] ?? 0 ) >= $size, 'quota' );
			$j['folder'] = $this->folder( $s, gmdate( 'Y-m', $j['at'] ), $save );
			$j['remote'] ??= $this->id( $auth );
			$save( $s );
			$r = $this->api->request( $auth, 'POST', Api::UPLOAD . '?uploadType=resumable&fields=' . self::FIELDS, array(
				'Content-Type' => 'application/json', 'X-Upload-Content-Type' => 'application/octet-stream', 'X-Upload-Content-Length' => (string) $size,
			), json_encode( array( 'id' => $j['remote'], 'name' => $j['name'], 'parents' => array( $j['folder'] ) ), JSON_THROW_ON_ERROR ) );
			Api::check( 200 === $r['code'] );
			Api::session( $r['location'] );
			$j['uri'] = $r['location'];
			$j['offset'] = 0;
			$j['probe'] = false;
			return false;
		}
		$offset = $j['offset'];
		$probe = $j['probe'];
		$body = '';
		$range = "bytes */$size";
		if ( ! $probe ) {
			$length = min( 4194304, $size - $offset );
			$body = file_get_contents( $path, false, null, $offset, $length );
			Api::check( strlen( $body ) === $length, 'integrity' );
			$range = "bytes $offset-" . ( $offset + $length - 1 ) . "/$size";
			$j['probe'] = true;
			$save( $s );
		}
		$r = $this->api->request( $auth, 'PUT', $j['uri'], array(
			'Content-Range' => $range, 'Content-Type' => 'application/octet-stream', 'Content-Length' => (string) strlen( $body ),
		), $body );
		if ( in_array( $r['code'], array( 404, 410 ), true ) ) {
			unset( $j['uri'] );
			throw new \RuntimeException( 'retry' );
		}
		if ( 308 === $r['code'] ) {
			$received = 0;
			if ( ! empty( $r['range'] ) ) {
				Api::check( (bool) preg_match( '/^bytes=0-([0-9]+)$/D', $r['range'], $matches ), 'integrity' );
				$received = (int) $matches[1] + 1;
			}
			Api::check( $received >= 0 && $received < $size && $received <= $offset + ( $probe ? 4194304 : strlen( $body ) ), 'integrity' );
			$j['offset'] = $received;
			$j['probe'] = false;
			Api::check( $probe || $received > $offset, 'retry' );
			return false;
		}
		Api::check( in_array( $r['code'], array( 200, 201 ), true ) && $this->verify( $s, $j ), 'integrity' );
		return true;
	}

	public function receive( array &$s, array $item, Inbox $inbox, array $target ): array {
		Api::check( 'portable' === $item['kind'] );
		$box = $inbox->run( 'status', array(), $target );
		if ( 'empty' === $box['phase'] ) {
			Api::check( $this->verify( $s, $item ), 'integrity' );
			$box = $inbox->run( 'begin', $item, $target, '', $item );
		}
		Api::check( ( $box['transfer'] ?? '' ) === $item['id'] && 'receiving' === $box['phase'], 'inbox' );
		$start = $box['received'];
		$end = min( $item['size'], $start + Inbox::CHUNK ) - 1;
		$r = $this->api->request( $s['credentials'], 'GET', Api::ROOT . 'files/' . $item['remote'] . '?alt=media', array( 'Range' => "bytes=$start-$end" ) );
		Api::check( ( ( 206 === $r['code'] && "bytes $start-$end/" . $item['size'] === $r['content_range'] )
			|| ( 200 === $r['code'] && ! $start && $item['size'] <= Inbox::CHUNK ) ) && strlen( $r['body'] ) === $end - $start + 1, 'integrity' );
		$box = $inbox->run( 'chunk', $box + array( 'offset' => $start, 'digest' => hash( 'sha256', $r['body'] ) ), $target, $r['body'] );
		Api::check( in_array( $box['phase'], array( 'receiving', 'encrypted' ), true ), 'integrity' );
		return array_intersect_key( $box, array_flip( array( 'phase', 'size', 'received' ) ) );
	}
}
