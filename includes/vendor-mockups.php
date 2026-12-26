<?php
if (!defined('ABSPATH')) exit;

/** Read WooCommerce color attributes and keep both the display name and stored value. */
function sunstreaker_mockup_colors($product): array {
  foreach ($product->get_attributes() as $attribute) {
    $name = $attribute->get_name();
    if (!in_array(sanitize_title($name), ['color', 'colour', 'pa_color', 'pa_colour'], true)) continue;
    $colors = [];
    if ($attribute->is_taxonomy()) {
      foreach ($attribute->get_terms() ?: [] as $term) $colors[$term->slug] = $term->name;
    } else {
      foreach ($attribute->get_options() as $color) $colors[(string) $color] = (string) $color;
    }
    return [$attribute->get_variation() ? sanitize_title($name) : '', $colors];
  }
  return ['', []];
}

function sunstreaker_mockup_vendors($product): array {
  preg_match_all('/(?:^|,)\s*([^,(]+)\(([^)]+)\)/', (string) $product->get_meta('Vendor Code'), $matches, PREG_SET_ORDER);
  $vendors = [];
  foreach ($matches as $match) $vendors[] = ['vendor' => trim($match[1]), 'style' => trim($match[2])];
  if (!$vendors && $product->get_meta('_btx_standard_product_code')) {
    $vendors[] = ['vendor' => 'One Stop', 'style' => (string) $product->get_meta('_btx_standard_product_code')];
  }
  return $vendors;
}

function sunstreaker_mockup_color_data(): array {
  static $data;
  if ($data === null) $data = json_decode(file_get_contents(SUNSTREAKER_PATH.'assets/vendor-colors.json'), true) ?: [];
  return $data;
}

/**
 * Per-product vendor flats. A future vendor lookup only needs to store:
 * ['white' => ['front' => 'https://…', 'back' => 'https://…']].
 */
function sunstreaker_mockup_saved_vendor_flats($product, array $vendor): array {
  $stored = $product->get_meta('_sunstreaker_vendor_flats');
  if (is_string($stored) && $stored !== '') $stored = json_decode($stored, true);
  $stored = is_array($stored) ? $stored : [];
  $stored = apply_filters('sunstreaker_mockup_vendor_flats', $stored, $product, $vendor);
  $result = [];
  foreach ($stored as $color => $views) {
    if (!is_array($views)) continue;
    foreach (['front', 'back'] as $view) {
      $value = $views[$view] ?? '';
      if (is_numeric($value)) $value = wp_get_attachment_url(absint($value));
      $url = esc_url_raw((string) $value, ['https']);
      if ($url !== '') $result[sanitize_title((string) $color)][$view] = $url;
    }
  }
  return $result;
}

function sunstreaker_mockup_layout_matches($product, int $attachment): bool {
  if (!$attachment || !sunstreaker_is_enabled_for_product($product->get_id())) return true;
  $locations = sunstreaker_get_decoration_locations($product->get_id());
  $layout = get_post_meta($attachment, '_sunstreaker_mockup_locations', true);
  if (is_array($layout)) return $locations === $layout;
  if (get_post_meta($attachment, '_sunstreaker_mockup_hash', true)) return $locations === ['front', 'back'];
  // Original catalog images are available as a front fallback.
  return $locations !== ['back'];
}

function sunstreaker_current_mockup_map($product, array $fallback): array {
  if (!sunstreaker_is_enabled_for_product($product->get_id())) return $fallback;
  $layout = implode(',', sunstreaker_get_decoration_locations($product->get_id()));
  $by_layout = (array) $product->get_meta('_sunstreaker_mockups_by_layout');
  return array_replace(array_filter($fallback, static function ($id) use ($product) {
    return sunstreaker_mockup_layout_matches($product, (int) $id);
  }), $by_layout[$layout] ?? []);
}

function sunstreaker_mockup_existing($product, string $attribute): array {
  $existing = [];
  foreach ((array) $product->get_meta('_btx_fyg_color_images') as $key => $id) {
    if (wp_attachment_is_image((int) $id)) $existing[sanitize_title((string) $key)] = (int) $id;
  }
  $featured = $product->get_image_id();
  if ($attribute) {
    foreach ($product->get_children() as $id) {
      $variation = wc_get_product($id);
      if (!$variation) continue;
      $key = sanitize_title((string) ($variation->get_attributes()[$attribute] ?? ''));
      $image = $variation->get_image_id('edit');
      if ($key && $image && $image !== $featured && wp_attachment_is_image($image)) $existing[$key] = $image;
    }
  }
  $existing = sunstreaker_current_mockup_map($product, $existing);
  return array_combine(array_map('sanitize_title', array_keys($existing)), array_values($existing));
}

function sunstreaker_mockup_box($post): void {
  if (!$post || !current_user_can('upload_files') || !current_user_can('edit_post', $post->ID)) return;
  $product = wc_get_product($post->ID);
  if (!$product) return;
  [$attribute, $colors] = sunstreaker_mockup_colors($product);
  if (!$colors) {
    echo '<p>Save the product with a Color attribute to generate mockups.</p>';
    return;
  }
  $existing = sunstreaker_mockup_existing($product, $attribute);
  $identity = sunstreaker_mockup_vendors($product);
  $palette = sunstreaker_mockup_color_data()['swatches'] ?? [];
  $rows = [];
  foreach ($colors as $value => $label) {
    $rows[] = ['value' => (string) $value, 'label' => $label, 'hex' => $palette[strtolower(trim($label))] ?? '',
      'existing' => isset($existing[sanitize_title((string) $value)])];
  }
  $locations = sunstreaker_get_decoration_locations($post->ID);
  $location_labels = array_intersect_key(sunstreaker_decoration_location_labels(), array_flip($locations));
  $config = [
    'locations' => $locations,
    'layoutLabel' => implode(' + ', array_map('ucfirst', array_keys($location_labels))),
    'id' => $post->ID,
    'nonce' => wp_create_nonce('sunstreaker-mockups-'.$post->ID),
    'rows' => $rows,
    'vendors' => $identity,
  ];
  wp_enqueue_script('sunstreaker-vendor-mockups', SUNSTREAKER_URL.'assets/vendor-mockups.js', [], (string) filemtime(SUNSTREAKER_PATH.'assets/vendor-mockups.js'), true);
  wp_add_inline_script('sunstreaker-vendor-mockups', 'window.sunstreakerMockups = '.wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).';', 'before');
  ?>
  <div id="sunstreaker-mockups" class="sunstreaker-mockups">
    <div class="sunstreaker-mockups__heading">
      <div>
        <strong><?php esc_html_e('Vendor blank setup', 'sunstreaker'); ?></strong>
        <span><?php esc_html_e('White placement master · neutral gray color master', 'sunstreaker'); ?></span>
      </div>
      <span class="sunstreaker-mockups__layout"><?php echo esc_html(implode(' + ', array_map('ucfirst', $locations))); ?></span>
    </div>
    <div class="sunstreaker-mockups__controls">
      <label><span><?php esc_html_e('Vendor style', 'sunstreaker'); ?></span><select data-source></select></label>
      <label><span><?php esc_html_e('Preview color', 'sunstreaker'); ?></span><select data-color></select></label>
      <label class="sunstreaker-mockups__hex"><span><?php esc_html_e('Color', 'sunstreaker'); ?></span><input data-hex type="text" size="8" placeholder="#398f88"></label>
    </div>
    <div class="sunstreaker-mockups__actions">
      <button type="button" class="button" data-preview><?php esc_html_e('Build preview', 'sunstreaker'); ?></button>
      <button type="button" class="button button-primary" data-apply disabled><?php esc_html_e('Use this blank', 'sunstreaker'); ?></button>
      <button type="button" class="button" data-batch><?php esc_html_e('Regenerate all blanks', 'sunstreaker'); ?></button>
      <?php if (function_exists('bumblebee_vendor_connection_settings_url') && current_user_can('manage_options') && current_user_can('manage_woocommerce')): ?>
        <a class="sunstreaker-mockups__connections" href="<?php echo esc_url(bumblebee_vendor_connection_settings_url()); ?>"><?php esc_html_e('Vendor connections', 'sunstreaker'); ?></a>
      <?php endif; ?>
    </div>
    <p class="sunstreaker-mockups__status" data-status role="status" aria-live="polite"><?php esc_html_e('Choose a color to inspect the finished blank.', 'sunstreaker'); ?></p>
    <ul class="sunstreaker-mockups__errors" data-errors></ul>
    <div class="sunstreaker-mockups__preview" data-preview-stage>
      <span data-preview-empty><?php esc_html_e('Preview', 'sunstreaker'); ?></span>
      <img data-image hidden alt="<?php esc_attr_e('Finished garment blank preview', 'sunstreaker'); ?>">
    </div>
  </div>
  <?php
}

function sunstreaker_mockup_ajax_product() {
  $id = absint($_POST['product'] ?? 0);
  check_ajax_referer('sunstreaker-mockups-'.$id, 'nonce');
  if (!current_user_can('edit_post', $id) || !current_user_can('upload_files')) wp_send_json_error('Access denied.', 403);
  $product = wc_get_product($id);
  if (!$product || $product->is_type('variation')) wp_send_json_error('Product unavailable.', 404);
  return $product;
}

function sunstreaker_mockup_ss_catalog(string $style, array $connection) {
  $account = $connection['account'] ?? '';
  $secret = $connection['key'] ?? '';
  if (!$account || !$secret) return new WP_Error('credentials', 'Connect S&S Activewear under Vendor Connections.');
  $cache = 'sun_ss_media_'.hash_hmac('sha256', $account.'|'.$style, $secret);
  $rows = get_transient($cache);
  if (is_array($rows)) return $rows;
  $url = add_query_arg(['style' => $style, 'fields' => 'colorName,colorFrontImage,colorBackImage,color1'], 'https://api.ssactivewear.com/v2/products/');
  $response = wp_safe_remote_get($url, ['timeout' => 12, 'redirection' => 0, 'limit_response_size' => 3000000, 'headers' => [
    'Authorization' => 'Basic '.base64_encode($account.':'.$secret), 'Accept' => 'application/json',
  ]]);
  $code = wp_remote_retrieve_response_code($response);
  if (in_array((int) $code, [401, 403], true)) return new WP_Error('credentials', 'S&S rejected the saved account or API key.');
  if ($code !== 200) return new WP_Error('catalog', 'S&S could not return images for this style.');
  $data = json_decode(wp_remote_retrieve_body($response), true);
  $rows = [];
  foreach (is_array($data) ? $data : [] as $row) {
    if (empty($row['colorName']) || empty($row['colorFrontImage'])) continue;
    $resolve = static function ($path) {
      return preg_match('~^/?Images/Color/[A-Za-z0-9_./-]+$~i', (string) $path) ? 'https://www.ssactivewear.com/'.ltrim($path, '/') : '';
    };
    $rows[sanitize_title($row['colorName'])] = [
      'front' => $resolve($row['colorFrontImage']),
      'back' => $resolve($row['colorBackImage'] ?? ''),
      'hex' => sanitize_hex_color($row['color1'] ?? '') ?: '',
    ];
  }
  set_transient($cache, $rows, HOUR_IN_SECONDS);
  return $rows;
}

function sunstreaker_mockup_download(string $url): string {
  if (!$url) return '';
  $response = wp_safe_remote_get($url, ['timeout' => 10, 'redirection' => 2, 'limit_response_size' => 6000000]);
  if (wp_remote_retrieve_response_code($response) !== 200) return '';
  $body = wp_remote_retrieve_body($response);
  $image = @getimagesizefromstring($body);
  if (!$image || !in_array($image['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $image[0] * $image[1] > 20000000) return '';
  return 'data:'.$image['mime'].';base64,'.base64_encode($body);
}

/**
 * Optional external matting provider hook. Disabled by default. Integrators
 * may return a transparent PNG data URL after validating the provider output;
 * an empty string always means "keep the original".
 */
function sunstreaker_mockup_matting(string $image_url, array $context = []): string {
  $result = apply_filters('sunstreaker_mockup_matting', '', $image_url, $context);
  if (!is_string($result) || strpos($result, 'data:image/') !== 0) return '';
  return $result;
}

/** Optional Photoroom adapter. Supply SUNSTREAKER_PHOTOROOM_API_KEY securely. */
function sunstreaker_mockup_photoroom_matting(string $image_url): string {
  if (!defined('SUNSTREAKER_PHOTOROOM_API_KEY') || !SUNSTREAKER_PHOTOROOM_API_KEY) return '';
  $source = wp_safe_remote_get($image_url, ['timeout' => 20, 'limit_response_size' => 30000000]);
  if (wp_remote_retrieve_response_code($source) !== 200) return '';
  $bytes = wp_remote_retrieve_body($source);
  $mime = wp_remote_retrieve_header($source, 'content-type') ?: 'image/jpeg';
  $boundary = '----sunstreaker-'.wp_generate_password(16, false, false);
  $body = '--'.$boundary."\r\n".
    'Content-Disposition: form-data; name="image_file"; filename="source.jpg"' . "\r\n".
    'Content-Type: '.sanitize_mime_type($mime)."\r\n\r\n".$bytes."\r\n".
    '--'.$boundary."--\r\n";
  $response = wp_safe_remote_post('https://sdk.photoroom.com/v1/segment', [
    'timeout' => 60,
    'headers' => [
      'x-api-key' => (string) SUNSTREAKER_PHOTOROOM_API_KEY,
      'Content-Type' => 'multipart/form-data; boundary='.$boundary,
      'Accept' => 'image/png',
    ],
    'body' => $body,
    'limit_response_size' => 30000000,
  ]);
  if (wp_remote_retrieve_response_code($response) !== 200) return '';
  $result = wp_remote_retrieve_body($response);
  $info = @getimagesizefromstring($result);
  if (!$info || ($info['mime'] ?? '') !== 'image/png') return '';
  return 'data:image/png;base64,'.base64_encode($result);
}

function sunstreaker_mockup_download_candidates(array $urls): string {
  foreach (array_unique(array_filter($urls)) as $url) {
    $image = sunstreaker_mockup_download((string) $url);
    if ($image) return $image;
  }
  return '';
}

function sunstreaker_mockup_onestop_candidates(string $style, string $view): array {
  $style = rawurlencode(strtoupper(trim($style)));
  $aliases = ['GD5000B' => 'GD220', 'GD18000B' => 'GD361'];
  $styles = [$style];
  if (isset($aliases[strtoupper($style)])) $styles[] = $aliases[strtoupper($style)];
  // One Stop's library uses several generations of naming: coded color
  // images, view suffixes, and style-level neutral views. Try all known
  // neutral candidates in a deterministic order instead of assuming white.
  $codes = ['90', '95', '93', '94', '97', '98', '99', '11', '12', '13'];
  $views = $view === 'back' ? ['B', 'S2', 'S', 'O'] : ['F', 'O', 'S2', 'S'];
  $urls = [];
  foreach ($styles as $candidate_style) {
    foreach ($codes as $code) foreach ($views as $suffix) {
      $urls[] = 'https://media.onestopinc.com/images/styles/standard/'.$candidate_style.'-'.$code.'-'.$suffix.'.jpg';
      $urls[] = 'https://media.onestopinc.com/images/styles/medium/'.$candidate_style.'-'.$code.'-'.$suffix.'.jpg';
    }
    foreach ($views as $suffix) {
      $urls[] = 'https://media.onestopinc.com/images/styles/standard/'.$candidate_style.'-'.$suffix.'.jpg';
      $urls[] = 'https://media.onestopinc.com/images/styles/medium/'.$candidate_style.'-'.$suffix.'.jpg';
    }
    if ($view === 'front') $urls[] = 'https://media.onestopinc.com/images/styles/large/'.$candidate_style.'.jpg';
  }
  return $urls;
}

/** Verified One Stop color codes for the GD220 (Gildan 5000B) library. */
function sunstreaker_mockup_onestop_exact_code(string $style, string $label): string {
  if (strtoupper(trim($style)) !== 'GD5000B' && strtoupper(trim($style)) !== 'GD220') return '';
  $map = [
    'white' => '90', 'sport-grey' => '95', 'sport-gray' => '95',
    'ash' => '93', 'black' => '36', 'navy' => '32', 'royal' => '51',
    'red' => '40', 'natural' => '83', 'sand' => '45',
  ];
  return $map[sanitize_title($label)] ?? '';
}

/** Prefer product-only vendor media for accessories and other non-garments. */
function sunstreaker_mockup_clean_media(array $rows): array {
  $clean = [];
  foreach ($rows as $key => $row) {
    if (!is_array($row)) continue;
    $haystack = strtolower(implode(' ', array_filter([(string) $key, $row['front'] ?? '', $row['back'] ?? ''])));
    // Vendor naming is not a perfect classifier, but these are strong signals
    // that an image is a lifestyle/model shot rather than a product asset.
    if (preg_match('/model|lifestyle|on-body|onbody|person|face|photo-shoot|wearing/', $haystack)) continue;
    $clean[$key] = $row;
  }
  return $clean ?: $rows;
}

function sunstreaker_mockup_onestop_product_media(string $style, string $color = 'white'): array {
  // One Stop's product pages expose clean catalog images even where the
  // library has no separate front-flat asset. Keep this small map refreshable
  // as vendor URLs change; never guess a URL from a style code alone.
  $pages = [
    'LB711' => 'https://onestopinc.com/apparel/liberty_bags/8881/boston-drawstring-backpack/white/',
  ];
  $url = $pages[strtoupper($style)] ?? '';
  if ($url && strtolower($color) !== 'white') $url = preg_replace('~/white/?$~', '/'.sanitize_title($color).'/', $url);
  if (!$url) return [];
  $response = wp_safe_remote_get($url, ['timeout' => 12, 'redirection' => 3, 'limit_response_size' => 4000000]);
  if (wp_remote_retrieve_response_code($response) !== 200) return [];
  $html = wp_remote_retrieve_body($response);
  $found = [];
  if (preg_match_all('/<meta[^>]+(?:property|name)=["\']og:image["\'][^>]+content=["\']([^"\']+)/i', $html, $matches)) $found = array_merge($found, $matches[1]);
  if (preg_match_all('/(?:src|data-src)=["\'](https?:\/\/[^"\']+\.(?:jpg|jpeg|png|webp)(?:\?[^"\']*)?)["\']/i', $html, $matches)) $found = array_merge($found, $matches[1]);
  foreach ($found as $candidate) {
    $candidate = esc_url_raw(html_entity_decode($candidate), ['https']);
    if (!$candidate || preg_match('/model|lifestyle|on-body|onbody|person|face|wearing/i', $candidate)) continue;
    return ['front' => $candidate, 'source_page' => $url, 'source_color' => sanitize_title($color)];
  }
  return [];
}

add_action('wp_ajax_sunstreaker_mockup_source', function () {
  $product = sunstreaker_mockup_ajax_product();
  [, $colors] = sunstreaker_mockup_colors($product);
  $key = sanitize_text_field(wp_unslash($_POST['color'] ?? ''));
  $vendor = sunstreaker_mockup_vendors($product)[absint($_POST['source'] ?? 0)] ?? [];
  if (!isset($colors[$key]) || !$vendor) wp_send_json_error('Select a saved vendor and color, or upload the required garment flats.');
  $locations = sunstreaker_get_decoration_locations($product->get_id());
  $requested = array_intersect($locations, explode(',', sanitize_text_field(wp_unslash($_POST['views'] ?? ''))));
  $color = sanitize_title($colors[$key]);
  $use_white_template = !empty($_POST['white_template']);
  $source_color = $use_white_template ? 'white' : $color;
  $style = $vendor['style'];
  $connection = function_exists('bumblebee_get_vendor_connection')
    ? bumblebee_get_vendor_connection($vendor['vendor'])
    : ['type' => in_array(sanitize_title($vendor['vendor']), ['one-stop', 'onestop', 'one-stop-inc', 'onestopinc'], true) ? 'one-stop' : 'manual'];
  $sources = [];
  $saved_sources = sunstreaker_mockup_saved_vendor_flats($product, $vendor);
  $saved_sources = sunstreaker_mockup_clean_media($saved_sources);
  if (!empty($saved_sources[$source_color])) {
    $sources = $saved_sources[$source_color];
    if ($use_white_template && in_array('back', $requested, true) && empty($sources['back']) && !empty($sources['front'])) {
      $sources['back_from_front'] = true;
    }
    // A vendor may publish the rear flat only in another solid color. Reuse
    // that genuine garment construction rather than inventing a rear view.
    if (in_array('back', $requested, true) && empty($sources['back'])) {
      foreach ($saved_sources as $alternate) {
        if (!empty($alternate['back'])) {
          $sources['back'] = $alternate['back'];
          $sources['back_source_color'] = true;
          break;
        }
      }
    }
  } elseif ($connection['type'] === 'ss-activewear') {
    $rows = sunstreaker_mockup_ss_catalog($style, $connection);
    if (is_wp_error($rows)) wp_send_json_error($rows->get_error_message());
    $rows = sunstreaker_mockup_clean_media($rows);
    $sources = $rows[$source_color] ?? [];
    // Accessories often have no white blank. Use the cleanest available
    // product-only color as the geometry source instead of failing outright.
    if (empty($sources['front'])) {
      foreach ($rows as $alternate) {
        if (!empty($alternate['front'])) { $sources = array_merge($alternate, ['source_color_fallback' => true]); break; }
      }
    }
    if (in_array('back', $requested, true) && empty($sources['back'])) {
      foreach ($rows as $alternate) {
        if (!empty($alternate['back'])) { $sources['back'] = $alternate['back']; $sources['back_source_color'] = true; break; }
      }
    }
  } elseif ($connection['type'] === 'one-stop' && strtoupper($style) === 'GD210') {
    $codes = sunstreaker_mockup_color_data()['oneStopFrontCodes']['GD210'] ?? [];
    $source_label = $use_white_template ? 'white' : strtolower(trim($colors[$key]));
    $code = $codes[$source_label] ?? '';
    if ($code !== '') {
      $sources['front'] = 'https://media.onestopinc.com/images/styles/standard/GD210-'.$code.'-O.jpg';
    }
    // One Stop's GD210 back image is modeled. Keep the approved isolated white
    // geometry by deriving the rear neckline from the verified white flat.
    if ($use_white_template && in_array('back', $requested, true)) {
      $sources['back_from_front'] = true;
    }
  } elseif ($connection['type'] === 'one-stop') {
    $sources = sunstreaker_mockup_onestop_product_media($style, (string) ($colors[$key] ?? 'white'));
    if (!$sources) $sources = ['vendor_candidates' => []];
    $exact_code = sunstreaker_mockup_onestop_exact_code($style, (string) ($colors[$key] ?? ''));
    if ($exact_code !== '') {
      $library_style = strtoupper(trim($style)) === 'GD5000B' ? 'GD220' : strtoupper(trim($style));
      $sources['front'] = 'https://media.onestopinc.com/images/styles/standard/'.$library_style.'-'.$exact_code.'-O.jpg';
      if (in_array('back', $requested, true)) {
        $sources['back'] = 'https://media.onestopinc.com/images/styles/standard/'.$library_style.'-'.$exact_code.'-B.jpg';
      }
      $sources['source_color'] = sanitize_title((string) ($colors[$key] ?? ''));
      $sources['exact_color_source'] = true;
      unset($sources['vendor_candidates']);
    }
    if (empty($sources['exact_color_source'])) {
      foreach ($requested as $view) $sources['vendor_candidates'][$view] = sunstreaker_mockup_onestop_candidates($style, $view);
    }
  }
  // Standard products often already have a clean local catalog photo even
  // when the vendor's image library is unavailable or has no flat view.
  if (empty($sources['front']) && empty(array_filter($sources['vendor_candidates'] ?? []))) {
    $catalog_image = get_the_post_thumbnail_url($product->get_id(), 'full');
    if ($catalog_image) $sources = ['front' => esc_url_raw($catalog_image), 'catalog_fallback' => true];
  }
  $result = [
    'hex' => $sources['hex'] ?? '',
    'template' => $use_white_template ? 'white' : $color,
    'source_color' => sanitize_title((string) ($sources['source_color'] ?? ($use_white_template ? '' : $color))),
    'exact_color_source' => !$use_white_template && !empty($sources['front']) && empty($sources['catalog_fallback']) && (!empty($sources['exact_color_source']) || empty($sources['vendor_candidates'])),
    'back_from_front' => !empty($sources['back_from_front']),
    'catalog_fallback' => !empty($sources['catalog_fallback']),
  ];
  foreach ($requested as $location) {
    $candidate = (string) ($sources[$location] ?? '');
    $result[$location] = (strpos($candidate, 'data:image/') === 0) ? $candidate : sunstreaker_mockup_download($candidate);
    if (!$result[$location] && !empty($sources['vendor_candidates'][$location])) {
      $result[$location] = sunstreaker_mockup_download_candidates($sources['vendor_candidates'][$location]);
    }
    if ($location === 'front' && strtoupper($style) === 'GD210' && $source_color === 'white' && $connection['type'] === 'one-stop') {
      $result['front'] = 'data:image/webp;base64,'.base64_encode(file_get_contents(SUNSTREAKER_PATH.'assets/gd210-white-front.webp'));
    }
  }
  // Candidates can be syntactically valid URLs yet unavailable or unsuitable.
  // Retry with the product's existing local catalog image after that check.
  if (in_array('front', $requested, true) && empty($result['front']) && empty($result['back_from_front'])) {
    $catalog_image = get_the_post_thumbnail_url($product->get_id(), 'full');
    if ($catalog_image) {
      $result['front'] = sunstreaker_mockup_download($catalog_image);
      $result['catalog_fallback'] = !empty($result['front']);
    }
  }
  if ($result['back_from_front'] && empty($result['front'])) {
    $result['front'] = sunstreaker_mockup_download($sources['front'] ?? '');
    if (strtoupper($style) === 'GD210' && $connection['type'] === 'one-stop') {
      $result['front'] = 'data:image/webp;base64,'.base64_encode(file_get_contents(SUNSTREAKER_PATH.'assets/gd210-white-front.webp'));
    }
  }
  if (empty($result['exact_color_source']) && !empty($sources['front']) && strpos((string) $sources['front'], 'http') === 0) {
    $matted = sunstreaker_mockup_photoroom_matting((string) $sources['front']);
    if ($matted !== '') {
      $result['front'] = $matted;
      $result['matting_source'] = 'photoroom';
    }
  }
  wp_send_json_success($result);
});

add_action('wp_ajax_sunstreaker_mockup_apply', function () {
  $product = sunstreaker_mockup_ajax_product();
  [$attribute, $colors] = sunstreaker_mockup_colors($product);
  $color = sanitize_text_field(wp_unslash($_POST['color'] ?? ''));
  if (!isset($colors[$color])) wp_send_json_error('That color is unavailable.', 400);
  $key = sanitize_title($color);
  $file = $_FILES['mockup'] ?? [];
  $tmp = $file['tmp_name'] ?? '';
  $size = $tmp && is_uploaded_file($tmp) ? @getimagesize($tmp) : false;
  if (!$size || $size[0] !== 1200 || $size[1] !== 1200 || !in_array($size['mime'], ['image/webp', 'image/png'], true) || $file['size'] > 5000000) {
    wp_send_json_error('The mockup must be a 1200 × 1200 WebP or PNG under 5 MB.', 400);
  }
  $product_id = $product->get_id();
  if (sanitize_text_field(wp_unslash($_POST['layout'] ?? '')) !== implode(',', sunstreaker_get_decoration_locations($product_id))) {
    wp_send_json_error('The decoration locations changed. Reload this editor and generate a new preview.', 409);
  }
  $lock = 'sunstreaker_mockup_lock_'.$product_id;
  if (!add_option($lock, time(), '', false)) {
    if ((int) get_option($lock) > time() - 180 || !delete_option($lock) || !add_option($lock, time(), '', false)) {
      wp_send_json_error('Another mockup is being saved. Try again shortly.', 409);
    }
  }
  try {
    $product = wc_get_product($product_id);
    $existing = sunstreaker_mockup_existing($product, $attribute);
    $result = sunstreaker_mockup_save($product, $color, $file, $existing[$key] ?? 0, isset($_POST['fill_only']));
  } finally {
    delete_option($lock);
  }
  if (is_wp_error($result)) wp_send_json_error($result->get_error_message());
  wp_send_json_success($result);
});

function sunstreaker_mockup_save($product, string $color, array $file, int $existing, bool $fill_only) {
  if ($fill_only && $existing) return ['skipped' => true];
  $product_id = $product->get_id();
  $key = sanitize_title($color);
  $detected = @getimagesize($file['tmp_name']);
  $hash = hash_file('sha256', $file['tmp_name']);
  $matches = get_posts([
    'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => $product_id, 'numberposts' => 1,
    'fields' => 'ids', 'meta_key' => '_sunstreaker_mockup_hash', 'meta_value' => $hash,
  ]);
  $attachment = (int) ($matches[0] ?? 0);
  if (!$attachment) {
    require_once ABSPATH.'wp-admin/includes/file.php';
    require_once ABSPATH.'wp-admin/includes/media.php';
    require_once ABSPATH.'wp-admin/includes/image.php';
    $file['name'] = 'sunstreaker-'.$product_id.'-'.$key.'.'.(($detected['mime'] ?? '') === 'image/webp' ? 'webp' : 'png');
    $attachment = media_handle_sideload($file, $product_id, $product->get_name().' – '.$color);
    if (is_wp_error($attachment)) return $attachment;
    update_post_meta($attachment, '_sunstreaker_mockup_hash', $hash);
    update_post_meta($attachment, '_wp_attachment_image_alt', $product->get_name().' – '.$color.' '.implode(' and ', sunstreaker_get_decoration_locations($product_id)));
  }
  $locations = sunstreaker_get_decoration_locations($product_id);
  update_post_meta($attachment, '_sunstreaker_mockup_locations', $locations);
  update_post_meta($attachment, '_sunstreaker_mockup_pipeline', 'white-placement-gray-tone-v2');
  $layouts = (array) $product->get_meta('_sunstreaker_mockups_by_layout');
  $layouts[implode(',', $locations)][$color] = $attachment;
  $product->update_meta_data('_sunstreaker_mockups_by_layout', $layouts);
  $product->update_meta_data('_sunstreaker_mockup_pipeline', 'white-placement-gray-tone-v2');
  $product->save_meta_data();
  // Regeneration is replacement, not accumulation. Only remove an older
  // attachment that this product and Sunstreaker created; never touch a
  // vendor image or an attachment shared with another product.
  $still_used = false;
  foreach ($layouts as $layout_map) {
    if (in_array($existing, array_map('absint', (array) $layout_map), true)) { $still_used = true; break; }
  }
  if ($existing && !$still_used && $existing !== $attachment && (int) wp_get_post_parent_id($existing) === $product_id && get_post_meta($existing, '_sunstreaker_mockup_pipeline', true)) {
    wp_delete_attachment($existing, true);
  }
  wc_delete_product_transients($product_id);
  clean_post_cache($product_id);
  return ['id' => $attachment, 'url' => wp_get_attachment_url($attachment)];
}

// Redirect before WordPress checks access to the retired admin page.
add_action('admin_menu', function () {
  if (($GLOBALS['pagenow'] ?? '') !== 'admin.php' || ($_GET['page'] ?? '') !== 'sunstreaker-vendors') return;
  if (!function_exists('bumblebee_vendor_connection_settings_url') ||
      !current_user_can('manage_options') || !current_user_can('manage_woocommerce')) return;
  wp_safe_redirect(bumblebee_vendor_connection_settings_url());
  exit;
});

add_action('wp_enqueue_scripts', function () {
  if (!function_exists('is_product') || !is_product()) return;
  $product = wc_get_product(get_queried_object_id());
  if (!$product || !$product->is_type('variable') || !sunstreaker_is_enabled_for_product($product->get_id())) return;
  if (function_exists('btx_fyg_enabled_for_product') && btx_fyg_enabled_for_product($product)) return;
  [$attribute, $colors] = sunstreaker_mockup_colors($product);
  $ids = $product->get_meta('_sunstreaker_variation_mockups');
  $ids = sunstreaker_current_mockup_map($product, is_array($ids) ? $ids : []);
  if (!$attribute || !$colors || !$ids) return;
  $images = [];
  foreach ($ids as $key => $id) {
    if (wp_attachment_is_image((int) $id)) $images[sanitize_title((string) $key)] = ['image' => wc_get_product_attachment_props($id), 'image_id' => (int) $id];
  }
  if (!$images) return;
  $path = 'assets/vendor-mockup-gallery.js';
  wp_enqueue_script('sunstreaker-mockup-gallery', SUNSTREAKER_URL.$path, ['wc-add-to-cart-variation'], (string) filemtime(SUNSTREAKER_PATH.$path), true);
  wp_add_inline_script('sunstreaker-mockup-gallery', 'window.sunstreakerMockupGallery = '.wp_json_encode([
    'attribute' => 'attribute_'.$attribute, 'images' => $images, 'values' => array_combine(array_keys($colors), array_map('sanitize_title', array_keys($colors))),
  ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).';', 'before');
}, 30);

/** Show a compatible main image when the saved featured image belongs to another layout. */
add_filter('woocommerce_single_product_image_thumbnail_html', function ($html, $attachment) {
  global $product;
  if (!$product instanceof WC_Product || !is_product() || !$attachment || sunstreaker_mockup_layout_matches($product, (int) $attachment)) return $html;
  if ((int) $attachment !== (int) $product->get_image_id()) return '';
  [$attribute] = sunstreaker_mockup_colors($product);
  $images = sunstreaker_mockup_existing($product, $attribute);
  if ($images) return wc_get_gallery_image_html((int) reset($images), true);
  $image = wc_placeholder_img_src('woocommerce_single');
  return '<div class="woocommerce-product-gallery__image"><img class="wp-post-image" src="'.esc_url($image).'" alt="'.esc_attr__('Garment photo unavailable', 'sunstreaker').'" /></div>';
}, 20, 2);

add_filter('woocommerce_available_variation', function ($data, $product, $variation) {
  if (!sunstreaker_is_enabled_for_product($product->get_id())) return $data;
  [$attribute] = sunstreaker_mockup_colors($product);
  if (!$attribute) return $data;
  $color = sanitize_title((string) ($variation->get_attributes()[$attribute] ?? ''));
  $fallback = $product->get_meta('_sunstreaker_variation_mockups');
  $images = sunstreaker_current_mockup_map($product, is_array($fallback) ? $fallback : []);
  $ids = array_combine(array_map('sanitize_title', array_keys($images)), array_values($images));
  $id = (int) ($ids[$color] ?? $data['image_id'] ?? 0);
  if ($id && !sunstreaker_mockup_layout_matches($product, $id)) $id = 0;
  $data['image_id'] = $id;
  $data['image'] = wc_get_product_attachment_props($id);
  return $data;
}, 20, 3);

/** Preserve the purchased garment image and decoration when fulfillment reads the line. */
add_action('woocommerce_checkout_create_order_line_item', function ($item, $cart_key, $values) {
  if (empty($values['btx_fyg_configuration'])) return;
  $image_id = absint($values['btx_fyg_image_id'] ?? 0);
  if ($image_id && !$item->get_meta('Variation Image URL', true)) {
    $url = wp_get_attachment_url($image_id);
    if ($url) $item->add_meta_data('Variation Image URL', esc_url_raw($url), true);
  }

  $methods = array_filter(array_column($values['sunstreaker']['decoration_routes'] ?? [], 'method'));
  $method = $methods ? implode(' + ', array_unique($methods)) : (string) ($values['btx_fyg_pricing']['method'] ?? '');
  if ($method !== '' && !$item->get_meta('Decor Method', true)) {
    $item->add_meta_data('Decor Method', sanitize_text_field($method), true);
  }
}, 30, 3);

/** On the hub itself the paid WooCommerce order is already Rumble's source order. */
function sunstreaker_receive_paid_catalog_order_in_rumble($order_id): void {
  if (!function_exists('rumble_wc_bridge_sync_order') || !function_exists('wc_get_order')) return;
  $order = wc_get_order($order_id);
  if (!$order || !$order->is_paid() || !$order->get_date_paid() || $order->get_meta('_rumble_intake_state') === 'created') return;
  if (!in_array($order->get_created_via(), ['checkout', 'store-api'], true)) return;
  foreach ($order->get_items('line_item') as $item) {
    if (!$item->get_meta('_btx_fyg_configuration')) continue;
    rumble_wc_bridge_sync_order($order);
    return;
  }
}
add_action('woocommerce_payment_complete', 'sunstreaker_receive_paid_catalog_order_in_rumble', 25);
add_action('woocommerce_order_status_processing', 'sunstreaker_receive_paid_catalog_order_in_rumble', 25);
add_action('woocommerce_order_status_completed', 'sunstreaker_receive_paid_catalog_order_in_rumble', 25);
