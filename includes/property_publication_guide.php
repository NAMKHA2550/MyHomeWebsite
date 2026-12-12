<aside class="mh-publication-guide" aria-labelledby="publication-guide-title">
    <div class="mh-publication-guide-copy">
        <h2 id="publication-guide-title">Publishing and verification</h2>
        <p>Choose <strong>Publish</strong> to send your listing for approval,
            or <strong>Save draft</strong> to keep working.</p>
    </div>
    <nav class="mh-publication-guide-links" aria-label="Verification links">
        <a href="<?= esc(myhome_url('owner/business.php')) ?>">Business Profile</a>
        <a href="<?= esc(myhome_url('owner/profile.php#identity-verification')) ?>">IC verification</a>
        <?php if ($editing): ?>
            <a href="<?= esc(myhome_url('owner/property_verification.php?id=' . $id)) ?>">Property Evidence</a>
        <?php endif; ?>
    </nav>
</aside>
