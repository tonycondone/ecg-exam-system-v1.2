<?php

namespace App\Support;

use RuntimeException;

/**
 * Just enough of the zip format to read Office files (.docx, .xlsx) and
 * write simple ones, without the zip extension or a library.
 *
 * Failures throw a RuntimeException whose code says what went wrong, so each
 * caller can word the message for its own file type.
 */
class ZipFile
{
    public const NOT_A_ZIP = 1;

    public const TOO_LARGE = 2;

    public const CORRUPT = 3;

    /**
     * The contents of the entries $want accepts (by name), unpacked.
     *
     * @param callable(string): bool $want
     * @param int                    $maxBytes refuse when the wanted entries would unpack to more than this (zip bombs)
     *
     * @return array<string, string> name => content
     */
    public static function read(string $path, callable $want, int $maxBytes): array
    {
        $zip = @file_get_contents($path);
        if ($zip === false || strlen($zip) < 22) {
            throw new RuntimeException('Not a zip archive.', self::NOT_A_ZIP);
        }

        // End of central directory: the last 22+ bytes, signature PK\5\6.
        $eocd = strrpos($zip, "PK\x05\x06");
        if ($eocd === false) {
            throw new RuntimeException('Not a zip archive.', self::NOT_A_ZIP);
        }
        $end = unpack('vdisk/vcdDisk/vdiskEntries/ventries/Vsize/Voffset', substr($zip, $eocd + 4, 16));

        $found = [];
        $total = 0;
        $pos = $end['offset'];
        for ($i = 0; $i < $end['entries']; $i++) {
            if (substr($zip, $pos, 4) !== "PK\x01\x02") {
                break;
            }
            $entry = unpack('vmade/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength/vcommentLength/vdisk/vinternal/Vexternal/Voffset', substr($zip, $pos + 4, 42));
            // Some zip tools (older Windows ones) write "word\document.xml".
            $name = str_replace('\\', '/', substr($zip, $pos + 46, $entry['nameLength']));
            $pos += 46 + $entry['nameLength'] + $entry['extraLength'] + $entry['commentLength'];

            if (! $want($name)) {
                continue;
            }
            $total += $entry['size'];
            if ($total > $maxBytes) {
                throw new RuntimeException('Too large to read.', self::TOO_LARGE);
            }

            $local = unpack('vnameLength/vextraLength', substr($zip, $entry['offset'] + 26, 4));
            $data = substr($zip, $entry['offset'] + 30 + $local['nameLength'] + $local['extraLength'], $entry['compressed']);

            $content = match ($entry['method']) {
                0 => $data,
                8 => @gzinflate($data, $maxBytes),
                default => false,
            };
            if ($content === false) {
                throw new RuntimeException('Could not unpack.', self::CORRUPT);
            }
            $found[$name] = $content;
        }

        return $found;
    }

    /**
     * A zip archive with stored (uncompressed) entries.
     *
     * @param array<string, string> $files name => content
     */
    public static function build(array $files): string
    {
        $data = '';
        $directory = '';
        foreach ($files as $name => $content) {
            $crc = crc32($content);
            $size = strlen($content);
            $offset = strlen($data);
            $header = pack('vvvvvVVVvv', 20, 0, 0, 0, 0, $crc, $size, $size, strlen($name), 0);
            $data .= "PK\x03\x04" . $header . $name . $content;
            $directory .= "PK\x01\x02" . pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 0, 0, 0, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        }

        return $data . $directory . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($directory), strlen($data), 0);
    }
}
