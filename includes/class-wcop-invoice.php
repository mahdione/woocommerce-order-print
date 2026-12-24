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
            'wcop-dashboard',
            'چاپ فاکتور سفارش‌ها',
            'چاپ فاکتور سفارش‌ها',
            'manage_woocommerce',
            'wcop-invoices',
            [__CLASS__,'render_list_page']
        );

        add_submenu_page(
            'wcop-dashboard',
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
            'parent'=>'wcop-dashboard',
            'title'=>'چاپ فاکتور سفارش‌ها',
            'href'=>admin_url('admin.php?page=wcop-invoices'),
        ]);

        $bar->add_node([
            'id'=>'wcop-invoice-settings',
            'parent'=>'wcop-dashboard',
            'title'=>'تنظیمات فاکتور',
            'href'=>admin_url('admin.php?page=wcop-invoice-settings'),
        ]);
    }

    public static function enqueue_assets($hook):void{
        /*
         * برای منوهای سفارشی با عنوان فارسی، پسوند هوک زیرمنو لزوماً برابر
         * «wcop-orders_page_...» نیست. به همین دلیل صفحه را از query string
         * تشخیص می‌دهیم تا استایل و اسکریپت‌ها همیشه روی صفحات خودمان لود شوند.
         */
        $page=isset($_GET['page'])&&is_string($_GET['page'])
            ?sanitize_key(wp_unslash($_GET['page']))
            :'';

        $is_invoices=$page==='wcop-invoices';
        $is_settings=$page==='wcop-invoice-settings';

        if(!$is_invoices&&!$is_settings)return;

        wp_enqueue_style('wcop-admin',WCOP_URL.'assets/css/admin.css',[],WCOP_VERSION);

        if($is_settings){
            wp_enqueue_style('wcop-invoice-print',WCOP_URL.'assets/css/invoice-print.css',[],WCOP_VERSION);
        }

        wp_enqueue_style('wcop-invoice-admin',WCOP_URL.'assets/css/invoice-admin.css',['wcop-admin'],WCOP_VERSION);
        wp_enqueue_script('wcop-invoice-admin',WCOP_URL.'assets/js/invoice-admin.js',[],WCOP_VERSION,true);

        if($is_settings){
            wp_enqueue_media();
        }
    }

    /* ---------------------------------------------------------------------
     * تنظیمات سربرگ و اندازه‌ها
     * ------------------------------------------------------------------ */

    /**
     * تعریف همه اندازه‌های قابل تنظیم فاکتور.
     * کلیدها در آپشن ذخیره می‌شوند و مقدار هر کدام به یک متغیر CSS متصل است.
     */
    private static function size_definitions():array{
        return [
            'logo_height'=>[
                'label'=>'ارتفاع تصویر سربرگ',
                'unit'=>'mm',
                'min'=>6,
                'max'=>40,
                'step'=>0.5,
                'default'=>14,
                'css_var'=>'--wcop-logo-height',
                'group'=>'header',
            ],
            'seller_name'=>[
                'label'=>'اندازه نام فروشنده',
                'unit'=>'px',
                'min'=>8,
                'max'=>30,
                'step'=>0.5,
                'default'=>13,
                'css_var'=>'--wcop-seller-name-size',
                'group'=>'header',
            ],
            'seller_phone'=>[
                'label'=>'اندازه شماره تماس فروشنده',
                'unit'=>'px',
                'min'=>6,
                'max'=>24,
                'step'=>0.5,
                'default'=>9.5,
                'css_var'=>'--wcop-seller-phone-size',
                'group'=>'header',
            ],
            'meta'=>[
                'label'=>'اندازه شماره سفارش و تاریخ',
                'unit'=>'px',
                'min'=>6,
                'max'=>20,
                'step'=>0.5,
                'default'=>9,
                'css_var'=>'--wcop-meta-size',
                'group'=>'title',
            ],
            'customer'=>[
                'label'=>'اندازه نام و شماره تماس گیرنده',
                'unit'=>'px',
                'min'=>7,
                'max'=>24,
                'step'=>0.5,
                'default'=>11,
                'css_var'=>'--wcop-customer-size',
                'group'=>'customer',
            ],
            'shipping_method'=>[
                'label'=>'اندازه نوع ارسال',
                'unit'=>'px',
                'min'=>6,
                'max'=>20,
                'step'=>0.5,
                'default'=>10,
                'css_var'=>'--wcop-shipping-size',
                'group'=>'customer',
            ],
            'address'=>[
                'label'=>'اندازه آدرس گیرنده',
                'unit'=>'px',
                'min'=>7,
                'max'=>28,
                'step'=>0.5,
                'default'=>12,
                'css_var'=>'--wcop-address-size',
                'group'=>'customer',
            ],
            'customer_padding'=>[
                'label'=>'فاصله داخلی باکس گیرنده',
                'unit'=>'mm',
                'min'=>0,
                'max'=>10,
                'step'=>0.5,
                'default'=>2,
                'css_var'=>'--wcop-customer-padding',
                'group'=>'customer',
            ],
            'table_head'=>[
                'label'=>'اندازه سربرگ جدول اقلام',
                'unit'=>'px',
                'min'=>6,
                'max'=>20,
                'step'=>0.5,
                'default'=>9.5,
                'css_var'=>'--wcop-table-head-size',
                'group'=>'table',
            ],
            'table_row'=>[
                'label'=>'اندازه متن ردیف‌های جدول',
                'unit'=>'px',
                'min'=>6,
                'max'=>20,
                'step'=>0.5,
                'default'=>9.5,
                'css_var'=>'--wcop-table-row-size',
                'group'=>'table',
            ],
            'row_padding'=>[
                'label'=>'فاصله عمودی داخل ردیف‌ها',
                'unit'=>'px',
                'min'=>0,
                'max'=>12,
                'step'=>0.5,
                'default'=>2,
                'css_var'=>'--wcop-row-padding',
                'group'=>'table',
            ],
        ];
    }

    private static function size_groups():array{
        return [
            'header'=>'سربرگ فروشنده',
            'title'=>'مشخصات سفارش',
            'customer'=>'اطلاعات گیرنده',
            'table'=>'جدول اقلام',
        ];
    }

    private static function default_sizes():array{
        $sizes=[];

        foreach(self::size_definitions() as $key=>$definition){
            $sizes[$key]=$definition['default'];
        }

        return $sizes;
    }

    /**
     * اعتبارسنجی و محدودکردن مقادیر اندازه‌ها به بازه مجاز.
     */
    private static function sanitize_sizes($input):array{
        $input=is_array($input)?$input:[];
        $sizes=[];

        foreach(self::size_definitions() as $key=>$definition){
            $value=isset($input[$key])&&is_scalar($input[$key])
                ?(float)$input[$key]
                :(float)$definition['default'];

            $value=max((float)$definition['min'],min((float)$definition['max'],$value));

            $step=(float)$definition['step'];

            if($step>0){
                $value=round($value/$step)*$step;
            }

            $sizes[$key]=round($value,1);
        }

        return $sizes;
    }

    /**
     * تبدیل مقدار عددی به رشته همراه واحد (مثلاً 12px).
     */
    private static function size_value($value,string $unit=''):string{
        $value=rtrim(rtrim(number_format((float)$value,1,'.',''),'0'),'.');

        return ($value===''?'0':$value).$unit;
    }

    /**
     * تولید اعلان‌های CSS برای تنظیمات اندازه.
     */
    private static function sizes_inline_style(array $sizes):string{
        $declarations=[];

        foreach(self::size_definitions() as $key=>$definition){
            $value=isset($sizes[$key])?$sizes[$key]:$definition['default'];
            $declarations[]=$definition['css_var'].':'.self::size_value($value,$definition['unit']);
        }

        return implode(';',$declarations);
    }

    public static function get_settings():array{
        $defaults=[
            'image_id'=>0,
            'seller_name'=>'',
            'seller_phone'=>'',
            'sizes'=>self::default_sizes(),
        ];

        $saved=get_option(self::OPTION,[]);

        if(!is_array($saved)){
            $saved=[];
        }

        $settings=array_merge($defaults,array_intersect_key($saved,$defaults));

        $settings['image_id']=absint($settings['image_id']);
        $settings['seller_name']=is_string($settings['seller_name'])?$settings['seller_name']:'';
        $settings['seller_phone']=is_string($settings['seller_phone'])?$settings['seller_phone']:'';
        $settings['sizes']=self::sanitize_sizes($settings['sizes']);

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
        $sizes=$settings['sizes'];
        $image_url=$settings['image_id']?wp_get_attachment_image_url($settings['image_id'],'medium'):'';
        $saved=isset($_GET['wcop_saved']);

        $preview_orders=function_exists('wc_get_orders')?wc_get_orders([
            'limit'=>1,
            'orderby'=>'date',
            'order'=>'DESC',
            'return'=>'objects',
        ]):[];

        $preview_order=!empty($preview_orders)&&$preview_orders[0] instanceof \WC_Order
            ?$preview_orders[0]
            :null;

        $size_definitions=self::size_definitions();
        $size_groups=self::size_groups();
        ?>
        <div class="wrap wcop-wrap wcop-settings-wrap" dir="rtl">
            <div class="wcop-settings-header">
                <div class="wcop-settings-header__text">
                    <h1>تنظیمات فاکتور</h1>
                    <p>اطلاعات فروشنده و اندازه اجزای فاکتور را تنظیم کنید. پیش‌نمایش با آخرین سفارش سایت ساخته می‌شود و تغییرات به‌صورت زنده اعمال می‌شوند.</p>
                </div>
                <div class="wcop-settings-header__actions">
                    <button type="submit" form="wcop-settings-form" class="button button-primary">ذخیره و تأیید</button>
                </div>
            </div>

            <?php if($saved): ?>
            <div class="notice notice-success is-dismissible wcop-settings-notice"><p>تنظیمات فاکتور ذخیره و تأیید شد.</p></div>
            <?php endif; ?>

            <div class="wcop-settings-layout">
                <form class="wcop-settings-form wcop-settings-pane" id="wcop-settings-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE_ACTION); ?>">
                    <?php wp_nonce_field(self::SAVE_ACTION,'wcop_settings_nonce'); ?>

                    <h2>اطلاعات فروشنده</h2>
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

                                    <p class="wcop-settings-hint">تصویر با پس‌زمینه روشن مناسب‌تر است. ارتفاع آن را می‌توانید از بخش «سربرگ فروشنده» تغییر دهید.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p class="wcop-settings-hint">اندازه‌ها برای چاپ هستند. واحد پیکسل برای متن‌ها و میلی‌متر برای تصویر و فاصله‌هاست. تغییر هر مقدار بلافاصله در پیش‌نمایش دیده می‌شود.</p>

                    <?php foreach($size_groups as $group_key=>$group_label): ?>
                    <h2><?php echo esc_html($group_label); ?></h2>
                    <table class="form-table wcop-size-table" role="presentation">
                        <tbody>
                            <?php foreach($size_definitions as $key=>$definition): ?>
                                <?php if($definition['group']!==$group_key)continue; ?>
                                <tr>
                                    <th scope="row">
                                        <label for="wcop-size-<?php echo esc_attr($key); ?>"><?php echo esc_html($definition['label']); ?></label>
                                    </th>
                                    <td>
                                        <input
                                            type="number"
                                            class="small-text wcop-size-input"
                                            id="wcop-size-<?php echo esc_attr($key); ?>"
                                            name="wcop_sizes[<?php echo esc_attr($key); ?>]"
                                            value="<?php echo esc_attr(self::size_value($sizes[$key])); ?>"
                                            min="<?php echo esc_attr(self::size_value($definition['min'])); ?>"
                                            max="<?php echo esc_attr(self::size_value($definition['max'])); ?>"
                                            step="<?php echo esc_attr(self::size_value($definition['step'])); ?>"
                                            data-css-var="<?php echo esc_attr($definition['css_var']); ?>"
                                            data-unit="<?php echo esc_attr($definition['unit']); ?>"
                                            data-default="<?php echo esc_attr(self::size_value($definition['default'])); ?>"
                                        >
                                        <span class="wcop-size-unit"><?php echo esc_html($definition['unit']); ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endforeach; ?>

                    <p class="wcop-size-reset-row">
                        <button type="button" class="button" id="wcop-reset-sizes">بازنشانی اندازه‌ها به پیش‌فرض</button>
                    </p>

                    <?php submit_button('ذخیره و تأیید'); ?>
                </form>

                <div class="wcop-preview-panel wcop-preview-pane">
                    <div class="wcop-preview-panel__head">
                        <h2>پیش‌نمایش زنده</h2>
                        <?php if($preview_order): ?>
                        <span>آخرین سفارش: #<?php echo esc_html(WCOP_Helpers::persian_digits($preview_order->get_order_number())); ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if($preview_order): ?>
                    <div class="wcop-preview-frame" id="wcop-preview-frame">
                        <div
                            class="wcop-preview-canvas"
                            id="wcop-preview-canvas"
                            data-site-name="<?php echo esc_attr(get_bloginfo('name')); ?>"
                        >
                            <?php self::render_invoice_preview($preview_order,$settings); ?>
                        </div>
                    </div>
                    <p class="wcop-settings-hint">این پیش‌نمایش با آخرین سفارش سایت ساخته شده است. تا زمانی که دکمه «ذخیره و تأیید» را نزنید، تغییرات فقط در همین صفحه باقی می‌مانند.</p>
                    <?php else: ?>
                    <div class="notice notice-warning inline"><p>برای نمایش پیش‌نمایش، حداقل یک سفارش در سایت لازم است. تنظیمات را می‌توانید بدون پیش‌نمایش ذخیره کنید.</p></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded',function(){
            var canvas=document.getElementById('wcop-preview-canvas');
            var frame=document.getElementById('wcop-preview-frame');
            var page=canvas?canvas.querySelector('.wcop-inv-page'):null;
            var nameInput=document.getElementById('wcop-seller-name');
            var phoneInput=document.getElementById('wcop-seller-phone');

            function toPersianDigits(value){
                return String(value).replace(/\d/g,function(digit){
                    return '۰۱۲۳۴۵۶۷۸۹'.charAt(Number(digit));
                });
            }

            function normalizeTel(value){
                var latin=String(value)
                    .replace(/[۰-۹]/g,function(digit){return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit));})
                    .replace(/[٠-٩]/g,function(digit){return String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit));});

                var hasPlus=latin.trim().charAt(0)==='+';
                var digits=latin.replace(/\D/g,'');

                return digits!==''?(hasPlus?'+':'')+digits:'';
            }

            function fitPreview(){
                if(!frame||!canvas||!page)return;

                var available=frame.clientWidth-20;

                if(available<=0)return;

                var pageWidth=page.offsetWidth||794;
                var scale=Math.min(1,available/pageWidth);

                page.style.transformOrigin='top right';
                page.style.transform='scale('+scale+')';
                canvas.style.width=Math.round(pageWidth*scale)+'px';
                canvas.style.height=Math.round(page.offsetHeight*scale)+'px';
            }

            function updateName(){
                if(!canvas||!nameInput)return;

                var name=canvas.querySelector('.wcop-inv-seller-name');

                if(!name)return;

                var value=nameInput.value.trim();

                name.textContent=value!==''?value:(canvas.getAttribute('data-site-name')||'');
                fitPreview();
            }

            function updatePhone(){
                if(!canvas||!phoneInput)return;

                var line=canvas.querySelector('.wcop-inv-seller-phone');

                if(!line)return;

                var value=phoneInput.value.trim();
                line.hidden=value==='';

                var number=line.querySelector('.wcop-inv-seller-phone-number')||line.querySelector('span');
                var link=number?number.querySelector('.wcop-inv-phone-link'):null;

                if(link){
                    link.textContent=value!==''?toPersianDigits(value):'';

                    var tel=normalizeTel(value);

                    if(tel!==''){
                        link.href='tel:'+tel;
                    }else{
                        link.removeAttribute('href');
                    }
                }else if(number){
                    number.textContent=value!==''?toPersianDigits(value):'';
                }

                fitPreview();
            }

            function updateLogo(url){
                if(!canvas)return;

                var wrap=canvas.querySelector('.wcop-inv-logo-wrap');
                var logo=wrap?wrap.querySelector('.wcop-inv-logo'):null;

                if(!wrap)return;

                if(url){
                    if(!logo){
                        logo=document.createElement('img');
                        logo.className='wcop-inv-logo';
                        logo.alt=nameInput?nameInput.value:'';
                        wrap.appendChild(logo);
                    }

                    logo.onload=fitPreview;
                    logo.src=url;
                }else if(logo){
                    logo.parentNode.removeChild(logo);
                }

                fitPreview();
            }

            if(nameInput){
                nameInput.addEventListener('input',updateName);
            }

            if(phoneInput){
                phoneInput.addEventListener('input',updatePhone);
            }

            document.querySelectorAll('.wcop-size-input').forEach(function(input){
                input.addEventListener('input',function(){
                    if(!page)return;

                    var variable=input.getAttribute('data-css-var');
                    var unit=input.getAttribute('data-unit')||'';
                    var value=parseFloat(input.value);

                    if(!variable||!isFinite(value))return;

                    page.style.setProperty(variable,value+unit);
                    fitPreview();
                });
            });

            var resetButton=document.getElementById('wcop-reset-sizes');

            if(resetButton){
                resetButton.addEventListener('click',function(){
                    document.querySelectorAll('.wcop-size-input').forEach(function(input){
                        input.value=input.getAttribute('data-default');
                        input.dispatchEvent(new Event('input',{bubbles:true}));
                    });
                });
            }

            var selectButton=document.getElementById('wcop-select-image');
            var removeButton=document.getElementById('wcop-remove-image');
            var imageInput=document.getElementById('wcop-seller-image');
            var thumb=document.getElementById('wcop-image-preview');

            if(selectButton&&imageInput&&thumb){
                var framePicker=null;

                function renderThumb(url){
                    thumb.innerHTML='';

                    if(url){
                        var img=document.createElement('img');
                        img.src=url;
                        img.alt='';
                        thumb.appendChild(img);
                    }

                    if(removeButton){
                        removeButton.hidden=!imageInput.value;
                    }
                }

                selectButton.addEventListener('click',function(){
                    if(!window.wp||!wp.media)return;

                    if(!framePicker){
                        framePicker=wp.media({
                            title:'انتخاب تصویر سربرگ فاکتور',
                            button:{text:'استفاده از این تصویر'},
                            multiple:false,
                            library:{type:'image'}
                        });

                        framePicker.on('select',function(){
                            var attachment=framePicker.state().get('selection').first().toJSON();
                            imageInput.value=attachment.id;
                            renderThumb(attachment.url);
                            updateLogo(attachment.url);
                        });
                    }

                    framePicker.open();
                });

                if(removeButton){
                    removeButton.addEventListener('click',function(){
                        imageInput.value='';
                        renderThumb('');
                        updateLogo('');
                    });
                }

                if(removeButton){
                    removeButton.hidden=!imageInput.value;
                }
            }

            fitPreview();
            window.addEventListener('resize',fitPreview);
            window.addEventListener('load',fitPreview);

            if(window.ResizeObserver&&frame){
                var lastFrameWidth=0;
                var frameObserver=new ResizeObserver(function(entries){
                    var width=entries[0].contentRect.width;

                    if(Math.abs(width-lastFrameWidth)>0.5){
                        lastFrameWidth=width;
                        fitPreview();
                    }
                });

                frameObserver.observe(frame);
            }

            if(document.fonts&&document.fonts.ready){
                document.fonts.ready.then(fitPreview);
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
            'sizes'=>self::sanitize_sizes(
                isset($_POST['wcop_sizes'])?wp_unslash($_POST['wcop_sizes']):[]
            ),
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

    /**
     * پیش‌نمایش فاکتور برای صفحه تنظیمات (با تنظیمات ذخیره‌شده).
     */
    public static function render_invoice_preview(\WC_Order $order,array $settings):void{
        $seller_name=$settings['seller_name']!==''?$settings['seller_name']:get_bloginfo('name');
        $seller_phone=(string)$settings['seller_phone'];
        $logo_html='';

        if(!empty($settings['image_id'])){
            $logo_html=(string)wp_get_attachment_image($settings['image_id'],'medium',false,[
                'class'=>'wcop-inv-logo',
                'alt'=>$seller_name,
            ]);
        }

        self::render_invoice(
            $order,
            $seller_name,
            $seller_phone,
            $logo_html,
            self::sizes_inline_style($settings['sizes'])
        );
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
            <link rel="stylesheet" href="<?php echo esc_url(WCOP_URL.'assets/css/invoice-print.css?ver='.WCOP_VERSION); ?>">
            <style>
                *{box-sizing:border-box}
                html,body{margin:0;padding:0;background:#f0f0f1;color:#000;font-family:Estedad,Tahoma,Arial,sans-serif;font-size:12px}

                .wcop-inv-page{<?php echo self::sizes_inline_style($settings['sizes']); ?>}

                .wcop-inv-toolbar{position:sticky;top:0;z-index:10;display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 16px;margin:0 0 12px;background:#fff;border-bottom:1px solid #c3c4c7}
                .wcop-inv-toolbar h1{font-size:15px;margin:0}
                .wcop-inv-toolbar .wcop-inv-toolbar-count{font-size:11px;color:#50575e}
                .wcop-inv-toolbar-actions{display:flex;gap:8px}
                .wcop-inv-toolbar button{font:inherit;padding:7px 14px;border:1px solid #555;background:#f4f4f4;color:#000;cursor:pointer}
                .wcop-inv-toolbar button:hover{background:#e9e9e9}

                @media print{
                    @page{size:A4 portrait;margin:7mm}
                    html,body{margin:0!important;padding:0!important;background:#fff!important}
                    .wcop-inv-toolbar{display:none!important}
                    .wcop-inv-page+.wcop-inv-page{break-before:page;page-break-before:always}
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
     * جدول اقلام فاکتور با چیدمان دوستونه (هر ردیف دو محصول) و تعداد در انتهای نام.
     * جدول در حالت RTL از راست به چپ پر می‌شود.
     */
    private static function render_invoice_items_table(\WC_Order $order):void{
        $items=[];

        foreach($order->get_items('line_item') as $item){
            if(!$item instanceof \WC_Order_Item_Product){
                continue;
            }

            $items[]=[
                'name'=>(string)$item->get_name(),
                'quantity'=>max(1,(int)$item->get_quantity()),
            ];
        }

        $rows=(int)ceil(count($items)/2);
        ?>
        <div class="wcop-inv-items" dir="rtl">
            <table class="wcop-inv-items__table">
                <thead>
                    <tr>
                        <th class="wcop-inv-items__index">ردیف</th>
                        <th class="wcop-inv-items__name">محصول</th>
                        <th class="wcop-inv-items__index">ردیف</th>
                        <th class="wcop-inv-items__name">محصول</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($items)): ?>
                    <tr>
                        <td colspan="4" class="wcop-inv-items__empty">محصولی در این سفارش ثبت نشده است.</td>
                    </tr>
                    <?php else: ?>
                        <?php for($row=0;$row<$rows;$row++): ?>
                        <tr>
                            <?php for($group=0;$group<2;$group++): ?>
                                <?php $index=$row*2+$group; ?>
                                <?php if(isset($items[$index])): ?>
                                <td class="wcop-inv-items__index"><?php echo esc_html(WCOP_Helpers::persian_digits($index+1)); ?></td>
                                <td class="wcop-inv-items__name">
                                    <?php echo esc_html($items[$index]['name']); ?>
                                    <span class="wcop-inv-items__qty">x<?php echo esc_html(WCOP_Helpers::persian_digits($items[$index]['quantity'])); ?></span>
                                </td>
                                <?php else: ?>
                                <td class="wcop-inv-items__index wcop-inv-items__empty-cell">&nbsp;</td>
                                <td class="wcop-inv-items__name wcop-inv-items__empty-cell">&nbsp;</td>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </tr>
                        <?php endfor; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * یک فاکتور کامل؛ هر فاکتور در صفحه چاپ مستقل خودش قرار می‌گیرد.
     */
    private static function render_invoice(
        \WC_Order $order,
        string $seller_name,
        string $seller_phone,
        string $logo_html,
        string $page_style = ''
    ):void{
        $party=self::party($order);

        $date_info=WCOP_Helpers::format_order_date_jalali($order);
        $date=isset($date_info[0])?$date_info[0]:'';
        $time=isset($date_info[1])?$date_info[1]:'';
        $date_display='';

        if($date!==''){
            $date_display=WCOP_Helpers::persian_digits($date);

            if($time!==''){
                $date_display.=' | '.WCOP_Helpers::persian_digits($time);
            }
        }

        $order_number=WCOP_Helpers::persian_digits($order->get_order_number());
        $order_edit_url=method_exists($order,'get_edit_order_url')
            ?$order->get_edit_order_url()
            :admin_url('post.php?post='.$order->get_id().'&action=edit');

        $name=$party['name']!==''?$party['name']:'ثبت نشده';
        $phone=$party['phone']!==''?WCOP_Helpers::persian_digits($party['phone']):'—';
        $customer_phone_link=WCOP_Helpers::phone_href($party['phone']);

        $address_parts=array_filter([
            $party['state'],
            $party['city'],
            $party['address'],
        ],static fn($part)=>$part!=='');

        $full_address=$address_parts?implode('، ',$address_parts):'—';

        $seller_phone_display=$seller_phone!==''?WCOP_Helpers::persian_digits($seller_phone):'';
        $seller_phone_link=WCOP_Helpers::phone_href($seller_phone);
        $shipping_method=self::clean_part($order->get_shipping_method());
        ?>
        <section class="wcop-inv-page"<?php echo $page_style!==''?' style="'.esc_attr($page_style).'"':''; ?>>
            <header class="wcop-inv-header">
                <div class="wcop-inv-seller-info">
                    <div class="wcop-inv-seller-name"><?php echo esc_html($seller_name); ?></div>
                    <div class="wcop-inv-seller-phone" <?php echo $seller_phone_display===''?'hidden':''; ?>>شماره تماس: <span dir="ltr" class="wcop-inv-seller-phone-number">
                        <?php if($seller_phone_link!==''): ?>
                        <a class="wcop-inv-phone-link" href="<?php echo esc_url($seller_phone_link); ?>"><?php echo esc_html($seller_phone_display); ?></a>
                        <?php else: ?>
                        <?php echo esc_html($seller_phone_display); ?>
                        <?php endif; ?>
                    </span></div>
                </div>

                <div class="wcop-inv-logo-wrap">
                    <?php if($logo_html): ?>
                        <?php echo wp_kses_post($logo_html); ?>
                    <?php endif; ?>
                </div>

                <div class="wcop-inv-order-meta">
                    <div class="wcop-inv-meta">شماره سفارش: <a class="wcop-inv-order-link" href="<?php echo esc_url($order_edit_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($order_number); ?></a></div>
                    <?php if($date_display!==''): ?>
                    <div class="wcop-inv-meta">تاریخ: <?php echo esc_html($date_display); ?></div>
                    <?php endif; ?>
                </div>
            </header>

            <div class="wcop-inv-customer<?php echo $shipping_method!==''?' wcop-inv-customer--has-shipping':''; ?>">
                <?php if($shipping_method!==''): ?>
                <span class="wcop-inv-shipping-method"><?php echo esc_html($shipping_method); ?></span>
                <?php endif; ?>

                <div class="wcop-inv-customer-top">
                    <div class="wcop-inv-customer-field">
                        <span class="wcop-inv-customer-label">گیرنده:</span>
                        <span class="wcop-inv-customer-name"><?php echo esc_html($name); ?></span>
                    </div>
                    <div class="wcop-inv-customer-field">
                        <span class="wcop-inv-customer-label">شماره تماس:</span>
                        <span class="wcop-inv-customer-phone" dir="auto">
                            <?php if($customer_phone_link!==''): ?>
                            <a class="wcop-inv-phone-link" href="<?php echo esc_url($customer_phone_link); ?>"><?php echo esc_html($phone); ?></a>
                            <?php else: ?>
                            <?php echo esc_html($phone); ?>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
                <div class="wcop-inv-customer-address">
                    <span class="wcop-inv-customer-label">آدرس:</span>
                    <span class="wcop-inv-customer-address-text"><?php echo esc_html($full_address); ?></span>
                </div>
            </div>

            <div class="wcop-inv-cut-line" aria-hidden="true">
                <svg class="wcop-inv-cut-icon" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="6" r="3"></circle><circle cx="6" cy="18" r="3"></circle><line x1="20" y1="4" x2="8.12" y2="15.88"></line><line x1="14.47" y1="14.48" x2="20" y2="20"></line><line x1="8.12" y1="8.12" x2="12" y2="12"></line></svg>
                <span class="wcop-inv-cut-dash"></span>
            </div>

            <?php self::render_invoice_items_table($order); ?>
        </section>
        <?php
    }
}}
