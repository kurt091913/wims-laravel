<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function transact(array $data, int $userId): void
    {
        DB::transaction(function () use ($data, $userId) {
            $this->transactItem($data, $userId);
        });
    }

    /**
     * Records all of the rows submitted from one Stock Transaction form.
     * The first row keeps the form token, so a repeat post rejects the whole
     * batch before any additional item can be changed.
     */
    public function transactBatch(array $data, int $userId): void
    {
        DB::transaction(function () use ($data, $userId) {
            $firstRow = true;
            foreach ($data['items'] as $row) {
                $this->transactItem([
                    ...$data,
                    ...$row,
                    'request_token' => $firstRow ? $data['request_token'] : (string) Str::uuid(),
                ], $userId);
                $firstRow = false;
            }
        });
    }

    private function transactItem(array $data, int $userId): void
    {
        $item = DB::table('inventory_items')->lockForUpdate()->find($data['item_id']);

        if (! $item) {
            throw ValidationException::withMessages(['item_id' => 'Selected inventory item was not found.']);
        }

        $quantity = (float) $data['quantity'];
        $out = in_array($data['transaction_type'], ['issue', 'adjust_out'], true);
        $stockedAt = $data['transaction_type'] === 'receive'
            ? (isset($data['stocked_at']) ? Carbon::parse($data['stocked_at']) : now())
            : null;

        if ($out && (float) $item->quantity < $quantity) {
            throw ValidationException::withMessages(['quantity' => 'Insufficient stock.']);
        }

        DB::table('stock_transactions')->insert([
            'reference_no' => 'STK-'.now()->format('YmdHis').'-'.Str::upper(Str::random(8)),
            'item_id' => $data['item_id'],
            'transaction_type' => $data['transaction_type'],
            'quantity' => $quantity,
            'unit_cost' => $data['unit_cost'] ?? 0,
            // A receiving entry must always retain the recorded stock-in
            // time, rather than relying solely on its audit timestamp.
            'stocked_at' => $stockedAt,
            'requester_name' => $data['requester_name'] ?? null,
            'requester_department' => $data['requester_department'] ?? null,
            'remarks' => $data['remarks'] ?? null,
            'request_token' => $data['request_token'] ?? (string) Str::uuid(),
            'performed_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $itemQuery = DB::table('inventory_items')->where('id', $item->id);
        $extra = ['updated_at' => now()];

        if ($out) {
            $itemQuery->decrement('quantity', $quantity, $extra);
        } else {
            $itemQuery->increment('quantity', $quantity, $extra);
        }

        app(LowStockNotifications::class)->send(
            $itemQuery->first(), (float) $item->quantity, $userId
        );
    }
}
