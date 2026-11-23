/**
 * The exhibition studio around a vehicle: background, fog, lights, the plinth
 * with its red ring, and the two side walls (concept: the Studio component in
 * src/components/three/Vehicle3DExperience.tsx). Every value is copied from
 * the concept.
 *
 * The plinth, ring, walls and vehicle sit inside one group, the "frame", which
 * turns slowly (by up to 0.22 rad) as the visitor scrolls.
 */
import * as THREE from 'three';

/** How far the frame turns over the whole scroll, in radians. */
export const FRAME_TURN = 0.22;
/** The side walls stand at ±WALL_X. */
export const WALL_X = 3.25;
/** Height of the plinth's top surface (cylinder centred at 0.12, 0.18 high). */
export const PLINTH_TOP = 0.21;

/**
 * Adds the studio to the scene. Returns:
 *   frame          the turning group (add the vehicle to it)
 *   keyLight       the white spotlight that casts shadows
 *   wallMaterials  the materials of the two side walls [left, right]
 *   update()       call once per animation frame
 * The Jesko experience adjusts keyLight and wallMaterials to its own values.
 */
export function createStudioRoom(scene) {
    scene.background = new THREE.Color('#050505');
    scene.fog = new THREE.Fog('#050505', 8, 26);

    // Lights. Two of them grow brighter as the visitor scrolls (see update()).
    const ambientLight = new THREE.AmbientLight(0xffffff, 0.16);

    const keyLight = new THREE.SpotLight('#f1f1ed', 55);
    keyLight.position.set(4, 7, 5);
    keyLight.angle = 0.5;
    keyLight.penumbra = 1;
    keyLight.castShadow = true; // the only light that casts shadows

    const redLight = new THREE.SpotLight('#8d1212', 35);
    redLight.position.set(-5, 4, -3);
    redLight.angle = 0.65;
    redLight.penumbra = 1;

    const backLight = new THREE.PointLight('#a31c1b', 18);
    backLight.position.set(0, 1, -5);

    scene.add(ambientLight, keyLight, redLight, backLight);

    // The frame: plinth, red ring and side walls (and later the vehicle).
    const frame = new THREE.Group();

    const plinth = new THREE.Mesh(
        new THREE.CylinderGeometry(3.7, 3.9, 0.18, 96),
        new THREE.MeshStandardMaterial({ color: '#111', metalness: 0.65, roughness: 0.28 }),
    );
    plinth.position.y = 0.12;
    plinth.receiveShadow = true;

    const ring = new THREE.Mesh(
        new THREE.TorusGeometry(3.1, 0.018, 12, 128),
        // toneMapped: false keeps the red at full strength.
        new THREE.MeshBasicMaterial({ color: '#a31c1b', toneMapped: false }),
    );
    ring.position.y = 0.28;
    ring.rotation.x = Math.PI / 2;

    frame.add(plinth, ring);

    const wallMaterials = [];
    for (const side of [-1, 1]) {
        const material = new THREE.MeshStandardMaterial({ color: '#252525', metalness: 0.9, roughness: 0.2 });
        wallMaterials.push(material);
        const wall = new THREE.Mesh(new THREE.BoxGeometry(0.035, 5.2, 6.8), material);
        const holder = new THREE.Group(); // positioned group, as in the concept
        holder.position.set(side * WALL_X, 2.6, 0);
        holder.add(wall);
        frame.add(holder);
    }

    scene.add(frame);

    /**
     * progress: scroll progress through the section (0–1)
     * delta:    seconds since the previous frame
     */
    function update(progress, delta) {
        ambientLight.intensity = 0.16 + progress * 0.12;
        redLight.intensity = 35 + progress * 20;
        // Ease the frame towards its target angle instead of jumping there.
        frame.rotation.y += (progress * FRAME_TURN - frame.rotation.y) * Math.min(1, delta * 3);
    }

    return { frame, keyLight, wallMaterials, update };
}
