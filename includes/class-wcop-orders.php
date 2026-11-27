<?php
defined('ABSPATH') || exit;

if (!class_exists('WCOP_Orders')) {
final class WCOP_Orders {
    public static function get_orders(array $filters): array {
        if (!function_exists('wc_get_orders') || empty($filters['statuses'])) return [];
        $args = [
            'status' => $filters['statuses'],
            'limit' => -1,
            'orderby' => 'date',
            'order' => in_array($filters['sort'] ?? 'DESC', ['ASC','DESC'], true) ? $filters['sort'] : 'DESC',
            'return' => 'objects',
        ];
        $from = $filters['from'] ?? '';
        $to = $filters['to'] ?? '';
        if ($from || $to) {
            $start = $from ?: '1970-01-01';
            $end = $to ?: current_time('Y-m-d');
            $args['date_created'] = $start . ' 00:00:00...' . $end . ' 23:59:59';
        }
        return wc_get_orders($args);
    }
}
}
