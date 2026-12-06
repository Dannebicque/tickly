/*
 * Build des assets de Tickly : Vite + Symfony Reprise.
 * - `npm run dev`   : serveur Vite avec rechargement à chaud (HMR) ;
 * - `npm run build` : fichiers versionnés dans public/build + entrypoints.json lu par Twig.
 */
import Symfony from '@symfony/reprise/vite';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

export default defineConfig({
    input: {
        app: './assets/app.js',
    },
    plugins: [
        vue(),
        Symfony({
            stimulus: 'assets/controllers.json',
            // En Docker, le navigateur joint le serveur Vite par le port publié sur l'hôte
            devServerOrigin: process.env.VITE_DEV_SERVER_ORIGIN || undefined,
        }),
    ],
    server: {
        host: process.env.VITE_HOST || 'localhost',
        port: 5173,
        strictPort: true,
        cors: true,
    },
});
