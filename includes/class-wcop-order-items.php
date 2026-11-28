<?php
defined('ABSPATH')||exit;

if(!class_exists('WCOP_Order_Items')){
final class WCOP_Order_Items{

    /**
     * admin-post action used by the standalone items page.
     */
    public const ACTION='wcop_order_items';

    /**
     * Register hooks. Called from WCOP_Admin::instance().
     */
    public static function register_hooks():void{
        add_action('add_meta_boxes',[__CLASS__,'register_meta_box']);
        add_action('admin_post_'.self::ACTION,[__CLASS__,'handle_print']);
    }

    /**
     * Register the meta box on the order edit screen.
     *
     * Works with both classic orders storage (shop_order post screen)
     * and HPOS (WooCommerce custom orders tables). The screen id is
     * read at runtime because WooCommerce versions differ in how the
     * order edit screen is named, and not all versions expose a
     * public screen id constant.
     */
    public static function register_meta_box():void{
        $screen=get_current_screen();

        if(!$screen){
            return;
        }

        $screen_id=(string)$screen->id;
        $action=isset($_GET['action'])?sanitize_key(wp_unslash($_GET['action'])):'';

        $is_classic_order_edit=('shop_order'===$screen_id&&'edit'===$action);
        $is_hpos_order_edit=(0===strpos($screen_id,'woocommerce_page_wc-orders')&&'edit'===$action);

        if(!$is_classic_order_edit&&!$is_hpos_order_edit){
            return;
        }

        add_meta_box(
            'wcop_order_items',
            'چاپ اقلام سفارش',
            [__CLASS__,'render_meta_box'],
            $screen_id,
            'side',
            'high'
        );
    }

    /**
     * URL of the standalone order items page.
     */
    public static function print_url(int $order_id):string{
        return add_query_arg([
            'action'=>self::ACTION,
            'order'=>$order_id,
            '_wpnonce'=>wp_create_nonce(self::ACTION.'_'.$order_id),
        ],admin_url('admin-post.php'));
    }

    /**
     * Render the button inside the meta box.
     *
     * HPOS passes a WC_Order, classic storage passes a WP_Post.
     */
    public static function render_meta_box($post_or_order):void{
        $order=$post_or_order instanceof WP_Post
            ?wc_get_order((int)$post_or_order->ID)
            :$post_or_order;

        if(!$order instanceof WC_Order||!current_user_can('manage_woocommerce')){
            return;
        }

        $url=self::print_url((int)$order->get_id());
        ?>
        <p>جدول اقلام این سفارش را در صفحه‌ای مستقل ببینید و در صورت نیاز چاپ کنید.</p>
        <style>.wcop-order-items-button{display:block;width:100%;text-align:center;padding:6px 0 8px}</style>
        <a
            class="button button-primary wcop-order-items-button"
            href="<?php echo esc_url($url); ?>"
            target="_blank"
            rel="noopener noreferrer"
        >نمایش اقلام سفارش</a>
        <?php
    }

    /**
     * Format money using the order currency.
     */
    private static function format_money(float $amount,WC_Order $order):string{
        if(!function_exists('wc_price')){
            return (string) $amount;
        }

        return (string) wc_price($amount,['currency'=>$order->get_currency()]);
    }

    /**
     * Handle the standalone items page request.
     */
    public static function handle_print():void{
        if(!current_user_can('manage_woocommerce')){
            wp_die('شما اجازه مشاهده این صفحه را ندارید.','عدم دسترسی',['response'=>403]);
        }

        $order_id=isset($_GET['order'])?absint($_GET['order']):0;
        $nonce=isset($_GET['_wpnonce'])?sanitize_text_field(wp_unslash($_GET['_wpnonce'])):'';

        if(!$order_id||!wp_verify_nonce($nonce,self::ACTION.'_'.$order_id)){
            wp_die('درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.','خطای امنیتی',['response'=>403]);
        }

        $order=wc_get_order($order_id);

        if(!$order instanceof WC_Order){
            wp_die('سفارش موردنظر پیدا نشد.','یافت نشد',['response'=>404]);
        }

        self::render_standalone($order);
    }

    /**
     * Order items table.
     *
     * Displays:
     * - Row number
     * - Product thumbnail (optional)
     * - Product name with link
     * - Unit price at order time (optional)
     * - Quantity
     * - Line total (optional)
     *
     * @param array $args {
     *     @type bool   $show_images   نمایش تصویر محصول. پیش‌فرض true.
     *     @type bool   $show_prices   نمایش قیمت واحد و جمع ردیف. پیش‌فرض true.
     *     @type string $wrapper_class کلاس اضافی برای عنصر والد.
     * }
     */
    public static function render_items_table(WC_Order $order,array $args=[]):void{
        $args=wp_parse_args($args,[
            'show_images'=>true,
            'show_prices'=>true,
            'wrapper_class'=>'',
        ]);

        $show_images=(bool)$args['show_images'];
        $show_prices=(bool)$args['show_prices'];
        $wrapper_class=trim((string)$args['wrapper_class']);
        $columns=3+($show_prices?2:0);

        $items=$order->get_items('line_item');
        ?>
        <div class="wcop-order-items<?php echo $wrapper_class!==''?' '.esc_attr($wrapper_class):''; ?>" dir="rtl">

            <table class="wcop-order-items__table">

                <thead class="wcop-order-items__head">

                    <tr class="wcop-order-items__header-row">

                        <th class="wcop-order-items__header wcop-order-items__header--index">
                            <?php echo esc_html__('ردیف','woocommerce-order-print'); ?>
                        </th>

                        <th class="wcop-order-items__header wcop-order-items__header--product">
                            <?php echo esc_html__('محصول','woocommerce-order-print'); ?>
                        </th>

                        <?php if($show_prices): ?>
                        <th class="wcop-order-items__header wcop-order-items__header--unit-price">
                            <?php echo esc_html__('قیمت واحد','woocommerce-order-print'); ?>
                        </th>
                        <?php endif; ?>

                        <th class="wcop-order-items__header wcop-order-items__header--quantity">
                            <?php echo esc_html__('تعداد','woocommerce-order-print'); ?>
                        </th>

                        <?php if($show_prices): ?>
                        <th class="wcop-order-items__header wcop-order-items__header--total">
                            <?php echo esc_html__('جمع','woocommerce-order-print'); ?>
                        </th>
                        <?php endif; ?>

                    </tr>

                </thead>

                <tbody class="wcop-order-items__body">

                    <?php if(empty($items)): ?>

                    <tr>
                        <td colspan="<?php echo esc_attr($columns); ?>" class="wcop-order-items__empty">محصولی در این سفارش ثبت نشده است.</td>
                    </tr>

                    <?php
                    else:

                        $row_number=1;

                        foreach($items as $item):

                            if(!$item instanceof WC_Order_Item_Product){
                                continue;
                            }

                            $product=$item->get_product();
                            $product_id=(int)$item->get_product_id();
                            $product_name=(string)$item->get_name();
                            $quantity=(int)$item->get_quantity();

                            if($quantity<1){
                                $quantity=1;
                            }

                            /*
                             * IMPORTANT:
                             *
                             * get_subtotal() is stored on the order item itself.
                             * It does not use the product's current price.
                             *
                             * Therefore, if the product price changes later,
                             * this value remains the price recorded at order time.
                             */
                            $line_subtotal=(float)$item->get_subtotal();

                            /*
                             * Unit price at the time of purchase.
                             */
                            $unit_price=$line_subtotal/$quantity;

                            /*
                             * Row total is explicitly calculated as:
                             *
                             * quantity × historical unit price
                             */
                            $line_total=$unit_price*$quantity;

                            $product_url=($product_id&&$product)?get_permalink($product_id):'';

                            $image_html='';

                            if($show_images&&$product){
                                $image_id=(int)$product->get_image_id();

                                if($image_id){
                                    $image_html=wp_get_attachment_image(
                                        $image_id,
                                        [40,40],
                                        false,
                                        [
                                            'class'=>'wcop-order-items__product-image',
                                            'width'=>40,
                                            'height'=>40,
                                            'loading'=>'lazy',
                                            'alt'=>$product_name,
                                        ]
                                    );
                                }
                            }
                            ?>

                            <tr class="wcop-order-items__row">

                                <td
                                    class="wcop-order-items__cell wcop-order-items__cell--index"
                                    data-label="<?php echo esc_attr__('ردیف','woocommerce-order-print'); ?>"
                                >
                                    <span class="wcop-order-items__index">
                                        <?php echo esc_html(WCOP_Helpers::persian_digits($row_number)); ?>
                                    </span>
                                </td>

                                <td
                                    class="wcop-order-items__cell wcop-order-items__cell--product"
                                    data-label="<?php echo esc_attr__('محصول','woocommerce-order-print'); ?>"
                                >

                                    <div class="wcop-order-items__product<?php echo $show_images?'':' wcop-order-items__product--text'; ?>">

                                        <?php if($show_images): ?>
                                        <div class="wcop-order-items__product-image-wrapper">

                                            <?php if($image_html): ?>
                                                <?php echo wp_kses_post($image_html); ?>
                                            <?php endif; ?>

                                        </div>
                                        <?php endif; ?>

                                        <div class="wcop-order-items__product-name">

                                            <?php if($product_url): ?>
                                                <a
                                                    class="wcop-order-items__product-link"
                                                    href="<?php echo esc_url($product_url); ?>"
                                                ><?php echo esc_html($product_name); ?></a>
                                            <?php else: ?>
                                                <span class="wcop-order-items__product-link wcop-order-items__product-link--unavailable">
                                                    <?php echo esc_html($product_name); ?>
                                                </span>
                                            <?php endif; ?>

                                        </div>

                                    </div>

                                </td>

                                <?php if($show_prices): ?>
                                <td
                                    class="wcop-order-items__cell wcop-order-items__cell--unit-price"
                                    data-label="<?php echo esc_attr__('قیمت واحد','woocommerce-order-print'); ?>"
                                >
                                    <span class="wcop-order-items__unit-price">
                                        <?php echo wp_kses_post(self::format_money($unit_price,$order)); ?>
                                    </span>
                                </td>
                                <?php endif; ?>

                                <td
                                    class="wcop-order-items__cell wcop-order-items__cell--quantity"
                                    data-label="<?php echo esc_attr__('تعداد','woocommerce-order-print'); ?>"
                                >
                                    <span class="wcop-order-items__quantity">
                                        <?php echo esc_html(WCOP_Helpers::persian_digits($quantity)); ?>
                                    </span>
                                </td>

                                <?php if($show_prices): ?>
                                <td
                                    class="wcop-order-items__cell wcop-order-items__cell--total"
                                    data-label="<?php echo esc_attr__('جمع','woocommerce-order-print'); ?>"
                                >
                                    <span class="wcop-order-items__line-total">
                                        <?php echo wp_kses_post(self::format_money($line_total,$order)); ?>
                                    </span>
                                </td>
                                <?php endif; ?>

                            </tr>

                            <?php
                            $row_number++;

                        endforeach;
                    endif;
                    ?>

                </tbody>

            </table>

        </div>
        <?php
    }

    /**
     * Render the standalone items page.
     */
    public static function render_standalone(WC_Order $order):void{
        $site=get_bloginfo('name');
        $order_number=$order->get_order_number();

        $date_info=WCOP_Helpers::format_order_date($order);
        $date=isset($date_info[0])?$date_info[0]:'';
        $time=isset($date_info[1])?$date_info[1]:'';

        $status=function_exists('wc_get_order_status_name')
            ?wc_get_order_status_name($order->get_status())
            :$order->get_status();

        $items=$order->get_items('line_item');

        nocache_headers();
        header('Content-Type: text/html; charset='.get_bloginfo('charset'));
        ?>
        <!doctype html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title><?php echo esc_html('اقلام سفارش '.$order_number.' | '.$site); ?></title>
            <style>
                *{box-sizing:border-box}
                html,body{margin:0;padding:0;background:#fff;color:#000;font-family:Estedad,Tahoma,Arial,sans-serif;font-size:12px}
                body{padding:18px}
                .wcop-print-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}
                .wcop-print-head h1{font-size:17px;margin:0}
                .wcop-print-actions{display:flex;gap:8px}
                .wcop-print-actions button{font:inherit;padding:8px 14px;border:1px solid #555;background:#f4f4f4;color:#000;cursor:pointer}
                .wcop-order-items-meta{display:flex;flex-wrap:wrap;gap:8px 24px;margin:0 0 14px;padding:10px;border:1px solid #777}
                .wcop-order-items__table{width:100%;border:1px solid #000!important;border-collapse:collapse!important;border-spacing:0!important;table-layout:fixed!important;background:#fff!important}
                .wcop-order-items__table th,.wcop-order-items__table td{border:1px solid #000!important;padding:7px 5px!important;text-align:right;vertical-align:middle;overflow-wrap:anywhere;color:#111;background:#fff;line-height:1.6}
                .wcop-order-items__table th{background:#B5474B!important;color:#fff!important;border-bottom:2px solid #000!important;font-weight:700}
                .wcop-order-items__row:nth-child(even) td{background:#fafafa}
                .wcop-order-items__header--index{width:6%}
                .wcop-order-items__header--product{width:44%}
                .wcop-order-items__header--unit-price{width:16%}
                .wcop-order-items__header--quantity{width:8%}
                .wcop-order-items__header--total{width:26%}
                .wcop-order-items__cell--index,.wcop-order-items__cell--quantity{text-align:center!important}
                .wcop-order-items__product{display:flex;align-items:center;gap:8px;min-width:0}
                .wcop-order-items__product-image-wrapper{flex:0 0 40px;width:40px;height:40px;border:1px solid #ccc;background:#f4f4f4;display:flex;align-items:center;justify-content:center;overflow:hidden}
                .wcop-order-items__product-image{width:40px!important;height:40px!important;object-fit:cover;display:block;margin:0}
                .wcop-order-items__product-name{min-width:0;overflow-wrap:anywhere}
                .wcop-order-items__product-link{font-weight:600}
                a.wcop-order-items__product-link{color:#111;text-decoration:none}
                a.wcop-order-items__product-link:hover{text-decoration:underline}
                .wcop-order-items__product-link--unavailable{color:#666}
                .wcop-order-items__unit-price,.wcop-order-items__quantity{white-space:nowrap}
                .wcop-order-items__empty{text-align:center!important;padding:20px!important}
                @media print{
                    @page{size:A4 portrait;margin:8mm}
                    html,body{margin:0!important;padding:0!important;background:#fff!important}
                    body{font-size:10px!important}
                    .wcop-print-actions{display:none!important}
                    .wcop-print-head{margin-bottom:7px}
                    .wcop-print-head h1{font-size:14px}
                    .wcop-order-items-meta{gap:5px 14px;margin:7px 0 10px;padding:6px}
                    .wcop-order-items__table thead{display:table-header-group}
                    .wcop-order-items__table th,.wcop-order-items__table td{padding:5px 3px!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
                    .wcop-order-items__table th{background:#B5474B!important;color:#fff!important}
                    .wcop-order-items__table td{color:#000!important}
                    .wcop-order-items__product-image-wrapper{flex-basis:32px;width:32px;height:32px}
                    .wcop-order-items__product-image{width:32px!important;height:32px!important}
                    .wcop-order-items__row{break-inside:avoid;page-break-inside:avoid}
                    a.wcop-order-items__product-link{color:#000!important;text-decoration:none!important}
                }
            </style>
        </head>
        <body dir="rtl">
            <header class="wcop-print-head">
                <h1><?php echo esc_html($site.' | اقلام سفارش '.WCOP_Helpers::persian_digits($order_number)); ?></h1>
                <div class="wcop-print-actions">
                    <button type="button" onclick="window.print()">چاپ اقلام سفارش</button>
                    <button type="button" onclick="window.close()">بستن صفحه</button>
                </div>
            </header>

            <div class="wcop-order-items-meta">
                <span>شماره سفارش: <strong><?php echo esc_html(WCOP_Helpers::persian_digits($order_number)); ?></strong></span>
                <span>تاریخ ثبت: <strong><?php echo esc_html(WCOP_Helpers::persian_digits(trim($date.($date&&$time?' '.$time:'')))); ?></strong></span>
                <span>وضعیت: <strong><?php echo esc_html($status); ?></strong></span>
                <span>تعداد اقلام: <strong><?php echo esc_html(WCOP_Helpers::persian_digits(count($items))); ?></strong></span>
                <span>جمع کل سفارش: <strong><?php echo wp_kses_post($order->get_formatted_order_total()); ?></strong></span>
            </div>

            <?php self::render_items_table($order); ?>
        </body>
        </html>
        <?php
        exit;
    }
}}
