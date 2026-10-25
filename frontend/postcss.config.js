// Tailwind CSS 4 ships its PostCSS plugin separately and adds vendor
// prefixes itself, so autoprefixer is no longer needed.
export default {
  plugins: {
    '@tailwindcss/postcss': {},
  },
};
