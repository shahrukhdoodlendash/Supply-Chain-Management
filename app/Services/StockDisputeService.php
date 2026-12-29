<?php

namespace App\Services;

use App\Enums\DisputePriority;
use App\Enums\DisputeResolution;
use App\Enums\DisputeStatus;
use App\Enums\DisputeType;
use App\Enums\TransferInStatus;
use App\Models\StockDispute;
use App\Models\StockDisputeNote;
use App\Models\TransferInItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock dispute lifecycle. Disputes are investigation records only —
 * they NEVER mutate stock, TI lines or transfer quantities. Any future
 * stock correction must go through a separate authorized workflow.
 */
class StockDisputeService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * Open a dispute against a verified TI line.
     *
     * @param  array{type: string, description?: string|null, priority?: string|null, claimed_quantity?: float|null}  $data
     */
    public function openFromTransferInItem(TransferInItem $line, array $data, User $user): StockDispute
    {
        $ti = $line->transferIn()->with('items')->firstOrFail();

        if ($ti->status !== TransferInStatus::Verified) {
            throw ValidationException::withMessages([
                'transfer_in_item_id' => 'Disputes can only be raised against verified Transfer Ins.',
            ]);
        }

        $type = DisputeType::tryFrom((string) ($data['type'] ?? ''));

        if ($type === null) {
            throw ValidationException::withMessages(['type' => 'Invalid dispute type.']);
        }

        $this->assertDiscrepancyExists($line, $type);
        $this->assertNoDuplicate($line, $type);

        return DB::transaction(function () use ($line, $ti, $type, $data, $user): StockDispute {
            $dispute = StockDispute::create([
                'dispute_number' => $this->nextDisputeNumber(),
                'transfer_in_id' => $ti->id,
                'transfer_in_item_id' => $line->id,
                'warehouse_transfer_id' => $ti->warehouse_transfer_id,
                'warehouse_transfer_item_id' => $line->warehouse_transfer_item_id,
                'item_id' => $line->item_id,
                'warehouse_id' => $ti->warehouse_id,
                'type' => $type,
                'status' => DisputeStatus::Open,
                'priority' => DisputePriority::tryFrom((string) ($data['priority'] ?? '')) ?? DisputePriority::Normal,
                'claimed_quantity' => $data['claimed_quantity'] ?? $this->defaultClaimedQuantity($line, $type),
                'description' => trim((string) ($data['description'] ?? '')),
                'claimed_by' => $user->id,
            ]);

            $this->logger->log('stock_disputes', 'create',
                "Opened dispute {$dispute->dispute_number} ({$type->label()}) on TI {$ti->ti_number}.",
                $dispute,
                [
                    'transfer_in_id' => $ti->id,
                    'transfer_in_item_id' => $line->id,
                    'type' => $type->value,
                    'claimed_quantity' => (float) $dispute->claimed_quantity,
                ]);

            return $dispute;
        });
    }

    /**
     * Change priority (stock_disputes.edit).
     */
    public function setPriority(StockDispute $dispute, DisputePriority $priority, User $user): StockDispute
    {
        $this->assertNotClosed($dispute);

        if ($dispute->priority === $priority) {
            return $dispute;
        }

        $previous = $dispute->priority->value;
        $dispute->update(['priority' => $priority]);

        $this->logger->log('stock_disputes', 'priority',
            "Changed priority of {$dispute->dispute_number} from {$previous} to {$priority->value}.",
            $dispute,
            ['from' => $previous, 'to' => $priority->value]);

        return $dispute;
    }

    /**
     * Assign the dispute to a user (stock_disputes.assign).
     */
    public function assign(StockDispute $dispute, ?int $userId, User $actor): StockDispute
    {
        $this->assertNotClosed($dispute);

        if ($userId !== null) {
            User::query()->findOrFail($userId);
        }

        $previous = $dispute->assigned_to;

        if ($previous === $userId) {
            return $dispute;
        }

        $dispute->update(['assigned_to' => $userId]);

        $this->logger->log('stock_disputes', 'assign',
            "Assigned {$dispute->dispute_number} to ".($userId ? User::find($userId)?->name : 'unassigned').'.',
            $dispute,
            ['from' => $previous, 'to' => $userId]);

        return $dispute;
    }

    /**
     * Generic lifecycle transition driven by DisputeStatus::allowedTransitions().
     */
    public function transition(StockDispute $dispute, DisputeStatus $target, User $user, ?string $note = null): StockDispute
    {
        if ($dispute->status === DisputeStatus::Closed) {
            throw ValidationException::withMessages(['status' => 'Closed disputes cannot be modified.']);
        }

        if (! $dispute->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => "Cannot move dispute from {$dispute->status->label()} to {$target->label()}.",
            ]);
        }

        if ($target === DisputeStatus::Resolved || $target === DisputeStatus::Closed) {
            throw ValidationException::withMessages([
                'status' => 'Use the dedicated resolve/close actions for terminal transitions.',
            ]);
        }

        $previous = $dispute->status->value;
        $dispute->update(['status' => $target]);

        if ($note !== null && trim($note) !== '') {
            $this->addNote($dispute, $note, $user);
        }

        $this->logger->log('stock_disputes', 'status',
            "Changed {$dispute->dispute_number} status from {$previous} to {$target->value}.",
            $dispute,
            ['from' => $previous, 'to' => $target->value]);

        return $dispute;
    }

    /**
     * Resolve the dispute — requires resolution type + notes. Never
     * touches stock or TI records.
     */
    public function resolve(StockDispute $dispute, User $user, array $data): StockDispute
    {
        if ($dispute->status === DisputeStatus::Closed) {
            throw ValidationException::withMessages(['status' => 'Closed disputes cannot be modified.']);
        }

        if (! $dispute->status->canTransitionTo(DisputeStatus::Resolved)) {
            throw ValidationException::withMessages([
                'status' => "Cannot resolve a dispute in {$dispute->status->label()} status.",
            ]);
        }

        $resolution = DisputeResolution::tryFrom((string) ($data['resolution_type'] ?? ''));

        if ($resolution === null) {
            throw ValidationException::withMessages(['resolution_type' => 'A resolution type is required.']);
        }

        $notes = trim((string) ($data['resolution_notes'] ?? ''));

        if ($notes === '') {
            throw ValidationException::withMessages(['resolution_notes' => 'Resolution notes are required.']);
        }

        $previous = $dispute->status->value;
        $dispute->update([
            'status' => DisputeStatus::Resolved,
            'resolution_type' => $resolution,
            'resolution_notes' => $notes,
            'resolved_by' => $user->id,
            'resolved_at' => now(),
        ]);

        $this->logger->log('stock_disputes', 'resolve',
            "Resolved {$dispute->dispute_number} as {$resolution->label()}.",
            $dispute,
            [
                'from_status' => $previous,
                'resolution_type' => $resolution->value,
                'resolution_notes' => $notes,
            ]);

        return $dispute;
    }

    /**
     * Close a resolved dispute — terminal state.
     */
    public function close(StockDispute $dispute, User $user): StockDispute
    {
        if ($dispute->status !== DisputeStatus::Resolved) {
            throw ValidationException::withMessages([
                'status' => 'Only resolved disputes can be closed.',
            ]);
        }

        $dispute->update(['status' => DisputeStatus::Closed]);

        $this->logger->log('stock_disputes', 'close',
            "Closed dispute {$dispute->dispute_number}.",
            $dispute);

        return $dispute;
    }

    /**
     * Add an investigation note (stock_disputes.edit).
     */
    public function addNote(StockDispute $dispute, string $note, User $user): StockDisputeNote
    {
        $this->assertNotClosed($dispute);

        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages(['note' => 'Note cannot be empty.']);
        }

        $record = $dispute->notes()->create(['user_id' => $user->id, 'note' => $note]);

        $this->logger->log('stock_disputes', 'note',
            "Added note to {$dispute->dispute_number}.",
            $dispute,
            ['note' => $note]);

        return $record;
    }

    /**
     * Discrepancy candidates on a TI line that can be disputed.
     *
     * @return array<int, array{type: string, label: string, quantity: float}>
     */
    public function discrepancyCandidates(TransferInItem $line): array
    {
        $candidates = [];

        if ((float) $line->missing_quantity > 0) {
            $candidates[] = ['type' => DisputeType::Missing->value, 'label' => DisputeType::Missing->label(), 'quantity' => (float) $line->missing_quantity];
        }

        if ((float) $line->damaged_quantity > 0) {
            $candidates[] = ['type' => DisputeType::Damaged->value, 'label' => DisputeType::Damaged->label(), 'quantity' => (float) $line->damaged_quantity];
        }

        if ((float) $line->rejected_quantity > 0) {
            $candidates[] = ['type' => DisputeType::Rejected->value, 'label' => DisputeType::Rejected->label(), 'quantity' => (float) $line->rejected_quantity];
        }

        if ($line->received_item_id !== null && (int) $line->received_item_id !== (int) $line->item_id) {
            $candidates[] = ['type' => DisputeType::IncorrectItem->value, 'label' => DisputeType::IncorrectItem->label(), 'quantity' => (float) $line->accepted_quantity];
        }

        return $candidates;
    }

    /**
     * @return array<string, true>
     */
    public function existingDisputeTypes(TransferInItem $line): array
    {
        return StockDispute::query()
            ->where('transfer_in_item_id', $line->id)
            ->whereNotIn('status', [DisputeStatus::Closed])
            ->pluck('type')
            ->mapWithKeys(fn ($t) => [$t->value => true])
            ->all();
    }

    public function nextDisputeNumber(): string
    {
        $latest = StockDispute::query()->withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'DSP-'.str_pad((string) ($latest + 1), 5, '0', STR_PAD_LEFT);
    }

    private function defaultClaimedQuantity(TransferInItem $line, DisputeType $type): float
    {
        return match ($type) {
            DisputeType::Missing => (float) $line->missing_quantity,
            DisputeType::Damaged => (float) $line->damaged_quantity,
            DisputeType::Rejected => (float) $line->rejected_quantity,
            DisputeType::IncorrectItem => (float) $line->accepted_quantity,
        };
    }

    private function assertDiscrepancyExists(TransferInItem $line, DisputeType $type): void
    {
        $exists = match ($type) {
            DisputeType::Missing => (float) $line->missing_quantity > 0,
            DisputeType::Damaged => (float) $line->damaged_quantity > 0,
            DisputeType::Rejected => (float) $line->rejected_quantity > 0,
            DisputeType::IncorrectItem => $line->received_item_id !== null && (int) $line->received_item_id !== (int) $line->item_id,
        };

        if (! $exists) {
            throw ValidationException::withMessages([
                'type' => "No {$type->label()} discrepancy exists on this TI line.",
            ]);
        }
    }

    private function assertNoDuplicate(TransferInItem $line, DisputeType $type): void
    {
        $exists = StockDispute::query()
            ->where('transfer_in_item_id', $line->id)
            ->where('type', $type)
            ->whereNotIn('status', [DisputeStatus::Closed])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'type' => 'An active dispute already exists for this discrepancy.',
            ]);
        }
    }

    private function assertNotClosed(StockDispute $dispute): void
    {
        if ($dispute->status === DisputeStatus::Closed) {
            throw ValidationException::withMessages(['status' => 'Closed disputes cannot be modified.']);
        }
    }
}
