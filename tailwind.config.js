import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'sans-serif'],
                mono: ['Geist Mono', 'SFMono-Regular', 'Consolas', 'Liberation Mono', 'Menlo', 'monospace'],
            },
            colors: {
                bg: 'var(--color-bg)',
                surface: 'var(--color-surface)',
                'surface-2': 'var(--color-surface-2)',
                ink: 'var(--color-ink)',
                'ink-muted': 'var(--color-ink-muted)',
                'ink-faint': 'var(--color-ink-faint)',
                line: 'var(--color-line)',
                'line-strong': 'var(--color-line-strong)',
                accent: 'var(--color-accent)',
                'accent-ink': 'var(--color-accent-ink)',
                'accent-soft': 'var(--color-accent-soft)',
                success: 'var(--color-success)',
                'success-soft': 'var(--color-success-soft)',
                critical: 'var(--color-critical)',
                'critical-soft': 'var(--color-critical-soft)',
                'pill-bg': 'var(--color-neutral-pill-bg)',
                'pill-ink': 'var(--color-neutral-pill-ink)',
            },
            // Login errors: the fields shake once, the message slides in.
            // Used with motion-safe: so "reduce motion" devices skip them.
            keyframes: {
                shake: {
                    '0%, 100%': { transform: 'translateX(0)' },
                    '15%, 55%': { transform: 'translateX(-6px)' },
                    '35%, 75%': { transform: 'translateX(6px)' },
                    '90%': { transform: 'translateX(-2px)' },
                },
                'error-in': {
                    from: { opacity: '0', transform: 'translateY(-4px)' },
                    to: { opacity: '1', transform: 'translateY(0)' },
                },
            },
            animation: {
                shake: 'shake 0.4s ease-in-out 1',
                'error-in': 'error-in 0.25s ease-out 1',
            },
        },
    },

    plugins: [forms],
};
