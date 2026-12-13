import { describe, expect, it } from 'vitest';
import { nextTick, ref } from 'vue';
import { mount } from '@vue/test-utils';
import MakeupSourceForm from '../MakeupSourceForm.vue';
import MakeupSourceLine from '../MakeupSourceLine.vue';
import { emptyBasis } from '@/lib/makeups';

// #661: the leader says what a make-up marked by hand was; what the section does not count is shown with the reason.
const CHOICES = {
    game: 'Squad',
    kinds: [
        { kind: 'sp', label: "Another section's practice", allowed: true, reason: null },
        { kind: 'operation', label: 'Operation', allowed: false, reason: "1/1/A/1-7's accountability options don't count operations as make-ups." },
        { kind: 'class', label: 'S7 class', allowed: true, reason: null },
    ],
    practices: [{ sectionId: 21, designation: '2/1/A/1-7' }],
    events: [{ id: 2, name: 'Basic Rifleman', start: '2026-11-16T01:00:00Z', url: null, kind: 'class' }],
};

function form(basis = emptyBasis()) {
    const model = ref(basis);
    const wrapper = mount(MakeupSourceForm, { props: { choices: CHOICES, name: 'Smith.J', modelValue: model.value, 'onUpdate:modelValue': (v) => (model.value = v) } });

    return { wrapper, model };
}

describe('MakeupSourceForm', () => {
    it('greys out a kind the section does not count, with the reason', () => {
        const { wrapper } = form();
        const refused = wrapper.get('[data-kind="operation"]');

        expect(refused.get('input').attributes('disabled')).toBeDefined();
        expect(refused.get('[data-testid="makeup-kind-refused"]').text()).toBe("1/1/A/1-7's accountability options don't count operations as make-ups.");
        expect(wrapper.get('[data-kind="sp"] input').attributes('disabled')).toBeUndefined();
    });

    it('asks how a class was confirmed, and the graduation post link', async () => {
        const { wrapper, model } = form();
        await wrapper.get('[data-kind="class"] input').setValue(true);
        await nextTick();

        expect(model.value.kind).toBe('class');
        expect(wrapper.find('[data-event="2"]').text()).toContain('Basic Rifleman');
        const confirm = wrapper.get('[data-testid="makeup-class-confirm"]');
        await confirm.findAll('input')[1].setValue(true);

        expect(model.value.confirmed).toBe('graduation_post');
        expect(wrapper.find('[data-testid="makeup-link"]').exists()).toBe(true);
    });

    it('lists the sections whose practice counts', async () => {
        const { wrapper } = form(emptyBasis('sp'));

        expect(wrapper.get('[data-testid="makeup-section"]').findAll('option').map((o) => o.text())).toEqual(['Pick the section', '2/1/A/1-7']);
    });
});

describe('MakeupSourceLine', () => {
    it('names the make-up and says when the game servers did not show it', () => {
        const wrapper = mount(MakeupSourceLine, {
            props: { source: { kind: 'sp', label: 'Practice at 2/1/A/1-7', url: null, confirmed: null, link: null, evidence: 'not_seen' } },
        });

        expect(wrapper.get('[data-testid="makeup-source-label"]').text()).toBe('Make-up: Practice at 2/1/A/1-7');
        expect(wrapper.get('[data-evidence]').attributes('data-evidence')).toBe('not_seen');
        expect(wrapper.text()).toContain('Not seen on the game server');
    });

    it('says how a class was confirmed, linking the graduation post', () => {
        const wrapper = mount(MakeupSourceLine, {
            props: { source: { kind: 'class', label: 'S7 class: Basic Rifleman', url: null, confirmed: 'graduation_post', link: 'https://7cav.us/threads/1/', evidence: null } },
        });

        expect(wrapper.get('[data-testid="makeup-source-confirmed"]').attributes('href')).toBe('https://7cav.us/threads/1/');
    });
});
