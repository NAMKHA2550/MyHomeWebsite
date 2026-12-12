<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__.'/includes/auth.php';
function support_escape($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$mountainBackground='assets/approved-kinabalu-summit.png';
$reply='Thank you for your report, to solve this problem we need 14 working days';
$categories=['Booking','Payment or refund','Accommodation','Account','Technical issue','Other'];
$uid=(int)($_SESSION['user_id']??0);
$user=null; $error=''; $report=null; $history=[];
if ($uid && ($_SESSION['role']??'')==='customer') {
 $q=$conn->prepare("SELECT full_name,email FROM users WHERE user_id=? AND role='customer'");
 $q->bind_param('i',$uid); $q->execute(); $user=$q->get_result()->fetch_assoc(); $q->close();
}
$_SESSION['support_csrf'] ??= bin2hex(random_bytes(32));
$name=$email=$category=$subject=$description='';
if ($user && ($_GET['topic'] ?? '') === 'account-deletion') {
 $category='Account';
 $subject='Request account deletion';
}
$supportReady=false;
if ($user) {
 try {
  $table=$conn->query("SHOW TABLES LIKE 'customer_support_reports'");
  if (!$table->num_rows) {
   $conn->query("CREATE TABLE IF NOT EXISTS customer_support_reports (
    report_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    reporter_name VARCHAR(150) NOT NULL,
    reporter_email VARCHAR(254) NOT NULL,
    category VARCHAR(40) NOT NULL,
    subject VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    automatic_reply TEXT NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'Submitted',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY customer_reports (customer_id, report_id)
   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  }
  $supportReady=true;
 } catch (Throwable $e) {
  error_log('Guest Support setup: '.$e->getMessage());
  $error='Support is temporarily unavailable.';
 }
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
 $name=trim((string)($_POST['name']??'')); $email=trim((string)($_POST['email']??''));
 $category=trim((string)($_POST['category']??'')); $subject=trim((string)($_POST['subject']??'')); $description=trim((string)($_POST['description']??''));
 if (!$user || !hash_equals($_SESSION['support_csrf'],(string)($_POST['csrf']??''))) $error='Please sign in and refresh this page.';
 elseif (!$supportReady) $error='Support is temporarily unavailable.';
 elseif ($name===''||mb_strlen($name)>150||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($category,$categories,true)||$subject===''||mb_strlen($subject)>150||$description===''||mb_strlen($description)>3000) $error='Please complete all fields within the stated limits.';
 else {
  try {
   $conn->begin_transaction();
   $q=$conn->prepare('INSERT INTO customer_support_reports(customer_id,reporter_name,reporter_email,category,subject,description,automatic_reply) VALUES(?,?,?,?,?,?,?)');
   $q->bind_param('issssss',$uid,$name,$email,$category,$subject,$description,$reply); $q->execute(); $id=$conn->insert_id; $q->close();
   $title='MyHome Guest Support · Report #'.$id.' received'; $link='../customer_support.php?report='.$id;
   $q=$conn->prepare("INSERT INTO customer_notifications(customer_id,event_type,event_id,title,link,created_at,is_read) VALUES(?,'support',?,?,?,NOW(),0)");
   $q->bind_param('iiss',$uid,$id,$title,$link); $q->execute(); $q->close(); $conn->commit();
   header('Location: customer_support.php?report='.$id); exit;
  } catch(Throwable $e){$conn->rollback(); error_log($e->getMessage()); $error='Unable to submit your report. Please try again.';}
 }
}
if ($user && $supportReady) {
 try {
  $q=$conn->prepare('SELECT * FROM customer_support_reports WHERE customer_id=? ORDER BY report_id DESC'); $q->bind_param('i',$uid); $q->execute(); $history=$q->get_result()->fetch_all(MYSQLI_ASSOC); $q->close();
  foreach($history as $r) if ((int)$r['report_id']===(int)($_GET['report']??0)) $report=$r;
 } catch(Throwable $e){error_log($e->getMessage()); $error='Support is temporarily unavailable. Please check the database setup.';}
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Guest Support | MyHome</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box}html{scroll-behavior:smooth;scroll-padding-top:110px}body{margin:0;min-height:100vh;color:#25364c;font:14px/1.65 Inter,Arial,sans-serif;background:#91a9c0 linear-gradient(145deg,#536e8c,#c3d5e5) fixed}body::before{content:"";position:fixed;inset:0;z-index:-1;background:linear-gradient(#172c4433,#172c4422),url('<?= support_escape($mountainBackground) ?>') center/cover no-repeat}a{color:inherit;text-decoration:none}header{position:sticky;top:12px;z-index:10;margin:16px auto;max-width:94%;border:1px solid #ffffff55;border-radius:24px;background:rgba(20,34,53,.82);backdrop-filter:blur(18px);color:white}.nav{padding:14px 4%;display:flex;align-items:center;justify-content:space-between;gap:12px}.brand{display:flex;align-items:center;gap:8px;font:700 22px Fraunces,Georgia,serif}.brand svg{width:32px;height:32px}.back{border:1px solid #ffffff66;border-radius:30px;padding:7px 18px;font-size:13px;background:#ffffff18}.back:hover{background:#ffffff35}main{max-width:1250px;margin:22px auto;padding:24px;background:rgba(220,235,247,.34);backdrop-filter:blur(18px);border:1px solid #ffffff88;border-radius:28px;width:92%}.hero {
    padding: 4px 6px 18px;
    text-align: left;
    color: #fff;
    text-shadow: 0 1px 3px #25364c, 0 1px 7px #25364c;
}
.hero small{font-size:11px;letter-spacing:1.4px;text-transform:uppercase}.hero h1{font:600 26px/1.2 Fraunces,Georgia,serif;margin:6px 0}.hero p{margin:0}.layout{display:grid;grid-template-columns:265px minmax(0,1fr);gap:20px;align-items:start}.toc,.content{border:1px solid #ffffff80;border-radius:20px;padding:22px}.toc{background:rgba(30,48,70,.78);color:white;position:sticky;top:105px;max-height:calc(100vh - 125px);overflow:auto}.toc h2{font-size:15px;margin:0 0 10px}.toc a{display:flex;gap:9px;padding:6px 9px;border-radius:9px;font-size:12px;line-height:1.45}.toc a:hover,.toc a:focus-visible,.toc a.active{background:#ffffff30}.toc span{color:#d5e1ed;font-variant-numeric:tabular-nums}.content{background:rgba(250,253,255,.92);padding:26px 32px}.intro{color:#536477;margin:0 0 8px}.term{padding:18px 0;border-bottom:1px solid #25364c22;scroll-margin-top:8px}.term:last-of-type{border-bottom:0}.term h2{font:600 18px/1.35 Fraunces,Georgia,serif;margin:0 0 8px}.term h2 span{font:600 12px Inter,Arial,sans-serif;color:#65758a;margin-right:10px}.term p{margin:0;color:#354458}.times{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:14px}.times div{background:#dce7f0aa;border:1px solid #25364c15;border-radius:14px;padding:12px}.times small{display:block;color:#536477}.times strong{font-size:19px}.foot{text-align:center;color:#25364c;font-size:12px;padding:20px 0 0}.top{display:inline-block;margin-top:16px;font-size:13px;font-weight:600}a:focus-visible{outline:2px solid #ec6940;outline-offset:3px}@media(max-width:760px){main{padding:14px;margin:18px auto}.layout{grid-template-columns:1fr}.toc{position:static;max-height:none}.toc,.content{padding:18px}.nav{padding:12px 16px}.hero h1{font-size:24px}}@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
</style>
<style>
main{max-width:900px}.support{background:rgba(250,253,255,.68);border:1px solid #ffffff99;border-radius:22px;padding:26px;backdrop-filter:blur(12px)}.fields{display:grid;grid-template-columns:1fr 1fr;gap:16px}.field{display:flex;flex-direction:column;gap:6px;margin-bottom:16px}label{font-weight:600}input,select,textarea{font:inherit;color:#25364c;background:#ffffff99;border:1px solid #25364c33;border-radius:12px;padding:11px;width:100%}textarea{resize:vertical;min-height:125px}button,.action{display:inline-block;background:#192c42;color:white;border:0;border-radius:30px;padding:11px 24px;font:600 14px Inter,Arial;cursor:pointer}.secondary{background:#ffffff66;color:#192c42;border:1px solid #25364c44}.actions{display:flex;gap:10px;flex-wrap:wrap}.reply{background:#dce7f0aa;border-radius:16px;padding:18px;margin:18px 0}.reply p{margin:8px 0}.error{color:#8b2020}.history{margin-top:20px}.history a{display:block;padding:12px 0;border-bottom:1px solid #25364c22}.history small{display:block}h2{font:600 22px Fraunces,Georgia,serif}.status{font-size:12px;background:#ffffff99;padding:5px 10px;border-radius:20px}@media(max-width:600px){.fields{grid-template-columns:1fr;gap:0}.support{padding:18px}}
</style></head><body><header><div class="nav"><a class="brand" href="index.php"><svg viewBox="0 0 120 120" aria-hidden="true"><path d="M16 106 L16 24 L43 51 L77 17 L104 44 M104 24 L104 106" fill="none" stroke="currentColor" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/><circle cx="60" cy="100" r="8" fill="#ec6940"/></svg>MyHome</a><a class="back" href="index.php">&larr; Back to Home</a></div></header>
<main><section class="hero"><small>MyHome · Guest assistance</small><h1>Guest Support</h1><p>How can we help you? Tell us about your issue.</p></section>
<section class="support">
<?php if($error):?><p class="error" role="alert"><?=support_escape($error)?></p><?php endif;?>
<?php if(!$user):?><h2>Sign in to submit a report</h2><p>Please sign in with your guest account to contact MyHome Guest Support.</p><a class="action" href="auth/login.php">Sign in</a>
<?php elseif($report):?><h2>✓ Report submitted successfully</h2><p>Report reference: MH-<?=sprintf('%06d',$report['report_id'])?> <span class="status"><?=support_escape($report['status'])?></span></p><strong><?=support_escape($report['subject'])?></strong><p><?=nl2br(support_escape($report['description']))?></p><div class="reply"><strong>MyHome Guest Support</strong><p><?=support_escape($report['automatic_reply'])?></p><small>Automatic reply · <?=support_escape($report['created_at'])?></small></div><div class="actions"><a class="action" href="index.php">Back to Home</a><a class="action secondary" href="customer_support.php">Submit another report</a></div>
<?php else:?><h2>Submit a report</h2><form method="post" action="customer_support.php"><input type="hidden" name="csrf" value="<?=support_escape($_SESSION['support_csrf'])?>"><div class="fields"><div class="field"><label for="name">Full name</label><input id="name" name="name" required maxlength="150" autocomplete="off" placeholder="Enter your full name" value="<?=support_escape($name)?>"></div><div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" required maxlength="254" autocomplete="off" placeholder="Enter your email address" value="<?=support_escape($email)?>"></div></div><div class="field"><label for="category">Report category</label><select id="category" name="category" required><option value="">Select a category</option><?php foreach($categories as $c):?><option <?= $category===$c?'selected':'' ?>><?=support_escape($c)?></option><?php endforeach;?></select></div><div class="field"><label for="subject">Subject</label><input id="subject" name="subject" maxlength="150" required value="<?=support_escape($subject)?>" placeholder="Briefly describe your issue"></div><div class="field"><label for="description">Describe your issue</label><textarea id="description" name="description" maxlength="3000" required placeholder="Tell us what happened. Do not include passwords or card details."><?=support_escape($description)?></textarea></div><button type="submit">Submit report →</button></form><?php endif;?>
</section><?php if($history):?><section class="support history"><h2>My reports</h2><?php foreach($history as $r):?><a href="customer_support.php?report=<?=(int)$r['report_id']?>"><strong><?=support_escape($r['subject'])?></strong><small>MH-<?=sprintf('%06d',$r['report_id'])?> · <?=support_escape($r['status'])?> · <?=support_escape($r['created_at'])?></small></a><?php endforeach;?></section><?php endif;?><footer class="foot">&copy; <?=date('Y')?> MyHome Sabah. Find your place. Feel at home.</footer></main></body></html>