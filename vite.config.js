import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { copyImages, drawSocialImage } from './scripts/public-images.mjs';

/**
 * Publishes the static images (flags, backgrounds, badges, the social preview image) with every production build, so
 * they never drift from their sources.
 */
function publicImagesPlugin() {
    return {
        name: 'public-images',
        apply: 'build',
        async closeBundle() {
            copyImages();
            await drawSocialImage();
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
        publicImagesPlugin(),
    ],
});
