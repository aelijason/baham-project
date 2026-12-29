<?php

namespace App\Modules\Billing;

/**
 * Minimal single-page A4 PDF writer for payment receipts (no third-party dependency).
 * Uses the standard Helvetica fonts (WinAnsi), so receipts are written in English; characters
 * outside Windows-1252 cannot be drawn and are replaced (see safeText()).
 */
final class ReceiptPdf
{
    private const W = 595.28;

    private const H = 841.89;

    private const EMERALD = '0.035 0.247 0.192';

    private const GOLD = '0.714 0.506 0.047';

    private const INK = '0.11 0.10 0.09';

    private const MUTED = '0.40 0.38 0.35';

    private const LINE = '0.90 0.88 0.84';

    private const CREAM = '0.973 0.957 0.914';

    private string $ops = '';

    /**
     * @param  list<array{0:string,1:string}>  $rows  label/value pairs for the details table
     * @param  list<array{0:string,1:string,2?:bool}>  $amounts  label/value[/bold] pairs for the amount box
     * @param  list<string>  $footer
     */
    public function render(string $title, string $receiptNumber, string $status, array $rows, array $amounts, array $footer, ?string $logoPath = null): string
    {
        $this->ops = '';
        $logo = $logoPath ? $this->logoJpeg($logoPath) : null;

        // Header band with logo and title.
        $this->rect(0, self::H - 120, self::W, 120, self::EMERALD);
        $this->rect(0, self::H - 124, self::W, 4, self::GOLD);
        if ($logo) {
            $height = 54.0;
            $width = $height * $logo['w'] / $logo['h'];
            $this->ops .= sprintf("q %.2F 0 0 %.2F 48 %.2F cm /Logo Do Q\n", $width, $height, self::H - 93);
        } else {
            $this->text(48, self::H - 72, 'BAHAM', 26, true, '1 1 1');
        }
        $this->textRight(547, self::H - 58, $title, 17, true, '1 1 1');
        $this->textRight(547, self::H - 78, $receiptNumber, 10, false, '0.93 0.90 0.80');

        // Status line.
        $y = self::H - 165;
        $this->text(48, $y, $status, 12, true, '0.08 0.45 0.22');
        $y -= 26;

        // Details table.
        foreach ($rows as [$label, $value]) {
            $lines = $this->wrap($value, 300, 10.5, true);
            $this->text(48, $y, $label, 10, false, self::MUTED);
            foreach ($lines as $index => $line) {
                $this->textRight(547, $y - ($index * 14), $line, 10.5, true, self::INK);
            }
            $y -= max(1, count($lines)) * 14 + 6;
            $this->rect(48, $y + 8, 499, 0.6, self::LINE);
            $y -= 8;
        }

        // Amount box.
        $y -= 10;
        $boxHeight = count($amounts) * 22 + 18;
        $this->rect(48, $y - $boxHeight + 12, 499, $boxHeight, self::CREAM);
        $y -= 8;
        foreach ($amounts as $amount) {
            $bold = (bool) ($amount[2] ?? false);
            $size = $bold ? 13 : 10.5;
            $this->text(62, $y, $amount[0], $size, $bold, $bold ? self::EMERALD : self::MUTED);
            $this->textRight(533, $y, $amount[1], $size, $bold, $bold ? self::EMERALD : self::INK);
            $y -= 22;
        }

        // Footer.
        $y = 110;
        $this->rect(48, $y + 18, 499, 0.6, self::LINE);
        foreach ($footer as $line) {
            foreach ($this->wrap($line, 499, 9, false) as $part) {
                $this->text(48, $y, $part, 9, false, self::MUTED);
                $y -= 13;
            }
        }

        return $this->document($this->ops, $logo);
    }

    /** Converts UTF-8 to Windows-1252 bytes; anything outside it becomes "?". */
    public static function safeText(string $value): string
    {
        $map = ["\u{2013}" => "\x96", "\u{2014}" => "\x97", "\u{2018}" => "\x91", "\u{2019}" => "\x92", "\u{201C}" => "\x93", "\u{201D}" => "\x94", "\u{2022}" => "\x95", "\u{2026}" => "\x85", "\u{20AC}" => "\x80"];
        $out = '';
        foreach (mb_str_split(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '') as $char) {
            $code = mb_ord($char);
            $out .= match (true) {
                $code < 0x80 => $char,
                isset($map[$char]) => $map[$char],
                $code >= 0xA0 && $code <= 0xFF => chr($code),
                default => '?',
            };
        }

        return $out;
    }

    /** True when every character can be drawn with the receipt fonts. */
    public static function isRepresentable(string $value): bool
    {
        return ! str_contains(self::safeText(str_replace('?', '', $value)), '?');
    }

    private function text(float $x, float $y, string $value, float $size, bool $bold, string $color): void
    {
        $this->ops .= sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $color, $bold ? 'F2' : 'F1', $size, $x, $y, $this->escape(self::safeText($value)));
    }

    private function textRight(float $right, float $y, string $value, float $size, bool $bold, string $color): void
    {
        $this->text($right - $this->width(self::safeText($value), $size, $bold), $y, $value, $size, $bold, $color);
    }

    private function rect(float $x, float $y, float $w, float $h, string $color): void
    {
        $this->ops .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $color, $x, $y, $w, $h);
    }

    /** @return list<string> */
    private function wrap(string $value, float $maxWidth, float $size, bool $bold): array
    {
        $lines = [];
        $current = '';
        foreach (preg_split('/\s+/u', trim($value)) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($current !== '' && $this->width(self::safeText($candidate), $size, $bold) > $maxWidth) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines ?: [''];
    }

    private function width(string $bytes, float $size, bool $bold): float
    {
        $regular = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];
        $heavy = [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584];
        $table = $bold ? $heavy : $regular;
        $total = 0;
        foreach (str_split($bytes) as $byte) {
            $code = ord($byte);
            $total += ($code >= 32 && $code <= 126) ? $table[$code - 32] : 556;
        }

        return $total * $size / 1000;
    }

    private function escape(string $bytes): string
    {
        return strtr($bytes, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    /** @return array{data:string,w:int,h:int}|null */
    private function logoJpeg(string $path): ?array
    {
        if (! is_file($path) || ! function_exists('imagecreatefrompng')) {
            return null;
        }
        $source = @imagecreatefrompng($path);
        if (! $source) {
            return null;
        }
        $w = imagesx($source);
        $h = imagesy($source);
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 9, 63, 49));
        imagealphablending($canvas, true);
        imagecopy($canvas, $source, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($canvas, null, 88);
        $data = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);

        return $data === '' ? null : ['data' => $data, 'w' => $w, 'h' => $h];
    }

    /** @param  array{data:string,w:int,h:int}|null  $logo */
    private function document(string $content, ?array $logo): string
    {
        $resources = '/Font << /F1 5 0 R /F2 6 0 R >>'.($logo ? ' /XObject << /Logo 7 0 R >>' : '');
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << %s >> /Contents 4 0 R >>', self::W, self::H, $resources),
            4 => '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        if ($logo) {
            $objects[7] = sprintf('<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>', $logo['w'], $logo['h'], strlen($logo['data']))."\nstream\n".$logo['data']."\nendstream";
        }
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
