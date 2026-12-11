<?php

namespace App\Actions\Procurement;

use App\Actions\Inventory\RecordInventoryTransactionAction;
use App\Enums\InventoryTransactionType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Farm;
use App\Models\InventoryItem;
use App\Models\Procurement;
use App\Models\ProcurementItem;
use App\Models\ProcurementPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateProcurementAction
{
    public function __construct(
        private RecordInventoryTransactionAction $recordInventory,
    ) {}

    /**
     * Record a supplier purchase, restock linked inventory items in canonical units, and record initial payment.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): Procurement
    {
        return DB::transaction(function () use ($data, $actor): Procurement {
            /** @var Farm $farm */
            $farm = Farm::query()->findOrFail((int) $data['farm_id']);

            /** @var list<array<string, mixed>> $items */
            $items = $data['items'];

            $totalAmount = 0.0;
            $preparedItems = [];

            foreach ($items as $line) {
                $qty = (float) $line['input_quantity'];
                $unitCost = (float) $line['unit_cost'];
                $lineTotal = round($qty * $unitCost, 2);
                $totalAmount += $lineTotal;

                $preparedItems[] = [
                    'inventory_item_id' => ! empty($line['inventory_item_id']) ? (int) $line['inventory_item_id'] : null,
                    'description' => (string) $line['description'],
                    'input_quantity' => $qty,
                    'input_unit' => (string) $line['input_unit'],
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                ];
            }

            $amountPaid = min($totalAmount, max(0.0, round((float) ($data['amount_paid'] ?? 0), 2)));
            $balanceDue = round($totalAmount - $amountPaid, 2);
            $paymentStatus = match (true) {
                $balanceDue <= 0 => PaymentStatus::Paid,
                $amountPaid > 0 => PaymentStatus::Partial,
                default => PaymentStatus::Unpaid,
            };

            $reference = sprintf(
                'PO-%s-%s-%04d',
                strtoupper($farm->code),
                now()->format('Ymd'),
                Procurement::query()->count() + 1,
            );

            while (Procurement::query()->where('reference', $reference)->exists()) {
                $reference = sprintf('PO-%s-%s-%04d', strtoupper($farm->code), now()->format('Ymd'), random_int(1000, 9999));
            }

            /** @var Procurement $procurement */
            $procurement = Procurement::query()->create([
                'reference' => $reference,
                'farm_id' => $farm->id,
                'supplier_id' => (int) $data['supplier_id'],
                'purchase_date' => $data['purchase_date'],
                'invoice_number' => $data['invoice_number'] ?? null,
                'total_amount' => $totalAmount,
                'amount_paid' => $amountPaid,
                'balance_due' => $balanceDue,
                'payment_status' => $paymentStatus,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            foreach ($preparedItems as $line) {
                ProcurementItem::query()->create([
                    'procurement_id' => $procurement->id,
                    ...$line,
                ]);

                if ($line['inventory_item_id'] !== null) {
                    /** @var InventoryItem $invItem */
                    $invItem = InventoryItem::query()->findOrFail($line['inventory_item_id']);
                    $baseQty = max(0.001, $invItem->convertToBaseQuantity((float) $line['input_quantity'], $line['input_unit']));
                    $costPerBaseUnit = round($line['line_total'] / $baseQty, 2);

                    $tx = $this->recordInventory->execute([
                        'inventory_item_id' => $invItem->id,
                        'type' => InventoryTransactionType::Receipt->value,
                        'input_quantity' => $line['input_quantity'],
                        'input_unit' => $line['input_unit'],
                        'unit_cost' => $costPerBaseUnit,
                        'transaction_date' => $data['purchase_date'],
                        'reason' => "Purchase {$reference}",
                    ], $actor);

                    $tx->update(['procurement_id' => $procurement->id]);
                }
            }

            if ($amountPaid > 0) {
                ProcurementPayment::query()->create([
                    'procurement_id' => $procurement->id,
                    'payment_date' => $data['purchase_date'],
                    'amount' => $amountPaid,
                    'method' => $data['payment_method'] ?? PaymentMethod::Cash->value,
                    'reference' => $data['payment_reference'] ?? null,
                    'notes' => 'Initial payment at purchase',
                    'recorded_by' => $actor->id,
                ]);
            }

            return $procurement->fresh(['items', 'payments', 'supplier', 'farm']) ?? $procurement;
        });
    }
}
