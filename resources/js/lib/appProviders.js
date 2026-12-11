import { h } from 'vue';
import { ConfigProvider } from 'reka-ui';

/*
 | Wraps the app (and each Storybook story) in reka-ui's ConfigProvider.
 |
 | A modal dropdown, dialog, sheet or popover locks page scroll while it is open. By default reka-ui then pads
 | <body> by the scrollbar's width to make up for the scrollbar going away. app.css already keeps that room on every
 | page (`scrollbar-gutter: stable` on <html>), so the padding counted it twice and the whole page jumped left by a
 | scrollbar's width. `scrollBody: false` keeps the lock but drops the padding.
 */
export const appConfig = { scrollBody: false };

export function withAppProviders(render) {
    return h(ConfigProvider, appConfig, { default: render });
}
