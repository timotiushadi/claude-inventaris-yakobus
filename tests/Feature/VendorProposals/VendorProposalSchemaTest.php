<?php

namespace Tests\Feature\VendorProposals;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Checkpoint 6.9a, A1 -- bentuk dua migrasi usulan status vendor (`2026_11_15_01000{1,2}`): kolom PERSIS berurut, nama indeks dan
 * jenisnya (UNIQUE `vsp_pending_asset_unique`, `fui_proposal_unique`), kunci asing RESTRICT ke tabel yang benar, slot
 * `pending_asset_id` TANPA kunci asing, serta naik-turun-naik bersih. Bukti naik-turun dan galat 1553 di MySQL ada di grup `mysql`
 * (M138, tahap berikutnya).
 */
class VendorProposalSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, bool> nama indeks => unik
     */
    private function indexes(string $table): array
    {
        return collect(Schema::getIndexes($table))
            ->reject(fn (array $index): bool => $index['primary'])
            ->mapWithKeys(fn (array $index): array => [$index['name'] => $index['unique']])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function columnsOf(string $index, string $table): array
    {
        return collect(Schema::getIndexes($table))->firstWhere('name', $index)['columns'];
    }

    /**
     * @return array<string, string> kolom kunci asing => "tabel induk:on delete"
     */
    private function foreignKeys(string $table): array
    {
        return collect(Schema::getForeignKeys($table))
            ->mapWithKeys(fn (array $key): array => [implode(',', $key['columns']) => $key['foreign_table'].':'.strtolower((string) $key['on_delete'])])
            ->sortKeys()
            ->all();
    }

    public function test_a1_vendor_status_proposals_has_exactly_the_documented_columns_in_order_and_indexes(): void
    {
        $this->assertSame([
            'id', 'tenant_id', 'purchase_order_id', 'purchase_order_item_id', 'vendor_work_item_id', 'asset_id', 'work_session_id',
            'from_status_id', 'proposed_status_id', 'vendor_note', 'decision', 'pending_asset_id', 'decided_by', 'decided_at',
            'decision_note', 'created_at', 'updated_at', 'auto_rejection',
        ], Schema::getColumnListing('vendor_status_proposals'));

        $indexes = $this->indexes('vendor_status_proposals');
        $this->assertEqualsCanonicalizing([
            'vsp_pending_asset_unique', 'vsp_tenant_decision_idx', 'vsp_po_created_idx', 'vsp_item_idx', 'vsp_work_item_idx',
            'vsp_asset_idx', 'vsp_ws_idx', 'vsp_from_status_idx', 'vsp_proposed_status_idx', 'vsp_decided_by_idx',
        ], array_keys($indexes), 'Himpunan nama indeks PERSIS.');

        $this->assertTrue($indexes['vsp_pending_asset_unique']);

        foreach (array_diff(array_keys($indexes), ['vsp_pending_asset_unique']) as $name) {
            $this->assertFalse($indexes[$name], "{$name} bukan UNIQUE.");
        }

        $this->assertSame(['pending_asset_id'], $this->columnsOf('vsp_pending_asset_unique', 'vendor_status_proposals'));
        $this->assertSame(['tenant_id', 'decision', 'created_at'], $this->columnsOf('vsp_tenant_decision_idx', 'vendor_status_proposals'));
        $this->assertSame(['purchase_order_id', 'created_at'], $this->columnsOf('vsp_po_created_idx', 'vendor_status_proposals'));
        $this->assertSame(['purchase_order_item_id'], $this->columnsOf('vsp_item_idx', 'vendor_status_proposals'));
        $this->assertSame(['vendor_work_item_id', 'created_at'], $this->columnsOf('vsp_work_item_idx', 'vendor_status_proposals'));
        $this->assertSame(['asset_id'], $this->columnsOf('vsp_asset_idx', 'vendor_status_proposals'));
        $this->assertSame(['work_session_id'], $this->columnsOf('vsp_ws_idx', 'vendor_status_proposals'));
        $this->assertSame(['from_status_id'], $this->columnsOf('vsp_from_status_idx', 'vendor_status_proposals'));
        $this->assertSame(['proposed_status_id'], $this->columnsOf('vsp_proposed_status_idx', 'vendor_status_proposals'));
        $this->assertSame(['decided_by'], $this->columnsOf('vsp_decided_by_idx', 'vendor_status_proposals'));

        $foreign = $this->foreignKeys('vendor_status_proposals');
        $this->assertSame([
            'asset_id' => 'assets:restrict',
            'decided_by' => 'users:restrict',
            'from_status_id' => 'master_statuses:restrict',
            'proposed_status_id' => 'master_statuses:restrict',
            'purchase_order_id' => 'purchase_orders:restrict',
            'purchase_order_item_id' => 'purchase_order_items:restrict',
            'tenant_id' => 'tenants:restrict',
            'vendor_work_item_id' => 'vendor_work_items:restrict',
            'work_session_id' => 'work_sessions:restrict',
        ], $foreign);
        $this->assertArrayNotHasKey('pending_asset_id', $foreign, 'Slot sengaja TANPA kunci asing.');
    }

    public function test_a1_follow_up_items_has_the_documented_shape(): void
    {
        $this->assertSame([
            'id', 'tenant_id', 'vendor_status_proposal_id', 'asset_id', 'status', 'closed_by', 'closed_at', 'closed_note',
            'created_at', 'updated_at',
        ], Schema::getColumnListing('follow_up_items'));

        $indexes = $this->indexes('follow_up_items');
        $this->assertEqualsCanonicalizing(['fui_proposal_unique', 'fui_tenant_status_idx', 'fui_asset_idx', 'fui_closed_by_idx'], array_keys($indexes), 'Himpunan nama indeks PERSIS.');
        $this->assertTrue($indexes['fui_proposal_unique']);
        $this->assertFalse($indexes['fui_tenant_status_idx']);
        $this->assertFalse($indexes['fui_asset_idx']);
        $this->assertFalse($indexes['fui_closed_by_idx']);
        $this->assertSame(['vendor_status_proposal_id'], $this->columnsOf('fui_proposal_unique', 'follow_up_items'));
        $this->assertSame(['tenant_id', 'status', 'created_at'], $this->columnsOf('fui_tenant_status_idx', 'follow_up_items'));
        $this->assertSame(['asset_id'], $this->columnsOf('fui_asset_idx', 'follow_up_items'));
        $this->assertSame(['closed_by'], $this->columnsOf('fui_closed_by_idx', 'follow_up_items'));

        $this->assertSame([
            'asset_id' => 'assets:restrict',
            'closed_by' => 'users:restrict',
            'tenant_id' => 'tenants:restrict',
            'vendor_status_proposal_id' => 'vendor_status_proposals:restrict',
        ], $this->foreignKeys('follow_up_items'));
    }

    public function test_a1_the_two_migrations_roll_back_and_migrate_up_again_cleanly(): void
    {
        $paths = [
            'database/migrations/2026_11_16_010001_add_auto_rejection_to_vendor_status_proposals.php',
            'database/migrations/2026_11_15_010002_create_follow_up_items_table.php',
            'database/migrations/2026_11_15_010001_create_vendor_status_proposals_table.php',
        ];

        foreach ($paths as $path) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback {$path}\n".Artisan::output());
        }

        $this->assertFalse(Schema::hasTable('follow_up_items'));
        $this->assertFalse(Schema::hasTable('vendor_status_proposals'));
        $this->assertTrue(Schema::hasTable('vendor_work_items'), 'Tabel pekerjaan vendor tidak ikut tergulung.');

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());

        $this->assertTrue(Schema::hasTable('vendor_status_proposals'));
        $this->assertTrue(Schema::hasTable('follow_up_items'));
        $this->assertTrue($this->indexes('vendor_status_proposals')['vsp_pending_asset_unique']);
        $this->assertTrue($this->indexes('follow_up_items')['fui_proposal_unique']);
    }
}
