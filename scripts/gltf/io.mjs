/**
 * Shared glTF Transform setup for inspect.mjs and optimize.mjs.
 *
 * These scripts run on the SERVER only (Laravel starts them with its Process
 * facade). They are never part of the browser bundle.
 *
 * NodeIO reads and writes .glb files. Registering ALL_EXTENSIONS plus the
 * Meshopt and Draco codecs lets it read compressed files and write them.
 */
import { Logger, NodeIO } from '@gltf-transform/core';
import { ALL_EXTENSIONS } from '@gltf-transform/extensions';
import { MeshoptDecoder, MeshoptEncoder, MeshoptSimplifier } from 'meshoptimizer';
import draco3d from 'draco3dgltf';

export { MeshoptSimplifier };

export async function createIO() {
    await MeshoptDecoder.ready;
    await MeshoptEncoder.ready;
    await MeshoptSimplifier.ready;

    return new NodeIO()
        // Only real errors are logged (to stderr). glTF Transform's progress
        // notes would otherwise mix with the JSON result Laravel reads.
        .setLogger(new Logger(Logger.Verbosity.ERROR))
        .registerExtensions(ALL_EXTENSIONS)
        .registerDependencies({
            'draco3d.decoder': await draco3d.createDecoderModule(),
            'draco3d.encoder': await draco3d.createEncoderModule(),
            'meshopt.decoder': MeshoptDecoder,
            'meshopt.encoder': MeshoptEncoder,
        });
}

/** Reads "--name value" pairs from the command line. */
export function parseArguments(argv) {
    const options = {};
    for (let i = 0; i < argv.length; i += 2) {
        if (!argv[i].startsWith('--')) throw new Error(`Unexpected argument: ${argv[i]}`);
        options[argv[i].slice(2)] = argv[i + 1];
    }
    return options;
}

/** Triangle and vertex counts of every mesh primitive (unique geometry, not instances). */
export function countGeometry(document) {
    let triangles = 0;
    let vertices = 0;
    for (const mesh of document.getRoot().listMeshes()) {
        for (const primitive of mesh.listPrimitives()) {
            const position = primitive.getAttribute('POSITION');
            const count = primitive.getIndices()?.getCount() ?? position?.getCount() ?? 0;
            if (primitive.getMode() === 4) triangles += count / 3; // 4 = TRIANGLES
            vertices += position?.getCount() ?? 0;
        }
    }
    return { triangles: Math.round(triangles), vertices };
}

/** Prints the one JSON result line that Laravel reads. */
export function output(result) {
    process.stdout.write(JSON.stringify(result) + '\n');
}
