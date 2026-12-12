<?php

function mh_guest_defaults(): array
{
    return [
        'currency' => 'MYR',
        'date_format' => 'DD/MM/YYYY', 'time_format' => '12',
        'booking_reminders' => 1, 'checkin_reminders' => 1, 'payment_alerts' => 1,
        'message_alerts' => 1, 'review_reminders' => 1,
    ];
}

function mh_guest_preferences(int $id): array
{
    global $conn;
    static $cache = [];
    if (!array_key_exists($id, $cache)) {
        $cache[$id] = [];
        try {
            $result = $conn->prepare('SELECT * FROM customer_portal_preferences WHERE customer_id=?');
            $result->bind_param('i', $id);
            $result->execute();
            $cache[$id] = $result->get_result()->fetch_assoc() ?: [];
            $result->close();
        } catch (Throwable $e) {
            // An existing installation may not have saved any guest preferences yet.
        }
    }
    return $cache[$id];
}

function mh_guest_preferences_for_session(): array
{
    if (($_SESSION['role'] ?? '') !== 'customer' || empty($_SESSION['user_id'])) return [];
    return mh_guest_preferences((int)$_SESSION['user_id']);
}

function mh_guest_date($value, string $default = 'd M Y'): string
{
    $stamp = $value instanceof DateTimeInterface ? $value->getTimestamp() : strtotime((string)$value);
    if ($stamp === false) return '';
    $formats = ['DD/MM/YYYY' => 'd/m/Y', 'YYYY-MM-DD' => 'Y-m-d', 'MM/DD/YYYY' => 'm/d/Y'];
    $format = mh_guest_preferences_for_session()['date_format'] ?? '';
    return date($formats[$format] ?? $default, $stamp);
}

function mh_guest_time($value, string $default = 'g:i A'): string
{
    $stamp = $value instanceof DateTimeInterface ? $value->getTimestamp() : strtotime((string)$value);
    if ($stamp === false) return '';
    $formats = ['12' => 'g:i A', '24' => 'H:i'];
    $format = mh_guest_preferences_for_session()['time_format'] ?? '';
    return date($formats[$format] ?? $default, $stamp);
}

function mh_guest_language(): string
{
    return 'en';
}

function mh_guest_text(string $text): string
{
    return $text;
}

function mh_guest_currency_attributes(): string
{
    if (($_SESSION['role'] ?? '') !== 'customer' || empty($_SESSION['user_id'])) return '';
    $currency = mh_guest_preferences_for_session()['currency'] ?? '';
    if (!in_array($currency, ['MYR', 'USD', 'SGD', 'CNY', 'EUR', 'GBP'], true)) return '';
    return ' data-preferred-currency="' . $currency . '" data-currency-account="' . (int)$_SESSION['user_id'] . '"';
}
