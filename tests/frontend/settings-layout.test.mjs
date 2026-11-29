import { createInertiaApp } from '@inertiajs/react';
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToString } from 'react-dom/server';
import { createServer } from 'vite';

let vite;
let SettingsLayout;

before(async () => {
    vite = await createServer({
        configFile: false,
        root: fileURLToPath(new URL('../../', import.meta.url)),
        resolve: { alias: { '@': fileURLToPath(new URL('../../resources/js', import.meta.url)) } },
        server: { middlewareMode: true, hmr: false, watch: null },
        esbuild: { jsx: 'automatic' },
    });
    SettingsLayout = (await vite.ssrLoadModule('/resources/js/layouts/settings/layout.tsx')).default;
});

after(async () => {
    await vite?.close();
});

for (const [url, currentLink] of [
    ['/settings/profile', '/settings/profile'],
    ['/settings/password', '/settings/password'],
    ['/settings/appearance', '/settings/appearance'],
    ['/settings/profile?from=dashboard#name', '/settings/profile'],
]) {
    test(`server-renders settings content and current navigation for ${url}`, async () => {
        const result = await createInertiaApp({
            page: { component: 'settings-test', props: { errors: {} }, url, version: null },
            render: renderToString,
            resolve: () => () => createElement(SettingsLayout, null, createElement('p', null, 'Account content')),
            setup: ({ App, props }) => createElement(App, props),
        });

        assert.match(result.body, /Manage your profile and account settings/);
        assert.match(result.body, /<p>Account content<\/p>/);

        const selectedLinks = [...result.body.matchAll(/<a\b[^>]*aria-current="page"[^>]*>/g)];
        assert.equal(selectedLinks.length, 1);
        assert.equal(selectedLinks[0][0].match(/href="([^"]+)"/)[1], currentLink);
        assert.match(selectedLinks[0][0], /class="[^"]*\bbg-muted\b/);
    });
}
