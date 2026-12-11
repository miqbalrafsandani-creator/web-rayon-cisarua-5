<?php

namespace App\Http\Controllers;

use App\Models\CashTransaction;
use App\Models\Rayon;
use App\Support\CurrentRayon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashTransactionController extends Controller
{
    public function index(Request $request): View
    {
        $rayonId = $this->currentRayon()->id;

        $transactions = CashTransaction::query()
            ->forRayon($rayonId)
            ->with('recordedBy')
            ->when($request->filled('search'), fn ($query) => $query->where('description', 'like', '%'.$request->string('search')->toString().'%'))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')->toString()))
            ->when($request->filled('date'), fn ($query) => $query->whereDate('transaction_date', $request->string('date')->toString()))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $summary = CashTransaction::query()
            ->forRayon($rayonId)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'pemasukan' THEN amount ELSE 0 END), 0) as total_income")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'pengeluaran' THEN amount ELSE 0 END), 0) as total_expense")
            ->first();

        $totalIncome = self::decimalString($summary->total_income ?? 0);
        $totalExpense = self::decimalString($summary->total_expense ?? 0);

        return view('cash.index', [
            'transactions' => $transactions,
            'totalIncome' => $totalIncome,
            'totalExpense' => $totalExpense,
            'balance' => bcsub($totalIncome, $totalExpense, 2),
            'types' => CashTransaction::TYPES,
        ]);
    }

    public function create(): View
    {
        return view('cash.create');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('create', CashTransaction::class), 403);

        $data = $this->validatedData($request);
        $data['rayon_id'] = $this->currentRayon()->id;
        $data['recorded_by'] = $request->user()->id;

        DB::transaction(function () use ($data) {
            CashTransaction::create($data);
        });

        return to_route('cash.index')->with('success', 'Transaksi uang kas berhasil ditambahkan.');
    }

    public function edit(CashTransaction $cashTransaction): View
    {
        abort_unless(auth()->user()->can('update', $cashTransaction), 404);

        return view('cash.edit', [
            'transaction' => $cashTransaction,
            'types' => CashTransaction::TYPES,
        ]);
    }

    public function update(Request $request, CashTransaction $cashTransaction): RedirectResponse
    {
        abort_unless($request->user()->can('update', $cashTransaction), 404);

        $data = $this->validatedData($request);
        $data['recorded_by'] = $request->user()->id;

        DB::transaction(function () use ($cashTransaction, $data) {
            $cashTransaction->update($data);
        });

        return to_route('cash.index')->with('success', 'Transaksi uang kas berhasil diperbarui.');
    }

    public function destroy(CashTransaction $cashTransaction): RedirectResponse
    {
        abort_unless(auth()->user()->can('delete', $cashTransaction), 404);

        DB::transaction(function () use ($cashTransaction) {
            $cashTransaction->delete();
        });

        return to_route('cash.index')->with('success', 'Transaksi uang kas berhasil dihapus.');
    }

    private static function decimalString(mixed $value): string
    {
        if (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', trim($value))) {
            return bcadd(trim($value), '0', 2);
        }

        return bcadd(number_format((float) $value, 2, '.', ''), '0', 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request): array
    {
        $type = strtolower(trim((string) ($request->input('type') ?? '')));
        $type = match ($type) {
            'income', 'masuk', 'in' => CashTransaction::TYPE_INCOME,
            'expense', 'keluar', 'out' => CashTransaction::TYPE_EXPENSE,
            default => $type,
        };

        $request->merge([
            'type' => $type,
            'description' => $request->input('description') ?? $request->input('keterangan'),
            'transaction_date' => $request->input('transaction_date') ?? $request->input('date') ?? $request->input('tanggal'),
        ]);

        return $request->validate([
            'type' => ['required', Rule::in(CashTransaction::TYPES)],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'transaction_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
        ]);
    }

    private function currentRayon(): Rayon
    {
        $rayon = app(CurrentRayon::class)->get();

        abort_if($rayon === null, 403, 'Rayon aktif tidak tersedia untuk akun Anda. Hubungi pengelola teknis.');

        return $rayon;
    }
}
