<?php
require_once __DIR__.'/auth.php';
function owner_rows($sql,$types='',$params=[]) { global $conn; $stmt=$conn->prepare($sql); if($types) $stmt->bind_param($types,...$params); $stmt->execute(); $rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();return $rows; }
function owner_one($sql,$types='',$params=[]) {return owner_rows($sql,$types,$params)[0]??[];}
function owner_money($value){return 'RM '.number_format((float)$value,2);}
function owner_status($value) {
    $status = esc(strtolower(trim((string)$value)));
    return '<span class="owner-status owner-record-status" data-status="'.$status.'">'.esc($value).'</span>';
}
