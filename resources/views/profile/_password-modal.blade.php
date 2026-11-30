{{-- Change password, opened from My Profile (students and staff). It opens by itself when the page is reached
     from the account menu (?change=password) or when the server refused the new password. --}}
@php($openPassword = request('change') === 'password' || $errors->hasAny(['current_password', 'password']))
<x-modal id="passwordModal" title="Change password">
    <form method="POST" action="{{ route('account.password.update') }}" novalidate>
        @csrf
        @method('PUT')
        <div class="modal-body">
            <x-field name="current_password" type="password" label="Current password" required autocomplete="current-password" />
            <x-field name="password" type="password" label="New password" required autocomplete="new-password"
                help="At least 12 characters, with upper- and lowercase letters and a number." />
            <x-field name="password_confirmation" type="password" label="Confirm new password" required autocomplete="new-password" />
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-navy px-4">Change password</button>
        </div>
    </form>
</x-modal>
@if ($openPassword)
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('passwordModal')).show());
        </script>
    @endpush
@endif
