<?php
if (!defined('ABSPATH')) exit;

function sunstreaker_get_current_product_page_id(): int {
  if (!function_exists('is_product') || !is_product()) return 0;
  return function_exists('get_queried_object_id') ? (int) get_queried_object_id() : 0;
}

add_filter('body_class', function(array $classes): array {
  $product_id = sunstreaker_get_current_product_page_id();
  if ($product_id > 0 && sunstreaker_is_enabled_for_product($product_id)) {
    $classes[] = 'sunstreaker-enabled-product';
  }
  return $classes;
});

add_filter('woocommerce_single_product_zoom_enabled', function($enabled) {
  $product_id = sunstreaker_get_current_product_page_id();
  if ($product_id > 0 && sunstreaker_is_enabled_for_product($product_id)) {
    return false;
  }
  return $enabled;
}, 20);

add_action('wp_enqueue_scripts', function(){
  $is_product  = function_exists('is_product') && is_product();
  $path = SUNSTREAKER_PATH.'assets/frontend.css';
  if (!file_exists($path)) return;
  $ver = (string) filemtime($path);
  wp_enqueue_style('sunstreaker-frontend', SUNSTREAKER_URL.'assets/frontend.css', [], $ver);

  if (function_exists('sunstreaker_font_stylesheet_url')) {
    wp_enqueue_style('sunstreaker-fonts', sunstreaker_font_stylesheet_url(), [], null);
    if (function_exists('sunstreaker_custom_font_face_css')) {
      $custom_font_face_css = trim((string) sunstreaker_custom_font_face_css());
      if ($custom_font_face_css !== '') {
        wp_add_inline_style('sunstreaker-fonts', $custom_font_face_css);
      }
    }
  }

  if (!$is_product) return;

  $product_id = function_exists('get_queried_object_id') ? (int) get_queried_object_id() : 0;
  if ($product_id <= 0 || !sunstreaker_is_enabled_for_product($product_id)) return;

  $script_path = SUNSTREAKER_PATH.'assets/frontend.js';
  if (!file_exists($script_path)) return;
  $script_ver = (string) filemtime($script_path);

  wp_enqueue_script('sunstreaker-frontend', SUNSTREAKER_URL.'assets/frontend.js', [], $script_ver, true);

  $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
  $ink_color = function_exists('sunstreaker_get_ink_color') ? sunstreaker_get_ink_color($product_id) : 'White';
  $is_variable_product = $product && is_a($product, 'WC_Product') && $product->is_type('variable');
  $base_display_price = null;
  $base_display_regular_price = null;
  if (function_exists('sunstreaker_normalize_ink_color')) {
    $ink_color = sunstreaker_normalize_ink_color($ink_color);
  }
  $use_name_number = function_exists('sunstreaker_uses_name_number') ? sunstreaker_uses_name_number($product_id) : true;
  $logos = function_exists('sunstreaker_get_logo_choices') ? sunstreaker_get_logo_choices($product_id) : [];
  $logo_locations = function_exists('sunstreaker_get_enabled_logo_location_settings') ? sunstreaker_get_enabled_logo_location_settings($product_id) : [];
  $use_logos = function_exists('sunstreaker_uses_logos') ? sunstreaker_uses_logos($product_id) : false;
  $use_right_chest_text = function_exists('sunstreaker_uses_right_chest_text') ? sunstreaker_uses_right_chest_text($product_id) : false;
  $use_front_back = function_exists('sunstreaker_uses_front_back') ? sunstreaker_uses_front_back($product_id) : false;

  if ($use_front_back) {
    $front_back_script_path = SUNSTREAKER_PATH.'assets/front-back.js';
    if (file_exists($front_back_script_path)) {
      wp_enqueue_script('sunstreaker-front-back', SUNSTREAKER_URL.'assets/front-back.js', ['sunstreaker-frontend'], (string) filemtime($front_back_script_path), true);
    }
  }

  if ($product && is_a($product, 'WC_Product') && !$is_variable_product) {
    $base_display_price = (float) wc_get_price_to_display($product);
    $regular_price_raw = $product->get_regular_price();
    $base_display_regular_price = $regular_price_raw !== ''
      ? (float) wc_get_price_to_display($product, ['price' => (float) $regular_price_raw])
      : $base_display_price;
  }

  wp_localize_script('sunstreaker-frontend', 'sunstreakerPreview', [
    'ajaxUrl' => admin_url('admin-ajax.php', 'relative'),
    'nonce' => wp_create_nonce('sunstreaker_boundaries'),
    'productId' => $product_id,
    'boundaries' => function_exists('sunstreaker_get_preview_boundaries')
      ? sunstreaker_get_preview_boundaries($product_id)
      : [],
    'defaults' => function_exists('sunstreaker_default_preview_boundaries')
      ? sunstreaker_default_preview_boundaries()
      : [],
    'canEdit' => function_exists('sunstreaker_can_edit_product_boundaries')
      ? sunstreaker_can_edit_product_boundaries($product_id)
      : false,
    'canSaveMockup' => function_exists('sunstreaker_can_edit_product_boundaries')
      ? sunstreaker_can_edit_product_boundaries($product_id)
      : false,
    'inkColor' => $ink_color,
    'fontStack' => function_exists('sunstreaker_get_font_stack_from_choice_key')
      ? sunstreaker_get_font_stack_from_choice_key('varsity_block', 'varsity_block')
      : "\"Varsity Block\",\"Freshman\",\"College\",\"Oswald\",\"Arial Black\",sans-serif",
    'rightChestFontStack' => function_exists('sunstreaker_get_right_chest_font_stack')
      ? sunstreaker_get_right_chest_font_stack($product_id)
      : (function_exists('sunstreaker_get_font_stack')
        ? sunstreaker_get_font_stack($product_id)
        : "\"Montserrat\",\"Helvetica Neue\",Helvetica,Arial,sans-serif"),
    'useNameNumber' => $use_name_number,
    'useLogos' => $use_logos,
    'useRightChestText' => $use_right_chest_text,
    'useFrontBack' => $use_front_back,
    'decorationLocations' => sunstreaker_get_decoration_locations($product_id),
    'uploadAction' => 'sunstreaker_upload_front_back_art',
    'logos' => $logos,
    'logoLocations' => array_reduce(array_keys($logo_locations), static function(array $carry, string $location_key) use ($product_id, $logo_locations): array {
      $carry[$location_key] = [
        'label' => function_exists('sunstreaker_get_logo_location_label')
          ? sunstreaker_get_logo_location_label($location_key)
          : ucwords(str_replace('_', ' ', $location_key)),
        'price' => isset($logo_locations[$location_key]['price']) ? (string) $logo_locations[$location_key]['price'] : '0.00',
        'production' => isset($logo_locations[$location_key]['production']) ? (string) $logo_locations[$location_key]['production'] : '',
        'logos' => function_exists('sunstreaker_get_logo_location_choices')
          ? sunstreaker_get_logo_location_choices($product_id, $location_key)
          : [],
      ];
      return $carry;
    }, []),
    'previewDefaults' => [
      'name' => '',
      'number' => '',
      'rightChestNameCredentials' => '',
      'rightChestDepartment' => '',
    ],
    'previewReference' => function_exists('sunstreaker_get_product_preview_reference')
      ? sunstreaker_get_product_preview_reference($product, $product_id)
      : ['width' => 1200, 'height' => 1200, 'aspect_ratio' => 1],
    'constraints' => [
      'rightChestMaxWidthIn' => function_exists('sunstreaker_right_chest_max_width_in')
        ? (float) sunstreaker_right_chest_max_width_in()
        : 4.0,
      'rightChestMinLetterHeightIn' => function_exists('sunstreaker_right_chest_min_letter_height_in')
        ? (float) sunstreaker_right_chest_min_letter_height_in()
        : 0.25,
    ],
    'liveRouting' => [
      'allowed' => function_exists('sunstreaker_allowed_decorations') ? sunstreaker_allowed_decorations($product_id) : [],
      'profile' => function_exists('sunstreaker_garment_profile') ? sunstreaker_garment_profile($product_id) : [],
    ],
    'pricing' => [
      'enabled' => true,
      'isVariableProduct' => $is_variable_product,
      'baseDisplayPrice' => $base_display_price,
      'baseDisplayRegularPrice' => $base_display_regular_price,
      'nameNumberPrice' => (float) (function_exists('sunstreaker_get_addon_price') ? sunstreaker_get_addon_price($product_id) : 0.0),
      'rightChestPrice' => (float) (function_exists('sunstreaker_get_right_chest_price') ? sunstreaker_get_right_chest_price($product_id) : 0.0),
      'frontBackPrice' => (float) (function_exists('sunstreaker_get_front_back_price') ? sunstreaker_get_front_back_price($product_id) : 0.0),
      'priceFormat' => function_exists('get_woocommerce_price_format') ? (string) get_woocommerce_price_format() : '%1$s%2$s',
      'currencySymbol' => function_exists('get_woocommerce_currency_symbol') ? (string) get_woocommerce_currency_symbol() : '$',
      'decimalSeparator' => function_exists('wc_get_price_decimal_separator') ? (string) wc_get_price_decimal_separator() : '.',
      'thousandSeparator' => function_exists('wc_get_price_thousand_separator') ? (string) wc_get_price_thousand_separator() : ',',
      'decimals' => function_exists('wc_get_price_decimals') ? (int) wc_get_price_decimals() : 2,
      'trimZeros' => (bool) apply_filters('woocommerce_price_trim_zeros', false),
    ],
    'strings' => [
      'adjust' => __('Adjust Boundaries', 'sunstreaker'),
      'saveMockup' => __('Save Mockup', 'sunstreaker'),
      'save' => __('Save Boundaries', 'sunstreaker'),
      'cancel' => __('Cancel', 'sunstreaker'),
      'saving' => __('Saving…', 'sunstreaker'),
      'savingMockup' => __('Preparing mockup…', 'sunstreaker'),
      'savedMockup' => __('Mockup downloaded.', 'sunstreaker'),
      'savedMockups' => __('Mockups downloaded.', 'sunstreaker'),
      'sharedMockups' => __('Mockups ready to save.', 'sunstreaker'),
      'saveMockupError' => __('Could not generate the mockup.', 'sunstreaker'),
      'uploadMockupError' => __('Could not save your personalized preview. Please try adding the item again.', 'sunstreaker'),
      'saved' => __('Saved', 'sunstreaker'),
      'loading' => __('Loading saved boundaries…', 'sunstreaker'),
      'loadError' => __('Could not load boundaries.', 'sunstreaker'),
      'saveError' => __('Could not save boundaries.', 'sunstreaker'),
      'noImage' => __('No product image found.', 'sunstreaker'),
      'uploadingArt' => __('Uploading artwork…', 'sunstreaker'),
      'uploadArtError' => __('Could not upload artwork.', 'sunstreaker'),
      'artUploadPending' => __('Artwork is still uploading. Please wait.', 'sunstreaker'),
      'artRemoved' => __('Artwork removed.', 'sunstreaker'),
    ],
  ]);
});

function sunstreaker_get_posted_name(): string {
  $name = isset($_POST['sunstreaker_name']) ? (string) wp_unslash($_POST['sunstreaker_name']) : '';
  $name = trim($name);
  $name = preg_replace('/\s+/', ' ', $name);
  return $name;
}

function sunstreaker_get_posted_number(): string {
  $num = isset($_POST['sunstreaker_number']) ? (string) wp_unslash($_POST['sunstreaker_number']) : '';
  $num = trim($num);
  return $num;
}

function sunstreaker_get_posted_scrubs_choice(int $product_id = 0): string {
  $raw = isset($_POST['sunstreaker_scrubs']) ? (string) wp_unslash($_POST['sunstreaker_scrubs']) : '';
  $raw = strtolower(trim($raw));
  if ($raw === 'yes' || $raw === 'no') return $raw;

  $scrub_fields = function_exists('sunstreaker_get_scrub_attributes_for_product')
    ? sunstreaker_get_scrub_attributes_for_product($product_id)
    : [];

  foreach ($scrub_fields as $field) {
    $names = [];
    if (!empty($field['input_name'])) {
      $names[] = (string) $field['input_name'];
    }
    if (!empty($field['attribute_name'])) {
      $names[] = 'attribute_'.(string) $field['attribute_name'];
    }

    foreach ($names as $name) {
      $value = isset($_POST[$name]) ? trim((string) wp_unslash($_POST[$name])) : '';
      if ($value !== '') return 'yes';
    }
  }

  return 'no';
}

function sunstreaker_get_posted_scrub_values(int $product_id = 0): array {
  $selected = [];
  $scrub_fields = function_exists('sunstreaker_get_scrub_attributes_for_product')
    ? sunstreaker_get_scrub_attributes_for_product($product_id)
    : [];

  foreach ($scrub_fields as $field_key => $field) {
    $input_name = !empty($field['input_name'])
      ? (string) $field['input_name']
      : (function_exists('sunstreaker_scrub_attribute_input_name')
        ? sunstreaker_scrub_attribute_input_name((string) $field_key)
        : 'sunstreaker_scrub_'.sanitize_key((string) $field_key));

    $raw_value = isset($_POST[$input_name]) ? (string) wp_unslash($_POST[$input_name]) : '';
    if ($raw_value === '' && !empty($field['attribute_name'])) {
      $native_input_name = 'attribute_'.(string) $field['attribute_name'];
      $raw_value = isset($_POST[$native_input_name]) ? (string) wp_unslash($_POST[$native_input_name]) : '';
    }

    $value = function_exists('sunstreaker_resolve_scrub_option_value')
      ? sunstreaker_resolve_scrub_option_value($raw_value, isset($field['options']) && is_array($field['options']) ? $field['options'] : [])
      : sanitize_text_field(trim($raw_value));

    if ($value !== '') {
      $selected[$field_key] = $value;
    }
  }

  return $selected;
}

function sunstreaker_get_posted_font_choice_key(int $product_id = 0): string {
  return 'varsity_block';
}

function sunstreaker_get_posted_right_chest_font_choice_key(int $product_id = 0): string {
  $fallback = function_exists('sunstreaker_get_right_chest_font_choice_key')
    ? sunstreaker_get_right_chest_font_choice_key($product_id)
    : 'montserrat';
  $raw = isset($_POST['sunstreaker_right_chest_font_choice']) ? (string) wp_unslash($_POST['sunstreaker_right_chest_font_choice']) : '';
  return function_exists('sunstreaker_resolve_right_chest_font_choice_key')
    ? sunstreaker_resolve_right_chest_font_choice_key($raw, $fallback)
    : sanitize_key($raw !== '' ? $raw : $fallback);
}

function sunstreaker_get_posted_logo_ids(): array {
  if (isset($_POST['sunstreaker_logo_id'])) {
    $logo_id = absint(wp_unslash($_POST['sunstreaker_logo_id']));
    return $logo_id > 0 ? [$logo_id] : [];
  }

  $raw = isset($_POST['sunstreaker_logo_ids']) ? wp_unslash($_POST['sunstreaker_logo_ids']) : [];
  if (function_exists('sunstreaker_sanitize_logo_ids')) {
    return sunstreaker_sanitize_logo_ids($raw);
  }

  if (!is_array($raw)) return [];
  return array_values(array_filter(array_map('absint', $raw)));
}

function sunstreaker_get_posted_logo_id(): int {
  $ids = sunstreaker_get_posted_logo_ids();
  return !empty($ids) ? (int) $ids[0] : 0;
}

function sunstreaker_get_posted_logo_location_choices(int $product_id = 0): array {
  $choices = [];
  $allowed_locations = function_exists('sunstreaker_get_enabled_logo_location_settings')
    ? sunstreaker_get_enabled_logo_location_settings($product_id)
    : [];
  $posted_logo_ids = isset($_POST['sunstreaker_logo_location_logo_id']) && is_array($_POST['sunstreaker_logo_location_logo_id'])
    ? wp_unslash($_POST['sunstreaker_logo_location_logo_id'])
    : [];

  foreach ($allowed_locations as $location_key => $location_settings) {
    $logo_id = isset($posted_logo_ids[$location_key]) ? trim((string) $posted_logo_ids[$location_key]) : '';
    if ($logo_id === '' && function_exists('sunstreaker_get_single_logo_location_choice')) {
      $single_choice = sunstreaker_get_single_logo_location_choice($product_id, (string) $location_key);
      $logo_id = isset($single_choice['id']) ? (string) $single_choice['id'] : '';
    }
    if ($logo_id === '') continue;

    if (function_exists('sunstreaker_is_no_design_logo_token') && sunstreaker_is_no_design_logo_token($logo_id)) {
      $choice = function_exists('sunstreaker_no_design_logo_choice') ? sunstreaker_no_design_logo_choice() : [];
    } else {
      $choice = function_exists('sunstreaker_get_logo_choice')
        ? sunstreaker_get_logo_choice($product_id, absint($logo_id))
        : [];
    }
    if (empty($choice)) continue;

    $choices[$location_key] = [
      'location_key' => $location_key,
      'location_label' => function_exists('sunstreaker_get_logo_location_label')
        ? sunstreaker_get_logo_location_label($location_key)
        : ucwords(str_replace('_', ' ', $location_key)),
      'logo_id' => $logo_id,
      'logo' => $choice,
      'price' => !empty($choice['is_no_design']) ? 0.0 : (isset($location_settings['price']) ? max(0.0, (float) $location_settings['price']) : 0.0),
      'production' => isset($location_settings['production']) ? (string) $location_settings['production'] : '',
    ];
  }

  return $choices;
}

function sunstreaker_get_posted_right_chest_name_credentials(): string {
  $value = isset($_POST['sunstreaker_right_chest_name_credentials']) ? (string) wp_unslash($_POST['sunstreaker_right_chest_name_credentials']) : '';
  $value = trim(preg_replace('/\s+/', ' ', $value));
  return function_exists('mb_substr') ? mb_substr($value, 0, 60) : substr($value, 0, 60);
}

function sunstreaker_get_posted_right_chest_department(): string {
  $value = isset($_POST['sunstreaker_right_chest_department']) ? (string) wp_unslash($_POST['sunstreaker_right_chest_department']) : '';
  $value = trim(preg_replace('/\s+/', ' ', $value));
  return function_exists('mb_substr') ? mb_substr($value, 0, 60) : substr($value, 0, 60);
}

function sunstreaker_get_posted_preview_image_url(): string {
  $url = isset($_POST['sunstreaker_preview_image_url']) ? (string) wp_unslash($_POST['sunstreaker_preview_image_url']) : '';
  $url = trim($url);
  return $url !== '' ? esc_url_raw($url) : '';
}

function sunstreaker_get_posted_preview_image_width(): int {
  return isset($_POST['sunstreaker_preview_image_width']) ? max(0, absint(wp_unslash($_POST['sunstreaker_preview_image_width']))) : 0;
}

function sunstreaker_get_posted_preview_image_height(): int {
  return isset($_POST['sunstreaker_preview_image_height']) ? max(0, absint(wp_unslash($_POST['sunstreaker_preview_image_height']))) : 0;
}

function sunstreaker_sanitize_front_back_transform($raw): array {
  if (is_string($raw)) {
    $decoded = json_decode(wp_unslash($raw), true);
    if (is_array($decoded)) $raw = $decoded;
  }

  if (!is_array($raw)) return [];
  foreach (['x', 'y', 'w', 'h'] as $key) {
    if (!array_key_exists($key, $raw)) return [];
  }

  $x = isset($raw['x']) ? (float) $raw['x'] : 0.0;
  $y = isset($raw['y']) ? (float) $raw['y'] : 0.0;
  $w = isset($raw['w']) ? (float) $raw['w'] : 1.0;
  $h = isset($raw['h']) ? (float) $raw['h'] : 1.0;

  if (!is_finite($x)) $x = 0.0;
  if (!is_finite($y)) $y = 0.0;
  if (!is_finite($w)) $w = 1.0;
  if (!is_finite($h)) $h = 1.0;

  $w = max(0.05, min(1.0, $w));
  $h = max(0.05, min(1.0, $h));
  $x = max(0.0, min(1.0 - $w, $x));
  $y = max(0.0, min(1.0 - $h, $y));

  return [
    'x' => round($x, 6),
    'y' => round($y, 6),
    'w' => round($w, 6),
    'h' => round($h, 6),
  ];
}

function sunstreaker_is_allowed_front_back_art_url(string $url): bool {
  $url = trim($url);
  if ($url === '') return false;

  $normalized = esc_url_raw($url);
  if ($normalized === '') return false;

  $uploads = wp_upload_dir(null, false);
  $baseurl = isset($uploads['baseurl']) ? trailingslashit((string) $uploads['baseurl']) : '';
  if ($baseurl === '') return false;

  return strpos($normalized, $baseurl) === 0;
}

function sunstreaker_get_posted_front_back_art_url(string $field): string {
  if ($field !== 'front' && $field !== 'back') return '';
  $key = 'sunstreaker_'.$field.'_art_url';
  $url = isset($_POST[$key]) ? (string) wp_unslash($_POST[$key]) : '';
  $url = trim($url);
  if ($url === '') return '';

  $url = esc_url_raw($url);
  if ($url === '' || !sunstreaker_is_allowed_front_back_art_url($url)) return '';

  return $url;
}

function sunstreaker_get_posted_front_back_transform(string $field): array {
  if ($field !== 'front' && $field !== 'back') return [];
  $key = 'sunstreaker_'.$field.'_transform';
  $raw = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
  return sunstreaker_sanitize_front_back_transform($raw);
}

function sunstreaker_get_posted_front_back_transform_json(string $field): string {
  $transform = sunstreaker_get_posted_front_back_transform($field);
  return !empty($transform) ? wp_json_encode($transform) : '';
}

add_action('woocommerce_before_add_to_cart_button', function(){
  global $product;
  if (!$product || !is_a($product, 'WC_Product')) return;
  $product_id = $product->get_id();
  if (!sunstreaker_is_enabled_for_product($product_id)) return;

  $posted_name = esc_attr(sunstreaker_get_posted_name());
  $posted_num  = esc_attr(sunstreaker_get_posted_number());
  $posted_logo_locations = function_exists('sunstreaker_get_posted_logo_location_choices') ? sunstreaker_get_posted_logo_location_choices($product_id) : [];
  $posted_logo_id = !empty($posted_logo_locations) ? (int) (($posted_logo_locations[array_key_first($posted_logo_locations)]['logo_id'] ?? 0)) : (function_exists('sunstreaker_get_posted_logo_id') ? sunstreaker_get_posted_logo_id() : 0);
  $posted_right_chest_name = esc_attr(function_exists('sunstreaker_get_posted_right_chest_name_credentials') ? sunstreaker_get_posted_right_chest_name_credentials() : '');
  $posted_right_chest_department = esc_attr(function_exists('sunstreaker_get_posted_right_chest_department') ? sunstreaker_get_posted_right_chest_department() : '');
  $posted_right_chest_font_choice_key = function_exists('sunstreaker_get_posted_right_chest_font_choice_key') ? sunstreaker_get_posted_right_chest_font_choice_key($product_id) : 'montserrat';
  $addon_price = sunstreaker_get_addon_price($product_id);
  $right_chest_price = function_exists('sunstreaker_get_right_chest_price') ? sunstreaker_get_right_chest_price($product_id) : 10.00;
  $front_back_price = function_exists('sunstreaker_get_front_back_price') ? sunstreaker_get_front_back_price($product_id) : 0.00;
  $ink_color   = function_exists('sunstreaker_get_ink_color') ? sunstreaker_get_ink_color($product_id) : 'White';
  $use_name_number = function_exists('sunstreaker_uses_name_number') ? sunstreaker_uses_name_number($product_id) : true;
  $use_logos   = function_exists('sunstreaker_uses_logos') ? sunstreaker_uses_logos($product_id) : false;
  $use_right_chest_text = function_exists('sunstreaker_uses_right_chest_text') ? sunstreaker_uses_right_chest_text($product_id) : false;
  $use_front_back = function_exists('sunstreaker_uses_front_back') ? sunstreaker_uses_front_back($product_id) : false;
  $scrub_fields = function_exists('sunstreaker_get_scrub_attributes_for_product') ? sunstreaker_get_scrub_attributes_for_product($product_id) : [];
  $posted_scrubs_choice = function_exists('sunstreaker_get_posted_scrubs_choice') ? sunstreaker_get_posted_scrubs_choice($product_id) : 'no';
  $posted_scrub_values = function_exists('sunstreaker_get_posted_scrub_values') ? sunstreaker_get_posted_scrub_values($product_id) : [];
  $logo_location_settings = function_exists('sunstreaker_get_enabled_logo_location_settings') ? sunstreaker_get_enabled_logo_location_settings($product_id) : [];
  $font_choices = function_exists('sunstreaker_right_chest_font_choices') ? sunstreaker_right_chest_font_choices() : [];
  $posted_front_art_url = esc_url(function_exists('sunstreaker_get_posted_front_back_art_url') ? sunstreaker_get_posted_front_back_art_url('front') : '');
  $posted_back_art_url = esc_url(function_exists('sunstreaker_get_posted_front_back_art_url') ? sunstreaker_get_posted_front_back_art_url('back') : '');
  $posted_front_transform = esc_attr(function_exists('sunstreaker_get_posted_front_back_transform_json') ? sunstreaker_get_posted_front_back_transform_json('front') : '');
  $posted_back_transform = esc_attr(function_exists('sunstreaker_get_posted_front_back_transform_json') ? sunstreaker_get_posted_front_back_transform_json('back') : '');
  $addon_label = function_exists('wc_price')
    ? wc_price($addon_price)
    : '$'.number_format($addon_price, 2, '.', '');
  $right_chest_price_label = function_exists('wc_price')
    ? wc_price($right_chest_price)
    : '$'.number_format($right_chest_price, 2, '.', '');
  $note_html = sprintf(
    __('Add your Name and Number in %1$s to the back of the garment for %2$s.', 'sunstreaker'),
    esc_html($ink_color),
    $addon_label
  );
  $logo_note_html = __('Select your designs below', 'sunstreaker');
  $right_chest_note_html = sprintf(
    __('Add your Name/Credentials/Department for %s.', 'sunstreaker'),
    $right_chest_price_label
  );
  $front_back_note_html = '';
  $mockup_builder_mode = false;

  if ($use_logos && !empty($logo_location_settings)) {
    $mockup_builder_mode = true;
    foreach ($logo_location_settings as $location_key => $location_settings) {
      $location_logo_choices = function_exists('sunstreaker_get_logo_location_choices')
        ? sunstreaker_get_logo_location_choices($product_id, $location_key)
        : [];
      if (count($location_logo_choices) !== 1) {
        $mockup_builder_mode = false;
        break;
      }
    }
  }

  if (!$mockup_builder_mode && !empty($scrub_fields)) {
    echo '<div class="sunstreaker-scrubs'.($posted_scrubs_choice === 'yes' ? ' is-active' : '').'" data-sunstreaker-scrubs>';
    echo '  <div class="sunstreaker-scrubs__header">';
    echo '    <span class="sunstreaker-scrubs__title">'.esc_html__('Scrubs', 'sunstreaker').'</span>';
    echo '    <div class="sunstreaker-scrubs__toggle" role="radiogroup" aria-label="'.esc_attr__('Scrubs', 'sunstreaker').'">';

    foreach ([
      'no' => __('No', 'sunstreaker'),
      'yes' => __('Yes', 'sunstreaker'),
    ] as $choice_key => $choice_label) {
      $input_id = 'sunstreaker_scrubs_'.$choice_key;
      echo '      <label class="sunstreaker-scrubs__toggle-option" for="'.esc_attr($input_id).'">';
      echo '        <input type="radio" class="sunstreaker-scrubs__toggle-input" id="'.esc_attr($input_id).'" name="sunstreaker_scrubs" value="'.esc_attr($choice_key).'" '.checked($posted_scrubs_choice, $choice_key, false).' />';
      echo '        <span class="sunstreaker-scrubs__toggle-label">'.esc_html($choice_label).'</span>';
      echo '      </label>';
    }

    echo '    </div>';
    echo '  </div>';
    echo '  <div class="sunstreaker-scrubs__card" data-sunstreaker-scrubs-card aria-hidden="'.($posted_scrubs_choice === 'yes' ? 'false' : 'true').'">';

    foreach ($scrub_fields as $field_key => $field) {
      $field_id = 'sunstreaker_scrub_'.sanitize_key((string) $field_key);
      $field_label = isset($field['label']) ? (string) $field['label'] : (function_exists('sunstreaker_scrub_attribute_field_label') ? sunstreaker_scrub_attribute_field_label((string) $field_key) : ucwords(str_replace('_', ' ', (string) $field_key)));
      $field_name = isset($field['input_name']) ? (string) $field['input_name'] : $field_id;
      $field_value = isset($posted_scrub_values[$field_key]) ? (string) $posted_scrub_values[$field_key] : '';
      $native_name = !empty($field['attribute_name']) ? 'attribute_'.(string) $field['attribute_name'] : '';

      echo '    <div class="sunstreaker-field sunstreaker-scrubs__field" data-scrub-field="'.esc_attr((string) $field_key).'"'.($native_name !== '' ? ' data-native-name="'.esc_attr($native_name).'"' : '').'>';
      echo '      <label for="'.esc_attr($field_id).'">'.esc_html($field_label).'</label>';
      echo '      <select class="sunstreaker-select sunstreaker-scrubs__select" id="'.esc_attr($field_id).'" name="'.esc_attr($field_name).'"'.($posted_scrubs_choice === 'yes' ? ' required' : ' disabled').' data-scrub-select="'.esc_attr((string) $field_key).'">';
      echo '        <option value="">'.esc_html(sprintf(__('Choose %s', 'sunstreaker'), $field_label)).'</option>';

      if (!empty($field['options']) && is_array($field['options'])) {
        foreach ($field['options'] as $option_label) {
          $option_label = sanitize_text_field(trim((string) $option_label));
          if ($option_label === '') continue;
          echo '        <option value="'.esc_attr($option_label).'" '.selected($field_value, $option_label, false).'>'.esc_html($option_label).'</option>';
        }
      }

      echo '      </select>';
      echo '    </div>';
    }

    echo '  </div>';
    echo '</div>';
  }

  if (!$mockup_builder_mode && $use_name_number) {
    echo '<div class="sunstreaker-fields">';
    echo '  <p class="sunstreaker-note">'.wp_kses_post($note_html).'</p>';
    echo '  <div class="sunstreaker-field">';
    echo '    <label for="sunstreaker_name">Name</label>';
    echo '    <input type="text" class="sunstreaker-text-input input-text text" id="sunstreaker_name" name="sunstreaker_name" value="'.$posted_name.'" maxlength="20" />';
    echo '  </div>';
    echo '  <div class="sunstreaker-field">';
    echo '    <label for="sunstreaker_number">Number</label>';
    echo '    <input type="text" class="sunstreaker-text-input input-text text" id="sunstreaker_number" name="sunstreaker_number" value="'.$posted_num.'" inputmode="numeric" pattern="^[0-9]{1,2}$" maxlength="2" />';
    echo '  </div>';
    echo '</div>';
  }

  echo '<input type="hidden" id="sunstreaker_preview_image_url" name="sunstreaker_preview_image_url" value="" />';
  echo '<input type="hidden" id="sunstreaker_preview_image_width" name="sunstreaker_preview_image_width" value="" />';
  echo '<input type="hidden" id="sunstreaker_preview_image_height" name="sunstreaker_preview_image_height" value="" />';
  echo '<input type="hidden" id="sunstreaker_mockup_png_url" name="sunstreaker_mockup_png_url" value="" />';
  echo '<input type="hidden" id="sunstreaker_original_art_back_png_url" name="sunstreaker_original_art_back_png_url" value="" />';

  // A multi-size order keeps each vendor variation as its own cart line while
  // sharing the design fields from this form.
  if ($product->is_type('variable')) {
    $size_variations = [];
    $size_color_variations = [];
    foreach ($product->get_children() as $variation_id) {
      $variation = wc_get_product($variation_id);
      if (!$variation || !$variation->is_purchasable() || !$variation->is_in_stock()) continue;
      $attrs = $variation->get_variation_attributes();
      $size = $attrs['attribute_size'] ?? ($attrs['attribute_pa_size'] ?? '');
      if ($size === '') continue;
      $size_variations[(string) $size] = (int) $variation_id;
      $color = $attrs['attribute_color'] ?? ($attrs['attribute_pa_color'] ?? '');
      if ($color !== '') $size_color_variations[(string) $size][(string) $color] = (int) $variation_id;
    }
    if (!empty($size_variations)) {
      echo '<div class="sunstreaker-size-quantities" data-btx-fyg-sizes><div class="sunstreaker-size-quantities__label">'.esc_html__('Quantities by size', 'sunstreaker').'</div><div class="sunstreaker-size-quantities__row sunstreaker-size-quantities__sizes">';
      foreach ($size_variations as $size => $variation_id) echo '<span>'.esc_html($size).'</span>';
      echo '</div><div class="sunstreaker-size-quantities__row sunstreaker-size-quantities__inputs">';
      foreach ($size_variations as $size => $variation_id) echo '<input type="number" min="0" step="1" value="" placeholder="0" inputmode="numeric" data-variation-id="'.esc_attr($variation_id).'" data-size-value="'.esc_attr($size).'" aria-label="'.esc_attr(sprintf(__('Quantity %s', 'sunstreaker'), $size)).'" />';
      echo '</div><div class="sunstreaker-size-quantities__total" data-btx-fyg-total>'.esc_html__('Total: 0', 'sunstreaker').'</div><input type="hidden" name="sunstreaker_size_quantities" value="" data-btx-fyg-size-payload data-variation-map="'.esc_attr(wp_json_encode($size_color_variations)).'" /></div>';
    }
  }

  if ($use_logos) {
    $has_selectable_logo_location = false;
    foreach ($logo_location_settings as $location_key => $location_settings) {
      $location_logo_choices = function_exists('sunstreaker_get_logo_location_choices')
        ? sunstreaker_get_logo_location_choices($product_id, $location_key)
        : [];
      if (count($location_logo_choices) > 1) {
        $has_selectable_logo_location = true;
        break;
      }
    }

    if ($mockup_builder_mode) {
      echo '<div class="sunstreaker-logo-fields" hidden aria-hidden="true">';
    } else {
      echo '<div class="sunstreaker-fields sunstreaker-logo-fields">';
      if ($has_selectable_logo_location) {
        echo '  <p class="sunstreaker-note">'.wp_kses_post($logo_note_html).'</p>';
      }
    }
    echo '  <input type="hidden" id="sunstreaker_logo_id" name="sunstreaker_logo_id" value="'.esc_attr((string) $posted_logo_id).'" />';
    echo '  <div class="sunstreaker-logo-location-list">';

    foreach ($logo_location_settings as $location_key => $location_settings) {
      $location_label = function_exists('sunstreaker_get_logo_location_label')
        ? sunstreaker_get_logo_location_label($location_key)
        : ucwords(str_replace('_', ' ', $location_key));
      $location_logo_choices = function_exists('sunstreaker_get_logo_location_choices')
        ? sunstreaker_get_logo_location_choices($product_id, $location_key)
        : [];
      $selected_location = $posted_logo_locations[$location_key] ?? null;
      $selected_logo_id = !empty($selected_location) ? (string) ($selected_location['logo_id'] ?? '') : '';
      $single_logo_choice = count($location_logo_choices) === 1 ? $location_logo_choices[0] : [];
      $has_single_logo_choice = !empty($single_logo_choice) && array_key_exists('id', $single_logo_choice);
      if ($selected_logo_id === '' && $has_single_logo_choice) {
        $selected_logo_id = (string) $single_logo_choice['id'];
      }
      echo '    <div class="sunstreaker-logo-location-option" data-logo-location="'.esc_attr($location_key).'">';
      echo '      <div class="sunstreaker-logo-location-option__header">';
      echo '        <span class="sunstreaker-logo-location-option__label">'.esc_html($location_label).'</span>';
      echo '      </div>';
      echo '      <div class="sunstreaker-logo-location-option__controls">';
      echo '        <select class="sunstreaker-select sunstreaker-logo-location-option__select" id="sunstreaker_logo_location_logo_id_'.esc_attr($location_key).'" name="sunstreaker_logo_location_logo_id['.esc_attr($location_key).']" data-logo-location-select="'.esc_attr($location_key).'" data-location-label="'.esc_attr($location_label).'"'.($has_single_logo_choice ? ' data-single-logo="yes" hidden tabindex="-1" aria-hidden="true"' : '').'>';
      if (!$has_single_logo_choice) {
        echo '          <option value="">'.esc_html__('No Design', 'sunstreaker').'</option>';
      }
      foreach ($location_logo_choices as $logo) {
        $logo_id = isset($logo['id']) ? (string) $logo['id'] : '';
        if ($logo_id === '') continue;
        $title = isset($logo['title']) ? (string) $logo['title'] : 'Logo '.$logo_id;
        echo '          <option value="'.esc_attr((string) $logo_id).'" '.selected($selected_logo_id, $logo_id, false).'>'.esc_html($title).'</option>';
      }
      echo '        </select>';
      if ($has_single_logo_choice) {
        echo '        <span class="sunstreaker-logo-location-option__static">'.esc_html((string) ($single_logo_choice['title'] ?? 'Logo')).'</span>';
      }
      echo '      </div>';
      echo '    </div>';
    }

    echo '  </div>';
    echo '</div>';
  }

  if (!$mockup_builder_mode && $use_right_chest_text) {
    echo '<div class="sunstreaker-fields sunstreaker-right-chest-fields">';
    echo '  <p class="sunstreaker-note">'.wp_kses_post($right_chest_note_html).'</p>';
    echo '  <div class="sunstreaker-field">';
    echo '    <label for="sunstreaker_right_chest_name_credentials">Name &amp; Credentials</label>';
    echo '    <input type="text" class="sunstreaker-text-input input-text text" id="sunstreaker_right_chest_name_credentials" name="sunstreaker_right_chest_name_credentials" value="'.$posted_right_chest_name.'" maxlength="60" placeholder="Name &amp; Credentials" />';
    echo '  </div>';
    echo '  <div class="sunstreaker-field">';
    echo '    <label for="sunstreaker_right_chest_department">Department</label>';
    echo '    <input type="text" class="sunstreaker-text-input input-text text" id="sunstreaker_right_chest_department" name="sunstreaker_right_chest_department" value="'.$posted_right_chest_department.'" maxlength="60" placeholder="Department" />';
    echo '  </div>';
    if (!empty($font_choices)) {
      echo '  <div class="sunstreaker-field">';
      echo '    <label for="sunstreaker_right_chest_font_choice">Font</label>';
      echo '    <select class="sunstreaker-select sunstreaker-font-select" id="sunstreaker_right_chest_font_choice" name="sunstreaker_right_chest_font_choice">';
      foreach ($font_choices as $choice_key => $choice) {
        $label = isset($choice['label']) ? (string) $choice['label'] : (string) $choice_key;
        $stack = isset($choice['stack']) ? (string) $choice['stack'] : '';
        echo '      <option value="'.esc_attr($choice_key).'" data-font-stack="'.esc_attr($stack).'" style="font-family:'.esc_attr($stack).';" '.selected($posted_right_chest_font_choice_key, $choice_key, false).'>'.esc_html($label).'</option>';
      }
      echo '    </select>';
      echo '  </div>';
    }
    echo '</div>';
  }

  if ($use_front_back) {
    $is_find_your_gear = function_exists('btx_fyg_enabled_for_product') && btx_fyg_enabled_for_product($product);
    echo '<div class="sunstreaker-fields sunstreaker-front-back-fields"'.($is_find_your_gear ? ' data-btx-fyg-art-stage hidden' : '').'>';
    echo '  <div class="sunstreaker-decoration-estimate" data-sunstreaker-decoration-estimate hidden aria-live="polite"></div>';
    if ($is_find_your_gear) {
      echo '  <label class="btx-fyg__one-color" data-btx-fyg-one-color hidden><input type="checkbox" name="btx_fyg_one_color" value="yes" /> '.esc_html__('Use a one-color version.', 'btx-fyg').'</label>';
      echo '  <label class="btx-fyg__fix-art"><input type="checkbox" name="btx_fyg_fix_art" value="yes" data-sunstreaker-fix-art /> '.esc_html__('Have our designers fix the art.', 'sunstreaker').'</label>';
    }

    foreach ([
      'front' => ['label' => __('Front Graphic', 'sunstreaker'), 'url' => $posted_front_art_url, 'transform' => $posted_front_transform],
      'back' => ['label' => __('Back Graphic', 'sunstreaker'), 'url' => $posted_back_art_url, 'transform' => $posted_back_transform],
    ] as $field => $config) {
      if (!in_array($field, sunstreaker_get_decoration_locations($product_id), true)) continue;
      $button_label = $config['url'] !== '' ? __('Replace design', 'sunstreaker') : __('Upload design', 'sunstreaker');
      $status_hidden = $config['url'] === '' ? ' hidden' : '';
      $thumb_markup = $config['url'] !== ''
        ? '<img class="sunstreaker-art-upload__status-thumb" src="'.esc_url($config['url']).'" alt="" loading="eager" decoding="async" />'
        : '';
      echo '  <div class="sunstreaker-field sunstreaker-art-upload" data-art-field="'.esc_attr($field).'">';
      echo '    <div class="sunstreaker-art-upload__header">';
      echo '      <label>'.esc_html($config['label']).'</label>';
      echo '      <span class="sunstreaker-art-upload__status'.($config['url'] !== '' ? ' has-thumb' : '').'" id="sunstreaker_'.esc_attr($field).'_art_status"'.$status_hidden.'>'.$thumb_markup.'<span class="sunstreaker-art-upload__status-text" hidden></span></span>';
      echo '    </div>';
      echo '    <div class="sunstreaker-art-upload__actions">';
      echo '      <input type="file" id="sunstreaker_'.esc_attr($field).'_art_file" class="sunstreaker-art-upload__input" accept="image/png, image/jpeg, image/webp" hidden />';
      echo '      <button type="button" class="button sunstreaker-art-upload__button" id="sunstreaker_'.esc_attr($field).'_art_button">'.esc_html($button_label).'</button>';
      echo '    </div>';
      echo '    <input type="hidden" id="sunstreaker_'.esc_attr($field).'_art_url" name="sunstreaker_'.esc_attr($field).'_art_url" value="'.esc_attr($config['url']).'" />';
      echo '    <input type="hidden" id="sunstreaker_'.esc_attr($field).'_transform" name="sunstreaker_'.esc_attr($field).'_transform" value="'.esc_attr($config['transform']).'" />';
      echo '  </div>';
    }

    echo '</div>';
    if ($is_find_your_gear) {
      echo '<div class="sunstreaker-quote-dialog" data-sunstreaker-quote-dialog hidden><div class="sunstreaker-quote-dialog__card" role="dialog" aria-modal="true" aria-labelledby="sunstreaker-quote-title"><header><h2 id="sunstreaker-quote-title">Request an art-fix quote</h2><button type="button" data-sunstreaker-quote-close aria-label="Close">×</button></header><div class="sunstreaker-quote-dialog__content"><p data-sunstreaker-quote-intro>Send us your artwork and garment details. We will review the design and email a quote that includes the $35 design-service fee.</p><label>Name<input type="text" name="sunstreaker_quote_name" data-sunstreaker-quote-name autocomplete="name" required></label><label>Email<input type="email" name="sunstreaker_quote_email" data-sunstreaker-quote-email autocomplete="email" required></label><label>Notes <span>(optional)</span><textarea name="sunstreaker_quote_notes" data-sunstreaker-quote-notes rows="3"></textarea></label><p class="sunstreaker-quote-dialog__error" data-sunstreaker-quote-error hidden></p></div><footer><button type="button" class="button" data-sunstreaker-quote-submit>Send request</button><button type="button" class="button" data-sunstreaker-quote-cancel>Cancel</button></footer></div></div>';
    }
  echo '<dialog class="sunstreaker-art-dialog" data-sunstreaker-art-dialog aria-labelledby="sunstreaker-art-dialog-title"><div><h2 id="sunstreaker-art-dialog-title">Artwork needs a production review</h2><p data-sunstreaker-art-dialog-message></p><button type="button" class="button" data-sunstreaker-art-dialog-close>Continue editing</button></div></dialog>';
  echo '<dialog class="sunstreaker-customize-dialog" data-sunstreaker-customize-dialog aria-labelledby="sunstreaker-customize-dialog-title"><div class="sunstreaker-customize-dialog__card"><span class="sunstreaker-customize-dialog__eyebrow">DESIGN CHECK</span><h2 id="sunstreaker-customize-dialog-title" data-sunstreaker-customize-title>Complete your garment</h2><p data-sunstreaker-customize-message>Choose a color, add a quantity, and add front or back artwork before adding this item to your cart.</p><div class="sunstreaker-customize-dialog__actions"><button type="button" class="button sunstreaker-customize-dialog__continue" data-sunstreaker-customize-continue>OK</button></div></div></dialog>';
  }
});

function sunstreaker_front_back_art_pixel_rgba($image, int $x, int $y): array {
  $rgba = imagecolorat($image, $x, $y);
  if (function_exists('imageistruecolor') && !imageistruecolor($image)) {
    $color = imagecolorsforindex($image, $rgba);
    return [
      'r' => isset($color['red']) ? (int) $color['red'] : 0,
      'g' => isset($color['green']) ? (int) $color['green'] : 0,
      'b' => isset($color['blue']) ? (int) $color['blue'] : 0,
      'a' => isset($color['alpha']) ? (int) $color['alpha'] : 0,
    ];
  }

  return [
    'r' => ($rgba >> 16) & 0xFF,
    'g' => ($rgba >> 8) & 0xFF,
    'b' => $rgba & 0xFF,
    'a' => ($rgba & 0x7F000000) >> 24,
  ];
}

function sunstreaker_front_back_art_color_close(array $a, array $b, int $threshold): bool {
  return abs((int) $a['r'] - (int) $b['r']) <= $threshold
    && abs((int) $a['g'] - (int) $b['g']) <= $threshold
    && abs((int) $a['b'] - (int) $b['b']) <= $threshold;
}

function sunstreaker_front_back_art_background_color($image, int $width, int $height): ?array {
  $threshold = 32;
  $corners = [
    sunstreaker_front_back_art_pixel_rgba($image, 0, 0),
    sunstreaker_front_back_art_pixel_rgba($image, max(0, $width - 1), 0),
    sunstreaker_front_back_art_pixel_rgba($image, 0, max(0, $height - 1)),
    sunstreaker_front_back_art_pixel_rgba($image, max(0, $width - 1), max(0, $height - 1)),
  ];
  $best = null;
  $best_count = 0;

  foreach ($corners as $candidate) {
    if ((int) $candidate['a'] >= 120) continue;
    $count = 0;
    foreach ($corners as $corner) {
      if ((int) $corner['a'] < 120 && sunstreaker_front_back_art_color_close($candidate, $corner, $threshold)) {
        $count++;
      }
    }
    if ($count > $best_count) {
      $best = $candidate;
      $best_count = $count;
    }
  }

  return $best_count >= 3 ? $best : null;
}

function sunstreaker_front_back_shell_exec_available(): bool {
  if (!function_exists('shell_exec')) return false;
  $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
  return !in_array('shell_exec', $disabled, true);
}

function sunstreaker_front_back_convert_binary(): string {
  if (!sunstreaker_front_back_shell_exec_available()) return '';
  foreach (['/usr/bin/convert', '/usr/local/bin/convert', 'convert'] as $candidate) {
    $check = $candidate === 'convert'
      ? trim((string) @shell_exec('command -v convert 2>/dev/null'))
      : (is_executable($candidate) ? $candidate : '');
    if ($check !== '') return $check;
  }
  return '';
}

function sunstreaker_knockout_front_back_edge_background($image, int $width, int $height, ?array $background): bool {
  if (!$image || !$background || $width < 2 || $height < 2 || ($width * $height) > 20000000) return false;
  // Only remove a clean, light artboard. The flood fill begins on the outside
  // edge, so enclosed white details remain intact.
  if (min((int) $background['r'], (int) $background['g'], (int) $background['b']) < 220) return false;
  if (max((int) $background['r'], (int) $background['g'], (int) $background['b']) - min((int) $background['r'], (int) $background['g'], (int) $background['b']) > 28) return false;

  imagealphablending($image, false);
  imagesavealpha($image, true);
  $seen = str_repeat("\0", $width * $height);
  $queue = new SplQueue();
  $queue->setIteratorMode(SplQueue::IT_MODE_DELETE);
  $push = static function (int $x, int $y) use (&$seen, $width, $height, $image, $background, $queue): void {
    if ($x < 0 || $y < 0 || $x >= $width || $y >= $height) return;
    $index = ($y * $width) + $x;
    if ($seen[$index] !== "\0") return;
    $pixel = sunstreaker_front_back_art_pixel_rgba($image, $x, $y);
    if ((int) $pixel['a'] >= 110 || !sunstreaker_front_back_art_color_close($pixel, $background, 48)) return;
    $seen[$index] = "\1";
    $queue->enqueue($index);
  };
  for ($x = 0; $x < $width; $x++) { $push($x, 0); $push($x, $height - 1); }
  for ($y = 1; $y < $height - 1; $y++) { $push(0, $y); $push($width - 1, $y); }
  $removed = 0;
  while (!$queue->isEmpty()) {
    $index = (int) $queue->dequeue(); $x = $index % $width; $y = intdiv($index, $width);
    $pixel = sunstreaker_front_back_art_pixel_rgba($image, $x, $y);
    imagesetpixel($image, $x, $y, (127 << 24) | ((int) $pixel['r'] << 16) | ((int) $pixel['g'] << 8) | (int) $pixel['b']);
    $removed++;
    $push($x - 1, $y); $push($x + 1, $y); $push($x, $y - 1); $push($x, $y + 1);
  }
  return $removed > 0 && $removed < $width * $height;
}

function sunstreaker_trim_front_back_art_upload(array $upload): array {
  $file = isset($upload['file']) ? (string) $upload['file'] : '';
  $type = isset($upload['type']) ? strtolower((string) $upload['type']) : '';
  $image = null;
  $width = 0;
  $height = 0;
  $min_x = PHP_INT_MAX;
  $min_y = PHP_INT_MAX;
  $max_x = -1;
  $max_y = -1;

  if ($file === '' || !is_readable($file)) return $upload;
  if ($type !== 'image/png' && $type !== 'image/webp' && $type !== 'image/jpeg' && $type !== 'image/jpg') return $upload;
  if (!function_exists('imagecreatetruecolor')) return $upload;
  if ($type === 'image/png' && !function_exists('imagecreatefrompng') && !function_exists('imagecreatefromstring')) return $upload;
  if ($type === 'image/webp' && !function_exists('imagecreatefromwebp') && !function_exists('imagecreatefromstring')) return $upload;
  if (($type === 'image/jpeg' || $type === 'image/jpg') && !function_exists('imagecreatefromjpeg') && !function_exists('imagecreatefromstring')) return $upload;

  $size = @getimagesize($file);
  $width = isset($size[0]) ? (int) $size[0] : 0;
  $height = isset($size[1]) ? (int) $size[1] : 0;
  if ($width <= 1 || $height <= 1 || ($width * $height) > 20000000) return $upload;

  if ($type === 'image/png' && function_exists('imagecreatefrompng')) {
    $image = @imagecreatefrompng($file);
  } elseif ($type === 'image/webp' && function_exists('imagecreatefromwebp')) {
    $image = @imagecreatefromwebp($file);
  } elseif (($type === 'image/jpeg' || $type === 'image/jpg') && function_exists('imagecreatefromjpeg')) {
    $image = @imagecreatefromjpeg($file);
  } elseif (function_exists('imagecreatefromstring')) {
    $bytes = @file_get_contents($file);
    $image = $bytes !== false ? @imagecreatefromstring($bytes) : false;
  }
  if (!$image) return $upload;

  $has_transparency = false;
  $background = sunstreaker_front_back_art_background_color($image, $width, $height);
  if (!$background) {
    // WebP decoders can report corner alpha differently across hosts. Fall
    // back to a direct four-corner comparison for the knockout decision.
    $candidate = sunstreaker_front_back_art_pixel_rgba($image, 0, 0);
    $corners_match = 0;
    foreach ([[0, 0], [$width - 1, 0], [0, $height - 1], [$width - 1, $height - 1]] as [$x, $y]) {
      $corner = sunstreaker_front_back_art_pixel_rgba($image, $x, $y);
      if (sunstreaker_front_back_art_color_close($corner, $candidate, 48)) $corners_match++;
    }
    if ($corners_match === 4) $background = $candidate;
  }

  if ($background && min($background['r'], $background['g'], $background['b']) >= 220) {
    $upload['sunstreaker_background'] = sunstreaker_palette_entry([$background['r'], $background['g'], $background['b']]);
  }
  // Use the outer artboard as the only knockout seed. This removes a white
  // backdrop while preserving white that is enclosed by the artwork itself.
  if (($type === 'image/png' || $type === 'image/webp' || $type === 'image/jpeg' || $type === 'image/jpg') && sunstreaker_knockout_front_back_edge_background($image, $width, $height, $background)) {
    $has_transparency = true;
    $upload['sunstreaker_background_removed'] = true;
  }

  for ($y = 0; $y < $height; $y++) {
    for ($x = 0; $x < $width; $x++) {
      $color = sunstreaker_front_back_art_pixel_rgba($image, $x, $y);
      if ((int) $color['a'] >= 120) {
        $has_transparency = true;
        break 2;
      }
    }
  }

  if (!$has_transparency && !$background) {
    imagedestroy($image);
    return $upload;
  }

  for ($y = 0; $y < $height; $y++) {
    for ($x = 0; $x < $width; $x++) {
      $color = sunstreaker_front_back_art_pixel_rgba($image, $x, $y);
      if ($has_transparency) {
        if ((int) $color['a'] >= 120) continue;
      } else {
        if (sunstreaker_front_back_art_color_close($color, $background, 32)) continue;
      }
      if ($x < $min_x) $min_x = $x;
      if ($y < $min_y) $min_y = $y;
      if ($x > $max_x) $max_x = $x;
      if ($y > $max_y) $max_y = $y;
    }
  }

  if ($max_x < $min_x || $max_y < $min_y) {
    unset($upload['sunstreaker_background_removed']);
    imagedestroy($image);
    return $upload;
  }

  $crop_w = $max_x - $min_x + 1;
  $crop_h = $max_y - $min_y + 1;
  if ($crop_w === $width && $crop_h === $height && empty($upload['sunstreaker_background_removed'])) {
    imagedestroy($image);
    return $upload;
  }

  $cropped = imagecreatetruecolor($crop_w, $crop_h);
  if (!$cropped) {
    imagedestroy($image);
    return $upload;
  }

  imagealphablending($cropped, false);
  imagesavealpha($cropped, true);
  $transparent = imagecolorallocatealpha($cropped, 0, 0, 0, 127);
  imagefilledrectangle($cropped, 0, 0, $crop_w, $crop_h, $transparent);
  imagecopy($cropped, $image, 0, 0, $min_x, $min_y, $crop_w, $crop_h);

  $saved = false;
  $target_file = $file;
  $target_url = isset($upload['url']) ? (string) $upload['url'] : '';
  // PNG is deliberate when we removed an opaque artboard: it keeps the alpha
  // channel intact for the garment preview and production asset.
  if ((!empty($upload['sunstreaker_background_removed']) || ($has_transparency && $type !== 'image/png')) && function_exists('imagepng')) {
    $directory = dirname($file);
    $target_file = trailingslashit($directory).wp_unique_filename($directory, pathinfo($file, PATHINFO_FILENAME).'-knockout.png');
    $target_url = trailingslashit(dirname($target_url)).basename($target_file);
    $saved = imagepng($cropped, $target_file);
  } elseif ($type === 'image/png' && function_exists('imagepng')) {
    $saved = imagepng($cropped, $file);
  } elseif ($type === 'image/webp' && function_exists('imagewebp')) {
    $saved = imagewebp($cropped, $file, 90);
  } elseif (($type === 'image/jpeg' || $type === 'image/jpg') && function_exists('imagejpeg')) {
    $saved = imagejpeg($cropped, $file, 92);
  }

  imagedestroy($cropped);
  imagedestroy($image);
  if (!$saved) {
    unset($upload['sunstreaker_background_removed']);
    return $upload;
  }
  if ($target_file !== $file) {
    @unlink($file);
    $upload['file'] = $target_file;
    $upload['url'] = $target_url;
    $upload['type'] = 'image/png';
    $file = $target_file;
  }
  clearstatcache(true, $file);

  $upload['sunstreaker_trim'] = [
    'x' => $min_x,
    'y' => $min_y,
    'width' => $crop_w,
    'height' => $crop_h,
    'original_width' => $width,
    'original_height' => $height,
  ];

  return $upload;
}

function sunstreaker_posted_garment_color(): array {
  return [
    'name'=>sanitize_text_field((string) wp_unslash($_POST['sunstreaker_garment_name'] ?? $_POST['btx_fyg_color'] ?? '')),
    'hex'=>sanitize_hex_color((string) wp_unslash($_POST['sunstreaker_garment_hex'] ?? '')),
  ];
}

function sunstreaker_prepare_front_back_art_report(string $url, int $product_id, string $slot, array $garment): array {
  $allowed = sunstreaker_artwork_decoration_methods($product_id);
  $analysis = sunstreaker_prepare_artwork_analysis(
    sunstreaker_artwork_analysis($url),
    sunstreaker_decoration_limits($product_id),
    $allowed,
    $garment
  );
  $transform = ['x'=>0, 'y'=>0, 'w'=>1, 'h'=>1];
  $placement = sunstreaker_detect_placement($slot, $transform, $product_id);
  foreach ([1, 12] as $quantity) {
    $report = sunstreaker_route_decoration($allowed, $quantity, $analysis['colors'], $placement, $analysis, $transform);
    $report['warnings'] = array_values(array_diff($report['warnings'], ['This image may look soft at the selected size.']));
    $analysis['reports'][$quantity] = $report;
  }
  return $analysis;
}

function sunstreaker_handle_front_back_art_upload() {
  $nonce = isset($_POST['_ajax_nonce']) ? (string) wp_unslash($_POST['_ajax_nonce']) : '';
  if (!wp_verify_nonce($nonce, 'sunstreaker_boundaries')) {
    wp_send_json_error(['message' => 'Bad nonce'], 403);
  }

  $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
  if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
    wp_send_json_error(['message' => 'Invalid product'], 400);
  }
  if (!sunstreaker_is_enabled_for_product($product_id) || !function_exists('sunstreaker_uses_front_back') || !sunstreaker_uses_front_back($product_id)) {
    wp_send_json_error(['message' => 'Front/back artwork is not enabled for this product.'], 400);
  }

  $slot = isset($_POST['slot']) ? sanitize_key((string) wp_unslash($_POST['slot'])) : '';
  if (!in_array($slot, sunstreaker_get_decoration_locations($product_id), true)) {
    wp_send_json_error(['message' => 'This artwork location is unavailable.'], 400);
  }

  if (empty($_FILES['image']['tmp_name'])) {
    wp_send_json_error(['message' => 'No artwork file received.'], 400);
  }

  require_once ABSPATH.'wp-admin/includes/file.php';
  add_filter('starscream_convert_upload_to_webp', '__return_false');
  try {
    $upload = wp_handle_upload($_FILES['image'], [
      'test_form' => false,
      'mimes' => [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
      ],
    ]);
  } finally {
    remove_filter('starscream_convert_upload_to_webp', '__return_false');
  }

  if (!empty($upload['error'])) {
    wp_send_json_error(['message' => 'Upload failed: '.$upload['error']], 500);
  }

  $upload = sunstreaker_trim_front_back_art_upload($upload);
  $size = @getimagesize((string) $upload['file']);

  if (!empty($upload['sunstreaker_background'])) {
    file_put_contents($upload['file'].'.analysis.json', wp_json_encode([
      'background'=>$upload['sunstreaker_background'],
      'removed'=>!empty($upload['sunstreaker_background_removed']),
    ]), LOCK_EX);
  }
  $url = (string) $upload['url'];
  $analysis = sunstreaker_prepare_front_back_art_report($url, $product_id, $slot, sunstreaker_posted_garment_color());

  wp_send_json_success([
    'slot' => $slot,
    'url' => esc_url_raw((string) $upload['url']),
    'width' => isset($size[0]) ? (int) $size[0] : 0,
    'height' => isset($size[1]) ? (int) $size[1] : 0,
    'trim' => isset($upload['sunstreaker_trim']) ? $upload['sunstreaker_trim'] : null,
    'backgroundRemoved' => !empty($upload['sunstreaker_background_removed']),
    'analysis' => $analysis,
  ]);
}

add_action('wp_ajax_sunstreaker_upload_front_back_art', 'sunstreaker_handle_front_back_art_upload');
add_action('wp_ajax_nopriv_sunstreaker_upload_front_back_art', 'sunstreaker_handle_front_back_art_upload');

function sunstreaker_handle_front_back_art_analysis() {
  $nonce = (string) wp_unslash($_POST['_ajax_nonce'] ?? '');
  if (!wp_verify_nonce($nonce, 'sunstreaker_boundaries')) wp_send_json_error(['message'=>'Bad nonce'], 403);
  $product_id = absint(wp_unslash($_POST['product_id'] ?? 0));
  $slot = sanitize_key((string) wp_unslash($_POST['slot'] ?? ''));
  $url = esc_url_raw((string) wp_unslash($_POST['url'] ?? ''));
  if (!$product_id || get_post_type($product_id) !== 'product' || !sunstreaker_is_enabled_for_product($product_id)) {
    wp_send_json_error(['message'=>'Invalid product'], 400);
  }
  if (!in_array($slot, sunstreaker_get_decoration_locations($product_id), true) || !sunstreaker_is_allowed_front_back_art_url($url)) {
    wp_send_json_error(['message'=>'Invalid artwork'], 400);
  }
  wp_send_json_success([
    'analysis'=>sunstreaker_prepare_front_back_art_report($url, $product_id, $slot, sunstreaker_posted_garment_color()),
  ]);
}
add_action('wp_ajax_sunstreaker_analyze_front_back_art', 'sunstreaker_handle_front_back_art_analysis');
add_action('wp_ajax_nopriv_sunstreaker_analyze_front_back_art', 'sunstreaker_handle_front_back_art_analysis');

function sunstreaker_handle_art_fix_quote_request(): void {
  if (!wp_verify_nonce((string) wp_unslash($_POST['_ajax_nonce'] ?? ''), 'sunstreaker_boundaries')) {
    wp_send_json_error(['message' => 'Your request expired. Please reload and try again.'], 403);
  }
  $product_id = absint(wp_unslash($_POST['product_id'] ?? 0));
  $product = $product_id ? wc_get_product($product_id) : false;
  $email = sanitize_email((string) wp_unslash($_POST['email'] ?? ''));
  $name = sanitize_text_field((string) wp_unslash($_POST['name'] ?? ''));
  $notes = sanitize_textarea_field((string) wp_unslash($_POST['notes'] ?? ''));
  if (!$product instanceof WC_Product || !$email || !is_email($email) || $name === '') {
    wp_send_json_error(['message' => 'Please enter your name and a valid email address.'], 400);
  }
  $payload = json_decode(wp_unslash((string) ($_POST['configuration'] ?? '{}')), true);
  $payload = is_array($payload) ? $payload : [];
  $art = [];
  foreach (sunstreaker_get_decoration_locations($product_id) as $location) {
    $url = esc_url_raw((string) ($payload['artwork'][$location] ?? ''));
    if ($url !== '' && sunstreaker_is_allowed_front_back_art_url($url)) $art[] = ucfirst($location).': '.$url;
  }
  $lines = [];
  $lines[] = 'Product: '.$product->get_name().' (#'.$product_id.')';
  $lines[] = 'Customer: '.$name.' <'.$email.'>';
  $lines[] = 'Color: '.sanitize_text_field((string) ($payload['color'] ?? 'Not selected'));
  $lines[] = 'Total pieces: '.absint($payload['total'] ?? 0);
  foreach ((array) ($payload['sizes'] ?? []) as $size => $quantity) $lines[] = 'Size '.sanitize_text_field((string) $size).': '.absint($quantity);
  $lines[] = 'Detected colors: '.absint($payload['colors'] ?? 0);
  $lines[] = 'Suggested production: '.sanitize_text_field((string) ($payload['method'] ?? 'Review required'));
  $lines[] = 'Requested service: Designer art fix; quote should include $35 design-service fee.';
  if ($notes !== '') $lines[] = "Customer notes:\n".$notes;
  if ($art) $lines[] = "Uploaded artwork:\n".implode("\n", $art);
  $body = "A customer requested a Bear Traxs designer art-fix quote.\n\n".implode("\n", $lines)."\n\nPlease review the artwork and send the customer a quote through Rumble.\n\nThis request does not charge the customer.";
  $sent = wp_mail(get_option('admin_email'), 'Art-fix quote request — '.$product->get_name(), $body, ['Reply-To: '.$name.' <'.$email.'>']);
  if (!$sent) wp_send_json_error(['message' => 'We could not send the request. Please try again or call the shop.'], 500);
  wp_send_json_success(['message' => 'We’ve received it and will send your quote shortly.']);
}
add_action('wp_ajax_sunstreaker_art_fix_quote', 'sunstreaker_handle_art_fix_quote_request');
add_action('wp_ajax_nopriv_sunstreaker_art_fix_quote', 'sunstreaker_handle_art_fix_quote_request');

function sunstreaker_handle_mockup_nonce() {
  $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
  if ($product_id <= 0 || get_post_type($product_id) !== 'product' || !sunstreaker_is_enabled_for_product($product_id)) {
    wp_send_json_error(['message' => 'Invalid product'], 400);
  }

  // The public product page already exposes this nonce. Refresh it when a
  // shopper submits a page left open past the nonce lifetime.
  nocache_headers();
  wp_send_json_success(['nonce' => wp_create_nonce('sunstreaker_boundaries')]);
}

add_action('wp_ajax_sunstreaker_mockup_nonce', 'sunstreaker_handle_mockup_nonce');
add_action('wp_ajax_nopriv_sunstreaker_mockup_nonce', 'sunstreaker_handle_mockup_nonce');

function sunstreaker_handle_generated_mockup_asset_upload() {
  $nonce = isset($_POST['_ajax_nonce']) ? (string) wp_unslash($_POST['_ajax_nonce']) : '';
  if (!wp_verify_nonce($nonce, 'sunstreaker_boundaries')) {
    wp_send_json_error(['message' => 'Bad nonce'], 403);
  }

  $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
  if ($product_id <= 0 || get_post_type($product_id) !== 'product' || !sunstreaker_is_enabled_for_product($product_id)) {
    wp_send_json_error(['message' => 'Invalid product'], 400);
  }

  $kind = isset($_POST['kind']) ? sanitize_key((string) wp_unslash($_POST['kind'])) : '';
  if ($kind !== 'mockup' && $kind !== 'original_back') {
    wp_send_json_error(['message' => 'Invalid generated asset kind.'], 400);
  }

  $upload_error = isset($_FILES['image']['error']) ? (int) $_FILES['image']['error'] : UPLOAD_ERR_NO_FILE;
  if ($upload_error === UPLOAD_ERR_INI_SIZE || $upload_error === UPLOAD_ERR_FORM_SIZE) {
    wp_send_json_error([
      'code' => 'mockup_upload_too_large',
      'message' => 'The personalized preview exceeds the server upload limit.',
    ], 413);
  }
  if ($upload_error !== UPLOAD_ERR_OK || empty($_FILES['image']['tmp_name'])) {
    wp_send_json_error(['message' => 'No generated image received.'], 400);
  }

  add_filter('upload_dir', 'sunstreaker_generated_mockup_asset_upload_dir');
  require_once ABSPATH.'wp-admin/includes/file.php';
  $upload = wp_handle_upload($_FILES['image'], [
    'test_form' => false,
    'mimes' => [
      'png' => 'image/png',
    ],
  ]);
  remove_filter('upload_dir', 'sunstreaker_generated_mockup_asset_upload_dir');

  if (!empty($upload['error'])) {
    wp_send_json_error(['message' => 'Upload failed: '.$upload['error']], 500);
  }

  $size = @getimagesize((string) $upload['file']);
  wp_send_json_success([
    'kind' => $kind,
    'url' => esc_url_raw((string) $upload['url']),
    'width' => isset($size[0]) ? (int) $size[0] : 0,
    'height' => isset($size[1]) ? (int) $size[1] : 0,
  ]);
}

function sunstreaker_generated_mockup_asset_upload_dir(array $uploads): array {
  $subdir = '/sunstreaker-generated-assets/'.gmdate('Y/m');
  $uploads['path'] = trailingslashit((string) $uploads['basedir']).ltrim($subdir, '/');
  $uploads['url'] = trailingslashit((string) $uploads['baseurl']).ltrim($subdir, '/');
  $uploads['subdir'] = $subdir;
  return $uploads;
}

add_action('wp_ajax_sunstreaker_upload_generated_mockup_asset', 'sunstreaker_handle_generated_mockup_asset_upload');
add_action('wp_ajax_nopriv_sunstreaker_upload_generated_mockup_asset', 'sunstreaker_handle_generated_mockup_asset_upload');
