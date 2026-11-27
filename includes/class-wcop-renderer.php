<?php
defined('ABSPATH') || exit;

if (!class_exists('WCOP_Renderer')) {
    final class WCOP_Renderer
    {
        public static function render_table(array $orders): void
        {
            ?>
            <table class="wcop-table" dir="rtl">
                <thead>
                    <tr>
                        <th class="wcop-col-number">ردیف</th>
                        <th class="wcop-col-date">تاریخ و ساعت</th>
                        <th class="wcop-col-address">آدرس کامل</th>
                        <th class="wcop-col-method">نحوه سفارش</th>
                        <th class="wcop-col-items">محصولات سفارش</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                if (empty($orders)) {
                    ?>
                    <tr>
                        <td colspan="5" class="wcop-empty">سفارشی با فیلترهای انتخاب‌شده پیدا نشد.</td>
                    </tr>
                    <?php
                } else {
                    $row_number = 0;

                    foreach ($orders as $order) {
                        if (!($order instanceof \WC_Order)) {
                            continue;
                        }

                        $row_number++;

                        $date_info = WCOP_Helpers::format_order_date($order);
                        $date = isset($date_info[0]) ? $date_info[0] : '';
                        $time = isset($date_info[1]) ? $date_info[1] : '';

                        $address_parts = WCOP_Helpers::format_address_parts($order);
                        $name    = isset($address_parts['name'])    ? $address_parts['name']    : '';
                        $addr    = isset($address_parts['address']) ? $address_parts['address'] : '';

                        $phone    = (string) $order->get_billing_phone();
                        $phone_fa = $phone !== '' ? WCOP_Helpers::persian_digits($phone) : '';
                        $name_display = $phone_fa !== '' ? trim($name . ' (' . $phone_fa . ')') : $name;

                        $order_id_fa = WCOP_Helpers::persian_digits($order->get_id());

                        $method = (string) $order->get_shipping_method();

                        ?>
                        <tr>
                            <td class="wcop-number">
                                <?php echo esc_html(WCOP_Helpers::persian_digits($row_number)); ?>
                            </td>

                            <td class="wcop-date">
                                <span><?php echo esc_html(WCOP_Helpers::persian_digits($date)); ?></span>
                                <span><?php echo esc_html(WCOP_Helpers::persian_digits($time)); ?></span>
                                <span class="wcop-order-id">#<?php echo esc_html($order_id_fa); ?></span>
                            </td>

                            <td class="wcop-address">
                                <?php if ($name_display !== '') { ?>
                                    <strong><?php echo esc_html($name_display); ?></strong>
                                    <?php if ($addr !== '') { ?>
                                        <span class="wcop-address-separator"> | </span>
                                    <?php } ?>
                                <?php } ?>
                                <span><?php echo esc_html($addr); ?></span>
                            </td>

                            <td class="wcop-method">
                                <?php echo esc_html($method !== '' ? $method : 'ثبت نشده'); ?>
                            </td>

                            <td class="wcop-items">
                                <div class="wcop-items-grid">
                                    <?php
                                    $items = $order->get_items('line_item');

                                    if (empty($items)) {
                                        ?>
                                        <span>محصولی ثبت نشده است.</span>
                                        <?php
                                    } else {
                                        $item_number = 0;

                                        foreach ($items as $item) {
                                            $product = $item->get_product();

                                            if ($product && $product->is_type('variation')) {
                                                $product_id = $product->get_id();
                                            } else {
                                                $product_id = $item->get_product_id();
                                            }

                                            $item_number++;
                                            $quantity     = WCOP_Helpers::persian_digits($item->get_quantity());
                                            $item_num_fa  = WCOP_Helpers::persian_digits($item_number);
                                            $product_id_fa = WCOP_Helpers::persian_digits($product_id);
                                            ?>
                                            <div class="wcop-item">
                                                <span class="wcop-item-number"><?php echo esc_html($item_num_fa); ?>.</span>
                                                <span class="wcop-product-name"><?php echo esc_html($item->get_name()); ?></span>
                                                <span class="wcop-quantity">x<?php echo esc_html($quantity); ?></span>
                                                <span class="wcop-product-id">| شناسه: <?php echo esc_html($product_id_fa); ?></span>
                                            </div>
                                            <?php
                                        }
                                    }
                                    ?>
                                </div>
                            </td>
                        </tr>
                        <?php
                    }
                }
                ?>
                </tbody>
            </table>
            <?php
        }

        public static function render_standalone(array $orders, array $filters): void
        {
            $site_name = get_bloginfo('name');

            nocache_headers();
            header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
            ?>
            <!doctype html>
            <html <?php language_attributes(); ?>>
            <head>
                <meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title><?php echo esc_html('چاپ سفارش‌ها | ' . $site_name); ?></title>
                <style>
                    *{box-sizing:border-box}
                    html,body{margin:0;padding:0;background:#fff;color:#000;font-family:Estedad,Tahoma,Arial,sans-serif;font-size:12px}
                    body{padding:18px}
                    .wcop-print-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}
                    .wcop-print-head h1{font-size:17px;margin:0}
                    .wcop-print-actions{display:flex;gap:8px}
                    .wcop-print-actions button{font:inherit;padding:8px 14px;border:1px solid #555;background:#f4f4f4;color:#000;cursor:pointer}
                    .wcop-table{width:100%;border:1px solid #000!important;border-collapse:collapse!important;border-spacing:0!important;table-layout:fixed!important;background:#fff!important}
                    .wcop-table th,.wcop-table td{border:1px solid #000!important;padding:6px 5px!important;text-align:right;vertical-align:top;background:#fff;color:#000;overflow-wrap:anywhere;line-height:1.6}
                    .wcop-table th{border-bottom:2px solid #000!important;background:#eee!important;font-weight:700}
                    .wcop-col-number{width:5%}
                    .wcop-col-date{width:12%}
                    .wcop-col-address{width:29%}
                    .wcop-col-method{width:14%}
                    .wcop-col-items{width:40%}
                    .wcop-number,.wcop-date{text-align:center!important;vertical-align:middle!important}
                    .wcop-date span{display:block}
                    .wcop-address-separator{white-space:nowrap}
                    .wcop-items-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));direction:rtl;column-gap:8px;row-gap:2px;align-items:start}
                    .wcop-item{display:block;min-width:0;padding:2px 3px;line-height:1.5;overflow-wrap:anywhere;border-bottom:1px solid #e2e2e2}
                    .wcop-item-number{font-weight:600}
                    .wcop-product-name{font-weight:500}
                    .wcop-quantity{white-space:nowrap}
                    .wcop-product-id{font-size:10px;white-space:normal}
                    .wcop-empty{text-align:center!important;padding:20px!important}
                    @media print{
                        @page{size:A4 portrait;margin:7mm}
                        html,body{margin:0!important;padding:0!important;background:#fff!important}
                        body{font-size:10px!important}
                        .wcop-print-actions{display:none!important}
                        .wcop-print-head{margin-bottom:7px}
                        .wcop-print-head h1{font-size:14px}
                        .wcop-table{width:100%!important;border:1px solid #000!important;border-collapse:collapse!important;border-spacing:0!important;table-layout:fixed!important}
                        .wcop-table thead{display:table-header-group}
                        .wcop-table tr{break-inside:avoid;page-break-inside:avoid}
                        .wcop-table th,.wcop-table td{border:1px solid #000!important;padding:4px 3px!important;color:#000!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
                        .wcop-table th{background:#eee!important;border-bottom:2px solid #000!important}
                        .wcop-number,.wcop-date{text-align:center!important}
                        .wcop-items-grid{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:5px;row-gap:1px}
                        .wcop-item{padding:1px 2px!important;line-height:1.35!important;border-bottom:1px solid #ddd!important}
                        .wcop-product-id{font-size:9px}
                    }
                </style>
            </head>
            <body dir="rtl">
                <header class="wcop-print-head">
                    <h1><?php echo esc_html($site_name . ' | گزارش سفارش‌ها'); ?></h1>
                    <div class="wcop-print-actions">
                        <button type="button" onclick="window.print()">چاپ گزارش</button>
                        <button type="button" onclick="window.close()">بستن صفحه</button>
                    </div>
                </header>

                <?php self::render_table($orders); ?>
            </body>
            </html>
            <?php
            exit;
        }
    }
}
