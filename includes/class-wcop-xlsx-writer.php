<?php
defined('ABSPATH') || exit;

/**
 * نویسنده سبک و بدون وابستگی فایل XLSX.
 *
 * از inline strings، استایل‌های ساده، لینک‌های خارجی و تصاویر شاخص
 * (drawing) پشتیبانی می‌کند و نیازی به کتابخانه‌های خارجی ندارد.
 */
if (!class_exists('WCOP_XLSX_Writer')) {
final class WCOP_XLSX_Writer
{
    /** حداکثر ابعاد نمایش تصویر شاخص در سلول (پیکسل) */
    private const IMAGE_MAX_PX = 56;

    /**
     * نوشتن فایل xlsx.
     *
     * هر سلول می‌تواند یکی از این ساختارها باشد:
     * - ['type' => 'number', 'value' => 1]
     * - ['type' => 'string', 'value' => 'متن', 'url' => 'https://...']
     * - ['type' => 'image', 'path' => '/absolute/path.jpg', 'width' => 150, 'height' => 150]
     * - ['type' => 'empty']
     *
     * @param string $file    مسیر مطلق فایل خروجی
     * @param array  $headers عنوان ستون‌ها (به ترتیب)
     * @param array  $rows    ردیف‌ها
     * @param array  $options گزینه‌ها: sheet_title، col_widths، rtl
     */
    public static function write(string $file, array $headers, array $rows, array $options = []): bool
    {
        if (!class_exists('ZipArchive') || empty($headers)) {
            return false;
        }

        $headers = array_values($headers);
        $column_count = count($headers);

        $sheet_title = isset($options['sheet_title']) && is_string($options['sheet_title']) && $options['sheet_title'] !== ''
            ? $options['sheet_title']
            : 'محصولات';

        $sheet_title = preg_replace('/[\\\\\\/*?:\\[\\]]/u', '', $sheet_title);
        $sheet_title = $sheet_title !== '' ? $sheet_title : 'محصولات';

        if (function_exists('mb_substr')) {
            $sheet_title = mb_substr($sheet_title, 0, 31, 'UTF-8');
        } else {
            $sheet_title = substr($sheet_title, 0, 31);
        }

        $col_widths = isset($options['col_widths']) && is_array($options['col_widths'])
            ? array_values($options['col_widths'])
            : [];

        $rtl = !isset($options['rtl']) || (bool) $options['rtl'];

        // نرمال‌سازی ردیف‌ها به تعداد ستون‌های مشخص.
        $data_rows = [];

        foreach ($rows as $row) {
            $cells = array_values((array) $row);
            $cells = array_slice($cells, 0, $column_count);

            while (count($cells) < $column_count) {
                $cells[] = ['type' => 'empty'];
            }

            $data_rows[] = $cells;
        }

        $media = [];          // zip path => bytes
        $drawing_images = []; // anchors info
        $image_map = [];      // [rowIndex][colIndex] => true
        $hyperlinks = [];
        $sheet_rels = [];
        $sheet_rel_counter = 1;
        $media_counter = 0;

        // پاس اول: تصاویر، مدیا و لینک‌ها.
        foreach ($data_rows as $row_index => $cells) {
            foreach ($cells as $col_index => $cell) {
                $cell = is_array($cell) ? $cell : ['type' => 'string', 'value' => (string) $cell];
                $type = isset($cell['type']) ? (string) $cell['type'] : 'string';
                $row_number = $row_index + 2;
                $ref = self::column_letter($col_index) . $row_number;
                $url = isset($cell['url']) ? trim((string) $cell['url']) : '';

                if ($type === 'image') {
                    $path = isset($cell['path']) ? (string) $cell['path'] : '';
                    $prepared = self::prepare_image($path, $cell);

                    if ($prepared !== null) {
                        $media_counter++;
                        $media_path = 'xl/media/image' . $media_counter . '.' . $prepared['ext'];
                        $media[$media_path] = $prepared['bytes'];

                        $drawing_images[] = [
                            'row' => $row_index + 1, // ردیف صفرمبنای شیت (هدر ردیف ۰ است)
                            'col' => $col_index,
                            'rid' => 'rId' . $media_counter, // رابطه داخل drawing
                            'media' => $media_path,
                            'cx' => $prepared['cx'],
                            'cy' => $prepared['cy'],
                        ];

                        $image_map[$row_index][$col_index] = true;
                    }
                } elseif ($url !== '') {
                    $rid = 'rId' . $sheet_rel_counter++;
                    $sheet_rels[] = [
                        'id' => $rid,
                        'type' => 'hyperlink',
                        'target' => $url,
                    ];
                    $hyperlinks[] = ['ref' => $ref, 'rid' => $rid];
                }
            }
        }

        $has_images = !empty($drawing_images);
        $drawing_sheet_rid = '';

        if ($has_images) {
            $drawing_sheet_rid = 'rId' . $sheet_rel_counter++;
            $sheet_rels[] = [
                'id' => $drawing_sheet_rid,
                'type' => 'drawing',
                'target' => '../drawings/drawing1.xml',
            ];
        }

        $last_row = count($data_rows) + 1;
        $last_col = self::column_letter($column_count - 1);

        // جدول رشته‌های مشترک (sharedStrings) برای جستجوپذیر بودن در اکسل.
        $shared_strings = [];
        $shared_map = [];
        $shared_count = 0;

        // ساخت XML شیت.
        $sheet_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $sheet_xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $sheet_xml .= '<dimension ref="A1:' . $last_col . $last_row . '"/>';
        $sheet_xml .= '<sheetViews><sheetView' . ($rtl ? ' rightToLeft="1"' : '') . ' workbookViewId="0"/></sheetViews>';
        $sheet_xml .= '<sheetFormatPr defaultRowHeight="18"/>';
        $sheet_xml .= '<cols>';

        for ($i = 0; $i < $column_count; $i++) {
            $width = isset($col_widths[$i]) ? (float) $col_widths[$i] : 20;
            $sheet_xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . self::number($width) . '" customWidth="1"/>';
        }

        $sheet_xml .= '</cols><sheetData>';

        // ردیف هدر.
        $sheet_xml .= '<row r="1" ht="28" customHeight="1">';

        foreach ($headers as $i => $header) {
            $ref = self::column_letter($i) . '1';
            $sheet_xml .= self::shared_string_cell($ref, 1, (string) $header, $shared_strings, $shared_map, $shared_count);
        }

        $sheet_xml .= '</row>';

        // ردیف‌های داده.
        foreach ($data_rows as $row_index => $cells) {
            $r = $row_index + 2;
            $row_has_image = !empty($image_map[$row_index]);
            $height = $row_has_image ? 56 : 34;

            $sheet_xml .= '<row r="' . $r . '" ht="' . $height . '" customHeight="1">';

            foreach ($cells as $col_index => $cell) {
                $cell = is_array($cell) ? $cell : ['type' => 'string', 'value' => (string) $cell];
                $type = isset($cell['type']) ? (string) $cell['type'] : 'string';
                $ref = self::column_letter($col_index) . $r;
                $url = isset($cell['url']) ? trim((string) $cell['url']) : '';

                if ($type === 'image') {
                    // سلول خالی؛ تصویر با drawing روی همین سلول قرار می‌گیرد.
                    $sheet_xml .= '<c r="' . $ref . '" s="2"/>';
                } elseif ($type === 'number') {
                    $value = isset($cell['value']) && is_numeric($cell['value']) ? $cell['value'] : 0;
                    $style = isset($cell['style']) ? (int) $cell['style'] : 2;
                    $sheet_xml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $value . '</v></c>';
                } else {
                    $value = isset($cell['value']) ? (string) $cell['value'] : '';
                    $style = $url !== '' ? 3 : 0;
                    $sheet_xml .= self::shared_string_cell($ref, $style, $value, $shared_strings, $shared_map, $shared_count);
                }
            }

            $sheet_xml .= '</row>';
        }

        $sheet_xml .= '</sheetData>';
        $sheet_xml .= '<autoFilter ref="A1:' . $last_col . $last_row . '"/>';

        if (!empty($hyperlinks)) {
            $sheet_xml .= '<hyperlinks>';

            foreach ($hyperlinks as $link) {
                $sheet_xml .= '<hyperlink ref="' . self::xml($link['ref']) . '" r:id="' . self::xml($link['rid']) . '"/>';
            }

            $sheet_xml .= '</hyperlinks>';
        }

        if ($has_images) {
            $sheet_xml .= '<drawing r:id="' . self::xml($drawing_sheet_rid) . '"/>';
        }

        $sheet_xml .= '</worksheet>';

        // sharedStrings.xml
        $shared_strings_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'count="' . $shared_count . '" uniqueCount="' . count($shared_strings) . '">';

        foreach ($shared_strings as $string) {
            $shared_strings_xml .= '<si><t xml:space="preserve">' . self::xml($string) . '</t></si>';
        }

        $shared_strings_xml .= '</sst>';

        // styles.xml
        $styles_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3">'
            . '<font><sz val="11"/><name val="Tahoma"/></font>'
            . '<font><b/><sz val="11"/><name val="Tahoma"/></font>'
            . '<font><u/><sz val="11"/><color rgb="FF0563C1"/><name val="Tahoma"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFD9D9D9"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" wrapText="1" readingOrder="2"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" wrapText="1" readingOrder="2"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        // workbook.xml
        $workbook_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xml($sheet_title) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbook_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            . '</Relationships>';

        $root_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $content_types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="jpg" ContentType="image/jpeg"/>'
            . '<Default Extension="jpeg" ContentType="image/jpeg"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Default Extension="gif" ContentType="image/gif"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            . ($has_images ? '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>' : '')
            . '</Types>';

        $sheet_rels_xml = '';
        if (!empty($sheet_rels)) {
            $sheet_rels_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

            foreach ($sheet_rels as $rel) {
                if ($rel['type'] === 'hyperlink') {
                    $sheet_rels_xml .= '<Relationship Id="' . self::xml($rel['id']) . '" '
                        . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" '
                        . 'Target="' . self::xml($rel['target']) . '" TargetMode="External"/>';
                } else {
                    $sheet_rels_xml .= '<Relationship Id="' . self::xml($rel['id']) . '" '
                        . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" '
                        . 'Target="' . self::xml($rel['target']) . '"/>';
                }
            }

            $sheet_rels_xml .= '</Relationships>';
        }

        $drawing_xml = '';
        $drawing_rels_xml = '';

        if ($has_images) {
            $drawing_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" '
                . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
                . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';

            $drawing_rels_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

            $pic_id = 2;

            foreach ($drawing_images as $i => $image) {
                $col_off = 15 * 9525;
                $row_off = 9 * 9525;

                $drawing_xml .= '<xdr:oneCellAnchor>'
                    . '<xdr:from><xdr:col>' . (int) $image['col'] . '</xdr:col>'
                    . '<xdr:colOff>' . $col_off . '</xdr:colOff>'
                    . '<xdr:row>' . (int) $image['row'] . '</xdr:row>'
                    . '<xdr:rowOff>' . $row_off . '</xdr:rowOff></xdr:from>'
                    . '<xdr:ext cx="' . (int) $image['cx'] . '" cy="' . (int) $image['cy'] . '"/>'
                    . '<xdr:pic>'
                    . '<xdr:nvPicPr><xdr:cNvPr id="' . $pic_id . '" name="Picture ' . ($i + 1) . '"/>'
                    . '<xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
                    . '<xdr:blipFill><a:blip r:embed="' . self::xml($image['rid']) . '"/>'
                    . '<a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
                    . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/>'
                    . '<a:ext cx="' . (int) $image['cx'] . '" cy="' . (int) $image['cy'] . '"/></a:xfrm>'
                    . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr>'
                    . '</xdr:pic>'
                    . '<xdr:clientData/></xdr:oneCellAnchor>';

                $drawing_rels_xml .= '<Relationship Id="' . self::xml($image['rid']) . '" '
                    . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" '
                    . 'Target="../media/' . self::xml(basename($image['media'] ?? '')) . '"/>';

                $pic_id++;
            }

            $drawing_xml .= '</xdr:wsDr>';
            $drawing_rels_xml .= '</Relationships>';
        }

        $zip = new ZipArchive();

        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        $zip->addFromString('[Content_Types].xml', $content_types);
        $zip->addFromString('_rels/.rels', $root_rels);
        $zip->addFromString('xl/workbook.xml', $workbook_xml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbook_rels);
        $zip->addFromString('xl/styles.xml', $styles_xml);
        $zip->addFromString('xl/sharedStrings.xml', $shared_strings_xml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet_xml);

        if ($sheet_rels_xml !== '') {
            $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $sheet_rels_xml);
        }

        if ($has_images) {
            $zip->addFromString('xl/drawings/drawing1.xml', $drawing_xml);
            $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $drawing_rels_xml);
        }

        foreach ($media as $path => $bytes) {
            $zip->addFromString($path, $bytes);
        }

        $zip->close();

        return is_file($file) && filesize($file) > 0;
    }

    /**
     * آماده‌سازی تصویر: بررسی نوع، خواندن بایت‌ها و محاسبه ابعاد نمایش.
     */
    private static function prepare_image(string $path, array $cell): ?array
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return null;
        }

        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
            return null;
        }

        $bytes = @file_get_contents($path);

        if ($bytes === false || $bytes === '' || strlen($bytes) > 2 * 1024 * 1024) {
            return null;
        }

        $width = isset($cell['width']) ? (int) $cell['width'] : 0;
        $height = isset($cell['height']) ? (int) $cell['height'] : 0;

        if ($width <= 0 || $height <= 0) {
            $info = @getimagesize($path);

            if (is_array($info)) {
                $width = (int) $info[0];
                $height = (int) $info[1];
            }
        }

        if ($width <= 0 || $height <= 0) {
            $width = self::IMAGE_MAX_PX;
            $height = self::IMAGE_MAX_PX;
        }

        // تبدیل WebP/AVIF به PNG برای نمایش مطمئن در نسخه‌های مختلف اکسل.
        if ($ext === 'webp') {
            if (!function_exists('imagecreatefromwebp')) {
                return null;
            }

            $image = @imagecreatefromwebp($path);

            if (!$image) {
                return null;
            }

            ob_start();
            imagepng($image);
            $bytes = ob_get_clean();

            if (PHP_VERSION_ID < 80000) {
                imagedestroy($image);
            }

            $ext = 'png';
        } elseif ($ext === 'avif') {
            if (!function_exists('imagecreatefromavif')) {
                return null;
            }

            $image = @imagecreatefromavif($path);

            if (!$image) {
                return null;
            }

            ob_start();
            imagepng($image);
            $bytes = ob_get_clean();

            if (PHP_VERSION_ID < 80000) {
                imagedestroy($image);
            }

            $ext = 'png';
        }

        if ($bytes === false || $bytes === '') {
            return null;
        }

        $ratio = min(1, self::IMAGE_MAX_PX / $width, self::IMAGE_MAX_PX / $height);
        $display_width = max(1, (int) round($width * $ratio));
        $display_height = max(1, (int) round($height * $ratio));

        return [
            'ext' => $ext,
            'bytes' => $bytes,
            'cx' => $display_width * 9525,
            'cy' => $display_height * 9525,
        ];
    }

    private static function shared_string_cell(string $ref, int $style, string $value, array &$strings, array &$map, int &$count): string
    {
        $count++;

        if (!array_key_exists($value, $map)) {
            $map[$value] = count($strings);
            $strings[] = $value;
        }

        return '<c r="' . self::xml($ref) . '" s="' . $style . '" t="s"><v>' . (int) $map[$value] . '</v></c>';
    }

    private static function column_letter(int $index): string
    {
        $index++;
        $letter = '';

        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private static function xml(string $value): string
    {
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value);

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
}
