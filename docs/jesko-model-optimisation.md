# Jesko 3D model optimisation

This document records how the Koenigsegg Jesko Attack GLB used by the Jesko
experience was optimised, and how the result was verified. It was prepared on
2026-11-10, before any Three.js work on the Laravel site.

**Goal:** reduce the download size without changing how the car looks.
**Result:** 84.41 MB → 63.26 MB (**−25.05 %**). The geometry is byte-identical.
Every texture is either pixel-identical or (10 colour textures) visually lossless
at ≥ 45 dB.

---

## Attribution and licence

The site uses a **modified version** of the following model, not the original file:

| | |
|---|---|
| **Title** | [2024 Koenigsegg Jesko Attack #7378](https://sketchfab.com/3d-models/2024-koenigsegg-jesko-attack-7378-e4e966bcfdf14a8dbc6c837764cb026b) |
| **Creator** | [HYPR:IMPS 3D](https://sketchfab.com/HYPRIMPS3D) |
| **Source** | Sketchfab: <https://sketchfab.com/3d-models/2024-koenigsegg-jesko-attack-7378-e4e966bcfdf14a8dbc6c837764cb026b> |
| **Licence** | [Creative Commons Attribution 4.0 International (CC BY 4.0)](https://creativecommons.org/licenses/by/4.0/) |

**Changes made:** the textures were re-encoded to WebP (lossless, or high-quality
lossy where the difference is not visible), and six duplicate textures were merged.
The geometry and texture dimensions were not changed. The file size went from
84.41 MB to 63.26 MB. Sections 3–5 below document every change and how it was
verified.

The model is credited as the licence requires. Its use does not imply that the
creator endorses this project.

---

## 1. File locations

| File | Location | SHA-256 | In Git? |
|---|---|---|---|
| Original (source of truth, untouched) | `concept/Cinematic Automotive Exhibition/public/media/models/2024-koenigsegg-jesko-attack-7378.glb` | `7812af78411855a2d0d9ed27f739d5a0e891db7515f105a8998cef643f880ea7` | — (concept folder) |
| Backup of the original | `automotive_project/storage/app/models/original/2024-koenigsegg-jesko-attack-7378.glb` | `7812af78…80ea7` (identical) | No — ignored by `storage/app/.gitignore` |
| **Optimised (used by the site)** | `automotive_project/public/models/jesko/koenigsegg-jesko-attack.glb` | `290bca8a08a540649325a9f1917272b1906fa65aaec325213c1421841ac95b7a` | Yes |

The concept folder also contains a second, byte-identical copy of the original
(`public/models/vehicles/2024 Koenigsegg Jesko Attack.glb`); it was not used or changed.

## 2. What was inside the original

| Part | Size | Notes |
|---|---:|---|
| Geometry (vertex + index data) | 34.5 MB | 515,378 triangles, 422,018 vertices, 433 meshes, 482 nodes |
| Textures | 49.1 MB | 62 textures: 61 PNG + 1 JPEG, all 8-bit |
| Materials | — | 111, using `KHR_materials_clearcoat`, `_ior`, `_specular`; 110 OPAQUE, 1 BLEND |

The biggest items were the two 2048×2048 leather **normal maps** (18.3 MB together).
Six textures were duplicates: five byte-identical copies plus `Image_3`, which is
pixel-identical to `black-leather_albedo`.

## 3. The rule that was applied (approved before work began)

| Texture type | Treatment | Why |
|---|---|---|
| Normal, roughness and specular maps | **WebP lossless** | These store data, not colour. A lossy test reached only ~27 dB on the leather normal map, which would visibly distort the surface. |
| Any texture with an alpha channel | **WebP lossless with `exact: true`** | 38 of these sit on OPAQUE materials, which ignore alpha and *show* the colour under transparent pixels. Default WebP discards that hidden colour, which would damage badges and decals. `exact` keeps it. |
| Colour textures without alpha | **WebP quality 95, only if ≥ 45 dB**, otherwise WebP lossless | 45 dB is well above the level where differences can be seen. |
| WebP not smaller | **Keep the original file** | Never make anything bigger. |
| Pixel-identical duplicates | **Merged** | The materials that used a duplicate now point to its identical twin. |

**Not changed:** texture dimensions, geometry, meshes, nodes, transforms, material
settings, samplers, and how each texture is interpreted.

### Colour-space safety

- How Three.js interprets a texture (sRGB for colour maps, linear for normal and
  roughness maps) is decided by the **material slot** in `GLTFLoader`, not by the
  image file. No slot changed.
- Three.js 0.187 decodes images with
  `createImageBitmap(..., { colorSpaceConversion: 'none' })`, so it uses the
  **stored** pixel values and ignores embedded colour profiles.
- Three original PNGs had embedded ICC profiles (`black-leather_albedo`,
  `black-leather_normal-ogl`, `stitch_002_diff`). To keep the stored values
  exactly, PNGs were decoded with `pngjs`, which ignores colour chunks, and the
  raw pixels were passed to the WebP encoder. No colour conversion could happen,
  and the new WebP files carry no profile.
- This was then confirmed on the GPU (section 5.2): every texture keeps its
  colour space in Three.js, and every lossless texture is byte-identical once
  uploaded.

## 4. Results

| Measurement | Original | Optimised |
|---|---:|---:|
| File size | 84,406,728 bytes (84.41 MB) | 63,264,068 bytes (63.26 MB) — **−25.05 %** |
| Triangles | 515,378 | 515,378 |
| Vertices | 422,018 | 422,018 |
| Meshes / primitives | 433 / 434 | 433 / 434 |
| Nodes | 482 | 482 |
| Materials | 111 | 111 |
| Textures | 62 | 56 (6 duplicates merged) |
| Texture data | 49.07 MB | 28.12 MB (−42.7 %) |
| Texture dimensions | 64×64 to 2048×2048 | **unchanged** |
| Image formats | 61 PNG, 1 JPEG | 54 WebP, 1 PNG, 1 JPEG |
| Extensions | clearcoat, ior, specular | + `EXT_texture_webp` (required) |

How the methods were used: 30 WebP lossless (exact), 11 WebP lossless (data maps),
3 WebP lossless after q95 was rejected, 10 WebP q95, 2 kept as original.

The saving is moderate because the two leather normal maps (about 16 MB after
lossless conversion) and the geometry (34.5 MB) were deliberately left at full
quality.

### 4.1 Texture by texture

"File PSNR" compares the decoded file with the original's stored pixels.
"GPU PSNR" compares what Three.js actually uploaded to WebGL (section 5.2).
"identical" means every byte matches.

| # | Texture | Slot | Size | Alpha | Method | Original KB | Optimised KB | Change | File PSNR | GPU PSNR |
|---|---|---|---|---|---|---:|---:|---:|---|---|
| 1 | black-leather_normal-ogl | normal | 2048×2048 | no | WebP lossless | 9003 | 8436 | -6% | identical | identical |
| 2 | Image_4 | normal | 2048×2048 | no | WebP lossless | 8896 | 7591 | -15% | identical | identical |
| 3 | black-leather_albedo | baseColor | 2048×2048 | no | WebP lossless (q95 rejected) (44.98 dB) | 6842 | 3718 | -46% | identical | identical |
| 4 | ChatGPT Image Jul 4, 2026, 04_07_09 PM | baseColor | 1254×1254 | no | WebP lossless (q95 rejected) (38.26 dB) | 3230 | 2538 | -21% | identical | identical |
| 5 | speedlimitwinter | baseColor | 1536×1024 | yes | WebP lossless (exact) | 1956 | 1374 | -30% | identical | identical |
| 6 | caliper | baseColor | 1254×1254 | no | WebP q95 | 1715 | 289 | -83% | 45.81 dB | 45.81 dB |
| 7 | screen | baseColor | 1103×1426 | no | WebP q95 | 1040 | 135 | -87% | 49.03 dB | 49.03 dB |
| 8 | ChatGPT Image May 24, 2026, 02_04_24 PM | baseColor | 1254×1254 | no | WebP q95 | 1040 | 51 | -95% | 48.87 dB | 48.87 dB |
| 9 | sidewall | baseColor | 1254×1254 | no | WebP q95 | 957 | 98 | -90% | 49.92 dB | 49.92 dB |
| 10 | heatshield_002 | baseColor | 772×772 | yes | WebP lossless (exact) | 757 | 511 | -33% | identical | identical |
| 11 | alck_n | normal | 512×512 | yes | WebP lossless | 651 | 430 | -34% | identical | identical |
| 12 | jesko_int_symbol_badge.png | baseColor | 1024×1024 | yes | WebP lossless (exact) | 593 | 350 | -41% | identical | identical |
| 13 | jesko_int_symbol_badge_op | baseColor | 1024×1024 | no | WebP q95 | 471 | 184 | -61% | 48.3 dB | 48.3 dB |
| 14 | gauge2 | baseColor | 1616×973 | yes | WebP lossless (exact) | 446 | 196 | -56% | identical | identical |
| 15 | sticker2 | baseColor | 600×424 | yes | WebP lossless (exact) | 303 | 133 | -56% | identical | identical |
| 16 | sticker | baseColor | 446×714 | yes | WebP lossless (exact) | 237 | 128 | -46% | identical | identical |
| 17 | alck | baseColor | 512×512 | yes | WebP lossless (exact) | 221 | 89 | -60% | identical | identical |
| 18 | carpet_grey | baseColor | 512×512 | yes | WebP lossless (exact) | 211 | 94 | -55% | identical | identical |
| 19 | gauge | baseColor | 1329×800 | yes | WebP lossless (exact) | 201 | 82 | -59% | identical | identical |
| 20 | gold | baseColor | 1200×1200 | no | Kept original | 199 | 199 | 0% | identical | identical |
| 21 | sticker4 | baseColor | 600×383 | yes | WebP lossless (exact) | 168 | 100 | -40% | identical | identical |
| 22 | output-onlinetools (3) | baseColor | 512×512 | yes | WebP lossless (exact) | 145 | 60 | -59% | identical | identical |
| 23 | T_Cabin_D | baseColor | 512×512 | yes | WebP lossless (exact) | 124 | 80 | -35% | identical | identical |
| 24 | 4.png | baseColor | 836×96 | yes | WebP lossless (exact) | 120 | 75 | -37% | identical | identical |
| 25 | detail_radiator1.png | baseColor | 512×256 | yes | WebP lossless (exact) | 103 | 71 | -31% | identical | identical |
| 26 | T_Engine_D | baseColor | 512×512 | yes | WebP lossless (exact) | 98 | 63 | -36% | identical | identical |
| 27 | Koenigsegg_Gemera_2025_Wheel1A_DiffuseAOSO | baseColor | 512×512 | yes | WebP lossless (exact) | 80 | 45 | -44% | identical | identical |
| 28 | T_Logo_N | normal | 256×256 | yes | WebP lossless | 76 | 54 | -29% | identical | identical |
| 29 | T_Dashboard_E | baseColor | 512×512 | yes | WebP lossless (exact) | 76 | 46 | -40% | identical | identical |
| 30 | T_Cabin_Grid_A_D | baseColor | 256×256 | yes | WebP lossless (exact) | 54 | 29 | -46% | identical | identical |
| 31 | Koenigsegg_Gemera_2025_Wheel1A_Normal | normal | 512×512 | yes | WebP lossless | 52 | 32 | -39% | identical | identical |
| 32 | bolts_d | baseColor | 256×256 | yes | WebP lossless (exact) | 51 | 33 | -35% | identical | identical |
| 33 | Image_33 | normal | 256×256 | no | WebP lossless | 32 | 26 | -18% | identical | identical |
| 34 | T_Grid_C_D | baseColor | 256×256 | yes | WebP lossless (exact) | 31 | 7 | -77% | identical | identical |
| 35 | Image_29 | baseColor | 256×256 | no | WebP lossless (q95 rejected) (32.44 dB) | 31 | 18 | -40% | identical | identical |
| 36 | T_Logo_D | baseColor | 256×256 | yes | WebP lossless (exact) | 27 | 17 | -36% | identical | identical |
| 37 | Image_31 | normal | 256×256 | no | WebP lossless | 24 | 21 | -10% | identical | identical |
| 38 | seatbelt_001_b | baseColor | 256×256 | yes | WebP lossless (exact) | 21 | 9 | -55% | identical | identical |
| 39 | Untitled | baseColor | 1024×1024 | yes | WebP lossless (exact) | 20 | 0 | -100% | identical | identical |
| 40 | stich | baseColor | 128×128 | yes | WebP lossless (exact) | 20 | 14 | -29% | identical | identical |
| 41 | Koenigsegg_Logo_New_horizontal_white_transparent-013349 | baseColor | 1755×723 | yes | WebP lossless (exact) | 17 | 14 | -18% | identical | identical |
| 42 | tc-carbon-02 | baseColor | 128×128 | yes | WebP lossless (exact) | 9 | 4 | -57% | identical | identical |
| 43 | 5 | baseColor | 1024×942 | yes | WebP lossless (exact) | 6 | 0 | -99% | identical | identical |
| 44 | T_Grid_B_D | baseColor | 128×128 | yes | WebP lossless (exact) | 5 | 2 | -57% | identical | identical |
| 45 | Exh | baseColor | 1246×858 | no | WebP q95 | 5 | 2 | -61% | identical | identical |
| 46 | Indicator | baseColor | 1246×858 | no | WebP q95 | 5 | 2 | -60% | 52.9 dB | 52.9 dB |
| 47 | 1 | baseColor | 1024×942 | no | WebP q95 | 5 | 2 | -64% | 52.9 dB | 52.9 dB |
| 48 | stich_003 | baseColor | 128×128 | yes | WebP lossless (exact) | 5 | 3 | -35% | identical | identical |
| 49 | TailLight | baseColor | 1246×858 | no | WebP q95 | 5 | 2 | -57% | 52.9 dB | 52.9 dB |
| 50 | Image_30 | metallicRoughness | 256×256 | no | WebP lossless | 4 | 3 | -32% | identical | identical |
| 51 | Global_Texture_Carbon1_Normal | normal | 128×128 | yes | WebP lossless | 3 | 1 | -82% | identical | identical |
| 52 | Image | specularColor | 256×256 | no | WebP lossless | 3 | 0 | -88% | identical | identical |
| 53 | Image | specularColor | 256×256 | no | WebP lossless | 2 | 0 | -93% | identical | identical |
| 54 | Image_32 | baseColor | 256×256 | no | WebP q95 | 2 | 1 | -35% | 46.84 dB | 46.84 dB |
| 55 | stitch_002_diff | baseColor | 64×64 | yes | WebP lossless (exact) | 1 | 0 | -67% | identical | identical |
| 56 | common_carbon05_black_diff | baseColor | 128×128 | no | Kept original | 1 | 1 | 0% | identical | identical |

**Merged duplicates:** `Glass`, `Badge`, `12` and `2` → `Untitled`;
`Image_3` → `black-leather_albedo`; `jesko_int_symbol_badge` → `jesko_int_symbol_badge.png`.

## 5. Verification

### 5.1 Structural verification

This was an independent check that parses both GLB files byte by byte, without
glTF-Transform, so the optimiser wasn't checking its own work.

| Check | Result |
|---|---|
| Mesh, primitive, node, material, sampler, triangle and vertex counts | ✅ identical |
| Vertex and index buffers | ✅ **byte-identical**: 4,564 buffers, 34.69 MB compared, 0 mismatches |
| Scene graph (node names, transforms, hierarchy, mesh per node, material per primitive) | ✅ identical |
| All 111 material definitions (factors, alpha mode, double-sided, clearcoat, IOR, specular, texture slots, texCoord, sampler) | ✅ identical |
| Animations, skins, cameras | ✅ identical (none present) |
| Texture dimensions | ✅ all unchanged |
| Lossless and kept textures (46) | ✅ pixel-identical |
| Lossy textures (10) | ✅ all ≥ 45 dB (45.81–52.90 dB; `Exh` turned out identical), alpha unchanged |
| Extensions | ✅ only `EXT_texture_webp` added |

Differences found and explained:

- `asset.generator` now says `glTF-Transform v4.5.1` instead of `Khronos glTF Blender I/O v3.6.28`. It's only a label.
- The single sampler now states `wrapS`/`wrapT = 10497` (REPEAT) explicitly. The
  original left them out, and the glTF 2.0 specification makes 10497 the default,
  so the behaviour is identical.
- The JSON keys inside materials are in a different order. Key order has no meaning in glTF.

### 5.2 Loading in Three.js and GPU texture check

The harness ran in headless Chromium 158 (software WebGL: ANGLE / SwiftShader)
with **Three.js 0.187.0**, the same version as the concept.

- Both files load through `GLTFLoader`, using `ImageBitmapLoader`, which is the
  path real browsers take: 434 meshes each, with an identical bounding box of
  2.220 × 1.210 × 4.633 m.
- Load time in this harness: original about 0.7–0.8 s, optimised about 0.64–0.67 s,
  served from local disk.
- **GPU readback:** every texture was read back from WebGL exactly as uploaded.
  - 46 of 46 lossless or kept textures are byte-identical.
  - The 10 lossy ones measure the same PSNR as at file level.
  - No colour-space changes: 45 colour maps and 2 specular colour maps are sRGB;
    8 normal maps and 1 roughness map have no colour space.
  - No alpha differences.
- The only console messages were "GPU stall due to ReadPixels", which come from
  the harness's own readback, not from either model.

### 5.3 Khronos glTF Validator (2.0.0-dev.3.10)

| | Errors | Warnings | Infos |
|---|---:|---:|---:|
| Original | 0 | 50 | 2,720 |
| Optimised | **0** | **47** | 2,720 |

Every warning and info in the optimised file also appears in the original
(47 × `MESH_PRIMITIVE_GENERATED_TANGENT_SPACE`, 2,675 × `UNUSED_OBJECT`,
25 × `NODE_EMPTY`, 20 × `IMAGE_NPOT_DIMENSIONS`). The 3 warnings that disappeared
were `IMAGE_FEATURES_UNSUPPORTED` on the three PNGs with embedded ICC profiles.

### 5.4 Visual comparison

**Method**
- Both files were rendered with identical cameras, lights (white key spot, red
  spot and red point light as in the concept, ambient light, a camera headlight
  and a RoomEnvironment map), ACES tone mapping, sRGB output and a 1280×800 canvas.
- 7 whole-car views, 4 close-ups with the whole car visible, and 10 material
  studies that show only the meshes using a given material.
- The meshes for each study were chosen on the original and then reused by index
  for the other renders. Choosing them by texture name would have selected
  different meshes, because merged textures take their twin's name.
- The original was rendered **twice** to measure the noise floor. In the final
  run the noise floor was identical everywhere except the top view (81.5 dB).

| View | Meshes shown | Optimised vs original (PSNR) | Max pixel difference | Pixels changed by >2 | Noise floor (original vs original) | Sheet |
|---|---:|---|---:|---:|---|---|
| 01-front | 434 | **identical** | 0 | 0% | identical | [view](jesko-model-optimisation/01-front.jpg) |
| 02-front-three-quarter | 434 | 72.63 dB | 21 | 0.001% | identical | [view](jesko-model-optimisation/02-front-three-quarter.jpg) |
| 03-side-left | 434 | 68.92 dB | 47 | 0% | identical | [view](jesko-model-optimisation/03-side-left.jpg) |
| 04-side-right | 434 | 69.98 dB | 3 | 0% | identical | [view](jesko-model-optimisation/04-side-right.jpg) |
| 05-rear-three-quarter | 434 | 69.96 dB | 41 | 0% | identical | [view](jesko-model-optimisation/05-rear-three-quarter.jpg) |
| 06-rear | 434 | 82.65 dB | 2 | 0% | identical | [view](jesko-model-optimisation/06-rear.jpg) |
| 07-top | 434 | 108.23 dB | 1 | 0% | 81.53 dB | [view](jesko-model-optimisation/07-top.jpg) |
| 10-paint-front-quarter | 434 | 66.56 dB | 16 | 0.019% | identical | [view](jesko-model-optimisation/10-paint-front-quarter.jpg) |
| 11-wheel-caliper-sidewall | 11 | 80.39 dB | 2 | 0% | identical | [view](jesko-model-optimisation/11-wheel-caliper-sidewall.jpg) |
| 12-mirror | 3 | 74.53 dB | 33 | 0.001% | identical | [view](jesko-model-optimisation/12-mirror.jpg) |
| 13-tail-lights-exhaust | 4 | 80.05 dB | 2 | 0% | identical | [view](jesko-model-optimisation/13-tail-lights-exhaust.jpg) |
| 20-paint-clearcoat | 13 | **identical** | 0 | 0% | identical | [view](jesko-model-optimisation/20-paint-clearcoat.jpg) |
| 21-carbon-fibre | 35 | **identical** | 0 | 0% | identical | [view](jesko-model-optimisation/21-carbon-fibre.jpg) |
| 22-leather-interior | 16 | **identical** | 0 | 0% | identical | [view](jesko-model-optimisation/22-leather-interior.jpg) |
| 23-glass | 10 | **identical** | 0 | 0% | identical | [view](jesko-model-optimisation/23-glass.jpg) |
| 24-mirrors | 3 | **identical** | 0 | 0% | identical | [view](jesko-model-optimisation/24-mirrors.jpg) |
| 25-badges-logos | 39 | **identical** | 0 | 0% | identical | [view](jesko-model-optimisation/25-badges-logos.jpg) |
| 26-stickers-decals | 9 | **identical** | 0 | 0% | identical | [view](jesko-model-optimisation/26-stickers-decals.jpg) |
| 27-cockpit-screens-gauges | 4 | 78.57 dB | 2 | 0% | identical | [view](jesko-model-optimisation/27-cockpit-screens-gauges.jpg) |
| 28-wheel-textures | 12 | 73.43 dB | 3 | 0% | identical | [view](jesko-model-optimisation/28-wheel-textures.jpg) |
| 29-engine-heatshield | 102 | 66.64 dB | 3 | 0.001% | identical | [view](jesko-model-optimisation/29-engine-heatshield.jpg) |

**Findings, from inspecting the sheets**

- Paint (clearcoat), carbon fibre, leather, glass, mirrors, badges, logos,
  stickers and decals all render **pixel-identically**.
- The small differences in the whole-car views sit on the **tyre sidewalls and
  wheels**, from the lossy `sidewall` (49.9 dB) and `caliper` (45.8 dB) textures,
  with faint traces on `screen` in the cockpit. At normal scale they can't be seen.
  At most 0.019 % of pixels changed by more than 2 out of 255.
- No change in colour, brightness, reflections, transparency or texture placement
  was found.

Each sheet shows **original | optimised | difference × 8**.

## 6. Limitations

- The rendering used **software WebGL (SwiftShader)**, not a real graphics card.
  Texture decoding and the GPU readback are exact, but a real GPU may filter
  textures slightly differently. The comparison is still fair, because both files
  went through the same renderer.
- The harness lighting is a neutral comparison studio, not the final Jesko scene.
  The concept's fog, plinth, reflective floor and the material tweaks it applies
  in code (for example the glass opacity) will be added in Stage 5.
- 10 colour textures are visually lossless, **not** pixel-identical. Their
  quality is listed in section 4.1.
- Three.js decides colour spaces by material slot and ignores embedded colour
  profiles. That's why stripping the three ICC profiles changes nothing in
  Three.js. A viewer that applies embedded profiles could have shown those three
  original PNGs very slightly differently.
- The 47 tangent-space warnings already existed in the original. Three.js
  computes tangents in the shader, so they don't affect this site.

## 7. Tools used

All tools were installed in a temporary folder **outside the Laravel project**.
Nothing was added to `composer.json` or `package.json`.

| Tool | Version | Used for |
|---|---|---|
| @gltf-transform/core, extensions | 4.5.1 | Reading and writing the GLB, merging duplicates |
| sharp (libvips / libwebp) | 0.35.5 | WebP encoding and decoding |
| pngjs | 7.0.0 | Decoding PNGs without colour management |
| gltf-validator (Khronos) | 2.0.0-dev.3.10 | Validation |
| three | 0.187.0 | GLTFLoader loading and rendering |
| Playwright + Chromium | 1.65.0 / 158 | Headless rendering |

The two main scripts are kept in `docs/jesko-model-optimisation/tools/` for
reference:

- `optimise-jesko.cjs` applies the rule.
- `verify-structure.cjs` is the independent structural check.

They aren't part of the application and need the packages above installed
separately.
