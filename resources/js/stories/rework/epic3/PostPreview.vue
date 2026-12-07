<script setup>
import { computed } from 'vue';

// The forum post as the forum draws it, from the BBCode the template makes (3.10). Only the tags the roll call
// template uses are drawn: [b], [i], [list] and [*]. Shared by the three variants: it is content, not a direction.
const props = defineProps({ code: { type: String, required: true } });

const inline = (text) =>
    text
        .split(/(\[b\].*?\[\/b\]|\[i\].*?\[\/i\])/)
        .filter(Boolean)
        .map((part) => (part.startsWith('[b]') ? { b: part.slice(3, -4) } : part.startsWith('[i]') ? { i: part.slice(3, -4) } : { t: part }));

const blocks = computed(() => {
    const out = [];
    let list = null;
    for (const line of props.code.split('\n')) {
        if (line === '[list]') list = [];
        else if (line === '[/list]') {
            out.push({ list });
            list = null;
        } else if (list) list.push(line.replace('[*]', ''));
        else if (line === '') out.push({ gap: true });
        else out.push({ line: inline(line) });
    }

    return out;
});
</script>

<template>
    <div class="text-[14px] leading-[21px]">
        <template v-for="(block, index) in blocks" :key="index">
            <div v-if="block.gap" class="h-2" />
            <ul v-else-if="block.list" class="mb-1 list-disc pl-6">
                <li v-for="item in block.list" :key="item">{{ item }}</li>
            </ul>
            <p v-else>
                <template v-for="(part, n) in block.line" :key="n"><strong v-if="part.b" class="font-semibold">{{ part.b }}</strong><em v-else-if="part.i">{{ part.i }}</em><template v-else>{{ part.t }}</template></template>
            </p>
        </template>
    </div>
</template>
