<?php

use App\Models\Attendee;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Email logs')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    public int $perPage = 25;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function stats(): array
    {
        $invitation = $this->statusCounts('invitation_email_status');
        $reminder = $this->statusCounts('reminder_email_status');
        $queue = config('queue.default');
        $emailJobs = null;
        $failedEmailJobs = null;

        if ($queue === 'database' && Schema::hasTable(config('queue.connections.database.table', 'jobs'))) {
            $emailJobs = DB::table(config('queue.connections.database.table', 'jobs'))
                ->where('payload', 'like', '%SendMemberOrientation%')
                ->count();
        }

        if (config('queue.failed.driver') === 'database-uuids'
            && Schema::hasTable(config('queue.failed.table', 'failed_jobs'))) {
            $failedEmailJobs = DB::table(config('queue.failed.table', 'failed_jobs'))
                ->where('payload', 'like', '%SendMemberOrientation%')
                ->count();
        }

        return compact('invitation', 'reminder', 'queue', 'emailJobs', 'failedEmailJobs');
    }

    /** @return LengthAwarePaginator<int, Attendee> */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        $perPage = in_array($this->perPage, [10, 25, 50, 100], true) ? $this->perPage : 25;
        $search = trim($this->search);

        return Attendee::query()
            ->select(['uuid', 'name', 'email', 'outlook_email', 'invitation_email_status', 'invitation_email_sent_at', 'invitation_email_error', 'reminder_email_status', 'reminder_email_sent_at', 'reminder_email_error'])
            ->where(fn ($query) => $query
                ->whereNotNull('invitation_email_status')
                ->orWhereNotNull('reminder_email_status'))
            ->when($search !== '', fn ($query) => $query->where(
                fn ($query) => $query
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->orWhereLike('outlook_email', "%{$search}%")
                    ->orWhereLike('uuid', "%{$search}%"),
            ))
            ->when(in_array($this->status, ['queued', 'sending', 'sent', 'failed'], true), fn ($query) => $query->where(
                fn ($query) => $query
                    ->where('invitation_email_status', $this->status)
                    ->orWhere('reminder_email_status', $this->status),
            ))
            ->orderBy('name')
            ->orderBy('uuid')
            ->paginate($perPage);
    }

    /** @return array<string, int> */
    private function statusCounts(string $column): array
    {
        return collect(['queued', 'sending', 'sent', 'failed'])
            ->mapWithKeys(fn (string $status): array => [$status => Attendee::query()->where($column, $status)->count()])
            ->all();
    }
};
?>

<div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Email logs') }}</flux:heading>
        <flux:text class="mt-2">{{ __('Current invitation and membership-kit email status from the queue and attendee records.') }}</flux:text>
    </div>

    <flux:card class="space-y-4">
        <div class="flex items-center justify-between gap-4">
            <flux:heading size="lg">{{ __('Queue stats') }}</flux:heading>
            <flux:text class="text-xs">{{ __('Queue: :queue', ['queue' => $this->stats['queue']]) }}</flux:text>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (['invitation' => 'Invitations', 'reminder' => 'Membership-kit reminders'] as $type => $label)
                <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text class="font-medium">{{ __($label) }}</flux:text>
                    <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                        @foreach (['queued' => 'Queued', 'sending' => 'Sending', 'sent' => 'Sent', 'failed' => 'Failed'] as $key => $statusLabel)
                            <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __($statusLabel) }}</dt><dd class="font-semibold">{{ $this->stats[$type][$key] }}</dd></div>
                        @endforeach
                    </dl>
                </div>
            @endforeach
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="font-medium">{{ __('Queue records') }}</flux:text>
                <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Email jobs waiting') }}</dt><dd class="font-semibold">{{ $this->stats['emailJobs'] ?? __('Unavailable') }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Failed email jobs') }}</dt><dd class="font-semibold">{{ $this->stats['failedEmailJobs'] ?? __('Unavailable') }}</dd></div>
                </dl>
            </div>
        </div>
        <flux:text class="text-xs">{{ __('Sent means the mailer accepted the message; it does not confirm inbox delivery.') }}</flux:text>
    </flux:card>

    <flux:card>
        <div class="mb-4 flex flex-wrap items-end justify-between gap-4">
            @if ($this->logs->total() > 0)
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Showing :from to :to of :total results', ['from' => $this->logs->firstItem(), 'to' => $this->logs->lastItem(), 'total' => $this->logs->total()]) }}</div>
            @else
                <div></div>
            @endif
            <div class="flex flex-wrap items-end justify-end gap-2">
                <flux:input wire:model.live.debounce.300ms="search" :label="__('Search')" :placeholder="__('Name, email, or UUID')" />
                <flux:select wire:model.live="status" :label="__('Status')" class="w-full sm:w-40">
                    <flux:select.option value="all">{{ __('All') }}</flux:select.option>
                    @foreach (['queued' => 'Queued', 'sending' => 'Sending', 'sent' => 'Sent', 'failed' => 'Failed'] as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="perPage" :label="__('Rows per page')" class="w-full sm:w-32">
                    @foreach ([10, 25, 50, 100] as $value)
                        <flux:select.option value="{{ $value }}">{{ $value }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:button wire:click="$refresh" wire:loading.attr="disabled" icon="arrow-path">{{ __('Refresh') }}</flux:button>
            </div>
        </div>

        <flux:table :paginate="$this->logs" bleed>
            <flux:table.columns>
                <flux:table.column>{{ __('Attendee') }}</flux:table.column>
                <flux:table.column>{{ __('Invitation') }}</flux:table.column>
                <flux:table.column>{{ __('Membership kit') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->logs as $attendee)
                    <flux:table.row :key="$attendee->uuid">
                        <flux:table.cell>
                            <div class="flex flex-col"><span class="font-medium">{{ $attendee->name ?: __('Unnamed attendee') }}</span><span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $attendee->email ?: $attendee->outlook_email ?: __('No email address') }}</span></div>
                        </flux:table.cell>
                        @foreach (['invitation_email', 'reminder_email'] as $prefix)
                            <flux:table.cell>
                                @if ($attendee->{$prefix.'_status'})
                                    <flux:badge size="sm" :color="match ($attendee->{$prefix.'_status'}) { 'sent' => 'green', 'failed' => 'red', 'queued' => 'amber', 'sending' => 'blue', default => 'zinc' }">{{ __(ucfirst($attendee->{$prefix.'_status'})) }}</flux:badge>
                                    @if ($attendee->{$prefix.'_sent_at'})<div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $attendee->{$prefix.'_sent_at'}->toDayDateTimeString() }}</div>@endif
                                    @if ($attendee->{$prefix.'_error'})<div class="mt-1 max-w-xs text-xs text-red-600 dark:text-red-400">{{ $attendee->{$prefix.'_error'} }}</div>@endif
                                @else
                                    <flux:text class="text-sm">{{ __('Not queued') }}</flux:text>
                                @endif
                            </flux:table.cell>
                        @endforeach
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="3">{{ __('No email logs match these filters.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>
