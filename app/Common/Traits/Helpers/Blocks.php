<?php
namespace AIOSEO\Plugin\Common\Traits\Helpers;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contains block specific helper methods.
 *
 * @since 4.8.7
 */
trait Blocks {
	/**
	 * Blocks known to conflict with AIOSEO.
	 *
	 * @since 4.8.7
	 *
	 * @var array
	 */
	private $conflictingBlocks = [
		'edd/checkout' => 'EDD Checkout',
	];

	/**
	 * Parses blocks using the stock WordPress block parser.
	 *
	 * NOTE: Deliberately bypasses the `block_parser_class` filter. Page builders like Divi 5 swap in a parser
	 * that mutates global render state on every parse (e.g. Divi's module order counters), which corrupts
	 * their front-end CSS when we parse content outside the main render.
	 *
	 * @since 5.0.2
	 *
	 * @param  string $content The raw post content.
	 * @return array           The parsed blocks.
	 */
	public function parseBlocksSafely( $content ) {
		return ( new \WP_Block_Parser() )->parse( (string) $content );
	}

	/**
	 * Returns the content with blocks replaced.
	 *
	 * @since   4.8.7
	 * @version 4.9.8 Guard against null block names (freeform/classic content) to prevent a PHP deprecation warning on newer PHP versions.
	 *
	 * @param  string $content    The content.
	 * @param  bool   $noConflict Whether to remove the conflicting blocks.
	 * @return string             The content with blocks replaced.
	 */
	public function doBlocks( $content, $noConflict = true ) {
		if ( $noConflict ) {
			$conflictingBlocks = apply_filters( 'aioseo_conflicting_blocks', $this->conflictingBlocks );

			static $preRenderBlockCallback = null;
			if ( null === $preRenderBlockCallback ) {
				$preRenderBlockCallback = function( $preRender, $parsedBlock ) use ( $conflictingBlocks ) {
					// Classic/freeform blocks have a null blockName, which PHP 8.5 deprecates as an array offset.
					$blockName = isset( $parsedBlock['blockName'] ) ? (string) $parsedBlock['blockName'] : '';
					if ( isset( $conflictingBlocks[ $blockName ] ) ) {
						return '';
					}

					return $preRender;
				};
			}

			add_filter( 'pre_render_block', $preRenderBlockCallback, 10, 2 );

			$content = do_blocks( $content );

			remove_filter( 'pre_render_block', $preRenderBlockCallback );

			return $content;
		}

		return do_blocks( $content );
	}

	/**
	 * Returns the content with each Embed block replaced by a `<video>`, an `<iframe>` or nothing, by what its URL embeds.
	 *
	 * NOTE: the saved block markup can't be trusted, as its `type` goes stale when the URL changes.
	 *
	 * @since 5.0.7
	 *
	 * @param  string $content The raw post content.
	 * @return string          The content.
	 */
	public function resolveEmbedBlocks( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, '<!-- wp:embed' ) ) {
			return $content;
		}

		$resolve = function( $blocks ) use ( &$resolve ) {
			foreach ( $blocks as $index => $block ) {
				if ( 'core/embed' === $block['blockName'] ) {
					$html             = $this->getEmbedBlockHtml( $block['attrs']['url'] ?? '', $block['attrs']['type'] ?? '' );
					$blocks[ $index ] = [
						'blockName'    => null,
						'attrs'        => [],
						'innerBlocks'  => [],
						'innerHTML'    => $html,
						'innerContent' => [ $html ]
					];

					continue;
				}

				if ( ! empty( $block['innerBlocks'] ) ) {
					$blocks[ $index ]['innerBlocks'] = $resolve( $block['innerBlocks'] );
				}
			}

			return $blocks;
		};

		return serialize_blocks( $resolve( $this->parseBlocksSafely( $content ) ) );
	}

	/**
	 * Returns the markup an Embed block's URL is analyzed as.
	 *
	 * @since 5.0.7
	 *
	 * @param  string $url       The embed URL.
	 * @param  string $savedType The block's saved oEmbed `type`, used only when the URL can't be resolved now.
	 * @return string            The markup.
	 */
	private function getEmbedBlockHtml( $url, $savedType = '' ) {
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}

		$kind = $this->getEmbedKind( $url );
		if ( 'unresolved' === $kind ) {
			// Same fallback as the editor before its preview loads.
			$kind = 'video' === $savedType ? 'video' : 'other';
		}

		switch ( $kind ) {
			case 'video':
				return '<video src="' . esc_url( $url ) . '"></video>';
			case 'other':
				return '<iframe src="' . esc_url( $url ) . '"></iframe>';
			default:
				// It shows no embed, so its host must not count it as a video.
				return '';
		}
	}

	/**
	 * Returns what a URL embeds as: `video`, `other`, `unembeddable`, or `unresolved` when the lookup failed.
	 *
	 * NOTE: mirrors the block editor's oEmbed proxy, so it agrees with the editor's preview.
	 *
	 * @since 5.0.7
	 *
	 * @param  string $url The embed URL.
	 * @return string      The kind.
	 */
	private function getEmbedKind( $url ) {
		static $kinds = [];
		if ( isset( $kinds[ $url ] ) ) {
			return $kinds[ $url ];
		}

		$cacheKey = 'embed_kind_' . md5( $url );
		$kind     = aioseo()->core->cache->get( $cacheKey );
		if ( is_string( $kind ) ) {
			$kinds[ $url ] = $kind;

			return $kind;
		}

		// A failed lookup and a URL with nothing to embed both leave get_data() false; only the HTTP responses tell them apart.
		$failed  = false;
		$observe = function( $response ) use ( &$failed ) {
			if ( false !== $response && $this->isTransientHttpFailure( $response ) ) {
				$failed = true;
			}

			return $response;
		};

		add_filter( 'pre_http_request', $observe, PHP_INT_MAX );
		add_action( 'http_api_debug', $observe );

		$data = get_oembed_response_data_for_url( $url, [] );
		if ( ! $data ) {
			$data = _wp_oembed_get_object()->get_data( $url, [] );
		}

		remove_filter( 'pre_http_request', $observe, PHP_INT_MAX );
		remove_action( 'http_api_debug', $observe );

		if ( $data ) {
			$type = is_array( $data ) ? ( $data['type'] ?? '' ) : ( $data->type ?? '' );
			$kind = 'video' === $type ? 'video' : 'other';
		} else {
			global $wp_embed; // phpcs:ignore Squiz.NamingConventions.ValidVariableName
			$html = is_object( $wp_embed ) ? $wp_embed->get_embed_handler_html( [], $url ) : false; // phpcs:ignore Squiz.NamingConventions.ValidVariableName
			if ( is_string( $html ) && $html ) {
				// A handler (e.g. a direct `.mp4`) gives no oEmbed `type`, only its markup.
				$kind = preg_match( '#\[video[\s\]/]|<video[\s>]#i', $html ) ? 'video' : 'other';
			} else {
				$kind = $failed ? 'unresolved' : 'unembeddable';
			}
		}

		// Not cached across requests, so a network error doesn't outlive the next scan.
		if ( 'unresolved' !== $kind ) {
			aioseo()->core->cache->update( $cacheKey, $kind, 'unembeddable' === $kind ? HOUR_IN_SECONDS : DAY_IN_SECONDS );
		}

		$kinds[ $url ] = $kind;

		return $kind;
	}

	/**
	 * Returns whether an HTTP response is a failure that a later request may not repeat.
	 *
	 * @since 5.0.7
	 *
	 * @param  array|\WP_Error $response The HTTP response.
	 * @return bool                      Whether it is a transient failure.
	 */
	private function isTransientHttpFailure( $response ) {
		if ( is_wp_error( $response ) ) {
			return true;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return 429 === $code || 500 <= $code;
	}
}