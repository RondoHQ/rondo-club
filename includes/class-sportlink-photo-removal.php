<?php
/** Remove a verified Sportlink import under the per-person photo lock. */
namespace Rondo\Media;

use Rondo\People\PhotoSync;
use Rondo\Users\ProfileChangeLog;

final class SportlinkPhotoRemoval {
	private const PENDING = '_rondo_pending_photo_removal';

	/** A retry must finish the old removal, never select a replacement thumbnail. */
	public static function remove( int $person, string $knvb ) {
		$current = (int) get_post_thumbnail_id( $person );
		$pending = get_post_meta( $person, self::PENDING, true );
		if ( $pending ) {
			if ( $pending['knvb'] !== $knvb ) {
				return PhotoSync::error( 'identity', 'Het gekoppelde profiel is gewijzigd.' );
			}
			$id = $pending['id'];
		} else {
			if ( ! $current ) {
				return 'absent';
			}
			if ( PhotoSync::protects_photo( $person ) ) {
				return 'manual_photo_protected';
			}
			$id = $current;
			if ( get_post_type( $id ) !== 'attachment' || wp_get_post_parent_id( $id ) !== $person
				|| ! ProfileChangeLog::is_sportlink_photo( $person, $id ) ) {
				return 'unverified_photo';
			}
			$pending = [
				'id'   => $id,
				'knvb' => $knvb,
				'plan' => self::private_files( $id ),
			];
			if ( ! $pending['plan'] && metadata_exists( 'post', $id, MemberMedia::META ) ) {
				return self::failure();
			}
			if ( ! add_post_meta( $person, self::PENDING, $pending, true ) ) {
				return self::failure();
			}
		}

		if ( $current === $id ) {
			if ( PhotoSync::protects_photo( $person ) || ! delete_post_meta( $person, '_thumbnail_id', $id ) ) {
				return self::failure();
			}
			ProfileChangeLog::record_photo( $person, $id, 0, 'sportlink' );
		}
		if ( $pending['plan'] && ! self::purge( $person, $id, $pending['plan'] ) ) {
			return self::failure();
		}
		if ( ! delete_post_meta( $person, self::PENDING, $pending ) ) {
			return self::failure();
		}
		return 'deleted';
	}

	private static function failure(): \WP_Error {
		return new \WP_Error( 'rondo_photo_cleanup', 'De foto kon niet volledig worden verwijderd.', [ 'status' => 500 ] );
	}

	/** Only private, individually owned directories qualify. Never glob by member name. */
	private static function private_files( int $id ): array {
		$marker = get_post_meta( $id, MemberMedia::META, true );
		if ( empty( $marker['directory'] ) || empty( $marker['main'] ) || ! wp_attachment_is_image( $id ) ) {
			return [];
		}
		$dir  = $marker['directory'];
		$main = $marker['main'];
		if ( dirname( $dir ) !== MemberMedia::directory() || ! preg_match( '/^[a-f0-9]{32}$/D', basename( $dir ) )
			|| realpath( $dir ) !== $dir || MemberMedia::file( $id ) !== $dir . '/' . $main ) {
			return [];
		}

		// Native private uploads have size metadata. Migrated portraits also list older derivatives.
		$meta            = wp_get_attachment_metadata( $id );
		$names           = array_merge(
			[ $main, $meta['original_image'] ?? '', $meta['source_image'] ?? '', $meta['thumb'] ?? '' ],
			array_column( $meta['sizes'] ?? [], 'file' ),
			array_column( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ), 'file' ),
			array_column( $marker['files'] ?? [], 'name' )
		);
		$original_hashes = array_column( $marker['files'] ?? [], 'sha256', 'name' );
		$files           = [];
		foreach ( array_unique( array_filter( $names ) ) as $name ) {
			$path = $dir . '/' . $name;
			if ( basename( $name ) !== $name || is_link( $path ) ) {
				return [];
			}
			if ( is_file( $path ) ) {
				$files[ $name ] = hash_file( 'sha256', $path );
				if ( ! $files[ $name ] || ( isset( $original_hashes[ $name ] ) && $original_hashes[ $name ] !== $files[ $name ] ) ) {
					return [];
				}
			}
		}
		return [
			'folder' => basename( $dir ),
			'files'  => $files,
		];
	}

	/** WordPress deletion clears every thumbnail referencing the attachment, so check all post types first. */
	private static function shared( int $id, string $folder ): bool {
		$query               = [
			'post_type'        => array_values( get_post_types() ),
			'post_status'      => array_values( get_post_stati() ),
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'post__not_in'     => [ $id ],
		];
		$query['meta_query'] = [
			'relation' => 'OR',
			[
				'key'         => [ '_thumbnail_id', 'media_attachment_id', 'program_attachment_id', 'iva-certificaat', '_menu_item_object_id' ],
				'compare_key' => 'IN',
				'value'       => $id,
			],
			[
				'key'     => 'photo_gallery',
				'value'   => '(^|[^0-9])' . $id . '([^0-9]|$)',
				'compare' => 'REGEXP',
			],
			[
				'key'         => [ '_wp_attached_file', MemberMedia::META, '_wp_attachment_metadata' ],
				'compare_key' => 'IN',
				'value'       => $folder,
				'compare'     => 'LIKE',
			],
		];
		if ( get_posts( $query ) ) {
			return true;
		}
		unset( $query['meta_query'] );
		$query['s']              = 'rondo_member_media=' . $id;
		$query['search_columns'] = [ 'post_content' ];
		return (bool) get_posts( $query );
	}

	private static function purge( int $person, int $id, array $plan ): bool {
		$dir = MemberMedia::directory() . '/' . $plan['folder'];
		if ( ! preg_match( '/^[a-f0-9]{32}$/D', $plan['folder'] ) || realpath( $dir ) !== $dir ) {
			return ! get_post( $id ) && ! file_exists( $dir );
		}
		if ( self::shared( $id, $plan['folder'] ) ) {
			return true; // Unlink only.
		}
		$paths = [];
		foreach ( $plan['files'] as $name => $hash ) {
			$path = $dir . '/' . $name;
			if ( basename( $name ) !== $name || is_link( $path ) || ( file_exists( $path ) && ( ! $hash || hash_file( 'sha256', $path ) !== $hash ) ) ) {
				return false;
			}
			$paths[] = $path;
		}
		if ( get_post( $id ) ) {
			if ( wp_get_post_parent_id( $id ) !== $person || self::private_files( $id ) !== $plan ) {
				return false;
			}
			$limit = static fn( $path ) => in_array( $path, $paths, true ) ? $path : '';
			add_filter( 'wp_delete_file', $limit, PHP_INT_MAX );
			try {
				if ( ! wp_delete_attachment( $id, true ) || get_post( $id ) ) {
					return false;
				}
			} finally {
				remove_filter( 'wp_delete_file', $limit, PHP_INT_MAX );
			}
		}
		// Core can leave the original outside uploads and derivatives absent from current metadata.
		foreach ( $paths as $path ) {
			if ( file_exists( $path ) ) {
				wp_delete_file_from_directory( $path, $dir );
				if ( file_exists( $path ) ) {
					return false;
				}
			}
		}
		if ( scandir( $dir ) === [ '.', '..' ] ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Only remove the empty private attachment directory.
			rmdir( $dir );
		}
		return true;
	}
}
