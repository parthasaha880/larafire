<?php

namespace Larafire\Support;

final class Pdf
{
    public static function getMpdfTempDir(): string
    {
        $dir = storage_path('app/mpdf');

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * @return list<string>
     */
    public static function getMpdfFontsDirs(): array
    {
        $vendorFonts = base_path('vendor/mpdf/mpdf/ttfonts');

        return is_dir($vendorFonts) ? [$vendorFonts] : [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function getMpdfFontData(): array
    {
        return [
            'dejavusans' => [
                'R' => 'DejaVuSans.ttf',
                'B' => 'DejaVuSans-Bold.ttf',
                'I' => 'DejaVuSans-Oblique.ttf',
                'BI' => 'DejaVuSans-BoldOblique.ttf',
            ],
        ];
    }
}
