<?php
/**
 * One request at a time, by name.
 *
 * @package   SugarCommerce\CustomTables
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\CustomTables;

use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Work that reads and then writes what it read -- "is there one already?
 * then add one", "what is the next number? then take it" -- is wrong when
 * two requests do it together: both read before either writes. MySQL's
 * named lock makes the second wait until the first has written.
 *
 *     $number = NamedLock::run(
 *         'acme_invoice_' . $order_id,
 *         static function ( bool $held ) use ( $order_id ): string {
 *             // Read again in here: whoever held it may have just written.
 *             return stored_number( $order_id ) ?: next_number( $order_id );
 *         }
 *     );
 *
 * The lock is the database connection's, so a request that dies holding
 * one lets go of it without anybody having to notice. It stops only other
 * work that asks for the same name: it is not a lock on a table or a row.
 *
 * The name is made the site's own -- the database, the table prefix --
 * since MySQL's names are the whole server's: two shops on one server
 * would otherwise wait for each other's order 12.
 *
 * @since 1.0.0
 */
final class NamedLock {

	/**
	 * Seconds to wait for whoever holds a name, unless told otherwise.
	 *
	 * Many queries' worth, and short enough that the request waiting is
	 * answered before whoever sent it gives up.
	 *
	 * @since 1.0.0
	 */
	public const int WAIT = 10;

	/**
	 * Do some work while holding a name, and let go of it after -- when
	 * the work throws, too.
	 *
	 * The work is done whether or not the name was had in time, and is told
	 * which: some work is better done late and alone than not at all (an
	 * invoice's number), some must not be done then (a licence's last seat).
	 *
	 * @since 1.0.0
	 *
	 * @template T
	 *
	 * @param string            $name What is being worked on: `acme_invoice_12`.
	 * @param callable( bool ): T $work Given whether the name is held.
	 * @param int               $wait Seconds to wait for it.
	 *
	 * @return T What the work returned.
	 */
	public static function run( string $name, callable $work, int $wait = self::WAIT ): mixed {
		$held = self::take( $name, $wait );

		try {
			return $work( $held );
		} finally {
			if ( $held ) {
				self::release( $name );
			}
		}
	}

	/**
	 * Take a name. Every take that answered true needs its own release();
	 * run() does both.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name What is being worked on.
	 * @param int    $wait Seconds to wait for it; 0 to ask once.
	 *
	 * @return bool False when somebody else held it for longer than that,
	 *              or the database would not say.
	 */
	public static function take( string $name, int $wait = self::WAIT ): bool {
		$db = self::db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not a read.
		return 1 === (int) $db->get_var( $db->prepare( 'SELECT GET_LOCK( %s, %d )', self::name( $name ), max( 0, $wait ) ) );
	}

	/**
	 * Let go of a name this request holds. Nothing happens for one it
	 * does not.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name What was being worked on.
	 *
	 * @return void
	 */
	public static function release( string $name ): void {
		$db = self::db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not a read.
		$db->query( $db->prepare( 'SELECT RELEASE_LOCK( %s )', self::name( $name ) ) );
	}

	/**
	 * The name MySQL is asked for: this site's own, and within the 64
	 * characters it allows however long the one given is.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name What is being worked on.
	 *
	 * @return string
	 */
	public static function name( string $name ): string {
		return 'sugarcommerce_' . md5( DB_NAME . '|' . self::db()->prefix . '|' . $name );
	}

	/**
	 * The database.
	 *
	 * @since 1.0.0
	 *
	 * @return wpdb
	 */
	private static function db(): wpdb {
		global $wpdb;

		return $wpdb;
	}
}
