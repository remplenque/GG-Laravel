/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig, loadEnv } from 'vite';

// En desarrollo, /api se manda al Laravel local (php artisan serve, puerto
// 8000): la app y la API quedan en el mismo origen y no hace falta CORS. En
// producción la URL de la API va en VITE_API_URL (ver .env.example).
export default defineConfig(({ mode }) => ({
    plugins: [react(), tailwindcss()],
    server: {
        port: 5173,
        proxy: {
            '/api': loadEnv(mode, '.', '').API_LOCAL || 'http://localhost:8000',
        },
    },
    test: {
        environment: 'jsdom',
        globals: true,
        setupFiles: ['./src/pruebas/preparar.ts'],
    },
}));
