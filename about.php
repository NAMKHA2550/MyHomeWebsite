<?php
if(session_status()!==PHP_SESSION_ACTIVE) session_start();
require_once __DIR__.'/includes/accommodation_helpers.php';
$types=['Hotel'=>['Hotels','Comfortable rooms for holidays and business trips.'],'Homestay'=>['Homestays','Enjoy a welcoming space with a local touch.'],'Apartment'=>['Apartments','More space and flexibility for your stay.']];
$photos=[];
try { foreach($types as $type=>$info){$q=$conn->prepare("SELECT i.image_path FROM accommodations a JOIN accommodation_images i ON i.accommodation_id=a.accommodation_id WHERE a.status='Available' AND a.accommodation_type=? AND i.image_path<>'' ORDER BY i.is_cover DESC,i.image_id DESC LIMIT 1");$q->bind_param('s',$type);$q->execute();$photos[$type]=$q->get_result()->fetch_assoc()['image_path']??'';$q->close();}}catch(Throwable $e){error_log('About photos: '.$e->getMessage());}
require_once __DIR__ . '/includes/site_url.php';
$aboutWorkspaceRole = $aboutWorkspaceRole ?? null;
?>
<?php if ($aboutWorkspaceRole !== null): ?>
    <?php begin_page('About Us', $aboutWorkspaceRole, $u, true); ?>
    <link rel="stylesheet" href="<?= esc(myhome_url('css/about-myhome.css?v=20261206b')) ?>">
<?php else: ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>About MyHome</title>
    <link rel="stylesheet" href="<?= esc(myhome_url('css/myhome-ai-features.css')) ?>">
    <link rel="stylesheet" href="<?= esc(myhome_url('css/home-assistant-dock.css')) ?>">
    <link rel="stylesheet" href="<?= esc(myhome_url('css/about-myhome.css?v=20261206b')) ?>">
</head>
<body class="about-public">
<header class="about-nav"><a class="about-logo" href="<?= esc(myhome_url('index.php')) ?>"><img src="<?= esc(myhome_url('assets/images/myhome-mark.svg')) ?>" alt="">MyHome</a><nav><a href="<?= esc(myhome_url('index.php')) ?>">Home</a><a href="<?= esc(myhome_url('accommodation/stays.php')) ?>">Stays</a><a href="<?= esc(myhome_url('index.php#explore')) ?>">Explore Sabah</a><a href="<?= esc(myhome_url('terms.php')) ?>">Terms</a></nav></header>
<main>
<?php endif; ?>
<article class="about-wrap"><section class="about-panel about-hero"><p class="about-kicker">WELCOME TO MYHOME</p><h1>Find your place. Feel at home.</h1><p>Discover a better way to stay in Sabah.</p></section>
<section class="about-panel"><h2>Our Story</h2><p>MyHome is a web-based accommodation booking platform designed to connect guests with property owners across Sabah, Malaysia. Whether you are planning a short holiday, a business trip or a long-term stay, MyHome helps you find a place that suits your needs, preferences and budget.</p></section>
<div class="about-grid"><section class="about-panel"><h2>Our Mission</h2><p>Make accommodation booking simple, convenient and accessible.</p></section><section class="about-panel"><h2>Our Vision</h2><p>Connect guests with suitable stays across Sabah through technology.</p></section></div>
<section class="about-panel"><h2>Find a stay that suits you</h2><div class="about-grid about-three"><?php foreach($types as $type=>$info): ?><a class="about-type" href="<?= esc(myhome_url('accommodation/stays.php?types%5B%5D=' . rawurlencode($type))) ?>"><img src="<?= esc(myhome_url(($photos[$type] ?? '') ?: 'assets/images/stay-1.jpg')) ?>" alt="" loading="lazy" onerror="this.onerror=null;this.src='<?= esc(myhome_url('assets/mount-kinabalu.png')) ?>'"><div><h3><?=esc($info[0])?> →</h3><p><?=esc($info[1])?></p></div></a><?php endforeach; ?></div></section>
<section class="about-panel"><h2>Why choose MyHome?</h2><div class="about-grid about-feature-grid"> <?php $aboutIcons=['<path d="M8 3H5a2 2 0 0 0-2 2v3m13-5h3a2 2 0 0 1 2 2v3M3 16v3a2 2 0 0 0 2 2h3m13-5v3a2 2 0 0 1-2 2h-3"/>','<rect x="4" y="7" width="16" height="13" rx="4"/><path d="M12 3v4M9 12v2m6-2v2M2 12v4m20-4v4"/>','<path d="M3 3h9l9 9-9 9-9-9z"/><circle cx="8" cy="8" r="1"/>','<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-13 4h2m4 0h2m-8 3h2"/>','<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>','<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 22l8.8-8.6a5.5 5.5 0 0 0 0-7.8z"/>']; $aboutIconIndex=0; ?><?php foreach(['360° Virtual Tours'=>'Explore your accommodation before booking.','Smart Travel Assistant'=>'Plan your trip with Hom.','Exclusive Discounts'=>'Discover available offers.','Flexible Rentals'=>'Choose nightly or monthly stays where available.','Guest Reviews'=>'Make informed booking decisions.','Save Your Favourites'=>'Keep your favourite stays in one place.'] as $title=>$desc):?><div class="about-feature"><svg class="about-feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $aboutIcons[$aboutIconIndex++] ?></svg><h3><?=esc($title)?></h3><p><?=esc($desc)?></p></div><?php endforeach;?></div></section>
<section class="about-panel about-hom"><svg class="about-hom-mark" viewBox="0 0 100 110" role="img" aria-label="Hom illustration"><defs><linearGradient id="aboutHomGradient" x2=".7" y2="1"><stop stop-color="#f7e3ff"/><stop offset=".5" stop-color="#dbf2fa"/><stop offset="1" stop-color="#85e4dc"/></linearGradient></defs><ellipse cx="50" cy="57" rx="35" ry="44" fill="url(#aboutHomGradient)"/><path d="M13 52 C5 -3 95 -3 87 52" stroke="#a59bdf" stroke-width="8" fill="none"/><ellipse cx="12" cy="57" rx="10" ry="19" fill="#b8a8ef"/><ellipse cx="88" cy="57" rx="10" ry="19" fill="#b8a8ef"/><rect x="38" y="48" width="6" height="14" rx="3" fill="#4388ae"/><rect x="56" y="48" width="6" height="14" rx="3" fill="#4388ae"/></svg><div class="about-hom-copy"><h2>Say hello to Hom!</h2><p>Your personal travel assistant. Discover places, plan your itinerary and find accommodation based on your preferences.</p><p id="about-hom-help" hidden>Use the Hom character at the bottom right to start chatting.</p></div><button class="about-btn" id="about-open-hom" type="button">Chat with Hom →</button></section>
<section class="about-panel about-end"><h2>Your next stay starts here.</h2><p>Explore Sabah. Make yourself at MyHome.</p><a class="about-btn" href="<?= esc(myhome_url('accommodation/stays.php')) ?>">Explore stays →</a></section><footer class="about-foot">© 2026 MyHome Sabah. All rights reserved.</footer></article>
<script>document.getElementById('about-open-hom').addEventListener('click',()=>{const candidates=[...document.querySelectorAll('button,[role="button"]')].filter(el=>el.id!=='about-open-hom'&&el.getClientRects().length);const trigger=candidates.find(el=>/\b(open|chat|launch|toggle)\b.*\b(hom|assistant)\b|\b(hom|assistant)\b.*\b(open|chat|launch|toggle)\b/i.test([el.getAttribute('aria-label'),el.title,el.id,el.className].join(' ').replace(/[-_]/g,' ')));if(trigger){if(trigger.getAttribute('aria-expanded')!=='true')trigger.click();}else{document.getElementById('about-hom-help').hidden=false;}});</script>
<?php if ($aboutWorkspaceRole !== null): ?>
    <?php end_page(); ?>
<?php else: ?>
</main>
<?php $mhAssistantRoot = ''; include __DIR__ . '/includes/myhome_assistant.php'; ?>
<script src="<?= esc(myhome_url('js/home-assistant-dock.js')) ?>"></script>
</body>
</html>
<?php endif; ?>
