const defaultTheme = require('tailwindcss/defaultTheme');

/** @type {import('tailwindcss').Config} */
module.exports = {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './vendor/laravel/jetstream/**/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
                serif: ['Newsreader', ...defaultTheme.fontFamily.serif],
            },
            colors: {
                // Single accent color; everything else uses Tailwind's zinc neutrals.
                brand: {
                    50: '#fdf3f3',
                    100: '#fbe5e5',
                    200: '#f8cfcf',
                    300: '#f2adad',
                    400: '#e97c7c',
                    500: '#dc5151',
                    600: '#c73434',
                    700: '#a72828',
                    800: '#8b2424',
                    900: '#742424',
                    950: '#3f0e0e',
                },
            },
        },
    },

    plugins: [
        require('@tailwindcss/forms'),
        require('@tailwindcss/typography'),
        require('@tailwindcss/line-clamp'),
    ],

    darkMode: ['class', '[data-mode="temporary-fix-to-disable-dark-mode-delete-me"]'], // TODO: DeleteMe
};
