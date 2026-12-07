<?php

use App\Actions\Attendees\GenerateAttendeeQr;
use App\Jobs\SendMemberOrientationInvitation;
use App\Jobs\SendMemberOrientationReminder;
use App\Mail\MemberOrientationInvitation;
use App\Mail\MemberOrientationReminder;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\LaravelPdf\Facades\Pdf;

beforeEach(function () {
    Schema::dropIfExists('attendees');
    Schema::create('attendees', function (Blueprint $table) {
        $table->text('uuid')->primary();
        $table->text('name')->nullable();
        $table->text('aiub_id')->nullable();
        $table->text('email')->nullable();
        $table->text('outlook_email')->nullable();
        $table->text('phone_no')->nullable();
        $table->text('gender')->nullable();
        $table->text('size')->nullable();
        $table->text('dept')->nullable();
        $table->text('amount_paid')->nullable();
        $table->double('membership_cost')->nullable();
        $table->boolean('received')->default(false);
        $table->timestamp('received_at')->nullable();
        $table->string('invitation_email_status')->nullable();
        $table->timestamp('invitation_email_sent_at')->nullable();
        $table->text('invitation_email_recipient')->nullable();
        $table->text('invitation_email_error')->nullable();
        $table->string('reminder_email_status')->nullable();
        $table->timestamp('reminder_email_sent_at')->nullable();
        $table->text('reminder_email_recipient')->nullable();
        $table->text('reminder_email_error')->nullable();
    });
});

test('staff cannot access attendee management', function () {
    $staff = User::factory()->create(['role' => 'staff']);

    $this->actingAs($staff)->get(route('attendees.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('attendees.aiub-ids'))->assertForbidden();
});

test('attendee management routes keep their names, paths, and admin protection', function () {
    expect(route('attendees.index'))->toEndWith('/admin/attendees')
        ->and(route('attendees.import'))->toEndWith('/admin/attendees/import')
        ->and(route('attendees.aiub-ids'))->toEndWith('/admin/attendees/update-aiub-ids');

    $middleware = app('router')->getRoutes()->getByName('attendees.aiub-ids')->gatherMiddleware();

    expect($middleware)->toContain('auth')->toContain('verified')->toContain('admin');
});

test('attendee submenu routes render only their own section', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->get(route('attendees.index'))
        ->assertSeeText('Search attendees and manage their details.')
        ->assertDontSeeText('Update AIUB IDs for existing attendees.');
    $this->actingAs($admin)->get(route('attendees.import'))
        ->assertSeeText('Receipt state is not imported.')
        ->assertDontSeeText('Update AIUB IDs for existing attendees.');
    $this->actingAs($admin)->get(route('attendees.aiub-ids'))
        ->assertSeeText('Update AIUB IDs for existing attendees.')
        ->assertDontSeeText('Receipt state is not imported.');
});

test('admin can search and filter attendees', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('attendees')->insert([
        ['uuid' => 'uuid-ada', 'name' => 'Ada Lovelace', 'aiub_id' => '23-50945-1', 'received' => true],
        ['uuid' => 'uuid-grace', 'name' => 'Grace Hopper', 'aiub_id' => '23-12345-1', 'received' => false],
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('search', 'Ada')
        ->assertSeeText('Ada Lovelace')
        ->assertDontSeeText('Grace Hopper')
        ->set('search', '50945')
        ->assertSeeText('Ada Lovelace')
        ->assertDontSeeText('Grace Hopper')
        ->set('search', 'uuid-ada')
        ->assertDontSeeText('Ada Lovelace')
        ->set('search', '')
        ->set('status', 'unreceived')
        ->assertSeeText('Grace Hopper')
        ->assertDontSeeText('Ada Lovelace');
});

test('admin can download an attendee receipt PDF with delivery and receipt details', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'name' => 'Ada Lovelace',
        'aiub_id' => '23-50945-1',
        'email' => 'ada@example.com',
        'received' => true,
        'received_at' => '2026-12-01 12:00:00',
        'invitation_email_status' => 'sent',
        'invitation_email_recipient' => 'ada@example.com',
        'invitation_email_sent_at' => '2026-11-25 09:00:00',
        'reminder_email_status' => 'sent',
        'reminder_email_recipient' => 'ada@example.com',
        'reminder_email_sent_at' => '2026-11-30 10:00:00',
    ]);

    Pdf::fake();

    $this->actingAs($admin)->get(route('attendees.receipt-pdf', $uuid))->assertOk();

    Pdf::assertRespondedWithPdf(fn ($pdf): bool => $pdf->contains('Ada Lovelace'));
});

test('admin can filter attendees by email status', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('attendees')->insert([
        ['uuid' => (string) Str::uuid(), 'name' => 'Sent Invitation', 'invitation_email_status' => 'sent'],
        ['uuid' => (string) Str::uuid(), 'name' => 'Failed Invitation', 'invitation_email_status' => 'failed'],
        ['uuid' => (string) Str::uuid(), 'name' => 'Queued Invitation', 'invitation_email_status' => 'queued'],
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('emailStatus', 'sent')
        ->assertSeeText('Sent Invitation')
        ->assertDontSeeText('Failed Invitation')
        ->assertDontSeeText('Queued Invitation')
        ->set('emailStatus', 'failed')
        ->assertSeeText('Failed Invitation')
        ->assertDontSeeText('Sent Invitation')
        ->assertDontSeeText('Queued Invitation');
});

test('active attendee filters are shown as removable chips', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->assertDontSeeText('Active filters:')
        ->set('status', 'unreceived')
        ->set('emailStatus', 'sent')
        ->set('rowFilter', 'missing_aiub_id')
        ->assertSeeText('Receipt: Unreceived')
        ->assertSeeText('Email: Sent')
        ->assertSeeText('Rows: Without AIUB ID')
        ->set('status', 'all')
        ->set('emailStatus', 'all')
        ->set('rowFilter', 'all')
        ->assertDontSeeText('Active filters:');
});

test('admin can filter attendees with missing AIUB IDs or duplicate names', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('attendees')->insert([
        ['uuid' => (string) Str::uuid(), 'name' => 'Missing Null', 'aiub_id' => null],
        ['uuid' => (string) Str::uuid(), 'name' => 'Missing Empty', 'aiub_id' => ''],
        ['uuid' => (string) Str::uuid(), 'name' => 'Duplicate Name', 'aiub_id' => '25-12345-1'],
        ['uuid' => (string) Str::uuid(), 'name' => 'Duplicate Name', 'aiub_id' => '25-54321-1'],
        ['uuid' => (string) Str::uuid(), 'name' => 'Unique Name', 'aiub_id' => '25-67890-1'],
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('rowFilter', 'missing_aiub_id')
        ->assertSeeText('Missing Null')
        ->assertSeeText('Missing Empty')
        ->assertDontSeeText('Duplicate Name')
        ->set('rowFilter', 'duplicate_name')
        ->assertSeeText('Duplicate Name')
        ->assertSeeText('25-12345-1')
        ->assertSeeText('25-54321-1')
        ->assertDontSeeText('Missing Null')
        ->assertDontSeeText('Unique Name');
});

test('admin can show one hundred attendees per page', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('attendees')->insert(collect(range(1, 101))->map(fn (int $number): array => [
        'uuid' => (string) Str::uuid(),
        'name' => sprintf('Attendee %03d', $number),
    ])->all());

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('perPage', 100)
        ->assertSeeText('Attendee 100')
        ->assertDontSeeText('Attendee 101');
});

test('admin can refresh the attendee table', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $component = Livewire::actingAs($admin)->test('pages::attendees')
        ->assertSeeText('Refresh table')
        ->assertDontSeeText('Ada Lovelace');

    DB::table('attendees')->insert([
        'uuid' => (string) Str::uuid(),
        'name' => 'Ada Lovelace',
    ]);

    $component
        ->call('$refresh')
        ->assertSeeText('Ada Lovelace');
});

test('admin can reset a received attendee', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'received' => true,
        'received_at' => '2026-11-24 12:00:00',
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->call('resetReceipt', $uuid)
        ->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => $uuid,
        'received' => false,
        'received_at' => null,
    ]);
});

test('admin can create an attendee with validated fields', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('form.uuid', $uuid)
        ->set('form.name', 'Ada Lovelace')
        ->set('form.email', 'ada@example.com')
        ->set('form.membership_cost', '500.50')
        ->set('form.received', true)
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => $uuid,
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'membership_cost' => 500.50,
        'received' => false,
        'received_at' => null,
    ]);
});

test('blank membership cost is stored as null', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('form.uuid', $uuid)
        ->set('form.name', 'Ada Lovelace')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => $uuid,
        'membership_cost' => null,
    ]);
});

test('duplicate UUIDs and invalid attendee fields are rejected', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('form.uuid', $uuid)
        ->set('form.email', 'not-an-email')
        ->set('form.membership_cost', '-1')
        ->call('save')
        ->assertHasErrors(['form.uuid', 'form.email', 'form.membership_cost']);

    expect(DB::table('attendees')->count())->toBe(1);
});

test('attendee names are escaped in management results', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('attendees')->insert([
        'uuid' => (string) Str::uuid(),
        'name' => '<script>alert("xss")</script>',
    ]);

    $html = Livewire::actingAs($admin)->test('pages::attendees')->html();

    expect($html)
        ->toContain('&lt;script&gt;')
        ->not->toContain('<script>alert("xss")</script>');
});

test('admin can edit attendee details without changing receipt state', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'name' => 'Old name',
        'received' => true,
        'received_at' => '2026-11-24 12:00:00',
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->call('edit', $uuid)
        ->set('form.name', 'New name')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => $uuid,
        'name' => 'New name',
        'received' => true,
        'received_at' => '2026-11-24 12:00:00',
    ]);
});

test('admin can delete an attendee', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->call('delete', $uuid)
        ->assertHasNoErrors();

    $this->assertDatabaseMissing('attendees', ['uuid' => $uuid]);
});

test('admin can export selected attendee rows and columns', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    $otherUuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'received' => true,
        'received_at' => '2026-11-24 12:00:00',
    ]);
    DB::table('attendees')->insert([
        'uuid' => $otherUuid,
        'name' => 'Grace Hopper',
        'email' => 'grace@example.com',
    ]);
    $stream = fopen('php://memory', 'r+');
    fputcsv($stream, ['name', 'email'], escape: '');
    fputcsv($stream, ['Ada Lovelace', 'ada@example.com'], escape: '');
    rewind($stream);
    $expected = stream_get_contents($stream);
    fclose($stream);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('selected', [$uuid])
        ->set('exportFields', ['name', 'email'])
        ->call('export')
        ->assertFileDownloaded('attendees.csv', $expected, 'text/csv');
});

test('admin cannot export without selecting rows or columns', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('exportFields', ['name'])
        ->call('export')
        ->assertHasErrors('selected')
        ->set('selected', [$uuid])
        ->set('exportFields', [])
        ->call('export')
        ->assertHasErrors('exportFields');
});

test('admin can import valid attendees', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $firstUuid = (string) Str::uuid();
    $secondUuid = (string) Str::uuid();
    $csv = "uuid,name,email,membership_cost\n{$firstUuid},Ada Lovelace,ada@example.com,500.50\n{$secondUuid},Grace Hopper,,\n";

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('csv', UploadedFile::fake()->createWithContent('attendees.csv', $csv))
        ->call('import')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => $firstUuid,
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'membership_cost' => 500.50,
        'received' => false,
    ]);
    $this->assertDatabaseHas('attendees', ['uuid' => $secondUuid, 'name' => 'Grace Hopper']);
});

test('invalid CSV rows make no database changes', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $firstUuid = (string) Str::uuid();
    $secondUuid = (string) Str::uuid();
    $csv = "uuid,name,email\n{$firstUuid},Ada Lovelace,ada@example.com\n{$secondUuid},Grace Hopper,not-an-email\n";

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('csv', UploadedFile::fake()->createWithContent('attendees.csv', $csv))
        ->call('import')
        ->assertHasErrors('csv')
        ->assertSeeText('Row 3');

    expect(DB::table('attendees')->count())->toBe(0);
});

test('duplicate CSV UUIDs reject the entire import', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    $csv = "uuid,name\n{$uuid},Ada Lovelace\n{$uuid},Grace Hopper\n";

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('csv', UploadedFile::fake()->createWithContent('attendees.csv', $csv))
        ->call('import')
        ->assertHasErrors('csv')
        ->assertSeeText('duplicates UUID from row 2');

    expect(DB::table('attendees')->count())->toBe(0);
});

test('admin can preview and apply AIUB ID updates without changing other attendee data', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $firstUuid = (string) Str::uuid();
    $secondUuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        [
            'uuid' => $firstUuid,
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'received' => true,
            'received_at' => '2026-11-24 12:00:00',
        ],
        [
            'uuid' => $secondUuid,
            'name' => 'Grace Hopper',
            'received' => false,
            'email' => null,
            'received_at' => null,
        ],
    ]);
    $csv = "name,aiub_id\nada lovelace,25-12345-1\nGrace Hopper,25-54321-1\n";

    $component = Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('aiubCsv', UploadedFile::fake()->createWithContent('aiub-ids.csv', $csv))
        ->assertHasNoErrors()
        ->assertSet('aiubPreview.0.status', 'already_received')
        ->assertSet('aiubPreview.0.uuid', $firstUuid)
        ->assertSet('aiubPreview.1.status', 'ready');

    $this->assertDatabaseHas('attendees', [
        'uuid' => $firstUuid,
        'aiub_id' => null,
        'received' => true,
        'email' => 'ada@example.com',
    ]);

    $component->call('applyAiubImport')->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => $firstUuid,
        'aiub_id' => '25-12345-1',
        'received' => true,
        'email' => 'ada@example.com',
    ]);
    $this->assertDatabaseHas('attendees', [
        'uuid' => $secondUuid,
        'aiub_id' => '25-54321-1',
        'received' => true,
    ]);
    expect(DB::table('attendees')->where('uuid', $secondUuid)->value('received_at'))->not->toBeNull();
});

test('AIUB updates preserve existing receipt timestamps and report no changes', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    $receivedAt = '2026-11-24 12:00:00';
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'name' => 'Ada Lovelace',
        'aiub_id' => '25-12345-1',
        'received' => true,
        'received_at' => $receivedAt,
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('aiubCsv', UploadedFile::fake()->createWithContent('aiub-ids.csv', "name,aiub_id\nAda Lovelace,25-12345-1\n"))
        ->call('previewAiubImport')
        ->assertSet('aiubPreview.0.status', 'no_change')
        ->call('applyAiubImport')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => $uuid,
        'aiub_id' => '25-12345-1',
        'received' => true,
        'received_at' => $receivedAt,
    ]);
});

test('admin can update AIUB IDs without changing receipt status', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'name' => 'Ada Lovelace',
        'received' => false,
        'received_at' => null,
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('markAsReceived', false)
        ->set('aiubCsv', UploadedFile::fake()->createWithContent('aiub-ids.csv', "name,aiub_id\nAda Lovelace,25-12345-1\n"))
        ->call('previewAiubImport')
        ->assertSet('aiubPreview.0.planned_received', false)
        ->call('applyAiubImport')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', [
        'uuid' => $uuid,
        'aiub_id' => '25-12345-1',
        'received' => false,
        'received_at' => null,
    ]);
});

test('admin can remove a row from the AIUB preview before applying', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $firstUuid = (string) Str::uuid();
    $secondUuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        ['uuid' => $firstUuid, 'name' => 'Ada Lovelace'],
        ['uuid' => $secondUuid, 'name' => 'Grace Hopper'],
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('aiubCsv', UploadedFile::fake()->createWithContent('aiub-ids.csv', "name,aiub_id\nAda Lovelace,25-12345-1\nGrace Hopper,25-54321-1\n"))
        ->call('previewAiubImport')
        ->call('removeAiubPreviewRow', 3)
        ->assertSet('aiubPreview.0.name', 'Ada Lovelace')
        ->assertCount('aiubPreview', 1)
        ->call('applyAiubImport')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('attendees', ['uuid' => $firstUuid, 'aiub_id' => '25-12345-1']);
    $this->assertDatabaseHas('attendees', ['uuid' => $secondUuid, 'aiub_id' => null]);
});

test('AIUB ID preview rejects missing and ambiguous names without changing data', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('attendees')->insert([
        ['uuid' => (string) Str::uuid(), 'name' => 'Duplicate Name'],
        ['uuid' => (string) Str::uuid(), 'name' => 'Duplicate Name'],
    ]);
    $csv = "name,aiub_id\nDuplicate Name,25-12345-1\nMissing Name,25-54321-1\n";

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('aiubCsv', UploadedFile::fake()->createWithContent('aiub-ids.csv', $csv))
        ->call('previewAiubImport')
        ->assertHasErrors('aiubCsv')
        ->assertSet('aiubPreview.0.status', 'error')
        ->assertSet('aiubPreview.1.status', 'error');

    expect(DB::table('attendees')->whereNotNull('aiub_id')->count())->toBe(0);
});

test('AIUB ID preview rejects duplicate and already assigned IDs without changing data', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $existingUuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        ['uuid' => $existingUuid, 'name' => 'Existing ID', 'aiub_id' => '25-99999-1'],
        ['uuid' => (string) Str::uuid(), 'name' => 'Ada Lovelace', 'aiub_id' => null],
        ['uuid' => (string) Str::uuid(), 'name' => 'Grace Hopper', 'aiub_id' => null],
        ['uuid' => (string) Str::uuid(), 'name' => 'Alan Turing', 'aiub_id' => null],
    ]);
    $csv = "name,aiub_id\nAda Lovelace,25-99999-1\nGrace Hopper,25-12345-1\nAlan Turing,25-12345-1\n";

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('aiubCsv', UploadedFile::fake()->createWithContent('aiub-ids.csv', $csv))
        ->call('previewAiubImport')
        ->assertHasErrors('aiubCsv')
        ->assertSeeText('already assigned to another attendee')
        ->assertSeeText('Duplicate AIUB ID from row 3');

    expect(DB::table('attendees')->where('aiub_id', '25-12345-1')->count())->toBe(0);
});

test('admin can download one attendee QR', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid, 'name' => 'Ada Lovelace']);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->call('downloadQr', $uuid)
        ->assertFileDownloaded("{$uuid}.png", contentType: 'image/png');
});

test('admin can preview an attendee QR and information', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'name' => 'Ada Lovelace',
        'aiub_id' => '25-12345-1',
        'phone_no' => '01700000000',
        'size' => 'M',
    ]);

    $component = Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->call('previewQr', $uuid)
        ->assertSet('showQr', true)
        ->assertSeeText(['Ada Lovelace', '25-12345-1', '01700000000', 'M']);

    expect($component->get('qrImage'))->toStartWith('data:image/png;base64,');
});

test('admin can queue one development invitation for their own address', function () {
    Queue::fake([SendMemberOrientationInvitation::class]);
    config(['mail.attendee_dev_mode' => true]);
    $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'name' => 'Ada Lovelace',
        'email' => 'member@example.com',
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->call('previewQr', $uuid)
        ->call('queueInvitation', $uuid)
        ->assertHasNoErrors();

    Queue::assertPushed(SendMemberOrientationInvitation::class, function (SendMemberOrientationInvitation $job) use ($uuid): bool {
        return $job->uuid === $uuid && $job->recipientEmail === 'admin@example.com';
    });
    $this->assertDatabaseHas('attendees', ['uuid' => $uuid, 'invitation_email_status' => 'queued']);
});

test('invitations use Outlook email addresses by default', function () {
    Queue::fake([SendMemberOrientationInvitation::class]);
    config(['mail.attendee_dev_mode' => false]);
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'email' => 'member@example.com',
        'outlook_email' => '23-50945-1@student.aiub.edu',
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->assertSet('recipientColumn', 'outlook_email')
        ->call('queueInvitation', $uuid)
        ->assertHasNoErrors();

    Queue::assertPushed(SendMemberOrientationInvitation::class, fn (SendMemberOrientationInvitation $job): bool => $job->recipientEmail === '23-50945-1@student.aiub.edu');
});

test('admin cannot queue invitations using an unsupported email column', function () {
    Queue::fake([SendMemberOrientationInvitation::class]);
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('recipientColumn', 'uuid')
        ->call('queueInvitation', $uuid)
        ->assertHasErrors(['recipientColumn']);

    Queue::assertNothingPushed();
});

test('admin can reset a finished invitation to not queued', function (string $status) {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'invitation_email_status' => $status,
        'invitation_email_sent_at' => now(),
        'invitation_email_error' => 'Old error',
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->assertSeeText('Reset')
        ->call('resetInvitation', $uuid)
        ->assertDontSeeText('Reset');

    $this->assertDatabaseHas('attendees', [
        'uuid' => $uuid,
        'invitation_email_status' => null,
        'invitation_email_sent_at' => null,
        'invitation_email_error' => null,
    ]);
})->with(['queued', 'sent', 'failed']);

test('queued development invitation remains addressed to the admin and sends only once', function () {
    Mail::fake();
    config(['mail.attendee_dev_mode' => false]);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'email' => 'member@example.com',
        'invitation_email_status' => 'queued',
    ]);
    $job = new SendMemberOrientationInvitation($uuid, 'admin@example.com');

    $job->handle(app(GenerateAttendeeQr::class));
    $job->handle(app(GenerateAttendeeQr::class));

    Mail::assertSent(MemberOrientationInvitation::class, function (MemberOrientationInvitation $mail) use ($uuid): bool {
        $mail->assertSeeInHtml('Members Orientation 2026');
        $mail->assertSeeInHtml('26th November, 2026');
        $mail->assertSeeInHtml('background: #fef08a');
        $mail->assertSeeInHtml('American International University-Bangladesh');
        $mail->assertDontSeeInHtml('Laravel');
        $mail->assertDontSeeInHtml('http');
        $mail->assertHasSubject('Invitation to the event titled "Members Orientation - 2026" organized by IEEE AIUB Student Branch.');
        $mail->assertHasAttachedData($mail->qrPng, "{$uuid}.png", ['mime' => 'image/png']);

        return $mail->hasTo('admin@example.com') && ! $mail->hasTo('member@example.com');
    });
    Mail::assertSentCount(1);
    $this->assertDatabaseHas('attendees', [
        'uuid' => $uuid,
        'invitation_email_status' => 'sent',
        'invitation_email_error' => null,
    ]);
});

test('failed invitation is visible and can be retried safely', function () {
    config(['mail.attendee_dev_mode' => false]);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid, 'invitation_email_status' => 'queued']);
    $job = new SendMemberOrientationInvitation($uuid, '');

    expect(fn () => $job->handle(app(GenerateAttendeeQr::class)))
        ->toThrow(RuntimeException::class, 'valid email address');
    $this->assertDatabaseHas('attendees', [
        'uuid' => $uuid,
        'invitation_email_status' => 'failed',
        'invitation_email_error' => 'The attendee does not have a valid email address.',
    ]);

    Mail::fake();
    DB::table('attendees')->where('uuid', $uuid)->update(['email' => 'member@example.com']);
    (new SendMemberOrientationInvitation($uuid, 'member@example.com'))->handle(app(GenerateAttendeeQr::class));

    Mail::assertSent(MemberOrientationInvitation::class, 'member@example.com');
    $this->assertDatabaseHas('attendees', ['uuid' => $uuid, 'invitation_email_status' => 'sent']);
});

test('admin can queue a controlled invitation batch without duplicates', function () {
    Queue::fake([SendMemberOrientationInvitation::class]);
    $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
    $uuids = [(string) Str::uuid(), (string) Str::uuid()];
    DB::table('attendees')->insert([
        ['uuid' => $uuids[0], 'email' => 'ada@example.com'],
        ['uuid' => $uuids[1], 'email' => 'grace@example.com'],
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('selected', $uuids)
        ->call('queueSelectedInvitations')
        ->assertHasNoErrors()
        ->call('queueSelectedInvitations')
        ->assertHasNoErrors();

    Queue::assertPushed(SendMemberOrientationInvitation::class, 2);
    expect(DB::table('attendees')->where('invitation_email_status', 'queued')->count())->toBe(2);
});

test('changing attendee table filters clears selected rows', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid, 'name' => 'Ada Lovelace']);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('selected', [$uuid])
        ->set('search', 'Ada')
        ->assertSet('selected', []);
});

test('attendee selection only keeps rows on the current page', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pageUuid = '00000000-0000-0000-0000-000000000001';
    $hiddenUuid = '00000000-0000-0000-0000-000000000002';
    DB::table('attendees')->insert([
        ['uuid' => $pageUuid, 'name' => 'Ada Lovelace'],
        ['uuid' => $hiddenUuid, 'name' => 'Zelda Hopper'],
        ...collect(range(1, 9))->map(fn (int $index): array => [
            'uuid' => sprintf('00000000-0000-0000-0000-0000000000%02d', $index + 2),
            'name' => "Middle {$index}",
        ])->all(),
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('selected', [$pageUuid, $hiddenUuid])
        ->assertSet('selected', [$pageUuid]);
});

test('admin can queue receipt reminders only for unreceived attendees', function () {
    Queue::fake([SendMemberOrientationReminder::class]);
    $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
    $unreceivedUuid = (string) Str::uuid();
    $receivedUuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        ['uuid' => $unreceivedUuid, 'email' => 'unreceived@example.com', 'received' => false],
        ['uuid' => $receivedUuid, 'email' => 'received@example.com', 'received' => true],
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('recipientColumn', 'email')
        ->set('selected', [$unreceivedUuid, $receivedUuid])
        ->call('queueSelectedReminders')
        ->assertHasNoErrors();

    Queue::assertPushed(SendMemberOrientationReminder::class, 1);
    Queue::assertPushed(SendMemberOrientationReminder::class, function (SendMemberOrientationReminder $job) use ($unreceivedUuid): bool {
        return $job->uuid === $unreceivedUuid && $job->recipientEmail === 'unreceived@example.com';
    });
    $this->assertDatabaseHas('attendees', ['uuid' => $unreceivedUuid, 'reminder_email_status' => 'queued']);
    $this->assertDatabaseHas('attendees', ['uuid' => $receivedUuid, 'reminder_email_status' => null]);
});

test('admin can reset reminders for selected attendees', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $selectedUuids = [(string) Str::uuid(), (string) Str::uuid()];
    $unselectedUuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        ['uuid' => $selectedUuids[0], 'reminder_email_status' => 'sent', 'reminder_email_sent_at' => now(), 'reminder_email_error' => 'Old error'],
        ['uuid' => $selectedUuids[1], 'reminder_email_status' => 'failed', 'reminder_email_sent_at' => now(), 'reminder_email_error' => 'Mailbox rejected'],
        ['uuid' => $unselectedUuid, 'reminder_email_status' => 'queued', 'reminder_email_sent_at' => null, 'reminder_email_error' => null],
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('selected', $selectedUuids)
        ->call('resetSelectedReminders')
        ->assertHasNoErrors();

    foreach ($selectedUuids as $uuid) {
        $this->assertDatabaseHas('attendees', [
            'uuid' => $uuid,
            'reminder_email_status' => null,
            'reminder_email_sent_at' => null,
            'reminder_email_error' => null,
        ]);
    }
    $this->assertDatabaseHas('attendees', ['uuid' => $unselectedUuid, 'reminder_email_status' => 'queued']);
});

test('kit reminder job does not send after receipt is collected', function () {
    Mail::fake();
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'name' => 'Ada Lovelace',
        'received' => true,
        'reminder_email_status' => 'queued',
    ]);

    (new SendMemberOrientationReminder($uuid, 'member@example.com'))->handle(app(GenerateAttendeeQr::class));

    Mail::assertNothingSent();
    $this->assertDatabaseHas('attendees', ['uuid' => $uuid, 'reminder_email_status' => 'queued']);
});

test('kit reminder job sends once and records delivery', function () {
    Mail::fake();
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert([
        'uuid' => $uuid,
        'name' => 'Ada Lovelace',
        'received' => false,
        'reminder_email_status' => 'queued',
    ]);

    $job = new SendMemberOrientationReminder($uuid, 'member@example.com');
    $job->handle(app(GenerateAttendeeQr::class));
    $job->handle(app(GenerateAttendeeQr::class));

    Mail::assertSent(MemberOrientationReminder::class, function (MemberOrientationReminder $mail): bool {
        $mail->assertSeeInHtml('membership kit');
        $mail->assertSeeInHtml('Sharing QR is strictly prohibited.');
        $mail->assertSeeInHtml('background: #fef08a');
        $mail->assertSeeInHtml('30 November, 2026');
        $mail->assertSeeInHtml('Annex-9, 1st Floor, AIUB');
        $mail->assertSeeInHtml('+880 1871-189169');
        $mail->assertHasSubject('Important Notice: Collection of IEEE AIUB Student Branch Membership Kits');
        $mail->assertHasAttachedData($mail->qrPng, "{$mail->uuid}.png", ['mime' => 'image/png']);

        return $mail->hasTo('member@example.com');
    });
    Mail::assertSentCount(1);
    $this->assertDatabaseHas('attendees', ['uuid' => $uuid, 'reminder_email_status' => 'sent']);
});

test('invitation batches are limited to one hundred attendees', function () {
    Queue::fake([SendMemberOrientationInvitation::class]);
    $admin = User::factory()->create(['role' => 'admin']);
    $uuids = collect(range(1, 101))->map(fn (): string => (string) Str::uuid())->all();
    DB::table('attendees')->insert(array_map(fn (string $uuid): array => ['uuid' => $uuid], $uuids));

    $component = Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('perPage', 100);
    $component->instance()->selected = $uuids;
    $component->call('queueSelectedInvitations')->assertHasErrors('selected');

    Queue::assertNothingPushed();
});

test('staff cannot queue attendee invitations', function () {
    Queue::fake([SendMemberOrientationInvitation::class]);
    $staff = User::factory()->create(['role' => 'staff']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid]);

    Livewire::actingAs($staff)
        ->test('pages::attendees')
        ->call('queueInvitation', $uuid)
        ->assertForbidden();

    Queue::assertNothingPushed();
});

test('admin can download a controlled QR batch', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuids = [(string) Str::uuid(), (string) Str::uuid()];
    DB::table('attendees')->insert([
        ['uuid' => $uuids[0], 'name' => 'Ada Lovelace'],
        ['uuid' => $uuids[1], 'name' => 'Grace Hopper'],
    ]);

    Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('selected', $uuids)
        ->call('downloadSelectedQrs')
        ->assertFileDownloaded('attendee-qrs.zip', contentType: 'application/zip');
});

test('QR batches are limited to one hundred attendees', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuids = collect(range(1, 101))->map(fn (): string => (string) Str::uuid())->all();
    DB::table('attendees')->insert(array_map(fn (string $uuid): array => ['uuid' => $uuid], $uuids));

    $component = Livewire::actingAs($admin)
        ->test('pages::attendees')
        ->set('perPage', 100);
    $component->instance()->selected = $uuids;
    $component->call('downloadSelectedQrs')->assertHasErrors('selected')
        ->assertNoFileDownloaded();
});

test('staff cannot download attendee QRs', function () {
    $staff = User::factory()->create(['role' => 'staff']);
    $uuid = (string) Str::uuid();
    DB::table('attendees')->insert(['uuid' => $uuid]);

    Livewire::actingAs($staff)
        ->test('pages::attendees')
        ->call('downloadQr', $uuid)
        ->assertForbidden()
        ->assertNoFileDownloaded();
});
