<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $attendee_uuid
 * @property string|null $attendee_name
 * @property string $source
 * @property string $outcome
 * @property Carbon $scanned_at
 * @property-read Attendee|null $attendee
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'attendee_uuid', 'attendee_name', 'source', 'outcome', 'scanned_at'])]
class ScanLog extends Model
{
    public $timestamps = false;

    public const string SOURCE_QR = 'qr';

    public const string OUTCOME_RECEIVED_NOW = 'received_now';

    public const string OUTCOME_ALREADY_RECEIVED = 'already_received';

    public const string OUTCOME_FOUND_UNRECEIVED = 'found_unreceived';

    public const string OUTCOME_NOT_FOUND = 'not_found';

    public const string OUTCOME_INVALID = 'invalid';

    /** @var array<string, string> */
    public const array OUTCOME_LABELS = [
        self::OUTCOME_RECEIVED_NOW => 'Received',
        self::OUTCOME_ALREADY_RECEIVED => 'Already received',
        self::OUTCOME_FOUND_UNRECEIVED => 'Found, not received',
        self::OUTCOME_NOT_FOUND => 'Not found',
        self::OUTCOME_INVALID => 'Invalid QR',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Attendee, $this> */
    public function attendee(): BelongsTo
    {
        return $this->belongsTo(Attendee::class, 'attendee_uuid', 'uuid');
    }

    public function outcomeLabel(): string
    {
        return self::OUTCOME_LABELS[$this->outcome] ?? $this->outcome;
    }

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
        ];
    }
}
