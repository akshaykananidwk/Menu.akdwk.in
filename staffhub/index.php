<?php
/**
 * Staff Hub (v1.20) — one screen for every staff member on their phone:
 * selfie + location attendance, today's checklist, my shifts, my tips & advances.
 * Login: restaurant Property Code + own PIN (any role). Already logged-in staff go straight in.
 */
require_once dirname(__DIR__) . '/config/config.php';

$error = '';
if (!isStaff() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $code = trim((string)($_POST['rcode'] ?? '')); $pin = trim((string)($_POST['pin'] ?? ''));
    $ident = 'staff:hub:' . $code;
    if (isLoginLocked($ident)) { $error = __('account_locked'); }
    else {
        $tenant = tenantByLoginCode($code);
        $found = null; $matches = [];
        $role = in_array($_POST['role'] ?? '', ['waiter', 'kitchen', 'reception', 'rider'], true) ? $_POST['role'] : '';
        if ($tenant && $pin !== '') {
            foreach (db_all('SELECT * FROM ' . tbl('staff') . ' WHERE tenant_id = :t AND status = 1 ORDER BY id', [':t' => $tenant['id']]) as $s) {
                if ($role !== '' && $s['role'] !== $role) continue;
                if (password_verify($pin, $s['pin']) || hash_equals((string)$s['pin'], $pin)) { $matches[] = $s; }
            }
            if (count($matches) === 1) { $found = $matches[0]; }
        }
        if (count($matches) > 1) {
            $error = 'More than one staff member has this PIN. Please choose your role below.';
            $needRole = true;
        } elseif ($found) {
            clearLoginAttempts($ident); regenerateSession();
            $_SESSION['staff_id'] = (int)$found['id']; $_SESSION['staff_role'] = $found['role'];
            $_SESSION['staff_name'] = $found['name']; $_SESSION['staff_tenant_id'] = (int)$tenant['id'];
            $_SESSION['lang'] = $tenant['language'] ?: 'en';
            logActivity('staff', (int)$found['id'], 'Staff hub login');
            redirect(BASE_URL . '/staffhub/index.php');
        }
        if (empty($needRole)) {
            recordFailedLogin($ident);
            $error = $tenant ? 'Invalid PIN.' : 'Invalid property code.';
        }
    }
}
$tenant = isStaff() ? db_one('SELECT restaurant_name FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => (int)$_SESSION['staff_tenant_id']]) : null;
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0f1729">
<link rel="manifest" href="<?= e(BASE_URL) ?>/app/manifest.php">
<title>Staff Hub</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
body{background:#f2f4f8;font-family:system-ui;padding-bottom:40px}
.top{background:#0f1729;color:#fff;padding:14px 16px;display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;z-index:5}
.cardx{background:#fff;border-radius:16px;padding:16px;margin:12px;box-shadow:0 1px 6px rgba(0,0,0,.05)}
.punch{font-size:1.15rem;padding:16px;border-radius:14px;font-weight:700}
.task{display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #eef0f4}
.task:last-child{border-bottom:0}
.task .tick{width:38px;height:38px;border-radius:50%;flex:0 0 38px}
.done .ttl{text-decoration:line-through;color:#8a93a3}
.stat{background:#f6f8fc;border-radius:12px;padding:10px;text-align:center}
.stat b{display:block;font-size:1.25rem}
#cam{width:100%;border-radius:12px;background:#000;max-height:60vh;object-fit:cover}
.login{max-width:380px;margin:60px auto}
</style></head><body>
<?php if (!isStaff()): ?>
<div class="login cardx">
  <div class="text-center mb-3"><i class="bi bi-fingerprint text-primary" style="font-size:2.6rem"></i><h5 class="mt-2">Staff Hub</h5>
    <div class="small text-muted">Attendance · Checklist · My shift</div></div>
  <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
  <form method="post"><?= csrfField() ?>
    <label class="form-label">Property Code</label><input name="rcode" class="form-control form-control-lg mb-3" inputmode="numeric" required value="<?= e($_POST['rcode'] ?? '') ?>">
    <label class="form-label">Your PIN</label><input name="pin" class="form-control form-control-lg mb-3 text-center" style="letter-spacing:.5rem" inputmode="numeric" maxlength="6" required>
    <label class="form-label">I am <span class="text-muted small">(optional)</span></label>
    <select name="role" class="form-select mb-3 <?= !empty($needRole) ? 'border-danger' : '' ?>"><option value="">—</option>
      <?php foreach (['waiter' => 'Waiter', 'kitchen' => 'Kitchen', 'reception' => 'Reception', 'rider' => 'Delivery rider'] as $rk => $rl): ?><option value="<?= $rk ?>" <?= ($_POST['role'] ?? '') === $rk ? 'selected' : '' ?>><?= $rl ?></option><?php endforeach; ?></select>
    <button class="btn btn-primary btn-lg w-100">Sign in</button>
  </form>
  <a href="<?= e(BASE_URL) ?>/app/" class="d-block text-center small mt-3">Back to Staff App</a>
</div>
<?php else: ?>
<div class="top">
  <div><b id="hName"><?= e($_SESSION['staff_name'] ?? '') ?></b><div class="small opacity-75"><?= e($tenant['restaurant_name'] ?? '') ?> · <?= e(ucfirst((string)($_SESSION['staff_role'] ?? ''))) ?></div></div>
  <div><a id="homeLink" href="<?= e(BASE_URL) ?>/app/" class="btn btn-sm btn-outline-light me-1"><i class="bi bi-grid"></i> My screen</a>
    <a href="<?= e(BASE_URL) ?>/staffhub/logout.php" class="btn btn-sm btn-outline-light"><i class="bi bi-box-arrow-right"></i></a></div>
</div>

<div id="attCard" class="cardx" style="display:none">
  <div class="d-flex justify-content-between align-items-center mb-2"><h6 class="mb-0"><i class="bi bi-calendar-check"></i> Attendance — <span id="todayLbl"></span></h6><span id="clock" class="fw-bold"></span></div>
  <div id="attState" class="small text-muted mb-2"></div>
  <div class="row g-2"><div class="col-6"><button id="btnIn" class="btn btn-success w-100 punch" onclick="Hub.start('in')"><i class="bi bi-box-arrow-in-right"></i> Check in</button></div>
    <div class="col-6"><button id="btnOut" class="btn btn-danger w-100 punch" onclick="Hub.start('out')"><i class="bi bi-box-arrow-right"></i> Check out</button></div></div>
  <div id="locNote" class="small text-muted mt-2"></div>
</div>

<div id="shiftCard" class="cardx" style="display:none"><h6><i class="bi bi-clock-history"></i> My shifts</h6><div id="shiftList" class="small"></div></div>

<div id="taskCard" class="cardx" style="display:none"><h6><i class="bi bi-list-check"></i> Today's checklist <span id="taskCount" class="badge bg-secondary"></span></h6><div id="taskList"></div></div>

<div class="cardx"><h6><i class="bi bi-person-lines-fill"></i> This month</h6>
  <div class="row g-2" id="monthStats"></div></div>

<!-- Camera dialog -->
<div class="modal fade" id="camModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header py-2"><h6 class="modal-title" id="camTitle">Selfie</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <video id="cam" autoplay playsinline muted></video>
    <img id="shot" class="w-100 rounded" style="display:none">
    <input type="file" id="camFile" accept="image/*" capture="user" class="form-control mt-2" style="display:none">
    <input id="taskNote" class="form-control mt-2" placeholder="Note (e.g. fridge 4°C)" style="display:none">
    <div id="camMsg" class="small text-muted mt-2"></div>
  </div>
  <div class="modal-footer py-2">
    <button class="btn btn-light" id="retake" style="display:none" onclick="Hub.retake()">Retake</button>
    <button class="btn btn-secondary" id="snap" onclick="Hub.snap()"><i class="bi bi-camera"></i> Take photo</button>
    <button class="btn btn-primary" id="send" style="display:none" onclick="Hub.send()">Save</button>
  </div>
</div></div></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const B=<?= json_encode(BASE_URL) ?>, CSRF=<?= json_encode(csrfToken()) ?>;
const $=id=>document.getElementById(id);
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const tm=s=>s?new Date(s.replace(' ','T')).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'}):'';
const t12=s=>{ if(!s) return ''; const [h,m]=s.split(':'); const hh=(+h%12)||12; return hh+':'+m+(+h<12?' AM':' PM'); };
function post(action,data){ const fd=new FormData(); Object.entries(data).forEach(([k,v])=>fd.append(k,v??'')); fd.append('csrf_token',CSRF);
  return fetch(B+'/api/staffhub.php?action='+action,{method:'POST',body:fd,headers:{'X-CSRF-Token':CSRF}}).then(r=>r.json()); }
const Hub={me:null,mode:null,task:null,stream:null,photo:null,pos:null,modal:null,
  load(){ fetch(B+'/api/staffhub.php?action=me').then(r=>r.json()).then(res=>{ if(res.status!=='success'){ if(res.data&&res.data.relogin) location.reload(); return; } Hub.me=res.data; Hub.render(); }); },
  render(){
    const d=Hub.me, f=d.features; $('homeLink').href=B+d.home; $('todayLbl').textContent=new Date().toLocaleDateString([], {weekday:'short',day:'numeric',month:'short'});
    if(f.attendance){ $('attCard').style.display='';
      const a=d.att; let s='Not checked in yet.';
      if(a&&a.in_at) s='In: <b>'+tm(a.in_at)+'</b>'+(a.in_dist_m!==null?' ('+a.in_dist_m+' m)':'')+(a.out_at?' · Out: <b>'+tm(a.out_at)+'</b>':'');
      if(a&&!a.in_at&&a.status!=='present') s='Marked: <b>'+esc(a.status)+'</b> by manager';
      $('attState').innerHTML=s; $('btnIn').disabled=!!(a&&a.in_at); $('btnOut').disabled=!(a&&a.in_at)||!!(a&&a.out_at);
      $('locNote').textContent=d.att_cfg.strict?('You must be within '+d.att_cfg.radius+' m of the restaurant.'):(d.att_cfg.selfie?'A selfie and your location are saved with attendance.':'Your location is saved with attendance.');
    }
    if(f.shifts){ $('shiftCard').style.display=''; $('shiftList').innerHTML=d.shifts.length?d.shifts.map(x=>'<div class="d-flex justify-content-between py-1 border-bottom"><span>'+new Date(x.shift_date+'T00:00').toLocaleDateString([], {weekday:'short',day:'numeric',month:'short'})+(x.label?' · '+esc(x.label):'')+'</span><b>'+t12(x.start_time)+' – '+t12(x.end_time)+'</b></div>').join(''):'<span class="text-muted">No shifts planned.</span>'; }
    if(f.checklist){ $('taskCard').style.display=''; const done=d.tasks.filter(t=>t.done_at).length; $('taskCount').textContent=done+'/'+d.tasks.length;
      $('taskList').innerHTML=d.tasks.length?d.tasks.map(t=>'<div class="task '+(t.done_at?'done':'')+'"><button class="btn tick '+(t.done_at?'btn-success':'btn-outline-secondary')+'" '+(t.done_at?'disabled':'')+' onclick="Hub.tick('+t.id+')"><i class="bi bi-check2"></i></button><div class="flex-grow-1"><div class="ttl fw-semibold">'+esc(t.title)+(+t.need_photo?' <i class="bi bi-camera text-muted"></i>':'')+'</div><div class="small text-muted">'+(t.due_time?'by '+t12(t.due_time):'any time')+(t.done_at?' · done '+tm(t.done_at)+' by '+esc(t.done_by||''):'')+'</div></div></div>').join(''):'<span class="small text-muted">No tasks for today.</span>'; }
    const m=d.month||{}; const st=[['Present',(+m.present||0)+(m.half?' +'+m.half+'½':'')],['Leave',+m.leave_days||0],['Absent',+m.absent||0]];
    if(d.tips!==null) st.push(['My tips','₹'+d.tips]); if(d.advance!==null) st.push(['Advance taken','₹'+d.advance]);
    $('monthStats').innerHTML=st.map(x=>'<div class="col-4"><div class="stat"><b>'+x[1]+'</b><span class="small text-muted">'+x[0]+'</span></div></div>').join('');
  },
  start(mode){ Hub.mode=mode; Hub.task=null; Hub.pos=null; $('camTitle').textContent=mode==='in'?'Check in — selfie':'Check out — selfie'; $('taskNote').style.display='none';
    Hub.locate(); if(Hub.me.att_cfg.selfie) Hub.openCam('user'); else Hub.sendWhenLocated(); },
  tick(id){ const t=Hub.me.tasks.find(x=>+x.id===id); Hub.mode='task'; Hub.task=t; $('camTitle').textContent=t.title; $('taskNote').style.display=''; $('taskNote').value='';
    if(+t.need_photo) Hub.openCam('environment'); else post('check',{task_id:id}).then(r=>{ Hub.toast(r); Hub.load(); }); },
  locate(){ $('camMsg').textContent='Getting your location…'; if(!navigator.geolocation){ $('camMsg').textContent='Location not available on this phone.'; return; }
    navigator.geolocation.getCurrentPosition(p=>{ Hub.pos=p.coords; $('camMsg').textContent='Location found (±'+Math.round(p.coords.accuracy)+' m).'; },
      e=>{ Hub.pos=false; $('camMsg').textContent='Location blocked: allow location for this site to mark attendance.'; }, {enableHighAccuracy:true,timeout:15000,maximumAge:30000}); },
  sendWhenLocated(tries=0){ if(Hub.pos===null && tries<30) return setTimeout(()=>Hub.sendWhenLocated(tries+1),500); Hub.send(); },
  openCam(facing){ Hub.photo=null; $('shot').style.display='none'; $('cam').style.display=''; $('retake').style.display='none'; $('send').style.display='none'; $('snap').style.display='';
    Hub.modal=Hub.modal||new bootstrap.Modal($('camModal')); Hub.modal.show();
    if(navigator.mediaDevices&&navigator.mediaDevices.getUserMedia){
      navigator.mediaDevices.getUserMedia({video:{facingMode:facing,width:{ideal:720}},audio:false}).then(s=>{ Hub.stream=s; $('cam').srcObject=s; }).catch(()=>Hub.fileMode());
    } else Hub.fileMode(); },
  fileMode(){ $('cam').style.display='none'; $('snap').style.display='none'; const f=$('camFile'); f.style.display=''; f.value='';
    f.onchange=()=>{ const file=f.files[0]; if(!file) return; const img=new Image(); img.onload=()=>{ Hub.photo=Hub.shrink(img,img.naturalWidth,img.naturalHeight); Hub.showShot(); }; img.src=URL.createObjectURL(file); }; },
  shrink(src,w,h){ const max=640, r=Math.min(1,max/Math.max(w,h)); const c=document.createElement('canvas'); c.width=Math.round(w*r); c.height=Math.round(h*r);
    const x=c.getContext('2d'); x.drawImage(src,0,0,c.width,c.height); x.fillStyle='rgba(0,0,0,.55)'; x.fillRect(0,c.height-26,c.width,26); x.fillStyle='#fff'; x.font='14px sans-serif';
    x.fillText(new Date().toLocaleString(),8,c.height-8); return c.toDataURL('image/jpeg',.8); },
  snap(){ const v=$('cam'); if(!v.videoWidth) return; Hub.photo=Hub.shrink(v,v.videoWidth,v.videoHeight); Hub.stop(); Hub.showShot(); },
  showShot(){ $('shot').src=Hub.photo; $('shot').style.display=''; $('cam').style.display='none'; $('snap').style.display='none'; $('retake').style.display=''; $('send').style.display=''; },
  retake(){ Hub.openCam(Hub.mode==='task'?'environment':'user'); },
  stop(){ if(Hub.stream){ Hub.stream.getTracks().forEach(t=>t.stop()); Hub.stream=null; } },
  send(){ $('send').disabled=true;
    const p = Hub.mode==='task' ? post('check',{task_id:Hub.task.id,photo:Hub.photo||'',note:$('taskNote').value})
      : post('punch',{type:Hub.mode,photo:Hub.photo||'',lat:Hub.pos?Hub.pos.latitude:'',lng:Hub.pos?Hub.pos.longitude:''});
    p.then(r=>{ $('send').disabled=false; Hub.toast(r); if(r.status==='success'){ if(Hub.modal) Hub.modal.hide(); Hub.load(); } }).catch(()=>{ $('send').disabled=false; alert('Network error. Try again.'); }); },
  toast(r){ const d=document.createElement('div'); d.className='alert '+(r.status==='success'?'alert-success':'alert-danger')+' position-fixed bottom-0 start-50 translate-middle-x mb-3 shadow'; d.style.zIndex=2000; d.textContent=r.message||''; document.body.appendChild(d); setTimeout(()=>d.remove(),3500); }
};
document.getElementById('camModal').addEventListener('hidden.bs.modal',()=>Hub.stop());
setInterval(()=>{ $('clock').textContent=new Date().toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'}); },1000);
Hub.load();
</script>
<?php endif; ?>
</body></html>
