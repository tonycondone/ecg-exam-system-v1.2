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
