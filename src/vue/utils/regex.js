import { JOIN, projectJoinedText } from '@/app/tru-seo/languageProcessing/helpers/sanitize/inlineJoins'

export const escapeRegex = (string) => {
	return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

// Letters (any script), numbers, combining marks, and underscore — the "word"
// characters a boundary must not sit inside. ASCII `\b` only knows [A-Za-z0-9_],
// so it can't anchor a token that starts/ends with punctuation (%imply, *of) or
// is written in a non-Latin script (হলো, こんにちは); those flagged words then
// fail to highlight, jump, or replace.
const WORD_CHARACTER = '\\p{L}\\p{N}\\p{M}_'

// Unicode-aware whole-word regex source for a single flagged word. Zero-width
// look-arounds assert the neighbours aren't word characters in any script, so
// "cat" still won't match inside "category" while %imply/*of/হলো match as whole
// tokens. Compile with the `u` flag (required by the \p classes), e.g.
// `new RegExp(wordBoundaryPattern(word), 'gu')`.
export const wordBoundaryPattern = (word) => {
	return `(?<![${WORD_CHARACTER}])${escapeRegex(word)}(?![${WORD_CHARACTER}])`
}

// Applies the case pattern of replaced text to its replacement, per occurrence, since dictionary
// suggestions come back lowercase. A single letter never reads as all-caps, so a lone "I" doesn't
// upper-case a whole replacement; caseless scripts keep the dictionary's form.
export const matchCase = (original, replacement) => {
	if (!original || !replacement) {
		return replacement
	}

	const isAllCaps = 1 < original.length &&
		original === original.toUpperCase() &&
		original !== original.toLowerCase()

	if (isAllCaps) {
		return replacement.toUpperCase()
	}

	const first = original.charAt(0)
	if (first === first.toUpperCase() && first !== first.toLowerCase()) {
		return replacement.charAt(0).toUpperCase() + replacement.slice(1)
	}

	return replacement
}

// Shares a replacement out over the pieces a word was split into by inline formatting, by the
// characters each piece held, so `<b>R</b>ecieve` becomes `<b>R</b>eceive`. The last piece takes
// whatever is left, so a longer or shorter replacement only changes the tail.
// NOTE: each piece leaves one character for every piece after it, so a shorter replacement never
// empties a formatting tag (`Thhe<b>e</b>` → `Th<b>e</b>`, not `The<b></b>`).
export const shareReplacement = (replacement, lengths) => {
	let used = 0

	return lengths.map((length, index) => {
		const reserved = Math.min(lengths.length - 1 - index, Math.max(0, replacement.length - used - 1))
		const take     = Math.max(0, Math.min(length, replacement.length - used - reserved))
		const part     = index === lengths.length - 1 ? replacement.slice(used) : replacement.slice(used, used + take)

		used += part.length

		return part
	})
}

// The one rule for where a flagged sentence occurs: a single word on Unicode word boundaries, a
// phrase verbatim. Shared so paint and write agree on the occurrence; a bare indexOf would find
// 'cat' in 'concatenate'.
export const sentencePattern = (sentence) => {
	const isSingleWord = !sentence.includes(' ')

	return new RegExp(
		isSingleWord ? wordBoundaryPattern(sentence) : escapeRegex(sentence),
		isSingleWord ? 'gu' : 'g'
	)
}

// Built once per text and its breaks, not once per word: a long widget can hold hundreds of typos.
const wordProjections = new WeakMap()

// `text` as the spell checker tokenizes it, with the index in `text` of each character (-1 for none).
const projectWords = (text, breaks) => {
	const cached = wordProjections.get(breaks)
	if (cached?.source === text) {
		return cached
	}

	const sources = []
	let marked    = '',
		next      = 0

	for (let index = 0; index <= text.length; index++) {
		for (; next < breaks.length && breaks[next].offset <= index; next++) {
			marked += breaks[next].join ? JOIN : '\n'
			sources.push(-1)
		}

		if (index < text.length) {
			marked += text[index]
			sources.push(index)
		}
	}

	const projected  = projectJoinedText(marked)
	const projection = { source: text, text: projected.text, sources: projected.indices.map(index => sources[index]) }
	wordProjections.set(breaks, projection)

	return projection
}

// A word's occurrences in `text` as the spell checker reads it: joined across the inline tags
// `breaks` marks as joins, split at the others.
const findWordRanges = (text, word, breaks) => {
	const projection = projectWords(text, breaks)
	const regex      = new RegExp(wordBoundaryPattern(word), 'gu')
	const ranges     = []
	let match

	while (null !== (match = regex.exec(projection.text))) {
		const start = projection.sources[match.index]
		const last  = projection.sources[match.index + match[0].length - 1]

		if (0 <= start && 0 <= last) {
			ranges.push({ start, end: last + 1 })
		}
	}

	return ranges
}

// Every occurrence of `sentence` in `text`, as `[start, end)` ranges in document order. With
// `breaks` ({@see highlighter/textStream.js:buildTextStream}), a single word is found the way the
// spell checker tokenizes it, so `Recieve<sup>a</sup>` holds `Recieve` and `<em>Recieve</em>d` doesn't.
// NOTE: an empty sentence would match zero-length everywhere and loop forever.
export const findSentenceRanges = (text, sentence, breaks = []) => {
	const ranges = []
	if (!text || !sentence) {
		return ranges
	}

	if (breaks?.length && !sentence.includes(' ')) {
		return findWordRanges(text, sentence, breaks)
	}

	const regex = sentencePattern(sentence)
	let match

	while (null !== (match = regex.exec(text))) {
		ranges.push({ start: match.index, end: match.index + match[0].length })
	}

	return ranges
}

export const isRegexValid = (string) => {
	try {
		new RegExp(string)
		return true
	} catch (e) {
		return false
	}
}