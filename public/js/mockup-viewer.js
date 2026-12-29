import { placementEditor } from './placement-editor.js';
const page = document.querySelector('#mockup');
const area = { width: Number(page.dataset.width), height: Number(page.dataset.height) };
const artwork = { width: Number(page.dataset.artWidth), height: Number(page.dataset.artHeight) };
const initial = JSON.parse(page.dataset.placement);
const image = page.querySelector('[data-artwork]');
const canvas = page.querySelector('[data-print-area]');
const context = canvas.getContext('2d');
const form = page.querySelector('[data-placement-form]');
const placementStatus = page.querySelector('[data-placement-status]');
const previewStatus = page.querySelector('[data-preview-status]');
const viewport = page.querySelector('[data-viewer]');
const pixelRatio = 960 / Math.max(area.width, area.height);
canvas.width = Math.max(1, Math.round(area.width * pixelRatio));
canvas.height = Math.max(1, Math.round(area.height * pixelRatio));
let renderModel;
let loaded = false;

const guide = page.querySelector('[data-print-guide]');
const fields = form?.elements;
const box = {
    width: Number(page.dataset.printWidth),
    height: Number(page.dataset.printHeight),
};

function fitArtwork() {
    if (!fields.print_width.validity.valid || !fields.print_height.validity.valid ||
        !Number.isFinite(fields.rotation.valueAsNumber)) return;
    const angle = fields.rotation.valueAsNumber * Math.PI / 180;
    const cos = Math.abs(Math.cos(angle));
    const sin = Math.abs(Math.sin(angle));
    const width = artwork.width * cos + artwork.height * sin;
    const height = artwork.width * sin + artwork.height * cos;
    const scale = Math.min(fields.print_width.valueAsNumber / width, fields.print_height.valueAsNumber / height);
    fields.scale.value = Math.min(10, Math.floor(scale * 1e6) / 1e6);
    fields.x.value = area.width / 2;
    fields.y.value = area.height / 2;
}

const editor = form && placementEditor(form, canvas, artwork, area, update);
const edgeTolerance = 0.000001;

function readPlacement() {
    if (!form) return initial;

    return {
        x: fields.x.valueAsNumber,
        y: fields.y.valueAsNumber,
        scale: fields.scale.valueAsNumber,
        rotation: fields.rotation.valueAsNumber,
    };
}

function fitsPrintArea(x, y, width, height, angle) {
    // The artwork rotates around its centre. Check the outermost corners.
    const cosine = Math.abs(Math.cos(angle));
    const sine = Math.abs(Math.sin(angle));
    const halfWidth = (cosine * width + sine * height) / 2;
    const halfHeight = (sine * width + cosine * height) / 2;

    return box.width <= area.width && box.height <= area.height &&
        Math.abs(x - area.width / 2) + halfWidth <= box.width / 2 + edgeTolerance &&
        Math.abs(y - area.height / 2) + halfHeight <= box.height / 2 + edgeTolerance;
}

function hasValidPrecision(value) {
    return Math.abs(value - Number(value.toFixed(6))) < 1e-9;
}

function update() {
    if (fields) {
        box.width = fields.print_width.valueAsNumber;
        box.height = fields.print_height.valueAsNumber;
    }
    guide.hidden = !(box.width > 0 && box.height > 0 && box.width <= area.width && box.height <= area.height);
    guide.style.width = (box.width / area.width * 100) + '%';
    guide.style.height = (box.height / area.height * 100) + '%';
    canvas.style.backgroundColor = fields?.shirt_color?.value || page.dataset.color;

    const { x, y, scale, rotation } = readPlacement();
    const angle = (rotation * Math.PI) / 180;
    const width = artwork.width * scale;
    const height = artwork.height * scale;
    const values = [x, y, scale, rotation];
    const finite = values.every(Number.isFinite);
    const valid =
        finite &&
        values.every(hasValidPrecision) &&
        x >= 0 &&
        y >= 0 &&
        scale >= 0.01 &&
        scale <= 10 &&
        Math.abs(rotation) <= 180 &&
        fitsPrintArea(x, y, width, height, angle);

    if (form) {
        form.querySelector('button[type=submit]').disabled = !valid || !loaded;
        placementStatus.textContent = valid
            ? 'Artwork fits inside the printable area.'
            : 'Keep the artwork inside the printable area. Use up to six decimal places, scale 0.01 to 10, and rotation −180° to 180°.';
        canvas.dataset.invalid = String(!valid);
    }

    drawArtwork(x, y, width, height, angle, loaded && finite && scale > 0);
    editor?.refresh(valid && loaded);
    renderModel?.();
}

function drawArtwork(x, y, width, height, angle, canDraw) {
    context.clearRect(0, 0, canvas.width, canvas.height);
    if (canDraw) {
        context.save();
        context.scale(canvas.width / area.width, canvas.height / area.height);
        context.translate(x, y);
        context.rotate(angle);
        context.drawImage(image, -width / 2, -height / 2, width, height);
        context.restore();
    }
}

function enableKeyboardRotation(host, camera, controls, three) {
    host.tabIndex = 0;
    host.setAttribute('aria-label', '3D preview. Use arrow keys or drag to rotate.');
    host.addEventListener('keydown', (event) => {
        const turns = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
        if (!turns[event.key]) return;
        event.preventDefault();
        const [horizontal, vertical] = turns[event.key];
        const offset = camera.position.clone().sub(controls.target);
        const orbit = new three.Spherical().setFromVector3(offset);
        orbit.theta += horizontal * 0.15;
        orbit.phi += vertical * 0.15;
        camera.position.copy(offset.setFromSpherical(orbit.makeSafe()).add(controls.target));
        controls.update();
    });
}

async function enable3D() {
    if (!page.dataset.model) return;
    const host = document.createElement('canvas');
    const gl = host.getContext('webgl2', { antialias: true });
    if (!gl) return;

    const [three, { GLTFLoader }, { OrbitControls }] = await Promise.all([
        import('three'),
        import('../vendor/three/examples/jsm/loaders/GLTFLoader.js'),
        import('../vendor/three/examples/jsm/controls/OrbitControls.js'),
    ]);
    const { scene: product } = await new GLTFLoader().loadAsync(page.dataset.model);
    const surface = product.getObjectByName('PrintableSurface');
    if (!surface?.isMesh) throw new Error('Printable surface is missing.');

    const renderer = new three.WebGLRenderer({ canvas: host, context: gl, antialias: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    const scene = new three.Scene();
    scene.background = new three.Color('#ede9e2');
    scene.add(product, new three.HemisphereLight('#ffffff', '#746253', 2));
    const light = new three.DirectionalLight('#ffffff', 2);
    light.position.set(3, 4, 4);
    const rim = new three.DirectionalLight('#fff1df', 1.1);
    rim.position.set(-3, 2, -4);
    scene.add(rim);
    scene.add(light);

    const texture = new three.CanvasTexture(canvas);
    texture.flipY = false;
    texture.colorSpace = three.SRGBColorSpace;
    surface.material = new three.MeshBasicMaterial({
        map: texture,
        transparent: true,
        depthWrite: false,
        side: three.DoubleSide,
    });
    surface.renderOrder = 1;

    const camera = new three.PerspectiveCamera(32, 1, 0.01, 100);
    camera.position.set(1.7, 1.2, 4.1);
    const controls = new OrbitControls(camera, host);
    controls.enablePan = false;
    const views = page.querySelector('[data-views]');
    views.hidden = false;
    let animation;
    function stopTurn() {
        cancelAnimationFrame(animation);
    }
    controls.addEventListener('start', stopTurn);
    views.addEventListener('click', (event) => {
        if (!event.target.matches('[data-angle]')) return;
        stopTurn();
        const orbit = new three.Spherical().setFromVector3(camera.position.clone().sub(controls.target));
        const from = orbit.theta;
        const tilt = orbit.phi;
        const delta = Number(event.target.dataset.angle) * Math.PI / 180 - from;
        const turn = Math.atan2(Math.sin(delta), Math.cos(delta));
        const start = performance.now();
        function frame(now) {
            const p = Math.min(1, (now - start) / 500);
            const ease = p * p * (3 - 2 * p);
            orbit.theta = from + turn * ease;
            orbit.phi = tilt + (Math.PI / 2 - tilt) * ease;
            camera.position.setFromSpherical(orbit).add(controls.target);
            controls.update();
            if (p < 1) animation = requestAnimationFrame(frame);
        }
        animation = requestAnimationFrame(frame);
    });
    controls.minDistance = 2.6;
    controls.maxDistance = 8;
    enableKeyboardRotation(host, camera, controls, three);
    const render = () => renderer.render(scene, camera);
    controls.addEventListener('change', render);
    viewport.append(host);
    viewport.hidden = false;
    const resize = new ResizeObserver(() => {
        if (viewport.hidden) return;
        const { clientWidth, clientHeight } = viewport;
        if (!clientWidth || !clientHeight) return;
        renderer.setSize(clientWidth, clientHeight, false);
        camera.aspect = clientWidth / clientHeight;
        camera.updateProjectionMatrix();
        render();
    });
    resize.observe(viewport);
    host.addEventListener('webglcontextlost', () => {
        stopTurn();
        views.hidden = true;
        resize.disconnect();
        viewport.hidden = true;
        renderModel = null;
        previewStatus.textContent = 'Showing 2D printable area.';
    });
    const fabric = product.getObjectByName('Cotton');
    renderModel = () => {
        if (fabric && page.dataset.color) {
            fabric.material.color.set(fields?.shirt_color?.value || page.dataset.color);
        }
        texture.needsUpdate = true;
        render();
    };
    previewStatus.textContent = 'Drag or use arrow keys to rotate the 3D preview.';
}

form?.addEventListener('input', (event) => {
    if (event.target === fields.print_width || event.target === fields.print_height) fitArtwork();
    update();
});
form?.querySelector('[data-fit]').addEventListener('click', () => {
    fitArtwork();
    update();
    editor.commit();
});
form?.querySelector('[data-reset]').addEventListener('click', () => {
    fields.print_width.value = area.width;
    fields.print_height.value = area.height;
    fitArtwork();
    update();
    editor.commit();
});
update();
try {
    await image.decode();
    loaded = true;
    image.hidden = true;
    update();
    await enable3D();
} catch (error) {
    previewStatus.textContent = loaded
        ? 'Showing 2D printable area.'
        : 'The artwork preview could not be loaded.';
    console.warn('Mockup preview:', error);
}
