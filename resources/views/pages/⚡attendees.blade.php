<?php

use App\Actions\Attendees\GenerateAttendeeQr;
use App\Jobs\SendMemberOrientationInvitation;
use App\Jobs\SendMemberOrientationReminder;
use App\Models\Attendee;
use App\Models\FacultyAttendee;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Title('Attendees')] class extends Component
{
    use WithFileUploads, WithPagination;

    private const array FORM_FIELDS = ['uuid', 'name', 'aiub_id', 'email', 'phone_no', 'gender', 'size', 'dept', 'amount_paid', 'membership_cost'];

    private const array AIUB_IMPORT_FIELDS = ['name', 'aiub_id'];

    private const array EXPORT_FIELDS = [...self::FORM_FIELDS, 'received', 'received_at'];

    private const int MAX_IMPORT_ROWS = 5000;

    public string $search = '';

    public string $status = 'all';

    public string $emailStatus = 'all';

    public string $rowFilter = 'all';

    public string $recipientColumn = 'outlook_email';

    public int $perPage = 10;

    public string $section = 'all';

    public bool $showForm = false;

    public bool $showQr = false;

    public ?string $editingUuid = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, string> */
    public array $selected = [];

    /** @var array<int, string> */
    public array $exportFields = self::EXPORT_FIELDS;

    /** @var array<string, mixed>|null */
    public ?array $qrAttendee = null;

    public ?string $qrImage = null;

    public mixed $csv = null;

    public mixed $aiubCsv = null;

    public bool $markAsReceived = true;

    /** @var array<int, array<string, mixed>> */
    public array $aiubPreview = [];

    /** @var array<int, int> */
    public array $excludedAiubRows = [];

    public function mount(): void
    {
        $this->section = match (true) {
            request()->is('admin/attendees') => 'index',
            request()->is('admin/attendees/import') => 'import',
            request()->is('admin/attendees/update-aiub-ids') => 'aiub-ids',
            default => 'all',
        };
        $this->resetForm();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->reset('selected');
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
        $this->reset('selected');
    }

    public function updatedEmailStatus(): void
    {
        $this->resetPage();
        $this->reset('selected');
    }

    public function updatedRowFilter(): void
    {
        $this->resetPage();
        $this->reset('selected');
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
        $this->reset('selected');
    }

    public function updatedSelected(): void
    {
        $pageUuids = $this->attendees->pluck('uuid')->all();
        $this->selected = array_values(array_intersect($this->selected, $pageUuids));
    }

    public function updatedMarkAsReceived(): void
    {
        if ($this->aiubCsv) {
            $this->previewAiubImport();
        }
    }

    public function updatedAiubCsv(): void
    {
        try {
            $this->previewAiubImport();
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Flux::toast(variant: 'danger', text: __('CSV upload failed. Choose a valid CSV file and try again.'));

            throw $exception;
        }

        Flux::toast(
            variant: $this->getErrorBag()->has('aiubCsv') ? 'danger' : 'success',
            text: $this->getErrorBag()->has('aiubCsv')
                ? __('CSV uploaded, but the preview found errors to fix.')
                : __('CSV uploaded successfully. Preview is ready.'),
        );
    }

    public function create(): void
    {
        $this->editingUuid = null;
        $this->resetForm();
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(string $uuid): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $attendee = Attendee::query()->findOrFail($uuid);

        $this->editingUuid = $attendee->uuid;
        $this->form = $attendee->only(self::FORM_FIELDS);
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $attendee = $this->editingUuid
            ? Attendee::query()->findOrFail($this->editingUuid)
            : new Attendee;
        $uniqueUuid = Rule::unique(Attendee::class, 'uuid');

        if ($attendee->exists) {
            $uniqueUuid->ignore($attendee);
        }

        $validated = $this->validate($this->rules($uniqueUuid))['form'];
        $validated['membership_cost'] = blank($validated['membership_cost'] ?? null)
            ? null
            : $validated['membership_cost'];

        $attendee->fill($validated)->save();
        $this->showForm = false;
        Flux::toast(variant: 'success', text: $this->editingUuid ? __('Attendee updated.') : __('Attendee created.'));
    }

    public function delete(string $uuid): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        Attendee::query()->findOrFail($uuid)->delete();
        Flux::toast(variant: 'success', text: __('Attendee deleted.'));
    }

    public function addToFaculty(string $uuid): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        Attendee::query()->findOrFail($uuid);
        FacultyAttendee::query()->updateOrCreate(
            ['attendee_uuid' => $uuid],
            ['excluded' => false, 'manual' => true],
        );

        Flux::toast(variant: 'success', text: __('Attendee added to Faculty.'));
    }

    public function export(): StreamedResponse
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $validated = $this->validate([
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['required', 'uuid', Rule::exists(Attendee::class, 'uuid')],
            'exportFields' => ['required', 'array', 'min:1'],
            'exportFields.*' => ['required', 'string', Rule::in(self::EXPORT_FIELDS)],
        ]);
        $selected = array_values(array_unique($validated['selected']));
        $exportFields = array_values(array_unique($validated['exportFields']));

        return response()->streamDownload(function () use ($selected, $exportFields): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, $exportFields, escape: '');

            Attendee::query()
                ->select($exportFields)
                ->whereIn('uuid', $selected)
                ->orderBy('uuid')
                ->each(function (Attendee $attendee) use ($stream, $exportFields): void {
                fputcsv($stream, array_map(
                    fn (string $field): mixed => $this->csvCell($attendee->{$field}),
                    $exportFields,
                ), escape: '');
                });

            fclose($stream);
        }, 'attendees.csv', ['Content-Type' => 'text/csv']);
    }

    public function downloadQr(string $uuid, GenerateAttendeeQr $generateQr): StreamedResponse
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $uuid = Attendee::query()->findOrFail($uuid)->uuid;

        return response()->streamDownload(
            fn () => print $generateQr->handle($uuid),
            "{$uuid}.png",
            ['Content-Type' => 'image/png'],
        );
    }

    public function previewQr(string $uuid, GenerateAttendeeQr $generateQr): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $attendee = Attendee::query()
            ->select(['uuid', 'name', 'aiub_id', 'size', 'phone_no', 'received', 'received_at', 'invitation_email_status', 'invitation_email_sent_at', 'invitation_email_error', 'reminder_email_status', 'reminder_email_sent_at', 'reminder_email_error'])
            ->findOrFail($uuid);

        $this->qrAttendee = [
            'uuid' => $attendee->uuid,
            'name' => $attendee->name,
            'aiub_id' => $attendee->aiub_id,
            'size' => $attendee->size,
            'phone_no' => $attendee->phone_no,
            'received' => $attendee->received,
            'received_at' => $attendee->received_at?->toDayDateTimeString(),
            'invitation_email_status' => $attendee->invitation_email_status,
            'invitation_email_sent_at' => $attendee->invitation_email_sent_at?->toDayDateTimeString(),
            'invitation_email_error' => $attendee->invitation_email_error,
        ];
        $this->qrImage = 'data:image/png;base64,'.base64_encode($generateQr->handle($attendee->uuid));
        $this->showQr = true;
    }

    public function downloadSelectedQrs(GenerateAttendeeQr $generateQr): StreamedResponse
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $validated = $this->validate([
            'selected' => ['required', 'array', 'min:1', 'max:100'],
            'selected.*' => ['required', 'uuid', Rule::exists(Attendee::class, 'uuid')],
        ]);
        $attendees = Attendee::query()
            ->select('uuid')
            ->whereIn('uuid', array_unique($validated['selected']))
            ->orderBy('uuid')
            ->get();

        return response()->streamDownload(function () use ($attendees, $generateQr): void {
            $path = tempnam(sys_get_temp_dir(), 'attendee-qrs-');
            throw_if($path === false, \RuntimeException::class, 'Unable to create the QR archive.');

            $zip = new \ZipArchive;

            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                unlink($path);

                throw new \RuntimeException('Unable to open the QR archive.');
            }

            try {
                foreach ($attendees as $attendee) {
                    $zip->addFromString("{$attendee->uuid}.png", $generateQr->handle($attendee->uuid));
                }

                $zip->close();
                readfile($path);
            } finally {
                is_file($path) && unlink($path);
            }
        }, 'attendee-qrs.zip', ['Content-Type' => 'application/zip']);
    }

    public function queueInvitation(string $uuid): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        Attendee::query()->findOrFail($uuid);

        $this->dispatchInvitations([$uuid]);
    }

    public function resetInvitation(string $uuid): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        Attendee::query()
            ->whereKey($uuid)
            ->whereIn('invitation_email_status', ['queued', 'sent', 'failed'])
            ->update([
                'invitation_email_status' => null,
                'invitation_email_sent_at' => null,
                'invitation_email_recipient' => null,
                'invitation_email_error' => null,
            ]);
    }

    public function resetReminder(string $uuid): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        Attendee::query()
            ->whereKey($uuid)
            ->whereIn('reminder_email_status', ['queued', 'sent', 'failed'])
            ->update([
                'reminder_email_status' => null,
                'reminder_email_sent_at' => null,
                'reminder_email_recipient' => null,
                'reminder_email_error' => null,
            ]);
    }

    public function resetSelectedReminders(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $validated = $this->validate([
            'selected' => ['required', 'array', 'min:1', 'max:100'],
            'selected.*' => ['required', 'uuid', Rule::exists(Attendee::class, 'uuid')],
        ]);

        $resetCount = Attendee::query()
            ->whereIn('uuid', array_unique($validated['selected']))
            ->whereIn('reminder_email_status', ['queued', 'sent', 'failed'])
            ->update([
                'reminder_email_status' => null,
                'reminder_email_sent_at' => null,
                'reminder_email_error' => null,
            ]);

        Flux::toast(
            variant: $resetCount === 0 ? 'warning' : 'success',
            text: $resetCount === 0
                ? __('No selected reminders needed resetting.')
                : trans_choice(':count reminder reset.|:count reminders reset.', $resetCount, ['count' => $resetCount]),
        );
    }

    public function resetReceipt(string $uuid): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        Attendee::query()
            ->whereKey($uuid)
            ->where('received', true)
            ->update([
                'received' => false,
                'received_at' => null,
            ]);
    }

    public function queueSelectedInvitations(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $validated = $this->validate([
            'selected' => ['required', 'array', 'min:1', 'max:100'],
            'selected.*' => ['required', 'uuid', Rule::exists(Attendee::class, 'uuid')],
        ]);

        $this->dispatchInvitations(array_values(array_unique($validated['selected'])));
    }

    public function queueSelectedReminders(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $validated = $this->validate([
            'selected' => ['required', 'array', 'min:1', 'max:100'],
            'selected.*' => ['required', 'uuid', Rule::exists(Attendee::class, 'uuid')],
        ]);
        $recipientColumn = $this->validate([
            'recipientColumn' => ['required', Rule::in(['email', 'outlook_email'])],
        ])['recipientColumn'];
        $uuids = array_values(array_unique($validated['selected']));
        $adminEmail = auth()->user()->email;
        $memberEmails = config('mail.attendee_dev_mode')
            ? []
            : Attendee::query()->whereIn('uuid', $uuids)->pluck($recipientColumn, 'uuid')->all();
        $queuedUuids = DB::transaction(function () use ($uuids): array {
            $queuedUuids = [];

            foreach ($uuids as $uuid) {
                $updated = Attendee::query()
                    ->whereKey($uuid)
                    ->where('received', false)
                    ->where(fn ($query) => $query
                        ->whereNull('reminder_email_status')
                        ->orWhere('reminder_email_status', 'failed'))
                    ->update([
                        'reminder_email_status' => 'queued',
                        'reminder_email_sent_at' => null,
                        'reminder_email_error' => null,
                    ]);

                if ($updated === 1) {
                    $queuedUuids[] = $uuid;
                }
            }

            return $queuedUuids;
        });

        foreach ($queuedUuids as $uuid) {
            SendMemberOrientationReminder::dispatch(
                $uuid,
                config('mail.attendee_dev_mode') ? $adminEmail : ($memberEmails[$uuid] ?? ''),
            );
        }

        Flux::toast(
            variant: $queuedUuids === [] ? 'warning' : 'success',
            text: $queuedUuids === []
                ? __('No reminders were queued. They may already be queued, sent, or already received.')
                : trans_choice(':count reminder queued.|:count reminders queued.', count($queuedUuids), ['count' => count($queuedUuids)]),
        );
    }

    public function import(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $this->resetErrorBag('csv');
        $this->validate(['csv' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        $stream = fopen($this->csv->getRealPath(), 'r');
        $header = fgetcsv($stream, escape: '');

        if (! is_array($header)) {
            $this->addError('csv', __('The CSV file is empty.'));
            fclose($stream);

            return;
        }

        $header = array_map(fn (string $column): string => strtolower(trim($column, " \t\n\r\0\x0B\xEF\xBB\xBF")), $header);
        $unsupported = array_diff($header, self::FORM_FIELDS);

        if (! in_array('uuid', $header, true) || $unsupported !== [] || count($header) !== count(array_unique($header))) {
            $this->addError('csv', __('The header must contain uuid once and only supported attendee fields.'));
            fclose($stream);

            return;
        }

        $rows = [];
        $uuidLines = [];
        $line = 1;

        while (($values = fgetcsv($stream, escape: '')) !== false) {
            $line++;

            if (count(array_filter($values, fn ($value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }

            if (count($rows) >= self::MAX_IMPORT_ROWS) {
                $this->addError('csv', __('CSV files may contain at most :count data rows.', ['count' => self::MAX_IMPORT_ROWS]));
                break;
            }

            if (count($values) !== count($header)) {
                $this->addError('csv', __('Row :row has the wrong number of columns.', ['row' => $line]));
                continue;
            }

            $row = array_map(fn (string $value): ?string => trim($value) === '' ? null : trim($value), array_combine($header, $values));
            $validator = Validator::make($row, array_intersect_key($this->importRules(), $row));

            if ($validator->fails()) {
                $this->addError('csv', __('Row :row: :errors', ['row' => $line, 'errors' => $validator->errors()->first()]));
                continue;
            }

            $uuid = $row['uuid'];

            if (isset($uuidLines[$uuid])) {
                $this->addError('csv', __('Row :row duplicates UUID from row :first.', ['row' => $line, 'first' => $uuidLines[$uuid]]));
                continue;
            }

            $uuidLines[$uuid] = $line;
            $rows[] = $row;
        }

        fclose($stream);

        foreach (array_chunk(array_keys($uuidLines), 500) as $uuids) {
            foreach (Attendee::query()->whereIn('uuid', $uuids)->pluck('uuid') as $uuid) {
                $this->addError('csv', __('Row :row uses an existing UUID.', ['row' => $uuidLines[$uuid]]));
            }
        }

        if ($rows === [] && ! $this->getErrorBag()->has('csv')) {
            $this->addError('csv', __('The CSV file has no attendee rows.'));
        }

        if ($this->getErrorBag()->has('csv')) {
            return;
        }

        DB::transaction(fn () => Attendee::query()->insert($rows));
        $this->reset('csv');
        Flux::toast(variant: 'success', text: trans_choice(':count attendee imported.|:count attendees imported.', count($rows), ['count' => count($rows)]));
    }

    public function previewAiubImport(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $this->resetErrorBag('aiubCsv');
        $this->validate(['aiubCsv' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        $this->excludedAiubRows = [];
        ['rows' => $rows, 'errors' => $errors] = $this->parseAiubImport();
        $this->aiubPreview = $rows;

        foreach ($errors as $error) {
            $this->addError('aiubCsv', $error);
        }
    }

    public function applyAiubImport(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $this->resetErrorBag('aiubCsv');
        $this->validate(['aiubCsv' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        ['rows' => $rows, 'errors' => $errors] = DB::transaction(function (): array {
            $result = $this->parseAiubImport(lock: true);

            if ($result['errors'] !== [] || $result['rows'] === []) {
                return $result;
            }

            foreach ($result['rows'] as $row) {
                $attendee = Attendee::query()->lockForUpdate()->find($row['uuid']);

                throw_if(
                    $attendee === null
                    || $attendee->aiub_id !== $row['current_aiub_id']
                    || ($this->markAsReceived && $attendee->received !== $row['current_received']),
                    \RuntimeException::class,
                    'An attendee changed before the import was applied.',
                );

                if ($row['status'] === 'no_change') {
                    continue;
                }

                $changes = ['aiub_id' => $row['new_aiub_id']];

                if ($this->markAsReceived) {
                    $changes['received'] = true;
                    $changes['received_at'] = $attendee->received_at ?? now();
                }

                $updated = Attendee::query()->whereKey($attendee->uuid)->update($changes);

                throw_if($updated !== 1, \RuntimeException::class, 'An attendee changed before the import was applied.');
            }

            return $result;
        });
        $this->aiubPreview = $rows;

        foreach ($errors as $error) {
            $this->addError('aiubCsv', $error);
        }

        if ($errors !== [] || $rows === []) {
            return;
        }

        $this->reset(['aiubCsv', 'aiubPreview', 'excludedAiubRows']);
        $updated = count(array_filter($rows, fn (array $row): bool => in_array($row['status'], ['ready', 'already_received'], true)));
        $alreadyReceived = count(array_filter($rows, fn (array $row): bool => $row['current_received']));
        Flux::toast(
            variant: 'success',
            text: __($this->markAsReceived
                ? ':updated attendees updated successfully. :already were already received. No new attendees were created.'
                : ':updated attendees updated successfully. Receipt status was unchanged. No new attendees were created.', [
                'updated' => $updated,
                'already' => $alreadyReceived,
            ]),
        );
    }

    public function removeAiubPreviewRow(int $row): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->excludedAiubRows[] = $row;
        $this->resetErrorBag('aiubCsv');
        ['rows' => $rows, 'errors' => $errors] = $this->parseAiubImport();
        $this->aiubPreview = $rows;

        foreach ($errors as $error) {
            $this->addError('aiubCsv', $error);
        }
    }

    public function downloadAiubTemplate(): StreamedResponse
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        return response()->streamDownload(function (): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, self::AIUB_IMPORT_FIELDS, escape: '');
            fputcsv($stream, ['Ada Lovelace', '25-12345-1'], escape: '');
            fputcsv($stream, ['Grace Hopper', '25-54321-1'], escape: '');
            fclose($stream);
        }, 'attendee-aiub-ids-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function cancelAiubImport(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $this->reset(['aiubCsv', 'aiubPreview', 'excludedAiubRows']);
        $this->resetErrorBag('aiubCsv');
    }

    /** @return LengthAwarePaginator<int, Attendee> */
    #[Computed]
    public function attendees(): LengthAwarePaginator
    {
        $search = trim($this->search);
        $perPage = in_array($this->perPage, [10, 50, 100], true) ? $this->perPage : 10;

        return Attendee::query()
            ->select(['uuid', 'name', 'aiub_id', 'size', 'phone_no', 'received', 'received_at', 'invitation_email_status', 'invitation_email_sent_at', 'invitation_email_error', 'reminder_email_status', 'reminder_email_sent_at', 'reminder_email_error'])
            ->when($search !== '', fn ($query) => $query->where(
                fn ($query) => $query
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('aiub_id', "%{$search}%"),
            ))
            ->when($this->status === 'received', fn ($query) => $query->where('received', true))
            ->when($this->status === 'unreceived', fn ($query) => $query->where('received', false))
            ->when(in_array($this->emailStatus, ['sent', 'failed'], true), fn ($query) => $query->where('invitation_email_status', $this->emailStatus))
            ->when($this->rowFilter === 'missing_aiub_id', fn ($query) => $query->where(
                fn ($query) => $query->whereNull('aiub_id')->orWhere('aiub_id', ''),
            ))
            ->when($this->rowFilter === 'duplicate_name', fn ($query) => $query->whereIn(
                'name',
                Attendee::query()
                    ->select('name')
                    ->whereNotNull('name')
                    ->where('name', '!=', '')
                    ->groupBy('name')
                    ->havingRaw('COUNT(*) > 1'),
            ))
            ->orderBy('name')
            ->orderBy('uuid')
            ->paginate($perPage);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(?Unique $uniqueUuid = null): array
    {
        return [
            'form.uuid' => ['required', 'uuid', $uniqueUuid ?? Rule::unique(Attendee::class, 'uuid')],
            'form.name' => ['nullable', 'string', 'max:255'],
            'form.aiub_id' => ['nullable', 'string', 'max:255'],
            'form.email' => ['nullable', 'email', 'max:255'],
            'form.phone_no' => ['nullable', 'string', 'max:255'],
            'form.gender' => ['nullable', 'string', 'max:255'],
            'form.size' => ['nullable', 'string', 'max:255'],
            'form.dept' => ['nullable', 'string', 'max:255'],
            'form.amount_paid' => ['nullable', 'string', 'max:255'],
            'form.membership_cost' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function importRules(): array
    {
        return [
            'uuid' => ['required', 'uuid'],
            'name' => ['nullable', 'string', 'max:255'],
            'aiub_id' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone_no' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', 'string', 'max:255'],
            'size' => ['nullable', 'string', 'max:255'],
            'dept' => ['nullable', 'string', 'max:255'],
            'amount_paid' => ['nullable', 'string', 'max:255'],
            'membership_cost' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    private function parseAiubImport(bool $lock = false): array
    {
        $stream = fopen($this->aiubCsv->getRealPath(), 'r');
        $header = fgetcsv($stream, escape: '');

        if (! is_array($header)) {
            fclose($stream);

            return ['rows' => [], 'errors' => [__('The AIUB ID CSV file is empty.')]];
        }

        $header = array_map(fn (string $column): string => strtolower(trim($column, " \t\n\r\0\x0B\xEF\xBB\xBF")), $header);
        $unsupported = array_diff($header, self::AIUB_IMPORT_FIELDS);

        if ($unsupported !== [] || count($header) !== count(array_unique($header)) || array_diff(self::AIUB_IMPORT_FIELDS, $header) !== []) {
            fclose($stream);

            return ['rows' => [], 'errors' => [__('The AIUB ID CSV header must contain name and aiub_id once each.')]];
        }

        $attendees = Attendee::query()
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['uuid', 'name', 'aiub_id', 'received', 'received_at']);
        $attendeesByName = $attendees
            ->filter(fn (Attendee $attendee): bool => filled($attendee->name))
            ->groupBy(fn (Attendee $attendee): string => mb_strtolower(trim($attendee->name)));
        $uuidsByAiubId = $attendees
            ->filter(fn (Attendee $attendee): bool => filled($attendee->aiub_id))
            ->mapWithKeys(fn (Attendee $attendee): array => [$attendee->aiub_id => $attendee->uuid]);
        $rows = [];
        $errors = [];
        $csvNames = [];
        $csvAiubIds = [];
        $line = 1;

        while (($values = fgetcsv($stream, escape: '')) !== false) {
            $line++;

            if (count(array_filter($values, fn ($value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }

            if (in_array($line, $this->excludedAiubRows, true)) {
                continue;
            }

            if (count($rows) >= self::MAX_IMPORT_ROWS) {
                $errors[] = __('CSV files may contain at most :count data rows.', ['count' => self::MAX_IMPORT_ROWS]);
                break;
            }

            if (count($values) !== count($header)) {
                $errors[] = __('Row :row has the wrong number of columns.', ['row' => $line]);
                $rows[] = [
                    'row' => $line,
                    'name' => trim((string) ($values[0] ?? '')) ?: '—',
                    'uuid' => null,
                    'current_aiub_id' => null,
                    'new_aiub_id' => trim((string) ($values[1] ?? '')) ?: '—',
                    'current_received' => false,
                    'current_received_at' => null,
                    'planned_received' => true,
                    'status' => 'error',
                    'message' => __('The row has the wrong number of columns.'),
                ];
                continue;
            }

            $row = array_map(fn (string $value): ?string => trim($value) === '' ? null : trim($value), array_combine($header, $values));
            $validator = Validator::make($row, [
                'name' => ['required', 'string', 'max:255'],
                'aiub_id' => ['required', 'string', 'max:255'],
            ]);

            if ($validator->fails()) {
                $errors[] = __('Row :row: :errors', ['row' => $line, 'errors' => $validator->errors()->first()]);
                $rows[] = [
                    'row' => $line,
                    'name' => $row['name'] ?? '—',
                    'uuid' => null,
                    'current_aiub_id' => null,
                    'new_aiub_id' => $row['aiub_id'] ?? '—',
                    'current_received' => false,
                    'current_received_at' => null,
                    'planned_received' => true,
                    'status' => 'error',
                    'message' => $validator->errors()->first(),
                ];
                continue;
            }

            $name = $row['name'];
            $aiubId = $row['aiub_id'];
            $nameKey = mb_strtolower($name);
            $preview = [
                'row' => $line,
                'name' => $name,
                'uuid' => null,
                'current_aiub_id' => null,
                'new_aiub_id' => $aiubId,
                'current_received' => false,
                'current_received_at' => null,
                'planned_received' => true,
                'status' => 'ready',
                'message' => null,
            ];

            if (isset($csvNames[$nameKey])) {
                $preview['status'] = 'error';
                $preview['message'] = __('Duplicate name from row :row.', ['row' => $csvNames[$nameKey]]);
            } else {
                $csvNames[$nameKey] = $line;
            }

            if (isset($csvAiubIds[$aiubId])) {
                $preview['status'] = 'error';
                $preview['message'] = __('Duplicate AIUB ID from row :row.', ['row' => $csvAiubIds[$aiubId]]);
            } else {
                $csvAiubIds[$aiubId] = $line;
            }

            $matches = $attendeesByName->get($nameKey, collect());

            if ($matches->count() === 0) {
                $preview['status'] = 'error';
                $preview['message'] = __('No attendee exists with this name.');
            } elseif ($matches->count() > 1) {
                $preview['status'] = 'error';
                $preview['message'] = __('This name matches multiple attendees.');
            } else {
                $attendee = $matches->first();
                $preview['uuid'] = $attendee->uuid;
                $preview['current_aiub_id'] = $attendee->aiub_id;
                $preview['current_received'] = $attendee->received;
                $preview['current_received_at'] = $attendee->received_at?->toDateTimeString();
                $preview['planned_received'] = $this->markAsReceived ? true : $attendee->received;

                if (isset($uuidsByAiubId[$aiubId]) && $uuidsByAiubId[$aiubId] !== $attendee->uuid) {
                    $preview['status'] = 'error';
                    $preview['message'] = __('This AIUB ID is already assigned to another attendee.');
                }

                if ($preview['status'] !== 'error') {
                    $preview['status'] = $attendee->aiub_id === $aiubId && (! $this->markAsReceived || $attendee->received)
                        ? 'no_change'
                        : ($this->markAsReceived && $attendee->received ? 'already_received' : 'ready');
                }
            }

            if ($preview['status'] === 'error') {
                $errors[] = __('Row :row: :message', ['row' => $line, 'message' => $preview['message']]);
            }

            $rows[] = $preview;
        }

        fclose($stream);

        if ($rows === [] && $errors === []) {
            $errors[] = __('The AIUB ID CSV file has no data rows.');
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    private function csvCell(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return is_string($value) && preg_match('/^[=+\-@]/', $value) ? "'{$value}" : $value;
    }

    private function resetForm(): void
    {
        $this->form = array_fill_keys(self::FORM_FIELDS, '');
    }

    /** @param array<int, string> $uuids */
    private function dispatchInvitations(array $uuids): void
    {
        $recipientColumn = $this->validate([
            'recipientColumn' => ['required', Rule::in(['email', 'outlook_email'])],
        ])['recipientColumn'];
        $adminEmail = auth()->user()->email;
        $memberEmails = config('mail.attendee_dev_mode')
            ? []
            : Attendee::query()->whereIn('uuid', $uuids)->pluck($recipientColumn, 'uuid')->all();
        $queuedUuids = DB::transaction(function () use ($uuids): array {
            $queuedUuids = [];

            foreach ($uuids as $uuid) {
                $updated = Attendee::query()
                    ->whereKey($uuid)
                    ->where(fn ($query) => $query
                        ->whereNull('invitation_email_status')
                        ->orWhere('invitation_email_status', 'failed'))
                    ->update([
                        'invitation_email_status' => 'queued',
                        'invitation_email_sent_at' => null,
                        'invitation_email_error' => null,
                    ]);

                if ($updated === 1) {
                    $queuedUuids[] = $uuid;
                }
            }

            return $queuedUuids;
        });

        foreach ($queuedUuids as $uuid) {
            SendMemberOrientationInvitation::dispatch(
                $uuid,
                config('mail.attendee_dev_mode') ? $adminEmail : ($memberEmails[$uuid] ?? ''),
            );
        }

        $queued = count($queuedUuids);

        if ($this->qrAttendee && in_array($this->qrAttendee['uuid'], $uuids, true) && $queued > 0) {
            $this->qrAttendee['invitation_email_status'] = 'queued';
            $this->qrAttendee['invitation_email_sent_at'] = null;
            $this->qrAttendee['invitation_email_error'] = null;
        }

        Flux::toast(
            variant: $queued > 0 ? 'success' : 'warning',
            text: $queued > 0
                ? trans_choice(':count invitation queued.|:count invitations queued.', $queued, ['count' => $queued])
                : __('No invitations were queued. They may already be queued or sent.'),
        );
    }
};
?>

<section class="w-full min-w-0 space-y-6">
    @if (in_array($section, ['index', 'all'], true))
    <div class="grid gap-4 lg:grid-cols-[minmax(14rem,1fr)_minmax(0,2fr)] lg:items-start">
        <div class="min-w-0">
            <flux:heading size="xl">{{ __('Attendees') }}</flux:heading>
            <flux:text class="mt-2">{{ __('Search attendees and manage their details.') }}</flux:text>
        </div>

        <div class="hidden w-full min-w-0 flex-wrap items-end justify-end gap-2 md:flex">
            <flux:select wire:model="recipientColumn" :label="__('Invitation email')" class="w-full shrink-0 sm:w-52">
                <flux:select.option value="email">{{ __('Email') }}</flux:select.option>
                <flux:select.option value="outlook_email">{{ __('Outlook email') }}</flux:select.option>
            </flux:select>
            <flux:button class="w-full shrink-0 sm:w-auto" variant="primary" wire:click="create">{{ __('Add attendee') }}</flux:button>
        </div>
    </div>

    <div class="grid grid-cols-3 gap-2 md:hidden">
        <flux:button wire:click="$refresh" wire:loading.attr="disabled" wire:target="$refresh" icon="arrow-path" class="w-full">
            {{ __('Refresh') }}
        </flux:button>
        <flux:modal.trigger name="mobile-invitation-email">
            <flux:button class="w-full" :aria-label="__('Invitation email settings')">{{ __('Invitation') }}</flux:button>
        </flux:modal.trigger>
        <flux:button class="w-full" variant="primary" wire:click="create" icon="user-plus">{{ __('Add') }}</flux:button>
    </div>
    @endif

    @if (in_array($section, ['import', 'all'], true))
        <flux:card class="space-y-4">
        <div>
            <flux:heading size="lg">{{ __('Import CSV') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Up to 5,000 rows. Existing or repeated UUIDs reject the entire import. Receipt state is not imported.') }}</flux:text>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <flux:input wire:model="csv" type="file" accept=".csv,text/csv" :label="__('CSV file')" />
            <flux:button wire:click="import" wire:loading.attr="disabled" wire:target="csv,import">{{ __('Import') }}</flux:button>
        </div>

        @if ($errors->has('csv'))
            <ul class="list-disc space-y-1 pl-5 text-sm text-red-600 dark:text-red-400">
                @foreach ($errors->get('csv') as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        </flux:card>
    @endif

    @if (in_array($section, ['aiub-ids', 'all'], true))
        <flux:card class="space-y-4">
        <div>
            <flux:heading size="lg">{{ __('Update AIUB IDs') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Update AIUB IDs for existing attendees. Names must match exactly; no attendees are created.') }}</flux:text>
            <flux:text class="mt-1">{{ __('Keep one attendee per row, do not change the column names, and fix duplicate or ambiguous names before applying.') }}</flux:text>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <flux:input wire:model="aiubCsv" type="file" accept=".csv,text/csv" :label="__('AIUB ID CSV file')" />
            <div class="flex min-h-10 items-center sm:self-end">
                <flux:checkbox wire:model="markAsReceived" :label="__('Also mark matched attendees as received')" />
            </div>
            <flux:button wire:click="downloadAiubTemplate">{{ __('Download template') }}</flux:button>
        </div>

        <div wire:loading wire:target="aiubCsv" class="space-y-2" role="status" aria-live="polite">
            <div class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-white/10" aria-hidden="true">
                <div class="h-full w-full animate-pulse rounded-full bg-accent"></div>
            </div>
            <div class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                <span class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true"></span>
                {{ __('Uploading CSV...') }}
            </div>
        </div>

        @if ($errors->has('aiubCsv'))
            <ul class="list-disc space-y-1 pl-5 text-sm text-red-600 dark:text-red-400">
                @foreach ($errors->get('aiubCsv') as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @if ($aiubPreview !== [])
            <div class="grid gap-2 text-sm sm:grid-cols-4" aria-live="polite">
                <span>{{ __('Total rows: :count', ['count' => count($aiubPreview)]) }}</span>
                <span>{{ __('Ready: :count', ['count' => count(array_filter($aiubPreview, fn (array $row): bool => $row['status'] === 'ready'))]) }}</span>
                <span>{{ __('Already received: :count', ['count' => count(array_filter($aiubPreview, fn (array $row): bool => $row['status'] === 'already_received'))]) }}</span>
                <span>{{ __('Errors: :count', ['count' => count($errors->get('aiubCsv'))]) }}</span>
            </div>
            <div class="overflow-x-auto rounded-lg ring-1 ring-zinc-200 dark:ring-zinc-700">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <caption class="sr-only">{{ __('AIUB ID import preview') }}</caption>
                    <thead class="bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-left font-medium">{{ __('Row') }}</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">{{ __('Name') }}</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">{{ __('UUID') }}</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">{{ __('Current AIUB ID') }}</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">{{ __('New AIUB ID') }}</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">{{ __('Receipt') }}</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">{{ __('Status') }}</th>
                            <th scope="col" class="px-3 py-2 text-left font-medium">{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($aiubPreview as $preview)
                            <tr wire:key="aiub-preview-{{ $preview['row'] }}">
                                <td class="whitespace-nowrap px-3 py-2">{{ $preview['row'] }}</td>
                                <td class="px-3 py-2">{{ $preview['name'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2 font-mono text-xs">{{ $preview['uuid'] ?: '—' }}</td>
                                <td class="px-3 py-2">{{ $preview['current_aiub_id'] ?: '—' }}</td>
                                <td class="px-3 py-2">{{ $preview['new_aiub_id'] }}</td>
                                <td class="px-3 py-2">
                                    {{ $preview['current_received'] ? __('Received') : __('Unreceived') }}
                                    →
                                    {{ $preview['planned_received'] ? __('Received') : __('Unreceived') }}
                                </td>
                                <td class="px-3 py-2">
                                    <div class="flex flex-col gap-1">
                                        <flux:badge size="sm" :color="in_array($preview['status'], ['ready', 'already_received', 'no_change'], true) ? 'green' : 'red'">
                                            {{ match ($preview['status']) {
                                                'already_received' => __('Already received'),
                                                'no_change' => __('No change'),
                                                'error' => __('Error'),
                                                default => __('Ready'),
                                            } }}
                                        </flux:badge>
                                        @if ($preview['message'])
                                            <span class="text-xs text-red-600 dark:text-red-400">{{ $preview['message'] }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <flux:button size="sm" wire:click="removeAiubPreviewRow({{ $preview['row'] }})">
                                        {{ __('Remove') }}
                                    </flux:button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div wire:loading wire:target="applyAiubImport" class="mb-2" role="status" aria-live="polite">
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-white/10" aria-hidden="true">
                    <div class="h-full w-full animate-pulse rounded-full bg-accent"></div>
                </div>
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:button wire:click="cancelAiubImport">{{ __('Cancel') }}</flux:button>
                @if (! $errors->has('aiubCsv'))
                    <flux:button variant="primary" wire:click="applyAiubImport" wire:loading.attr="disabled" wire:target="applyAiubImport">
                        <span wire:loading.remove wire:target="applyAiubImport">{{ __('Apply :count changes', ['count' => count(array_filter($aiubPreview, fn (array $row): bool => in_array($row['status'], ['ready', 'already_received'], true)))]) }}</span>
                        <span wire:loading wire:target="applyAiubImport" class="flex items-center gap-2">
                            <span class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true"></span>
                            {{ __('Applying...') }}
                        </span>
                    </flux:button>
                @endif
            </div>
        @endif
        </flux:card>
    @endif

    @if (in_array($section, ['index', 'all'], true))
    <div class="flex items-end gap-2 md:flex-wrap md:gap-4">
        <flux:input wire:model.live.debounce.300ms="search" :label="__('Search')" :placeholder="__('AIUB ID or name')" class="min-w-0 flex-1 md:min-w-64" />
        <div class="md:hidden">
            <flux:modal.trigger name="mobile-attendee-filters">
                <flux:button icon="funnel">{{ __('Filter') }}</flux:button>
            </flux:modal.trigger>
        </div>
        <div class="hidden w-52 md:block">
            <flux:select wire:model.live="status" :label="__('Receipt status')">
                <flux:select.option value="all">{{ __('All') }}</flux:select.option>
                <flux:select.option value="received">{{ __('Received') }}</flux:select.option>
                <flux:select.option value="unreceived">{{ __('Unreceived') }}</flux:select.option>
            </flux:select>
        </div>
        <div class="hidden w-52 md:block">
            <flux:select wire:model.live="emailStatus" :label="__('Email status')">
                <flux:select.option value="all">{{ __('All') }}</flux:select.option>
                <flux:select.option value="sent">{{ __('Sent') }}</flux:select.option>
                <flux:select.option value="failed">{{ __('Failed') }}</flux:select.option>
            </flux:select>
        </div>
        <div class="hidden w-40 md:block">
            <flux:select wire:model.live="perPage" :label="__('Rows per page')">
                <flux:select.option value="10">10</flux:select.option>
                <flux:select.option value="50">50</flux:select.option>
                <flux:select.option value="100">100</flux:select.option>
            </flux:select>
        </div>
        <div class="hidden items-end md:flex">
            <flux:dropdown>
                <flux:button icon-trailing="chevron-down">
                    {{ match ($rowFilter) { 'missing_aiub_id' => __('Without AIUB ID'), 'duplicate_name' => __('Duplicate name'), default => __('Filter') } }}
                </flux:button>

                <flux:menu>
                    <flux:menu.radio.group wire:model.live="rowFilter">
                        <flux:menu.radio value="all">{{ __('All') }}</flux:menu.radio>
                        <flux:menu.radio value="missing_aiub_id">{{ __('Without AIUB ID') }}</flux:menu.radio>
                        <flux:menu.radio value="duplicate_name">{{ __('Duplicate name') }}</flux:menu.radio>
                    </flux:menu.radio.group>
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>

    @if ($status !== 'all' || $emailStatus !== 'all' || $rowFilter !== 'all')
        <div class="flex flex-wrap items-center gap-2" aria-label="{{ __('Active filters') }}">
            <flux:text size="sm">{{ __('Active filters:') }}</flux:text>
            @if ($status !== 'all')
                <flux:badge color="blue" rounded>
                    {{ __('Receipt: :status', ['status' => $status === 'received' ? __('Received') : __('Unreceived')]) }}
                    <flux:badge.close wire:click="$set('status', 'all')" :aria-label="__('Remove receipt status filter')" />
                </flux:badge>
            @endif
            @if ($emailStatus !== 'all')
                <flux:badge color="blue" rounded>
                    {{ __('Email: :status', ['status' => $emailStatus === 'sent' ? __('Sent') : __('Failed')]) }}
                    <flux:badge.close wire:click="$set('emailStatus', 'all')" :aria-label="__('Remove email status filter')" />
                </flux:badge>
            @endif
            @if ($rowFilter !== 'all')
                <flux:badge color="blue" rounded>
                    {{ match ($rowFilter) { 'missing_aiub_id' => __('Rows: Without AIUB ID'), 'duplicate_name' => __('Rows: Duplicate name'), default => __('Rows: Filtered') } }}
                    <flux:badge.close wire:click="$set('rowFilter', 'all')" :aria-label="__('Remove row filter')" />
                </flux:badge>
            @endif
        </div>
    @endif

    <flux:card class="min-w-0 max-w-full">
        <div class="mb-4 flex flex-wrap justify-end gap-2">
            <div class="hidden md:block">
                <flux:button wire:click="$refresh" wire:loading.attr="disabled" wire:target="$refresh" icon="arrow-path">
                    {{ __('Refresh table') }}
                </flux:button>
            </div>
            <flux:dropdown position="bottom" align="end">
                <flux:button icon="ellipsis-horizontal" :aria-label="__('Table actions')" />
                <flux:menu class="w-64">
                    <flux:menu.item wire:click="downloadSelectedQrs" wire:loading.attr="disabled" wire:target="downloadSelectedQrs">
                        {{ __('Download selected QRs') }}
                    </flux:menu.item>
                    <flux:menu.submenu :heading="__('Send mail')">
                        <flux:menu.item wire:click="queueSelectedInvitations" wire:loading.attr="disabled" wire:target="queueSelectedInvitations">
                            {{ __('Queue selected emails') }}
                        </flux:menu.item>
                        <flux:menu.item wire:click="queueSelectedReminders" wire:loading.attr="disabled" wire:target="queueSelectedReminders">
                            {{ __('Queue membership kit reminders') }}
                        </flux:menu.item>
                    </flux:menu.submenu>
                    <flux:menu.item wire:click="resetSelectedReminders" wire:loading.attr="disabled" wire:target="resetSelectedReminders" wire:confirm="{{ __('Reset reminders for the selected attendees to not queued?') }}">
                        {{ __('Clear selected reminder mail status') }}
                    </flux:menu.item>
                    <flux:menu.submenu :heading="__('Export options')">
                        <flux:checkbox.group wire:model.live="exportFields" :label="__('Columns to export')">
                            @foreach (self::EXPORT_FIELDS as $field)
                                <flux:checkbox :value="$field" :label="\Illuminate\Support\Str::headline($field)" wire:key="export-field-{{ $field }}" />
                            @endforeach
                        </flux:checkbox.group>
                        <flux:menu.separator />
                        <flux:menu.item wire:click="export" wire:loading.attr="disabled" wire:target="export">
                            {{ __('Export selected rows') }}
                        </flux:menu.item>
                    </flux:menu.submenu>
                </flux:menu>
            </flux:dropdown>
        </div>

        <div class="min-w-0 max-w-full overflow-x-auto">
        <flux:checkbox.group wire:model.live="selected">
        <flux:table class="min-w-[72rem]" :paginate="$this->attendees" bleed>
            <flux:table.columns>
                <flux:table.column class="w-12">
                    <flux:checkbox.all :aria-label="__('Select all attendees on this page')" />
                </flux:table.column>
                <flux:table.column class="w-64">{{ __('Attendee') }}</flux:table.column>
                <flux:table.column class="w-32">{{ __('AIUB ID') }}</flux:table.column>
                <flux:table.column class="w-24">{{ __('T-shirt size') }}</flux:table.column>
                <flux:table.column class="w-40">{{ __('Phone number') }}</flux:table.column>
                <flux:table.column class="w-56">{{ __('Receipt') }}</flux:table.column>
                <flux:table.column class="w-56">{{ __('Email') }}</flux:table.column>
                <flux:table.column class="w-28" align="end">{{ __('Actions') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->attendees as $attendee)
                    <flux:table.row :key="$attendee->uuid">
                        <flux:table.cell>
                            <flux:checkbox value="{{ $attendee->uuid }}" :aria-label="__('Select :name', ['name' => $attendee->name ?: $attendee->uuid])" />
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-col">
                                <span class="font-medium">{{ $attendee->name ?: __('Unnamed attendee') }}</span>
                                <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $attendee->uuid }}</span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $attendee->aiub_id ?: '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $attendee->size ?: '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $attendee->phone_no ?: '—' }}</flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-col items-start gap-1">
                                <flux:badge size="sm" :color="$attendee->received ? 'green' : 'zinc'">
                                    {{ $attendee->received ? __('Received') : __('Unreceived') }}
                                </flux:badge>
                                @if ($attendee->received_at)
                                    <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $attendee->received_at->toDayDateTimeString() }}</span>
                                @endif
                                @if ($attendee->received)
                                        <flux:button size="sm" class="w-fit" wire:click="resetReceipt(@js($attendee->uuid))" wire:confirm="{{ __('Reset this attendee to unreceived?') }}">
                                        {{ __('Reset') }}
                                    </flux:button>
                                @endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($attendee->invitation_email_status)
                                <div class="flex flex-col items-start gap-1">
                                    <flux:badge size="sm" :color="match ($attendee->invitation_email_status) { 'sent' => 'green', 'failed' => 'red', default => 'amber' }">
                                        {{ __(ucfirst($attendee->invitation_email_status)) }}
                                    </flux:badge>
                                    @if (in_array($attendee->invitation_email_status, ['queued', 'sent', 'failed'], true))
                                        <flux:button size="sm" class="w-fit" wire:click="resetInvitation(@js($attendee->uuid))" wire:confirm="{{ __('Reset this email to not queued?') }}">
                                            {{ __('Reset') }}
                                        </flux:button>
                                    @endif
                                    @if ($attendee->invitation_email_error)
                                        <span class="block max-w-40 truncate text-xs text-red-600 dark:text-red-400" title="{{ $attendee->invitation_email_error }}">
                                            {{ __('Delivery error') }}
                                        </span>
                                    @endif
                                </div>
                            @else
                                <span class="text-zinc-500">—</span>
                            @endif
                            <div class="mt-2 flex flex-col items-start gap-1">
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Reminder') }}</span>
                                @if ($attendee->reminder_email_status)
                                    <flux:badge size="sm" :color="match ($attendee->reminder_email_status) { 'sent' => 'green', 'failed' => 'red', default => 'amber' }">
                                        {{ __(ucfirst($attendee->reminder_email_status)) }}
                                    </flux:badge>
                                    @if (in_array($attendee->reminder_email_status, ['queued', 'sent', 'failed'], true))
                                        <flux:button size="sm" class="w-fit" wire:click="resetReminder(@js($attendee->uuid))" wire:confirm="{{ __('Reset this reminder to not queued?') }}">
                                            {{ __('Reset') }}
                                        </flux:button>
                                    @endif
                                    @if ($attendee->reminder_email_error)
                                        <span class="block max-w-40 truncate text-xs text-red-600 dark:text-red-400" title="{{ $attendee->reminder_email_error }}">
                                            {{ __('Delivery error') }}
                                        </span>
                                    @endif
                                @else
                                    <span class="text-zinc-500">—</span>
                                @endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex min-w-max items-center justify-end gap-2">
                                <flux:button size="sm" wire:click="previewQr(@js($attendee->uuid))">{{ __('View QR') }}</flux:button>
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More actions for :name', ['name' => $attendee->name ?: $attendee->uuid])" />
                                    <flux:menu>
                                        <flux:menu.item icon="document-arrow-down" :href="route('attendees.receipt-pdf', $attendee->uuid)" target="_blank">
                                            {{ __('Download receipt PDF') }}
                                        </flux:menu.item>
                                        <flux:menu.item icon="pencil" wire:click="edit(@js($attendee->uuid))">{{ __('Edit') }}</flux:menu.item>
                                        <flux:menu.item icon="user-plus" wire:click="addToFaculty(@js($attendee->uuid))">{{ __('Add to faculty') }}</flux:menu.item>
                                        <flux:menu.item icon="trash" variant="danger" wire:click="delete(@js($attendee->uuid))" wire:confirm="{{ __('Delete this attendee?') }}">{{ __('Delete') }}</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="8">{{ __('No attendees found.') }}</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
        </flux:checkbox.group>
        </div>

        <div class="mt-3 flex items-center justify-between gap-3">
            <flux:text>{{ trans_choice(':count attendee selected|:count attendees selected', count($selected), ['count' => count($selected)]) }}</flux:text>
            <flux:text size="sm">{{ __('Select all applies to this page.') }}</flux:text>
        </div>
        <flux:error name="selected" />
    </flux:card>
    @endif

    <flux:modal name="mobile-attendee-filters" flyout position="bottom" class="space-y-6 md:hidden">
        <div>
            <flux:heading size="lg">{{ __('Filter attendees') }}</flux:heading>
            <flux:text class="mt-2">{{ __('Choose which attendees appear in the table.') }}</flux:text>
        </div>

        <flux:radio.group wire:model.live="status" :label="__('Receipt status')" variant="buttons" class="w-full *:flex-1">
            <flux:radio value="all" :label="__('All')" />
            <flux:radio value="received" :label="__('Received')" />
            <flux:radio value="unreceived" :label="__('Unreceived')" />
        </flux:radio.group>

        <flux:radio.group wire:model.live="emailStatus" :label="__('Email status')" variant="buttons" class="w-full *:flex-1">
            <flux:radio value="all" :label="__('All')" />
            <flux:radio value="sent" :label="__('Sent')" />
            <flux:radio value="failed" :label="__('Failed')" />
        </flux:radio.group>

        <flux:select wire:model.live="rowFilter" :label="__('Rows')">
            <flux:select.option value="all">{{ __('All attendees') }}</flux:select.option>
            <flux:select.option value="missing_aiub_id">{{ __('Without AIUB ID') }}</flux:select.option>
            <flux:select.option value="duplicate_name">{{ __('Duplicate name') }}</flux:select.option>
        </flux:select>

        <flux:select wire:model.live="perPage" :label="__('Rows per page')">
            <flux:select.option value="10">10</flux:select.option>
            <flux:select.option value="50">50</flux:select.option>
            <flux:select.option value="100">100</flux:select.option>
        </flux:select>

        <flux:modal.close>
            <flux:button variant="primary" class="w-full">{{ __('Done') }}</flux:button>
        </flux:modal.close>
    </flux:modal>

    <flux:modal name="mobile-invitation-email" flyout position="bottom" class="space-y-6 md:hidden">
        <div>
            <flux:heading size="lg">{{ __('Invitation email') }}</flux:heading>
            <flux:text class="mt-2">{{ __('Choose which attendee email address receives invitations and reminders.') }}</flux:text>
        </div>

        <flux:radio.group wire:model.live="recipientColumn" :label="__('Email address')" variant="buttons" class="w-full *:flex-1">
            <flux:radio value="email" :label="__('Email')" />
            <flux:radio value="outlook_email" :label="__('Outlook email')" />
        </flux:radio.group>

        <flux:modal.close>
            <flux:button variant="primary" class="w-full">{{ __('Done') }}</flux:button>
        </flux:modal.close>
    </flux:modal>

    <flux:modal wire:model="showQr" variant="flyout" position="right" class="w-full md:w-[28rem]">
        @if ($qrAttendee && $qrImage)
            <div class="space-y-6">
                <div>
                    <flux:heading size="xl">{{ $qrAttendee['name'] ?: __('Unnamed attendee') }}</flux:heading>
                    <flux:text class="mt-1 font-mono text-xs">{{ $qrAttendee['uuid'] }}</flux:text>
                </div>

                <div class="rounded-xl bg-white p-4 ring ring-zinc-200 dark:ring-zinc-700">
                    <img src="{{ $qrImage }}" alt="{{ __('QR code for :name', ['name' => $qrAttendee['name'] ?: $qrAttendee['uuid']]) }}" class="mx-auto aspect-square w-full max-w-80" />
                </div>

                <dl class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('AIUB ID') }}</dt>
                        <dd class="text-sm font-medium">{{ $qrAttendee['aiub_id'] ?: '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('T-shirt size') }}</dt>
                        <dd class="text-sm font-medium">{{ $qrAttendee['size'] ?: '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Phone number') }}</dt>
                        <dd class="text-sm font-medium">{{ $qrAttendee['phone_no'] ?: '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Receipt') }}</dt>
                        <dd class="flex flex-col items-end gap-1">
                            <flux:badge size="sm" :color="$qrAttendee['received'] ? 'green' : 'zinc'">
                                {{ $qrAttendee['received'] ? __('Received') : __('Unreceived') }}
                            </flux:badge>
                            @if ($qrAttendee['received_at'])
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $qrAttendee['received_at'] }}</span>
                            @endif
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Email delivery') }}</dt>
                        <dd class="flex max-w-64 flex-col items-end gap-1 text-right">
                            <flux:badge size="sm" :color="match ($qrAttendee['invitation_email_status']) { 'sent' => 'green', 'failed' => 'red', null => 'zinc', default => 'amber' }">
                                {{ $qrAttendee['invitation_email_status'] ? __(ucfirst($qrAttendee['invitation_email_status'])) : __('Not queued') }}
                            </flux:badge>
                            @if ($qrAttendee['invitation_email_sent_at'])
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $qrAttendee['invitation_email_sent_at'] }}</span>
                            @endif
                            @if ($qrAttendee['invitation_email_error'])
                                <span class="text-xs text-red-600 dark:text-red-400">{{ $qrAttendee['invitation_email_error'] }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>

                <flux:button variant="primary" class="w-full" wire:click="downloadQr(@js($qrAttendee['uuid']))">
                    {{ __('Download QR') }}
                </flux:button>

                <flux:button class="w-full" wire:click="queueInvitation(@js($qrAttendee['uuid']))" wire:loading.attr="disabled" wire:target="queueInvitation">
                    {{ config('mail.attendee_dev_mode') ? __('Queue test email to me') : __('Queue invitation email') }}
                </flux:button>

                @if (config('mail.attendee_dev_mode'))
                    <flux:text class="text-center text-xs">
                        {{ __('Development mode: this email goes only to your admin address, never to the member.') }}
                    </flux:text>
                @endif
            </div>
        @endif
    </flux:modal>

    <flux:modal wire:model="showForm" class="md:w-2xl" scroll="body">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingUuid ? __('Edit attendee') : __('Add attendee') }}</flux:heading>
                <flux:text class="mt-2">{{ __('Receipt status is managed only by the scanner.') }}</flux:text>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.uuid" :label="__('UUID')" />
                <flux:input wire:model="form.name" :label="__('Name')" />
                <flux:input wire:model="form.aiub_id" :label="__('AIUB ID')" />
                <flux:input wire:model="form.email" type="email" :label="__('Email')" />
                <flux:input wire:model="form.phone_no" :label="__('Phone number')" />
                <flux:input wire:model="form.gender" :label="__('Gender')" />
                <flux:input wire:model="form.size" :label="__('T-shirt size')" />
                <flux:input wire:model="form.dept" :label="__('Department')" />
                <flux:input wire:model="form.amount_paid" :label="__('Amount paid')" />
                <flux:input wire:model="form.membership_cost" type="number" min="0" step="0.01" :label="__('Membership cost')" />
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
