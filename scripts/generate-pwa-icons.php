<?php

declare(strict_types=1);

function color(GdImage $image, string $hex): int
{
    return imagecolorallocate($image, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
}

function roundedRectangle(GdImage $image, int $x1, int $y1, int $x2, int $y2, int $radius, int $color): void
{
    imagefilledrectangle($image, $x1 + $radius, $y1, $x2 - $radius, $y2, $color);
    imagefilledrectangle($image, $x1, $y1 + $radius, $x2, $y2 - $radius, $color);
    imagefilledellipse($image, $x1 + $radius, $y1 + $radius, $radius * 2, $radius * 2, $color);
    imagefilledellipse($image, $x2 - $radius, $y1 + $radius, $radius * 2, $radius * 2, $color);
    imagefilledellipse($image, $x1 + $radius, $y2 - $radius, $radius * 2, $radius * 2, $color);
    imagefilledellipse($image, $x2 - $radius, $y2 - $radius, $radius * 2, $radius * 2, $color);
}

function icon(string $path, int $size, bool $maskable): void
{
    $image = imagecreatetruecolor($size, $size);
    imageantialias($image, true);
    imagefill($image, 0, 0, color($image, $maskable ? '#2563EB' : '#F8FAFC'));

    $scale = $size * ($maskable ? .68 : .92) / 128;
    $offset = $size * ($maskable ? .16 : .04);
    $x = fn (float $value): int => (int) round($offset + $value * $scale);
    $polygon = function (array $pairs, string $hex) use ($image, $x): void {
        $coordinates = [];
        foreach ($pairs as [$horizontal, $vertical]) {
            $coordinates[] = $x($horizontal);
            $coordinates[] = $x($vertical);
        }
        imagefilledpolygon($image, $coordinates, color($image, $hex));
    };

    roundedRectangle($image, $x(0), $x(0), $x(128), $x(128), $x(34), color($image, '#F8FAFC'));
    $border = color($image, '#E2E8F0');
    imagesetthickness($image, max(2, $x(4) - $x(0)));
    imagearc($image, $x(64), $x(64), $x(116), $x(116), 0, 360, $border);

    $polygon([[64, 18], [104, 41.1], [104, 87.3], [64, 110.4], [24, 87.3], [24, 41.1]], '#EFF6FF');
    $polygon([[64, 18], [104, 41.1], [90.6, 48.8], [64, 33.4], [37.4, 48.8], [24, 41.1]], '#2563EB');
    $polygon([[104, 41.1], [104, 87.3], [90.6, 79.6], [90.6, 48.8]], '#14B8A6');
    $polygon([[104, 87.3], [64, 110.4], [64, 95], [90.6, 79.6]], '#0F172A');
    $polygon([[64, 110.4], [24, 87.3], [37.4, 79.6], [64, 95]], '#1E40AF');
    $polygon([[24, 87.3], [24, 41.1], [37.4, 48.8], [37.4, 79.6]], '#334155');

    roundedRectangle($image, $x(44), $x(45), $x(84), $x(85), $x(10), color($image, '#FFFFFF'));
    roundedRectangle($image, $x(52), $x(39), $x(59), $x(52), $x(3.5), color($image, '#0F172A'));
    roundedRectangle($image, $x(69), $x(39), $x(76), $x(52), $x(3.5), color($image, '#0F172A'));
    imagesetthickness($image, max(2, $x(4) - $x(0)));
    imageline($image, $x(51), $x(59), $x(77), $x(59), color($image, '#CBD5E1'));
    roundedRectangle($image, $x(51), $x(67), $x(59), $x(75), $x(2), color($image, '#DBEAFE'));
    roundedRectangle($image, $x(63), $x(67), $x(71), $x(75), $x(2), color($image, '#DBEAFE'));
    imagesetthickness($image, max(4, $x(8) - $x(0)));
    imageline($image, $x(59), $x(80), $x(67.5), $x(88.2), color($image, '#14B8A6'));
    imageline($image, $x(67.5), $x(88.2), $x(83.8), $x(68.5), color($image, '#14B8A6'));

    imagepng($image, $path, 9);
    imagedestroy($image);
}

$directory = dirname(__DIR__).'/public/images/brand';
icon($directory.'/pwa-192.png', 192, false);
icon($directory.'/pwa-512.png', 512, false);
icon($directory.'/pwa-maskable-192.png', 192, true);
icon($directory.'/pwa-maskable-512.png', 512, true);
icon($directory.'/icon-192.png', 192, false);
icon($directory.'/icon-512.png', 512, false);
icon($directory.'/icon-maskable-192.png', 192, true);
icon($directory.'/icon-maskable-512.png', 512, true);
icon($directory.'/apple-touch-icon.png', 180, false);
icon($directory.'/favicon-32.png', 32, false);
