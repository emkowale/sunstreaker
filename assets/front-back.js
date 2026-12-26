(function () {
  'use strict';

  var settings = window.sunstreakerPreview || null;
  if (!settings || !settings.productId || !settingEnabled(settings.useFrontBack)) return;
  window.__sunstreakerFrontBackBooted = window.__sunstreakerFrontBackBooted || {};
  if (window.__sunstreakerFrontBackBooted[settings.productId]) return;
  window.__sunstreakerFrontBackBooted[settings.productId] = true;

  var defaultBoundaries = {
    front: { x: 0.20, y: 0.16, w: 0.24, h: 0.24 },
    back: { x: 0.27, y: 0.22, w: 0.46, h: 0.52 }
  };
  var fields = settings.decorationLocations || ['front', 'back'];
  var fieldLabels = { front: 'Front', back: 'Back' };
  var state = {
    frame: null,
    image: null,
    stage: null,
    frameUiBound: null,
    els: {},
    arts: {
      front: freshArtState(),
      back: freshArtState()
    },
    drag: null,
    rafId: 0,
    resizeObserver: null,
    observer: null,
    pendingUploads: 0,
    uiVisible: false,
    hideUiTimer: 0,
    debugLast: {}
  };

  function freshArtState() {
    return {
      url: '',
      natural: { w: 0, h: 0 },
      transform: null,
      resetTransform: false,
      loading: false,
      statusMessage: '',
      statusError: false,
      renderedStatus: null,
      analysis: null
    };
  }

  function clamp(value, min, max) { return Math.max(min, Math.min(max, value)); }
  function settingEnabled(value) {
    var normalized;
    if (typeof value === 'boolean') return value;
    if (typeof value === 'number') return value !== 0;
    if (typeof value === 'string') {
      normalized = value.trim().toLowerCase();
      if (normalized === 'yes' || normalized === 'true' || normalized === '1') return true;
      if (normalized === 'no' || normalized === 'false' || normalized === '0' || normalized === '') return false;
    }
    return !!value;
  }
  function statusText(key, fallback) { return (settings.strings && settings.strings[key]) || fallback; }
  function debugEnabled() {
    var params;
    try {
      params = new URLSearchParams(window.location.search || '');
      if (params.get('sunstreaker_fb_debug') === '1') return true;
      return window.localStorage && window.localStorage.getItem('sunstreaker_fb_debug') === '1';
    } catch (error) {
      return false;
    }
  }
  function rectSummary(el) {
    var rect;
    if (!el || typeof el.getBoundingClientRect !== 'function') return null;
    rect = el.getBoundingClientRect();
    return {
      left: Math.round(rect.left * 100) / 100,
      top: Math.round(rect.top * 100) / 100,
      width: Math.round(rect.width * 100) / 100,
      height: Math.round(rect.height * 100) / 100
    };
  }
  function debugSnapshot(field, reason) {
    var els = state.els[field];
    var input = artTransformInput(field);
    var status = artStatus(field);
    var statusThumb = status ? status.querySelector('.sunstreaker-art-upload__status-thumb') : null;
    var art = state.arts[field];
    if (!els || !art) return null;
    return {
      reason: reason || '',
      field: field,
      natural: art.natural,
      transform: art.transform,
      inputTransform: input ? input.value : '',
      status: {
        hidden: status ? status.hidden : null,
        className: status ? status.className : '',
        thumbHidden: statusThumb ? statusThumb.hidden : null,
        thumbSrc: statusThumb ? statusThumb.getAttribute('src') || '' : ''
      },
      boundary: rectSummary(els.boundary),
      art: rectSummary(els.art),
      image: rectSummary(els.image),
      handle: rectSummary(els.handle),
      boundaryStyles: {
        left: els.boundary.style.left,
        top: els.boundary.style.top,
        width: els.boundary.style.width,
        height: els.boundary.style.height
      },
      artStyles: {
        left: els.art.style.left,
        top: els.art.style.top,
        width: els.art.style.width,
        height: els.art.style.height
      }
    };
  }
  function debugLog(field, reason, force) {
    var key, now, snapshot;
    if (!debugEnabled()) return;
    key = field + ':' + reason;
    now = Date.now();
    if (!force && state.debugLast[key] && now - state.debugLast[key] < 1000) return;
    state.debugLast[key] = now;
    snapshot = debugSnapshot(field, reason);
    if (snapshot && window.console && typeof window.console.log === 'function') {
      window.console.log('[sunstreaker-front-back]', snapshot);
    }
  }
  function statusDebugSnapshot(field, reason) {
    var status = artStatus(field);
    var thumb = status ? status.querySelector('.sunstreaker-art-upload__status-thumb') : null;
    var text = artStatusText(field);
    return {
      reason: reason || '',
      field: field,
      statusExists: !!status,
      statusHidden: status ? status.hidden : null,
      statusClassName: status ? status.className : '',
      statusText: text ? text.textContent : '',
      thumbExists: !!thumb,
      thumbHidden: thumb ? thumb.hidden : null,
      thumbSrc: thumb ? thumb.getAttribute('src') || '' : '',
      thumbCurrentSrc: thumb ? thumb.currentSrc || '' : '',
      thumbComplete: thumb ? thumb.complete : null,
      thumbNaturalWidth: thumb ? thumb.naturalWidth : null,
      thumbNaturalHeight: thumb ? thumb.naturalHeight : null,
      thumbRect: rectSummary(thumb),
      computed: thumb && window.getComputedStyle ? {
        display: window.getComputedStyle(thumb).display,
        visibility: window.getComputedStyle(thumb).visibility,
        opacity: window.getComputedStyle(thumb).opacity,
        border: window.getComputedStyle(thumb).border,
        background: window.getComputedStyle(thumb).backgroundColor
      } : null
    };
  }
  function watchStatus(field) {
    var status = artStatus(field);
    var thumb = status ? status.querySelector('.sunstreaker-art-upload__status-thumb') : null;
    var observer;
    if (!status || !window.MutationObserver) return null;
    observer = new MutationObserver(function (mutations) {
      if (window.console && typeof window.console.log === 'function') {
        window.console.log('[sunstreaker-front-back-status]', mutations.map(function (mutation) {
          return {
            type: mutation.type,
            target: mutation.target && mutation.target.className ? mutation.target.className : mutation.target.nodeName,
            attributeName: mutation.attributeName || ''
          };
        }), statusDebugSnapshot(field, 'mutation'));
      }
    });
    observer.observe(status, {
      attributes: true,
      childList: true,
      subtree: true,
      attributeFilter: ['hidden', 'class', 'src', 'style']
    });
    if (thumb) {
      thumb.addEventListener('load', function () {
        if (window.console && typeof window.console.log === 'function') {
          window.console.log('[sunstreaker-front-back-status]', 'thumb-load', statusDebugSnapshot(field, 'load'));
        }
      });
      thumb.addEventListener('error', function () {
        if (window.console && typeof window.console.log === 'function') {
          window.console.log('[sunstreaker-front-back-status]', 'thumb-error', statusDebugSnapshot(field, 'error'));
        }
      });
    }
    if (window.console && typeof window.console.log === 'function') {
      window.console.log('[sunstreaker-front-back-status]', 'watching', statusDebugSnapshot(field, 'watching'));
    }
    return observer;
  }
  function supportsHoverUi() {
    return !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
  }
  function clearUiHideTimer() {
    if (!state.hideUiTimer) return;
    window.clearTimeout(state.hideUiTimer);
    state.hideUiTimer = 0;
  }
  function showUi() {
    clearUiHideTimer();
    if (state.uiVisible) return;
    state.uiVisible = true;
    scheduleRender();
  }
  function hideUi() {
    clearUiHideTimer();
    if (!state.uiVisible) return;
    state.uiVisible = false;
    scheduleRender();
  }
  function scheduleUiHide(delay) {
    if (supportsHoverUi() || state.drag) return;
    clearUiHideTimer();
    state.hideUiTimer = window.setTimeout(function () {
      state.hideUiTimer = 0;
      if (!state.drag) hideUi();
    }, Math.max(0, delay || 0));
  }

  function normalizeRect(rect, fallback) {
    var next = rect && typeof rect === 'object' ? rect : fallback;
    var x = Number(next.x), y = Number(next.y), w = Number(next.w), h = Number(next.h);
    if (!Number.isFinite(x)) x = fallback.x;
    if (!Number.isFinite(y)) y = fallback.y;
    if (!Number.isFinite(w)) w = fallback.w;
    if (!Number.isFinite(h)) h = fallback.h;
    w = clamp(w, 0.05, 1);
    h = clamp(h, 0.05, 1);
    x = clamp(x, 0, 1 - w);
    y = clamp(y, 0, 1 - h);
    return { x: x, y: y, w: w, h: h };
  }

  function sanitizeTransform(transform) {
    if (!transform || typeof transform !== 'object') return null;
    if (
      !Object.prototype.hasOwnProperty.call(transform, 'x') ||
      !Object.prototype.hasOwnProperty.call(transform, 'y') ||
      !Object.prototype.hasOwnProperty.call(transform, 'w') ||
      !Object.prototype.hasOwnProperty.call(transform, 'h')
    ) {
      return null;
    }
    var x = Number(transform.x), y = Number(transform.y), w = Number(transform.w), h = Number(transform.h);
    if (!Number.isFinite(x)) x = 0;
    if (!Number.isFinite(y)) y = 0;
    if (!Number.isFinite(w)) w = 1;
    if (!Number.isFinite(h)) h = 1;
    w = clamp(w, 0.05, 1);
    h = clamp(h, 0.05, 1);
    x = clamp(x, 0, 1 - w);
    y = clamp(y, 0, 1 - h);
    return { x: x, y: y, w: w, h: h };
  }

  function parseTransform(value) {
    if (!value) return null;
    try {
      return sanitizeTransform(JSON.parse(value));
    } catch (error) {
      return null;
    }
  }

  function activeImage() {
    var image = document.querySelector('.woocommerce-product-gallery__image.flex-active-slide img');
    var images, i, rect;
    if (image) return image;
    images = document.querySelectorAll('.woocommerce-product-gallery__image img');
    for (i = 0; i < images.length; i += 1) {
      rect = images[i].getBoundingClientRect();
      if (rect.width > 24 && rect.height > 24) return images[i];
    }
    return images.length ? images[0] : null;
  }

  function boundaryData(field) {
    var boundaries = settings.boundaries || {};
    return normalizeRect(boundaries[field], defaultBoundaries[field]);
  }

  function artFileInput(field) { return document.getElementById('sunstreaker_' + field + '_art_file'); }
  function artUrlInput(field) { return document.getElementById('sunstreaker_' + field + '_art_url'); }
  function artTransformInput(field) { return document.getElementById('sunstreaker_' + field + '_transform'); }
  function artButton(field) { return document.getElementById('sunstreaker_' + field + '_art_button'); }
  function artClearButton(field) { return document.getElementById('sunstreaker_' + field + '_art_clear'); }
  function artStatus(field) { return document.getElementById('sunstreaker_' + field + '_art_status'); }
  function artStatusThumb(field) {
    var el = artStatus(field);
    var thumb = el ? el.querySelector('.sunstreaker-art-upload__status-thumb') : null;
    if (!el) return null;
    if (!thumb) {
      thumb = document.createElement('img');
      thumb.className = 'sunstreaker-art-upload__status-thumb';
      thumb.alt = '';
      thumb.loading = 'eager';
      thumb.decoding = 'async';
      thumb.hidden = true;
      el.insertBefore(thumb, el.firstChild);
    }
    return thumb;
  }
  function artStatusText(field) {
    var el = artStatus(field);
    return el ? el.querySelector('.sunstreaker-art-upload__status-text') : null;
  }

  function setFieldStatus(field, message, isError) {
    var el = artStatus(field);
    var art = state.arts[field];
    var thumb = artStatusThumb(field);
    var text = artStatusText(field);
    var nextStatus;
    var previousStatus;
    var thumbSrc;
    var showThumb;

    if (!el || !art) return;

    art.statusMessage = message || '';
    art.statusError = !!isError;
    showThumb = !art.loading && !art.statusError && art.statusMessage === '' && art.url !== '';
    nextStatus = {
      hidden: !showThumb && art.statusMessage === '',
      error: art.statusError,
      showThumb: showThumb,
      message: art.statusMessage,
      thumbUrl: showThumb ? art.url : ''
    };
    previousStatus = art.renderedStatus;

    if (
      previousStatus &&
      previousStatus.hidden === nextStatus.hidden &&
      previousStatus.error === nextStatus.error &&
      previousStatus.showThumb === nextStatus.showThumb &&
      previousStatus.message === nextStatus.message &&
      previousStatus.thumbUrl === nextStatus.thumbUrl
    ) {
      return;
    }

    el.hidden = nextStatus.hidden;
    el.classList.toggle('is-error', art.statusError);
    el.classList.toggle('has-thumb', showThumb);

    if (thumb) {
      if (showThumb) {
        thumbSrc = thumb.getAttribute('src') || '';
        if (thumbSrc !== art.url) thumb.setAttribute('src', art.url);
        if (thumb.hidden) thumb.hidden = false;
      } else {
        if (!thumb.hidden) thumb.hidden = true;
        if (art.url === '' && thumb.hasAttribute('src')) thumb.removeAttribute('src');
      }
    }

    if (text) {
      text.textContent = showThumb ? '' : art.statusMessage;
      text.hidden = showThumb || art.statusMessage === '';
    }

    art.renderedStatus = nextStatus;
  }

  function syncButtons(field) {
    var button = artButton(field);
    var clear = artClearButton(field);
    var hasUrl = state.arts[field].url !== '';
    if (button) {
      button.textContent = hasUrl ? 'Replace design' : 'Upload design';
      button.disabled = !!state.arts[field].loading;
    }
    if (clear) {
      clear.hidden = !hasUrl;
      clear.disabled = !!state.arts[field].loading;
    }
  }

  function dispatchInputEvents(input) {
    if (!input) return;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function writeTransform(field, transform) {
    var clean = sanitizeTransform(transform);
    var input = artTransformInput(field);
    state.arts[field].transform = clean;
    if (input) {
      var value = clean ? JSON.stringify(clean) : '';
      if (input.value !== value) {
        input.value = value;
        document.dispatchEvent(new CustomEvent('sunstreaker:transform-changed'));
      }
    }
  }

  function transformsEqual(a, b) {
    a = sanitizeTransform(a);
    b = sanitizeTransform(b);
    if (!a && !b) return true;
    if (!a || !b) return false;
    return Math.abs(a.x - b.x) < 0.000001 &&
      Math.abs(a.y - b.y) < 0.000001 &&
      Math.abs(a.w - b.w) < 0.000001 &&
      Math.abs(a.h - b.h) < 0.000001;
  }

  function isFullBoxTransform(transform) {
    return !!transform &&
      Math.abs(Number(transform.x)) < 0.000001 &&
      Math.abs(Number(transform.y)) < 0.000001 &&
      Math.abs(Number(transform.w) - 1) < 0.000001 &&
      Math.abs(Number(transform.h) - 1) < 0.000001;
  }

  function boundaryPixelSize(field) {
    var els = state.els[field];
    var rect;
    if (els && els.boundary) {
      rect = els.boundary.getBoundingClientRect();
      if (rect.width > 0 && rect.height > 0) {
        return { w: rect.width, h: rect.height };
      }
    }
    return null;
  }

  function defaultTransform(field) {
    var art = state.arts[field];
    var ratio = art.natural.h / Math.max(art.natural.w, 1);
    var boundarySize = boundaryPixelSize(field);
    var w = 1;
    var h;
    if (!boundarySize) return null;
    h = ratio * (boundarySize.w / Math.max(boundarySize.h, 1));
    if (!Number.isFinite(ratio) || ratio <= 0) {
      w = 1;
      h = 1;
    } else if (h > 1) {
      w = 1 / h;
      h = 1;
    }

    return sanitizeTransform({
      x: (1 - w) / 2,
      y: 0,
      w: w,
      h: h
    });
  }

  function fitTransformToArtwork(field, transform) {
    var art = state.arts[field];
    var boundarySize = boundaryPixelSize(field);
    var next = sanitizeTransform(transform);
    var ratio = art.natural.h / Math.max(art.natural.w, 1);
    var centerX, centerY, fittedH, fittedW, currentRatio;

    if (!next || !boundarySize || art.natural.w <= 0 || art.natural.h <= 0 || !Number.isFinite(ratio) || ratio <= 0) {
      return next;
    }

    currentRatio = (next.h * boundarySize.h) / Math.max(next.w * boundarySize.w, 1);
    if (Math.abs(currentRatio - ratio) <= 0.01) return next;

    centerX = next.x + (next.w / 2);
    centerY = next.y + (next.h / 2);
    fittedH = (next.w * boundarySize.w * ratio) / Math.max(boundarySize.h, 1);

    if (fittedH <= 1) {
      next.h = fittedH;
    } else {
      fittedW = (next.h * boundarySize.h) / Math.max(ratio * boundarySize.w, 1);
      next.w = Math.min(1, fittedW);
    }

    next.x = centerX - (next.w / 2);
    next.y = centerY - (next.h / 2);
    return sanitizeTransform(next);
  }

  function loadNaturalSize(field, url) {
    var art = state.arts[field];
    var img;
    if (!url || (art.natural.w > 0 && art.natural.h > 0)) return;
    img = new Image();
    img.onload = function () {
      art.natural = {
        w: img.naturalWidth || img.width || 0,
        h: img.naturalHeight || img.height || 0
      };
      if (!art.transform || isFullBoxTransform(art.transform)) writeTransform(field, defaultTransform(field));
      scheduleRender();
    };
    img.src = url;
  }

  function syncFieldFromInputs(field) {
    var urlInput = artUrlInput(field);
    var transformInput = artTransformInput(field);
    var nextUrl = urlInput ? String(urlInput.value || '').trim() : '';
    var nextTransform = transformInput ? parseTransform(transformInput.value) : null;
    var art = state.arts[field];

    if (art.url !== nextUrl) {
      art.url = nextUrl;
      art.natural = { w: 0, h: 0 };
      art.resetTransform = false;
      art.statusMessage = '';
      art.statusError = false;
      if (nextUrl) loadNaturalSize(field, nextUrl);
    }

    if (nextTransform) {
      art.transform = nextTransform;
    } else if (!nextUrl) {
      art.transform = null;
    }

    syncButtons(field);
    setFieldStatus(field, art.statusMessage, art.statusError);
  }

  function editingBoundaries() {
    return !!document.querySelector('.sunstreaker-preview-layer.is-editing');
  }

  function createFieldEl(field) {
    var boundary = document.createElement('div');
    var label = document.createElement('div');
    var frame = document.createElement('div');
    var centerLine = document.createElement('div');
    var art = document.createElement('div');
    var image = document.createElement('img');
    var remove = document.createElement('button');
    var handle = document.createElement('button');

    boundary.className = 'sunstreaker-front-back__boundary';
    boundary.dataset.field = field;

    label.className = 'sunstreaker-front-back__label';
    label.textContent = fieldLabels[field] || field;

    frame.className = 'sunstreaker-front-back__frame';
    centerLine.className = 'sunstreaker-front-back__center-line';

    art.className = 'sunstreaker-front-back__art';

    image.className = 'sunstreaker-front-back__image';
    image.alt = fieldLabels[field] || field;
    image.draggable = false;

    remove.type = 'button';
    remove.className = 'sunstreaker-front-back__remove';
    remove.setAttribute('aria-label', 'Remove ' + (fieldLabels[field] || field) + ' artwork');
    remove.textContent = '\u00D7';

    handle.type = 'button';
    handle.className = 'sunstreaker-front-back__handle';
    handle.setAttribute('aria-label', (fieldLabels[field] || field) + ' resize handle');

    frame.appendChild(centerLine);
    art.appendChild(image);
    art.appendChild(remove);
    art.appendChild(handle);
    frame.appendChild(art);
    boundary.appendChild(label);
    boundary.appendChild(frame);

    state.els[field] = {
      boundary: boundary,
      centerLine: centerLine,
      art: art,
      image: image,
      remove: remove,
      handle: handle
    };

    return boundary;
  }

  function onFrameMouseEnter() {
    if (!supportsHoverUi()) return;
    showUi();
  }

  function onFrameMouseLeave() {
    if (!supportsHoverUi() || state.drag || editingBoundaries()) return;
    hideUi();
  }

  function onFrameTouchStart() {
    if (supportsHoverUi()) return;
    showUi();
    scheduleUiHide(1000);
  }

  function bindFrameUi(frame) {
    if (!frame || frame === state.frameUiBound) return;
    state.frameUiBound = frame;
    frame.addEventListener('mouseenter', onFrameMouseEnter);
    frame.addEventListener('mouseleave', onFrameMouseLeave);
    frame.addEventListener('touchstart', onFrameTouchStart, { passive: true });
  }

  function ensureStage() {
    var image = activeImage();
    var frame;

    if (!image) return false;
    frame = image.closest('.woocommerce-product-gallery__image') || image.parentElement;
    if (!frame) return false;

    if (state.frame !== frame && state.stage && state.stage.parentNode) {
      state.stage.parentNode.removeChild(state.stage);
    }

    state.image = image;
    state.frame = frame;
    if (window.getComputedStyle(frame).position === 'static') frame.style.position = 'relative';
    bindFrameUi(frame);
    if (supportsHoverUi() && !state.drag && !editingBoundaries()) {
      state.uiVisible = !!(frame.matches && frame.matches(':hover'));
    }

    if (!state.stage) {
      state.stage = document.createElement('div');
      state.stage.className = 'sunstreaker-front-back-layer';
      fields.forEach(function (field) {
        state.stage.appendChild(createFieldEl(field));
      });
      state.stage.addEventListener('pointerdown', onPointerDown, { passive: false });
      state.stage.addEventListener('dragstart', function (event) { event.preventDefault(); });
    }

    if (state.stage.parentNode !== frame) frame.appendChild(state.stage);

    if (window.ResizeObserver) {
      if (!state.resizeObserver) state.resizeObserver = new ResizeObserver(scheduleRender);
      state.resizeObserver.disconnect();
      state.resizeObserver.observe(frame);
      state.resizeObserver.observe(image);
    }

    return true;
  }

  function renderField(field) {
    var els = state.els[field];
    var art = state.arts[field];
    var boundary = boundaryData(field);
    var centered = !!(state.drag && state.drag.field === field && state.drag.centered);
    var controlsEnabled = !editingBoundaries();
    var renderTransform;

    if (!els) return;

    els.boundary.hidden = art.url === '';
    els.boundary.style.left = (boundary.x * 100) + '%';
    els.boundary.style.top = (boundary.y * 100) + '%';
    els.boundary.style.width = (boundary.w * 100) + '%';
    els.boundary.style.height = (boundary.h * 100) + '%';
    els.boundary.classList.toggle('is-suspended', editingBoundaries());
    els.art.style.pointerEvents = controlsEnabled ? 'auto' : 'none';
    els.remove.disabled = !controlsEnabled;
    els.handle.disabled = !controlsEnabled;

    if (art.url === '') {
      els.image.removeAttribute('src');
      els.art.hidden = true;
      els.image.hidden = true;
      return;
    }

    if (art.natural.w <= 0 || art.natural.h <= 0) {
      loadNaturalSize(field, art.url);
    } else if (art.resetTransform && !(state.drag && state.drag.field === field)) {
      renderTransform = defaultTransform(field);
      if (renderTransform) {
        writeTransform(field, renderTransform);
        art.resetTransform = false;
      }
    } else if (!(state.drag && state.drag.field === field)) {
      renderTransform = currentTransform(field);
      if (renderTransform && !transformsEqual(art.transform, renderTransform)) {
        writeTransform(field, renderTransform);
      }
    }

    if (!art.transform) {
      els.art.hidden = true;
      return;
    }

    els.art.hidden = false;
    els.art.style.left = (art.transform.x * 100) + '%';
    els.art.style.top = (art.transform.y * 100) + '%';
    els.art.style.width = (art.transform.w * 100) + '%';
    els.art.style.height = (art.transform.h * 100) + '%';
    if ((settings.liveRouting && settings.liveRouting.allowed || []).length === 1 && settings.liveRouting.allowed[0] === 'embroidery') {
      els.art.classList.add('is-embroidery-preview');
      els.art.style.setProperty('--sunstreaker-thread-mask', 'url("' + art.url.replace(/["\\]/g, '\\$&') + '")');
    } else {
      els.art.classList.remove('is-embroidery-preview');
      els.art.style.removeProperty('--sunstreaker-thread-mask');
    }
    if (els.image.getAttribute('src') !== art.url) els.image.setAttribute('src', art.url);
    els.image.hidden = false;
    els.centerLine.hidden = !(centered && state.uiVisible);
    debugLog(field, 'render', false);
  }

  function render() {
    fields.forEach(syncFieldFromInputs);
    if (!ensureStage()) return;
    state.stage.classList.toggle('is-suspended', editingBoundaries());
    state.stage.classList.toggle('is-ui-visible', state.uiVisible && !editingBoundaries());
    fields.forEach(renderField);
    showDecorationEstimate();
  }

  function scheduleRender() {
    if (state.rafId) return;
    state.rafId = window.requestAnimationFrame(function () {
      state.rafId = 0;
      render();
    });
  }

  function uploadArtwork(field, file) {
    var data;
    var art = state.arts[field];

    if (!file) return;

    art.loading = true;
    state.pendingUploads += 1;
    syncButtons(field);
    setFieldStatus(field, statusText('uploadingArt', 'Uploading artwork…'), false);

    data = new FormData();
    data.append('action', settings.uploadAction || 'sunstreaker_upload_front_back_art');
    data.append('_ajax_nonce', settings.nonce || '');
    data.append('product_id', String(settings.productId || ''));
    data.append('slot', field);
    var garmentName = document.querySelector('[name="sunstreaker_garment_name"]');
    var garmentHex = document.querySelector('[name="sunstreaker_garment_hex"]');
    data.append('sunstreaker_garment_name', garmentName ? garmentName.value : '');
    data.append('sunstreaker_garment_hex', garmentHex ? garmentHex.value : '');
    data.append('image', file, file.name || 'artwork.png');

    fetch(settings.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: data
    }).then(function (response) {
      return response.json();
    }).then(function (payload) {
      if (!payload || !payload.success || !payload.data || !payload.data.url) {
        throw new Error((payload && payload.data && payload.data.message) || statusText('uploadArtError', 'Could not upload artwork.'));
      }

      art.url = String(payload.data.url || '');
      art.natural = {
        w: Number(payload.data.width || 0),
        h: Number(payload.data.height || 0)
      };
      art.resetTransform = true;
      art.transform = null;
      art.analysis = payload.data.analysis || {};
      showDecorationEstimate(field);
      document.dispatchEvent(new CustomEvent('sunstreaker:artwork-ready', {
        detail: { field: field, analysis: payload.data.analysis || {}, url: art.url }
      }));
      if (artUrlInput(field)) {
        artUrlInput(field).value = art.url;
        dispatchInputEvents(artUrlInput(field));
      }
      writeTransform(field, null);
      setFieldStatus(field, '', false);
      if (payload.data.trim) debugLog(field, 'upload-trim', true);
      showUi();
      if (!supportsHoverUi()) scheduleUiHide(1000);
      scheduleRender();
    }).catch(function (error) {
      setFieldStatus(field, error && error.message ? error.message : statusText('uploadArtError', 'Could not upload artwork.'), true);
    }).finally(function () {
      art.loading = false;
      state.pendingUploads = Math.max(0, state.pendingUploads - 1);
      syncButtons(field);
      setFieldStatus(field, art.statusMessage, art.statusError);
      if (artFileInput(field)) artFileInput(field).value = '';
    });
  }

  function reanalyzeArtworkForGarment() {
    var garmentName = document.querySelector('[name="sunstreaker_garment_name"]');
    var garmentHex = document.querySelector('[name="sunstreaker_garment_hex"]');
    fields.forEach(function (field) {
      var art = state.arts[field];
      if (!art.url || art.loading) return;
      var data = new URLSearchParams({
        action: 'sunstreaker_analyze_front_back_art',
        _ajax_nonce: settings.nonce || '',
        product_id: String(settings.productId || ''),
        slot: field,
        url: art.url,
        sunstreaker_garment_name: garmentName ? garmentName.value : '',
        sunstreaker_garment_hex: garmentHex ? garmentHex.value : ''
      });
      fetch(settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
        .then(function (response) { return response.json(); })
        .then(function (payload) {
          if (!payload || !payload.success || !payload.data || !payload.data.analysis) return;
          art.analysis = payload.data.analysis;
          document.dispatchEvent(new CustomEvent('sunstreaker:artwork-ready', {
            detail: { field: field, analysis: art.analysis, url: art.url }
          }));
          showDecorationEstimate();
        });
    });
  }

  function clearArtwork(field) {
    if (artUrlInput(field)) {
      artUrlInput(field).value = '';
      dispatchInputEvents(artUrlInput(field));
    }
    if (artTransformInput(field)) artTransformInput(field).value = '';
    state.arts[field] = freshArtState();
    showDecorationEstimate();
    document.dispatchEvent(new CustomEvent('sunstreaker:artwork-cleared', { detail: { field: field } }));
    syncButtons(field);
    setFieldStatus(field, '', false);
    scheduleRender();
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"]/g, function (character) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[character];
    });
  }

  function paletteMarkup(label, palette) {
    if (!Array.isArray(palette) || !palette.length) return '';
    return '<div class="sunstreaker-color-report__row"><strong>' + escapeHtml(label) + '</strong><div class="sunstreaker-color-report__swatches">' + palette.map(function (color) {
      var hex = color && color.hex ? String(color.hex) : '#777777';
      var name = color && color.name ? String(color.name) : 'Custom color';
      return '<span class="sunstreaker-color-report__swatch"><i style="--color:' + escapeHtml(hex) + '"></i><span>' + escapeHtml(name) + ' <small>' + escapeHtml(hex) + '</small></span></span>';
    }).join('') + '</div></div>';
  }

  function artworkReport(field, analysis, transform, quantity) {
    var base = analysis.reports && analysis.reports[quantity >= 12 ? 12 : 1];
    if (!base) return null;
    var w = Math.max(.05, Math.min(1, Number(transform.w || 1)));
    var h = Math.max(.05, Math.min(1, Number(transform.h || 1)));
    var y = Math.max(0, Math.min(1 - h, Number(transform.y || 0)));
    var profile = (settings.liveRouting || {}).profile || {};
    var placement = profile.kind === 'headwear' ? 'headwear' :
      field === 'front' && w <= .48 && h <= .48 && y + h / 2 < .58 ? 'chest' : field;
    var bounds = placement === 'chest' ? profile.chest || [4.5, 4.5] : profile.full || [11, 13];
    var width = bounds[0] * w;
    var height = bounds[1] * h;
    if (analysis.width && analysis.height) {
      var aspect = analysis.width / analysis.height;
      width = Math.min(width, height * aspect);
      height = Math.min(height, width / aspect);
    }
    var coefficients = analysis.stitch_coefficients;
    var stitches = 0;
    if (base.method === 'embroidery' && base.production_color_count) {
      stitches = Math.max(350, Math.min(50000, Math.round(width * height * coefficients.fill +
        (width + height) * coefficients.outline + (base.production_color_count - 1) * coefficients.change + coefficients.overhead)));
    }
    var warnings = base.warnings.slice();
    if (base.full_color_raster_retained && Math.min(analysis.width / width, analysis.height / height) < 150) {
      warnings.push('This image may look soft at the selected size.');
    }
    return Object.assign({}, base, {
      placement: placement,
      dimensions: { width: width, height: height, unit: 'in' },
      stitches: stitches,
      warnings: warnings
    });
  }

  window.sunstreakerArtworkReport = artworkReport;

  function reportQuantity() {
    var grid = document.querySelector('[data-btx-fyg-sizes]');
    if (grid) return Array.from(grid.querySelectorAll('input[data-variation-id]')).reduce(function (total, input) {
      return total + Math.max(0, parseInt(input.value, 10) || 0);
    }, 0);
    var quantity = document.querySelector('form.cart input[name="quantity"]');
    return quantity ? Number(quantity.value) : 1;
  }

  function showDecorationEstimate(openWarningFor) {
    var node = document.querySelector('[data-sunstreaker-decoration-estimate]');
    if (!node) return;
    var quantity = reportQuantity();
    var markup = fields.map(function (field) {
      var art = state.arts[field];
      var report = art.analysis && artworkReport(field, art.analysis, art.transform || {}, quantity);
      if (!report) return '';
      var count = report.original_meaningful_color_count;
      var embroidery = report.method === 'embroidery';
      var productionCount = embroidery
        ? Number(report.production_color_count || 0)
        : Number((art.analysis.screen || {}).count || 0);
      var withinLimit = embroidery || Boolean((art.analysis.screen || {}).within_limit);
      var summary = count + ' color' + (count === 1 ? '' : 's') + ' detected. ';
      summary += withinLimit && productionCount
        ? 'Simplified to ' + productionCount + ' for printing.'
        : 'Full-color printing.';
      if (openWarningFor === field && embroidery && report.color_merging_map.length) {
        showArtworkDialog('Please review the proposed thread colors. Final thread choices and stitch count are confirmed during digitizing.');
      }
      return '<section aria-label="' + escapeHtml(field + ' artwork') + '"><strong class="sunstreaker-color-report__summary">' +
        (fields.length > 1 ? escapeHtml(field.charAt(0).toUpperCase() + field.slice(1)) + ': ' : '') +
        escapeHtml(summary) + '</strong></section>';
    }).join('');
    node.hidden = !markup;
    if (node.sunstreakerMarkup !== markup) {
      node.sunstreakerMarkup = markup;
      node.innerHTML = markup;
    }
  }

  function showArtworkDialog(message) {
    var dialog = document.querySelector('[data-sunstreaker-art-dialog]');
    if (!dialog || !dialog.showModal) return;
    var messageNode = dialog.querySelector('[data-sunstreaker-art-dialog-message]');
    var close = dialog.querySelector('[data-sunstreaker-art-dialog-close]');
    if (messageNode) messageNode.textContent = message;
    if (close && !close.dataset.bound) {
      close.dataset.bound = '1';
      close.addEventListener('click', function () { dialog.close(); });
    }
    if (!dialog.open) dialog.showModal();
  }

  function bindUploadControls() {
    fields.forEach(function (field) {
      var button = artButton(field);
      var file = artFileInput(field);
      var clear = artClearButton(field);

      if (button && file) {
        button.addEventListener('click', function (event) {
          event.preventDefault();
          file.click();
        });
      }

      if (file) {
        file.addEventListener('change', function () {
          var chosen = file.files && file.files[0] ? file.files[0] : null;
          if (!chosen) return;
          uploadArtwork(field, chosen);
        });
      }

      if (clear) {
        clear.addEventListener('click', function (event) {
          event.preventDefault();
          clearArtwork(field);
        });
      }
    });
  }

  function bindSubmitGuard() {
    var form = document.querySelector('form.cart');
    if (!form) return;
    var initialColor = form.querySelector('select[name="attribute_color"],select[name="attribute_pa_color"]');
    if (initialColor) {
      initialColor.value = '';
      initialColor.dispatchEvent(new Event('change', { bubbles: true }));
    }

    var dialog = document.querySelector('[data-sunstreaker-customize-dialog]');
    var continueButton = dialog && dialog.querySelector('[data-sunstreaker-customize-continue]');
    var title = dialog && dialog.querySelector('[data-sunstreaker-customize-title]');
    var message = dialog && dialog.querySelector('[data-sunstreaker-customize-message]');
    var pendingRequirement = '';
    function selectedColor() {
      var color = form.querySelector('select[name="attribute_color"],select[name="attribute_pa_color"]');
      return color ? color.value : '';
    }
    function quantityTotal() {
      return Array.prototype.slice.call(form.querySelectorAll('[data-btx-fyg-sizes] input[data-variation-id]')).reduce(function (total, input) {
        return total + Math.max(0, parseInt(input.value || '0', 10) || 0);
      }, 0);
    }
    function requirements() {
      var missing = [];
      if (!selectedColor()) missing.push('color');
      if (form.querySelector('[data-btx-fyg-sizes]') && quantityTotal() <= 0) missing.push('quantity');
      if (!fields.some(function (field) {
        var input = artUrlInput(field);
        var stateUrl = state.arts[field] && String(state.arts[field].url || '').trim();
        var inputUrl = input && String(input.value || '').trim();
        // The preview state is authoritative immediately after an upload;
        // keep the posted hidden field in step with it before allowing cart.
        if (!inputUrl && stateUrl && input) {
          input.value = stateUrl;
          dispatchInputEvents(input);
          inputUrl = stateUrl;
        }
        return inputUrl !== '' || stateUrl !== '';
      })) missing.push('artwork');
      return missing;
    }
    function showRequirement(type) {
      pendingRequirement = type;
      if (title) title.textContent = type === 'color' ? 'Choose a garment color' : (type === 'quantity' ? 'Choose a quantity' : 'Add a design');
      if (message) message.textContent = type === 'color'
        ? 'Choose a garment color before adding this item to your cart.'
        : (type === 'quantity' ? 'Enter at least one size quantity before adding this item to your cart.' : 'Add front or back artwork before adding this item to your cart.');
      if (continueButton) continueButton.textContent = 'Fix selection';
      if (dialog && dialog.showModal && !dialog.open) dialog.showModal();
    }
    function closeCustomizeDialog() {
      if (dialog && dialog.close && dialog.open) dialog.close();
    }
    function focusMissing() {
      closeCustomizeDialog();
      var focusTarget = pendingRequirement === 'color'
        ? form.querySelector('select[name="attribute_color"],select[name="attribute_pa_color"]')
        : (pendingRequirement === 'quantity' ? form.querySelector('[data-btx-fyg-sizes] input[data-variation-id]') : form.querySelector('[data-art-field] button'));
      if (focusTarget) focusTarget.focus();
    }
    if (continueButton) continueButton.addEventListener('click', focusMissing);
    if (dialog) dialog.addEventListener('cancel', closeCustomizeDialog);

    document.addEventListener('submit', function (event) {
      if (event.target !== form) return;
      var missing = requirements();
      if (!missing.length) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      showRequirement(missing[0]);
    }, true);

    form.addEventListener('submit', function (event) {
      var missing = requirements();
      if (missing.length) {
        event.preventDefault();
        showRequirement(missing[0]);
        return;
      }
      fields.forEach(function (field) {
        if (state.arts[field].url === '') return;
        if (artTransformInput(field) && artTransformInput(field).value !== '') return;
        writeTransform(field, currentTransform(field));
      });
      if (state.pendingUploads > 0) {
        event.preventDefault();
        alert(statusText('artUploadPending', 'Artwork is still uploading. Please wait.'));
      }
    });
  }

  function currentTransform(field) {
    var art = state.arts[field];
    if (art.transform) return fitTransformToArtwork(field, art.transform);
    if (art.natural.w <= 0 || art.natural.h <= 0) return null;
    return sanitizeTransform(defaultTransform(field));
  }

  function onPointerDown(event) {
    var boundary = event.target.closest('.sunstreaker-front-back__boundary');
    var field;
    var target;
    var rect;
    var transform;

    if (editingBoundaries()) return;
    if (!boundary || !state.stage || !state.stage.contains(boundary)) return;
    if (typeof event.button === 'number' && event.button !== 0) return;

    field = boundary.dataset.field;
    if (!field || !state.arts[field] || state.arts[field].url === '') return;

    target = event.target;
    showUi();

    if (target.closest('.sunstreaker-front-back__remove')) {
      event.preventDefault();
      clearArtwork(field);
      if (!supportsHoverUi()) scheduleUiHide(1000);
      return;
    }
    if (!target.closest('.sunstreaker-front-back__art') && !target.closest('.sunstreaker-front-back__handle')) return;

    rect = boundary.getBoundingClientRect();
    if (!rect.width || !rect.height) return;

    transform = currentTransform(field);
    if (!transform) return;
    if (!transformsEqual(state.arts[field].transform, transform)) writeTransform(field, transform);
    debugLog(field, 'pointerdown', true);
    state.drag = {
      pointerId: event.pointerId,
      field: field,
      mode: target.closest('.sunstreaker-front-back__handle') ? 'resize' : 'move',
      startX: event.clientX,
      startY: event.clientY,
      boundaryWidth: rect.width,
      boundaryHeight: rect.height,
      origin: transform,
      centered: false,
      target: target
    };

    if (target.setPointerCapture) target.setPointerCapture(event.pointerId);
    event.preventDefault();
  }

  function onPointerMove(event) {
    var dxPx, dyPx, next, art, ratio, deltaPx, maxWpx, maxHpx, newWpx, newHpx, snapThreshold;
    if (!state.drag) return;

    art = state.arts[state.drag.field];
    next = sanitizeTransform(state.drag.origin);
    dxPx = event.clientX - state.drag.startX;
    dyPx = event.clientY - state.drag.startY;

    if (state.drag.mode === 'move') {
      next.x = state.drag.origin.x + (dxPx / state.drag.boundaryWidth);
      next.y = state.drag.origin.y + (dyPx / state.drag.boundaryHeight);
      next = sanitizeTransform(next);
    } else {
      ratio = art.natural.h / Math.max(art.natural.w, 1);
      deltaPx = Math.max(dxPx, dyPx);
      newWpx = Math.max(20, (state.drag.origin.w * state.drag.boundaryWidth) + deltaPx);
      newHpx = ratio > 0 ? newWpx * ratio : newWpx;
      maxWpx = Math.max(20, (1 - state.drag.origin.x) * state.drag.boundaryWidth);
      maxHpx = Math.max(20, (1 - state.drag.origin.y) * state.drag.boundaryHeight);

      if (newWpx > maxWpx) {
        newWpx = maxWpx;
        newHpx = ratio > 0 ? newWpx * ratio : newWpx;
      }
      if (newHpx > maxHpx) {
        newHpx = maxHpx;
        newWpx = ratio > 0 ? newHpx / ratio : newHpx;
      }

      next.w = newWpx / state.drag.boundaryWidth;
      next.h = newHpx / state.drag.boundaryHeight;
      next = sanitizeTransform(next);
    }

    snapThreshold = 10 / Math.max(1, state.drag.boundaryWidth);
    state.drag.centered = Math.abs((next.x + (next.w / 2)) - 0.5) <= snapThreshold;
    if (state.drag.mode === 'move' && state.drag.centered) {
      next.x = (1 - next.w) / 2;
      next = sanitizeTransform(next);
    }

    if (state.drag.mode === 'move' && state.drag.field === 'front' && next.w <= 0.48 && next.h <= 0.48 && (next.y + next.h / 2) <= 0.58) {
      var chestTarget = (next.x + next.w / 2) < 0.5 ? 0.28 : 0.72;
      if (Math.abs((next.x + next.w / 2) - chestTarget) <= snapThreshold * 2) {
        next.x = clamp(chestTarget - next.w / 2, 0, 1 - next.w);
        next.y = clamp(0.28 - next.h / 2, 0, 1 - next.h);
      }
    }

    writeTransform(state.drag.field, next);
    scheduleRender();
    debugLog(state.drag.field, state.drag.mode, false);
    event.preventDefault();
  }

  function endPointer(event) {
    if (!state.drag) return;
    if (state.drag.target && typeof state.drag.target.releasePointerCapture === 'function' && event && event.pointerId === state.drag.pointerId) {
      try { state.drag.target.releasePointerCapture(event.pointerId); } catch (error) {}
    }
    state.drag = null;
    scheduleRender();
    if (supportsHoverUi()) {
      if (!state.frame || !state.frame.matches || !state.frame.matches(':hover')) hideUi();
    } else {
      scheduleUiHide(1000);
    }
  }

  function bindObservers() {
    var gallery = document.querySelector('.woocommerce-product-gallery');
    if (!gallery || state.observer) return;

    if (window.MutationObserver) {
      state.observer = new MutationObserver(scheduleRender);
      state.observer.observe(gallery, {
        attributes: true,
        childList: true,
        subtree: true,
        attributeFilter: ['class', 'style', 'src', 'srcset']
      });
    }

    if (window.jQuery) {
      window.jQuery(document.body).on('found_variation reset_image', function () {
        window.setTimeout(scheduleRender, 50);
        window.setTimeout(scheduleRender, 250);
      });
      window.jQuery(document).on('click', '.flex-control-thumbs img, .woocommerce-product-gallery__thumbnail img', function () {
        window.setTimeout(scheduleRender, 50);
        window.setTimeout(scheduleRender, 250);
      });
    }
  }

  function bindOneColorPreview() {
    var checkbox = document.querySelector('[data-btx-fyg-one-color] input');
    if (!checkbox || checkbox.dataset.sunstreakerBound === 'yes') return;
    checkbox.dataset.sunstreakerBound = 'yes';
    var sync = function () {
      if (state.stage) state.stage.classList.toggle('sunstreaker-one-color-preview', checkbox.checked);
      scheduleRender();
    };
    checkbox.addEventListener('change', sync);
    sync();
  }

  function bindArtFixQuote() {
    var toggle = document.querySelector('[data-sunstreaker-fix-art]');
    var dialog = document.querySelector('[data-sunstreaker-quote-dialog]');
    if (!toggle || !dialog || toggle.dataset.sunstreakerBound === 'yes') return;
    toggle.dataset.sunstreakerBound = 'yes';
    // The quote uses its own AJAX request. Keep its required inputs outside the cart form.
    document.body.appendChild(dialog);
    var close = dialog.querySelector('[data-sunstreaker-quote-close]');
    var cancel = dialog.querySelector('[data-sunstreaker-quote-cancel]');
    var submit = dialog.querySelector('[data-sunstreaker-quote-submit]');
    var error = dialog.querySelector('[data-sunstreaker-quote-error]');
    var open = function () {
      var hasArt = fields.some(function (field) { var input = artUrlInput(field); return input && input.value; });
      var intro = dialog.querySelector('[data-sunstreaker-quote-intro]');
      if (intro) intro.textContent = hasArt ? 'Send us your artwork and garment details. We will review the design and email a quote that includes the $35 design-service fee.' : 'Please upload your artwork first, then enter your email so our designers can review it and prepare a quote that includes the $35 design-service fee.';
      dialog.hidden = false; dialog.classList.add('is-open'); var email = dialog.querySelector('[data-sunstreaker-quote-email]'); if (email) email.focus();
    };
    var dismiss = function () { if (!submit.disabled) { dialog.hidden = true; dialog.classList.remove('is-open'); } };
    toggle.addEventListener('change', function () { if (toggle.checked) open(); });
    close.addEventListener('click', dismiss); cancel.addEventListener('click', function () { toggle.checked = false; dismiss(); });
    submit.addEventListener('click', function () {
      var name = dialog.querySelector('[data-sunstreaker-quote-name]');
      var email = dialog.querySelector('[data-sunstreaker-quote-email]');
      var notes = dialog.querySelector('[data-sunstreaker-quote-notes]');
      if (!name.value.trim() || !email.validity.valid) { error.textContent = 'Please enter your name and a valid email address.'; error.hidden = false; return; }
      var sizes = {}, total = 0;
      document.querySelectorAll('[data-btx-fyg-sizes] input[data-variation-id]').forEach(function (input) { var quantity = Math.max(0, parseInt(input.value || '0', 10) || 0); if (quantity) { sizes[input.dataset.sizeValue] = quantity; total += quantity; } });
      var artwork = Object.fromEntries(fields.map(function (field) { return [field, artUrlInput(field)?.value || '']; }).filter(function (entry) { return entry[1]; }));
      var route = (window.BearFindYourGear && window.BearFindYourGear.product && window.BearFindYourGear.product.pricing) || {};
      var data = new URLSearchParams({ action: 'sunstreaker_art_fix_quote', _ajax_nonce: settings.nonce || '', product_id: String(settings.productId || ''), name: name.value.trim(), email: email.value.trim(), notes: notes.value.trim(), configuration: JSON.stringify({ color: document.querySelector('[name="btx_fyg_color"]')?.value || document.querySelector('[name^="attribute_color"]')?.value || '', sizes: sizes, total: total, colors: Number(document.querySelector('[data-btx-fyg-colors]')?.value || 0), method: document.querySelector('[data-btx-fyg-method]')?.value || '', artwork: artwork }) });
      submit.disabled = true; error.hidden = true;
      fetch(settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data }).then(function (response) { return response.json(); }).then(function (result) { if (!result.success) throw new Error(result.data && result.data.message || 'We could not send the request.'); dialog.querySelector('.sunstreaker-quote-dialog__content').innerHTML = '<p class="sunstreaker-quote-dialog__success">We’ve received it and will send your quote shortly.</p>'; submit.hidden = true; cancel.textContent = 'Close'; }).catch(function (requestError) { error.textContent = requestError.message; error.hidden = false; }).finally(function () { submit.disabled = false; });
    });
  }

  function boot() {
    fields.forEach(syncFieldFromInputs);
    bindUploadControls();
    bindSubmitGuard();
    bindObservers();
    bindOneColorPreview();
    bindArtFixQuote();
    document.addEventListener('pointermove', onPointerMove, { passive: false });
    document.addEventListener('pointerup', endPointer);
    document.addEventListener('pointercancel', endPointer);
    document.addEventListener('input', function (event) {
      if (event.target.matches('form.cart input[name="quantity"], [data-btx-fyg-sizes] input')) showDecorationEstimate();
    });
    document.addEventListener('change', function (event) {
      if (event.target.matches('form.cart input[name="quantity"], [data-btx-fyg-sizes] input')) showDecorationEstimate();
    });
    document.addEventListener('btx:garment-color-changed', reanalyzeArtworkForGarment);
    window.addEventListener('resize', scheduleRender);
    window.addEventListener('load', scheduleRender);
    window.sunstreakerFrontBackDebug = function (field) {
      if (field === 'back') return debugSnapshot('back', 'manual');
      if (field === 'front') return debugSnapshot('front', 'manual');
      return {
        front: debugSnapshot('front', 'manual'),
        back: debugSnapshot('back', 'manual')
      };
    };
    window.sunstreakerFrontBackStatusDebug = function (field) {
      if (field === 'back') return statusDebugSnapshot('back', 'manual');
      return statusDebugSnapshot('front', 'manual');
    };
    window.sunstreakerFrontBackWatchStatus = function (field) {
      if (field === 'back') return watchStatus('back');
      return watchStatus('front');
    };
    scheduleRender();
    window.setTimeout(scheduleRender, 150);
    window.setTimeout(scheduleRender, 600);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
