import { defineConfig } from 'vite';

// Builds resources/js/widget.ts into one self-contained script,
// resources/dist/widget.js, which is committed: the package works without Node.
export default defineConfig({
    build: {
        lib: {
            entry: 'resources/js/widget.ts',
            name: 'SupportCopilotWidget',
            formats: ['iife'],
            fileName: () => 'widget.js',
        },
        outDir: 'resources/dist',
        emptyOutDir: false,
        target: 'es2020',
        minify: true,
        sourcemap: false,
    },
});
