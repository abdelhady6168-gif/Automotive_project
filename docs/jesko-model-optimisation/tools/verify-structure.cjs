// Independent structural comparison of two GLB files. Parses the raw GLB
// containers directly (no glTF-Transform) so the optimiser is not checking itself.
// Usage: node verify-structure.cjs <tools-dir> <original.glb> <optimised.glb> <out.json>
const { createRequire } = require("node:module")
const crypto = require("node:crypto")
const fs = require("node:fs")
const [toolsDir, aPath, bPath, outPath] = process.argv.slice(2)
const req = createRequire(toolsDir + "/")
const sharp = req("sharp")
const { PNG } = req("pngjs")

function readGlb(file) {
  const b = fs.readFileSync(file)
  if (b.toString("ascii", 0, 4) !== "glTF" || b.readUInt32LE(4) !== 2) throw new Error(`${file} is not a GLB v2`)
  const jsonLen = b.readUInt32LE(12)
  const json = JSON.parse(b.subarray(20, 20 + jsonLen).toString("utf8"))
  const binHeader = 20 + jsonLen
  const bin = b.subarray(binHeader + 8, binHeader + 8 + b.readUInt32LE(binHeader))
  return { json, bin, size: b.length }
}

const COMPONENT_BYTES = { 5120: 1, 5121: 1, 5122: 2, 5123: 2, 5125: 4, 5126: 4 }
const TYPE_COUNT = { SCALAR: 1, VEC2: 2, VEC3: 3, VEC4: 4, MAT2: 4, MAT3: 9, MAT4: 16 }

/** Exact element bytes of an accessor, honouring byteStride (padding excluded). */
function accessorBytes(glb, index) {
  const acc = glb.json.accessors[index]
  const elementSize = COMPONENT_BYTES[acc.componentType] * TYPE_COUNT[acc.type]
  const out = Buffer.alloc(elementSize * acc.count)
  if (acc.bufferView === undefined) return out // all zeros by spec
  const bv = glb.json.bufferViews[acc.bufferView]
  const stride = bv.byteStride || elementSize
  const start = (bv.byteOffset || 0) + (acc.byteOffset || 0)
  for (let i = 0; i < acc.count; i++) glb.bin.copy(out, i * elementSize, start + i * stride, start + i * stride + elementSize)
  return out
}

const sha = (buf) => crypto.createHash("sha256").update(buf).digest("hex")

function imageBytes(glb, imageIndex, textureDef) {
  const img = glb.json.images[imageIndex]
  const bv = glb.json.bufferViews[img.bufferView]
  return { bytes: glb.bin.subarray(bv.byteOffset || 0, (bv.byteOffset || 0) + bv.byteLength), mime: img.mimeType }
}
const textureSource = (def) => def.extensions?.EXT_texture_webp?.source ?? def.source

async function storedPixels({ bytes, mime }) {
  if (mime === "image/png") {
    const png = PNG.sync.read(Buffer.from(bytes))
    return { rgba: png.data, width: png.width, height: png.height }
  }
  const { data, info } = await sharp(Buffer.from(bytes)).ensureAlpha().raw().toBuffer({ resolveWithObject: true })
  return { rgba: data, width: info.width, height: info.height }
}

/**
 * Canonical form: every index reference is replaced by the content it points
 * to, so files whose arrays are ordered differently still compare equal when
 * their meaning is identical. Textures are replaced by a callback.
 */
function canonical(glb, textureKey) {
  const j = glb.json
  const acc = (i) => {
    const a = j.accessors[i]
    return { type: a.type, componentType: a.componentType, normalized: !!a.normalized, count: a.count,
      min: a.min, max: a.max, sparse: !!a.sparse, data: sha(accessorBytes(glb, i)) }
  }
  // glTF 2.0 spec: wrapS and wrapT default to 10497 (REPEAT) when omitted; an absent
  // sampler means repeat wrapping with implementation-chosen filtering.
  const sampler = (i) => (i === undefined ? "default" : stable({ wrapS: 10497, wrapT: 10497, ...j.samplers[i] }))
  const textureInfo = (info) => {
    const { index, ...rest } = info
    const def = j.textures[index]
    return { ...rest, texture: textureKey(index), sampler: sampler(def.sampler) }
  }
  const walk = (value, key) => {
    if (Array.isArray(value)) return value.map((v) => walk(v))
    if (value && typeof value === "object") {
      if (key && /Texture$/.test(key) && "index" in value) return textureInfo(value)
      return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, walk(v, k)]))
    }
    return value
  }
  const material = (i) => (i === undefined ? null : walk(j.materials[i]))
  const mesh = (i) => ({
    name: j.meshes[i].name, weights: j.meshes[i].weights, extras: j.meshes[i].extras,
    primitives: j.meshes[i].primitives.map((p) => ({
      mode: p.mode ?? 4,
      attributes: Object.fromEntries(Object.entries(p.attributes).sort().map(([k, v]) => [k, acc(v)])),
      indices: p.indices === undefined ? null : acc(p.indices),
      material: material(p.material),
      targets: (p.targets || []).map((t) => Object.fromEntries(Object.entries(t).map(([k, v]) => [k, acc(v)]))),
      extensions: p.extensions,
    })),
  })
  const node = (i) => {
    const n = j.nodes[i]
    return { name: n.name, matrix: n.matrix, translation: n.translation, rotation: n.rotation, scale: n.scale,
      mesh: n.mesh === undefined ? null : mesh(n.mesh), camera: n.camera, skin: n.skin, extras: n.extras,
      extensions: n.extensions, children: (n.children || []).map(node) }
  }
  return {
    scene: j.scene,
    scenes: (j.scenes || []).map((s) => ({ name: s.name, nodes: (s.nodes || []).map(node) })),
    animations: j.animations || [], skins: j.skins || [], cameras: j.cameras || [],
    // Materials compared as a set too, so an unused material would also be noticed.
    materials: j.materials.map((_, i) => material(i)),
  }
}

/** JSON with object keys sorted: key order carries no meaning in glTF. */
const stable = (v) => JSON.stringify(v, (_, x) =>
  x && typeof x === "object" && !Array.isArray(x) ? Object.fromEntries(Object.entries(x).sort(([a], [b]) => (a < b ? -1 : 1))) : x)

function firstDifference(a, b, path = "") {
  if (stable(a) === stable(b)) return null
  if (typeof a !== "object" || typeof b !== "object" || a === null || b === null) return { path, a, b }
  for (const k of new Set([...Object.keys(a), ...Object.keys(b)])) {
    const d = firstDifference(a[k], b[k], `${path}/${k}`)
    if (d) return d
  }
  return { path, a: "?", b: "?" }
}

;(async () => {
  const A = readGlb(aPath), B = readGlb(bPath)
  const result = { checks: [] }
  const check = (name, pass, detail = "") => { result.checks.push({ name, pass, detail }); console.log(pass ? "PASS" : "FAIL", name, detail) }

  // ---- Counts ----
  const tri = (g) => g.json.meshes.reduce((n, m) => n + m.primitives.reduce((k, p) =>
    k + (p.indices !== undefined ? g.json.accessors[p.indices].count : g.json.accessors[p.attributes.POSITION].count) / 3, 0), 0)
  const verts = (g) => g.json.meshes.reduce((n, m) => n + m.primitives.reduce((k, p) => k + g.json.accessors[p.attributes.POSITION].count, 0), 0)
  const counts = (g) => ({ meshes: g.json.meshes.length, primitives: g.json.meshes.reduce((n, m) => n + m.primitives.length, 0),
    nodes: g.json.nodes.length, materials: g.json.materials.length, triangles: tri(g), vertices: verts(g),
    textures: g.json.textures.length, images: g.json.images.length, samplers: (g.json.samplers || []).length })
  result.counts = { original: counts(A), optimised: counts(B) }
  for (const k of ["meshes", "primitives", "nodes", "materials", "triangles", "vertices", "samplers"])
    check(`${k} count`, result.counts.original[k] === result.counts.optimised[k], `${result.counts.original[k]} -> ${result.counts.optimised[k]}`)

  // ---- Pixel identity of textures (stored values) ----
  const pixelHash = async (g, ti) => {
    const px = await storedPixels(imageBytes(g, textureSource(g.json.textures[ti])))
    return { hash: sha(Buffer.concat([Buffer.from(`${px.width}x${px.height}`), px.rgba])), px }
  }
  // Names can live on the texture or its image; two different originals share the name "Image".
  const texName = (g, i) => g.json.textures[i].name ?? g.json.images[textureSource(g.json.textures[i])].name
  const origByName = {}, origHash = []
  for (let i = 0; i < A.json.textures.length; i++) {
    const { hash, px } = await pixelHash(A, i)
    origHash[i] = hash
    ;(origByName[texName(A, i)] ??= []).push({ hash, px, index: i })
  }
  const optHash = [], textureResults = []
  for (let i = 0; i < B.json.textures.length; i++) {
    const name = texName(B, i)
    const { hash, px } = await pixelHash(B, i)
    optHash[i] = hash
    const candidates = origByName[name]
    if (!candidates) throw new Error(`Optimised texture "${name}" has no original of that name`)
    const o = candidates.find((c) => c.hash === hash) ?? candidates[0]
    // PSNR over the colour channels only; the alpha channel must match exactly.
    let se = 0, max = 0, alphaDiffers = false
    for (let k = 0; k < px.rgba.length; k++) {
      const d = px.rgba[k] - o.px.rgba[k]
      if (k % 4 === 3) { if (d !== 0) alphaDiffers = true; continue }
      se += d * d; if (Math.abs(d) > max) max = Math.abs(d)
    }
    const colourSamples = (px.rgba.length / 4) * 3
    textureResults.push({ name, sameSize: px.width === o.px.width && px.height === o.px.height, identical: hash === o.hash, alphaDiffers,
      psnr: se === 0 ? "identical" : Number((10 * Math.log10(65025 / (se / colourSamples))).toFixed(2)), maxError: max,
      mime: B.json.images[textureSource(B.json.textures[i])].mimeType })
  }
  result.textures = textureResults
  check("all texture dimensions unchanged", textureResults.every((t) => t.sameSize))
  const report = JSON.parse(fs.readFileSync(bPath.replace(/koenigsegg-jesko-attack\.glb$/, "optimisation-report.json"), "utf8"))
  const lossyNames = new Set(report.textures.filter((t) => t.method.startsWith("webp-q")).map((t) => t.name))
  const losslessBroken = textureResults.filter((t) => !lossyNames.has(t.name) && !t.identical)
  check("every lossless/kept texture pixel-identical", losslessBroken.length === 0, `${textureResults.length - lossyNames.size} textures` + (losslessBroken.length ? " broken: " + losslessBroken.map((t) => t.name) : ""))
  const lossy = textureResults.filter((t) => lossyNames.has(t.name))
  check("every lossy texture >= 45 dB (RGB) with alpha unchanged",
    lossy.every((t) => (t.psnr === "identical" || t.psnr >= 45) && !t.alphaDiffers),
    lossy.map((t) => `${t.name}=${t.psnr === "identical" ? "identical" : t.psnr + "dB"}`).join(", "))

  // ---- Canonical comparison: geometry, nodes, transforms, materials ----
  // A texture is identified by its pixel hash; lossy textures by their (preserved) name.
  const keyA = (i) => { const n = texName(A, i); return lossyNames.has(n) ? `lossy:${n}` : origHash[i] }
  const keyB = (i) => { const n = texName(B, i); return lossyNames.has(n) ? `lossy:${n}` : optHash[i] }
  const cA = canonical(A, keyA), cB = canonical(B, keyB)
  const sceneDiff = firstDifference(cA.scenes, cB.scenes)
  check("scene graph identical (nodes, transforms, meshes, vertex/index data, material per primitive)", !sceneDiff, sceneDiff ? JSON.stringify(sceneDiff).slice(0, 300) : "")
  const matDiff = firstDifference(cA.materials, cB.materials)
  check("all 111 material definitions identical (factors, alpha, extensions, texture slots/samplers)", !matDiff, matDiff ? JSON.stringify(matDiff).slice(0, 300) : "")
  check("animations/skins/cameras identical", !firstDifference([cA.animations, cA.skins, cA.cameras], [cB.animations, cB.skins, cB.cameras]))

  // Accessor bytes: explicit tally of every geometry buffer.
  let accessorsCompared = 0, geometryBytes = 0
  const geomA = new Map(), geomB = new Map()
  const collect = (g, map) => g.json.meshes.forEach((m, mi) => m.primitives.forEach((p, pi) => {
    for (const [sem, ai] of Object.entries(p.attributes)) map.set(`${m.name}#${mi}/${pi}/${sem}`, accessorBytes(g, ai))
    if (p.indices !== undefined) map.set(`${m.name}#${mi}/${pi}/indices`, accessorBytes(g, p.indices))
  }))
  collect(A, geomA); collect(B, geomB)
  let geometryMismatch = 0
  for (const [k, buf] of geomA) { accessorsCompared++; geometryBytes += buf.length; if (!geomB.has(k) || !geomB.get(k).equals(buf)) geometryMismatch++ }
  check("vertex and index buffers byte-identical", geometryMismatch === 0 && geomA.size === geomB.size,
    `${accessorsCompared} buffers, ${(geometryBytes / 1e6).toFixed(2)} MB compared, ${geometryMismatch} mismatches`)

  // ---- Top-level differences, reported for transparency ----
  const extA = A.json.extensionsUsed || [], extB = B.json.extensionsUsed || []
  result.extensions = { usedAdded: extB.filter((e) => !extA.includes(e)), usedRemoved: extA.filter((e) => !extB.includes(e)), requiredAfter: B.json.extensionsRequired || [] }
  check("only EXT_texture_webp added to extensions", JSON.stringify(result.extensions.usedAdded) === '["EXT_texture_webp"]' && result.extensions.usedRemoved.length === 0, JSON.stringify(result.extensions))
  result.asset = { original: A.json.asset, optimised: B.json.asset }
  result.sizes = { original: A.size, optimised: B.size }
  fs.writeFileSync(outPath, JSON.stringify(result, null, 2))
  console.log(result.checks.every((c) => c.pass) ? "\nALL STRUCTURAL CHECKS PASSED" : "\nSTRUCTURAL CHECKS FAILED")
})().catch((e) => { console.error("FAILED:", e); process.exit(1) })
