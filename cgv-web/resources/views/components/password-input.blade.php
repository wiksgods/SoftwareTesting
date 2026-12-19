@props([
    'id',
    'name',
    'placeholder' => 'Nhập mật khẩu',
    'autocomplete' => 'current-password',
    'buttonId' => null,
    'inputClass' => 'w-full h-11 px-3.5 pr-10 bg-[#1B1D27] text-white rounded-xl text-sm placeholder:text-slate-500 outline-none focus:ring-2 focus:ring-[#D92D43]/40',
])

<div class="relative">
    <input
        id="{{ $id }}"
        type="password"
        name="{{ $name }}"
        autocomplete="{{ $autocomplete }}"
        value=""
        placeholder="{{ $placeholder }}"
        {{ $attributes->merge(['class' => $inputClass]) }}
    />
    <button
        type="button"
        @if ($buttonId) id="{{ $buttonId }}" @endif
        data-password-toggle="{{ $id }}"
        aria-controls="{{ $id }}"
        aria-pressed="false"
        aria-label="Hiện mật khẩu"
        class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white cursor-pointer"
    >
        <span data-eye-open><x-icon name="eye" class="size-4" /></span>
        <span data-eye-closed class="hidden"><x-icon name="eye-off" class="size-4" /></span>
    </button>
</div>

