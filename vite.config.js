import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            // themes.css va aparte y sin capa: los temas (ADR-019) ganan sobre las utilidades sin tocar app.css.
            input: ['resources/css/app.css', 'resources/css/themes.css', 'resources/js/app.js'],
            refresh: true,
            // Identidad IComez: Inter para lectura, Sora para títulos (se alojan en el propio sitio).
            fonts: [
                bunny('Inter', { weights: [400, 500, 600, 700] }),
                bunny('Sora', { weights: [500, 600, 700] }),
                // Solo para el estilo Black Friday (ADR-019): sin precarga, el navegador las baja únicamente si ese estilo las usa.
                bunny('Unbounded', { weights: [700, 900], preload: false }),
                bunny('Silkscreen', { weights: [400, 700], preload: false }),
                // Solo para el estilo Navidad (D-48): letra manuscrita y serif elegante, sin precarga.
                bunny('Great Vibes', { weights: [400], preload: false }),
                bunny('Cormorant Garamond', { weights: [500, 600, 700], styles: ['normal', 'italic'], preload: false }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
