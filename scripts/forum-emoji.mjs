#!/usr/bin/env node
// Writes resources/js/lib/forumEmoji.json, the emoji the forum (XenForo on 7cav.us) takes, for the template editor's
// emoji picker and the preview (#1121). The list changes rarely, so it is generated once and committed rather than
// fetched: the forum's own emoji menu needs a forum session.
//
//   node scripts/forum-emoji.mjs <smilies.html> <Emoji.php> <phrases.xml>
//
// - smilies.html  the forum's public smilies page, saved: https://7cav.us/help/smilies/ (every smilie, its title, its
//                 texts and its image). Run again when the forum adds a smilie; a custom smilie's image is copied by
//                 hand into public/assets/smilies/ under the same file name.
// - Emoji.php     src/XF/Data/Emoji.php from the forum's XenForo release (2.3.7, Twemoji 14.0.2)
// - phrases.xml   src/addons/XF/_data/phrases.xml from the same release, for the emoji's English names
//
// The standard emoji are filtered as XenForo's own menu filters them (`XF\Data\Emoji::getEmojiListForDisplay`): no
// skin-tone variants, and no gender-neutral entry that only repeats its gendered ones. A shortname that is also a smilie
// text is the smilie on the forum (`:cool:` is 😎, not 🆒), so it is listed once, among the smilies.

import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const [smiliesPath, emojiPath, phrasesPath] = process.argv.slice(2);
if (!phrasesPath) {
    console.error('Usage: node scripts/forum-emoji.mjs <smilies.html> <Emoji.php> <phrases.xml>');
    process.exit(1);
}

const CATEGORIES = ['people', 'nature', 'food', 'activity', 'travel', 'objects', 'symbols', 'flags'];
const TWEMOJI = /twemoji@[\d.]+\/assets\/72x72\/([0-9a-f-]+)\.png/;

const decode = (value) =>
    value
        .replace(/&quot;/g, '"')
        .replace(/&#0?39;/g, "'")
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&amp;/g, '&');

// The smilies: one table row each, with its image, its title and every text that writes it.
function smilies(html) {
    const rows = html.split('<tr class="dataList-row dataList-row--noHover">').slice(1);

    return rows.map((row) => {
        const src = decode(row.match(/<img src="([^"]+)"/)[1]);
        const srcset = row.match(/srcset="[^"]*?,\s*([^"\s]+)\s+2x"/);
        const name = decode(row.match(/<div class="dataList-mainRow">([^<]*)<\/div>/)[1].trim());
        const texts = [...row.matchAll(/<span class="smilieText">([^<]*)<\/span>/g)].map((match) => decode(match[1]));
        const twemoji = src.match(TWEMOJI);
        const smilie = { code: texts[0], name, texts };
        if (twemoji) {
            smilie.char = String.fromCodePoint(...twemoji[1].split('-').map((hex) => parseInt(hex, 16)));
        } else {
            smilie.image = `/assets/smilies/${src.split('/').at(-1)}`;
            if (srcset) smilie.image2x = `/assets/smilies/${srcset[1].split('/').at(-1)}`;
        }

        return smilie;
    });
}

function phrases(xml) {
    const names = {};
    for (const match of xml.matchAll(/<phrase title="(emoji(?:_category)?\.[^"]+)"[^>]*><!\[CDATA\[([\s\S]*?)\]\]><\/phrase>/g)) names[match[1]] = match[2];

    return names;
}

const list = (value) => [...value.matchAll(/'([^']*)'/g)].map((match) => match[1]);

// Each entry of `getDetailedEmojiList()`: one `'key' => [ ... ],` block, a field to a line.
function standard(php, names, taken) {
    const entries = php.split(/\n\t\t\t'[0-9a-f-]+' => \[\n/).slice(1);
    const categories = Object.fromEntries(CATEGORIES.map((key) => [key, { key, title: names[`emoji_category.${key}`], emoji: [] }]));
    const alternates = {};

    for (const entry of entries) {
        const field = (name) => entry.match(new RegExp(`\\t'${name}' => (.*),\\n`))?.[1] ?? '';
        if (field('diversity') !== "''") continue;
        if (list(field('gender')).length === 0 && list(field('gender_children')).length > 0) continue;

        const shortname = list(field('shortname'))[0];
        const char = list(field('unicode'))[0];
        const name = names[`emoji.${field('name').match(/emoji\.([^']+)/)[1]}`];
        const category = list(field('category'))[0];
        for (const alternate of list(field('shortname_alternates'))) if (!taken.has(alternate)) alternates[alternate] = char;
        if (taken.has(shortname) || !categories[category]) continue;
        categories[category].emoji.push([shortname, name, char]);
    }

    return { categories: CATEGORIES.map((key) => categories[key]), alternates };
}

const forumSmilies = smilies(readFileSync(smiliesPath, 'utf8'));
const taken = new Set(forumSmilies.flatMap((smilie) => smilie.texts));
const { categories, alternates } = standard(readFileSync(emojiPath, 'utf8'), phrases(readFileSync(phrasesPath, 'utf8')), taken);

const out = join(process.cwd(), 'resources/js/lib/forumEmoji.json');
writeFileSync(out, `${JSON.stringify({ smilies: forumSmilies, categories, alternates })}\n`);
console.log(`${forumSmilies.length} smilies, ${categories.reduce((sum, category) => sum + category.emoji.length, 0)} emoji, ${Object.keys(alternates).length} alternate shortnames → ${out}`);
