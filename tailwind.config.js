import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import colors from 'tailwindcss/colors';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './app/Enums/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                fab: {
                    blue: '#002776',
                    'blue-hover': '#001a4d',
                }
            },
            // Os tons claros do Tailwind não chegam a 4,5:1 como texto (WCAG 1.4.3).
            // Vale só para texto: fundo, borda e a identidade fab-blue não mudam.
            textColor: {
                gray: { 400: '#656d7a' },
                green: { 600: colors.green[700] },
                yellow: { 600: colors.yellow[700] },
                orange: { 600: colors.orange[700] },
                red: { 600: colors.red[700] },
            },
        },
    },

    plugins: [forms],
};
