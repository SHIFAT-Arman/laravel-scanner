<?php

use App\Models\Attendee;
use App\Models\FacultyAttendee;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Faculty')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    /** @var array<int, string> */
    public array $selected = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
        $this->reset('selected');
    }

    public function setReceiptStatus(string $uuid, bool $received): void
    {
        $facultyAttendee = FacultyAttendee::query()->findOrFail($uuid);
        $existingReceivedAt = Attendee::query()->whereKey($facultyAttendee->attendee_uuid)->value('received_at');

        Attendee::query()->whereKey($facultyAttendee->attendee_uuid)->update([
            'received' => $received,
            'received_at' => $received ? ($existingReceivedAt ?? now()) : null,
        ]);

        Flux::toast(variant: 'success', text: __('Receipt status updated.'));
        unset($this->faculty);
    }

    public function remove(string $uuid): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        FacultyAttendee::query()->whereKey($uuid)->update(['excluded' => true]);
        unset($this->faculty);
        Flux::toast(variant: 'success', text: __('Faculty attendee removed from this list.'));
    }

    public function updateReceiptStatus(): void
    {
        $validated = $this->validate([
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => [
                'required',
                'uuid',
                Rule::exists(FacultyAttendee::class, 'attendee_uuid')->where(fn ($query) => $query->where('excluded', false)),
            ],
        ]);
        $selected = array_values(array_unique($validated['selected']));
        $now = now();

        DB::transaction(function () use ($selected, $now): void {
            Attendee::query()->whereIn('uuid', $selected)->update(['received' => true]);
            Attendee::query()->whereIn('uuid', $selected)->whereNull('received_at')->update(['received_at' => $now]);
        });

        $this->reset('selected');
        unset($this->faculty);
        Flux::toast(variant: 'success', text: trans_choice(':count faculty attendee updated.|:count faculty attendees updated.', count($selected), ['count' => count($selected)]));
    }

    /** @return LengthAwarePaginator<int, FacultyAttendee> */
    #[Computed]
    public function faculty(): LengthAwarePaginator
    {
        $this->syncFaculty();
        $search = trim($this->search);

        return FacultyAttendee::query()
            ->with('attendee')
            ->where('faculty_attendees.excluded', false)
            ->whereHas('attendee', fn ($query) => $query
                ->when($search !== '', fn ($query) => $query
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('aiub_id', "%{$search}%"))
                ->when($this->status === 'received', fn ($query) => $query->where('received', true))
                ->when($this->status === 'unreceived', fn ($query) => $query->where('received', false)),
            )
            ->join('attendees', 'attendees.uuid', '=', 'faculty_attendees.attendee_uuid')
            ->orderBy('attendees.name')
            ->orderBy('faculty_attendees.attendee_uuid')
            ->select('faculty_attendees.*')
            ->paginate(25);
    }

    private function syncFaculty(): void
    {
        $uuids = Attendee::query()
            ->whereNotNull('name')
            ->whereRaw('LOWER(name) LIKE ?', ['%sir%'])
            ->pluck('uuid')
            ->all();

        DB::transaction(function () use ($uuids): void {
            if ($uuids === []) {
                FacultyAttendee::query()->where('manual', false)->delete();

                return;
            }

            FacultyAttendee::query()
                ->where('manual', false)
                ->whereNotIn('attendee_uuid', $uuids)
                ->delete();
            FacultyAttendee::query()->insertOrIgnore(
                array_map(fn (string $uuid): array => ['attendee_uuid' => $uuid], $uuids),
            );
        });
    }
};
?>

<section class="w-full space-y-6">
    @php($viewAsStaff = auth()->user()->isAdmin() && (bool) session('view_as_staff'))
    @php($adminView = auth()->user()->isAdmin() && ! $viewAsStaff)

    <div>
        <flux:heading size="xl">{{ __('Faculty') }}</flux:heading>
    </div>

    <div class="flex flex-wrap items-end gap-4">
        <flux:input wire:model.live="search" :label="__('Search faculty')" placeholder="{{ __('Search by name or AIUB ID') }}" class="min-w-64 flex-1" />
        <flux:select wire:model.live="status" :label="__('Receipt status')" class="w-full sm:w-52">
            <flux:select.option value="all">{{ __('All') }}</flux:select.option>
            <flux:select.option value="received">{{ __('Received') }}</flux:select.option>
            <flux:select.option value="unreceived">{{ __('Unreceived') }}</flux:select.option>
        </flux:select>
    </div>

    <flux:card>
        <div class="mb-4 flex justify-end">
            <flux:button
                wire:click="updateReceiptStatus"
                wire:loading.attr="disabled"
                wire:target="updateReceiptStatus"
                :disabled="count($selected) === 0"
            >
                <span class="flex items-center gap-2">
                    <span wire:loading wire:target="updateReceiptStatus" class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true"></span>
                    {{ __('Update Receipt Status') }}
                </span>
            </flux:button>
        </div>

        <flux:checkbox.group wire:model.live="selected">
            <flux:table class="w-full min-w-[40rem]" :paginate="$this->faculty" bleed>
                <flux:table.columns>
                    <flux:table.column class="w-12">
                        <flux:checkbox.all :aria-label="__('Select all faculty attendees on this page')" />
                    </flux:table.column>
                    <flux:table.column>{{ __('Name') }}</flux:table.column>
                    <flux:table.column class="w-56">{{ __('Receipt') }}</flux:table.column>
                    @if ($adminView)
                        <flux:table.column class="w-28"></flux:table.column>
                    @endif
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->faculty as $facultyAttendee)
                        @php($attendee = $facultyAttendee->attendee)
                        <flux:table.row :key="$facultyAttendee->attendee_uuid">
                            <flux:table.cell>
                                <flux:checkbox value="{{ $attendee->uuid }}" :aria-label="__('Select :name', ['name' => $attendee->name ?: $attendee->uuid])" />
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex flex-col">
                                    <span class="font-medium">{{ $attendee->name ?: __('Unnamed attendee') }}</span>
                                    <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $attendee->uuid }}</span>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex flex-col items-start gap-1">
                                    <flux:badge size="sm" :color="$attendee->received ? 'green' : 'zinc'">
                                        {{ $attendee->received ? __('Received') : __('Unreceived') }}
                                    </flux:badge>
                                    @if ($attendee->received_at)
                                        <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $attendee->received_at->toDayDateTimeString() }}</span>
                                    @endif
                                    <flux:button size="sm" class="w-fit" wire:click="setReceiptStatus(@js($attendee->uuid), {{ $attendee->received ? 'false' : 'true' }})" wire:loading.attr="disabled">
                                        {{ $attendee->received ? __('Undo') : __('Mark received') }}
                                    </flux:button>
                                </div>
                            </flux:table.cell>
                            @if ($adminView)
                                <flux:table.cell align="end">
                                    <flux:button size="sm" wire:click="remove(@js($attendee->uuid))" wire:confirm="{{ __('Remove this attendee from the Faculty list?') }}">
                                        {{ __('Remove') }}
                                    </flux:button>
                                </flux:table.cell>
                            @endif
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="{{ $adminView ? 4 : 3 }}">{{ __('No faculty attendees found.') }}</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:checkbox.group>

        <div class="mt-3 flex items-center justify-between gap-3">
            <flux:text>{{ trans_choice(':count attendee selected|:count attendees selected', count($selected), ['count' => count($selected)]) }}</flux:text>
            <flux:text size="sm">{{ __('Select all applies to this page.') }}</flux:text>
        </div>
        <flux:error name="selected" />
    </flux:card>

</section>
