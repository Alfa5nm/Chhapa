const wbApp = document.querySelector('#wb-app');

if (wbApp) {
    const canvas = document.querySelector('#wb-canvas');
    const ctx = canvas.getContext('2d');
    const projectW = Math.max(10, Number(wbApp.dataset.width) || 210);
    const projectH = Math.max(10, Number(wbApp.dataset.height) || 90);
    const saveUrl = wbApp.dataset.saveUrl;
    const assetUploadUrl = wbApp.dataset.assetUploadUrl;
    const versionSaveUrl = wbApp.dataset.versionSaveUrl;

    const titleInput = document.querySelector('#wb-title');
    const headingTitle = document.querySelector('#wb-heading-title');
    const statusEl = document.querySelector('#wb-status');
    const saveBtn = document.querySelector('#wb-save');
    const saveVersionBtn = document.querySelector('#wb-save-version');
    const emptySelection = document.querySelector('#wb-empty-selection');
    const inspectorFields = document.querySelector('#wb-inspector-fields');
    const selectedKindEl = document.querySelector('#wb-selected-kind');
    const contentLabel = document.querySelector('#wb-content-label');
    const contentInput = document.querySelector('#wb-el-content');
    const shapeLabel = document.querySelector('#wb-shape-label');
    const shapeSelect = document.querySelector('#wb-el-shape');
    const colorPicker = document.querySelector('#wb-el-color-picker');
    const colorHex = document.querySelector('#wb-el-color-hex');
    const xInput = document.querySelector('#wb-el-x');
    const yInput = document.querySelector('#wb-el-y');
    const wInput = document.querySelector('#wb-el-width');
    const hInput = document.querySelector('#wb-el-height');
    const rotInput = document.querySelector('#wb-el-rotation');
    const fontLabel = document.querySelector('#wb-font-label');
    const fontInput = document.querySelector('#wb-el-font-size');
    const layersList = document.querySelector('#wb-layers');

    const MAX_CANVAS_W = 680;
    const MAX_CANVAS_H = 500;
    const scale = Math.min(MAX_CANVAS_W / projectW, MAX_CANVAS_H / projectH);
    canvas.width = Math.round(projectW * scale);
    canvas.height = Math.round(projectH * scale);

    let elements = JSON.parse(wbApp.dataset.elements || '[]').map(normalizeElement);
    let assets = JSON.parse(wbApp.dataset.assets || '[]');
    const assetImageCache = new Map();
    let selectedIndex = elements.length > 0 ? 0 : -1;
    let dragState = null;

    function loadAssetImage(assetId) {
        if (!assetId) return null;
        if (assetImageCache.has(assetId)) {
            return assetImageCache.get(assetId);
        }
        const meta = assets.find((a) => Number(a.id) === Number(assetId) && a.is_raster);
        if (!meta) return null;

        const entry = { img: new Image(), loaded: false };
        entry.img.onload = () => {
            entry.loaded = true;
            render();
        };
        entry.img.src = meta.preview_url;
        assetImageCache.set(assetId, entry);
        return entry;
    }

    elements.forEach((el) => {
        if (el.kind === 'image' && el.design_asset_id) {
            loadAssetImage(el.design_asset_id);
        }
    });

    function normalizeElement(el) {
        return {
            id: el.id ?? null,
            design_asset_id: el.design_asset_id ?? null,
            color_palette_id: el.color_palette_id ?? null,
            kind: el.kind || 'text',
            x: Number(el.x ?? 10),
            y: Number(el.y ?? 10),
            width: Math.max(1, Number(el.width ?? 40)),
            height: Math.max(1, Number(el.height ?? 20)),
            rotation: Number(el.rotation ?? 0),
            color: normalizeHex(el.color || '#27241F'),
            font_size: el.font_size !== null && el.font_size !== undefined ? Number(el.font_size) : (el.kind === 'text' ? 16 : null),
            content: el.content ?? '',
        };
    }

    function normalizeHex(hex) {
        const cleaned = String(hex).trim().toUpperCase();
        return /^#[0-9A-F]{6}$/.test(cleaned) ? cleaned : '#27241F';
    }

    function markDirty(text = 'Unsaved changes') {
        statusEl.textContent = text;
        statusEl.classList.remove('error');
    }

    function render() {
        ctx.clearRect(0, 0, canvas.width, canvas.height);

        // White printable surface
        ctx.fillStyle = '#fffdf8';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        // Subtle 10mm reference grid
        ctx.strokeStyle = '#efe7da';
        ctx.lineWidth = 1;
        for (let gx = 10; gx < projectW; gx += 10) {
            const px = Math.round(gx * scale) + 0.5;
            ctx.beginPath();
            ctx.moveTo(px, 0);
            ctx.lineTo(px, canvas.height);
            ctx.stroke();
        }
        for (let gy = 10; gy < projectH; gy += 10) {
            const py = Math.round(gy * scale) + 0.5;
            ctx.beginPath();
            ctx.moveTo(0, py);
            ctx.lineTo(canvas.width, py);
            ctx.stroke();
        }

        elements.forEach((el, index) => {
            drawElement(el, index === selectedIndex);
        });
    }

    function drawElement(el, isSelected) {
        const px = el.x * scale;
        const py = el.y * scale;
        const pw = el.width * scale;
        const ph = el.height * scale;
        const cx = px + pw / 2;
        const cy = py + ph / 2;

        ctx.save();
        ctx.translate(cx, cy);
        ctx.rotate((el.rotation * Math.PI) / 180);
        ctx.translate(-pw / 2, -ph / 2);

        if (el.kind === 'shape') {
            ctx.fillStyle = el.color;
            ctx.strokeStyle = el.color;
            if (el.content === 'circle') {
                ctx.beginPath();
                ctx.ellipse(pw / 2, ph / 2, pw / 2, ph / 2, 0, 0, Math.PI * 2);
                ctx.fill();
            } else if (el.content === 'line') {
                ctx.lineWidth = Math.max(2, ph * 0.25);
                ctx.beginPath();
                ctx.moveTo(0, ph / 2);
                ctx.lineTo(pw, ph / 2);
                ctx.stroke();
            } else {
                ctx.fillRect(0, 0, pw, ph);
            }
        } else if (el.kind === 'image') {
            const cached = el.design_asset_id ? loadAssetImage(el.design_asset_id) : null;
            if (cached && cached.loaded) {
                ctx.drawImage(cached.img, 0, 0, pw, ph);
            } else {
                ctx.fillStyle = '#ede4d5';
                ctx.fillRect(0, 0, pw, ph);
                ctx.strokeStyle = el.color;
                ctx.lineWidth = 2;
                ctx.strokeRect(1, 1, Math.max(1, pw - 2), Math.max(1, ph - 2));
                ctx.fillStyle = el.color;
                ctx.font = `600 ${Math.max(11, Math.round(scale * 6))}px "DM Sans", sans-serif`;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(el.content || 'Image placeholder', pw / 2, ph / 2, Math.max(10, pw - 8));
            }
        } else {
            const fontSizePx = Math.max(10, Math.round((el.font_size || 16) * scale * 0.65));
            ctx.fillStyle = el.color;
            ctx.font = `600 ${fontSizePx}px "DM Sans", sans-serif`;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'top';
            ctx.fillText(el.content || 'Text', 2, 2, Math.max(10, pw));
        }

        if (isSelected) {
            ctx.strokeStyle = '#842e25';
            ctx.lineWidth = 2;
            ctx.setLineDash([5, 4]);
            ctx.strokeRect(-2, -2, pw + 4, ph + 4);
        }

        ctx.restore();
    }

    function syncInspector() {
        renderLayers();

        if (selectedIndex < 0 || selectedIndex >= elements.length) {
            emptySelection.hidden = false;
            inspectorFields.hidden = true;
            return;
        }

        const el = elements[selectedIndex];
        emptySelection.hidden = true;
        inspectorFields.hidden = false;
        selectedKindEl.textContent = el.kind.toUpperCase();

        const isShape = el.kind === 'shape';
        contentLabel.hidden = isShape;
        shapeLabel.hidden = !isShape;
        fontLabel.hidden = el.kind !== 'text';

        if (isShape) {
            shapeSelect.value = ['rect', 'circle', 'line'].includes(el.content) ? el.content : 'rect';
        } else {
            contentInput.value = el.content || '';
        }

        colorPicker.value = el.color;
        colorHex.value = el.color;
        xInput.value = Number(el.x.toFixed(1));
        yInput.value = Number(el.y.toFixed(1));
        wInput.value = Number(el.width.toFixed(1));
        hInput.value = Number(el.height.toFixed(1));
        rotInput.value = Number(el.rotation.toFixed(0));
        fontInput.value = el.font_size ?? 16;
    }

    function renderLayers() {
        layersList.replaceChildren();
        if (elements.length === 0) {
            const li = document.createElement('li');
            li.className = 'muted';
            li.textContent = 'No elements yet.';
            layersList.append(li);
            return;
        }

        elements.forEach((el, index) => {
            const li = document.createElement('li');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = index === selectedIndex ? 'wb-layer-btn active' : 'wb-layer-btn';
            const label = el.kind === 'shape' ? `Shape (${el.content || 'rect'})` : `${el.kind}: ${el.content || 'Untitled'}`;
            btn.textContent = `${index + 1}. ${label}`;
            btn.addEventListener('click', () => {
                selectedIndex = index;
                render();
                syncInspector();
            });
            li.append(btn);
            layersList.append(li);
        });
    }

    function addElement(kind, defaults) {
        if (elements.length >= 100) {
            statusEl.textContent = 'Maximum 100 elements reached.';
            statusEl.classList.add('error');
            return;
        }

        elements.push(normalizeElement({ kind, ...defaults }));
        selectedIndex = elements.length - 1;
        markDirty();
        render();
        syncInspector();
    }

    function canvasCoords(event) {
        const rect = canvas.getBoundingClientRect();
        return {
            xMm: ((event.clientX - rect.left) * (canvas.width / rect.width)) / scale,
            yMm: ((event.clientY - rect.top) * (canvas.height / rect.height)) / scale,
        };
    }

    function hitTest(xMm, yMm) {
        for (let i = elements.length - 1; i >= 0; i--) {
            const el = elements[i];
            if (xMm >= el.x && xMm <= el.x + el.width && yMm >= el.y && yMm <= el.y + el.height) {
                return i;
            }
        }
        return -1;
    }

    canvas.addEventListener('pointerdown', (event) => {
        const { xMm, yMm } = canvasCoords(event);
        const hit = hitTest(xMm, yMm);
        selectedIndex = hit;
        if (hit >= 0) {
            const el = elements[hit];
            dragState = { index: hit, offsetX: xMm - el.x, offsetY: yMm - el.y };
            canvas.setPointerCapture(event.pointerId);
        }
        render();
        syncInspector();
    });

    canvas.addEventListener('pointermove', (event) => {
        if (!dragState) {
            return;
        }
        const { xMm, yMm } = canvasCoords(event);
        const el = elements[dragState.index];
        el.x = Math.round((xMm - dragState.offsetX) * 2) / 2;
        el.y = Math.round((yMm - dragState.offsetY) * 2) / 2;
        markDirty();
        render();
        syncInspector();
    });

    canvas.addEventListener('pointerup', (event) => {
        if (dragState && canvas.hasPointerCapture(event.pointerId)) {
            canvas.releasePointerCapture(event.pointerId);
        }
        dragState = null;
    });

    canvas.addEventListener('keydown', (event) => {
        if (selectedIndex < 0) {
            return;
        }
        const step = event.shiftKey ? 0.5 : 2;
        const el = elements[selectedIndex];
        let moved = true;

        if (event.key === 'ArrowLeft') el.x -= step;
        else if (event.key === 'ArrowRight') el.x += step;
        else if (event.key === 'ArrowUp') el.y -= step;
        else if (event.key === 'ArrowDown') el.y += step;
        else moved = false;

        if (moved) {
            event.preventDefault();
            markDirty();
            render();
            syncInspector();
        }
    });

    document.querySelector('#wb-add-text').addEventListener('click', () => {
        addElement('text', {
            x: Math.round(projectW * 0.2),
            y: Math.round(projectH * 0.35),
            width: 80,
            height: 18,
            font_size: 18,
            color: '#27241F',
            content: 'New text',
        });
    });

    document.querySelector('#wb-add-rect').addEventListener('click', () => {
        addElement('shape', {
            x: Math.round(projectW * 0.25),
            y: Math.round(projectH * 0.25),
            width: 50,
            height: 30,
            color: '#842E25',
            content: 'rect',
        });
    });

    document.querySelector('#wb-add-circle').addEventListener('click', () => {
        addElement('shape', {
            x: Math.round(projectW * 0.3),
            y: Math.round(projectH * 0.25),
            width: 36,
            height: 36,
            color: '#842E25',
            content: 'circle',
        });
    });

    document.querySelector('#wb-add-line').addEventListener('click', () => {
        addElement('shape', {
            x: Math.round(projectW * 0.2),
            y: Math.round(projectH * 0.5),
            width: 80,
            height: 6,
            color: '#27241F',
            content: 'line',
        });
    });

    document.querySelector('#wb-add-image').addEventListener('click', () => {
        addElement('image', {
            x: Math.round(projectW * 0.25),
            y: Math.round(projectH * 0.2),
            width: 60,
            height: 45,
            color: '#63594E',
            content: 'Logo / artwork',
        });
    });

    titleInput.addEventListener('input', () => {
        headingTitle.textContent = titleInput.value.trim() || 'Untitled design';
        markDirty();
    });

    contentInput.addEventListener('input', () => {
        if (selectedIndex < 0) return;
        elements[selectedIndex].content = contentInput.value;
        markDirty();
        render();
        renderLayers();
    });

    shapeSelect.addEventListener('change', () => {
        if (selectedIndex < 0) return;
        elements[selectedIndex].content = shapeSelect.value;
        markDirty();
        render();
        renderLayers();
    });

    colorPicker.addEventListener('input', () => {
        if (selectedIndex < 0) return;
        const hex = normalizeHex(colorPicker.value);
        elements[selectedIndex].color = hex;
        colorHex.value = hex;
        markDirty();
        render();
    });

    colorHex.addEventListener('change', () => {
        if (selectedIndex < 0) return;
        const hex = normalizeHex(colorHex.value);
        elements[selectedIndex].color = hex;
        colorPicker.value = hex;
        colorHex.value = hex;
        markDirty();
        render();
    });

    function bindNumeric(input, key, minVal) {
        input.addEventListener('input', () => {
            if (selectedIndex < 0) return;
            const parsed = Number(input.value);
            if (!Number.isFinite(parsed)) return;
            elements[selectedIndex][key] = minVal !== null ? Math.max(minVal, parsed) : parsed;
            markDirty();
            render();
        });
    }

    bindNumeric(xInput, 'x', null);
    bindNumeric(yInput, 'y', null);
    bindNumeric(wInput, 'width', 1);
    bindNumeric(hInput, 'height', 1);
    bindNumeric(rotInput, 'rotation', null);
    bindNumeric(fontInput, 'font_size', 6);

    document.querySelector('#wb-bring-forward').addEventListener('click', () => {
        if (selectedIndex < 0 || selectedIndex >= elements.length - 1) return;
        const [item] = elements.splice(selectedIndex, 1);
        selectedIndex += 1;
        elements.splice(selectedIndex, 0, item);
        markDirty();
        render();
        syncInspector();
    });

    document.querySelector('#wb-send-backward').addEventListener('click', () => {
        if (selectedIndex <= 0) return;
        const [item] = elements.splice(selectedIndex, 1);
        selectedIndex -= 1;
        elements.splice(selectedIndex, 0, item);
        markDirty();
        render();
        syncInspector();
    });

    document.querySelector('#wb-delete-el').addEventListener('click', () => {
        if (selectedIndex < 0) return;
        elements.splice(selectedIndex, 1);
        selectedIndex = elements.length > 0 ? Math.min(selectedIndex, elements.length - 1) : -1;
        markDirty();
        render();
        syncInspector();
    });

    saveBtn.addEventListener('click', async () => {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        saveBtn.disabled = true;
        statusEl.textContent = 'Saving...';
        statusEl.classList.remove('error');

        try {
            const response = await fetch(saveUrl, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    title: titleInput.value.trim(),
                    elements: elements,
                }),
            });

            const body = await response.json();
            if (!response.ok) {
                const firstError = body.errors ? Object.values(body.errors)[0]?.[0] : body.message;
                throw new Error(firstError || 'Could not save design.');
            }

            elements = (body.elements || []).map(normalizeElement);
            selectedIndex = elements.length > 0 ? Math.min(Math.max(selectedIndex, 0), elements.length - 1) : -1;
            headingTitle.textContent = body.title || titleInput.value;
            statusEl.textContent = 'Saved';
            render();
            syncInspector();
        } catch (err) {
            statusEl.textContent = err.message || 'Save failed';
            statusEl.classList.add('error');
        } finally {
            saveBtn.disabled = false;
        }
    });

    render();
    syncInspector();

    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

    document.querySelectorAll('.wb-swatch-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (selectedIndex < 0) {
                statusEl.textContent = 'Select an element first to apply a swatch.';
                return;
            }
            const hex = normalizeHex(btn.dataset.hex);
            elements[selectedIndex].color = hex;
            elements[selectedIndex].color_palette_id = Number(btn.dataset.paletteId) || null;
            colorPicker.value = hex;
            colorHex.value = hex;
            markDirty();
            render();
        });
    });

    document.querySelectorAll('.wb-apply-palette-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            statusEl.textContent = 'Applying palette...';
            statusEl.classList.remove('error');

            try {
                const response = await fetch(btn.dataset.applyUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify({}),
                });
                const body = await response.json();
                if (!response.ok) {
                    throw new Error(body.message || 'Could not apply palette.');
                }
                elements = (body.elements || []).map(normalizeElement);
                selectedIndex = elements.length > 0 ? Math.min(Math.max(selectedIndex, 0), elements.length - 1) : -1;
                statusEl.textContent = body.message || 'Palette applied';
                render();
                syncInspector();
            } catch (err) {
                statusEl.textContent = err.message || 'Palette apply failed';
                statusEl.classList.add('error');
            } finally {
                btn.disabled = false;
            }
        });
    });

    function placeAssetOnCanvas(assetId, name) {
        addElement('image', {
            design_asset_id: Number(assetId),
            x: Math.round(projectW * 0.25),
            y: Math.round(projectH * 0.2),
            width: Math.min(60, Math.round(projectW * 0.4)),
            height: Math.min(45, Math.round(projectH * 0.5)),
            color: '#63594E',
            content: name || 'Uploaded artwork',
        });
        loadAssetImage(Number(assetId));
    }

    document.querySelectorAll('.wb-place-asset-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            placeAssetOnCanvas(btn.dataset.assetId, btn.dataset.assetName);
        });
    });

    const uploadAssetBtn = document.querySelector('#wb-upload-asset-btn');
    const assetFileInput = document.querySelector('#wb-asset-file');
    const assetListEl = document.querySelector('#wb-asset-list');
    const assetStatusEl = document.querySelector('#wb-asset-status');

    function setAssetStatus(text, isError = false) {
        statusEl.textContent = text;
        statusEl.classList.toggle('error', isError);
        if (assetStatusEl) {
            assetStatusEl.textContent = text;
            assetStatusEl.classList.toggle('error', isError);
        }
    }

    if (uploadAssetBtn && assetFileInput && assetUploadUrl) {
        uploadAssetBtn.addEventListener('click', async () => {
            const file = assetFileInput.files?.[0];
            if (!file) {
                setAssetStatus('Choose a PNG, JPG, SVG, or PDF file first.', true);
                return;
            }

            uploadAssetBtn.disabled = true;
            setAssetStatus('Uploading asset...');

            try {
                const form = new FormData();
                form.append('file', file);
                const response = await fetch(assetUploadUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: form,
                });
                const body = await response.json();
                if (!response.ok) {
                    const firstError = body.errors ? Object.values(body.errors)[0]?.[0] : body.message;
                    throw new Error(firstError || 'Asset upload failed.');
                }

                const asset = body.asset;
                assets.unshift(asset);
                if (asset.is_raster) {
                    const li = document.createElement('li');
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'wb-layer-btn wb-place-asset-btn';
                    btn.textContent = `+ Place: ${asset.original_name}`;
                    btn.addEventListener('click', () => placeAssetOnCanvas(asset.id, asset.original_name));
                    li.append(btn);
                    assetListEl?.prepend(li);
                    placeAssetOnCanvas(asset.id, asset.original_name);
                    setAssetStatus(`Uploaded and placed ${asset.original_name}`);
                } else {
                    setAssetStatus(`Uploaded ${asset.original_name} to project assets (only PNG/JPG can preview on canvas).`);
                }
                assetFileInput.value = '';
            } catch (err) {
                setAssetStatus(err.message || 'Asset upload failed', true);
            } finally {
                uploadAssetBtn.disabled = false;
            }
        });
    }

    if (saveVersionBtn && versionSaveUrl) {
        saveVersionBtn.addEventListener('click', async () => {
            saveVersionBtn.disabled = true;
            statusEl.textContent = 'Saving snapshot version...';
            statusEl.classList.remove('error');

            try {
                const previousSelected = selectedIndex;
                selectedIndex = -1;
                render();
                const snapshotData = canvas.toDataURL('image/png');
                selectedIndex = previousSelected;
                render();

                const response = await fetch(versionSaveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify({
                        snapshot_data: snapshotData,
                        notes: 'Saved from whiteboard',
                    }),
                });
                const body = await response.json();
                if (!response.ok) {
                    const firstError = body.errors ? Object.values(body.errors)[0]?.[0] : body.message;
                    throw new Error(firstError || 'Could not save artwork version.');
                }

                statusEl.textContent = body.message || 'Artwork version saved';
            } catch (err) {
                statusEl.textContent = err.message || 'Version save failed';
                statusEl.classList.add('error');
            } finally {
                saveVersionBtn.disabled = false;
            }
        });
    }
}
