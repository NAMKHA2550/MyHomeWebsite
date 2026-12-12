<?php
require_once __DIR__.'/owner_data.php';
function smart_ready(){global $conn; $r=$conn->query("SHOW TABLES LIKE 'owner_work_tasks'");return $r&&$r->num_rows>0;}
function smart_goals_ready(){global $conn; $r=$conn->query("SHOW TABLES LIKE 'owner_revenue_goals'");return $r&&$r->num_rows>0;}
function smart_sync_cleaning($ownerId){
 global $conn;
 if(!smart_ready())return;
 // Creates a single task for each confirmed/completed booking after checkout.
 // A UNIQUE index makes repeat page visits safe.
 $s=$conn->prepare("INSERT IGNORE INTO owner_work_tasks (owner_id,accommodation_id,booking_id,task_type,title,due_date) SELECT a.owner_id,a.accommodation_id,b.booking_id,'Cleaning',CONCAT('Clean after booking #',b.booking_id),b.check_out FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=? AND b.booking_status IN ('Confirmed','Completed') AND b.check_out<=CURDATE() AND b.check_out>=CURDATE()-INTERVAL 90 DAY");
 $s->bind_param('i',$ownerId);$s->execute();$s->close();
}
function smart_property_ids($ownerId){return array_map('intval',array_column(owner_rows('SELECT accommodation_id FROM accommodations WHERE owner_id=?','i',[$ownerId]),'accommodation_id'));}
