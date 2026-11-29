<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A draft is no activity towards customers: only issued invoices count, dated by when they were issued.
     * The windows count distinct invoices, because the joined businesses, contacts and products repeat each row.
     */
    public function up(): void
    {
        $this->createView('issued_at');
    }

    public function down(): void
    {
        $this->createView('created_at');
    }

    private function createView(string $invoiceDate): void
    {
        DB::statement(
            <<<SQL
            CREATE OR REPLACE VIEW user_activity_summary AS
            SELECT
                u.id AS user_id,
                u.name AS user_name,
                u.email AS user_email,
                COUNT(DISTINCT i.id) AS total_invoices,
                COUNT(DISTINCT c.id) AS total_businesses,
                COUNT(DISTINCT s.id) AS total_contacts,
                COUNT(DISTINCT p.id) AS total_products,
                MAX(i.{$invoiceDate}) AS last_invoice_date,
                COUNT(DISTINCT CASE WHEN i.{$invoiceDate} >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN i.id END) AS invoices_last_30_days,
                COUNT(DISTINCT CASE WHEN i.{$invoiceDate} >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN i.id END) AS invoices_last_7_days
            FROM users u
            LEFT JOIN invoices i ON u.id = i.user_id AND i.{$invoiceDate} IS NOT NULL
            LEFT JOIN businesses c ON u.id = c.user_id
            LEFT JOIN contacts s ON u.id = s.user_id
            LEFT JOIN products p ON u.id = p.user_id
            GROUP BY u.id, u.name, u.email
            SQL,
        );
    }
};
