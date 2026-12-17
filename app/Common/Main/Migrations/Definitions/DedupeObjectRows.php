<?php
namespace AIOSEO\Plugin\Common\Main\Migrations\Definitions;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AIOSEO\Plugin\Common\Main\Migrations\Migration;

/**
 * Dedupes an object table (aioseo_posts, aioseo_terms) and makes its object ID index UNIQUE.
 *
 * The plain index let two concurrent first-time writes for the same object both take the INSERT
 * branch of Model::save(), and let any save of a model with an empty object ID land a row on
 * ID 0. Every consumer that LEFT JOINs the table on the object ID then multiplies its result set:
 * the sitemap lists an object once per row and the image scan re-selects the rows that the model
 * getter never writes to, so it never advances past them.
 *
 * dbDelta cannot convert an existing non-unique KEY into a UNIQUE KEY in place, so this migration
 * owns the dedupe, the orphan cleanup AND the explicit index swap. verify() is the truth signal —
 * the runner retries until the index is unique.
 *
 * @since 5.0.7
 */
abstract class DedupeObjectRows implements Migration {
	/**
	 * The table, without the prefix.
	 *
	 * @since 5.0.7
	 *
	 * @var string
	 */
	protected $table = '';

	/**
	 * The object ID column.
	 *
	 * @since 5.0.7
	 *
	 * @var string
	 */
	protected $column = '';

	/**
	 * The object ID index.
	 *
	 * @since 5.0.7
	 *
	 * @var string
	 */
	protected $index = '';

	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.7
	 */
	public function version() {
		return '5.0.7';
	}

	/**
	 * {@inheritdoc}
	 *
	 * Drops the rows that belong to no object, keeps the lowest-id row per object, and swaps the
	 * non-unique index for a UNIQUE one. Fresh installs skip all of it: dbDelta already created the
	 * unique index.
	 *
	 * NOTE: The model getters have always read the lowest-id row and every later save updated it, so
	 * that row holds the object's live data. The others only hold what a racing first write left.
	 *
	 * @since 5.0.7
	 */
	public function up() {
		$db = aioseo()->core->db;
		if ( ! $db->tableExists( $this->table ) ) {
			return;
		}

		$tableName = $db->prefix . $this->table;
		$column    = $this->column;
		$index     = $this->index;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$db->execute( "DELETE FROM {$tableName} WHERE {$column} = 0" );

		$db->execute(
			"DELETE t1 FROM {$tableName} t1
			INNER JOIN {$tableName} t2
				ON t1.{$column} = t2.{$column}
				AND t2.id < t1.id"
		);

		if ( ! $this->indexIsUnique() ) {
			// One statement, so a duplicate written since the dedupe rolls back the DROP too and the old index stays.
			$drop = $db->indexExists( $this->table, $index ) ? "DROP INDEX {$index}, " : '';

			$db->execute( "ALTER TABLE {$tableName} {$drop}ADD UNIQUE KEY {$index} ({$column})" );
		}
		// phpcs:enable
	}

	/**
	 * {@inheritdoc}
	 *
	 * Returns true when the object ID index is UNIQUE, which is also what makes a duplicate row
	 * impossible from then on.
	 *
	 * @since 5.0.7
	 */
	public function verify() {
		if ( ! aioseo()->core->db->tableExists( $this->table ) ) {
			return true;
		}

		return $this->indexIsUnique();
	}

	/**
	 * Whether the object ID index exists and is UNIQUE.
	 *
	 * @since 5.0.7
	 *
	 * @return bool
	 */
	private function indexIsUnique() {
		$db        = aioseo()->core->db;
		$tableName = $db->prefix . $this->table;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$indexes = $db->db->get_results( $db->db->prepare( "SHOW INDEX FROM {$tableName} WHERE Key_name = %s", $this->index ) );
		// phpcs:enable

		return ! empty( $indexes ) && 0 === (int) $indexes[0]->Non_unique;
	}
}