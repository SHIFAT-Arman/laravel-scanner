<?php

use App\Http\Controllers\AttendeeLookupController;
use App\Http\Controllers\AttendeeReceiptPdfController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::get('preview/reminder-mail', function (): string {
    abort_unless(app()->isLocal(), 404);

    return (new \App\Mail\MemberOrientationReminder('preview', ''))->render();
});

Route::middleware(['auth', 'active', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::post('dashboard/view-as-staff', [DashboardController::class, 'viewAsStaff'])
        ->middleware('admin')
        ->name('dashboard.view-as-staff');

    Route::post('dashboard/view-as-admin', [DashboardController::class, 'viewAsAdmin'])
        ->middleware('admin')
        ->name('dashboard.view-as-admin');

    Route::livewire('scanner', 'pages::scanner')->name('scanner');

    Route::livewire('faculty', 'pages::faculty')->name('faculty.index');

    Route::get('attendees/{uuid}', AttendeeLookupController::class)
        ->name('attendees.show');

    Route::get('admin/attendees/{attendee}/receipt.pdf', AttendeeReceiptPdfController::class)
        ->middleware('admin')
        ->name('attendees.receipt-pdf');

    Route::livewire('admin/attendees', 'pages::attendees')
        ->middleware('admin')
        ->name('attendees.index');

    Route::livewire('admin/attendees/import', 'pages::attendees')
        ->middleware('admin')
        ->name('attendees.import');

    Route::livewire('admin/attendees/update-aiub-ids', 'pages::attendees')
        ->middleware('admin')
        ->name('attendees.aiub-ids');

    Route::livewire('admin/logs/scan', 'pages::scan-logs')
        ->middleware('admin')
        ->name('scan-logs.index');

    Route::livewire('admin/logs/email', 'pages::email-logs')
        ->middleware('admin')
        ->name('email-logs.index');

    Route::livewire('admin/staff', 'pages::staff')
        ->middleware('admin')
        ->name('staff.index');
});

require __DIR__.'/settings.php';
