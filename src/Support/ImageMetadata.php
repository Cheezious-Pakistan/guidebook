<?php

namespace Cheezious\Guide\Support;

/**
 * Takes what a camera or phone writes into a picture (place, device, owner,
 * comments) out of uploads, without touching the pixels: JPEG keeps only its
 * orientation, PNG loses its text and EXIF chunks. Anything that does not parse
 * as expected is kept as it came.
 */
final class ImageMetadata
{
    public static function strip(string $bytes, string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => self::jpeg($bytes) ?? $bytes,
            'image/png' => self::png($bytes) ?? $bytes,
            // shortcut: WebP and GIF are kept as they are; phones and screenshots do not put places in them
            default => $bytes,
        };
    }

    private static function jpeg(string $bytes): ?string
    {
        if (! str_starts_with($bytes, "\xFF\xD8")) {
            return null;
        }

        $out = "\xFF\xD8";
        $orientation = null;
        $at = 2;
        $length = strlen($bytes);

        while ($at + 4 <= $length) {
            if ($bytes[$at] !== "\xFF") {
                return null;
            }

            $marker = ord($bytes[$at + 1]);

            // Fill byte before a marker
            if ($marker === 0xFF) {
                $at++;

                continue;
            }

            // Start of the picture data: everything after it is pixels
            if ($marker === 0xDA) {
                $exif = $orientation !== null && $orientation !== 1 ? self::orientationSegment($orientation) : '';

                // EXIF goes straight after the start marker, where decoders look for it
                return "\xFF\xD8".$exif.substr($out, 2).substr($bytes, $at);
            }

            $size = unpack('n', substr($bytes, $at + 2, 2))[1];

            if ($size < 2 || $at + 2 + $size > $length) {
                return null;
            }

            $segment = substr($bytes, $at, 2 + $size);

            if ($marker === 0xE1 && str_starts_with(substr($segment, 4), "Exif\0\0")) {
                $orientation ??= self::orientation(substr($segment, 10));
            } elseif (! in_array($marker, [0xE1, 0xED, 0xFE], true)) {
                // Kept: JFIF, colour profile (APP2), Adobe and every image table
                $out .= $segment;
            }

            $at += 2 + $size;
        }

        return null;
    }

    /** The EXIF Orientation (1 to 8) in a TIFF block, if it has one. */
    private static function orientation(string $tiff): ?int
    {
        $order = substr($tiff, 0, 2);

        if (! in_array($order, ['II', 'MM'], true) || strlen($tiff) < 8) {
            return null;
        }

        $short = fn (int $at) => unpack($order === 'II' ? 'v' : 'n', substr($tiff, $at, 2))[1] ?? 0;
        $long = fn (int $at) => unpack($order === 'II' ? 'V' : 'N', substr($tiff, $at, 4))[1] ?? 0;
        $ifd = $long(4);

        if ($ifd + 2 > strlen($tiff)) {
            return null;
        }

        for ($i = 0, $count = $short($ifd); $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;

            if ($entry + 12 > strlen($tiff)) {
                return null;
            }

            if ($short($entry) === 0x0112) {
                $value = $short($entry + 8);

                return $value >= 1 && $value <= 8 ? $value : null;
            }
        }

        return null;
    }

    /** An APP1 segment holding only the Orientation tag. */
    private static function orientationSegment(int $orientation): string
    {
        $tiff = "MM\x00\x2A".pack('N', 8)          // big-endian TIFF, first IFD at 8
            .pack('n', 1)                             // one entry
            .pack('nnN', 0x0112, 3, 1).pack('nn', $orientation, 0)
            .pack('N', 0);                            // no next IFD
        $data = "Exif\0\0".$tiff;

        return "\xFF\xE1".pack('n', strlen($data) + 2).$data;
    }

    private static function png(string $bytes): ?string
    {
        if (! str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return null;
        }

        $out = substr($bytes, 0, 8);
        $at = 8;
        $length = strlen($bytes);

        while ($at + 12 <= $length) {
            $size = unpack('N', substr($bytes, $at, 4))[1];
            $type = substr($bytes, $at + 4, 4);

            if ($at + 12 + $size > $length) {
                return null;
            }

            if (! in_array($type, ['tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME'], true)) {
                $out .= substr($bytes, $at, 12 + $size);
            }

            $at += 12 + $size;

            if ($type === 'IEND') {
                return $out;
            }
        }

        return null;
    }
}
