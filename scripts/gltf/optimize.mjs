/**
 * Writes an optimised COPY of a .glb file. The input file is only read.
 *
 *   node scripts/gltf/optimize.mjs --input in.glb --output out.glb \
 *        --texture 2048 --geometry 75 --compression meshopt
 *
 *   --texture      largest allowed texture side in pixels (1024, 2048, 4096).
 *                  Only LARGER textures are resized (keeping their format and
 *                  aspect ratio); smaller ones are left byte-for-byte untouched.
 *   --geometry     percentage of triangles to keep (10–100). 100 = no simplification.
 *   --compression  none | meshopt | draco
 *
 * Steps, all from glTF Transform (+ sharp for textures):
 *   dedup + prune   remove duplicate and unused data (lossless; every
 *                   material and its name is kept)
 *   simplify        reduce triangles with meshoptimizer (only below 100 %)
 *   textures        downscale oversized textures with sharp
 *   compression     EXT_meshopt_compression or KHR_draco_mesh_compression
 *
 * Prints one JSON line with what was actually done. Laravel then validates
 * the output separately with inspect.mjs before anyone can preview it.
 */
import { readFile, writeFile, rename, stat } from 'node:fs/promises';
import sharp from 'sharp';
import { PropertyType } from '@gltf-transform/core';
import { dedup, prune, weld, simplify, meshopt, draco } from '@gltf-transform/functions';
import { createIO, parseArguments, countGeometry, output, MeshoptSimplifier } from './io.mjs';
import { MeshoptEncoder } from 'meshoptimizer';

// Re-encoding settings for resized textures: lossless where the format allows,
// otherwise very high quality, so resizing is the only visible change.
const ENCODERS = {
    'image/png': (image) => image.png({ compressionLevel: 9 }),
    'image/webp': (image) => image.webp({ quality: 95, alphaQuality: 100, effort: 5 }),
    'image/jpeg': (image) => image.jpeg({ quality: 92, mozjpeg: true }),
};

try {
    const options = parseArguments(process.argv.slice(2));
    const textureLimit = Number(options.texture);
    const geometryPercent = Number(options.geometry);
    const compression = options.compression;
    if (!options.input || !options.output || options.input === options.output) throw new Error('Separate --input and --output files are required.');
    if (!(textureLimit >= 256 && textureLimit <= 8192)) throw new Error('--texture must be between 256 and 8192.');
    if (!(geometryPercent >= 10 && geometryPercent <= 100)) throw new Error('--geometry must be between 10 and 100.');
    if (!['none', 'meshopt', 'draco'].includes(compression)) throw new Error('--compression must be none, meshopt or draco.');

    const started = Date.now();
    const io = await createIO();
    const document = await io.readBinary(new Uint8Array(await readFile(options.input)));
    const before = countGeometry(document);
    const steps = [];

    // 1. Lossless clean-up. Materials are deliberately NOT de-duplicated:
    //    application code (e.g. the Jesko experience) finds materials by name,
    //    and merging identical materials would drop some of those names.
    await document.transform(
        dedup({ propertyTypes: [PropertyType.ACCESSOR, PropertyType.MESH, PropertyType.TEXTURE] }),
        prune(),
    );
    steps.push('dedup (data, meshes, textures) + prune unused (lossless; materials kept)');

    // 2. Geometry simplification, only when asked for.
    if (geometryPercent < 100) {
        await document.transform(
            weld(),
            simplify({ simplifier: MeshoptSimplifier, ratio: geometryPercent / 100, error: 0.001 }),
        );
        steps.push(`simplify to ${geometryPercent}% (meshoptimizer, max error 0.1%)`);
    }

    // 3. Downscale only the textures that are larger than the limit.
    let texturesResized = 0;
    for (const texture of document.getRoot().listTextures()) {
        const size = texture.getSize();
        const encode = ENCODERS[texture.getMimeType()];
        if (!size || !encode || Math.max(...size) <= textureLimit) continue;

        const resized = await encode(sharp(texture.getImage()).resize(textureLimit, textureLimit, { fit: 'inside', withoutEnlargement: true })).toBuffer();
        texture.setImage(new Uint8Array(resized));
        texturesResized++;
    }
    steps.push(texturesResized ? `${texturesResized} texture(s) downscaled to max ${textureLimit}px` : `no texture larger than ${textureLimit}px`);

    // 4. Compression.
    if (compression === 'meshopt') {
        await document.transform(meshopt({ encoder: MeshoptEncoder, level: 'medium' }));
        steps.push('EXT_meshopt_compression (level medium)');
    } else if (compression === 'draco') {
        await document.transform(draco({ method: 'edgebreaker' }));
        steps.push('KHR_draco_mesh_compression (edgebreaker)');
    }

    // Write to a temporary name first, then rename: a crash never leaves a
    // half-written file under the final name.
    const after = countGeometry(document);
    const partial = options.output + '.partial';
    await writeFile(partial, await io.writeBinary(document));
    await rename(partial, options.output);

    output({
        ok: true,
        steps,
        texturesResized,
        trianglesBefore: before.triangles,
        trianglesAfter: after.triangles,
        sizeBefore: (await stat(options.input)).size,
        sizeAfter: (await stat(options.output)).size,
        durationMs: Date.now() - started,
    });
} catch (error) {
    output({ ok: false, error: String(error?.message ?? error) });
    process.exitCode = 1;
}
