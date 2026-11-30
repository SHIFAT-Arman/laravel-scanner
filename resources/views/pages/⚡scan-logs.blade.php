<?php

use App\Models\ScanLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Scan logs')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $scanner = '';

    public string $outcome = 'all';

    #[Validate('nullable|date')]
    public string $from = '';

    #[Validate('nullable|date')]
    public string $to = '';

    public int $perPage = 25;

    public bool $showFilters = false;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedScanner(): void
    {
        $this->resetPage();
    }

    public function updatedOutcome(): void
    {
        $this->resetPage();
    }

    public function updatedFrom(): void
    {
        $this->resetPage();
    }

    public function updatedTo(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function latestScan(): ?ScanLog
    {
        return ScanLog::query()
            ->with('user:id,name,email')
            ->where('source', ScanLog::SOURCE_QR)
            ->latest('scanned_at')
            ->latest('id')
            ->first();
    }

    /** @return LengthAwarePaginator<int, ScanLog> */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        $perPage = in_array($this->perPage, [10, 25, 50, 100], true) ? $this->perPage : 25;

        return $this->logQuery()
            ->latest('scanned_at')
            ->latest('id')
            ->paginate($perPage);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<ScanLog> */
    private function logQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $search = trim($this->search);
        $scanner = trim($this->scanner);

        return ScanLog::query()
            ->with(['user:id,name,email', 'attendee:uuid,aiub_id'])
            ->where('source', ScanLog::SOURCE_QR)
            ->when($search !== '', fn ($query) => $query->where(
                fn ($query) => $query
                    ->whereLike('attendee_uuid', "%{$search}%")
                    ->orWhereLike('attendee_name', "%{$search}%"),
            ))
            ->when($scanner !== '', fn ($query) => $query->whereHas(
                'user',
                fn ($query) => $query
                    ->whereLike('name', "%{$scanner}%")
                    ->orWhereLike('email', "%{$scanner}%"),
            ))
            ->when(array_key_exists($this->outcome, ScanLog::OUTCOME_LABELS), fn ($query) => $query->where('outcome', $this->outcome))
            ->when($this->from !== '', fn ($query) => $query->whereDate('scanned_at', '>=', $this->from))
            ->when($this->to !== '', fn ($query) => $query->whereDate('scanned_at', '<=', $this->to));
    }
};
?>

<div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Scan logs') }}</flux:heading>
        <flux:text class="mt-2">{{ __('Review the latest QR scans and scan history.') }}</flux:text>
    </div>

    <flux:card class="space-y-3">
        <flux:heading size="lg">{{ __('Last scanned QR') }}</flux:heading>
        @if ($this->latestScan)
            <div class="grid gap-2 text-sm sm:grid-cols-4">
                <div><span class="font-medium">{{ __('Time') }}:</span> {{ $this->latestScan->scanned_at->toDayDateTimeString() }}</div>
                <div><span class="font-medium">{{ __('Attendee') }}:</span> {{ $this->latestScan->attendee_name ?: __('Unknown QR') }}</div>
                <div><span class="font-medium">{{ __('Scanner') }}:</span> {{ $this->latestScan->user?->name ?: __('Deleted user') }}</div>
                <div><span class="font-medium">{{ __('Outcome') }}:</span> {{ __($this->latestScan->outcomeLabel()) }}</div>
            </div>
        @else
            <flux:text>{{ __('No QR scans have been recorded yet.') }}</flux:text>
        @endif
    </flux:card>

    <flux:card>
        <div class="mb-4 flex flex-wrap items-end justify-between gap-4">
            @if ($this->logs->total() > 0)
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    {{ __('Showing :from to :to of :total results', ['from' => $this->logs->firstItem(), 'to' => $this->logs->lastItem(), 'total' => $this->logs->total()]) }}
                </div>
            @else
                <div></div>
            @endif

            <div class="flex flex-wrap items-end justify-end gap-2">
                <flux:select wire:model.live="perPage" :label="__('Rows per page')" class="w-full sm:w-40">
                    <flux:select.option value="10">10</flux:select.option>
                    <flux:select.option value="25">25</flux:select.option>
                    <flux:select.option value="50">50</flux:select.option>
                    <flux:select.option value="100">100</flux:select.option>
                </flux:select>
                <flux:button wire:click="$refresh" wire:loading.attr="disabled" wire:target="$refresh" icon="arrow-path">
                    {{ __('Refresh') }}
                </flux:button>
                <flux:button variant="primary" wire:click="$set('showFilters', true)" icon="funnel">
                    {{ __('Filter') }}
                </flux:button>
            </div>
        </div>

        <flux:table :paginate="$this->logs" container:class="scan-log-table" bleed>
            <flux:table.columns>
                <flux:table.column>{{ __('Time') }}</flux:table.column>
                <flux:table.column>{{ __('Attendee') }}</flux:table.column>
                <flux:table.column>{{ __('AIUB ID') }}</flux:table.column>
                <flux:table.column>{{ __('Scanner') }}</flux:table.column>
                <flux:table.column>{{ __('Outcome') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->logs as $log)
                    <flux:table.row :key="$log->id">
                        <flux:table.cell>{{ $log->scanned_at->toDayDateTimeString() }}</flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-col">
                                <span class="font-medium">{{ $log->attendee_name ?: __('Unknown QR') }}</span>
                                @if ($log->attendee_uuid)
                                    <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $log->attendee_uuid }}</span>
                                @endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $log->attendee?->aiub_id ?: '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $log->user?->name ?: __('Deleted user') }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="match ($log->outcome) {
                                ScanLog::OUTCOME_RECEIVED_NOW => 'green',
                                ScanLog::OUTCOME_ALREADY_RECEIVED => 'amber',
                                ScanLog::OUTCOME_INVALID, ScanLog::OUTCOME_NOT_FOUND => 'red',
                                default => 'zinc',
                            }">
                                {{ __($log->outcomeLabel()) }}
                            </flux:badge>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5">{{ __('No scan logs match these filters.') }}</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal wire:model="showFilters" variant="flyout" position="right" class="w-full md:w-[28rem]">
        <div class="flex flex-col gap-6">
            <div>
                <flux:heading size="lg">{{ __('Filter scan logs') }}</flux:heading>
                <flux:text class="mt-2">{{ __('Narrow the scan history by attendee, scanner, outcome, or date.') }}</flux:text>
            </div>

            <div class="flex flex-col gap-4">
                <flux:input wire:model.live="search" :label="__('Attendee')" :placeholder="__('Name or UUID')" />
                <flux:input wire:model.live="scanner" :label="__('Scanner')" :placeholder="__('Name or email')" />
                <flux:select wire:model.live="outcome" :label="__('Outcome')">
                    <flux:select.option value="all">{{ __('All') }}</flux:select.option>
                    @foreach (ScanLog::OUTCOME_LABELS as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input type="date" wire:model.live="from" :label="__('From')" />
                <flux:input type="date" wire:model.live="to" :label="__('To')" />
            </div>

            <div class="flex justify-end">
                <flux:modal.close>
                    <flux:button variant="primary">{{ __('Done') }}</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
