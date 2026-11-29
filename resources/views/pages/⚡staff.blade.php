<?php

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Staff')] class extends Component
{
    use PasswordValidationRules, ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** @return Collection<int, User> */
    #[Computed]
    public function staff(): Collection
    {
        return User::query()
            ->where('role', 'staff')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $validated = $this->validate([
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ]);

        $staff = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);
        $staff->forceFill(['role' => 'staff'])->save();
        $staff->markEmailAsVerified();

        $this->reset();
        unset($this->staff);

        Flux::toast(variant: 'success', text: __('Staff account created.'));
    }

    public function promote(int $staffId): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        User::query()->where('role', 'staff')->findOrFail($staffId)
            ->forceFill(['role' => 'admin'])
            ->save();

        unset($this->staff);

        Flux::toast(variant: 'success', text: __('Staff member promoted to admin.'));
    }

    public function suspend(int $staffId): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        User::query()->where('role', 'staff')->findOrFail($staffId)
            ->forceFill(['suspended_at' => now()])
            ->save();

        unset($this->staff);

        Flux::toast(variant: 'success', text: __('Staff member suspended.'));
    }

    public function restore(int $staffId): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        User::query()->where('role', 'staff')->findOrFail($staffId)
            ->forceFill(['suspended_at' => null])
            ->save();

        unset($this->staff);

        Flux::toast(variant: 'success', text: __('Staff member restored.'));
    }

    public function delete(int $staffId): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        User::query()->where('role', 'staff')->findOrFail($staffId)->delete();

        unset($this->staff);

        Flux::toast(variant: 'success', text: __('Staff account deleted.'));
    }
};
?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl">{{ __('Staff') }}</flux:heading>
        <flux:text class="mt-2">{{ __('Create accounts for people who will use the scanner.') }}</flux:text>
    </div>

    <flux:card>
        <form wire:submit="save" class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" :label="__('Name')" autocomplete="name" />
                <flux:input wire:model="email" type="email" :label="__('Email')" autocomplete="email" />
                <flux:input wire:model="password" type="password" :label="__('Temporary password')" autocomplete="new-password" viewable />
                <flux:input wire:model="password_confirmation" type="password" :label="__('Confirm password')" autocomplete="new-password" viewable />
            </div>

            <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                {{ __('Add staff') }}
            </flux:button>
        </form>
    </flux:card>

    <flux:card>
        <flux:table bleed>
            <flux:table.columns>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Email') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->staff as $staff)
                    <flux:table.row :key="$staff->id">
                        <flux:table.cell class="font-medium">{{ $staff->name }}</flux:table.cell>
                        <flux:table.cell>{{ $staff->email }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($staff->isSuspended())
                                <flux:badge variant="danger">{{ __('Suspended') }}</flux:badge>
                            @else
                                <flux:badge variant="success">{{ __('Active') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="text-end">
                            <flux:button size="sm" wire:click="promote({{ $staff->id }})" wire:confirm="{{ __('Promote this staff member to admin?') }}">
                                {{ __('Make admin') }}
                            </flux:button>
                            @if ($staff->isSuspended())
                                <flux:button size="sm" wire:click="restore({{ $staff->id }})" wire:confirm="{{ __('Restore this staff member?') }}">
                                    {{ __('Restore') }}
                                </flux:button>
                            @else
                                <flux:button size="sm" wire:click="suspend({{ $staff->id }})" wire:confirm="{{ __('Suspend this staff member?') }}">
                                    {{ __('Suspend') }}
                                </flux:button>
                            @endif
                            <flux:button size="sm" variant="danger" wire:click="delete({{ $staff->id }})" wire:confirm="{{ __('Permanently delete this staff account?') }}">
                                {{ __('Delete') }}
                            </flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="4">{{ __('No staff accounts yet.') }}</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>
</section>
