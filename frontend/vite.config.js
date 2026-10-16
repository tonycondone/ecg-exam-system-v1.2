/// <reference types="vitest" />
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'node:path';
export default defineConfig({
    plugins: [react()],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, './src'),
        },
    },
    server: {
        port: 3000,
        // Fail loudly instead of silently moving to 3001: the backend only
        // accepts sign-in sessions from :3000 (SANCTUM_STATEFUL_DOMAINS), so a
        // drifted port looks like "logged out immediately".
        strictPort: true,
        host: true,
        // Local dev: forward API calls to Laravel so the browser stays same-origin
        // (satisfies the CSP connect-src 'self' and keeps Sanctum cookies simple).
        proxy: {
            '/api': 'http://127.0.0.1:8000',
            '/sanctum': 'http://127.0.0.1:8000',
        },
    },
    preview: {
        port: 4173,
        host: true,
    },
    build: {
        target: 'ES2020',
        sourcemap: false,
        minify: 'esbuild',
        reportCompressedSize: true,
        chunkSizeWarningLimit: 1000,
        rollupOptions: {
            output: {
                manualChunks: {
                    'react-vendor': ['react', 'react-dom', 'react-router-dom'],
                    'query-vendor': ['@tanstack/react-query'],
                    'form-vendor': ['react-hook-form', '@hookform/resolvers', 'zod'],
                },
            },
        },
    },
    test: {
        globals: true,
        environment: 'jsdom',
        setupFiles: './src/test-setup.ts',
        css: true,
        coverage: {
            provider: 'v8',
            reporter: ['text', 'json', 'html'],
            include: ['src/**/*.{ts,tsx}'],
            exclude: ['src/**/*.d.ts', 'src/**/*.test.{ts,tsx}', 'src/test-setup.ts'],
        },
    },
});
