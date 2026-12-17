<?php
namespace AIOSEO\Plugin\Common\Main\Migrations\Definitions;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dedupes aioseo_posts rows and replaces the non-unique post_id index with a UNIQUE one.
 *
 * @since 5.0.7
 */
class DedupePosts extends DedupeObjectRows {
	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.7
	 */
	protected $table = 'aioseo_posts';

	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.7
	 */
	protected $column = 'post_id';

	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.7
	 */
	protected $index = 'ndx_aioseo_posts_post_id';

	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.7
	 */
	public function name() {
		return 'dedupe_posts';
	}
}