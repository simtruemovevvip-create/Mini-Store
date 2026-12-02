<?php
declare(strict_types=1);

final class MarketplaceSchema
{
    public const TABLES = [
        'Users' => ['user_id','email','password_hash','name','role','status','created_at','updated_at'],
        'Shops' => ['shop_id','owner_user_id','shop_name','description','logo_url','gp_percent','balance','status','created_at','updated_at'],
        'Products' => ['product_id','shop_id','category','name','description','price','stock','image_url','status','created_at','updated_at'],
        'Categories' => ['category_id','name','slug','status','created_at'],
        'Checkouts' => ['checkout_id','request_key','customer_id','total_amount','payment_status','shipping_address','created_at','updated_at'],
        'Orders' => ['order_id','checkout_id','customer_id','shop_id','items_json','total_amount','gp_amount','net_amount','shipping_address','slip_file_id','tracking_number','status','created_at','updated_at'],
        'OrderItems' => ['order_item_id','order_id','product_id','product_name','quantity','unit_price','line_total','created_at'],
        'Payments' => ['payment_id','checkout_id','customer_id','amount','slip_file_id','slip_sha256','status','reviewed_by','reviewed_at','created_at'],
        'Payouts' => ['payout_id','shop_id','amount','bank_info','slip_file_id','status','created_at','reviewed_by','reviewed_at'],
        'WalletTransactions' => ['transaction_id','shop_id','order_id','payout_id','type','amount','description','created_at'],
        'InventoryLogs' => ['log_id','shop_id','product_id','change_qty','before_qty','after_qty','reason','reference_id','created_at'],
        'CustomerAddresses' => ['address_id','customer_id','label','recipient_name','phone','address_text','is_default','created_at'],
        'Shipments' => ['shipment_id','order_id','carrier','tracking_number','status','created_at','updated_at'],
        'Reviews' => ['review_id','customer_id','product_id','order_id','rating','comment','image_url','status','created_at'],
        'Wishlists' => ['wishlist_id','customer_id','product_id','created_at'],
        'Coupons' => ['coupon_id','code','discount_type','discount_value','min_order','starts_at','ends_at','usage_limit','status','created_at'],
        'Notifications' => ['notification_id','user_id','title','message','is_read','created_at'],
        'SupportTickets' => ['ticket_id','user_id','subject','message','status','created_at','updated_at'],
        'Settings' => ['setting_key','setting_value','updated_at'],
        'AuditLogs' => ['log_id','user_id','action','entity_type','entity_id','details_json','created_at']
    ];

    public static function ensure(SheetsStore $db): array
    {
        $existing = $db->sheetTitles();
        $missing = array_values(array_diff(array_keys(self::TABLES), $existing));
        if ($missing) {
            $requests = [];
            foreach ($missing as $title) {
                $requests[] = ['addSheet' => ['properties' => ['title' => $title]]];
            }
            $db->batchUpdateSpreadsheet($requests);
        }

        foreach (self::TABLES as $title => $headers) {
            $row = $db->rawValues($title, 'A1:ZZ1');
            if (!$row) {
                $db->writeValues($title, 'A1', [$headers]);
                continue;
            }
            $present = array_map('strval', $row[0]);
            $newHeaders = array_values(array_diff($headers, $present));
            if ($newHeaders) {
                $db->writeValues($title, self::columnName(count($present) + 1) . '1', [$newHeaders]);
            }
        }
        return ['created_tabs' => $missing, 'total_tabs' => count(self::TABLES)];
    }

    private static function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)) . $name;
            $number = intdiv($number, 26);
        }
        return $name;
    }
}
