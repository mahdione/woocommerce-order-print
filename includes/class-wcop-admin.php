<?php
defined('ABSPATH')||exit;
if(!class_exists('WCOP_Admin')){
final class WCOP_Admin{
    private static $instance=null;
    public static function instance():self{
        if(self::$instance===null)self::$instance=new self();
        return self::$instance;
    }
    private function __construct(){
        add_action('admin_menu',[$this,'register_menu']);
        add_action('admin_bar_menu',[$this,'admin_bar_link'],90);
        add_action('admin_enqueue_scripts',[$this,'enqueue_assets']);
        add_action('admin_post_wcop_print_orders',[$this,'handle_print']);
        add_action('admin_post_wcop_print_production',['WCOP_Production','handle_print']);
        WCOP_Order_Items::register_hooks();
    }
    public function register_menu():void{
        add_menu_page(
            'پنل سفارش‌ها',
            'پنل سفارش‌ها',
            'manage_woocommerce',
            'wcop-dashboard',
            ['WCOP_Dashboard','render_page'],
            WCOP_URL.'assets/images/wcop-menu-icon.svg',
            56
        );
        add_submenu_page('wcop-dashboard','پیشخوان','پیشخوان','manage_woocommerce','wcop-dashboard',['WCOP_Dashboard','render_page']);
        add_submenu_page('wcop-dashboard','گزارش سفارش‌ها','گزارش سفارش‌ها','manage_woocommerce','wcop-orders',[$this,'render_admin_page']);
        add_submenu_page('wcop-dashboard','چاپ لیست تولید','چاپ لیست تولید','manage_woocommerce','wcop-production',['WCOP_Production','render_admin_page']);
    }
    public function admin_bar_link($bar):void{
        if(!is_admin()||!current_user_can('manage_woocommerce'))return;
        $bar->add_node(['id'=>'wcop-dashboard','title'=>'پنل سفارش‌ها','href'=>admin_url('admin.php?page=wcop-dashboard')]);
        $bar->add_node(['id'=>'wcop-orders','parent'=>'wcop-dashboard','title'=>'گزارش سفارش‌ها','href'=>admin_url('admin.php?page=wcop-orders')]);
        $bar->add_node(['id'=>'wcop-production','parent'=>'wcop-dashboard','title'=>'چاپ لیست تولید','href'=>admin_url('admin.php?page=wcop-production')]);
    }
    public function enqueue_assets($hook):void{
        /*
         * پسوند هوک زیرمنو در منوهای سفارشی با عنوان فارسی با اسلاگ والد
         * یکسان نیست؛ بنابراین از پارامتر page استفاده می‌کنیم.
         */
        $page=isset($_GET['page'])&&is_string($_GET['page'])
            ?sanitize_key(wp_unslash($_GET['page']))
            :'';

        if(!in_array($page,['wcop-orders','wcop-production'],true))return;

        wp_enqueue_style('wcop-admin',WCOP_URL.'assets/css/admin.css',[],WCOP_VERSION);
    }
    public function render_admin_page():void{
        if(!current_user_can('manage_woocommerce'))wp_die('شما اجازه دسترسی به این صفحه را ندارید.');
        $filters=WCOP_Helpers::get_filters($_GET);
        $orders=WCOP_Orders::get_orders($filters);
        $statuses=WCOP_Helpers::get_allowed_statuses();
        ?>
        <div class="wrap wcop-wrap" dir="rtl">
            <h1>گزارش و چاپ سفارش‌های ووکامرس</h1>
            <p>فیلترها را انتخاب کنید و گزارش سفارش‌ها را در صفحه‌ای مستقل چاپ کنید.</p>
            <form class="wcop-filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                <input type="hidden" name="page" value="wcop-orders">
                <div class="wcop-filter-dates">
                    <label>از تاریخ<input type="date" name="wcop_from" value="<?php echo esc_attr($filters['from']); ?>"></label>
                    <label>تا تاریخ<input type="date" name="wcop_to" value="<?php echo esc_attr($filters['to']); ?>"></label>
                    <label>ترتیب تاریخ<select name="wcop_sort"><option value="DESC" <?php selected($filters['sort'],'DESC'); ?>>جدیدترین اول</option><option value="ASC" <?php selected($filters['sort'],'ASC'); ?>>قدیمی‌ترین اول</option></select></label>
                </div>
                <fieldset class="wcop-statuses"><legend>وضعیت سفارش</legend>
                    <?php foreach($statuses as $key=>$label): ?>
                    <label><input type="checkbox" name="wcop_status[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key,$filters['statuses'],true)); ?>><?php echo esc_html(str_replace('وضعیت سفارش ','',$label)); ?></label>
                    <?php endforeach; ?>
                </fieldset>
                <div class="wcop-filter-actions"><button class="button button-primary" type="submit">اعمال فیلتر</button><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=wcop-orders')); ?>">پاک‌کردن فیلترها</a></div>
            </form>
            <div class="wcop-results">
                <p>تعداد سفارش‌ها: <strong><?php echo esc_html(WCOP_Helpers::persian_digits(count($orders))); ?></strong></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" target="_blank">
                    <input type="hidden" name="action" value="wcop_print_orders">
                    <?php wp_nonce_field('wcop_print_orders','wcop_nonce'); ?>
                    <input type="hidden" name="wcop_from" value="<?php echo esc_attr($filters['from']); ?>">
                    <input type="hidden" name="wcop_to" value="<?php echo esc_attr($filters['to']); ?>">
                    <input type="hidden" name="wcop_sort" value="<?php echo esc_attr($filters['sort']); ?>">
                    <?php foreach($filters['statuses'] as $status): ?><input type="hidden" name="wcop_status[]" value="<?php echo esc_attr($status); ?>"><?php endforeach; ?>
                    <button class="button button-primary" type="submit">باز کردن صفحه چاپ</button>
                </form>
                <div class="wcop-preview" id="wcop-print-area"><?php WCOP_Renderer::render_table($orders); ?></div>
            </div>
        </div>
        <?php
    }
    public function handle_print():void{
        if(!current_user_can('manage_woocommerce'))wp_die('شما اجازه چاپ این گزارش را ندارید.','عدم دسترسی',['response'=>403]);
        if(!isset($_POST['wcop_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wcop_nonce'])),'wcop_print_orders'))wp_die('درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.','خطای امنیتی',['response'=>403]);
        $filters=WCOP_Helpers::get_filters($_POST);
        $orders=WCOP_Orders::get_orders($filters);
        WCOP_Renderer::render_standalone($orders,$filters);
        exit;
    }
}}
