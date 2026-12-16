<script>
import { computed, defineComponent, h } from 'vue';
import { NO_NICKNAME } from '@/lib/bbcode';
import { parseBbcode } from '@/lib/bbcodeRender';
import { splitEmoji } from '@/lib/forumEmoji';
import { INSIGNIA_BOX, insigniaPlacement, insigniaWidth } from '@/lib/rankInsignia';

// A BBCode post drawn as the forum shows it (rollcall review step, Settings > Templates). `lib/bbcodeRender.js` reads the
// BBCode into a tree and this turns the tree into elements with `h()`: every piece of text is a text node and every
// attribute is one the parser checked, so nothing in a template or a trooper's name can become markup. The classes
// live here, not in the parser, so Tailwind finds them.

const CLASSES = {
    b: 'font-semibold',
    i: 'italic',
    u: 'underline underline-offset-2',
    s: 'line-through',
    url: 'text-info underline underline-offset-2 hover:opacity-80',
    quote: 'my-2 rounded-md border border-border bg-muted/50 px-3.5 py-2.5',
    list: 'my-1.5 pl-6',
    li: 'my-0.5',
    table: 'w-full border-collapse text-compact',
    th: 'border border-border bg-muted/70 px-3 py-2 text-left align-middle font-semibold',
    td: 'border border-border px-3 py-2 align-middle',
    hr: 'my-3 border-border',
};

const LIST_STYLE = { ul: 'list-disc', 1: 'list-decimal', a: 'list-[lower-alpha]', A: 'list-[upper-alpha]', i: 'list-[lower-roman]', I: 'list-[upper-roman]' };

// An empty `{{nickname}}` reaches a preview as NO_NICKNAME (`previewContext` in `lib/bbcode.js`) and is drawn as a red note
// that links to where the nickname is set. The copied post prints nothing there.
function text(value, nicknameHref) {
    if (!value.includes(NO_NICKNAME)) return emoji(value);

    return value.split(NO_NICKNAME).flatMap((piece, index) => {
        if (index === 0) return emoji(piece);
        const note = nicknameHref
            ? h('a', { href: nicknameHref, class: 'font-semibold text-destructive underline underline-offset-2', 'data-no-nickname': '' }, 'Note: no nickname found')
            : h('span', { class: 'font-semibold text-destructive', 'data-no-nickname': '' }, 'Note: no nickname found');

        return [note, ...emoji(piece)];
    });
}

// The forum shows a smilie's text and a known `:shortname:` as the emoji (`lib/forumEmoji.js`, #1121): a standard one as
// its character, named for a screen reader, a custom smilie as its image, copied into the portal.
function emoji(value) {
    return splitEmoji(value).map((piece) => {
        if (typeof piece === 'string') return piece;
        if (piece.image) {
            return h('img', {
                src: piece.image,
                srcset: piece.image2x ? `${piece.image2x} 2x` : undefined,
                alt: piece.code,
                title: piece.name,
                class: 'inline-block h-5 w-auto align-text-bottom',
                'data-emoji': '',
            });
        }

        return h('span', { role: 'img', 'aria-label': piece.name, title: piece.name, 'data-emoji': '' }, piece.char);
    });
}

function draw(nodes, inCell, nicknameHref) {
    return nodes.flatMap((node) => {
        if (node.type === 'text') return text(node.text, nicknameHref);
        if (node.type === 'br') return h('br');
        if (node.type === 'quote-by') return h('p', { class: 'mb-1 text-caption font-semibold text-muted-foreground' }, node.text);

        if (node.kind === 'img') {
            // A known rank insignia is drawn in a fixed square at the same visual weight as every other rank, centred on
            // the insignia rather than on its file's padding (`lib/rankInsignia.js`). So is one given the width the template's
            // `{{rank_icon_width}}` prints for it: the forum shows it at about that size, and the square centres it better.
            // Given any other size, the forum shows the image at that size, and so does the preview.
            const { width, height } = node.style;
            const sized = width !== undefined || height !== undefined;
            const place = insigniaPlacement(node.attrs.src);
            if (place && (!sized || (width === `${insigniaWidth(node.attrs.src)}px` && (height ?? 'auto') === 'auto'))) {
                // `align-middle` centres the square on the line box, which sits a little below the middle of the capitals
                // beside it; lifting it 1.5px lines the insignia up with the name's capitals.
                return h('span', { class: 'relative -top-[1.5px] inline-block shrink-0 overflow-hidden align-middle', style: { width: `${INSIGNIA_BOX}px`, height: `${INSIGNIA_BOX}px` }, 'data-rank-insignia': '' }, [
                    h('img', {
                        ...node.attrs,
                        class: 'absolute max-w-none',
                        style: { width: `${place.width}px`, height: `${place.height}px`, left: `${place.left}px`, top: `${place.top}px` },
                    }),
                ]);
            }

            if (sized) {
                // Exactly the size written, a side left `auto` (or not given) unset so it follows the other. With its height
                // free it may also shrink to fit the post, keeping its proportions; with a fixed height it may not, or it
                // would be squashed.
                const style = Object.fromEntries(Object.entries({ width, height }).filter(([, side]) => side !== undefined && side !== 'auto'));
                const fit = style.height === undefined ? ' max-w-full' : ' max-w-none';

                return h('img', { ...node.attrs, class: `inline-block align-middle${fit}`, style, 'data-sized-image': '' });
            }

            // Any other image keeps its proportions; in a cell it stays row-sized, elsewhere it may be larger.
            const size = inCell ? 'max-h-10' : 'max-h-64';

            return h('img', { ...node.attrs, class: `inline-block max-w-full align-middle ${size}` });
        }

        let extra = '';
        if (node.kind === 'list') extra = LIST_STYLE[node.attrs.type ?? 'ul'] ?? 'list-disc';

        const element = h(
            node.tag,
            { ...node.attrs, style: node.style, class: [CLASSES[node.kind], extra] },
            node.kind === 'hr' ? undefined : draw(node.children, inCell || node.kind === 'td' || node.kind === 'th', nicknameHref),
        );

        // A wide table scrolls inside the post instead of pushing the page sideways.
        return node.kind === 'table' ? h('div', { class: 'my-2 overflow-x-auto' }, [element]) : element;
    });
}

export default defineComponent({
    name: 'BbcodePreview',
    props: {
        source: { type: String, required: true },
        // Where an empty nickname is set, for the red note that stands in for it; without one the note is not a link.
        nicknameHref: { type: String, default: null },
    },
    setup(props) {
        const tree = computed(() => parseBbcode(props.source));

        return () => h('div', { class: 'text-body leading-relaxed break-words text-foreground', 'data-bbcode-preview': '' }, draw(tree.value, false, props.nicknameHref));
    },
});
</script>
