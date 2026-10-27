// From vitest/config: Vite's settings plus the `test` section (Vitest 4+ no
// longer adds `test` to Vite's own config type).
import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
var __dirname = path.dirname(fileURLToPath(import.meta.url));
var securityHeaders = {
    'Content-Security-Policy': "default-src 'self'; script-src 'self' 'sha256-Z2/iFzh9VMlVkEOar1f/oSHWwQk3ve1qk/C2WdsC4Xk='; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data: https://cdn.jsdelivr.net; connect-src 'self' https:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
    'X-Content-Type-Options': 'nosniff',
    'X-Frame-Options': 'DENY',
    'Referrer-Policy': 'strict-origin-when-cross-origin',
    'Permissions-Policy': 'camera=(), microphone=(), geolocation=(), payment=(), interest-cohort=()',
};
export default defineConfig({
    plugins: [react()],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, './src'),
        },
    },
    server: {
        port: 3000,
        headers: securityHeaders,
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
        headers: securityHeaders,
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
