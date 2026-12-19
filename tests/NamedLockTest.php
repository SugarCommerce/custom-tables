<?php
/**
 * One request at a time, by name.
 *
 * @package SugarCommerce\CustomTables\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\CustomTables\Tests;

use RuntimeException;
use SugarCommerce\CustomTables\NamedLock;
use wpdb;

/**
 * Against MySQL, with a second connection standing in for another request.
 */
final class NamedLockTest extends TestCase {

	/**
	 * Another request: a connection of its own, as a lock is a connection's.
	 *
	 * @var wpdb
	 */
	private wpdb $other;

	/**
	 * Open it.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	}

	/**
	 * Close it, and with it whatever it holds.
	 */
	public function tear_down(): void {
		$this->other->close();

		parent::tear_down();
	}

	/**
	 * Whether the other connection can have a name at once.
	 *
	 * @param string $name The name, as given to NamedLock.
	 *
	 * @return bool
	 */
	private function other_takes( string $name ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The test is the lock.
		return 1 === (int) $this->other->get_var( $this->other->prepare( 'SELECT GET_LOCK( %s, 0 )', NamedLock::name( $name ) ) );
	}

	/**
	 * Nobody else has the name while the work is done, and they can after.
	 */
	public function test_the_name_is_held_for_the_work_and_no_longer(): void {
		$during = null;

		$answer = NamedLock::run(
			'order_12',
			function ( bool $held ) use ( &$during ): string {
				$during = $this->other_takes( 'order_12' );

				return $held ? 'held' : 'not held';
			}
		);

		$this->assertSame( 'held', $answer );
		$this->assertFalse( $during );
		$this->assertTrue( $this->other_takes( 'order_12' ) );
	}

	/**
	 * Work on something else is not held up.
	 */
	public function test_another_name_is_free(): void {
		$this->assertTrue( NamedLock::run( 'order_12', fn(): bool => $this->other_takes( 'order_13' ) ) );
	}

	/**
	 * Held by somebody else for longer than the wait: the work is told.
	 */
	public function test_the_work_is_told_when_the_name_was_not_had(): void {
		$this->assertTrue( $this->other_takes( 'order_12' ) );

		$this->assertFalse( NamedLock::take( 'order_12', 0 ) );
		$this->assertFalse( NamedLock::run( 'order_12', static fn( bool $held ): bool => $held, 0 ) );

		// And what it did not have, it did not let go of.
		$this->assertFalse( NamedLock::take( 'order_12', 0 ) );
	}

	/**
	 * Work that throws lets go.
	 */
	public function test_work_that_throws_lets_go(): void {
		try {
			NamedLock::run(
				'order_12',
				static function (): void {
					throw new RuntimeException( 'No.' );
				}
			);
			$this->fail( 'The exception is the caller\'s to see.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'No.', $e->getMessage() );
		}

		$this->assertTrue( $this->other_takes( 'order_12' ) );
	}

	/**
	 * Two sites on one server never share a name, and no name is too long.
	 */
	public function test_a_name_is_the_sites_own_and_fits(): void {
		global $wpdb;

		$long   = str_repeat( 'a', 200 );
		$here   = NamedLock::name( $long );
		$prefix = $wpdb->prefix;

		$wpdb->prefix = 'other_';
		$there        = NamedLock::name( $long );
		$wpdb->prefix = $prefix;

		$this->assertNotSame( $here, $there );
		$this->assertLessThanOrEqual( 64, strlen( $here ) );
	}
}
