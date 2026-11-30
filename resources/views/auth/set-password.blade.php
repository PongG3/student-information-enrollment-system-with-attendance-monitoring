<x-guest-layout title="Choose your password">
    <h1 class="auth-title">Choose your password</h1>
    <p class="text-secondary mb-4">For {{ $user->email }}. Use at least 12 characters with upper and lower case letters and a number.</p>

    {{-- The signed address (with its query) is kept as the form's action. --}}
    <form method="POST" action="{{ request()->fullUrl() }}" novalidate>
        @csrf
        <x-field name="password" type="password" label="New password" required autofocus autocomplete="new-password" />
        <x-field name="password_confirmation" type="password" label="Type it again" required autocomplete="new-password" />
        <button type="submit" class="btn btn-navy w-100">Save password</button>
    </form>
</x-guest-layout>
