<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Restrict the dangerous foreign keys.
     *
     * Several FKs were created with cascade/set-null actions that destroy
     * or orphan business history when a parent row is hard-deleted:
     *   - products.category_id (cascade)      → deleting a category wiped
     *                                           its products and, through
     *                                           transactions.product_id,
     *                                           their stock ledger too
     *   - products.user_id (set null)         → deleting a Manager orphaned
     *                                           their products (invisible
     *                                           to every store)
     *   - sales/transactions/purchases/activity_logs.user_id (cascade)
     *                                         → deleting a user wiped the
     *                                           store's sales, ledger,
     *                                           purchases and audit log
     *   - purchase_items.product_id (cascade) → product deletes wiped
     *                                           purchase history
     *   - member_point_transactions.member_id (cascade)
     *                                         → member deletes wiped the
     *                                           points ledger
     * All become RESTRICT: the database itself refuses to delete a parent
     * that still has history. App-level soft deletes (previous migration)
     * are the normal path; this is defense in depth for direct deletes.
     *
     * Deliberately unchanged: push_tokens.user_id (cascade — tokens should
     * die with the account), sale_items/purchase_items parent cascades
     * (line items belong to their document), and the set-null links that
     * only detach a label (sale_items.product_id, sales.member_id,
     * member_point_transactions.user_id, members.user_id, created_by).
     *
     * SQLite cannot drop/re-add foreign keys in place, so this runs only
     * on MySQL-family databases (production is TiDB). The disposable test
     * schema keeps the original FK definitions; the behavioral fixes
     * (soft deletes + delete guards) apply on every driver.
     */
    private array $restrict = [
        // [table, column, referenced table]
        ['products', 'category_id', 'categories'],
        ['products', 'user_id', 'users'],
        ['transactions', 'product_id', 'products'],
        ['transactions', 'user_id', 'users'],
        ['activity_logs', 'user_id', 'users'],
        ['sales', 'user_id', 'users'],
        ['purchases', 'user_id', 'users'],
        ['purchase_items', 'product_id', 'products'],
        ['member_point_transactions', 'member_id', 'members'],
    ];

    /** Original on-delete actions, for down(). */
    private array $original = [
        'products.category_id' => 'cascade',
        'products.user_id' => 'set null',
        'transactions.product_id' => 'cascade',
        'transactions.user_id' => 'cascade',
        'activity_logs.user_id' => 'cascade',
        'sales.user_id' => 'cascade',
        'purchases.user_id' => 'cascade',
        'purchase_items.product_id' => 'cascade',
        'member_point_transactions.member_id' => 'cascade',
    ];

    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        foreach ($this->restrict as [$table, $column, $references]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $references) {
                $blueprint->dropForeign([$column]);
                $blueprint->foreign($column)->references('id')->on($references)->restrictOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        foreach ($this->restrict as [$table, $column, $references]) {
            $action = $this->original["{$table}.{$column}"];
            Schema::table($table, function (Blueprint $blueprint) use ($column, $references, $action) {
                $blueprint->dropForeign([$column]);
                $foreign = $blueprint->foreign($column)->references('id')->on($references);
                if ($action === 'set null') {
                    $foreign->nullOnDelete();
                } else {
                    $foreign->cascadeOnDelete();
                }
            });
        }
    }
};
