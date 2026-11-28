<?php
defined('ABSPATH')||exit;

/**
 * چاپ فاکتور سفارش‌ها
 *
 * این کلاس به‌صورت مستقل و بدون تغییر در بخش‌های قبلی پلاگین اضافه شده است:
 * - زیرمنوی انتخاب بازه و انتخاب سفارش‌ها
 * - زیرمنوی تنظیمات سربرگ فاکتور (تصویر، نام فروشنده، شماره تماس)
 * - صفحه چاپ مستقل که هر سفارش را در یک صفحه A4 جداگانه قرار می‌دهد
 */
if(!class_exists('WCOP_Invoice')){
final class WCOP_Invoice{

    /** نام آپشن تنظیمات سربرگ */
    public const OPTION='wcop_invoice_settings';

    /** اکشن‌های admin-post */
    public const PRINT_ACTION='wcop_print_invoices';
    public const SAVE_ACTION='wcop_save_invoice_settings';

    /** سقف تعداد فاکتور در یک درخواست چاپ */
    public const MAX_ORDERS=300;

    public static function register_hooks():void{
        add_action('admin_menu',[__CLASS__,'register_menu'],11);
        add_action('admin_bar_menu',[__CLASS__,'admin_bar_link'],91);
        add_action('admin_enqueue_scripts',[__CLASS__,'enqueue_assets']);
        add_action('admin_post_'.self::PRINT_ACTION,[__CLASS__,'handle_print']);
        add_action('admin_post_'.self::SAVE_ACTION,[__CLASS__,'handle_save_settings']);
    }

    /* ---------------------------------------------------------------------
     * منو و دارایی‌ها
     * ------------------------------------------------------------------ */

    public static function register_menu():void{
        add_submenu_page(
            'wcop-orders',
            'چاپ فاکتور سفارش‌ها',
            'چاپ فاکتور سفارش‌ها',
            'manage_woocommerce',
            'wcop-invoices',
            [__CLASS__,'render_list_page']
        );

        add_submenu_page(
            'wcop-orders',
            'تنظیمات سربرگ فاکتور',
            'تنظیمات فاکتور',
            'manage_woocommerce',
            'wcop-invoice-settings',
            [__CLASS__,'render_settings_page']
        );
    }

    public static function admin_bar_link($bar):void{
        if(!is_admin()||!current_user_can('manage_woocommerce'))return;

        $bar->add_node([
            'id'=>'wcop-invoices',
            'parent'=>'wcop-orders',
            'title'=>'چاپ فاکتور سفارش‌ها',
            'href'=>admin_url('admin.php?page=wcop-invoices'),
        ]);

        $bar->add_node([
            'id'=>'wcop-invoice-settings',
            'parent'=>'wcop-orders',
            'title'=>'تنظیمات فاکتور',
            'href'=>admin_url('admin.php?page=wcop-invoice-settings'),
        ]);
    }

    public static function enqueue_assets($hook):void{
        $pages=[
            'wcop-orders_page_wcop-invoices',
            'wcop-orders_page_wcop-invoice-settings',
        ];

        if(!in_array($hook,$pages,true))return;

        wp_enqueue_style('wcop-admin',WCOP_URL.'assets/css/admin.css',[],WCOP_VERSION);
        wp_enqueue_style('wcop-invoice-admin',WCOP_URL.'assets/css/invoice-admin.css',['wcop-admin'],WCOP_VERSION);
        wp_enqueue_script('wcop-invoice-admin',WCOP_URL.'assets/js/invoice-admin.js',[],WCOP_VERSION,true);

        if($hook==='wcop-orders_page_wcop-invoice-settings'){
            wp_enqueue_media();
        }
    }

    /* ---------------------------------------------------------------------
     * تنظیمات سربرگ
     * ------------------------------------------------------------------ */

    public static function get_settings():array{
        $defaults=[
            'image_id'=>0,
            'seller_name'=>'',
            'seller_phone'=>'',
        ];

        $saved=get_option(self::OPTION,[]);

        if(!is_array($saved)){
            $saved=[];
        }

        $settings=array_merge($defaults,array_intersect_key($saved,$defaults));

        $settings['image_id']=absint($settings['image_id']);
        $settings['seller_name']=is_string($settings['seller_name'])?$settings['seller_name']:'';
        $settings['seller_phone']=is_string($settings['seller_phone'])?$settings['seller_phone']:'';

        if($settings['image_id']&&!wp_attachment_is_image($settings['image_id'])){
            $settings['image_id']=0;
        }

        return $settings;
    }

    public static function render_settings_page():void{
        if(!current_user_can('manage_woocommerce')){
            wp_die('شما اجازه دسترسی به این صفحه را ندارید.','عدم دسترسی',['response'=>403]);
        }

        $settings=self::get_settings();
        $image_url=$settings['image_id']?wp_get_attachment_image_url($settings['image_id'],'medium'):'';
        $saved=isset($_GET['wcop_saved']);
        ?>
        <div class="wrap wcop-wrap" dir="rtl">
            <h1>تنظیمات سربرگ فاکتور</h1>
            <p>اطلاعاتی که در این صفحه ذخیره می‌کنید، در بالای همه فاکتورهای چاپی نمایش داده می‌شود.</p>

            <?php if($saved): ?>
            <div class="notice notice-success is-dismissible"><p>تنظیمات سربرگ فاکتور ذخیره شد.</p></div>
            <?php endif; ?>

            <form class="wcop-settings-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE_ACTION); ?>">
                <?php wp_nonce_field(self::SAVE_ACTION,'wcop_settings_nonce'); ?>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><label for="wcop-seller-name">نام فروشنده</label></th>
                            <td>
                                <input
                                    type="text"
                                    class="regular-text"
                                    id="wcop-seller-name"
                                    name="wcop_seller_name"
                                    value="<?php echo esc_attr($settings['seller_name']); ?>"
                                    placeholder="مثلاً: فروشگاه نمونه"
                                >
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label for="wcop-seller-phone">شماره تماس فروشنده</label></th>
                            <td>
                                <input
                                    type="text"
                                    class="regular-text"
                                    id="wcop-seller-phone"
                                    name="wcop_seller_phone"
                                    value="<?php echo esc_attr($settings['seller_phone']); ?>"
                                    placeholder="مثلاً: ۰۲۱۱۲۳۴۵۶۷۸"
                                    dir="ltr"
                                >
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">تصویر سربرگ</th>
                            <td>
                                <input
                                    type="hidden"
                                    id="wcop-seller-image"
                                    name="wcop_seller_image"
                                    value="<?php echo esc_attr($settings['image_id']); ?>"
                                >

                                <div class="wcop-image-preview" id="wcop-image-preview">
                                    <?php if($image_url): ?>
                                    <img src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($settings['seller_name']); ?>">
                                    <?php endif; ?>
                                </div>

                                <div class="wcop-image-actions">
                                    <button type="button" class="button" id="wcop-select-image">انتخاب تصویر</button>
                                    <button type="button" class="button-link-delete" id="wcop-remove-image" <?php echo $settings['image_id']?'':'hidden'; ?>>حذف تصویر</button>
                                </div>

                                <p class="wcop-settings-hint">تصویر به‌صورت خودکار در سربرگ فاکتور و متناسب با ارتفاع چاپ می‌شود. تصویر با پس‌زمینه روشن مناسب‌تر است.</p>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php submit_button('ذخیره تنظیمات'); ?>
            </form>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded',function(){
            var selectButton=document.getElementById('wcop-select-image');
            var removeButton=document.getElementById('wcop-remove-image');
            var input=document.getElementById('wcop-seller-image');
            var preview=document.getElementById('wcop-image-preview');

            if(!selectButton||!input||!preview||!window.wp||!wp.media)return;

            var frame=null;

            function renderPreview(url){
                preview.innerHTML='';

                if(url){
                    var img=document.createElement('img');
                    img.src=url;
                    img.alt='';
                    preview.appendChild(img);
                }

                if(removeButton){
                    removeButton.hidden=!input.value;
                }
            }

            selectButton.addEventListener('click',function(){
                if(!frame){
                    frame=wp.media({
                        title:'انتخاب تصویر سربرگ فاکتور',
                        button:{text:'استفاده از این تصویر'},
                        multiple:false,
                        library:{type:'image'}
                    });

                    frame.on('select',function(){
                        var attachment=frame.state().get('selection').first().toJSON();
                        input.value=attachment.id;
                        renderPreview(attachment.url);
                    });
                }

                frame.open();
            });

            if(removeButton){
                removeButton.addEventListener('click',function(){
                    input.value='';
                    renderPreview('');
                });
            }

            // وضعیت دکمه حذف را با مقدار فعلی فیلد همگام کن.
            if(removeButton){
                removeButton.hidden=!input.value;
            }
        });
        </script>
        <?php
    }

    public static function handle_save_settings():void{
        if(!current_user_can('manage_woocommerce')){
            wp_die('شما اجازه ویرایش این تنظیمات را ندارید.','عدم دسترسی',['response'=>403]);
        }

        if(
            !isset($_POST['wcop_settings_nonce'])||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wcop_settings_nonce'])),self::SAVE_ACTION)
        ){
            wp_die('درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.','خطای امنیتی',['response'=>403]);
        }

        $image_id=isset($_POST['wcop_seller_image'])?absint($_POST['wcop_seller_image']):0;

        if($image_id&&!wp_attachment_is_image($image_id)){
            $image_id=0;
        }

        $settings=[
            'image_id'=>$image_id,
            'seller_name'=>isset($_POST['wcop_seller_name'])
                ?sanitize_text_field(wp_unslash($_POST['wcop_seller_name']))
                :'',
            'seller_phone'=>isset($_POST['wcop_seller_phone'])
                ?sanitize_text_field(wp_unslash($_POST['wcop_seller_phone']))
                :'',
        ];

        update_option(self::OPTION,$settings,false);

        wp_safe_redirect(add_query_arg([
            'page'=>'wcop-invoice-settings',
            'wcop_saved'=>1,
        ],admin_url('admin.php')));

        exit;
    }

    /* ---------------------------------------------------------------------
     * صفحه انتخاب سفارش‌ها
     * ------------------------------------------------------------------ */

    public static function render_list_page():void{
        if(!current_user_can('manage_woocommerce')){
            wp_die('شما اجازه دسترسی به این صفحه را ندارید.','عدم دسترسی',['response'=>403]);
        }

        $submitted=isset($_GET['wcop_invoices_search']);
        $filters=WCOP_Helpers::get_filters($_GET);

        if($submitted&&!isset($_GET['wcop_status'])){
            $filters['statuses']=[];
        }

        $status_error=$submitted&&empty($filters['statuses']);
        $date_error=$submitted&&($filters['from']===''||$filters['to']==='');

        // در بارگذاری اولیه، بازه پیش‌فرض «۷ روز اخیر» (میلادی) انتخاب می‌شود.
        if(!$submitted&&$filters['from']===''&&$filters['to']===''){
            $today=new DateTimeImmutable('now',wp_timezone());
            $filters['from']=$today->modify('-6 days')->format('Y-m-d');
            $filters['to']=$today->format('Y-m-d');
        }

        $statuses=WCOP_Helpers::get_allowed_statuses();
        $can_query=!$status_error&&!$date_error&&!empty($filters['statuses']);
        $orders=$can_query?WCOP_Orders::get_orders($filters):[];
        $has_orders=!empty($orders);
        ?>
        <div class="wrap wcop-wrap wcop-invoices-wrap" dir="rtl">
            <h1>چاپ فاکتور سفارش‌ها</h1>
            <p>بازه زمانی و وضعیت سفارش‌ها را انتخاب کنید، سپس از بین سفارش‌های نمایش داده‌شده تیک بزنید و فاکتورهای انتخاب‌شده را در صفحه‌ای مستقل چاپ کنید.</p>
            <p class="wcop-settings-hint">تاریخ‌ها میلادی (Gregorian) هستند و به‌صورت پیش‌فرض ۷ روز اخیر انتخاب شده است. برای بهترین نتیجه در چاپ، در پنجره چاپ مرورگر گزینه «سرصفحه و پابرگ» (Headers and footers) را غیرفعال کنید.</p>

            <form class="wcop-filters wcop-invoices-filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                <input type="hidden" name="page" value="wcop-invoices">
                <input type="hidden" name="wcop_invoices_search" value="1">

                <div class="wcop-filter-dates">
                    <label>از تاریخ (میلادی)<input type="date" name="wcop_from" value="<?php echo esc_attr($filters['from']); ?>" dir="ltr" lang="en" required></label>
                    <label>تا تاریخ (میلادی)<input type="date" name="wcop_to" value="<?php echo esc_attr($filters['to']); ?>" dir="ltr" lang="en" required></label>
                    <label>ترتیب تاریخ<select name="wcop_sort"><option value="DESC" <?php selected($filters['sort'],'DESC'); ?>>جدیدترین اول</option><option value="ASC" <?php selected($filters['sort'],'ASC'); ?>>قدیمی‌ترین اول</option></select></label>
                </div>

                <fieldset class="wcop-statuses">
                    <legend>وضعیت سفارش</legend>
                    <?php foreach($statuses as $key=>$label): ?>
                    <label><input type="checkbox" name="wcop_status[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key,$filters['statuses'],true)); ?>><?php echo esc_html(str_replace('وضعیت سفارش ','',$label)); ?></label>
                    <?php endforeach; ?>
                </fieldset>

                <div class="wcop-filter-actions">
                    <button class="button button-primary" type="submit">نمایش سفارش‌ها</button>
                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=wcop-invoices')); ?>">بازنشانی</a>
                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=wcop-invoice-settings')); ?>">تنظیمات سربرگ</a>
                </div>

                <p class="wcop-status-error" hidden style="color:#b32d2e">حداقل یک وضعیت سفارش را انتخاب کنید.</p>
            </form>

            <?php if($status_error): ?>
            <div class="notice notice-error"><p>برای نمایش سفارش‌ها حداقل یک وضعیت سفارش را انتخاب کنید.</p></div>
            <?php endif; ?>

            <?php if($date_error): ?>
            <div class="notice notice-error"><p>تاریخ شروع و پایان بازه را وارد کنید.</p></div>
            <?php endif; ?>

            <div class="wcop-results">
                <div class="wcop-invoices-summary">
                    <span>تعداد سفارش‌ها: <strong><?php echo esc_html(WCOP_Helpers::persian_digits(count($orders))); ?></strong></span>
                    <span>بازه: <strong><?php echo esc_html(WCOP_Helpers::persian_digits($filters['from'].' تا '.$filters['to'])); ?></strong></span>
                </div>

                <?php if($has_orders): ?>
                <form id="wcop-invoices-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" target="_blank">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::PRINT_ACTION); ?>">
                    <?php wp_nonce_field(self::PRINT_ACTION,'wcop_invoices_nonce'); ?>

                    <div class="wcop-invoices-toolbar">
                        <span class="wcop-selected-counter">تعداد انتخاب‌شده: <strong id="wcop-selected-count"><?php echo esc_html(WCOP_Helpers::persian_digits(count($orders))); ?></strong></span>
                        <button class="button button-primary" type="submit">چاپ فاکتورهای انتخاب‌شده</button>
                    </div>

                    <div class="wcop-preview">
                        <table class="wcop-table wcop-invoices-table">
                            <thead>
                                <tr>
                                    <th class="wcop-inv-check"><input type="checkbox" id="wcop-select-all" aria-label="انتخاب همه سفارش‌ها" checked></th>
                                    <th class="wcop-inv-number">ردیف</th>
                                    <th class="wcop-inv-order">شماره سفارش</th>
                                    <th class="wcop-inv-date">تاریخ</th>
                                    <th class="wcop-inv-customer">گیرنده</th>
                                    <th class="wcop-inv-region">استان / شهرستان</th>
                                    <th class="wcop-inv-address">آدرس</th>
                                    <th class="wcop-inv-items">اقلام</th>
                                    <th class="wcop-inv-total">مبلغ کل</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $row_number=0;

                                foreach($orders as $order){
                                    if(!($order instanceof \WC_Order))continue;

                                    $row_number++;

                                    $party=self::party($order);
                                    $date_info=WCOP_Helpers::format_order_date($order);
                                    $date=isset($date_info[0])?$date_info[0]:'';
                                    $time=isset($date_info[1])?$date_info[1]:'';
                                    $items_count=count($order->get_items('line_item'));

                                    $phone_display=$party['phone']!==''?WCOP_Helpers::persian_digits($party['phone']):'';
                                    $region=implode(' / ',array_filter([
                                        $party['state'],
                                        $party['city'],
                                    ],static fn($part)=>$part!==''));
                                    ?>
                                    <tr class="wcop-invoice-row">
                                        <td class="wcop-inv-check"><input type="checkbox" name="wcop_order_ids[]" value="<?php echo esc_attr($order->get_id()); ?>" aria-label="انتخاب سفارش <?php echo esc_attr($order->get_order_number()); ?>" checked></td>

                                        <td class="wcop-inv-number"><?php echo esc_html(WCOP_Helpers::persian_digits($row_number)); ?></td>

                                        <td class="wcop-inv-order">
                                            <strong>#<?php echo esc_html(WCOP_Helpers::persian_digits($order->get_order_number())); ?></strong>
                                        </td>

                                        <td class="wcop-inv-date">
                                            <span class="wcop-inv-date-line"><?php echo esc_html(WCOP_Helpers::persian_digits($date)); ?></span>
                                            <span class="wcop-inv-date-line wcop-inv-time"><?php echo esc_html(WCOP_Helpers::persian_digits($time)); ?></span>
                                        </td>

                                        <td class="wcop-inv-customer">
                                            <span class="wcop-inv-name"><?php echo esc_html($party['name']!==''?$party['name']:'ثبت نشده'); ?></span>
                                            <?php if($phone_display!==''): ?>
                                            <span class="wcop-inv-phone" dir="ltr"><?php echo esc_html($phone_display); ?></span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="wcop-inv-region"><?php echo esc_html($region!==''?$region:'—'); ?></td>

                                        <td class="wcop-inv-address"><?php echo esc_html($party['address']!==''?$party['address']:'—'); ?></td>

                                        <td class="wcop-inv-items"><?php echo esc_html(WCOP_Helpers::persian_digits($items_count)); ?></td>

                                        <td class="wcop-inv-total"><?php echo wp_kses_post($order->get_formatted_order_total()); ?></td>
                                    </tr>
                                    <?php
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </form>
                <?php elseif($status_error): ?>
                <p class="wcop-empty">برای مشاهده سفارش‌ها ابتدا حداقل یک وضعیت سفارش را انتخاب کنید.</p>
                <?php elseif($date_error): ?>
                <p class="wcop-empty">برای مشاهده سفارش‌ها بازه زمانی را کامل وارد کنید.</p>
                <?php else: ?>
                <p class="wcop-empty">سفارشی با بازه و وضعیت‌های انتخاب‌شده پیدا نشد.</p>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /* ---------------------------------------------------------------------
     * پردازش چاپ
     * ------------------------------------------------------------------ */

    public static function handle_print():void{
        if(!current_user_can('manage_woocommerce')){
            wp_die('شما اجازه چاپ این فاکتورها را ندارید.','عدم دسترسی',['response'=>403]);
        }

        if(
            !isset($_POST['wcop_invoices_nonce'])||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wcop_invoices_nonce'])),self::PRINT_ACTION)
        ){
            wp_die('درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.','خطای امنیتی',['response'=>403]);
        }

        $raw_ids=isset($_POST['wcop_order_ids'])?(array)wp_unslash($_POST['wcop_order_ids']):[];
        $ids=array_values(array_unique(array_filter(array_map('absint',$raw_ids))));

        if(empty($ids)){
            wp_die('هیچ سفارشی برای چاپ انتخاب نشده است.','درخواست نامعتبر',['response'=>400]);
        }

        if(count($ids)>self::MAX_ORDERS){
            wp_die(
                'تعداد سفارش‌های انتخاب‌شده بیش از حد مجاز است. حداکثر '.WCOP_Helpers::persian_digits(self::MAX_ORDERS).' سفارش در هر بار چاپ مجاز است. لطفاً تعداد کمتری انتخاب کنید و چاپ را دوباره انجام دهید.',
                'تعداد زیاد سفارش',
                ['response'=>400]
            );
        }

        $orders=[];

        foreach($ids as $id){
            $order=wc_get_order($id);

            if($order instanceof \WC_Order){
                $orders[]=$order;
            }
        }

        if(empty($orders)){
            wp_die('سفارش‌های انتخاب‌شده پیدا نشدند.','یافت نشد',['response'=>404]);
        }

        self::render_print_page($orders);
    }

    /**
     * اطلاعات گیرنده/مشتری از آدرس حمل‌ونقل (در صورت وجود) و در غیر این صورت صورتحساب.
     */
    public static function party(\WC_Order $order):array{
        $shipping=$order->get_address('shipping');
        $billing=$order->get_address('billing');
        $address=!empty($shipping['address_1'])?$shipping:$billing;

        $first=$order->get_shipping_first_name()?:$order->get_billing_first_name();
        $last=$order->get_shipping_last_name()?:$order->get_billing_last_name();

        $state=self::clean_part($address['state']??'');
        $country=self::clean_part($address['country']??'');

        if($state!==''&&function_exists('WC')&&WC()->countries){
            $states=WC()->countries->get_states($country);

            if(is_array($states)&&isset($states[$state])){
                $state=self::clean_part($states[$state]);
            }
        }

        if($state!==''&&preg_match('/^[A-Za-z]{2,5}$/',$state)){
            $state='';
        }

        $street=array_filter([
            self::clean_part($address['address_1']??''),
            self::clean_part($address['address_2']??''),
        ],static fn($part)=>$part!=='');

        $phone=self::clean_part($order->get_billing_phone()?:($address['phone']??''));

        return [
            'name'=>self::clean_part(trim($first.' '.$last)),
            'state'=>$state,
            'city'=>self::clean_part($address['city']??''),
            'address'=>implode('، ',$street),
            'phone'=>$phone,
        ];
    }

    private static function clean_part($value):string{
        $value=html_entity_decode(
            wp_strip_all_tags((string)$value),
            ENT_QUOTES,
            get_bloginfo('charset')?:'UTF-8'
        );

        return trim((string)preg_replace('/\s+/u',' ',$value));
    }

    /* ---------------------------------------------------------------------
     * صفحه چاپ فاکتورها
     * ------------------------------------------------------------------ */

    public static function render_print_page(array $orders):void{
        $settings=self::get_settings();
        $site_name=get_bloginfo('name');

        $seller_name=$settings['seller_name']!==''?$settings['seller_name']:$site_name;
        $seller_phone=$settings['seller_phone'];
        $logo_html='';

        if($settings['image_id']){
            $logo_html=(string)wp_get_attachment_image($settings['image_id'],'medium',false,[
                'class'=>'wcop-inv-logo',
                'alt'=>$seller_name,
            ]);
        }

        nocache_headers();
        header('Content-Type: text/html; charset='.get_bloginfo('charset'));
        ?>
        <!doctype html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title><?php echo esc_html('چاپ فاکتور سفارش‌ها | '.$site_name); ?></title>
            <style>
                *{box-sizing:border-box}
                html,body{margin:0;padding:0;background:#f0f0f1;color:#000;font-family:Estedad,Tahoma,Arial,sans-serif;font-size:12px}

                .wcop-inv-toolbar{position:sticky;top:0;z-index:10;display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 16px;margin:0 0 12px;background:#fff;border-bottom:1px solid #c3c4c7}
                .wcop-inv-toolbar h1{font-size:15px;margin:0}
                .wcop-inv-toolbar .wcop-inv-toolbar-count{font-size:11px;color:#50575e}
                .wcop-inv-toolbar-actions{display:flex;gap:8px}
                .wcop-inv-toolbar button{font:inherit;padding:7px 14px;border:1px solid #555;background:#f4f4f4;color:#000;cursor:pointer}
                .wcop-inv-toolbar button:hover{background:#e9e9e9}

                .wcop-inv-page{width:210mm;max-width:100%;min-height:280mm;margin:0 auto 12mm;padding:10mm 9mm;background:#fff;box-shadow:0 0 0 1px #dcdcde;break-inside:auto}

                .wcop-inv-header{display:flex;justify-content:space-between;align-items:flex-start;gap:6mm;padding-bottom:3mm;margin-bottom:3mm;border-bottom:1.5px solid #000}
                .wcop-inv-seller{display:flex;align-items:center;gap:3mm;min-width:0}
                .wcop-inv-logo{display:block;width:auto;height:auto;max-width:42mm;max-height:16mm;object-fit:contain}
                .wcop-inv-seller-name{font-size:15px;font-weight:700;line-height:1.45;overflow-wrap:anywhere}
                .wcop-inv-seller-phone{font-size:11px;margin-top:1mm;color:#222}

                .wcop-inv-title{flex:0 0 auto;text-align:left}
                .wcop-inv-title-text{font-size:16px;font-weight:700;line-height:1.4}
                .wcop-inv-meta{font-size:10.5px;margin-top:1mm;white-space:nowrap}

                .wcop-inv-customer{border:1px solid #000;padding:2.5mm 3mm;margin:0 0 3mm;background:#fff}
                .wcop-inv-customer-top{display:flex;flex-wrap:wrap;align-items:baseline;gap:2mm 10mm;font-size:13px;line-height:1.7}
                .wcop-inv-customer-field{min-width:0;overflow-wrap:anywhere}
                .wcop-inv-customer-label{font-weight:700}
                .wcop-inv-customer-name{font-weight:600}
                .wcop-inv-customer-phone{white-space:nowrap}
                .wcop-inv-customer-address{margin-top:2mm;font-size:15px;line-height:1.9;overflow-wrap:anywhere}

                /* همان دیزاین جدول اقلام سفارش در سایر بخش‌های پلاگین */
                .wcop-order-items__table{width:100%;border:1px solid #000!important;border-collapse:collapse!important;border-spacing:0!important;table-layout:fixed!important;background:#fff!important}
                .wcop-order-items__table th,.wcop-order-items__table td{border:1px solid #000!important;padding:7px 5px!important;text-align:right;vertical-align:middle;overflow-wrap:anywhere;color:#111;background:#fff;line-height:1.6}
                .wcop-order-items__table th{background:#fff!important;color:#000!important;border-bottom:2px solid #000!important;font-weight:700}
                .wcop-order-items__header--index{width:6%}
                .wcop-order-items__header--product{width:44%}
                .wcop-order-items__header--unit-price{width:16%}
                .wcop-order-items__header--quantity{width:8%}
                .wcop-order-items__header--total{width:26%}
                .wcop-order-items__cell--index,.wcop-order-items__cell--quantity{text-align:center!important}
                .wcop-order-items__product{display:flex;align-items:center;gap:8px;min-width:0}
                .wcop-order-items__product--text{gap:0}
                .wcop-order-items__product-name{min-width:0;overflow-wrap:anywhere}
                .wcop-order-items__product-link{font-weight:600}
                a.wcop-order-items__product-link{color:#111;text-decoration:none}
                a.wcop-order-items__product-link:hover{text-decoration:underline}
                .wcop-order-items__product-link--unavailable{color:#666}
                .wcop-order-items__unit-price,.wcop-order-items__quantity{white-space:nowrap}
                .wcop-order-items__empty{text-align:center!important;padding:20px!important}

                /* جدول اقلام مخصوص فاکتور: سه ستون، بدون تصویر و قیمت */
                .wcop-order-items--invoice .wcop-order-items__table th,
                .wcop-order-items--invoice .wcop-order-items__table td{padding:4px 5px!important;line-height:1.5!important}
                .wcop-order-items--invoice .wcop-order-items__header--index{width:7%}
                .wcop-order-items--invoice .wcop-order-items__header--product{width:78%}
                .wcop-order-items--invoice .wcop-order-items__header--quantity{width:15%}

                .wcop-inv-summary{display:flex;justify-content:flex-start;align-items:center;gap:4mm;padding:1.5mm 2mm;font-size:10.5px}
                .wcop-inv-summary span{white-space:nowrap}

                @media print{
                    @page{size:A4 portrait;margin:7mm}
                    html,body{margin:0!important;padding:0!important;background:#fff!important}
                    body{font-size:10px!important}
                    .wcop-inv-toolbar{display:none!important}
                    .wcop-inv-page{width:auto!important;max-width:none!important;min-height:0!important;margin:0!important;padding:0!important;box-shadow:none!important;background:#fff!important}
                    .wcop-inv-page+.wcop-inv-page{break-before:page;page-break-before:always}
                    .wcop-inv-header{padding-bottom:2mm!important;margin-bottom:2mm!important}
                    .wcop-inv-logo{max-width:38mm!important;max-height:14mm!important}
                    .wcop-inv-seller-name{font-size:13px!important}
                    .wcop-inv-seller-phone{font-size:9.5px!important}
                    .wcop-inv-title-text{font-size:14px!important}
                    .wcop-inv-meta{font-size:9px!important}
                    .wcop-inv-customer{padding:2mm 2.5mm!important;margin-bottom:2mm!important}
                    .wcop-inv-customer-top{font-size:11px!important;gap:1.5mm 8mm!important;line-height:1.6!important}
                    .wcop-inv-customer-address{font-size:12px!important;margin-top:1.5mm!important;line-height:1.8!important}
                    .wcop-inv-summary{padding:1.2mm 2mm!important;font-size:9.5px!important}

                    .wcop-inv-page .wcop-order-items__table thead{display:table-header-group}
                    .wcop-inv-page .wcop-order-items__table th,.wcop-inv-page .wcop-order-items__table td{padding:2px 3px!important;font-size:9.5px!important;line-height:1.4!important;color:#000!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
                    .wcop-inv-page .wcop-order-items__table th{background:#fff!important;color:#000!important;border-bottom:1.5px solid #000!important}
                    .wcop-inv-page .wcop-order-items__row{break-inside:avoid;page-break-inside:avoid}
                    .wcop-inv-page a.wcop-order-items__product-link{color:#000!important;text-decoration:none!important}
                }
            </style>
        </head>
        <body dir="rtl">
            <div class="wcop-inv-toolbar">
                <div>
                    <h1>چاپ فاکتور سفارش‌ها</h1>
                    <span class="wcop-inv-toolbar-count">تعداد فاکتور: <?php echo esc_html(WCOP_Helpers::persian_digits(count($orders))); ?></span>
                </div>
                <div class="wcop-inv-toolbar-actions">
                    <button type="button" onclick="window.print()">چاپ فاکتورها</button>
                    <button type="button" onclick="window.close()">بستن صفحه</button>
                </div>
            </div>

            <?php foreach($orders as $order): ?>
                <?php self::render_invoice($order,$seller_name,$seller_phone,$logo_html); ?>
            <?php endforeach; ?>
        </body>
        </html>
        <?php
        exit;
    }

    /**
     * یک فاکتور کامل؛ هر فاکتور در صفحه چاپ مستقل خودش قرار می‌گیرد.
     */
    private static function render_invoice(
        \WC_Order $order,
        string $seller_name,
        string $seller_phone,
        string $logo_html
    ):void{
        $party=self::party($order);

        $date_info=WCOP_Helpers::format_order_date($order);
        $date=isset($date_info[0])?$date_info[0]:'';
        $time=isset($date_info[1])?$date_info[1]:'';
        $date_display=trim(WCOP_Helpers::persian_digits($date).($date&&$time?' '.WCOP_Helpers::persian_digits($time):''));

        $order_number=WCOP_Helpers::persian_digits($order->get_order_number());
        $items_count=count($order->get_items('line_item'));

        $name=$party['name']!==''?$party['name']:'ثبت نشده';
        $phone=$party['phone']!==''?WCOP_Helpers::persian_digits($party['phone']):'—';

        $address_parts=array_filter([
            $party['state'],
            $party['city'],
            $party['address'],
        ],static fn($part)=>$part!=='');

        $full_address=$address_parts?implode('، ',$address_parts):'—';

        $seller_phone_display=$seller_phone!==''?WCOP_Helpers::persian_digits($seller_phone):'';
        ?>
        <section class="wcop-inv-page">
            <header class="wcop-inv-header">
                <div class="wcop-inv-seller">
                    <?php if($logo_html): ?>
                        <?php echo wp_kses_post($logo_html); ?>
                    <?php endif; ?>
                    <div class="wcop-inv-seller-info">
                        <div class="wcop-inv-seller-name"><?php echo esc_html($seller_name); ?></div>
                        <?php if($seller_phone_display!==''): ?>
                        <div class="wcop-inv-seller-phone">شماره تماس: <span dir="ltr"><?php echo esc_html($seller_phone_display); ?></span></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="wcop-inv-title">
                    <div class="wcop-inv-title-text">فاکتور فروش</div>
                    <div class="wcop-inv-meta">شماره سفارش: <?php echo esc_html($order_number); ?></div>
                    <?php if($date_display!==''): ?>
                    <div class="wcop-inv-meta">تاریخ: <?php echo esc_html($date_display); ?></div>
                    <?php endif; ?>
                </div>
            </header>

            <div class="wcop-inv-customer">
                <div class="wcop-inv-customer-top">
                    <div class="wcop-inv-customer-field">
                        <span class="wcop-inv-customer-label">گیرنده:</span>
                        <span class="wcop-inv-customer-name"><?php echo esc_html($name); ?></span>
                    </div>
                    <div class="wcop-inv-customer-field">
                        <span class="wcop-inv-customer-label">شماره تماس:</span>
                        <span class="wcop-inv-customer-phone" dir="auto"><?php echo esc_html($phone); ?></span>
                    </div>
                </div>
                <div class="wcop-inv-customer-address">
                    <span class="wcop-inv-customer-label">آدرس:</span>
                    <span class="wcop-inv-customer-address-text"><?php echo esc_html($full_address); ?></span>
                </div>
            </div>

            <?php
            WCOP_Order_Items::render_items_table($order,[
                'show_images'=>false,
                'show_prices'=>false,
                'wrapper_class'=>'wcop-order-items--invoice',
            ]);
            ?>

            <div class="wcop-inv-summary">
                <span>تعداد اقلام: <strong><?php echo esc_html(WCOP_Helpers::persian_digits($items_count)); ?></strong></span>
            </div>
        </section>
        <?php
    }
}}
