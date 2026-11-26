/**
 * Inspects and validates one .glb file and prints a JSON report.
 *
 *   node scripts/gltf/inspect.mjs --file C:\path\model.glb
 *
 * Two independent checks:
 *   1. The official Khronos glTF validator (gltf-validator) checks the file
 *      against the glTF 2.0 specification: errors, warnings, external files.
 *   2. glTF Transform actually PARSES the file (decoding Meshopt/Draco), and
 *      we count scenes, nodes, meshes, triangles, materials and textures.
 *
 * Laravel (App\Services\Models\ModelInspector) decides from this report
 * whether the model is valid; it never relies on the exit code alone.
 */
import { readFile } from 'node:fs/promises';
import validator from 'gltf-validator';
import { inspect } from '@gltf-transform/functions';
import { createIO, parseArguments, countGeometry, output } from './io.mjs';

const SEVERITY = ['error', 'warning', 'info', 'hint'];

try {
    const { file } = parseArguments(process.argv.slice(2));
    const bytes = await readFile(file);
    const started = Date.now();

    // 1. Specification check. External files are reported, never loaded.
    const externalResources = [];
    const report = await validator.validateBytes(new Uint8Array(bytes), {
        maxIssues: 200,
        externalResourceFunction: (uri) => {
            externalResources.push(uri);
            return Promise.reject(new Error('External resources are not allowed: ' + uri));
        },
    });
    const messages = report.issues.messages
        .filter((message) => message.severity <= 1) // errors and warnings
        .slice(0, 25)
        .map((message) => ({ severity: SEVERITY[message.severity], code: message.code, message: message.message, pointer: message.pointer ?? null }));

    // 2. Parse the file and measure it.
    let parsed = null;
    let parseError = null;
    try {
        const io = await createIO();
        const document = await io.readBinary(new Uint8Array(bytes));
        const root = document.getRoot();
        const textures = inspect(document).textures.properties;
        const sizes = textures.map((texture) => (texture.resolution ?? '').split('x').map(Number)).filter(([w, h]) => w > 0 && h > 0);

        parsed = {
            gltfVersion: root.getAsset().version ?? null,
            scenes: root.listScenes().length,
            nodes: root.listNodes().length,
            meshes: root.listMeshes().length,
            primitives: root.listMeshes().reduce((sum, mesh) => sum + mesh.listPrimitives().length, 0),
            materials: root.listMaterials().length,
            textures: textures.length,
            maxTextureSize: sizes.length ? Math.max(...sizes.flat()) : 0,
            textureMimeTypes: [...new Set(textures.map((texture) => texture.mimeType).filter(Boolean))],
            ...countGeometry(document),
            extensionsUsed: root.listExtensionsUsed().map((extension) => extension.extensionName),
            extensionsRequired: root.listExtensionsRequired().map((extension) => extension.extensionName),
        };
    } catch (error) {
        parseError = String(error?.message ?? error);
    }

    output({
        ok: true,
        sizeBytes: bytes.length,
        validatorVersion: report.validatorVersion ?? null,
        validator: {
            errors: report.issues.numErrors,
            warnings: report.issues.numWarnings,
            infos: report.issues.numInfos,
            messages,
        },
        externalResources,
        parsed,
        parseError,
        durationMs: Date.now() - started,
    });
} catch (error) {
    output({ ok: false, error: String(error?.message ?? error) });
    process.exitCode = 1;
}
