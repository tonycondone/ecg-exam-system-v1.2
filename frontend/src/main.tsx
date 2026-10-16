import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { ThemeProvider } from '@ui5/webcomponents-react';
import App from '@/App';

// Tailwind first, then the SAPUI5/OpenUI5 layers so UI5 rules win ties.
import '@/index.css';
// UI5 runtime assets: theme parameters, i18n texts, icon collections, CLDR.
import '@ui5/webcomponents/dist/Assets.js';
// Static UI5 component styles (told to ThemeProvider via staticCssInjected).
import '@ui5/webcomponents-react/styles.css';
// ECG design system (shared with the question-bank project): Poppins, bundled
// locally because the CSP only allows fonts from 'self', then the theme
// stylesheet last so its tokens and components win over Tailwind's base.
import '@fontsource/poppins/400.css';
import '@fontsource/poppins/500.css';
import '@fontsource/poppins/600.css';
import '@fontsource/poppins/700.css';
import '@/ecg-theme.css';

const rootElement = document.getElementById('root');

if (!rootElement) {
  throw new Error('Root element with id "root" was not found in index.html');
}

createRoot(rootElement).render(
  <StrictMode>
    {/* Required by @ui5/webcomponents-react: applies the theme + UI5 stylesheets. */}
    <ThemeProvider staticCssInjected>
      <App />
    </ThemeProvider>
  </StrictMode>,
);
