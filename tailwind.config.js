/**
 * Configuración de Tailwind para compilar assets/vendor/tailwind/tailwind.css
 * (la app ya no usa el CDN de Tailwind: funciona sin internet).
 *
 * Recompilar después de agregar clases nuevas en vistas o JS:
 *   npm install        (solo la primera vez)
 *   npm run build:css
 *
 * La paleta sale de assets/css/tokens.css (variables --k-* y --accent-*).
 */
const steps = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
const scale = (prefix, map = n => n) =>
  Object.fromEntries(steps.map(n => [n, `rgb(var(--${prefix}-${map(n)}) / <alpha-value>)`]));
const neutral = scale('k');
const accent = scale('accent', n => (n === 950 ? 900 : n));

module.exports = {
  darkMode: 'class',
  content: [
    './index.php',
    './login.php',
    './offline.html',
    './views/**/*.php',
    './controllers/**/*.php',
    './includes/**/*.php',
    './api/**/*.php',
    './js/**/*.js',
  ],
  theme: {
    extend: {
      fontFamily: {
        montserrat: ['Montserrat', 'system-ui', 'sans-serif'],
        inter: ['Inter', 'system-ui', 'sans-serif'],
        space: ['"Space Grotesk"', 'system-ui', 'sans-serif'],
      },
      colors: {
        gray: neutral,
        slate: neutral,
        zinc: neutral,
        neutral: neutral,
        dark: neutral,
        blue: accent,
        primary: accent,
        accent: accent,
      },
      animation: {
        'fade-in': 'fadeIn 0.5s ease-in-out',
        'slide-up': 'slideUp 0.3s ease-out',
        'pulse-slow': 'pulse 3s infinite',
      },
    },
  },
};
