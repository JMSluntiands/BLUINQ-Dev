import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.jsx',
            refresh: true,
        }),
        react(),
    ],
    resolve: {
        // Prevent duplicate React/Inertia copies across chunks (breaks usePage context).
        dedupe: ['react', 'react-dom', '@inertiajs/react', '@inertiajs/core'],
    },
    build: {
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (
                        id.includes('node_modules/react/') ||
                        id.includes('node_modules/react-dom/') ||
                        id.includes('node_modules/scheduler/') ||
                        id.includes('node_modules/@inertiajs/')
                    ) {
                        return 'vendor-react';
                    }
                },
            },
        },
    },
    server: {
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
        hmr: {
            host: '127.0.0.1',
        },
        watch: {
            ignored: [
                '**/.tmp-debug/**',
                '**/.cursor-chrome-tmp/**',
                '**/storage/framework/**',
            ],
        },
    },
});
