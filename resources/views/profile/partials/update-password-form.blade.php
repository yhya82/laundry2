{{-- Shown inside the "Change password" pop-up on My profile. --}}
<form method="post" action="{{ route('password.update') }}" class="grid gap-3">
    @csrf
    @method('put')

    <div>
        <x-input-label for="update_password_current_password" :value="__('Current password')" />
        <div class="mt-1"><x-password-input id="update_password_current_password" name="current_password" autocomplete="current-password" /></div>
        <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="update_password_password" :value="__('New password')" />
        <div class="mt-1"><x-password-input id="update_password_password" name="password" autocomplete="new-password" :requirements="true" /></div>
        <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="update_password_password_confirmation" :value="__('Confirm new password')" />
        <div class="mt-1"><x-password-input id="update_password_password_confirmation" name="password_confirmation" autocomplete="new-password" /></div>
        <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
    </div>

    <button type="submit" class="mt-1 h-[46px] rounded-xl bg-[#0b1e3f] text-white text-[15px] font-bold hover:bg-[#13294f]">Save new password</button>
</form>
