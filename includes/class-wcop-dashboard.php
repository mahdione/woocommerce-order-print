<?php
defined('ABSPATH') || exit;

/**
 * پیشخوان اصلی پلاگین: دسترسی سریع به همه امکانات و نمای کلی داده‌ها.
 */
if (!class_exists('WCOP_Dashboard')) {
final class WCOP_Dashboard
{
    public static function register_hooks(): void
    {
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
    }

    public static function enqueue_assets($hook): void
    {
        wp_enqueue_style('wcop-admin-brand', WCOP_URL . 'assets/css/admin-brand.css', [], WCOP_VERSION);

        $page = isset($_GET['page']) && is_string($_GET['page'])
            ? sanitize_key(wp_unslash($_GET['page']))
            : '';

        if ($page === 'wcop-dashboard') {
            wp_enqueue_style(
                'wcop-dashboard',
                WCOP_URL . 'assets/css/dashboard.css',
                ['wcop-admin-brand'],
                WCOP_VERSION
            );
        }
    }

    public static function render_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('شما اجازه دسترسی به این صفحه را ندارید.', 'عدم دسترسی', ['response' => 403]);
        }

        $stats = self::get_stats();
        $recent_orders = self::get_recent_orders();
        $chart = self::get_weekly_chart();
        $latest_version = self::get_latest_version();
        $has_update = $latest_version !== '' && version_compare($latest_version, WCOP_VERSION, '>');

        $quick_links = [
            [
                'title' => 'گزارش سفارش‌ها',
                'desc'  => 'فیلتر بازه و وضعیت، مشاهده و چاپ جدول سفارش‌ها',
                'icon'  => 'dashicons-list-view',
                'url'   => admin_url('admin.php?page=wcop-orders'),
            ],
            [
                'title' => 'چاپ لیست تولید',
                'desc'  => 'تجمیع محصولات موردنیاز در بازه زمانی',
                'icon'  => 'dashicons-hammer',
                'url'   => admin_url('admin.php?page=wcop-production'),
            ],
            [
                'title' => 'چاپ فاکتور سفارش‌ها',
                'desc'  => 'انتخاب سفارش‌ها و چاپ فاکتور A4',
                'icon'  => 'dashicons-media-document',
                'url'   => admin_url('admin.php?page=wcop-invoices'),
            ],
            [
                'title' => 'تنظیمات فاکتور',
                'desc'  => 'سربرگ، اندازه‌ها و پیش‌نمایش زنده فاکتور',
                'icon'  => 'dashicons-admin-generic',
                'url'   => admin_url('admin.php?page=wcop-invoice-settings'),
            ],
            [
                'title' => 'اکسل محصولات',
                'desc'  => 'خروجی XLSX محصولات با تصویر، قیمت و اندازه',
                'icon'  => 'dashicons-media-spreadsheet',
                'url'   => admin_url('admin.php?page=wcop-product-excel'),
            ],
        ];

        $max_chart = 0;

        foreach ($chart as $day) {
            $max_chart = max($max_chart, (int) $day['count']);
        }
        ?>
        <div class="wrap wcop-wrap wcop-dashboard" dir="rtl">
            <div class="wcop-dash-hero">
                <div class="wcop-dash-hero-main">
                    <div class="wcop-dash-hero-icon">
                        <img src="<?php echo esc_url(WCOP_URL . 'assets/images/wcop-menu-icon.svg'); ?>" alt="">
                    </div>
                    <div>
                        <h1 class="wcop-dash-title">پنل سفارش‌ها</h1>
                        <p class="wcop-dash-subtitle">مدیریت سفارش‌ها، چاپ فاکتور، لیست تولید و خروجی اکسل محصولات در یک‌جا</p>
                        <div class="wcop-dash-version">
                            <span>نسخه نصب‌شده: <strong><?php echo esc_html(WCOP_VERSION); ?></strong></span>
                            <span>آخرین نسخه: <strong><?php echo esc_html($latest_version !== '' ? $latest_version : 'نامشخص'); ?></strong></span>
                        </div>
                    </div>
                </div>

                <div class="wcop-dash-hero-actions">
                    <?php if ($has_update): ?>
                    <a class="button wcop-dash-update-btn" href="<?php echo esc_url(admin_url('update-core.php')); ?>">
                        به‌روزرسانی به <?php echo esc_html($latest_version); ?>
                    </a>
                    <?php endif; ?>
                    <a class="button wcop-dash-check-btn" href="<?php echo esc_url(admin_url('update-core.php?force-check=1')); ?>">
                        بررسی به‌روزرسانی
                    </a>
                </div>
            </div>

            <?php if ($has_update): ?>
            <div class="notice notice-warning wcop-dash-notice">
                <p>
                    نسخه جدید <strong><?php echo esc_html($latest_version); ?></strong> در دسترس است.
                    <a href="<?php echo esc_url(admin_url('update-core.php')); ?>">مشاهده و به‌روزرسانی</a>
                </p>
            </div>
            <?php endif; ?>

            <h2 class="wcop-dash-section-title">دسترسی سریع</h2>
            <div class="wcop-dash-actions">
                <?php foreach ($quick_links as $link): ?>
                <a class="wcop-dash-action" href="<?php echo esc_url($link['url']); ?>">
                    <span class="wcop-dash-action-icon"><span class="dashicons <?php echo esc_attr($link['icon']); ?>"></span></span>
                    <span class="wcop-dash-action-body">
                        <strong><?php echo esc_html($link['title']); ?></strong>
                        <span><?php echo esc_html($link['desc']); ?></span>
                    </span>
                    <span class="dashicons dashicons-arrow-left-alt2"></span>
                </a>
                <?php endforeach; ?>
            </div>

            <h2 class="wcop-dash-section-title">پیشخوان داده</h2>
            <div class="wcop-dash-stats">
                <div class="wcop-dash-stat">
                    <span class="wcop-dash-stat-icon"><span class="dashicons dashicons-cart"></span></span>
                    <span class="wcop-dash-stat-body">
                        <span class="wcop-dash-stat-label">کل سفارش‌ها</span>
                        <strong class="wcop-dash-stat-value"><?php echo esc_html(WCOP_Helpers::persian_digits(number_format_i18n($stats['total_orders']))); ?></strong>
                    </span>
                </div>
                <div class="wcop-dash-stat">
                    <span class="wcop-dash-stat-icon"><span class="dashicons dashicons-clock"></span></span>
                    <span class="wcop-dash-stat-body">
                        <span class="wcop-dash-stat-label">در حال انجام</span>
                        <strong class="wcop-dash-stat-value"><?php echo esc_html(WCOP_Helpers::persian_digits(number_format_i18n($stats['processing']))); ?></strong>
                    </span>
                </div>
                <div class="wcop-dash-stat">
                    <span class="wcop-dash-stat-icon"><span class="dashicons dashicons-calendar-alt"></span></span>
                    <span class="wcop-dash-stat-body">
                        <span class="wcop-dash-stat-label">سفارش‌های امروز</span>
                        <strong class="wcop-dash-stat-value"><?php echo esc_html(WCOP_Helpers::persian_digits(number_format_i18n($stats['today']))); ?></strong>
                    </span>
                </div>
                <div class="wcop-dash-stat">
                    <span class="wcop-dash-stat-icon"><span class="dashicons dashicons-chart-line"></span></span>
                    <span class="wcop-dash-stat-body">
                        <span class="wcop-dash-stat-label">فروش این ماه</span>
                        <strong class="wcop-dash-stat-value"><?php echo wp_kses_post(wc_price($stats['sales'])); ?></strong>
                    </span>
                </div>
                <div class="wcop-dash-stat">
                    <span class="wcop-dash-stat-icon"><span class="dashicons dashicons-products"></span></span>
                    <span class="wcop-dash-stat-body">
                        <span class="wcop-dash-stat-label">تعداد محصولات</span>
                        <strong class="wcop-dash-stat-value"><?php echo esc_html(WCOP_Helpers::persian_digits(number_format_i18n($stats['products']))); ?></strong>
                    </span>
                </div>
            </div>

            <div class="wcop-dash-grid">
                <div class="wcop-dash-panel">
                    <div class="wcop-dash-panel-head">
                        <h3>آخرین سفارش‌ها</h3>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=wcop-orders')); ?>">مشاهده همه</a>
                    </div>

                    <?php if (empty($recent_orders)): ?>
                    <div class="wcop-dash-empty">هنوز سفارشی ثبت نشده است.</div>
                    <?php else: ?>
                    <div class="wcop-dash-table-wrap">
                        <table class="wcop-dash-table">
                            <thead>
                                <tr>
                                    <th>شماره سفارش</th>
                                    <th>مشتری</th>
                                    <th>تاریخ</th>
                                    <th>وضعیت</th>
                                    <th>مبلغ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_orders as $order): ?>
                                    <?php
                                    if (!$order instanceof \WC_Order) {
                                        continue;
                                    }

                                    $date_info = WCOP_Helpers::format_order_date_jalali($order);
                                    $date_text = trim(
                                        WCOP_Helpers::persian_digits($date_info[0]) .
                                        (!empty($date_info[1]) ? ' | ' . WCOP_Helpers::persian_digits($date_info[1]) : '')
                                    );

                                    $customer = trim(wp_strip_all_tags((string) $order->get_formatted_billing_full_name()));

                                    if ($customer === '') {
                                        $customer = trim(wp_strip_all_tags((string) $order->get_formatted_shipping_full_name()));
                                    }

                                    if ($customer === '') {
                                        $customer = '—';
                                    }

                                    $status_slug = sanitize_html_class($order->get_status());
                                    $status_name = function_exists('wc_get_order_status_name')
                                        ? wc_get_order_status_name($order->get_status())
                                        : $order->get_status();
                                    ?>
                                    <tr>
                                        <td>
                                            <a class="wcop-dash-order-link" href="<?php echo esc_url($order->get_edit_order_url()); ?>">
                                                #<?php echo esc_html(WCOP_Helpers::persian_digits($order->get_order_number())); ?>
                                            </a>
                                        </td>
                                        <td><?php echo esc_html($customer); ?></td>
                                        <td class="wcop-dash-date"><?php echo esc_html($date_text); ?></td>
                                        <td><span class="wcop-status-pill wcop-status-<?php echo esc_attr($status_slug); ?>"><?php echo esc_html($status_name); ?></span></td>
                                        <td class="wcop-dash-total"><?php echo wp_kses_post($order->get_formatted_order_total()); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="wcop-dash-panel">
                    <div class="wcop-dash-panel-head">
                        <h3>سفارش‌های ۷ روز اخیر</h3>
                        <span class="wcop-dash-panel-sub">تعداد سفارش در هر روز</span>
                    </div>

                    <?php if ($max_chart === 0): ?>
                    <div class="wcop-dash-empty">در ۷ روز اخیر سفارشی ثبت نشده است.</div>
                    <?php else: ?>
                    <div class="wcop-dash-chart">
                        <?php foreach ($chart as $day): ?>
                            <?php
                            $count = (int) $day['count'];
                            $height = $max_chart > 0 ? (int) round(($count / $max_chart) * 100) : 0;

                            if ($count > 0 && $height < 4) {
                                $height = 4;
                            }
                            ?>
                            <div class="wcop-dash-bar-col">
                                <span class="wcop-dash-bar-value"><?php echo esc_html(WCOP_Helpers::persian_digits($count)); ?></span>
                                <div class="wcop-dash-bar-track">
                                    <div class="wcop-dash-bar" style="height:<?php echo esc_attr($height); ?>%"></div>
                                </div>
                                <span class="wcop-dash-bar-label"><?php echo esc_html(WCOP_Helpers::persian_digits($day['label'])); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    private static function get_stats(): array
    {
        $statuses = array_keys(wc_get_order_statuses());
        $timezone = wp_timezone();
        $now = new DateTimeImmutable('now', $timezone);

        $total_orders = self::count_orders(['status' => $statuses]);
        $processing = self::count_orders(['status' => ['wc-processing']]);
        $today = self::count_orders([
            'status' => $statuses,
            'date_created' => $now->format('Y-m-d') . ' 00:00:00...' . $now->format('Y-m-d') . ' 23:59:59',
        ]);

        $month_start = $now->modify('first day of this month')->format('Y-m-d') . ' 00:00:00';
        $month_end = $now->format('Y-m-d') . ' 23:59:59';

        $month_orders = wc_get_orders([
            'limit' => -1,
            'status' => ['wc-processing', 'wc-completed'],
            'date_created' => $month_start . '...' . $month_end,
            'return' => 'objects',
        ]);

        $sales = 0.0;

        if (is_array($month_orders)) {
            foreach ($month_orders as $order) {
                if ($order instanceof \WC_Order) {
                    $sales += (float) $order->get_total();
                }
            }
        }

        return [
            'total_orders' => $total_orders,
            'processing'   => $processing,
            'today'        => $today,
            'sales'        => $sales,
            'products'     => self::count_products(),
        ];
    }

    private static function count_orders(array $args): int
    {
        $args['limit'] = 1;
        $args['paginate'] = true;

        $result = wc_get_orders($args);

        if (is_object($result) && isset($result->total)) {
            return (int) $result->total;
        }

        return is_array($result) ? count($result) : 0;
    }

    private static function count_products(): int
    {
        $result = wc_get_products([
            'limit'    => 1,
            'paginate' => true,
            'return'   => 'ids',
            'status'   => 'publish',
        ]);

        if (is_object($result) && isset($result->total)) {
            return (int) $result->total;
        }

        return is_array($result) ? count($result) : 0;
    }

    private static function get_recent_orders(): array
    {
        $orders = wc_get_orders([
            'limit'   => 5,
            'orderby' => 'date',
            'order'   => 'DESC',
            'status'  => array_keys(wc_get_order_statuses()),
            'return'  => 'objects',
        ]);

        return is_array($orders) ? $orders : [];
    }

    private static function get_weekly_chart(): array
    {
        $timezone = wp_timezone();
        $today = new DateTimeImmutable('now', $timezone);
        $statuses = array_keys(wc_get_order_statuses());
        $chart = [];

        for ($i = 6; $i >= 0; $i--) {
            $day = $today->modify('-' . $i . ' days');
            $date = $day->format('Y-m-d');

            $count = self::count_orders([
                'status' => $statuses,
                'date_created' => $date . ' 00:00:00...' . $date . ' 23:59:59',
            ]);

            [$jy, $jm, $jd] = WCOP_Helpers::gregorian_to_jalali(
                (int) $day->format('Y'),
                (int) $day->format('n'),
                (int) $day->format('j')
            );

            $chart[] = [
                'label' => sprintf('%02d/%02d', $jm, $jd),
                'count' => $count,
            ];
        }

        return $chart;
    }

    private static function get_latest_version(): string
    {
        if (!class_exists('WCOP_GitHub_Updater') || !defined('WCOP_GITHUB_REPO')) {
            return '';
        }

        $updater = new WCOP_GitHub_Updater(
            WCOP_PATH . 'woocommerce-order-print.php',
            WCOP_GITHUB_REPO,
            WCOP_VERSION
        );

        $release = $updater->get_latest_release();

        return is_array($release) && !empty($release['version']) ? (string) $release['version'] : '';
    }
}
}
