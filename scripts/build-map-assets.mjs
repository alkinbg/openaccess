import { copyFile, cp, mkdir, readFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';

const root = new URL('../', import.meta.url);
const source = new URL('node_modules/leaflet/', root);
const target = new URL('public/vendor/leaflet/', root);
const assets = {
    'leaflet.js': '20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=',
    'leaflet.css': 'p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=',
};
for (const [file, digest] of Object.entries(assets)) {
    const bytes = await readFile(new URL('dist/' + file, source));
    if (createHash('sha256').update(bytes).digest('base64') !== digest) {
        throw new Error('Unexpected Leaflet release bytes: ' + file);
    }
}
await mkdir(target, { recursive: true });
for (const file of Object.keys(assets)) {
    await copyFile(new URL('dist/' + file, source), new URL(file, target));
}
await cp(new URL('dist/images/', source), new URL('images/', target), { recursive: true });
await copyFile(new URL('LICENSE', source), new URL('LICENSE.txt', target));
