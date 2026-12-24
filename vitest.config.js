// cspell:ignore vitest Vitest vitejs jsdom
import vue from '@vitejs/plugin-vue';
import { configDefaults, defineConfig } from 'vitest/config';
import statamicStubs from './resources/js/testing/statamic-stubs-plugin.js';

// Two projects: the repository's own Node scripts (the guards in `scripts/`), and the add-on's
// Control Panel code under the shared Statamic harness (the `testing-statamic-cp-components`
// skill). The components use `vue()` from `@vitejs/plugin-vue`, not the `statamic()` plugin,
// which rewrites `vue` to `window.Vue`, a global only the Control Panel has. The add-on's PHP
// tests run under Pest, not here.
const exclude = [...configDefaults.exclude, '.claude/worktrees/**'];

export default defineConfig({
    test: {
        projects: [
            {
                test: {
                    name: 'scripts',
                    // `.claude/worktrees/` holds full checkouts of other branches, each carrying its
                    // own copy of every test file; without the exclude the primary collects them all.
                    include: ['scripts/**/*.test.mjs'],
                    exclude,
                    environment: 'node',
                },
            },
            {
                plugins: [vue(), statamicStubs({ sources: ['resources/js'] })],
                test: {
                    name: 'cp',
                    include: ['resources/js/**/*.test.js'],
                    exclude,
                    environment: 'jsdom',
                    setupFiles: ['resources/js/testing/statamic-harness.js'],
                },
            },
        ],
    },
});
