<?php

namespace App\Jobs;

use App\Actions\Attendees\GenerateAttendeeQr;
use App\Mail\MemberOrientationReminder;
use App\Models\Attendee;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SendMemberOrientationReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var array<int, int> */
    public array $backoff = [10, 30];

    public function __construct(public string $uuid, public string $recipientEmail) {}

    public function handle(GenerateAttendeeQr $generateQr): void
    {
        $claimed = Attendee::query()
            ->whereKey($this->uuid)
            ->where('received', false)
            ->whereIn('reminder_email_status', ['queued', 'failed'])
            ->update([
                'reminder_email_status' => 'sending',
                'reminder_email_error' => null,
            ]);

        if ($claimed === 0) {
            return;
        }

        try {
            $attendee = Attendee::query()->findOrFail($this->uuid);

            if (! filter_var($this->recipientEmail, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('The attendee does not have a valid email address.');
            }

            Mail::to($this->recipientEmail)->send(
                new MemberOrientationReminder($attendee->uuid, $generateQr->handle($attendee->uuid)),
            );

            Attendee::query()->whereKey($this->uuid)->update([
                'reminder_email_status' => 'sent',
                'reminder_email_sent_at' => now(),
                'reminder_email_recipient' => $this->recipientEmail,
                'reminder_email_error' => null,
            ]);
        } catch (Throwable $exception) {
            Attendee::query()->whereKey($this->uuid)->update([
                'reminder_email_status' => 'failed',
                'reminder_email_error' => Str::limit($exception->getMessage(), 1000),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Attendee::query()
            ->whereKey($this->uuid)
            ->where('reminder_email_status', '!=', 'sent')
            ->update([
                'reminder_email_status' => 'failed',
                'reminder_email_error' => Str::limit($exception?->getMessage() ?? 'Email delivery failed.', 1000),
            ]);
    }
}
