import assert from 'node:assert/strict';
import { test } from 'node:test';

let moduleId = 0;

const loadAppearanceStore = () => import(`../../resources/js/lib/appearance.ts?test=${moduleId++}`);

function setBrowserGlobal(context, name, value) {
    const previous = Object.getOwnPropertyDescriptor(globalThis, name);

    Object.defineProperty(globalThis, name, { configurable: true, value });
    context.after(() => {
        if (previous) {
            Object.defineProperty(globalThis, name, previous);
        } else {
            delete globalThis[name];
        }
    });
}

function mockBrowser(context, { savedAppearance = null, prefersDark = false } = {}) {
    const values = new Map(savedAppearance === null ? [] : [['appearance', savedAppearance]]);
    const classes = new Set();
    const systemListeners = new Set();
    const mediaQuery = {
        matches: prefersDark,
        addEventListener(event, listener) {
            assert.equal(event, 'change');
            systemListeners.add(listener);
        },
        removeEventListener(event, listener) {
            assert.equal(event, 'change');
            systemListeners.delete(listener);
        },
    };
    const localStorage = {
        getItem: (key) => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, value),
    };
    const document = {
        cookie: '',
        documentElement: {
            classList: {
                toggle(name, enabled) {
                    if (enabled) {
                        classes.add(name);
                    } else {
                        classes.delete(name);
                    }
                },
            },
        },
    };

    setBrowserGlobal(context, 'window', {
        localStorage,
        matchMedia(query) {
            assert.equal(query, '(prefers-color-scheme: dark)');
            return mediaQuery;
        },
    });
    setBrowserGlobal(context, 'document', document);

    return {
        localStorage,
        document,
        isDark: () => classes.has('dark'),
        changeSystemTheme(dark) {
            mediaQuery.matches = dark;
            systemListeners.forEach((listener) => listener());
        },
    };
}

test('is safe to initialize without browser globals and uses the system server snapshot', async (context) => {
    setBrowserGlobal(context, 'window', undefined);
    setBrowserGlobal(context, 'document', undefined);
    const store = await loadAppearanceStore();

    assert.doesNotThrow(() => store.initializeTheme());
    assert.equal(store.getAppearance(), 'system');
    assert.equal(store.getServerAppearance(), 'system');
    assert.doesNotThrow(() => store.updateAppearance('dark'));
    assert.equal(store.getAppearance(), 'system');
});

test('applies the system theme when there is no saved selection', async (context) => {
    const browser = mockBrowser(context, { prefersDark: true });
    const store = await loadAppearanceStore();

    store.initializeTheme();

    assert.equal(store.getAppearance(), 'system');
    assert.equal(browser.isDark(), true);
    assert.equal(browser.localStorage.getItem('appearance'), 'system');
    assert.equal(browser.document.cookie, 'appearance=system;path=/;max-age=31536000;SameSite=Lax');
});

test('notifies both mounted subscribers when either menu changes the selection', async (context) => {
    const browser = mockBrowser(context);
    const store = await loadAppearanceStore();
    store.initializeTheme();
    const firstMenu = [];
    const secondMenu = [];
    const unsubscribeFirst = store.subscribeToAppearance(() => firstMenu.push(store.getAppearance()));
    const unsubscribeSecond = store.subscribeToAppearance(() => secondMenu.push(store.getAppearance()));
    context.after(unsubscribeFirst);
    context.after(unsubscribeSecond);

    store.updateAppearance('dark');
    store.updateAppearance('light');

    assert.deepEqual(firstMenu, ['dark', 'light']);
    assert.deepEqual(secondMenu, ['dark', 'light']);
    assert.equal(browser.isDark(), false);
});

test('removing one subscriber preserves the other subscriber and system theme updates', async (context) => {
    const browser = mockBrowser(context);
    const store = await loadAppearanceStore();
    store.initializeTheme();
    const removedMenu = [];
    const mountedMenu = [];
    const unsubscribeRemoved = store.subscribeToAppearance(() => removedMenu.push(store.getAppearance()));
    const unsubscribeMounted = store.subscribeToAppearance(() => mountedMenu.push(store.getAppearance()));
    context.after(unsubscribeMounted);
    unsubscribeRemoved();

    store.updateAppearance('dark');
    store.updateAppearance('system');
    browser.changeSystemTheme(true);

    assert.deepEqual(removedMenu, []);
    assert.deepEqual(mountedMenu, ['dark', 'system']);
    assert.equal(browser.isDark(), true);
    browser.changeSystemTheme(false);
    assert.equal(browser.isDark(), false);
});

test('the application keeps following the system when no menu is mounted', async (context) => {
    const browser = mockBrowser(context);
    const store = await loadAppearanceStore();
    store.initializeTheme();
    const unsubscribe = store.subscribeToAppearance(() => {});
    unsubscribe();

    browser.changeSystemTheme(true);
    assert.equal(browser.isDark(), true);
    browser.changeSystemTheme(false);
    assert.equal(browser.isDark(), false);
});

test('an explicit selection overrides later system theme changes', async (context) => {
    const browser = mockBrowser(context, { prefersDark: true });
    const store = await loadAppearanceStore();
    store.initializeTheme();
    store.updateAppearance('light');
    browser.changeSystemTheme(false);
    browser.changeSystemTheme(true);
    assert.equal(browser.isDark(), false);

    store.updateAppearance('dark');
    browser.changeSystemTheme(false);
    assert.equal(browser.isDark(), true);
});

test('persists the selection for a new application instance while keeping the server snapshot stable', async (context) => {
    const browser = mockBrowser(context);
    const store = await loadAppearanceStore();
    store.initializeTheme();
    store.updateAppearance('dark');

    assert.equal(browser.localStorage.getItem('appearance'), 'dark');
    assert.equal(browser.document.cookie, 'appearance=dark;path=/;max-age=31536000;SameSite=Lax');

    const reloadedStore = await loadAppearanceStore();
    reloadedStore.initializeTheme();

    assert.equal(reloadedStore.getAppearance(), 'dark');
    assert.equal(reloadedStore.getServerAppearance(), 'system');
    assert.equal(browser.isDark(), true);
});
