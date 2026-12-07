<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    Schema::dropIfExists('attendees');
    Schema::create('attendees', function (Blueprint $table): void {
        $table->text('uuid')->primary();
        $table->text('name')->nullable();
        $table->text('email')->nullable();
        $table->text('outlook_email')->nullable();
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

test('only admins can view factual email queue stats and logs', function (): void {
    $staff = User::factory()->create(['role' => 'staff']);
    $admin = User::factory()->create(['role' => 'admin']);

    DB::table('attendees')->insert([
        'uuid' => 'member-1',
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'invitation_email_status' => 'sent',
        'reminder_email_status' => 'failed',
        'reminder_email_error' => 'Mailbox rejected the message.',
    ]);
    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Jobs\\SendMemberOrientationInvitation']),
        'attempts' => 0,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    $this->actingAs($staff)->get(route('email-logs.index'))->assertForbidden();

    $this->actingAs($admin)->get(route('email-logs.index'))
        ->assertOk()
        ->assertSeeText('Queue stats')
        ->assertSeeText('Email jobs waiting')
        ->assertSeeText('Ada Lovelace')
        ->assertSeeText('Sent')
        ->assertSeeText('Mailbox rejected the message.');
});
