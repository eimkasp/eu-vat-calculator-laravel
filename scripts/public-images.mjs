// Puts the images the site serves into public/images: a copy of resources/images, and the social preview image drawn
// from its SVG. Files that are already right are left alone, so a build can run beside the tests that read them.
import { cpSync, existsSync, mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const source = resolve('resources/images');
const destination = resolve('public/images');
const holds = (path, contents) => existsSync(path) && readFileSync(path).equals(contents);

export function copyImages() {
    if (existsSync(source)) {
        cpSync(source, destination, {
            recursive: true,
            filter: (from, to) => statSync(from).isDirectory() || !holds(to, readFileSync(from)),
        });
    }
}

export async function drawSocialImage() {
    try {
        const sharp = (await import('sharp')).default;
        const png = await sharp(readFileSync(resolve(source, 'og-default.svg'))).png({ compressionLevel: 6 }).toBuffer();
        const path = resolve(destination, 'og-default.png');

        if (!holds(path, png)) {
            mkdirSync(destination, { recursive: true });
            writeFileSync(path, png);
        }
    } catch (error) {
        console.warn('  ⚠ OG image generation skipped:', error.message);
    }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    copyImages();
    await drawSocialImage();
}
