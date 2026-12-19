<?php
/**
 * A widgets table shared by a whole network.
 *
 * @package SugarCommerce\CustomTables
 */

declare( strict_types=1 );

namespace SugarCommerce\CustomTables\Tests\Support;

use BerlinDB\Database\Kern\Table;

/**
 * The widgets table as a global one, which BerlinDB upgrades only where
 * WordPress says global tables may be.
 */
final class SharedWidgets extends Table {

	/**
	 * Table name, without any prefix.
	 *
	 * @var string
	 */
	protected $name = 'widgets';

	/**
	 * Table prefix, between $wpdb->prefix and the name.
	 *
	 * @var string
	 */
	protected $prefix = 'acme';

	/**
	 * The class describing this table's columns and indexes.
	 *
	 * @var string
	 */
	protected $schema = '\\Acme\\Database\\Schemas\\Widgets';

	/**
	 * Schema version.
	 *
	 * @var mixed
	 */
	protected $version = 202611170;

	/**
	 * Whether every site on a network has the one table.
	 *
	 * @var bool
	 */
	protected $global = true;
}
