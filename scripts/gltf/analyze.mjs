/**
 * Measures one .glb file and prints a JSON report. The file is only READ.
 *
 *   node scripts/gltf/analyze.mjs --file C:\path\model.glb
 *
 * Report only: nothing is changed, scaled, positioned or saved. The numbers
 * are in the file's own units. The report deliberately says nothing about
 * real-world units or which way the vehicle faces: neither can be known from
 * geometry (a longest axis does not show which end is the front).
 *
 * What is measured is what Three.js' GLTFLoader displays:
 *   - the default scene (scene 0 if the file names none), with every node's
 *     world transform;
 *   - every vertex a primitive really draws (vertex-exact, not transformed
 *     boxes), at the default morph weights, in the skeleton's rest pose and
 *     for every GPU instance. Animations are not played.
 *
 * NOT the same as the website's placement: centreOnGround() (model-loader.js)
 * uses Three.js' default Box3.setFromObject(), which transforms the box of each
 * whole mesh instead of every drawn vertex. Known differences:
 *   - a mesh rotated other than by quarter turns can get a larger box there;
 *   - that box includes vertices that are never drawn;
 *   - for morph targets it allows for the largest possible displacement;
 *   - it starts from the minimum and maximum stated in the file, not from the
 *     vertices (except for skinned meshes).
 * So the website may stand the model on a lower level than the lowest point
 * here. This report does not predict the website's placement.
 *
 * Confidence says how far the overall dimensions can be taken as they are:
 *   info    (a note) the measurement is valid; confidence is not affected
 *   medium  something the reader should look at first
 *   low     the overall size is probably not the vehicle's own size
 *
 * Used by App\Services\Models\VehicleModelAnalyzer. Separate from inspect.mjs
 * on purpose: a measuring problem must never make a model "invalid".
 */
import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { MathUtils } from '@gltf-transform/core';
import { createIO, parseArguments, output } from './io.mjs';

const REPORT_VERSION = 1;
const AXES = ['x', 'y', 'z'];
/** Two axes closer than this (relative) have no meaningful "longest" one. */
const AXIS_TIE = 0.01;
/** An outlier: leaving it out shortens an axis by this much … */
const OUTLIER_SHRINK = 0.1;
/** … although it holds no more than this share of all drawn vertices. */
const OUTLIER_VERTEX_SHARE = 0.1;
const LIST_LIMIT = 10;

/** Nine significant digits: more than float32 holds, without noise like 0.30000001192092896. */
const round = (value) => Number(value.toPrecision(9)) + 0; // "+ 0" turns -0 into 0

// ------------------------------------------------------------------ boxes

const emptyBox = () => ({ min: [Infinity, Infinity, Infinity], max: [-Infinity, -Infinity, -Infinity] });
const isEmpty = (box) => box.min[0] > box.max[0];
const lengths = (box) => (isEmpty(box) ? [0, 0, 0] : box.max.map((max, i) => max - box.min[i]));

function expand(box, point) {
    for (let i = 0; i < 3; i++) {
        if (point[i] < box.min[i]) box.min[i] = point[i];
        if (point[i] > box.max[i]) box.max[i] = point[i];
    }
}

function union(a, b) {
    return {
        min: a.min.map((value, i) => Math.min(value, b.min[i])),
        max: a.max.map((value, i) => Math.max(value, b.max[i])),
    };
}

const named = (values) => Object.fromEntries(AXES.map((axis, i) => [axis, round(values[i])]));
const describeBox = (box) => ({ min: named(box.min), max: named(box.max), dimensions: named(lengths(box)) });

// --------------------------------------------------------------- matrices

/** Column-major 4×4 matrices, as in glTF. */
function multiply(a, b) {
    const result = new Array(16).fill(0);
    for (let column = 0; column < 4; column++) {
        for (let row = 0; row < 4; row++) {
            for (let k = 0; k < 4; k++) result[column * 4 + row] += a[k * 4 + row] * b[column * 4 + k];
        }
    }
    return result;
}

function transform(m, [x, y, z], target) {
    target[0] = m[0] * x + m[4] * y + m[8] * z + m[12];
    target[1] = m[1] * x + m[5] * y + m[9] * z + m[13];
    target[2] = m[2] * x + m[6] * y + m[10] * z + m[14];
    return target;
}

/** The node's world matrix, once per GPU instance when the node has instances. */
function worldMatrices(node, instances) {
    const world = node.getWorldMatrix();
    if (!instances) return [world];

    const translation = instances.getAttribute('TRANSLATION');
    const rotation = instances.getAttribute('ROTATION');
    const scale = instances.getAttribute('SCALE');
    const count = (translation ?? rotation ?? scale)?.getCount() ?? 0;
    return Array.from({ length: count }, (_, i) => multiply(world, MathUtils.compose(
        translation ? translation.getElement(i, []) : [0, 0, 0],
        rotation ? rotation.getElement(i, []) : [0, 0, 0, 1],
        scale ? scale.getElement(i, []) : [1, 1, 1],
        new Array(16),
    )));
}

/** joint world matrix × inverse bind matrix, for every joint of a skin. */
function jointMatrices(skin) {
    const inverseBind = skin.getInverseBindMatrices();
    return skin.listJoints().map((joint, i) => (
        inverseBind ? multiply(joint.getWorldMatrix(), inverseBind.getElement(i, [])) : joint.getWorldMatrix()
    ));
}

// -------------------------------------------------------------- measuring

/** A function returning vertex i of a primitive, with the default morph weights applied. */
function vertexReader(primitive, weights) {
    const position = primitive.getAttribute('POSITION');
    const targets = primitive.listTargets()
        .map((target, i) => ({ deltas: target.getAttribute('POSITION'), weight: weights[i] ?? 0 }))
        .filter(({ deltas, weight }) => deltas && weight !== 0);
    const vertex = [0, 0, 0];
    const delta = [0, 0, 0];

    return (index) => {
        position.getElement(index, vertex);
        for (const { deltas, weight } of targets) {
            deltas.getElement(index, delta);
            for (let i = 0; i < 3; i++) vertex[i] += delta[i] * weight;
        }
        return vertex;
    };
}

/**
 * A function writing vertex i's world position(s) to visit(point).
 * A skinned mesh follows its joints only (its own node transform is ignored,
 * in glTF and in Three.js); everything else follows its node (and instances).
 */
function pointVisitor(primitive, matrices, joints) {
    const point = [0, 0, 0];
    const jointIndices = primitive.getAttribute('JOINTS_0');
    const jointWeights = primitive.getAttribute('WEIGHTS_0');

    if (!joints || !jointIndices || !jointWeights) {
        return (index, vertex, visit) => {
            for (const matrix of matrices) visit(transform(matrix, vertex, point));
        };
    }

    const ids = [];
    const weights = [];
    const part = [0, 0, 0];
    return (index, vertex, visit) => {
        jointIndices.getElement(index, ids);
        jointWeights.getElement(index, weights);
        // Normalised as in Three.js' SkinnedMesh.normalizeSkinWeights(): a
        // vertex without any weight follows its FIRST joint completely.
        let total = weights.reduce((sum, weight) => sum + Math.abs(weight), 0);
        if (total === 0) {
            weights[0] = 1;
            total = 1;
        }
        point.fill(0);
        for (let k = 0; k < 4; k++) {
            if (weights[k] === 0) continue;
            // A joint that does not exist: the position cannot be calculated.
            if (!joints[ids[k]]) {
                point.fill(NaN);
                break;
            }
            transform(joints[ids[k]], vertex, part);
            for (let i = 0; i < 3; i++) point[i] += (part[i] * weights[k]) / total;
        }
        visit(point);
    };
}

/** Which vertices a primitive draws (null: all of them, it has no indices). */
function drawnVertices(primitive, vertexCount, features) {
    const indices = primitive.getIndices();
    if (!indices) return null;
    const drawn = new Uint8Array(vertexCount);
    for (let i = 0; i < indices.getCount(); i++) {
        const index = indices.getScalar(i);
        if (index < vertexCount) drawn[index] = 1;
        else features.missingVertices++;
    }
    return drawn;
}

function trianglesOf(primitive) {
    const count = primitive.getIndices()?.getCount() ?? primitive.getAttribute('POSITION')?.getCount() ?? 0;
    switch (primitive.getMode()) {
        case 4: return Math.floor(count / 3); // TRIANGLES
        case 5: case 6: return Math.max(0, count - 2); // TRIANGLE_STRIP, TRIANGLE_FAN
        default: return 0; // points and lines
    }
}

/** Measures one mesh node. */
function measureNode(node, features) {
    const mesh = node.getMesh();
    const skin = node.getSkin();
    const instances = node.getExtension('EXT_mesh_gpu_instancing');
    const matrices = skin ? [node.getWorldMatrix()] : worldMatrices(node, instances);
    const joints = skin ? jointMatrices(skin) : null;
    const weights = node.getWeights().length ? node.getWeights() : mesh.getWeights();

    if (skin) features.skinnedNodes++;
    if (skin && instances) features.skinnedInstancedNodes++;
    if (instances) {
        features.instancedNodes++;
        features.instances += matrices.length;
    }

    const result = {
        name: node.getName() || mesh.getName() || '(unnamed)',
        box: emptyBox(), // drawn vertices
        allBox: emptyBox(), // drawn and unused vertices
        lowest: null,
        vertices: 0,
        triangles: 0,
    };

    for (const primitive of mesh.listPrimitives()) {
        const position = primitive.getAttribute('POSITION');
        if (!position) continue;
        if (primitive.listTargets().length) features.morphedPrimitives++;
        if (primitive.getMode() < 4) features.pointOrLinePrimitives++;

        const count = position.getCount();
        const drawn = drawnVertices(primitive, count, features);
        const read = vertexReader(primitive, weights);
        const locate = pointVisitor(primitive, matrices, joints);

        for (let i = 0; i < count; i++) {
            const isDrawn = !drawn || drawn[i] === 1;
            if (isDrawn) result.vertices += matrices.length;
            else features.unusedVertices++;

            let invalid = false;
            locate(i, read(i), (point) => {
                if (!point.every(Number.isFinite)) {
                    // Without a drawn vertex the size is unknown; an unused one cannot change it.
                    if (isDrawn) throw new Error(`Mesh "${result.name}" draws vertices whose position cannot be calculated.`);
                    invalid = true;
                    return;
                }
                expand(result.allBox, point);
                if (!isDrawn) return;
                expand(result.box, point);
                if (!result.lowest || point[1] < result.lowest[1]) result.lowest = [...point];
            });
            if (invalid) features.invalidUnusedVertices++;
        }
        result.triangles += trianglesOf(primitive) * matrices.length;
    }

    return result;
}

/**
 * Small parts that stretch the whole model: without this ONE node, the model
 * would be at least 10 % shorter along an axis, yet it holds at most 10 % of
 * the vertices (a stray part or a large ground plane, rather than the body).
 * Only POSSIBLE outliers: nodes are judged one at a time, so a matching pair
 * of stray parts is not found, and a real but simple panel may be listed.
 */
function findOutliers(nodes, total, totalVertices) {
    // before[i]: everything before node i; after[i]: everything after it.
    const before = [emptyBox()];
    for (const node of nodes) before.push(union(before.at(-1), node.box));
    const after = [emptyBox()];
    for (const node of [...nodes].reverse()) after.unshift(union(after[0], node.box));

    const size = lengths(total);
    const outliers = [];
    nodes.forEach((node, i) => {
        const rest = union(before[i], after[i + 1]);
        if (isEmpty(rest) || node.vertices / totalVertices > OUTLIER_VERTEX_SHARE) return;

        const restSize = lengths(rest);
        const shrink = size.map((length, axis) => (length > 0 ? 1 - restSize[axis] / length : 0));
        if (Math.max(...shrink) < OUTLIER_SHRINK) return;
        outliers.push({
            node: node.name,
            vertices: node.vertices,
            dimensions: named(lengths(node.box)),
            reductionPercentWithoutIt: Object.fromEntries(AXES.map((axis, k) => [axis, Math.round(shrink[k] * 1000) / 10])),
            worst: Math.max(...shrink),
        });
    });

    return outliers.sort((a, b) => b.worst - a.worst).map(({ worst, ...outlier }) => outlier);
}

function longestAxis(size) {
    const longest = Math.max(...size);
    const axis = size.indexOf(longest);
    return {
        axis: AXES[axis],
        length: round(longest),
        // Axes of (nearly) the same length: then "longest" means little.
        tiedWith: AXES.filter((_, i) => i !== axis && longest - size[i] <= longest * AXIS_TIE),
    };
}

/** Notes about the measurement and reasons not to trust it as it is (levels: see the top). */
function findWarnings(features, outliers, root, size, looser) {
    const warnings = [];
    const add = (level, code, message) => warnings.push({ level, code, message });
    const animations = root.listAnimations().length;
    const scenes = root.listScenes().length;

    if (features.skinnedNodes) add('info', 'skins', `${features.skinnedNodes} skinned mesh node(s), measured in the skeleton's rest pose.`);
    if (features.morphedPrimitives) add('info', 'morph_targets', `${features.morphedPrimitives} primitive(s) with morph targets, measured at the default weights.`);
    if (animations) add('info', 'animations', `${animations} animation(s); the model was measured without playing them.`);
    if (features.instancedNodes) add('info', 'gpu_instancing', `${features.instancedNodes} node(s) with GPU instancing (${features.instances} instances), all included in the measurement.`);
    if (features.skinnedInstancedNodes) add('low', 'skinned_instancing', `${features.skinnedInstancedNodes} node(s) are skinned AND instanced; their instances were not measured.`);
    if (outliers.length) add('low', 'outliers', `${outliers.length} small part(s) stretch the overall size; see "outliers".`);
    if (looser) add('medium', 'unused_vertices', `${features.unusedVertices} vertices are never drawn and lie outside the visible model. They are not measured here, but the box the website uses to place a model (Three.js' Box3) includes them.`);
    if (features.invalidUnusedVertices) add('medium', 'invalid_unused_vertices', `${features.invalidUnusedVertices} vertices that are never drawn have positions that cannot be calculated. They cannot change the visible model, but may disturb the box the website uses to place it.`);
    if (features.missingVertices) add('medium', 'missing_vertices', `${features.missingVertices} indices refer to vertices that do not exist; they were ignored.`);
    if (features.pointOrLinePrimitives) add('medium', 'points_or_lines', `${features.pointOrLinePrimitives} primitive(s) are points or lines; they are included in the size.`);
    if (scenes > 1) add('medium', 'multiple_scenes', `The file has ${scenes} scenes; only the default one was measured, as the website shows it.`);
    if (size.some((length) => length === 0)) add('medium', 'flat', 'The model has no extent along at least one axis.');

    return warnings;
}

function analyze(document, bytes) {
    const root = document.getRoot();
    const scene = root.getDefaultScene() ?? root.listScenes()[0]; // GLTFLoader: json.scene || 0
    if (!scene) throw new Error('The file contains no scene.');

    const features = {
        skinnedNodes: 0, morphedPrimitives: 0, instancedNodes: 0, instances: 0, skinnedInstancedNodes: 0,
        pointOrLinePrimitives: 0, unusedVertices: 0, invalidUnusedVertices: 0, missingVertices: 0,
    };
    const measured = [];
    let sceneNodes = 0;
    scene.traverse((node) => {
        sceneNodes++;
        if (node.getMesh()) measured.push(measureNode(node, features));
    });

    const nodes = measured.filter((node) => !isEmpty(node.box));
    if (nodes.length === 0) throw new Error('The default scene contains no visible geometry.');

    const total = nodes.reduce((box, node) => union(box, node.box), emptyBox());
    const withUnused = measured.reduce((box, node) => union(box, node.allBox), emptyBox());
    const size = lengths(total);
    const vertices = nodes.reduce((sum, node) => sum + node.vertices, 0);
    const lowest = nodes.reduce((a, b) => (b.lowest[1] < a.lowest[1] ? b : a));
    const outliers = findOutliers(nodes, total, vertices);
    const looser = lengths(withUnused).some((length, i) => length > size[i] * 1.000001);
    const warnings = findWarnings(features, outliers, root, size, looser);
    const volume = (node) => Math.hypot(...lengths(node.box));

    return {
        ok: true,
        reportVersion: REPORT_VERSION,
        file: { sizeBytes: bytes.length, sha256: createHash('sha256').update(bytes).digest('hex') },
        units: null, // unknown: glTF files do not reliably say, and it is never guessed
        orientation: null, // unknown: geometry does not show which way the vehicle faces
        scene: { name: scene.getName() || null, index: root.listScenes().indexOf(scene), count: root.listScenes().length },
        bounds: {
            ...describeBox(total),
            center: named(total.min.map((min, i) => (min + total.max[i]) / 2)),
        },
        longestAxis: longestAxis(size),
        // Relative to the file's origin (y = 0). Not necessarily the tyres.
        lowestPoint: { y: round(total.min[1]), position: named(lowest.lowest), node: lowest.name },
        geometry: {
            nodes: root.listNodes().length,
            sceneNodes,
            meshNodes: measured.length,
            meshes: root.listMeshes().length,
            primitives: root.listMeshes().reduce((sum, mesh) => sum + mesh.listPrimitives().length, 0),
            drawnVertices: vertices,
            drawnTriangles: nodes.reduce((sum, node) => sum + node.triangles, 0),
            unusedVertices: features.unusedVertices,
        },
        rootNodes: scene.listChildren().slice(0, LIST_LIMIT).map((node) => ({
            name: node.getName() || '(unnamed)',
            translation: node.getTranslation().map(round),
            rotation: node.getRotation().map(round), // quaternion x, y, z, w
            scale: node.getScale().map(round),
        })),
        largestNodes: [...nodes].sort((a, b) => volume(b) - volume(a)).slice(0, LIST_LIMIT).map((node) => ({
            name: node.name, vertices: node.vertices, triangles: node.triangles, ...describeBox(node.box),
        })),
        outliers: outliers.slice(0, LIST_LIMIT),
        features: {
            skinnedNodes: features.skinnedNodes,
            morphedPrimitives: features.morphedPrimitives,
            animations: root.listAnimations().length,
            instancedNodes: features.instancedNodes,
            instances: features.instances,
            extensionsUsed: root.listExtensionsUsed().map((extension) => extension.extensionName),
        },
        confidence: ['low', 'medium'].find((name) => warnings.some(({ level }) => level === name)) ?? 'high', // 'info' does not count
        warnings,
    };
}

try {
    const { file } = parseArguments(process.argv.slice(2));
    if (!file) throw new Error('Usage: node scripts/gltf/analyze.mjs --file model.glb');

    const started = Date.now();
    const bytes = await readFile(file);
    const io = await createIO();
    const document = await io.readBinary(new Uint8Array(bytes));
    const report = analyze(document, bytes);

    output({ ...report, durationMs: Date.now() - started });
} catch (error) {
    output({ ok: false, error: String(error?.message ?? error) });
    process.exitCode = 1;
}
