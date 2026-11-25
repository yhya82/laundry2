{{--
    The one "edit a user's details" form, used by the Users list's slide-over
    and the profile's Details card (edited in place). Errors live in the
    editUser{id} bag so only THIS user's form reopens with them.

    Expects: $user, $prefix (unique id prefix), $cancel (Alpine expression run
    by the Cancel button, e.g. "editing = false" or "open = false").
--}}
@php $bag = $errors->getBag("editUser{$user->id}"); @endphp
<form method="POST" action="{{ route('users.update', $user) }}" class="space-y-4" novalidate>
    @csrf
    @method('PUT')
    <div>
        <x-input-label for="{{ $prefix }}_name" value="Full name" />
        <x-text-input id="{{ $prefix }}_name" name="name" type="text" class="block w-full {{ $bag->has('name') ? '!border-critical' : '' }}" value="{{ $bag->any() ? old('name') : $user->name }}" required />
        <x-input-error :messages="$bag->get('name')" class="mt-1.5 !text-xs" />
    </div>
    <div>
        <x-input-label for="{{ $prefix }}_email" value="Email" />
        <x-text-input id="{{ $prefix }}_email" name="email" type="email" class="block w-full {{ $bag->has('email') ? '!border-critical' : '' }}" value="{{ $bag->any() ? old('email') : $user->email }}" required />
        <x-input-error :messages="$bag->get('email')" class="mt-1.5 !text-xs" />
    </div>
    <div>
        <x-input-label for="{{ $prefix }}_phone" value="Phone" />
        <x-text-input id="{{ $prefix }}_phone" name="phone" type="tel" inputmode="tel" class="block w-full {{ $bag->has('phone') ? '!border-critical' : '' }}" value="{{ \Illuminate\Support\Str::replaceFirst('+220', '', $bag->any() ? old('phone') : $user->phone) }}" placeholder="835190199" required />
        @if ($bag->has('phone'))
            <x-input-error :messages="$bag->get('phone')" class="mt-1.5 !text-xs" />
        @else
            <p class="mt-1.5 text-xs text-ink-faint">{{ \App\Support\PhoneNumber::HINT }}</p>
        @endif
    </div>
    <div class="flex items-center gap-2 pt-1">
        <x-primary-button>Save changes</x-primary-button>
        <button type="button" @click="{{ $cancel }}" class="inline-flex items-center rounded-lg border border-line-strong bg-surface px-3.5 py-2 text-sm font-medium text-ink-muted shadow-sm hover:bg-surface-2 hover:text-ink">Cancel</button>
    </div>
</form>
