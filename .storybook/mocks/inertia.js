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

// A form as `useForm` gives one: the fields, `errors`, `processing` and `isDirty`, and a submit that shows in the
// Actions panel instead of sending (`onSuccess` runs, as if the server took it).
export function useForm(data = {}) {
    const defaults = JSON.parse(JSON.stringify(data));
    const form = reactive({
        ...data,
        errors: {},
        hasErrors: false,
        processing: false,
        wasSuccessful: false,
        recentlySuccessful: false,
        get isDirty() {
            return Object.keys(defaults).some((key) => JSON.stringify(form[key]) !== JSON.stringify(defaults[key]));
        },
        data: () => Object.fromEntries(Object.keys(defaults).map((key) => [key, form[key]])),
        transform: () => form,
        reset: (...keys) => {
            for (const key of keys.length ? keys : Object.keys(defaults)) form[key] = JSON.parse(JSON.stringify(defaults[key]));
            return form;
        },
        defaults: () => form,
        clearErrors: () => {
            form.errors = {};
            form.hasErrors = false;
            return form;
        },
        setError: (key, message) => {
            form.errors = typeof key === 'object' ? { ...key } : { ...form.errors, [key]: message };
            form.hasErrors = true;
            return form;
        },
    });
    const send = (method) => (url, options = {}) => {
        action(`form.${method}`)(url, form.data());
        options.onSuccess?.({});
        options.onFinish?.();
    };
    for (const method of ['get', 'post', 'put', 'patch', 'delete']) form[method] = send(method);
    form.submit = (method, url, options) => send(method)(url, options);

    return form;
}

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
