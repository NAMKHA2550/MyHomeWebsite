    $chargeableHours = $lateSeconds > 0 ? (int) ceil($lateSeconds / 3600) : 0;
    $penalty = $chargeableHours * 100;

    return [
        'scheduled_checkout' => $deadline->format('Y-m-d H:i:s'),
        'actual_checkout' => $actual->format('Y-m-d H:i:s'),
        'chargeable_hours' => $chargeableHours,
        'penalty_amount' => (float) $penalty,
    ];
}

/**
 * Deduct verified penalty from the deposit.
 * Any amount above the deposit is returned as outstanding, not silently charged.
 */
function myhomeCalculateDepositRefund(float $deposit, float $penalty): array
{
    $deposit = max(0, $deposit);
    $penalty = max(0, $penalty);

    return [
        'security_deposit' => round($deposit, 2),
        'penalty_amount' => round($penalty, 2),
        'deduction_from_deposit' => round(min($deposit, $penalty), 2),
        'refund_amount' => round(max(0, $deposit - $penalty), 2),
        'outstanding_penalty' => round(max(0, $penalty - $deposit), 2),
    ];
}

/**
 * Returns notification events that are due.
 * Call from a scheduled task regularly. Save each event_key per booking
 * in the database so the same notification is not sent repeatedly.
 */
function myhomeGetCheckoutNotifications(
    string $checkoutDate,
    DateTimeInterface $now
): array {
    $timezone = new DateTimeZone('Asia/Kuala_Lumpur');
    $checkout = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i:s',
        $checkoutDate . ' 12:00:00',
        $timezone
    );

    if (!$checkout) {
        throw new InvalidArgumentException('Invalid checkout date. Use YYYY-MM-DD.');
    }

    $current = DateTimeImmutable::createFromInterface($now)->setTimezone($timezone);

    $reminders = [
        'one_day_before' => [
            'time' => $checkout->modify('-1 day'),
            'audience' => 'customer',
            'message' => 'Reminder: Your accommodation checkout is scheduled for tomorrow at 12:00 PM.',
        ],
        'two_hours_before' => [
            'time' => $checkout->modify('-2 hours'),
            'audience' => 'customer',
            'message' => 'Reminder: Your checkout is scheduled in 2 hours, at 12:00 PM.',
        ],
        'thirty_minutes_before' => [
            'time' => $checkout->modify('-30 minutes'),
            'audience' => 'customer',
            'message' => 'Reminder: Your checkout time is approaching. Please complete checkout by 12:00 PM.',
        ],
        'owner_follow_up_2pm' => [
            'time' => $checkout->setTime(14, 0, 0),
            'audience' => 'owner',
            'message' => 'The guest has not completed checkout. Please contact the guest to confirm whether they have left.',
        ],
        'customer_escalation_3pm' => [
            'time' => $checkout->setTime(15, 0, 0),
            'audience' => 'customer',
            'message' => 'Your checkout is significantly overdue. The hotel may take further action. Please contact the owner immediately.',
        ],
    ];

    $events = [];
    foreach ($reminders as $key => $reminder) {
        if ($current >= $reminder['time']) {
            $events[] = [
                'event_key' => $key,
                'audience' => $reminder['audience'],
                'scheduled_at' => $reminder['time']->format('Y-m-d H:i:s'),
                'message' => $reminder['message'],
            ];
        }
    }

    return $events;
}

/*
Example:

$deposit = myhomeCalculateSecurityDeposit(320); // RM300

$actualCheckout = new DateTimeImmutable(
    '2026-11-20 13:45:00',
    new DateTimeZone('Asia/Kuala_Lumpur')
);

$penalty = myhomeCalculateLatePenalty('2026-11-20', $actualCheckout);
$refund = myhomeCalculateDepositRefund($deposit, $penalty['penalty_amount']);

print_r($penalty);
print_r($refund);
*/
