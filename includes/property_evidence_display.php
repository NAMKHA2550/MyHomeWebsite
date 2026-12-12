<?php

function mh_evidence_statuses(): array
{
    return [
        'approved' => 'Approved',
        'pending' => 'Pending approval',
        'address_changed' => 'Needs attention',
        'rejected' => 'Rejected',
        'not_submitted' => 'Not submitted',
    ];
}

function mh_evidence_status(array $property): string
{
    $status = $property['review_status'] ?? null;
    if ($status === 'approved' && $property['submitted_address'] !== $property['address']) {
        return 'address_changed';
    }
    return $status ?? 'not_submitted';
}

function mh_evidence_badge(string $status): void
{
    $statuses = mh_evidence_statuses();
    ?>
    <span class="mh-evidence-badge" data-evidence-status="<?= esc($status) ?>"><?= esc($statuses[$status]) ?></span>
    <?php
}
