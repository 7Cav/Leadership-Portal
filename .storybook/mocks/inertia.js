import { defineComponent, h, reactive } from 'vue';
import { action } from 'storybook/actions';

// Stands in for `@inertiajs/vue3` inside Storybook (aliased in .storybook/vite.config.js) and in the story render spec.
// There is no server behind a story, so the shared page is whatever the story sets, a link goes nowhere, and every
// router call shows in the Actions panel instead of making a visit.

const page = reactive({ component: 'Story', url: '/home', props: {} });

// Called before each story from `parameters.inertia` (preview.js): `{ url, props }`.
export function setPage({ url = '/home', props = {} } = {}) {
    page.url = url;
    page.props = props;
}

export const usePage = () => page;

export const Link = defineComponent({
    name: 'Link',
    inheritAttrs: false,
    props: {
        href: { type: String, default: '' },
        method: { type: String, default: 'get' },
        as: { type: String, default: 'a' },
        data: { type: Object, default: () => ({}) },
    },
    setup(props, { attrs, slots }) {
        return () =>
            h(
                props.as,
                {
                    ...attrs,
                    href: props.as === 'a' ? props.href : undefined,
                    onClick: (event) => {
                        event.preventDefault();
                        action('Link')(props.method, props.href, props.data);
                    },
                },
                slots.default?.(),
            );
    },
});

// <Head> sets the document title in the portal; a story has no title to set.
export const Head = defineComponent({ name: 'Head', render: () => null });

const visit = (name) => (...args) => action(`router.${name}`)(...args);

export const router = {
    visit: visit('visit'),
    get: visit('get'),
    post: visit('post'),
    put: visit('put'),
    patch: visit('patch'),
    delete: visit('delete'),
    reload: visit('reload'),
    // Listeners never fire, so the returned remover has nothing to remove.
    on: () => () => {},
};
