/** @module stringProcessing/stripHTMLTags */

import stripSpaces from './stripSpaces.js'
import { blockElements } from '../html/html.js'
import { memoizeStringFn } from '../cache/StringCache'
import { isJoiningTag } from './inlineJoins'

const blockElementStartRegex = new RegExp('^<(' + blockElements.join('|') + ')[^>]*?>', 'i')
const blockElementEndRegex = new RegExp('</(' + blockElements.join('|') + ')[^>]*?>$', 'i')

/*
 * Phrasing elements that only style the text they wrap, so they can sit in the middle of a word.
 * Deliberately excludes the inline elements that interrupt the text instead of styling it — `br`,
 * `img` and the form controls — which have to stay word boundaries.
 */
const inlineFormattingElements = [ 'a', 'abbr', 'acronym', 'b', 'bdi', 'bdo', 'big', 'cite', 'code',
	'data', 'del', 'dfn', 'em', 'font', 'i', 'ins', 'kbd', 'mark', 'q', 'rp', 'rt', 'ruby', 's',
	'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'tt', 'u', 'var', 'wbr' ]

// The lookahead keeps the alternation from matching a longer name that merely starts with one of
// these (`<article>`, `<time-ago>`).
const inlineFormattingTagRegex = new RegExp('</?(' + inlineFormattingElements.join('|') + ')(?=[\\s/>])[^>]*>', 'gi')

/**
 * Strip incomplete tags within a text. Strips an end tag at the beginning of a string and the start tag at the end of a
 * start of a string.
 *
 * @param {string} text The text to strip the HTML-tags from at the begin and end.
 * @returns {string} The text without HTML-tags at the begin and end.
 */
const stripIncompleteTagsInternal = function (text) {
	text = text.replace(/^(<\/([^>]+)>)+/i, '')
	text = text.replace(/(<([^/>]+)>)+$/i, '')
	return text
}

/**
 * Removes the block element tags at the beginning and end of a string and returns this string.
 *
 * @param {string} text The unformatted string.
 * @returns {string} The text with removed HTML begin and end block elements
 */
const stripBlockTagsAtStartEndInternal = function (text) {
	text = text.replace(blockElementStartRegex, '')
	text = text.replace(blockElementEndRegex, '')
	return text
}

/**
 * Removes the inline formatting tags from a text without leaving a space behind.
 *
 * NOTE: Run this before a tag stripper that inserts whitespace, so formatting applied to part of a
 * word (a bold first letter, a drop cap) closes back up instead of splitting the word in two.
 *
 * Not memoized, unlike its siblings: callers pass it whole post bodies and hand the result straight
 * to another memoized stripper, so a cache here would retain a second copy of every text analysed
 * to save one linear pass.
 *
 * @param {string} text        The text to remove the inline formatting tags from.
 * @param {string} [joiner=''] Left in place of each tag, for a caller that needs to know where they were.
 * @returns {string} The text with the inline formatting tags removed.
 */
const stripInlineFormattingTags = function (text, joiner = '') {
	let result = '',
		before = '',
		cursor = 0

	for (const match of text.matchAll(inlineFormattingTagRegex)) {
		const between = text.slice(cursor, match.index)

		result += between
		before  = between.slice(-1) || before
		cursor  = match.index + match[0].length

		// A tag that cannot sit inside a word stays, for the stripper after this one to turn into a space.
		if (isJoiningTag(match[1], before)) {
			result += joiner
		} else {
			result += match[0]
			before  = '>'
		}
	}

	return result + text.slice(cursor)
}

/**
 * Strip HTML-tags from text
 *
 * @param {string} text The text to strip the HTML-tags from.
 * @returns {string} The text without HTML-tags.
 */
const stripFullTagsInternal = function (text) {
	text = text.replace(/(<([^>]+)>)/ig, ' ')
	text = stripSpaces(text)
	return text
}

// Memoized versions for better performance on repeated calls.
const stripIncompleteTags = memoizeStringFn(stripIncompleteTagsInternal, 50)
const stripBlockTagsAtStartEnd = memoizeStringFn(stripBlockTagsAtStartEndInternal, 50)
const stripFullTags = memoizeStringFn(stripFullTagsInternal, 100)

export {
	inlineFormattingElements,
	stripFullTags,
	stripInlineFormattingTags,
	stripIncompleteTags,
	stripBlockTagsAtStartEnd
}

export default {
	stripFullTags             : stripFullTags,
	stripInlineFormattingTags : stripInlineFormattingTags,
	stripIncompleteTags       : stripIncompleteTags,
	stripBlockTagsAtStartEnd  : stripBlockTagsAtStartEnd
}