import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/*
 * KTIRS colours. "brand" is the main green, "gold" the accent.
 * Change these two scales to match the official KTIRS palette, then run `npm run build`.
 */
/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './app/**/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                // Inter, bundled with the e-Office (resources/css/app.css), as on the earlier KTIRS-DAS system
                sans: ['Inter', '"Segoe UI"', 'Roboto', '"Helvetica Neue"', 'Arial', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                brand: {
                    50: '#eef8f2', 100: '#d6efdf', 200: '#afdfc3', 300: '#7dc8a0', 400: '#4aab7a',
                    500: '#278f5e', 600: '#18734a', 700: '#145c3d', 800: '#124a33', 900: '#0f3d2b', 950: '#072218',
                },
                gold: {
                    50: '#fdf8e9', 100: '#faeec6', 200: '#f5dc8c', 300: '#efc452', 400: '#e8ae2b',
                    500: '#d4951a', 600: '#b37313', 700: '#8f5313', 800: '#764317', 900: '#653818',
                },
            },
        },
    },

    plugins: [forms],
};
