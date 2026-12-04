<?php
namespace AIOSEO\Plugin\Common\Main\Migrations\Definitions;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AIOSEO\Plugin\Common\Main\Migrations\Migration;

/**
 * Removes markup labelled with the plugin's own ID prefix from the Miscellaneous Verification setting.
 *
 * NOTE: Reads and writes the raw option, since aioseo()->options isn't loaded yet when migrations run.
 *
 * @since 5.0.6.2
 */
class CleanMiscellaneousVerification implements Migration {
	/**
	 * The ID prefix. The setting only holds what the user entered, so nothing in it should carry this.
	 *
	 * @since 5.0.6.2
	 *
	 * @var string
	 */
	private $idPrefix = 'aioseo-miscellaneous-';

	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.6.2
	 */
	public function name() {
		return 'clean_miscellaneous_verification';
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
		$options = $this->getOptions();
		$value   = $options['webmasterTools']['miscellaneousVerification'] ?? null;
		if ( ! is_string( $value ) ) {
			return;
		}

		$stripped = $this->strip( $value );
		if ( $stripped === $value ) {
			return;
		}

		$options['webmasterTools']['miscellaneousVerification'] = rtrim( $stripped );
		update_option( 'aioseo_options', wp_json_encode( $options ) );
	}

	/**
	 * {@inheritdoc}
	 *
	 * @since 5.0.6.2
	 */
	public function verify() {
		$options = $this->getOptions();
		$value   = $options['webmasterTools']['miscellaneousVerification'] ?? null;

		return ! is_string( $value ) || $this->strip( $value ) === $value;
	}

	/**
	 * Strips the prefixed markup from the setting's value.
	 *
	 * NOTE: The setting stores markup entity-encoded, so both `<` and `&lt;` forms are matched.
	 *
	 * @since 5.0.6.2
	 *
	 * @param  string $value The stored value.
	 * @return string        The value without the prefixed markup.
	 */
	private function strip( $value ) {
		$lt    = '(?:<|&lt;)';
		$gt    = '(?:>|&gt;)';
		$quote = '(?:["\']|&quot;|&\#0*39;)?';
		$id    = preg_quote( $this->idPrefix, '#' ) . '[\w-]*';

		$stripped = preg_replace(
			[
				"#\R?{$lt}!--\s*({$id}):start\s*--{$gt}.*?{$lt}!--\s*\\1:end\s*--{$gt}#is",
				"#\R?{$lt}script(?=\s)(?:[^<>&]|&(?!gt;|lt;))*?\sid\s*=\s*{$quote}{$id}.*?(?:{$lt}/script\s*{$gt}|\z)#is",
				"#\R?{$lt}!--\s*{$id}:(?:start|end)\s*--{$gt}#i"
			],
			'',
			$value
		);

		return is_string( $stripped ) ? $stripped : $value;
	}

	/**
	 * Returns the stored options.
	 *
	 * @since 5.0.6.2
	 *
	 * @return array The decoded options, or an empty array.
	 */
	private function getOptions() {
		$options = get_option( 'aioseo_options' );
		if ( is_string( $options ) ) {
			$options = json_decode( $options, true );
		}

		return is_array( $options ) ? $options : [];
	}
}