{{-- My details: shown as rows; the pencil switches to fields (and a failed save reopens them). --}}
<section class="bg-surface border border-line rounded-[18px] px-5 py-[18px]" x-data="{ editing: @js($errors->hasAny(['name', 'email'])) }" data-me-details>
    <div class="flex items-center gap-2.5 mb-3.5">
        <span class="w-9 h-9 rounded-[10px] bg-accent-soft text-accent-ink flex items-center justify-center">
            <x-nav-icon name="user" class="w-[18px] h-[18px]" stroke-width="2" />
        </span>
        <h3 class="text-base font-extrabold text-ink flex-1">My details</h3>
        <button type="button" x-show="!editing" @click="editing = true; $nextTick(() => $refs.name.focus())" aria-label="Edit my details" title="Edit" class="w-9 h-9 rounded-[10px] border border-line-strong text-ink flex items-center justify-center hover:bg-surface-2">
            <x-nav-icon name="edit" class="w-4 h-4" stroke-width="2" />
        </button>
    </div>

    <div x-show="!editing">
        <dl class="grid gap-2.5">
            <div class="flex justify-between gap-3 px-3.5 py-3 rounded-xl bg-surface-2"><dt class="text-[13px] text-ink-muted">Name</dt><dd class="text-sm font-bold text-ink text-right">{{ $user->name }}</dd></div>
            <div class="flex justify-between gap-3 px-3.5 py-3 rounded-xl bg-surface-2"><dt class="text-[13px] text-ink-muted">Email</dt><dd class="text-sm font-bold text-ink text-right break-all">{{ $user->email }}</dd></div>
        </dl>
        @if (session('status') === 'profile-updated')
            <p role="status" class="mt-3 flex items-center gap-1.5 text-[13px] font-bold text-success"><x-nav-icon name="check" class="w-4 h-4" stroke-width="2.4" /> Saved</p>
        @endif
    </div>

    <form method="post" action="{{ route('profile.update') }}" x-show="editing" x-cloak class="grid gap-3">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autocomplete="name" x-ref="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />
        </div>

        <div class="flex justify-end gap-2 mt-0.5">
            <button type="button" @click="editing = false" class="h-[42px] px-3.5 rounded-[11px] border border-line-strong bg-surface text-ink text-sm font-bold hover:bg-surface-2">Cancel</button>
            <button type="submit" class="h-[42px] px-4 rounded-[11px] bg-[#0b1e3f] text-white text-sm font-bold hover:bg-[#13294f]">Save</button>
        </div>
    </form>
</section>
