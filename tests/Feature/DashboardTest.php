<?php

use App\Models\Attendee;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::dropIfExists('attendees');
    Schema::create('attendees', function (Blueprint $table) {
        $table->uuid('uuid')->primary();
        $table->boolean('received')->default(false);
        $table->timestamp('received_at')->nullable();
    });
});

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response
        ->assertOk()
        ->assertDontSeeText('Staff members');
});

test('admins see staff members on the dashboard', function () {
    $admin = User::factory()->create(['name' => 'Dashboard Admin', 'role' => 'admin']);
    User::factory()->create(['name' => 'Other Admin', 'role' => 'admin']);
    User::factory()->create(['name' => 'Ada Staff', 'email' => 'ada@example.com', 'role' => 'staff']);

    $response = $this->actingAs($admin)->get(route('dashboard'));

    $response
        ->assertOk()
        ->assertSeeText('Staff members')
        ->assertSeeText('Ada Staff')
        ->assertSeeText('ada@example.com')
        ->assertDontSeeText('Other Admin');
});

test('admins can preview the staff dashboard without changing their role', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    User::factory()->create(['name' => 'Ada Staff', 'role' => 'staff']);

    $this->actingAs($admin)
        ->post(route('dashboard.view-as-staff'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('view_as_staff', true);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText('Return to admin view')
        ->assertDontSeeText('Staff members')
        ->assertDontSeeText('All attendees');

    $this->get(route('staff.index'))->assertOk();
    expect($admin->fresh()->role)->toBe('admin');

    $this->post(route('dashboard.view-as-admin'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionMissing('view_as_staff');

    $this->get(route('dashboard'))->assertSeeText('Staff members');
});

test('staff cannot activate or clear staff preview mode', function () {
    $staff = User::factory()->create(['role' => 'staff']);

    $this->actingAs($staff)
        ->post(route('dashboard.view-as-staff'))
        ->assertForbidden();

    $this->post(route('dashboard.view-as-admin'))->assertForbidden();
});

test('guests cannot activate or clear staff preview mode', function () {
    $this->post(route('dashboard.view-as-staff'))->assertRedirect(route('login'));
    $this->post(route('dashboard.view-as-admin'))->assertRedirect(route('login'));
});

test('dashboard reports current attendance totals', function (array $receivedStates, array $expected) {
    foreach ($receivedStates as $index => $received) {
        Attendee::query()->insert([
            'uuid' => sprintf('00000000-0000-4000-8000-%012d', $index),
            'received' => $received,
            'received_at' => $received ? now() : null,
        ]);
    }

    $user = User::factory()->create();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $attendeeQueries = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => str_contains($query['query'], 'attendees'));

    $response
        ->assertOk()
        ->assertViewHas('total', $expected['total'])
        ->assertViewHas('received', $expected['received'])
        ->assertViewHas('pending', $expected['pending'])
        ->assertViewHas('percentage', $expected['percentage'])
        ->assertSeeText($expected['percentage'].'%')
        ->assertSeeText('checked in');

    expect($attendeeQueries)->toHaveCount(1);
})->with([
    'empty list' => [[], ['total' => 0, 'received' => 0, 'pending' => 0, 'percentage' => 0]],
    'none received' => [[false, false], ['total' => 2, 'received' => 0, 'pending' => 2, 'percentage' => 0]],
    'mixed attendance' => [[true, false, true, false], ['total' => 4, 'received' => 2, 'pending' => 2, 'percentage' => 50]],
    'all received' => [[true, true], ['total' => 2, 'received' => 2, 'pending' => 0, 'percentage' => 100]],
]);
