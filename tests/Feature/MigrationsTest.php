<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_tables_exist_after_migration(): void
    {
        $expected = [
            'users', 'password_reset_tokens', 'personal_access_tokens',
            'settings', 'app_settings', 'counters', 'audit_logs',
            'customers', 'customer_favorites', 'addresses', 'wholesale_accounts',
            'categories', 'size_tables', 'collections', 'products', 'product_tags',
            'product_colors', 'product_variants', 'product_images', 'slug_redirects',
            'size_table_category', 'collection_product',
            'inventory_items', 'stock_movements', 'stock_reservations',
            'saved_carts', 'saved_cart_lines',
            'orders', 'order_items', 'order_timeline_entries',
            'payments', 'payment_status_history', 'shipments', 'shipment_events',
            'coupons', 'coupon_usages', 'coupon_category', 'coupon_collection', 'coupon_product',
            'return_requests', 'return_items', 'return_photos',
            'return_messages', 'return_message_photos', 'return_history',
            'invoices', 'invoice_history', 'reviews',
            'banners', 'campaigns', 'campaign_stats', 'newsletter_subscribers',
            'expenses', 'gift_rules', 'gift_rule_notified',
            'emails', 'admin_notifications', 'institutional_pages', 'media',
        ];

        foreach ($expected as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table [{$table}] does not exist.");
        }
    }
}
