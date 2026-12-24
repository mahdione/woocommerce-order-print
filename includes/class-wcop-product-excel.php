<?php
defined('ABSPATH') || exit;

/**
 * منوی «اکسل محصولات» و خروجی XLSX محصولات ووکامرس.
 *
 * ستون‌ها: شمارنده، تصویر شاخص، عنوان محصول (لینک‌دار)، قیمت (بازه برای
 * محصولات متغیر)، اندازه (متای JetEngine با کلید dimenstion_meta).
 */
if (!class_exists('WCOP_Product_Excel')) {
final class WCOP_Product_Excel
{
    public const PAGE_SLUG = 'wcop-product-excel';
    public const EXPORT_ACTION = 'wcop_export_products';

    /** کلید اصلی فیلد اندازه در جت‌انجین */
    public const DIMENSION_META = 'dimenstion_meta';

    /** کلید جایگزین در صورت اشتباه تایپی در نام فیلد */
    private const DIMENSION_FALLBACK = 'dimension_meta';

    public static function register_hooks(): void
    {
        add_action('admin_menu', [__CLASS__, 'register_menu'], 12);
        add_action('admin_bar_menu', [__CLASS__, 'admin_bar_link'], 92);
        add_action('admin_post_' . self::EXPORT_ACTION, [__CLASS__, 'handle_export']);
    }

    public static function register_menu(): void
    {
        add_submenu_page(
            'wcop-dashboard',
            'اکسل محصولات',
            'اکسل محصولات',
            'manage_woocommerce',
            self::PAGE_SLUG,
            [__CLASS__, 'render_page']
        );
    }

    public static function admin_bar_link($bar): void
    {
        if (!is_admin() || !current_user_can('manage_woocommerce')) {
            return;
        }

        $bar->add_node([
            'id'     => 'wcop-product-excel',
            'parent' => 'wcop-dashboard',
            'title'  => 'اکسل محصولات',
            'href'   => admin_url('admin.php?page=' . self::PAGE_SLUG),
        ]);
    }

    public static function render_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('شما اجازه دسترسی به این صفحه را ندارید.', 'عدم دسترسی', ['response' => 403]);
        }

        $categories = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'orderby'    => 'name',
        ]);

        if (is_wp_error($categories)) {
            $categories = [];
        }

        $has_zip = class_exists('ZipArchive');
        ?>
        <div class="wrap wcop-wrap" dir="rtl">
            <h1>اکسل محصولات</h1>
            <p>از این صفحه می‌توانید خروجی اکسل محصولات فروشگاه را با ستون‌های خواسته‌شده دریافت کنید.</p>

            <?php if (!$has_zip): ?>
            <div class="notice notice-warning inline">
                <p>افزونه PHP Zip روی سرور فعال نیست؛ خروجی به‌صورت فایل Excel سازگار (xls) تولید می‌شود.</p>
            </div>
            <?php endif; ?>

            <div class="card" style="max-width:760px;padding:16px 20px">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::EXPORT_ACTION); ?>">
                    <?php wp_nonce_field(self::EXPORT_ACTION, 'wcop_product_export_nonce'); ?>

                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row">
                                    <label for="wcop-status">وضعیت محصولات</label>
                                </th>
                                <td>
                                    <select name="wcop_status" id="wcop-status">
                                        <option value="publish" selected>فقط محصولات منتشرشده</option>
                                        <option value="all">همه وضعیت‌ها (به‌جز زباله‌دان)</option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="wcop-category">دسته‌بندی</label>
                                </th>
                                <td>
                                    <select name="wcop_category" id="wcop-category">
                                        <option value="0">همه دسته‌بندی‌ها</option>
                                        <?php foreach ($categories as $category): ?>
                                        <option value="<?php echo esc_attr($category->term_id); ?>">
                                            <?php echo esc_html($category->name); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="wcop-link-products">لینک محصولات</label>
                                </th>
                                <td>
                                    <select name="wcop_link_products" id="wcop-link-products">
                                        <option value="1" selected>بله، عنوان محصول به صفحه محصول لینک شود</option>
                                        <option value="0">خیر، عنوان محصول بدون لینک باشد</option>
                                    </select>
                                    <p class="description">در صورت انتخاب «خیر»، عنوان محصول به‌صورت متن ساده و بدون لینک در خروجی قرار می‌گیرد.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p>
                        <button type="submit" class="button button-primary">دریافت خروجی اکسل</button>
                    </p>
                </form>
            </div>

            <h2>ستون‌های خروجی</h2>
            <table class="widefat striped" style="max-width:760px">
                <thead>
                    <tr>
                        <th>ستون</th>
                        <th>توضیح</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>شمارنده</td>
                        <td>شماره ترتیبی محصول در خروجی</td>
                    </tr>
                    <tr>
                        <td>تصویر شاخص</td>
                        <td>تصویر شاخص محصول (در فایل xlsx به‌صورت تصویر جاسازی می‌شود)</td>
                    </tr>
                    <tr>
                        <td>عنوان محصول</td>
                        <td>نام محصول؛ در صورت فعال بودن گزینه «لینک محصولات»، به صفحه محصول لینک می‌شود</td>
                    </tr>
                    <tr>
                        <td>قیمت</td>
                        <td>قیمت محصول؛ برای محصولات متغیر به‌صورت بازه حداقل تا حداکثر</td>
                    </tr>
                    <tr>
                        <td>اندازه</td>
                        <td>مقدار فیلد اندازه (متای JetEngine با کلید <code>dimenstion_meta</code>)</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function handle_export(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('شما اجازه دریافت این خروجی را ندارید.', 'عدم دسترسی', ['response' => 403]);
        }

        if (
            !isset($_POST['wcop_product_export_nonce']) ||
            !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['wcop_product_export_nonce'])),
                self::EXPORT_ACTION
            )
        ) {
            wp_die('درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.', 'خطای امنیتی', ['response' => 403]);
        }

        $status = isset($_POST['wcop_status']) && is_string($_POST['wcop_status'])
            ? sanitize_key(wp_unslash($_POST['wcop_status']))
            : 'publish';

        if (!in_array($status, ['publish', 'all'], true)) {
            $status = 'publish';
        }

        $category = isset($_POST['wcop_category']) ? absint($_POST['wcop_category']) : 0;
        $link_products = true;

        if (isset($_POST['wcop_link_products']) && is_string($_POST['wcop_link_products'])) {
            $link_products = sanitize_key(wp_unslash($_POST['wcop_link_products'])) !== '0';
        }

        $products = self::get_products($status, $category);

        if (empty($products)) {
            wp_die('محصولی برای خروجی پیدا نشد.', 'خروجی خالی', ['response' => 404, 'back_link' => true]);
        }

        if (function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $headers = ['شمارنده', 'تصویر شاخص', 'عنوان محصول', 'قیمت', 'اندازه'];
        $rows = self::build_rows($products, $link_products);
        $base_name = 'products-' . gmdate('Ymd-His');

        $tmp = wp_tempnam($base_name . '.xlsx');

        if (
            $tmp &&
            class_exists('WCOP_XLSX_Writer') &&
            WCOP_XLSX_Writer::write($tmp, $headers, $rows, [
                'sheet_title' => 'محصولات',
                'col_widths'  => [8, 12, 55, 28, 24],
            ])
        ) {
            nocache_headers();
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $base_name . '.xlsx"');
            header('Content-Length: ' . filesize($tmp));

            readfile($tmp);
            wp_delete_file($tmp);
            exit;
        }

        if ($tmp) {
            wp_delete_file($tmp);
        }

        self::output_html_xls($headers, $rows, $base_name . '.xls');
    }

    /**
     * دریافت محصولات بر اساس فیلترها.
     */
    private static function get_products(string $status, int $category): array
    {
        $statuses = $status === 'all'
            ? array_values(array_diff(array_keys(wc_get_product_statuses()), ['trash']))
            : ['publish'];

        $args = [
            'status'  => $statuses,
            'limit'   => -1,
            'orderby' => 'title',
            'order'   => 'ASC',
            'return'  => 'objects',
            'type'    => array_keys(wc_get_product_types()),
        ];

        if ($category > 0) {
            $term = get_term($category, 'product_cat');

            if ($term && !is_wp_error($term)) {
                $args['category'] = [$term->slug];
            }
        }

        $products = wc_get_products($args);

        return is_array($products) ? $products : [];
    }

    /**
     * تبدیل محصولات به ردیف‌های سلولی برای نویسنده XLSX/HTML.
     */
    private static function build_rows(array $products, bool $link_products = true): array
    {
        $rows = [];
        $counter = 0;

        foreach ($products as $product) {
            if (!$product instanceof \WC_Product) {
                continue;
            }

            $counter++;
            $image_cell = ['type' => 'empty'];
            $image_id = (int) $product->get_image_id();

            if ($image_id > 0) {
                $src = wp_get_attachment_image_src($image_id, 'thumbnail');
                $image_url = is_array($src) && !empty($src[0]) ? (string) $src[0] : '';
                $path = self::get_local_image_path($image_id);

                if ($path !== '') {
                    $image_cell = [
                        'type'      => 'image',
                        'path'      => $path,
                        'width'     => is_array($src) && !empty($src[1]) ? (int) $src[1] : 0,
                        'height'    => is_array($src) && !empty($src[2]) ? (int) $src[2] : 0,
                        'image_url' => $image_url,
                    ];
                } elseif ($image_url !== '') {
                    // اگر فایل محلی قابل جاسازی نبود، لینک تصویر در سلول قرار می‌گیرد.
                    $image_cell = [
                        'type'      => 'string',
                        'value'     => $image_url,
                        'url'       => $link_products ? $image_url : '',
                        'image_url' => $image_url,
                    ];
                }
            }

            $title = html_entity_decode(
                wp_strip_all_tags((string) $product->get_name()),
                ENT_QUOTES,
                'UTF-8'
            );

            $rows[] = [
                ['type' => 'number', 'value' => $counter],
                $image_cell,
                [
                    'type'  => 'string',
                    'value' => $title,
                    'url'   => $link_products ? (string) $product->get_permalink() : '',
                ],
                ['type' => 'string', 'value' => self::get_price_range($product)],
                ['type' => 'string', 'value' => self::get_dimension($product)],
            ];
        }

        return $rows;
    }

    /**
     * قیمت محصول؛ برای متغیرها بازه حداقل تا حداکثر.
     */
    private static function get_price_range(\WC_Product $product): string
    {
        if ($product->is_type('variable')) {
            $min = $product->get_variation_price('min', true);
            $max = $product->get_variation_price('max', true);
            $min_text = self::format_price($min);
            $max_text = self::format_price($max);

            if ($min_text !== '' && $max_text !== '') {
                if ((float) $min === (float) $max) {
                    return $min_text;
                }

                return $min_text . ' – ' . $max_text;
            }

            if ($min_text !== '') {
                return $min_text;
            }
        }

        $price = $product->get_price();

        if ($price !== '' && $price !== null) {
            return self::format_price($price);
        }

        $html = $product->get_price_html();

        if (is_string($html) && $html !== '') {
            $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8');
            return trim((string) preg_replace('/\s+/u', ' ', $text));
        }

        return '';
    }

    private static function format_price($amount): string
    {
        if ($amount === '' || $amount === null) {
            return '';
        }

        $html = wc_price((float) $amount);
        $text = html_entity_decode(wp_strip_all_tags((string) $html), ENT_QUOTES, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * مقدار فیلد اندازه (JetEngine) از محصول یا واریاسیون‌ها.
     */
    private static function get_dimension(\WC_Product $product): string
    {
        $ids = [(int) $product->get_id()];

        if ($product->is_type('variable')) {
            foreach ($product->get_children() as $child_id) {
                $ids[] = (int) $child_id;
            }
        }

        $keys = [self::DIMENSION_META, self::DIMENSION_FALLBACK];

        foreach ($ids as $id) {
            foreach ($keys as $key) {
                $value = self::normalize_meta_value(get_post_meta($id, $key, true));

                if ($value !== '') {
                    return $value;
                }
            }
        }

        return '';
    }

    private static function normalize_meta_value($value): string
    {
        if (is_array($value)) {
            $parts = [];

            array_walk_recursive($value, static function ($item) use (&$parts): void {
                if (is_scalar($item)) {
                    $item = trim((string) $item);
                    if ($item !== '') {
                        $parts[] = $item;
                    }
                }
            });

            $value = implode('، ', $parts);
        } elseif (is_object($value)) {
            $value = '';
        }

        $value = wp_strip_all_tags((string) $value);
        $value = html_entity_decode($value, ENT_QUOTES, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * مسیر فایل محلی تصویر بندانگشتی برای جاسازی در XLSX.
     */
    private static function get_local_image_path(int $image_id): string
    {
        $src = wp_get_attachment_image_src($image_id, 'thumbnail');

        if (is_array($src) && !empty($src[0])) {
            $uploads = wp_get_upload_dir();
            $base_url = trailingslashit((string) ($uploads['baseurl'] ?? ''));
            $base_dir = trailingslashit((string) ($uploads['basedir'] ?? ''));

            if ($base_url !== '' && $base_dir !== '' && strpos((string) $src[0], $base_url) === 0) {
                $relative = substr((string) $src[0], strlen($base_url));
                $relative = (string) preg_replace('/[?#].*$/', '', $relative);
                $candidate = $base_dir . ltrim($relative, '/');

                if (self::is_embeddable_image($candidate)) {
                    return $candidate;
                }
            }
        }

        $original = get_attached_file($image_id);

        if (is_string($original) && self::is_embeddable_image($original)) {
            return $original;
        }

        return '';
    }

    private static function is_embeddable_image(string $path): bool
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return false;
        }

        $size = @filesize($path);

        if ($size === false || $size <= 0 || $size > 1024 * 1024) {
            return false;
        }

        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
            return true;
        }

        if ($ext === 'webp') {
            return function_exists('imagecreatefromwebp');
        }

        if ($ext === 'avif') {
            return function_exists('imagecreatefromavif');
        }

        return false;
    }

    /**
     * خروجی جایگزین HTML با پسوند xls برای زمانی که ZipArchive در دسترس نیست.
     */
    private static function output_html_xls(array $headers, array $rows, string $filename): void
    {
        nocache_headers();
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        echo "\xEF\xBB\xBF";
        ?>
<html xmlns:x="urn:schemas-microsoft-com:office:excel">
<head>
<meta charset="utf-8">
<style>
table{border-collapse:collapse;font-family:Tahoma,Arial,sans-serif;font-size:11px}
th,td{border:1px solid #000;padding:4px 6px;text-align:right;vertical-align:middle}
th{background:#d9d9d9;font-weight:700;text-align:center}
img{max-width:56px;max-height:56px}
</style>
</head>
<body dir="rtl">
<table dir="rtl" border="1">
<thead>
<tr>
<?php foreach ($headers as $header): ?>
<th><?php echo esc_html($header); ?></th>
<?php endforeach; ?>
</tr>
</thead>
<tbody>
<?php foreach ($rows as $row): ?>
<tr>
<?php foreach ($row as $column_index => $cell): ?>
<?php
$cell = is_array($cell) ? $cell : ['type' => 'string', 'value' => (string) $cell];
$type = isset($cell['type']) ? (string) $cell['type'] : 'string';
$url = isset($cell['url']) ? (string) $cell['url'] : '';
$value = isset($cell['value']) ? (string) $cell['value'] : '';
?>
<td>
<?php if ($column_index === 1): ?>
<?php
$image_url = '';

if (!empty($cell['image_url'])) {
    $image_url = (string) $cell['image_url'];
} elseif ($type === 'string' && $url !== '') {
    $image_url = $url;
}

if ($image_url !== '') {
    echo '<img src="' . esc_url($image_url) . '" width="56" height="56" alt="">';
} elseif ($value !== '') {
    echo esc_html($value);
}
?>
<?php elseif ($column_index === 2 && $url !== ''): ?>
<a href="<?php echo esc_url($url); ?>"><?php echo esc_html($value); ?></a>
<?php else: ?>
<?php echo esc_html($value); ?>
<?php endif; ?>
</td>
<?php endforeach; ?>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</body>
</html>
        <?php
        exit;
    }
}
}
