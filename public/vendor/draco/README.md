# Draco decoder (served locally)

`draco_wasm_wrapper.js` and `draco_decoder.wasm` are copied unchanged from the
installed `three` package (version 0.187.0):

    node_modules/three/examples/jsm/libs/draco/gltf/

Three.js' `DRACOLoader` loads them at runtime from `/vendor/draco/` to display
models compressed with `KHR_draco_mesh_compression`
(see `resources/js/three/model-loader.js`). They are served from this site,
never from an external CDN.

If `three` is ever upgraded, copy these two files again from the new version.
