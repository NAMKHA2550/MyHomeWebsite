<?php

function mh_password_visibility_assets(string $root = '../'): void
{
    $root = htmlspecialchars($root, ENT_QUOTES, 'UTF-8');
    echo '<link rel="stylesheet" href="' . $root . 'css/password-visibility.css?v=20261209b">';
    echo '<script src="' . $root . 'js/password-visibility.js?v=20261209" defer></script>';
}

function mh_password_toggle(string $id, string $name): void
{
    $id = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
    $name = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    ?>
    <button class="mh-password-toggle" type="button" aria-controls="<?= $id ?>"
        aria-label="Show <?= $name ?>" data-field-name="<?= $name ?>" hidden>
        <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor"
            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12Z"/>
            <circle cx="12" cy="12" r="2.8"/>
            <path class="mh-password-slash" d="m3 3 18 18"/>
        </svg>
    </button>
    <?php
}
