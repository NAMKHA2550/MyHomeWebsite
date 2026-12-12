<?php
function heart_icon() {
    return '<svg class="heart-svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false"><path d="M20.8 4.6c-2.1-2.1-5.5-2.1-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6L12 21l8.8-8.8a5.4 5.4 0 0 0 0-7.6Z"/></svg>';
}
function tour_icon() {
 return '<svg class="tour-svg" viewBox="0 0 120 84" aria-hidden="true" focusable="false"><text x="62" y="43" text-anchor="middle" fill="currentColor" font-size="36" font-weight="800" font-family="Arial,sans-serif">360°</text><path d="M23 28C-17 52 15 72 67 72M96 29c36 21 20 37-17 42" fill="none" stroke="currentColor" stroke-width="6"/><path d="m61 59 17 13-17 12Z" fill="currentColor"/></svg>';
}

function people_icon(){return '<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="10" r="3"/><path d="M7 21h10a1 1 0 0 0 1-1v-1a6 6 0 0 0-12 0v1a1 1 0 0 0 1 1ZM6.5 5a3 3 0 1 0-1 6M17.5 5a3 3 0 1 1 1 6M5 13a5 5 0 0 0-4 5h2M19 13a5 5 0 0 1 4 5h-2"/></svg>';}
function bed_icon(){return '<svg class="ui-icon bed-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 4h16a1 1 0 0 1 1 1v5h-2V8H5v2H3V5a1 1 0 0 1 1-1ZM3 11h18l2 4v6h-2v-2H3v2H1v-6ZM6 6h5v3H6Zm7 0h5v3h-5Z"/></svg>';}
function ui_icon($name){
 if($name==='people')return people_icon();if($name==='bed')return bed_icon();
 $paths=[
 'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
 'home'=>'<path d="m3 10 9-7 9 7v11H3ZM9 21v-8h6v8"/>',
 'location'=>'<path d="M19 10c0 5-7 12-7 12S5 15 5 10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2"/>',
 'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 2v6M17 2v6M3 10h18"/>',
 'view'=>'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
 'edit'=>'<path d="m4 16-1 5 5-1L21 7l-4-4ZM14 6l4 4"/>',
 'delete'=>'<path d="M3 6h18M8 6V3h8v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>',
 'reviews'=>'<path d="m12 2 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1Z"/>',
 'settings'=>'<circle cx="12" cy="12" r="3"/><path d="m9 3-1 3-3 1-2 3 2 2-1 4 3 2 3-1 3 3 3-1 1-4 3-2-1-4-3-1-1-3Z"/>',
 'report'=>'<path d="M4 3v18h17M8 17v-5M13 17V7M18 17V4"/>',
 'identity'=>'<rect x="2" y="4" width="20" height="16" rx="2"/><circle cx="8" cy="10" r="2"/><path d="M5 16a3 3 0 0 1 6 0M14 9h5M14 13h5"/>'];
 return '<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??$paths['home']).'</svg>';
}

function facility_icon($name){
 $files=['washing_machine'=> 'washing-machine', 'dryer'=> 'wind', 'workspace'=> 'laptop', 'balcony'=> 'fence', 'garden'=> 'trees', 'bbq_area'=> 'flame', 'family_friendly'=> 'users', 'baby_cot'=> 'baby', 'extra_bed'=> 'bed-single', 'self_checkin'=> 'door-open', 'security_cameras'=> 'cctv', 'ev_charging'=> 'plug-zap', 'airport_transfer'=> 'plane', 'luggage_storage'=> 'luggage', 'water_heater'=> 'shower-head', 'iron'=> 'shirt'];
 if (isset($files[$name])) {
     $file = __DIR__ . '/../vendor/facility-icons/' . $files[$name] . '.svg';
     if (is_readable($file)) {
         $svg = @file_get_contents($file);
         if ($svg !== false) {
             $icon = preg_replace('/<svg\s+class="/', '<svg aria-hidden="true" class="facility-icon ', $svg, 1, $replacements);
             if ($icon !== null && $replacements === 1) {
                 return $icon;
             }
         }
     }
 }

 $paths=[
 'wifi'=>'<path d="M2 8a16 16 0 0 1 20 0M5 12a11 11 0 0 1 14 0M8.5 15.5a5.5 5.5 0 0 1 7 0"/><circle cx="12" cy="19" r="1"/>',
 'breakfast'=>'<path d="M4 9h12v7a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4ZM16 10h2a3 3 0 0 1 0 6h-2M7 3v3M11 2v4M3 22h16"/>',
 'cancellation'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 2v6M17 2v6M3 10h18m-13 5 3 3 5-5"/>',
 'parking'=>'<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M9 18V6h4a4 4 0 0 1 0 8H9"/>',
 'air_conditioning'=>'<path d="M12 2v20M3.3 7l17.4 10M3.3 17 20.7 7M8 4l4 4 4-4M8 20l4-4 4 4"/>',
 'private_bathroom'=>'<path d="M3 13h18v4a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3ZM5 13V5a3 3 0 0 1 6 0M7 20v2M17 20v2"/>',
 'front_desk'=>'<circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/>',
 'key_card'=>'<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
 'pool'=>'<circle cx="16" cy="4" r="2" fill="currentColor" stroke="none"/><path d="m4 4 5 2 4 5 5-3M9 6l-4 6M2 16q3-3 6 0t6 0 6 0M2 21q3-3 6 0t6 0 6 0"/>',
 'gym'=>'<path d="M3 8v8M6 5v14M18 5v14M21 8v8M6 12h12"/>',
 'kitchen'=>'<path d="M4 2v7a3 3 0 0 0 6 0V2M7 2v20M19 2c-4 3-4 8 0 10v10M19 2v10"/>',
 'non_smoking'=>'<path d="M3 3l18 18M2 16h14v4H2M20 16v4M17 16v2M15 3c-3 3 4 4 1 7M19 2c-3 4 4 4 1 10"/>',
 'accessible'=>'<circle cx="12" cy="3" r="2" fill="currentColor"/><path d="M11 7v7h7l3 7M11 10h7M8 10a6 6 0 1 0 7 9"/>',
 'pets'=>'<ellipse cx="12" cy="17" rx="6" ry="4" fill="currentColor"/><ellipse cx="4" cy="10" rx="2" ry="3" fill="currentColor"/><ellipse cx="9" cy="5" rx="2" ry="3" fill="currentColor"/><ellipse cx="15" cy="5" rx="2" ry="3" fill="currentColor"/><ellipse cx="20" cy="10" rx="2" ry="3" fill="currentColor"/>',
 'restaurant'=>'<path d="M3 18h18M5 15a7 7 0 0 1 14 0ZM12 8V5M10 5h4M2 21h20"/>',
 'spa'=>'<path d="M4 12h16v9H4ZM7 15v3M12 15v3M17 15v3M7 2c-3 3 3 4 0 7M12 2c-3 3 3 4 0 7M17 2c-3 3 3 4 0 7"/>',
 'fridge'=>'<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M5 10h14M8 5v2M8 14v4"/>',
 'lift'=>'<rect x="3" y="2" width="18" height="20" rx="2"/><path d="m7 8 3-3 3 3m-3-3v8m4 3 3 3 3-3m-3 3v-8"/>'];
 return '<svg class="facility-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??$paths['private_bathroom']).'</svg>';
}
function add_icon(){return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M7 12h10M12 7v10"/></svg>';}

// Unique owner-navigation icons; kept separate from existing site-wide icons.
function owner_nav_icon($name){
 $paths=['dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>','accommodation'=>'<path d="M3 21V8l9-5 9 5v13M3 11h18M8 21v-6h8v6M7 8h.01M17 8h.01"/>','reservation'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 3v4M16 3v4M4 9h16m-12 5 2 2 5-5"/>','availability'=>'<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M7 2v4m10-4v4M3 9h18M7 13h3v3H7zM14 13h3v3h-3z"/>','operations'=>'<path d="M4 5h2l2 2 4-4M4 13h2l2 2 4-4M14 6h7M14 14h7M4 21h17"/>','growth'=>'<path d="M3 20h18M5 17l5-5 4 3 6-9M16 6h4v4"/>','summary'=>'<path d="M4 3h12l4 4v14H4zM16 3v5h4M8 12h8M8 16h8"/>','review'=>'<path d="M4 4h16v13H9l-5 4zM12 7l1.4 2.8 3.1.5-2.3 2.2.5 3.1-2.7-1.5-2.7 1.5.5-3.1-2.3-2.2 3.1-.5z"/>','invoice'=>'<path d="M5 3h14v18l-3-2-4 2-4-2-3 2zM8 8h8M8 12h8M8 16h4"/>','messages'=>'<path d="M3 4h18v13H8l-5 4zM7 9h10M7 13h7"/>','notification'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>','profile'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>','business'=>'<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V4h8v3M3 13h18M10 13v2h4v-2"/>','settings-unique'=>'<circle cx="12" cy="12" r="3"/><path d="m9 3-1 3-3 1-2 3 2 2-1 4 3 2 3-1 3 3 3-1 1-4 3-2-1-4-3-1-1-3Z"/>','about'=>'<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>'];
 return '<svg class="ui-icon owner-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??$paths["dashboard"]).'</svg>';
}
