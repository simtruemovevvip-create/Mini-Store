<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store');

function api_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_input(): array
{
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($type, 'application/json')) {
        $data = json_decode(file_get_contents('php://input'), true);
        return is_array($data) ? $data : [];
    }
    return $_POST;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

    if ($method === 'GET') {
        if (isset($_GET['private_slip'])) {
            $user = app_require_role(['admin']);
            $file = (new MarketplaceService())->privateSlip($user, (string)$_GET['private_slip']);
            header('Content-Type: ' . $file['mime']);
            header('Content-Disposition: inline; filename="payment-slip"');
            header('X-Content-Type-Options: nosniff');
            echo $file['data'];
            exit;
        }
        if ($action === 'init') {
            api_json([
                'ok'=>true,
                'csrf'=>app_csrf(),
                'user'=>app_user(),
                'platform'=>[
                    'name'=>AppConfig::get('PLATFORM_NAME','Mini Store'),
                    'currency'=>AppConfig::get('APP_CURRENCY','THB'),
                    'currency_symbol'=>AppConfig::get('APP_CURRENCY_SYMBOL','฿')
                ],
                'payment'=>[
                    'bank_name'=>AppConfig::get('PLATFORM_BANK_NAME',''),
                    'account_name'=>AppConfig::get('PLATFORM_BANK_ACCOUNT_NAME',''),
                    'account_no'=>AppConfig::get('PLATFORM_BANK_ACCOUNT_NO',''),
                    'promptpay_id'=>AppConfig::get('PLATFORM_PROMPTPAY_ID',''),
                    'qr_image_url'=>AppConfig::get('PLATFORM_QR_IMAGE_URL','')
                ]
            ]);
        }
        if ($action === 'setup-status') {
            $db = app_store();
            MarketplaceSchema::ensure($db);
            $hasUsers = count($db->all('Users')) > 0;
            $tokenReady = strlen((string)AppConfig::get('APP_SETUP_TOKEN', '')) >= 32;
            api_json(['ok'=>true,'data'=>[
                'setup_available'=>!$hasUsers && $tokenReady,
                'has_users'=>$hasUsers,
                'setup_token_configured'=>$tokenReady
            ]]);
        }
        if ($action === 'products') api_json(['ok'=>true,'data'=>(new MarketplaceService())->products($_GET)]);
        if ($action === 'categories') api_json(['ok'=>true,'data'=>(new MarketplaceService())->categories()]);
        api_json(['ok'=>false,'message'=>'ไม่พบ API endpoint'],404);
    }

    if ($method !== 'POST') api_json(['ok'=>false,'message'=>'Method not allowed'],405);
    $input = api_input();
    $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf'] ?? '');
    if (!hash_equals(app_csrf(), $csrf)) api_json(['ok'=>false,'message'=>'CSRF token ไม่ถูกต้อง กรุณาโหลดหน้าใหม่'],419);

    if ($action === 'setupAdmin') {
        $setupToken = (string)AppConfig::get('APP_SETUP_TOKEN', '');
        if (strlen($setupToken) < 32) {
            throw new RuntimeException('ยังไม่ได้กำหนด APP_SETUP_TOKEN ใน Vercel Environment Variables');
        }
        if (!hash_equals($setupToken, (string)($input['setup_token'] ?? ''))) {
            throw new DomainException('Setup token ไม่ถูกต้อง', 403);
        }

        $email = strtolower(trim((string)($input['email'] ?? '')));
        $name = trim((string)($input['name'] ?? ''));
        $password = (string)($input['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($password) < 12) {
            throw new InvalidArgumentException('กรุณากรอกอีเมล ชื่อ และรหัสผ่านอย่างน้อย 12 ตัวอักษร');
        }

        $db = app_store();
        MarketplaceSchema::ensure($db);
        if (count($db->all('Users')) > 0) {
            throw new DomainException('ระบบถูกตั้งค่าแล้ว ไม่สามารถสร้างผู้ดูแลระบบเริ่มต้นซ้ำได้', 409);
        }

        $user = [
            'user_id' => bin2hex(random_bytes(10)),
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'name' => $name,
            'role' => 'admin',
            'status' => 'active',
            'created_at' => date(DATE_ATOM),
            'updated_at' => date(DATE_ATOM)
        ];
        $db->append('Users', $user);
        unset($user['password_hash']);
        app_session_regenerate();
        $_SESSION['user'] = $user;
        app_csrf();
        app_audit('initial_admin_created', 'user', $user['user_id']);
        api_json(['ok'=>true,'data'=>['user'=>$user,'csrf'=>app_csrf()]]);
    }

    $service = new MarketplaceService();
    switch ($action) {
        case 'register':
            api_json(['ok'=>true,'data'=>$service->register($input)]);
        case 'login':
            api_json(['ok'=>true,'data'=>$service->login($input)]);
        case 'logout':
            app_audit('logout','user',app_user()['user_id']??'');
            app_session_destroy();
            api_json(['ok'=>true]);
        case 'dashboard':
            api_json(['ok'=>true,'data'=>$service->dashboard(app_require_user())]);
        case 'saveProduct':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->saveProduct($user,$input,$_FILES['image']??null)]);
        case 'archiveProduct':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->archiveProduct($user,(string)($input['product_id']??''))]);
        case 'checkout':
            $user=app_require_role(['customer']);
            api_json(['ok'=>true,'data'=>$service->checkout($user,$input)]);
        case 'uploadSlip':
            $user=app_require_role(['customer']);
            api_json(['ok'=>true,'data'=>$service->uploadPaymentSlip($user,$input,$_FILES['slip']??null)]);
        case 'customerOrders':
            $user=app_require_role(['customer']);
            api_json(['ok'=>true,'data'=>$service->customerOrders($user)]);
        case 'vendorProducts':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->vendorProducts($user)]);
        case 'vendorOrders':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->vendorOrders($user)]);
        case 'vendorWallet':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->vendorWallet($user)]);
        case 'requestPayout':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->requestPayout($user,$input)]);
        case 'adminShops':
            app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->adminShops()]);
        case 'adminOrders':
            app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->adminOrders()]);
        case 'adminPayments':
            app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->adminPayments()]);
        case 'approvePayment':
            $user=app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->approvePayment($user,(string)($input['payment_id']??''))]);
        case 'adminPayouts':
            app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->adminPayouts()]);
        case 'reviewShop':
            $user=app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->reviewShop($user,(string)($input['shop_id']??''),filter_var($input['approve']??false,FILTER_VALIDATE_BOOLEAN),(float)($input['gp_percent']??10))]);
        case 'approvePayout':
            $user=app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->approvePayout($user,(string)($input['payout_id']??''),$_FILES['slip']??null)]);
        case 'updateShipment':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->updateShipment($user,$input)]);
        case 'confirmReceipt':
            $user=app_require_role(['customer']);
            api_json(['ok'=>true,'data'=>$service->confirmReceipt($user,(string)($input['order_id']??''))]);
        case 'notifications':
            $user=app_require_user();
            api_json(['ok'=>true,'data'=>$service->notifications($user)]);
        default:
            api_json(['ok'=>false,'message'=>'ไม่พบ API endpoint'],404);
    }
} catch (DomainException $e) {
    $code=(int)$e->getCode();
    api_json(['ok'=>false,'message'=>$e->getMessage()],$code>=400&&$code<600?$code:400);
} catch (InvalidArgumentException $e) {
    api_json(['ok'=>false,'message'=>$e->getMessage()],422);
} catch (Throwable $e) {
    error_log('[Mini-Store API] '.$e);
    $rawMessage = $e->getMessage();
    if (str_contains($rawMessage, 'Google Sheets configuration is missing.')) {
        $message = 'ยังไม่ได้เชื่อมฐานข้อมูล Google Sheets: กรุณาตั้งค่า GOOGLE_SERVICE_ACCOUNT_JSON และ GOOGLE_SPREADSHEET_ID ใน Vercel';
    } elseif (AppConfig::get('APP_DEBUG','false') === 'true') {
        $message = $rawMessage;
    } else {
        $message = 'เกิดข้อผิดพลาดภายในระบบ กรุณาตรวจสอบการตั้งค่าแล้วลองใหม่';
    }
    api_json(['ok'=>false,'message'=>$message],500);
}
