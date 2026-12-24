<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use Illuminate\Support\Facades\DB;

class PurchaseOrderService
{
    /**
     * Persist a purchase order header plus its line items inside a transaction.
     * All monetary totals are recalculated server-side — client totals are ignored.
     *
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     */
    public function save(PurchaseOrder $order, array $header, array $lines): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $header, $lines): PurchaseOrder {
            $totals = $this->calculateTotals($lines, $header);

            $order->fill(array_merge($header, $totals));
            $order->save();

            $order->items()->delete();

            foreach ($lines as $index => $line) {
                $order->items()->create($this->calculateLine($line) + [
                    'sort_order' => $index,
                ]);
            }

            return $order->refresh();
        });
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $header
     * @return array{subtotal: float, discount_total: float, tax_total: float, grand_total: float}
     */
    public function calculateTotals(array $lines, array $header): array
    {
        $subtotal = 0.0;
        $discountTotal = 0.0;
        $taxTotal = 0.0;

        foreach ($lines as $line) {
            $calculated = $this->calculateLine($line);
            // Subtotal = taxable line value (gross - discount, before tax).
            $subtotal += (float) $calculated['line_total'] - (float) $calculated['tax_amount'];
            $discountTotal += (float) $calculated['discount_amount'];
            $taxTotal += (float) $calculated['tax_amount'];
        }

        $shipping = (float) ($header['shipping_charges'] ?? 0);
        $other = (float) ($header['other_charges'] ?? 0);

        return [
            'subtotal' => round($subtotal, 4),
            'discount_total' => round($discountTotal, 4),
            'tax_total' => round($taxTotal, 4),
            'grand_total' => round($subtotal + $taxTotal + $shipping + $other, 4),
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array{item_id: int, unit_id: int, description: string|null, quantity: float, unit_price: float, discount_percent: float, discount_amount: float, tax_percent: float, tax_amount: float, line_total: float}
     */
    public function calculateLine(array $line): array
    {
        $quantity = (float) $line['quantity'];
        $unitPrice = (float) ($line['unit_price'] ?? 0);
        $discountPercent = min(100.0, max(0.0, (float) ($line['discount_percent'] ?? 0)));
        $taxPercent = max(0.0, (float) ($line['tax_percent'] ?? 0));

        $gross = round($quantity * $unitPrice, 4);
        $discountAmount = round($gross * $discountPercent / 100, 4);
        $taxable = round($gross - $discountAmount, 4);
        $taxAmount = round($taxable * $taxPercent / 100, 4);
        $lineTotal = round($taxable + $taxAmount, 4);

        return [
            'item_id' => (int) $line['item_id'],
            'unit_id' => (int) $line['unit_id'],
            'description' => $line['description'] ?? null,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'discount_percent' => $discountPercent,
            'discount_amount' => $discountAmount,
            'tax_percent' => $taxPercent,
            'tax_amount' => $taxAmount,
            'line_total' => $lineTotal,
        ];
    }
}
