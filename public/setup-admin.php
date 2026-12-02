<?php
declare(strict_types=1);
$root = dirname(__DIR__);
require_once $root . '/app/bootstrap.php';
?>
<!doctype html>
<html lang="th" data-bs-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>ตั้งค่าเจ้าของระบบ | Mini Store</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{color-scheme:dark;--bg:#0d1117;--panel:#161b22;--line:#293442;--text:#e7ebf2;--muted:#9aa6b2;--primary:#6d8cff}
*{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(circle at 20% 10%,#202c4c 0,transparent 36%),var(--bg);color:var(--text);font-family:Prompt,sans-serif;display:grid;place-items:center;padding:24px}.setup-card{width:min(100%,560px);background:var(--panel);border:1px solid var(--line);border-radius:22px;padding:30px;box-shadow:0 24px 70px #0005}.brand{display:flex;align-items:center;gap:12px;font-weight:700;font-size:1.2rem}.brand-icon{width:44px;height:44px;display:grid;place-items:center;background:linear-gradient(135deg,#718cff,#9c79ec);border-radius:14px;color:white}.muted{color:var(--muted)}.form-control{background:var(--bg);color:var(--text);border-color:var(--line);border-radius:11px;padding:12px}.form-control:focus{background:var(--bg);color:var(--text);border-color:var(--primary);box-shadow:0 0 0 .2rem #6d8cff26}.btn-primary{background:#536fe0;border-color:#536fe0;border-radius:11px;padding:12px}.status{border:1px solid var(--line);background:#0d1117;border-radius:12px;padding:14px;white-space:pre-wrap}.status.error{border-color:#8e4146;color:#ffb3b6}.status.success{border-color:#286b50;color:#8fe0b6}.help{font-size:.84rem;color:var(--muted)}a{color:#9cb0ff}
</style>
</head>
<body>
<main class="setup-card">
  <div class="brand"><span class="brand-icon"><i class="bi bi-shield-lock-fill fs-4"></i></span><span>Mini Store</span></div>
  <h1 class="h4 mt-4 mb-2">ตั้งค่าเจ้าของระบบครั้งแรก</h1>
  <p class="muted mb-4">สร้างบัญชีผู้ดูแลระบบหลัก บัญชีนี้จะมีสิทธิ์อนุมัติร้านค้า ตรวจสอบการชำระเงิน และดูแลแพลตฟอร์ม</p>
  <div id="state" class="status mb-3">กำลังตรวจสอบการตั้งค่าระบบ…</div>
  <form id="setupForm" class="d-none">
    <div class="mb-3">
      <label class="form-label" for="setupToken">Setup Token</label>
      <input class="form-control" id="setupToken" type="password" autocomplete="off" required>
      <div class="help mt-1">ดูค่า APP_SETUP_TOKEN ได้จาก Vercel → Project → Settings → Environment Variables</div>
    </div>
    <div class="mb-3">
      <label class="form-label" for="adminName">ชื่อผู้ดูแลระบบ</label>
      <input class="form-control" id="adminName" maxlength="100" required>
    </div>
    <div class="mb-3">
      <label class="form-label" for="adminEmail">อีเมลเข้าสู่ระบบ</label>
      <input class="form-control" id="adminEmail" type="email" autocomplete="username" required>
    </div>
    <div class="mb-3">
      <label class="form-label" for="adminPassword">รหัสผ่าน (อย่างน้อย 12 ตัวอักษร)</label>
      <input class="form-control" id="adminPassword" type="password" minlength="12" autocomplete="new-password" required>
    </div>
    <div class="mb-4">
      <label class="form-label" for="adminPassword2">ยืนยันรหัสผ่าน</label>
      <input class="form-control" id="adminPassword2" type="password" minlength="12" autocomplete="new-password" required>
    </div>
    <button class="btn btn-primary w-100" id="submitButton" type="submit">สร้างบัญชีเจ้าของระบบ</button>
  </form>
  <div id="after" class="d-none mt-3"><a class="btn btn-primary w-100" href="/">เข้าสู่ระบบ Mini Store</a></div>
  <div class="help mt-4">หน้านี้สร้างผู้ดูแลระบบได้เพียงครั้งเดียวเท่านั้น เมื่อมีบัญชีผู้ใช้ถูกสร้างแล้ว API จะปฏิเสธการตั้งค่าเริ่มต้นซ้ำ</div>
</main>
<script>
let csrfToken='';
const stateBox=document.getElementById('state');
const form=document.getElementById('setupForm');
function showState(message,type=''){stateBox.textContent=message;stateBox.className='status mb-3'+(type?' '+type:'')}
async function readJson(response){let body={};try{body=await response.json()}catch(e){}if(!response.ok||!body.ok)throw new Error(body.message||'เกิดข้อผิดพลาดในการเชื่อมต่อ');return body.data??body}
async function boot(){
 try{
  const init=await readJson(await fetch('api.php?action=init',{credentials:'same-origin'}));
  csrfToken=init.csrf||'';
  const status=await readJson(await fetch('api.php?action=setup-status',{credentials:'same-origin'}));
  if(!status.database_connected || !status.drive_configured){
   showState('ยังไม่ได้เชื่อมต่อ Google Sheets และ Google Drive ให้ครบ กรุณาตั้งค่าก่อนสร้างบัญชีเจ้าของระบบ','error');
   document.getElementById('after').classList.remove('d-none');
   document.getElementById('after').innerHTML='<a class="btn btn-primary w-100" href="/setup.php">ไปหน้าตั้งค่าการเชื่อมต่อ</a>';
   return;
  }
  if(status.has_users){showState('ระบบมีบัญชีผู้ใช้แล้ว จึงปิดการสร้างเจ้าของระบบเริ่มต้นซ้ำ\nกลับไปหน้าเข้าสู่ระบบเพื่อใช้งานบัญชีที่มีอยู่');return}
  if(!status.setup_token_configured){showState('ยังไม่ได้กำหนด APP_SETUP_TOKEN ใน Vercel Environment Variables กรุณาเพิ่ม Secret อย่างน้อย 32 ตัวอักษร แล้ว Redeploy','error');return}
  showState('ตรวจสอบแล้ว: ฐานข้อมูลและ Drive พร้อมสร้างบัญชีเจ้าของระบบ');
  form.classList.remove('d-none');
 }catch(error){showState(error.message,'error')}
}
form.addEventListener('submit',async event=>{
 event.preventDefault();
 const password=document.getElementById('adminPassword').value;
 if(password!==document.getElementById('adminPassword2').value){showState('รหัสผ่านทั้งสองช่องไม่ตรงกัน','error');return}
 const button=document.getElementById('submitButton');button.disabled=true;button.textContent='กำลังสร้างบัญชี…';
 try{
  const response=await fetch('api.php?action=setupAdmin',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrfToken},body:JSON.stringify({
   setup_token:document.getElementById('setupToken').value,
   name:document.getElementById('adminName').value,
   email:document.getElementById('adminEmail').value,
   password
  })});
  const data=await readJson(response);
  showState('สร้างบัญชีเจ้าของระบบสำเร็จแล้ว\nคุณสามารถไปหน้าแรกและเริ่มใช้งานได้','success');
  form.classList.add('d-none');document.getElementById('after').classList.remove('d-none');
 }catch(error){showState(error.message,'error');button.disabled=false;button.textContent='สร้างบัญชีเจ้าของระบบ'}
});
boot();
</script>
</body>
</html>
