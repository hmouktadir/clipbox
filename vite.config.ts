/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/main.tsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    server: {
        // Serveur de développement accessible uniquement depuis cette machine.
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
        watch: {
            ignored: ['**/storage/**', '**/vendor/**'],
        },
    },
    test: {
        environment: 'jsdom',
        setupFiles: ['resources/js/test/setup.ts'],
        include: ['resources/js/**/*.test.{ts,tsx}'],
        restoreMocks: true,
        css: false,
        // Avec un worker par cœur (13 ici) et peu de mémoire libre, Vitest échouait souvent au
        // démarrage (« failed to find the current suite » dans setup.ts). Limité à 4, c’est devenu
        // rare (2 échecs sur une vingtaine de lancements) : relancer npm test si cela arrive.
        maxWorkers: 4,
    },
});
