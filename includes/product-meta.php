<?php
if (!defined('ABSPATH')) exit;

/**
 * Per-product settings:
 * - _sunstreaker_enabled: yes|no
 * - _sunstreaker_use_name_number: yes|no
 * - _sunstreaker_addon_price: decimal string (e.g., 5.00)
 * - _sunstreaker_ink_color: plain text (e.g., White)
 * - _sunstreaker_font_choice: selected font option key
 * - _sunstreaker_use_logos: yes|no
 * - _sunstreaker_logo_locations: JSON map of per-location logo settings
 * - _sunstreaker_logo_price: legacy aggregate decimal string (e.g., 14.00)
 * - _sunstreaker_logo_ids: legacy aggregate comma-separated attachment IDs
 * - _sunstreaker_use_right_chest_text: yes|no
 * - _sunstreaker_right_chest_price: decimal string (e.g., 10.00)
 * - _sunstreaker_use_front_back: yes|no
 * - _sunstreaker_front_back_price: decimal string (e.g., 0.00)
 * - _sunstreaker_name_number_production: production method label
 * - _sunstreaker_logos_production: legacy aggregate production method label
 * - _sunstreaker_right_chest_production: production method label
 * - _sunstreaker_front_back_production: production method label
 * - _sunstreaker_right_chest_font_choice: selected font option key
 * - _sunstreaker_name_boundary: JSON boundary ratios for the name preview box
 * - _sunstreaker_number_boundary: JSON boundary ratios for the number preview box
 * - _sunstreaker_logo_boundary: JSON boundary ratios for the logo preview box
 * - _sunstreaker_right_chest_boundary: JSON boundary ratios for the right-chest preview box
 * - _sunstreaker_front_boundary: JSON boundary ratios for the front-art preview box
 * - _sunstreaker_back_boundary: JSON boundary ratios for the back-art preview box
 */

function sunstreaker_get_settings_product_id($product_id): int {
  $product_id = (int) $product_id;
  if ($product_id <= 0 || !function_exists('wc_get_product')) return max(0, $product_id);

  $product = wc_get_product($product_id);
  if ($product && is_a($product, 'WC_Product_Variation')) {
    $parent_id = (int) $product->get_parent_id();
    if ($parent_id > 0) return $parent_id;
  }

  return $product_id;
}

function sunstreaker_is_enabled_for_product($product_id): bool {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $val = get_post_meta($product_id, '_sunstreaker_enabled', true);
  if ($val === 'yes') return true;

  // Find Your Gear embroidery products require Sunstreaker's art intake even
  // when an older catalogue record predates the per-product enabled checkbox.
  $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
  $is_fyg = $product && function_exists('btx_fyg_enabled_for_product')
    ? btx_fyg_enabled_for_product($product)
    : get_post_meta($product_id, '_btx_find_your_gear', true) === 'yes';
  $allowed = function_exists('sunstreaker_allowed_decorations')
    ? sunstreaker_allowed_decorations((int) $product_id)
    : [];
  return $is_fyg && in_array('embroidery', $allowed, true);
}

function sunstreaker_uses_name_number($product_id): bool {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $val = get_post_meta($product_id, '_sunstreaker_use_name_number', true);
  return ($val === 'yes');
}

function sunstreaker_get_addon_price($product_id): float {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $raw = get_post_meta($product_id, '_sunstreaker_addon_price', true);
  if ($raw === '' || $raw === null) return 5.00;
  $raw = is_string($raw) ? $raw : (string)$raw;
  $raw = preg_replace('/[^0-9.]/', '', $raw);
  if ($raw === '') return 5.00;
  return max(0.0, (float)$raw);
}

function sunstreaker_get_ink_color($product_id): string {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $raw = get_post_meta($product_id, '_sunstreaker_ink_color', true);
  $raw = is_string($raw) ? trim($raw) : '';
  $raw = sanitize_text_field($raw);
  if ($raw === '') return 'White';
  return $raw;
}

function sunstreaker_uses_logos($product_id): bool {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $val = get_post_meta($product_id, '_sunstreaker_use_logos', true);
  return ($val === 'yes');
}

function sunstreaker_logo_print_locations(): array {
  return [
    'front' => ['label' => 'Front'],
    'back' => ['label' => 'Back'],
    'left_chest' => ['label' => 'Left Chest'],
    'right_chest' => ['label' => 'Right Chest'],
    'left_sleeve' => ['label' => 'Left S.'],
    'right_sleeve' => ['label' => 'Right S.'],
  ];
}

function sunstreaker_get_logo_location_label(string $location_key): string {
  $locations = sunstreaker_logo_print_locations();
  if (!empty($locations[$location_key]['label'])) {
    return (string) $locations[$location_key]['label'];
  }

  return ucwords(str_replace('_', ' ', sanitize_key($location_key)));
}

function sunstreaker_default_logo_location_settings(string $location_key = ''): array {
  $defaults = [
    'enabled' => 'no',
    'price' => '14.00',
    'production' => 'Embroidery',
    'logo_ids' => [],
    'default_logo_id' => '',
  ];

  if ($location_key === '' || !isset(sunstreaker_logo_print_locations()[$location_key])) {
    return $defaults;
  }

  return $defaults;
}

function sunstreaker_no_design_logo_token(): string {
  return '__none__';
}

function sunstreaker_is_no_design_logo_token($value): bool {
  return is_string($value) && trim($value) === sunstreaker_no_design_logo_token();
}

function sunstreaker_no_design_logo_choice(): array {
  return [
    'id' => sunstreaker_no_design_logo_token(),
    'title' => __('No Design', 'sunstreaker'),
    'filename' => '',
    'preview_url' => '',
    'thumb_url' => '',
    'alt' => '',
    'is_no_design' => true,
  ];
}

function sunstreaker_sanitize_logo_location_settings_entry($raw, string $location_key): array {
  $defaults = sunstreaker_default_logo_location_settings($location_key);
  if (!is_array($raw)) $raw = [];

  $enabled = !empty($raw['enabled']) && (string) $raw['enabled'] === 'yes' ? 'yes' : 'no';
  $price = isset($raw['price']) ? (string) $raw['price'] : $defaults['price'];
  $price = preg_replace('/[^0-9.]/', '', $price);
  if ($price === '') $price = (string) $defaults['price'];
  $price = number_format(max(0.0, (float) $price), 2, '.', '');

  $production = sunstreaker_sanitize_production_method(
    $raw['production'] ?? '',
    (string) $defaults['production']
  );
  $logo_ids = sunstreaker_sanitize_logo_tokens($raw['logo_ids'] ?? []);
  $default_logo_id = sunstreaker_sanitize_default_logo_token($raw['default_logo_id'] ?? '', $logo_ids);

  return [
    'enabled' => $enabled,
    'price' => $price,
    'production' => $production,
    'logo_ids' => $logo_ids,
    'default_logo_id' => $default_logo_id,
  ];
}

function sunstreaker_get_logo_location_settings($product_id): array {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $locations = sunstreaker_logo_print_locations();
  $settings = [];
  $raw = $product_id > 0 ? get_post_meta($product_id, '_sunstreaker_logo_locations', true) : '';

  if (is_string($raw) && $raw !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) $raw = $decoded;
  }

  if (is_array($raw) && !empty($raw)) {
    foreach ($locations as $location_key => $location) {
      $settings[$location_key] = sunstreaker_sanitize_logo_location_settings_entry($raw[$location_key] ?? [], $location_key);
    }
    return $settings;
  }

  foreach ($locations as $location_key => $location) {
    $settings[$location_key] = sunstreaker_default_logo_location_settings($location_key);
  }

  if ($product_id > 0 && sunstreaker_uses_logos($product_id)) {
    $legacy_logo_ids = sunstreaker_sanitize_logo_ids(get_post_meta($product_id, '_sunstreaker_logo_ids', true));
    $legacy_price = get_post_meta($product_id, '_sunstreaker_logo_price', true);
    $legacy_production = get_post_meta($product_id, '_sunstreaker_logos_production', true);

    if (!empty($legacy_logo_ids)) {
      $settings['left_chest'] = sunstreaker_sanitize_logo_location_settings_entry([
        'enabled' => 'yes',
        'price' => $legacy_price,
        'production' => $legacy_production,
        'logo_ids' => $legacy_logo_ids,
      ], 'left_chest');
    }
  }

  return $settings;
}

function sunstreaker_get_enabled_logo_location_settings($product_id): array {
  $enabled = [];
  foreach (sunstreaker_get_logo_location_settings($product_id) as $location_key => $location_settings) {
    if (($location_settings['enabled'] ?? 'no') !== 'yes') continue;
    $enabled[$location_key] = $location_settings;
  }
  return $enabled;
}

function sunstreaker_get_logo_price($product_id): float {
  foreach (sunstreaker_get_enabled_logo_location_settings($product_id) as $location_settings) {
    $raw = isset($location_settings['price']) ? (string) $location_settings['price'] : '';
    $raw = preg_replace('/[^0-9.]/', '', $raw);
    if ($raw === '') continue;
    return max(0.0, (float) $raw);
  }

  $product_id = sunstreaker_get_settings_product_id($product_id);
  $raw = get_post_meta($product_id, '_sunstreaker_logo_price', true);
  if ($raw === '' || $raw === null) return 14.00;
  $raw = is_string($raw) ? $raw : (string) $raw;
  $raw = preg_replace('/[^0-9.]/', '', $raw);
  if ($raw === '') return 14.00;
  return max(0.0, (float) $raw);
}

function sunstreaker_uses_right_chest_text($product_id): bool {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $val = get_post_meta($product_id, '_sunstreaker_use_right_chest_text', true);
  return ($val === 'yes');
}

function sunstreaker_get_right_chest_price($product_id): float {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $raw = get_post_meta($product_id, '_sunstreaker_right_chest_price', true);
  if ($raw === '' || $raw === null) return 10.00;
  $raw = is_string($raw) ? $raw : (string) $raw;
  $raw = preg_replace('/[^0-9.]/', '', $raw);
  if ($raw === '') return 10.00;
  return max(0.0, (float) $raw);
}

function sunstreaker_decoration_location_labels(): array {
  return ['front' => __('Front Graphic', 'sunstreaker'), 'back' => __('Back Graphic', 'sunstreaker')];
}

function sunstreaker_get_decoration_locations($product_id): array {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $stored = get_post_meta($product_id, '_sunstreaker_decoration_locations', true);
  $supported = array_keys(sunstreaker_decoration_location_labels());
  if (is_array($stored)) {
    $locations = array_values(array_intersect($supported, $stored));
    if ($locations) return $locations;
  }
  if (get_post_meta($product_id, '_sunstreaker_use_front_back', true) === 'yes') return $supported;
  $allowed = function_exists('sunstreaker_allowed_decorations') ? sunstreaker_allowed_decorations((int) $product_id) : [];
  return $allowed === ['embroidery'] ? $supported : ['front'];
}

function sunstreaker_uses_front_back($product_id): bool {
  return sunstreaker_is_enabled_for_product($product_id) && !empty(sunstreaker_get_decoration_locations($product_id));
}

function sunstreaker_get_front_back_price($product_id): float {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $raw = get_post_meta($product_id, '_sunstreaker_front_back_price', true);
  if ($raw === '' || $raw === null) return 0.00;
  $raw = is_string($raw) ? $raw : (string) $raw;
  $raw = preg_replace('/[^0-9.]/', '', $raw);
  if ($raw === '') return 0.00;
  return max(0.0, (float) $raw);
}

function sunstreaker_get_front_back_display_addon($product): float {
  $product_id = 0;

  if (is_numeric($product)) {
    $product_id = (int) $product;
  } elseif (is_object($product) && method_exists($product, 'get_id')) {
    $product_id = (int) $product->get_id();
  }

  if ($product_id <= 0) return 0.0;
  if (!sunstreaker_is_enabled_for_product($product_id) || !sunstreaker_uses_front_back($product_id)) return 0.0;

  return sunstreaker_get_front_back_price($product_id);
}

function sunstreaker_format_front_back_adjusted_price_html(WC_Product $product, float $addon): string {
  $addon = max(0.0, $addon);
  if ($addon <= 0) return $product->get_price_html();

  if ($product->is_type('variable')) {
    $min_price = (float) $product->get_variation_price('min', true);
    $max_price = (float) $product->get_variation_price('max', true);

    if ($min_price !== $max_price) {
      return wc_price($min_price + $addon).' - '.wc_price($max_price + $addon);
    }

    $min_regular = (float) $product->get_variation_regular_price('min', true);
    if ($min_regular > $min_price) {
      return wc_format_sale_price($min_regular + $addon, $min_price + $addon);
    }

    return wc_price($min_price + $addon);
  }

  $price = (float) wc_get_price_to_display($product);
  $regular_price_raw = $product->get_regular_price();
  $regular_price = $regular_price_raw !== '' ? (float) wc_get_price_to_display($product, ['price' => (float) $regular_price_raw]) : $price;

  if ($regular_price > $price) {
    return wc_format_sale_price($regular_price + $addon, $price + $addon);
  }

  return wc_price($price + $addon);
}

function sunstreaker_scrub_attribute_definitions(): array {
  return [
    'fabric' => [
      'label' => 'Fabric',
      'aliases' => ['fabric'],
      'input_name' => 'sunstreaker_scrub_fabric',
      'meta_key' => '_sunstreaker_scrub_fabric',
    ],
    'wear_style' => [
      'label' => 'Wear Style',
      'aliases' => ['wear-style', 'wearstyle'],
      'input_name' => 'sunstreaker_scrub_wear_style',
      'meta_key' => '_sunstreaker_scrub_wear_style',
    ],
    'pants_style' => [
      'label' => 'Pants Style',
      'aliases' => ['pants-style', 'pantsstyle'],
      'input_name' => 'sunstreaker_scrub_pants_style',
      'meta_key' => '_sunstreaker_scrub_pants_style',
    ],
    'fit' => [
      'label' => 'Fit',
      'aliases' => ['fit'],
      'input_name' => 'sunstreaker_scrub_fit',
      'meta_key' => '_sunstreaker_scrub_fit',
    ],
  ];
}

add_filter('woocommerce_get_price_html', function($price_html, $product) {
  if (!$product || !is_a($product, 'WC_Product')) return $price_html;

  $addon = sunstreaker_get_front_back_display_addon($product);
  if ($addon <= 0) return $price_html;

  return sunstreaker_format_front_back_adjusted_price_html($product, $addon);
}, 20, 2);

add_filter('woocommerce_available_variation', function($data, $product, $variation) {
  if (!$variation || !is_a($variation, 'WC_Product_Variation')) return $data;

  $addon = sunstreaker_get_front_back_display_addon($variation);
  if ($addon <= 0) return $data;

  $display_price = isset($data['display_price']) ? (float) $data['display_price'] : (float) wc_get_price_to_display($variation);
  $display_regular_price = isset($data['display_regular_price']) ? (float) $data['display_regular_price'] : (float) wc_get_price_to_display($variation, ['price' => (float) $variation->get_regular_price()]);

  $data['display_price'] = $display_price + $addon;
  $data['display_regular_price'] = $display_regular_price + $addon;

  if ($data['display_regular_price'] > $data['display_price']) {
    $data['price_html'] = '<span class="price">'.wc_format_sale_price($data['display_regular_price'], $data['display_price']).'</span>';
  } else {
    $data['price_html'] = '<span class="price">'.wc_price($data['display_price']).'</span>';
  }

  return $data;
}, 20, 3);

function sunstreaker_scrub_attribute_field_label(string $field_key): string {
  $definitions = sunstreaker_scrub_attribute_definitions();
  if (!empty($definitions[$field_key]['label'])) {
    return (string) $definitions[$field_key]['label'];
  }

  return ucwords(str_replace('_', ' ', sanitize_key($field_key)));
}

function sunstreaker_scrub_attribute_input_name(string $field_key): string {
  $definitions = sunstreaker_scrub_attribute_definitions();
  if (!empty($definitions[$field_key]['input_name'])) {
    return (string) $definitions[$field_key]['input_name'];
  }

  return 'sunstreaker_scrub_'.sanitize_key($field_key);
}

function sunstreaker_scrub_attribute_meta_key(string $field_key): string {
  $definitions = sunstreaker_scrub_attribute_definitions();
  if (!empty($definitions[$field_key]['meta_key'])) {
    return (string) $definitions[$field_key]['meta_key'];
  }

  return '_sunstreaker_scrub_'.sanitize_key($field_key);
}

function sunstreaker_scrub_attribute_candidates($attribute, $product): array {
  $candidates = [];
  $names = [];
  $expanded_names = [];

  if (is_object($attribute) && method_exists($attribute, 'get_name')) {
    $names[] = (string) $attribute->get_name();
  } elseif (is_array($attribute) && isset($attribute['name'])) {
    $names[] = (string) $attribute['name'];
  }

  foreach ($names as $name) {
    $name = trim($name);
    if ($name === '') continue;
    $expanded_names[] = $name;
    $expanded_names[] = strpos($name, 'pa_') === 0 ? substr($name, 3) : $name;
    if (function_exists('wc_attribute_label')) {
      $label = (string) wc_attribute_label($name, $product);
      if ($label !== '') $expanded_names[] = $label;
    }
  }

  foreach ($expanded_names as $name) {
    $name = trim((string) $name);
    if ($name === '') continue;

    $slug = sanitize_title($name);
    if ($slug !== '') {
      $candidates[$slug] = $slug;
      $collapsed = str_replace('-', '', $slug);
      if ($collapsed !== '') $candidates[$collapsed] = $collapsed;
    }
  }

  return array_values($candidates);
}

function sunstreaker_scrub_attribute_option_labels(int $product_id, $attribute): array {
  $options = [];

  if (is_object($attribute) && method_exists($attribute, 'is_taxonomy') && $attribute->is_taxonomy()) {
    $taxonomy = method_exists($attribute, 'get_name') ? (string) $attribute->get_name() : '';
    $raw_options = method_exists($attribute, 'get_options') ? $attribute->get_options() : [];

    if ($taxonomy !== '' && is_array($raw_options)) {
      foreach ($raw_options as $raw_option) {
        $term = false;
        if (is_numeric($raw_option)) {
          $term = get_term((int) $raw_option, $taxonomy);
        } elseif (is_string($raw_option) && $raw_option !== '') {
          $term = get_term_by('slug', $raw_option, $taxonomy);
        }

        if ($term && !is_wp_error($term) && !empty($term->name)) {
          $options[] = (string) $term->name;
        }
      }
    }

    if (empty($options) && $taxonomy !== '' && function_exists('wc_get_product_terms')) {
      $term_names = wc_get_product_terms($product_id, $taxonomy, ['fields' => 'names']);
      if (is_array($term_names)) {
        foreach ($term_names as $term_name) {
          $options[] = (string) $term_name;
        }
      }
    }
  } else {
    $raw_options = is_object($attribute) && method_exists($attribute, 'get_options')
      ? $attribute->get_options()
      : [];

    if (is_string($raw_options)) {
      if (function_exists('wc_get_text_attributes')) {
        $raw_options = wc_get_text_attributes($raw_options);
      } else {
        $raw_options = preg_split('/\s*\|\s*/', $raw_options);
      }
    }

    if (is_array($raw_options)) {
      foreach ($raw_options as $raw_option) {
        $options[] = (string) $raw_option;
      }
    }
  }

  $cleaned = [];
  $seen = [];
  foreach ($options as $option) {
    $label = sanitize_text_field(trim((string) $option));
    if ($label === '') continue;

    $key = strtolower(preg_replace('/\s+/', ' ', $label));
    if (isset($seen[$key])) continue;
    $seen[$key] = true;
    $cleaned[] = $label;
  }

  return $cleaned;
}

function sunstreaker_get_scrub_attributes_for_product($product_id): array {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  if ($product_id <= 0 || !function_exists('wc_get_product')) return [];

  $product = wc_get_product($product_id);
  if (!$product || !is_a($product, 'WC_Product')) return [];

  $attributes = $product->get_attributes();
  if (!is_array($attributes) || empty($attributes)) return [];

  $definitions = sunstreaker_scrub_attribute_definitions();
  $matched = [];

  foreach ($attributes as $attribute) {
    $candidates = sunstreaker_scrub_attribute_candidates($attribute, $product);
    if (empty($candidates)) continue;

    foreach ($definitions as $field_key => $definition) {
      if (isset($matched[$field_key])) continue;

      $aliases = isset($definition['aliases']) && is_array($definition['aliases']) ? $definition['aliases'] : [];
      if (empty(array_intersect($aliases, $candidates))) continue;

      $options = sunstreaker_scrub_attribute_option_labels($product_id, $attribute);
      if (empty($options)) continue;

      $matched[$field_key] = [
        'key' => $field_key,
        'label' => (string) $definition['label'],
        'input_name' => (string) $definition['input_name'],
        'meta_key' => (string) $definition['meta_key'],
        'attribute_name' => is_object($attribute) && method_exists($attribute, 'get_name')
          ? (string) $attribute->get_name()
          : '',
        'is_variation' => is_object($attribute) && method_exists($attribute, 'get_variation')
          ? (bool) $attribute->get_variation()
          : false,
        'options' => $options,
      ];
      break;
    }
  }

  $ordered = [];
  foreach (array_keys($definitions) as $field_key) {
    if (!isset($matched[$field_key])) continue;
    $ordered[$field_key] = $matched[$field_key];
  }

  return $ordered;
}

function sunstreaker_resolve_scrub_option_value($raw_value, array $options): string {
  $raw_value = sanitize_text_field(trim((string) $raw_value));
  if ($raw_value === '') return '';

  $target_slug = sanitize_title($raw_value);
  foreach ($options as $option) {
    $label = sanitize_text_field(trim((string) $option));
    if ($label === '') continue;

    if (strcasecmp($label, $raw_value) === 0) return $label;
    if ($target_slug !== '' && sanitize_title($label) === $target_slug) return $label;
  }

  return '';
}

function sunstreaker_production_method_choices(): array {
  return [
    'DTG' => 'DTG',
    'DTF' => 'DTF',
    'Embroidery' => 'Embroidery',
    'Screen Print' => 'Screen Print',
    'UV' => 'UV',
    'Cut Vinyl' => 'Cut Vinyl',
  ];
}

function sunstreaker_default_feature_production_method(string $feature): string {
  $defaults = [
    'name_number' => 'DTF',
    'logos' => 'Embroidery',
    'right_chest' => 'Embroidery',
    'front_back' => 'DTF',
  ];

  return isset($defaults[$feature]) ? $defaults[$feature] : 'DTF';
}

function sunstreaker_feature_production_meta_key(string $feature): string {
  $map = [
    'name_number' => '_sunstreaker_name_number_production',
    'logos' => '_sunstreaker_logos_production',
    'right_chest' => '_sunstreaker_right_chest_production',
    'front_back' => '_sunstreaker_front_back_production',
  ];

  return isset($map[$feature]) ? $map[$feature] : '';
}

function sunstreaker_sanitize_production_method($value, string $fallback = ''): string {
  $value = is_scalar($value) ? trim((string) $value) : '';
  $choices = sunstreaker_production_method_choices();
  if ($value !== '' && isset($choices[$value])) return $value;

  $fallback = trim($fallback);
  if ($fallback !== '' && isset($choices[$fallback])) return $fallback;

  return sunstreaker_default_feature_production_method('name_number');
}

function sunstreaker_get_feature_production_method($product_id, string $feature): string {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $meta_key = sunstreaker_feature_production_meta_key($feature);
  $fallback = sunstreaker_default_feature_production_method($feature);
  if ($meta_key === '') return $fallback;

  $raw = get_post_meta($product_id, $meta_key, true);
  return sunstreaker_sanitize_production_method($raw, $fallback);
}

function sunstreaker_sanitize_logo_ids($raw): array {
  $ids = [];
  foreach (sunstreaker_sanitize_logo_tokens($raw) as $token) {
    $id = absint($token);
    if ($id > 0) $ids[] = $id;
  }

  return array_values(array_unique($ids));
}

function sunstreaker_sanitize_logo_tokens($raw): array {
  if (is_string($raw)) {
    $trimmed = trim($raw);
    if ($trimmed !== '' && $trimmed[0] === '[') {
      $decoded = json_decode($trimmed, true);
      if (is_array($decoded)) {
        $raw = $decoded;
      } else {
        $raw = preg_split('/\s*,\s*/', $trimmed);
      }
    } else {
      $raw = preg_split('/\s*,\s*/', $trimmed);
    }
  }

  if (!is_array($raw)) return [];

  $tokens = [];
  foreach ($raw as $value) {
    if (sunstreaker_is_no_design_logo_token($value)) {
      $tokens[] = sunstreaker_no_design_logo_token();
      continue;
    }
    $id = absint($value);
    if ($id <= 0) continue;
    $mime = (string) get_post_mime_type($id);
    if ($mime === '' || stripos($mime, 'image/') !== 0) continue;
    $tokens[] = (string) $id;
  }

  return array_values(array_unique($tokens));
}

function sunstreaker_sanitize_default_logo_token($value, array $logo_tokens): string {
  if (sunstreaker_is_no_design_logo_token($value)) {
    return in_array(sunstreaker_no_design_logo_token(), $logo_tokens, true) ? sunstreaker_no_design_logo_token() : '';
  }

  $id = absint($value);
  if ($id <= 0) return '';
  $token = (string) $id;
  return in_array($token, $logo_tokens, true) ? $token : '';
}

function sunstreaker_get_logo_ids($product_id): array {
  $location_ids = [];
  foreach (sunstreaker_get_logo_location_settings($product_id) as $location_settings) {
    if (empty($location_settings['logo_ids']) || !is_array($location_settings['logo_ids'])) continue;
    foreach ($location_settings['logo_ids'] as $logo_id) {
      $location_ids[] = absint($logo_id);
    }
  }

  $location_ids = array_values(array_unique(array_filter($location_ids)));
  if (!empty($location_ids)) return $location_ids;

  $product_id = sunstreaker_get_settings_product_id($product_id);
  $raw = get_post_meta($product_id, '_sunstreaker_logo_ids', true);
  return sunstreaker_sanitize_logo_ids($raw);
}

function sunstreaker_get_logo_location_ids($product_id, string $location_key): array {
  $settings = sunstreaker_get_logo_location_settings($product_id);
  if (empty($settings[$location_key]['logo_ids']) || !is_array($settings[$location_key]['logo_ids'])) {
    return [];
  }

  return array_values(array_map('strval', $settings[$location_key]['logo_ids']));
}

function sunstreaker_get_logo_choices($product_id): array {
  $choices = [];

  foreach (sunstreaker_get_logo_ids($product_id) as $attachment_id) {
    $title = trim((string) get_the_title($attachment_id));
    $file_path = (string) get_attached_file($attachment_id);
    $filename = $file_path !== '' ? wp_basename($file_path) : '';
    $preview_url = wp_get_attachment_image_url($attachment_id, 'full');
    if (!$preview_url) $preview_url = wp_get_attachment_url($attachment_id);
    if (!$preview_url) continue;

    $thumb_url = wp_get_attachment_image_url($attachment_id, 'thumbnail');
    if (!$thumb_url) $thumb_url = $preview_url;

    $choices[] = [
      'id' => $attachment_id,
      'title' => $title !== '' ? $title : 'Logo '.$attachment_id,
      'filename' => $filename,
      'preview_url' => (string) $preview_url,
      'thumb_url' => (string) $thumb_url,
      'alt' => trim((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true)),
    ];
  }

  return $choices;
}

function sunstreaker_get_logo_location_choices($product_id, string $location_key): array {
  $choices = [];

  foreach (sunstreaker_get_logo_location_ids($product_id, $location_key) as $logo_token) {
    if (sunstreaker_is_no_design_logo_token($logo_token)) {
      $choices[] = sunstreaker_no_design_logo_choice();
      continue;
    }

    $attachment_id = absint($logo_token);
    if ($attachment_id <= 0) continue;
    $title = trim((string) get_the_title($attachment_id));
    $file_path = (string) get_attached_file($attachment_id);
    $filename = $file_path !== '' ? wp_basename($file_path) : '';
    $preview_url = wp_get_attachment_image_url($attachment_id, 'full');
    if (!$preview_url) $preview_url = wp_get_attachment_url($attachment_id);
    if (!$preview_url) continue;

    $thumb_url = wp_get_attachment_image_url($attachment_id, 'thumbnail');
    if (!$thumb_url) $thumb_url = $preview_url;

    $choices[] = [
      'id' => $attachment_id,
      'title' => $title !== '' ? $title : 'Logo '.$attachment_id,
      'filename' => $filename,
      'preview_url' => (string) $preview_url,
      'thumb_url' => (string) $thumb_url,
      'alt' => trim((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true)),
    ];
  }

  return $choices;
}

function sunstreaker_get_single_logo_location_choice($product_id, string $location_key): array {
  $choices = sunstreaker_get_logo_location_choices($product_id, $location_key);
  if (count($choices) !== 1) return [];
  return is_array($choices[0]) ? $choices[0] : [];
}

function sunstreaker_get_preview_logo_location_choice($product_id, string $location_key): array {
  $single_choice = sunstreaker_get_single_logo_location_choice($product_id, $location_key);
  if (!empty($single_choice)) return $single_choice;

  $location_settings = sunstreaker_get_logo_location_settings($product_id);
  $default_logo_id = !empty($location_settings[$location_key]['default_logo_id'])
    ? (string) $location_settings[$location_key]['default_logo_id']
    : '';
  if ($default_logo_id === '') return [];
  if (sunstreaker_is_no_design_logo_token($default_logo_id)) return sunstreaker_no_design_logo_choice();

  return sunstreaker_get_logo_choice($product_id, absint($default_logo_id));
}

function sunstreaker_get_logo_choice($product_id, int $logo_id): array {
  foreach (sunstreaker_get_logo_choices($product_id) as $logo) {
    if ((int) ($logo['id'] ?? 0) === $logo_id) return $logo;
  }

  return [];
}

function sunstreaker_is_allowed_logo($product_id, int $logo_id): bool {
  if ($logo_id <= 0) return false;
  return !empty(sunstreaker_get_logo_choice($product_id, $logo_id));
}

function sunstreaker_font_choices(): array {
  return [
    'varsity_block' => [
      'label' => 'Varsity',
      'family' => 'Graduate',
      'stack' => "\"Graduate\",\"Varsity Block\",\"Freshman\",\"College\",serif",
      'sample' => 'YOUR NAME 26',
    ],
    'athletic_impact' => [
      'label' => 'Anton',
      'family' => 'Anton',
      'stack' => "\"Anton\",Impact,Haettenschweiler,\"Arial Narrow Bold\",sans-serif",
      'sample' => 'YOUR NAME 26',
    ],
    'pro_condensed' => [
      'label' => 'Teko',
      'family' => 'Teko',
      'stack' => "\"Teko\",\"Oswald\",\"Bebas Neue\",\"Arial Narrow\",sans-serif",
      'sample' => 'YOUR NAME 26',
    ],
    'clean_sans' => [
      'label' => 'Source Sans 3',
      'family' => 'Source Sans 3',
      'stack' => "\"Source Sans 3\",\"Helvetica Neue\",Helvetica,Arial,sans-serif",
      'sample' => 'Dr. Jane Smith, MD',
    ],
    'classic_serif' => [
      'label' => 'Cormorant Garamond',
      'family' => 'Cormorant Garamond',
      'stack' => "\"Cormorant Garamond\",Georgia,\"Times New Roman\",serif",
      'sample' => 'Dr. Jane Smith, MD',
    ],
    'embroidery_script' => [
      'label' => 'Great Vibes',
      'family' => 'Great Vibes',
      'stack' => "\"Great Vibes\",\"Brush Script MT\",\"Segoe Script\",cursive",
      'sample' => 'Dr. Jane Smith, MD',
    ],
  ];
}

function sunstreaker_right_chest_font_choices(): array {
  return [
    'montserrat' => [
      'label' => 'Montserrat',
      'family' => 'Montserrat',
      'stack' => "\"Montserrat\",\"Helvetica Neue\",Helvetica,Arial,sans-serif",
      'sample' => 'Dr. Jane Smith, MD',
    ],
    'arial' => [
      'label' => 'Arial',
      'family' => 'Arial',
      'stack' => "Arial,\"Helvetica Neue\",Helvetica,sans-serif",
      'sample' => 'Dr. Jane Smith, MD',
    ],
    'averia_serif_libre' => [
      'label' => 'Averia Serif Libre',
      'family' => 'Averia Serif Libre',
      'stack' => "\"Averia Serif Libre\",Georgia,\"Times New Roman\",serif",
      'sample' => 'Dr. Jane Smith, MD',
    ],
    'baloo' => [
      'label' => 'Baloo',
      'family' => 'Baloo 2',
      'stack' => "\"Baloo 2\",\"Baloo\",cursive",
      'sample' => 'Dr. Jane Smith, MD',
    ],
    'original_surfer' => [
      'label' => 'Original Surfer',
      'family' => 'Original Surfer',
      'stack' => "\"Original Surfer\",\"Trebuchet MS\",sans-serif",
      'sample' => 'Dr. Jane Smith, MD',
    ],
    'caveat_brush' => [
      'label' => 'Caveat Brush',
      'family' => 'Caveat Brush',
      'stack' => "\"Caveat Brush\",\"Brush Script MT\",\"Segoe Print\",cursive",
      'sample' => 'Dr. Jane Smith, MD',
    ],
    'ravi_prakash' => [
      'label' => 'Ravi Prakash',
      'family' => 'Ravi Prakash',
      'stack' => "\"Ravi Prakash\",\"Comic Sans MS\",cursive",
      'sample' => 'Dr. Jane Smith, MD',
    ],
    'birds_of_paradise' => [
      'label' => 'Birds Of Paradise',
      'family' => 'Birds of Paradise',
      'stack' => "\"Birds of Paradise\",\"Alex Brush\",\"Allura\",\"Brush Script MT\",cursive",
      'sample' => 'Dr. Jane Smith, MD',
    ],
  ];
}

function sunstreaker_all_font_choices(): array {
  return array_merge(sunstreaker_font_choices(), sunstreaker_right_chest_font_choices());
}

function sunstreaker_name_number_font_choices(): array {
  $choices = sunstreaker_font_choices();
  unset($choices['classic_serif'], $choices['embroidery_script']);
  return $choices;
}

function sunstreaker_font_choice_labels(): array {
  $labels = [];
  foreach (sunstreaker_all_font_choices() as $key => $choice) {
    $labels[$key] = isset($choice['label']) ? (string) $choice['label'] : (string) $key;
  }
  return $labels;
}

function sunstreaker_resolve_name_number_font_choice_key(string $key, string $fallback = ''): string {
  $choices = sunstreaker_name_number_font_choices();
  $key = sanitize_key($key);
  if ($key !== '' && isset($choices[$key])) return $key;

  $fallback = sanitize_key($fallback);
  if ($fallback !== '' && isset($choices[$fallback])) return $fallback;

  return sunstreaker_default_font_choice_key();
}

function sunstreaker_resolve_font_choice_key(string $key, string $fallback = ''): string {
  $choices = sunstreaker_all_font_choices();
  $key = sanitize_key($key);
  if ($key !== '' && isset($choices[$key])) return $key;

  $fallback = sanitize_key($fallback);
  if ($fallback !== '' && isset($choices[$fallback])) return $fallback;

  return sunstreaker_default_font_choice_key();
}

function sunstreaker_resolve_right_chest_font_choice_key(string $key, string $fallback = ''): string {
  $choices = sunstreaker_right_chest_font_choices();
  $key = sanitize_key($key);
  if ($key !== '' && isset($choices[$key])) return $key;

  $fallback = sanitize_key($fallback);
  if ($fallback !== '' && isset($choices[$fallback])) return $fallback;

  return sunstreaker_default_right_chest_font_choice_key();
}

function sunstreaker_get_font_choice_data(string $key, string $fallback = ''): array {
  $choices = sunstreaker_all_font_choices();
  $resolved = sunstreaker_resolve_font_choice_key($key, $fallback);
  if (isset($choices[$resolved])) return $choices[$resolved];
  return $choices[sunstreaker_default_font_choice_key()];
}

function sunstreaker_get_font_stack_from_choice_key(string $key, string $fallback = ''): string {
  $choice = sunstreaker_get_font_choice_data($key, $fallback);
  $stack = isset($choice['stack']) ? trim((string) $choice['stack']) : '';
  if ($stack !== '') return $stack;
  return sunstreaker_get_font_stack(0);
}

function sunstreaker_get_font_label_from_choice_key(string $key, string $fallback = ''): string {
  $choice = sunstreaker_get_font_choice_data($key, $fallback);
  return isset($choice['label']) ? (string) $choice['label'] : sunstreaker_resolve_font_choice_key($key, $fallback);
}

function sunstreaker_default_font_choice_key(): string {
  return 'varsity_block';
}

function sunstreaker_default_right_chest_font_choice_key(): string {
  return 'montserrat';
}

function sunstreaker_get_font_choice_key($product_id): string {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $default = sunstreaker_default_font_choice_key();
  $raw = get_post_meta($product_id, '_sunstreaker_font_choice', true);
  return sunstreaker_resolve_font_choice_key(is_string($raw) ? $raw : '', $default);
}

function sunstreaker_get_name_number_font_choice_key($product_id): string {
  return sunstreaker_default_font_choice_key();
}

function sunstreaker_get_font_choice($product_id): array {
  $choices = sunstreaker_font_choices();
  $key = sunstreaker_get_font_choice_key($product_id);
  if (isset($choices[$key])) return $choices[$key];
  return $choices[sunstreaker_default_font_choice_key()];
}

function sunstreaker_get_name_number_font_choice($product_id): array {
  $choices = sunstreaker_name_number_font_choices();
  return $choices[sunstreaker_default_font_choice_key()];
}

function sunstreaker_get_right_chest_font_choice_key($product_id): string {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $default = sunstreaker_default_right_chest_font_choice_key();
  $raw = get_post_meta($product_id, '_sunstreaker_right_chest_font_choice', true);
  return sunstreaker_resolve_right_chest_font_choice_key(is_string($raw) ? $raw : '', $default);
}

function sunstreaker_get_right_chest_font_choice($product_id): array {
  $choices = sunstreaker_right_chest_font_choices();
  $key = sunstreaker_get_right_chest_font_choice_key($product_id);
  if (isset($choices[$key])) return $choices[$key];
  return $choices[sunstreaker_default_right_chest_font_choice_key()];
}

function sunstreaker_get_font_family($product_id): string {
  $choice = sunstreaker_get_name_number_font_choice($product_id);
  $family = isset($choice['family']) ? trim((string) $choice['family']) : '';
  return $family !== '' ? $family : 'Varsity Block';
}

function sunstreaker_get_font_stack($product_id): string {
  $choice = sunstreaker_get_name_number_font_choice($product_id);
  $stack = isset($choice['stack']) ? trim((string) $choice['stack']) : '';
  if ($stack !== '') return $stack;
  return "\"Varsity Block\",\"Freshman\",\"College\",\"Oswald\",\"Arial Black\",sans-serif";
}

function sunstreaker_get_right_chest_font_stack($product_id): string {
  $choice = sunstreaker_get_right_chest_font_choice($product_id);
  $stack = isset($choice['stack']) ? trim((string) $choice['stack']) : '';
  if ($stack !== '') return $stack;
  return sunstreaker_get_font_stack($product_id);
}

function sunstreaker_right_chest_max_width_in(): float {
  return 4.0;
}

function sunstreaker_right_chest_min_letter_height_in(): float {
  return 0.25;
}

function sunstreaker_right_chest_min_height_ratio(): float {
  $max_width_in = max(0.01, (float) sunstreaker_right_chest_max_width_in());
  $min_letter_height_in = max(0.01, (float) sunstreaker_right_chest_min_letter_height_in());
  return $min_letter_height_in / $max_width_in;
}

function sunstreaker_right_chest_min_text_height_px(float $box_width_px): float {
  return max(1.0, $box_width_px * sunstreaker_right_chest_min_height_ratio());
}

function sunstreaker_right_chest_font_fit_profile(string $font_stack = '', string $choice_key = ''): array {
  $choice_key = sanitize_key($choice_key);
  $font_stack = trim($font_stack);
  $stack_lc = strtolower($font_stack);
  $is_montserrat = ($choice_key === 'montserrat') || ($stack_lc !== '' && strpos($stack_lc, 'montserrat') !== false);
  $is_arial = ($choice_key === 'arial') || ($stack_lc !== '' && strpos($stack_lc, 'arial') !== false);
  $is_averia = ($choice_key === 'averia_serif_libre') || ($stack_lc !== '' && strpos($stack_lc, 'averia serif libre') !== false);
  $is_baloo = ($choice_key === 'baloo') || ($stack_lc !== '' && strpos($stack_lc, 'baloo') !== false);
  $is_surfer = ($choice_key === 'original_surfer') || ($stack_lc !== '' && strpos($stack_lc, 'original surfer') !== false);
  $is_caveat = ($choice_key === 'caveat_brush') || ($stack_lc !== '' && strpos($stack_lc, 'caveat brush') !== false);
  $is_ravi = ($choice_key === 'ravi_prakash') || ($stack_lc !== '' && strpos($stack_lc, 'ravi prakash') !== false);
  $is_birds = ($choice_key === 'birds_of_paradise') || ($stack_lc !== '' && (strpos($stack_lc, 'birds of paradise') !== false || strpos($stack_lc, 'alex brush') !== false || strpos($stack_lc, 'allura') !== false));

  if ($is_birds) {
    return [
      'char_width_ratio' => 0.58,
      'letter_spacing_ratio' => 0.000,
      'visible_height_ratio' => 1.42,
      'visible_width_ratio' => 1.34,
      'visible_box_height_ratio' => 1.30,
      'name_font_weight' => 400,
      'department_font_weight' => 400,
    ];
  }

  if ($is_caveat) {
    return [
      'char_width_ratio' => 0.58,
      'letter_spacing_ratio' => 0.001,
      'visible_height_ratio' => 1.34,
      'visible_width_ratio' => 1.28,
      'visible_box_height_ratio' => 1.26,
      'name_font_weight' => 400,
      'department_font_weight' => 400,
    ];
  }

  if ($is_ravi) {
    return [
      'char_width_ratio' => 0.60,
      'letter_spacing_ratio' => 0.002,
      'visible_height_ratio' => 1.32,
      'visible_width_ratio' => 1.28,
      'visible_box_height_ratio' => 1.24,
      'name_font_weight' => 400,
      'department_font_weight' => 400,
    ];
  }

  if ($is_baloo) {
    return [
      'char_width_ratio' => 0.60,
      'letter_spacing_ratio' => 0.002,
      'visible_height_ratio' => 1.18,
      'visible_width_ratio' => 1.22,
      'visible_box_height_ratio' => 1.12,
      'name_font_weight' => 600,
      'department_font_weight' => 500,
    ];
  }

  if ($is_surfer) {
    return [
      'char_width_ratio' => 0.59,
      'letter_spacing_ratio' => 0.002,
      'visible_height_ratio' => 1.18,
      'visible_width_ratio' => 1.24,
      'visible_box_height_ratio' => 1.12,
      'name_font_weight' => 400,
      'department_font_weight' => 400,
    ];
  }

  if ($is_averia) {
    return [
      'char_width_ratio' => 0.58,
      'letter_spacing_ratio' => 0.002,
      'visible_height_ratio' => 1.24,
      'visible_width_ratio' => 1.22,
      'visible_box_height_ratio' => 1.16,
      'name_font_weight' => 700,
      'department_font_weight' => 400,
    ];
  }

  if ($is_arial) {
    return [
      'char_width_ratio' => 0.57,
      'letter_spacing_ratio' => 0.000,
      'visible_height_ratio' => 1.18,
      'visible_width_ratio' => 1.18,
      'visible_box_height_ratio' => 1.10,
      'name_font_weight' => 700,
      'department_font_weight' => 400,
    ];
  }

  if ($is_montserrat) {
    return [
      'char_width_ratio' => 0.56,
      'letter_spacing_ratio' => 0.001,
      'visible_height_ratio' => 1.18,
      'visible_width_ratio' => 1.18,
      'visible_box_height_ratio' => 1.10,
      'name_font_weight' => 600,
      'department_font_weight' => 500,
    ];
  }

  return [
    'char_width_ratio' => 0.56,
    'letter_spacing_ratio' => 0.001,
    'visible_height_ratio' => 1.18,
    'visible_width_ratio' => 1.18,
    'visible_box_height_ratio' => 1.10,
    'name_font_weight' => 600,
    'department_font_weight' => 500,
  ];
}

function sunstreaker_get_font_stack_from_family(string $family): string {
  $family = trim($family);
  if ($family === '') return sunstreaker_get_font_stack(0);

  foreach (sunstreaker_all_font_choices() as $choice) {
    $candidate = isset($choice['family']) ? trim((string) $choice['family']) : '';
    if ($candidate !== '' && strcasecmp($candidate, $family) === 0) {
      $stack = isset($choice['stack']) ? trim((string) $choice['stack']) : '';
      if ($stack !== '') return $stack;
    }
  }

  return "\"".$family."\",sans-serif";
}

function sunstreaker_font_stylesheet_url(): string {
  return 'https://fonts.googleapis.com/css2?family=Graduate&family=Anton&family=Teko:wght@400;500;600;700&family=Source+Sans+3:wght@400;600;700&family=Montserrat:wght@400;500;600;700&family=Averia+Serif+Libre:wght@400;700&family=Baloo+2:wght@400;600;700&family=Original+Surfer&family=Caveat+Brush&family=Ravi+Prakash&family=Alex+Brush&family=Allura&display=swap';
}

function sunstreaker_custom_font_face_css(): string {
  if (!defined('SUNSTREAKER_PATH') || !defined('SUNSTREAKER_URL')) return '';

  $base_path = rtrim((string) SUNSTREAKER_PATH, '/').'/assets/fonts/';
  $base_url = rtrim((string) SUNSTREAKER_URL, '/').'/assets/fonts/';
  $families = [
    'Birds of Paradise' => [
      ['path' => $base_path.'birds-of-paradise.woff2', 'url' => $base_url.'birds-of-paradise.woff2', 'format' => 'woff2'],
      ['path' => $base_path.'birds-of-paradise.woff', 'url' => $base_url.'birds-of-paradise.woff', 'format' => 'woff'],
      ['path' => $base_path.'birds-of-paradise.otf', 'url' => $base_url.'birds-of-paradise.otf', 'format' => 'opentype'],
      ['path' => $base_path.'birds-of-paradise.ttf', 'url' => $base_url.'birds-of-paradise.ttf', 'format' => 'truetype'],
    ],
  ];

  $css_blocks = [];
  foreach ($families as $family => $candidates) {
    foreach ($candidates as $candidate) {
      $path = (string) ($candidate['path'] ?? '');
      $url = (string) ($candidate['url'] ?? '');
      $format = (string) ($candidate['format'] ?? 'truetype');
      if ($path === '' || $url === '' || !is_readable($path)) continue;

      $quoted_family = str_replace("'", "\\'", $family);
      $css_blocks[] = "@font-face {\n"
        ."  font-family: '".$quoted_family."';\n"
        ."  font-style: normal;\n"
        ."  font-weight: 400;\n"
        ."  font-display: swap;\n"
        ."  src: url('".esc_url_raw($url)."') format('".$format."');\n"
        ."}\n"
        ."@font-face {\n"
        ."  font-family: '".$quoted_family."';\n"
        ."  font-style: normal;\n"
        ."  font-weight: 700;\n"
        ."  font-display: swap;\n"
        ."  src: url('".esc_url_raw($url)."') format('".$format."');\n"
        ."}";
      break;
    }
  }

  return implode("\n", $css_blocks);
}

function sunstreaker_default_logo_location_boundaries(): array {
  return [
    'logo_front' => [
      'x' => 0.18,
      'y' => 0.20,
      'w' => 0.20,
      'h' => 0.20,
    ],
    'logo_back' => [
      'x' => 0.40,
      'y' => 0.20,
      'w' => 0.20,
      'h' => 0.20,
    ],
    'logo_left_chest' => [
      'x' => 0.18,
      'y' => 0.20,
      'w' => 0.20,
      'h' => 0.20,
    ],
    'logo_right_chest' => [
      'x' => 0.62,
      'y' => 0.20,
      'w' => 0.20,
      'h' => 0.20,
    ],
    'logo_left_sleeve' => [
      'x' => 0.04,
      'y' => 0.28,
      'w' => 0.16,
      'h' => 0.16,
    ],
    'logo_right_sleeve' => [
      'x' => 0.80,
      'y' => 0.28,
      'w' => 0.16,
      'h' => 0.16,
    ],
  ];
}

function sunstreaker_default_preview_boundaries(): array {
  return array_merge([
    'name' => [
      'x' => 0.22,
      'y' => 0.26,
      'w' => 0.56,
      'h' => 0.12,
    ],
    'number' => [
      'x' => 0.30,
      'y' => 0.41,
      'w' => 0.40,
      'h' => 0.24,
    ],
    'logo' => [
      'x' => 0.18,
      'y' => 0.20,
      'w' => 0.20,
      'h' => 0.20,
    ],
    'right_chest' => [
      'x' => 0.18,
      'y' => 0.20,
      'w' => 0.34,
      'h' => 0.12,
    ],
    'front' => [
      'x' => 0.20,
      'y' => 0.16,
      'w' => 0.24,
      'h' => 0.24,
    ],
    'back' => [
      'x' => 0.27,
      'y' => 0.22,
      'w' => 0.46,
      'h' => 0.52,
    ],
  ], sunstreaker_default_logo_location_boundaries());
}

function sunstreaker_round_boundary_value(float $value): float {
  return round($value, 6);
}

function sunstreaker_sanitize_boundary_rect($rect, array $fallback): array {
  if (!is_array($rect)) return $fallback;

  $x = isset($rect['x']) ? (float) $rect['x'] : (float) $fallback['x'];
  $y = isset($rect['y']) ? (float) $rect['y'] : (float) $fallback['y'];
  $w = isset($rect['w']) ? (float) $rect['w'] : (float) $fallback['w'];
  $h = isset($rect['h']) ? (float) $rect['h'] : (float) $fallback['h'];

  if (!is_finite($x)) $x = (float) $fallback['x'];
  if (!is_finite($y)) $y = (float) $fallback['y'];
  if (!is_finite($w)) $w = (float) $fallback['w'];
  if (!is_finite($h)) $h = (float) $fallback['h'];

  $min_w = 0.05;
  $min_h = 0.05;

  $w = max($min_w, min(1.0, $w));
  $h = max($min_h, min(1.0, $h));
  $x = max(0.0, min(1.0 - $w, $x));
  $y = max(0.0, min(1.0 - $h, $y));

  return [
    'x' => sunstreaker_round_boundary_value($x),
    'y' => sunstreaker_round_boundary_value($y),
    'w' => sunstreaker_round_boundary_value($w),
    'h' => sunstreaker_round_boundary_value($h),
  ];
}

function sunstreaker_get_preview_boundaries($product_id): array {
  $product_id = sunstreaker_get_settings_product_id($product_id);
  $defaults = sunstreaker_default_preview_boundaries();
  if ($product_id <= 0) return $defaults;

  $locations = sunstreaker_get_decoration_locations($product_id);
  $mockup_layouts = (array) get_post_meta($product_id, '_sunstreaker_mockups_by_layout', true);
  if (!empty($mockup_layouts[implode(',', $locations)])) {
    // Match the fixed placement boxes in the blanks generator.
    if ($locations === ['front']) {
      $defaults['front'] = ['x' => 0.35, 'y' => 0.23, 'w' => 0.30, 'h' => 0.38];
    } elseif ($locations === ['back']) {
      $defaults['back'] = ['x' => 0.35, 'y' => 0.20, 'w' => 0.30, 'h' => 0.42];
    } else {
      $defaults['front'] = ['x' => 0.24, 'y' => 0.20, 'w' => 0.24, 'h' => 0.28];
      $defaults['back'] = ['x' => 0.56, 'y' => 0.46, 'w' => 0.23, 'h' => 0.25];
    }
  }
  $boundaries = [];
  foreach ($defaults as $key => $fallback) {
    $stored = get_post_meta($product_id, '_sunstreaker_'.$key.'_boundary', true);
    if (($stored === '' || $stored === null) && strpos($key, 'logo_') === 0) {
      $stored = get_post_meta($product_id, '_sunstreaker_logo_boundary', true);
    }
    $decoded = is_string($stored) && $stored !== '' ? json_decode($stored, true) : $stored;
    $boundaries[$key] = sunstreaker_sanitize_boundary_rect($decoded, $fallback);
  }

  return $boundaries;
}

function sunstreaker_get_product_preview_image_id($product, int $product_id): int {
  $image_id = 0;

  if ($product && is_a($product, 'WC_Product')) {
    $image_id = (int) $product->get_image_id();
    if ($image_id <= 0 && is_a($product, 'WC_Product_Variation')) {
      $image_id = (int) get_post_thumbnail_id((int) $product->get_parent_id());
    }
  }

  if ($image_id <= 0 && $product_id > 0) {
    $image_id = (int) get_post_thumbnail_id($product_id);
  }

  return max(0, $image_id);
}

function sunstreaker_get_product_preview_reference($product, int $product_id): array {
  $image_id = sunstreaker_get_product_preview_image_id($product, $product_id);
  $width = 1200;
  $height = 1200;

  if ($image_id > 0) {
    $meta = wp_get_attachment_metadata($image_id);
    if (is_array($meta)) {
      $meta_width = isset($meta['width']) ? (int) $meta['width'] : 0;
      $meta_height = isset($meta['height']) ? (int) $meta['height'] : 0;
      if ($meta_width > 0 && $meta_height > 0) {
        $width = $meta_width;
        $height = $meta_height;
      }
    }
  }

  return [
    'width' => $width,
    'height' => $height,
    'aspect_ratio' => $height / max(1, $width),
  ];
}

function sunstreaker_can_edit_product_boundaries(int $product_id): bool {
  if ($product_id <= 0) return false;
  if (current_user_can('edit_post', $product_id)) return true;
  return current_user_can('manage_woocommerce') || current_user_can('manage_options');
}

function sunstreaker_boundary_request_is_same_origin(): bool {
  $site_host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
  if ($site_host === '') return false;

  foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $server_key) {
    $raw = isset($_SERVER[$server_key]) ? (string) wp_unslash($_SERVER[$server_key]) : '';
    if ($raw === '') continue;

    $host = (string) wp_parse_url($raw, PHP_URL_HOST);
    if ($host !== '' && strcasecmp($host, $site_host) === 0) {
      return true;
    }
  }

  return false;
}

function sunstreaker_boundary_request_is_authorized(int $product_id, string $nonce): bool {
  if (!sunstreaker_can_edit_product_boundaries($product_id)) return false;
  if (wp_verify_nonce($nonce, 'sunstreaker_boundaries')) return true;
  return sunstreaker_boundary_request_is_same_origin();
}

add_filter('woocommerce_product_data_tabs', function (array $tabs): array {
  $tabs['sunstreaker'] = [
    'label' => __('Sunstreaker', 'sunstreaker'),
    'target' => 'sunstreaker_product_data',
    // Bumblebee uses 70. Keep the related production tools together.
    'priority' => 71,
  ];
  return $tabs;
}, 20);

add_action('woocommerce_product_data_panels', function () {
  echo '<div id="sunstreaker_product_data" class="panel woocommerce_options_panel hidden">';
  echo '<input type="hidden" id="_sunstreaker_enabled" name="_sunstreaker_enabled" value="yes" />';
  echo '<div class="options_group sunstreaker-addon-wrap">';

  $product_id = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
  $addon_default = number_format(sunstreaker_get_addon_price($product_id), 2, '.', '');
  $ink_color_default = sunstreaker_get_ink_color($product_id);
  $use_name_number_default = sunstreaker_uses_name_number($product_id) ? 'yes' : 'no';
  $name_number_production_default = sunstreaker_get_feature_production_method($product_id, 'name_number');
  $use_logos_default = sunstreaker_uses_logos($product_id) ? 'yes' : 'no';
  $logo_location_settings = sunstreaker_get_logo_location_settings($product_id);
  $logo_locations = sunstreaker_logo_print_locations();
  $use_right_chest_default = sunstreaker_uses_right_chest_text($product_id) ? 'yes' : 'no';
  $right_chest_price_default = number_format(sunstreaker_get_right_chest_price($product_id), 2, '.', '');
  $right_chest_production_default = sunstreaker_get_feature_production_method($product_id, 'right_chest');
  $locations = sunstreaker_get_decoration_locations($product_id);
  $front_back_price_default = number_format(sunstreaker_get_front_back_price($product_id), 2, '.', '');
  $front_back_production_default = sunstreaker_get_feature_production_method($product_id, 'front_back');
  $decoration_source_default = get_post_meta($product_id, '_sunstreaker_decoration_source', true);
  $allowed_decorations_raw = get_post_meta($product_id, '_sunstreaker_allowed_decorations', true);
  $allowed_decorations_selected = $decoration_source_default === 'override' || ($decoration_source_default === '' && $allowed_decorations_raw !== '')
    ? (function_exists('sunstreaker_normalize_decoration_methods') ? sunstreaker_normalize_decoration_methods($allowed_decorations_raw) : [])
    : [];

  woocommerce_wp_checkbox([
    'id'          => '_sunstreaker_use_name_number',
    'label'       => __('Use Name/Number Customization', 'sunstreaker'),
    'value'       => $use_name_number_default,
    'desc_tip'    => true,
    'description' => __('Show the Name and Number customization card on the product page.', 'sunstreaker'),
  ]);
  echo '<div class="sunstreaker-feature-settings sunstreaker-name-number-settings">';
  woocommerce_wp_text_input([
    'id'                => '_sunstreaker_addon_price',
    'label'             => __('Price', 'sunstreaker'),
    'value'             => $addon_default,
    'desc_tip'          => true,
    'description'       => __('Extra cost added when Name and Number are used. Default: 5.00', 'sunstreaker'),
    'type'              => 'text',
    'custom_attributes' => [
      'inputmode' => 'decimal',
      'pattern'   => '^[0-9]+(\.[0-9]{1,2})?$',
    ],
  ]);
  woocommerce_wp_text_input([
    'id'          => '_sunstreaker_ink_color',
    'label'       => __('Ink color', 'sunstreaker'),
    'value'       => $ink_color_default,
    'desc_tip'    => true,
    'description' => __('Shown in the product note: "Add your Name and Number in [Ink color] to the back of the garment..."', 'sunstreaker'),
    'type'        => 'text',
  ]);
  woocommerce_wp_select([
    'id'          => '_sunstreaker_name_number_production',
    'label'       => __('Production Type', 'sunstreaker'),
    'value'       => $name_number_production_default,
    'options'     => sunstreaker_production_method_choices(),
    'desc_tip'    => true,
    'description' => __('Production method used when Name/Number customization is added to the garment.', 'sunstreaker'),
  ]);
  echo '</div>';
  woocommerce_wp_checkbox([
    'id'          => '_sunstreaker_use_logos',
    'label'       => __('Use logos', 'sunstreaker'),
    'value'       => $use_logos_default,
    'desc_tip'    => true,
    'description' => __('Configure allowed print locations and their logo options for this product.', 'sunstreaker'),
  ]);
  echo '<div class="sunstreaker-feature-settings sunstreaker-logo-library-wrap">';
  echo '  <p class="form-field sunstreaker-logo-library__intro">';
  echo '    <label>'.esc_html__('Print Locations', 'sunstreaker').'</label>';
  echo '    <span class="description">'.esc_html__('Check each print location you want available for this garment. Each selected location stores its own price, production type, and allowed logos.', 'sunstreaker').'</span>';
  echo '  </p>';
  echo '  <div class="sunstreaker-logo-locations">';
  foreach ($logo_locations as $location_key => $location) {
    $location_label = (string) ($location['label'] ?? $location_key);
    $location_settings = $logo_location_settings[$location_key] ?? sunstreaker_default_logo_location_settings($location_key);
    $selected_logo_ids = !empty($location_settings['logo_ids']) && is_array($location_settings['logo_ids'])
      ? array_values(array_map('strval', $location_settings['logo_ids']))
      : [];
    $default_logo_id = !empty($location_settings['default_logo_id']) ? (string) $location_settings['default_logo_id'] : '';

    echo '    <div class="sunstreaker-logo-location" data-location-key="'.esc_attr($location_key).'">';
    echo '      <label class="sunstreaker-logo-location__label">';
    echo '        <input type="checkbox" class="sunstreaker-logo-location__toggle checkbox" name="_sunstreaker_logo_location_enabled['.esc_attr($location_key).']" value="yes" '.checked(($location_settings['enabled'] ?? 'no'), 'yes', false).' />';
    echo '        <span>'.esc_html($location_label).'</span>';
    echo '      </label>';
    echo '      <div class="sunstreaker-logo-location__settings">';
    echo '        <p class="form-field">';
    echo '          <label for="_sunstreaker_logo_location_price_'.esc_attr($location_key).'">'.esc_html__('Price', 'sunstreaker').'</label>';
    echo '          <input type="text" class="short wc_input_price" id="_sunstreaker_logo_location_price_'.esc_attr($location_key).'" name="_sunstreaker_logo_location_price['.esc_attr($location_key).']" value="'.esc_attr((string) ($location_settings['price'] ?? '14.00')).'" inputmode="decimal" pattern="^[0-9]+(\.[0-9]{1,2})?$" />';
    echo '          <span class="description">'.esc_html__('Extra cost when this print location is selected.', 'sunstreaker').'</span>';
    echo '        </p>';
    echo '        <p class="form-field">';
    echo '          <label for="_sunstreaker_logo_location_production_'.esc_attr($location_key).'">'.esc_html__('Production Type', 'sunstreaker').'</label>';
    echo '          <select id="_sunstreaker_logo_location_production_'.esc_attr($location_key).'" name="_sunstreaker_logo_location_production['.esc_attr($location_key).']">';
    foreach (sunstreaker_production_method_choices() as $production_value => $production_label) {
      echo '            <option value="'.esc_attr($production_value).'" '.selected((string) ($location_settings['production'] ?? ''), (string) $production_value, false).'>'.esc_html((string) $production_label).'</option>';
    }
    echo '          </select>';
    echo '          <span class="description">'.esc_html__('Production method used for this location.', 'sunstreaker').'</span>';
    echo '        </p>';
    echo '        <p class="form-field sunstreaker-logo-library">';
    echo '          <label for="_sunstreaker_logo_location_logo_ids_'.esc_attr($location_key).'">'.esc_html__('Logos', 'sunstreaker').'</label>';
    echo '          <span class="wrap">';
    echo '            <input type="hidden" id="_sunstreaker_logo_location_logo_ids_'.esc_attr($location_key).'" class="sunstreaker-logo-library__input" data-location-key="'.esc_attr($location_key).'" name="_sunstreaker_logo_location_logo_ids['.esc_attr($location_key).']" value="'.esc_attr(implode(',', $selected_logo_ids)).'" />';
    echo '            <input type="hidden" id="_sunstreaker_logo_location_default_logo_id_'.esc_attr($location_key).'" class="sunstreaker-logo-library__default-input" data-location-key="'.esc_attr($location_key).'" name="_sunstreaker_logo_location_default_logo_id['.esc_attr($location_key).']" value="'.esc_attr((string) $default_logo_id).'" />';
    echo '            <button type="button" class="button sunstreaker-logo-library__select" data-location-key="'.esc_attr($location_key).'">'.esc_html__('Select logos', 'sunstreaker').'</button>';
    echo '            <button type="button" class="button sunstreaker-logo-library__add-no-design" data-location-key="'.esc_attr($location_key).'">'.esc_html__('Add No Design', 'sunstreaker').'</button>';
    echo '            <button type="button" class="button-link-delete sunstreaker-logo-library__clear" data-location-key="'.esc_attr($location_key).'"'.(empty($selected_logo_ids) ? ' hidden' : '').'>'.esc_html__('Clear', 'sunstreaker').'</button>';
    echo '            <span class="description">'.esc_html__('Choose one or more media library logos available for this location, or add No Design as an explicit option.', 'sunstreaker').'</span>';
    echo '            <ul class="sunstreaker-logo-library__list" data-location-key="'.esc_attr($location_key).'"></ul>';
    echo '          </span>';
    echo '        </p>';
    echo '      </div>';
    echo '    </div>';
  }
  echo '  </div>';
  echo '</div>';
  woocommerce_wp_checkbox([
    'id'          => '_sunstreaker_use_right_chest_text',
    'label'       => __('Use right chest text', 'sunstreaker'),
    'value'       => $use_right_chest_default,
    'desc_tip'    => true,
    'description' => __('Enable right chest text settings for this product.', 'sunstreaker'),
  ]);
  echo '<div class="sunstreaker-feature-settings sunstreaker-right-chest-settings">';
  woocommerce_wp_text_input([
    'id'                => '_sunstreaker_right_chest_price',
    'label'             => __('Price', 'sunstreaker'),
    'value'             => $right_chest_price_default,
    'desc_tip'          => true,
    'description'       => __('Extra cost added when right chest text is used. Default: 10.00', 'sunstreaker'),
    'type'              => 'text',
    'custom_attributes' => [
      'inputmode' => 'decimal',
      'pattern'   => '^[0-9]+(\.[0-9]{1,2})?$',
    ],
  ]);
  woocommerce_wp_select([
    'id'          => '_sunstreaker_right_chest_production',
    'label'       => __('Production Type', 'sunstreaker'),
    'value'       => $right_chest_production_default,
    'options'     => sunstreaker_production_method_choices(),
    'desc_tip'    => true,
    'description' => __('Production method used when right chest text is added.', 'sunstreaker'),
  ]);
  echo '</div>';
  echo '<input type="hidden" name="_sunstreaker_locations_present" value="1" />';
  foreach (sunstreaker_decoration_location_labels() as $location => $label) {
    woocommerce_wp_checkbox([
      'id' => '_sunstreaker_allow_'.$location,
      'label' => $location === 'front' ? __('Allow front decoration', 'sunstreaker') : __('Allow back decoration', 'sunstreaker'),
      'value' => in_array($location, $locations, true) ? 'yes' : 'no',
    ]);
  }
  echo '<div class="sunstreaker-feature-settings sunstreaker-front-back-settings">';
  $decoration_choices = function_exists('sunstreaker_decoration_method_choices') ? sunstreaker_decoration_method_choices() : [];
  $summary = $allowed_decorations_selected ? implode(', ', array_map(static function($key) use ($decoration_choices){ return $decoration_choices[$key] ?? $key; }, $allowed_decorations_selected)) : __('Catalog default', 'sunstreaker');
  echo '<p class="form-field sunstreaker-decoration-methods"><label>'.esc_html__('Allowed decorations', 'sunstreaker').'</label>';
  echo '<details><summary>'.esc_html($summary).'</summary><div class="sunstreaker-decoration-methods__choices">';
  echo '<label class="sunstreaker-decoration-methods__default"><input type="checkbox" name="_sunstreaker_decoration_catalog_default" value="yes" '.checked(empty($allowed_decorations_selected), true, false).' /> '.esc_html__('Use catalog default (spreadsheet)', 'sunstreaker').'</label>';
  foreach ($decoration_choices as $method_key => $method_label) {
    echo '<label><input type="checkbox" name="_sunstreaker_allowed_decorations[]" value="'.esc_attr($method_key).'" '.checked(in_array($method_key, $allowed_decorations_selected, true), true, false).' /> '.esc_html($method_label).'</label>';
  }
  echo '<span class="description">'.esc_html__('Uncheck the catalog default to create a product override. Fulfillment is not a decoration method.', 'sunstreaker').'</span></div></details></p>';
  foreach (['thread'=>[__('Embroidery thread color limit', 'sunstreaker'), 5], 'screen'=>[__('Screen-print ink limit', 'sunstreaker'), 6]] as $kind => [$label, $default]) {
    $key = '_sunstreaker_'.$kind.'_color_limit';
    woocommerce_wp_text_input([
      'id'=>$key, 'label'=>$label, 'type'=>'number',
      'value'=>get_post_meta($product_id, $key, true) ?: $default,
      'custom_attributes'=>['min'=>1, 'max'=>$kind === 'screen' ? 6 : 12, 'step'=>1],
    ]);
  }
  woocommerce_wp_text_input([
    'id'                => '_sunstreaker_front_back_price',
    'label'             => __('Price', 'sunstreaker'),
    'value'             => $front_back_price_default,
    'desc_tip'          => true,
    'description'       => __('Extra cost added when front or back artwork is used. Default: 0.00', 'sunstreaker'),
    'type'              => 'text',
    'custom_attributes' => [
      'inputmode' => 'decimal',
      'pattern'   => '^[0-9]+(\.[0-9]{1,2})?$',
    ],
  ]);
  woocommerce_wp_select([
    'id'          => '_sunstreaker_front_back_production',
    'label'       => __('Production Type', 'sunstreaker'),
    'value'       => $front_back_production_default,
    'options'     => sunstreaker_production_method_choices(),
    'desc_tip'    => true,
    'description' => __('Production method used when uploaded front or back artwork is added.', 'sunstreaker'),
  ]);
  echo '</div>';
  echo '</div>';

  if (function_exists('sunstreaker_mockup_box')) {
    echo '<div class="options_group sunstreaker-blanks-generator">';
    echo '<h3>'.esc_html__('Blanks Generator', 'sunstreaker').'</h3>';
    sunstreaker_mockup_box(get_post());
    echo '</div>';
  }

  echo '</div>';
});

add_action('woocommerce_admin_process_product_object', function ($product) {
  if (!$product || !is_a($product, 'WC_Product')) return;

  // Opening/saving this product editor is the opt-in. The retired checkbox is
  // intentionally replaced by a hidden marker in the Sunstreaker tab.
  if (isset($_POST['_sunstreaker_enabled'])) {
    $product->update_meta_data('_sunstreaker_enabled', 'yes');
  }

  $use_name_number = isset($_POST['_sunstreaker_use_name_number']) ? 'yes' : 'no';
  $product->update_meta_data('_sunstreaker_use_name_number', $use_name_number);

  $addon = isset($_POST['_sunstreaker_addon_price']) ? (string) wp_unslash($_POST['_sunstreaker_addon_price']) : '';
  $addon = preg_replace('/[^0-9.]/', '', $addon);
  if ($addon === '') $addon = '5.00';
  $addon_f = max(0.0, (float)$addon);
  $product->update_meta_data('_sunstreaker_addon_price', number_format($addon_f, 2, '.', ''));
  $name_number_production = isset($_POST['_sunstreaker_name_number_production']) ? wp_unslash($_POST['_sunstreaker_name_number_production']) : '';
  $product->update_meta_data('_sunstreaker_name_number_production', sunstreaker_sanitize_production_method($name_number_production, sunstreaker_get_feature_production_method($product->get_id(), 'name_number')));

  $ink_color = isset($_POST['_sunstreaker_ink_color']) ? (string) wp_unslash($_POST['_sunstreaker_ink_color']) : '';
  $ink_color = sanitize_text_field(trim($ink_color));
  if ($ink_color === '') $ink_color = 'White';
  $product->update_meta_data('_sunstreaker_ink_color', $ink_color);

  if (array_key_exists('_sunstreaker_font_choice', $_POST)) {
    $font_choice = isset($_POST['_sunstreaker_font_choice']) ? sanitize_key((string) wp_unslash($_POST['_sunstreaker_font_choice'])) : '';
    $product->update_meta_data('_sunstreaker_font_choice', sunstreaker_resolve_font_choice_key($font_choice, sunstreaker_get_font_choice_key($product->get_id())));
  }

  $use_logos = isset($_POST['_sunstreaker_use_logos']) ? 'yes' : 'no';
  $product->update_meta_data('_sunstreaker_use_logos', $use_logos);
  $logo_locations = sunstreaker_logo_print_locations();
  $posted_logo_location_enabled = isset($_POST['_sunstreaker_logo_location_enabled']) && is_array($_POST['_sunstreaker_logo_location_enabled'])
    ? wp_unslash($_POST['_sunstreaker_logo_location_enabled'])
    : [];
  $posted_logo_location_price = isset($_POST['_sunstreaker_logo_location_price']) && is_array($_POST['_sunstreaker_logo_location_price'])
    ? wp_unslash($_POST['_sunstreaker_logo_location_price'])
    : [];
  $posted_logo_location_production = isset($_POST['_sunstreaker_logo_location_production']) && is_array($_POST['_sunstreaker_logo_location_production'])
    ? wp_unslash($_POST['_sunstreaker_logo_location_production'])
    : [];
  $posted_logo_location_logo_ids = isset($_POST['_sunstreaker_logo_location_logo_ids']) && is_array($_POST['_sunstreaker_logo_location_logo_ids'])
    ? wp_unslash($_POST['_sunstreaker_logo_location_logo_ids'])
    : [];
  $posted_logo_location_default_logo_id = isset($_POST['_sunstreaker_logo_location_default_logo_id']) && is_array($_POST['_sunstreaker_logo_location_default_logo_id'])
    ? wp_unslash($_POST['_sunstreaker_logo_location_default_logo_id'])
    : [];

  $logo_location_settings = [];
  $aggregate_logo_ids = [];
  $aggregate_price = '14.00';
  $aggregate_production = sunstreaker_default_feature_production_method('logos');
  $has_aggregate = false;

  foreach ($logo_locations as $location_key => $location) {
    $logo_location_settings[$location_key] = sunstreaker_sanitize_logo_location_settings_entry([
      'enabled' => isset($posted_logo_location_enabled[$location_key]) ? 'yes' : 'no',
      'price' => $posted_logo_location_price[$location_key] ?? '',
      'production' => $posted_logo_location_production[$location_key] ?? '',
      'logo_ids' => $posted_logo_location_logo_ids[$location_key] ?? [],
      'default_logo_id' => $posted_logo_location_default_logo_id[$location_key] ?? '',
    ], $location_key);

    foreach ($logo_location_settings[$location_key]['logo_ids'] as $logo_id) {
      $numeric_logo_id = absint($logo_id);
      if ($numeric_logo_id > 0) $aggregate_logo_ids[] = $numeric_logo_id;
    }

    if (!$has_aggregate && $logo_location_settings[$location_key]['enabled'] === 'yes') {
      $aggregate_price = (string) $logo_location_settings[$location_key]['price'];
      $aggregate_production = (string) $logo_location_settings[$location_key]['production'];
      $has_aggregate = true;
    }
  }

  $aggregate_logo_ids = array_values(array_unique(array_filter($aggregate_logo_ids)));
  $product->update_meta_data('_sunstreaker_logo_locations', wp_json_encode($logo_location_settings));
  $product->update_meta_data('_sunstreaker_logo_price', $aggregate_price);
  $product->update_meta_data('_sunstreaker_logos_production', $aggregate_production);
  $product->update_meta_data('_sunstreaker_logo_ids', implode(',', $aggregate_logo_ids));

  $use_right_chest_text = isset($_POST['_sunstreaker_use_right_chest_text']) ? 'yes' : 'no';
  $product->update_meta_data('_sunstreaker_use_right_chest_text', $use_right_chest_text);

  $right_chest_price = isset($_POST['_sunstreaker_right_chest_price']) ? (string) wp_unslash($_POST['_sunstreaker_right_chest_price']) : '';
  $right_chest_price = preg_replace('/[^0-9.]/', '', $right_chest_price);
  if ($right_chest_price === '') $right_chest_price = '10.00';
  $right_chest_price_f = max(0.0, (float) $right_chest_price);
  $product->update_meta_data('_sunstreaker_right_chest_price', number_format($right_chest_price_f, 2, '.', ''));
  $right_chest_production = isset($_POST['_sunstreaker_right_chest_production']) ? wp_unslash($_POST['_sunstreaker_right_chest_production']) : '';
  $product->update_meta_data('_sunstreaker_right_chest_production', sunstreaker_sanitize_production_method($right_chest_production, sunstreaker_get_feature_production_method($product->get_id(), 'right_chest')));

  if (isset($_POST['_sunstreaker_locations_present'])) {
    $locations = [];
    foreach (array_keys(sunstreaker_decoration_location_labels()) as $location) {
      if (isset($_POST['_sunstreaker_allow_'.$location])) $locations[] = $location;
    }
    if ($locations) {
      $product->update_meta_data('_sunstreaker_decoration_locations', $locations);
    } elseif ($enabled === 'yes') {
      WC_Admin_Meta_Boxes::add_error(__('Select at least one decoration location. The previous locations are retained.', 'sunstreaker'));
    }
  }

  $front_back_price = isset($_POST['_sunstreaker_front_back_price']) ? (string) wp_unslash($_POST['_sunstreaker_front_back_price']) : '';
  $front_back_price = preg_replace('/[^0-9.]/', '', $front_back_price);
  if ($front_back_price === '') $front_back_price = '0.00';
  $front_back_price_f = max(0.0, (float) $front_back_price);
  $product->update_meta_data('_sunstreaker_front_back_price', number_format($front_back_price_f, 2, '.', ''));
  $front_back_production = isset($_POST['_sunstreaker_front_back_production']) ? wp_unslash($_POST['_sunstreaker_front_back_production']) : '';
  $product->update_meta_data('_sunstreaker_front_back_production', sunstreaker_sanitize_production_method($front_back_production, sunstreaker_get_feature_production_method($product->get_id(), 'front_back')));
  $use_catalog_default = isset($_POST['_sunstreaker_decoration_catalog_default']);
  $allowed_decorations = isset($_POST['_sunstreaker_allowed_decorations']) ? wp_unslash($_POST['_sunstreaker_allowed_decorations']) : [];
  $allowed_decorations = function_exists('sunstreaker_normalize_decoration_methods') ? sunstreaker_normalize_decoration_methods($allowed_decorations) : [];
  $product->update_meta_data('_sunstreaker_decoration_source', $use_catalog_default ? 'catalog' : 'override');
  foreach (['_sunstreaker_thread_color_limit', '_sunstreaker_screen_color_limit'] as $key) {
    if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
      $maximum = $key === '_sunstreaker_screen_color_limit' ? 6 : 12;
      $product->update_meta_data($key, max(1, min($maximum, (int) $_POST[$key])));
    }
  }
  $product->update_meta_data('_sunstreaker_allowed_decorations', $use_catalog_default ? '' : implode(',', $allowed_decorations));

  if (array_key_exists('_sunstreaker_right_chest_font_choice', $_POST)) {
    $right_chest_font_choice = isset($_POST['_sunstreaker_right_chest_font_choice']) ? sanitize_key((string) wp_unslash($_POST['_sunstreaker_right_chest_font_choice'])) : '';
    $product->update_meta_data('_sunstreaker_right_chest_font_choice', sunstreaker_resolve_right_chest_font_choice_key($right_chest_font_choice, sunstreaker_get_right_chest_font_choice_key($product->get_id())));
  }
});

add_action('admin_enqueue_scripts', function($hook){
  if ($hook !== 'post.php' && $hook !== 'post-new.php') return;
  $screen = function_exists('get_current_screen') ? get_current_screen() : null;
  if (!$screen || $screen->post_type !== 'product') return;

  $product_id = isset($_GET['post']) ? absint($_GET['post']) : 0;

  wp_enqueue_style('sunstreaker-fonts-admin', sunstreaker_font_stylesheet_url(), [], null);
  $custom_font_face_css = trim((string) sunstreaker_custom_font_face_css());
  if ($custom_font_face_css !== '') {
    wp_add_inline_style('sunstreaker-fonts-admin', $custom_font_face_css);
  }
  wp_enqueue_media();

  $css_path = SUNSTREAKER_PATH.'assets/product.edit.css';
  if (file_exists($css_path)) {
    wp_enqueue_style('sunstreaker-product-edit', SUNSTREAKER_URL.'assets/product.edit.css', [], (string) filemtime($css_path));
  }

  $path = SUNSTREAKER_PATH.'assets/product.edit.js';
  $ver = SUNSTREAKER_VERSION;
  if (file_exists($path)) $ver = (string) filemtime($path);

  $admin_logo_location_settings = $product_id > 0 ? sunstreaker_get_logo_location_settings($product_id) : [];

  wp_enqueue_script('sunstreaker-product-edit', SUNSTREAKER_URL.'assets/product.edit.js', ['jquery'], $ver, true);
  wp_localize_script('sunstreaker-product-edit', 'sunstreakerProductEdit', [
    'fonts' => array_merge(sunstreaker_font_choices(), sunstreaker_right_chest_font_choices()),
    'selectedLogosByLocation' => $product_id > 0 ? array_reduce(array_keys(sunstreaker_logo_print_locations()), static function(array $carry, string $location_key) use ($product_id): array {
      $carry[$location_key] = sunstreaker_get_logo_location_choices($product_id, $location_key);
      return $carry;
    }, []) : [],
    'defaultLogoIdsByLocation' => $product_id > 0 ? array_reduce(array_keys(sunstreaker_logo_print_locations()), static function(array $carry, string $location_key) use ($admin_logo_location_settings): array {
      $carry[$location_key] = !empty($admin_logo_location_settings[$location_key]['default_logo_id']) ? (string) $admin_logo_location_settings[$location_key]['default_logo_id'] : '';
      return $carry;
    }, []) : [],
    'strings' => [
      'chooseLogos' => __('Choose logos', 'sunstreaker'),
      'useSelected' => __('Use selected logos', 'sunstreaker'),
      'emptyLogos' => __('No logos selected yet.', 'sunstreaker'),
      'removeLogo' => __('Remove logo', 'sunstreaker'),
      'setDefaultLogo' => __('Set default', 'sunstreaker'),
      'defaultLogo' => __('Default', 'sunstreaker'),
      'noDesignLogo' => __('No Design', 'sunstreaker'),
    ],
  ]);
});

add_action('wp_ajax_sunstreaker_boundary_nonce', function () {
  $product_id = absint($_POST['product_id'] ?? 0);
  if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
    wp_send_json_error(['message' => 'Invalid product'], 400);
  }
  if (!sunstreaker_can_edit_product_boundaries($product_id)) {
    wp_send_json_error(['message' => 'Unauthorized'], 403);
  }

  wp_send_json_success([
    'nonce' => wp_create_nonce('sunstreaker_boundaries'),
  ]);
});

add_action('wp_ajax_sunstreaker_get_boundaries', function () {
  $product_id = absint($_POST['product_id'] ?? 0);
  if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
    wp_send_json_error(['message' => 'Invalid product'], 400);
  }
  $nonce = isset($_POST['_ajax_nonce']) ? (string) wp_unslash($_POST['_ajax_nonce']) : '';
  if (!sunstreaker_boundary_request_is_authorized($product_id, $nonce)) {
    wp_send_json_error(['message' => 'Unauthorized'], 403);
  }

  wp_send_json_success([
    'boundaries' => sunstreaker_get_preview_boundaries($product_id),
  ]);
});

add_action('wp_ajax_sunstreaker_save_boundaries', function () {
  $product_id = absint($_POST['product_id'] ?? 0);
  if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
    wp_send_json_error(['message' => 'Invalid product'], 400);
  }
  $nonce = isset($_POST['_ajax_nonce']) ? (string) wp_unslash($_POST['_ajax_nonce']) : '';
  if (!sunstreaker_boundary_request_is_authorized($product_id, $nonce)) {
    wp_send_json_error(['message' => 'Unauthorized'], 403);
  }

  $defaults = sunstreaker_default_preview_boundaries();
  $boundaries = sunstreaker_get_preview_boundaries($product_id);
  $posted_boundaries = [];
  if (isset($_POST['boundaries'])) {
    $raw_boundaries = wp_unslash($_POST['boundaries']);
    $decoded_boundaries = is_string($raw_boundaries) && $raw_boundaries !== '' ? json_decode($raw_boundaries, true) : $raw_boundaries;
    if (is_array($decoded_boundaries)) {
      $posted_boundaries = $decoded_boundaries;
    }
  }

  foreach ($defaults as $key => $fallback) {
    if (isset(sunstreaker_decoration_location_labels()[$key]) && !in_array($key, sunstreaker_get_decoration_locations($product_id), true)) continue;
    $has_compact_value = array_key_exists($key, $posted_boundaries);
    $has_legacy_value = array_key_exists($key, $_POST);
    if (!$has_compact_value && !$has_legacy_value) {
      if (!isset($boundaries[$key]) || !is_array($boundaries[$key])) {
        $boundaries[$key] = sunstreaker_sanitize_boundary_rect([], $fallback);
      }
      continue;
    }
    $raw = $has_compact_value ? $posted_boundaries[$key] : (isset($_POST[$key]) ? wp_unslash($_POST[$key]) : '');
    $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : $raw;
    $boundaries[$key] = sunstreaker_sanitize_boundary_rect($decoded, $fallback);
    update_post_meta($product_id, '_sunstreaker_'.$key.'_boundary', wp_json_encode($boundaries[$key]));
  }

  wp_send_json_success([
    'boundaries' => $boundaries,
  ]);
});
