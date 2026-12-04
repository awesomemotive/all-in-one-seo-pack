<?php
namespace AIOSEO\Plugin\Common\Main\Migrations\Definitions;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AIOSEO\Plugin\Common\Main\Migrations\Migration;
use AIOSEO\Plugin\Common\Main\Migrations\MigrationLog;

/**
 * Deletes every stored notification once, so rows stored before remote notifications were sanitized can't linger.
 *
 * NOTE: Internal notices are recreated on the next admin load and feed notifications on the next fetch.
 *
 * @since 5.0.6.2
 */
class PurgeNotifications implements Migration {
	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.6.2
	 */
	public function name() {
		return 'purge_notifications';
	}

	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.6.2
	 */
	public function version() {
		return '5.0.6.2';
	}

	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.6.2
	 */
	public function up() {
		aioseo()->core->db->delete( 'aioseo_notifications' )->run();
	}

	/**
	 * {@inheritdoc}
	 *
	 * NOTE: The log check keeps this one-shot, since internal notices refill the table right after.
	 *
	 * @since 5.0.6.2
	 */
	public function verify() {
		$log = ( new MigrationLog() )->read();
		if ( 1 === ( $log[ $this->name() ]['status'] ?? 0 ) ) {
			return true;
		}

		if ( ! aioseo()->core->db->tableExists( 'aioseo_notifications' ) ) {
			return true;
		}

		return 0 === aioseo()->core->db->start( 'aioseo_notifications' )->count();
	}
}