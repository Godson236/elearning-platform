/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{vue,js,ts,jsx,tsx}'],
  theme: {
    extend: {
      colors: {
        primary: {
          50: '#eef4ff',
          100: '#dbe7fe',
          200: '#bfd4fe',
          300: '#93b6fd',
          400: '#608efa',
          500: '#3b6ef5',
          600: '#264fea',
          700: '#1e3ecf',
          800: '#1e3aa8',
          900: '#1e3a5f',
        },
        accent: {
          400: '#e6c15c',
          500: '#c9a227',
          600: '#a8841c',
        },
      },
      fontFamily: {
        display: ['Georgia', 'serif'],
      },
    },
  },
  plugins: [],
}
