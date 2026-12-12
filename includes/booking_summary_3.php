
<?php
/**
 * MyHome - Booking Summary and Analytics
 *
 * Features:
 * - Customer and owner booking reports
 * - Booking status statistics
 * - Payment reporting
 * - Weekly and monthly sales analytics
 * - Accommodation performance
 * - Guest statistics
 */

date_default_timezone_set('Asia/Kuala_Lumpur');


/**
 * Get the available columns from a database table.
 */
function mh_columns(mysqli $db, string $table): array
{
    if (!preg_match('/^[a-z_]+$/i', $table)) {
        return [];
    }

    try {
        $result = $db->query("SHOW COLUMNS FROM `$table`");

        return $result
            ? array_column(
                $result->fetch_all(MYSQLI_ASSOC),
                'Field'
            )
            : [];

    } catch (Throwable $e) {
        error_log('MyHome columns: ' . $e->getMessage());
        return [];
    }
}


/**
 * Find the first available column name.
 */
function mh_pick(array $columns, array $candidates): ?string
{
    foreach ($candidates as $candidate) {
        if (in_array($candidate, $columns, true)) {
            return $candidate;
        }
    }

    return null;
}


/**
 * Format a date for display.
 */
function mh_date($value): string
{
    if (!$value) {
        return '—';
    }

    $timestamp = strtotime((string) $value);

    return $timestamp !== false
        ? date('d M Y', $timestamp)
        : '—';
}


/**
 * Format an amount in Malaysian Ringgit.
 */
function mh_money($value): string
{
    return $value === null
        ? 'Not available'
        : 'RM ' . number_format((float) $value, 2);
}


/**
 * Generate customer or owner booking reports.
 *
 * Returns booking records, booking statistics,
 * payment information and analytics.
 */
function myhome_report(
    mysqli $db,
    array $u,
    string $role
): array {

    $out = [
        'available' => false,
        'reason' => 'Booking information is not connected yet.',

        'rows' => [],

        'total' => 0,
        'completed' => 0,
        'cancelled' => 0,
        'upcoming' => 0,
        'pending' => 0,

        'amount' => null,
        'paid_amount' => null,
        'paid_available' => false,

        'periods' => [
            'today' => 0,
            'week' => 0,
            'month' => 0,
            'year' => 0
        ],

        'top' => [],
        'status' => [],
        'monthly' => [],
        'guest_counts' => [],

        'feedback_available' => false,
        'note' => ''
    ];


    // --------------------------------------------------
    // 1. DETECT DATABASE COLUMNS
    // --------------------------------------------------

    $bc = mh_columns($db, 'bookings');
    $ac = mh_columns($db, 'accommodations');

    if (!$bc) {
        return $out;
    }

    $bid = mh_pick(
        $bc,
        ['booking_id', 'id']
    );

    $customer = mh_pick(
        $bc,
        ['customer_id', 'user_id']
    );

    $property = mh_pick(
        $bc,
        ['accommodation_id', 'property_id']
    );

    $start = mh_pick(
        $bc,
        [
            'check_in_date',
            'check_in',
            'checkin_date',
            'start_date'
        ]
    );

    $end = mh_pick(
        $bc,
        [
            'check_out_date',
            'check_out',
            'checkout_date',
            'end_date'
        ]
    );

    $status = mh_pick(
        $bc,
        ['booking_status', 'status']
    );

    $amount = mh_pick(
        $bc,
        [
            'total_amount',
            'total_price',
            'total_cost',
            'amount'
        ]
    );

    $guests = mh_pick(
        $bc,
        [
            'num_guests',
            'number_of_guests',
            'guest_count',
            'guests'
        ]
    );

    $created = mh_pick(
        $bc,
        [
            'created_at',
            'booking_date',
            'booked_at'
        ]
    );


    // Accommodation columns.

    $aid = mh_pick(
        $ac,
        ['accommodation_id', 'id']
    );

    $owner = mh_pick(
        $ac,
        ['owner_id', 'user_id']
    );

    $aname = mh_pick(
        $ac,
        [
            'accommodation_name',
            'property_name',
            'name',
            'title'
        ]
    );

    $location = mh_pick(
        $ac,
        [
            'address',
            'location',
            'city',
            'area'
        ]
    );

    $type = mh_pick(
        $ac,
        [
            'accommodation_type',
            'property_type',
            'type'
        ]
    );


    // --------------------------------------------------
    // 2. VALIDATE ROLE AND DATABASE RELATIONSHIPS
    // --------------------------------------------------

    if (
        !$customer ||
        (
            $role === 'owner' &&
            (!$property || !$aid || !$owner)
        )
    ) {
        return $out;
    }

    $join = '';

    if ($property && $aid) {
        $join = "
            LEFT JOIN accommodations a
                ON b.`$property` = a.`$aid`
        ";
    }

    if ($role === 'owner' && !$join) {
        return $out;
    }

    $userJoin = '';

    if ($role === 'owner') {
        $userJoin = "
            LEFT JOIN users c
                ON b.`$customer` = c.user_id
        ";
    }


    // --------------------------------------------------
    // 3. BUILD BOOKING QUERY
    // --------------------------------------------------

    $extra = [];

    $propertyFields = [
        'property_name' => $aname,
        'property_location' => $location,
        'property_type' => $type
    ];

    foreach ($propertyFields as $alias => $column) {
        if ($join && $column) {
            $extra[] = "a.`$column` AS `$alias`";
        }
    }

    if ($role === 'owner') {
        $extra[] = 'c.full_name AS customer_name';
    }

    
$where = $role === 'owner'
    ? "a.`$owner` = ?"
    : "b.`$customer` = ? AND b.customer_deleted_at IS NULL";


    $orderBy = $created
        ? "b.`$created`"
        : (
            $start
                ? "b.`$start`"
                : (
                    $bid
                        ? "b.`$bid`"
                        : '1'
                )
        );

    $sql = 'SELECT b.*';

    if (!empty($extra)) {
        $sql .= ', ' . implode(', ', $extra);
    }

    $sql .= "
        FROM bookings b
        $join
        $userJoin
        WHERE $where
        ORDER BY $orderBy DESC
        LIMIT 1000
    ";


    // --------------------------------------------------
    // 4. LOAD BOOKINGS
    // --------------------------------------------------

    try {
        $stmt = $db->prepare($sql);

        $userId = (int) $u['user_id'];

        $stmt->bind_param('i', $userId);
        $stmt->execute();

        $raw = $stmt
            ->get_result()
            ->fetch_all(MYSQLI_ASSOC);

        $stmt->close();

    } catch (Throwable $e) {
        error_log(
            'MyHome booking report: ' .
            $e->getMessage()
        );

        return $out;
    }

    $out['available'] = true;
    $out['reason'] = '';

    $out['total'] = count($raw);

    $out['amount'] = $amount ? 0 : null;


    // --------------------------------------------------
    // 5. LOAD CONFIRMED PAYMENT RECORDS
    // --------------------------------------------------

    $pc = mh_columns($db, 'payments');

    $payBook = mh_pick(
        $pc,
        ['booking_id']
    );

    $payStatus = mh_pick(
        $pc,
        ['payment_status', 'status']
    );

    $payAmount = mh_pick(
        $pc,
        [
            'amount',
            'total_amount',
            'payment_amount'
        ]
    );

    $payDate = mh_pick(
        $pc,
        [
            'paid_at',
            'payment_date',
            'created_at'
        ]
    );

    $paid = [];

    if (
        $bid &&
        $payBook &&
        $payStatus &&
        $payAmount
    ) {

        $ids = array_values(
            array_unique(
                array_map(
                    static fn($r) => (int) $r[$bid],
                    $raw
                )
            )
        );

        if (!empty($ids)) {

            $placeholders = implode(
                ',',
                array_fill(0, count($ids), '?')
            );

            try {
                $paymentSql = "
                    SELECT
                        `$payBook` AS booking_ref,
                        `$payAmount` AS payment_value,
                        `$payStatus` AS payment_state
                ";

                if ($payDate) {
                    $paymentSql .= ",
                        `$payDate` AS payment_time
                    ";
                }

                $paymentSql .= "
                    FROM payments
                    WHERE `$payBook` IN ($placeholders)
                ";

                $paymentStmt = $db->prepare($paymentSql);

                $types = str_repeat('i', count($ids));

                $paymentStmt->bind_param(
                    $types,
                    ...$ids
                );

                $paymentStmt->execute();

                $paymentRows = $paymentStmt
                    ->get_result()
                    ->fetch_all(MYSQLI_ASSOC);

                foreach ($paymentRows as $payment) {

                    $paymentState = strtolower(
                        (string) $payment['payment_state']
                    );

                    $successfulStates = [
                        'paid',
                        'completed',
                        'successful',
                        'success',
                        'succeeded'
                    ];

                    if (
                        !in_array(
                            $paymentState,
                            $successfulStates,
                            true
                        )
                    ) {
                        continue;
                    }

                    $bookingKey = (int) $payment['booking_ref'];

                    if (!isset($paid[$bookingKey])) {
                        $paid[$bookingKey] = [
                            'amount' => 0,
                            'date' => null
                        ];
                    }

                    $paid[$bookingKey]['amount'] +=
                        (float) $payment['payment_value'];

                    $paid[$bookingKey]['date'] =
                        $payment['payment_time'] ?? null;
                }

                $paymentStmt->close();

                $out['paid_available'] = true;

            } catch (Throwable $e) {
                error_log(
                    'MyHome payment report: ' .
                    $e->getMessage()
                );
            }
        }
    }

    if ($out['paid_available']) {
        $out['paid_amount'] = 0;
    }


    // --------------------------------------------------
    // 6. PREPARE REPORTING DATES
    // --------------------------------------------------

    $top = [];

    $now = time();

    $todayStart = strtotime('today');
    $weekStart = strtotime('monday this week');
    $monthStart = strtotime(date('Y-m-01'));
    $yearStart = strtotime(date('Y-01-01'));


    // --------------------------------------------------
    // 7. PROCESS BOOKINGS
    // --------------------------------------------------

    foreach ($raw as $r) {

        $st = strtolower(
            trim(
                (string) (
                    $status
                        ? ($r[$status] ?? '')
                        : ''
                )
            )
        );

        $cancel = in_array(
            $st,
            ['cancelled', 'canceled'],
            true
        );

        $done = in_array(
            $st,
            [
                'completed',
                'complete',
                'checked_out',
                'checked-out'
            ],
            true
        );


        // ----------------------------------------------
        // BOOKING STATUS COUNTS
        // ----------------------------------------------

        if ($cancel) {
            $out['cancelled']++;
        }

        if ($done) {
            $out['completed']++;
        }

        if ($st === 'pending') {
            $out['pending']++;
        }

        /*
         * UPCOMING:
         *
         * A Confirmed booking stays Upcoming
         * until 12:00 PM on its checkout date.
         *
         * This includes customers who are
         * already staying at the accommodation.
         */

        if ($st === 'confirmed') {

            if ($end && !empty($r[$end])) {

                $checkoutDate = date(
                    'Y-m-d',
                    strtotime((string) $r[$end])
                );

                $checkoutTimestamp = strtotime(
                    $checkoutDate . ' 12:00:00'
                );

                if (
                    $checkoutTimestamp !== false &&
                    $checkoutTimestamp > $now
                ) {
                    $out['upcoming']++;
                }

            } else {
                /*
                 * If a Confirmed booking has no
                 * checkout date, keep it Upcoming
                 * until its rental end date is known.
                 */
                $out['upcoming']++;
            }
        }


        // ----------------------------------------------
        // BOOKING VALUE
        // ----------------------------------------------

        $price = $amount
            ? (float) $r[$amount]
            : null;

        if (!$cancel && $price !== null) {
            $out['amount'] += $price;
        }


        // ----------------------------------------------
        // PAYMENT VALUE
        // ----------------------------------------------

        $payment = $bid
            ? ($paid[(int) $r[$bid]] ?? null)
            : null;

        $paidValue = $payment['amount'] ?? null;

        if (
            $out['paid_available'] &&
            $paidValue !== null
        ) {
            $out['paid_amount'] += $paidValue;
        }


        // ----------------------------------------------
        // SALES PERIOD ANALYTICS
        // ----------------------------------------------

        $when = $payment['date']
            ?? (
                $created
                    ? ($r[$created] ?? null)
                    : null
            );

        $timestamp = $when
            ? strtotime((string) $when)
            : false;

        if (
            $timestamp !== false &&
            $paidValue !== null
        ) {

            $periodThresholds = [
                'today' => $todayStart,
                'week' => $weekStart,
                'month' => $monthStart,
                'year' => $yearStart
            ];

            foreach (
                $periodThresholds as $period => $threshold
            ) {
                if (
                    $timestamp >= $threshold &&
                    $timestamp <= $now
                ) {
                    $out['periods'][$period] += $paidValue;
                }
            }

            $month = date('Y-m', $timestamp);

            $out['monthly'][$month] =
                ($out['monthly'][$month] ?? 0) +
                $paidValue;
        }


        // ----------------------------------------------
        // ACCOMMODATION PERFORMANCE
        // ----------------------------------------------

        $name = (string) (
            $r['property_name']
            ?? (
                'Accommodation #' .
                (
                    $property
                        ? ($r[$property] ?? '')
                        : '—'
                )
            )
        );

        $key = $property
            ? (string) ($r[$property] ?? $name)
            : $name;

        if (!$cancel) {

            if (!isset($top[$key])) {
                $top[$key] = [
                    'name' => $name,
                    'count' => 0,
                    'value' => 0
                ];
            }

            $top[$key]['count']++;

            $top[$key]['value'] += $price ?? 0;
        }


        // ----------------------------------------------
        // STATUS BREAKDOWN
        // ----------------------------------------------

        $statusKey = $st ?: 'unknown';

        $out['status'][$statusKey] =
            ($out['status'][$statusKey] ?? 0) + 1;


        // ----------------------------------------------
        // GUEST STATISTICS
        // ----------------------------------------------

        if (
            $guests &&
            isset($r[$guests]) &&
            is_numeric($r[$guests])
        ) {

            $guestCount = (int) $r[$guests];

            if ($guestCount === 1) {
                $guestLabel = 'Solo guest';

            } elseif ($guestCount === 2) {
                $guestLabel = 'Couple / two guests';

            } elseif ($guestCount <= 4) {
                $guestLabel = 'Small group (3–4)';

            } else {
                $guestLabel = 'Large group (5+)';
            }

            $out['guest_counts'][$guestLabel] =
                ($out['guest_counts'][$guestLabel] ?? 0) + 1;
        }


        // ----------------------------------------------
        // BOOKING HISTORY ROW
        // ----------------------------------------------

        $out['rows'][] = [
            'id' => $bid
                ? ($r[$bid] ?? '—')
                : '—',

            'name' => $name,

            'location' =>
                $r['property_location'] ?? '—',

            'type' =>
                $r['property_type'] ?? '—',

            'customer' =>
                $r['customer_name'] ?? '—',

            'checkin' => $start
                ? ($r[$start] ?? null)
                : null,

            'checkout' => $end
                ? ($r[$end] ?? null)
                : null,

            'guests' => $guests
                ? ($r[$guests] ?? null)
                : null,

            'status' => $st ?: 'Unknown',

            'amount' => $price,

            'paid' => $paidValue,

            'booked' => $created
                ? ($r[$created] ?? null)
                : null,

            'property_id' => $property
                ? ($r[$property] ?? null)
                : null
        ];
    }


    // --------------------------------------------------
    // 8. FINALIZE ACCOMMODATION RANKINGS
    // --------------------------------------------------

    uasort(
        $top,
        static fn($a, $b) =>
            $b['count'] <=> $a['count']
    );

    $out['top'] = array_slice(
        array_values($top),
        0,
        5
    );

    ksort($out['monthly']);


    // --------------------------------------------------
    // 9. PAYMENT REPORTING NOTE
    // --------------------------------------------------

    if ($out['paid_available']) {

        $out['note'] =
            'Paid totals are based on payment records ' .
            'marked successful. Check refunds separately.';

    } else {

        $out['note'] =
            'No compatible confirmed-payment records ' .
            'are available; booking values are not ' .
            'treated as paid income.';
    }


    // --------------------------------------------------
    // 10. RETURN REPORT DATA
    // --------------------------------------------------

    return $out;
}
