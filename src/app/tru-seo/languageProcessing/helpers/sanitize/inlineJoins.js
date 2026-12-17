// Where the spell checker joins a word across an inline formatting tag, and the text it then reads.
// Shared by the research and by the editors' replace-all, so a fix finds exactly the words flagged.

/**
 * Stands in for an inline formatting tag, so a word joined across one still knows where it was
 * joined. A private-use code point: no dictionary holds it, and the spell checker's tokenizer keeps it
 * inside a token.
 *
 * @type {string}
 */
export const JOIN = '\uE000'

/**
 * Regex to match word-like tokens while tracking positions.
 * Matches sequences of word characters including hyphens and apostrophes
 * (straight and curly), so contractions like "don't" and possessives like
 * "John's" stay as a single token regardless of smart-quote autocorrect.
 *
 * @type {RegExp}
 */
export const wordRegex = /[^\s.,;:!?"()[\]{}<>/\\…—–\u201C\u201D\u00AB\u00BB]+/g

/**
 * Matches a run of join markers.
 *
 * @type {RegExp}
 */
export const joinRunRegex = /\uE000+/g

/**
 * Matches the punctuation a token may have captured at its edges (quotes around a word, a trailing
 * full stop) and a JOIN left there by a tag around the whole word. Escaped so an editor can't
 * flatten the curly quotes, which wordRegex doesn't split on.
 *
 * @type {RegExp}
 */
export const edgePunctuationRegex = /^['`\u2018\u2019\uE000]+|['`\u2018\u2019.,;:!?\uE000]+$/g

/**
 * Checks if a word should be skipped during spell checking.
 *
 * @param {string}  word The word to check.
 * @returns {boolean}    True if the word should be skipped.
 */
export function shouldSkipWord (word) {
	// Single characters.
	if (2 > word.length) {
		return true
	}

	// Numbers and numeric strings.
	if (/^\d+([.,]\d+)*$/.test(word)) {
		return true
	}

	// camelCase / intercaps brand & technical terms (eCommerce, iPhone, WordPress, macOS).
	if (/\p{Ll}\p{Lu}/u.test(word)) {
		return true
	}

	// All-caps acronyms, optionally pluralised or possessive (SEO, TCG, RPGs, PDF'S).
	// Which ones the dictionary holds is arbitrary (AI is in, SEO is not), so short
	// all-caps runs go unchecked. Capped at 6 because 44 of the 45 acronyms our
	// en_US misses fit within 6, while a longer all-caps run reads as a shouted
	// misspelling (RECIEVE, CONCLUSHON) and stays checked. All-caps only: a merely
	// capitalized word is indistinguishable from a typo opening a sentence. An
	// uppercase S needs the apostrophe (PDF'S): bare, it is part of a shouted
	// word, and BUSINES is no acronym.
	if (/^\p{Lu}{2,6}(?:['\u2019][sS]|s)?$/u.test(word)) {
		return true
	}

	// URLs.
	if (/^https?:\/\//i.test(word)) {
		return true
	}

	// Email addresses.
	if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(word)) {
		return true
	}

	// Hashtags and mentions.
	if (/^[#@]/.test(word)) {
		return true
	}

	// Words with numbers mixed in (e.g. "h2", "3rd").
	if (/\d/.test(word)) {
		return true
	}

	return false
}

// A character that can continue a word across an inline tag.
const joinableRegex = /[\p{L}\p{M}\p{N}'\u2019\-\u2010\u2011]/u

const scriptElements = new Set([ 'sub', 'sup' ])

/**
 * Reports whether an inline formatting tag can sit inside a word, given the character before it.
 *
 * NOTE: superscript and subscript text is a token of its own (`Receive<sup>a</sup>`, `V<sub>max</sub>`),
 * except as an ordinal suffix or an exponent written after a digit (`2<sup>nd</sup>`).
 *
 * @param {string} name   The tag name, in any case.
 * @param {string} before The character before the tag, or '' at the start of the text.
 * @returns {boolean}     True if the tag may join the text on either side of it.
 */
export function isJoiningTag (name, before) {
	return !scriptElements.has(name.toLowerCase()) || /\p{N}/u.test(before)
}

/**
 * Reports whether the characters on either side of an inline tag can belong to one word.
 *
 * Not where the join alone would trip a spell-check skip rule: a letter running into a digit is a
 * footnote or reference marker (`Recieve<a href="#fn1">1</a>`), and a lowercase letter running into an
 * uppercase one is two words (`teh<span>Blue</span>`), not an intercaps brand.
 *
 * @param {string} before The character before the tag, or '' at the start of a token.
 * @param {string} after  The character after the tag, or '' at the end of a token.
 * @returns {boolean}     True if the tag may sit inside a word.
 */
export function isWordJoin (before, after) {
	if (!joinableRegex.test(before) || !joinableRegex.test(after)) {
		return false
	}

	if (/[\p{L}\p{M}]/u.test(before) && /\p{N}/u.test(after)) {
		return false
	}

	return !(/\p{Ll}/u.test(before) && /\p{Lu}/u.test(after))
}

/**
 * Matches URL-like and email-like spans, ordered so the leftmost branch wins.
 *
 * The tokenizer splits on ':', '/', and '.', so a URL never reaches
 * shouldSkipWord's URL guard as a whole token \u2014 its fragments ('https', 'ufl',
 * 'edu') would each be flagged. Neutralizing the whole span before tokenizing
 * is the only place that guard can work.
 *
 * Branches: email (matched first so its domain isn't split off by a later
 * branch), protocol/protocol-relative URL, www-prefixed host, then bare domain
 * ending in a common TLD. The bare-domain lookahead stops a TLD-looking prefix
 * from eating an ordinary word (e.g. "end.Start" stays checkable). No branch
 * crosses a JOIN, so the word written against a linked address is still checked.
 *
 * @type {RegExp}
 */
const urlLikeRegex = new RegExp([
	'[^\\s<>"\'@\\uE000]+@[^\\s<>"\'@\\uE000]+\\.[a-z]{2,}',
	'(?:https?:)?\\/\\/[^\\s<>"\'\\uE000]+',
	'www\\.[^\\s<>"\'\\uE000]+',
	'[a-z0-9-]+(?:\\.[a-z0-9-]+)*\\.(?:com|org|net|edu|gov|mil|int|io|co|dev|app|info|biz|xyz|online|site|tech|store|blog|[a-z]{2})(?![a-z])(?:\\/[^\\s<>"\'\\uE000]*)?'
].join('|'), 'gi')

/**
 * Replaces every URL, email address, and bare domain with an equal-length run
 * of spaces so their components act as word boundaries and vanish from the
 * spell check. Equal-length (not removal) keeps character offsets identical to
 * the source text, matching neutralizeEmoji, so highlight/replace positions
 * stay correct.
 *
 * @param {string} text The text to process.
 * @returns {string}    The text with URLs and emails replaced by spaces.
 */
export function neutralizeUrls (text) {
	return text.replace(urlLikeRegex, match => ' '.repeat(match.length))
}

/**
 * Projects a text holding a JOIN at each inline tag onto the text the spell checker tokenizes:
 * URLs and email addresses blanked, which never cross a JOIN, then the JOINs dropped.
 *
 * NOTE: a word that a skip rule passes only once joined (`2<b>Recieve</b>`) is checked piece by
 * piece, so its JOINs become spaces instead, and a fix finds the piece that was flagged.
 *
 * @param {string} text The text, with a JOIN where each inline tag was.
 * @returns {{text: string, indices: Array<number>}} The projected text, and the index in `text` of
 *          each of its characters.
 */
export function projectJoinedText (text) {
	const blanked = neutralizeUrls(text)
	const splits  = new Set()
	const indices = []
	let projected = ''

	for (const match of blanked.matchAll(wordRegex)) {
		if (match[0].includes(JOIN) && shouldSkipWord(match[0].replace(edgePunctuationRegex, '').replace(joinRunRegex, ''))) {
			for (let index = match.index; index < match.index + match[0].length; index++) {
				splits.add(index)
			}
		}
	}

	for (let index = 0; index < blanked.length; index++) {
		if (JOIN !== blanked[index]) {
			projected += blanked[index]
			indices.push(index)
		} else if (splits.has(index)) {
			projected += ' '
			indices.push(index)
		}
	}

	return { text: projected, indices }
}