<?php

declare(strict_types=1);

$sourceDirectory = dirname(__DIR__) . '/assets/img';
$targetDirectory = $sourceDirectory . '/optimized';

if (!is_dir($targetDirectory)) {
    mkdir($targetDirectory, 0777, true);
}

$generated = 0;
$files = glob($sourceDirectory . '/*.{jpg,jpeg,JPG,png,PNG}', GLOB_BRACE);

foreach ($files as $file) {
    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $name = pathinfo($file, PATHINFO_FILENAME);

    $sourceImage = $extension === 'png'
        ? @imagecreatefrompng($file)
        : @imagecreatefromjpeg($file);

    if (!$sourceImage) {
        continue;
    }

    $width = imagesx($sourceImage);
    $height = imagesy($sourceImage);

    foreach ([640, 1200] as $maximumWidth) {
        $output = sprintf('%s/%s-%d.webp', $targetDirectory, $name, $maximumWidth);

        if (file_exists($output) && filemtime($output) >= filemtime($file)) {
            continue;
        }

        $newWidth = min($width, $maximumWidth);
        $newHeight = (int) round($height * $newWidth / $width);
        $image = imagecreatetruecolor($newWidth, $newHeight);

        if ($extension === 'png') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        imagecopyresampled(
            $image,
            $sourceImage,
            0,
            0,
            0,
            0,
            $newWidth,
            $newHeight,
            $width,
            $height
        );

        imagewebp($image, $output, 78);
        imagedestroy($image);
        $generated++;
    }

    imagedestroy($sourceImage);
}

echo sprintf("Generated %d optimized WebP variants.\n", $generated);
