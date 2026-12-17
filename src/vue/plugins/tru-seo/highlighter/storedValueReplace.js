import { matchCase, shareReplacement, wordBoundaryPattern } from '@/vue/utils/regex'
import { escapeText } from './textStream'
import { inlineFormattingElements } from '@/app/tru-seo/languageProcessing/helpers/sanitize/stripHTMLTags'
import { JOIN, isJoiningTag, isWordJoin, projectJoinedText } from '@/app/tru-seo/languageProcessing/helpers/sanitize/inlineJoins'
import { SINGLE_QUOTES_ARRAY, SINGLE_QUOTES_REGEX } from '@/app/tru-seo/languageProcessing/helpers/sanitize/quotes'
import { IGNORED_TAGS } from '@/app/tru-seo/languageProcessing/helpers/html/ignoredElements'

// One regex class matching every single-quote codepoint. None of its members is
// regex-special, so it can splice into an escapeRegex'd pattern as-is.
export const SINGLE_QUOTES_CLASS = `[${SINGLE_QUOTES_ARRAY.join('')}]`

// Regions of a stored setting value that are markup rather than prose. The classic adapter
// rewrites text nodes and the block adapter works in rich-text space, so neither can reach
// a tag, a shortcode argument or an entity; here the value is a raw string, so the same
// exclusion has to be explicit or a misspelled slug inside an href gets rewritten too.
const markupPattern = /<!--[\s\S]*?-->|<\/?[a-zA-Z][^>]*>|\[[^\]]*\]|&[a-zA-Z#][0-9a-zA-Z]*;/g

// Without the shortcode branch, for a value whose bracketed text the analyzer reads as prose.
const tagMarkupPattern = /<!--[\s\S]*?-->|<\/?[a-zA-Z][^>]*>|&[a-zA-Z#][0-9a-zA-Z]*;/g

const getMarkupRanges = (value, shortcodes) => {
	const pattern = shortcodes ? markupPattern : tagMarkupPattern
	const ranges  = []
	let match

	pattern.lastIndex = 0
	while (null !== (match = pattern.exec(value))) {
		ranges.push([ match.index, match.index + match[0].length ])
	}

	return ranges
}

// Elements the analyzer reads through without a word break ({@see stripInlineFormattingTags}).
const INLINE_FORMATTING_TAGS = new Set(inlineFormattingElements)
const tagNamePattern         = /^<\/?([a-zA-Z][a-zA-Z0-9-]*)/

// Elements whose text the analyzer drops ({@see htmlParser.js}), so it is never prose here either.
const ANALYZER_SKIPPED_TAGS = new Set(IGNORED_TAGS)

// A stored value's prose with a JOIN at each inline tag, as the spell checker reads it, and the
// stored index of each character (-1 for a JOIN or a break). An inline formatting tag is read
// through, so `<strong>R</strong>ecieve` is one word and `<em>Recieve</em>d` holds no `Recieve`;
// every other markup range is a word break (`\n`), as is a tag join the analyzer doesn't read as
// one word ({@see isWordJoin}).
const projectStoredValue = (value, shortcodes) => {
	const indices = []
	let text         = '',
		crossedTag   = false,
		cursor       = 0,
		skippedDepth = 0

	const breakWord = () => {
		if (text.length && !text.endsWith('\n')) {
			text += '\n'
			indices.push(-1)
		}

		crossedTag = false
	}

	const appendProse = (from, to) => {
		if (from >= to || skippedDepth) {
			return
		}

		if (crossedTag && isWordJoin(text.slice(-1), value.charAt(from))) {
			text += JOIN
			indices.push(-1)
		} else if (crossedTag) {
			breakWord()
		}

		for (let index = from; index < to; index++) {
			indices.push(index)
		}

		text      += value.slice(from, to)
		crossedTag = false
	}

	for (const [ from, to ] of getMarkupRanges(value, shortcodes)) {
		appendProse(cursor, from)

		const tag  = value.slice(from, to)
		const name = tag.match(tagNamePattern)?.[1]?.toLowerCase()
		if (name && ANALYZER_SKIPPED_TAGS.has(name)) {
			skippedDepth = Math.max(0, skippedDepth + ('/' === tag.charAt(1) ? -1 : 1))
			breakWord()
		} else if (name && INLINE_FORMATTING_TAGS.has(name) && isJoiningTag(name, text.slice(-1))) {
			crossedTag = true
		} else {
			breakWord()
		}

		cursor = to
	}

	appendProse(cursor, value.length)

	return { text, indices }
}

// Null means the word is not in this stored value at all, keeping a miss distinguishable
// from a replacement that produced an identical string. `count` is how many of its
// occurrences were actually replaced, so a caller can total it against how many the
// stored value could ever have had — a single write can carry more than one fix. `shortcodes` false
// reads bracketed text as prose, for a value the analyzer reads without filtering it.
export const replaceInStoredValue = (value, word, replacement, { shortcodes = true } = {}) => {
	// wordBoundaryPattern('') matches at every boundary with zero length, and exec() with `g`
	// never advances lastIndex past a zero-length match — the loop below would spin forever
	// rather than fail. Callers guard this too; a hang is too costly to leave to them.
	if (!word) {
		return null
	}

	// The flagged word comes from RENDERED text and the value searched is STORED: wptexturize can turn
	// U+0027 into U+2019 (or the user typed the curly one), so each single quote becomes a class
	// matching all of them. Other texturize rewrites (`--`, `...`) change length and are not folded
	// ({@see foldQuoteClasses}), so a word carrying one misses. Safe on the whole pattern — the
	// boundary lookarounds hold no quotes.
	const prose             = projectStoredValue(value, shortcodes)
	const { text, indices } = projectJoinedText(prose.text)
	const pattern   = wordBoundaryPattern(word).replace(SINGLE_QUOTES_REGEX, SINGLE_QUOTES_CLASS)
	const wordRegex = new RegExp(pattern, 'gu')
	const writes    = []
	let count       = 0,
		match

	while (null !== (match = wordRegex.exec(text))) {
		// The stored runs the match covers: one, or one per piece of a word split by formatting.
		const runs = []
		for (let index = match.index; index < match.index + match[0].length; index++) {
			const stored = prose.indices[indices[index]]
			const last   = runs[runs.length - 1]

			if (last && last.to === stored) {
				last.to++
			} else {
				runs.push({ from: stored, to: stored + 1 })
			}
		}

		// match[0], not `word`: the quote class above lets the needle match a texturized
		// stored value, so the matched text is what is actually being replaced. Escaped because
		// the stored value is markup and the suggestion is text.
		const parts = shareReplacement(matchCase(match[0], replacement), runs.map(run => run.to - run.from))
		runs.forEach((run, index) => writes.push({ ...run, text: escapeText(parts[index]) }))
		count++
	}

	if (!count) {
		return null
	}

	// Right to left, so each write's indices still address the original string.
	const written = writes.reverse().reduce((result, write) => result.slice(0, write.from) + write.text + result.slice(write.to), value)

	return { text: written, count }
}