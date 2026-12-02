<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
if (strtolower((string)AppConfig::get('GOOGLE_SHEETS_BACKEND', 'google_api')) === 'apps_script') {
    $platformName = htmlspecialchars((string)AppConfig::get('PLATFORM_NAME', 'Mini Store'), ENT_QUOTES, 'UTF-8');
    ?>
    <!doctype html>
    <html lang="th" data-bs-theme="dark">
    <head>
      <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
      <meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#0d1117">
      <title>เชื่อม Google Apps Script | <?= $platformName ?></title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
      <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
      <style>
        :root{color-scheme:dark;--bg:#0d1117;--panel:#161b22;--line:#293442;--text:#e7ebf2;--muted:#9aa6b2;--blue:#718cff}
        *{box-sizing:border-box}body{margin:0;padding:28px 16px 60px;min-height:100vh;background:radial-gradient(circle at 10% 0%,#26385b,transparent 34%),var(--bg);color:var(--text);font-family:Prompt,sans-serif}
        .wrap{width:min(100%,900px);margin:auto}.panel{background:var(--panel);border:1px solid var(--line);border-radius:18px;padding:22px;margin:14px 0}
        .muted{color:var(--muted)}.step{display:inline-grid;place-items:center;width:30px;height:30px;border-radius:10px;background:#718cff25;color:#a9bbff;font-weight:700;margin-right:9px}
        code,pre{color:#b6c8ff}pre{background:#0b1018;border:1px solid var(--line);border-radius:12px;padding:14px;white-space:pre-wrap;overflow-wrap:anywhere;font-size:.85rem}
        .btn-primary{background:#536fe0;border-color:#536fe0}.status{padding:14px;border:1px solid var(--line);border-radius:12px;background:#0b1018}
        a{color:#a9bbff}.small{font-size:.88rem}
      </style>
    </head>
    <body><main class="wrap">
      <div class="d-flex justify-content-between align-items-center gap-3 mb-4 flex-wrap">
        <div><div class="fw-bold fs-4">Mini Store · ตั้งค่าฐานข้อมูล</div><div class="muted">Google Apps Script Web App + Google Sheets + Google Drive</div></div>
        <span class="badge text-bg-info">Apps Script mode</span>
      </div>

      <div class="panel">
        <h5 class="mb-2">วิธีเชื่อมต่อใหม่</h5>
        <p class="muted mb-0">ระบบนี้ใช้ Google Apps Script เป็นตัวกลางให้ทั้ง Google Sheets และ Google Drive จึงไม่ต้องใช้ Google Service Account JSON, Google OAuth Client หรือ Vercel Access Token สำหรับการเชื่อมข้อมูล ชีตและไฟล์ทั้งหมดจะทำงานภายใต้สิทธิ์บัญชี Google ที่เป็นเจ้าของ Apps Script</p>
      </div>

      <section class="panel">
        <h5><span class="step">1</span>สร้าง Apps Script</h5>
        <p class="small">เปิดโปรเจกต์ Apps Script ใหม่ แล้วเปิดไฟล์ <code>Code.gs</code> ใน GitHub จากนั้นคัดลอกโค้ดทั้งหมดไปแทนที่ใน Apps Script</p>
        <p><a target="_blank" rel="noopener" href="https://script.google.com/home/start">เปิด Google Apps Script</a> · <a target="_blank" rel="noopener" href="https://github.com/simtruemovevvip-create/Mini-Store/blob/main/google-apps-script/Code.gs">เปิดไฟล์ Code.gs ของ Mini Store</a></p>
      </section>

      <section class="panel">
        <h5><span class="step">2</span>กำหนด Script Properties</h5>
        <p class="small">ใน Apps Script ไปที่ <b>Project Settings → Script Properties</b> แล้วเพิ่มค่าเหล่านี้</p>
        <pre>MINI_STORE_SPREADSHEET_ID = รหัส Google Spreadsheet
MINI_STORE_API_SECRET = สร้างโดยรัน generateMiniStoreApiSecret()
MINI_STORE_DRIVE_PUBLIC_FOLDER_ID = รหัสโฟลเดอร์รูปสินค้า
MINI_STORE_DRIVE_PRIVATE_FOLDER_ID = รหัสโฟลเดอร์สลิป (ต้องไม่แชร์สาธารณะ)</pre>
        <p class="small muted mb-0">ฟังก์ชัน generateMiniStoreApiSecret() จะสร้าง Secret แบบสุ่มและบันทึกลง Script Properties ให้อัตโนมัติ แล้วแสดงค่าใน Execution log เพื่อนำไปตั้งค่าใน Vercel</p>
      </section>

      <section class="panel">
        <h5><span class="step">3</span>ทดสอบการเข้าถึง Google</h5>
        <p class="small">เลือกฟังก์ชัน <code>testMiniStoreDatabase</code> แล้วกด Run และอนุญาตสิทธิ์ Sheets/Drive ให้บัญชี Google ของคุณ ต้องทดสอบผ่านก่อนดำเนินการต่อ</p>
      </section>

      <section class="panel">
        <h5><span class="step">4</span>Deploy เป็น Web App</h5>
        <p class="small mb-2">กด <b>Deploy → New deployment → Web app</b> แล้วกำหนดดังนี้</p>
        <pre>Execute as: Me
Who has access: Anyone</pre>
        <p class="small mb-0">คัดลอก URL ที่ลงท้ายด้วย <code>/exec</code> ห้ามใช้ URL ทดสอบที่ลงท้ายด้วย <code>/dev</code></p>
      </section>

      <section class="panel">
        <h5><span class="step">5</span>เพิ่ม Environment Variables ใน Vercel</h5>
        <p class="small">เปิด Vercel → Mini Store → Settings → Environment Variables แล้วเพิ่มตัวแปรต่อไปนี้ใน Production, Preview และ Development ตามต้องการ</p>
        <pre>GOOGLE_SHEETS_BACKEND = apps_script
GOOGLE_DRIVE_BACKEND = apps_script
GOOGLE_APPS_SCRIPT_URL = https://script.google.com/macros/s/DEPLOYMENT_ID/exec
GOOGLE_APPS_SCRIPT_SECRET = ค่า MINI_STORE_API_SECRET จาก Apps Script
GOOGLE_SPREADSHEET_ID = Spreadsheet ID เดียวกับใน Script Properties</pre>
        <p class="small">หลังบันทึก Environment Variables ให้สั่ง Redeploy Production หนึ่งครั้ง แล้วกลับมารีเฟรชหน้านี้</p>
        <p><a target="_blank" rel="noopener" href="https://vercel.com/simtruemovevvip-1638s-projects/mini-store/settings/environment-variables">เปิดหน้าตั้งค่า Environment Variables ใน Vercel</a></p>
      </section>

      <section class="panel">
        <div class="d-flex justify-content-between align-items-center gap-3 mb-3 flex-wrap">
          <div><h5 class="mb-1">สถานะการเชื่อมต่อ</h5><div class="muted small">ตรวจสอบ Google Sheets และโฟลเดอร์ Drive ผ่าน Apps Script API</div></div>
          <button class="btn btn-primary" id="checkButton" onclick="checkStatus()">ตรวจสอบอีกครั้ง</button>
        </div>
        <div class="status" id="connectionStatus">กำลังตรวจสอบการตั้งค่า...</div>
      </section>

      <div class="text-center muted small">เมื่อเชื่อมต่อฐานข้อมูลและ Drive สำเร็จ ระบบจะให้สร้างบัญชีเจ้าของระบบครั้งแรก</div>
    </main>
    <script>
    async function checkStatus(){
      const box=document.getElementById('connectionStatus'),button=document.getElementById('checkButton');
      button.disabled=true;box.textContent='กำลังเชื่อมต่อ...';
      try{
        const response=await fetch('/api.php?action=setup-status',{cache:'no-store',credentials:'same-origin'});
        const json=await response.json();
        if(!response.ok||!json.ok)throw new Error(json.message||'ตรวจสอบสถานะไม่ได้');
        const s=json.data||{};
        if(s.configured){
          box.innerHTML='<b style="color:#42d392">เชื่อมต่อ Google Sheets และ Drive สำเร็จ</b><div class="small mt-2">ฐานข้อมูล: '+escapeHtml(s.spreadsheet_name||'พร้อมใช้งาน')+'</div><div class="small">พบตาราง '+(s.has_users?'และมีผู้ใช้งานแล้ว':'ครบแล้ว พร้อมสร้างบัญชี Admin')+'</div><div class="mt-3"><a href="'+(s.has_users?'/':'/setup-admin.php')+'">'+(s.has_users?'กลับหน้าร้าน':'สร้างบัญชีเจ้าของระบบ')+'</a></div>';
        }else{
          const missing=(s.missing||[]).join('<br>');
          box.innerHTML='<b style="color:#f0b44b">ยังตั้งค่าไม่ครบ</b><div class="small mt-2">'+(s.connection_message?escapeHtml(s.connection_message):'')+'</div><div class="small mt-2">'+(missing||'กรุณาตรวจ Script Properties และ Environment Variables')+'</div>';
        }
      }catch(error){box.textContent=error.message}
      finally{button.disabled=false}
    }
    function escapeHtml(value){return String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}
    checkStatus();
    </script>
    </body></html>
    <?php
    exit;
}

header('X-Robots-Tag: noindex, nofollow');
$platformName = htmlspecialchars((string)AppConfig::get('PLATFORM_NAME', 'Mini Store'), ENT_QUOTES, 'UTF-8');

header('X-Robots-Tag: noindex, nofollow');
$platformName = htmlspecialchars((string)AppConfig::get('PLATFORM_NAME', 'Mini Store'), ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="th" data-bs-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0d1117">
<title>ตั้งค่าการเชื่อมต่อ | <?= $platformName ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{color-scheme:dark;--bg:#0d1117;--panel:#161b22;--panel2:#1d2632;--line:#293442;--text:#e7ebf2;--muted:#9aa6b2;--primary:#6d8cff;--good:#2fbf83;--warn:#f0b44b;--bad:#ef6b72}
*{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(circle at 12% 0%,#25365d 0,transparent 32%),var(--bg);color:var(--text);font-family:Prompt,sans-serif;padding:28px 16px 60px}.wrap{width:min(100%,980px);margin:auto}.top{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:22px}.brand{display:flex;align-items:center;gap:12px;font-weight:700;font-size:1.2rem}.brand-mark{width:44px;height:44px;border-radius:14px;background:linear-gradient(135deg,#718cff,#9c79ec);display:grid;place-items:center;color:#fff;font-size:1.25rem}.subtle{color:var(--muted)}.panel{background:var(--panel);border:1px solid var(--line);border-radius:20px;padding:24px;margin-bottom:16px;box-shadow:0 18px 50px #0002}.section-title{display:flex;align-items:center;gap:10px;font-size:1.05rem;font-weight:600;margin-bottom:8px}.section-num{width:30px;height:30px;border-radius:10px;display:grid;place-items:center;background:#6d8cff20;color:#9cb0ff;font-weight:700}.help{color:var(--muted);font-size:.84rem;line-height:1.65}.form-label{font-size:.9rem;font-weight:500}.form-control,.form-select{background:#0d1117;color:var(--text);border:1px solid var(--line);border-radius:11px;padding:11px 13px}.form-control:focus,.form-select:focus{background:#0d1117;color:var(--text);border-color:var(--primary);box-shadow:0 0 0 .2rem #6d8cff28}.form-control::placeholder{color:#718096}.input-group .btn{border-color:var(--line);color:var(--muted)}textarea.form-control{min-height:170px;font:12px/1.5 ui-monospace,SFMono-Regular,Consolas,monospace}.btn-primary{background:#536fe0;border-color:#536fe0;border-radius:11px;padding:12px 18px;font-weight:600}.btn-outline-light{border-radius:10px}.status{border:1px solid var(--line);background:#0d1117;border-radius:13px;padding:14px;display:flex;gap:12px;align-items:flex-start}.status.good{border-color:#286b50}.status.bad{border-color:#8e4146}.status.warn{border-color:#826329}.status-icon{font-size:1.25rem}.pill{border:1px solid var(--line);border-radius:99px;padding:5px 10px;color:var(--muted);font-size:.78rem}.callout{border-left:3px solid var(--warn);background:#f0b44b12;border-radius:0 10px 10px 0;padding:12px 14px;font-size:.84rem;color:#e9d6a7}.grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}.actions{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}.result-link{color:#a8bcff;text-decoration:none}.result-link:hover{text-decoration:underline}.hidden{display:none!important}.loading{opacity:.6;pointer-events:none}.status-list{display:grid;gap:8px}.status-item{display:flex;justify-content:space-between;gap:10px;font-size:.86rem}.status-item span:last-child{font-weight:600}@media(max-width:680px){body{padding:16px 10px 40px}.panel{padding:18px}.grid2{grid-template-columns:1fr}.top{align-items:flex-start}.top .pill{display:none}.actions{align-items:stretch}.actions .btn{width:100%}}
</style>
</head>
<body>
<div class="wrap">
  <header class="top">
    <div class="brand"><span class="brand-mark"><i class="bi bi-shop-window"></i></span><div><div><?= $platformName ?></div><div class="help">Marketplace Setup Wizard</div></div></div>
    <span class="pill"><i class="bi bi-shield-check me-1"></i>Secure first-run setup</span>
  </header>

  <section class="panel">
    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
      <div>
        <h1 class="h3 mb-2">เชื่อมต่อฐานข้อมูลและพื้นที่จัดเก็บ</h1>
        <p class="subtle mb-0">กรอกข้อมูล Google Sheets, Google Drive และ Vercel เพื่อให้ระบบสร้างโครงสร้างฐานข้อมูลและตั้งค่าการเชื่อมต่อให้อัตโนมัติ</p>
      </div>
      <span class="pill">ครั้งแรกใช้เวลาตั้งค่าเพียงครั้งเดียว</span>
    </div>
    <div id="currentStatus" class="status warn mt-4">
      <i class="bi bi-hourglass-split status-icon"></i>
      <div><div class="fw-semibold">กำลังตรวจสอบการเชื่อมต่อ</div><div class="help">ตรวจสอบสถานะการตั้งค่าปัจจุบัน…</div></div>
    </div>
  </section>

  <form id="connectionForm" autocomplete="off">
    <section class="panel">
      <div class="section-title"><span class="section-num">1</span> สิทธิ์สำหรับบันทึกการตั้งค่า Vercel</div>
      <p class="help mb-3">ระบบจะใช้ Access Token ชั่วคราวเพื่อบันทึกค่าลับลง Project Environment Variables และสั่ง Deploy ใหม่โดยอัตโนมัติ Token จะไม่ถูกบันทึกลง Google Sheets, Drive, Cookie หรือไฟล์ของระบบ</p>
      <div class="mb-3">
        <label class="form-label" for="setupToken">Setup Token <span class="text-danger">*</span></label>
        <div class="input-group">
          <input id="setupToken" class="form-control" type="password" required autocomplete="off" placeholder="APP_SETUP_TOKEN">
          <button class="btn btn-outline-secondary" type="button" data-toggle="setupToken"><i class="bi bi-eye"></i></button>
        </div>
        <div class="help mt-1">นำค่าจาก Vercel → Project → Settings → Environment Variables → APP_SETUP_TOKEN</div>
      </div>
      <div>
        <label class="form-label" for="vercelToken">Vercel Access Token <span class="text-danger">*</span></label>
        <div class="input-group">
          <input id="vercelToken" class="form-control" type="password" required autocomplete="off" placeholder="วาง Vercel Token ที่มีสิทธิ์จัดการ Project">
          <button class="btn btn-outline-secondary" type="button" data-toggle="vercelToken"><i class="bi bi-eye"></i></button>
        </div>
        <div class="help mt-1">สร้าง Token จาก <a href="https://vercel.com/account/tokens" target="_blank" rel="noopener">Vercel Account → Tokens</a> และเลือก Team ที่เป็นเจ้าของโปรเจกต์นี้</div>
      </div>
    </section>

    <section class="panel">
      <div class="section-title"><span class="section-num">2</span> Google Service Account</div>
      <p class="help mb-3">ใช้ไฟล์ JSON Key ของ Service Account จาก Google Cloud เพื่อให้ระบบอ่าน/เขียน Google Sheets และจัดการไฟล์ใน Google Drive ได้</p>
      <div class="mb-3">
        <label class="form-label" for="serviceAccountFile">เลือกไฟล์ Service Account JSON</label>
        <input id="serviceAccountFile" class="form-control" type="file" accept=".json,application/json">
        <div class="help mt-1">หรือวางเนื้อหา JSON ทั้งหมดในช่องด้านล่าง</div>
      </div>
      <div>
        <label class="form-label" for="serviceAccountJson">Service Account JSON <span class="text-danger">*</span></label>
        <textarea id="serviceAccountJson" class="form-control" spellcheck="false" autocapitalize="off" autocomplete="off" required placeholder='{"type":"service_account","project_id":"...","private_key":"...","client_email":"..."}'></textarea>
        <div id="serviceAccountInfo" class="help mt-2">ข้อมูล Credential จะส่งผ่าน HTTPS เพื่อทดสอบและบันทึกเป็น Sensitive Environment Variable บน Vercel เท่านั้น</div>
      </div>
      <div class="callout mt-3"><strong>สำคัญ:</strong> ไม่ต้องใช้ Google API Key สำหรับ Sheet/Drive ส่วนตัว ให้เปิด Google Sheets API และ Google Drive API ใน Google Cloud Console และแชร์ Sheet/Folder ให้กับอีเมล <code>client_email</code> ของ Service Account เป็น Editor</div>
    </section>

    <section class="panel">
      <div class="section-title"><span class="section-num">3</span> Google Sheets Database</div>
      <div class="mb-2">
        <label class="form-label" for="spreadsheetId">Google Spreadsheet ID หรือ URL <span class="text-danger">*</span></label>
        <input id="spreadsheetId" class="form-control" required placeholder="วาง Spreadsheet ID หรือ URL ของ Google Sheets">
        <div class="help mt-1">ตัวอย่าง URL: https://docs.google.com/spreadsheets/d/…/edit</div>
      </div>
      <div class="status mt-3">
        <i class="bi bi-database-check status-icon"></i>
        <div><div class="fw-semibold">ระบบจะสร้าง Sheet และหัวตารางให้อัตโนมัติ</div><div class="help">เช่น Users, Shops, Products, Orders, Payments, Payouts, WalletTransactions และตารางระบบอื่น ๆ โดยไม่ใส่ข้อมูลตัวอย่าง</div></div>
      </div>
    </section>

    <section class="panel">
      <div class="section-title"><span class="section-num">4</span> Google Drive Folders และวิธีเชื่อมต่อ</div>
      <div class="mb-3">
        <div class="form-label">เลือกวิธีเชื่อม Google Drive</div>
        <div class="d-grid gap-2">
          <label class="status"><input type="radio" name="driveAuthMode" value="service_account"><span><strong>Google Shared Drive + Service Account</strong><br><span class="help">สำหรับ Google Workspace ที่มี Shared Drive และเพิ่ม Service Account เป็น Content Manager หรือ Manager ได้</span></span></label>
          <label class="status"><input type="radio" name="driveAuthMode" value="oauth" checked><span><strong>Google Drive ส่วนตัว (OAuth 2.0)</strong><br><span class="help">สำหรับ Gmail/Google Drive ทั่วไปที่เก็บไฟล์ใน My Drive ของเจ้าของบัญชี</span></span></label>
        </div>
      </div>
      <div id="driveOauthFields" class="hidden mb-3">
        <div class="grid2">
          <div>
            <label class="form-label" for="oauthClientId">Google OAuth Client ID</label>
            <input id="oauthClientId" class="form-control" placeholder="....apps.googleusercontent.com">
          </div>
          <div>
            <label class="form-label" for="oauthClientSecret">Google OAuth Client Secret</label>
            <input id="oauthClientSecret" class="form-control" type="password" autocomplete="off" placeholder="Google OAuth Client Secret">
          </div>
        </div>
        <div class="status mt-3">
          <i class="bi bi-link-45deg status-icon"></i>
          <div><div class="fw-semibold">Authorized Redirect URI</div><code id="oauthRedirectUri"></code><div class="help">นำ URL นี้ไปเพิ่มใน Google Cloud → APIs & Services → Credentials → OAuth 2.0 Client ID → Authorized redirect URIs</div></div>
        </div>
        <button id="connectDriveButton" type="button" class="btn btn-outline-light mt-3"><i class="bi bi-google me-2"></i>เชื่อมต่อบัญชี Google Drive</button>
        <div id="oauthStatus" class="help mt-2">ยังไม่ได้เชื่อมต่อบัญชี Google Drive</div>
      </div>
      <div class="grid2">
        <div>
          <label class="form-label" for="publicFolderId">โฟลเดอร์รูปสินค้า (Public) <span class="text-danger">*</span></label>
          <input id="publicFolderId" class="form-control" required placeholder="Drive Folder ID หรือ URL">
          <div class="help mt-1">รูปสินค้าและรูปหน้าร้านที่อนุญาตให้แสดงสาธารณะ</div>
        </div>
        <div>
          <label class="form-label" for="privateFolderId">โฟลเดอร์สลิป/เอกสาร (Private) <span class="text-danger">*</span></label>
          <input id="privateFolderId" class="form-control" required placeholder="Drive Folder ID หรือ URL">
          <div class="help mt-1">เก็บสลิปชำระเงินและเอกสารส่วนตัว ห้ามเปิดเป็นสาธารณะ</div>
        </div>
      </div>
      <div id="driveModeHelp" class="callout mt-3">โหมด Shared Drive: สร้าง Shared Drive ใน Google Workspace แล้วเพิ่ม Service Account เป็น Content Manager หรือ Manager จากนั้นสร้างโฟลเดอร์รูปสินค้าและโฟลเดอร์สลิปไว้ภายใน Shared Drive ระบบจะทดสอบอัปโหลด/ลบไฟล์ชั่วคราวและทดสอบการแชร์ Anyone ให้กับรูปสินค้าก่อนบันทึก</div>
    </section>

    <section class="panel">
      <div class="section-title"><span class="section-num">5</span> ค่าพื้นฐานของแพลตฟอร์ม</div>
      <div class="grid2">
        <div><label class="form-label" for="platformName">ชื่อแพลตฟอร์ม</label><input id="platformName" class="form-control" value="Mini Store"></div>
        <div><label class="form-label" for="appTimezone">เขตเวลา</label><select id="appTimezone" class="form-select"><option value="Asia/Yangon" selected>Asia/Yangon</option><option value="Asia/Bangkok">Asia/Bangkok</option><option value="Asia/Singapore">Asia/Singapore</option><option value="UTC">UTC</option></select></div>
        <div><label class="form-label" for="appCurrency">รหัสสกุลเงิน</label><input id="appCurrency" class="form-control" value="THB" maxlength="3"></div>
        <div><label class="form-label" for="appCurrencySymbol">สัญลักษณ์สกุลเงิน</label><input id="appCurrencySymbol" class="form-control" value="฿" maxlength="5"></div>
        <div><label class="form-label" for="defaultGp">ค่าคอมมิชชันเริ่มต้น (%)</label><input id="defaultGp" class="form-control" type="number" min="0" max="50" step="0.5" value="10"></div>
        <div><label class="form-label" for="minPayout">ยอดถอนขั้นต่ำ</label><input id="minPayout" class="form-control" type="number" min="0" step="0.01" value="100"></div>
      </div>
      <hr style="border-color:var(--line)">
      <div class="fw-semibold mb-3">ข้อมูลบัญชีรับชำระ (ไม่บังคับในขั้นตอนนี้)</div>
      <div class="grid2">
        <div><label class="form-label" for="bankName">ธนาคาร</label><input id="bankName" class="form-control" placeholder="ชื่อธนาคาร"></div>
        <div><label class="form-label" for="bankAccountName">ชื่อบัญชี</label><input id="bankAccountName" class="form-control" placeholder="ชื่อเจ้าของบัญชี"></div>
        <div><label class="form-label" for="bankAccountNo">เลขบัญชี</label><input id="bankAccountNo" class="form-control" placeholder="เลขบัญชี"></div>
        <div><label class="form-label" for="promptpayId">พร้อมเพย์</label><input id="promptpayId" class="form-control" placeholder="หมายเลขพร้อมเพย์"></div>
        <div class="grid-span"><label class="form-label" for="qrImageUrl">URL รูป QR (ถ้ามี)</label><input id="qrImageUrl" class="form-control" type="url" placeholder="https://..."></div>
      </div>
    </section>

    <section class="panel">
      <div class="actions">
        <div><div class="fw-semibold">ตรวจสอบและบันทึกการเชื่อมต่อ</div><div class="help">ระบบจะทดสอบ Google APIs, เตรียมตาราง และสั่ง Deploy ใหม่หลังบันทึกสำเร็จ</div></div>
        <button id="submitButton" class="btn btn-primary" type="submit"><i class="bi bi-plug me-2"></i>ตรวจสอบและเชื่อมต่อระบบ</button>
      </div>
      <div id="resultBox" class="hidden mt-3"></div>
    </section>
  </form>

  <footer class="text-center help mt-3">การตั้งค่านี้ใช้สำหรับเจ้าของแพลตฟอร์มเท่านั้น · ห้ามส่ง Service Account JSON หรือ Vercel Token ให้ผู้อื่น</footer>
</div>

<script>
let csrfToken='';
const $=id=>document.getElementById(id);
function showStatus(type,title,message){
 const icon=type==='good'?'bi-check-circle-fill':type==='bad'?'bi-exclamation-triangle-fill':'bi-info-circle-fill';
 $('currentStatus').className='status '+type;
 $('currentStatus').innerHTML='<i class="bi '+icon+' status-icon"></i><div><div class="fw-semibold"></div><div class="help"></div></div>';
 $('currentStatus').children[1].children[0].textContent=title;
 $('currentStatus').children[1].children[1].textContent=message;
}
async function parseResponse(response){
 let json={};try{json=await response.json()}catch(e){}
 if(!response.ok||!json.ok)throw new Error(json.message||'ไม่สามารถดำเนินการได้');
 return json.data??json;
}
const setupDraftKey='miniStoreSetupDraftV1';
function selectedDriveMode(){return document.querySelector('input[name="driveAuthMode"]:checked')?.value||'oauth'}
function updateDriveMode(){
 const oauth=selectedDriveMode()==='oauth';
 $('driveOauthFields').classList.toggle('hidden',!oauth);
 $('driveModeHelp').textContent=oauth
  ?'โหมด OAuth: สร้าง OAuth Client แบบ Web application ใน Google Cloud แล้วเพิ่ม Authorized Redirect URI ตาม URL ด้านบน โฟลเดอร์ทั้งสองต้องอยู่ใน Drive ของบัญชีที่คุณอนุญาต หรือแชร์ให้บัญชีนั้นเป็น Editor'
  :'โหมด Shared Drive: สร้าง Shared Drive ใน Google Workspace แล้วเพิ่ม Service Account เป็น Contributor/Content Manager จากนั้นสร้างโฟลเดอร์รูปสินค้าและโฟลเดอร์สลิปไว้ภายใน Shared Drive';
}
function saveSetupDraft(){
 const ids=['spreadsheetId','publicFolderId','privateFolderId','platformName','appTimezone','appCurrency','appCurrencySymbol','defaultGp','minPayout','bankName','bankAccountName','bankAccountNo','promptpayId','qrImageUrl','oauthClientId'];
 const draft={drive_mode:selectedDriveMode()};
 for(const id of ids) draft[id]=$(id).value;
 try{sessionStorage.setItem(setupDraftKey,JSON.stringify(draft))}catch(e){}
}
function restoreSetupDraft(){
 try{
  const draft=JSON.parse(sessionStorage.getItem(setupDraftKey)||'null');
  if(!draft)return;
  Object.keys(draft).forEach(key=>{if($(key))$(key).value=draft[key]??''});
  const radio=document.querySelector('input[name="driveAuthMode"][value="'+(draft.drive_mode||'oauth')+'"]');
  if(radio)radio.checked=true;
 }catch(e){}
}
const escapeHtml=value=>String(value??'').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
function safeDeploymentUrl(value){
 try{const url=new URL(String(value||''));return url.protocol==='https:'&&url.hostname.endsWith('.vercel.app')?url.href:''}
 catch{return ''}
}
async function boot(){
 restoreSetupDraft();
 updateDriveMode();
 $('oauthRedirectUri').textContent=window.location.origin+'/google-drive-oauth.php';
 const oauthResult=new URLSearchParams(window.location.search).get('drive_oauth');
 try{
  const init=await parseResponse(await fetch('api.php?action=init',{credentials:'same-origin'}));
  csrfToken=init.csrf||'';
  if(init.drive_oauth_connected){
   document.querySelector('input[name="driveAuthMode"][value="oauth"]').checked=true;
   $('oauthStatus').textContent='เชื่อมต่อ Google Drive แล้ว สามารถใช้โฟลเดอร์ใน My Drive ของบัญชีนี้ได้';
  }
  updateDriveMode();
  if(oauthResult==='connected'){$('oauthStatus').textContent='ยืนยันบัญชี Google Drive สำเร็จแล้ว กรุณากรอก Setup Token และ Vercel Access Token เพื่อบันทึกการเชื่อมต่อ'}
  else if(oauthResult==='denied'){$('oauthStatus').textContent='ยกเลิกการอนุญาต Google Drive'}
  else if(oauthResult==='error'){$('oauthStatus').textContent='เชื่อมต่อ Google Drive ไม่สำเร็จ กรุณาตรวจ OAuth Client และ Authorized Redirect URI'}
  if(oauthResult)history.replaceState({},document.title,window.location.pathname);
  const status=await parseResponse(await fetch('api.php?action=setup-status',{credentials:'same-origin'}));
  if(status.configured){
   const detail=status.has_users?'ฐานข้อมูลและ Drive เชื่อมต่อแล้ว ระบบมีบัญชีผู้ใช้แล้ว':'ฐานข้อมูลและ Drive เชื่อมต่อแล้ว เหลือสร้างบัญชีเจ้าของระบบครั้งแรก';
   showStatus('good','เชื่อมต่อฐานข้อมูลแล้ว',detail);
   $('currentStatus').insertAdjacentHTML('beforeend','<a class="result-link ms-auto" href="'+(status.has_users?'/':'/setup-admin.php')+'">'+(status.has_users?'กลับหน้าร้าน':'สร้างบัญชี Admin')+' <i class="bi bi-arrow-up-right"></i></a>');
  }else{
   const missing=(status.missing||[]).join(', ')||status.connection_message||'ตรวจสอบการเชื่อมต่อ Google';
   showStatus('warn','ยังตั้งค่าระบบไม่ครบ','ยังขาดหรือเชื่อมต่อไม่ได้: '+missing);
  }
 }catch(error){showStatus('bad','ตรวจสอบสถานะไม่ได้',error.message)}
}
$('serviceAccountFile').addEventListener('change',async event=>{
 const file=event.target.files?.[0];if(!file)return;
 if(file.size>150000){showStatus('bad','ไฟล์ใหญ่เกินไป','ไฟล์ JSON ต้องมีขนาดไม่เกิน 150 KB');event.target.value='';return}
 $('serviceAccountJson').value=await file.text();
 try{
  const parsed=JSON.parse($('serviceAccountJson').value);
  $('serviceAccountInfo').textContent='Service Account: '+(parsed.client_email||'ไม่พบ client_email')+' · Project: '+(parsed.project_id||'ไม่พบ project_id');
 }catch{$('serviceAccountInfo').textContent='อ่านไฟล์แล้ว แต่ JSON ยังไม่ถูกต้อง'}
});
$('serviceAccountJson').addEventListener('input',()=>{
 try{const p=JSON.parse($('serviceAccountJson').value);$('serviceAccountInfo').textContent='Service Account: '+(p.client_email||'ไม่พบ client_email')+' · Project: '+(p.project_id||'ไม่พบ project_id')}
 catch{$('serviceAccountInfo').textContent='กรุณาวาง JSON ให้ครบและถูกต้อง'}
});
document.querySelectorAll('[data-toggle]').forEach(button=>button.addEventListener('click',()=>{
 const field=$(button.dataset.toggle);field.type=field.type==='password'?'text':'password';
 button.innerHTML=field.type==='password'?'<i class="bi bi-eye"></i>':'<i class="bi bi-eye-slash"></i>';
}));
$('connectionForm').addEventListener('submit',async event=>{
 event.preventDefault();
 const jsonText=$('serviceAccountJson').value.trim();
 let account;
 try{account=JSON.parse(jsonText)}catch{showStatus('bad','Service Account JSON ไม่ถูกต้อง','ตรวจสอบเครื่องหมาย quote และ comma ใน JSON อีกครั้ง');return}
 if(!account.client_email||!account.private_key){showStatus('bad','Credential ไม่ครบ','ไฟล์ JSON ต้องมี client_email และ private_key');return}
 if($('publicFolderId').value.trim()===$('privateFolderId').value.trim()){showStatus('bad','เลือก Drive Folder แยกกัน','โฟลเดอร์รูปสินค้าและโฟลเดอร์สลิปต้องเป็นคนละโฟลเดอร์');return}
 const button=$('submitButton');button.disabled=true;button.innerHTML='<span class="spinner-border spinner-border-sm me-2"></span>กำลังทดสอบ Google และบันทึก Vercel…';$('connectionForm').classList.add('loading');$('resultBox').classList.add('hidden');
 try{
  const payload={
   setup_token:$('setupToken').value,
   vercel_token:$('vercelToken').value,
   google_service_account_json:jsonText,
   spreadsheet_id:$('spreadsheetId').value,
   drive_public_folder_id:$('publicFolderId').value,
   drive_private_folder_id:$('privateFolderId').value,
   drive_auth_mode:selectedDriveMode(),
   oauth_client_id:$('oauthClientId').value,
   app_base_url:window.location.origin,
   platform_name:$('platformName').value,
   app_timezone:$('appTimezone').value,
   app_currency:$('appCurrency').value,
   app_currency_symbol:$('appCurrencySymbol').value,
   default_gp_percent:$('defaultGp').value,
   min_payout_amount:$('minPayout').value,
   bank_name:$('bankName').value,
   bank_account_name:$('bankAccountName').value,
   bank_account_no:$('bankAccountNo').value,
   promptpay_id:$('promptpayId').value,
   qr_image_url:$('qrImageUrl').value
  };
  const data=await parseResponse(await fetch('api.php?action=configureGoogle',{
   method:'POST',credentials:'same-origin',
   headers:{'Content-Type':'application/json','X-CSRF-Token':csrfToken},
   body:JSON.stringify(payload)
  }));
  $('vercelToken').value='';$('serviceAccountJson').value='';$('serviceAccountFile').value='';$('setupToken').value='';$('oauthClientSecret').value='';sessionStorage.removeItem(setupDraftKey);
  $('serviceAccountInfo').textContent='Credential ถูกส่งไปบันทึกเป็น Sensitive Environment Variable แล้ว';
  const deploymentHref=safeDeploymentUrl(data.deployment_url);
  let html='<div class="status good"><i class="bi bi-check-circle-fill status-icon"></i><div><div class="fw-semibold">ตรวจสอบและบันทึกการเชื่อมต่อสำเร็จ</div><div class="help">Google Sheet: '+escapeHtml(data.spreadsheet_name||'เชื่อมต่อแล้ว')+' · สร้าง '+Number((data.created_tabs||[]).length)+' Sheet ใหม่ · ทั้งหมด '+Number(data.total_tabs||0)+' Sheet<br>Service Account: '+escapeHtml(data.service_account_email||'')+'<br>บันทึก Environment Variables: '+Number(data.environment_variables_saved||0)+'</div>'+(deploymentHref?'<div class="mt-2"><a class="result-link" target="_blank" rel="noopener" href="'+escapeHtml(deploymentHref)+'">เปิด Deployment ใหม่ <i class="bi bi-box-arrow-up-right"></i></a></div>':'')+(data.deployment_message?'<div class="help mt-2">'+escapeHtml(data.deployment_message)+'</div>':'')+'</div></div>';
  $('resultBox').innerHTML=html;$('resultBox').classList.remove('hidden');
  showStatus('good','บันทึกค่าเชื่อมต่อแล้ว','Vercel กำลัง Deploy เวอร์ชันใหม่ เมื่อสถานะ READY ให้เปิดหน้าแรกและสร้างบัญชีเจ้าของระบบ');
  if(deploymentHref){$('resultBox').insertAdjacentHTML('beforeend','<div class="status warn mt-3"><i class="bi bi-hourglass-split status-icon"></i><div><div class="fw-semibold">ขั้นตอนถัดไป: สร้างบัญชีเจ้าของระบบ</div><div class="help">หลัง Deployment ใหม่พร้อมใช้งาน ให้เปิด /setup-admin.php เพื่อสร้างบัญชี Admin ครั้งแรก</div><a class="result-link" href="/setup-admin.php">ไปหน้าสร้างบัญชีเจ้าของระบบ</a></div></div>')}
 }catch(error){
  showStatus('bad','ตั้งค่าการเชื่อมต่อไม่สำเร็จ',error.message);
  $('resultBox').innerHTML='<div class="status bad"><i class="bi bi-exclamation-triangle-fill status-icon"></i><div><div class="fw-semibold">ยังไม่สามารถบันทึกการตั้งค่าได้</div><div class="help"></div></div></div>';
  $('resultBox').children[0].children[1].children[1].textContent=error.message;
  $('resultBox').classList.remove('hidden');
 }finally{
  $('connectionForm').classList.remove('loading');button.disabled=false;button.innerHTML='<i class="bi bi-plug me-2"></i>ตรวจสอบและเชื่อมต่อระบบ';
 }
});
document.querySelectorAll('input[name="driveAuthMode"]').forEach(radio=>radio.addEventListener('change',updateDriveMode));
$('connectDriveButton').addEventListener('click',async()=>{
 const setupToken=$('setupToken').value.trim();
 const clientId=$('oauthClientId').value.trim();
 const clientSecret=$('oauthClientSecret').value.trim();
 if(!setupToken||!clientId||!clientSecret){$('oauthStatus').textContent='กรุณากรอก Setup Token, OAuth Client ID และ Client Secret ก่อน';return}
 if(!clientId.endsWith('.apps.googleusercontent.com')){$('oauthStatus').textContent='OAuth Client ID ไม่ถูกต้อง';return}
 saveSetupDraft();
 const button=$('connectDriveButton');button.disabled=true;button.innerHTML='<span class="spinner-border spinner-border-sm me-2"></span>กำลังเปิด Google Authorization…';
 try{
  const data=await parseResponse(await fetch('api.php?action=driveOAuthStart',{
   method:'POST',credentials:'same-origin',
   headers:{'Content-Type':'application/json','X-CSRF-Token':csrfToken},
   body:JSON.stringify({setup_token:setupToken,oauth_client_id:clientId,oauth_client_secret:clientSecret,app_base_url:window.location.origin})
  }));
  window.location.href=data.auth_url;
 }catch(error){
  $('oauthStatus').textContent=error.message;
  button.disabled=false;button.innerHTML='<i class="bi bi-google me-2"></i>เชื่อมต่อบัญชี Google Drive';
 }
});
boot();
</script>
</body>
</html>
