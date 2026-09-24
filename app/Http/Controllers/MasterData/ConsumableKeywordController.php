<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveConsumableKeywordRequest;
use App\Models\MasterConsumableKeyword;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L13 Master Kata Kunci Barang Habis Pakai (BR-16, BR-178), checkpoint
 * 3.2. Admin saja (`can:master.other.manage`). Tanpa kolom pemakaian: kata
 * kunci tidak dirujuk data lain.
 */
class ConsumableKeywordController extends Controller
{
    use DiscardsMasterRows;

    public function index(): Response
    {
        return Inertia::render('master-data/consumable-keywords', [
            'keywords' => MasterConsumableKeyword::query()->orderBy('keyword')->get()->map(fn (MasterConsumableKeyword $keyword): array => [
                'id' => $keyword->id,
                'keyword' => $keyword->keyword,
                'is_active' => $keyword->is_active,
            ])->all(),
        ]);
    }

    public function store(SaveConsumableKeywordRequest $request): RedirectResponse
    {
        MasterConsumableKeyword::query()->create(['keyword' => $request->validated('keyword'), 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.consumable-keywords.index');
    }

    public function update(SaveConsumableKeywordRequest $request, MasterConsumableKeyword $keyword): RedirectResponse
    {
        $keyword->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.consumable-keywords.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(MasterConsumableKeyword::class, $request->ids(), 'keyword');

        return to_route('master-data.consumable-keywords.index');
    }
}
