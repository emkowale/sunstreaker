<?php
if (!defined('ABSPATH')) exit;

/*
 * Live decoration routing and estimating.  Product meta is deliberately the
 * source of truth for non-standard garments; the small standard-code map is a
 * safe starting default while the catalogue is being migrated from the sheet.
 */
function sunstreaker_decoration_method_choices(): array {
  return [
    'screen print' => 'Screen Print',
    'dtg' => 'DTG',
    'dtf' => 'DTF',
    'embroidery' => 'Embroidery',
    'cut vinyl' => 'Cut Vinyl',
    'uv' => 'UV',
  ];
}

function sunstreaker_normalize_decoration_methods($raw): array {
  $raw = is_array($raw) ? implode(',', $raw) : (string) $raw;
  $parts = preg_split('/[,;|]+/', strtolower($raw));
  $aliases = ['screenprint' => 'screen print', 'screen printing' => 'screen print'];
  $out = [];
  foreach ($parts as $part) {
    $part = trim($part);
    $part = $aliases[$part] ?? $part;
    if (isset(sunstreaker_decoration_method_choices()[$part]) && !in_array($part, $out, true)) $out[] = $part;
  }
  return $out;
}

function sunstreaker_allowed_decorations(int $product_id): array {
  $settings_id = function_exists('sunstreaker_get_settings_product_id') ? sunstreaker_get_settings_product_id($product_id) : $product_id;
  $stored = get_post_meta($settings_id, '_sunstreaker_allowed_decorations', true);
  $methods = sunstreaker_normalize_decoration_methods($stored);
  $mode = get_post_meta($settings_id, '_sunstreaker_decoration_source', true);
  if ($mode === 'override' || ($mode === '' && $methods)) return $methods;
  $code = strtoupper(trim((string) get_post_meta($settings_id, '_btx_standard_product_code', true)));
  $standard = [
    'GD210' => 'screen print,dtf,dtg', 'GD5000B' => 'screen print,dtf,dtg',
    'GD18000' => 'screen print,dtf,dtg', 'GD18000B' => 'screen print,dtf,dtg',
    'GD18500' => 'screen print,dtf,dtg', 'GD18500B' => 'screen print,dtf,dtg',
    'YP1500KC' => 'embroidery', 'JZ978MPR' => 'embroidery', 'GD18100' => 'embroidery', 'LB711' => 'embroidery',
  ];
  return sunstreaker_normalize_decoration_methods($standard[$code] ?? '');
}

function sunstreaker_artwork_decoration_methods(int $product_id): array {
  $methods = sunstreaker_allowed_decorations($product_id);
  $settings_id = sunstreaker_get_settings_product_id($product_id);
  if ($methods || get_post_meta($settings_id, '_sunstreaker_decoration_source', true) === 'override') return $methods;
  return sunstreaker_normalize_decoration_methods(sunstreaker_get_feature_production_method($product_id, 'front_back'));
}

function sunstreaker_garment_profile(int $product_id, string $size = ''): array {
  $p = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
  $name = strtolower(trim(($p && method_exists($p, 'get_name') ? $p->get_name() : '').' '.get_post_meta($product_id, '_btx_standard_product_code', true)));
  $youth = preg_match('/\byouth\b|\b(gd5000b|gd18000b|gd18500b)\b/', $name) || preg_match('/^y/', trim($size));
  $headwear = preg_match('/hat|cap|beanie/', $name);
  $bottom = preg_match('/pant|short|jogger/', $name);
  if ($headwear) return ['kind' => 'headwear', 'label' => 'hat / beanie', 'chest' => [4.5, 2.25], 'full' => [4.5, 2.25], 'sleeve' => [0, 0]];
  if ($bottom) return ['kind' => $youth ? 'youth bottom' : 'adult bottom', 'label' => $youth ? 'youth bottoms' : 'adult bottoms', 'chest' => [$youth ? 3 : 4, $youth ? 3.5 : 4.5], 'full' => [$youth ? 7 : 9, $youth ? 9 : 11], 'sleeve' => [$youth ? 2.75 : 3.5, $youth ? 3.25 : 4]];
  return ['kind' => $youth ? 'youth apparel' : 'adult apparel', 'label' => $youth ? 'youth apparel' : 'adult apparel', 'chest' => [$youth ? 3.5 : 4.5, $youth ? 3.5 : 4.5], 'full' => [$youth ? 8 : 11, $youth ? 10 : 13], 'sleeve' => [$youth ? 2.75 : 3.5, $youth ? 3.25 : 4]];
}

function sunstreaker_color_label(int $r, int $g, int $b): string {
  $named = [
    'Black'=>[17,17,17], 'White'=>[245,245,245], 'Gray'=>[128,128,128],
    'Red'=>[198,40,40], 'Dark Red'=>[128,24,32], 'Orange'=>[239,108,20],
    'Gold'=>[224,171,24], 'Yellow'=>[245,211,40], 'Green'=>[45,130,70],
    'Teal'=>[31,139,139], 'Blue'=>[42,92,170], 'Navy'=>[25,43,77],
    'Purple'=>[103,58,147], 'Pink'=>[225,112,155], 'Brown'=>[108,67,42],
  ];
  $lab = sunstreaker_lab([$r, $g, $b]);
  $best = 'Custom color'; $distance = PHP_FLOAT_MAX;
  foreach ($named as $name => $rgb) {
    $d = sunstreaker_color_distance($lab, sunstreaker_lab($rgb));
    if ($d < $distance) { $distance = $d; $best = $name; }
  }
  return $best;
}

function sunstreaker_lab(array $rgb): array {
  [$r, $g, $b] = array_map(static function ($channel) {
    $value = $channel / 255;
    return $value <= .04045 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4;
  }, array_values($rgb));
  $x = (.4124564 * $r + .3575761 * $g + .1804375 * $b) / .95047;
  $y = .2126729 * $r + .7151522 * $g + .0721750 * $b;
  $z = (.0193339 * $r + .1191920 * $g + .9503041 * $b) / 1.08883;
  [$x, $y, $z] = array_map(static fn($v) => $v > .008856 ? $v ** (1/3) : 7.787 * $v + 16/116, [$x, $y, $z]);
  return [116 * $y - 16, 500 * ($x - $y), 200 * ($y - $z)];
}

function sunstreaker_color_distance(array $a, array $b): float {
  return sqrt(($a[0] - $b[0]) ** 2 + ($a[1] - $b[1]) ** 2 + ($a[2] - $b[2]) ** 2);
}

function sunstreaker_palette_entry(array $rgb, int $count = 0): array {
  [$r, $g, $b] = $rgb;
  return ['name'=>sunstreaker_color_label($r, $g, $b), 'hex'=>sprintf('#%02X%02X%02X', $r, $g, $b), 'weight'=>$count];
}

function sunstreaker_palette_lab(array $entry): array {
  $hex = ltrim((string) ($entry['hex'] ?? ''), '#');
  if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) return [0.0, 0.0, 0.0];
  return sunstreaker_lab(array_map('hexdec', str_split($hex, 2)));
}

function sunstreaker_lab_hue(array $lab): float {
  $degrees = rad2deg(atan2($lab[2], $lab[1]));
  return $degrees < 0 ? $degrees + 360 : $degrees;
}

function sunstreaker_hue_distance(float $a, float $b): float {
  $distance = abs($a - $b);
  return min($distance, 360 - $distance);
}

function sunstreaker_garment_color(array $input): array {
  $name = sanitize_text_field((string) ($input['name'] ?? ''));
  $hex = strtoupper((string) sanitize_hex_color((string) ($input['hex'] ?? '')));
  if ($hex === '') $hex = '#777777';
  $rgb = array_map('hexdec', str_split(substr($hex, 1), 2));
  $linear = array_map(static function ($channel) {
    $value = $channel / 255;
    return $value <= .04045 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4;
  }, $rgb);
  $luminance = .2126 * $linear[0] + .7152 * $linear[1] + .0722 * $linear[2];
  return [
    'name'=>$name,
    'hex'=>$hex,
    'luminance'=>$luminance,
    'needs_underbase'=>$luminance < .62,
    'is_white'=>min($rgb) >= 232 && max($rgb) - min($rgb) <= 20,
  ];
}

function sunstreaker_artwork_analysis(string $url): array {
  static $cache = [];
  if (isset($cache[$url])) return $cache[$url];
  $fallback = [
    'colors'=>0, 'coverage'=>0, 'complexity'=>0, 'width'=>0, 'height'=>0,
    'reliable'=>false, 'detected_palette'=>[], 'background_detected'=>null,
    'background_removed'=>false, 'transparency_retained'=>false,
    'analysis_version'=>'3.0',
  ];
  if (!sunstreaker_is_allowed_front_back_art_url($url)) return $fallback;
  $uploads = wp_upload_dir();
  $path = trailingslashit($uploads['basedir']).rawurldecode(substr($url, strlen(trailingslashit($uploads['baseurl']))));
  $path = realpath($path);
  $directory = realpath($uploads['basedir']);
  if (!$path || !$directory || strpos($path, trailingslashit($directory)) !== 0) return $fallback;
  $size = @getimagesize($path);
  if (!$size || $size[0] * $size[1] > 20000000) return $fallback;
  [$width, $height] = $size;
  $provenance = json_decode((string) @file_get_contents($path.'.analysis.json', false, null, 0, 1024), true);
  $result = array_replace($fallback, [
    'width'=>$width, 'height'=>$height,
    'background_detected'=>$provenance['background'] ?? null,
    'background_removed'=>!empty($provenance['removed']),
  ]);
  $step = max(1, (int) ceil(max($width, $height) / 180));
  $columns = (int) ceil($width / $step);
  $rows = (int) ceil($height / $step);
  $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) @file_get_contents($path)) : false;
  $raw = '';
  if (!$image && ($convert = sunstreaker_front_back_convert_binary())) {
    $geometry = $columns.'x'.$rows.'!';
    $raw = (string) shell_exec(escapeshellarg($convert).' '.escapeshellarg($path).' -sample '.escapeshellarg($geometry).' -alpha on -depth 8 rgba:- 2>/dev/null');
  }
  if (!$image && strlen($raw) !== $rows * $columns * 4) return $result;
  $samples = [];
  $quantized = false;
  $previous_row = [];
  $coverage = $edges = $used = 0;
  $transparency = $partial = false;
  for ($y = 0; $y < $rows; $y++) {
    $left = null;
    for ($x = 0; $x < $columns; $x++) {
      if ($image) {
        $pixel = sunstreaker_front_back_art_pixel_rgba($image, min($width - 1, $x * $step + intdiv($step, 2)), min($height - 1, $y * $step + intdiv($step, 2)));
        $rgb = [$pixel['r'], $pixel['g'], $pixel['b']];
        $opacity = 1 - $pixel['a'] / 127;
      } else {
        $offset = ($y * $columns + $x) * 4;
        $rgb = [ord($raw[$offset]), ord($raw[$offset + 1]), ord($raw[$offset + 2])];
        $opacity = ord($raw[$offset + 3]) / 255;
      }
      $coverage += $opacity;
      $transparency = $transparency || $opacity < 1;
      $partial = $partial || ($opacity > .1 && $opacity < .9);
      $key = null;
      if ($opacity >= .15) {
        $key = ($rgb[0] >> 3) * 1024 + ($rgb[1] >> 3) * 32 + ($rgb[2] >> 3);
        if (!isset($samples[$key])) $samples[$key] = ['rgb'=>$rgb, 'count'=>0];
        $quantized = $quantized || $samples[$key]['rgb'] !== $rgb;
        $samples[$key]['count']++;
        $used++;
      }
      if ($x && $left !== $key) $edges++;
      if ($y && $previous_row[$x] !== $key) $edges++;
      $previous_row[$x] = $left = $key;
    }
  }
  if ($image) imagedestroy($image);
  uasort($samples, static fn($a, $b) => $b['count'] <=> $a['count']);
  $clusters = [];
  $cleaned = $quantized;
  $shade_merges = [];
  foreach ($samples as $sample) {
    // Aggregate nearby samples first so a continuous gradient does not disappear as isolated shades.
    $lab = sunstreaker_lab($sample['rgb']);
    $nearest = null;
    $distance = 9.0;
    foreach ($clusters as $index => $cluster) {
      $delta = sunstreaker_color_distance($lab, $cluster['lab']);
      if ($delta < $distance) {
        $distance = $delta;
        $nearest = $index;
      }
    }
    if ($nearest !== null) {
      if ($sample['count'] >= $used * .015 && count($shade_merges) < 12) {
        $shade_merges[] = [
          'from'=>sunstreaker_palette_entry($sample['rgb']),
          'to'=>sunstreaker_palette_entry($clusters[$nearest]['rgb']),
        ];
      }
      $clusters[$nearest]['count'] += $sample['count'];
      $cleaned = true;
    } else {
      $clusters[] = $sample + ['lab'=>$lab];
    }
  }
  usort($clusters, static fn($a, $b) => $b['count'] <=> $a['count']);
  $significant = array_values(array_filter($clusters, static fn($cluster) => $cluster['count'] >= max(2, $used * .001)));
  if (!$significant && $clusters) $significant = [$clusters[0]];
  $cleaned = $cleaned || count($significant) < count($clusters);
  $clusters = $significant;
  $palette = array_map(static fn($cluster) => sunstreaker_palette_entry($cluster['rgb'], $cluster['count']), $clusters);
  return $cache[$url] = array_replace($result, [
    'colors'=>count($palette), 'source_colors'=>count($palette),
    'detected_palette'=>$palette, 'palette_cleanup'=>$cleaned, 'shade_merging_map'=>$shade_merges,
    'coverage'=>$coverage / ($columns * $rows), 'complexity'=>min(1, $edges / max(1, $used * .45)),
    'transparency_retained'=>$transparency,
    'partial_transparency'=>$partial, 'reliable'=>true,
  ]);
}

function sunstreaker_decoration_limits(int $product_id): array {
  $id = sunstreaker_get_settings_product_id($product_id);
  $threads = (int) get_post_meta($id, '_sunstreaker_thread_color_limit', true);
  $inks = (int) get_post_meta($id, '_sunstreaker_screen_color_limit', true);
  return ['threads'=>max(1, min(12, $threads ?: 5)), 'inks'=>max(1, min(6, $inks ?: 6))];
}

function sunstreaker_proposed_palette(array $palette, int $limit, bool $screen): array {
  $colors = [];
  foreach ($palette as $entry) {
    $hex = $entry['hex'];
    $rgb = array_map('hexdec', str_split(substr($hex, 1), 2));
    $colors[] = ['color'=>$entry, 'lab'=>sunstreaker_lab($rgb), 'sources'=>[]];
  }
  while (count($colors) > 1) {
    $pair = null;
    $best = $screen ? 14.0 : INF;
    if (!$screen && count($colors) <= $limit) break;
    foreach ($colors as $i => $a) {
      for ($j = $i + 1; $j < count($colors); $j++) {
        $delta = sunstreaker_color_distance($a['lab'], $colors[$j]['lab']);
        if ($delta < $best) {
          $best = $delta;
          $pair = [$i, $j];
        }
      }
    }
    if ($pair === null) break;
    [$i, $j] = $pair;
    $colors[$i]['sources'] = array_merge($colors[$i]['sources'], [$colors[$j]['color']], $colors[$j]['sources']);
    array_splice($colors, $j, 1);
  }
  $map = [];
  foreach ($colors as $color) {
    if ($color['sources']) $map[] = ['from'=>array_merge([$color['color']], $color['sources']), 'to'=>$color['color']];
  }
  return ['palette'=>array_column($colors, 'color'), 'merges'=>$map];
}

function sunstreaker_screen_palette(array $palette, int $limit, array $garment = []): array {
  usort($palette, static fn($a, $b) => (int) ($b['weight'] ?? 0) <=> (int) ($a['weight'] ?? 0));
  $total = max(1, array_sum(array_map(static fn($entry) => (int) ($entry['weight'] ?? 0), $palette)));
  $groups = [];

  foreach ($palette as $entry) {
    $lab = sunstreaker_palette_lab($entry);
    $chroma = hypot($lab[1], $lab[2]);
    $hue = sunstreaker_lab_hue($lab);
    $weight = max(0, (int) ($entry['weight'] ?? 0));
    $best = null;
    $best_distance = PHP_FLOAT_MAX;

    foreach ($groups as $index => $group) {
      $group_lab = $group['lab'];
      $group_chroma = $group['chroma'];
      $distance = sunstreaker_color_distance($lab, $group_lab);
      $same_neutral = $chroma < 14 && $group_chroma < 14 && (
        ($lab[0] >= 82 && $group_lab[0] >= 82)
        || ($lab[0] <= 28 && $group_lab[0] <= 28)
        || abs($lab[0] - $group_lab[0]) <= 13
      );
      $edge_or_shade = $weight / $total < .09 || $weight < $group['weight'] * .18;
      $white_edge = $edge_or_shade
        && $lab[0] >= 78 && $chroma < 32
        && $group_lab[0] >= 82 && $group_chroma < 14;
      $same_hue = $chroma >= 14 && $group_chroma >= 14
        && sunstreaker_hue_distance($hue, $group['hue']) <= 24;
      $same_spot = $same_neutral || $white_edge || ($same_hue && ($distance <= 24 || $edge_or_shade));
      if ($same_spot && $distance < $best_distance) {
        $best = $index;
        $best_distance = $distance;
      }
    }

    if ($best === null) {
      $groups[] = [
        'color'=>$entry,
        'lab'=>$lab,
        'chroma'=>$chroma,
        'hue'=>$hue,
        'weight'=>$weight,
        'sources'=>[],
      ];
      continue;
    }
    $groups[$best]['sources'][] = $entry;
    $groups[$best]['weight'] += $weight;
  }

  $garment = sunstreaker_garment_color($garment);
  $white_index = null;
  foreach ($groups as $index => $group) {
    if ($group['lab'][0] >= 82 && $group['chroma'] < 14) {
      $white_index = $index;
      $groups[$index]['color']['name'] = 'White';
      $groups[$index]['color']['hex'] = '#FFFFFF';
      break;
    }
  }
  $underbase_added = false;
  if ($garment['needs_underbase']) {
    if ($white_index === null) {
      $white = ['name'=>'White underbase', 'hex'=>'#FFFFFF', 'weight'=>0];
      array_unshift($groups, [
        'color'=>$white,
        'lab'=>sunstreaker_palette_lab($white),
        'chroma'=>0.0,
        'hue'=>0.0,
        'weight'=>0,
        'sources'=>[],
      ]);
    } else {
      $groups[$white_index]['color']['name'] = 'White / underbase';
    }
    $underbase_added = true;
  } elseif ($white_index !== null && $garment['is_white']) {
    // On a white garment, white parts of simple spot art can use the garment as a knockout.
    array_splice($groups, $white_index, 1);
  }

  $map = [];
  foreach ($groups as $group) {
    if ($group['sources']) {
      $map[] = ['from'=>array_merge([$group['color']], $group['sources']), 'to'=>$group['color']];
    }
  }
  $count = count($groups);
  return [
    'palette'=>array_column($groups, 'color'),
    'merges'=>$map,
    'count'=>$count,
    'within_limit'=>$count > 0 && $count <= $limit,
    'underbase_added'=>$underbase_added,
    'garment'=>$garment,
    'reduction'=>'confident spot-color consolidation',
  ];
}

function sunstreaker_prepare_artwork_analysis(array $analysis, array $limits, array $allowed, array $garment = []): array {
  $palette = $analysis['detected_palette'] ?? [];
  if (!$garment && !empty($analysis['garment'])) $garment = (array) $analysis['garment'];
  $analysis['garment'] = sunstreaker_garment_color($garment);
  $analysis['limits'] = $limits;
  // Work on a bounded set of representative colors for photographic artwork.
  // An over-limit palette can never qualify for screen print through truncation.
  $candidates = array_slice($palette, 0, 32);
  $analysis['screen'] = in_array('screen print', $allowed, true)
    ? sunstreaker_screen_palette($candidates, $limits['inks'], $analysis['garment'])
    : ['palette'=>[], 'merges'=>[], 'count'=>0, 'within_limit'=>false];
  if (count($palette) > count($candidates)) {
    $analysis['screen']['count'] += count($palette) - count($candidates);
    $analysis['screen']['within_limit'] = false;
  }
  $analysis['embroidery'] = in_array('embroidery', $allowed, true) ? sunstreaker_proposed_palette($candidates, $limits['threads'], false) : ['palette'=>[], 'merges'=>[]];
  if ($analysis['embroidery']['palette'] && count($palette) > count($candidates)) {
    $final = array_map(static function ($entry) {
      return sunstreaker_lab(array_map('hexdec', str_split(substr($entry['hex'], 1), 2)));
    }, $analysis['embroidery']['palette']);
    $extra = [];
    foreach (array_slice($palette, count($candidates)) as $entry) {
      $lab = sunstreaker_lab(array_map('hexdec', str_split(substr($entry['hex'], 1), 2)));
      $distances = array_map(static fn($target) => sunstreaker_color_distance($lab, $target), $final);
      $extra[array_search(min($distances), $distances, true)][] = $entry;
    }
    foreach ($extra as $index => $entries) {
      $to = $analysis['embroidery']['palette'][$index];
      $analysis['embroidery']['merges'][] = ['from'=>array_merge([$to], $entries), 'to'=>$to];
    }
  }
  $analysis['stitch_coefficients'] = [
    'fill'=>1050 * (float) ($analysis['coverage'] ?? .35) * 1.16,
    'outline'=>110 + 170 * (float) ($analysis['complexity'] ?? 0),
    'overhead'=>180,
    'change'=>90,
  ];
  return $analysis;
}

function sunstreaker_detect_placement(string $field, array $transform, int $product_id, string $size = ''): array {
  $profile = sunstreaker_garment_profile($product_id, $size);
  $w = max(.01, (float)($transform['w'] ?? 1)); $h = max(.01, (float)($transform['h'] ?? 1));
  $cx = (float)($transform['x'] ?? 0) + $w/2; $cy = (float)($transform['y'] ?? 0) + $h/2;
  if ($profile['kind'] === 'headwear') return ['key' => 'headwear', 'label' => ucfirst($field).' of hat / beanie', 'max' => $profile['full']];
  if ($field === 'back') return ['key' => 'back', 'label' => 'Full back', 'max' => $profile['full']];
  if ($w <= .48 && $h <= .48 && $cy < .58) {
    return $cx < .5 ? ['key'=>'left_chest','label'=>'Left chest','max'=>$profile['chest']] : ['key'=>'right_chest','label'=>'Right chest','max'=>$profile['chest']];
  }
  return ['key' => 'front', 'label' => 'Full front', 'max' => $profile['full']];
}

function sunstreaker_route_decoration(array $allowed, int $quantity, int $colors, array $placement, array $analysis, array $transform): array {
  $allowed = sunstreaker_normalize_decoration_methods($allowed);
  $limits = $analysis['limits'] ?? ['threads'=>5, 'inks'=>6];
  if (!isset($analysis['screen'])) $analysis = sunstreaker_prepare_artwork_analysis($analysis, $limits, $allowed);
  $ink_count = $analysis['screen']['count'];
  $over_limit = empty($analysis['screen']['within_limit']);
  $method = '';
  $reason = '';
  if (count($allowed) === 1 && $allowed[0] !== 'screen print') $method = $allowed[0];
  elseif ($quantity >= 12 && in_array('screen print', $allowed, true) && !$over_limit && $ink_count > 0) $method = 'screen print';
  elseif ($quantity < 12 && in_array('dtg', $allowed, true) && !$over_limit) $method = 'dtg';
  elseif (in_array('dtf', $allowed, true)) $method = 'dtf';
  elseif (in_array('dtg', $allowed, true)) $method = 'dtg';
  elseif (in_array('embroidery', $allowed, true)) $method = 'embroidery';
  if (in_array('screen print', $allowed, true) && $method !== 'screen print') {
    if ($over_limit) $reason = 'This artwork exceeds the '.$limits['inks'].'-ink screen-print limit.';
    elseif ($quantity < 12) $reason = 'Screen printing is available for 12 pieces or more.';
  }
  $embroidery = $method === 'embroidery';
  $screen = $method === 'screen print';
  $full_color = in_array($method, ['dtf', 'dtg'], true);
  $production = $analysis[$method === 'screen print' ? 'screen' : $method] ?? ['palette'=>[], 'merges'=>[]];
  $palette = $production['palette'];
  $production_count = ($embroidery || $screen) ? count($palette) : null;
  $width = $placement['max'][0] * min(1, (float) ($transform['w'] ?? 1));
  $height = $placement['max'][1] * min(1, (float) ($transform['h'] ?? 1));
  if (!empty($analysis['width']) && !empty($analysis['height'])) {
    $aspect = $analysis['width'] / $analysis['height'];
    $width = min($width, $height * $aspect);
    $height = min($height, $width / $aspect);
  }
  $coefficients = $analysis['stitch_coefficients'];
  $stitches = $embroidery && $production_count ? (int) max(350, min(50000, round(
    $width * $height * $coefficients['fill'] + ($width + $height) * $coefficients['outline']
      + ($production_count - 1) * $coefficients['change'] + $coefficients['overhead']
  ))) : 0;
  $warnings = [];
  if (empty($analysis['reliable']) || !$colors) $warnings[] = 'Artwork colors need production review.';
  if (!$method) $warnings[] = 'This artwork and quantity need a production review.';
  if ($embroidery && $production['merges']) $warnings[] = 'Review the proposed thread colors before adding to cart.';
  if ($full_color && min(($analysis['width'] ?? 0) / $width, ($analysis['height'] ?? 0) / $height) < 150) $warnings[] = 'This image may look soft at the selected size.';
  if ($full_color && !empty($analysis['partial_transparency'])) $warnings[] = 'Semi-transparent edges may print differently on the garment.';
  if ($full_color && ($analysis['complexity'] ?? 0) > .65) $warnings[] = 'Small details may need production review.';
  if (!empty($analysis['background_detected']) && empty($analysis['background_removed'])) $warnings[] = 'An outer background was detected and retained. Check the preview.';
  $actions = [];
  if (!empty($analysis['background_removed'])) $actions[] = 'The '.strtolower($analysis['background_detected']['name'] ?? 'outer').' background was removed.';
  if (!empty($analysis['palette_cleanup'])) $actions[] = 'Minor raster shades were consolidated in the detected palette.';
  if ($screen && !empty($analysis['screen']['underbase_added'])) {
    $actions[] = 'A white underbase is included for the selected garment color.';
  }
  return [
    'method'=>$method, 'reason'=>$reason, 'colors'=>$production_count ?? $colors, 'source_colors'=>$colors,
    'original_meaningful_color_count'=>$colors, 'detected_palette'=>$analysis['detected_palette'] ?? [],
    'production_color_count'=>$production_count, 'production_palette'=>$palette, 'color_merging_map'=>$production['merges'],
    'shade_merging_map'=>$analysis['shade_merging_map'] ?? [],
    'representative_palette'=>$full_color, 'full_color_raster_retained'=>$full_color,
    'background_detected'=>$analysis['background_detected'] ?? null, 'background_removed'=>!empty($analysis['background_removed']),
    'transparency_retained'=>!empty($analysis['transparency_retained']), 'cleanup_actions'=>$actions, 'warnings'=>$warnings,
    'dimensions'=>['width'=>round($width, 2), 'height'=>round($height, 2), 'unit'=>'in'],
    'screen_color_limit'=>in_array('screen print', $allowed, true) ? $limits['inks'] : null, 'screen_ink_count'=>$ink_count,
    'screen_within_limit'=>in_array('screen print', $allowed, true) ? !$over_limit : null,
    'screen_reduction'=>$analysis['screen']['reduction'] ?? null,
    'garment'=>$analysis['garment'] ?? null,
    'thread_palette'=>$embroidery ? array_column($palette, 'hex') : [], 'stitches'=>$stitches, 'placement'=>$placement,
    'analysis_version'=>$analysis['analysis_version'] ?? '2.0', 'estimator_version'=>'3.0',
  ];
}

function sunstreaker_order_artwork_reports($item): array {
  return (array) $item->get_meta('_sunstreaker_decoration_routes', true);
}

function sunstreaker_order_artwork_summary(array $route): string {
  $method = $route['method'] ?? '';
  $parts = array_filter([sunstreaker_decoration_method_choices()[$method] ?? '', $route['reason'] ?? '']);
  if (isset($route['original_meaningful_color_count'])) $parts[] = $route['original_meaningful_color_count'].' detected colors';
  if (!empty($route['production_palette'])) {
    $parts[] = implode(', ', array_map(static fn($color) => $color['name'].' '.$color['hex'], $route['production_palette']));
  }
  if (!empty($route['stitches'])) $parts[] = 'Approximately '.number_format($route['stitches']).' stitches';
  if (!empty($route['dimensions'])) $parts[] = $route['dimensions']['width'].' × '.$route['dimensions']['height'].' in';
  foreach ($route['color_merging_map'] ?? [] as $merge) {
    $parts[] = implode(' + ', array_column($merge['from'], 'hex')).' → '.$merge['to']['hex'];
  }
  return implode(' · ', array_merge($parts, $route['cleanup_actions'] ?? [], $route['warnings'] ?? []));
}

function sunstreaker_decoration_unit_price(array $route, int $quantity): float {
  $method = $route['method'] ?? ''; $quantity = max(1, $quantity); $placement = $route['placement']['key'] ?? 'front';
  if ($method === 'screen print') { $rate = $quantity<24?4:($quantity<48?3.5:($quantity<72?3:($quantity<144?2.5:($quantity<300?2:1.5)))); return $rate * max(1, (int) $route['colors']); }
  if ($method === 'dtf') return in_array($placement, ['left_chest','right_chest','headwear'], true) ? 6 : 12;
  if ($method === 'dtg') { $dark = $quantity<=2?20:($quantity<=5?15:($quantity<=12?11:($quantity<=36?9:($quantity<=99?8:7.5)))); return $dark; }
  if ($method === 'embroidery') { $stitches=(int)$route['stitches']; $column=$quantity<=2?0:($quantity<=6?1:($quantity<=12?2:($quantity<=25?3:4))); $rows=[[5000,[10,9,8,7,6]],[7000,[11,10,9,8,7]],[10000,[14,13,12,11,10]],[13000,[17,16,15,14,13]],[16000,[20,19,18,17,16]],[20000,[25,23,22,21,20]]]; foreach($rows as [$cap,$prices]) if($stitches<=$cap) return $prices[$column]; return 25 + ceil(($stitches-20000)/1000); }
  return 0;
}

function sunstreaker_get_cart_decoration_quantity(array $cart_item, $cart): int {
  $group = (string)($cart_item['btx_fyg_configuration'] ?? ''); if ($group === '') return max(1, (int)($cart_item['quantity'] ?? 1));
  $total=0; foreach ($cart->get_cart() as $item) if (($item['btx_fyg_configuration'] ?? '') === $group) $total += (int)($item['quantity'] ?? 0); return max(1,$total);
}

function sunstreaker_line_decoration_routes(array $configuration): array {
  if (!empty($configuration['decoration_routes'])) return $configuration['decoration_routes'];
  return empty($configuration['decoration_route']) ? [] : [$configuration['decoration_route']];
}

add_action('woocommerce_before_calculate_totals', function ($cart) {
  if (is_admin() && !wp_doing_ajax()) return;
  foreach ($cart->get_cart() as $key => $item) {
    $ss = $item['sunstreaker'] ?? [];
    $routes = sunstreaker_line_decoration_routes($ss);
    if (!$routes || !($item['data'] instanceof WC_Product)) continue;
    $product_id = (int) $item['product_id'];
    $blank = (float) get_post_meta($product_id, '_btx_blank_cost', true);

    $quantity = sunstreaker_get_cart_decoration_quantity($item, $cart);
    $legacy = empty($ss['decoration_routes']);
    $unit = 0.0;
    $methods_changed = false;
    foreach ($routes as $location => &$route) {
      if (!$legacy && isset($route['analysis']['analysis_version'])) {
        $analysis = $route['analysis'];
        $previous_method = $route['method'];
        $route = array_replace($route, sunstreaker_route_decoration(
          sunstreaker_artwork_decoration_methods($product_id), $quantity, (int) ($analysis['colors'] ?? 1),
          $route['placement'], $analysis, $ss[$location.'_transform']
        ));
        $methods_changed = $methods_changed || $previous_method !== $route['method'];
      }
      $route['quantity'] = $quantity;
      $route['unit_price'] = sunstreaker_decoration_unit_price($route, $quantity);
      $unit += $route['unit_price'];
    }
    unset($route);
    if (!$legacy && ($routes['front']['method'] ?? '') === 'dtf' && ($routes['back']['method'] ?? '') === 'dtf' && ($routes['front']['placement']['key'] ?? '') === 'front' && ($routes['back']['placement']['key'] ?? '') === 'back') {
      // Standard Products > Decoration Pricing lists an $18 full front + full back bundle.
      $routes['back']['unit_price'] -= 6;
      $unit -= 6;
    }
    if ($legacy) {
      $cart->cart_contents[$key]['sunstreaker']['decoration_route'] = reset($routes);
    } else {
      $cart->cart_contents[$key]['sunstreaker']['decoration_routes'] = $routes;
      if ($methods_changed) {
        $cart->cart_contents[$key] = sunstreaker_apply_line_configuration($cart->cart_contents[$key], $product_id);
      }
      $unit += (float) ($ss['addon_total'] ?? 0);
    }
    if ($blank <= 0) continue;
    $regular = (float) $item['data']->get_regular_price();
    $extended = max(0, $regular - (($blank * 2) + 12));
    $item['data']->set_price(round(($blank * 2) + $extended + $unit, wc_get_price_decimals()));
  }
}, 100);

add_action('woocommerce_cart_calculate_fees', function ($cart) {
  if (is_admin() && !wp_doing_ajax()) return;
  $seen = [];
  foreach ($cart->get_cart() as $item) {
    foreach (sunstreaker_line_decoration_routes($item['sunstreaker'] ?? []) as $route) {
      if (($route['method'] ?? '') !== 'embroidery') continue;
      $signature = (string) ($route['design_signature'] ?? '');
      if ($signature === '' || isset($seen[$signature])) continue;
      $seen[$signature] = true;
      $cart->add_fee(__('Embroidery digitizing', 'sunstreaker').' ('.count($seen).')', 35, false);
    }
  }
}, 100);
