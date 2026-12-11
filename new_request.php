<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_login();
$me = current_user();
if (($me['role'] ?? '') !== 'client') { header('Location: admin.php'); exit; }

$gadgetTypes = [
 'Smartphone'=>['icon'=>'📱','image'=>'assets/gadgets/smart-phone.jpg','hint'=>'Phones & mobile devices'],
 'Laptop'=>['icon'=>'💻','image'=>'assets/gadgets/Laptop.jpg','hint'=>'Portable computers'],
 'Tablet'=>['icon'=>'📲','image'=>'assets/gadgets/Tablet.jpg','hint'=>'Touchscreen tablets'],
 'Desktop PC'=>['icon'=>'🖥️','image'=>'assets/gadgets/desktop-pc.jpg','hint'=>'Desktop computers'],
 'Smartwatch'=>['icon'=>'⌚','image'=>'assets/gadgets/smart-watch.jpg','hint'=>'Wearable devices'],
 'Other'=>['icon'=>'🔧','image'=>'','hint'=>'Other gadgets']
];
$categories=['Screen Damage','Battery Problem','Charging Problem','Software Problem','Water Damage','Hardware Problem','Network / Connectivity','Other'];
$error='';
$wantsJson=(($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='XMLHttpRequest'||str_contains($_SERVER['HTTP_ACCEPT']??'','application/json'));
if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $gadget=trim($_POST['gadget_type']??''); $brand=trim($_POST['brand']??''); $model=trim($_POST['model']??'');
  $category=trim($_POST['issue_category']??''); $issue=trim($_POST['issue']??''); $phone=trim($_POST['contact_number']??'');
  if(!isset($gadgetTypes[$gadget])) $error='Please select a valid gadget type.';
  elseif($brand===''||$model===''||$issue===''||!in_array($category,$categories,true)||$phone==='') $error='Please complete all required repair details.';
  elseif(!preg_match('/^[0-9+\-\s()]{7,25}$/',$phone)) $error='Enter a valid contact number.';
  elseif(mb_strlen($issue)>2000) $error='Issue description is too long.';
  $imagePath=null;
  if($error==='' && isset($_FILES['issue_image']) && $_FILES['issue_image']['error']!==UPLOAD_ERR_NO_FILE){
    $f=$_FILES['issue_image'];
    if($f['error']!==UPLOAD_ERR_OK) $error='The image upload failed.';
    elseif($f['size']>5*1024*1024) $error='The issue picture must be 5 MB or smaller.';
    else {
      $finfo=new finfo(FILEINFO_MIME_TYPE); $mime=$finfo->file($f['tmp_name']);
      $exts=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
      if(!isset($exts[$mime])) $error='Upload a JPG, PNG, or WEBP image.';
      else {
        $dir=__DIR__.'/uploads/issues';
        if(!is_dir($dir)) mkdir($dir,0755,true);
        $filename='issue_'.bin2hex(random_bytes(16)).'.'.$exts[$mime];
        if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$filename)) $error='Could not save the uploaded image.';
        else $imagePath='uploads/issues/'.$filename;
      }
    }
  }
  if($error===''){
    try{
      $s=$pdo->prepare("SELECT id FROM clients WHERE user_id=?"); $s->execute([$me['id']]); $client=$s->fetch();
      if(!$client){$s=$pdo->prepare("INSERT INTO clients(user_id) VALUES(?)");$s->execute([$me['id']]);$client=['id'=>(int)$pdo->lastInsertId()];}
      $s=$pdo->prepare("INSERT INTO repair_requests(client_id,gadget_type,brand,model,issue,issue_category,issue_image,contact_number,status,quotation_status) VALUES(?,?,?,?,?,?,?,?, 'pending','not_quoted')");
      $s->execute([(int)$client['id'],$gadget,$brand,$model,$issue,$category,$imagePath,$phone]);
      $id=(int)$pdo->lastInsertId();
      // Notify every active administrator about the new client request.
      $adminIds=$pdo->query("SELECT id FROM users WHERE role='admin' AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
      $notify=$pdo->prepare('INSERT INTO notifications(user_id,repair_request_id,title,message) VALUES(?,?,?,?)');
      foreach($adminIds as $adminId){
        $notify->execute([(int)$adminId,$id,'New repair request',''. $me['full_name'].' submitted a new '.$gadget.' repair request (#'.$id.').']);
      }
      log_activity('NEW_REQUEST','Created repair request #'.$id);
      if($wantsJson){header('Content-Type: application/json');echo json_encode(['success'=>true,'request'=>['id'=>$id,'gadgetType'=>$gadget,'brand'=>$brand,'model'=>$model,'issue'=>$issue,'status'=>'pending']]);exit;}
      header('Location: track.php?success=created');exit;
    }catch(Throwable $e){if($imagePath && is_file(__DIR__.'/'.$imagePath)) @unlink(__DIR__.'/'.$imagePath);$error='Could not save your request. Run database_upgrade.sql and try again.';}
  }
  if($wantsJson){header('Content-Type: application/json');http_response_code(422);echo json_encode(['success'=>false,'error'=>$error]);exit;}
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Request a Gadget Repair | Concep FixTrack</title><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="vision.css"></head>
<body data-live-page="request" data-live-role="client"><div class="app-shell"><?php include __DIR__.'/topnav.php';?><main class="main"><div class="content">
<div class="page-kicker"><span class="kicker-dot"></span> CLIENT WORKSPACE</div><div class="page-title-row"><div><h1>Request a Gadget Repair</h1><p class="muted title-subtitle">Describe the problem and our admin team will assess it and send you a quotation.</p></div></div>
<div class="req-layout request-page-grid"><section class="req-card" id="reqCard"><div id="formView"><div class="request-heading"><div class="request-icon-orb">✦</div><div><h2>What gadget needs help?</h2><p class="muted">Select your gadget and complete the repair details.</p></div></div>
<?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?>
<form id="requestForm" method="POST" enctype="multipart/form-data" action="new_request.php">
<input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="gadget_type" id="gadgetTypeInput" required>
<div class="gadget-grid image-gadget-grid" id="gadgetGrid"><?php foreach($gadgetTypes as $type=>$g):?><div class="gadget-pill image-gadget-card" data-value="<?=h($type)?>" tabindex="0" role="button"><div class="gadget-image-wrap"><?php if($g['image']):?><img src="<?=h($g['image'])?>" alt="<?=h($type)?>"><?php else:?><span><?=h($g['icon'])?></span><?php endif;?></div><div class="gadget-card-copy"><strong><?=h($type)?></strong><small><?=h($g['hint'])?></small></div></div><?php endforeach;?></div>
<div class="form-divider"><span>Repair details</span></div><div class="form-two-col"><label>Brand<input name="brand" maxlength="100" required placeholder="e.g. Samsung, Apple, ASUS"></label><label>Model<input name="model" maxlength="120" required placeholder="e.g. Galaxy S22"></label></div>
<label for="issue_category">Issue category</label><select id="issue_category" name="issue_category" required><option value="">Select the problem category</option><?php foreach($categories as $c):?><option><?=h($c)?></option><?php endforeach;?></select>
<label for="issue">Describe the issue</label><textarea id="issue" name="issue" rows="4" maxlength="2000" required placeholder="Explain what happened and what needs repair."></textarea>
<label for="issue_image">Issue picture <span class="muted">(Optional, maximum 5 MB)</span></label><input id="issue_image" name="issue_image" type="file" accept="image/jpeg,image/png,image/webp"><div id="imagePreview" style="margin-top:10px"></div>
<label for="contact_number">Contact number <span class="muted">(Required)</span></label><input id="contact_number" name="contact_number" type="tel" maxlength="25" required placeholder="e.g. 09XXXXXXXXX">
<p class="muted">After you accept the repair quotation, you can choose your house location and preferred service schedule.</p>
<div class="request-footer-note"><span>🔒</span><span>Your contact number is used by the service team to coordinate your repair.</span></div>
<button type="submit" class="primary submit-btn mt" id="submitBtn">Submit Repair Request →</button><a href="dashboard.php" class="button secondary mt">Cancel</a></form></div></section></div></div></main></div><div id="toastStack"></div>
<script>
const grid=document.getElementById('gadgetGrid'), hidden=document.getElementById('gadgetTypeInput');
grid.addEventListener('click',e=>{const card=e.target.closest('[data-value]');if(!card)return;grid.querySelectorAll('[data-value]').forEach(x=>x.classList.remove('selected'));card.classList.add('selected');hidden.value=card.dataset.value;});
grid.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){const card=e.target.closest('[data-value]');if(card){e.preventDefault();card.click();}}});
document.getElementById('issue_image').addEventListener('change',e=>{const f=e.target.files[0],p=document.getElementById('imagePreview');p.innerHTML='';if(f){if(f.size>5242880){alert('Maximum image size is 5 MB.');e.target.value='';return;}const img=document.createElement('img');img.src=URL.createObjectURL(f);img.style='max-width:220px;max-height:180px;border-radius:12px';p.append(img);}});
</script><script src="script.js"></script><script src="loading.js"></script></body></html>
