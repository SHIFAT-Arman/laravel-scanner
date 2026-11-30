<?php

namespace App\Http\Controllers;

use App\Models\Attendee;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;

class DashboardController extends Controller
{
    public function viewAsStaff(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $request->session()->put('view_as_staff', true);

        return to_route('dashboard');
    }

    public function viewAsAdmin(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $request->session()->forget('view_as_staff');

        return to_route('dashboard');
    }

    public function __invoke(Request $request): View
    {
        $attendance = Attendee::query()
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('count(case when received then 1 end) as received')
            ->first();

        $total = (int) $attendance->total;
        $received = (int) $attendance->received;
        $pending = $total - $received;
        $percentage = $total === 0 ? 0 : (int) round(($received / $total) * 100);
        $viewAsStaff = $request->user()->isAdmin() && (bool) $request->session()->get('view_as_staff');
        $staff = $request->user()->isAdmin() && ! $viewAsStaff
            ? User::query()
                ->select(['id', 'name', 'email'])
                ->where('role', 'staff')
                ->whereNull('suspended_at')
                ->orderBy('name')
                ->orderBy('id')
                ->get()
            : collect();

        return view('dashboard', compact('total', 'received', 'pending', 'percentage', 'staff', 'viewAsStaff'));
    }
}
