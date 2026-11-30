<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    Schema::dropIfExists('attendees');
    Schema::create('attendees', function (Blueprint $table): void {
        $table->text('uuid')->primary();
        $table->text('name')->nullable();
        $table->text('aiub_id')->nullable();
        $table->text('size')->nullable();
        $table->text('dept')->nullable();
        $table->text('phone_no')->nullable();
        $table->boolean('received')->default(false);
        $table->timestamp('received_at')->nullable();
        $table->string('invitation_email_status')->nullable();
        $table->timestamp('invitation_email_sent_at')->nullable();
        $table->text('invitation_email_error')->nullable();
        $table->string('reminder_email_status')->nullable();
        $table->timestamp('reminder_email_sent_at')->nullable();
        $table->text('reminder_email_error')->nullable();
    });
});

test('staff can view only attendees whose names contain sir on the faculty page', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);
    DB::table('attendees')->insert([
        ['uuid' => 'faculty-sir-1', 'name' => 'Sir Isaac Newton', 'aiub_id' => '25-10001-1'],
        ['uuid' => 'student-1', 'name' => 'Ada Lovelace', 'aiub_id' => '25-10002-1'],
    ]);

    $this->actingAs($staff)->get(route('faculty.index'))->assertOk()->assertSeeText('Faculty');

    Livewire::actingAs($staff)
        ->test('pages::faculty')
        ->assertSeeText('Sir Isaac Newton')
        ->assertDontSeeText('Ada Lovelace');

    $this->assertDatabaseHas('faculty_attendees', ['attendee_uuid' => 'faculty-sir-1']);
    $this->assertDatabaseMissing('faculty_attendees', ['attendee_uuid' => 'student-1']);
});

test('staff can manually update faculty receipt status', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);
    DB::table('attendees')->insert([
        'uuid' => 'faculty-sir-1',
        'name' => 'Sir Isaac Newton',
        'received' => false,
    ]);

    $component = Livewire::actingAs($staff)->test('pages::faculty');
    $component->call('setReceiptStatus', 'faculty-sir-1', true)->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => 'faculty-sir-1',
        'received' => true,
    ]);

    $component->call('setReceiptStatus', 'faculty-sir-1', false)->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => 'faculty-sir-1',
        'received' => false,
        'received_at' => null,
    ]);
});

test('admin preview hides faculty-only admin actions', function (): void {
    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('attendees')->insert([
        'uuid' => 'faculty-sir-1',
        'name' => 'Sir Isaac Newton',
    ]);

    $this->withSession(['view_as_staff' => true])
        ->actingAs($admin)
        ->get(route('faculty.index'))
        ->assertOk()
        ->assertSeeText('Sir Isaac Newton')
        ->assertSeeText('Mark received')
        ->assertDontSeeText('Remove');
});

test('staff can filter faculty attendees by receipt status', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);
    DB::table('attendees')->insert([
        ['uuid' => 'received-faculty', 'name' => 'Sir Received', 'received' => true],
        ['uuid' => 'unreceived-faculty', 'name' => 'Sir Unreceived', 'received' => false],
    ]);

    Livewire::actingAs($staff)
        ->test('pages::faculty')
        ->set('status', 'received')
        ->assertSeeText('Sir Received')
        ->assertDontSeeText('Sir Unreceived')
        ->set('status', 'unreceived')
        ->assertSeeText('Sir Unreceived')
        ->assertDontSeeText('Sir Received');
});

test('admin can remove a faculty row without deleting the attendee', function (): void {
    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('attendees')->insert([
        'uuid' => 'faculty-sir-1',
        'name' => 'Sir Isaac Newton',
    ]);

    Livewire::actingAs($admin)
        ->test('pages::faculty')
        ->call('remove', 'faculty-sir-1')
        ->assertHasNoErrors()
        ->call('$refresh')
        ->assertDontSeeText('Sir Isaac Newton');

    $this->assertDatabaseHas('attendees', ['uuid' => 'faculty-sir-1']);
    $this->assertDatabaseHas('faculty_attendees', ['attendee_uuid' => 'faculty-sir-1', 'excluded' => true]);
});

test('staff cannot remove a faculty row', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);
    DB::table('attendees')->insert(['uuid' => 'faculty-sir-1', 'name' => 'Sir Isaac Newton']);

    Livewire::actingAs($staff)
        ->test('pages::faculty')
        ->call('remove', 'faculty-sir-1')
        ->assertForbidden();
});

test('staff can update receipt status for selected faculty rows', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);
    $firstUuid = (string) Str::uuid();
    $secondUuid = (string) Str::uuid();
    $thirdUuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        ['uuid' => $firstUuid, 'name' => 'Sir Isaac Newton', 'received' => false, 'received_at' => null],
        ['uuid' => $secondUuid, 'name' => 'Sir Charles Darwin', 'received' => true, 'received_at' => '2026-11-29 10:00:00'],
        ['uuid' => $thirdUuid, 'name' => 'Sir Unselected', 'received' => false, 'received_at' => null],
    ]);

    Livewire::actingAs($staff)
        ->test('pages::faculty')
        ->set('selected', [$firstUuid, $secondUuid])
        ->call('updateReceiptStatus')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', ['uuid' => $firstUuid, 'received' => true]);
    $this->assertDatabaseHas('attendees', ['uuid' => $secondUuid, 'received_at' => '2026-11-29 10:00:00']);
    $this->assertDatabaseHas('attendees', ['uuid' => $thirdUuid, 'received' => false]);
});

test('admin can add a faculty member from the main attendee actions', function (): void {
    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('attendees')->insert([
        'uuid' => '123e4567-e89b-12d3-a456-426614174000',
        'name' => 'Dr Ada Lovelace',
        'received' => false,
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->call('addToFaculty', '123e4567-e89b-12d3-a456-426614174000')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('faculty_attendees', [
        'attendee_uuid' => '123e4567-e89b-12d3-a456-426614174000',
        'manual' => true,
        'excluded' => false,
    ]);
});

test('staff cannot add a faculty member from attendee actions', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);

    Livewire::actingAs($staff)
        ->test('pages::attendees')
        ->call('addToFaculty', '123e4567-e89b-12d3-a456-426614174000')
        ->assertForbidden();
});
