<?php
/**
 * Forgetting an object's ids: clear(), forget() and forget_objects().
 *
 * @package     SugarCommerce\CustomTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\CustomTables\Traits\References;

use SugarCommerce\CustomTables\Sql;

defined( 'ABSPATH' ) || exit;

/**
 * Forgetting an object's ids: one of them, all of them, or all of many
 * objects' at once. The class supplies table(), forget_cached() and the
 * service column.
 *
 * @since 1.0.0
 */
trait Forgetting {

	/**
	 * Forget an object's id.
	 *
	 * Nothing is done at the service: only the pointer goes.
	 *
	 * @param string $object_type The object type.
	 * @param int    $object_id   The object.
	 * @param string $service     The service.
	 * @param string $ref_type    Which id.
	 * @param string $mode        The mode, or '' for every mode's.
	 *
	 * @return bool Whether there was one to forget.
	 * @since 1.0.0
	 */
	public function clear( string $object_type, int $object_id, string $service, string $ref_type, string $mode = '' ): bool {
		global $wpdb;

		if ( $object_id < 1 ) {
			return false;
		}

		$where = [
			'object_type'  => $object_type,
			'object_id'    => $object_id,
			$this->service => $service,
			'ref_type'     => $ref_type,
		];

		if ( '' !== $mode ) {
			$where['mode'] = $mode;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A table of the plugin's own; the cache is dropped below.
		$deleted = (int) $wpdb->delete( $this->table(), $where );

		$this->forget_cached( $object_type, $object_id );

		return $deleted > 0;
	}

	/**
	 * Forget every id an object has: for an object being deleted.
	 *
	 * @param string $object_type The object type.
	 * @param int    $object_id   The object.
	 *
	 * @return int How many.
	 * @since 1.0.0
	 */
	public function forget( string $object_type, int $object_id ): int {
		global $wpdb;

		if ( $object_id < 1 ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A table of the plugin's own; the cache is dropped below.
		$deleted = (int) $wpdb->delete(
			$this->table(),
			[
				'object_type' => $object_type,
				'object_id'   => $object_id,
			]
		);

		$this->forget_cached( $object_type, $object_id );

		return $deleted;
	}

	/**
	 * Forget every id of many objects of one type at once: for objects
	 * removed by a statement of the plugin's own, a batch at a time, which
	 * fires no hook to forget them one by one.
	 *
	 * @param string          $object_type The object type.
	 * @param array<int, int> $object_ids  The objects.
	 *
	 * @return int How many ids were forgotten.
	 * @since 1.0.0
	 */
	public function forget_objects( string $object_type, array $object_ids ): int {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $object_ids ), static fn( int $id ): bool => $id > 0 ) ) );

		if ( [] === $ids ) {
			return 0;
		}

		$in = Sql::in( $ids );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A table of the plugin's own, the cache dropped below; the only thing interpolated is a run of %d placeholders, one for each id.
		$deleted = (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM %i WHERE object_type = %s AND object_id IN ({$in})",
				array_merge( [ $this->table(), $object_type ], $ids )
			)
		);
		// phpcs:enable

		foreach ( $ids as $id ) {
			$this->forget_cached( $object_type, $id );
		}

		return $deleted;
	}
}
