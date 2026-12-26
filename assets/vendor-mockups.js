(function () {
    'use strict';

    const jump = document.querySelector('[data-sunstreaker-mockup-jump]');
    if (jump) {
        jump.addEventListener('click', () => {
            const toggle = document.getElementById('sunstreaker-vendor-mockups-hide');
            if (toggle && !toggle.checked) toggle.click();
            const box = document.getElementById('sunstreaker-vendor-mockups');
            if (box?.classList.contains('closed')) box.querySelector('.handlediv')?.click();
        });
    }

    const config = window.sunstreakerMockups;
    const panel = document.getElementById('sunstreaker-mockups');
    if (!config || !panel) return;

    const field = name => panel.querySelector('[data-' + name + ']');
    const color = field('color');
    const hex = field('hex');
    const source = field('source');
    const status = field('status');
    const preview = field('image');
    const previewEmpty = field('preview-empty');
    const apply = field('apply');
    let pending = null;
    let previewUrl = '';

    function makeCanvas(width, height) {
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        return canvas;
    }

    function loadImage(src) {
        return new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => resolve(image);
            image.onerror = () => reject(new Error('Could not read the garment flat.'));
            image.src = src;
        });
    }

    async function readFlat(src) {
        const url = typeof src === 'string' ? src : URL.createObjectURL(src);
        let image;
        try {
            image = await loadImage(url);
        } finally {
            if (typeof src !== 'string') URL.revokeObjectURL(url);
        }
        const scale = Math.min(1, 1000 / Math.max(image.naturalWidth, image.naturalHeight));
        const canvas = makeCanvas(Math.round(image.naturalWidth * scale), Math.round(image.naturalHeight * scale));
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        const { width, height } = canvas;
        ctx.drawImage(image, 0, 0, width, height);
        const pixels = ctx.getImageData(0, 0, width, height);
        const rgba = pixels.data;
        const corners = [0, width - 1, width * (height - 1), width * height - 1].map(p => p * 4);
        const border = [0, 1, 2].map(c => Math.round(corners.reduce((sum, i) => sum + rgba[i + c], 0) / 4));
        const transparent = corners.filter(i => rgba[i + 3] < 20).length >= 3;

        if (!transparent) {
            const difference = i => Math.max(...border.map((v, c) => Math.abs(rgba[i + c] - v)));
            if (corners.some(i => difference(i) > 24)) {
                throw new Error('Use an isolated garment flat on a solid background or a transparent PNG.');
            }
            const threshold = Math.max(5, Math.min(12, Math.max(...corners.map(difference)) + 4));
            const queue = new Int32Array(width * height);
            let head = 0;
            let tail = 0;
            function visit(x, y) {
                if (x < 0 || y < 0 || x >= width || y >= height) return;
                const p = y * width + x;
                const i = p * 4;
                if (!rgba[i + 3] || difference(i) > threshold) return;
                rgba[i + 3] = 0;
                queue[tail++] = p;
            }
            for (let x = 0; x < width; x++) { visit(x, 0); visit(x, height - 1); }
            for (let y = 1; y < height - 1; y++) { visit(0, y); visit(width - 1, y); }
            while (head < tail) {
                const p = queue[head++];
                const x = p % width;
                const y = Math.floor(p / width);
                visit(x - 1, y); visit(x + 1, y);
                visit(x, y - 1); visit(x, y + 1);
            }
            if (tail < width * height * 0.08) {
                throw new Error('The background could not be isolated. Upload a transparent PNG flat.');
            }
            ctx.putImageData(pixels, 0, 0);
        }

        let left = width, top = height, right = -1, bottom = -1;
        const rowCounts = new Uint32Array(height);
        const columnCounts = new Uint32Array(width);
        for (let y = 0; y < height; y++) {
            for (let x = 0; x < width; x++) {
                if (rgba[(y * width + x) * 4 + 3] < 40) continue;
                rowCounts[y]++;
                columnCounts[x]++;
            }
        }
        // Ignore isolated JPEG specks in the crop bounds.
        columnCounts.forEach((count, x) => { if (count >= 3) { left = Math.min(left, x); right = x; } });
        rowCounts.forEach((count, y) => { if (count >= 3) { top = Math.min(top, y); bottom = y; } });
        if (right <= left || bottom <= top) throw new Error('The flat contains no isolated garment.');
        const output = makeCanvas(right - left + 1, bottom - top + 1);
        output.getContext('2d').drawImage(canvas, left, top, output.width, output.height, 0, 0, output.width, output.height);
        return output;
    }

    function reconstructBack(front) {
        const { width, height } = front;
        const mask = makeCanvas(width, height);
        const maskCtx = mask.getContext('2d', { willReadFrequently: true });
        maskCtx.drawImage(front, 0, 0);
        const original = maskCtx.getImageData(0, 0, width, height);
        const result = maskCtx.getImageData(0, 0, width, height);

        // Replace the front collar and tag with fabric sampled from the chest.
        const x0 = Math.floor(width * .32), x1 = Math.floor(width * .68);
        const bottom = Math.floor(height * .21), sample = Math.floor(height * .27);
        const feather = Math.max(2, width * .035);
        for (let y = 0; y < bottom; y++) {
            for (let x = x0; x < x1; x++) {
                const alpha = Math.min(1, Math.min(x - x0, x1 - x - 1, bottom - y - 1) / feather);
                const target = (y * width + x) * 4;
                const patch = ((y + sample) * width + x) * 4;
                for (let c = 0; c < 3; c++) result.data[target + c] = original.data[target + c] * (1 - alpha) + original.data[patch + c] * alpha;
            }
        }
        maskCtx.putImageData(result, 0, 0);
        return mask;
    }

    function luminance(red, green, blue) {
        return red * .2126 + green * .7152 + blue * .0722;
    }

    function percentile(values, fraction) {
        if (!values.length) return 0;
        values.sort((a, b) => a - b);
        return values[Math.min(values.length - 1, Math.round((values.length - 1) * fraction))];
    }

    function toneProfile(canvas) {
        const pixels = canvas.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, canvas.width, canvas.height).data;
        const values = [];
        for (let index = 0; index < pixels.length; index += 16) {
            if (!pixels[index + 3]) continue;
            values.push(luminance(pixels[index], pixels[index + 1], pixels[index + 2]));
        }
        return {
            dark: percentile(values.slice(), .04),
            middle: percentile(values.slice(), .5),
            light: percentile(values, .96)
        };
    }

    function neutralMaster(source) {
        const canvas = makeCanvas(source.width, source.height);
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(source, 0, 0);
        const profile = toneProfile(canvas);
        const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height);
        const rgba = pixels.data;
        const range = Math.max(32, profile.light - profile.dark);
        for (let index = 0; index < rgba.length; index += 4) {
            if (!rgba[index + 3]) continue;
            const light = luminance(rgba[index], rgba[index + 1], rgba[index + 2]);
            // Keep a continuous neutral master: broad fabric value is retained,
            // while the source's seams and wrinkles remain readable at every hue.
            const normalized = Math.max(0, Math.min(1, (light - profile.dark) / range));
            const gray = Math.round(38 + Math.pow(normalized, .92) * 205);
            rgba[index] = gray;
            rgba[index + 1] = gray;
            rgba[index + 2] = gray;
        }
        ctx.putImageData(pixels, 0, 0);
        return canvas;
    }

    function recolor(master, value, label) {
        if (!/^#[a-f0-9]{6}$/i.test(value)) throw new Error('Enter a six-digit swatch hex for ' + label + '.');
        const canvas = makeCanvas(master.width, master.height);
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(master, 0, 0);
        const target = value.slice(1).match(/../g).map(part => parseInt(part, 16));
        const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height);
        const rgba = pixels.data;
        for (let index = 0; index < rgba.length; index += 4) {
            if (!rgba[index + 3]) continue;
            const value = rgba[index] / 243;
            // Multiplicative tinting preserves the master luminance instead of
            // adding a channel offset that clips highlights and shadows.
            const shade = .34 + .66 * Math.max(0, Math.min(1, value));
            for (let channel = 0; channel < 3; channel++) {
                rgba[index + channel] = Math.round(Math.max(0, Math.min(255, target[channel] * shade)));
            }
        }
        ctx.putImageData(pixels, 0, 0);
        return canvas;
    }

    function composite(flats, locations) {
        const canvas = makeCanvas(1200, 1200);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#b7b1a9';
        ctx.fillRect(0, 0, 1200, 1200);
        function place(image, x, y, w, h) {
            const scale = Math.min(w / image.width, h / image.height);
            const width = image.width * scale, height = image.height * scale;
            ctx.drawImage(image, x + (w - width) / 2, y + (h - height) / 2, width, height);
        }
        if (locations.length === 1) {
            place(flats[locations[0]], 150, 115, 900, 940);
        } else {
            // The white placement master defines these permanent storefront coordinates.
            place(flats.front, 76, 96, 700, 730);
            place(flats.back, 520, 435, 620, 645);
        }
        return new Promise((resolve, reject) => canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('Could not render the mockup.')), 'image/webp', .88));
    }

    function compositeOriginal(image, locations) {
        const canvas = makeCanvas(1200, 1200);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#b7b1a9';
        ctx.fillRect(0, 0, 1200, 1200);
        const single = locations.length === 1;
        const box = single ? [150, 115, 900, 940] : [76, 96, 700, 730];
        const scale = Math.min(box[2] / image.naturalWidth, box[3] / image.naturalHeight);
        const width = image.naturalWidth * scale;
        const height = image.naturalHeight * scale;
        ctx.drawImage(image, box[0] + (box[2] - width) / 2, box[1] + (box[3] - height) / 2, width, height);
        return new Promise((resolve, reject) => canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('Could not render the original product image.')), 'image/webp', .88));
    }

    async function request(action, data) {
        const form = new FormData();
        Object.entries({ action: 'sunstreaker_mockup_' + action, product: config.id, nonce: config.nonce, ...data })
            .forEach(([key, value]) => form.append(key, value));
        const response = await fetch(window.ajaxurl, { method: 'POST', body: form, credentials: 'same-origin' });
        const payload = await response.json();
        if (!payload.success) throw new Error(typeof payload.data === 'string' ? payload.data : 'The request failed.');
        return payload.data;
    }

    async function generate(row, swatch) {
        const locations = config.locations;
        // Ask for the requested color first. If the vendor has an exact
        // product-only flat, preserve it byte-for-byte; never run it through
        // masking, neutralization, or recoloring.
        const exactMedia = await request('source', {
            color: row.value,
            source: source.value,
            views: locations.join(','),
            white_template: '0'
        });
        // A matching color label is not enough: One Stop may have returned a
        // neutral candidate under a guessed URL. Trust only the server's
        // explicit provenance flag.
        const exactSource = !!(exactMedia.front && exactMedia.exact_color_source);
        if (exactSource) {
            const original = await loadImage(exactMedia.front);
            if (locations.includes('back') && exactMedia.back) {
                const rear = await loadImage(exactMedia.back);
                return {
                    row,
                    layout: locations.join(','),
                    blob: await composite({ front: original, back: rear }, locations),
                    derivedBack: false,
                    originalSource: true
                };
            }
            return {
                row,
                layout: locations.join(','),
                blob: await compositeOriginal(original, locations),
                derivedBack: false,
                originalSource: true
            };
        }
        // No exact flat: fall back to the approved neutral/white geometry.
        const media = await request('source', {
            color: row.value,
            source: source.value,
            views: locations.join(','),
            white_template: '1'
        });
        if (media.front && media.catalog_fallback) {
            const original = await loadImage(media.front);
            return {
                row,
                layout: locations.join(','),
                blob: await compositeOriginal(original, locations),
                derivedBack: false,
                originalSource: true
            };
        }
        const exactSourceFallback = media.source_color && media.source_color === sanitizeKey(row.label);
        const white = {};
        if (locations.includes('front') || media.back_from_front) {
            if (!media.front) throw new Error('No usable product image is available for this style.');
            try {
                white.front = await readFlat(media.front);
            } catch (error) {
                if (media.catalog_fallback) {
                    throw new Error('The catalog image shows a model or a non-isolated background. A vendor product-only image is required for this style.');
                }
                throw error;
            }
        }
        for (const location of locations) {
            if (location === 'back' && media.back_from_front) {
                white.back = reconstructBack(white.front);
            } else if (!white[location]) {
                if (!media[location]) throw new Error('The vendor does not provide a verified white ' + location + ' flat for this style.');
                white[location] = await readFlat(media[location]);
            }
        }
        const flats = {};
        const isWhite = /^#(?:fff|ffffff)$/i.test(swatch);
        for (const location of locations) {
            flats[location] = (exactSourceFallback || isWhite) ? white[location] : recolor(neutralMaster(white[location]), swatch, row.label);
        }
        return {
            row,
            layout: locations.join(','),
            blob: await composite(flats, locations),
            derivedBack: locations.includes('back') && media.back_from_front
        };
    }

    function sanitizeKey(value) {
        return String(value || '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    }

    function show(result) {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = URL.createObjectURL(result.blob);
        preview.src = previewUrl;
        preview.hidden = false;
        if (previewEmpty) previewEmpty.hidden = true;
    }

    function resetPreview() {
        pending = null;
        apply.disabled = true;
        preview.hidden = true;
        if (previewEmpty) previewEmpty.hidden = false;
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = '';
    }

    const controls = Array.from(panel.querySelectorAll('input,select,button'));
    async function work(run) {
        controls.forEach(control => { control.disabled = true; });
        panel.setAttribute('aria-busy', 'true');
        field('errors').replaceChildren();
        try {
            await run();
        } catch (error) {
            status.textContent = error.message;
        } finally {
            controls.forEach(control => { control.disabled = false; });
            apply.disabled = !pending;
            panel.removeAttribute('aria-busy');
        }
    }

    config.vendors.forEach((vendor, index) => source.add(new Option(vendor.vendor + ' · ' + vendor.style, String(index))));
    if (!config.vendors.length) source.add(new Option('Manual upload', ''));
    config.rows.forEach(row => {
        row.option = new Option(row.label + (row.existing ? ' (image saved)' : ''), row.value);
        color.add(row.option);
    });
    const active = () => config.rows[color.selectedIndex];
    if (!config.rows.length) {
        status.textContent = 'Add and save product colors before building blanks.';
        controls.forEach(control => { control.disabled = true; });
        return;
    }
    hex.value = active().hex;

    color.addEventListener('change', () => { hex.value = active().hex; resetPreview(); });
    ['hex', 'source'].forEach(name => field(name)?.addEventListener('change', resetPreview));

    field('preview').addEventListener('click', () => work(async () => {
        const row = active();
        status.textContent = 'Rendering ' + row.label + '…';
        pending = await generate(row, hex.value.trim());
        show(pending);
        status.textContent = row.label + ' preview ready.' + (pending.derivedBack ? ' Rear view uses the approved white-flat geometry.' : '');
    }));

    function markSaved(row) {
        row.existing = true;
        row.option.textContent = row.label + ' (image saved)';
    }

    apply.addEventListener('click', () => work(async () => {
        const { row, blob, layout } = pending;
        status.textContent = 'Saving ' + row.label + '…';
        await request('apply', { color: row.value, layout, mockup: blob });
        markSaved(row);
        pending = null;
        status.textContent = row.label + ' blank applied.';
    }));

    field('batch').addEventListener('click', () => work(async () => {
        resetPreview();
        const rows = config.rows;
        let stored = 0;
        let failed = 0;
        for (const row of rows) {
            status.textContent = 'Processing ' + row.label + ' (' + (stored + failed + 1) + ' of ' + rows.length + ')…';
            try {
                const result = await generate(row, row === active() ? hex.value.trim() : row.hex);
                await request('apply', { color: row.value, layout: result.layout, mockup: result.blob });
                markSaved(row);
                show(result);
                stored++;
            } catch (error) {
                const item = document.createElement('li');
                item.textContent = row.label + ' — ' + error.message;
                field('errors').append(item);
                failed++;
            }
        }
        status.textContent = rows.length ? stored + ' blanks regenerated. ' + failed + ' need attention.' : 'No colors are configured.';
    }));
})();
