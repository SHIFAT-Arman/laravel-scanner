<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attendee_uuid', 'excluded', 'manual'])]
class FacultyAttendee extends Model
{
    protected $table = 'faculty_attendees';

    protected $primaryKey = 'attendee_uuid';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['excluded' => 'boolean', 'manual' => 'boolean'];
    }

    /** @return BelongsTo<Attendee, $this> */
    public function attendee(): BelongsTo
    {
        return $this->belongsTo(Attendee::class, 'attendee_uuid', 'uuid');
    }
}
