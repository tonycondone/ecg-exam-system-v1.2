/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{js,ts,jsx,tsx}'],
  theme: {
    extend: {
      colors: {
        // ECG blue, matching the console tokens in src/ecg-theme.css (.app --blue).
        brand: {
          50: '#eef3fc',
          100: '#e2ebfb',
          500: '#2f6fe4',
          600: '#0d4fc4',
          700: '#0a3f9d',
        },
      },
      fontFamily: {
        sans: ['Poppins', 'system-ui', 'sans-serif'],
      },
    },
  },
  plugins: [],
};
