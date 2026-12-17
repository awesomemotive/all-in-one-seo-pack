<?php
namespace AIOSEO\Plugin\Common\Llms;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the LLMS.txt generation.
 *
 * @since 4.8.4
 */
class Llms {
	/**
	 * Site title
	 *
	 * since 4.8.4
	 *
	 * @var string
	 */
	protected $title;

	/**
	 * Site description
	 *
	 * since 4.8.4
	 *
	 * @var string
	 */
	protected $description;

	/**
	 * Site link
	 *
	 * since 4.8.4
	 *
	 * @var string
	 */
	protected $link;

	/**
	 * Plugin version
	 *
	 * since 4.8.4
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * LLMS file recurrent action name.
	 *
	 * since 4.8.8
	 *
	 * @var string
	 */
	public $llmsTxtRecurrentAction = 'aioseo_generate_llms_txt';

	/**
	 * LLMS file single action name.
	 *
	 * since 4.8.8
	 *
	 * @var string
	 */
	public $llmsTxtSingleAction = 'aioseo_generate_llms_txt_single';

	/**
	 * LLMS-full.txt file recurrent action name.
	 *
	 * @since   4.8.8
	 * @version 5.0.3 Moved from {@see \AIOSEO\Plugin\Pro\Llms\Llms} so Lite can unschedule stale actions.
	 *
	 * @var string
	 */
	public $llmsFullTxtRecurrentAction = 'aioseo_generate_llms_full_txt';

	/**
	 * LLMS-full.txt file single action name.
	 *
	 * @since   4.8.8
	 * @version 5.0.3 Moved from {@see \AIOSEO\Plugin\Pro\Llms\Llms} so Lite can unschedule stale actions.
	 *
	 * @var string
	 */
	public $llmsFullTxtSingleAction = 'aioseo_generate_llms_full_txt_single';

	/**
	 * Class constructor.
	 *
	 * @since 4.8.8
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_init', [ $this, 'scheduleRecurrentGenerationForLlmsTxt' ] );

		add_action( 'transition_post_status', [ $this, 'maybeScheduleSingleGenerationForPost' ], 10, 3 );
		add_action( 'post_updated', [ $this, 'maybeScheduleSingleGenerationForPostTypeChange' ], 10, 3 );
		add_action( 'edited_term', [ $this, 'scheduleSingleGenerationForLlmsTxt' ] );

		add_action( $this->llmsTxtRecurrentAction, [ $this, 'generateLlmsTxt' ] );
		add_action( $this->llmsTxtSingleAction, [ $this, 'generateLlmsTxt' ] );

		// On Lite, heal a stale llms-full.txt a prior Pro install may have left behind.
		add_action( 'admin_init', [ $this, 'maybeCleanupStaleLlmsFullTxt' ] );
	}

	/**
	 * Schedules the LLMS file generation.
	 *
	 * @since 4.8.8
	 *
	 * @return void
	 */
	public function scheduleRecurrentGenerationForLlmsTxt() {
		if (
			! aioseo()->options->sitemap->llms->enable ||
			aioseo()->actionScheduler->isScheduled( $this->llmsTxtRecurrentAction )
		) {
			return;
		}

		aioseo()->actionScheduler->scheduleRecurrent( $this->llmsTxtRecurrentAction, 10, DAY_IN_SECONDS );
	}

	/**
	 * Schedules a single LLMS file generation.
	 *
	 * @since 4.8.8
	 *
	 * @return void
	 */
	public function scheduleSingleGenerationForLlmsTxt() {
		if ( ! aioseo()->options->sitemap->llms->enable ) {
			return;
		}

		$this->scheduleSingleGeneration( $this->llmsTxtSingleAction, 10 );
	}

	/**
	 * Schedules a single run of the given generation action, due within the given delay.
	 *
	 * @since 5.0.6
	 *
	 * @param  string $actionName The action name.
	 * @param  int    $delay      The maximum number of seconds until the run.
	 * @return void
	 */
	protected function scheduleSingleGeneration( $actionName, $delay ) {
		// Only pending runs count: a running one may already have read the content.
		$pending = aioseo()->actionScheduler->getPendingTimestamps( $actionName );
		if ( $pending && min( $pending ) <= time() + $delay ) {
			return;
		}

		if ( ! aioseo()->actionScheduler->scheduleSingle( $actionName, $delay, [], true ) ) {
			return;
		}

		// Drop the later runs only once the earlier one is queued, so a failed schedule keeps them.
		foreach ( array_keys( $pending ) as $actionId ) {
			aioseo()->actionScheduler->cancel( $actionId );
		}
	}

	/**
	 * Schedules a debounced LLMS file generation when a published post of an included type changes.
	 *
	 * @since 5.0.6
	 *
	 * @param  string   $newStatus The new post status.
	 * @param  string   $oldStatus The old post status.
	 * @param  \WP_Post $post      The post object.
	 * @return void
	 */
	public function maybeScheduleSingleGenerationForPost( $newStatus, $oldStatus, $post ) {
		if ( ! $this->isRelevantPostChange( $newStatus, $oldStatus, $post ) ) {
			return;
		}

		if ( ! aioseo()->options->sitemap->llms->enable ) {
			return;
		}

		// Saves within the window collapse into one rebuild instead of one per save.
		$this->scheduleSingleGeneration( $this->llmsTxtSingleAction, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Schedules a debounced LLMS file generation when a published post leaves an included post type.
	 *
	 * NOTE: transition_post_status only sees the new post type, so it can't catch this.
	 *
	 * @since 5.0.6
	 *
	 * @param  int      $postId     The post ID.
	 * @param  \WP_Post $postAfter  The post object after the update.
	 * @param  \WP_Post $postBefore The post object before the update.
	 * @return void
	 */
	public function maybeScheduleSingleGenerationForPostTypeChange( $postId, $postAfter, $postBefore ) {
		if ( $postAfter->post_type === $postBefore->post_type ) {
			return;
		}

		$this->maybeScheduleSingleGenerationForPost( $postAfter->post_status, $postBefore->post_status, $postBefore );
	}

	/**
	 * Checks whether a post status transition can change the content of the LLMS files.
	 *
	 * @since 5.0.6
	 *
	 * @param  string   $newStatus The new post status.
	 * @param  string   $oldStatus The old post status.
	 * @param  \WP_Post $post      The post object.
	 * @return bool                 Whether the transition is relevant.
	 */
	protected function isRelevantPostChange( $newStatus, $oldStatus, $post ) {
		// Unpublishing must still trigger a rebuild so the post is removed from the files.
		if ( 'publish' !== $newStatus && 'publish' !== $oldStatus ) {
			return false;
		}

		return aioseo()->helpers->isValidPost( $post, [ 'all' ] ) &&
			in_array( $post->post_type, $this->getIncludedPostTypes(), true );
	}

	/**
	 * Returns the post types selected in the LLMs.txt settings, attachments excluded.
	 *
	 * NOTE: the robots tiers are left to {@see getContent()}: a post's robots settings are saved
	 * after its status transition, so checking them here could skip a needed rebuild.
	 *
	 * @since   5.0.6
	 * @version 5.0.7 Drops stored post types that are no longer public.
	 *
	 * @return string[] The post type names.
	 */
	protected function getIncludedPostTypes() {
		$publicPostTypes = aioseo()->helpers->getPublicPostTypes( true );
		$includedPostTypes = array_filter( aioseo()->options->sitemap->llms->advancedSettings->postTypes->included, 'is_string' );
		$postTypes         = aioseo()->options->sitemap->llms->advancedSettings->postTypes->all
			? $publicPostTypes
			: array_values( array_intersect( $includedPostTypes, $publicPostTypes ) );

		return array_values( array_filter( $postTypes, function( $type ) {
			return 'attachment' !== $type;
		} ) );
	}

	/**
	 * Schedules a single regeneration of every static LLMs file.
	 *
	 * @since 5.0.3
	 *
	 * @return void
	 */
	public function scheduleRegeneration() {
		$this->scheduleSingleGenerationForLlmsTxt();
	}

	/**
	 * Sets the site info.
	 *
	 * @since 4.8.4
	 *
	 * @return void
	 */
	protected function setSiteInfo() {
		$isMultisite = is_multisite();

		// Check for LLMS custom title setting
		$llmsTitle = aioseo()->options->sitemap->llms->advancedSettings->title;
		if ( ! empty( $llmsTitle ) ) {
			// Use LLMS title with hashtag tag replacement
			$this->title = aioseo()->tags->replaceTags( $llmsTitle );
		} else {
			// Fallback to default site title
			$this->title = $isMultisite
				? get_blog_option( get_current_blog_id(), 'blogname' )
				: get_bloginfo( 'name' );
			$this->title = $this->title ?: aioseo()->meta->title->getHomePageTitle();
		}

		// Check for LLMS custom description setting
		$llmsDescription = aioseo()->options->sitemap->llms->advancedSettings->description;
		if ( ! empty( $llmsDescription ) ) {
			// Use LLMS description with hashtag tag replacement
			$this->description = aioseo()->tags->replaceTags( $llmsDescription );
		} else {
			// Fallback to default site description
			$this->description = $isMultisite
				? get_blog_option( get_current_blog_id(), 'blogdescription' )
				: get_bloginfo( 'description' );
			$this->description = $this->description ?: aioseo()->meta->description->getHomePageDescription();
		}

		$this->link = $isMultisite
			? get_blog_option( get_current_blog_id(), 'siteurl' )
			: home_url();

		$this->version = aioseo()->helpers->getAioseoVersion();
	}

	/**
	 * Generates the LLMS.txt file.
	 *
	 * @since 4.8.4
	 *
	 * @return void
	 */
	public function generateLlmsTxt() {
		// On Lite, remove any stale llms-full.txt (and its leftover actions) a prior Pro install
		// left behind, so the generation cron heals it without needing a settings change.
		$this->maybeCleanupStaleLlmsFullTxt();

		// Disabled: remove the static file and stop. Read via all() (empty() on the magic option
		// property misreports - the options __isset() returns value-truthiness, so the original
		// isset() guard was dead code) and null-check $sitemap, which reads null mid-reset.
		$sitemap  = aioseo()->options->sitemap;
		$llmsOpts = $sitemap ? $sitemap->llms->all() : [];
		if ( empty( $llmsOpts['enable'] ) ) {
			aioseo()->actionScheduler->unschedule( $this->llmsTxtSingleAction );
			aioseo()->actionScheduler->unschedule( $this->llmsTxtRecurrentAction );
			$this->deleteLlmsFile();

			return;
		}

		$fs   = aioseo()->core->fs;
		$file = $this->getFilePath();

		// Generate the full content
		$this->setSiteInfo();
		$content  = $this->getHeader();
		$content .= $this->getSitemapUrl();
		$content .= $this->getContent();

		// Add UTF-8 BOM to help browsers recognize the encoding
		$content = "\xEF\xBB\xBF" . $content;
		$fs->putContents( $file, $content );
	}

	/**
	 * Gets the header section of the llms.txt file.
	 *
	 * @since   4.8.4
	 * @version 5.0.2 Emit the H1 first and move the attribution into a blockquote below it (llms.txt spec).
	 * @version 5.0.2 Decode the title instead of HTML-escaping it; this is a plain-text file.
	 * @version 5.0.3 Include the site description between the H1 and the attribution.
	 * @version 5.0.6 Added the `aioseo_llms_hide_credits` filter to hide the attribution.
	 *
	 * @return string
	 */
	protected function getHeader( $llmsFull = false ) {
		$fileName = $llmsFull ? 'llms-full.txt' : 'llms.txt';

		// The spec requires the file to begin with the H1, and the summary blockquote directly below it.
		$header = '';
		if ( $this->title ) {
			$header .= '# ' . aioseo()->helpers->decodeHtmlEntities( $this->title ) . "\n\n";
		}

		$header .= $this->getSiteDescription();

		if ( ! apply_filters( 'aioseo_llms_hide_credits', false, $fileName ) ) {
			$generatedBy = sprintf(
				/* Translators: 1 - The plugin name ("All in One SEO"), 2 - The version number, 3 - The file name. */
				esc_html__( 'Generated by %1$s v%2$s, this is an %3$s file, used by LLMs to index the site.', 'all-in-one-seo-pack' ),
				esc_html( AIOSEO_PLUGIN_NAME ),
				esc_html( aioseo()->version ),
				esc_html( $fileName )
			);

			$header .= "> {$generatedBy}\n\n";
		}

		return $header;
	}

	/**
	 * Gets the site description section of the llms.txt file.
	 *
	 * @since   4.8.4
	 * @version 5.0.2 Decode HTML entities in the description; this is a plain-text file.
	 * @version 5.0.3 Strip only a `>` followed by whitespace as the user's blockquote marker.
	 *
	 * @return string
	 */
	protected function getSiteDescription() {
		// The spec puts the summary in a blockquote; a marker the user typed themselves must not nest a second one.
		// Only a `>` followed by whitespace reads as that marker; one glued to the text (`>50%`) is content.
		$description = preg_replace( '/^>\s+/', '', trim( aioseo()->helpers->decodeHtmlEntities( $this->description ) ) );
		if ( ! $description ) {
			return '';
		}

		return "> {$description}\n\n";
	}

	/**
	 * Gets the sitemap link section of the llms.txt file.
	 *
	 * @since 4.8.4
	 *
	 * @return string
	 */
	protected function getSitemapUrl() {
		if ( ! aioseo()->options->sitemap->general->enable ) {
			return '';
		}

		$sitemapUrl = aioseo()->sitemap->helpers->getUrl( 'general' );

		return "## Sitemaps\n\n- [XML Sitemap]({$sitemapUrl}): Contains all public & indexable URLs for this website.\n\n";
	}

	/**
	 * Gets the recent content section of the llms.txt file.
	 *
	 * @since   4.8.4
	 * @version 5.0.2 Apply the robots tiers via isPostTypeIncludable()/isTaxonomyIncludable().
	 * @version 5.0.7 Drops stored taxonomies that are no longer public.
	 *
	 * @param  bool   $llmsFull Whether to include the llms-full.txt file.
	 * @return string           The content of the llms.txt file.
	 */
	protected function getContent( $llmsFull = false ) {
		$includeAllTaxonomies = aioseo()->options->sitemap->llms->advancedSettings->taxonomies->all;
		$includedTaxonomies   = aioseo()->options->sitemap->llms->advancedSettings->taxonomies->included;

		$postTypes = $this->getIncludedPostTypes();
		if ( $includeAllTaxonomies ) {
			$taxonomies = aioseo()->helpers->getPublicTaxonomies( true );
		} else {
			$includedTaxonomies = array_filter( $includedTaxonomies, 'is_string' );
			$taxonomies         = array_values( array_intersect( $includedTaxonomies, aioseo()->helpers->getPublicTaxonomies( true ) ) );
		}

		// includedPostTypes()/includedTaxonomies() read their lists from sitemap->{type}, which this
		// surface keeps under advancedSettings, so the tiers are applied here instead.
		$postTypes  = array_filter( $postTypes, function( $postType ) {
			return aioseo()->sitemap->helpers->isPostTypeIncludable( $postType );
		} );
		$taxonomies = array_filter( $taxonomies, function( $taxonomy ) {
			return aioseo()->sitemap->helpers->isTaxonomyIncludable( $taxonomy );
		} );

		$originalSitemapType   = aioseo()->sitemap->type;
		$originalLinksPerIndex = aioseo()->sitemap->linksPerIndex;
		$originalIndexes       = aioseo()->sitemap->indexes;

		aioseo()->sitemap->type          = 'llms';
		aioseo()->sitemap->indexes       = true;
		aioseo()->sitemap->linksPerIndex = aioseo()->options->sitemap->llms->advancedSettings->linksPerPostTax
			? aioseo()->options->sitemap->llms->advancedSettings->linksPerPostTax :
			20;

		$content = '';
		foreach ( $postTypes as $postType ) {
			$postTypeObject = get_post_type_object( $postType );
			if ( ! $postTypeObject ) {
				continue;
			}

			$posts = aioseo()->sitemap->query->posts( $postType );

			if ( ! empty( $posts ) ) {
				$content .= '## ' . $postTypeObject->labels->name . "\n\n";
				foreach ( $posts as $postObject ) {
					$post = get_post( $postObject->ID );
					if ( ! is_a( $post, 'WP_Post' ) ) {
						continue;
					}

					aioseo()->helpers->setWpQueryPost( $post );

					$content .= $this->getPostContent( $post, $llmsFull );

					aioseo()->helpers->restoreWpQuery();
				}

				$content .= "\n";
			}
		}

		// Initialize sitemap settings again for terms
		aioseo()->sitemap->type          = 'llms';
		aioseo()->sitemap->indexes       = true;
		aioseo()->sitemap->linksPerIndex = aioseo()->options->sitemap->llms->advancedSettings->linksPerPostTax
			? aioseo()->options->sitemap->llms->advancedSettings->linksPerPostTax :
			20;

		// Get recent terms for each taxonomy using sitemap query
		foreach ( $taxonomies as $taxonomy ) {
			$taxonomyObject = get_taxonomy( $taxonomy );
			if ( ! $taxonomyObject ) {
				continue;
			}

			$terms = aioseo()->sitemap->query->terms( $taxonomy );

			if ( ! empty( $terms ) ) {
				$content .= '## ' . $taxonomyObject->labels->name . "\n\n";
				foreach ( $terms as $termObject ) {
					if ( is_object( $termObject ) && ! empty( $termObject->term_id ) ) {
						$term = get_term( $termObject->term_id, $taxonomy );
						if ( is_wp_error( $term ) ) {
							continue;
						}

						aioseo()->helpers->setWpQueryTerm( $term, $taxonomy );

						$content .= $this->getTermContent( $term, $taxonomy, $llmsFull );

						aioseo()->helpers->restoreWpQuery();
					}
				}
				$content .= "\n";
			}
		}

		// Restore original sitemap settings
		aioseo()->sitemap->type          = $originalSitemapType;
		aioseo()->sitemap->linksPerIndex = $originalLinksPerIndex;
		aioseo()->sitemap->indexes       = $originalIndexes;

		return $content;
	}

	/**
	 * Gets the post content section of the llms.txt file.
	 *
	 * @since   4.8.8
	 * @version 5.0.5 Sanitize the link text via {@see self::sanitizeMarkdownLinkText()}.
	 *
	 * @param  \WP_Post $post     The post object.
	 * @param  bool     $llmsFull Whether to include the llms-full.txt file.
	 * @return string             The content of the llms.txt file.
	 */
	protected function getPostContent( $post, $llmsFull = false ) { // phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$title   = apply_filters( 'aioseo_llms_post_title', $post->post_title, $post );
		$content = '- [' . $this->sanitizeMarkdownLinkText( aioseo()->helpers->decodeHtmlEntities( $title ) ) . '](' . aioseo()->helpers->decodeUrl( get_permalink( $post ) ) . ')';

		$description = aioseo()->meta->description->getPostDescription( $post );
		$description = apply_filters( 'aioseo_llms_post_description', $description, $post );
		if ( ! empty( $description ) ) {
			$content .= ': ' . aioseo()->helpers->decodeHtmlEntities( $description );
		}

		$content .= "\n";

		return $content;
	}

	/**
	 * Gets the term content section of the llms.txt file.
	 *
	 * @since   4.9.3
	 * @version 5.0.5 Sanitize the link text via {@see self::sanitizeMarkdownLinkText()}.
	 *
	 * @param  \WP_Term $term     The term object.
	 * @param  string   $taxonomy The taxonomy name.
	 * @param  bool     $llmsFull Whether to include the llms-full.txt file.
	 * @return string             The content of the llms.txt file.
	 */
	protected function getTermContent( $term, $taxonomy, $llmsFull = false ) { // phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$title   = apply_filters( 'aioseo_llms_term_title', $term->name, $term );
		$content = '- [' . $this->sanitizeMarkdownLinkText( aioseo()->helpers->decodeHtmlEntities( $title ) ) . '](' . aioseo()->helpers->decodeUrl( get_term_link( $term, $taxonomy ) ) . ')';

		$description = aioseo()->meta->description->getTermDescription( $term );
		$description = apply_filters( 'aioseo_llms_term_description', $description, $term );
		if ( ! empty( $description ) ) {
			$content .= ': ' . aioseo()->helpers->decodeHtmlEntities( $description );
		}

		$content .= "\n";

		return $content;
	}

	/**
	 * Makes a title safe to use as the text portion of a Markdown link.
	 *
	 * NOTE: Brackets become parentheses rather than backslash escapes — regex-based llms.txt readers
	 * match the link text as `[^]]+` and skip any entry holding a closing bracket, escaped or not.
	 *
	 * @since 5.0.5
	 *
	 * @param  string $text The link text.
	 * @return string       The sanitized link text.
	 */
	protected function sanitizeMarkdownLinkText( $text ) {
		// A backslash right before the closing bracket would escape it and swallow the link.
		$text = str_replace( '\\', '\\\\', (string) $text );

		return str_replace( [ '[', ']' ], [ '(', ')' ], $text );
	}

	/**
	 * Deletes the LLMS.txt file.
	 *
	 * @since 4.8.8
	 *
	 * @return void
	 */
	public function deleteLlmsFile() {
		$fs   = aioseo()->core->fs;
		$file = $this->getFilePath();
		if ( $fs->isWpfsValid() ) {
			$fs->fs->delete( $file, false, 'f' );
		}
	}

	/**
	 * Deletes the LLMS-full.txt file.
	 *
	 * @since   4.8.8
	 * @version 5.0.3 Moved from {@see \AIOSEO\Plugin\Pro\Llms\Llms}.
	 *
	 * @return void
	 */
	public function deleteLlmsFullTxt() {
		$fs   = aioseo()->core->fs;
		$file = $this->getFilePath( true );
		if ( $fs->isWpfsValid() ) {
			$fs->fs->delete( $file, false, 'f' );
		}
	}

	/**
	 * Unschedules the llms-full.txt generation actions and deletes the static file.
	 *
	 * @since 5.0.3
	 *
	 * @return void
	 */
	public function cleanupLlmsFullTxt() {
		aioseo()->actionScheduler->unschedule( $this->llmsFullTxtSingleAction );
		aioseo()->actionScheduler->unschedule( $this->llmsFullTxtRecurrentAction );
		$this->deleteLlmsFullTxt();
	}

	/**
	 * Removes a stale llms-full.txt on Lite (e.g. left by a prior Pro install after an in-place
	 * downgrade). Heals the steady states the disable/reset/uninstall transitions don't reach.
	 *
	 * @since 5.0.3
	 *
	 * @return void
	 */
	public function maybeCleanupStaleLlmsFullTxt() {
		// Lite never generates llms-full.txt, so any file present is stale. Gate on existence so
		// normal Lite sites pay only a single stat and downgrade-affected sites clean up once.
		if ( aioseo()->pro || ! file_exists( $this->getFilePath( true ) ) ) {
			return;
		}

		$this->cleanupLlmsFullTxt();
	}

	/**
	 * Gets the file path for the llms.txt or llms-full.txt file.
	 *
	 * Uses `dirname( WP_CONTENT_DIR )` instead of `ABSPATH` to support non-standard
	 * WordPress installations where `ABSPATH` doesn't point to the web root.
	 *
	 * @since 4.9.5
	 *
	 * @param  bool   $full Whether to get the full version path.
	 * @return string       The file path.
	 */
	public function getFilePath( $full = false ) {
		// Use the hardcoded filename to avoid conflicts with other plugins that filter `sanitize_file_name`;
		// since it's hardcoded, we don't need to sanitize it.
		$filename = $full ? 'llms-full.txt' : 'llms.txt';

		return trailingslashit( dirname( WP_CONTENT_DIR ) ) . $filename;
	}
}