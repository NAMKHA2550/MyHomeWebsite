<?php

function render_receipt_business_contact(?string $name, ?string $phone): void
{
    $fallback = 'Accommodation owner';
    $name = trim($name ?? '');
    $phone = trim($phone ?? '');
    ?>
    <p class="receipt-business-contact"><span data-receipt-name data-fallback="<?= esc($fallback) ?>"><?= esc($name !== '' ? $name : $fallback) ?></span><span data-receipt-phone-block<?= $phone === '' ? ' hidden' : '' ?>> · <span data-receipt-phone><?= esc($phone) ?></span></span></p>
    <?php
}
