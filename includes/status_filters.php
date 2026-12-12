<?php

function mh_selected_status(array $options): string
{
    $status = $_GET['status'] ?? 'all';
    return is_string($status) && isset($options[$status]) ? $status : 'all';
}

function mh_status_filter_bar(array $options, string $selected, string $label, array $query = [], string $path = ''): void
{
    ?>
    <nav class="mh-status-filters" aria-label="<?= esc($label) ?>">
        <?php foreach ($options as $key => $text): ?>
            <a href="<?= esc($path . '?' . http_build_query(['status' => $key] + $query)) ?>"
                <?= $key === $selected ? 'aria-current="true"' : '' ?>><?= esc($text) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php
}
