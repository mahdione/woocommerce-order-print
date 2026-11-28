<?php
defined('ABSPATH') || exit;

if (!class_exists('WCOP_Helpers')) {
final class WCOP_Helpers {
    public static function persian_digits($value): string {
        return strtr((string) $value, [
            '0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴',
            '5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'
        ]);
    }

    /**
     * تبدیل ارقام فارسی/عربی به لاتین برای استفاده در لینک tel.
     */
    public static function latin_digits($value): string {
        return strtr((string) $value, [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4',
            '۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
            '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'
        ]);
    }

    /**
     * ساخت لینک tel از شماره تماس؛ فاصله، خط تیره و پرانتز حذف می‌شود.
     */
    public static function phone_href($phone): string {
        $phone = trim(self::latin_digits((string) $phone));

        if ($phone === '') {
            return '';
        }

        $has_plus = substr($phone, 0, 1) === '+';
        $digits = preg_replace('/\D+/', '', $phone);

        if ($digits === '') {
            return '';
        }

        return 'tel:' . ($has_plus ? '+' : '') . $digits;
    }

    public static function sanitize_date($value): string {
        $value = sanitize_text_field(wp_unslash((string) $value));

        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            !$date ||
            ($errors !== false && ($errors['warning_count'] || $errors['error_count'])) ||
            $date->format('Y-m-d') !== $value
        ) {
            return '';
        }

        return $value;
    }

    public static function get_allowed_statuses(): array {
        return function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : [];
    }

    public static function get_filters(?array $source = null): array {
        $source = $source ?? $_POST;
        $statuses = self::get_allowed_statuses();
        $raw = isset($source['wcop_status'])
            ? (array) wp_unslash($source['wcop_status'])
            : ['wc-processing'];

        $selected = [];

        foreach ($raw as $status) {
            $status = sanitize_key($status);
            if (isset($statuses[$status])) {
                $selected[] = $status;
            }
        }

        $from = isset($source['wcop_from'])
            ? self::sanitize_date($source['wcop_from'])
            : '';

        $to = isset($source['wcop_to'])
            ? self::sanitize_date($source['wcop_to'])
            : '';

        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $sort = isset($source['wcop_sort'])
            ? strtoupper(sanitize_key(wp_unslash($source['wcop_sort'])))
            : 'DESC';

        if (!in_array($sort, ['ASC', 'DESC'], true)) {
            $sort = 'DESC';
        }

        return [
            'from' => $from,
            'to' => $to,
            'statuses' => array_values(array_unique($selected)),
            'sort' => $sort
        ];
    }

    public static function format_address_parts(WC_Order $order): array {
        $shipping = $order->get_address('shipping');
        $billing = $order->get_address('billing');

        $address = !empty($shipping['address_1']) ? $shipping : $billing;

        $first = $order->get_shipping_first_name() ?: $order->get_billing_first_name();
        $last = $order->get_shipping_last_name() ?: $order->get_billing_last_name();
        $name = trim($first . ' ' . $last);

        $parts = [
            $address['state'] ?? '',
            $address['city'] ?? '',
            $address['address_1'] ?? '',
            $address['address_2'] ?? ''
        ];

        $clean = static function ($part): string {
            $part = html_entity_decode(
                wp_strip_all_tags((string) $part),
                ENT_QUOTES,
                get_bloginfo('charset') ?: 'UTF-8'
            );

            $part = trim((string) preg_replace('/\s+/u', ' ', $part));

            if ($part === '' || preg_match('/^[A-Za-z]{2,5}$/', $part)) {
                return '';
            }

            return $part;
        };

        $name = $clean($name);
        $parts = array_map($clean, $parts);
        $parts = array_values(array_unique(array_filter($parts, static fn($part) => $part !== '')));

        return [
            'name' => $name,
            'address' => implode('، ', $parts)
        ];
    }

    public static function format_address(WC_Order $order): string {
        $parts = self::format_address_parts($order);

        return trim(
            $parts['name'] .
            ($parts['name'] && $parts['address'] ? ' | ' : '') .
            $parts['address']
        );
    }

    public static function format_order_date(WC_Order $order): array {
        $date = $order->get_date_created();

        if (!$date) {
            return ['', ''];
        }

        /*
         * از متد format() خود WC_DateTime استفاده می‌کنیم تا خروجی همیشه
         * میلادی باشد و توسط افزونه‌های تقویم شمسی/فیلترهای wp_date تغییر نکند.
         */
        return [
            $date->format('Y/m/d'),
            $date->format('H:i')
        ];
    }

    /**
     * تبدیل تاریخ میلادی به شمسی (جلالی) بدون وابستگی به افزونه یا intl.
     */
    public static function gregorian_to_jalali(int $gy, int $gm, int $gd): array {
        $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];

        if ($gy > 1600) {
            $jy = 979;
            $gy -= 1600;
        } else {
            $jy = 0;
            $gy -= 621;
        }

        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;

        $days = (365 * $gy)
            + intdiv($gy2 + 3, 4)
            - intdiv($gy2 + 99, 100)
            + intdiv($gy2 + 399, 400)
            - 80
            + $gd
            + $g_d_m[$gm - 1];

        $jy += 33 * intdiv($days, 12053);
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        if ($days < 186) {
            $jm = 1 + intdiv($days, 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + intdiv($days - 186, 30);
            $jd = 1 + (($days - 186) % 30);
        }

        return [$jy, $jm, $jd];
    }

    /**
     * تاریخ هدر فاکتور به‌صورت شمسی و ساعت به‌صورت 24 ساعته.
     */
    public static function format_order_date_jalali(WC_Order $order): array {
        $date = $order->get_date_created();

        if (!$date) {
            return ['', ''];
        }

        [$jy, $jm, $jd] = self::gregorian_to_jalali(
            (int) $date->format('Y'),
            (int) $date->format('n'),
            (int) $date->format('j')
        );

        return [
            sprintf('%04d/%02d/%02d', $jy, $jm, $jd),
            $date->format('H:i')
        ];
    }
}
}
