<?php
declare(strict_types=1);

final class MarketplaceService
{
    private SheetsStore $db;

    public function __construct(?SheetsStore $db = null) { $this->db = $db ?? app_store(); }
    private function id(): string { return strtoupper(bin2hex(random_bytes(8))); }
    private function now(): string { return date(DATE_ATOM); }
    private function amount(float $value): string { return number_format(round($value, 2), 2, '.', ''); }

    private function notify(string $userId, string $title, string $message): void
    {
        $this->db->append('Notifications', [
            'notification_id'=>$this->id(), 'user_id'=>$userId, 'title'=>$title,
            'message'=>$message, 'is_read'=>'0', 'created_at'=>$this->now()
        ]);
    }

    private function shopForUser(string $userId): array
    {
        foreach ($this->db->all('Shops') as $shop) {
            if ($shop['owner_user_id'] === $userId) return $shop;
        }
        throw new DomainException('ไม่พบร้านค้าของบัญชีนี้', 404);
    }

    private function orderForUser(array $user, string $orderId): array
    {
        $order = $this->db->find('Orders', 'order_id', $orderId);
        if (!$order) throw new DomainException('ไม่พบคำสั่งซื้อ', 404);
        if ($user['role'] === 'customer' && $order['customer_id'] !== $user['user_id']) throw new DomainException('ไม่มีสิทธิ์เข้าถึงคำสั่งซื้อนี้', 403);
        if ($user['role'] === 'vendor' && $this->shopForUser($user['user_id'])['shop_id'] !== $order['shop_id']) throw new DomainException('ไม่มีสิทธิ์เข้าถึงคำสั่งซื้อนี้', 403);
        return $order;
    }

    public function register(array $input): array
    {
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $name = trim((string)($input['name'] ?? ''));
        $password = (string)($input['password'] ?? '');
        $role = (string)($input['account_type'] ?? 'customer');
        $shopName = trim((string)($input['shop_name'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($password) < 10) {
            throw new InvalidArgumentException('กรุณากรอกอีเมล ชื่อ และรหัสผ่านอย่างน้อย 10 ตัวอักษร');
        }
        if (!in_array($role, ['customer','vendor'], true)) throw new InvalidArgumentException('ประเภทบัญชีไม่ถูกต้อง');
        if ($role === 'vendor' && $shopName === '') throw new InvalidArgumentException('กรุณาระบุชื่อร้านค้า');
        if ($this->db->find('Users', 'email', $email)) throw new DomainException('อีเมลนี้มีบัญชีแล้ว', 409);

        $userId = $this->id();
        $this->db->append('Users', [
            'user_id'=>$userId, 'email'=>$email, 'password_hash'=>password_hash($password, PASSWORD_DEFAULT),
            'name'=>$name, 'role'=>$role, 'status'=>'active', 'created_at'=>$this->now(), 'updated_at'=>$this->now()
        ]);
        if ($role === 'vendor') {
            $this->db->append('Shops', [
                'shop_id'=>$this->id(), 'owner_user_id'=>$userId, 'shop_name'=>$shopName,
                'description'=>trim((string)($input['shop_description'] ?? '')), 'logo_url'=>'',
                'gp_percent'=>AppConfig::get('DEFAULT_GP_PERCENT','10'), 'balance'=>'0',
                'status'=>'pending', 'created_at'=>$this->now(), 'updated_at'=>$this->now()
            ]);
        }
        app_audit('register','user',$userId,['role'=>$role]);
        return ['registered'=>true, 'message'=>$role === 'vendor' ? 'สมัครแล้ว ร้านค้ากำลังรอ Admin อนุมัติ' : 'สมัครสมาชิกสำเร็จ'];
    }

    public function login(array $input): array
    {
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $user = $this->db->find('Users', 'email', $email);
        if (!$user || !password_verify((string)($input['password'] ?? ''), (string)$user['password_hash'])) {
            throw new DomainException('อีเมลหรือรหัสผ่านไม่ถูกต้อง', 401);
        }
        if ($user['status'] !== 'active') throw new DomainException('บัญชีนี้ถูกระงับหรือยังไม่เปิดใช้งาน', 403);
        app_session_regenerate();
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        app_csrf();
        app_audit('login','user',$user['user_id']);
        return ['user'=>$user, 'csrf'=>app_csrf()];
    }

    public function products(array $input = []): array
    {
        $query = mb_strtolower(trim((string)($input['q'] ?? '')));
        $category = trim((string)($input['category'] ?? ''));
        $shops = [];
        foreach ($this->db->all('Shops') as $shop) $shops[$shop['shop_id']] = $shop;
        $result = [];
        foreach ($this->db->all('Products') as $product) {
            $shop = $shops[$product['shop_id']] ?? null;
            if ($product['status'] !== 'active' || !$shop || $shop['status'] !== 'active') continue;
            if ($category !== '' && $product['category'] !== $category) continue;
            $haystack = mb_strtolower($product['name'].' '.$product['description'].' '.$product['category']);
            if ($query !== '' && !str_contains($haystack, $query)) continue;
            $product['shop_name'] = $shop['shop_name'];
            $result[] = $product;
        }
        usort($result, fn($a,$b) => strcmp($b['created_at'], $a['created_at']));
        return array_slice($result, 0, 100);
    }

    public function categories(): array
    {
        $categories = array_values(array_filter($this->db->all('Categories'), fn($c) => ($c['status'] ?? '') === 'active'));
        if ($categories) return $categories;
        $seen = [];
        foreach ($this->products() as $product) {
            if ($product['category'] !== '') $seen[$product['category']] = ['category_id'=>$product['category'],'name'=>$product['category']];
        }
        return array_values($seen);
    }

    public function dashboard(array $user): array
    {
        if ($user['role'] === 'admin') {
            $orders = $this->db->all('Orders');
            $shops = $this->db->all('Shops');
            $payments = $this->db->all('Payments');
            $counted = array_filter($orders, fn($o) => in_array($o['status'], ['paid','shipping','completed'], true));
            return ['metrics'=>[
                'sales'=>array_sum(array_map(fn($o)=>(float)$o['total_amount'], $counted)),
                'gp'=>array_sum(array_map(fn($o)=>(float)$o['gp_amount'], $counted)),
                'shops'=>count(array_filter($shops, fn($s)=>$s['status']==='active')),
                'pending_shops'=>count(array_filter($shops, fn($s)=>$s['status']==='pending')),
                'pending_payments'=>count(array_filter($payments, fn($p)=>$p['status']==='submitted')),
                'orders'=>count($orders)
            ]];
        }
        if ($user['role'] === 'vendor') {
            $shop = $this->shopForUser($user['user_id']);
            $orders = array_values(array_filter($this->db->all('Orders'), fn($o)=>$o['shop_id']===$shop['shop_id']));
            $wallet = $this->wallet($shop['shop_id'], true);
            return ['shop'=>$shop, 'metrics'=>[
                'orders'=>count($orders),
                'to_ship'=>count(array_filter($orders, fn($o)=>$o['status']==='paid')),
                'sales'=>array_sum(array_map(fn($o)=>(float)$o['total_amount'], $orders)),
                'available'=>$wallet['available'], 'held'=>$wallet['held']
            ]];
        }
        $orders = array_values(array_filter($this->db->all('Orders'), fn($o)=>$o['customer_id']===$user['user_id']));
        return ['metrics'=>['orders'=>count($orders), 'completed'=>count(array_filter($orders,fn($o)=>$o['status']==='completed'))]];
    }

    public function vendorProducts(array $user): array
    {
        $shop = $this->shopForUser($user['user_id']);
        $products = array_values(array_filter($this->db->all('Products'), fn($p)=>$p['shop_id']===$shop['shop_id']));
        return ['shop'=>$shop, 'products'=>$products];
    }

    public function saveProduct(array $user, array $input, ?array $file): array
    {
        $shop = $this->shopForUser($user['user_id']);
        if ($shop['status'] !== 'active') throw new DomainException('ร้านค้าต้องได้รับอนุมัติก่อนเพิ่มสินค้า', 403);
        $name = trim((string)($input['name'] ?? ''));
        $price = (float)($input['price'] ?? 0);
        $stock = filter_var($input['stock'] ?? null, FILTER_VALIDATE_INT);
        if ($name === '' || $price <= 0 || $stock === false || $stock < 0) throw new InvalidArgumentException('ข้อมูลสินค้าไม่ถูกต้อง');
        $productId = trim((string)($input['product_id'] ?? ''));
        $old = $productId !== '' ? $this->db->find('Products','product_id',$productId) : null;
        if ($productId !== '' && (!$old || $old['shop_id'] !== $shop['shop_id'])) throw new DomainException('ไม่พบสินค้าหรือไม่มีสิทธิ์แก้ไข', 404);

        $imageUrl = $old['image_url'] ?? '';
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $imageUrl = app_drive()->upload($file, false)['url'];
        }
        $changes = [
            'category'=>trim((string)($input['category'] ?? 'ทั่วไป')),
            'name'=>$name,
            'description'=>trim((string)($input['description'] ?? '')),
            'price'=>$this->amount($price),
            'stock'=>(string)$stock,
            'image_url'=>$imageUrl,
            'status'=>in_array(($input['status'] ?? 'active'), ['active','hidden'], true) ? (string)$input['status'] : 'active',
            'updated_at'=>$this->now()
        ];
        if ($old) {
            $this->db->updateById('Products','product_id',$productId,$changes);
            if ((int)$old['stock'] !== $stock) {
                $this->db->append('InventoryLogs', [
                    'log_id'=>$this->id(), 'shop_id'=>$shop['shop_id'], 'product_id'=>$productId,
                    'change_qty'=>(string)($stock-(int)$old['stock']), 'before_qty'=>$old['stock'],
                    'after_qty'=>(string)$stock, 'reason'=>'manual_adjustment', 'created_at'=>$this->now()
                ]);
            }
        } else {
            $productId = $this->id();
            $this->db->append('Products', $changes + [
                'product_id'=>$productId, 'shop_id'=>$shop['shop_id'], 'created_at'=>$this->now()
            ]);
            if ($stock > 0) $this->db->append('InventoryLogs', [
                'log_id'=>$this->id(), 'shop_id'=>$shop['shop_id'], 'product_id'=>$productId,
                'change_qty'=>(string)$stock, 'before_qty'=>'0', 'after_qty'=>(string)$stock,
                'reason'=>'initial_stock', 'created_at'=>$this->now()
            ]);
        }
        app_audit('save_product','product',$productId);
        return ['product_id'=>$productId];
    }

    public function archiveProduct(array $user, string $productId): array
    {
        $shop = $this->shopForUser($user['user_id']);
        $product = $this->db->find('Products','product_id',$productId);
        if (!$product || $product['shop_id'] !== $shop['shop_id']) throw new DomainException('ไม่พบสินค้า',404);
        $this->db->updateById('Products','product_id',$productId,['status'=>'archived','updated_at'=>$this->now()]);
        app_audit('archive_product','product',$productId);
        return ['archived'=>true];
    }

    public function checkout(array $user, array $input): array
    {
        if ($user['role'] !== 'customer') throw new DomainException('เฉพาะลูกค้าสามารถสั่งซื้อได้',403);
        $address = trim((string)($input['shipping_address'] ?? ''));
        $requestKey = trim((string)($input['request_key'] ?? ''));
        $items = $input['items'] ?? [];
        if ($address === '' || !is_array($items) || !$items) throw new InvalidArgumentException('กรุณาเลือกสินค้าและกรอกที่อยู่จัดส่ง');
        if ($requestKey !== '') {
            foreach ($this->db->all('Checkouts') as $existing) {
                if ($existing['request_key'] === $requestKey && $existing['customer_id'] === $user['user_id']) {
                    return ['checkout_id'=>$existing['checkout_id'],'total_amount'=>$existing['total_amount'],'reused'=>true];
                }
            }
        }

        $lock = fopen(sys_get_temp_dir().'/mini-store-checkout-'.hash('sha256',AppConfig::root()).'.lock','c+');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('ไม่สามารถล็อกการสั่งซื้อได้');
        try {
            $productMap = [];
            foreach ($this->db->all('Products') as $p) $productMap[$p['product_id']] = $p;
            $shopMap = [];
            foreach ($this->db->all('Shops') as $s) $shopMap[$s['shop_id']] = $s;
            $quantities = [];
            foreach ($items as $line) {
                $pid = (string)($line['product_id'] ?? '');
                $qty = (int)($line['quantity'] ?? 0);
                if ($pid === '' || $qty < 1) throw new InvalidArgumentException('รายการสินค้าไม่ถูกต้อง');
                $quantities[$pid] = ($quantities[$pid] ?? 0) + $qty;
            }

            $groups = [];
            $grandTotal = 0.0;
            foreach ($quantities as $pid=>$qty) {
                $p = $productMap[$pid] ?? null;
                if (!$p || $p['status'] !== 'active') throw new DomainException('ไม่พบสินค้าหรือสินค้าถูกซ่อน',409);
                $shop = $shopMap[$p['shop_id']] ?? null;
                if (!$shop || $shop['status'] !== 'active') throw new DomainException('ร้านค้านี้ไม่พร้อมจำหน่าย',409);
                if ((int)$p['stock'] < $qty) throw new DomainException('สต็อกสินค้า '.$p['name'].' ไม่เพียงพอ',409);
                $lineTotal = round((float)$p['price']*$qty,2);
                $groups[$p['shop_id']]['shop'] = $shop;
                $groups[$p['shop_id']]['items'][] = ['product'=>$p,'quantity'=>$qty,'line_total'=>$lineTotal];
                $groups[$p['shop_id']]['total'] = ($groups[$p['shop_id']]['total'] ?? 0) + $lineTotal;
                $grandTotal += $lineTotal;
            }

            $checkoutId = $this->id();
            $this->db->append('Checkouts', [
                'checkout_id'=>$checkoutId, 'request_key'=>$requestKey, 'customer_id'=>$user['user_id'],
                'total_amount'=>$this->amount($grandTotal), 'payment_status'=>'awaiting_slip',
                'shipping_address'=>$address, 'created_at'=>$this->now(), 'updated_at'=>$this->now()
            ]);
            $orders = [];
            foreach ($groups as $shopId=>$group) {
                $shop = $group['shop'];
                $orderId = $this->id();
                $total = (float)$group['total'];
                $gp = round($total*((float)$shop['gp_percent']/100),2);
                $this->db->append('Orders', [
                    'order_id'=>$orderId, 'checkout_id'=>$checkoutId, 'customer_id'=>$user['user_id'],
                    'shop_id'=>$shopId, 'items_json'=>$group['items'], 'total_amount'=>$this->amount($total),
                    'gp_amount'=>$this->amount($gp), 'net_amount'=>$this->amount($total-$gp),
                    'shipping_address'=>$address, 'status'=>'pending_payment',
                    'created_at'=>$this->now(), 'updated_at'=>$this->now()
                ]);
                foreach ($group['items'] as $line) {
                    $p = $line['product']; $qty = (int)$line['quantity'];
                    $before = (int)$p['stock']; $after = $before-$qty;
                    $this->db->updateById('Products','product_id',$p['product_id'],['stock'=>(string)$after,'updated_at'=>$this->now()]);
                    $this->db->append('OrderItems', [
                        'order_item_id'=>$this->id(), 'order_id'=>$orderId, 'product_id'=>$p['product_id'],
                        'product_name'=>$p['name'], 'quantity'=>(string)$qty, 'unit_price'=>$p['price'],
                        'line_total'=>$this->amount((float)$line['line_total']), 'created_at'=>$this->now()
                    ]);
                    $this->db->append('InventoryLogs', [
                        'log_id'=>$this->id(), 'shop_id'=>$shopId, 'product_id'=>$p['product_id'],
                        'change_qty'=>(string)(-$qty), 'before_qty'=>(string)$before, 'after_qty'=>(string)$after,
                        'reason'=>'checkout_reserved', 'reference_id'=>$orderId, 'created_at'=>$this->now()
                    ]);
                }
                $this->notify($shop['owner_user_id'],'มีออเดอร์ใหม่','คำสั่งซื้อ '.$orderId.' รอชำระเงิน');
                $orders[] = ['order_id'=>$orderId,'shop_name'=>$shop['shop_name'],'total_amount'=>$this->amount($total)];
            }
            app_audit('checkout','checkout',$checkoutId,['orders'=>count($orders)]);
            return ['checkout_id'=>$checkoutId,'total_amount'=>$this->amount($grandTotal),'orders'=>$orders];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function uploadPaymentSlip(array $user, array $input, ?array $file): array
    {
        if (!$file) throw new InvalidArgumentException('กรุณาแนบสลิปโอนเงิน');
        $checkoutId = (string)($input['checkout_id'] ?? '');
        $checkout = $this->db->find('Checkouts','checkout_id',$checkoutId);
        if (!$checkout || $checkout['customer_id'] !== $user['user_id']) throw new DomainException('ไม่พบ Checkout นี้',404);
        if ($checkout['payment_status'] === 'approved') throw new DomainException('รายการนี้ชำระเงินแล้ว',409);
        $upload = app_drive()->upload($file, true);
        foreach ($this->db->all('Payments') as $payment) {
            if ($payment['slip_sha256'] !== '' && hash_equals($payment['slip_sha256'], $upload['sha256'])) {
                throw new DomainException('สลิปนี้ถูกใช้ในระบบแล้ว',409);
            }
        }
        $this->db->append('Payments', [
            'payment_id'=>$this->id(), 'checkout_id'=>$checkoutId, 'customer_id'=>$user['user_id'],
            'amount'=>$checkout['total_amount'], 'slip_file_id'=>$upload['file_id'],
            'slip_sha256'=>$upload['sha256'], 'status'=>'submitted', 'created_at'=>$this->now()
        ]);
        $this->db->updateById('Checkouts','checkout_id',$checkoutId,['payment_status'=>'submitted','updated_at'=>$this->now()]);
        app_audit('submit_payment','checkout',$checkoutId);
        return ['message'=>'ส่งสลิปแล้ว รอ Admin ตรวจสอบ'];
    }

    public function customerOrders(array $user): array
    {
        return array_values(array_filter($this->db->all('Orders'),fn($o)=>$o['customer_id']===$user['user_id']));
    }

    public function vendorOrders(array $user): array
    {
        $shop=$this->shopForUser($user['user_id']);
        return array_values(array_filter($this->db->all('Orders'),fn($o)=>$o['shop_id']===$shop['shop_id']));
    }

    public function adminPayments(): array
    {
        app_require_role(['admin']);
        return array_values(array_filter($this->db->all('Payments'),fn($p)=>$p['status']==='submitted'));
    }

    public function approvePayment(array $user,string $paymentId): array
    {
        app_require_role(['admin']);
        $payment=$this->db->find('Payments','payment_id',$paymentId);
        if (!$payment || $payment['status']!=='submitted') throw new DomainException('ไม่พบรายการชำระเงินที่รอตรวจสอบ',404);
        $this->db->updateById('Payments','payment_id',$paymentId,['status'=>'approved','reviewed_by'=>$user['user_id'],'reviewed_at'=>$this->now()]);
        $this->db->updateById('Checkouts','checkout_id',$payment['checkout_id'],['payment_status'=>'approved','updated_at'=>$this->now()]);
        foreach ($this->db->all('Orders') as $order) {
            if ($order['checkout_id'] !== $payment['checkout_id']) continue;
            $this->db->updateById('Orders','order_id',$order['order_id'],['status'=>'paid','slip_file_id'=>$payment['slip_file_id'],'updated_at'=>$this->now()]);
            $shop=$this->db->find('Shops','shop_id',$order['shop_id']);
            if ($shop) $this->notify($shop['owner_user_id'],'ชำระเงินสำเร็จ','ออเดอร์ '.$order['order_id'].' พร้อมจัดส่ง');
        }
        $this->notify($payment['customer_id'],'ตรวจสอบการชำระเงินแล้ว','การชำระเงินของคุณได้รับการยืนยัน');
        app_audit('approve_payment','payment',$paymentId);
        return ['approved'=>true];
    }

    public function updateShipment(array $user,array $input): array
    {
        if ($user['role']!=='vendor') throw new DomainException('เฉพาะร้านค้าสามารถอัปเดตการจัดส่งได้',403);
        $orderId=(string)($input['order_id']??'');
        $order=$this->orderForUser($user,$orderId);
        if (!in_array($order['status'],['paid','shipping'],true)) throw new DomainException('สถานะออเดอร์ยังไม่พร้อมจัดส่ง',409);
        $tracking=trim((string)($input['tracking_number']??''));
        if ($tracking==='') throw new InvalidArgumentException('กรุณากรอกเลขพัสดุ');
        $carrier=trim((string)($input['carrier']??''));
        $this->db->updateById('Orders','order_id',$orderId,['status'=>'shipping','tracking_number'=>$tracking,'updated_at'=>$this->now()]);
        $this->db->append('Shipments',['shipment_id'=>$this->id(),'order_id'=>$orderId,'carrier'=>$carrier,'tracking_number'=>$tracking,'status'=>'shipping','created_at'=>$this->now(),'updated_at'=>$this->now()]);
        $this->notify($order['customer_id'],'ร้านค้าจัดส่งสินค้าแล้ว','เลขพัสดุ '.$tracking);
        app_audit('update_shipment','order',$orderId);
        return ['shipped'=>true];
    }

    public function confirmReceipt(array $user,string $orderId): array
    {
        $order=$this->orderForUser($user,$orderId);
        if ($user['role']!=='customer' || $order['status']!=='shipping') throw new DomainException('ไม่สามารถยืนยันรับสินค้ารายการนี้ได้',409);
        foreach ($this->db->all('WalletTransactions') as $transaction) {
            if ($transaction['order_id']===$orderId && $transaction['type']==='sale_credit') throw new DomainException('รายได้นี้ถูกบันทึกแล้ว',409);
        }
        $this->db->append('WalletTransactions',[
            'transaction_id'=>$this->id(),'shop_id'=>$order['shop_id'],'order_id'=>$orderId,
            'type'=>'sale_credit','amount'=>$order['net_amount'],'description'=>'รายได้จากออเดอร์ '.$orderId,
            'created_at'=>$this->now()
        ]);
        $this->db->updateById('Orders','order_id',$orderId,['status'=>'completed','updated_at'=>$this->now()]);
        $this->refreshBalance($order['shop_id']);
        $shop=$this->db->find('Shops','shop_id',$order['shop_id']);
        if ($shop) $this->notify($shop['owner_user_id'],'รับยอดขายแล้ว','ยอดสุทธิ '.$order['net_amount'].' ถูกเพิ่มในกระเป๋าร้านค้า');
        app_audit('confirm_receipt','order',$orderId);
        return ['completed'=>true];
    }

    public function wallet(string $shopId): array
    {
        $transactions=array_values(array_filter($this->db->all('WalletTransactions'),fn($t)=>$t['shop_id']===$shopId));
        $balance=0.0;
        foreach ($transactions as $tx) {
            $value=(float)$tx['amount'];
            $balance += in_array($tx['type'],['sale_credit','adjustment_credit'],true) ? $value : -$value;
        }
        $pending=0.0;
        foreach ($this->db->all('Payouts') as $p) if ($p['shop_id']===$shopId && $p['status']==='pending') $pending+=(float)$p['amount'];
        return ['ledger_balance'=>round($balance,2),'held'=>round($pending,2),'available'=>max(0,round($balance-$pending,2)),'transactions'=>$transactions];
    }

    private function refreshBalance(string $shopId): void
    {
        $wallet=$this->wallet($shopId);
        $this->db->updateById('Shops','shop_id',$shopId,['balance'=>$this->amount($wallet['ledger_balance']),'updated_at'=>$this->now()]);
    }

    public function requestPayout(array $user,array $input): array
    {
        if ($user['role']!=='vendor') throw new DomainException('เฉพาะร้านค้าสามารถถอนเงินได้',403);
        $shop=$this->shopForUser($user['user_id']);
        if ($shop['status']!=='active') throw new DomainException('ร้านค้าไม่ได้เปิดใช้งาน',403);
        $wallet=$this->wallet($shop['shop_id']);
        $amount=round((float)($input['amount']??0),2);
        $bank=trim((string)($input['bank_info']??''));
        if ($amount<(float)AppConfig::get('MIN_PAYOUT_AMOUNT','100') || $amount>$wallet['available'] || $bank==='') {
            throw new InvalidArgumentException('ยอดถอนหรือข้อมูลบัญชีไม่ถูกต้อง');
        }
        $id=$this->id();
        $this->db->append('Payouts',['payout_id'=>$id,'shop_id'=>$shop['shop_id'],'amount'=>$this->amount($amount),'bank_info'=>$bank,'status'=>'pending','created_at'=>$this->now()]);
        app_audit('request_payout','payout',$id);
        return ['payout_id'=>$id];
    }

    public function vendorWallet(array $user): array
    {
        $shop=$this->shopForUser($user['user_id']);
        return ['shop'=>$shop]+$this->wallet($shop['shop_id']);
    }

    public function expireUnpaidOrders(int $hours = 24): array
    {
        $hours = max(1, min(168, $hours));
        $cutoff = time() - ($hours * 3600);
        $lock = fopen(sys_get_temp_dir().'/mini-store-checkout-'.hash('sha256',AppConfig::root()).'.lock', 'c+');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('ไม่สามารถล็อกงานคืนสต็อกได้');
        $expired = [];
        try {
            foreach ($this->db->all('Orders') as $order) {
                if ($order['status'] !== 'pending_payment') continue;
                $created = strtotime((string)$order['created_at']);
                if (!$created || $created > $cutoff) continue;
                $checkout = $this->db->find('Checkouts', 'checkout_id', $order['checkout_id']);
                if (!$checkout || $checkout['payment_status'] !== 'awaiting_slip') continue;

                $items = array_values(array_filter($this->db->all('OrderItems'), fn($item) => $item['order_id'] === $order['order_id']));
                foreach ($items as $item) {
                    $product = $this->db->find('Products', 'product_id', $item['product_id']);
                    if (!$product) continue;
                    $before = (int)$product['stock'];
                    $qty = (int)$item['quantity'];
                    $after = $before + $qty;
                    $this->db->updateById('Products', 'product_id', $product['product_id'], ['stock'=>(string)$after,'updated_at'=>$this->now()]);
                    $this->db->append('InventoryLogs', [
                        'log_id'=>$this->id(),'shop_id'=>$order['shop_id'],'product_id'=>$product['product_id'],
                        'change_qty'=>(string)$qty,'before_qty'=>(string)$before,'after_qty'=>(string)$after,
                        'reason'=>'unpaid_order_expired','reference_id'=>$order['order_id'],'created_at'=>$this->now()
                    ]);
                }
                $this->db->updateById('Orders','order_id',$order['order_id'],['status'=>'cancelled','updated_at'=>$this->now()]);
                $expired[] = $order['order_id'];

                $related = array_values(array_filter($this->db->all('Orders'), fn($o)=>$o['checkout_id']===$order['checkout_id']));
                $allCancelled = count($related)>0 && count(array_filter($related, fn($o)=>$o['status']!=='cancelled'))===0;
                if ($allCancelled) {
                    $this->db->updateById('Checkouts','checkout_id',$order['checkout_id'],['payment_status'=>'expired','updated_at'=>$this->now()]);
                    $this->notify($order['customer_id'],'คำสั่งซื้อหมดเวลาชำระเงิน','ระบบยกเลิกคำสั่งซื้อและคืนสต็อกแล้ว');
                }
                app_audit('expire_unpaid_order','order',$order['order_id']);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return ['expired_orders'=>$expired,'count'=>count($expired)];
    }

    public function adminShops(): array { app_require_role(['admin']); return $this->db->all('Shops'); }
    public function adminOrders(): array { app_require_role(['admin']); return $this->db->all('Orders'); }
    public function adminPayouts(): array
    {
        app_require_role(['admin']);
        return array_values(array_filter($this->db->all('Payouts'),fn($p)=>$p['status']==='pending'));
    }

    public function reviewShop(array $user,string $shopId,bool $approve,float $gp): array
    {
        app_require_role(['admin']);
        if ($gp<0 || $gp>50) throw new InvalidArgumentException('GP ต้องอยู่ระหว่าง 0 ถึง 50 เปอร์เซ็นต์');
        $shop=$this->db->find('Shops','shop_id',$shopId);
        if (!$shop) throw new DomainException('ไม่พบร้านค้า',404);
        $this->db->updateById('Shops','shop_id',$shopId,[
            'status'=>$approve?'active':'suspended','gp_percent'=>$this->amount($gp),'updated_at'=>$this->now()
        ]);
        $this->notify($shop['owner_user_id'],$approve?'ร้านค้าได้รับอนุมัติ':'ร้านค้าถูกระงับ',$approve?'ร้านค้าของคุณเปิดขายได้แล้ว':'กรุณาติดต่อผู้ดูแลระบบ');
        app_audit('review_shop','shop',$shopId,['approved'=>$approve,'gp'=>$gp]);
        return ['updated'=>true];
    }

    public function approvePayout(array $user,string $payoutId,?array $file): array
    {
        app_require_role(['admin']);
        $payout=$this->db->find('Payouts','payout_id',$payoutId);
        if (!$payout || $payout['status']!=='pending') throw new DomainException('ไม่พบคำขอถอนเงิน',404);
        if (!$file || ($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('กรุณาแนบสลิปการโอนเงินให้ร้านค้าก่อนอนุมัติ');
        }
        $upload=app_drive()->upload($file,true);
        $slipId=$upload['file_id'];
        $this->db->updateById('Payouts','payout_id',$payoutId,[
            'status'=>'approved','slip_file_id'=>$slipId,'reviewed_by'=>$user['user_id'],'reviewed_at'=>$this->now()
        ]);
        $this->db->append('WalletTransactions',[
            'transaction_id'=>$this->id(),'shop_id'=>$payout['shop_id'],'payout_id'=>$payoutId,
            'type'=>'payout_debit','amount'=>$payout['amount'],'description'=>'ถอนเงิน '.$payoutId,'created_at'=>$this->now()
        ]);
        $this->refreshBalance($payout['shop_id']);
        $shop=$this->db->find('Shops','shop_id',$payout['shop_id']);
        if ($shop) $this->notify($shop['owner_user_id'],'ถอนเงินได้รับอนุมัติ','คำขอถอนเงินของคุณได้รับอนุมัติ');
        app_audit('approve_payout','payout',$payoutId);
        return ['approved'=>true];
    }

    public function notifications(array $user): array
    {
        return array_values(array_filter($this->db->all('Notifications'),fn($n)=>$n['user_id']===$user['user_id']));
    }

    public function privateSlip(array $user,string $fileId): array
    {
        app_require_role(['admin']);
        $allowed=false;
        foreach ($this->db->all('Payments') as $p) if ($p['slip_file_id']===$fileId) $allowed=true;
        foreach ($this->db->all('Payouts') as $p) if ($p['slip_file_id']===$fileId) $allowed=true;
        if (!$allowed) throw new DomainException('ไม่พบเอกสาร',404);
        return app_drive()->privateImage($fileId);
    }
}
