<?php
/** Shared, self-service help centre for both MyHome account roles. */
function mh_support_center(string $role): void {
    $owner = $role === 'owner';
    $topics = $owner ? [
        ['🏠','Manage accommodations','Add or edit your listing, photos, room details and facilities.','manage_accomodation.php','Open accommodations','Listings'],
        ['📅','Reservations & availability','Check new reservations and review your property calendar.','history.php','View reservations','Bookings'],
        ['🧹','Daily operations','See today’s guest arrivals and departures.','operations.php','Open daily operations','Operations'],
        ['💳','Payments & receipts','Review your booking-related invoices and payment records.','invoices.php','View receipts','Payments'],
        ['💬','Guest messages','Reply to guest questions through the MyHome message centre.','messages.php','Open messages','Messages'],
        ['🏷️','Promotions','Create a discount or manage seasonal campaign participation.','promotions.php','Open promotions','Offers'],
        ['📊','Sales analytics','Review revenue and bookings and set a monthly sales target.','report.php','Open sales dashboard','Analytics'],
        ['⭐','Reviews & ratings','Read guest feedback and reply to reviews.','reviews.php','Open reviews','Reviews'],
        ['🛡️','Profile & verification','Update your details or submit IC verification in My Profile.','profile.php','Manage profile','Account'],
    ] : [
        ['📅','Bookings','Check your dates and reservation status.','history.php','View my bookings','Bookings'],
        ['💳','Payments & refunds','Find receipts and check payment or deposit refund status.','payments.php','View payments','Payments'],
        ['🧭','Check-in & checkout','Check in on arrival and confirm checkout in My Bookings.','history.php','Manage my stay','Check-in'],
        ['🛡️','Account & verification','Update your account details or submit your IC for verification.','profile.php','Open my profile','Account'],
        ['🏷️','Promotions','Browse stays with an available discount.','../accommodation/stays.php?discount_now=1','See discounted stays','Offers'],
        ['⭐','Reviews & ratings','Find and manage reviews of completed stays.','reviews.php','Open my reviews','Reviews'],
    ];
    $faqs = $owner ? [
        ['How do I publish or update an accommodation?', 'Open My Accommodations. Choose the property to edit, update its details and photos, then save or publish your changes.', 'manage_accomodation.php','Manage accommodations'],
        ['Where can I see a new reservation?', 'Open Reservations to review its status and guest details. Use the Availability Calendar to check the dates.', 'history.php','Open reservations'],
        ['How do I prepare a room for the next guest?', 'Open Daily Operations to check today’s departures and the next arrivals.', 'operations.php','Open daily operations'],
        ['Where can I review payments?', 'Use Receipts & Invoices to review booking-related records. Payment status depends on the recorded payment.', 'invoices.php','View receipts'],
        ['How do I reply to a guest?', 'Open Messages, select the conversation and reply through MyHome instead of sharing a personal email.', 'messages.php','Open messages'],
        ['How do I verify my identity?', 'Open My Profile, scroll to IC Identity Verification, and follow the document submission instructions. Submission is not automatic approval.', 'profile.php','Open my profile'],
        ['How do I create a promotion?', 'Open Promotions, choose your accommodations and set the discount and date range. Review the offer before confirming.', 'promotions.php','Open promotions'],
        ['Where do I set a monthly sales target?', 'Open Sales Analytics Dashboard and expand Set monthly target. Enter the amount in MYR and save it.', 'report.php','Open sales dashboard'],
        ['How do I reply to a review?', 'Open Reviews & Ratings, find the review and write or edit your reply.', 'reviews.php','Open reviews'],
        ['How can I change notifications?', 'Open Settings and select the Notifications tab to update your available notification preferences.', 'settings.php','Open settings'],
    ] : [
        ['How do I know my booking is confirmed?', 'Complete payment and check for Confirmed in My Bookings. If payment is still pending, check Payments for the latest status.', 'history.php','View my bookings'],
        ['When will I get my security deposit back?', 'MyHome schedules eligible deposit refunds to the original payment account within 14 days after checkout or move-out confirmation, subject to deductions. Payments and refunds are simulated.', 'payments.php','View payments'],
        ['How do I check in and check out?', 'For nightly stays, open My Bookings to check in from 3:00 PM on your arrival date. Select Checkout by noon on your departure date.', 'history.php','Manage my stay'],
        ['How do I reset my password?', 'Enter your registered email on the password reset page. If your account is eligible, MyHome emails a six-digit code to verify your account before you set a new password.', '../auth/forgot_password.php','Reset my password'],
        ['How do I verify my identity?', 'Open My Profile and follow the document upload instructions in IC Identity Verification.', 'profile.php#identity-verification','Open identity verification'],
        ['How do I find a promotion?', 'Use the Discount now filter to find eligible stays. Review the offer for your dates before you book.', '../accommodation/stays.php?discount_now=1','See discounted stays'],
        ['How do I leave a review?', 'After checkout, open My Bookings and select Write a Review for an eligible stay.', 'history.php','View my bookings'],
        ['How do I ask about parking or arrival arrangements?', 'Choose Contact owner on the accommodation page or open an existing conversation in Messages. The owner can confirm parking, arrival arrangements and available facilities.', 'messages.php','Open messages'],
        ['How do I compare two saved stays?', 'Save properties to My Favourites, then open Compare Stays and select two properties.', 'compare.php','Compare stays'],
        ['How do I update notifications?', 'Open Settings and select Notifications to change your preferences.', 'settings.php','Open settings'],
    ];
    $steps = $owner ? [
        ['1','Set up your listing','Add your property information, photos, room options and facilities.','manage_accomodation.php','Manage accommodation'],
        ['2','Review new reservations','Check reservation requests and verify availability before preparing the stay.','history.php','View reservations'],
        ['3','Prepare for arrival','Use Daily Operations to review guest arrivals and departures.','operations.php','Open operations'],
        ['4','Follow up with guests','Respond to messages and review payment or receipt records as needed.','messages.php','Open messages'],
    ] : [
        ['1','Find a stay','Search by destination, travel dates and guest count.','../accommodation/stays.php','Browse stays'],
        ['2','Check your reservation','Review your property, dates and booking status.','history.php','My bookings'],
        ['3','Review your payment','Check payment status and find your receipt.','payments.php','Payments'],
        ['4','Plan your arrival','Review your upcoming trip, then check in through My Bookings on arrival.','planner.php','My Stay Journey'],
    ];
    $helpSuggestions = array_merge(
        array_map(static fn(array $topic) => ['name' => $topic[1], 'details' => $topic[2]], $topics),
        array_map(static fn(array $faq) => ['name' => $faq[0], 'details' => 'Frequently asked question'], $faqs)
    );
    ?>
    <link rel="stylesheet" href="../css/owner-search.css?v=20261210f">
    <style>
      .mh-help .mh-help-topic-search { position: relative; margin-bottom: 12px; }
      @media (max-width: 650px) {
        .mh-help .mh-help-topic-search .owner-search-field { position: static; }
        .mh-help .mh-help-topic-search .owner-search-suggestions { inset-inline: 16px; }
      }
      .mh-help .mh-help-hero {
        grid-template-columns: minmax(0, 1fr);
        margin-bottom: 20px;
        padding: clamp(18px, 3vw, 28px);
      }
      .mh-help .mh-help-topics { margin-bottom: 20px; }
      .mh-help .mh-help-topic { min-height: 0; padding: 18px; }
      .mh-help .mh-help-footer { flex-wrap: wrap; gap: 12px; }
      .mh-help .mh-help-actions { display: flex; flex-wrap: wrap; gap: 8px; }
      .mh-help .mh-help-actions a {
        padding: 10px 14px;
        border: 1px solid #29394f;
        border-radius: 10px;
        background: #29394f;
        color: #fff !important;
        font-weight: 700;
        text-decoration: none;
      }
      .mh-help .mh-help-actions a:first-child {
        background: #fff;
        color: #29394f !important;
      }
      .mh-help .mh-help-actions a:hover { text-decoration: underline; }
      .mh-help [hidden] { display: none !important; }
      #mh-help-results { scroll-margin-top: 96px; }
      .mh-owner-help #mh-help-result-count {
        width: fit-content;
        padding: 10px 14px;
        border-radius: 12px;
        background: #f5f9fd;
        color: #29394f;
      }
      .mh-owner-help #mh-help-topics-heading h2 {
        margin: 0;
        color: #fff;
        text-shadow: 0 1px 4px #29394f;
      }
    </style>
    <section class="mh-help<?= $owner ? ' mh-owner-help' : ' mh-guest-help' ?>" id="mh-help-centre">
      <div class="mh-help-hero">
        <div class="mh-help-hero-main">
          <h2>How can we help you today?</h2>
          <p>Find a quick answer, follow a simple guide, or jump straight to the right page.</p>
          <form class="owner-search-bar owner-record-search mh-help-topic-search" role="search" aria-label="Search help topics">
            <div class="owner-search-field">
              <label for="mh-help-search">Search help topics</label>
              <div class="owner-suggestion-controls">
                <input id="mh-help-search" type="search" placeholder="<?= $owner ? 'e.g. reservations, payments, or verification' : 'e.g. bookings, refunds, or verification' ?>" autocomplete="off"
                    data-name-suggestions="mh-help-suggestions" data-name-index="mh-help-index" data-name-show-all="Show all help topics">
                <button type="button" class="mh-name-search-toggle" aria-label="Show help topic suggestions" hidden></button>
              </div>
              <ul class="owner-search-suggestions" id="mh-help-suggestions" role="listbox" aria-label="Matching help topics" hidden></ul>
            </div>
            <button type="submit" class="owner-search-submit">Search</button>
          </form>
          <script type="application/json" id="mh-help-index"><?= json_encode($helpSuggestions,
              JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
          <script src="../js/accommodation-name-search.js?v=20261210e" defer></script>
          <div class="mh-help-chips" aria-label="Common searches"><span>Popular:</span><button type="button" data-help-query="booking">Bookings</button><button type="button" data-help-query="payment">Payments</button><button type="button" data-help-query="verification">Verification</button></div>
        </div>
      </div>
      <div id="mh-help-results">
        <p id="mh-help-result-count" role="status" hidden></p>
      </div>
      <div class="mh-help-section-heading" id="mh-help-topics-heading"><div><h2>Help topics</h2></div></div>
      <div class="mh-help-topics" id="mh-help-topics">
        <?php foreach($topics as $topic): ?>
        <a class="mh-help-topic" href="<?=htmlspecialchars($topic[3],ENT_QUOTES,'UTF-8')?>" data-help-text="<?=htmlspecialchars(strtolower(implode(' ',$topic)),ENT_QUOTES,'UTF-8')?>"><span class="mh-help-topic-icon" aria-hidden="true"><?=$topic[0]?></span><?php if ($owner): ?><span class="mh-help-topic-category"><?=htmlspecialchars($topic[5])?></span><?php endif; ?><h3><?=htmlspecialchars($topic[1])?></h3><p><?=htmlspecialchars($topic[2])?></p><span class="mh-help-topic-link"><?=htmlspecialchars($topic[4])?> →</span></a>
        <?php endforeach; ?>
      </div>
      <div class="mh-help-columns">
        <section class="mh-help-panel" id="mh-help-faq"><div class="mh-help-panel-title"><h2>Frequently asked questions</h2><p>Open a question to see the steps and a direct shortcut.</p></div>
          <div class="mh-help-faq-list">
          <?php foreach($faqs as $faq): ?>
          <details class="mh-help-faq" data-help-text="<?=htmlspecialchars(strtolower(implode(' ',$faq)),ENT_QUOTES,'UTF-8')?>"><summary><?=htmlspecialchars($faq[0])?><span aria-hidden="true">⌄</span></summary><div class="mh-help-faq-answer"><p><?=htmlspecialchars($faq[1])?></p><a href="<?=htmlspecialchars($faq[2],ENT_QUOTES,'UTF-8')?>"><?=htmlspecialchars($faq[3])?> →</a></div></details>
          <?php endforeach; ?>
          </div>
        </section>
        <section class="mh-help-panel mh-help-steps" id="mh-help-steps"><div class="mh-help-panel-title"><h2><?= $owner?'Your daily owner workflow':'Your booking journey' ?></h2><p>Follow these steps in order, or jump to any task.</p></div>
          <ol><?php foreach($steps as $step): ?><li><span class="mh-help-step-num"><?=htmlspecialchars($step[0])?></span><div><h3><?=htmlspecialchars($step[1])?></h3><p><?=htmlspecialchars($step[2])?></p><a href="<?=htmlspecialchars($step[3],ENT_QUOTES,'UTF-8')?>"><?=htmlspecialchars($step[4])?> →</a></div></li><?php endforeach; ?></ol>
        </section>
      </div>
      <?php if ($owner): ?>
      <div class="mh-help-footer">
        <div><strong>Need to reach a guest?</strong><p>Use Messages to discuss arrival, departure or booking details.</p></div>
        <a href="messages.php">Open messages →</a>
      </div>
      <?php else: ?>
      <div class="mh-help-footer">
        <div><strong>Still need help?</strong><p>Ask the owner about your stay, or send a support request to MyHome.</p></div>
        <div class="mh-help-actions">
          <a href="messages.php">Message owner</a>
          <a href="../customer_support.php">Guest Support</a>
        </div>
      </div>
      <?php endif; ?>
    </section>
    <script>
      (() => {
        const root = document.getElementById('mh-help-centre');
        const input = root.querySelector('#mh-help-search');
        const topics = root.querySelector('#mh-help-topics');
        const topicsHeading = root.querySelector('#mh-help-topics-heading');
        const faqPanel = root.querySelector('#mh-help-faq');
        const guide = root.querySelector('#mh-help-steps');
        const results = root.querySelector('#mh-help-results');
        const status = root.querySelector('#mh-help-result-count');

        function filterEntries(section, words) {
          let matches = 0;
          section.querySelectorAll('[data-help-text]').forEach(entry => {
            entry.hidden = !words.every(word => entry.dataset.helpText.includes(word));
            if (!entry.hidden) matches++;
          });
          return matches;
        }

        function filter() {
          const query = input.value.trim().toLowerCase();
          const words = query.match(/[a-z0-9]+/g) || [];
          const topicCount = filterEntries(topics, words);
          const faqCount = filterEntries(faqPanel, words);
          topics.hidden = topicsHeading.hidden = topicCount === 0;
          faqPanel.hidden = faqCount === 0;
          guide.hidden = words.length > 0;
          guide.parentElement.hidden = guide.hidden && faqPanel.hidden;
          status.hidden = words.length === 0;
          const count = topicCount + faqCount;
          status.textContent = count === 0
            ? 'No matching results. Try another keyword or clear your search.'
            : count === 1 ? '1 result' : count + ' results';
        }

        function submitSearch() {
          filter();
          if (!status.hidden) results.scrollIntoView({block: 'start'});
        }

        input.addEventListener('input', filter);
        input.form.addEventListener('submit', event => {
          event.preventDefault();
          submitSearch();
        });
        root.querySelectorAll('[data-help-query]').forEach(button => {
          button.addEventListener('click', () => {
            input.value = button.dataset.helpQuery;
            submitSearch();
          });
        });
      })();
    </script>
    <?php
}
