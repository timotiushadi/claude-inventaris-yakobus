<?php

namespace Tests\Feature\Schema;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Bentuk tabel Buku Perpindahan Antar Tenant (checkpoint 5.5a, ADR-0012,
 * `database-schema.md` §5.6): kolom, indeks bernama, dan kunci asing.
 */
class InterTenantTransferSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<array{name: string, columns: list<string>, unique: bool}>
     */
    private function indexes(string $table): array
    {
        return Schema::getIndexes($table);
    }

    private function hasIndex(string $table, string $name, bool $unique = false): bool
    {
        foreach ($this->indexes($table) as $index) {
            if ($index['name'] === $name && $index['unique'] === $unique) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function foreignKeyColumns(string $table): array
    {
        return collect(Schema::getForeignKeys($table))->flatMap(fn (array $fk): array => $fk['columns'])->all();
    }

    public function test_the_ledger_table_has_the_final_columns_and_indexes(): void
    {
        $this->assertTrue(Schema::hasColumns('inter_tenant_transfers', [
            'id', 'transfer_number', 'type', 'status', 'from_tenant_id', 'to_tenant_id', 'from_asset_id', 'to_asset_id',
            'to_draft_id', 'asset_loan_id', 'from_asset_number', 'to_asset_number', 'from_room_text', 'to_room_text',
            'item_description', 'note', 'created_by', 'backfilled_at', 'created_at', 'updated_at',
        ]));

        foreach (['itt_from_tenant_created_index', 'itt_to_tenant_created_index', 'itt_from_tenant_status_index', 'itt_to_tenant_status_index', 'itt_to_draft_id_index'] as $name) {
            $this->assertTrue($this->hasIndex('inter_tenant_transfers', $name), "Indeks {$name} tidak ada.");
        }

        $this->assertTrue($this->hasIndex('inter_tenant_transfers', 'itt_asset_loan_id_unique', true));
        $this->assertTrue(collect($this->indexes('inter_tenant_transfers'))->contains(
            fn (array $index): bool => $index['unique'] && $index['columns'] === ['transfer_number'],
        ));
    }

    public function test_to_draft_id_has_no_foreign_key_but_the_other_references_do(): void
    {
        $foreign = $this->foreignKeyColumns('inter_tenant_transfers');

        $this->assertNotContains('to_draft_id', $foreign);

        foreach (['from_tenant_id', 'to_tenant_id', 'from_asset_id', 'to_asset_id', 'asset_loan_id', 'created_by'] as $column) {
            $this->assertContains($column, $foreign, "Kolom {$column} harus punya kunci asing.");
        }
    }

    public function test_the_steps_table_is_append_only_shaped_with_the_named_unique_index(): void
    {
        $this->assertTrue(Schema::hasColumns('inter_tenant_transfer_steps', [
            'id', 'inter_tenant_transfer_id', 'from_tenant_id', 'to_tenant_id', 'step', 'actor_id', 'occurred_at', 'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('inter_tenant_transfer_steps', 'updated_at'));
        $this->assertTrue($this->hasIndex('inter_tenant_transfer_steps', 'itt_steps_transfer_step_unique', true));
    }

    public function test_the_counter_table_is_unique_per_tenant_and_year(): void
    {
        $this->assertTrue(Schema::hasColumns('inter_tenant_transfer_counters', ['id', 'tenant_id', 'year', 'last_number']));
        $this->assertTrue($this->hasIndex('inter_tenant_transfer_counters', 'itt_counters_tenant_year_unique', true));
    }

    public function test_borrowers_carry_the_internal_tenant_pointer(): void
    {
        $this->assertTrue(Schema::hasColumn('borrowers', 'internal_tenant_id'));
        $this->assertContains('internal_tenant_id', $this->foreignKeyColumns('borrowers'));
        $this->assertTrue($this->hasIndex('borrowers', 'borrowers_internal_tenant_id_index'));
    }
}
