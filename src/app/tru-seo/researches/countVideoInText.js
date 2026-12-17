// List of video oEmbed domains to detect. Every domain takes an optional `www.`; any other host
// prefix follows WP_oEmbed's provider pattern for it (YouTube: `((m|www)\.)?youtube\.com`).
const videoOEmbedDomains = [
	'(?:m\\.)?youtube\\.com',
	'youtu\\.be',
	'vimeo\\.com',
	'player\\.vimeo\\.com',
	'dailymotion\\.com',
	'dai\\.ly',
	'videopress\\.com',
	'animoto\\.com',
	'tiktok\\.com',
	'embed\\.ted\\.com',
	'video\\.wordpress\\.com'
]

// Build domain pattern from array (escaping already done in the array).
const domainPattern = videoOEmbedDomains.join('|')

// Match HTML5 video tags.
const videoTag = /(<video).*?(<\/video>)/igs

// Match oEmbed videos with src attribute (YouTube, Vimeo, Dailymotion, etc.).
const oEmbedIframe = new RegExp('<iframe[^>]*src=["\']https?://(?:www\\.)?(' + domainPattern + ')[^>]*>', 'ig')

// Match WordPress sandbox iframes with video platform in title attribute.
const wpSandboxVideo = new RegExp('<iframe[^>]*title=["\'][^"\']*(?:' + domainPattern + ')[^"\']*["\'][^>]*>', 'ig')

// Match WordPress video embed blocks.
const wpVideoEmbed = /wp-block-embed.*?is-type-video|wp-embed-aspect.*?video/ig

/**
 * Builds WordPress's get_shortcode_regex() for one tag: group 1 and group 6 hold the escaping
 * brackets of `[[tag]]`, and group 5 the enclosed content.
 *
 * @param   {string} tag The shortcode tag.
 * @returns {RegExp}     The shortcode pattern.
 */
const shortcodePattern = (tag) => new RegExp(
	'\\[(\\[?)(' + tag + ')(?![\\w-])([^\\]\\/]*(?:\\/(?!\\])[^\\]\\/]*)*?)' +
	'(?:(\\/)\\]|\\](?:([^\\[]*(?:\\[(?!\\/\\2\\])[^\\[]*)*)\\[\\/\\2\\])?)(\\]?)',
	'g'
)

// Match the [video] and [embed] shortcodes. A [video] shortcode is always a video; [embed]
// wraps an arbitrary URL, which has to be a video URL.
const videoShortcode = shortcodePattern('video')
const embedShortcode = shortcodePattern('embed')

/**
 * Checks whether a shortcode match is escaped as `[[tag]]`, which WordPress prints as text.
 *
 * @param   {Array}   match The shortcode match.
 * @returns {boolean}       Whether the shortcode is escaped.
 */
const isEscapedShortcode = (match) => '[' === match[1] && ']' === match[6]

// WordPress turns a URL into an embed only where the URL stands alone — on its own line or as
// the whole of its own paragraph. These are WP_Embed::autoembed()'s own two patterns, so a URL
// used as anchor text or mentioned mid-sentence stays a link here exactly as it does on the
// front end. Both patterns keep the URL in the second group.
const urlOnOwnLine      = /^([^\S\n]*)(https?:\/\/[^\s<>"]+)[^\S\n]*$/igm
const urlInOwnParagraph = /(<p(?:\s[^>]*)?>\s*)(https?:\/\/[^\s<>"]+)(?=\s*<\/p>)/ig

// The URLs WordPress embeds as a video from the hosts above: WP_oEmbed's provider patterns, plus
// the youtube_embed_url and video file embed handlers. Where a provider pattern matches the whole
// host (Vimeo, Dailymotion, TED, WordPress.tv), it is narrowed to the paths that provider's oEmbed
// endpoint answers with a player, because WordPress only links any other page. TikTok's profile
// provider is left out for the same reason, and Animoto because its endpoint refuses every
// request. Letter case follows each endpoint too: WordPress forwards the URL as written, and
// Vimeo, Dailymotion, TikTok and WordPress.tv refuse the parts kept case-sensitive here. Each
// pattern also ends where the provider's video id ends, since an endpoint refuses a malformed id
// or a stray character after it — except the separators YouTube reads as the end of the id: `;` on
// its short URLs, and `,` on watch URLs, which /embed/ and /v/ URLs are rewritten to. A rule given
// as a list matches only when every pattern in it does.
const videoUrls = [
	/^https?:\/\/((m|www)\.)?youtube\.com\/watch\?([^#]*&)?v=[\w-]{11}(,[^&#]*)?([&#]|$)/i,
	/^https?:\/\/((m|www)\.)?youtube\.com\/playlist\?([^#]*&)?list=[\w-]+([&#]|$)/i,
	/^https?:\/\/((m|www)\.)?youtube\.com\/(shorts|live)\/[\w-]{11}([?#;]|$)/i,
	/^https?:\/\/(www\.)?youtube\.com\/(v|embed)\/[\w-]{11}(,[^/]*)?(\/|$)/i,
	/^https?:\/\/youtu\.be\/[\w-]{11}([?#;]|$)/i,
	[
		/^https?:\/\/((www|m|player)\.)?vimeo\.com\/(\d+(\/[0-9a-f]+)?|video\/\d+|channels\/[^/?#]+\/\d+|groups\/[^/?#]+\/videos\/\d+|(album|showcase)\/\d+(\/video\/\d+)?|event\/\d+|ondemand\/(?!(browse|discover|startselling)\/?([?#]|$))[\w-]+(\/\d+)?)\/?([?#]|$)/i,
		/^[^/]+\/\/([^/?#]+\.)?vimeo\.com\//
	],
	/^https?:\/\/([wW]{3}\.)?dailymotion\.com\/(embed\/)?video\/[A-Za-z0-9]+(_|\/?([?#&]|$))/,
	/^https?:\/\/dai\.ly\/[A-Za-z0-9]+(_|\/?([?#&]|$))/,
	/^https?:\/\/videopress\.com\/v\/[A-Za-z0-9]{8}(?![A-Za-z0-9])/,
	[
		/^https?:\/\/((www|embed)\.)?ted\.com\/talks\/(?!lang\/)[^/?#]*_/i,
		/^[^/]+\/\/[^/]+\/talks\//
	],
	/^https?:\/\/wordpress\.tv\/\d{4}\/\d{2}\/\d{2}\/[A-Za-z0-9-]+\/*([?#]|$)/,
	/^https?:\/\/www\.tiktok\.com\/.*\/video\/\d+/,
	/^https?:\/\/.+?\.(mp4|m4v|webm|ogv|flv)$/i
]

/**
 * Checks whether WordPress embeds the URL as a video.
 *
 * @param   {string}  url The URL to check.
 * @returns {boolean}     Whether the URL is a video embed.
 */
const isVideoUrl = (url) => {
	// WP_Embed::shortcode(), which autoembed also goes through, undoes the &amp; KSES writes.
	const decoded = url.replace(/&amp;/g, '&')

	return videoUrls.some((rule) => [].concat(rule).every((pattern) => pattern.test(decoded)))
}

/**
 * Checks whether the content of an [embed] shortcode is a single video URL.
 *
 * @param   {string}  content The enclosed content.
 * @returns {boolean}         Whether WordPress embeds it as a video.
 */
const isEmbeddedVideoUrl = (content = '') => {
	const url = content.trim()

	return /^https?:\/\/[^\s<>"\]]+$/i.test(url) && isVideoUrl(url)
}

// A classic editor wpview wrapper is a preview tinyMCE generated; the source text it previews
// lives in its data attribute. The preview can identify nothing at all, because WordPress
// isolates any embed whose HTML carries a <script> — TikTok, [video] — inside a sandbox iframe
// that has no src. These are the wpview tinyMCE plugin's own resetViews() patterns.
const wpViewWrapper = /<div[^>]+data-wpview-text="([^"]+)"[^>]*>(?:\.|[\s\S]+?wpview-end[^>]+>\s*<\/span>\s*)?<\/div>/g
const wpViewMarker  = /<p[^>]+data-wpview-marker="([^"]+)"[^>]*>[\s\S]*?<\/p>/g
const renderedPlayer = [ videoTag, oEmbedIframe ].map((pattern) => new RegExp(pattern.source, 'is'))

// core/embed carries its URL as the text of this wrapper. In a video embed the is-type-video
// class has already accounted for it; any other type (a video file is "rich") leaves the URL to
// the bare URL rules.
const blockEmbedWrapper = /(<figure[^>]*class="([^"]*)"[^>]*>\s*<div[^>]*class="[^"]*wp-block-embed__wrapper[^"]*"[^>]*>)([\s\S]*?)(<\/div>)/ig
const videoEmbedClass   = new RegExp(wpVideoEmbed.source, 'i')

// An attribute value broken across lines would otherwise leave a URL looking like a line of its
// own. WordPress hides those newlines before running autoembed, so it does not embed such a URL
// and neither should this.
const htmlTag = /<[a-zA-Z!/][^>]*>/g

/**
 * Replaces every classic editor wpview preview with the source text it previews.
 *
 * @param   {string} text The text to normalize.
 * @returns {string}      The text with previews replaced by their source.
 */
const resetWpViews = (text) => {
	if (-1 === text.indexOf(' data-wpview-')) {
		return text
	}

	const decode = (match, encoded) => {
		// A preview holding the provider's player is WordPress's own proof the URL embeds, which
		// the source text alone cannot always give.
		if (renderedPlayer.some((pattern) => pattern.test(match))) {
			return match
		}

		try {
			return '<p>' + decodeURIComponent(encoded) + '</p>'
		} catch (error) {
			return match
		}
	}

	return text.replace(wpViewWrapper, decode).replace(wpViewMarker, decode)
}

/**
 * Blanks out the URL a core/embed block keeps as its wrapper text, preserving the text's length
 * so ranges stay comparable with those matched against the untouched text.
 *
 * @param   {string} text The text to blank the wrapper contents in.
 * @returns {string}      The text with core/embed wrapper contents replaced by spaces.
 */
const blankBlockEmbedUrls = (text) => text.replace(
	blockEmbedWrapper,
	(match, open, classes, inner, close) => (videoEmbedClass.test(classes) ? open + ' '.repeat(inner.length) + close : match)
)

/**
 * Replaces newlines inside HTML tags with spaces, leaving every offset where it was.
 *
 * @param   {string} text The text to flatten the tags in.
 * @returns {string}      The text with tag-internal newlines turned into spaces.
 */
const flattenTags = (text) => text.replace(htmlTag, (tag) => tag.replace(/\n/g, ' '))

/**
 * Collects the ranges a pattern matches in the text.
 *
 * @param   {string}   text    The text to search.
 * @param   {RegExp}   pattern The pattern to match.
 * @param   {Function} accept  Decides whether a match counts.
 * @returns {Array[]}          The `[start, end]` range of every accepted match.
 */
const matchRanges = (text, pattern, accept = () => true) => {
	const ranges = []

	for (const match of text.matchAll(pattern)) {
		if (!accept(match)) {
			continue
		}

		ranges.push([ match.index, match.index + match[0].length ])
	}

	return ranges
}

/**
 * Counts ranges that do not overlap, so one video matched by more than one pattern counts once.
 *
 * @param   {Array[]} ranges The `[start, end]` ranges to count.
 * @returns {number}         The amount of non-overlapping ranges.
 */
const countDistinctRanges = (ranges) => {
	let count = 0,
		covered = -1

	ranges.slice().sort((a, b) => a[0] - b[0]).forEach(([ start, end ]) => {
		if (start >= covered) {
			count++
		}

		covered = Math.max(covered, end)
	})

	return count
}

/**
 * Checks the amount of videos in the text.
 *
 * @param {Paper} paper The paper to check for videos.
 *
 * @returns {number} The amount of found videos.
 */
export default function countVideoInText (paper) {
	const text      = resetWpViews(paper.getText())
	const withBlank = flattenTags(blankBlockEmbedUrls(text))

	// Once do_shortcode() has run, a shortcode left in the text is one WordPress printed as text.
	const isLiveShortcode = (match) => !paper.hasRenderedShortcodes() && !isEscapedShortcode(match)

	return countDistinctRanges([
		...matchRanges(text, videoTag),
		...matchRanges(text, oEmbedIframe),
		...matchRanges(text, wpSandboxVideo),
		...matchRanges(text, wpVideoEmbed),
		...matchRanges(text, videoShortcode, isLiveShortcode),
		...matchRanges(text, embedShortcode, (match) => isLiveShortcode(match) && isEmbeddedVideoUrl(match[5])),
		...matchRanges(withBlank, urlOnOwnLine, (match) => isVideoUrl(match[2])),
		...matchRanges(withBlank, urlInOwnParagraph, (match) => isVideoUrl(match[2]))
	])
}