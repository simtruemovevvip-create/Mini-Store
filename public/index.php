<?php
declare(strict_types=1);
$root = dirname(__DIR__);
if (!is_file($root . '/app/bootstrap.php') || !is_file($root . '/vendor/autoload.php')) {
    http_response_code(503);
    echo '<h1>Mini-Store is not installed</h1><p>Upload the project, run Composer and follow README.md.</p>';
    exit;
}
require_once $root . '/app/bootstrap.php';

// First-run guard: the Sheets backend can be either Google Apps Script or
// the legacy direct Google API integration. Drive uploads remain separately
// configured through the same signed Apps Script bridge or legacy Google API credentials.
$sheetsBackend = strtolower((string)AppConfig::get('GOOGLE_SHEETS_BACKEND', 'google_api'));
$serviceAccount = (string)AppConfig::get('GOOGLE_SERVICE_ACCOUNT_JSON', '');
$serviceAccountReady = $serviceAccount !== '' && is_file($serviceAccount);
if ($sheetsBackend === 'apps_script') {
    $googleReady = (string)AppConfig::get('GOOGLE_APPS_SCRIPT_URL', '') !== ''
        && strlen((string)AppConfig::get('GOOGLE_APPS_SCRIPT_SECRET', '')) >= 32
        && (string)AppConfig::get('GOOGLE_SPREADSHEET_ID', '') !== '';
} else {
    $googleReady = $serviceAccountReady && (string)AppConfig::get('GOOGLE_SPREADSHEET_ID', '') !== '';
}
$driveBackend = strtolower((string)AppConfig::get(
    'GOOGLE_DRIVE_BACKEND',
    $sheetsBackend === 'apps_script' ? 'apps_script' : 'google_api'
));
if ($driveBackend === 'apps_script') {
    $driveReady = false;
    if ($googleReady) {
        try {
            $bridgeStatus = (new SheetsStore())->ping();
            $googleReady = !empty($bridgeStatus['spreadsheetId']);
            $driveReady = !empty($bridgeStatus['driveConfigured']);
        } catch (Throwable $connectionError) {
            $googleReady = false;
            $driveReady = false;
        }
    }
} else {
    $driveAuthMode = (string)AppConfig::get('GOOGLE_DRIVE_AUTH_MODE', 'service_account');
    $driveOAuthReady = $driveAuthMode !== 'oauth' || (
        (string)AppConfig::get('GOOGLE_DRIVE_OAUTH_CLIENT_ID', '') !== ''
        && (string)AppConfig::get('GOOGLE_DRIVE_OAUTH_CLIENT_SECRET', '') !== ''
        && (string)AppConfig::get('GOOGLE_DRIVE_OAUTH_REFRESH_TOKEN', '') !== ''
    );
    $driveCredentialReady = $driveAuthMode === 'oauth' ? $driveOAuthReady : $serviceAccountReady;
    $driveReady = (string)AppConfig::get('DRIVE_PUBLIC_FOLDER_ID', '') !== ''
        && (string)AppConfig::get('DRIVE_PRIVATE_FOLDER_ID', '') !== ''
        && $driveCredentialReady;
}
if (!$googleReady || !$driveReady) {
    header('Location: /setup.php', true, 302);
    exit;
}
?><!doctype html>
<html lang="th" data-bs-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0d1117">
<title><?= htmlspecialchars(AppConfig::get('PLATFORM_NAME','Mini Store'), ENT_QUOTES, 'UTF-8') ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<style>
:root{--bg:#0d1117;--surface:#161b22;--surface2:#1d2632;--text:#e7ebf2;--muted:#9aa6b2;--line:#293442;--primary:#6d8cff;--primary2:#536fe0;--success:#2fbf83;--warning:#f0b44b;--danger:#ef6b72;--shadow:0 12px 34px rgba(0,0,0,.18)}
[data-bs-theme=light]{--bg:#f4f6fa;--surface:#fff;--surface2:#e7ebf2;--text:#1f2937;--muted:#64748b;--line:#dce3ec;--shadow:0 12px 34px rgba(25,45,75,.08)}
*{box-sizing:border-box}body{font-family:'Prompt',sans-serif;background:var(--bg);color:var(--text);min-height:100vh}a{color:inherit;text-decoration:none}.app-shell{max-width:1600px;margin:auto;padding:18px 22px 100px}.topbar{height:70px;padding:10px 16px;background:var(--surface);border:1px solid var(--line);border-radius:20px;display:flex;align-items:center;gap:14px;box-shadow:var(--shadow);position:sticky;top:12px;z-index:100}.brand{font-weight:700;font-size:1.2rem;display:flex;align-items:center;gap:10px;white-space:nowrap}.brand-mark{width:38px;height:38px;border-radius:13px;display:grid;place-items:center;background:linear-gradient(135deg,#718cff,#9c79ec);color:white}.top-search{max-width:540px;flex:1;position:relative}.top-search input{background:var(--bg);border:1px solid var(--line);border-radius:12px;padding:10px 14px 10px 40px;color:var(--text);width:100%;outline:none}.top-search i{position:absolute;left:14px;top:11px;color:var(--muted)}.icon-btn{border:1px solid var(--line);background:var(--surface2);color:var(--text);width:40px;height:40px;border-radius:12px;display:grid;place-items:center}.user-pill{display:flex;align-items:center;gap:9px;padding:5px 10px 5px 5px;border-radius:14px;background:var(--surface2);font-size:.86rem}.avatar{width:32px;height:32px;border-radius:11px;background:#596fd0;color:#fff;display:grid;place-items:center}.content-layout{display:grid;grid-template-columns:230px minmax(0,1fr);gap:22px;margin-top:22px}.sidebar{background:var(--surface);border:1px solid var(--line);border-radius:20px;padding:16px;height:calc(100vh - 126px);min-height:500px;position:sticky;top:104px}.side-label{color:var(--muted);font-size:.72rem;font-weight:600;letter-spacing:.08em;padding:10px 12px}.side-link{width:100%;border:0;background:transparent;color:var(--muted);padding:11px 12px;border-radius:12px;display:flex;align-items:center;gap:12px;text-align:left;margin:2px 0;font-size:.9rem}.side-link:hover,.side-link.active{background:rgba(109,140,255,.14);color:var(--primary)}.main-panel{min-width:0}.hero{background:linear-gradient(115deg,#273a72,#6456a8);border-radius:22px;padding:28px 30px;color:white;position:relative;overflow:hidden}.hero:after{content:'✦';font-size:180px;position:absolute;right:7%;top:-62px;color:rgba(255,255,255,.09)}.hero p{color:rgba(255,255,255,.76);max-width:620px}.section-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:26px 0 14px}.section-head h4{font-size:1.12rem;font-weight:600;margin:0}.muted{color:var(--muted)}.cardx{background:var(--surface);border:1px solid var(--line);border-radius:18px;box-shadow:var(--shadow)}.product-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}.product-card{overflow:hidden;transition:.2s}.product-card:hover{transform:translateY(-3px);border-color:rgba(109,140,255,.5)}.product-image{height:180px;background:var(--surface2);display:grid;place-items:center;overflow:hidden}.product-image img{width:100%;height:100%;object-fit:cover}.product-info{padding:14px}.product-title{font-weight:500;min-height:48px}.price{color:var(--primary);font-weight:700;font-size:1.1rem}.pill{font-size:.72rem;border-radius:20px;padding:4px 9px;background:var(--surface2);color:var(--muted)}.btn-primary{background:var(--primary2);border-color:var(--primary2)}.btn-primary:hover{background:#405dc9;border-color:#405dc9}.form-control,.form-select{background:var(--bg);border-color:var(--line);color:var(--text);border-radius:11px}.form-control:focus,.form-select:focus{background:var(--bg);color:var(--text);border-color:var(--primary);box-shadow:0 0 0 .2rem rgba(109,140,255,.15)}.form-control::placeholder{color:var(--muted)}.modal-content{background:var(--surface);color:var(--text);border:1px solid var(--line);border-radius:20px}.modal-header,.modal-footer{border-color:var(--line)}.btn-close{filter:invert(1)}[data-bs-theme=light] .btn-close{filter:none}.stat-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.stat-card{padding:18px}.stat-icon{width:42px;height:42px;border-radius:13px;background:rgba(109,140,255,.14);color:var(--primary);display:grid;place-items:center;font-size:1.2rem}.stat-value{font-size:1.55rem;font-weight:700;margin-top:12px}.table-wrap{overflow:auto}.table{--bs-table-bg:transparent;--bs-table-color:var(--text);--bs-table-border-color:var(--line);margin:0;white-space:nowrap}.table thead th{font-size:.78rem;color:var(--muted);font-weight:500}.badge-status{font-size:.74rem;padding:6px 9px;border-radius:20px;background:var(--surface2);color:var(--muted)}.badge-status.good{background:rgba(47,191,131,.14);color:var(--success)}.badge-status.wait{background:rgba(240,180,75,.14);color:var(--warning)}.badge-status.bad{background:rgba(239,107,114,.14);color:var(--danger)}.empty{padding:50px 20px;text-align:center;color:var(--muted)}.bottom-nav{display:none}.loading{position:fixed;inset:0;z-index:2000;background:rgba(0,0,0,.30);backdrop-filter:blur(2px);display:none;place-items:center}.loading.show{display:grid}.spinner-border{color:var(--primary)}.category-chip{border:1px solid var(--line);background:var(--surface);color:var(--muted);border-radius:99px;padding:7px 14px;font-size:.84rem}.category-chip.active{border-color:var(--primary);color:var(--primary);background:rgba(109,140,255,.12)}.table-actions{display:flex;gap:6px}.mobile-only{display:none}
@media(max-width:1100px){.product-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:820px){.app-shell{padding:10px 12px 90px}.content-layout{grid-template-columns:1fr}.sidebar{display:none}.topbar{top:6px;height:62px;padding:8px 10px;border-radius:16px}.top-search{max-width:none}.user-pill .user-meta{display:none}.brand span:last-child{display:none}.product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.product-image{height:145px}.hero{padding:22px}.bottom-nav{display:flex;position:fixed;z-index:150;bottom:10px;left:10px;right:10px;background:var(--surface);border:1px solid var(--line);border-radius:18px;padding:8px;justify-content:space-around;box-shadow:var(--shadow)}.bottom-nav button{border:0;background:none;color:var(--muted);display:grid;gap:2px;justify-items:center;font-size:.68rem}.bottom-nav button i{font-size:1.2rem}.bottom-nav button.active{color:var(--primary)}.mobile-only{display:block}.stat-card{padding:13px}.stat-value{font-size:1.25rem}}
@media(max-width:420px){.product-title{font-size:.84rem}.product-info{padding:10px}.product-image{height:125px}.top-search input{font-size:.84rem}.brand-mark{width:34px;height:34px}.icon-btn{width:36px;height:36px}}
</style>
</head>
<body>
<div class="app-shell">
<header class="topbar">
  <a class="brand" href="#" onclick="go('store');return false"><span class="brand-mark"><i class="bi bi-bag-heart-fill"></i></span><span id="brandName">Mini Store</span></a>
  <div class="top-search"><i class="bi bi-search"></i><input id="globalSearch" placeholder="ค้นหาสินค้า ร้านค้า..." oninput="searchProducts(this.value)"></div>
  <button class="icon-btn" title="ภาษา" onclick="toggleLanguage()"><i class="bi bi-translate"></i></button>
  <button class="icon-btn" title="เปลี่ยนธีม" onclick="toggleTheme()"><i class="bi bi-moon-stars" id="themeIcon"></i></button>
  <button class="icon-btn" title="การแจ้งเตือน" onclick="openNotifications()"><i class="bi bi-bell"></i></button>
  <button class="icon-btn position-relative" title="ตะกร้า" onclick="openCart()"><i class="bi bi-cart3"></i><span id="cartCount" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">0</span></button>
  <div id="profileArea"><button class="btn btn-primary btn-sm rounded-3 px-3" onclick="showAuth()">เข้าสู่ระบบ</button></div>
</header>

<div class="content-layout">
  <aside class="sidebar" id="sidebar">
    <div class="side-label">MENU</div>
    <div id="sideLinks">
      <button class="side-link active" onclick="go('store')"><i class="bi bi-shop"></i>หน้าร้านค้า</button>
    </div>
    <div class="side-label mt-3">ACCOUNT</div>
    <button class="side-link" onclick="showAuth()"><i class="bi bi-person-circle"></i>บัญชีผู้ใช้</button>
  </aside>
  <main class="main-panel" id="view">
    <div class="hero">
      <div class="pill bg-white bg-opacity-25 text-white border-0 mb-3">MULTI-VENDOR MARKETPLACE</div>
      <h2 class="fw-semibold">ค้นพบสินค้าที่ใช่ ในที่เดียว</h2>
      <p class="mb-0">เลือกซื้อสินค้าจากร้านค้าหลากหลาย พร้อมติดตามคำสั่งซื้อได้ง่าย ๆ</p>
    </div>
    <div class="section-head"><h4>เลือกซื้อสินค้า</h4></div>
    <div id="categoryList" class="d-flex gap-2 flex-wrap mb-3"></div>
    <div id="productGrid" class="product-grid"></div>
  </main>
</div>
<nav class="bottom-nav" id="bottomNav"><button class="active" onclick="go('store')"><i class="bi bi-house"></i>หน้าร้าน</button></nav>
</div>

<div class="loading" id="loading"><div class="spinner-border" role="status"></div></div>

<div class="modal fade" id="authModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="authTitle">เข้าสู่ระบบ</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
<div class="d-flex gap-2 mb-3"><button class="btn btn-sm btn-primary" id="loginTab" onclick="authMode='login';renderAuthMode()">เข้าสู่ระบบ</button><button class="btn btn-sm btn-outline-secondary" id="registerTab" onclick="authMode='register';renderAuthMode()">สมัครสมาชิก</button></div>
<form id="authForm" onsubmit="submitAuth(event)">
<div id="registerFields" class="d-none">
<label class="form-label">ชื่อที่แสดง</label><input name="name" class="form-control mb-3" required>
<label class="form-label">สมัครเป็น</label><select name="account_type" id="accountType" class="form-select mb-3" onchange="document.getElementById('shopFields').classList.toggle('d-none',this.value!=='vendor')"><option value="customer">ลูกค้า</option><option value="vendor">ร้านค้า / Vendor</option></select>
<div id="shopFields" class="d-none"><label class="form-label">ชื่อร้านค้า</label><input name="shop_name" class="form-control mb-3"><label class="form-label">รายละเอียดร้าน</label><textarea name="shop_description" class="form-control mb-3"></textarea></div>
</div>
<label class="form-label">อีเมล</label><input type="email" name="email" class="form-control mb-3" required>
<label class="form-label">รหัสผ่าน</label><input type="password" name="password" class="form-control mb-2" minlength="10" required>
<div class="small muted" id="passwordHint">กรุณากรอกอีเมลและรหัสผ่าน</div>
<button class="btn btn-primary w-100 mt-3" type="submit" id="authSubmit">เข้าสู่ระบบ</button>
</form>
</div></div></div></div>

<div class="modal fade" id="cartModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">ตะกร้าสินค้า</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body" id="cartBody"></div>
<div class="modal-footer"><div class="me-auto fw-semibold" id="cartTotal">รวม ฿0.00</div><button class="btn btn-primary" onclick="checkout()">ดำเนินการชำระเงิน</button></div>
</div></div></div>

<div class="modal fade" id="checkoutModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">ชำระเงิน</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
<div class="cardx p-3 mb-3"><div class="muted small">ยอดชำระรวม</div><div class="fs-3 fw-bold" id="checkoutTotal">฿0.00</div></div>
<div class="cardx p-3 mb-3" id="paymentInstructions"><div class="fw-semibold mb-2">บัญชีรับชำระของแพลตฟอร์ม</div><div class="small muted">ผู้ดูแลระบบยังไม่ได้ตั้งค่าบัญชีรับเงิน กรุณาติดต่อแพลตฟอร์มก่อนโอนเงิน</div></div>
<label class="form-label">ที่อยู่จัดส่ง</label><textarea id="shippingAddress" class="form-control mb-3" rows="2" readonly></textarea>
<label class="form-label">สลิปโอนเงิน</label><input type="file" id="paymentSlip" class="form-control" accept="image/png,image/jpeg,image/webp">
<div id="checkoutRef" class="small muted mt-2"></div>
</div>
<div class="modal-footer"><button class="btn btn-outline-secondary" data-bs-dismiss="modal">ปิด</button><button class="btn btn-primary" id="payButton" onclick="submitPayment()">ยืนยันและส่งสลิป</button></div>
</div></div></div>

<div class="modal fade" id="productModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="productModalTitle">เพิ่มสินค้า</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><form id="productForm">
<input type="hidden" name="product_id">
<label class="form-label">ชื่อสินค้า</label><input name="name" class="form-control mb-3" required>
<label class="form-label">หมวดหมู่</label><input name="category" class="form-control mb-3" value="ทั่วไป">
<label class="form-label">รายละเอียด</label><textarea name="description" class="form-control mb-3"></textarea>
<div class="row"><div class="col"><label class="form-label">ราคา</label><input name="price" type="number" min=".01" step=".01" class="form-control mb-3" required></div><div class="col"><label class="form-label">สต็อก</label><input name="stock" type="number" min="0" step="1" class="form-control mb-3" required></div></div>
<label class="form-label">รูปสินค้า</label><input name="image" type="file" accept="image/png,image/jpeg,image/webp" class="form-control mb-3">
<button class="btn btn-primary w-100" type="submit">บันทึกสินค้า</button>
</form></div></div></div></div>

<div class="modal fade" id="payoutModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">ขอถอนเงิน</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><form id="payoutForm"><label class="form-label">จำนวนเงิน</label><input type="number" name="amount" step=".01" min="1" class="form-control mb-3" required><label class="form-label">บัญชีธนาคาร / ชื่อบัญชี</label><textarea name="bank_info" class="form-control mb-3" required></textarea><button class="btn btn-primary w-100">ส่งคำขอถอนเงิน</button></form></div>
</div></div></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
const API='api.php';
let csrf='', currentUser=null, products=[], categories=[], cart={}, activeCheckout=null, authMode='login', activeCategory='', language='th';
const currencySymbol='<?= htmlspecialchars(AppConfig::get('APP_CURRENCY_SYMBOL','฿'), ENT_QUOTES, 'UTF-8') ?>';
const money=v=>currencySymbol+Number(v||0).toLocaleString('th-TH',{minimumFractionDigits:2,maximumFractionDigits:2});
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const modal=id=>bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
function loading(on){document.getElementById('loading').classList.toggle('show',!!on)}
async function callApi(action,data=null,method='POST',isForm=false){
  const url=method==='GET'?API+'?'+new URLSearchParams({action,...(data||{})}):API+'?action='+encodeURIComponent(action);
  const options={method,credentials:'same-origin',headers:{}};
  if(method!=='GET'){options.headers['X-CSRF-Token']=csrf;if(isForm)options.body=data;else{options.headers['Content-Type']='application/json';options.body=JSON.stringify(data||{})}}
  const response=await fetch(url,options);let result={};try{result=await response.json()}catch(e){}
  if(!response.ok||!result.ok)throw new Error(result.message||'เกิดข้อผิดพลาด');
  return result.data??result;
}
async function safe(fn){loading(true);try{return await fn()}catch(e){await Swal.fire({icon:'error',title:'ไม่สำเร็จ',text:e.message||'เกิดข้อผิดพลาด'});return null}finally{loading(false)}}
function toast(message,icon='success'){Swal.fire({toast:true,position:'top-end',icon,title:message,showConfirmButton:false,timer:2600})}
async function openNotifications(){if(!currentUser){showAuth();return}const rows=await safe(()=>callApi('notifications'));if(!rows)return;const html=rows.length?rows.slice().reverse().map(n=>'<div class="text-start border-bottom py-2" style="border-color:var(--line)!important"><div class="fw-semibold">'+esc(n.title)+'</div><div class="small">'+esc(n.message)+'</div><div class="small muted">'+esc(n.created_at)+'</div></div>').join(''):'<div class="muted">ไม่มีการแจ้งเตือน</div>';Swal.fire({title:'การแจ้งเตือน',html,width:520,confirmButtonText:'ปิด'})}
function toggleTheme(){const root=document.documentElement;const next=root.getAttribute('data-bs-theme')==='dark'?'light':'dark';root.setAttribute('data-bs-theme',next);localStorage.setItem('mini-theme',next);document.getElementById('themeIcon').className=next==='dark'?'bi bi-moon-stars':'bi bi-sun'}
function toggleLanguage(){language=language==='th'?'en':'th';toast(language==='th'?'เปลี่ยนภาษาไทยแล้ว':'Language preference set to English');}
function showAuth(){authMode='login';renderAuthMode();modal('authModal').show()}
function renderAuthMode(){const login=authMode==='login';document.getElementById('authTitle').textContent=login?'เข้าสู่ระบบ':'สมัครสมาชิก';document.getElementById('registerFields').classList.toggle('d-none',login);document.getElementById('loginTab').className=login?'btn btn-sm btn-primary':'btn btn-sm btn-outline-secondary';document.getElementById('registerTab').className=!login?'btn btn-sm btn-primary':'btn btn-sm btn-outline-secondary';document.getElementById('authSubmit').textContent=login?'เข้าสู่ระบบ':'สร้างบัญชี';}
async function submitAuth(ev){ev.preventDefault();const form=new FormData(ev.target);const data=Object.fromEntries(form.entries());const result=await safe(()=>callApi(authMode==='login'?'login':'register',data));if(!result)return;if(authMode==='login'){currentUser=result.user;modal('authModal').hide();renderShell();await loadRoleHome();toast('เข้าสู่ระบบสำเร็จ')}else{modal('authModal').hide();toast(result.message||'สมัครสมาชิกสำเร็จ')}}
async function logout(){const result=await safe(()=>callApi('logout',{}));if(result){currentUser=null;renderShell();go('store');toast('ออกจากระบบแล้ว')}}
function renderShell(){
 const profile=document.getElementById('profileArea');
 if(currentUser){profile.innerHTML='<div class="user-pill"><div class="avatar">'+esc((currentUser.name||'U').slice(0,1).toUpperCase())+'</div><div class="user-meta"><div class="fw-semibold">'+esc(currentUser.name)+'</div><div class="small muted">'+esc(roleName(currentUser.role))+'</div></div><button class="btn btn-sm btn-link text-danger ms-1" onclick="logout()" title="ออกจากระบบ"><i class="bi bi-box-arrow-right"></i></button></div>'}
 else profile.innerHTML='<button class="btn btn-primary btn-sm rounded-3 px-3" onclick="showAuth()">เข้าสู่ระบบ</button>';
 let links=[['store','bi-shop','หน้าร้านค้า']];
 if(currentUser?.role==='customer')links.push(['orders','bi-receipt','คำสั่งซื้อ']);
 if(currentUser?.role==='vendor')links.push(['dashboard','bi-grid','ภาพรวมร้าน'],['products','bi-box-seam','จัดการสินค้า'],['vendorOrders','bi-truck','จัดการออเดอร์'],['wallet','bi-wallet2','การเงิน']);
 if(currentUser?.role==='admin')links.push(['dashboard','bi-speedometer2','Dashboard'],['shops','bi-shop-window','จัดการร้านค้า'],['payments','bi-credit-card','ตรวจสอบสลิป'],['adminOrders','bi-receipt','ออเดอร์ทั้งหมด'],['payouts','bi-cash-coin','คำขอถอนเงิน']);
 const html='<div class="side-label">WORKSPACE</div>'+links.map((l,i)=>'<button class="side-link '+(i===0?'active':'')+'" data-page="'+l[0]+'" onclick="go(\''+l[0]+'\')"><i class="bi '+l[1]+'"></i>'+l[2]+'</button>').join('');
 document.getElementById('sideLinks').innerHTML=html;
 document.getElementById('bottomNav').innerHTML=links.slice(0,4).map((l,i)=>'<button class="'+(i===0?'active':'')+'" onclick="go(\''+l[0]+'\')"><i class="bi '+l[1]+'"></i>'+l[2]+'</button>').join('');
}
function roleName(role){return {admin:'เจ้าของระบบ',vendor:'ร้านค้า',customer:'ลูกค้า'}[role]||role}
function go(page){document.querySelectorAll('.side-link').forEach(b=>b.classList.toggle('active',b.dataset.page===page));document.querySelectorAll('.bottom-nav button').forEach(b=>b.classList.remove('active'));if(page==='store')renderStore();else loadPage(page)}
async function init(){
 const theme=localStorage.getItem('mini-theme')||'dark';document.documentElement.setAttribute('data-bs-theme',theme);
 document.getElementById('themeIcon').className=theme==='dark'?'bi bi-moon-stars':'bi bi-sun';
 const initData=await callApi('init',null,'GET');csrf=initData.csrf;currentUser=initData.user;document.getElementById('brandName').textContent=initData.platform.name;
 const pay=initData.payment||{};
 document.getElementById('paymentInstructions').innerHTML='<div class="fw-semibold mb-2">บัญชีรับชำระของแพลตฟอร์ม</div><div class="small">ธนาคาร: '+esc(pay.bank_name||'-')+'</div><div class="small">ชื่อบัญชี: '+esc(pay.account_name||'-')+'</div><div class="small">เลขบัญชี: <strong>'+esc(pay.account_no||'-')+'</strong></div><div class="small">พร้อมเพย์: <strong>'+esc(pay.promptpay_id||'-')+'</strong></div>'+(pay.qr_image_url?'<img src="'+esc(pay.qr_image_url)+'" alt="Payment QR" style="max-width:190px;width:100%;margin-top:12px;border-radius:12px">':'')+'<div class="small muted mt-2">กรุณาตรวจสอบยอดเงินก่อนโอน และแนบสลิปเพื่อให้ Admin ตรวจสอบ</div>';
 renderShell();await loadStore();
}
async function loadStore(){await safe(async()=>{products=await callApi('products',{},'GET');categories=await callApi('categories',{},'GET');renderStore()})}
function renderStore(){
 const catHtml=['ทั้งหมด',...categories.map(c=>c.name)].map(c=>'<button class="category-chip '+((activeCategory===''&&c==='ทั้งหมด')||activeCategory===c?'active':'')+'" onclick="filterCategory('+JSON.stringify(c==='ทั้งหมด'?'':c)+')">'+esc(c)+'</button>').join('');
 document.getElementById('categoryList').innerHTML=catHtml;
 const grid=document.getElementById('productGrid');
 if(!products.length){grid.innerHTML='<div class="cardx empty" style="grid-column:1/-1"><i class="bi bi-bag fs-1"></i><div class="mt-2">ยังไม่มีสินค้าในร้านค้า</div></div>';return}
 grid.innerHTML=products.map(p=>'<article class="cardx product-card"><div class="product-image">'+(p.image_url?'<img src="'+esc(p.image_url)+'" alt="'+esc(p.name)+'">':'<i class="bi bi-image fs-1 muted"></i>')+'</div><div class="product-info"><div class="small muted mb-1">'+esc(p.shop_name)+'</div><div class="product-title">'+esc(p.name)+'</div><div class="d-flex justify-content-between align-items-center mt-2"><span class="price">'+money(p.price)+'</span><span class="pill">คงเหลือ '+esc(p.stock)+'</span></div><button class="btn btn-primary btn-sm w-100 rounded-3 mt-3" '+(Number(p.stock)<1?'disabled':'')+' onclick="addCart('+JSON.stringify(p.product_id)+')"><i class="bi bi-cart-plus me-1"></i>เพิ่มลงตะกร้า</button></div></article>').join('');
}
function filterCategory(cat){activeCategory=cat;loadStoreFilter()}
async function loadStoreFilter(){const search=document.getElementById('globalSearch').value;const params={q:search,category:activeCategory};const data=await safe(()=>callApi('products',params,'GET'));if(data){products=data;renderStore()}}
let searchTimer;function searchProducts(){clearTimeout(searchTimer);searchTimer=setTimeout(loadStoreFilter,250)}
function addCart(id){const p=products.find(x=>x.product_id===id);if(!p)return;cart[id]=(cart[id]||0)+1;renderCartCount();toast('เพิ่มลงตะกร้าแล้ว')}
function renderCartCount(){document.getElementById('cartCount').textContent=Object.values(cart).reduce((a,b)=>a+b,0)}
function openCart(){
 const lines=Object.entries(cart).map(([id,qty])=>({p:products.find(p=>p.product_id===id),qty})).filter(x=>x.p);
 const total=lines.reduce((s,x)=>s+Number(x.p.price)*x.qty,0);
 document.getElementById('cartBody').innerHTML=lines.length?lines.map(x=>'<div class="d-flex align-items-center gap-3 border-bottom py-3" style="border-color:var(--line)!important"><div class="flex-grow-1"><div class="fw-semibold">'+esc(x.p.name)+'</div><div class="muted small">'+money(x.p.price)+' × '+x.qty+'</div></div><div class="btn-group btn-group-sm"><button class="btn btn-outline-secondary" onclick="changeQty('+JSON.stringify(x.p.product_id)+',-1)">−</button><button class="btn btn-outline-secondary" disabled>'+x.qty+'</button><button class="btn btn-outline-secondary" onclick="changeQty('+JSON.stringify(x.p.product_id)+',1)">+</button></div><button class="btn btn-sm btn-link text-danger" onclick="removeCart('+JSON.stringify(x.p.product_id)+')"><i class="bi bi-trash"></i></button></div>').join(''):'<div class="empty">ยังไม่มีสินค้าในตะกร้า</div>';
 document.getElementById('cartTotal').textContent='รวม '+money(total);modal('cartModal').show();
}
function changeQty(id,delta){cart[id]=Math.max(0,(cart[id]||0)+delta);if(!cart[id])delete cart[id];renderCartCount();openCart()}
function removeCart(id){delete cart[id];renderCartCount();openCart()}
async function checkout(){
 if(!Object.keys(cart).length){toast('กรุณาเลือกสินค้าก่อน','warning');return}
 if(!currentUser){modal('cartModal').hide();showAuth();return}
 if(currentUser.role!=='customer'){toast('กรุณาเข้าสู่ระบบด้วยบัญชีลูกค้า','warning');return}
 const items=Object.entries(cart).map(([product_id,quantity])=>({product_id,quantity}));
 const requestKey=crypto.randomUUID?crypto.randomUUID():String(Date.now())+Math.random();
 const {value:address}=await Swal.fire({title:'ที่อยู่จัดส่ง',input:'textarea',inputPlaceholder:'ชื่อผู้รับ เบอร์โทร และที่อยู่จัดส่ง',showCancelButton:true,confirmButtonText:'ดำเนินการต่อ',cancelButtonText:'ยกเลิก',inputValidator:v=>!v||!v.trim()?'กรุณากรอกที่อยู่จัดส่ง':undefined});
 if(!address)return;
 const result=await safe(()=>callApi('checkout',{items,shipping_address:address.trim(),request_key:requestKey}));
 if(!result)return;
 activeCheckout=result;document.getElementById('checkoutTotal').textContent=money(result.total_amount);document.getElementById('checkoutRef').textContent='Checkout ID: '+result.checkout_id;
 modal('cartModal').hide();document.getElementById('shippingAddress').value=address.trim();modal('checkoutModal').show();
}
async function submitPayment(){
 if(!activeCheckout)return;
 const file=document.getElementById('paymentSlip').files[0];
 if(!file){toast('กรุณาแนบสลิปโอนเงิน','warning');return}
 const form=new FormData();form.append('checkout_id',activeCheckout.checkout_id);form.append('slip',file);
 const result=await safe(()=>callApi('uploadSlip',form,'POST',true));if(!result)return;
 modal('checkoutModal').hide();cart={};renderCartCount();document.getElementById('paymentSlip').value='';toast(result.message||'ส่งสลิปแล้ว');await loadPage('orders');
}
async function loadRoleHome(){if(currentUser?.role==='customer')go('store');else go('dashboard')}
async function loadPage(page){await safe(async()=>{
 const view=document.getElementById('view');
 if(page==='dashboard'){const d=await callApi('dashboard');return renderDashboard(d)}
 if(page==='products'){const d=await callApi('vendorProducts');return renderVendorProducts(d)}
 if(page==='vendorOrders'){const d=await callApi('vendorOrders');return renderOrders(d,true)}
 if(page==='orders'){const d=await callApi('customerOrders');return renderOrders(d,false)}
 if(page==='wallet'){const d=await callApi('vendorWallet');return renderWallet(d)}
 if(page==='shops'){const d=await callApi('adminShops');return renderAdminShops(d)}
 if(page==='payments'){const d=await callApi('adminPayments');return renderAdminPayments(d)}
 if(page==='adminOrders'){const d=await callApi('adminOrders');return renderOrders(d,false,true)}
 if(page==='payouts'){const d=await callApi('adminPayouts');return renderAdminPayouts(d)}
 view.innerHTML='<div class="cardx empty">ไม่พบหน้าที่ต้องการ</div>';
})}
function pageTitle(title,subtitle=''){return '<div class="section-head mt-1"><div><h4>'+title+'</h4><div class="small muted">'+subtitle+'</div></div></div>'}
function metric(label,value,icon){return '<div class="cardx stat-card"><div class="stat-icon"><i class="bi '+icon+'"></i></div><div class="stat-value">'+esc(value)+'</div><div class="small muted">'+label+'</div></div>'}
function renderDashboard(d){
 const m=d.metrics||{};let cards='';
 if(currentUser.role==='admin')cards=metric('ยอดขายรวม',money(m.sales),'bi-graph-up')+metric('ค่า GP',money(m.gp),'bi-percent')+metric('ร้านค้าที่เปิดใช้งาน',m.shops||0,'bi-shop')+metric('รอตรวจสอบสลิป',m.pending_payments||0,'bi-receipt');
 else if(currentUser.role==='vendor')cards=metric('ออเดอร์ทั้งหมด',m.orders||0,'bi-receipt')+metric('รอจัดส่ง',m.to_ship||0,'bi-truck')+metric('ยอดขายรวม',money(m.sales),'bi-currency-exchange')+metric('ยอดถอนได้',money(m.available),'bi-wallet2');
 else cards=metric('ออเดอร์ทั้งหมด',m.orders||0,'bi-receipt')+metric('รับสินค้าแล้ว',m.completed||0,'bi-check-circle');
 document.getElementById('view').innerHTML=pageTitle(currentUser.role==='admin'?'Dashboard เจ้าของระบบ':currentUser.role==='vendor'?'Dashboard ร้านค้า':'Dashboard ลูกค้า','ภาพรวมการดำเนินงาน')+'<div class="stat-grid">'+cards+'</div>'+(d.shop?'<div class="cardx p-3 mt-3"><div class="fw-semibold">'+esc(d.shop.shop_name)+'</div><span class="badge-status '+(d.shop.status==='active'?'good':'wait')+'">'+esc(d.shop.status)+'</span><div class="small muted mt-2">GP '+esc(d.shop.gp_percent)+'%</div></div>':'');
}
function renderVendorProducts(d){
 const rows=d.products||[];
 document.getElementById('view').innerHTML=pageTitle('จัดการสินค้า','เพิ่ม แก้ไข และจัดการสต็อกสินค้า')+'<div class="text-end mb-3"><button class="btn btn-primary" onclick="newProduct()"><i class="bi bi-plus-lg me-1"></i>เพิ่มสินค้า</button></div><div class="cardx table-wrap"><table class="table align-middle"><thead><tr><th>สินค้า</th><th>หมวดหมู่</th><th>ราคา</th><th>สต็อก</th><th>สถานะ</th><th></th></tr></thead><tbody>'+rows.map(p=>'<tr><td>'+esc(p.name)+'</td><td>'+esc(p.category)+'</td><td>'+money(p.price)+'</td><td>'+esc(p.stock)+'</td><td><span class="badge-status">'+esc(p.status)+'</span></td><td><div class="table-actions"><button class="btn btn-sm btn-outline-primary" onclick="editProduct('+JSON.stringify(p.product_id)+')"><i class="bi bi-pencil"></i></button><button class="btn btn-sm btn-outline-danger" onclick="archiveProduct('+JSON.stringify(p.product_id)+')"><i class="bi bi-archive"></i></button></div></td></tr>').join('')+'</tbody></table>'+(rows.length?'':'<div class="empty">ยังไม่มีสินค้า</div>')+'</div>';
 window.vendorProductRows=rows;
}
function newProduct(){document.getElementById('productForm').reset();document.querySelector('#productForm [name=product_id]').value='';document.getElementById('productModalTitle').textContent='เพิ่มสินค้า';modal('productModal').show()}
function editProduct(id){const p=(window.vendorProductRows||[]).find(x=>x.product_id===id);if(!p)return;const f=document.getElementById('productForm');for(const k of ['product_id','name','category','description','price','stock'])f.elements[k].value=p[k]||'';document.getElementById('productModalTitle').textContent='แก้ไขสินค้า';modal('productModal').show()}
document.getElementById('productForm').addEventListener('submit',async ev=>{ev.preventDefault();const form=new FormData(ev.currentTarget);const r=await safe(()=>callApi('saveProduct',form,'POST',true));if(r){modal('productModal').hide();toast('บันทึกสินค้าแล้ว');loadPage('products')}});
async function archiveProduct(id){const c=await Swal.fire({title:'ซ่อนสินค้านี้?',icon:'warning',showCancelButton:true,confirmButtonText:'ยืนยัน',cancelButtonText:'ยกเลิก'});if(!c.isConfirmed)return;const r=await safe(()=>callApi('archiveProduct',{product_id:id}));if(r){toast('ซ่อนสินค้าแล้ว');loadPage('products')}}
function statusBadge(s){const cls=['completed','paid','active','approved'].includes(s)?'good':['pending','pending_payment','submitted','shipping'].includes(s)?'wait':'bad';return '<span class="badge-status '+cls+'">'+esc(s)+'</span>'}
function renderOrders(rows,vendor=false,admin=false){
 const list=rows||[];
 document.getElementById('view').innerHTML=pageTitle(admin?'ออเดอร์ทั้งหมด':vendor?'จัดการคำสั่งซื้อ':'ประวัติการสั่งซื้อ','ติดตามสถานะคำสั่งซื้อและการจัดส่ง')+'<div class="cardx table-wrap"><table class="table align-middle"><thead><tr><th>Order ID</th><th>ยอดรวม</th><th>สถานะ</th><th>เลขพัสดุ</th><th>ที่อยู่จัดส่ง</th><th>ดำเนินการ</th></tr></thead><tbody>'+list.map(o=>'<tr><td>'+esc(o.order_id)+'</td><td>'+money(o.total_amount)+'</td><td>'+statusBadge(o.status)+'</td><td>'+esc(o.tracking_number||'-')+'</td><td class="text-truncate" style="max-width:180px">'+esc(o.shipping_address)+'</td><td>'+(vendor&&o.status==='paid'?'<button class="btn btn-sm btn-primary" onclick="shipOrder('+JSON.stringify(o.order_id)+')">บันทึกพัสดุ</button>':!vendor&&!admin&&o.status==='shipping'?'<button class="btn btn-sm btn-success" onclick="confirmOrder('+JSON.stringify(o.order_id)+')">ยืนยันรับสินค้า</button>':'-')+'</td></tr>').join('')+'</tbody></table>'+(list.length?'':'<div class="empty">ยังไม่มีคำสั่งซื้อ</div>')+'</div>';
}
async function shipOrder(id){const {value}=await Swal.fire({title:'ข้อมูลจัดส่ง',html:'<input id="sw-carrier" class="swal2-input" placeholder="บริษัทขนส่ง"><input id="sw-track" class="swal2-input" placeholder="เลขพัสดุ">',focusConfirm:false,showCancelButton:true,preConfirm:()=>({carrier:document.getElementById('sw-carrier').value,tracking_number:document.getElementById('sw-track').value})});if(!value)return;const r=await safe(()=>callApi('updateShipment',{order_id:id,...value}));if(r){toast('บันทึกการจัดส่งแล้ว');loadPage('vendorOrders')}}
async function confirmOrder(id){const c=await Swal.fire({title:'ยืนยันว่าได้รับสินค้าแล้ว?',icon:'question',showCancelButton:true,confirmButtonText:'ยืนยันรับสินค้า'});if(!c.isConfirmed)return;const r=await safe(()=>callApi('confirmReceipt',{order_id:id}));if(r){toast('ยืนยันรับสินค้าแล้ว');loadPage('orders')}}
function renderWallet(d){
 document.getElementById('view').innerHTML=pageTitle('การเงินร้านค้า','ยอดเงินคงเหลือและรายการเคลื่อนไหว')+'<div class="stat-grid">'+metric('ยอดเงินถอนได้',money(d.available),'bi-wallet2')+metric('ยอดเงินในบัญชี',money(d.ledger_balance),'bi-cash-stack')+metric('ยอดรอถอน',money(d.held),'bi-hourglass')+'</div><div class="text-end my-3"><button class="btn btn-primary" onclick="modal(\'payoutModal\').show()">ขอถอนเงิน</button></div><div class="cardx table-wrap"><table class="table"><thead><tr><th>เวลา</th><th>ประเภท</th><th>รายละเอียด</th><th>จำนวนเงิน</th></tr></thead><tbody>'+(d.transactions||[]).map(t=>'<tr><td>'+esc(t.created_at)+'</td><td>'+esc(t.type)+'</td><td>'+esc(t.description)+'</td><td>'+money(t.amount)+'</td></tr>').join('')+'</tbody></table></div>';
}
document.getElementById('payoutForm').addEventListener('submit',async ev=>{ev.preventDefault();const r=await safe(()=>callApi('requestPayout',Object.fromEntries(new FormData(ev.currentTarget).entries())));if(r){modal('payoutModal').hide();toast('ส่งคำขอถอนเงินแล้ว');loadPage('wallet')}});
function renderAdminShops(rows){
 document.getElementById('view').innerHTML=pageTitle('จัดการร้านค้า','อนุมัติร้านค้าและกำหนด GP')+'<div class="cardx table-wrap"><table class="table align-middle"><thead><tr><th>ชื่อร้าน</th><th>สถานะ</th><th>GP %</th><th>จัดการ</th></tr></thead><tbody>'+(rows||[]).map(s=>'<tr><td>'+esc(s.shop_name)+'</td><td>'+statusBadge(s.status)+'</td><td><input id="gp-'+esc(s.shop_id)+'" class="form-control form-control-sm" style="width:85px" type="number" min="0" max="50" step=".5" value="'+esc(s.gp_percent)+'"></td><td><button class="btn btn-sm btn-success me-1" onclick="reviewShop('+JSON.stringify(s.shop_id)+',true)">อนุมัติ</button><button class="btn btn-sm btn-outline-danger" onclick="reviewShop('+JSON.stringify(s.shop_id)+',false)">ระงับ</button></td></tr>').join('')+'</tbody></table></div>';
}
async function reviewShop(id,approve){const gp=Number(document.getElementById('gp-'+id).value);const r=await safe(()=>callApi('reviewShop',{shop_id:id,approve,gp_percent:gp}));if(r){toast('อัปเดตร้านค้าแล้ว');loadPage('shops')}}
function renderAdminPayments(rows){
 document.getElementById('view').innerHTML=pageTitle('ตรวจสอบการชำระเงิน','ตรวจสลิปและยืนยันคำสั่งซื้อ')+'<div class="cardx table-wrap"><table class="table"><thead><tr><th>Payment ID</th><th>Checkout</th><th>ยอดเงิน</th><th>สลิป</th><th>การดำเนินการ</th></tr></thead><tbody>'+(rows||[]).map(p=>'<tr><td>'+esc(p.payment_id)+'</td><td>'+esc(p.checkout_id)+'</td><td>'+money(p.amount)+'</td><td><a target="_blank" href="api.php?private_slip='+encodeURIComponent(p.slip_file_id)+'">ดูสลิป</a></td><td><button class="btn btn-sm btn-success" onclick="approvePayment('+JSON.stringify(p.payment_id)+')">อนุมัติ</button></td></tr>').join('')+'</tbody></table>'+(rows.length?'':'<div class="empty">ไม่มีสลิปรอตรวจสอบ</div>')+'</div>';
}
async function approvePayment(id){const c=await Swal.fire({title:'ยืนยันการชำระเงิน?',icon:'question',showCancelButton:true,confirmButtonText:'อนุมัติ'});if(!c.isConfirmed)return;const r=await safe(()=>callApi('approvePayment',{payment_id:id}));if(r){toast('อนุมัติการชำระเงินแล้ว');loadPage('payments')}}
function renderAdminPayouts(rows){
 document.getElementById('view').innerHTML=pageTitle('คำขอถอนเงิน','ตรวจสอบและอนุมัติการถอนเงินร้านค้า')+'<div class="cardx table-wrap"><table class="table"><thead><tr><th>Payout ID</th><th>Shop ID</th><th>จำนวนเงิน</th><th>บัญชีรับเงิน</th><th>สลิปโอนคืนร้านค้า (จำเป็น)</th><th></th></tr></thead><tbody>'+(rows||[]).map(p=>'<tr><td>'+esc(p.payout_id)+'</td><td>'+esc(p.shop_id)+'</td><td>'+money(p.amount)+'</td><td>'+esc(p.bank_info)+'</td><td><input type="file" id="payout-slip-'+esc(p.payout_id)+'" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" required></td><td><button class="btn btn-sm btn-success" onclick="approvePayout('+JSON.stringify(p.payout_id)+')">อนุมัติ</button></td></tr>').join('')+'</tbody></table>'+(rows.length?'':'<div class="empty">ไม่มีคำขอถอนเงิน</div>')+'</div>';
}
async function approvePayout(id){const form=new FormData();form.append('payout_id',id);const file=document.getElementById('payout-slip-'+id).files[0];if(file)form.append('slip',file);const r=await safe(()=>callApi('approvePayout',form,'POST',true));if(r){toast('อนุมัติถอนเงินแล้ว');loadPage('payouts')}}
window.addEventListener('DOMContentLoaded',()=>init().catch(e=>Swal.fire({icon:'error',title:'เริ่มระบบไม่สำเร็จ',text:e.message})));
</script>
</body>
</html>
