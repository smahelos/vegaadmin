<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The gateway payments of subscriptions move to the Subscription context and free the name `payments` for the
     * payments of the user's business (D-052, point 1); no behaviour changes.
     */
    public function up(): void
    {
        $this->dropForeignKey('payments');
        // Spelled out, because Larastan reads the schema from literal Schema calls
        Schema::rename('payments', 'subscription_payments');
        $this->renameIndexesAndAddForeignKey('payments', 'subscription_payments');
    }

    public function down(): void
    {
        $this->dropForeignKey('subscription_payments');
        Schema::rename('subscription_payments', 'payments');
        $this->renameIndexesAndAddForeignKey('subscription_payments', 'payments');
    }

    /**
     * MySQL cannot rename a foreign key, so it is dropped before the rename and added again after it.
     */
    private function dropForeignKey(string $from): void
    {
        Schema::table(
            $from,
            function (Blueprint $table) use ($from): void {
                $table->dropForeign($from . '_subscription_id_foreign');
            },
        );
    }

    private function renameIndexesAndAddForeignKey(string $from, string $to): void
    {
        Schema::table(
            $to,
            function (Blueprint $table) use ($from, $to): void {
                foreach (
                    [
                        'gateway_gateway_payment_id_index',
                        'status_paid_at_index',
                        'subscription_id_status_index',
                    ] as $index
                ) {
                    $table->renameIndex($from . '_' . $index, $to . '_' . $index);
                }
                $table->foreign('subscription_id')->references('id')->on('subscriptions')->restrictOnDelete();
            },
        );
    }
};
