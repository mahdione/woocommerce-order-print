<?php
defined('ABSPATH') || exit;

/**
 * به‌روزرسانی خودکار پلاگین از طریق GitHub Releases.
 *
 * با هر بار انتشار یک Release جدید (با تگ نسخه بالاتر) در مخزن گیت‌هاب،
 * وردپرس به‌روزرسانی را در «پیشخوان > به‌روزرسانی‌ها» و صفحه افزونه‌ها
 * نمایش می‌دهد. بسته به‌روزرسانی می‌تواند فایل zip ضمیمه Release باشد
 * یا در صورت نبود آن، zipball همان تگ دانلود می‌شود.
 */
if (!class_exists('WCOP_GitHub_Updater')) {
final class WCOP_GitHub_Updater
{
    /** @var string مسیر کامل فایل اصلی پلاگین */
    private $plugin_file;

    /** @var string مثل woocommerce-order-print/woocommerce-order-print.php */
    private $plugin_basename;

    /** @var string نامک پلاگین (نام پوشه) */
    private $slug;

    /** @var string مثل owner/repo */
    private $repo;

    /** @var string نسخه نصب‌شده فعلی */
    private $version;

    /** @var string کلید ترنزینت کش */
    private $cache_key;

    /** @var int مدت اعتبار کش به ثانیه */
    private $cache_ttl;

    public function __construct(string $plugin_file, string $repo, string $version)
    {
        $this->plugin_file     = $plugin_file;
        $this->plugin_basename = plugin_basename($plugin_file);
        $this->slug            = dirname($this->plugin_basename);
        $this->repo            = trim($repo, '/');
        $this->version         = $version;
        $this->cache_key       = 'wcop_github_release_' . md5($this->repo);
        $this->cache_ttl       = (int) apply_filters('wcop_github_cache_ttl', 6 * HOUR_IN_SECONDS);
    }

    public function init(): void
    {
        add_filter('pre_set_site_transient_update_plugins', [$this, 'check_for_update']);
        add_filter('plugins_api', [$this, 'plugin_information'], 20, 3);
        add_filter('upgrader_source_selection', [$this, 'fix_source_directory'], 10, 4);
        add_action('upgrader_process_complete', [$this, 'clear_cache'], 10, 2);
        add_action('delete_site_transient_update_plugins', [$this, 'clear_cache']);
        add_action('load-update-core.php', [$this, 'maybe_clear_cache']);
    }

    /**
     * آخرین Release مخزن را برمی‌گرداند (با کش).
     *
     * @return array{version:string,package:string,html_url:string,body:string,published_at:string,name:string}|null
     */
    public function get_latest_release(): ?array
    {
        $cached = get_transient($this->cache_key);

        if (is_array($cached) && !empty($cached['version'])) {
            return $cached;
        }

        $repo = (string) apply_filters('wcop_github_repo', $this->repo);

        if ($repo === '' || substr_count($repo, '/') !== 1) {
            return null;
        }

        $token = defined('WCOP_GITHUB_TOKEN')
            ? (string) WCOP_GITHUB_TOKEN
            : (string) apply_filters('wcop_github_token', '');

        $args = [
            'timeout'    => 15,
            'user-agent' => 'WordPress/' . get_bloginfo('version') . '; ' . home_url('/'),
            'headers'    => [
                'Accept' => 'application/vnd.github+json',
            ],
        ];

        if ($token !== '') {
            $args['headers']['Authorization'] = 'Bearer ' . $token;
        }

        $url = 'https://api.github.com/repos/' . $repo . '/releases/latest';

        if (defined('WCOP_GITHUB_API_URL') && WCOP_GITHUB_API_URL) {
            $url = untrailingslashit(WCOP_GITHUB_API_URL) . '/repos/' . $repo . '/releases/latest';
        }

        $response = wp_remote_get($url, $args);

        if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);

        if (!is_array($data) || empty($data['tag_name']) || !is_string($data['tag_name'])) {
            return null;
        }

        $version = ltrim(trim($data['tag_name']), 'vV');

        if ($version === '') {
            return null;
        }

        $package = $this->find_package_url($data);

        if ($package === '' && !empty($data['zipball_url']) && is_string($data['zipball_url'])) {
            $package = $data['zipball_url'];
        }

        $release = [
            'version'      => $version,
            'package'      => $package,
            'html_url'     => isset($data['html_url']) && is_string($data['html_url']) ? $data['html_url'] : '',
            'body'         => isset($data['body']) && is_string($data['body']) ? $data['body'] : '',
            'published_at' => isset($data['published_at']) && is_string($data['published_at']) ? $data['published_at'] : '',
            'name'         => isset($data['name']) && is_string($data['name']) ? $data['name'] : $version,
        ];

        set_transient($this->cache_key, $release, max(300, $this->cache_ttl));

        return $release;
    }

    /**
     * آدرس فایل zip ضمیمه Release؛ اولویت با فایل هم‌نام پوشه پلاگین است.
     */
    private function find_package_url(array $data): string
    {
        if (empty($data['assets']) || !is_array($data['assets'])) {
            return '';
        }

        $fallback = '';

        foreach ($data['assets'] as $asset) {
            if (!is_array($asset) || empty($asset['browser_download_url']) || !is_string($asset['browser_download_url'])) {
                continue;
            }

            $name = isset($asset['name']) && is_string($asset['name']) ? $asset['name'] : '';

            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'zip') {
                continue;
            }

            if ($name === $this->slug . '.zip') {
                return $asset['browser_download_url'];
            }

            if ($fallback === '') {
                $fallback = $asset['browser_download_url'];
            }
        }

        return $fallback;
    }

    /**
     * افزودن اطلاعات به‌روزرسانی به ترنزینت وردپرس.
     */
    public function check_for_update($transient)
    {
        if (!is_object($transient) || empty($transient->checked)) {
            return $transient;
        }

        $release = $this->get_latest_release();

        if (!$release || $release['package'] === '') {
            return $transient;
        }

        if (version_compare($release['version'], $this->version, '>')) {
            $transient->response[$this->plugin_basename] = (object) [
                'id'          => 'github.com/' . $this->repo,
                'slug'        => $this->slug,
                'plugin'      => $this->plugin_basename,
                'new_version' => $release['version'],
                'url'         => $release['html_url'],
                'package'     => $release['package'],
                'icons'       => [],
                'banners'     => [],
                'banners_rtl' => [],
                'tested'      => '',
                'requires'    => '',
                'requires_php'=> '',
                'compatibility' => (object) [],
            ];
        } else {
            unset($transient->response[$this->plugin_basename]);
        }

        return $transient;
    }

    /**
     * نمایش جزئیات نسخه جدید در مودال «مشاهده جزئیات».
     */
    public function plugin_information($result, string $action, $args)
    {
        if ('plugin_information' !== $action || !is_object($args) || empty($args->slug) || $args->slug !== $this->slug) {
            return $result;
        }

        $release = $this->get_latest_release();

        if (!$release) {
            return $result;
        }

        $changelog = $release['body'] !== ''
            ? wpautop(esc_html($release['body']))
            : '<p>تغییرات این نسخه در صفحه Release مخزن گیت‌هاب ثبت شده است.</p>';

        return (object) [
            'name'          => 'WooCommerce Order Print',
            'slug'          => $this->slug,
            'version'       => $release['version'],
            'author'        => 'Mahdi Karimi',
            'homepage'      => $release['html_url'],
            'download_link' => $release['package'],
            'last_updated'  => $release['published_at'],
            'requires'      => '6.0',
            'tested'        => '',
            'requires_php'  => '7.4',
            'external'      => true,
            'sections'      => [
                'description' => '<p>گزارش و چاپ سفارش‌ها، لیست تجمیعی تولید، اقلام سفارش و فاکتور فروش برای ووکامرس.</p>',
                'changelog'   => $changelog,
            ],
        ];
    }

    /**
     * اصلاح نام پوشه استخراج‌شده (مخصوص زمانی که zipball گیت‌هاب استفاده می‌شود).
     */
    public function fix_source_directory($source, $remote_source, $upgrader, $hook_extra = [])
    {
        if (is_wp_error($source) || !is_string($remote_source) || $remote_source === '') {
            return $source;
        }

        $is_our_update = false;

        if (isset($hook_extra['plugin']) && $hook_extra['plugin'] === $this->plugin_basename) {
            $is_our_update = true;
        }

        if (isset($hook_extra['plugins']) && in_array($this->plugin_basename, (array) $hook_extra['plugins'], true)) {
            $is_our_update = true;
        }

        if (!$is_our_update) {
            return $source;
        }

        $desired = trailingslashit($remote_source) . $this->slug;

        if (trailingslashit($source) === trailingslashit($desired)) {
            return $source;
        }

        global $wp_filesystem;

        if (!$wp_filesystem || !$wp_filesystem->move($source, $desired, true)) {
            return $source;
        }

        return trailingslashit($desired);
    }

    /**
     * پاک‌کردن کش پس از به‌روزرسانی یا با «بررسی مجدد» وردپرس.
     */
    public function clear_cache(): void
    {
        delete_transient($this->cache_key);
    }

    /**
     * هنگام زدن «بررسی مجدد» در صفحه به‌روزرسانی‌ها، کش GitHub هم پاک شود.
     */
    public function maybe_clear_cache(): void
    {
        if (isset($_GET['force-check'])) {
            $this->clear_cache();
        }
    }
}
}
