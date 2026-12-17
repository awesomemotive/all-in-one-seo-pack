import spellChecker from '@/app/tru-seo/helpers/spellChecker'
import removeHtmlBlocks from '@/app/tru-seo/languageProcessing/helpers/html/htmlParser'
import { filterShortcodesFromHTML } from '@/app/tru-seo/languageProcessing/helpers'
import { stripFullTags, stripInlineFormattingTags } from '@/app/tru-seo/languageProcessing/helpers/sanitize/stripHTMLTags'
import {
	JOIN,
	edgePunctuationRegex,
	isWordJoin,
	joinRunRegex,
	neutralizeUrls,
	shouldSkipWord,
	wordRegex
} from '@/app/tru-seo/languageProcessing/helpers/sanitize/inlineJoins'
import { normalizeSingle } from '@/app/tru-seo/languageProcessing/helpers/sanitize/quotes'

/**
 * Matches a hyphen-minus or a Unicode hyphen pasted in its place (U+2010,
 * U+2011, U+FE63, U+FF0D).
 *
 * @type {RegExp}
 */
const hyphenRegex = /[-\u2010\u2011\uFE63\uFF0D]/

/**
 * Matches a run of two or more hyphens, typed as a dash ("wait--what").
 *
 * @type {RegExp}
 */
const dashRegex = /[-\u2010\u2011\uFE63\uFF0D]{2,}/g

/**
 * Matches the Unicode hyphens only.
 *
 * @type {RegExp}
 */
const unicodeHyphenRegex = /[\u2010\u2011\uFE63\uFF0D]/g

/**
 * Matches a single emoji, pictographic symbol, or emoji-sequence joiner
 * (variation selectors, skin-tone modifiers, regional indicators, ZWJ, tags).
 *
 * @type {RegExp}
 */
const emojiRegex = /\p{Extended_Pictographic}|[\u{1F1E6}-\u{1F1FF}]|[\u{1F3FB}-\u{1F3FF}]|[\u{FE00}-\u{FE0F}]|[\u{E0020}-\u{E007F}]|\u200D/gu

/**
 * Replaces every emoji code point with an equal-length run of spaces.
 *
 * Spaces (not removal) so character offsets stay identical to the source text —
 * downstream highlight/replace positions must keep matching. Emoji then act as
 * word boundaries, so an emoji glued to a word is checked without it and a lone
 * emoji vanishes.
 *
 * @param {string} text The text to process.
 * @returns {string}    The text with emoji replaced by spaces.
 */
function neutralizeEmoji (text) {
	return text.replace(emojiRegex, match => ' '.repeat(match.length))
}

/**
 * Replaces every dash typed as hyphens with an equal-length run of spaces.
 *
 * A dash separates words, like the "—" and "–" the tokenizer already splits on.
 * Left in, the compound split drops the words beside it as affixes and hides
 * their typos. No shipped dictionary holds an entry with a doubled hyphen.
 *
 * @param {string} text The text to process.
 * @returns {string}    The text with dashes replaced by spaces.
 */
function neutralizeDashes (text) {
	return text.replace(dashRegex, match => ' '.repeat(match.length))
}

/**
 * Splits a hyphenated token into the parts that are worth checking on their own.
 *
 * Hunspell breaks a word on the hyphen and our en_US holds no hyphenated entry
 * at all, so a compound only ever passes because every one of its parts passes.
 * Mirroring that split is what lets the skip rules reach a part: without it an
 * acronym loses its skip the moment it joins a compound ("SEO-friendly"), and a
 * mark covers the whole compound instead of the part that is actually wrong.
 *
 * A fragment before a trailing hyphen is dropped rather than checked. It is
 * half of a suspended compound ("pre- and post-launch"), so it is an affix
 * rather than a word and no dictionary can judge it. A leading hyphen forms no
 * such compound in English ("-recieve the file" is a list item), so a token
 * that opens with one is checked in full.
 *
 * @param {string} word  The hyphenated token.
 * @param {number} start The token's start offset in the text.
 * @returns {Array<{word: string, start: number, end: number}>} The checkable parts.
 */
function splitHyphenatedParts (word, start) {
	const fragments = word.split(hyphenRegex)
	const parts     = []
	let offset      = 0

	fragments.forEach((fragment, index) => {
		const suspendedPrefix = '' !== fragments[0] && '' === fragments[index + 1]

		if (fragment.length && !suspendedPrefix) {
			parts.push({
				word  : fragment,
				start : start + offset,
				end   : start + offset + fragment.length
			})
		}

		// The hyphen the split consumed still occupies a character in the source.
		offset += fragment.length + 1
	})

	return parts
}

/**
 * Reports whether the dictionary accepts a word, the user's safe words included.
 *
 * @param {string} word The word to check.
 * @returns {boolean}   True if the dictionary or a safe word accepts it.
 */
function isDictionaryWord (word) {
	// Hunspell dictionaries store contractions with the straight apostrophe and
	// compounds with the hyphen-minus, so normalize both before lookup while
	// preserving the original word for downstream highlight/replace matching
	// against the source text.
	const normalized = normalizeSingle(word).replace(unicodeHyphenRegex, '-')

	// Match-case ("strict") safe words are accepted only in their exact
	// casing and are intentionally absent from Hunspell, so check them here
	// before the case-insensitive Hunspell lookup. Normalize apostrophes the
	// same way as the Hunspell path so strict words with apostrophes match.
	if (spellChecker.hasSafeWordStrict(normalized)) {
		return true
	}

	if (spellChecker.check(normalized)) {
		return true
	}

	// Non-strict ("match case off") safe words are meant to be accepted in any
	// casing, but Hunspell only accepts case variants of a lowercase entry — a
	// capitalized or all-caps custom word ("Cuple"/"CUPLE") won't accept the
	// lowercase form. Match those case-insensitively before flagging.
	return spellChecker.hasSafeWordLoose(normalized)
}

/**
 * Reports whether a word is accepted, either by a skip rule or by the dictionary.
 *
 * @param {string} word The word to check.
 * @returns {boolean}   True if the word must not be flagged.
 */
function isAccepted (word) {
	return shouldSkipWord(word) || isDictionaryWord(word)
}

/**
 * Splits a token at every inline tag that cannot sit inside a word, keeping the others as JOINs.
 *
 * @param {string} token The token, with a JOIN where each inline tag was.
 * @param {number} start The token's start offset in the text.
 * @returns {Array<{word: string, start: number}>} The pieces, each at its offset in the text.
 */
function splitAtWordBreakingTags (token, start) {
	if (!token.includes(JOIN)) {
		return [ { word: token, start } ]
	}

	const pieces = []
	let from     = 0,
		match

	joinRunRegex.lastIndex = 0
	while (null !== (match = joinRunRegex.exec(token))) {
		const end = match.index + match[0].length

		if (!isWordJoin(token.charAt(match.index - 1), token.charAt(end))) {
			pieces.push({ word: token.slice(from, match.index), start: start + from })
			from = end
		}
	}

	pieces.push({ word: token.slice(from), start: start + from })

	return pieces
}

/**
 * Tokenizes text into words with their positions.
 *
 * @param {string} text The text to tokenize.
 * @returns {Array<{word: string, start: number, end: number}>} Array of word tokens with positions.
 */
function tokenizeWithPositions (text) {
	const words = []
	let match

	wordRegex.lastIndex = 0
	while (null !== (match = wordRegex.exec(text))) {
		for (const piece of splitAtWordBreakingTags(match[0], match.index)) {
			const stripped = piece.word.replace(edgePunctuationRegex, '')
			if (stripped.length) {
				const offset = piece.word.indexOf(stripped)
				words.push({
					word  : stripped,
					start : piece.start + offset,
					end   : piece.start + offset + stripped.length
				})
			}
		}
	}

	return words
}

/**
 * Flags a word, or only the parts of a rejected compound that are rejected.
 *
 * @param {string} word   The word to check.
 * @param {number} start  The word's start offset.
 * @param {Array}  errors Collects the errors found.
 * @returns {void}
 */
function collectErrors (word, start, errors) {
	if (isAccepted(word)) {
		return
	}

	// A rejected compound is rejected because one of its parts is, so re-check
	// the parts and flag only those. The whole token never becomes an error.
	if (hyphenRegex.test(word)) {
		for (const part of splitHyphenatedParts(word, start)) {
			if (!isAccepted(part.word)) {
				errors.push(part)
			}
		}

		return
	}

	errors.push({ word, start, end: start + word.length })
}

/**
 * Flags a token that inline tags run through, read as one word only where that is plausible.
 *
 * @param {string} token  The token, with a JOIN where each inline tag was.
 * @param {number} start  The joined word's start offset in the text without JOINs.
 * @param {Array}  errors Collects the errors found.
 * @returns {void}
 */
function collectJoinedErrors (token, start, errors) {
	const word = token.replace(joinRunRegex, '')
	if (isDictionaryWord(word)) {
		return
	}

	const pieces = []
	let offset   = 0

	// Trimmed as a token is, so a piece reads as it would have with the tag as a space
	// (`OptinMonster</a>’s` leaves `s`, not `’s`).
	for (const piece of token.split(joinRunRegex)) {
		const trimmed = piece.replace(edgePunctuationRegex, '')
		if (trimmed.length) {
			pieces.push({ word: trimmed, start: start + offset + piece.indexOf(trimmed) })
		}

		offset += piece.length
	}

	// A skip rule passing the joined word must pass every piece too, or it only fired because of
	// the join (`2<b>Recieve</b>` is digit-bearing as one token) and would hide a real typo.
	if (shouldSkipWord(word)) {
		for (const piece of pieces) {
			collectErrors(piece.word, piece.start, errors)
		}

		return
	}

	// Two words written edge to edge (`said<q>hello</q>`). A single letter is never a word of its
	// own here: it is the bold initial of the word it's joined to.
	if (pieces.every(piece => 2 <= piece.word.length && isAccepted(piece.word))) {
		return
	}

	collectErrors(word, start, errors)
}

/**
 * Counts the sorted offsets that lie before an offset.
 *
 * @param {Array<number>} sorted The offsets, ascending.
 * @param {number}        offset The offset to count up to.
 * @returns {number}             How many of them are below it.
 */
function countBefore (sorted, offset) {
	let low  = 0,
		high = sorted.length

	while (low < high) {
		const middle = (low + high) >> 1

		if (sorted[middle] < offset) {
			low = middle + 1
		} else {
			high = middle
		}
	}

	return low
}

/**
 * Researches spelling errors in the paper's text.
 *
 * @since 5.0.0
 *
 * @param {Paper}      paper       The paper to analyze.
 * @param {Researcher} _researcher Unused — spell checker is a module singleton.
 * @returns {Object}               The spelling research result.
 */
export default function getSpellingErrors (paper, _researcher) { // eslint-disable-line no-unused-vars
	if (!spellChecker.isReady()) {
		return {
			errors          : [],
			totalWords      : 0,
			misspelledCount : 0,
			notInstalled    : spellChecker.isFailed(),
			settingsUrl     : spellChecker.getSettingsUrl()
		}
	}

	let text = paper.getText()
	text = removeHtmlBlocks(text)
	text = filterShortcodesFromHTML(text, paper._attributes && paper._attributes.shortcodes)
	// Before stripFullTags, which turns every remaining tag into a space: formatting applied to part
	// of a word has to close up, or the fragments get tokenized and spell checked on their own. The
	// JOIN it leaves lets the tokenizer decide whether the two sides really are one word.
	text = stripInlineFormattingTags(text.replace(joinRunRegex, ''), JOIN)
	text = stripFullTags(text)
	text = neutralizeUrls(text)
	text = neutralizeEmoji(text)
	text = neutralizeDashes(text)

	if (!text.replace(joinRunRegex, '')) {
		return {
			errors          : [],
			totalWords      : 0,
			misspelledCount : 0
		}
	}

	const words  = tokenizeWithPositions(text)
	const errors = []

	// Offsets are reported in the text without JOINs, so a word's `end - start` is its length.
	const joins = [ ...text.matchAll(/\uE000/g) ].map(match => match.index)

	for (const { word, start } of words) {
		const cleanStart = start - countBefore(joins, start)

		if (word.includes(JOIN)) {
			collectJoinedErrors(word, cleanStart, errors)

			continue
		}

		collectErrors(word, cleanStart, errors)
	}

	return {
		errors,
		totalWords      : words.length,
		misspelledCount : errors.length
	}
}