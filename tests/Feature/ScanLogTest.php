<?php

use App\Models\ScanLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    Schema::dropIfExists('attendees');
    Schema::create('attendees', function (Blueprint $table) {
        $table->text('uuid')->primary();
        $table->text('name')->nullable();
        $table->text('aiub_id')->nullable();
        $table->text('email')->nullable();
        $table->boolean('received')->default(false);
        $table->timestamp('received_at')->nullable();
    });
});

test('guests and staff cannot access scan logs', function () {
    $staff = User::factory()->create(['role' => 'staff']);

    $this->get(route('scan-logs.index'))->assertRedirect(route('login'));
    $this->actingAs($staff)->get(route('scan-logs.index'))->assertForbidden();
});

test('admin sees the latest scan and can filter the scan log', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $staff = User::factory()->create(['name' => 'Grace Scanner', 'role' => 'staff']);
    $firstUuid = (string) Str::uuid();
    $secondUuid = (string) Str::uuid();
    $firstTime = '2026-11-29 10:00:00';
    $secondTime = '2026-11-29 11:00:00';

    DB::table('attendees')->insert([
        ['uuid' => $firstUuid, 'name' => 'Ada Lovelace', 'aiub_id' => 'AIUB-001'],
        ['uuid' => $secondUuid, 'name' => 'Grace Hopper', 'aiub_id' => 'AIUB-002'],
    ]);

    ScanLog::query()->create([
        'user_id' => $staff->id,
        'attendee_uuid' => $firstUuid,
        'attendee_name' => 'Ada Lovelace',
        'source' => ScanLog::SOURCE_QR,
        'outcome' => ScanLog::OUTCOME_RECEIVED_NOW,
        'scanned_at' => $firstTime,
    ]);
    ScanLog::query()->create([
        'user_id' => $staff->id,
        'attendee_uuid' => $secondUuid,
        'attendee_name' => 'Grace Hopper',
        'source' => ScanLog::SOURCE_QR,
        'outcome' => ScanLog::OUTCOME_ALREADY_RECEIVED,
        'scanned_at' => $secondTime,
    ]);

    $this->actingAs($admin)->get(route('scan-logs.index'))
        ->assertOk()
        ->assertSeeText('Last scanned QR')
        ->assertSeeText('Filter')
        ->assertSeeText('Refresh')
        ->assertSeeText('Rows per page')
        ->assertSeeText('Showing 1 to 2 of 2 results')
        ->assertSeeText('Grace Hopper')
        ->assertSeeText('AIUB-002')
        ->assertSeeText('Already received');

    Livewire::actingAs($admin)
        ->test('pages::scan-logs')
        ->set('search', 'Ada')
        ->assertSeeText('Ada Lovelace')
        ->set('outcome', ScanLog::OUTCOME_RECEIVED_NOW)
        ->assertSeeText('Ada Lovelace');
});

test('camera scans are logged while manual searches are not', function () {
    $staff = User::factory()->create(['role' => 'staff']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid, 'name' => 'Ada Lovelace']);

    Livewire::actingAs($staff)
        ->test('pages::scanner')
        ->call('lookup', $uuid, true);

    $this->assertDatabaseHas('scan_logs', [
        'user_id' => $staff->id,
        'attendee_uuid' => $uuid,
        'attendee_name' => 'Ada Lovelace',
        'source' => ScanLog::SOURCE_QR,
        'outcome' => ScanLog::OUTCOME_RECEIVED_NOW,
    ]);
    $this->assertDatabaseHas('attendees', ['uuid' => $uuid, 'received' => true]);

    Livewire::actingAs($staff)
        ->test('pages::scanner')
        ->set('uuid', $uuid)
        ->call('lookup');

    expect(ScanLog::query()->count())->toBe(1);
});

test('unknown and invalid camera scans are logged without raw payloads', function () {
    $staff = User::factory()->create(['role' => 'staff']);

    Livewire::actingAs($staff)
        ->test('pages::scanner')
        ->call('lookup', 'not-a-uuid', true);

    $this->assertDatabaseHas('scan_logs', [
        'user_id' => $staff->id,
        'attendee_uuid' => null,
        'outcome' => ScanLog::OUTCOME_INVALID,
    ]);
    $this->assertDatabaseMissing('scan_logs', ['attendee_name' => 'not-a-uuid']);
});

test('scan logs survive staff deletion', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $staff = User::factory()->create(['role' => 'staff']);
    $uuid = (string) Str::uuid();

    $log = ScanLog::query()->create([
        'user_id' => $staff->id,
        'attendee_uuid' => $uuid,
        'attendee_name' => 'Deleted later',
        'source' => ScanLog::SOURCE_QR,
        'outcome' => ScanLog::OUTCOME_NOT_FOUND,
        'scanned_at' => now(),
    ]);

    $staff->delete();

    $this->assertDatabaseHas('scan_logs', [
        'id' => $log->id,
        'user_id' => null,
        'attendee_uuid' => $uuid,
    ]);

    $this->actingAs($admin)->get(route('scan-logs.index'))
        ->assertOk()
        ->assertSeeText('Deleted user');
});
