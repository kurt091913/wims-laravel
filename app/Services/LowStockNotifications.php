<?php

namespace App\Services;

use App\Mail\RecordActivityMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class LowStockNotifications
{
    public function send(object $item, ?float $previousQuantity, int $actorId): void
    {
        $status = $this->stockStatus((float) $item->quantity, (float) $item->reorder_level);

        if (! $item->is_active || $status === null) {
            return;
        }

        $previousStatus = $previousQuantity === null
            ? null
            : $this->stockStatus($previousQuantity, (float) $item->reorder_level);

        // Notify when stock first becomes critical, and again if an already
        // under-stock item reaches zero. Restocking above the minimum re-arms
        // the item for a future under-stock notification.
        if ($previousStatus === $status || ($previousStatus === 'Out of Stock' && $status === 'Under Stocks')) {
            return;
        }

        $details = [
            'Notification type' => 'Inventory · '.$status,
            'Document number' => $item->sku,
            'Status' => $status,
            'Item' => $item->name,
            'Current stock' => number_format((float) $item->quantity, 2).' '.$item->unit,
            'Minimum stock' => number_format((float) $item->reorder_level, 2).' '.$item->unit,
            'Storage Location' => $item->location ?: 'Not specified',
            'Posted by' => User::find($actorId)?->name ?? 'WIMS',
            'Posted at' => now()->format('M d, Y, h:i A T'),
        ];
        $seen = [];
        foreach (User::where('role', 'admin')->where('is_active', true)->get() as $recipient) {
            $email = trim((string) $recipient->email);
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[strtolower($email)])) {
                continue;
            }
            $seen[strtolower($email)] = true;
            Mail::to($email)->queue(new RecordActivityMail(
                $recipient->name, 'Inventory', $status, $details
            ));
        }
    }

    private function stockStatus(float $quantity, float $reorderLevel): ?string
    {
        if ($quantity <= 0) {
            return 'Out of Stock';
        }

        return $quantity <= $reorderLevel ? 'Under Stocks' : null;
    }
}
