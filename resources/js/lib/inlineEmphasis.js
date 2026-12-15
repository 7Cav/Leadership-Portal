// A changelog entry's text is plain text with inline marks only: `**bold**`, `*italic*` or `_italic_`, used to name
// a feature ("Fixed a check where *Act as* meets the milpac page"), and backticks for code, such as a template code
// ("The `{{classes}}` template code"). Everything else stays text: the input is escaped first, so HTML, links and
// block Markdown never reach the page. Text inside backticks is shown as written, without emphasis.

const ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
const escapeHtml = (text) => text.replace(/[&<>"']/g, (char) => ESCAPES[char]);

const BOLD = /\*\*(?=\S)(.+?)(?<=\S)\*\*/g;
const STAR = /\*(?=[^\s*])(.+?)(?<=[^\s*])\*/g;
const UNDERSCORE = /(?<![\p{L}\p{N}_])_(?=\S)(.+?)(?<=\S)_(?![\p{L}\p{N}_])/gu;
// A run of backticks, the code, then the same run again: `x` or ``a ` b``. One space just inside both ends is
// dropped, as in Markdown, so `` `x` `` can show a backtick at the edge.
const CODE = /(`+)(?!`)(.+?)(?<!`)\1(?!`)/g;

const emphasis = (html) => html.replace(BOLD, '<strong>$1</strong>').replace(STAR, '<em>$1</em>').replace(UNDERSCORE, '<em>$1</em>');
const strip = (text) => text.replace(BOLD, '$1').replace(STAR, '$1').replace(UNDERSCORE, '$1');
const codeText = (code) => (code.length > 2 && code.startsWith(' ') && code.endsWith(' ') && code.trim() !== '' ? code.slice(1, -1) : code);

// The text cut at its code spans: `prose` turns the text between them, `code` the text inside each.
function mapSpans(text, prose, code) {
    const source = text ?? '';
    let out = '';
    let last = 0;
    for (const match of source.matchAll(CODE)) {
        out += prose(source.slice(last, match.index)) + code(codeText(match[2]));
        last = match.index + match[0].length;
    }
    return out + prose(source.slice(last));
}

/** The text as safe HTML with its emphasis as `<strong>` and `<em>` and its code as `<code>`. */
export function emphasisHtml(text) {
    return mapSpans(
        text,
        (part) => emphasis(escapeHtml(part)),
        (code) => `<code>${escapeHtml(code)}</code>`,
    );
}

/** The text without its emphasis and code markers, for places that show plain text. */
export function plainText(text) {
    return mapSpans(text, strip, (code) => code);
}
