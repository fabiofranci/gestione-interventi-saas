<?php

namespace App\Services;

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use InvalidArgumentException;

class QrCodeService
{
    public function svg(string $url, int $size = 360): string
    {
        return (new SvgWriter)->write($this->qr($url, $size))->getString();
    }

    public function png(string $url, int $size = 900): string
    {
        return (new PngWriter)->write($this->qr($url, $size))->getString();
    }

    private function qr(string $url, int $size): QrCode
    {
        if (! str_starts_with($url, 'https://')) {
            throw new InvalidArgumentException('Il QR code accetta esclusivamente URL HTTPS.');
        }

        return new QrCode(data: $url, encoding: new Encoding('UTF-8'), errorCorrectionLevel: ErrorCorrectionLevel::Medium, size: $size, margin: 24, roundBlockSizeMode: RoundBlockSizeMode::Margin);
    }
}
