@props([
    'themes' => ['light', 'dark', 'cupcake', 'luxury', 'caramellatte'],
    'label' => 'Theme',
])

<details {{ $attributes->class(['dropdown']) }}>
    <summary class="btn m-1">
        {{ $label }}
        <svg
            class="size-3 opacity-60"
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 12 8"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            aria-hidden="true"
        >
            <path d="M1 1L6 6L11 1" />
        </svg>
    </summary>

    <ul class="menu dropdown-content bg-base-100 rounded-box z-1 w-52 p-2 shadow-sm">
        @foreach ($themes as $theme)
            <li>
                <input
                    type="radio"
                    name="theme-dropdown"
                    value="{{ $theme }}"
                    aria-label="{{ Str::headline($theme) }}"
                    class="theme-controller btn btn-sm btn-block btn-ghost justify-start"
                >
            </li>
        @endforeach
    </ul>
</details>

@once
    <script>
        (() => {
            const storageKey = 'theme';
            const root = document.documentElement;

            const syncInputs = (theme) => {
                document
                    .querySelectorAll('input.theme-controller[name="theme-dropdown"]')
                    .forEach((input) => (input.checked = input.value === theme));
            };

            const applyTheme = (theme) => {
                root.setAttribute('data-theme', theme);
                syncInputs(theme);
            };

            const storedTheme = localStorage.getItem(storageKey);

            if (storedTheme) {
                root.setAttribute('data-theme', storedTheme);

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', () => syncInputs(storedTheme), { once: true });
                } else {
                    syncInputs(storedTheme);
                }
            }

            document.addEventListener('change', (event) => {
                const input = event.target.closest('input.theme-controller[name="theme-dropdown"]');

                if (! input) {
                    return;
                }

                localStorage.setItem(storageKey, input.value);
                applyTheme(input.value);
                input.closest('details.dropdown')?.removeAttribute('open');
            });
        })();
    </script>
@endonce
