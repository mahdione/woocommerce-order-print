<?php
/**
 * Plugin Name:       WooCommerce Order Print
 * Plugin URI:        https://github.com/mahdione/woocommerce-order-print
 * Description:       گزارش و چاپ سفارش‌های ووکامرس، لیست تجمیعی تولید، اقلام هر سفارش، فاکتور فروش با سربرگ قابل تنظیم و خروجی اکسل محصولات.
 * Version:           1.6.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Mahdi Karimi
 * Author URI:        https://github.com/mahdione
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       woocommerce-order-print
 */

defined('ABSPATH') || exit;

define('WCOP_VERSION', '1.6.0');
define('WCOP_PATH', plugin_dir_path(__FILE__));
define('WCOP_URL', plugin_dir_url(__FILE__));

/**
 * مخزن گیت‌هاب برای به‌روزرسانی خودکار (به شکل owner/repo).
 * برای استفاده از مخزن دیگر، همین مقدار را تغییر دهید.
 */
define('WCOP_GITHUB_REPO', 'mahdione/woocommerce-order-print');

require_once WCOP_PATH . 'includes/class-wcop-helpers.php';
require_once WCOP_PATH . 'includes/class-wcop-orders.php';
require_once WCOP_PATH . 'includes/class-wcop-renderer.php';
require_once WCOP_PATH . 'includes/class-wcop-order-items.php';
require_once WCOP_PATH . 'includes/class-wcop-production.php';
require_once WCOP_PATH . 'includes/class-wcop-invoice.php';
require_once WCOP_PATH . 'includes/class-wcop-xlsx-writer.php';
require_once WCOP_PATH . 'includes/class-wcop-product-excel.php';
require_once WCOP_PATH . 'includes/class-wcop-github-updater.php';
require_once WCOP_PATH . 'includes/class-wcop-dashboard.php';
require_once WCOP_PATH . 'includes/class-wcop-admin.php';

add_action('plugins_loaded', static function () {
    (new WCOP_GitHub_Updater(__FILE__, WCOP_GITHUB_REPO, WCOP_VERSION))->init();

    if (class_exists('WooCommerce')) {
        WCOP_Admin::instance();
        WCOP_Dashboard::register_hooks();
        WCOP_Invoice::register_hooks();
        WCOP_Product_Excel::register_hooks();
    }
});
