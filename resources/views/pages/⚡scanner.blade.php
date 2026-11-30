<?php

use App\Actions\Attendees\LookupAttendee;
use App\Actions\Attendees\MarkAttendeeReceived;
use App\Models\AttendeeDisplaySetting;
use App\Models\ScanLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Scanner')] class extends Component
{
    public string $uuid = '';

    public ?string $attendeeUuid = null;

    /** @var array<string, mixed>|null */
    public ?array $attendee = null;

    public bool $notFound = false;

    public ?string $receiptStatus = null;

    public ?string $receivedAt = null;

    public ?int $scanLogId = null;

    public function lookup(
        LookupAttendee $lookupAttendee,
        MarkAttendeeReceived $markAttendeeReceived,
        ?string $scannedUuid = null,
        bool $isQrScan = false,
    ): void
    {
        $this->uuid = trim($scannedUuid ?? $this->uuid);
        $identifier = $this->uuid;
        $this->attendeeUuid = null;
        $attendee = $lookupAttendee->handle($identifier);
        $this->attendeeUuid = $attendee?->uuid;
        $this->uuid = $attendee ? '' : $identifier;
        $this->attendee = $attendee ? Arr::except($attendee->attributesToArray(), ['received', 'received_at']) : null;
        $this->notFound = $attendee === null;
        $this->receiptStatus = $attendee?->received ? 'already' : null;
        $this->receivedAt = $attendee?->received_at?->toDayDateTimeString();

        if (! $isQrScan) {
            $this->scanLogId = null;

            return;
        }

        $this->scanLogId = ScanLog::query()->create([
            'user_id' => auth()->id(),
            'attendee_uuid' => $attendee?->uuid,
            'attendee_name' => $attendee?->name,
            'source' => ScanLog::SOURCE_QR,
            'outcome' => $attendee
                ? ($attendee->received ? ScanLog::OUTCOME_ALREADY_RECEIVED : ScanLog::OUTCOME_FOUND_UNRECEIVED)
                : (Str::isUuid($identifier) ? ScanLog::OUTCOME_NOT_FOUND : ScanLog::OUTCOME_INVALID),
            'scanned_at' => now(),
        ])->id;

        if ($attendee && ! $attendee->received) {
            $this->markReceived($markAttendeeReceived);
        }
    }

    public function markReceived(MarkAttendeeReceived $markAttendeeReceived): void
    {
        $result = $markAttendeeReceived->handle($this->attendeeUuid ?? '');

        if ($result === null) {
            if ($this->scanLogId !== null) {
                ScanLog::query()->whereKey($this->scanLogId)->update(['outcome' => ScanLog::OUTCOME_NOT_FOUND]);
            }

            $this->attendee = null;
            $this->notFound = true;

            return;
        }

        $this->receiptStatus = $result['received_now'] ? 'received' : 'already';
        $this->receivedAt = $result['received_at']?->toDayDateTimeString();

        if ($this->scanLogId !== null) {
            ScanLog::query()->whereKey($this->scanLogId)->update([
                'outcome' => $result['received_now']
                    ? ScanLog::OUTCOME_RECEIVED_NOW
                    : ScanLog::OUTCOME_ALREADY_RECEIVED,
            ]);
        }
    }
};
?>

<div class="mx-auto flex w-full max-w-xl flex-col gap-6" x-data="qrScanner">
    <div>
        <flux:heading size="xl">{{ __('Scan attendee QR') }}</flux:heading>
        <flux:text class="mt-2">{{ __('Point the camera at an attendee QR code or search by AIUB ID.') }}</flux:text>
    </div>

    <flux:card class="space-y-4">
        <video x-ref="video" x-show="scanning" class="aspect-square w-full rounded-lg bg-black object-cover" muted playsinline></video>

        <template x-if="error">
            <flux:callout variant="warning" x-text="error" />
        </template>

        <div class="flex gap-3">
            <flux:button variant="primary" class="flex-1" x-show="!scanning" @click="start">
                {{ __('Start camera') }}
            </flux:button>
            <flux:button class="flex-1" x-show="scanning" @click="stop">
                {{ __('Stop camera') }}
            </flux:button>
        </div>

        <flux:text class="flex items-center gap-1 text-xs">
            <flux:icon icon="information-circle" variant="mini" aria-hidden="true" />
            {{ __('Scanning QR automatically marks attendees as received.') }}
        </flux:text>
    </flux:card>

    <div class="space-y-2">
        <form wire:submit="lookup" class="flex flex-col gap-3 sm:flex-row">
            <flux:input wire:model="uuid" :label="__('AIUB ID')" class="flex-1" autocomplete="off" />
            <flux:button variant="primary" type="submit" class="sm:self-end" wire:loading.attr="disabled">
                {{ __('Find attendee') }}
            </flux:button>
        </form>
        <flux:text class="flex items-center gap-1 text-xs">
            <flux:icon icon="information-circle" variant="mini" aria-hidden="true" />
            {{ __('You can search using the middle part of an AIUB ID.') }}
        </flux:text>
    </div>

    @if ($notFound)
            <flux:callout variant="danger" heading="{{ __('Attendee not found') }}" text="{{ __('Check the QR code or AIUB ID and try again.') }}" />
    @endif

    @if ($attendee)
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Attendee found') }}</flux:heading>

            <dl class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($attendee as $field => $value)
                    @continue($field === 'uuid')
                    <div class="grid gap-1 py-3 sm:grid-cols-2" wire:key="attendee-field-{{ $field }}">
                        <dt class="font-medium">{{ AttendeeDisplaySetting::SUPPORTED_FIELDS[$field] }}</dt>
                        <dd class="break-words">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>

            @if ($receiptStatus === 'received')
                <flux:callout variant="success" heading="{{ __('Received') }}" text="{{ $receivedAt }}" />
            @elseif ($receiptStatus === 'already')
                <flux:callout variant="warning" heading="{{ __('Already received') }}" text="{{ $receivedAt }}" />
            @else
                <flux:button variant="primary" class="w-full" wire:click="markReceived" wire:loading.attr="disabled">
                    {{ __('Mark received') }}
                </flux:button>
            @endif
        </flux:card>
    @endif

</div>
