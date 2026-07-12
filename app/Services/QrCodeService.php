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
    public function svg(string $content, int $size = 360): string
    {
        return (new SvgWriter)->write($this->qr($content, $size))->getString();
    }

    public function png(string $content, int $size = 900): string
    {
        return (new PngWriter)->write($this->qr($content, $size))->getString();
    }

    private function qr(string $content, int $size): QrCode
    {
        if (! str_starts_with($content, 'https://') && ! preg_match('/^GI1:Q:[23456789ABCDEFGHJKMNPQRSTVWXYZ]{32}$/D', $content)) {
            throw new InvalidArgumentException('Il QR code accetta payload GI1:Q oppure URL HTTPS legacy.');
        }

        return new QrCode(data: $content, encoding: new Encoding('UTF-8'), errorCorrectionLevel: ErrorCorrectionLevel::Medium, size: $size, margin: 24, roundBlockSizeMode: RoundBlockSizeMode::Margin);
    }
}
