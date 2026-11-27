<?php
defined('ABSPATH')||exit;

if(!class_exists('WCOP_Production')){
final class WCOP_Production{
    private static function validate_filters(array $source):array{
        $raw_from=isset($source['wcop_from'])&&is_string($source['wcop_from'])?sanitize_text_field(wp_unslash($source['wcop_from'])):'';
        $raw_to=isset($source['wcop_to'])&&is_string($source['wcop_to'])?sanitize_text_field(wp_unslash($source['wcop_to'])):'';
        $raw_statuses=isset($source['wcop_status'])?wp_unslash($source['wcop_status']):null;
        $allowed=WCOP_Helpers::get_allowed_statuses();
        $valid_statuses=is_array($raw_statuses)&&!empty($raw_statuses);
        $safe_statuses=[];
        if($valid_statuses){
            foreach($raw_statuses as $status){
                if(!is_string($status)||!isset($allowed[sanitize_key($status)])){
                    $valid_statuses=false;
                    break;
                }
                $safe_statuses[]=sanitize_key($status);
            }
        }
        $from=WCOP_Helpers::sanitize_date($raw_from);
        $to=WCOP_Helpers::sanitize_date($raw_to);
        $safe_source=[
            'wcop_from'=>$from,
            'wcop_to'=>$to,
            'wcop_status'=>$safe_statuses,
            'wcop_sort'=>isset($source['wcop_sort'])&&is_string($source['wcop_sort'])?sanitize_key(wp_unslash($source['wcop_sort'])):'DESC'
        ];
        $filters=WCOP_Helpers::get_filters($safe_source);
        $valid=$from!==''&&$to!==''&&$from<=$to&&$valid_statuses&&!empty($filters['statuses']);
        return ['valid'=>$valid,'filters'=>array_merge($filters,['from'=>$from,'to'=>$to])];
    }

    public static function render_admin_page():void{
        if(!current_user_can('manage_woocommerce')){
            wp_die('شما اجازه دسترسی به این صفحه را ندارید.','عدم دسترسی',['response'=>403]);
        }
        $submitted=isset($_GET['wcop_production_search']);
        $checked=$submitted?self::validate_filters(wp_unslash($_GET)):['valid'=>false,'filters'=>WCOP_Helpers::get_filters([])];
        $filters=$checked['filters'];
        $valid=$checked['valid'];
        $statuses=WCOP_Helpers::get_allowed_statuses();
        $orders=$valid?WCOP_Orders::get_orders($filters):[];
        $products=$valid?self::aggregate($orders):[];
        $days=$valid?self::days($filters['from'],$filters['to']):0;
        ?>
        <div class="wrap wcop-wrap" dir="rtl">
            <h1>چاپ لیست تولید</h1>
            <p>بازه زمانی و وضعیت سفارش‌ها را انتخاب کنید تا مجموع محصولات موردنیاز تولید محاسبه شود.</p>
            <form class="wcop-filters wcop-production-filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                <input type="hidden" name="page" value="wcop-production">
                <input type="hidden" name="wcop_production_search" value="1">
                <div class="wcop-filter-dates">
                    <label>از تاریخ<input type="date" name="wcop_from" value="<?php echo esc_attr($filters['from']); ?>" required></label>
                    <label>تا تاریخ<input type="date" name="wcop_to" value="<?php echo esc_attr($filters['to']); ?>" required></label>
                </div>
                <fieldset class="wcop-statuses">
                    <legend>وضعیت سفارش</legend>
                    <?php foreach($statuses as $key=>$label): ?>
                    <label><input type="checkbox" name="wcop_status[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key,$filters['statuses'],true)); ?>><?php echo esc_html(str_replace('وضعیت سفارش ','',$label)); ?></label>
                    <?php endforeach; ?>
                </fieldset>
                <div class="wcop-filter-actions">
                    <button class="button button-primary" type="submit">ساخت لیست تولید</button>
                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=wcop-production')); ?>">پاک‌کردن فیلترها</a>
                </div>
                <p class="wcop-status-error" hidden style="color:#b32d2e">حداقل یک وضعیت سفارش را انتخاب کنید.</p>
            </form>
            <?php if($valid): ?>
            <div class="wcop-results">
                <div class="wcop-production-summary">
                    <p>بازه گزارش: <strong><?php echo esc_html(WCOP_Helpers::persian_digits($filters['from'])); ?></strong> تا <strong><?php echo esc_html(WCOP_Helpers::persian_digits($filters['to'])); ?></strong></p>
                    <p>تعداد روزها: <strong><?php echo esc_html(WCOP_Helpers::persian_digits($days)); ?></strong></p>
                    <p>تعداد سفارش‌ها: <strong><?php echo esc_html(WCOP_Helpers::persian_digits(count($orders))); ?></strong></p>
                    <p>تعداد انواع محصول: <strong><?php echo esc_html(WCOP_Helpers::persian_digits(count($products))); ?></strong></p>
                </div>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" target="_blank">
                    <input type="hidden" name="action" value="wcop_print_production">
                    <?php wp_nonce_field('wcop_print_production','wcop_production_nonce'); ?>
                    <input type="hidden" name="wcop_from" value="<?php echo esc_attr($filters['from']); ?>">
                    <input type="hidden" name="wcop_to" value="<?php echo esc_attr($filters['to']); ?>">
                    <?php foreach($filters['statuses'] as $status): ?>
                    <input type="hidden" name="wcop_status[]" value="<?php echo esc_attr($status); ?>">
                    <?php endforeach; ?>
                    <button class="button button-primary" type="submit">باز کردن صفحه چاپ لیست تولید</button>
                </form>
                <div class="wcop-preview"><?php self::render_table($products); ?></div>
            </div>
            <?php elseif($submitted): ?>
            <div class="notice notice-error"><p>درخواست نامعتبر است. تاریخ‌ها را بررسی کنید و حداقل یک وضعیت سفارش انتخاب کنید. تاریخ شروع نباید بعد از تاریخ پایان باشد.</p></div>
            <?php endif; ?>
        </div>
        <script>
        document.addEventListener('DOMContentLoaded',function(){
            var f=document.querySelector('.wcop-production-filters');
            if(!f)return;
            f.addEventListener('submit',function(e){
                var boxes=f.querySelectorAll('input[name="wcop_status[]"]');
                var ok=Array.from(boxes).some(function(b){return b.checked;});
                var from=f.querySelector('[name="wcop_from"]');
                var to=f.querySelector('[name="wcop_to"]');
                var err=f.querySelector('.wcop-status-error');
                if(!ok){e.preventDefault();err.hidden=false;}
                else{err.hidden=true;}
                if(from.value&&to.value&&from.value>to.value){
                    e.preventDefault();
                    alert('تاریخ شروع نباید بعد از تاریخ پایان باشد.');
                    to.focus();
                }
            });
        });
        </script>
        <?php
    }

    private static function is_private_product(WC_Product $product):bool{
        if($product->get_status()==='private')return true;
        $parent_id=$product->get_parent_id();
        return $parent_id>0&&get_post_status($parent_id)==='private';
    }

    public static function aggregate(array $orders):array{
        $products=[];
        foreach($orders as $order){
            if(!($order instanceof WC_Order))continue;
            foreach($order->get_items('line_item') as $item){
                $product=$item->get_product();
                if(!$product||self::is_private_product($product))continue;
                $id=$product->get_id()?:$item->get_product_id();
                if(!$id)continue;
                if(!isset($products[$id])){
                    $products[$id]=['id'=>$id,'name'=>$item->get_name(),'quantity'=>0];
                }
                $products[$id]['quantity']+=(float)$item->get_quantity();
            }
        }
        uasort($products,static function($a,$b){
            return strnatcasecmp(remove_accents($a['name']),remove_accents($b['name']));
        });
        return array_values($products);
    }

    public static function days(string $from,string $to):int{
        try{
            $a=new DateTimeImmutable($from);
            $b=new DateTimeImmutable($to);
            if($b<$a)return 0;
            return (int)$a->diff($b)->format('%a')+1;
        }catch(Throwable $e){
            return 0;
        }
    }

    public static function render_table(array $products):void{
        $total=count($products);
        $rows=(int)ceil($total/3);
        ?>
        <table class="wcop-table wcop-production-table" dir="rtl">
            <colgroup>
                <?php for($i=0;$i<3;$i++): ?>
                <col class="wcop-col-number">
                <col class="wcop-col-name">
                <col class="wcop-col-quantity">
                <?php endfor; ?>
            </colgroup>
            <thead>
                <tr>
                    <?php for($group=0;$group<3;$group++): ?>
                    <th class="wcop-production-number">ردیف</th>
                    <th class="wcop-production-name">نام محصول</th>
                    <th class="wcop-production-quantity">تعداد</th>
                    <?php endfor; ?>
                </tr>
            </thead>
            <tbody>
                <?php if(!$products): ?>
                <tr><td colspan="9" class="wcop-empty">محصولی در سفارش‌های این بازه پیدا نشد.</td></tr>
                <?php else: ?>
                    <?php for($row=0;$row<$rows;$row++): ?>
                    <tr>
                        <?php for($group=0;$group<3;$group++):
                            $index=$row*3+$group;
                            if(isset($products[$index])):
                                $product=$products[$index];
                                $quantity=rtrim(rtrim(number_format((float)$product['quantity'],3,'.',''),'0'),'.');
                        ?>
                        <td class="wcop-production-number"><?php echo esc_html(WCOP_Helpers::persian_digits($index+1)); ?></td>
                        <td class="wcop-production-name"><?php echo esc_html($product['name']); ?></td>
                        <td class="wcop-production-quantity"><?php echo esc_html(WCOP_Helpers::persian_digits($quantity)); ?></td>
                        <?php else: ?>
                        <td></td><td></td><td></td>
                        <?php endif;endfor; ?>
                    </tr>
                    <?php endfor; ?>
                <?php endif; ?>
            </tbody>
        </table>
        <?php
    }

    public static function handle_print():void{
        if(!current_user_can('manage_woocommerce')){
            wp_die('شما اجازه چاپ این گزارش را ندارید.','عدم دسترسی',['response'=>403]);
        }
        if(!isset($_POST['wcop_production_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wcop_production_nonce'])),'wcop_print_production')){
            wp_die('درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.','خطای امنیتی',['response'=>403]);
        }
        $checked=self::validate_filters(wp_unslash($_POST));
        if(!$checked['valid']){
            wp_die('بازه زمانی یا وضعیت سفارش‌ها نامعتبر است. تاریخ شروع باید قبل یا برابر تاریخ پایان باشد و حداقل یک وضعیت سفارش انتخاب شود.','درخواست نامعتبر',['response'=>400]);
        }
        $filters=$checked['filters'];
        $orders=WCOP_Orders::get_orders($filters);
        $products=self::aggregate($orders);
        $days=self::days($filters['from'],$filters['to']);
        $site=get_bloginfo('name');
        nocache_headers();
        header('Content-Type: text/html; charset='.get_bloginfo('charset'));
        ?>
        <!doctype html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
            <meta name="viewport" content="width=device-width,initial-scale=1">
            <title><?php echo esc_html('لیست تولید | '.$site); ?></title>
            <style>
            *{box-sizing:border-box}
            html,body{margin:0;padding:0;background:#fff;color:#000;font-family:Estedad,Tahoma,Arial,sans-serif;font-size:12px}
            body{padding:18px}
            .wcop-print-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}
            .wcop-print-head h1{font-size:17px;margin:0}
            .wcop-print-actions{display:flex;gap:8px}
            .wcop-print-actions button{font:inherit;padding:8px 14px;border:1px solid #555;background:#f4f4f4;color:#000;cursor:pointer}
            .wcop-production-meta{display:flex;flex-wrap:wrap;gap:8px 24px;margin:10px 0 16px;padding:10px;border:1px solid #777}
            .wcop-table{width:100%;border:1px solid #000!important;border-collapse:collapse!important;border-spacing:0!important;table-layout:fixed!important;background:#fff!important}
            .wcop-table th,.wcop-table td{border:1px solid #777!important;padding:7px 5px!important;text-align:right;vertical-align:middle;background:#fff;color:#000;overflow-wrap:anywhere;line-height:1.65}
            .wcop-table th{border-top:1px solid #000!important;border-bottom:2px solid #000!important;background:#eee!important;font-weight:700;text-align:center}
            .wcop-table .wcop-production-number,.wcop-table .wcop-production-quantity{border-color:#c5c5c5!important;color:#333;font-family:Tahoma,Arial,sans-serif;font-size:10px;text-align:center!important}
            .wcop-table .wcop-production-name{font-size:11px;font-weight:500;text-align:right!important}
            .wcop-table .wcop-production-quantity{font-weight:700;background:#fafafa}
            .wcop-table .wcop-production-number{background:#f7f7f7}
            .wcop-table .wcop-col-number{width:4.5%}
            .wcop-table .wcop-col-name{width:22%}
            .wcop-table .wcop-col-quantity{width:6.833%}
            .wcop-table thead th:nth-child(3),
            .wcop-table thead th:nth-child(6),
            .wcop-table tbody td:nth-child(3),
            .wcop-table tbody td:nth-child(6){border-left:2.5px solid #000!important}
            .wcop-table thead th:nth-child(4),
            .wcop-table thead th:nth-child(7),
            .wcop-table tbody td:nth-child(4),
            .wcop-table tbody td:nth-child(7){border-right:2.5px solid #000!important}
            .wcop-empty{text-align:center!important;padding:20px!important}
            @media print{
                @page{size:A4 portrait;margin:8mm}
                html,body{margin:0!important;padding:0!important;background:#fff!important}
                body{font-size:9px!important}
                .wcop-print-actions{display:none!important}
                .wcop-print-head{margin-bottom:8px}
                .wcop-print-head h1{font-size:14px}
                .wcop-production-meta{gap:5px 14px;margin:7px 0 10px;padding:6px}
                .wcop-table{width:100%!important;border:1px solid #000!important;border-collapse:collapse!important;table-layout:fixed!important}
                .wcop-table thead{display:table-header-group}
                .wcop-table tr{break-inside:avoid;page-break-inside:avoid}
                .wcop-table th,.wcop-table td{padding:5px 3px!important;color:#000!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
                .wcop-table th{background:#eee!important}
                .wcop-table .wcop-production-number,.wcop-table .wcop-production-quantity{font-size:8px!important;border-color:#c5c5c5!important}
                .wcop-table .wcop-production-name{font-size:9px!important}
                .wcop-table thead th:nth-child(3),
                .wcop-table thead th:nth-child(6),
                .wcop-table tbody td:nth-child(3),
                .wcop-table tbody td:nth-child(6){border-left:2.5px solid #000!important}
                .wcop-table thead th:nth-child(4),
                .wcop-table thead th:nth-child(7),
                .wcop-table tbody td:nth-child(4),
                .wcop-table tbody td:nth-child(7){border-right:2.5px solid #000!important}
            }
            </style>
        </head>
        <body dir="rtl">
            <header class="wcop-print-head">
                <h1><?php echo esc_html($site.' | لیست تولید'); ?></h1>
                <div class="wcop-print-actions">
                    <button type="button" onclick="window.print()">چاپ لیست</button>
                    <button type="button" onclick="window.close()">بستن صفحه</button>
                </div>
            </header>
            <div class="wcop-production-meta">
                <span>بازه زمانی: <strong><?php echo esc_html(WCOP_Helpers::persian_digits($filters['from'].' تا '.$filters['to'])); ?></strong></span>
                <span>تعداد روزها: <strong><?php echo esc_html(WCOP_Helpers::persian_digits($days)); ?></strong></span>
                <span>تعداد سفارش‌ها: <strong><?php echo esc_html(WCOP_Helpers::persian_digits(count($orders))); ?></strong></span>
                <span>تعداد انواع محصول: <strong><?php echo esc_html(WCOP_Helpers::persian_digits(count($products))); ?></strong></span>
            </div>
            <?php self::render_table($products); ?>
        </body>
        </html>
        <?php
        exit;
    }
}}
