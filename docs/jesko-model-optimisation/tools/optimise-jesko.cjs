// Optimises the Jesko GLB's textures following the approved per-texture rule.
// Geometry, nodes, transforms and material settings are not touched.
//
// Usage: node optimise-jesko.cjs <gltf-tools-dir> <original.glb> <output.glb> <report.json>
//
// Colour-space safety: PNGs are decoded with pngjs, which ignores ICC/gAMA/cHRM
// chunks, and the raw stored pixel values are handed to the WebP encoder as raw
// input, so no colour conversion can happen. This matches three.js, whose
// ImageBitmapLoader decodes with colorSpaceConversion: 'none'. Whether a texture
// is treated as sRGB or linear is decided by its material slot, which is unchanged.
const { createRequire } = require("node:module")
const crypto = require("node:crypto")
const fs = require("node:fs")
const [toolsDir, inputPath, outputPath, reportPath] = process.argv.slice(2)
const req = createRequire(toolsDir + "/")
const { NodeIO } = req("@gltf-transform/core")
const { ALL_EXTENSIONS, EXTTextureWebP } = req("@gltf-transform/extensions")
const sharp = req("sharp")
const { PNG } = req("pngjs")

const LOSSY_QUALITY = 95
const MIN_PSNR_DB = 45

/** Stored pixel values, never colour-managed. Returns { data, width, height, channels }. */
async function decodeStored(bytes, mimeType) {
  if (mimeType === "image/png") {
    const png = PNG.sync.read(Buffer.from(bytes)) // always RGBA 8-bit
    // colorType bit 4 = has alpha channel; palette images have alpha only via tRNS.
    const hasAlpha = (png.colorType & 4) !== 0 || png.alpha === true
    const channels = hasAlpha ? 4 : 3
    return { data: hasAlpha ? png.data : dropAlpha(png.data), width: png.width, height: png.height, channels }
  }
  // JPEG / WebP: no embedded profile in this model (checked), so sharp's raw output is the stored values.
  const { data, info } = await sharp(Buffer.from(bytes)).raw().toBuffer({ resolveWithObject: true })
  return { data, width: info.width, height: info.height, channels: info.channels }
}

function dropAlpha(rgba) {
  const rgb = Buffer.alloc((rgba.length / 4) * 3)
  for (let i = 0, j = 0; i < rgba.length; i += 4, j += 3) { rgb[j] = rgba[i]; rgb[j + 1] = rgba[i + 1]; rgb[j + 2] = rgba[i + 2] }
  return rgb
}

function psnr(a, b) {
  if (a.length !== b.length) return { psnr: -1, maxError: 255 }
  let se = 0, max = 0
  for (let i = 0; i < a.length; i++) { const d = a[i] - b[i]; se += d * d; if (d > max || -d > max) max = Math.abs(d) }
  return { psnr: se === 0 ? Infinity : 10 * Math.log10((255 * 255) / (se / a.length)), maxError: max }
}

const encodeWebP = (px, options) =>
  sharp(px.data, { raw: { width: px.width, height: px.height, channels: px.channels } }).webp(options).toBuffer()

async function decodeWebP(bytes, channels) {
  let img = sharp(bytes)
  img = channels === 4 ? img.ensureAlpha() : img.removeAlpha()
  return img.raw().toBuffer()
}

;(async () => {
  const io = new NodeIO().registerExtensions(ALL_EXTENSIONS)
  const doc = await io.read(inputPath)
  const root = doc.getRoot()
  const graph = doc.getGraph()
  const report = { duplicatesMerged: [], textures: [] }

  // ---- 1. Merge pixel-identical duplicates (keep the first, re-point its users) ----
  const decoded = new Map()
  const keeperByHash = new Map()
  for (const tex of root.listTextures()) {
    const px = await decodeStored(tex.getImage(), tex.getMimeType())
    const key = crypto.createHash("sha1").update(`${px.width}x${px.height}x${px.channels}`).update(px.data).digest("hex")
    const keeper = keeperByHash.get(key)
    if (!keeper) { keeperByHash.set(key, tex); decoded.set(tex, px); continue }
    // Re-point every material slot that used the duplicate to the identical keeper.
    // The TextureInfo (sampler, texCoord) belongs to the material slot, so it is untouched.
    for (const parent of tex.listParents()) if (parent !== root) parent.swap(tex, keeper)
    report.duplicatesMerged.push({ removed: tex.getName(), keptAs: keeper.getName() })
    tex.dispose()
  }

  // ---- 2. Re-encode each remaining texture according to the rule ----
  for (const tex of root.listTextures()) {
    const px = decoded.get(tex)
    const original = Buffer.from(tex.getImage())
    const originalMime = tex.getMimeType()
    const slots = [...new Set(graph.listParentEdges(tex).filter((e) => e.getParent() !== root).map((e) => e.getName()))]
    const isData = slots.some((s) => s !== "baseColorTexture") // normal, metallicRoughness, specularColor
    const hasAlpha = px.channels === 4

    let encoded, method, quality
    const lossless = async () => {
      const out = await encodeWebP(px, { lossless: true, exact: hasAlpha, effort: 6 })
      const back = await decodeWebP(out, px.channels)
      if (!back.equals(px.data)) throw new Error(`Lossless WebP not pixel-identical for ${tex.getName()}`)
      return out
    }

    if (isData) { encoded = await lossless(); method = "webp-lossless"; quality = { psnr: Infinity, maxError: 0 } }
    else if (hasAlpha) { encoded = await lossless(); method = "webp-lossless-exact"; quality = { psnr: Infinity, maxError: 0 } }
    else {
      const lossy = await encodeWebP(px, { quality: LOSSY_QUALITY, effort: 6, smartSubsample: true })
      const q = psnr(px.data, await decodeWebP(lossy, px.channels))
      if (q.psnr >= MIN_PSNR_DB) { encoded = lossy; method = `webp-q${LOSSY_QUALITY}`; quality = q }
      else { encoded = await lossless(); method = "webp-lossless (lossy below 45 dB)"; quality = { psnr: Infinity, maxError: 0, rejectedLossyPsnr: q.psnr } }
    }

    if (encoded.length >= original.length) { method = "kept-original"; quality = { psnr: Infinity, maxError: 0 } }
    else { tex.setImage(new Uint8Array(encoded)); tex.setMimeType("image/webp") }

    report.textures.push({
      name: tex.getName(), slots, width: px.width, height: px.height, alpha: hasAlpha,
      originalMime, newMime: tex.getMimeType(),
      method, originalBytes: original.length, newBytes: method === "kept-original" ? original.length : encoded.length,
      psnr: quality.psnr === Infinity ? "identical" : Number(quality.psnr.toFixed(2)), maxError: quality.maxError,
      ...(quality.rejectedLossyPsnr ? { rejectedLossyPsnr: Number(quality.rejectedLossyPsnr.toFixed(2)) } : {}),
    })
  }

  // ---- 3. Declare EXT_texture_webp (supported by three.js GLTFLoader) and write ----
  doc.createExtension(EXTTextureWebP).setRequired(true)
  await io.write(outputPath, doc)
  fs.writeFileSync(reportPath, JSON.stringify(report, null, 2))

  const before = report.textures.reduce((n, t) => n + t.originalBytes, 0)
  const after = report.textures.reduce((n, t) => n + t.newBytes, 0)
  const methods = report.textures.reduce((m, t) => ((m[t.method] = (m[t.method] || 0) + 1), m), {})
  console.log("merged duplicates:", report.duplicatesMerged.length, JSON.stringify(report.duplicatesMerged))
  console.log("methods:", JSON.stringify(methods))
  console.log(`remaining textures ${report.textures.length}: ${(before / 1e6).toFixed(2)} -> ${(after / 1e6).toFixed(2)} MB`)
  console.log(`output file: ${(fs.statSync(outputPath).size / 1e6).toFixed(2)} MB`)
})().catch((error) => { console.error("FAILED:", error.message); process.exit(1) })
