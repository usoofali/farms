<?php

namespace App\Actions\Sales;

use App\Enums\EggStockMovementType;
use App\Enums\PaymentStatus;
use App\Enums\SaleProductType;
use App\Enums\SaleReturnCondition;
use App\Enums\SaleStatus;
use App\Models\EggStockMovement;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcessSaleReturnAction
{
    /**
     * Process an authorised customer return without deleting or overwriting the original invoice.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Sale $sale, array $data, User $actor): SaleReturn
    {
        return DB::transaction(function () use ($sale, $data, $actor): SaleReturn {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($lockedSale->status === SaleStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'sale_item_id' => 'This invoice has already been cancelled.',
                ]);
            }

            /** @var SaleItem $item */
            $item = SaleItem::query()
                ->whereKey((int) $data['sale_item_id'])
                ->where('sale_id', $lockedSale->id)
                ->firstOrFail();

            $alreadyReturned = (float) $item->returns()->sum('quantity');
            $returnQty = round((float) $data['quantity'], 2);
            $maxReturnable = round((float) $item->quantity - $alreadyReturned, 2);

            if ($returnQty <= 0 || $returnQty > $maxReturnable) {
                throw ValidationException::withMessages([
                    'quantity' => "Return quantity cannot exceed {$maxReturnable} {$item->unit}(s).",
                ]);
            }

            $condition = SaleReturnCondition::from((string) $data['condition']);
            $returnEggs = null;

            if ($item->product_type === SaleProductType::Eggs && $item->egg_grade_id !== null && $item->quantity_eggs !== null) {
                $eggsPerUnit = $item->quantity > 0 ? ($item->quantity_eggs / (float) $item->quantity) : 30;
                $returnEggs = (int) round($returnQty * $eggsPerUnit);

                if ($condition === SaleReturnCondition::Resaleable && $returnEggs > 0) {
                    $prevBalance = (int) (EggStockMovement::query()
                        ->where('farm_id', $lockedSale->farm_id)
                        ->where('egg_grade_id', $item->egg_grade_id)
                        ->lockForUpdate()
                        ->latest('id')
                        ->value('balance_after_eggs') ?? 0);

                    EggStockMovement::query()->create([
                        'farm_id' => $lockedSale->farm_id,
                        'egg_grade_id' => $item->egg_grade_id,
                        'movement_date' => $data['return_date'],
                        'type' => EggStockMovementType::ReturnIn,
                        'quantity_eggs' => $returnEggs,
                        'balance_after_eggs' => $prevBalance + $returnEggs,
                        'reference_type' => Sale::class,
                        'reference_id' => $lockedSale->id,
                        'reason' => "Customer return: {$data['reason']}",
                        'recorded_by' => $actor->id,
                    ]);
                }
            }

            $refundAmount = isset($data['refund_amount']) && $data['refund_amount'] !== ''
                ? round((float) $data['refund_amount'], 2)
                : round($returnQty * (float) $item->unit_price, 2);

            /** @var SaleReturn $returnRecord */
            $returnRecord = SaleReturn::query()->create([
                'sale_id' => $lockedSale->id,
                'sale_item_id' => $item->id,
                'return_date' => $data['return_date'],
                'quantity' => $returnQty,
                'quantity_eggs' => $returnEggs,
                'condition' => $condition,
                'refund_amount' => $refundAmount,
                'reason' => $data['reason'],
                'recorded_by' => $actor->id,
                'approved_by' => $actor->id,
            ]);

            $newTotal = max(0.0, round((float) $lockedSale->total_amount - $refundAmount, 2));
            $newBalance = max(0.0, round($newTotal - (float) $lockedSale->amount_paid, 2));

            $lockedSale->update([
                'total_amount' => $newTotal,
                'balance_due' => $newBalance,
                'payment_status' => $newTotal <= 0
                    ? PaymentStatus::Reversed
                    : ($newBalance <= 0 ? PaymentStatus::Paid : ((float) $lockedSale->amount_paid > 0 ? PaymentStatus::Partial : PaymentStatus::Unpaid)),
            ]);

            return $returnRecord;
        });
    }
}
