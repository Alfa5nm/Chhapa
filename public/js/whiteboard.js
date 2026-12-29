const wbApp = document.querySelector('#wb-app');

if (wbApp) {
    const stage = document.querySelector('#wb-stage');
    const canvas = document.querySelector('#wb-canvas');
    const ctx = canvas.getContext('2d');

    const projectW = Math.max(10, Number(wbApp.dataset.width) || 210);
    const projectH = Math.max(10, Number(wbApp.dataset.height) || 90);
    const saveUrl = wbApp.dataset.saveUrl;
    const assetUploadUrl = wbApp.dataset.assetUploadUrl;
    const versionSaveUrl = wbApp.dataset.versionSaveUrl;

    const titleInput = document.querySelector('#wb-title');
    const statusEl = document.querySelector('#wb-status');
    const saveBtn = document.querySelector('#wb-save');
    const saveVersionBtn = document.querySelector('#wb-save-version');
    const undoBtn = document.querySelector('#wb-undo');
    const redoBtn = document.querySelector('#wb-redo');
    const clearBtn = document.querySelector('#wb-clear-canvas');
    const deleteSelectedBtn = document.querySelector('#wb-delete-selected');

    const colorBtn = document.querySelector('#wb-color-btn');
    const colorDot = document.querySelector('#wb-active-color-dot');
    const colorPopover = document.querySelector('#wb-color-popover');
    const colorPicker = document.querySelector('#wb-color-picker');
    const colorHexLabel = document.querySelector('#wb-color-hex-label');
    const strokeSlider = document.querySelector('#wb-stroke-width');
    const strokeLabel = document.querySelector('#wb-stroke-label');

    const uploadBtn = document.querySelector('#wb-upload-btn');
    const imageInput = document.querySelector('#wb-image-input');
    const dropOverlay = document.querySelector('#wb-drop-overlay');

    const zoomOutBtn = document.querySelector('#wb-zoom-out');
    const zoomInBtn = document.querySelector('#wb-zoom-in');
    const zoomResetBtn = document.querySelector('#wb-zoom-reset');
    const zoomLabel = document.querySelector('#wb-zoom-label');
    const textEditor = document.querySelector('#wb-text-editor');

    const toolButtons = [...document.querySelectorAll('[data-tool]')];
    const presetButtons = [...document.querySelectorAll('[data-preset-hex]')];

    const MIN_ZOOM = 0.2;
    const MAX_ZOOM = 6.0;
    const HANDLE_SIZE_PX = 9;
    const MIN_EL_SIZE_MM = 2;
    const MAX_HISTORY = 60;

    const HANDLES = [
        { id: 'nw', fx: 0, fy: 0, cursor: 'nwse-resize', corner: true },
        { id: 'n', fx: 0.5, fy: 0, cursor: 'ns-resize', corner: false },
        { id: 'ne', fx: 1, fy: 0, cursor: 'nesw-resize', corner: true },
        { id: 'e', fx: 1, fy: 0.5, cursor: 'ew-resize', corner: false },
        { id: 'se', fx: 1, fy: 1, cursor: 'nwse-resize', corner: true },
        { id: 's', fx: 0.5, fy: 1, cursor: 'ns-resize', corner: false },
        { id: 'sw', fx: 0, fy: 1, cursor: 'nesw-resize', corner: true },
        { id: 'w', fx: 0, fy: 0.5, cursor: 'ew-resize', corner: false },
    ];

    let elements = JSON.parse(wbApp.dataset.elements || '[]').map(normalizeElement);
    let assets = JSON.parse(wbApp.dataset.assets || '[]');
    const assetImageCache = new Map();

    let activeTool = 'brush';
    let activeColor = '#191633';
    let activePaletteId = null;
    let activeStrokeMm = Number(strokeSlider?.value || 2);
    let activeFontSize = 18;
    let selectedIndex = -1;
    let activeTextEdit = null;

    let stageW = 900;
    let stageH = 560;
    let dpr = Math.max(1, window.devicePixelRatio || 1);
    let baseScale = 3;
    let zoom = 1;
    let panX = 0;
    let panY = 0;
    let viewInitialized = false;

    let spacePressed = false;
    let hoverWorld = null;
    let interaction = null;
    let renderScheduled = false;

    const undoStack = [];
    const redoStack = [];

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.content || '';
    }

    function normalizeHex(hex) {
        const cleaned = String(hex || '').trim().toUpperCase();
        return /^#[0-9A-F]{6}$/.test(cleaned) ? cleaned : '#191633';
    }

    function roundCoord(value) {
        return Math.round(Number(value) * 100) / 100;
    }

    function clamp(value, min, max) {
        return Math.min(max, Math.max(min, value));
    }

    function normalizePointPair(pt) {
        if (!Array.isArray(pt) || pt.length < 2) return null;
        const x = Number(pt[0]);
        const y = Number(pt[1]);
        return Number.isFinite(x) && Number.isFinite(y) ? [roundCoord(x), roundCoord(y)] : null;
    }

    function normalizeElement(el) {
        const kind = el.kind || 'shape';
        const rawPath = Array.isArray(el.path_data)
            ? el.path_data.map(normalizePointPair).filter(Boolean)
            : null;

        return {
            id: el.id ?? null,
            design_asset_id: el.design_asset_id ?? null,
            color_palette_id: el.color_palette_id ?? null,
            kind,
            x: Number(el.x ?? 10),
            y: Number(el.y ?? 10),
            width: Math.max(1, Number(el.width ?? 20)),
            height: Math.max(1, Number(el.height ?? 20)),
            rotation: Number(el.rotation ?? 0),
            color: normalizeHex(el.color || '#191633'),
            font_size: el.font_size !== null && el.font_size !== undefined ? Number(el.font_size) : (kind === 'text' ? 16 : null),
            stroke_width: el.stroke_width !== null && el.stroke_width !== undefined ? Number(el.stroke_width) : null,
            content: el.content ?? '',
            path_data: rawPath && rawPath.length > 0 ? rawPath : null,
        };
    }

    function cloneElements(list = elements) {
        return list.map((el) => ({
            ...el,
            path_data: el.path_data ? el.path_data.map((p) => [p[0], p[1]]) : null,
        }));
    }

    function updateHistoryButtons() {
        if (undoBtn) undoBtn.disabled = undoStack.length === 0;
        if (redoBtn) redoBtn.disabled = redoStack.length === 0;
        if (deleteSelectedBtn) {
            deleteSelectedBtn.hidden = !(selectedIndex >= 0 && selectedIndex < elements.length);
        }
    }

    function pushHistorySnapshot(snapshot = cloneElements(), prevSelected = selectedIndex) {
        undoStack.push({ elements: snapshot, selectedIndex: prevSelected });
        if (undoStack.length > MAX_HISTORY) {
            undoStack.shift();
        }
        redoStack.length = 0;
        updateHistoryButtons();
    }

    function setStatus(text, isError = false) {
        if (!statusEl) return;
        statusEl.textContent = text;
        statusEl.classList.toggle('error', isError);
    }

    function markDirty(text = 'Unsaved') {
        setStatus(text, false);
    }

    function effectiveScale() {
        return baseScale * zoom;
    }

    function computeFitScale(w, h) {
        const padX = 64;
        const padY = 160;
        const availW = Math.max(120, w - padX);
        const availH = Math.max(120, h - padY);
        return Math.min(availW / projectW, availH / projectH);
    }

    function centerCanvasView() {
        zoom = 1;
        const eff = effectiveScale();
        panX = (stageW - projectW * eff) / 2;
        panY = 74 + Math.max(0, (stageH - 134 - projectH * eff) / 2);
        updateZoomLabel();
        scheduleRender();
    }

    function resizeStage() {
        const rect = stage.getBoundingClientRect();
        if (rect.width < 10 || rect.height < 10) return;

        const oldEff = effectiveScale();
        const oldCenterWorldX = (stageW / 2 - panX) / oldEff;
        const oldCenterWorldY = (stageH / 2 - panY) / oldEff;

        stageW = rect.width;
        stageH = rect.height;
        dpr = Math.max(1, window.devicePixelRatio || 1);
        canvas.width = Math.round(stageW * dpr);
        canvas.height = Math.round(stageH * dpr);
        baseScale = computeFitScale(stageW, stageH);

        if (!viewInitialized) {
            viewInitialized = true;
            centerCanvasView();
            return;
        }

        const newEff = effectiveScale();
        panX = stageW / 2 - oldCenterWorldX * newEff;
        panY = stageH / 2 - oldCenterWorldY * newEff;
        scheduleRender();
    }

    function clientToLocal(clientX, clientY) {
        const rect = canvas.getBoundingClientRect();
        return {
            x: clientX - rect.left,
            y: clientY - rect.top,
        };
    }

    function localToWorld(lx, ly) {
        const eff = effectiveScale();
        return {
            x: (lx - panX) / eff,
            y: (ly - panY) / eff,
        };
    }

    function clientToWorld(clientX, clientY) {
        const local = clientToLocal(clientX, clientY);
        return localToWorld(local.x, local.y);
    }

    function updateZoomLabel() {
        if (zoomLabel) {
            zoomLabel.textContent = `${Math.round(zoom * 100)}%`;
        }
    }

    function zoomAt(targetZoom, pivotLocalX = stageW / 2, pivotLocalY = stageH / 2) {
        const nextZoom = clamp(targetZoom, MIN_ZOOM, MAX_ZOOM);
        if (Math.abs(nextZoom - zoom) < 0.0001) return;

        const worldPivot = localToWorld(pivotLocalX, pivotLocalY);
        zoom = nextZoom;
        const eff = effectiveScale();
        panX = pivotLocalX - worldPivot.x * eff;
        panY = pivotLocalY - worldPivot.y * eff;
        updateZoomLabel();
        scheduleRender();
    }

    function loadAssetImage(assetId, onReady) {
        if (!assetId) return null;
        const numericId = Number(assetId);
        if (assetImageCache.has(numericId)) {
            const existing = assetImageCache.get(numericId);
            if (existing.loaded && onReady) {
                onReady(existing.img);
            } else if (onReady) {
                existing.callbacks.push(onReady);
            }
            return existing;
        }

        const meta = assets.find((a) => Number(a.id) === numericId && a.is_raster);
        if (!meta) return null;

        const entry = { img: new Image(), loaded: false, callbacks: onReady ? [onReady] : [] };
        entry.img.onload = () => {
            entry.loaded = true;
            entry.callbacks.forEach((cb) => cb(entry.img));
            entry.callbacks = [];
            scheduleRender();
        };
        entry.img.src = meta.preview_url;
        assetImageCache.set(numericId, entry);
        return entry;
    }

    elements.forEach((el) => {
        if (el.kind === 'image' && el.design_asset_id) {
            loadAssetImage(el.design_asset_id);
        }
    });

    function fitDimensionsToNaturalImage(img) {
        const natW = img.naturalWidth || 240;
        const natH = img.naturalHeight || 180;
        const pxPerMm = 3.5;
        const natWmm = natW / pxPerMm;
        const natHmm = natH / pxPerMm;
        const fit = Math.min(1, (projectW * 0.65) / natWmm, (projectH * 0.65) / natHmm);

        return {
            width: Math.max(8, roundCoord(natWmm * fit)),
            height: Math.max(8, roundCoord(natHmm * fit)),
        };
    }

    function scheduleRender() {
        if (renderScheduled) return;
        renderScheduled = true;
        window.requestAnimationFrame(() => {
            renderScheduled = false;
            renderViewport();
        });
    }

    function drawSmoothStroke(targetCtx, points, scalePx, color, strokeWidthMm) {
        if (!points || points.length === 0) return;
        const widthPx = Math.max(1, (strokeWidthMm || 2) * scalePx);

        targetCtx.save();
        targetCtx.strokeStyle = color;
        targetCtx.fillStyle = color;
        targetCtx.lineWidth = widthPx;
        targetCtx.lineCap = 'round';
        targetCtx.lineJoin = 'round';

        if (points.length === 1) {
            targetCtx.beginPath();
            targetCtx.arc(points[0][0] * scalePx, points[0][1] * scalePx, widthPx / 2, 0, Math.PI * 2);
            targetCtx.fill();
            targetCtx.restore();
            return;
        }

        targetCtx.beginPath();
        targetCtx.moveTo(points[0][0] * scalePx, points[0][1] * scalePx);
        for (let i = 1; i < points.length - 1; i++) {
            const xc = ((points[i][0] + points[i + 1][0]) / 2) * scalePx;
            const yc = ((points[i][1] + points[i + 1][1]) / 2) * scalePx;
            targetCtx.quadraticCurveTo(points[i][0] * scalePx, points[i][1] * scalePx, xc, yc);
        }
        const last = points[points.length - 1];
        targetCtx.lineTo(last[0] * scalePx, last[1] * scalePx);
        targetCtx.stroke();
        targetCtx.restore();
    }

    function drawElementToContext(targetCtx, el, scalePx) {
        if (el.kind === 'stroke') {
            const strokeColor = el.content === 'eraser' ? '#FFFFFF' : el.color;
            drawSmoothStroke(targetCtx, el.path_data, scalePx, strokeColor, el.stroke_width || 2);
            return;
        }

        if (el.kind === 'shape' && el.content === 'line' && el.path_data && el.path_data.length >= 2) {
            const [p0, p1] = el.path_data;
            targetCtx.save();
            targetCtx.strokeStyle = el.color;
            targetCtx.lineWidth = Math.max(1.5, (el.stroke_width || 2) * scalePx);
            targetCtx.lineCap = 'round';
            targetCtx.beginPath();
            targetCtx.moveTo(p0[0] * scalePx, p0[1] * scalePx);
            targetCtx.lineTo(p1[0] * scalePx, p1[1] * scalePx);
            targetCtx.stroke();
            targetCtx.restore();
            return;
        }

        const px = el.x * scalePx;
        const py = el.y * scalePx;
        const pw = el.width * scalePx;
        const ph = el.height * scalePx;

        targetCtx.save();
        targetCtx.translate(px + pw / 2, py + ph / 2);
        targetCtx.rotate((el.rotation * Math.PI) / 180);
        targetCtx.translate(-pw / 2, -ph / 2);

        if (el.kind === 'shape') {
            targetCtx.fillStyle = el.color;
            targetCtx.strokeStyle = el.color;
            if (el.content === 'circle') {
                targetCtx.beginPath();
                targetCtx.ellipse(pw / 2, ph / 2, Math.max(0.5, pw / 2), Math.max(0.5, ph / 2), 0, 0, Math.PI * 2);
                if (el.stroke_width !== null && el.stroke_width !== undefined) {
                    targetCtx.lineWidth = Math.max(1.5, el.stroke_width * scalePx);
                    targetCtx.stroke();
                } else {
                    targetCtx.fill();
                }
            } else if (el.content === 'line') {
                targetCtx.lineWidth = Math.max(2, (el.stroke_width || ph * 0.25) * (el.stroke_width ? scalePx : 1));
                targetCtx.lineCap = 'round';
                targetCtx.beginPath();
                targetCtx.moveTo(0, ph / 2);
                targetCtx.lineTo(pw, ph / 2);
                targetCtx.stroke();
            } else {
                targetCtx.fillRect(0, 0, pw, ph);
            }
        } else if (el.kind === 'image') {
            const cached = el.design_asset_id ? loadAssetImage(el.design_asset_id) : null;
            if (cached && cached.loaded) {
                targetCtx.drawImage(cached.img, 0, 0, pw, ph);
            } else {
                targetCtx.fillStyle = '#f3f4f6';
                targetCtx.fillRect(0, 0, pw, ph);
                targetCtx.strokeStyle = '#9ca3af';
                targetCtx.lineWidth = 1.5;
                targetCtx.strokeRect(0, 0, pw, ph);
                targetCtx.fillStyle = '#4b5563';
                targetCtx.font = `600 ${Math.max(10, Math.round(scalePx * 4.5))}px sans-serif`;
                targetCtx.textAlign = 'center';
                targetCtx.textBaseline = 'middle';
                targetCtx.fillText(el.content || 'Image', pw / 2, ph / 2, Math.max(12, pw - 8));
            }
        } else {
            const fontSizePx = Math.max(10, Math.round((el.font_size || 16) * scalePx * 0.65));
            const lineHeight = fontSizePx * 1.25;
            const maxLineWidth = Math.max(12, pw - 4);
            const rawLines = String(el.content || 'Text').split(/\r?\n/);
            const wrappedLines = [];

            targetCtx.fillStyle = el.color;
            targetCtx.font = `600 ${fontSizePx}px "Segoe UI", sans-serif`;
            targetCtx.textAlign = 'left';
            targetCtx.textBaseline = 'top';

            rawLines.forEach((rawLine) => {
                if (rawLine === '') {
                    wrappedLines.push('');
                    return;
                }
                const words = rawLine.split(/\s+/);
                let current = '';
                words.forEach((word) => {
                    const candidate = current ? `${current} ${word}` : word;
                    if (current && targetCtx.measureText(candidate).width > maxLineWidth) {
                        wrappedLines.push(current);
                        current = word;
                    } else {
                        current = candidate;
                    }
                });
                if (current) wrappedLines.push(current);
            });

            targetCtx.save();
            targetCtx.beginPath();
            targetCtx.rect(0, 0, pw, ph);
            targetCtx.clip();
            wrappedLines.forEach((line, idx) => {
                targetCtx.fillText(line, 2, 2 + idx * lineHeight);
            });
            targetCtx.restore();
        }

        targetCtx.restore();
    }

    function drawSelectionOverlay(targetCtx, el, eff) {
        const px = el.x * eff;
        const py = el.y * eff;
        const pw = el.width * eff;
        const ph = el.height * eff;

        targetCtx.save();
        targetCtx.translate(px + pw / 2, py + ph / 2);
        targetCtx.rotate((el.rotation * Math.PI) / 180);
        targetCtx.translate(-pw / 2, -ph / 2);

        targetCtx.strokeStyle = '#5930dc';
        targetCtx.lineWidth = 1.5;
        targetCtx.setLineDash([5, 4]);
        targetCtx.strokeRect(-1, -1, pw + 2, ph + 2);
        targetCtx.setLineDash([]);

        if (el.kind !== 'stroke') {
            const half = HANDLE_SIZE_PX / 2;
            HANDLES.forEach((h) => {
                const hx = h.fx * pw - half;
                const hy = h.fy * ph - half;
                targetCtx.fillStyle = '#ffffff';
                targetCtx.strokeStyle = '#5930dc';
                targetCtx.lineWidth = 1.5;
                targetCtx.fillRect(hx, hy, HANDLE_SIZE_PX, HANDLE_SIZE_PX);
                targetCtx.strokeRect(hx, hy, HANDLE_SIZE_PX, HANDLE_SIZE_PX);
            });
        }

        targetCtx.restore();
    }

    function renderViewport() {
        const eff = effectiveScale();
        const artW = projectW * eff;
        const artH = projectH * eff;

        ctx.save();
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.fillStyle = '#eef0f6';
        ctx.fillRect(0, 0, stageW, stageH);

        // Artboard shadow + solid white drawing sheet
        ctx.save();
        ctx.shadowColor = 'rgba(25, 22, 51, 0.14)';
        ctx.shadowBlur = 18;
        ctx.shadowOffsetY = 4;
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(panX, panY, artW, artH);
        ctx.restore();

        // Clip drawing strictly to printable workspace
        ctx.save();
        ctx.beginPath();
        ctx.rect(panX, panY, artW, artH);
        ctx.clip();
        ctx.translate(panX, panY);

        elements.forEach((el) => drawElementToContext(ctx, el, eff));

        // Live preview before committing
        if (interaction && interaction.kind === 'draw-stroke') {
            const strokeColor = interaction.mode === 'eraser' ? '#FFFFFF' : interaction.color;
            drawSmoothStroke(ctx, interaction.points, eff, strokeColor, interaction.strokeWidth);
        } else if (interaction && interaction.kind === 'draw-line') {
            ctx.save();
            ctx.strokeStyle = activeColor;
            ctx.lineWidth = Math.max(1.5, activeStrokeMm * eff);
            ctx.lineCap = 'round';
            ctx.beginPath();
            ctx.moveTo(interaction.start.x * eff, interaction.start.y * eff);
            ctx.lineTo(interaction.current.x * eff, interaction.current.y * eff);
            ctx.stroke();
            ctx.restore();
        } else if (interaction && interaction.kind === 'draw-circle') {
            const minX = Math.min(interaction.start.x, interaction.current.x);
            const minY = Math.min(interaction.start.y, interaction.current.y);
            const w = Math.abs(interaction.current.x - interaction.start.x);
            const h = Math.abs(interaction.current.y - interaction.start.y);
            ctx.save();
            ctx.strokeStyle = activeColor;
            ctx.lineWidth = Math.max(1.5, activeStrokeMm * eff);
            ctx.beginPath();
            ctx.ellipse((minX + w / 2) * eff, (minY + h / 2) * eff, Math.max(0.5, (w / 2) * eff), Math.max(0.5, (h / 2) * eff), 0, 0, Math.PI * 2);
            ctx.stroke();
            ctx.restore();
        } else if (interaction && interaction.kind === 'draw-text-box') {
            const minX = Math.min(interaction.start.x, interaction.current.x);
            const minY = Math.min(interaction.start.y, interaction.current.y);
            const w = Math.abs(interaction.current.x - interaction.start.x);
            const h = Math.abs(interaction.current.y - interaction.start.y);
            ctx.save();
            ctx.strokeStyle = '#5930dc';
            ctx.lineWidth = 1.5;
            ctx.setLineDash([5, 4]);
            ctx.strokeRect(minX * eff, minY * eff, Math.max(8, w * eff), Math.max(8, h * eff));
            ctx.restore();
        }

        ctx.restore();

        // Crisp artboard boundary border
        ctx.strokeStyle = '#c5c7d6';
        ctx.lineWidth = 1;
        ctx.strokeRect(panX + 0.5, panY + 0.5, artW - 1, artH - 1);

        // Selection handles drawn unclipped over artboard
        if (activeTool === 'select' && selectedIndex >= 0 && selectedIndex < elements.length) {
            ctx.save();
            ctx.translate(panX, panY);
            drawSelectionOverlay(ctx, elements[selectedIndex], eff);
            ctx.restore();
        }

        if (activeTextEdit && textEditor && !textEditor.hidden) {
            positionTextEditor(activeTextEdit);
        }

        // Subtle brush/eraser cursor size indicator
        if (!spacePressed && (activeTool === 'brush' || activeTool === 'eraser') && hoverWorld) {
            const radiusPx = Math.max(2, (activeStrokeMm * eff) / 2);
            const cx = hoverWorld.x * eff + panX;
            const cy = hoverWorld.y * eff + panY;
            ctx.save();
            ctx.beginPath();
            ctx.arc(cx, cy, radiusPx, 0, Math.PI * 2);
            ctx.strokeStyle = activeTool === 'eraser' ? '#475569' : activeColor;
            ctx.lineWidth = 1.25;
            ctx.stroke();
            ctx.restore();
        }

        ctx.restore();
    }

    function toElementLocal(el, wx, wy) {
        const cx = el.x + el.width / 2;
        const cy = el.y + el.height / 2;
        const rad = (-el.rotation * Math.PI) / 180;
        const dx = wx - cx;
        const dy = wy - cy;
        return {
            lx: dx * Math.cos(rad) - dy * Math.sin(rad) + el.width / 2,
            ly: dx * Math.sin(rad) + dy * Math.cos(rad) + el.height / 2,
        };
    }

    function findHandleAt(el, wx, wy) {
        if (!el || el.kind === 'stroke') return null;
        const { lx, ly } = toElementLocal(el, wx, wy);
        const tol = 7 / effectiveScale();
        return HANDLES.find((h) => Math.abs(lx - h.fx * el.width) <= tol && Math.abs(ly - h.fy * el.height) <= tol) || null;
    }

    function hitTestElement(el, wx, wy) {
        if (el.kind === 'stroke' && el.path_data) {
            const pad = Math.max(3, (el.stroke_width || 2) / 2 + 2 / effectiveScale());
            return wx >= el.x - pad && wx <= el.x + el.width + pad && wy >= el.y - pad && wy <= el.y + el.height + pad;
        }
        const { lx, ly } = toElementLocal(el, wx, wy);
        const pad = 2 / effectiveScale();
        return lx >= -pad && lx <= el.width + pad && ly >= -pad && ly <= el.height + pad;
    }

    function findTopElementAt(wx, wy) {
        for (let i = elements.length - 1; i >= 0; i--) {
            if (hitTestElement(elements[i], wx, wy)) return i;
        }
        return -1;
    }

    function updateCanvasCursor(wx, wy) {
        if (interaction && interaction.kind === 'pan') {
            canvas.style.cursor = 'grabbing';
            return;
        }
        if (spacePressed) {
            canvas.style.cursor = 'grab';
            return;
        }
        if (activeTool === 'select') {
            if (selectedIndex >= 0 && elements[selectedIndex]) {
                const handle = findHandleAt(elements[selectedIndex], wx, wy);
                if (handle) {
                    canvas.style.cursor = handle.cursor;
                    return;
                }
            }
            canvas.style.cursor = findTopElementAt(wx, wy) >= 0 ? 'move' : 'grab';
            return;
        }
        canvas.style.cursor = activeTool === 'text' ? 'text' : 'crosshair';
    }

    function isTextMode() {
        return activeTool === 'text'
            || (activeTool === 'select' && selectedIndex >= 0 && elements[selectedIndex]?.kind === 'text');
    }

    function syncSizeControl() {
        if (!strokeSlider || !strokeLabel) return;
        if (isTextMode()) {
            const selectedFont = activeTool === 'select' && selectedIndex >= 0 && elements[selectedIndex]?.kind === 'text'
                ? (elements[selectedIndex].font_size || activeFontSize)
                : activeFontSize;
            strokeSlider.min = '10';
            strokeSlider.max = '96';
            strokeSlider.step = '2';
            strokeSlider.value = String(clamp(selectedFont, 10, 96));
            strokeLabel.textContent = `${strokeSlider.value} pt`;
        } else {
            strokeSlider.min = '0.5';
            strokeSlider.max = '20';
            strokeSlider.step = '0.5';
            strokeSlider.value = String(clamp(activeStrokeMm, 0.5, 20));
            strokeLabel.textContent = `${activeStrokeMm} mm`;
        }
    }

    function setActiveTool(tool) {
        if (activeTextEdit) {
            commitTextEditor(true);
        }
        activeTool = tool;
        toolButtons.forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.tool === tool);
        });
        if (tool !== 'select') {
            selectedIndex = -1;
            updateHistoryButtons();
        }
        syncSizeControl();
        updateCanvasCursor(hoverWorld?.x ?? 0, hoverWorld?.y ?? 0);
        scheduleRender();
    }

    function setActiveColor(hex, paletteId = null) {
        activeColor = normalizeHex(hex);
        activePaletteId = paletteId;
        if (colorDot) colorDot.style.background = activeColor;
        if (colorPicker) colorPicker.value = activeColor;
        if (colorHexLabel) colorHexLabel.textContent = activeColor;
        presetButtons.forEach((btn) => {
            btn.classList.toggle('active', normalizeHex(btn.dataset.presetHex) === activeColor);
        });

        if (activeTool === 'select' && selectedIndex >= 0 && elements[selectedIndex]) {
            const el = elements[selectedIndex];
            if (el.kind !== 'image' && el.color !== activeColor) {
                pushHistorySnapshot();
                el.color = activeColor;
                el.color_palette_id = paletteId;
                markDirty();
                scheduleRender();
            }
        }
    }

    function commitStrokePoints(points, mode, color, strokeWidth) {
        if (!points || points.length === 0) return;
        let minX = points[0][0];
        let maxX = points[0][0];
        let minY = points[0][1];
        let maxY = points[0][1];
        points.forEach(([x, y]) => {
            minX = Math.min(minX, x);
            maxX = Math.max(maxX, x);
            minY = Math.min(minY, y);
            maxY = Math.max(maxY, y);
        });

        pushHistorySnapshot();
        elements.push({
            id: null,
            design_asset_id: null,
            color_palette_id: mode === 'eraser' ? null : activePaletteId,
            kind: 'stroke',
            x: roundCoord(minX),
            y: roundCoord(minY),
            width: Math.max(1, roundCoord(maxX - minX)),
            height: Math.max(1, roundCoord(maxY - minY)),
            rotation: 0,
            color: mode === 'eraser' ? '#FFFFFF' : color,
            font_size: null,
            stroke_width: roundCoord(strokeWidth),
            content: mode,
            path_data: points.map(([x, y]) => [roundCoord(x), roundCoord(y)]),
        });
        selectedIndex = -1;
        updateHistoryButtons();
        markDirty();
        scheduleRender();
    }

    function undo() {
        if (undoStack.length === 0) return;
        redoStack.push({ elements: cloneElements(), selectedIndex });
        const prev = undoStack.pop();
        elements = prev.elements;
        selectedIndex = prev.selectedIndex < elements.length ? prev.selectedIndex : -1;
        updateHistoryButtons();
        markDirty();
        scheduleRender();
    }

    function redo() {
        if (redoStack.length === 0) return;
        undoStack.push({ elements: cloneElements(), selectedIndex });
        const next = redoStack.pop();
        elements = next.elements;
        selectedIndex = next.selectedIndex < elements.length ? next.selectedIndex : -1;
        updateHistoryButtons();
        markDirty();
        scheduleRender();
    }

    function deleteSelectedElement() {
        if (selectedIndex < 0 || selectedIndex >= elements.length) return;
        pushHistorySnapshot();
        elements.splice(selectedIndex, 1);
        selectedIndex = -1;
        updateHistoryButtons();
        markDirty();
        scheduleRender();
    }

    function placeUploadedAsset(asset, dropWorld = null) {
        if (!asset || !asset.is_raster) return;
        assets.unshift(asset);

        const defaultWidth = 56;
        const defaultHeight = 42;
        const targetX = dropWorld ? roundCoord(dropWorld.x - defaultWidth / 2) : roundCoord((projectW - defaultWidth) / 2);
        const targetY = dropWorld ? roundCoord(dropWorld.y - defaultHeight / 2) : roundCoord((projectH - defaultHeight) / 2);

        pushHistorySnapshot();
        const newEl = normalizeElement({
            kind: 'image',
            design_asset_id: Number(asset.id),
            x: clamp(targetX, 0, Math.max(0, projectW - defaultWidth)),
            y: clamp(targetY, 0, Math.max(0, projectH - defaultHeight)),
            width: defaultWidth,
            height: defaultHeight,
            color: '#191633',
            content: asset.original_name || 'Uploaded image',
        });
        elements.push(newEl);
        selectedIndex = elements.length - 1;
        setActiveTool('select');
        updateHistoryButtons();
        markDirty();

        loadAssetImage(asset.id, (img) => {
            const fitted = fitDimensionsToNaturalImage(img);
            const cx = newEl.x + newEl.width / 2;
            const cy = newEl.y + newEl.height / 2;
            newEl.width = fitted.width;
            newEl.height = fitted.height;
            newEl.x = roundCoord(clamp(cx - fitted.width / 2, 0, Math.max(0, projectW - fitted.width)));
            newEl.y = roundCoord(clamp(cy - fitted.height / 2, 0, Math.max(0, projectH - fitted.height)));
            scheduleRender();
        });
    }

    async function uploadAndPlaceImage(file, dropWorld = null) {
        if (!file || !assetUploadUrl) return;
        setStatus(`Uploading ${file.name}...`);

        const form = new FormData();
        form.append('file', file);
        const response = await fetch(assetUploadUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: form,
        });
        const body = await response.json();
        if (!response.ok) {
            const firstError = body.errors ? Object.values(body.errors)[0]?.[0] : body.message;
            throw new Error(firstError || 'Image upload failed.');
        }

        if (!body.asset?.is_raster) {
            throw new Error('Only PNG and JPG images can be placed on the canvas.');
        }

        placeUploadedAsset(body.asset, dropWorld);
        setStatus(`Added ${body.asset.original_name}`);
    }

    function renderSnapshotDataUrl() {
        const exportScale = Math.max(2, Math.min(5, Math.round(1200 / projectW)));
        const offscreen = document.createElement('canvas');
        offscreen.width = Math.round(projectW * exportScale);
        offscreen.height = Math.round(projectH * exportScale);
        const offCtx = offscreen.getContext('2d');

        if (wbApp.dataset.shirt !== 'yes') {
            offCtx.fillStyle = '#ffffff';
            offCtx.fillRect(0, 0, offscreen.width, offscreen.height);
        }
        for (const el of elements) {
            const erase = el.kind === 'stroke' && el.content === 'eraser';
            offCtx.globalCompositeOperation = erase && wbApp.dataset.shirt === 'yes' ? 'destination-out' : 'source-over';
            drawElementToContext(offCtx, el, exportScale);
        }

        return offscreen.toDataURL('image/png');
    }

    // Pointer Events (Mouse-only smooth controls)
    canvas.addEventListener('pointerdown', (e) => {
        if (colorPopover && !colorPopover.hidden) {
            colorPopover.hidden = true;
            colorBtn?.setAttribute('aria-expanded', 'false');
        }

        const local = clientToLocal(e.clientX, e.clientY);
        const world = localToWorld(local.x, local.y);
        hoverWorld = world;
        canvas.focus();

        // Middle mouse button or Space+drag always pans
        if (e.button === 1 || (e.button === 0 && spacePressed)) {
            e.preventDefault();
            canvas.setPointerCapture(e.pointerId);
            interaction = {
                kind: 'pan',
                startLocalX: local.x,
                startLocalY: local.y,
                origPanX: panX,
                origPanY: panY,
            };
            updateCanvasCursor(world.x, world.y);
            return;
        }

        if (e.button !== 0) return;
        canvas.setPointerCapture(e.pointerId);

        if (activeTool === 'select') {
            if (selectedIndex >= 0 && elements[selectedIndex]) {
                const handle = findHandleAt(elements[selectedIndex], world.x, world.y);
                if (handle) {
                    const el = elements[selectedIndex];
                    interaction = {
                        kind: 'resize',
                        index: selectedIndex,
                        handle,
                        beforeSnapshot: cloneElements(),
                        beforeSelected: selectedIndex,
                        origX: el.x,
                        origY: el.y,
                        origW: el.width,
                        origH: el.height,
                        origPath: el.path_data ? el.path_data.map((p) => [p[0], p[1]]) : null,
                        startWorld: world,
                        changed: false,
                    };
                    return;
                }
            }

            const hitIndex = findTopElementAt(world.x, world.y);
            if (hitIndex >= 0) {
                selectedIndex = hitIndex;
                updateHistoryButtons();
                syncSizeControl();
                const el = elements[hitIndex];
                interaction = {
                    kind: 'move',
                    index: hitIndex,
                    beforeSnapshot: cloneElements(),
                    beforeSelected: hitIndex,
                    origX: el.x,
                    origY: el.y,
                    origPath: el.path_data ? el.path_data.map((p) => [p[0], p[1]]) : null,
                    startWorld: world,
                    changed: false,
                };
                scheduleRender();
                updateCanvasCursor(world.x, world.y);
                return;
            }

            selectedIndex = -1;
            updateHistoryButtons();
            syncSizeControl();
            interaction = {
                kind: 'pan',
                startLocalX: local.x,
                startLocalY: local.y,
                origPanX: panX,
                origPanY: panY,
            };
            scheduleRender();
            updateCanvasCursor(world.x, world.y);
            return;
        }

        if (activeTool === 'brush' || activeTool === 'eraser') {
            const pt = [roundCoord(world.x), roundCoord(world.y)];
            interaction = {
                kind: 'draw-stroke',
                mode: activeTool,
                color: activeColor,
                strokeWidth: activeStrokeMm,
                points: [pt],
            };
            scheduleRender();
            return;
        }

        if (activeTool === 'line') {
            interaction = {
                kind: 'draw-line',
                start: { x: roundCoord(world.x), y: roundCoord(world.y) },
                current: { x: roundCoord(world.x), y: roundCoord(world.y) },
            };
            scheduleRender();
            return;
        }

        if (activeTool === 'circle') {
            interaction = {
                kind: 'draw-circle',
                start: { x: roundCoord(world.x), y: roundCoord(world.y) },
                current: { x: roundCoord(world.x), y: roundCoord(world.y) },
            };
            scheduleRender();
            return;
        }

        if (activeTool === 'text') {
            if (activeTextEdit) {
                commitTextEditor(true);
            }
            const hitIndex = findTopElementAt(world.x, world.y);
            if (hitIndex >= 0 && elements[hitIndex]?.kind === 'text') {
                openTextEditorForExisting(hitIndex);
                return;
            }
            interaction = {
                kind: 'draw-text-box',
                start: { x: roundCoord(world.x), y: roundCoord(world.y) },
                current: { x: roundCoord(world.x), y: roundCoord(world.y) },
            };
            scheduleRender();
        }
    });

    canvas.addEventListener('pointermove', (e) => {
        const local = clientToLocal(e.clientX, e.clientY);
        const world = localToWorld(local.x, local.y);
        hoverWorld = world;

        if (!interaction) {
            updateCanvasCursor(world.x, world.y);
            if (activeTool === 'brush' || activeTool === 'eraser') {
                scheduleRender();
            }
            return;
        }

        if (interaction.kind === 'pan') {
            panX = interaction.origPanX + (local.x - interaction.startLocalX);
            panY = interaction.origPanY + (local.y - interaction.startLocalY);
            canvas.style.cursor = 'grabbing';
            scheduleRender();
            return;
        }

        if (interaction.kind === 'move') {
            const dx = world.x - interaction.startWorld.x;
            const dy = world.y - interaction.startWorld.y;
            const el = elements[interaction.index];
            el.x = roundCoord(interaction.origX + dx);
            el.y = roundCoord(interaction.origY + dy);
            if (interaction.origPath) {
                el.path_data = interaction.origPath.map(([px, py]) => [roundCoord(px + dx), roundCoord(py + dy)]);
            }
            interaction.changed = Math.abs(dx) > 0.05 || Math.abs(dy) > 0.05;
            scheduleRender();
            return;
        }

        if (interaction.kind === 'resize') {
            const el = elements[interaction.index];
            const dx = world.x - interaction.startWorld.x;
            const dy = world.y - interaction.startWorld.y;
            const { handle, origX, origY, origW, origH } = interaction;

            let nextX = origX;
            let nextY = origY;
            let nextW = origW;
            let nextH = origH;

            if (handle.id.includes('w')) {
                const maxDx = origW - MIN_EL_SIZE_MM;
                const clampedDx = Math.min(dx, maxDx);
                nextX = origX + clampedDx;
                nextW = origW - clampedDx;
            } else if (handle.id.includes('e')) {
                nextW = Math.max(MIN_EL_SIZE_MM, origW + dx);
            }

            if (handle.id.includes('n')) {
                const maxDy = origH - MIN_EL_SIZE_MM;
                const clampedDy = Math.min(dy, maxDy);
                nextY = origY + clampedDy;
                nextH = origH - clampedDy;
            } else if (handle.id.includes('s')) {
                nextH = Math.max(MIN_EL_SIZE_MM, origH + dy);
            }

            // Preserve aspect ratio cleanly on corner drag for images
            if (el.kind === 'image' && handle.corner && origW > 0 && origH > 0) {
                const ratio = origW / origH;
                if (nextW / ratio >= MIN_EL_SIZE_MM) {
                    const targetH = nextW / ratio;
                    if (handle.id.includes('n')) nextY = origY + (origH - targetH);
                    nextH = targetH;
                }
            }

            el.x = roundCoord(nextX);
            el.y = roundCoord(nextY);
            el.width = Math.max(MIN_EL_SIZE_MM, roundCoord(nextW));
            el.height = Math.max(MIN_EL_SIZE_MM, roundCoord(nextH));
            if (interaction.origPath && interaction.origPath.length === 2 && origW > 0 && origH > 0) {
                el.path_data = interaction.origPath.map(([px, py]) => [
                    roundCoord(el.x + ((px - origX) / origW) * el.width),
                    roundCoord(el.y + ((py - origY) / origH) * el.height),
                ]);
            }
            interaction.changed = true;
            scheduleRender();
            return;
        }

        if (interaction.kind === 'draw-stroke') {
            const last = interaction.points[interaction.points.length - 1];
            const dist = Math.hypot(world.x - last[0], world.y - last[1]);
            if (dist >= Math.max(0.25, 0.5 / zoom)) {
                interaction.points.push([roundCoord(world.x), roundCoord(world.y)]);
                scheduleRender();
            }
            return;
        }

        if (interaction.kind === 'draw-line' || interaction.kind === 'draw-circle' || interaction.kind === 'draw-text-box') {
            interaction.current = { x: roundCoord(world.x), y: roundCoord(world.y) };
            scheduleRender();
        }
    });

    function finishPointerInteraction(e) {
        if (!interaction) return;
        const finished = interaction;
        interaction = null;

        if (e && canvas.hasPointerCapture(e.pointerId)) {
            canvas.releasePointerCapture(e.pointerId);
        }

        if (finished.kind === 'move' || finished.kind === 'resize') {
            if (finished.changed) {
                pushHistorySnapshot(finished.beforeSnapshot, finished.beforeSelected);
                markDirty();
            }
            updateCanvasCursor(hoverWorld?.x ?? 0, hoverWorld?.y ?? 0);
            scheduleRender();
            return;
        }

        if (finished.kind === 'draw-stroke') {
            commitStrokePoints(finished.points, finished.mode, finished.color, finished.strokeWidth);
            return;
        }

        if (finished.kind === 'draw-line') {
            const { start, current } = finished;
            const len = Math.hypot(current.x - start.x, current.y - start.y);
            if (len >= 0.5) {
                pushHistorySnapshot();
                const minX = Math.min(start.x, current.x);
                const minY = Math.min(start.y, current.y);
                elements.push(normalizeElement({
                    kind: 'shape',
                    content: 'line',
                    x: roundCoord(minX),
                    y: roundCoord(minY),
                    width: Math.max(1, roundCoord(Math.abs(current.x - start.x))),
                    height: Math.max(1, roundCoord(Math.abs(current.y - start.y))),
                    rotation: 0,
                    color: activeColor,
                    color_palette_id: activePaletteId,
                    stroke_width: roundCoord(activeStrokeMm),
                    path_data: [[start.x, start.y], [current.x, current.y]],
                }));
                updateHistoryButtons();
                markDirty();
            }
            scheduleRender();
            return;
        }

        if (finished.kind === 'draw-circle') {
            const { start, current } = finished;
            const w = Math.abs(current.x - start.x);
            const h = Math.abs(current.y - start.y);
            if (w >= 0.5 && h >= 0.5) {
                pushHistorySnapshot();
                elements.push(normalizeElement({
                    kind: 'shape',
                    content: 'circle',
                    x: roundCoord(Math.min(start.x, current.x)),
                    y: roundCoord(Math.min(start.y, current.y)),
                    width: Math.max(1, roundCoord(w)),
                    height: Math.max(1, roundCoord(h)),
                    rotation: 0,
                    color: activeColor,
                    color_palette_id: activePaletteId,
                    stroke_width: roundCoord(activeStrokeMm),
                }));
                updateHistoryButtons();
                markDirty();
            }
            scheduleRender();
            return;
        }

        if (finished.kind === 'draw-text-box') {
            const { start, current } = finished;
            const dragW = Math.abs(current.x - start.x);
            const dragH = Math.abs(current.y - start.y);
            const boxW = dragW >= 8 ? roundCoord(dragW) : 56;
            const boxH = dragH >= 6 ? roundCoord(dragH) : 18;
            const boxX = dragW >= 8 ? roundCoord(Math.min(start.x, current.x)) : roundCoord(start.x);
            const boxY = dragH >= 6 ? roundCoord(Math.min(start.y, current.y)) : roundCoord(start.y);
            openNewTextEditor({
                x: clamp(boxX, 0, Math.max(0, projectW - 12)),
                y: clamp(boxY, 0, Math.max(0, projectH - 8)),
                width: Math.max(16, boxW),
                height: Math.max(10, boxH),
            });
            return;
        }

        updateCanvasCursor(hoverWorld?.x ?? 0, hoverWorld?.y ?? 0);
        scheduleRender();
    }

    canvas.addEventListener('mousedown', (e) => {
        if (e.button === 1) {
            e.preventDefault();
        }
    });

    canvas.addEventListener('pointerup', finishPointerInteraction);
    canvas.addEventListener('pointercancel', finishPointerInteraction);
    canvas.addEventListener('pointerleave', () => {
        if (!interaction) {
            hoverWorld = null;
            scheduleRender();
        }
    });

    // Cursor-centered mouse wheel zoom
    canvas.addEventListener('wheel', (e) => {
        e.preventDefault();
        const local = clientToLocal(e.clientX, e.clientY);
        const factor = e.deltaY < 0 ? 1.12 : 1 / 1.12;
        zoomAt(zoom * factor, local.x, local.y);
    }, { passive: false });

    // Drag & drop image upload directly onto canvas
    stage.addEventListener('dragover', (e) => {
        if ([...(e.dataTransfer?.types || [])].includes('Files')) {
            e.preventDefault();
            if (dropOverlay) dropOverlay.hidden = false;
        }
    });
    stage.addEventListener('dragleave', (e) => {
        if (!stage.contains(e.relatedTarget) && dropOverlay) {
            dropOverlay.hidden = true;
        }
    });
    stage.addEventListener('drop', async (e) => {
        e.preventDefault();
        if (dropOverlay) dropOverlay.hidden = true;
        const file = e.dataTransfer?.files?.[0];
        if (!file) return;
        const dropWorld = clientToWorld(e.clientX, e.clientY);
        try {
            await uploadAndPlaceImage(file, dropWorld);
        } catch (err) {
            setStatus(err.message || 'Image upload failed', true);
        }
    });

    // Toolbar controls
    toolButtons.forEach((btn) => {
        btn.addEventListener('click', () => setActiveTool(btn.dataset.tool));
    });

    clearBtn?.addEventListener('click', () => {
        if (elements.length === 0) return;
        if (!window.confirm('Clear everything from the canvas?')) return;
        pushHistorySnapshot();
        elements = [];
        selectedIndex = -1;
        updateHistoryButtons();
        markDirty();
        scheduleRender();
    });

    deleteSelectedBtn?.addEventListener('click', deleteSelectedElement);
    undoBtn?.addEventListener('click', undo);
    redoBtn?.addEventListener('click', redo);

    zoomInBtn?.addEventListener('click', () => zoomAt(zoom * 1.25));
    zoomOutBtn?.addEventListener('click', () => zoomAt(zoom / 1.25));
    zoomResetBtn?.addEventListener('click', centerCanvasView);

    colorBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        if (!colorPopover) return;
        const nextHidden = !colorPopover.hidden;
        colorPopover.hidden = nextHidden;
        colorBtn.setAttribute('aria-expanded', String(!nextHidden));
    });

    document.addEventListener('click', (e) => {
        if (colorPopover && !colorPopover.hidden && !colorPopover.contains(e.target) && e.target !== colorBtn) {
            colorPopover.hidden = true;
            colorBtn?.setAttribute('aria-expanded', 'false');
        }
    });

    presetButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            setActiveColor(btn.dataset.presetHex, btn.dataset.paletteId ? Number(btn.dataset.paletteId) : null);
            if (activeTool === 'eraser') setActiveTool('brush');
        });
    });

    colorPicker?.addEventListener('input', () => {
        setActiveColor(colorPicker.value, null);
        if (activeTool === 'eraser') setActiveTool('brush');
    });

    strokeSlider?.addEventListener('input', () => {
        if (isTextMode()) {
            activeFontSize = clamp(Math.round(Number(strokeSlider.value) || 18), 10, 96);
            if (strokeLabel) strokeLabel.textContent = `${activeFontSize} pt`;
            if (activeTool === 'select' && selectedIndex >= 0 && elements[selectedIndex]?.kind === 'text') {
                elements[selectedIndex].font_size = activeFontSize;
                markDirty();
            }
            if (activeTextEdit && textEditor && !textEditor.hidden) {
                textEditor.style.fontSize = `${Math.max(11, Math.round(activeFontSize * effectiveScale() * 0.65))}px`;
            }
        } else {
            activeStrokeMm = Math.max(0.5, Number(strokeSlider.value) || 2);
            if (strokeLabel) strokeLabel.textContent = `${activeStrokeMm} mm`;
        }
        scheduleRender();
    });

    function positionTextEditor(box) {
        if (!textEditor) return;
        const eff = effectiveScale();
        textEditor.style.left = `${Math.round(box.x * eff + panX)}px`;
        textEditor.style.top = `${Math.round(box.y * eff + panY)}px`;
        textEditor.style.width = `${Math.max(90, Math.round(box.width * eff))}px`;
        textEditor.style.height = `${Math.max(36, Math.round(box.height * eff))}px`;
        textEditor.style.fontSize = `${Math.max(11, Math.round((box.fontSize || activeFontSize) * eff * 0.65))}px`;
        textEditor.style.color = box.color || activeColor;
    }

    function openNewTextEditor(box) {
        if (!textEditor) return;
        activeTextEdit = {
            mode: 'create',
            x: box.x,
            y: box.y,
            width: box.width,
            height: box.height,
            fontSize: activeFontSize,
            color: activeColor,
        };
        textEditor.value = '';
        positionTextEditor(activeTextEdit);
        textEditor.hidden = false;
        window.requestAnimationFrame(() => textEditor.focus());
    }

    function openTextEditorForExisting(index) {
        if (!textEditor || !elements[index] || elements[index].kind !== 'text') return;
        const el = elements[index];
        activeFontSize = el.font_size || activeFontSize;
        syncSizeControl();
        activeTextEdit = {
            mode: 'edit',
            index,
            x: el.x,
            y: el.y,
            width: el.width,
            height: el.height,
            fontSize: activeFontSize,
            color: el.color || activeColor,
        };
        textEditor.value = el.content || '';
        positionTextEditor(activeTextEdit);
        textEditor.hidden = false;
        window.requestAnimationFrame(() => {
            textEditor.focus();
            textEditor.select();
        });
    }

    function commitTextEditor(save) {
        if (!textEditor || !activeTextEdit) return;
        const edit = activeTextEdit;
        const value = textEditor.value.trim();
        activeTextEdit = null;
        textEditor.hidden = true;

        if (!save) {
            scheduleRender();
            return;
        }

        if (edit.mode === 'create') {
            if (value === '') return;
            pushHistorySnapshot();
            elements.push(normalizeElement({
                kind: 'text',
                x: edit.x,
                y: edit.y,
                width: edit.width,
                height: edit.height,
                rotation: 0,
                color: edit.color,
                color_palette_id: activePaletteId,
                font_size: activeFontSize,
                content: value,
            }));
            selectedIndex = elements.length - 1;
            setActiveTool('select');
            updateHistoryButtons();
            markDirty();
            scheduleRender();
            return;
        }

        const el = elements[edit.index];
        if (el && value !== '' && value !== el.content) {
            pushHistorySnapshot();
            el.content = value;
            el.font_size = activeFontSize;
            markDirty();
            scheduleRender();
        }
    }

    canvas.addEventListener('dblclick', (e) => {
        const world = clientToWorld(e.clientX, e.clientY);
        const hitIndex = findTopElementAt(world.x, world.y);
        if (hitIndex >= 0 && elements[hitIndex]?.kind === 'text') {
            openTextEditorForExisting(hitIndex);
        }
    });

    textEditor?.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            commitTextEditor(false);
        } else if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            commitTextEditor(true);
        }
    });

    textEditor?.addEventListener('blur', () => {
        commitTextEditor(true);
    });

    uploadBtn?.addEventListener('click', () => imageInput?.click());
    imageInput?.addEventListener('change', async () => {
        const file = imageInput.files?.[0];
        if (!file) return;
        uploadBtn.disabled = true;
        try {
            await uploadAndPlaceImage(file);
        } catch (err) {
            setStatus(err.message || 'Image upload failed', true);
        } finally {
            uploadBtn.disabled = false;
            imageInput.value = '';
        }
    });

    titleInput?.addEventListener('input', () => markDirty());

    // Keyboard shortcuts (Space pan, Undo/Redo, Delete selected)
    window.addEventListener('keydown', (e) => {
        const targetTag = document.activeElement?.tagName;
        if (targetTag === 'INPUT' || targetTag === 'TEXTAREA') return;

        if (e.code === 'Space' && !spacePressed) {
            spacePressed = true;
            e.preventDefault();
            updateCanvasCursor(hoverWorld?.x ?? 0, hoverWorld?.y ?? 0);
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') {
            e.preventDefault();
            e.shiftKey ? redo() : undo();
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'y') {
            e.preventDefault();
            redo();
        } else if ((e.key === 'Delete' || e.key === 'Backspace') && selectedIndex >= 0) {
            e.preventDefault();
            deleteSelectedElement();
        }
    });

    window.addEventListener('keyup', (e) => {
        if (e.code === 'Space') {
            spacePressed = false;
            updateCanvasCursor(hoverWorld?.x ?? 0, hoverWorld?.y ?? 0);
        }
    });

    // Save project permanently
    async function saveProject() {
        saveBtn.disabled = true;
        setStatus('Saving...');

        try {
            const response = await fetch(saveUrl, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    title: titleInput?.value?.trim() || '',
                    elements: elements.map((el) => ({
                        id: el.id,
                        kind: el.kind,
                        x: roundCoord(el.x),
                        y: roundCoord(el.y),
                        width: Math.max(1, roundCoord(el.width)),
                        height: Math.max(1, roundCoord(el.height)),
                        rotation: roundCoord(el.rotation),
                        color: normalizeHex(el.color),
                        font_size: el.font_size,
                        stroke_width: el.stroke_width,
                        content: el.content || null,
                        path_data: el.path_data || null,
                        design_asset_id: el.design_asset_id,
                        color_palette_id: el.color_palette_id,
                    })),
                }),
            });

            const body = await response.json();
            if (!response.ok) {
                const firstError = body.errors ? Object.values(body.errors)[0]?.[0] : body.message;
                throw new Error(firstError || 'Could not save design.');
            }

            if (Array.isArray(body.elements)) {
                elements = body.elements.map(normalizeElement);
                selectedIndex = selectedIndex < elements.length ? selectedIndex : -1;
            }
            if (body.title && titleInput) {
                titleInput.value = body.title;
                document.title = `${body.title} · Chhapa`;
            }
            updateHistoryButtons();
            setStatus('Saved');
            scheduleRender();
            return true;
        } catch (err) {
            setStatus(err.message || 'Save failed', true);
            return false;
        } finally {
            saveBtn.disabled = false;
        }
    }

    saveBtn?.addEventListener('click', saveProject);

    // Save clean PNG artwork snapshot version
    saveVersionBtn?.addEventListener('click', async () => {
        if (!versionSaveUrl || saveBtn.disabled) return;
        saveVersionBtn.disabled = true;
        setStatus('Exporting version...');

        try {
            const preview = saveVersionBtn.hasAttribute('data-preview');
            if (preview && !(await saveProject())) return;
            const snapshotData = renderSnapshotDataUrl();
            const response = await fetch(versionSaveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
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

            setStatus(body.message || 'Artwork version saved');
            const mockupLink = document.querySelector('#wb-open-mockup');
            if (mockupLink && body.version?.mockup_url) {
                mockupLink.href = body.version.mockup_url;
                mockupLink.hidden = false;
                if (preview) window.location.assign(body.version.mockup_url);
            }
        } catch (err) {
            setStatus(err.message || 'Version export failed', true);
        } finally {
            saveVersionBtn.disabled = false;
        }
    });

    // Initialize stage sizing & observer
    if (typeof ResizeObserver !== 'undefined') {
        const observer = new ResizeObserver(resizeStage);
        observer.observe(stage);
    } else {
        window.addEventListener('resize', resizeStage);
    }

    setActiveColor(activeColor, null);
    updateHistoryButtons();
    resizeStage();
}
