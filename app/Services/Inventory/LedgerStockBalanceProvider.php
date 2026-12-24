<?php

namespace App\Services\Inventory;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrderItem;
use App\Services\StockLedgerService;

/**
 * StockBalanceProvider backed by the Phase 3 stock ledger.
 *
 * onHand / reserved come from stock_balances. Incoming is derived from
 * submitted purchase orders: ordered quantity minus quantities already
 * received through GRNs.
 */
class LedgerStockBalanceProvider implements StockBalanceProvider
{
    public function __construct(private readonly StockLedgerService $ledger) {}

    public function onHand(int $itemId, int $warehouseId): ?float
    {
        return $this->ledger->onHandTotal($itemId, $warehouseId);
    }

    public function reserved(int $itemId, int $warehouseId): ?float
    {
        return $this->ledger->reservedTotal($itemId, $warehouseId);
    }

    public function incoming(int $itemId, int $warehouseId): ?float
    {
        $ordered = (float) PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->where('purchase_orders.warehouse_id', $warehouseId)
            ->where('purchase_orders.status', PurchaseOrderStatus::Submitted->value)
            ->whereNull('purchase_orders.deleted_at')
            ->where('purchase_order_items.item_id', $itemId)
            ->sum('purchase_order_items.quantity');

        $received = (float) PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->join('goods_receipt_items', 'goods_receipt_items.purchase_order_item_id', '=', 'purchase_order_items.id')
            ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
            ->where('purchase_orders.warehouse_id', $warehouseId)
            ->where('purchase_orders.status', PurchaseOrderStatus::Submitted->value)
            ->whereNull('purchase_orders.deleted_at')
            ->whereNull('goods_receipts.deleted_at')
            ->where('purchase_order_items.item_id', $itemId)
            ->whereNotIn('goods_receipts.status', ['cancelled'])
            ->sum('goods_receipt_items.received_quantity');

        return max(0.0, $ordered - $received);
    }
}
