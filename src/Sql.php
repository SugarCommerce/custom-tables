<?php
/**
 * Pieces of SQL written out by hand everywhere.
 *
 * @package   SugarCommerce\CustomTables
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\CustomTables;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * `$wpdb->prepare()` takes one placeholder a value, so a list for `IN ()`
 * is a run of them as long as the list -- built with `array_fill()` and
 * `implode()` in every query that has one, and each of those had to
 * remember that an empty list makes `IN ()`, which MySQL refuses.
 *
 * @since 1.0.0
 */
final class Sql {

	/**
	 * The placeholders $wpdb->prepare() knows.
	 */
	private const array TYPES = array( '%d', '%s', '%f', '%i' );

	/**
	 * The placeholders for a list in `IN ( … )`: `%d, %d, %d`.
	 *
	 * One a value, to go between the brackets, with the values themselves
	 * handed to prepare() in the same order:
	 *
	 *   $wpdb->prepare( 'SELECT * FROM %i WHERE id IN ( ' . Sql::in( $ids ) . ' )', $table, ...$ids );
	 *
	 * An empty list is `NULL`, with no value to hand over: `IN ( NULL )`
	 * is a query MySQL runs and that matches no row -- the answer to "is
	 * it one of none of these" -- where `IN ()` is an error. `NOT IN
	 * ( NULL )` matches no row either, which is not "none ruled out", so a
	 * NOT IN with nothing in it is a clause to leave out, not to write.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $values The list; only how many matters.
	 * @param string       $type   `%d`, `%s`, `%f` or `%i`.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException For a placeholder prepare() does not know.
	 */
	public static function in( array $values, string $type = '%d' ): string {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			throw new InvalidArgumentException( 'Sql::in() takes %d, %s, %f or %i.' );
		}

		return array() === $values ? 'NULL' : implode( ', ', array_fill( 0, count( $values ), $type ) );
	}

	/**
	 * A list of words, quoted and escaped for `IN ( … )`: `'paid', 'sent'`.
	 *
	 * For a list the code holds itself -- an order's statuses -- in a piece
	 * of SQL shared by several queries, where a run of placeholders would
	 * have every one of them hand the same words to prepare(). Anything a
	 * visitor sent goes through {@see self::in()} and prepare() instead.
	 *
	 * A `%` in a word comes out as $wpdb's own stand-in for one, so the
	 * piece can go into a prepare(). An empty list is `NULL`, as in().
	 *
	 * @since 1.0.0
	 *
	 * @param array<scalar> $values The words.
	 *
	 * @return string
	 */
	public static function quoted( array $values ): string {
		return array() === $values ? 'NULL' : "'" . implode( "', '", array_map( static fn( mixed $value ): string => (string) esc_sql( (string) $value ), $values ) ) . "'";
	}
}
