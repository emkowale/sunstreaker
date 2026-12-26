(function () {
  'use strict';

  var settings = window.sunstreakerPreview || null;
  if (!settings || !settings.productId) return;
  window.__sunstreakerFrontendBooted = window.__sunstreakerFrontendBooted || {};
  if (window.__sunstreakerFrontendBooted[settings.productId]) return;
  window.__sunstreakerFrontendBooted[settings.productId] = true;

  var defaults = settings.defaults || {
    name: { x: 0.22, y: 0.26, w: 0.56, h: 0.12 },
    number: { x: 0.30, y: 0.41, w: 0.40, h: 0.24 },
    logo: { x: 0.18, y: 0.20, w: 0.20, h: 0.20 },
    right_chest: { x: 0.18, y: 0.20, w: 0.34, h: 0.12 }
  };
  var textFields = ['name', 'number'];
  var previewDefaults = settings.previewDefaults || {
    name: '',
    number: '',
    rightChestNameCredentials: 'Name & Credentials',
    rightChestDepartment: 'Department'
  };
  var previewFontStack = settings.fontStack || '"Varsity Block","Freshman","College","Oswald","Arial Black",sans-serif';
  var rightChestFontStack = settings.rightChestFontStack || previewFontStack;
  var constraints = settings.constraints || {};
  var pricingSettings = settings.pricing && typeof settings.pricing === 'object' ? settings.pricing : {};
  var rightChestMaxWidthIn = Math.max(0.01, Number(constraints.rightChestMaxWidthIn || 4));
  var rightChestMinLetterHeightIn = Math.max(0.01, Number(constraints.rightChestMinLetterHeightIn || 0.25));
  var debugMode = debugModeEnabled();
  var useNameNumber = settingEnabled(settings.useNameNumber);
  var useLogos = settingEnabled(settings.useLogos);
  var useRightChestText = settingEnabled(settings.useRightChestText);
  var useFrontBack = settingEnabled(settings.useFrontBack);
  var decorationLocations = settings.decorationLocations || (useFrontBack ? ['front', 'back'] : []);
  var logoOptions = Array.isArray(settings.logos) ? settings.logos : [];
  var logoLocationSettings = settings.logoLocations && typeof settings.logoLocations === 'object' ? settings.logoLocations : {};
  var logoLocationKeys = Object.keys(logoLocationSettings);
  var boundaryKeys = Object.keys(defaults).filter(function (field) {
    if (field === 'logo') return false;
    if ((field === 'front' || field === 'back') && decorationLocations.indexOf(field) === -1) return false;
    return true;
  });
  var logoMap = {};
  var strings = settings.strings || {};
  var labels = { name: 'Name', number: 'Number', right_chest: 'Right Chest' };
  var state = {
    image: null,
    frame: null,
    stage: null,
    controls: null,
    logoDropdowns: [],
    logoDropdownHandlersBound: false,
    primaryButton: null,
    mockupButton: null,
    cancelButton: null,
    statusEl: null,
    observer: null,
    resizeObserver: null,
    rafId: 0,
    drag: null,
    editing: false,
    generatedAssetSubmitting: false,
    generatedAssetPreparing: false,
    debug: debugMode,
    currentBasePrice: normalizePriceNumber(pricingSettings.baseDisplayPrice),
    currentBaseRegularPrice: normalizePriceNumber(pricingSettings.baseDisplayRegularPrice),
    boundaries: normalizeBoundaries(settings.boundaries || defaults),
    savedBoundaries: normalizeBoundaries(settings.boundaries || defaults),
    els: {}
  };

  logoOptions.forEach(function (logo) {
    var id = Number(logo && logo.id);
    if (!id) return;
    logoMap[String(id)] = logo;
  });
  logoLocationKeys.forEach(function (locationKey) {
    labels[logoBoundaryField(locationKey)] = logoLocationLabel(locationKey);
  });

  function clamp(value, min, max) { return Math.max(min, Math.min(max, value)); }
  function normalizePriceNumber(value) {
    var number = Number(value);
    return Number.isFinite(number) ? number : null;
  }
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
  function statusText(key, fallback) { return strings[key] || fallback; }
  function roundValue(value) { return Math.round(value * 1000000) / 1000000; }
  function cloneRect(rect) { return { x: rect.x, y: rect.y, w: rect.w, h: rect.h }; }
  function debugModeEnabled() {
    var search = window.location && typeof window.location.search === 'string' ? window.location.search : '';
    if (window.SUNSTREAKER_DEBUG === true) return true;
    if (/(?:\?|&)sunstreaker_debug=1(?:&|$)/.test(search)) return true;
    try {
      return !!(window.localStorage && window.localStorage.getItem('sunstreakerDebug') === '1');
    } catch (error) {
      return false;
    }
  }
  function previewDefaultValue(key, fallback) {
    if (!Object.prototype.hasOwnProperty.call(previewDefaults, key)) return String(fallback);
    if (previewDefaults[key] === null || typeof previewDefaults[key] === 'undefined') return '';
    return String(previewDefaults[key]);
  }
  function logoBoundaryField(locationKey) { return 'logo_' + String(locationKey || ''); }
  function isLogoLocationField(field) { return typeof field === 'string' && field.indexOf('logo_') === 0; }
  function logoLocationKeyForField(field) { return isLogoLocationField(field) ? field.slice(5) : ''; }
  function logoLocationLabel(locationKey) {
    var location = logoLocationSettings[locationKey];
    if (location && typeof location.label === 'string' && location.label.trim() !== '') return location.label.trim();
    return String(locationKey || '').replace(/_/g, ' ').replace(/\b\w/g, function (char) { return char.toUpperCase(); });
  }
  function fieldInputId(field) { return field === 'logo' ? 'sunstreaker_logo_id' : 'sunstreaker_' + field; }
  function inputFor(field) { return document.getElementById(fieldInputId(field)); }
  function fontInputFor(group) {
    return document.getElementById(group === 'right_chest' ? 'sunstreaker_right_chest_font_choice' : 'sunstreaker_font_choice');
  }
  function rightChestInput(part) {
    if (part === 'name') return document.getElementById('sunstreaker_right_chest_name_credentials');
    if (part === 'department') return document.getElementById('sunstreaker_right_chest_department');
    return null;
  }
  function artUrlInput(field) {
    if (field !== 'front' && field !== 'back') return null;
    return document.getElementById('sunstreaker_' + field + '_art_url');
  }
  function fieldEnabled(field) {
    if (isLogoLocationField(field)) return useLogos && Object.prototype.hasOwnProperty.call(logoLocationSettings, logoLocationKeyForField(field));
    if (field === 'name' || field === 'number') return useNameNumber;
    if (field === 'right_chest') return useRightChestText;
    if (field === 'front' || field === 'back') return decorationLocations.indexOf(field) !== -1;
    return false;
  }
  function isTextField(field) { return textFields.indexOf(field) !== -1; }
  function isRightChestField(field) { return field === 'right_chest'; }
  function selectedFontOption(selectEl) {
    if (!selectEl || !selectEl.options || selectEl.selectedIndex < 0) return null;
    return selectEl.options[selectEl.selectedIndex] || null;
  }
  function optionFontStack(optionEl) {
    return optionEl ? String(optionEl.getAttribute('data-font-stack') || '') : '';
  }
  function groupFontStack(group) {
    var selectEl = fontInputFor(group);
    var optionEl = selectedFontOption(selectEl);
    var stack = optionFontStack(optionEl);
    return stack || (group === 'right_chest' ? rightChestFontStack : previewFontStack);
  }
  function primaryFontFamily(stack) {
    var normalized = String(stack || '').trim();
    var quotedMatch;
    if (!normalized) return '';
    quotedMatch = normalized.match(/"([^"]+)"/);
    if (quotedMatch && quotedMatch[1]) return quotedMatch[1];
    return normalized.split(',')[0].trim().replace(/^['"]|['"]$/g, '');
  }
  function fontFamiliesFromStack(stack) {
    return String(stack || '').split(',').map(function (part) {
      return String(part || '').trim().replace(/^['"]|['"]$/g, '');
    }).filter(function (family) {
      return family !== '';
    });
  }
  function groupFontChoiceKey(group) {
    var selectEl = fontInputFor(group);
    return selectEl && typeof selectEl.value === 'string' ? String(selectEl.value).trim() : '';
  }
  function rightChestFontProfile() {
    var choiceKey = groupFontChoiceKey('right_chest');
    var stack = groupFontStack('right_chest');
    if (choiceKey === 'birds_of_paradise' || /birds of paradise|alex brush|allura/i.test(stack)) {
      return { script: true, width: 1.34, height: 1.42, tracking: 0.000, nameWeight: '400', departmentWeight: '400', paddingX: 0.12, paddingY: 0.16, gap: 0.12 };
    }
    if (choiceKey === 'caveat_brush' || /caveat brush/i.test(stack)) {
      return { script: true, width: 1.28, height: 1.34, tracking: 0.001, nameWeight: '400', departmentWeight: '400', paddingX: 0.10, paddingY: 0.14, gap: 0.10 };
    }
    if (choiceKey === 'ravi_prakash' || /ravi prakash/i.test(stack)) {
      return { script: true, width: 1.28, height: 1.32, tracking: 0.002, nameWeight: '400', departmentWeight: '400', paddingX: 0.10, paddingY: 0.14, gap: 0.10 };
    }
    if (choiceKey === 'baloo' || /baloo/i.test(stack)) {
      return { script: false, width: 1.22, height: 1.18, tracking: 0.002, nameWeight: '600', departmentWeight: '500', paddingX: 0.07, paddingY: 0.09, gap: 0.08 };
    }
    if (choiceKey === 'original_surfer' || /original surfer/i.test(stack)) {
      return { script: false, width: 1.24, height: 1.18, tracking: 0.002, nameWeight: '400', departmentWeight: '400', paddingX: 0.07, paddingY: 0.09, gap: 0.08 };
    }
    if (choiceKey === 'averia_serif_libre' || /averia serif libre/i.test(stack)) {
      return { script: false, width: 1.22, height: 1.24, tracking: 0.002, nameWeight: '700', departmentWeight: '400', paddingX: 0.07, paddingY: 0.09, gap: 0.08 };
    }
    if (choiceKey === 'arial' || /arial|liberation sans|helvetica/i.test(stack)) {
      return { script: false, width: 1.18, height: 1.18, tracking: 0.000, nameWeight: '700', departmentWeight: '400', paddingX: 0.06, paddingY: 0.08, gap: 0.08 };
    }
    return { script: false, width: 1.18, height: 1.18, tracking: 0.001, nameWeight: '600', departmentWeight: '500', paddingX: 0.06, paddingY: 0.08, gap: 0.08 };
  }
  function rightChestUsesScriptFont() {
    return rightChestFontProfile().script;
  }
  function rightChestFitBuffer() {
    var profile = rightChestFontProfile();
    return { width: profile.width, height: profile.height };
  }
  function rightChestMinHeightRatio() {
    return rightChestMinLetterHeightIn / rightChestMaxWidthIn;
  }
  function rightChestMinHeightPx(boxWidthPx) {
    return Math.max(1, boxWidthPx * rightChestMinHeightRatio());
  }
  function textFitBuffer(field) {
    if ((field === 'right_chest_name' || field === 'right_chest_department') && rightChestUsesScriptFont()) {
      return rightChestFitBuffer();
    }
    if (field === 'right_chest_name' || field === 'right_chest_department') {
      return rightChestFitBuffer();
    }
    return { width: 1, height: 1 };
  }
  function loadPreviewFont(group) {
    var fontsApi = document.fonts;
    if (!fontsApi || typeof fontsApi.load !== 'function') return;
    fontFamiliesFromStack(groupFontStack(group)).slice(0, 4).forEach(function (family) {
      family = family.replace(/"/g, '');
      ['400', '600', '700'].forEach(function (weight) {
        fontsApi.load(weight + ' 32px "' + family + '"', 'Ag').then(scheduleRender, function () {});
      });
    });
  }
  function applyFontSelectStyles() {
    Array.prototype.forEach.call(document.querySelectorAll('.sunstreaker-font-select'), function (selectEl) {
      var optionEl = selectedFontOption(selectEl);
      var stack = optionFontStack(optionEl);
      selectEl.style.fontFamily = stack || '';
    });
  }

  function scrubText(value) {
    return String(value || '').replace(/\s+/g, ' ').trim().toLowerCase();
  }

  function scrubSetSelectByLabel(selectEl, label) {
    var target = scrubText(label);
    var i;
    var option;
    if (!selectEl || !selectEl.options) return false;

    if (target === '') {
      selectEl.value = '';
      return true;
    }

    for (i = 0; i < selectEl.options.length; i += 1) {
      option = selectEl.options[i];
      if (scrubText(option.textContent || option.value) !== target && scrubText(option.value) !== target) continue;
      selectEl.value = option.value;
      return true;
    }

    return false;
  }

  function scrubSelectedLabel(selectEl) {
    var option;
    if (!selectEl || !selectEl.options || selectEl.selectedIndex < 0 || !selectEl.value) return '';
    option = selectEl.options[selectEl.selectedIndex] || null;
    return option && option.textContent ? String(option.textContent).trim() : '';
  }

  function scrubFindNativeSelect(nativeName) {
    var nativeSelects = document.querySelectorAll('form.cart select[name]');
    var i;
    for (i = 0; i < nativeSelects.length; i += 1) {
      if (String(nativeSelects[i].getAttribute('name') || '') === nativeName) {
        return nativeSelects[i];
      }
    }
    return null;
  }

  function scrubDispatchNativeChange(selectEl) {
    if (!selectEl) return;
    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function scrubSyncCustomFromNative(customSelect, nativeSelect) {
    var label = scrubSelectedLabel(nativeSelect);
    if (!scrubSetSelectByLabel(customSelect, label)) customSelect.value = '';
  }

  function scrubSyncNativeFromCustom(customSelect, nativeSelect) {
    var previousValue;
    if (!customSelect || !nativeSelect) return;

    previousValue = String(nativeSelect.value || '');
    if (customSelect.disabled || customSelect.value === '') {
      nativeSelect.value = '';
    } else if (!scrubSetSelectByLabel(nativeSelect, customSelect.value)) {
      nativeSelect.value = '';
    }

    if (String(nativeSelect.value || '') !== previousValue) {
      scrubDispatchNativeChange(nativeSelect);
    }
  }

  function scrubSyncFieldState(fieldEl, enabled) {
    var customSelect = fieldEl ? fieldEl.querySelector('.sunstreaker-scrubs__select') : null;
    var nativeSelect = fieldEl && fieldEl._sunstreakerNativeSelect ? fieldEl._sunstreakerNativeSelect : null;
    if (!customSelect || !nativeSelect) return;

    if (!enabled) {
      if (nativeSelect.value !== '') {
        nativeSelect.value = '';
        scrubDispatchNativeChange(nativeSelect);
      }
      return;
    }

    scrubSyncNativeFromCustom(customSelect, nativeSelect);
  }

  function bindScrubNativeSelects(root) {
    Array.prototype.forEach.call(root.querySelectorAll('.sunstreaker-scrubs__field'), function (fieldEl) {
      var customSelect = fieldEl.querySelector('.sunstreaker-scrubs__select');
      var nativeName = String(fieldEl.getAttribute('data-native-name') || '');
      var nativeSelect;
      var nativeRow;

      if (!customSelect || !nativeName) return;

      nativeSelect = scrubFindNativeSelect(nativeName);
      if (!nativeSelect) return;

      nativeRow = nativeSelect.closest('tr') || nativeSelect.closest('.value') || nativeSelect.closest('.form-row') || null;
      if (nativeRow) nativeRow.classList.add('sunstreaker-scrubs__native-source');

      fieldEl._sunstreakerNativeSelect = nativeSelect;

      customSelect.addEventListener('change', function () {
        scrubSyncNativeFromCustom(customSelect, nativeSelect);
      });
      nativeSelect.addEventListener('change', function () {
        if (customSelect.disabled) return;
        scrubSyncCustomFromNative(customSelect, nativeSelect);
      });

      if (customSelect.value !== '') {
        scrubSyncNativeFromCustom(customSelect, nativeSelect);
      } else {
        scrubSyncCustomFromNative(customSelect, nativeSelect);
      }
    });
  }

  function relocateScrubCard(root) {
    var cartForm = document.querySelector('form.cart');
    var title = document.querySelector('.summary .product_title, .summary .entry-title, .product .summary h1.product_title, .product .summary h1.entry-title');

    if (cartForm) {
      if (!cartForm.id) cartForm.id = 'sunstreaker-cart-form-' + String(settings.productId || 'product');
      Array.prototype.forEach.call(root.querySelectorAll('input[name], select[name], textarea[name]'), function (control) {
        control.setAttribute('form', cartForm.id);
      });
    }

    if (!title || !title.parentNode) return;
    title.parentNode.insertBefore(root, title.nextSibling);
    root.classList.add('is-relocated');
  }

  function syncScrubCard(root) {
    var yesInput = root.querySelector('input[name="sunstreaker_scrubs"][value="yes"]');
    var card = root.querySelector('[data-sunstreaker-scrubs-card]');
    var enabled = !!(yesInput && yesInput.checked);

    root.classList.toggle('is-active', enabled);
    if (card) card.setAttribute('aria-hidden', enabled ? 'false' : 'true');

    Array.prototype.forEach.call(root.querySelectorAll('.sunstreaker-scrubs__select'), function (selectEl) {
      var fieldEl = selectEl.closest('.sunstreaker-scrubs__field');
      selectEl.disabled = !enabled;
      selectEl.required = enabled;
      if (fieldEl) scrubSyncFieldState(fieldEl, enabled);
    });
  }

  function bindScrubFields() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-sunstreaker-scrubs]'), function (root) {
      relocateScrubCard(root);
      bindScrubNativeSelects(root);
      Array.prototype.forEach.call(root.querySelectorAll('input[name="sunstreaker_scrubs"]'), function (input) {
        input.addEventListener('change', function () {
          syncScrubCard(root);
        });
      });
      syncScrubCard(root);
    });
  }

  function selectedLogoLocationEntries() {
    return Array.prototype.slice.call(document.querySelectorAll('[data-logo-location]')).map(function (row) {
      var select = row.querySelector('[data-logo-location-select]');
      var locationKey = String(row.getAttribute('data-logo-location') || '');
      return {
        row: row,
        select: select,
        locationKey: locationKey,
        logoId: select ? sanitizeLogoId(select.value) : 0
      };
    }).filter(function (entry) {
      return entry.locationKey !== '';
    });
  }

  function selectedLogoLocationEntry(locationKey) {
    var matches = selectedLogoLocationEntries().filter(function (entry) {
      return entry.locationKey === locationKey;
    });
    return matches.length ? matches[0] : null;
  }

  function syncLogoLocationFields() {
    var hiddenLogoInput = document.getElementById('sunstreaker_logo_id');
    var firstSelectedLogoId = 0;

    selectedLogoLocationEntries().forEach(function (entry) {
      entry.row.classList.toggle('is-active', !!entry.logoId);
      if (!firstSelectedLogoId && entry.logoId) {
        firstSelectedLogoId = entry.logoId;
      }
    });

    if (hiddenLogoInput) {
      hiddenLogoInput.value = firstSelectedLogoId ? String(firstSelectedLogoId) : '';
      hiddenLogoInput.dispatchEvent(new Event('change', { bubbles: true }));
    }
    scheduleRender();
  }

  function bindLogoLocationFields() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-logo-location-select]'), function (selectEl) {
      selectEl.addEventListener('change', syncLogoLocationFields);
    });
    syncLogoLocationFields();
  }

  function cloneBoundaries(boundaries) {
    var cloned = {};
    boundaryKeys.forEach(function (field) {
      cloned[field] = cloneRect(boundaries[field] || defaults[field]);
    });
    return cloned;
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
    return { x: roundValue(x), y: roundValue(y), w: roundValue(w), h: roundValue(h) };
  }

  function normalizeBoundaries(boundaries) {
    var normalized = {};
    boundaryKeys.forEach(function (field) {
      normalized[field] = normalizeRect(boundaries && boundaries[field], defaults[field]);
    });
    return normalized;
  }

  function setStatus(message, isError) {
    if (!state.statusEl) return;
    state.statusEl.textContent = message || '';
    state.statusEl.classList.toggle('is-error', !!isError);
  }

  function clearStatusLater(delayMs) {
    window.setTimeout(function () { setStatus('', false); }, delayMs || 1500);
  }
  function escapeXml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&apos;');
  }

  function sanitizeName(value) { return String(value || '').replace(/\s+/g, ' ').trim().slice(0, 20); }
  function sanitizeNumber(value) { return String(value || '').replace(/[^0-9]/g, '').slice(0, 2); }
  function sanitizeRightChestText(value, options) {
    var trimEdges = !options || options.trimEdges !== false;

    value = String(value || '').replace(/\s+/g, ' ');
    value = trimEdges ? value.trim() : value.replace(/^\s+/, '');
    return value.slice(0, 60);
  }
  function sanitizeLogoId(value) {
    var id = parseInt(value, 10);
    return Number.isFinite(id) && id > 0 ? id : 0;
  }
  function currentLogoLocationAddonTotal() {
    return selectedLogoLocationEntries().reduce(function (total, entry) {
      var location;
      var price;
      if (!entry.logoId) return total;
      location = logoLocationSettings[entry.locationKey] || null;
      price = location ? Number(location.price || 0) : 0;
      return total + (Number.isFinite(price) ? Math.max(0, price) : 0);
    }, 0);
  }
  function currentSunstreakerAddonTotal() {
    var total = 0;
    var name = sanitizeName(inputFor('name') ? inputFor('name').value : '');
    var number = sanitizeNumber(inputFor('number') ? inputFor('number').value : '');
    var rightChest = rightChestValues();
    var frontArt = artUrlInput('front');
    var backArt = artUrlInput('back');

    if (useNameNumber && !(name === '' && number === '')) {
      total += Number(pricingSettings.nameNumberPrice || 0);
    }
    if (useLogos) {
      total += currentLogoLocationAddonTotal();
    }
    if (useRightChestText && !(rightChest.name === '' && rightChest.department === '')) {
      total += Number(pricingSettings.rightChestPrice || 0);
    }
    if (useFrontBack && ((frontArt && frontArt.value) || (backArt && backArt.value))) {
      total += Number(pricingSettings.frontBackPrice || 0);
    }

    return Math.max(0, total);
  }
  function activePriceElement() {
    var variationPrice = document.querySelector('.summary .woocommerce-variation-price .price');
    if (variationPrice && variationPrice.textContent && variationPrice.textContent.trim() !== '') {
      return variationPrice;
    }
    return document.querySelector('.summary p.price, .summary div.price, .summary span.price');
  }
  function formatPriceNumber(amount) {
    var decimals = Math.max(0, parseInt(pricingSettings.decimals, 10) || 0);
    var decimalSeparator = typeof pricingSettings.decimalSeparator === 'string' ? pricingSettings.decimalSeparator : '.';
    var thousandSeparator = typeof pricingSettings.thousandSeparator === 'string' ? pricingSettings.thousandSeparator : ',';
    var fixed = Math.abs(amount).toFixed(decimals);
    var parts = fixed.split('.');
    var whole = parts[0];
    var fraction = parts.length > 1 ? parts[1] : '';

    whole = whole.replace(/\B(?=(\d{3})+(?!\d))/g, thousandSeparator);
    if (pricingSettings.trimZeros && fraction) {
      fraction = fraction.replace(/0+$/, '');
    }

    return fraction ? whole + decimalSeparator + fraction : whole;
  }
  function formatMoneyHtml(amount) {
    var value = normalizePriceNumber(amount);
    var amountHtml;
    var formatted;
    if (value === null) return '';
    formatted = formatPriceNumber(value);
    amountHtml = '<span class="woocommerce-Price-amount amount"><bdi>%2$s</bdi></span>';
    amountHtml = amountHtml.replace('%2$s', pricingSettings.priceFormat.replace('%1$s', pricingSettings.currencySymbol || '$').replace('%2$s', formatted));
    if (value < 0) {
      amountHtml = '<span class="woocommerce-Price-amount amount"><bdi>-' + pricingSettings.priceFormat.replace('%1$s', pricingSettings.currencySymbol || '$').replace('%2$s', formatted) + '</bdi></span>';
    }
    return amountHtml;
  }
  function updateDisplayedPrice() {
    var priceEl;
    var basePrice;
    var baseRegularPrice;
    var addonTotal;
    var nextPrice;
    var nextRegularPrice;

    if (!pricingSettings || pricingSettings.enabled === false) return;

    priceEl = activePriceElement();
    if (!priceEl) return;

    if (!priceEl.dataset.sunstreakerOriginalHtml) {
      priceEl.dataset.sunstreakerOriginalHtml = priceEl.innerHTML;
    }

    basePrice = normalizePriceNumber(state.currentBasePrice);
    baseRegularPrice = normalizePriceNumber(state.currentBaseRegularPrice);

    if (basePrice === null) {
      if (priceEl.dataset.sunstreakerOriginalHtml) {
        priceEl.innerHTML = priceEl.dataset.sunstreakerOriginalHtml;
      }
      return;
    }

    addonTotal = currentSunstreakerAddonTotal();
    nextPrice = Math.max(0, basePrice + addonTotal);
    nextRegularPrice = baseRegularPrice !== null ? Math.max(nextPrice, baseRegularPrice + addonTotal) : nextPrice;

    if (nextRegularPrice > nextPrice) {
      priceEl.innerHTML = '<del>' + formatMoneyHtml(nextRegularPrice) + '</del> <ins>' + formatMoneyHtml(nextPrice) + '</ins>';
      return;
    }

    priceEl.innerHTML = formatMoneyHtml(nextPrice);
  }
  function currentPreviewReference() {
    var widthInput = document.getElementById('sunstreaker_preview_image_width');
    var heightInput = document.getElementById('sunstreaker_preview_image_height');
    var fallback = settings.previewReference && typeof settings.previewReference === 'object' ? settings.previewReference : {};
    var width = parseInt(widthInput && widthInput.value ? widthInput.value : fallback.width, 10) || 1200;
    var height = parseInt(heightInput && heightInput.value ? heightInput.value : fallback.height, 10) || 1200;
    return {
      width: Math.max(1, width),
      height: Math.max(1, height)
    };
  }
  function currentPreviewImageUrl() {
    var urlInput = document.getElementById('sunstreaker_preview_image_url');
    if (urlInput && urlInput.value) return String(urlInput.value);
    if (state.image) return state.image.getAttribute('data-large_image') || state.image.currentSrc || state.image.getAttribute('src') || '';
    return '';
  }
  function currentFrontBackTransform(field) {
    var input = artUrlInput(field);
    var transformInput = document.getElementById('sunstreaker_' + field + '_transform');
    var parsed;
    if (!input || !input.value || !transformInput || !transformInput.value) return null;
    try {
      parsed = JSON.parse(transformInput.value);
    } catch (error) {
      return null;
    }
    if (!parsed || typeof parsed !== 'object') return null;
    return {
      x: Math.max(0, Math.min(1, Number(parsed.x || 0))),
      y: Math.max(0, Math.min(1, Number(parsed.y || 0))),
      w: Math.max(0.05, Math.min(1, Number(parsed.w || 1))),
      h: Math.max(0.05, Math.min(1, Number(parsed.h || 1)))
    };
  }
  function currentFrontBackBoundary(field) {
    var boundary = settings.boundaries && settings.boundaries[field] ? settings.boundaries[field] : null;
    if (!boundary) return null;
    return {
      x: Number(boundary.x || 0),
      y: Number(boundary.y || 0),
      w: Number(boundary.w || 0),
      h: Number(boundary.h || 0)
    };
  }
  function buildTextSvgLayer(valueEl, frameRect, reference, fallbackText) {
    var rect;
    var style;
    var centerX;
    var centerY;
    var scaleX = 1;
    var scaleY = 1;
    var matrixMatch;
    var text = fallbackText || (valueEl ? valueEl.textContent : '');
    var fontSize;
    var letterSpacing;

    if (!valueEl || !text) return '';
    rect = valueEl.getBoundingClientRect();
    if (!rect.width || !rect.height || !frameRect.width || !frameRect.height) return '';
    style = window.getComputedStyle(valueEl);
    matrixMatch = String(style.transform || '').match(/matrix\(([^)]+)\)/);
    if (matrixMatch) {
      matrixMatch = matrixMatch[1].split(',');
      scaleX = Math.abs(parseFloat(matrixMatch[0] || '1')) || 1;
      scaleY = Math.abs(parseFloat(matrixMatch[3] || '1')) || scaleX || 1;
    }
    fontSize = (parseFloat(style.fontSize || '16') || 16) * scaleY;
    letterSpacing = (parseFloat(style.letterSpacing || '0') || 0) * scaleX;
    centerX = ((rect.left - frameRect.left) + (rect.width / 2)) / frameRect.width * reference.width;
    centerY = ((rect.top - frameRect.top) + (rect.height / 2)) / frameRect.height * reference.height;

    return '<text x="' + centerX.toFixed(4) + '" y="' + centerY.toFixed(4) + '" text-anchor="middle" dominant-baseline="middle" fill="' + escapeXml(settings.inkColor || '#ffffff') + '" style="font-family:' + escapeXml(style.fontFamily || '') + ';font-size:' + fontSize.toFixed(4) + 'px;font-weight:' + escapeXml(style.fontWeight || '400') + ';letter-spacing:' + letterSpacing.toFixed(4) + 'px;">' + escapeXml(text) + '</text>';
  }
  function buildLogoSvgLayers(reference) {
    return selectedLogoCompositeEntries().map(function (entry) {
      var rect = entry.rect || null;
      var padX;
      var padY;
      if (!rect || !entry.logo || !entry.logo.preview_url) return '';
      padX = rect.w * reference.width * 0.02;
      padY = rect.h * reference.height * 0.02;
      return '<image href="' + escapeXml(String(entry.logo.preview_url)) + '" x="' + ((rect.x * reference.width) + padX).toFixed(4) + '" y="' + ((rect.y * reference.height) + padY).toFixed(4) + '" width="' + Math.max(1, (rect.w * reference.width) - (padX * 2)).toFixed(4) + '" height="' + Math.max(1, (rect.h * reference.height) - (padY * 2)).toFixed(4) + '" preserveAspectRatio="xMidYMid meet" />';
    }).join('');
  }
  function buildFrontBackSvgLayers(reference) {
    var layers = [];
    ['front', 'back'].forEach(function (field) {
      var urlInput = artUrlInput(field);
      var url = urlInput && urlInput.value ? String(urlInput.value) : '';
      var boundary = currentFrontBackBoundary(field);
      var transform = currentFrontBackTransform(field);
      var fieldBox;
      var artBox;
      var clipId;
      if (!url || !boundary || !transform) return;
      fieldBox = {
        x: boundary.x * reference.width,
        y: boundary.y * reference.height,
        w: boundary.w * reference.width,
        h: boundary.h * reference.height
      };
      artBox = {
        x: fieldBox.x + (fieldBox.w * transform.x),
        y: fieldBox.y + (fieldBox.h * transform.y),
        w: fieldBox.w * transform.w,
        h: fieldBox.h * transform.h
      };
      clipId = 'sunstreaker-mockup-clip-' + field;
      layers.push('<defs><clipPath id="' + clipId + '"><rect x="' + fieldBox.x.toFixed(4) + '" y="' + fieldBox.y.toFixed(4) + '" width="' + fieldBox.w.toFixed(4) + '" height="' + fieldBox.h.toFixed(4) + '" /></clipPath></defs><image href="' + escapeXml(url) + '" x="' + artBox.x.toFixed(4) + '" y="' + artBox.y.toFixed(4) + '" width="' + Math.max(1, artBox.w).toFixed(4) + '" height="' + Math.max(1, artBox.h).toFixed(4) + '" preserveAspectRatio="xMidYMid meet" clip-path="url(#' + clipId + ')" />');
    });
    return layers.join('');
  }
  function buildMockupSvg() {
    var reference = currentPreviewReference();
    var imageUrl = currentPreviewImageUrl();
    var frameRect;
    var svg = '';
    var nameValueEl;
    var numberValueEl;
    var rightChestNameEl;
    var rightChestDepartmentEl;

    if (!state.frame || !imageUrl) return '';
    frameRect = state.frame.getBoundingClientRect();
    if (!frameRect.width || !frameRect.height) return '';

    nameValueEl = state.els.name ? state.els.name.querySelector('.sunstreaker-boundary__value') : null;
    numberValueEl = state.els.number ? state.els.number.querySelector('.sunstreaker-boundary__value') : null;
    rightChestNameEl = state.els.right_chest ? state.els.right_chest.querySelector('.sunstreaker-boundary__right-chest-line--name .sunstreaker-boundary__right-chest-value') : null;
    rightChestDepartmentEl = state.els.right_chest ? state.els.right_chest.querySelector('.sunstreaker-boundary__right-chest-line--department .sunstreaker-boundary__right-chest-value') : null;

    svg += '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + reference.width + ' ' + reference.height + '" width="' + reference.width + '" height="' + reference.height + '">';
    svg += '<image href="' + escapeXml(imageUrl) + '" x="0" y="0" width="' + reference.width + '" height="' + reference.height + '" preserveAspectRatio="none" />';
    svg += buildFrontBackSvgLayers(reference);
    svg += buildTextSvgLayer(nameValueEl, frameRect, reference, previewValue('name'));
    svg += buildTextSvgLayer(numberValueEl, frameRect, reference, previewValue('number'));
    svg += buildLogoSvgLayers(reference);
    svg += buildTextSvgLayer(rightChestNameEl, frameRect, reference, rightChestPreviewValues().name);
    svg += buildTextSvgLayer(rightChestDepartmentEl, frameRect, reference, rightChestPreviewValues().department);
    svg += '</svg>';
    return svg;
  }
  function mockupFilename(extension) {
    var title = document.querySelector('.summary .product_title, .summary .entry-title, .product .summary h1.product_title, .product .summary h1.entry-title');
    var base = title && title.textContent ? title.textContent : 'mockup';
    base = String(base).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'mockup';
    return base + '-mockup.' + extension;
  }
  function mockupBaseFilename() {
    return mockupFilename('svg').replace(/\.svg$/i, '');
  }
  function fileExtensionFromType(type) {
    type = String(type || '').toLowerCase();
    if (type.indexOf('image/png') === 0) return 'png';
    if (type.indexOf('image/jpeg') === 0 || type.indexOf('image/jpg') === 0) return 'jpg';
    if (type.indexOf('image/webp') === 0) return 'webp';
    if (type.indexOf('image/svg') === 0) return 'svg';
    return 'png';
  }
  function fileExtensionFromUrl(url) {
    var clean = String(url || '').split('?')[0].split('#')[0];
    var match = clean.match(/\.([a-z0-9]{2,5})$/i);
    return match ? match[1].toLowerCase() : '';
  }
  function fileFromBlob(blob, filename) {
    if (typeof File === 'function') return new File([blob], filename, { type: blob.type || 'application/octet-stream' });
    blob.name = filename;
    return blob;
  }
  function blobFromCanvas(canvas) {
    return new Promise(function (resolve, reject) {
      if (!canvas || typeof canvas.toBlob !== 'function') {
        reject(new Error('Canvas export is not available.'));
        return;
      }
      canvas.toBlob(function (blob) {
        if (blob) resolve(blob);
        else reject(new Error('Canvas export failed.'));
      }, 'image/png');
    });
  }
  function blobToDataUrl(blob) {
    return new Promise(function (resolve, reject) {
      var reader = new FileReader();
      reader.onload = function () {
        resolve(String(reader.result || ''));
      };
      reader.onerror = function () {
        reject(new Error('Image encoding failed.'));
      };
      reader.readAsDataURL(blob);
    });
  }
  function inlineSvgImageAssets(svg) {
    var parser;
    var doc;
    var serializer;
    var images;
    var urls = [];

    if (!window.DOMParser || !window.XMLSerializer) return Promise.resolve(svg);

    parser = new DOMParser();
    doc = parser.parseFromString(svg, 'image/svg+xml');
    if (doc.querySelector('parsererror')) return Promise.resolve(svg);

    images = Array.prototype.slice.call(doc.querySelectorAll('image'));
    images.forEach(function (image) {
      var href = image.getAttribute('href') || image.getAttribute('xlink:href') || '';
      if (!href || href.indexOf('data:') === 0 || href.indexOf('blob:') === 0 || urls.indexOf(href) !== -1) return;
      urls.push(href);
    });

    if (!urls.length) return Promise.resolve(svg);

    return Promise.all(urls.map(function (url) {
      return blobFromImageUrl(url).then(blobToDataUrl).then(function (dataUrl) {
        return { url: url, dataUrl: dataUrl };
      });
    })).then(function (replacements) {
      replacements.forEach(function (replacement) {
        images.forEach(function (image) {
          var href = image.getAttribute('href') || image.getAttribute('xlink:href') || '';
          if (href !== replacement.url) return;
          image.setAttribute('href', replacement.dataUrl);
          image.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', replacement.dataUrl);
        });
      });
      serializer = new XMLSerializer();
      return serializer.serializeToString(doc.documentElement);
    });
  }
  function pngBlobFromSvg(svg, reference) {
    return inlineSvgImageAssets(svg).catch(function () {
      return svg;
    }).then(function (rasterSvg) {
      return new Promise(function (resolve, reject) {
        var blob = new Blob([rasterSvg], { type: 'image/svg+xml;charset=utf-8' });
        var url = window.URL && window.URL.createObjectURL ? window.URL.createObjectURL(blob) : '';
        var image = new Image();
        var canvas;
        var context;
        var width = Math.max(1, Math.round(reference && reference.width ? reference.width : 0));
        var height = Math.max(1, Math.round(reference && reference.height ? reference.height : 0));

        if (!url || !document.createElement('canvas').getContext) {
          reject(new Error('PNG export is not available.'));
          return;
        }

        image.onload = function () {
          window.URL.revokeObjectURL(url);
          canvas = document.createElement('canvas');
          canvas.width = width || image.naturalWidth || image.width || 1;
          canvas.height = height || image.naturalHeight || image.height || 1;
          context = canvas.getContext('2d');
          if (!context) {
            reject(new Error('PNG export is not available.'));
            return;
          }
          context.drawImage(image, 0, 0, canvas.width, canvas.height);
          blobFromCanvas(canvas).then(resolve, reject);
        };
        image.onerror = function () {
          window.URL.revokeObjectURL(url);
          reject(new Error('Mockup image rendering failed.'));
        };
        image.src = url;
      });
    });
  }
  function imageFromDataUrl(dataUrl) {
    return new Promise(function (resolve, reject) {
      var image = new Image();
      image.onload = function () { resolve(image); };
      image.onerror = function () { reject(new Error('Image rendering failed.')); };
      image.src = dataUrl;
    });
  }
  function imageFromUrl(url) {
    if (!url) return Promise.reject(new Error('Image source is missing.'));
    return blobFromImageUrl(url).then(blobToDataUrl).then(imageFromDataUrl);
  }
  function relativeRect(rect, frameRect, scaleX, scaleY) {
    return {
      x: (rect.left - frameRect.left) * scaleX,
      y: (rect.top - frameRect.top) * scaleY,
      w: rect.width * scaleX,
      h: rect.height * scaleY
    };
  }
  function drawContainImage(context, image, box) {
    var imageW = image.naturalWidth || image.width || 0;
    var imageH = image.naturalHeight || image.height || 0;
    var scale;
    var w;
    var h;
    var x;
    var y;

    if (!imageW || !imageH || !box.w || !box.h) return;
    scale = Math.min(box.w / imageW, box.h / imageH);
    w = imageW * scale;
    h = imageH * scale;
    x = box.x + ((box.w - w) / 2);
    y = box.y + ((box.h - h) / 2);
    context.drawImage(image, x, y, w, h);
  }
  function drawCoverImage(context, image, box) {
    var imageW = image.naturalWidth || image.width || 0;
    var imageH = image.naturalHeight || image.height || 0;
    var scale;
    var w;
    var h;
    var x;
    var y;

    if (!imageW || !imageH || !box.w || !box.h) return;
    scale = Math.max(box.w / imageW, box.h / imageH);
    w = imageW * scale;
    h = imageH * scale;
    x = box.x + ((box.w - w) / 2);
    y = box.y + ((box.h - h) / 2);
    context.save();
    context.beginPath();
    context.rect(box.x, box.y, box.w, box.h);
    context.clip();
    context.drawImage(image, x, y, w, h);
    context.restore();
  }
  function drawImageElement(context, imageEl, frameRect, scaleX, scaleY, fit) {
    var url = imageEl.currentSrc || imageEl.src || imageEl.getAttribute('src') || '';
    var rect = imageEl.getBoundingClientRect();
    var box;

    if (!url || imageEl.hidden || rect.width <= 0 || rect.height <= 0) return Promise.resolve();
    box = relativeRect(rect, frameRect, scaleX, scaleY);
    return imageFromUrl(url).then(function (image) {
      if (fit === 'cover') drawCoverImage(context, image, box);
      else if (fit === 'stretch') context.drawImage(image, box.x, box.y, box.w, box.h);
      else drawContainImage(context, image, box);
    });
  }
  function parseScaleFromTransform(transform) {
    var match;
    var parts;
    transform = String(transform || '');
    if (!transform || transform === 'none') return { x: 1, y: 1 };
    match = transform.match(/^matrix\(([^)]+)\)$/);
    if (match) {
      parts = match[1].split(',').map(function (part) { return Number(part.trim()); });
      if (parts.length >= 4) return { x: Number.isFinite(parts[0]) ? parts[0] : 1, y: Number.isFinite(parts[3]) ? parts[3] : 1 };
    }
    match = transform.match(/^matrix3d\(([^)]+)\)$/);
    if (match) {
      parts = match[1].split(',').map(function (part) { return Number(part.trim()); });
      if (parts.length >= 16) return { x: Number.isFinite(parts[0]) ? parts[0] : 1, y: Number.isFinite(parts[5]) ? parts[5] : 1 };
    }
    return { x: 1, y: 1 };
  }
  function textForCanvas(el, style) {
    var value = el ? String(el.textContent || '') : '';
    var transform = style && style.textTransform ? String(style.textTransform).toLowerCase() : '';
    if (transform === 'uppercase') return value.toUpperCase();
    if (transform === 'lowercase') return value.toLowerCase();
    return value;
  }
  function drawSpacedText(context, text, letterSpacing) {
    var spacing = Number(letterSpacing) || 0;
    var width = 0;
    var i;

    if (!text) return;
    if ('letterSpacing' in context) {
      context.letterSpacing = spacing + 'px';
      context.fillText(text, 0, 0);
      context.letterSpacing = '0px';
      return;
    }

    for (i = 0; i < text.length; i += 1) {
      width += context.measureText(text.charAt(i)).width;
      if (i < text.length - 1) width += spacing;
    }

    context.translate(-width / 2, 0);
    for (i = 0; i < text.length; i += 1) {
      context.fillText(text.charAt(i), 0, 0);
      context.translate(context.measureText(text.charAt(i)).width + spacing, 0);
    }
  }
  function drawTextElement(context, valueEl, frameRect, scaleX, scaleY, options) {
    var rect;
    var style;
    var parentStyle;
    var text;
    var scale;
    var fontSize;
    var fontWeight;
    var fontStyle;
    var fontFamily;
    var letterSpacing;
    var box;

    if (!valueEl || valueEl.hidden) return;
    rect = valueEl.getBoundingClientRect();
    if (rect.width <= 0 || rect.height <= 0) return;
    style = window.getComputedStyle(valueEl);
    parentStyle = valueEl.parentElement ? window.getComputedStyle(valueEl.parentElement) : style;
    text = textForCanvas(valueEl, parentStyle);
    if (!text) return;

    scale = parseScaleFromTransform(style.transform);
    fontSize = (parseFloat(style.fontSize) || 16) * scaleY;
    fontWeight = parentStyle.fontWeight || style.fontWeight || '400';
    fontStyle = parentStyle.fontStyle || style.fontStyle || 'normal';
    fontFamily = parentStyle.fontFamily || style.fontFamily || 'sans-serif';
    letterSpacing = parseFloat(style.letterSpacing);
    if (!Number.isFinite(letterSpacing)) letterSpacing = 0;
    box = relativeRect(rect, frameRect, scaleX, scaleY);

    context.save();
    context.translate(box.x + (box.w / 2), box.y + (box.h / 2));
    context.scale(scale.x || 1, scale.y || 1);
    context.font = fontStyle + ' ' + fontWeight + ' ' + fontSize + 'px ' + fontFamily;
    context.fillStyle = parentStyle.color || style.color || '#fff';
    context.textAlign = 'center';
    context.textBaseline = 'middle';
    if (!options || !options.noShadow) {
      context.shadowColor = 'rgba(0,0,0,0.45)';
      context.shadowBlur = 2 * Math.max(scaleX, scaleY);
      context.shadowOffsetY = 1 * scaleY;
    }
    drawSpacedText(context, text, letterSpacing * scaleX);
    context.restore();
  }
  function drawRenderedPreviewText(context, frameRect, scaleX, scaleY) {
    ['name', 'number'].forEach(function (field) {
      var el = state.els[field];
      if (!el || el.classList.contains('is-hidden') || el.classList.contains('is-empty')) return;
      drawTextElement(context, el.querySelector('.sunstreaker-boundary__value'), frameRect, scaleX, scaleY);
    });

    if (state.els.right_chest && !state.els.right_chest.classList.contains('is-hidden') && !state.els.right_chest.classList.contains('is-empty')) {
      drawTextElement(context, state.els.right_chest.querySelector('.sunstreaker-boundary__right-chest-line--name .sunstreaker-boundary__right-chest-value'), frameRect, scaleX, scaleY);
      drawTextElement(context, state.els.right_chest.querySelector('.sunstreaker-boundary__right-chest-line--department .sunstreaker-boundary__right-chest-value'), frameRect, scaleX, scaleY);
    }
  }
  function renderedMockupBlob() {
    var reference = currentPreviewReference();
    var frame = state.frame;
    var image = state.image;
    var frameRect;
    var canvas;
    var context;
    var scaleX;
    var scaleY;
    var logoImages;
    var frontBackImages;
    var baseUrl;
    var fontsReady;

    if (!frame || !image) return Promise.reject(new Error('Mockup preview is missing.'));
    frameRect = frame.getBoundingClientRect();
    if (!frameRect.width || !frameRect.height) return Promise.reject(new Error('Mockup preview is empty.'));

    canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(reference.width || frameRect.width));
    canvas.height = Math.max(1, Math.round(reference.height || frameRect.height));
    context = canvas.getContext('2d');
    if (!context) return Promise.reject(new Error('PNG export is not available.'));

    scaleX = canvas.width / frameRect.width;
    scaleY = canvas.height / frameRect.height;
    baseUrl = image.getAttribute('data-large_image') || image.currentSrc || image.getAttribute('src') || '';
    logoImages = state.stage ? Array.prototype.slice.call(state.stage.querySelectorAll('.sunstreaker-boundary__image')) : [];
    frontBackImages = frame ? Array.prototype.slice.call(frame.querySelectorAll('.sunstreaker-front-back__image')) : [];
    fontsReady = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();

    return imageFromUrl(baseUrl).then(function (baseImage) {
      context.drawImage(baseImage, 0, 0, canvas.width, canvas.height);
      return Promise.all(logoImages.map(function (imageEl) {
        return drawImageElement(context, imageEl, frameRect, scaleX, scaleY, 'contain');
      }));
    }).then(function () {
      return fontsReady;
    }).then(function () {
      drawRenderedPreviewText(context, frameRect, scaleX, scaleY);
      return Promise.all(frontBackImages.map(function (imageEl) {
        return drawImageElement(context, imageEl, frameRect, scaleX, scaleY, 'contain');
      }));
    }).then(function () {
      return blobFromCanvas(canvas);
    });
  }
  function cropTransparentCanvas(source) {
    var context = source.getContext('2d');
    var imageData;
    var data;
    var minX = source.width;
    var minY = source.height;
    var maxX = -1;
    var maxY = -1;
    var x;
    var y;
    var index;
    var cropped;
    var croppedContext;

    if (!context || !source.width || !source.height) return source;
    imageData = context.getImageData(0, 0, source.width, source.height);
    data = imageData.data;
    for (y = 0; y < source.height; y += 1) {
      for (x = 0; x < source.width; x += 1) {
        index = ((y * source.width) + x) * 4;
        if (data[index + 3] <= 0) continue;
        if (x < minX) minX = x;
        if (y < minY) minY = y;
        if (x > maxX) maxX = x;
        if (y > maxY) maxY = y;
      }
    }
    if (maxX < minX || maxY < minY) return source;
    cropped = document.createElement('canvas');
    cropped.width = Math.max(1, maxX - minX + 1);
    cropped.height = Math.max(1, maxY - minY + 1);
    croppedContext = cropped.getContext('2d');
    if (!croppedContext) return source;
    croppedContext.drawImage(source, minX, minY, cropped.width, cropped.height, 0, 0, cropped.width, cropped.height);
    return cropped;
  }
  function renderedBackOriginalArtBlob() {
    var reference = currentPreviewReference();
    var frame = state.frame;
    var frameRect;
    var canvas;
    var context;
    var scaleX;
    var scaleY;
    var fontsReady;
    var hasName = previewValue('name') !== '';
    var hasNumber = previewValue('number') !== '';

    if (!hasName || !hasNumber) return Promise.resolve(null);
    if (!frame) return Promise.resolve(null);
    frameRect = frame.getBoundingClientRect();
    if (!frameRect.width || !frameRect.height) return Promise.resolve(null);

    canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(reference.width || frameRect.width));
    canvas.height = Math.max(1, Math.round(reference.height || frameRect.height));
    context = canvas.getContext('2d');
    if (!context) return Promise.resolve(null);

    scaleX = canvas.width / frameRect.width;
    scaleY = canvas.height / frameRect.height;
    fontsReady = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();

    return fontsReady.then(function () {
      ['name', 'number'].forEach(function (field) {
        var el = state.els[field];
        if (!el || el.classList.contains('is-hidden') || el.classList.contains('is-empty')) return;
        drawTextElement(context, el.querySelector('.sunstreaker-boundary__value'), frameRect, scaleX, scaleY, { noShadow: true });
      });
      return blobFromCanvas(cropTransparentCanvas(canvas));
    });
  }
  function generatedAssetInput(kind) {
    if (kind === 'mockup') return document.getElementById('sunstreaker_mockup_png_url');
    if (kind === 'original_back') return document.getElementById('sunstreaker_original_art_back_png_url');
    return null;
  }
  function uploadGeneratedAsset(kind, blob, retried) {
    var body;
    var filename;
    if (!blob) return Promise.resolve('');
    body = new FormData();
    filename = kind === 'original_back' ? 'original-art-back.png' : mockupFilename('png');
    body.append('action', 'sunstreaker_upload_generated_mockup_asset');
    body.append('_ajax_nonce', settings.nonce || '');
    body.append('product_id', String(settings.productId || ''));
    body.append('kind', kind);
    body.append('image', blob, filename);
    return fetch(boundaryAjaxUrl(), {
      method: 'POST',
      credentials: 'same-origin',
      body: body
    }).then(function (response) {
      return response.json().catch(function () {
        throw new Error('Generated asset upload returned an invalid response (HTTP ' + response.status + ').');
      }).then(function (payload) {
        if (!response.ok || !payload || !payload.success || !payload.data || !payload.data.url) {
          var message = payload && payload.data && payload.data.message ? String(payload.data.message) : 'Generated asset upload failed (HTTP ' + response.status + ').';
          var error = new Error(message);
          error.expiredNonce = response.status === 403 && message === 'Bad nonce';
          throw error;
        }
        return payload;
      });
    }).then(function (payload) {
      var input;
      input = generatedAssetInput(kind);
      if (input) input.value = String(payload.data.url);
      return String(payload.data.url);
    }).catch(function (error) {
      if (!retried && error.expiredNonce) {
        return boundaryRequest('sunstreaker_mockup_nonce').then(parseResponse).then(function (data) {
          if (!data.nonce) throw new Error('Mockup nonce refresh failed.');
          settings.nonce = String(data.nonce);
          return uploadGeneratedAsset(kind, blob, true);
        }).catch(function (refreshError) {
          refreshError.mockupUpload = true;
          throw refreshError;
        });
      }
      error.mockupUpload = true;
      throw error;
    });
  }
  function hasGeneratedMockupData() {
    if (previewValue('name') !== '' || previewValue('number') !== '') return true;
    if (rightChestPreviewValues().name !== '' || rightChestPreviewValues().department !== '') return true;
    if (selectedLogoCompositeEntries().length > 0) return true;
    if (useFrontBack) {
      if ((artUrlInput('front') && artUrlInput('front').value) || (artUrlInput('back') && artUrlInput('back').value)) return true;
    }
    return false;
  }
  function prepareGeneratedAssetsForSubmit() {
    if (!hasGeneratedMockupData()) return Promise.resolve();
    return renderedMockupBlob().then(function (mockupBlob) {
      return uploadGeneratedAsset('mockup', mockupBlob);
    }).then(function () {
      return renderedBackOriginalArtBlob();
    }).then(function (originalBackBlob) {
      return uploadGeneratedAsset('original_back', originalBackBlob);
    });
  }
  function blobFromImageUrl(url) {
    return fetch(url, { credentials: 'same-origin' }).then(function (response) {
      if (!response.ok) throw new Error('Image download failed.');
      return response.blob();
    });
  }
  function uniqueRosterCardElements() {
    var selectors = [
      '[data-sunstreaker-roster-card-image]',
      '[data-sunstreaker-team-card-image]',
      '[data-sunstreaker-roster-card] img',
      '[data-sunstreaker-team-card] img',
      '.sunstreaker-roster-card img',
      '.sunstreaker-team-card img',
      '[data-sunstreaker-roster-card] canvas',
      '[data-sunstreaker-team-card] canvas',
      '.sunstreaker-roster-card canvas',
      '.sunstreaker-team-card canvas'
    ];
    var seen = [];
    return Array.prototype.slice.call(document.querySelectorAll(selectors.join(','))).filter(function (el) {
      var key = el.tagName === 'CANVAS' ? el : (el.currentSrc || el.src || el.getAttribute('href') || el.getAttribute('data-src') || '');
      if (!key || seen.indexOf(key) !== -1) return false;
      seen.push(key);
      return true;
    });
  }
  function rosterCardFilename(el, index, extension) {
    var label = el.getAttribute('data-filename') || el.getAttribute('alt') || el.getAttribute('aria-label') || '';
    var card = el.closest('[data-sunstreaker-roster-card], [data-sunstreaker-team-card], .sunstreaker-roster-card, .sunstreaker-team-card');
    if (!label && card) {
      label = card.getAttribute('data-filename') || card.getAttribute('data-player-name') || card.getAttribute('aria-label') || '';
    }
    label = String(label || ('roster-card-' + index)).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || ('roster-card-' + index);
    return mockupBaseFilename() + '-' + label + '.' + extension;
  }
  function rosterCardFileFromElement(el, index) {
    var url;
    var extension;

    if (el.tagName === 'CANVAS') {
      return blobFromCanvas(el).then(function (blob) {
        return fileFromBlob(blob, rosterCardFilename(el, index, 'png'));
      });
    }

    url = el.currentSrc || el.src || el.getAttribute('href') || el.getAttribute('data-src') || '';
    if (!url) return Promise.reject(new Error('Roster card image is missing.'));
    return blobFromImageUrl(url).then(function (blob) {
      extension = fileExtensionFromUrl(url) || fileExtensionFromType(blob.type);
      return fileFromBlob(blob, rosterCardFilename(el, index, extension));
    });
  }
  function saveFiles(files, successText) {
    var canShareFiles = files.length > 1 && navigator.share && navigator.canShare && navigator.canShare({ files: files });

    if (canShareFiles) {
      return navigator.share({
        files: files,
        title: document.title || 'Sunstreaker mockups'
      }).then(function () {
        setStatus(successText || statusText('sharedMockups', 'Mockups ready to save.'), false);
      });
    }

    files.forEach(function (file, index) {
      window.setTimeout(function () {
        var url = window.URL.createObjectURL(file);
        triggerDownload(url, file.name || ('mockup-' + (index + 1) + '.' + fileExtensionFromType(file.type)));
        window.setTimeout(function () {
          window.URL.revokeObjectURL(url);
        }, 1000);
      }, index * 250);
    });
    setStatus(successText || statusText('savedMockups', 'Mockups downloaded.'), false);
    return Promise.resolve();
  }
  function triggerDownload(url, filename) {
    var link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
  }
  function onSaveMockupClick() {
    if (!settings.canSaveMockup) return;
    setStatus(statusText('savingMockup', 'Preparing mockup...'), false);

    renderedMockupBlob().then(function (blob) {
      return saveFiles([fileFromBlob(blob, mockupFilename('png'))], statusText('savedMockup', 'Mockup downloaded.'));
    }).then(function () {
      clearStatusLater(1800);
    }).catch(function () {
      setStatus(statusText('saveMockupError', 'Could not generate the mockup.'), true);
    });
  }

  function fieldValue(field) {
    var input = inputFor(field);
    if (!input) return field === 'logo' ? 0 : '';
    if (field === 'number') return sanitizeNumber(input.value);
    if (field === 'name') return sanitizeName(input.value);
    if (field === 'logo') return sanitizeLogoId(input.value);
    return '';
  }

  function rightChestValues() {
    var nameInput = rightChestInput('name');
    var departmentInput = rightChestInput('department');
    return {
      name: sanitizeRightChestText(nameInput ? nameInput.value : ''),
      department: sanitizeRightChestText(departmentInput ? departmentInput.value : '')
    };
  }

  function rightChestPreviewValues() {
    var values = rightChestValues();
    if (!useRightChestText) {
      return { name: '', department: '' };
    }
    return values;
  }

  function previewValue(field) {
    var value = fieldValue(field);
    if (!useNameNumber) return '';
    if (value !== '') return value;
    return field === 'number'
      ? previewDefaultValue('number', '')
      : previewDefaultValue('name', '');
  }

  function selectedLogo() {
    var logoId = fieldValue('logo');
    if (!logoId) return null;
    return logoMap[String(logoId)] || null;
  }

  function selectedLogoForLocation(locationKey) {
    var entry = selectedLogoLocationEntry(locationKey);
    if (!entry || !entry.logoId) return null;
    return logoMap[String(entry.logoId)] || null;
  }

  function selectedLogoCompositeEntries() {
    return logoLocationKeys.map(function (locationKey) {
      var field = logoBoundaryField(locationKey);
      var logo = selectedLogoForLocation(locationKey);
      var rect = state.boundaries[field] || defaults[field] || null;
      return {
        field: field,
        locationKey: locationKey,
        logo: logo,
        rect: rect
      };
    }).filter(function (entry) {
      return !!(entry.logo && entry.rect && fieldEnabled(entry.field));
    });
  }

  function hoverZoomCapable() {
    return !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
  }

  function clearHoverZoom() {
    if (state.image) {
      state.image.style.transformOrigin = '';
      state.image.style.transform = '';
    }
    if (state.stage) {
      state.stage.style.transformOrigin = '';
      state.stage.style.transform = '';
    }
    if (state.frame) {
      state.frame.classList.remove('sunstreaker-hover-zoom-active');
    }
  }

  function applyHoverZoom(clientX, clientY) {
    var rect;
    var originX;
    var originY;
    var origin;
    var scale = 2.2;

    // Sunstreaker previews must remain stable; hover zoom obscures placement
    // and interferes with boundary editing.
    if (!state.frame || !state.image || !state.stage) {
      clearHoverZoom();
      return;
    }
    clearHoverZoom();
    return;

    rect = state.frame.getBoundingClientRect();
    if (!rect.width || !rect.height) {
      clearHoverZoom();
      return;
    }

    originX = clamp(((clientX - rect.left) / rect.width) * 100, 0, 100);
    originY = clamp(((clientY - rect.top) / rect.height) * 100, 0, 100);
    origin = originX + '% ' + originY + '%';

    state.image.style.transformOrigin = origin;
    state.image.style.transform = 'scale(' + scale + ')';
    state.stage.style.transformOrigin = origin;
    state.stage.style.transform = 'scale(' + scale + ')';
    state.frame.classList.add('sunstreaker-hover-zoom-active');
  }

  function logoOptionLabel(logo) {
    if (!logo) return '';
    if (typeof logo.filename === 'string' && logo.filename.trim() !== '') return logo.filename.trim();
    if (typeof logo.title === 'string' && logo.title.trim() !== '') return logo.title.trim();
    return 'Logo';
  }

  function stripFilenameExtension(label) {
    label = String(label || '').trim();
    if (!label) return '';
    return label.replace(/\.[a-z0-9]{1,8}$/i, '');
  }

  function currentLogoTriggerLabel(input) {
    var option;
    if (!input || !input.options || input.selectedIndex < 0) return 'Choose a logo';
    option = input.options[input.selectedIndex] || null;
    return option && option.textContent ? String(option.textContent).trim() : 'Choose a logo';
  }

  function renderLogoTrigger(dropdown) {
    var selectedValue;
    var logo;
    var thumbUrl;
    var thumbFrame;
    var thumb;
    var placeholder;
    var label;

    if (!dropdown || !dropdown.trigger) return;

    selectedValue = String(dropdown.native && dropdown.native.value ? dropdown.native.value : '');
    dropdown.trigger.innerHTML = '';
    dropdown.trigger.classList.remove('has-thumbnail');
    dropdown.trigger.classList.toggle('is-no-design', selectedValue === '');

    if (!selectedValue) {
      placeholder = document.createElement('span');
      placeholder.className = 'sunstreaker-logo-select__thumb-frame sunstreaker-logo-select__trigger-thumb-frame sunstreaker-logo-select__thumb-frame--no-design';
      placeholder.appendChild((function () {
        var text = document.createElement('span');
        text.className = 'sunstreaker-logo-select__no-design';
        text.textContent = currentLogoTriggerLabel(dropdown.native);
        return text;
      }()));
      dropdown.trigger.classList.add('has-thumbnail');
      dropdown.trigger.appendChild(placeholder);
      dropdown.trigger.title = currentLogoTriggerLabel(dropdown.native);
      return;
    }

    logo = logoMap[selectedValue] || null;
    thumbUrl = logo && (logo.preview_url || logo.thumb_url) ? String(logo.preview_url || logo.thumb_url) : '';
    label = stripFilenameExtension(logoOptionLabel(logo)) || currentLogoTriggerLabel(dropdown.native);

    if (!thumbUrl) {
      placeholder = document.createElement('span');
      placeholder.className = 'sunstreaker-logo-select__trigger-text';
      placeholder.textContent = label;
      dropdown.trigger.appendChild(placeholder);
      dropdown.trigger.title = label;
      return;
    }

    thumbFrame = document.createElement('span');
    thumbFrame.className = 'sunstreaker-logo-select__thumb-frame sunstreaker-logo-select__trigger-thumb-frame';

    thumb = document.createElement('img');
    thumb.className = 'sunstreaker-logo-select__thumb sunstreaker-logo-select__trigger-thumb';
    thumb.src = thumbUrl;
    thumb.alt = label;
    thumb.loading = 'lazy';
    thumbFrame.appendChild(thumb);

    dropdown.trigger.classList.add('has-thumbnail');
    dropdown.trigger.appendChild(thumbFrame);
    dropdown.trigger.title = label;
  }

  function closeLogoDropdown(targetDropdown) {
    state.logoDropdowns.forEach(function (dropdown) {
      if (targetDropdown && dropdown !== targetDropdown) return;
      dropdown.container.classList.remove('is-open');
      dropdown.trigger.setAttribute('aria-expanded', 'false');
      dropdown.menu.hidden = true;
    });
  }

  function syncLogoDropdown(dropdown) {
    var selectedValue;
    if (!dropdown) return;

    selectedValue = dropdown.native.value || '';
    renderLogoTrigger(dropdown);

    dropdown.options.forEach(function (optionEl) {
      var isSelected = String(optionEl.dataset.value || '') === selectedValue;
      optionEl.classList.toggle('is-selected', isSelected);
      optionEl.setAttribute('aria-selected', isSelected ? 'true' : 'false');
    });
  }

  function openLogoDropdown(dropdown) {
    var target;
    if (!dropdown) return;

    closeLogoDropdown();
    dropdown.container.classList.add('is-open');
    dropdown.trigger.setAttribute('aria-expanded', 'true');
    dropdown.menu.hidden = false;
    target = dropdown.menu.querySelector('.sunstreaker-logo-select__option.is-selected') || dropdown.options[0] || null;
    if (target) {
      window.requestAnimationFrame(function () {
        target.focus();
      });
    }
  }

  function toggleLogoDropdown(dropdown) {
    if (!dropdown) return;
    if (dropdown.container.classList.contains('is-open')) closeLogoDropdown();
    else openLogoDropdown(dropdown);
  }

  function buildLogoDropdowns() {

    function appendOption(dropdown, native, menu, trigger, value, label, logo) {
      var optionEl = document.createElement('button');
      var thumb;
      var thumbFrame;
      var textWrap;
      var primary;
      var secondary;
      var thumbUrl = logo && (logo.preview_url || logo.thumb_url) ? String(logo.preview_url || logo.thumb_url) : '';
      var filename = logoOptionLabel(logo);
      var title = logo && typeof logo.title === 'string' ? logo.title.trim() : '';

      optionEl.type = 'button';
      optionEl.className = 'sunstreaker-logo-select__option';
      optionEl.dataset.value = value;
      optionEl.setAttribute('role', 'option');
      optionEl.setAttribute('aria-selected', 'false');
      optionEl.setAttribute('aria-label', title || filename || label);

      if (thumbUrl !== '') {
        thumbFrame = document.createElement('span');
        thumbFrame.className = 'sunstreaker-logo-select__thumb-frame';

        thumb = document.createElement('img');
        thumb.className = 'sunstreaker-logo-select__thumb';
        thumb.src = thumbUrl;
        thumb.alt = title || filename || label;
        thumb.loading = 'lazy';
        thumbFrame.appendChild(thumb);
        optionEl.classList.add('sunstreaker-logo-select__option--thumb-only');
        optionEl.appendChild(thumbFrame);
      }

      if (thumbUrl === '') {
        optionEl.classList.add('sunstreaker-logo-select__option--thumb-only', 'sunstreaker-logo-select__option--no-design');
        textWrap = document.createElement('span');
        textWrap.className = 'sunstreaker-logo-select__thumb-frame sunstreaker-logo-select__thumb-frame--no-design';

        primary = document.createElement('span');
        primary.className = 'sunstreaker-logo-select__no-design';
        primary.textContent = logo ? filename : label;
        textWrap.appendChild(primary);

        optionEl.appendChild(textWrap);
      }
      optionEl.addEventListener('click', function (event) {
        event.preventDefault();
        native.value = value;
        native.dispatchEvent(new Event('change', { bubbles: true }));
        closeLogoDropdown(dropdown);
        trigger.focus();
      });
      menu.appendChild(optionEl);
    }

    if (!useLogos) return;

    Array.prototype.forEach.call(document.querySelectorAll('[data-logo-location-select]'), function (native) {
      var field;
      var container;
      var trigger;
      var menu;
      var placeholderText;
      var dropdown;

      if (!native || native._sunstreakerDropdownBuilt || !native.options) return;
      if (native.getAttribute('data-single-logo') === 'yes') return;

      field = native.closest('.sunstreaker-logo-location-option__controls');
      if (!field) return;

      placeholderText = native.options && native.options.length ? String(native.options[0].textContent || '').trim() : 'Choose a logo';
      container = document.createElement('div');
      container.className = 'sunstreaker-logo-select';

      trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'sunstreaker-select sunstreaker-logo-select__trigger';
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');

      menu = document.createElement('div');
      menu.className = 'sunstreaker-logo-select__menu';
      menu.setAttribute('role', 'listbox');
      menu.hidden = true;

      dropdown = {
        native: native,
        container: container,
        trigger: trigger,
        menu: menu,
        options: []
      };

      appendOption(dropdown, native, menu, trigger, '', placeholderText, null);
      Array.prototype.forEach.call(native.options, function (optionEl, index) {
        var value;
        var logo;
        if (index === 0) return;
        value = String(optionEl.value || '');
        if (!value) return;
        logo = logoMap[value] || null;
        appendOption(dropdown, native, menu, trigger, value, String(optionEl.textContent || value).trim(), logo);
      });

      container.appendChild(trigger);
      container.appendChild(menu);
      field.appendChild(container);

      native.hidden = true;
      native.setAttribute('aria-hidden', 'true');
      native.tabIndex = -1;
      native._sunstreakerDropdownBuilt = true;

      dropdown.options = Array.prototype.slice.call(menu.querySelectorAll('.sunstreaker-logo-select__option'));
      state.logoDropdowns.push(dropdown);

      trigger.addEventListener('click', function (event) {
        event.preventDefault();
        toggleLogoDropdown(dropdown);
      });
      trigger.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          openLogoDropdown(dropdown);
        }
      });
      menu.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
          event.preventDefault();
          closeLogoDropdown(dropdown);
          trigger.focus();
        }
      });
      native.addEventListener('change', function () {
        syncLogoDropdown(dropdown);
      });

      syncLogoDropdown(dropdown);
    });

    if (!state.logoDropdownHandlersBound) {
      document.addEventListener('pointerdown', function (event) {
        var clickedInside = state.logoDropdowns.some(function (dropdown) {
          return dropdown.container.contains(event.target);
        });
        if (!clickedInside) closeLogoDropdown();
      });
      document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeLogoDropdown();
      });
      state.logoDropdownHandlersBound = true;
    }
  }

  function letterSpacingRatio(field) {
    if (field === 'right_chest_name' || field === 'right_chest_department') return rightChestFontProfile().tracking;
    return field === 'number' ? 0.025 : 0.03;
  }

  function numberMeasurementValue(value) {
    value = String(value || '').trim();
    return value.length === 1 ? (value + value) : value;
  }

  function previewStageScale() {
    var style;
    var matrix;

    if (!state.stage) return { x: 1, y: 1 };

    style = window.getComputedStyle(state.stage);
    matrix = String(style.transform || '');
    if (!matrix || matrix === 'none') return { x: 1, y: 1 };

    matrix = matrix.match(/matrix3d\(([^)]+)\)/) || matrix.match(/matrix\(([^)]+)\)/);
    if (!matrix) return { x: 1, y: 1 };

    matrix = matrix[1].split(',');
    if (matrix.length >= 16) {
      return {
        x: Math.abs(parseFloat(matrix[0] || '1')) || 1,
        y: Math.abs(parseFloat(matrix[5] || '1')) || 1
      };
    }

    return {
      x: Math.abs(parseFloat(matrix[0] || '1')) || 1,
      y: Math.abs(parseFloat(matrix[3] || '1')) || 1
    };
  }

  function unzoomedRect(rect, scale) {
    scale = scale || { x: 1, y: 1 };
    return {
      width: rect.width / (scale.x || 1),
      height: rect.height / (scale.y || 1)
    };
  }

  function measureBoundaryTextRect(valueEl, measurementValue) {
    var clone, rect;

    measurementValue = String(measurementValue || '');
    if (!valueEl || !valueEl.parentElement || measurementValue === '' || measurementValue === valueEl.textContent) {
      return valueEl.getBoundingClientRect();
    }

    clone = valueEl.cloneNode(true);
    clone.textContent = measurementValue;
    clone.style.position = 'absolute';
    clone.style.left = '0';
    clone.style.top = '0';
    clone.style.visibility = 'hidden';
    clone.style.pointerEvents = 'none';
    clone.style.transform = 'scale(1, 1)';
    valueEl.parentElement.appendChild(clone);
    rect = clone.getBoundingClientRect();
    clone.remove();
    return rect;
  }

  function debugRectRelativeToBoundary(boundaryEl, targetEl) {
    var boundaryRect, targetRect;
    if (!boundaryEl || !targetEl) return null;
    boundaryRect = boundaryEl.getBoundingClientRect();
    targetRect = targetEl.getBoundingClientRect();
    if (!boundaryRect.width || !boundaryRect.height || !targetRect.width || !targetRect.height) return null;
    return {
      left: targetRect.left - boundaryRect.left,
      top: targetRect.top - boundaryRect.top,
      right: targetRect.right - boundaryRect.left,
      bottom: targetRect.bottom - boundaryRect.top,
      width: targetRect.width,
      height: targetRect.height
    };
  }

  function debugTextSummary(targetEl) {
    var style, fontSize;
    if (!targetEl) return '';
    style = window.getComputedStyle(targetEl);
    fontSize = parseFloat(style.fontSize || '0');
    return (Math.round(fontSize * 10) / 10) + 'px';
  }

  function updateDebugBox(boundaryEl, boxEl, targetEl, constraintEl) {
    var rect = debugRectRelativeToBoundary(boundaryEl, targetEl);
    var constraintRect = debugRectRelativeToBoundary(boundaryEl, constraintEl || targetEl);
    var overflow = false;

    if (!boxEl) return false;
    if (!rect || !constraintRect) {
      boxEl.hidden = true;
      boxEl.classList.remove('is-overflowing');
      return false;
    }

    overflow = rect.left < (constraintRect.left - 1)
      || rect.top < (constraintRect.top - 1)
      || rect.right > (constraintRect.right + 1)
      || rect.bottom > (constraintRect.bottom + 1);

    boxEl.hidden = false;
    boxEl.style.left = rect.left + 'px';
    boxEl.style.top = rect.top + 'px';
    boxEl.style.width = rect.width + 'px';
    boxEl.style.height = rect.height + 'px';
    boxEl.classList.toggle('is-overflowing', overflow);
    return overflow;
  }

  function renderDebug(field, el) {
    var debug = el && el._debug ? el._debug : null;
    var lines = [];
    var overflow = false;
    var valueEl, contentEl, values, nameRow, departmentRow, nameValue, departmentValue, imageEl, fontLabel;

    if (!debug) return;
    if (!state.debug || !fieldEnabled(field)) {
      debug.wrapper.hidden = true;
      return;
    }

    debug.wrapper.hidden = false;
    debug.boxes[0].hidden = true;
    debug.boxes[1].hidden = true;

    if (field === 'name' || field === 'number') {
      valueEl = el.querySelector('.sunstreaker-boundary__value');
      contentEl = el.querySelector('.sunstreaker-boundary__text');
      overflow = updateDebugBox(el, debug.boxes[0], valueEl, contentEl);
      fontLabel = groupFontChoiceKey('name_number') || primaryFontFamily(groupFontStack('name_number'));
      lines.push((fontLabel || field) + ' | ' + debugTextSummary(valueEl));
      if (valueEl) lines.push(Math.round(valueEl.getBoundingClientRect().width) + 'x' + Math.round(valueEl.getBoundingClientRect().height) + (overflow ? ' overflow' : ' fit'));
    } else if (field === 'right_chest') {
      values = rightChestPreviewValues();
      nameRow = el.querySelector('.sunstreaker-boundary__right-chest-line--name');
      departmentRow = el.querySelector('.sunstreaker-boundary__right-chest-line--department');
      nameValue = nameRow ? nameRow.querySelector('.sunstreaker-boundary__right-chest-value') : null;
      departmentValue = departmentRow ? departmentRow.querySelector('.sunstreaker-boundary__right-chest-value') : null;
      overflow = updateDebugBox(el, debug.boxes[0], nameValue, nameRow) || overflow;
      overflow = updateDebugBox(el, debug.boxes[1], departmentValue, departmentRow) || overflow;
      fontLabel = groupFontChoiceKey('right_chest') || primaryFontFamily(groupFontStack('right_chest'));
      lines.push((fontLabel || 'right_chest') + ' | ' + debugTextSummary(nameValue || departmentValue));
      if (values.name !== '' && nameValue) lines.push('N ' + Math.round(nameValue.getBoundingClientRect().width) + 'x' + Math.round(nameValue.getBoundingClientRect().height) + ' min ' + (nameValue.dataset.sunstreakerMinHeightPx || '?') + 'px');
      if (values.department !== '' && departmentValue) lines.push('D ' + Math.round(departmentValue.getBoundingClientRect().width) + 'x' + Math.round(departmentValue.getBoundingClientRect().height) + ' min ' + (departmentValue.dataset.sunstreakerMinHeightPx || '?') + 'px');
      if (overflow) lines.push('overflow');
    } else if (isLogoLocationField(field)) {
      imageEl = el.querySelector('.sunstreaker-boundary__image');
      updateDebugBox(el, debug.boxes[0], imageEl, el.querySelector('.sunstreaker-boundary__media'));
      lines.push(logoLocationLabel(logoLocationKeyForField(field)).toLowerCase());
    }

    debug.info.textContent = lines.join(' | ');
  }

  function fitBoundaryText(valueEl, field, maxWidth, maxHeight) {
    var safeWidth = Math.max(1, maxWidth);
    var safeHeight = Math.max(1, maxHeight);
    var baseFontSize = 100;
    var tracking = letterSpacingRatio(field) * baseFontSize;
    var transformOrigin = 'center center';
    var rect, fittedRect, scaleX, scaleY, attempts, measurementValue, fitBuffer, isRightChestField, widthRatio, heightRatio, uniformScale, minHeightPx, overflow, stageScale;

    if (field === 'number') {
      baseFontSize = 110;
      tracking = letterSpacingRatio(field) * baseFontSize;
    } else if (field === 'right_chest_name') {
      baseFontSize = 88;
      tracking = letterSpacingRatio(field) * baseFontSize;
      transformOrigin = 'center center';
    } else if (field === 'right_chest_department') {
      baseFontSize = 78;
      tracking = letterSpacingRatio(field) * baseFontSize;
      transformOrigin = 'center center';
    }

    valueEl.style.fontSize = baseFontSize + 'px';
    valueEl.style.letterSpacing = tracking + 'px';
    valueEl.style.transformOrigin = transformOrigin;
    valueEl.style.transform = '';

    measurementValue = field === 'number'
      ? numberMeasurementValue(valueEl.textContent)
      : valueEl.textContent;
    stageScale = previewStageScale();
    rect = unzoomedRect(measureBoundaryTextRect(valueEl, measurementValue), stageScale);
    if (!rect.width || !rect.height) return;
    fitBuffer = textFitBuffer(field);
    isRightChestField = field === 'right_chest_name' || field === 'right_chest_department';

    if (isRightChestField) {
      minHeightPx = rightChestMinHeightPx(safeWidth);
      for (attempts = 0; attempts < 8; attempts += 1) {
        widthRatio = (safeWidth * 0.995) / Math.max(1, rect.width * fitBuffer.width);
        heightRatio = (safeHeight * 0.995) / Math.max(1, rect.height * fitBuffer.height);
        uniformScale = Math.min(widthRatio, heightRatio);
        if (!Number.isFinite(uniformScale) || uniformScale <= 0) break;
        if (Math.abs(uniformScale - 1) < 0.01) break;
        baseFontSize = Math.max(1, baseFontSize * uniformScale);
        tracking = letterSpacingRatio(field) * baseFontSize;
        valueEl.style.fontSize = baseFontSize + 'px';
        valueEl.style.letterSpacing = tracking + 'px';
        valueEl.style.transform = '';
        rect = unzoomedRect(measureBoundaryTextRect(valueEl, measurementValue), stageScale);
        if (!rect.width || !rect.height) break;
        if ((rect.width * fitBuffer.width) <= safeWidth && (rect.height * fitBuffer.height) <= safeHeight) break;
      }

      if (rect.height && rect.height < minHeightPx) {
        uniformScale = minHeightPx / Math.max(1, rect.height);
        baseFontSize = Math.max(1, baseFontSize * uniformScale);
        tracking = letterSpacingRatio(field) * baseFontSize;
        valueEl.style.fontSize = baseFontSize + 'px';
        valueEl.style.letterSpacing = tracking + 'px';
        rect = unzoomedRect(measureBoundaryTextRect(valueEl, measurementValue), stageScale);
      }

      overflow = !!(rect.width && rect.height && ((rect.width * fitBuffer.width) > safeWidth || (rect.height * fitBuffer.height) > safeHeight));
      valueEl.dataset.sunstreakerMinHeightPx = String(Math.round(minHeightPx * 10) / 10);
      valueEl.dataset.sunstreakerRenderedHeightPx = rect.height ? String(Math.round(rect.height * 10) / 10) : '';
      valueEl.dataset.sunstreakerOverflow = overflow ? '1' : '0';
      valueEl.style.transform = '';
      return;
    }

    scaleX = (safeWidth * 0.995) / (rect.width * fitBuffer.width);
    scaleY = (safeHeight * 0.995) / (rect.height * fitBuffer.height);

    if (!Number.isFinite(scaleX) || scaleX <= 0) scaleX = 1;
    if (!Number.isFinite(scaleY) || scaleY <= 0) scaleY = 1;

    valueEl.style.transform = 'scale(' + scaleX + ', ' + scaleY + ')';

    for (attempts = 0; attempts < 3; attempts += 1) {
      fittedRect = unzoomedRect(valueEl.getBoundingClientRect(), stageScale);
      if (!fittedRect.width || !fittedRect.height) break;
      if (fittedRect.width <= safeWidth && fittedRect.height <= safeHeight) break;

      if (fittedRect.width > safeWidth) {
        scaleX *= (safeWidth * 0.995) / fittedRect.width;
      }
      if (fittedRect.height > safeHeight) {
        scaleY *= (safeHeight * 0.995) / fittedRect.height;
      }

      valueEl.style.transform = 'scale(' + scaleX + ', ' + scaleY + ')';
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

  function syncPreviewImageInputs() {
    var image = state.image || activeImage();
    var urlInput = document.getElementById('sunstreaker_preview_image_url');
    var widthInput = document.getElementById('sunstreaker_preview_image_width');
    var heightInput = document.getElementById('sunstreaker_preview_image_height');
    var imageUrl, imageWidth, imageHeight;

    if (!image || (!urlInput && !widthInput && !heightInput)) return;

    imageUrl = image.getAttribute('data-large_image') || image.currentSrc || image.getAttribute('src') || '';
    imageWidth = parseInt(image.getAttribute('data-large_image_width'), 10) || image.naturalWidth || image.width || 0;
    imageHeight = parseInt(image.getAttribute('data-large_image_height'), 10) || image.naturalHeight || image.height || 0;

    if (urlInput) urlInput.value = imageUrl;
    if (widthInput) widthInput.value = imageWidth > 0 ? String(imageWidth) : '';
    if (heightInput) heightInput.value = imageHeight > 0 ? String(imageHeight) : '';
  }

  function createBoundary(field) {
    var boundary = document.createElement('div');
    var label = document.createElement('div');
    var content;
    var handle = document.createElement('button');
    var line;
    var debug;

    boundary.className = 'sunstreaker-boundary';
    boundary.dataset.field = field;
    if (isLogoLocationField(field)) boundary.classList.add('sunstreaker-boundary--logo');
    if (field === 'right_chest') boundary.classList.add('sunstreaker-boundary--right-chest');

    label.className = 'sunstreaker-boundary__label';
    label.textContent = labels[field] || field;
    boundary.appendChild(label);

    if (isTextField(field)) {
      content = document.createElement('div');
      content.className = 'sunstreaker-boundary__text';
      content.appendChild(document.createElement('span')).className = 'sunstreaker-boundary__value';
    } else if (isRightChestField(field)) {
      content = document.createElement('div');
      content.className = 'sunstreaker-boundary__right-chest';

      line = document.createElement('div');
      line.className = 'sunstreaker-boundary__right-chest-line sunstreaker-boundary__right-chest-line--name';
      line.appendChild(document.createElement('span')).className = 'sunstreaker-boundary__right-chest-value';
      content.appendChild(line);

      line = document.createElement('div');
      line.className = 'sunstreaker-boundary__right-chest-line sunstreaker-boundary__right-chest-line--department';
      line.appendChild(document.createElement('span')).className = 'sunstreaker-boundary__right-chest-value';
      content.appendChild(line);
    } else {
      content = document.createElement('div');
      content.className = 'sunstreaker-boundary__media';
      content.appendChild(document.createElement('img')).className = 'sunstreaker-boundary__image';
    }

    handle.type = 'button';
    handle.className = 'sunstreaker-boundary__handle';
    handle.setAttribute('aria-label', (labels[field] || field) + ' resize handle');

    if (state.debug) {
      debug = document.createElement('div');
      debug.className = 'sunstreaker-boundary__debug';
      debug.hidden = true;
      debug.appendChild(document.createElement('div')).className = 'sunstreaker-boundary__debug-box sunstreaker-boundary__debug-box--primary';
      debug.appendChild(document.createElement('div')).className = 'sunstreaker-boundary__debug-box sunstreaker-boundary__debug-box--secondary';
      debug.appendChild(document.createElement('div')).className = 'sunstreaker-boundary__debug-info';
      boundary._debug = {
        wrapper: debug,
        boxes: debug.querySelectorAll('.sunstreaker-boundary__debug-box'),
        info: debug.querySelector('.sunstreaker-boundary__debug-info')
      };
    }

    boundary.appendChild(content);
    if (debug) boundary.appendChild(debug);
    boundary.appendChild(handle);
    state.els[field] = boundary;
    return boundary;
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
    frame.classList.add('sunstreaker-preview-target');
    if (window.getComputedStyle(frame).position === 'static') frame.style.position = 'relative';
    if (!frame._sunstreakerHoverZoomBound) {
      frame.addEventListener('mouseenter', function (event) {
        applyHoverZoom(event.clientX, event.clientY);
      });
      frame.addEventListener('mousemove', function (event) {
        applyHoverZoom(event.clientX, event.clientY);
      });
      frame.addEventListener('mouseleave', clearHoverZoom);
      frame._sunstreakerHoverZoomBound = true;
    }

    if (!state.stage) {
      state.stage = document.createElement('div');
      state.stage.className = 'sunstreaker-preview-layer';
      state.stage.style.setProperty('--sunstreaker-preview-ink', settings.inkColor || '#ffffff');
      state.stage.style.setProperty('--sunstreaker-preview-font', previewFontStack);
      state.stage.style.setProperty('--sunstreaker-preview-right-chest-font', rightChestFontStack);
      boundaryKeys.forEach(function (field) {
        state.stage.appendChild(createBoundary(field));
      });
      state.stage.addEventListener('pointerdown', onPointerDown);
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

  function renderTextBoundary(el, field) {
    var value = previewValue(field);
    var valueEl = el.querySelector('.sunstreaker-boundary__value');
    var paddingX, paddingY;

    el.classList.toggle('is-empty', value === '');
    if (!valueEl) return;
    if (valueEl.parentElement) valueEl.parentElement.style.fontFamily = groupFontStack('name_number');
    valueEl.textContent = value;

    if (value === '') {
      valueEl.style.fontSize = '';
      valueEl.style.letterSpacing = '';
      valueEl.style.transform = '';
      return;
    }

    paddingX = Math.max(2, el.clientWidth * 0.01);
    paddingY = Math.max(2, el.clientHeight * 0.01);
    fitBoundaryText(valueEl, field, el.clientWidth - (paddingX * 2), el.clientHeight - (paddingY * 2));
  }

  function renderRightChestBoundary(el) {
    var values = rightChestPreviewValues();
    var rows = el.querySelectorAll('.sunstreaker-boundary__right-chest-line');
    var contentEl = el.querySelector('.sunstreaker-boundary__right-chest');
    var nameRow = rows[0] || null;
    var departmentRow = rows[1] || null;
    var nameValue = nameRow ? nameRow.querySelector('.sunstreaker-boundary__right-chest-value') : null;
    var departmentValue = departmentRow ? departmentRow.querySelector('.sunstreaker-boundary__right-chest-value') : null;
    var hasName = values.name !== '';
    var hasDepartment = values.department !== '';
    var profile = rightChestFontProfile();
    var usesScriptFont = profile.script;
    var paddingX = Math.max(4, el.clientWidth * profile.paddingX);
    var paddingY = Math.max(4, el.clientHeight * profile.paddingY);
    var usableWidth = Math.max(1, el.clientWidth - (paddingX * 2));
    var usableHeight = Math.max(1, el.clientHeight - (paddingY * 2));
    var gap = hasName && hasDepartment ? Math.max(2, usableHeight * profile.gap) : 0;
    var remainingHeight = Math.max(1, usableHeight - gap);
    var nameHeight = hasName && hasDepartment ? remainingHeight * 0.56 : remainingHeight;
    var departmentHeight = hasName && hasDepartment ? remainingHeight - nameHeight : remainingHeight;

    el.classList.toggle('is-empty', !hasName && !hasDepartment);
    if (!nameRow || !departmentRow || !nameValue || !departmentValue) return;
    if (contentEl) contentEl.style.fontFamily = groupFontStack('right_chest');
    if (contentEl) contentEl.classList.toggle('is-script-font', usesScriptFont);
    nameRow.style.fontWeight = profile.nameWeight;
    departmentRow.style.fontWeight = profile.departmentWeight;

    nameValue.textContent = values.name;
    departmentValue.textContent = values.department;

    nameRow.hidden = !hasName;
    departmentRow.hidden = !hasDepartment;
    nameRow.style.height = hasName ? Math.max(1, nameHeight) + 'px' : '';
    departmentRow.style.height = hasDepartment ? Math.max(1, departmentHeight) + 'px' : '';
    nameRow.style.marginBottom = hasName && hasDepartment ? gap + 'px' : '0';

    if (hasName) {
      fitBoundaryText(nameValue, 'right_chest_name', usableWidth, Math.max(1, nameHeight));
    } else {
      nameValue.style.fontSize = '';
      nameValue.style.letterSpacing = '';
      nameValue.style.transform = '';
      nameValue.dataset.sunstreakerMinHeightPx = '';
      nameValue.dataset.sunstreakerRenderedHeightPx = '';
      nameValue.dataset.sunstreakerOverflow = '';
    }

    if (hasDepartment) {
      fitBoundaryText(departmentValue, 'right_chest_department', usableWidth, Math.max(1, departmentHeight));
    } else {
      departmentValue.style.fontSize = '';
      departmentValue.style.letterSpacing = '';
      departmentValue.style.transform = '';
      departmentValue.dataset.sunstreakerMinHeightPx = '';
      departmentValue.dataset.sunstreakerRenderedHeightPx = '';
      departmentValue.dataset.sunstreakerOverflow = '';
    }
  }

  function mediaBoundarySource(field) {
    var logo;

    if (isLogoLocationField(field)) {
      logo = selectedLogoForLocation(logoLocationKeyForField(field));
      return {
        src: logo && logo.preview_url ? String(logo.preview_url) : '',
        alt: logo && (logo.alt || logo.title) ? String(logo.alt || logo.title) : 'Logo'
      };
    }

    return { src: '', alt: '' };
  }

  function renderMediaBoundary(el, field) {
    var media = mediaBoundarySource(field);
    var imageEl = el.querySelector('.sunstreaker-boundary__image');
    var src = media.src;

    el.classList.toggle('is-empty', src === '');
    if (!imageEl) return;

    if (src === '') {
      imageEl.removeAttribute('src');
      imageEl.removeAttribute('alt');
      imageEl.style.display = 'none';
      return;
    }

    imageEl.decoding = 'async';
    imageEl.loading = 'eager';
    imageEl.alt = media.alt;
    imageEl.src = src;
    imageEl.style.display = 'block';
  }

  function renderBoundary(field) {
    var el = state.els[field];
    var rect = state.boundaries[field];

    if (!el || !rect) return;

    el.classList.toggle('is-hidden', !fieldEnabled(field));
    if (!fieldEnabled(field)) return;

    el.style.left = (rect.x * 100) + '%';
    el.style.top = (rect.y * 100) + '%';
    el.style.width = (rect.w * 100) + '%';
    el.style.height = (rect.h * 100) + '%';

    if (isTextField(field)) renderTextBoundary(el, field);
    else if (isRightChestField(field)) renderRightChestBoundary(el);
    else renderMediaBoundary(el, field);

    renderDebug(field, el);
  }

  function updateButtons() {
    if (!state.primaryButton || !state.cancelButton) return;
    state.primaryButton.textContent = state.editing ? statusText('save', 'Save Boundaries') : statusText('adjust', 'Adjust Boundaries');
    state.primaryButton.hidden = !settings.canEdit;
    if (state.mockupButton) state.mockupButton.hidden = !settings.canSaveMockup;
    state.cancelButton.hidden = !settings.canEdit || !state.editing;
  }

  function render() {
    ensureControls();
    if (!ensureStage()) {
      updateDisplayedPrice();
      if (state.editing) setStatus(statusText('noImage', 'No product image found.'), true);
      return;
    }
    syncPreviewImageInputs();
    state.stage.classList.toggle('is-editing', state.editing);
    state.stage.classList.toggle('is-debug', !!state.debug);
    if (state.frame) {
      state.frame.classList.toggle('sunstreaker-boundary-editing', state.editing);
    }
    if (state.editing) clearHoverZoom();
    boundaryKeys.forEach(renderBoundary);
    updateButtons();
    updateDisplayedPrice();
  }

  function scheduleRender() {
    if (state.rafId) return;
    state.rafId = window.requestAnimationFrame(function () {
      state.rafId = 0;
      render();
    });
  }

  function ensureControls() {
    var gallery, holder, primary, mockup, cancel, status, existing;

    if (state.controls) return;
    gallery = document.querySelector('.woocommerce-product-gallery');
    if (!gallery || !gallery.parentNode) return;

    existing = document.querySelector('.sunstreaker-boundary-controls[data-sunstreaker-product-id="' + String(settings.productId || '') + '"]');
    if (existing) {
      state.controls = existing;
      state.primaryButton = existing.querySelector('.sunstreaker-boundary-controls__primary');
      state.mockupButton = existing.querySelector('.sunstreaker-boundary-controls__mockup');
      state.cancelButton = existing.querySelector('.sunstreaker-boundary-controls__cancel');
      state.statusEl = existing.querySelector('.sunstreaker-boundary-controls__status');
      return;
    }

    holder = document.createElement('div');
    holder.className = 'sunstreaker-boundary-controls';
    holder.dataset.sunstreakerProductId = String(settings.productId || '');

    primary = document.createElement('button');
    primary.type = 'button';
    primary.className = 'button alt sunstreaker-boundary-controls__primary';
    primary.textContent = statusText('adjust', 'Adjust Boundaries');
    primary.hidden = !settings.canEdit;
    primary.addEventListener('click', onPrimaryClick);

    mockup = document.createElement('button');
    mockup.type = 'button';
    mockup.className = 'button sunstreaker-boundary-controls__mockup';
    mockup.textContent = statusText('saveMockup', 'Save Mockup');
    mockup.hidden = !settings.canSaveMockup;
    mockup.addEventListener('click', onSaveMockupClick);

    cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'button sunstreaker-boundary-controls__cancel';
    cancel.textContent = statusText('cancel', 'Cancel');
    cancel.hidden = true;
    cancel.addEventListener('click', onCancelClick);

    status = document.createElement('div');
    status.className = 'sunstreaker-boundary-controls__status';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');

    if (settings.canEdit) holder.appendChild(primary);
    if (settings.canSaveMockup) holder.appendChild(mockup);
    if (settings.canEdit) holder.appendChild(cancel);
    holder.appendChild(status);
    gallery.parentNode.insertBefore(holder, gallery);
    state.controls = holder;
    state.primaryButton = primary;
    state.mockupButton = mockup;
    state.cancelButton = cancel;
    state.statusEl = status;
  }

  function ajaxBody(action, extra) {
    var body = new URLSearchParams();
    body.append('action', action);
    body.append('_ajax_nonce', settings.nonce || '');
    body.append('product_id', String(settings.productId || ''));
    Object.keys(extra || {}).forEach(function (key) {
      body.append(key, extra[key]);
    });
    return body;
  }

  function boundaryAjaxUrl() {
    var raw = settings.ajaxUrl || '/wp-admin/admin-ajax.php';
    var url;

    try {
      url = new URL(raw, window.location.href);
      if (window.location.protocol === 'https:' && url.protocol === 'http:' && url.host === window.location.host) {
        url.protocol = 'https:';
      }
      if (url.origin === window.location.origin) {
        return url.pathname + url.search;
      }
      return url.href;
    } catch (error) {
      return raw;
    }
  }

  function parseResponse(response) {
    return response.json().then(function (payload) {
      if (!response.ok || !payload || !payload.success || !payload.data) {
        var message = payload && payload.data && payload.data.message ? payload.data.message : ('HTTP ' + response.status);
        throw new Error(message);
      }
      return payload.data;
    });
  }

  function boundaryRequest(action, extra) {
    return fetch(boundaryAjaxUrl(), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
      },
      body: ajaxBody(action, extra)
    });
  }

  function refreshBoundaryNonce() {
    return boundaryRequest('sunstreaker_boundary_nonce').then(parseResponse).then(function (data) {
      if (data && data.nonce) {
        settings.nonce = String(data.nonce);
      }
      return settings.nonce || '';
    });
  }

  function parseBoundaryResponseWithRetry(response, retry) {
    return parseResponse(response).catch(function (error) {
      var message = error && error.message ? String(error.message) : '';
      if (!retry || message.toLowerCase().indexOf('nonce') === -1) throw error;
      return refreshBoundaryNonce().then(function () {
        return retry().then(parseResponse);
      });
    });
  }

  function fetchBoundaries() {
    return boundaryRequest('sunstreaker_get_boundaries').then(function (response) {
      return parseBoundaryResponseWithRetry(response, function () {
        return boundaryRequest('sunstreaker_get_boundaries');
      });
    }).then(function (data) {
      return normalizeBoundaries(data.boundaries || defaults);
    });
  }

  function saveBoundaries() {
    var payload = {};
    boundaryKeys.forEach(function (field) {
      payload[field] = state.boundaries[field];
    });

    return boundaryRequest('sunstreaker_save_boundaries', {
        boundaries: JSON.stringify(payload)
      }).then(function (response) {
      return parseBoundaryResponseWithRetry(response, function () {
        return boundaryRequest('sunstreaker_save_boundaries', {
          boundaries: JSON.stringify(payload)
        });
      });
    }).then(function (data) {
      return normalizeBoundaries(data.boundaries || state.boundaries);
    });
  }

  function onPrimaryClick() {
    if (!settings.canEdit) return;
    if (!state.editing) {
      ensureStage();
      if (!state.stage) {
        setStatus(statusText('noImage', 'No product image found.'), true);
        return;
      }
      setStatus(statusText('loading', 'Loading saved boundaries…'), false);
      fetchBoundaries().then(function (boundaries) {
        state.boundaries = cloneBoundaries(boundaries);
        state.savedBoundaries = cloneBoundaries(boundaries);
        state.editing = true;
        setStatus('', false);
        scheduleRender();
      }).catch(function (error) {
        state.boundaries = cloneBoundaries(state.savedBoundaries);
        state.editing = true;
        setStatus(error && error.message ? error.message : statusText('loadError', 'Could not load boundaries.'), true);
        scheduleRender();
      });
      return;
    }

    setStatus(statusText('saving', 'Saving…'), false);
    saveBoundaries().then(function (boundaries) {
      state.boundaries = cloneBoundaries(boundaries);
      state.savedBoundaries = cloneBoundaries(boundaries);
      settings.boundaries = cloneBoundaries(boundaries);
      state.editing = false;
      scheduleRender();
      setStatus(statusText('saved', 'Saved'), false);
      clearStatusLater(1600);
    }).catch(function (error) {
      setStatus(error && error.message ? error.message : statusText('saveError', 'Could not save boundaries.'), true);
    });
  }

  function onCancelClick() {
    state.boundaries = cloneBoundaries(state.savedBoundaries);
    state.drag = null;
    state.editing = false;
    setStatus('', false);
    scheduleRender();
  }

  function onPointerDown(event) {
    var boundary, field, stageRect;
    if (!state.editing) return;

    boundary = event.target.closest('.sunstreaker-boundary');
    if (!boundary || !state.stage || !state.stage.contains(boundary)) return;
    if (typeof event.button === 'number' && event.button !== 0) return;

    field = boundary.dataset.field;
    stageRect = state.stage.getBoundingClientRect();
    if (!field || !stageRect.width || !stageRect.height || !fieldEnabled(field)) return;

    state.drag = {
      pointerId: event.pointerId,
      field: field,
      mode: event.target.closest('.sunstreaker-boundary__handle') ? 'resize' : 'move',
      startX: event.clientX,
      startY: event.clientY,
      stageWidth: stageRect.width,
      stageHeight: stageRect.height,
      origin: cloneRect(state.boundaries[field]),
      element: boundary
    };

    if (boundary.setPointerCapture) boundary.setPointerCapture(event.pointerId);
    event.preventDefault();
  }

  function onPointerMove(event) {
    var dx, dy, next;
    if (!state.drag) return;

    dx = (event.clientX - state.drag.startX) / state.drag.stageWidth;
    dy = (event.clientY - state.drag.startY) / state.drag.stageHeight;
    next = cloneRect(state.drag.origin);

    if (state.drag.mode === 'move') {
      next.x = clamp(state.drag.origin.x + dx, 0, 1 - next.w);
      next.y = clamp(state.drag.origin.y + dy, 0, 1 - next.h);
    } else {
      next.w = clamp(state.drag.origin.w + dx, 0.05, 1 - next.x);
      next.h = clamp(state.drag.origin.h + dy, 0.05, 1 - next.y);
    }

    state.boundaries[state.drag.field] = normalizeRect(next, defaults[state.drag.field]);
    scheduleRender();
    event.preventDefault();
  }

  function endPointer(event) {
    var element;
    if (!state.drag) return;
    element = state.drag.element;
    if (element && typeof element.releasePointerCapture === 'function' && event && event.pointerId === state.drag.pointerId) {
      try { element.releasePointerCapture(event.pointerId); } catch (error) {}
    }
    state.drag = null;
  }

  function bindInputs() {
    bindScrubFields();
    bindLogoLocationFields();
    buildLogoDropdowns();

    ['name', 'number'].forEach(function (field) {
      var input = inputFor(field);
      if (!input) return;
      input.addEventListener('input', function () {
        var cleaned = field === 'number' ? sanitizeNumber(input.value) : sanitizeName(input.value);
        if (input.value !== cleaned) input.value = cleaned;
        scheduleRender();
      });
    });

    if (useRightChestText) {
      ['name', 'department'].forEach(function (part) {
        var input = rightChestInput(part);
        if (!input) return;
        input.addEventListener('input', function () {
          var cleaned = sanitizeRightChestText(input.value, { trimEdges: false });
          if (input.value !== cleaned) input.value = cleaned;
          scheduleRender();
        });
      });
    }

    ['name_number', 'right_chest'].forEach(function (group) {
      var input = fontInputFor(group);
      if (!input) return;
      input.addEventListener('change', function () {
        applyFontSelectStyles();
        scheduleRender();
        loadPreviewFont(group);
      });
    });

    if (useLogos) {
      var logoInput = inputFor('logo');
      if (logoInput) {
        logoInput.addEventListener('change', function () {
          syncLogoDropdown();
          scheduleRender();
        });
      }
    }

    if (useFrontBack) {
      ['front', 'back'].forEach(function (field) {
        var input = artUrlInput(field);
        if (!input) return;
        input.addEventListener('input', scheduleRender);
        input.addEventListener('change', scheduleRender);
      });
    }
  }

  function bindGeneratedAssetSubmit() {
    var form = document.querySelector('form.cart');
    if (!form) return;
    if (form.querySelector('[data-btx-fyg-sizes]')) return;
    form.addEventListener('submit', function (event) {
      var submitter = event.submitter || null;
      if (state.generatedAssetSubmitting) {
        state.generatedAssetSubmitting = false;
        return;
      }
      if (state.generatedAssetPreparing) {
        event.preventDefault();
        return;
      }
      if (!hasGeneratedMockupData()) return;

      event.preventDefault();
      state.generatedAssetPreparing = true;
      setStatus(statusText('savingMockup', 'Preparing mockup...'), false);
      prepareGeneratedAssetsForSubmit().then(function () {
        state.generatedAssetPreparing = false;
        state.generatedAssetSubmitting = true;
        setStatus('', false);
        if (form.requestSubmit) {
          form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
        } else {
          form.submit();
        }
      }).catch(function (error) {
        state.generatedAssetPreparing = false;
        state.generatedAssetSubmitting = false;
        if (window.console && window.console.error) window.console.error('Sunstreaker mockup preparation failed:', error);
        setStatus(error && error.mockupUpload
          ? statusText('uploadMockupError', 'Could not save your personalized preview. Please try adding the item again.')
          : statusText('saveMockupError', 'Could not generate the mockup.'), true);
      });
    });
  }

  function bindObservers() {
    var gallery = document.querySelector('.woocommerce-product-gallery');
    if (!gallery || state.observer) return;

    if (window.MutationObserver) {
      state.observer = new MutationObserver(function (records) {
        var i, target;
        for (i = 0; i < records.length; i += 1) {
          target = records[i].target;
          if (state.stage && target && (target === state.stage || state.stage.contains(target))) continue;
          scheduleRender();
          break;
        }
      });
      state.observer.observe(gallery, {
        attributes: true,
        childList: true,
        subtree: true,
        attributeFilter: ['class', 'style', 'src', 'srcset']
      });
    }

    if (window.jQuery) {
      window.jQuery(document.body).on('found_variation', function (event, variation) {
        var frontBackBias = useFrontBack ? Number(pricingSettings.frontBackPrice || 0) : 0;
        if (variation && typeof variation.display_price !== 'undefined') {
          state.currentBasePrice = Math.max(0, Number(variation.display_price || 0) - frontBackBias);
          state.currentBaseRegularPrice = Math.max(state.currentBasePrice, Number(variation.display_regular_price || variation.display_price || 0) - frontBackBias);
        }
        window.setTimeout(scheduleRender, 50);
        window.setTimeout(scheduleRender, 250);
      });
      window.jQuery(document.body).on('reset_data hide_variation reset_image', function () {
        state.currentBasePrice = normalizePriceNumber(pricingSettings.baseDisplayPrice);
        state.currentBaseRegularPrice = normalizePriceNumber(pricingSettings.baseDisplayRegularPrice);
        window.setTimeout(scheduleRender, 50);
        window.setTimeout(scheduleRender, 250);
      });
      window.jQuery(document).on('click', '.flex-control-thumbs img, .woocommerce-product-gallery__thumbnail img', function () {
        window.setTimeout(scheduleRender, 50);
        window.setTimeout(scheduleRender, 250);
      });
    }
  }

  function boot() {
    bindInputs();
    bindGeneratedAssetSubmit();
    bindObservers();
    applyFontSelectStyles();
    loadPreviewFont('name_number');
    loadPreviewFont('right_chest');
    document.addEventListener('pointermove', onPointerMove, { passive: false });
    document.addEventListener('pointerup', endPointer);
    document.addEventListener('pointercancel', endPointer);
    window.addEventListener('resize', scheduleRender);
    window.addEventListener('load', scheduleRender);
    ensureControls();
    bindSizeQuantityCart();
    scheduleRender();
    window.setTimeout(scheduleRender, 150);
    window.setTimeout(scheduleRender, 600);
  }

  function bindSizeQuantityCart() {
    var form = document.querySelector('form.cart'), grid = document.querySelector('[data-btx-fyg-sizes]');
    if (!form || !grid || form.dataset.sunstreakerSizesBound) return;
    form.dataset.sunstreakerSizesBound = '1';
    function removeNativeVariationWarning(root) {
      (root || document).querySelectorAll('.woocommerce-error, .woocommerce-notice, .woocommerce-variation-unavailable').forEach(function (node) {
        var text = (node.textContent || '').replace(/\s+/g, ' ').trim();
        if (/please choose product options|choose product options|choose an option/i.test(text)) node.remove();
      });
    }
    removeNativeVariationWarning(document);
    if (window.MutationObserver && !document.documentElement.dataset.sunstreakerWarningGuard) {
      document.documentElement.dataset.sunstreakerWarningGuard = '1';
      new MutationObserver(function (records) {
        records.forEach(function (record) {
          record.addedNodes.forEach(function (node) {
            if (node.nodeType === 1) removeNativeVariationWarning(node);
          });
        });
      }).observe(document.body, { childList: true, subtree: true });
    }
    // This form has its own cart transport.  Other Find Your Gear/WooCommerce
    // helpers must not treat the same submit as a second add-to-cart request.
    form.dataset.sunstreakerCartOwner = 'size-batch';
    var inputs = Array.prototype.slice.call(grid.querySelectorAll('input[data-variation-id]'));
    var total = grid.querySelector('[data-btx-fyg-total]'), payload = grid.querySelector('[data-btx-fyg-size-payload]');
    var addButton = form.querySelector('.single_add_to_cart_button');
    if (addButton) addButton.classList.add('bear-product-button', 'bear-product-button--embroidery');
    var variationMap = {};
    try { variationMap = JSON.parse(payload && payload.dataset.variationMap || '{}'); } catch (e) { variationMap = {}; }
    function selectedColor() { var color = form.querySelector('select[name="attribute_color"],select[name="attribute_pa_color"]'); return color ? color.value : ''; }
    function variationFor(row) { var byColor = variationMap[row.size] || {}; return byColor[selectedColor()] || row.id; }
    function read() { var rows = inputs.map(function(i){ return { id:i.dataset.variationId, size:i.dataset.sizeValue, qty:Math.max(0, parseInt(i.value || '0',10)||0) }; }).filter(function(r){return r.qty;}); if(total) total.textContent='Total: '+rows.reduce(function(n,r){return n+r.qty;},0); if(payload) payload.value=JSON.stringify(rows); return rows; }
    function releaseNativeButton() {
      if (addButton && form.dataset.sunstreakerBatchRunning !== '1') addButton.disabled = false;
    }
    inputs.forEach(function(i){ i.addEventListener('input', function () { read(); releaseNativeButton(); }); });
    form.querySelectorAll('select[name="attribute_color"],select[name="attribute_pa_color"]').forEach(function (select) {
      select.addEventListener('change', releaseNativeButton);
    });
    if (addButton && window.MutationObserver) {
      new MutationObserver(function () { releaseNativeButton(); }).observe(addButton, { attributes: true, attributeFilter: ['disabled', 'class'] });
    }
    read();
    releaseNativeButton();
    // Claim the submit at the earliest phase.  This is deliberately only a
    // default-action cancellation: Sunstreaker's own form listeners still
    // receive the event and perform the single batch request.
    document.addEventListener('submit', function(event) {
      if (event.target !== form || !read().length) return;
      event.preventDefault();
    }, true);
    if (addButton) {
      addButton.type = 'button';
      addButton.dataset.sunstreakerCartOwner = 'size-batch';
      addButton.addEventListener('pointerdown', function () {
        // WooCommerce may leave its native variation button disabled after a
        // successful AJAX add. Sunstreaker owns this form, so release only
        // that stale state before the next custom batch attempt.
        if (form.dataset.sunstreakerBatchRunning !== '1' && !state.sizeBatchDispatching) {
          addButton.disabled = false;
        }
      }, true);
      addButton.addEventListener('click', function(event) {
      if (state.generatedAssetSubmitting || state.sizeBatchDispatching || form.dataset.sunstreakerBatchRunning === '1') return;
      // WooCommerce's variation click handler submits the currently selected
      // variation before the form submit event. Route the click into the form
      // pipeline so only the size batch is added.
      event.preventDefault();
      event.stopImmediatePropagation();
      // Sunstreaker owns validation for this form. Remove any native
      // variation warning that may have been inserted by WooCommerce before
      // this capture-phase handler ran.
      form.querySelectorAll('.woocommerce-error, .woocommerce-notice, .woocommerce-variation-unavailable').forEach(function (node) {
        if (/choose product options|choose an option|available options/i.test(node.textContent || '')) node.remove();
      });
      // Claim the button before dispatching the synthetic submit. This also
      // protects against document-level fallback handlers that run before
      // form-level listeners.
      addButton.disabled = true;
      form.dataset.sunstreakerCartClaimed = '1';
      // Set the lock before dispatching the synthetic submit. A delegated
      // listener can synchronously submit the same form while that event is
      // travelling; waiting for the batch listener below leaves a re-entry
      // window that can add the selected variation a second time.
      form.dataset.sunstreakerBatchRunning = '1';
      state.sizeBatchSubmitHandled = false;
      window.sunstreakerSizeBatchActive = true;
      var nativeFormSubmit = HTMLFormElement.prototype.submit;
      HTMLFormElement.prototype.submit = function() {
        if (!window.sunstreakerSizeBatchActive) nativeFormSubmit.call(this);
      };
      state.sizeBatchDispatching = true;
      form.dispatchEvent(new Event('submit', {bubbles:true, cancelable:true}));
      state.sizeBatchDispatching = false;
      }, true);
    }
    form.addEventListener('submit', function(event) {
      if (read().length) event.preventDefault();
    }, true);
    form.addEventListener('submit', function(event) {
      // The mockup preparation handler owns the first submit when generated
      // assets need saving. Wait for its requestSubmit() follow-up so this
      // batch runs exactly once.
      if (state.generatedAssetPreparing) return;
      var rows = read(); if (!rows.length) return;
      if (form.dataset.sunstreakerBatchRunning === '1' && !(state.sizeBatchDispatching && !state.sizeBatchSubmitHandled)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        return;
      }
      if (state.sizeBatchDispatching) state.sizeBatchSubmitHandled = true;
      form.dataset.sunstreakerBatchRunning = '1';
      event.preventDefault();
      // This is the size form's complete cart transport. Stop the submit
      // before WooCommerce, the theme, or any third-party delegated handler
      // can issue a second add-to-cart request.
      event.stopImmediatePropagation();
      var button = form.querySelector('.single_add_to_cart_button'); if (button) button.disabled = true;
      var endpoint = (window.wc_add_to_cart_params && window.wc_add_to_cart_params.wc_ajax_url || form.action + '?wc-ajax=%%endpoint%%').replace('%%endpoint%%','add_to_cart');
      window.scrollTo({top:0,behavior:'smooth'});
      var target=document.querySelector('.site-header a[href*="cart"],.site-header .cart-contents,.header-cart,.cart-link')||document.querySelector('.cart-contents');
      var flyers=[]; inputs.forEach(function(input){ if(!input.value||parseInt(input.value,10)<=0)return; var f=input.cloneNode(true); f.className='sunstreaker-size-quantity-flyer'; var r=input.getBoundingClientRect(); f.style.left=r.left+'px'; f.style.top=r.top+'px'; f.style.width=r.width+'px'; document.body.appendChild(f); flyers.push(f); requestAnimationFrame(function(){var t=target?target.getBoundingClientRect():{left:window.innerWidth/2,top:24}; f.style.transform='translate('+(t.left-r.left)+'px,'+(t.top-r.top)+'px) scale(.55)'; f.style.opacity='0';}); });
      window.setTimeout(function(){
        rows.reduce(function(chain, row){
          return chain.then(function(results){
            var data = new FormData(form), variationId = variationFor(row);
            // The legacy Find Your Gear handler watches these fields during
            // wp_loaded and performs its own multi-size cart insertion. A
            // Sunstreaker batch request must use WooCommerce's AJAX add only;
            // carrying the legacy fields causes every quantity to be added
            // twice (once by each server path).
            data.delete('btx_multi_size');
            data.delete('btx_size_quantities[]');
            data.delete('btx_size_quantities');
            // This hidden field contains the complete selected-size batch.
            // Each request below represents exactly one size, so forwarding
            // it makes the server-side batch handler add every size again for
            // every per-size request.
            data.delete('sunstreaker_size_quantities');
            data.delete('sunstreaker_size_quantity');
            data.set('quantity', String(row.qty));
            data.set('product_id', String(variationId));
            data.set('variation_id', String(variationId));
            data.set('attribute_size', row.size);
            var color=form.querySelector('select[name="attribute_color"],select[name="attribute_pa_color"]');
            if(color && color.value) data.set(color.name,color.value);
            // Do not forward the form's legacy add-to-cart field. On this
            // site it is also consumed by the normal POST batch path during
            // wp_loaded, which duplicates the WooCommerce AJAX insertion.
            data.delete('add-to-cart');
            return fetch(endpoint,{method:'POST',credentials:'same-origin',body:data}).then(function(response){
              return response.json().then(function(result){
                if(!response.ok || !result || result.error) throw new Error('One or more sizes could not be added to the cart.');
                results.push(result);
                return results;
              });
            });
          });
        }, Promise.resolve([])).then(function(results){
          var last=results[results.length-1]||{};
          if(window.jQuery) {
            window.jQuery(document.body).trigger('added_to_cart',[last.fragments||{},last.cart_hash||'',button]);
            // Keep the shared cart-fly animation, but do not show the
            // storefront's duplicate bottom-right success toast for this
            // Sunstreaker batch flow.
            window.setTimeout(function () {
              var feedback = document.querySelector('.bear-cart-feedback');
              if (!feedback) return;
              feedback.classList.remove('is-active');
              var link = feedback.querySelector('a');
              if (link) link.hidden = true;
            }, 0);
          }
        }).catch(function(error){ if(window.console) console.error(error); }).finally(function(){ HTMLFormElement.prototype.submit = nativeFormSubmit; window.sunstreakerSizeBatchActive = false; form.dataset.sunstreakerCartClaimed = '0'; form.dataset.sunstreakerBatchRunning = '0'; flyers.forEach(function(f){f.remove();}); if(button) button.disabled=false; });
      }, 920);
    }, true);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
