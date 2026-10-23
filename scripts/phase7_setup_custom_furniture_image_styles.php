<?php

declare(strict_types=1);

use Drupal\image\Entity\ImageStyle;

$definitions = [
  'cf_slider' => [
    ['width' => 490, 'height' => 490],
    ['width' => 700, 'height' => 700],
    ['width' => 960, 'height' => 960],
    ['width' => 980, 'height' => 980],
  ],
  'cf_grid' => [
    ['width' => 480, 'height' => 360],
    ['width' => 960, 'height' => 720],
    ['width' => 1400, 'height' => 1050],
  ],
  'cf_image_text' => [
    ['width' => 810, 'height' => 540],
    ['width' => 1620, 'height' => 1080],
  ],
];

foreach ($definitions as $preset => $sizes) {
  foreach ($sizes as $size) {
    foreach (['webp', 'avif'] as $format) {
      $styleId = "indart_{$preset}_{$size['width']}_{$format}";
      $style = ImageStyle::load($styleId);
      if (!$style) {
        $style = ImageStyle::create([
          'name' => $styleId,
          'label' => sprintf('%s %dw %s', strtoupper(str_replace('_', ' ', $preset)), $size['width'], $format),
        ]);
      }
      $style->set("effects", []);
      $style->addImageEffect([
        'id' => 'focal_point_scale_and_crop',
        'weight' => 0,
        'data' => [
          'width' => $size['width'],
          'height' => $size['height'],
          'crop_type' => 'focal_point',
        ],
      ]);
      $style->addImageEffect([
        'id' => 'image_convert',
        'weight' => 10,
        'data' => [
          'extension' => $format,
        ],
      ]);
      $style->save();
    }
  }
}

print "Custom furniture image styles ensured.\n";
