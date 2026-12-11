<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php'; require_login();
$me=current_user();$isAdmin=($me['role']??'')==='admin';$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT)?:0;
$s=$pdo->prepare("SELECT r.*,c.user_id AS client_user_id,u.full_name AS client_name,u.username FROM repair_requests r JOIN clients c ON c.id=r.client_id JOIN users u ON u.id=c.user_id WHERE r.id=?");$s->execute([$id]);$r=$s->fetch();
if(!$r){http_response_code(404);exit('Repair request not found.');}
if(!$isAdmin && (int)$r['client_user_id']!==(int)$me['id']){http_response_code(403);exit('Access denied.');}
$admins=$pdo->query("SELECT id FROM users WHERE role='admin' AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
function notify_user(PDO $pdo,int $uid,int $rid,string $title,string $message):void{$s=$pdo->prepare("INSERT INTO notifications(user_id,repair_request_id,title,message) VALUES(?,?,?,?)");$s->execute([$uid,$rid,$title,$message]);}
$error='';$success='';$bookingLockName=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$action=$_POST['action']??'';
 try{
  if($isAdmin && in_array($action,['send_quote','update_status'],true)){
   // Serialize quotation/status changes and reject every admin mutation after client rejection.
   $lock=$pdo->prepare("SELECT quotation_status FROM repair_requests WHERE id=? FOR UPDATE");
   $pdo->beginTransaction(); $lock->execute([$id]); $locked=$lock->fetch();
   if(!$locked) throw new RuntimeException('Repair request not found.');
   if($locked['quotation_status']==='rejected') throw new RuntimeException('This quotation was permanently rejected. The request is locked and can only be viewed.');
   if($action==='send_quote'){
   $price=filter_var($_POST['estimated_price']??'',FILTER_VALIDATE_FLOAT);$assessment=trim($_POST['assessment']??'');$duration=trim($_POST['estimated_duration']??'');
   if($price===false||$price<0||$assessment===''||$duration==='')throw new RuntimeException('Enter a valid price, assessment, and estimated duration.');
   $u=$pdo->prepare("UPDATE repair_requests SET estimated_price=?,assessment=?,estimated_duration=?,quotation_status='waiting_client',status='pending',updated_at=CURRENT_TIMESTAMP WHERE id=?");$u->execute([$price,$assessment,$duration,$id]);
   notify_user($pdo,(int)$r['client_user_id'],$id,'Repair quotation ready','Admin sent a repair quotation for request #'.$id.'. Review and approve or reject it.');
   log_activity('QUOTE_SENT','Sent quotation for repair request #'.$id);$success='Quotation sent to the client.';
   $pdo->commit();
  }elseif($action==='update_status'){
   $allowed=['accepted','rejected','in_progress','completed','on_hold'];$st=$_POST['status']??'';if(!in_array($st,$allowed,true))throw new RuntimeException('Choose a valid repair status.');
   $u=$pdo->prepare("UPDATE repair_requests SET status=?,schedule_status=CASE WHEN ?='completed' AND schedule_status='confirmed' THEN 'completed' WHEN ?='rejected' AND schedule_status='confirmed' THEN 'cancelled' ELSE schedule_status END,updated_at=CURRENT_TIMESTAMP WHERE id=?");$u->execute([$st,$st,$st,$id]);
   notify_user($pdo,(int)$r['client_user_id'],$id,'Repair status updated','Your repair request status is now '.ucwords(str_replace('_',' ',$st)).'.');
   log_activity('STATUS_UPDATE','Changed request #'.$id.' to '.$st);$success='Repair status updated.';
   $pdo->commit();
  }
   }elseif($isAdmin && in_array($action,['confirm_schedule','reject_schedule','reschedule'],true)){
    $pdo->beginTransaction();
    $lockRequest=$pdo->prepare("SELECT service_date,service_time,schedule_status,quotation_status FROM repair_requests WHERE id=? FOR UPDATE");
    $lockRequest->execute([$id]);$current=$lockRequest->fetch();
    if(!$current)throw new RuntimeException('Repair request not found.');
    if($current['quotation_status']==='rejected')throw new RuntimeException('This quotation was permanently rejected. The request is locked.');
    if(empty($current['service_date'])||empty($current['service_time']))throw new RuntimeException('The client has not submitted an appointment schedule yet.');
    if($action==='reject_schedule'){
     $u=$pdo->prepare("UPDATE repair_requests SET schedule_status='cancelled',updated_at=CURRENT_TIMESTAMP WHERE id=?");$u->execute([$id]);
     notify_user($pdo,(int)$r['client_user_id'],$id,'Appointment not confirmed','The Admin could not accept your requested appointment. Please submit another preferred date and time.');
     log_activity('SCHEDULE_REJECTED','Rejected appointment schedule for request #'.$id);$success='Appointment request rejected. Its time slot is now available.';
    }else{
     $date=$action==='reschedule'?trim($_POST['service_date']??''):(string)$current['service_date'];
     // Confirmation reuses the client's saved schedule. TIME columns may include seconds,
     // so normalize the stored value instead of asking the admin to enter another time.
     $time=$action==='reschedule'?trim($_POST['service_time']??''):substr((string)$current['service_time'],0,5);
     $dt=DateTime::createFromFormat('!Y-m-d H:i',$date.' '.$time,new DateTimeZone('Asia/Manila'));
     if(!$dt||$dt->format('Y-m-d H:i')!==$date.' '.$time)throw new RuntimeException('Enter a valid appointment date and time.');
     if($dt->getTimestamp()<=time())throw new RuntimeException('Choose a future appointment date and time.');
     $bookingLockName='cft_booking_'.substr(hash('sha256',$date.' '.$time),0,48);
     $getLock=$pdo->prepare('SELECT GET_LOCK(?,10)');$getLock->execute([$bookingLockName]);
     if((int)$getLock->fetchColumn()!==1)throw new RuntimeException('The booking calendar is busy. Please try again.');
      $check=$pdo->prepare("SELECT COUNT(*) FROM repair_requests WHERE service_date=? AND TIME_FORMAT(service_time,'%H:%i')=? AND schedule_status='confirmed' AND id<>?");
      $check->execute([$date,$time,$id]);
      if((int)$check->fetchColumn()>0)throw new RuntimeException('That exact date and time is already booked. Please choose another time.');
      if($action==='reschedule'){
       $u=$pdo->prepare("UPDATE repair_requests SET service_date=?,service_time=?,schedule_status='confirmed',updated_at=CURRENT_TIMESTAMP WHERE id=?");$u->execute([$date,$time,$id]);
       notify_user($pdo,(int)$r['client_user_id'],$id,'Appointment rescheduled','Your appointment has been rescheduled to '.date('M d, Y',strtotime($date)).' at '.date('g:i A',strtotime($time)).'.');
       log_activity('SCHEDULE_RESCHEDULED','Rescheduled request #'.$id.' to '.$date.' '.$time);$success='Appointment rescheduled successfully.';
      }else{
       $u=$pdo->prepare("UPDATE repair_requests SET schedule_status='confirmed',status=CASE WHEN status='pending' THEN 'accepted' ELSE status END,updated_at=CURRENT_TIMESTAMP WHERE id=?");$u->execute([$id]);
       notify_user($pdo,(int)$r['client_user_id'],$id,'Appointment confirmed','Your appointment is confirmed for '.date('M d, Y',strtotime($date)).' at '.date('g:i A',strtotime($time)).'.');
       log_activity('SCHEDULE_CONFIRMED','Confirmed appointment for request #'.$id);$success='Appointment confirmed successfully. The client\'s requested date and time were accepted, and the repair request has proceeded.';
      }
    }
    $pdo->commit();
    if($bookingLockName!==null){$release=$pdo->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$bookingLockName]);$bookingLockName=null;}
  }elseif(!$isAdmin && in_array($action,['approve_quote','reject_quote'],true)){
   if(($r['quotation_status']??'')!=='waiting_client')throw new RuntimeException('There is no quotation waiting for your approval.');
   $decision=$action==='approve_quote'?'approved':'rejected';
   $u=$pdo->prepare("UPDATE repair_requests SET quotation_status=?,status=IF(?='rejected','rejected',status),updated_at=CURRENT_TIMESTAMP WHERE id=? AND quotation_status='waiting_client'");$u->execute([$decision,$decision,$id]);
   if(!$u->rowCount())throw new RuntimeException('This quotation has already been answered.');
   foreach($admins as $aid)notify_user($pdo,(int)$aid,$id,'Client '.$decision,'Client '.$r['client_name'].' '.$decision.' the quotation for request #'.$id.'.');
   log_activity('QUOTE_'.$decision,'Client '.$decision.' quotation for request #'.$id);$success=$decision==='approved'?'Quotation approved. You can now schedule the house-to-house service.':'Quotation rejected. The admin has been notified.';
  }elseif(!$isAdmin && $action==='schedule'){
    if(($r['quotation_status']??'')!=='approved')throw new RuntimeException('Approve the quotation before scheduling.');
    $date=trim($_POST['service_date']??'');$time=trim($_POST['service_time']??'');$address=trim($_POST['service_address']??'');$lat=filter_var($_POST['latitude']??'',FILTER_VALIDATE_FLOAT);$lng=filter_var($_POST['longitude']??'',FILTER_VALIDATE_FLOAT);
    $dt=DateTime::createFromFormat('!Y-m-d H:i',$date.' '.$time,new DateTimeZone('Asia/Manila'));
    if(!$dt||$dt->format('Y-m-d H:i')!==$date.' '.$time||$address===''||$lat===false||$lng===false||$lat < 10.374||$lat > 10.395||$lng < 124.985||$lng > 125.010)throw new RuntimeException('Enter a valid date, time, address, and pin a location inside Lapurisima, Concepcion, Sogod.');
    if($dt->getTimestamp()<=time())throw new RuntimeException('Choose a future service date and time.');
    $booked=$pdo->prepare("SELECT COUNT(*) FROM repair_requests WHERE service_date=? AND service_time=? AND schedule_status='confirmed' AND id<>?");
    $booked->execute([$date,$time,$id]);
    if((int)$booked->fetchColumn()>0)throw new RuntimeException('That exact date and time is already booked. Please choose another time.');
    $note=trim($_POST['schedule_notes']??'');
    $u=$pdo->prepare("UPDATE repair_requests SET service_date=?,service_time=?,service_address=?,latitude=?,longitude=?,schedule_notes=?,schedule_status='requested',updated_at=CURRENT_TIMESTAMP WHERE id=?");
    $u->execute([$date,$time,$address,$lat,$lng,$note,$id]);
    foreach($admins as $aid)notify_user($pdo,(int)$aid,$id,'House-to-house service requested','Client '.$r['client_name'].' requested '.date('M d, Y',strtotime($date)).' at '.date('g:i A',strtotime($time)).' for request #'.$id.'.');
    log_activity('SERVICE_SCHEDULED','Client requested house-to-house schedule for #'.$id);$success='Your preferred service schedule has been sent to the admin for confirmation.';
  }else throw new RuntimeException('Invalid action.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof RuntimeException?$e->getMessage():'Could not save the update. Check that database_upgrade.sql has been imported.';}
 $s=$pdo->prepare("SELECT r.*,c.user_id AS client_user_id,u.full_name AS client_name,u.username FROM repair_requests r JOIN clients c ON c.id=r.client_id JOIN users u ON u.id=c.user_id WHERE r.id=?");$s->execute([$id]);$r=$s->fetch();
}
function sl(string $v):string{return ucwords(str_replace('_',' ',$v));}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Repair Details | Concep FixTrack</title><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="vision.css"><link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"></head>
<body><div class="app-shell"><?php include __DIR__.'/topnav.php';?><main class="main"><div class="content">
<div class="page-title-row"><div><div class="page-kicker"><span class="kicker-dot"></span> REPAIR REQUEST #<?=str_pad((string)$id,3,'0',STR_PAD_LEFT)?></div><h1>Repair Details</h1><p class="muted title-subtitle"><?=h($r['client_name'])?> · <?=h($r['gadget_type'].' / '.$r['brand'].' '.$r['model'])?></p></div><a class="button secondary" href="<?=$isAdmin?'admin.php':'track.php'?>">← Back</a></div>
<?php if($error):?><div class="alert error"><?=h($error)?></div><?php endif;?><?php if($success):?><div class="alert success"><?=h($success)?></div><?php endif;?>
<div class="req-layout" style="grid-template-columns:minmax(0,1fr);"><section class="req-card">
<h2>Reported issue</h2><p><strong>Category:</strong> <?=h($r['issue_category']??'—')?></p><p><strong>Description:</strong><br><?=nl2br(h($r['issue']))?></p>
<?php if(!empty($r['issue_image'])):?><p><strong>Uploaded picture:</strong></p><a href="<?=h($r['issue_image'])?>" target="_blank" rel="noopener"><img src="<?=h($r['issue_image'])?>" alt="Client issue photo" style="max-width:100%;max-height:340px;border-radius:14px"></a><?php endif;?>
<p><strong>Contact number:</strong> <?=h($r['contact_number']??'Not provided')?></p><p><strong>Repair status:</strong> <span class="badge <?=h($r['status'])?>"><?=h(sl($r['status']))?></span></p>
<hr><h2>Repair quotation</h2>
<?php if($isAdmin):?>
<?php if(($r['quotation_status']??'')==='rejected'):?>
<div class="alert error quotation-locked"><strong>QUOTATION REJECTED</strong><br>This quotation was permanently rejected by the client. This request is locked. You can view its details, but cannot change its status, edit the quotation, or send another quotation.</div>
<?php else:?>
<p><strong>Quotation status:</strong> <?=h(sl($r['quotation_status']??'not_quoted'))?></p>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="send_quote">
<label>Estimated repair price (PHP)</label><input type="number" name="estimated_price" min="0" step="0.01" value="<?=h($r['estimated_price']??'')?>" required>
<label>Repair assessment and proposed work</label><textarea name="assessment" rows="4" required><?=h($r['assessment']??'')?></textarea>
<label>Estimated repair duration</label><input name="estimated_duration" value="<?=h($r['estimated_duration']??'')?>" placeholder="e.g. 2–3 hours or 2 working days" required>
<button class="primary mt" type="submit">Send quotation to client</button></form>
<form method="post" class="mt"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="update_status"><label>Repair progress status</label><select name="status"><?php foreach(['accepted','in_progress','on_hold','completed','rejected'] as $v):?><option value="<?=h($v)?>" <?=$r['status']===$v?'selected':''?>><?=h(sl($v))?></option><?php endforeach;?></select><button class="button secondary mt" type="submit">Update repair status</button></form>
<?php endif;?>
<?php if(($r['quotation_status']??'')!=='rejected' && !empty($r['service_date'])):?>
<hr><h2>Appointment booking management</h2>
<p><strong>Requested appointment:</strong> <?=h(date('M d, Y',strtotime($r['service_date'])))?> at <?=h(date('g:i A',strtotime($r['service_time'])))?></p>
<p><strong>Booking status:</strong> <span class="badge <?=h($r['schedule_status'])?>"><?=h(sl($r['schedule_status']))?></span></p>
<?php if($r['schedule_status']==='requested'):?>
<div style="display:flex;gap:10px;flex-wrap:wrap">
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="confirm_schedule"><button class="primary" type="submit">Confirm appointment</button></form>
<form method="post" onsubmit="return confirm('Reject this appointment request?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="reject_schedule"><button class="button secondary" type="submit">Reject appointment</button></form>
</div><?php endif;?>
<?php if(in_array($r['schedule_status'],['requested','confirmed'],true)):?>
<form method="post" class="mt"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="reschedule">
<label>Reschedule date</label><input type="date" name="service_date" min="<?=date('Y-m-d')?>" value="<?=h($r['service_date'])?>" required>
<label>Reschedule time (any valid time)</label><input type="time" name="service_time" step="60" value="<?=h(substr((string)$r['service_time'],0,5))?>" required>
<button class="button secondary mt" type="submit">Save new appointment schedule</button></form><?php endif;?>
<?php endif;?>
<?php else:?>
<p><strong>Quotation status:</strong> <?=h(sl($r['quotation_status']??'not_quoted'))?></p>
<?php if(($r['quotation_status']??'')==='waiting_client'):?><div class="alert success"><strong>Estimated price: ₱<?=number_format((float)$r['estimated_price'],2)?></strong><br><?=nl2br(h($r['assessment']??''))?><br><strong>Estimated duration:</strong> <?=h($r['estimated_duration']??'—')?></div>
<div style="display:flex;gap:10px;flex-wrap:wrap"><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="approve_quote"><button class="primary" type="submit">Approve quotation</button></form><form method="post" onsubmit="return confirm('Reject this repair quotation?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="reject_quote"><button class="button secondary" type="submit">Reject quotation</button></form></div>
<?php elseif(($r['quotation_status']??'')==='approved'):?><div class="alert success"><strong>Approved quotation: ₱<?=number_format((float)$r['estimated_price'],2)?></strong><br><?=nl2br(h($r['assessment']??''))?><br>Estimated duration: <?=h($r['estimated_duration']??'—')?></div>
<h2>House-to-house service scheduling</h2>
<?php if(!empty($r['service_date'])):?><div class="alert <?=($r['schedule_status']==='confirmed'?'success':'')?>">Your requested schedule: <?=h(date('M d, Y',strtotime($r['service_date'])))?> at <?=h(date('g:i A',strtotime($r['service_time'])))?><br>Schedule status: <?=h(sl($r['schedule_status']))?><?php if($r['schedule_status']==='confirmed'):?><br>Your appointment is confirmed.<?php elseif($r['schedule_status']==='requested'):?><br>Waiting for Admin confirmation. You may submit a different preferred schedule below.<?php endif;?></div><?php endif;?>
<?php if(in_array(($r['schedule_status']??'not_scheduled'),['not_scheduled','requested','cancelled'],true)):?>
<form method="post" id="scheduleForm"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="schedule">
<label>Preferred service date</label><input type="date" name="service_date" min="<?=date('Y-m-d')?>" value="<?=h($r['service_date']??'')?>" required>
<label>Enter your preferred appointment time</label><input type="time" name="service_time" id="serviceTime" step="60" value="<?=h(!empty($r['service_time'])?substr((string)$r['service_time'],0,5):'')?>" required>
<p class="muted" id="availabilityMessage">Enter any valid time you prefer. The system will check whether that exact date and time is already booked.</p>
<label>Complete house address</label><textarea name="service_address" rows="2" required placeholder="House number, street, barangay, city"><?=h($r['service_address']??'')?></textarea>
<label>Pin your house location on the map</label><div id="serviceMap" style="height:320px;border-radius:14px;z-index:1"></div><p class="muted" id="mapHelp">Tap the map to place a location pin.</p>
<input type="hidden" name="latitude" id="latitude" value="<?=h($r['latitude']??'')?>"><input type="hidden" name="longitude" id="longitude" value="<?=h($r['longitude']??'')?>">
<label>Additional instructions (optional)</label><textarea name="schedule_notes" rows="2" placeholder="Landmarks, gate instructions, or other details"><?=h($r['schedule_notes']??'')?></textarea>
<button class="primary mt" type="submit">Submit service schedule</button></form>
<?php elseif($r['schedule_status']==='confirmed'):?><p class="muted">Your appointment is confirmed. Contact the Admin if you need to request a change.</p><?php endif;?>
<?php elseif(($r['quotation_status']??'')==='rejected'):?><div class="alert error quotation-locked"><strong>QUOTATION REJECTED</strong><br>You rejected this quotation. It is permanently locked and is now read-only. You cannot edit or accept it.</div>
<?php else:?><p>The admin is reviewing your repair issue. Your quotation will appear here when ready.</p><?php endif;?>
<?php endif;?>
<?php if($r['latitude']!==null && $r['longitude']!==null):?><hr><h2>Client pinned project / service location</h2><p><strong>Coordinates:</strong> <?=h($r['latitude'].', '.$r['longitude'])?></p><div id="savedServiceMap" class="service-map-display" data-lat="<?=h($r['latitude'])?>" data-lng="<?=h($r['longitude'])?>"></div><?php endif;?>
<?php if(!empty($r['service_date'])):?><hr><h2>Client service schedule</h2><p><strong>Date/time:</strong> <?=h($r['service_date'].' '.$r['service_time'])?></p><p><strong>Address:</strong> <?=h($r['service_address'])?></p><p><strong>Contact:</strong> <?=h($r['contact_number']??'')?></p><p><strong>Instructions:</strong> <?=h($r['schedule_notes']??'—')?></p><?php endif;?>
</section></div></div></main></div>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"><script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<?php if(!$isAdmin && ($r['quotation_status']??'')==='approved' && in_array(($r['schedule_status']??'not_scheduled'),['not_scheduled','requested','cancelled'],true)):?><script>
const CENTER=[10.3843,124.9976], BOUNDS=L.latLngBounds([10.374,124.985],[10.395,125.010]);
const map=L.map('serviceMap',{maxBounds:BOUNDS,maxBoundsViscosity:1,minZoom:12}).setView(CENTER,14);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{minZoom:12,maxZoom:19,attribution:'&copy; OpenStreetMap'}).addTo(map);
let pin=null;function setPin(latlng){if(!BOUNDS.contains(latlng)){document.getElementById('mapHelp').textContent='Please choose a location within Lapurisima, Concepcion, Sogod.';return;}
if(pin)pin.setLatLng(latlng);else{pin=L.marker(latlng,{draggable:true}).addTo(map);pin.on('dragend',()=>setPin(pin.getLatLng()));}
document.getElementById('latitude').value=latlng.lat.toFixed(7);document.getElementById('longitude').value=latlng.lng.toFixed(7);document.getElementById('mapHelp').textContent='Location selected ✓ '+latlng.lat.toFixed(6)+', '+latlng.lng.toFixed(6);}
map.on('click',e=>setPin(e.latlng));
const savedLat=Number(document.getElementById('latitude').value),savedLng=Number(document.getElementById('longitude').value);
if(savedLat && savedLng && BOUNDS.contains([savedLat,savedLng])){const initial=L.latLng(savedLat,savedLng);pin=L.marker(initial,{draggable:true}).addTo(map);pin.on('dragend',()=>setPin(pin.getLatLng()));document.getElementById('mapHelp').textContent='Saved pin loaded. Drag it or tap the map to adjust.';}
const form=document.getElementById('scheduleForm');
if(form){
 form.addEventListener('submit',e=>{if(!document.getElementById('latitude').value){e.preventDefault();alert('Please pin your location on the map.');}});
 const timeInput=document.getElementById('serviceTime'),dateInput=form.querySelector('[name="service_date"]'),message=document.getElementById('availabilityMessage');
 timeInput.addEventListener('input',checkAvailability);
 dateInput.addEventListener('change',checkAvailability);
 async function checkAvailability(){
  if(!dateInput.value||!timeInput.value){message.textContent='Select a date and time to check confirmed booking availability.';return;}
  try{const response=await fetch('booking_availability.php?date='+encodeURIComponent(dateInput.value)+'&time='+encodeURIComponent(timeInput.value)+'&exclude=<?= (int)$id ?>',{cache:'no-store'});const data=await response.json();
   if(data.available){message.textContent='✓ This exact date and time is currently available. The Admin must still confirm your request.';message.style.color='';}
   else{message.textContent='This exact date and time is already confirmed/booked. Please choose another time.';message.style.color='#dc2626';}
  }catch(e){message.textContent='Availability could not be checked right now. The server will validate your schedule when submitted.';}
 }
 checkAvailability();
}
</script><?php endif;?>
<?php if(!empty($r['latitude']) && !empty($r['longitude'])): ?><script>
const saved=document.getElementById('savedServiceMap');if(saved){const lat=Number(saved.dataset.lat),lng=Number(saved.dataset.lng),m=L.map(saved,{scrollWheelZoom:false,minZoom:12,maxBounds:L.latLngBounds([10.374,124.985],[10.395,125.010]),maxBoundsViscosity:1}).setView([lat,lng],16);L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; OpenStreetMap'}).addTo(m);L.marker([lat,lng]).addTo(m).bindPopup('Client pinned location').openPopup();}
</script><?php endif;?>
<script src="script.js"></script></body></html>
